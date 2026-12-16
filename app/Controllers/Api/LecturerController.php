<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceCodeGenerator;
use App\Libraries\AttendanceStatus;
use App\Libraries\ServerTime;
use App\Libraries\SessionLifecycleService;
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

class LecturerController extends ApiBaseController
{
    public function classesToday(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId = $this->currentUserId();
        $now        = ServerTime::now();
        $nowDb      = ServerTime::toDb($now);
        $dow        = ServerTime::dayOfWeekIso($now);

        $courses      = (new CourseModel())->where('lecturer_id', $lecturerId)->findAll();
        $todayClasses = [];
        $courseIds    = array_map(static fn (array $c): int => (int) $c['id'], $courses);

        if ($courseIds !== []) {
            $scheduleModel = new CourseScheduleModel();
            $sessionModel  = new AttendanceSessionModel();
            $locationModel = new LocationModel();

            $todaySchedulesByCourse = [];
            foreach ($scheduleModel->whereIn('course_id', $courseIds)->where('day_of_week', $dow)->orderBy('start_time', 'ASC')->findAll() as $sch) {
                $cid = (int) $sch['course_id'];
                if (! isset($todaySchedulesByCourse[$cid])) {
                    $todaySchedulesByCourse[$cid] = $sch;
                }
            }

            $openSessionsByCourse = [];
            foreach ($sessionModel->whereIn('course_id', $courseIds)->where('status', 'open')->where('expires_at >=', $nowDb)->orderBy('id', 'ASC')->findAll() as $sess) {
                $cid = (int) $sess['course_id'];
                if (! isset($openSessionsByCourse[$cid])) {
                    $openSessionsByCourse[$cid] = $sess;
                }
            }

            $locationsById = [];
            foreach ($locationModel->findAll() as $loc) {
                $locationsById[(int) $loc['id']] = $loc;
            }

            foreach ($courses as $course) {
                $courseId    = (int) $course['id'];
                $todaySch    = $todaySchedulesByCourse[$courseId] ?? null;
                $openSession = $openSessionsByCourse[$courseId] ?? null;

                $locationId = $openSession
                    ? (int) $openSession['location_id']
                    : ($todaySch ? (int) $todaySch['location_id'] : (int) ($course['default_location_id'] ?? 0));
                $location = $locationId > 0 ? ($locationsById[$locationId] ?? null) : null;

                $todayClasses[] = [
                    'course_id'       => $courseId,
                    'course_code'     => $course['code'],
                    'course_name'     => $course['name'],
                    'class_name'      => $course['class_name'],
                    'sks'             => (int) $course['sks'],
                    'scheduled_today' => $todaySch !== null,
                    'start_time'      => $todaySch ? substr($todaySch['start_time'], 0, 5) : null,
                    'end_time'        => $todaySch ? substr($todaySch['end_time'], 0, 5) : null,
                    'location'        => $location ? [
                        'id'            => (int) $location['id'],
                        'building_name' => $location['building_name'],
                        'room_name'     => $location['room_name'],
                    ] : null,
                    'session_status'  => $openSession ? 'open' : 'not_opened',
                    'open_session'    => $openSession ? [
                        'session_id'     => (int) $openSession['id'],
                        'meeting_number' => (int) $openSession['meeting_number'],
                        'opened_at'      => $openSession['opened_at'],
                        'expires_at'     => $openSession['expires_at'],
                    ] : null,
                ];
            }
        }

        $pendingLeavesCount = 0;
        if ($courseIds !== []) {
            $pendingLeavesCount = (new LeaveRequestModel())
                ->whereIn('course_id', $courseIds)
                ->where('status', 'pending')
                ->countAllResults();
        }

        return $this->ok([
            'lecturer' => [
                'id'              => $lecturerId,
                'identity_number' => $this->currentUser()['identity_number'] ?? '',
                'full_name'       => $this->currentUser()['full_name'] ?? '',
            ],
            'today_date'           => ServerTime::todayDate($now),
            'day_name'             => ServerTime::indonesianDayName($dow),
            'pending_leaves_count' => $pendingLeavesCount,
            'classes'              => $todayClasses,
        ], 'Daftar kelas dosen berhasil diambil');
    }

