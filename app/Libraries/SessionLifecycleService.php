<?php

namespace App\Libraries;

use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\LeaveRequestModel;

/**
 * Handles closing expired or active attendance sessions and backfilling
 * missing enrolled students as 'tanpa_keterangan' using server time.
 */
class SessionLifecycleService
{
    public static function closeExpiredSessions(?int $courseId = null): int
    {
        $sessionModel = new AttendanceSessionModel();
        $nowDb        = ServerTime::toDb();

        $builder = $sessionModel
            ->where('status', 'open')
            ->where('expires_at <', $nowDb);

        if ($courseId !== null) {
            $builder->where('course_id', $courseId);
        }

        $expired = $builder->findAll();
        $count   = 0;

        foreach ($expired as $session) {
            $sessionId = (int) $session['id'];
            $sessionModel->update($sessionId, [
                'status'     => 'closed',
                'closed_at'  => $session['expires_at'],
                'updated_at' => $nowDb,
            ]);

            self::finalizeMissingStudents($sessionId, (int) $session['course_id'], $nowDb);
            $count++;
        }

        return $count;
    }

    /**
     * @return array{closed_at: string, finalized_absent_count: int}
     */
    public static function closeSession(int $sessionId): array
    {
        $sessionModel = new AttendanceSessionModel();
        $session      = $sessionModel->find($sessionId);

        if (! $session) {
            throw new \RuntimeException('Session not found.');
        }

        $nowDb = ServerTime::toDb();

        if ($session['status'] !== 'closed') {
            $sessionModel->update($sessionId, [
                'status'     => 'closed',
                'closed_at'  => $nowDb,
                'updated_at' => $nowDb,
            ]);
        }

        $absentCount = self::finalizeMissingStudents($sessionId, (int) $session['course_id'], $nowDb);

        return [
            'closed_at'              => $session['status'] === 'closed' ? ($session['closed_at'] ?? $nowDb) : $nowDb,
            'finalized_absent_count' => $absentCount,
        ];
    }

    public static function finalizeMissingStudents(int $sessionId, int $courseId, ?string $recordedAt = null): int
    {
        $enrollmentModel = new CourseEnrollmentModel();
        $recordModel     = new AttendanceRecordModel();
        $leaveModel      = new LeaveRequestModel();

        $enrollments = $enrollmentModel->where('course_id', $courseId)->findAll();
        if ($enrollments === []) {
            return 0;
        }

        $existingRows = $recordModel->where('session_id', $sessionId)->findAll();
        $existingIds  = [];
        foreach ($existingRows as $row) {
            $existingIds[(int) $row['student_id']] = true;
        }

        // Check if any approved leave exists without a record yet.
        $approvedLeaves = $leaveModel
            ->where('session_id', $sessionId)
            ->where('status', 'approved')
            ->findAll();
        $leaveByStudent = [];
        foreach ($approvedLeaves as $leave) {
            $leaveByStudent[(int) $leave['student_id']] = $leave;
        }

        $nowDb       = $recordedAt ?? ServerTime::toDb();
        $absentCount = 0;

        foreach ($enrollments as $enr) {
            $studentId = (int) $enr['student_id'];
            if (isset($existingIds[$studentId])) {
                continue;
            }

            $status = AttendanceStatus::TANPA_KETERANGAN;
            $note   = 'Tidak melakukan presensi hingga sesi ditutup.';

            if (isset($leaveByStudent[$studentId])) {
                $status = $leaveByStudent[$studentId]['type'];
                $note   = 'Surat ' . $leaveByStudent[$studentId]['type'] . ' disetujui.';
            } else {
                $absentCount++;
            }

            $recordModel->insert([
                'attendance_code'       => AttendanceCodeGenerator::generate(),
                'session_id'            => $sessionId,
                'student_id'            => $studentId,
                'status'                => $status,
                'is_late'               => 0,
                'recorded_at'           => $nowDb,
                'latitude'              => null,
                'longitude'             => null,
                'distance_meters'       => null,
                'gps_accuracy_meters'   => null,
                'face_similarity_score' => null,
                'liveness_passed'       => 0,
                'verification_method'   => isset($leaveByStudent[$studentId]) ? 'LEAVE_APPROVED' : 'MANUAL_LECTURER',
                'is_manual'             => 0,
                'note'                  => $note,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);
        }

        return $absentCount;
    }
}
