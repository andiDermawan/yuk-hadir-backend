<?php

namespace App\Controllers\Api\V1;

use App\Libraries\AttendanceCodeGenerator;
use App\Libraries\AttendanceStatus;
use App\Libraries\ServerTime;
use App\Libraries\SessionLifecycleService;
use App\Libraries\V1Serializer;
use App\Models\AttendanceAuditLogModel;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\LeaveRequestModel;
use App\Models\LocationModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class LecturerV1Controller extends V1BaseController
{
    public function todayClasses(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId    = $this->currentUserId();
        $lecturer      = $this->currentUser();
        $now           = ServerTime::now();
        $today         = ServerTime::todayDate($now);
        $dow           = ServerTime::dayOfWeekIso($now);

        $courses       = (new CourseModel())->where('lecturer_id', $lecturerId)->orderBy('id', 'ASC')->findAll();
        $scheduleModel = new CourseScheduleModel();
        $sessionModel  = new AttendanceSessionModel();
        $locationModel = new LocationModel();
        $enrollModel   = new CourseEnrollmentModel();

        $classes = [];
        foreach ($courses as $course) {
            $courseId = (int) $course['id'];
            $schedule = $scheduleModel->where('course_id', $courseId)->where('day_of_week', $dow)->first()
                ?? $scheduleModel->where('course_id', $courseId)->orderBy('day_of_week', 'ASC')->first();

            $session = $sessionModel
                ->where('course_id', $courseId)
                ->where('status', 'open')
                ->orderBy('id', 'DESC')
                ->first();

            if (! $session) {
                $session = $sessionModel
                    ->where('course_id', $courseId)
                    ->where('session_date', $today)
                    ->orderBy('id', 'DESC')
                    ->first();
            }

            $defaultLocId    = $schedule ? (int) $schedule['location_id'] : (int) ($course['default_location_id'] ?? 1);
            $defaultLocation = $locationModel->find($defaultLocId) ?: $locationModel->first();
            $sessionLocation = $session ? ($locationModel->find((int) $session['location_id']) ?: $defaultLocation) : null;
            $enrolledCount   = $enrollModel->where('course_id', $courseId)->countAllResults();

            if ($defaultLocation) {
                $classes[] = V1Serializer::todayClass(
                    $course,
                    $lecturer,
                    $defaultLocation,
                    $schedule,
                    $enrolledCount,
                    $session,
                    $sessionLocation,
                    null
                );
            }
        }

        return $this->v1Ok(['classes' => $classes]);
    }

    public function openSession(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId = $this->currentUserId();
        $input      = $this->getInput();

        $courseId   = (int) ($input['class_id'] ?? $input['course_id'] ?? 0);
        $locationId = (int) ($input['location_id'] ?? 0);
        $duration   = (int) ($input['duration_minutes'] ?? 0);
        $tolerance  = isset($input['late_tolerance_minutes'])
            ? (int) $input['late_tolerance_minutes']
            : (isset($input['on_time_tolerance_minutes']) ? (int) $input['on_time_tolerance_minutes'] : -1);

        if ($courseId <= 0 || $locationId <= 0 || $duration <= 0 || $tolerance < 0 || $tolerance > $duration) {
            return $this->v1Error(
                'VALIDATION_ERROR',
                'Periksa kelas, lokasi, durasi sesi (>0), dan toleransi (0 <= toleransi <= durasi).',
                422
            );
        }

        $course = (new CourseModel())->find($courseId);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->v1Error('FORBIDDEN', 'Kelas tidak ditemukan atau bukan milik Anda.', 403);
        }

        $location = (new LocationModel())->where('id', $locationId)->where('is_active', 1)->first();
        if (! $location) {
            return $this->v1Error('NOT_FOUND', 'Lokasi kampus tidak ditemukan.', 404);
        }

        $sessionModel   = new AttendanceSessionModel();
        $now            = ServerTime::now();
        $nowDb          = ServerTime::toDb($now);
        $onTimeDeadline = $now->addMinutes($tolerance);
        $expiresAt      = $now->addMinutes($duration);
        $db             = db_connect();
        $sessionId      = 0;

        $db->transBegin();
        try {
            // Lock course row to prevent double-tap duplicate open sessions
            $db->query('SELECT id FROM courses WHERE id = ? FOR UPDATE', [$courseId]);

            $existingOpen = $sessionModel
                ->where('course_id', $courseId)
                ->where('status', 'open')
                ->where('expires_at >=', $nowDb)
                ->first();

            if ($existingOpen) {
                $db->transRollback();
                return $this->v1Error('SESSION_ALREADY_OPEN', 'Sesi untuk kelas ini masih sedang dibuka.', 409);
            }

            $lastSession   = $sessionModel->where('course_id', $courseId)->orderBy('meeting_number', 'DESC')->first();
            $meetingNumber = $lastSession ? ((int) $lastSession['meeting_number'] + 1) : 1;

            $schedule = (new CourseScheduleModel())
                ->where('course_id', $courseId)
                ->where('day_of_week', ServerTime::dayOfWeekIso($now))
                ->first();

            $sessionId = (int) $sessionModel->insert([
                'course_id'                 => $courseId,
                'schedule_id'               => $schedule ? (int) $schedule['id'] : null,
                'location_id'               => $locationId,
                'meeting_number'            => $meetingNumber,
                'session_date'              => ServerTime::todayDate($now),
                'opened_by'                 => $lecturerId,
                'opened_at'                 => $nowDb,
                'duration_minutes'          => $duration,
                'on_time_tolerance_minutes' => $tolerance,
                'on_time_deadline_at'       => ServerTime::toDb($onTimeDeadline),
                'expires_at'                => ServerTime::toDb($expiresAt),
                'closed_at'                 => null,
                'status'                    => 'open',
                'created_at'                => $nowDb,
                'updated_at'                => $nowDb,
            ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $enrollments = (new CourseEnrollmentModel())->where('course_id', $courseId)->findAll();
        $notifModel  = new NotificationModel();
        foreach ($enrollments as $enr) {
            $notifModel->insert([
                'user_id'      => (int) $enr['student_id'],
                'type'         => 'class_started',
                'title'        => 'Kelas dimulai',
                'body'         => sprintf('%s · Pertemuan %d telah dibuka (%d menit).', $course['name'], $meetingNumber, $duration),
                'reference_id' => $sessionId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);
        }

        $session = $sessionModel->find($sessionId);

        return $this->v1Ok([
            'session' => V1Serializer::session($session, $location),
        ], 201);
    }

    public function closeSession(int $sessionId): ResponseInterface
    {
        $lecturerId   = $this->currentUserId();
        $sessionModel = new AttendanceSessionModel();
        $session      = $sessionModel->find($sessionId);

        if (! $session) {
            return $this->v1Error('NOT_FOUND', 'Sesi presensi tidak ditemukan.', 404);
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak memiliki akses ke sesi ini.', 403);
        }

        SessionLifecycleService::closeSession($sessionId);
        $updated  = $sessionModel->find($sessionId);
        $location = (new LocationModel())->find((int) $updated['location_id']);

        return $this->v1Ok([
            'session' => V1Serializer::session($updated, $location),
        ]);
    }

    public function sessionRoster(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId = $this->currentUserId();
        $session    = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->v1Error('NOT_FOUND', 'Sesi presensi tidak ditemukan.', 404);
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak memiliki akses ke sesi ini.', 403);
        }

        $enrollments = (new CourseEnrollmentModel())->where('course_id', (int) $course['id'])->findAll();
        $studentIds  = array_map(static fn (array $e): int => (int) $e['student_id'], $enrollments);

        $recordsByStudent = [];
        foreach ((new AttendanceRecordModel())->where('session_id', $sessionId)->findAll() as $rec) {
            $recordsByStudent[(int) $rec['student_id']] = $rec;
        }

        $roster = [];
        if ($studentIds !== []) {
            $students = (new UserModel())
                ->whereIn('id', $studentIds)
                ->orderBy('identity_number', 'ASC')
                ->findAll();

            foreach ($students as $st) {
                $sid      = (int) $st['id'];
                $roster[] = V1Serializer::rosterItem($st, $recordsByStudent[$sid] ?? null);
            }
        }

        return $this->v1Ok(['roster' => $roster]);
    }

    public function manualAttend(int $sessionId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $session    = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->v1Error('NOT_FOUND', 'Sesi presensi tidak ditemukan.', 404);
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak memiliki akses ke sesi ini.', 403);
        }

        $input     = $this->getInput();
        $studentId = (int) ($input['student_id'] ?? 0);
        $rawStatus = (string) ($input['status'] ?? '');
        $note      = trim((string) ($input['note'] ?? $input['reason'] ?? ''));

        if ($note === '') {
            return $this->v1Error('NOTE_REQUIRED', 'Alasan presensi manual wajib diisi untuk log audit.', 400);
        }

        $dbStatus = V1Serializer::statusFromFrontend($rawStatus);
        if ($studentId <= 0 || $dbStatus === null) {
            return $this->v1Error('VALIDATION_ERROR', 'Mahasiswa dan status kehadiran harus valid.', 422);
        }

        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', (int) $course['id'])
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->v1Error('NOT_FOUND', 'Mahasiswa tidak terdaftar pada kelas ini.', 404);
        }

        $now         = ServerTime::now();
        $nowDb       = ServerTime::toDb($now);
        $recordModel = new AttendanceRecordModel();
        $existing    = $recordModel
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        $previousStatus = $existing['status'] ?? null;
        $isLate         = strtoupper(trim($rawStatus)) === 'TERLAMBAT' ? 1 : 0;

        if ($existing) {
            $recordId = (int) $existing['id'];
            $recordModel->update($recordId, [
                'status'              => $dbStatus,
                'is_late'             => $isLate,
                'verification_method' => 'MANUAL_LECTURER',
                'is_manual'           => 1,
                'note'                => $note,
                'updated_at'          => $nowDb,
            ]);
        } else {
            $recordId = (int) $recordModel->insert([
                'attendance_code'       => AttendanceCodeGenerator::generate($now),
                'session_id'            => $sessionId,
                'student_id'            => $studentId,
                'status'                => $dbStatus,
                'is_late'               => $isLate,
                'recorded_at'           => $nowDb,
                'latitude'              => null,
                'longitude'             => null,
                'distance_meters'       => null,
                'gps_accuracy_meters'   => null,
                'face_similarity_score' => null,
                'liveness_passed'       => 0,
                'verification_method'   => 'MANUAL_LECTURER',
                'is_manual'             => 1,
                'note'                  => $note,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);
        }

        (new AttendanceAuditLogModel())->insert([
            'attendance_record_id' => $recordId,
            'session_id'           => $sessionId,
            'student_id'           => $studentId,
            'actor_id'             => $lecturerId,
            'previous_status'      => $previousStatus,
            'new_status'           => $dbStatus,
            'reason'               => $note,
            'created_at'           => $nowDb,
        ]);

        $student = (new UserModel())->find($studentId);
        $updated = $recordModel->find($recordId);

        return $this->v1Ok([
            'item' => V1Serializer::rosterItem($student, $updated),
        ]);
    }

    public function leaves(): ResponseInterface
    {
        $lecturerId   = $this->currentUserId();
        $filterStatus = strtolower(trim((string) ($this->request->getGet('status') ?? '')));

        $db      = db_connect();
        $builder = $db->table('leave_requests lr')
            ->select('lr.*, stu.full_name AS student_name, stu.identity_number AS student_nim, rev.full_name AS reviewed_by_name, c.code AS course_code, c.name AS course_name')
            ->join('courses c', 'c.id = lr.course_id')
            ->join('users stu', 'stu.id = lr.student_id')
            ->join('users rev', 'rev.id = lr.reviewed_by', 'left')
            ->where('c.lecturer_id', $lecturerId)
            ->orderBy("FIELD(lr.status, 'pending', 'approved', 'rejected')", '', false)
            ->orderBy('lr.created_at', 'DESC');

        if (in_array($filterStatus, ['pending', 'approved', 'rejected'], true)) {
            $builder->where('lr.status', $filterStatus);
        }

        $rows   = $builder->get()->getResultArray();
        $leaves = array_map(
            static fn (array $r): array => V1Serializer::leaveRequest($r),
            $rows
        );

        return $this->v1Ok(['leaves' => $leaves]);
    }

    public function reviewLeave(int $leaveId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $leaveModel = new LeaveRequestModel();
        $leave      = $leaveModel->find($leaveId);

        if (! $leave) {
            return $this->v1Error('NOT_FOUND', 'Surat izin tidak ditemukan.', 404);
        }

        $course = (new CourseModel())->find((int) $leave['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak berhak meninjau surat ini.', 403);
        }

        $input    = $this->getInput();
        $decision = strtolower(trim((string) ($input['decision'] ?? '')));
        $note     = trim((string) ($input['review_note'] ?? $input['note'] ?? ''));

        if ($decision === 'approve') {
            $decision = 'approved';
        } elseif ($decision === 'reject') {
            $decision = 'rejected';
        }

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            return $this->v1Error('VALIDATION_ERROR', 'Keputusan harus APPROVED atau REJECTED.', 422);
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        $leaveModel->update($leaveId, [
            'status'        => $decision,
            'reviewed_by'   => $lecturerId,
            'reviewer_note' => $note !== '' ? $note : null,
            'reviewed_at'   => $nowDb,
            'updated_at'    => $nowDb,
        ]);

        if ($decision === 'approved') {
            $recordModel = new AttendanceRecordModel();
            $existing    = $recordModel
                ->where('session_id', (int) $leave['session_id'])
                ->where('student_id', (int) $leave['student_id'])
                ->first();

            $targetStatus = $leave['type']; // 'izin' or 'sakit'
            $recordNote   = 'Surat disetujui: ' . ($leave['attachment_original_name'] ?: $targetStatus);

            if ($existing) {
                $recordModel->update((int) $existing['id'], [
                    'status'              => $targetStatus,
                    'is_late'             => 0,
                    'verification_method' => 'LEAVE_APPROVED',
                    'note'                => $recordNote,
                    'updated_at'          => $nowDb,
                ]);
            } else {
                $recordModel->insert([
                    'attendance_code'       => AttendanceCodeGenerator::generate($now),
                    'session_id'            => (int) $leave['session_id'],
                    'student_id'            => (int) $leave['student_id'],
                    'status'                => $targetStatus,
                    'is_late'               => 0,
                    'recorded_at'           => $nowDb,
                    'latitude'              => null,
                    'longitude'             => null,
                    'distance_meters'       => null,
                    'gps_accuracy_meters'   => null,
                    'face_similarity_score' => null,
                    'liveness_passed'       => 0,
                    'verification_method'   => 'LEAVE_APPROVED',
                    'is_manual'             => 0,
                    'note'                  => $recordNote,
                    'created_at'            => $nowDb,
                    'updated_at'            => $nowDb,
                ]);
            }
        }

        (new NotificationModel())->insert([
            'user_id'      => (int) $leave['student_id'],
            'type'         => 'leave_reviewed',
            'title'        => $decision === 'approved' ? 'Surat disetujui' : 'Surat ditolak',
            'body'         => sprintf(
                'Pengajuan %s untuk %s %s.%s',
                $leave['type'],
                $course['name'],
                $decision === 'approved' ? 'disetujui' : 'ditolak',
                $note !== '' ? ' Catatan: ' . $note : ''
            ),
            'reference_id' => $leaveId,
            'is_read'      => 0,
            'created_at'   => $nowDb,
        ]);

        $row = db_connect()->table('leave_requests lr')
            ->select('lr.*, stu.full_name AS student_name, stu.identity_number AS student_nim, rev.full_name AS reviewed_by_name, c.code AS course_code, c.name AS course_name')
            ->join('users stu', 'stu.id = lr.student_id')
            ->join('users rev', 'rev.id = lr.reviewed_by', 'left')
            ->join('courses c', 'c.id = lr.course_id')
            ->where('lr.id', $leaveId)
            ->get()
            ->getRowArray();

        return $this->v1Ok([
            'leave_request' => V1Serializer::leaveRequest($row),
        ]);
    }
}