    public function locations(): ResponseInterface
    {
        $rows = (new LocationModel())
            ->where('is_active', 1)
            ->orderBy('building_name', 'ASC')
            ->findAll();

        $locations = array_map(static fn (array $l): array => [
            'id'            => (int) $l['id'],
            'code'          => $l['code'],
            'building_name' => $l['building_name'],
            'room_name'     => $l['room_name'],
            'label'         => $l['building_name'] . ' · ' . $l['room_name'],
            'latitude'      => (float) $l['latitude'],
            'longitude'     => (float) $l['longitude'],
            'radius_meters' => (int) $l['radius_meters'],
        ], $rows);

        return $this->ok(['locations' => $locations], 'Daftar lokasi kampus berhasil diambil');
    }

    public function openSession(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId = $this->currentUserId();
        $input      = $this->getInput();

        $courseId   = (int) ($input['course_id'] ?? 0);
        $locationId = (int) ($input['location_id'] ?? 0);
        $duration   = (int) ($input['duration_minutes'] ?? 0);
        $tolerance  = isset($input['on_time_tolerance_minutes']) ? (int) $input['on_time_tolerance_minutes'] : -1;

        if ($courseId <= 0 || $locationId <= 0 || $duration <= 0 || $tolerance < 0 || $tolerance > $duration) {
            return $this->failResponse(
                'Periksa mata kuliah, lokasi, durasi sesi (>0), dan batas tepat waktu (0 <= batas <= durasi).',
                422,
                'VALIDATION_ERROR'
            );
        }

        $course = (new CourseModel())->find($courseId);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Mata kuliah tidak ditemukan atau bukan milik Anda.', 403, 'FORBIDDEN');
        }

        $location = (new LocationModel())->where('id', $locationId)->where('is_active', 1)->first();
        if (! $location) {
            return $this->failResponse('Lokasi gedung/ruang tidak valid.', 404, 'LOCATION_NOT_FOUND');
        }

        $sessionModel   = new AttendanceSessionModel();
        $now            = ServerTime::now();
        $nowDb          = ServerTime::toDb($now);
        $onTimeDeadline = $now->addMinutes($tolerance);
        $expiresAt      = $now->addMinutes($duration);
        $db             = db_connect();
        $sessionId      = 0;
        $meetingNumber  = 1;

