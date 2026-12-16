<?php

namespace App\Controllers\Api\V1;

use App\Libraries\AttendanceCodeGenerator;
use App\Libraries\AttendanceStatus;
use App\Libraries\GeofenceService;
use App\Libraries\ServerTime;
use App\Libraries\SessionLifecycleService;
use App\Libraries\V1Serializer;
use App\Models\AttendanceChallengeModel;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\FaceProfileModel;
use App\Models\LeaveRequestModel;
use App\Models\LocationModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class StudentV1Controller extends V1BaseController
{
    private const ALLOWED_EXTENSIONS   = ['pdf', 'jpg', 'jpeg', 'png'];
    private const ALLOWED_MIMES        = ['application/pdf', 'image/jpeg', 'image/png'];
    private const MAX_FILE_BYTES       = 5242880; // 5 MB
    private const VALID_LIVENESS_POOL  = ['BLINK', 'SMILE', 'TURN_LEFT', 'TURN_RIGHT', 'NOD'];

    public function todayClasses(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId    = $this->currentUserId();
        $now          = ServerTime::now();
        $today        = ServerTime::todayDate($now);
        $todayDow     = ServerTime::dayOfWeekIso($now);
        $dowParam     = $this->request->getGet('day_of_week');
        $requestedDow = ($dowParam !== null && $dowParam !== '' && is_numeric($dowParam))
            ? max(1, min(7, (int) $dowParam))
            : $todayDow;
        $isToday      = $requestedDow === $todayDow;

        $enrollments = (new CourseEnrollmentModel())
            ->where('student_id', $studentId)
            ->findAll();

        $classes = [];
        if ($enrollments !== []) {
            $db            = db_connect();
            $courseIds     = array_values(array_unique(array_map(static fn (array $e): int => (int) $e['course_id'], $enrollments)));
            $courseModel   = new CourseModel();
            $userModel     = new UserModel();
            $locationModel = new LocationModel();
            $scheduleModel = new CourseScheduleModel();
            $sessionModel  = new AttendanceSessionModel();
            $recordModel   = new AttendanceRecordModel();

            $courses = $courseModel->whereIn('id', $courseIds)->orderBy('id', 'ASC')->findAll();

            $todaySchedulesByCourse    = [];
            $fallbackSchedulesByCourse = [];
            foreach ($scheduleModel->whereIn('course_id', $courseIds)->orderBy('day_of_week', 'ASC')->orderBy('id', 'DESC')->findAll() as $sch) {
                $cid = (int) $sch['course_id'];
                if ((int) $sch['day_of_week'] === $requestedDow && ! isset($todaySchedulesByCourse[$cid])) {
                    $todaySchedulesByCourse[$cid] = $sch;
                }
                if (! isset($fallbackSchedulesByCourse[$cid])) {
                    $fallbackSchedulesByCourse[$cid] = $sch;
                }
            }

            $openSessionsByCourse  = [];
            $todaySessionsByCourse = [];
            $candidateSessions     = $sessionModel
                ->whereIn('course_id', $courseIds)
                ->groupStart()
                    ->where('status', 'open')
                    ->orWhere('session_date', $today)
                ->groupEnd()
                ->orderBy('id', 'DESC')
                ->findAll();
            foreach ($candidateSessions as $sess) {
                $cid = (int) $sess['course_id'];
                if ($sess['status'] === 'open' && ! isset($openSessionsByCourse[$cid])) {
                    $openSessionsByCourse[$cid] = $sess;
                }
                if ($sess['session_date'] === $today && ! isset($todaySessionsByCourse[$cid])) {
                    $todaySessionsByCourse[$cid] = $sess;
                }
            }

            $lecturerIds = array_values(array_unique(array_map(static fn (array $c): int => (int) $c['lecturer_id'], $courses)));
            $lecturersById = [];
            if ($lecturerIds !== []) {
                foreach ($userModel->whereIn('id', $lecturerIds)->findAll() as $lect) {
                    $lecturersById[(int) $lect['id']] = $lect;
                }
            }

            $locations     = $locationModel->orderBy('id', 'ASC')->findAll();
            $locationsById = [];
            $firstLocation = $locations[0] ?? null;
            foreach ($locations as $loc) {
                $locationsById[(int) $loc['id']] = $loc;
            }

            $enrollCountsByCourse = [];
            $enrollCountRows      = $db->table('course_enrollments')
                ->select('course_id, COUNT(*) AS cnt')
                ->whereIn('course_id', $courseIds)
                ->groupBy('course_id')
                ->get()
                ->getResultArray();
            foreach ($enrollCountRows as $row) {
                $enrollCountsByCourse[(int) $row['course_id']] = (int) $row['cnt'];
            }

            $visibleItems      = [];
            $selectedSessionIds = [];
            foreach ($courses as $course) {
                $courseId = (int) $course['id'];
                $schedule = $todaySchedulesByCourse[$courseId] ?? ($isToday ? ($fallbackSchedulesByCourse[$courseId] ?? null) : null);
                $session  = $isToday ? ($openSessionsByCourse[$courseId] ?? ($todaySessionsByCourse[$courseId] ?? null)) : null;

                if (! $isToday && ! isset($todaySchedulesByCourse[$courseId])) {
                    continue;
                }

                // If today has schedules, include courses scheduled today OR having a session today/open
                if ($isToday && $todaySchedulesByCourse !== [] && ! isset($todaySchedulesByCourse[$courseId]) && $session === null) {
                    continue;
                }

                if ($session !== null) {
                    $selectedSessionIds[] = (int) $session['id'];
                }

                $visibleItems[] = [$course, $schedule, $session];
            }

            $myRecordsBySession = [];
            if ($selectedSessionIds !== []) {
                foreach ($recordModel->whereIn('session_id', $selectedSessionIds)->where('student_id', $studentId)->findAll() as $rec) {
                    $myRecordsBySession[(int) $rec['session_id']] = $rec;
                }
            }

            foreach ($visibleItems as [$course, $schedule, $session]) {
                $courseId        = (int) $course['id'];
                $lecturer        = $lecturersById[(int) $course['lecturer_id']] ?? null;
                $defaultLocId    = $schedule ? (int) $schedule['location_id'] : (int) ($course['default_location_id'] ?? 0);
                $defaultLocation = $locationsById[$defaultLocId] ?? $firstLocation;
                $sessionLocation = $session
                    ? ($locationsById[(int) $session['location_id']] ?? $defaultLocation)
                    : null;
                $enrolledCount   = $enrollCountsByCourse[$courseId] ?? 0;
                $myRecord        = $session ? ($myRecordsBySession[(int) $session['id']] ?? null) : null;

                if ($defaultLocation) {
                    $classes[] = V1Serializer::todayClass(
                        $course,
                        $lecturer,
                        $defaultLocation,
                        $schedule,
                        $enrolledCount,
                        $session,
                        $sessionLocation,
                        $myRecord
                    );
                }
            }
        }

        return $this->v1Ok(['classes' => $classes]);
    }

    public function requestChallenge(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $input     = $this->getInput();
        $deviceId  = trim((string) ($input['device_id'] ?? $this->currentDeviceId() ?? ''));

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->v1Error('NOT_FOUND', 'Sesi presensi tidak ditemukan.', 404);
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        if ($session['status'] !== 'open' || $session['expires_at'] < $nowDb) {
            return $this->v1Error('SESSION_CLOSED', 'Sesi presensi sudah ditutup atau melewati batas waktu.', 400);
        }

        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', (int) $session['course_id'])
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak terdaftar pada kelas ini.', 403);
        }

        $already = (new AttendanceRecordModel())
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        if ($already) {
            return $this->v1Error('ALREADY_ATTENDED', 'Kamu sudah melakukan presensi untuk sesi ini.', 409);
        }

        $faceProfile = (new FaceProfileModel())->where('user_id', $studentId)->first();
        if (! $faceProfile || ! in_array($faceProfile['status'], ['registered', 'pending_reregistration'], true)) {
            return $this->v1Error('FACE_NOT_REGISTERED', 'Wajah belum terdaftar.', 403);
        }

        $ttlSeconds  = max(15, (int) env('attendance.challengeTtlSeconds', 60));
        $maxAttempts = max(1, (int) env('attendance.maxVerifyAttempts', 3));
        $token       = bin2hex(random_bytes(32));
        $expiresAt   = $now->addSeconds($ttlSeconds);

        (new AttendanceChallengeModel())->insert([
            'token'            => $token,
            'session_id'       => $sessionId,
            'student_id'       => $studentId,
            'device_id'        => $deviceId,
            'liveness_actions' => (string) json_encode(['BLINK', 'TURN_LEFT']),
            'attempts_used'    => 0,
            'max_attempts'     => $maxAttempts,
            'expires_at'       => ServerTime::toDb($expiresAt),
            'used_at'          => null,
            'created_at'       => $nowDb,
        ]);

        return $this->v1Ok([
            'challenge_token' => $token,
            'expires_at'      => ServerTime::toIso($expiresAt),
        ]);
    }

    public function attendSession(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $boundDev  = (string) ($this->currentDeviceId() ?? '');
        $input     = $this->getInput();

        $challengeToken = trim((string) ($input['challenge_token'] ?? ''));
        $deviceId       = trim((string) ($input['device_id'] ?? $this->request->getHeaderLine('X-Device-Id')));

        if ($deviceId !== '' && $boundDev !== '' && $deviceId !== $boundDev) {
            return $this->v1Error('DEVICE_MISMATCH', 'Perangkat tidak cocok dengan akun terikat.', 403);
        }

        $challengeModel = new AttendanceChallengeModel();
        $challenge      = $challengeModel
            ->where('token', $challengeToken)
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        if (! $challenge || $challenge['used_at'] !== null || $challenge['expires_at'] < $nowDb) {
            return $this->v1Error(
                'CHALLENGE_EXPIRED',
                'Token sesi (60 detik) kadaluarsa atau tidak valid. Silakan ulangi presensi.',
                403
            );
        }

        if ($challenge['device_id'] !== '' && $deviceId !== '' && $challenge['device_id'] !== $deviceId) {
            return $this->v1Error('CHALLENGE_EXPIRED', 'Token tantangan bukan milik perangkat ini.', 403);
        }

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session || $session['status'] !== 'open' || $session['expires_at'] < $nowDb) {
            return $this->v1Error('SESSION_CLOSED', 'Sesi presensi sudah ditutup.', 400);
        }

        $recordModel = new AttendanceRecordModel();
        if ($recordModel->where('session_id', $sessionId)->where('student_id', $studentId)->first()) {
            return $this->v1Error('ALREADY_ATTENDED', 'Kamu sudah melakukan presensi untuk sesi ini.', 409);
        }

        $locResult = $this->validateAttendanceLocation($input, $session);
        if ($locResult instanceof ResponseInterface) {
            return $locResult;
        }
        [$lat, $lng, $accuracy, $geo] = $locResult;

        $bioResult = $this->validateBiometricVerification($input);
        if ($bioResult instanceof ResponseInterface) {
            return $bioResult;
        }
        $normSim = $bioResult;

        // Strict 4-status rule: status is 'hadir'; server time computes 'is_late' metadata.
        $isLate         = $nowDb > $session['on_time_deadline_at'] ? 1 : 0;
        $attendanceCode = AttendanceCodeGenerator::generate($now);
        $db             = db_connect();
        $recordId       = 0;

        $db->transBegin();
        try {
            // Atomically claim the single-use challenge token so concurrent retries cannot reuse it.
            $db->table('attendance_challenges')
                ->where('id', (int) $challenge['id'])
                ->where('used_at', null)
                ->update(['used_at' => $nowDb]);

            if ($db->affectedRows() === 0) {
                $db->transRollback();
                return $this->v1Error(
                    'CHALLENGE_EXPIRED',
                    'Token sesi sudah digunakan atau kadaluarsa. Silakan ulangi presensi.',
                    403
                );
            }

            $recordId = (int) $recordModel->insert([
                'attendance_code'       => $attendanceCode,
                'session_id'            => $sessionId,
                'student_id'            => $studentId,
                'status'                => AttendanceStatus::HADIR,
                'is_late'               => $isLate,
                'recorded_at'           => $nowDb,
                'latitude'              => $lat,
                'longitude'             => $lng,
                'distance_meters'       => $geo['distance_meters'],
                'gps_accuracy_meters'   => $accuracy,
                'face_similarity_score' => $normSim,
                'liveness_passed'       => 1,
                'verification_method'   => 'FACE_BIOMETRIC',
                'is_manual'             => 0,
                'note'                  => null,
                'created_at'            => $nowDb,
                'updated_at'            => $nowDb,
            ]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'duplicate') || str_contains($msg, 'unique')) {
                return $this->v1Error('ALREADY_ATTENDED', 'Kamu sudah melakukan presensi untuk sesi ini.', 409);
            }
            throw $e;
        }

        $course = (new CourseModel())->find((int) $session['course_id']);
        (new NotificationModel())->insert([
            'user_id'      => $studentId,
            'type'         => 'attendance_recorded',
            'title'        => 'Presensi tercatat',
            'body'         => sprintf('%s tercatat Hadir pada %s.', $course['name'] ?? 'Perkuliahan', ServerTime::toDisplayWita($now)),
            'reference_id' => $recordId,
            'is_read'      => 0,
            'created_at'   => $nowDb,
        ]);

        $recordRow = $db->table('attendance_records ar')
            ->select('ar.*, s.meeting_number, c.code AS course_code, c.name AS course_name, l.building_name, l.room_name')
            ->join('attendance_sessions s', 's.id = ar.session_id')
            ->join('courses c', 'c.id = s.course_id')
            ->join('locations l', 'l.id = s.location_id')
            ->where('ar.id', $recordId)
            ->get()
            ->getRowArray();

        return $this->v1Ok([
            'record' => V1Serializer::attendanceRecord($recordRow),
        ], 201);
    }

    public function history(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId   = $this->currentUserId();
        $enrollments = (new CourseEnrollmentModel())->where('student_id', $studentId)->findAll();
        $courseIds   = array_map(static fn (array $e): int => (int) $e['course_id'], $enrollments);

        $db   = db_connect();
        $rows = $db->table('attendance_records ar')
            ->select('ar.*, s.meeting_number, s.course_id, c.code AS course_code, c.name AS course_name, l.building_name, l.room_name')
            ->join('attendance_sessions s', 's.id = ar.session_id')
            ->join('courses c', 'c.id = s.course_id')
            ->join('locations l', 'l.id = s.location_id')
            ->where('ar.student_id', $studentId)
            ->orderBy('ar.recorded_at', 'DESC')
            ->get()
            ->getResultArray();

        $records = array_map(
            static fn (array $r): array => V1Serializer::attendanceRecord($r),
            $rows
        );

        $summaries = [];
        if ($courseIds !== []) {
            $courses = (new CourseModel())->whereIn('id', $courseIds)->orderBy('id', 'ASC')->findAll();

            $meetingCountsByCourse = [];
            $meetingCountRows      = $db->table('attendance_sessions')
                ->select('course_id, COUNT(*) AS cnt')
                ->whereIn('course_id', $courseIds)
                ->groupBy('course_id')
                ->get()
                ->getResultArray();
            foreach ($meetingCountRows as $mc) {
                $meetingCountsByCourse[(int) $mc['course_id']] = (int) $mc['cnt'];
            }

            $statusCountsByCourse = [];
            foreach ($rows as $r) {
                $cid = (int) $r['course_id'];
                if (! isset($statusCountsByCourse[$cid])) {
                    $statusCountsByCourse[$cid] = [
                        'hadir'     => 0,
                        'terlambat' => 0,
                        'sakit'     => 0,
                        'izin'      => 0,
                        'alpa'      => 0,
                    ];
                }
                $isLate = (int) ($r['is_late'] ?? 0) === 1;
                match ($r['status']) {
                    AttendanceStatus::HADIR            => $isLate ? $statusCountsByCourse[$cid]['terlambat']++ : $statusCountsByCourse[$cid]['hadir']++,
                    AttendanceStatus::SAKIT            => $statusCountsByCourse[$cid]['sakit']++,
                    AttendanceStatus::IZIN             => $statusCountsByCourse[$cid]['izin']++,
                    AttendanceStatus::TANPA_KETERANGAN => $statusCountsByCourse[$cid]['alpa']++,
                    default                            => null,
                };
            }

            foreach ($courses as $course) {
                $cid    = (int) $course['id'];
                $counts = $statusCountsByCourse[$cid] ?? [
                    'hadir'     => 0,
                    'terlambat' => 0,
                    'sakit'     => 0,
                    'izin'      => 0,
                    'alpa'      => 0,
                ];

                $summaries[] = [
                    'course_code'     => (string) $course['code'],
                    'course_name'     => (string) $course['name'],
                    'total_meetings'  => $meetingCountsByCourse[$cid] ?? 0,
                    'hadir_count'     => $counts['hadir'],
                    'terlambat_count' => $counts['terlambat'],
                    'sakit_count'     => $counts['sakit'],
                    'izin_count'      => $counts['izin'],
                    'alpa_count'      => $counts['alpa'],
                ];
            }
        }

        return $this->v1Ok([
            'summaries' => $summaries,
            'records'   => $records,
        ]);
    }

    public function leaves(): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $db        = db_connect();
        $rows      = $db->table('leave_requests lr')
            ->select('lr.*, stu.full_name AS student_name, stu.identity_number AS student_nim, rev.full_name AS reviewed_by_name, c.code AS course_code, c.name AS course_name')
            ->join('users stu', 'stu.id = lr.student_id')
            ->join('users rev', 'rev.id = lr.reviewed_by', 'left')
            ->join('courses c', 'c.id = lr.course_id')
            ->where('lr.student_id', $studentId)
            ->orderBy('lr.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $leaves = array_map(
            static fn (array $r): array => V1Serializer::leaveRequest($r),
            $rows
        );

        return $this->v1Ok(['leaves' => $leaves]);
    }

    public function submitLeave(): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $input     = $this->getInput();

        $sessionId = (int) ($input['session_id'] ?? 0);
        $leaveType = strtolower(trim((string) ($input['leave_type'] ?? $input['type'] ?? '')));
        $reason    = trim((string) ($input['reason'] ?? ''));

        if ($sessionId <= 0 || ! in_array($leaveType, ['izin', 'sakit'], true) || $reason === '') {
            return $this->v1Error('VALIDATION_ERROR', 'Sesi kuliah, jenis surat (SAKIT/IZIN), dan alasan wajib diisi.', 422);
        }

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->v1Error('SESSION_NOT_FOUND', 'Sesi kuliah tidak ditemukan.', 404);
        }

        $courseId = (int) $session['course_id'];
        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', $courseId)
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->v1Error('FORBIDDEN', 'Anda tidak terdaftar pada mata kuliah ini.', 403);
        }

        $leaveModel = new LeaveRequestModel();
        $duplicate  = $leaveModel
            ->where('student_id', $studentId)
            ->where('session_id', $sessionId)
            ->whereIn('status', ['pending', 'approved'])
            ->first();

        if ($duplicate) {
            return $this->v1Error('DUPLICATE_LEAVE_REQUEST', 'Pengajuan surat untuk sesi ini sudah ada.', 409);
        }

        $file = $this->request->getFile('attachment');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->v1Error('INVALID_ATTACHMENT', 'Lampiran surat (PDF/JPG/PNG, maks 5 MB) wajib diunggah.', 400);
        }

        if (! $file->isValid()) {
            return $this->v1Error('INVALID_ATTACHMENT', 'File lampiran gagal diunggah.', 400);
        }

        $ext  = strtolower($file->getClientExtension() ?: $file->guessExtension() ?: '');
        $mime = $file->getMimeType();
        $size = (int) $file->getSize();

        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true) || ! in_array($mime, self::ALLOWED_MIMES, true) || $size > self::MAX_FILE_BYTES) {
            return $this->v1Error(
                'INVALID_ATTACHMENT',
                'Lampiran wajib berformat PDF, JPG, atau PNG dengan ukuran maksimal 5 MB.',
                400
            );
        }

        $uploadDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'leaves';
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $newName = $file->getRandomName();
        $file->move($uploadDir, $newName);

        $nowDb      = ServerTime::toDb();
        $leaveId    = (int) $leaveModel->insert([
            'student_id'               => $studentId,
            'session_id'               => $sessionId,
            'course_id'                => $courseId,
            'type'                     => $leaveType,
            'reason'                   => $reason,
            'attachment_path'          => 'uploads/leaves/' . $newName,
            'attachment_original_name' => $file->getClientName(),
            'attachment_mime'          => $mime,
            'attachment_size'          => $size,
            'status'                   => 'pending',
            'created_at'               => $nowDb,
            'updated_at'               => $nowDb,
        ]);

        $course  = (new CourseModel())->find($courseId);
        $student = $this->currentUser();
        if ($course) {
            (new NotificationModel())->insert([
                'user_id'      => (int) $course['lecturer_id'],
                'type'         => 'leave_submitted',
                'title'        => 'Pengajuan surat baru',
                'body'         => sprintf('%s mengajukan surat %s untuk %s.', $student['full_name'] ?? 'Mahasiswa', $leaveType, $course['name']),
                'reference_id' => $leaveId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);
        }

        $row = $this->findLeaveRequestRow($leaveId);

        return $this->v1Ok([
            'leave_request' => V1Serializer::leaveRequest($row ?? []),
        ], 201);
    }

    public function notifications(): ResponseInterface
    {
        $userId = $this->currentUserId();
        $rows   = (new NotificationModel())
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->findAll(50);

        $items = array_map(
            static fn (array $row): array => V1Serializer::notification($row),
            $rows
        );

        return $this->v1Ok(['notifications' => $items]);
    }

    public function readNotification(int $notificationId): ResponseInterface
    {
        $notifModel = new NotificationModel();
        $notif      = $notifModel
            ->where('id', $notificationId)
            ->where('user_id', $this->currentUserId())
            ->first();

        if (! $notif) {
            return $this->v1Error('NOT_FOUND', 'Notifikasi tidak ditemukan.', 404);
        }

        $notifModel->update($notificationId, ['is_read' => 1]);

        return $this->v1Ok([
            'id'      => (string) $notificationId,
            'is_read' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $session
     * @return array{0: float, 1: float, 2: float, 3: array<string, mixed>}|ResponseInterface
     */
    private function validateAttendanceLocation(array $input, array $session): array|ResponseInterface
    {
        $locPayload = is_array($input['location'] ?? null) ? $input['location'] : $input;
        $isRooted   = filter_var($input['is_rooted'] ?? $locPayload['is_rooted'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isRooted) {
            return $this->v1Error(
                'DEVICE_SECURITY_VIOLATION',
                'Perangkat terdeteksi memiliki akses root/jailbreak. Presensi ditolak.',
                403
            );
        }

        $isMockLoc = filter_var($locPayload['is_mock_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isMockLoc) {
            return $this->v1Error(
                'MOCK_LOCATION_DETECTED',
                'Lokasi tiruan (Fake GPS) terdeteksi. Presensi ditolak.',
                403
            );
        }

        if (! isset($locPayload['latitude'], $locPayload['longitude']) || ! is_numeric($locPayload['latitude']) || ! is_numeric($locPayload['longitude'])) {
            return $this->v1Error('GPS_REQUIRED', 'Koordinat GPS wajib dikirim.', 400);
        }

        $lat      = (float) $locPayload['latitude'];
        $lng      = (float) $locPayload['longitude'];
        $accuracy = isset($locPayload['accuracy']) && is_numeric($locPayload['accuracy']) ? (float) $locPayload['accuracy'] : 0.0;

        if ($accuracy > 50.0) {
            return $this->v1Error(
                'POOR_GPS_ACCURACY',
                sprintf('Akurasi GPS terlalu rendah (%.0f m). Harap tunggu hingga akurasi <= 50 m.', $accuracy),
                400
            );
        }

        $location = (new LocationModel())->find((int) $session['location_id']);
        if (! $location) {
            return $this->v1Error('LOCATION_NOT_FOUND', 'Lokasi sesi tidak ditemukan.', 500);
        }

        $geo = GeofenceService::isWithinRadius(
            $lat,
            $lng,
            (float) $location['latitude'],
            (float) $location['longitude'],
            (int) $location['radius_meters']
        );

        if (! $geo['inside']) {
            return $this->v1Error(
                'OUTSIDE_CAMPUS_RADIUS',
                sprintf('Kamu berada di luar radius %s (jarak %.0f m, maks %.0f m).', $location['room_name'], $geo['distance_meters'], (float) $location['radius_meters']),
                403
            );
        }

        return [$lat, $lng, $accuracy, $geo];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function validateBiometricVerification(array $input): float|ResponseInterface
    {
        $livenessPassed = filter_var($input['liveness_passed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rawActions     = is_array($input['liveness_actions'] ?? null) ? $input['liveness_actions'] : [];
        $validActions   = [];
        foreach ($rawActions as $action) {
            if (! is_string($action)) {
                continue;
            }
            $upper = strtoupper(trim($action));
            if (in_array($upper, self::VALID_LIVENESS_POOL, true)) {
                $validActions[$upper] = true;
            }
        }

        if (! $livenessPassed || count($validActions) < 2) {
            return $this->v1Error(
                'LIVENESS_REQUIRED',
                'Tantangan liveness (minimal 2 aksi valid) belum selesai dilakukan.',
                400
            );
        }

        $rawSim        = isset($input['similarity_score']) && is_numeric($input['similarity_score']) ? (float) $input['similarity_score'] : 0.0;
        $normSim       = V1Serializer::normalizeSimilarityScore($rawSim);
        $minSimCfg     = (float) env('attendance.minFaceSimilarity', 75);
        $minNormalized = $minSimCfg > 1.0 ? ($minSimCfg / 100.0) : $minSimCfg;

        if ($normSim < $minNormalized) {
            return $this->v1Error(
                'FACE_MISMATCH',
                'Wajah tidak cocok dengan data biometrik akun Anda.',
                403
            );
        }

        return $normSim;
    }
}
