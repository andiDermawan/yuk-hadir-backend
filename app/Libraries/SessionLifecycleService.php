<?php

namespace App\Libraries;

use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\LeaveRequestModel;

/**
 * Handles closing expired or active attendance sessions and backfilling
 * missing enrolled students as 'tanpa_keterangan' using server time.
 * Uses atomic conditional updates and insert-ignore so parallel requests
 * never fail with duplicate-key errors.
 */
class SessionLifecycleService
{
    public static function closeExpiredSessions(?int $courseId = null): int
    {
        $sessionModel = new AttendanceSessionModel();
        $db           = db_connect();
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

            $db->table('attendance_sessions')
                ->where('id', $sessionId)
                ->where('status', 'open')
                ->update([
                    'status'     => 'closed',
                    'closed_at'  => $session['expires_at'],
                    'updated_at' => $nowDb,
                ]);

            // Only the worker that won the atomic status transition backfills missing students.
            if ($db->affectedRows() === 0) {
                continue;
            }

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
        $db           = db_connect();
        $sessionModel = new AttendanceSessionModel();
        $session      = $sessionModel->find($sessionId);

        if (! $session) {
            throw new \RuntimeException('Session not found.');
        }

        $nowDb       = ServerTime::toDb();
        $absentCount = 0;

        $db->transBegin();
        try {
            $db->table('attendance_sessions')
                ->where('id', $sessionId)
                ->where('status !=', 'closed')
                ->update([
                    'status'     => 'closed',
                    'closed_at'  => $nowDb,
                    'updated_at' => $nowDb,
                ]);

            $absentCount = self::finalizeMissingStudents($sessionId, (int) $session['course_id'], $nowDb);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'closed_at'              => $session['status'] === 'closed' ? ($session['closed_at'] ?? $nowDb) : $nowDb,
            'finalized_absent_count' => $absentCount,
        ];
    }

    public static function finalizeMissingStudents(int $sessionId, int $courseId, ?string $recordedAt = null): int
    {
        $db              = db_connect();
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

            $status  = AttendanceStatus::TANPA_KETERANGAN;
            $note    = 'Tidak melakukan presensi hingga sesi ditutup.';
            $isLeave = isset($leaveByStudent[$studentId]);

            if ($isLeave) {
                $status = $leaveByStudent[$studentId]['type'];
                $note   = 'Surat ' . $leaveByStudent[$studentId]['type'] . ' disetujui.';
            }

            $db->table('attendance_records')->ignore(true)->insert([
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
                'verification_method'   => $isLeave ? 'LEAVE_APPROVED' : 'MANUAL_LECTURER',
                'is_manual'             => 0,
                'note'                  => $note,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);

            if (! $isLeave && $db->affectedRows() > 0) {
                $absentCount++;
            }
        }

        return $absentCount;
    }
}