        $db->transBegin();
        try {
            $db->query('SELECT id FROM courses WHERE id = ? FOR UPDATE', [$courseId]);

            $existingOpen = $sessionModel
                ->where('course_id', $courseId)
                ->where('status', 'open')
                ->where('expires_at >=', $nowDb)
                ->first();

            if ($existingOpen) {
                $db->transRollback();
                return $this->failResponse(
                    'Masih ada sesi presensi yang sedang terbuka untuk mata kuliah ini.',
                    409,
                    'SESSION_ALREADY_OPEN',
                    ['session_id' => (int) $existingOpen['id']]
                );
            }

            $lastSession   = $sessionModel->where('course_id', $courseId)->orderBy('meeting_number', 'DESC')->first();
            $meetingNumber = $lastSession ? ((int) $lastSession['meeting_number'] + 1) : 1;

            $schedule = (new CourseScheduleModel())
                ->where('course_id', $courseId)
                ->where('day_of_week', ServerTime::dayOfWeekIso($now))
                ->first();

            $sessionId = $sessionModel->insert([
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

        // Notify enrolled students
        $enrollments = (new CourseEnrollmentModel())->where('course_id', $courseId)->findAll();
        $notifRows   = [];
        foreach ($enrollments as $enr) {
            $notifRows[] = [
                'user_id'      => (int) $enr['student_id'],
                'type'         => 'class_started',
                'title'        => 'Kelas dimulai',
                'body'         => sprintf('%s · Pertemuan %d telah dibuka (%d menit).', $course['name'], $meetingNumber, $duration),
                'reference_id' => $sessionId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ];
        }
        if ($notifRows !== []) {
            (new NotificationModel())->insertBatch($notifRows);
        }

        return $this->created([
            'session_id'                => (int) $sessionId,
            'course_id'                 => $courseId,
            'course_name'               => $course['name'],
            'class_name'                => $course['class_name'],
            'meeting_number'            => $meetingNumber,
            'status'                    => 'open',
            'opened_at'                 => $nowDb,
            'on_time_deadline_at'       => ServerTime::toDb($onTimeDeadline),
            'expires_at'                => ServerTime::toDb($expiresAt),
            'duration_minutes'          => $duration,
            'on_time_tolerance_minutes' => $tolerance,
            'location'                  => [
                'id'            => (int) $location['id'],
                'building_name' => $location['building_name'],
                'room_name'     => $location['room_name'],
            ],
        ], 'Sesi presensi berhasil dibuka');
    }

    public function monitor(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $lecturerId = $this->currentUserId();
        $session    = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->failResponse('Sesi presensi tidak ditemukan.', 404, 'SESSION_NOT_FOUND');
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Anda tidak berhak memantau sesi ini.', 403, 'FORBIDDEN');
        }

        $location    = (new LocationModel())->find((int) $session['location_id']);
        $enrollments = (new CourseEnrollmentModel())->where('course_id', (int) $course['id'])->findAll();
        $studentIds  = array_map(static fn (array $e): int => (int) $e['student_id'], $enrollments);

        $recordsByStudent = [];
        foreach ((new AttendanceRecordModel())->where('session_id', $sessionId)->findAll() as $rec) {
            $recordsByStudent[(int) $rec['student_id']] = $rec;
        }

        $counts = [
            'total_students'                 => count($studentIds),
            AttendanceStatus::HADIR          => 0,
            AttendanceStatus::IZIN           => 0,
            AttendanceStatus::SAKIT          => 0,
            AttendanceStatus::TANPA_KETERANGAN => 0,
            'belum'                          => 0,
        ];

        $roster = [];
        if ($studentIds !== []) {
            $users = (new UserModel())
                ->whereIn('id', $studentIds)
                ->orderBy('identity_number', 'ASC')
                ->findAll();

            foreach ($users as $st) {
                $sid = (int) $st['id'];
                $rec = $recordsByStudent[$sid] ?? null;

                if ($rec !== null) {
                    $stStatus = $rec['status'];
                    if (isset($counts[$stStatus])) {
                        $counts[$stStatus]++;
                    }
                    $statusLabel = AttendanceStatus::label($stStatus);
                } else {
                    $stStatus    = 'belum';
                    $statusLabel = 'Belum';
                    $counts['belum']++;
                }

                $roster[] = [
                    'student_id'            => $sid,
                    'identity_number'       => $st['identity_number'],
                    'full_name'             => $st['full_name'],
                    'status'                => $stStatus,
                    'status_label'          => $statusLabel,
                    'is_late'               => $rec ? (bool) $rec['is_late'] : false,
                    'face_similarity_score' => $rec && $rec['face_similarity_score'] !== null ? (float) $rec['face_similarity_score'] : null,
                    'distance_meters'       => $rec && $rec['distance_meters'] !== null ? (float) $rec['distance_meters'] : null,
                    'recorded_at'           => $rec['recorded_at'] ?? null,
                    'is_manual'             => $rec ? (bool) $rec['is_manual'] : false,
                    'note'                  => $rec['note'] ?? null,
                ];
            }
        }

        $now        = ServerTime::now();
        $expiresAt  = ServerTime::parseDb($session['expires_at']);
        $remSeconds = $session['status'] === 'open'
            ? max(0, $expiresAt->getTimestamp() - $now->getTimestamp())
            : 0;

        return $this->ok([
            'session' => [
                'id'                => (int) $session['id'],
                'course_id'         => (int) $course['id'],
                'course_code'       => $course['code'],
                'course_name'       => $course['name'],
                'class_name'        => $course['class_name'],
                'meeting_number'    => (int) $session['meeting_number'],
                'session_date'      => $session['session_date'],
                'status'            => $session['status'],
                'opened_at'         => $session['opened_at'],
                'expires_at'        => $session['expires_at'],
                'closed_at'         => $session['closed_at'],
                'remaining_minutes' => (int) ceil($remSeconds / 60),
                'location'          => $location ? [
                    'building_name' => $location['building_name'],
                    'room_name'     => $location['room_name'],
                ] : null,
            ],
            'summary'  => $counts,
            'students' => $roster,
        ], 'Data monitoring sesi berhasil diambil');
    }

    public function manualAttendance(int $sessionId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $session    = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->failResponse('Sesi presensi tidak ditemukan.', 404, 'SESSION_NOT_FOUND');
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Anda tidak berhak mengubah presensi sesi ini.', 403, 'FORBIDDEN');
        }

        $input     = $this->getInput();
        $studentId = (int) ($input['student_id'] ?? 0);
        $status    = strtolower(trim((string) ($input['status'] ?? '')));
        $reason    = trim((string) ($input['reason'] ?? ''));

        if ($studentId <= 0 || ! AttendanceStatus::isValid($status) || $reason === '') {
            return $this->failResponse(
                'Mahasiswa, status valid (hadir/izin/sakit/tanpa_keterangan), dan alasan wajib diisi.',
                422,
                'VALIDATION_ERROR'
            );
        }

        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', (int) $course['id'])
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->failResponse('Mahasiswa tidak terdaftar pada kelas ini.', 404, 'STUDENT_NOT_ENROLLED');
        }

        $now         = ServerTime::now();
        $nowDb       = ServerTime::toDb($now);
        $recordModel = new AttendanceRecordModel();
        $existing    = $recordModel
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        $previousStatus = $existing['status'] ?? null;
        $isLate         = ($status === AttendanceStatus::HADIR && $nowDb > $session['on_time_deadline_at']) ? 1 : 0;
        $db             = db_connect();
        $recordId       = 0;

        $db->transBegin();
        try {
            if ($existing) {
                $recordId = (int) $existing['id'];
                $recordModel->update($recordId, [
                    'status'     => $status,
                    'is_late'    => $isLate,
                    'is_manual'  => 1,
                    'note'       => $reason,
                    'updated_at' => $nowDb,
                ]);
            } else {
                $recordId = (int) $recordModel->insert([
                    'attendance_code'       => AttendanceCodeGenerator::generate($now),
                    'session_id'            => $sessionId,
                    'student_id'            => $studentId,
                    'status'                => $status,
                    'is_late'               => $isLate,
                    'recorded_at'           => $nowDb,
                    'latitude'              => null,
                    'longitude'             => null,
                    'distance_meters'       => null,
                    'gps_accuracy_meters'   => null,
                    'face_similarity_score' => null,
                    'liveness_passed'       => 0,
                    'is_manual'             => 1,
                    'note'                  => $reason,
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
                'new_status'           => $status,
                'reason'               => $reason,
                'created_at'           => $nowDb,
            ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $this->ok([
            'attendance_record_id' => $recordId,
            'session_id'           => $sessionId,
            'student_id'           => $studentId,
            'previous_status'      => $previousStatus,
            'status'               => $status,
            'status_label'         => AttendanceStatus::label($status),
            'reason'               => $reason,
            'recorded_at'          => $nowDb,
        ], 'Presensi manual berhasil disimpan ke log audit');
    }

    public function closeSession(int $sessionId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $session    = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->failResponse('Sesi presensi tidak ditemukan.', 404, 'SESSION_NOT_FOUND');
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Anda tidak berhak menutup sesi ini.', 403, 'FORBIDDEN');
        }

        $result = SessionLifecycleService::closeSession($sessionId);

        return $this->ok([
            'session_id'             => $sessionId,
            'status'                 => 'closed',
            'closed_at'              => $result['closed_at'],
            'finalized_absent_count' => $result['finalized_absent_count'],
        ], 'Sesi presensi berhasil ditutup');
    }

    public function leaves(): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $db         = db_connect();
        $rows       = $db->table('leave_requests lr')
            ->select('lr.*, u.full_name AS student_name, u.identity_number AS student_nim, c.code AS course_code, c.name AS course_name, c.class_name, s.meeting_number, s.session_date')
            ->join('courses c', 'c.id = lr.course_id')
            ->join('users u', 'u.id = lr.student_id')
            ->join('attendance_sessions s', 's.id = lr.session_id')
            ->where('c.lecturer_id', $lecturerId)
            ->orderBy("FIELD(lr.status, 'pending', 'approved', 'rejected')", '', false)
            ->orderBy('lr.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $pendingCount = 0;
        $items        = [];
        foreach ($rows as $r) {
            if ($r['status'] === 'pending') {
                $pendingCount++;
            }
            $items[] = [
                'id'                       => (int) $r['id'],
                'student_id'               => (int) $r['student_id'],
                'student_nim'              => $r['student_nim'],
                'student_name'             => $r['student_name'],
                'session_id'               => (int) $r['session_id'],
                'course_id'                => (int) $r['course_id'],
                'course_code'              => $r['course_code'],
                'course_name'              => $r['course_name'],
                'class_name'               => $r['class_name'],
                'meeting_number'           => (int) $r['meeting_number'],
                'session_date'             => $r['session_date'],
                'type'                     => $r['type'],
                'reason'                   => $r['reason'],
                'status'                   => $r['status'],
                'has_attachment'           => ! empty($r['attachment_path']),
                'attachment_original_name' => $r['attachment_original_name'],
                'attachment_url'           => ! empty($r['attachment_path']) ? base_url('api/leaves/' . $r['id'] . '/attachment') : null,
                'created_at'               => $r['created_at'],
            ];
        }

        return $this->ok([
            'pending_count' => $pendingCount,
            'leaves'        => $items,
        ], 'Daftar surat izin/sakit berhasil diambil');
    }

    public function leaveDetail(int $leaveId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $db         = db_connect();
        $row        = $db->table('leave_requests lr')
            ->select('lr.*, u.full_name AS student_name, u.identity_number AS student_nim, c.lecturer_id, c.code AS course_code, c.name AS course_name, c.class_name, s.meeting_number, s.session_date')
            ->join('courses c', 'c.id = lr.course_id')
            ->join('users u', 'u.id = lr.student_id')
            ->join('attendance_sessions s', 's.id = lr.session_id')
            ->where('lr.id', $leaveId)
            ->get()
            ->getRowArray();

        if (! $row) {
            return $this->failResponse('Surat tidak ditemukan.', 404, 'LEAVE_NOT_FOUND');
        }

        if ((int) $row['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Anda tidak berhak meninjau surat ini.', 403, 'FORBIDDEN');
        }

        return $this->ok([
            'id'                       => (int) $row['id'],
            'student_id'               => (int) $row['student_id'],
            'student_nim'              => $row['student_nim'],
            'student_name'             => $row['student_name'],
            'session_id'               => (int) $row['session_id'],
            'course_id'                => (int) $row['course_id'],
            'course_code'              => $row['course_code'],
            'course_name'              => $row['course_name'],
            'class_name'               => $row['class_name'],
            'meeting_number'           => (int) $row['meeting_number'],
            'session_date'             => $row['session_date'],
            'type'                     => $row['type'],
            'reason'                   => $row['reason'],
            'status'                   => $row['status'],
            'reviewer_note'            => $row['reviewer_note'],
            'reviewed_at'              => $row['reviewed_at'],
            'has_attachment'           => ! empty($row['attachment_path']),
            'attachment_original_name' => $row['attachment_original_name'],
            'attachment_mime'          => $row['attachment_mime'],
            'attachment_size'          => $row['attachment_size'] !== null ? (int) $row['attachment_size'] : null,
            'attachment_url'           => ! empty($row['attachment_path']) ? base_url('api/leaves/' . $row['id'] . '/attachment') : null,
            'created_at'               => $row['created_at'],
        ], 'Detail surat berhasil diambil');
    }

    public function reviewLeave(int $leaveId): ResponseInterface
    {
        $lecturerId = $this->currentUserId();
        $leaveModel = new LeaveRequestModel();
        $leave      = $leaveModel->find($leaveId);

        if (! $leave) {
            return $this->failResponse('Surat tidak ditemukan.', 404, 'LEAVE_NOT_FOUND');
        }

        $course = (new CourseModel())->find((int) $leave['course_id']);
        if (! $course || (int) $course['lecturer_id'] !== $lecturerId) {
            return $this->failResponse('Anda tidak berhak meninjau surat ini.', 403, 'FORBIDDEN');
        }

        $input    = $this->getInput();
        $decision = strtolower(trim((string) ($input['decision'] ?? '')));
        $note     = trim((string) ($input['note'] ?? ''));

        if ($decision === 'approve') {
            $decision = 'approved';
        } elseif ($decision === 'reject') {
            $decision = 'rejected';
        }

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            return $this->failResponse('Keputusan harus approved atau rejected.', 422, 'VALIDATION_ERROR');
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);
        $db    = db_connect();

        $db->transBegin();
        try {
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
                $recordNote   = 'Surat ' . $targetStatus . ' disetujui dosen.';

                if ($existing) {
                    $recordModel->update((int) $existing['id'], [
                        'status'     => $targetStatus,
                        'is_late'    => 0,
                        'note'       => $recordNote,
                        'updated_at' => $nowDb,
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

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $this->ok([
            'id'            => $leaveId,
            'status'        => $decision,
            'reviewer_note' => $note !== '' ? $note : null,
            'reviewed_at'   => $nowDb,
        ], $decision === 'approved' ? 'Surat disetujui' : 'Surat ditolak');
    }
}
