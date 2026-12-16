<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceStatus;
use App\Libraries\ServerTime;
use App\Libraries\SessionLifecycleService;
use App\Models\AttendanceRecordModel;
use App\Models\AttendanceSessionModel;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\FaceProfileModel;
use App\Models\LocationModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class StudentController extends ApiBaseController
{
    public function dashboard(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $user      = $this->currentUser();
        $now       = ServerTime::now();
        $nowDb     = ServerTime::toDb($now);
        $today     = ServerTime::todayDate($now);
        $dow       = ServerTime::dayOfWeekIso($now);

        $enrollments = (new CourseEnrollmentModel())
            ->where('student_id', $studentId)
            ->findAll();
        $courseIds = array_map(static fn (array $e): int => (int) $e['course_id'], $enrollments);

        $activeSessions  = [];
        $upcomingToday   = [];
        $recordModel     = new AttendanceRecordModel();
        $sessionModel    = new AttendanceSessionModel();
        $courseModel     = new CourseModel();
        $locationModel   = new LocationModel();
        $scheduleModel   = new CourseScheduleModel();

        if ($courseIds !== []) {
            $coursesById = [];
            foreach ($courseModel->whereIn('id', $courseIds)->findAll() as $c) {
                $coursesById[(int) $c['id']] = $c;
            }

            $locationsById = [];
            foreach ($locationModel->findAll() as $loc) {
                $locationsById[(int) $loc['id']] = $loc;
            }

            $openSessions = $sessionModel
                ->whereIn('course_id', $courseIds)
                ->where('status', 'open')
                ->where('expires_at >=', $nowDb)
                ->orderBy('opened_at', 'DESC')
                ->findAll();

            $recordsBySession = [];
            if ($openSessions !== []) {
                $openSessionIds = array_map(static fn (array $s): int => (int) $s['id'], $openSessions);
                foreach ($recordModel->whereIn('session_id', $openSessionIds)->where('student_id', $studentId)->findAll() as $rec) {
                    $recordsBySession[(int) $rec['session_id']] = $rec;
                }
            }

            foreach ($openSessions as $session) {
                $course   = $coursesById[(int) $session['course_id']] ?? null;
                $location = $locationsById[(int) $session['location_id']] ?? null;
                $record   = $recordsBySession[(int) $session['id']] ?? null;

                $expiresTime = ServerTime::parseDb($session['expires_at']);
                $remSeconds  = max(0, $expiresTime->getTimestamp() - $now->getTimestamp());

                $activeSessions[] = [
                    'session_id'        => (int) $session['id'],
                    'course_id'         => (int) $session['course_id'],
                    'course_code'       => $course['code'] ?? '',
                    'course_name'       => $course['name'] ?? '',
                    'class_name'        => $course['class_name'] ?? '',
                    'meeting_number'    => (int) $session['meeting_number'],
                    'opened_at'         => $session['opened_at'],
                    'expires_at'        => $session['expires_at'],
                    'remaining_minutes' => (int) ceil($remSeconds / 60),
                    'already_attended'  => $record !== null,
                    'attendance_status' => $record['status'] ?? null,
                    'location'          => $location ? $this->formatLocation($location) : null,
                ];
            }

            $schedules = $scheduleModel
                ->whereIn('course_id', $courseIds)
                ->where('day_of_week', $dow)
                ->orderBy('start_time', 'ASC')
                ->findAll();

            $currentTimeStr = $now->format('H:i:s');
            foreach ($schedules as $sch) {
                $course   = $coursesById[(int) $sch['course_id']] ?? null;
                $location = $locationsById[(int) $sch['location_id']] ?? null;

                $upcomingToday[] = [
                    'schedule_id' => (int) $sch['id'],
                    'course_id'   => (int) $sch['course_id'],
                    'course_code' => $course['code'] ?? '',
                    'course_name' => $course['name'] ?? '',
                    'class_name'  => $course['class_name'] ?? '',
                    'start_time'  => substr($sch['start_time'], 0, 5),
                    'end_time'    => substr($sch['end_time'], 0, 5),
                    'is_upcoming' => $sch['end_time'] >= $currentTimeStr,
                    'location'    => $location ? $this->formatLocation($location) : null,
                ];
            }
        }

        // Strict 4-status stats via SQL aggregation
        $stats = [
            AttendanceStatus::HADIR            => 0,
            AttendanceStatus::IZIN             => 0,
            AttendanceStatus::SAKIT            => 0,
            AttendanceStatus::TANPA_KETERANGAN => 0,
        ];

        $statRows = db_connect()->table('attendance_records')
            ->select('status, COUNT(*) AS cnt')
            ->where('student_id', $studentId)
            ->groupBy('status')
            ->get()
            ->getResultArray();
        foreach ($statRows as $sr) {
            if (isset($stats[$sr['status']])) {
                $stats[$sr['status']] = (int) $sr['cnt'];
            }
        }

        $faceProfile = (new FaceProfileModel())->where('user_id', $studentId)->first();
        $unreadNotif = (new NotificationModel())
            ->where('user_id', $studentId)
            ->where('is_read', 0)
            ->countAllResults();

        return $this->ok([
            'student' => [
                'id'              => (int) $user['id'],
                'identity_number' => $user['identity_number'],
                'full_name'       => $user['full_name'],
                'prodi'           => $user['prodi'],
                'semester_active' => $user['semester_active'],
                'class_name'      => $user['class_name'],
            ],
            'face_status' => [
                'status'        => $faceProfile['status'] ?? 'unregistered',
                'is_registered' => $faceProfile !== null && $faceProfile['status'] === 'registered',
                'is_locked'     => $faceProfile ? (bool) $faceProfile['is_locked'] : false,
            ],
            'stats'                       => $stats,
            'active_sessions'             => $activeSessions,
            'today_schedules'             => $upcomingToday,
            'today_date'                  => $today,
            'day_name'                    => ServerTime::indonesianDayName($dow),
            'unread_notifications_count'  => $unreadNotif,
        ], 'Dashboard mahasiswa berhasil diambil');
    }

    public function schedules(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $now       = ServerTime::now();
        $nowDb     = ServerTime::toDb($now);
        $dateParam = trim((string) ($this->request->getGet('date') ?? ''));
        $dowParam  = $this->request->getGet('day_of_week');

        if ($dowParam !== null && $dowParam !== '') {
            $dow = max(1, min(7, (int) $dowParam));
            $targetDate = ServerTime::todayDate($now);
        } elseif ($dateParam !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
            $parsed     = \CodeIgniter\I18n\Time::createFromFormat('Y-m-d', $dateParam, ServerTime::TIMEZONE);
            $dow        = ServerTime::dayOfWeekIso($parsed);
            $targetDate = $dateParam;
        } else {
            $dow        = ServerTime::dayOfWeekIso($now);
            $targetDate = ServerTime::todayDate($now);
        }

        $enrollments = (new CourseEnrollmentModel())
            ->where('student_id', $studentId)
            ->findAll();
        $courseIds = array_map(static fn (array $e): int => (int) $e['course_id'], $enrollments);

        $items = [];
        if ($courseIds !== []) {
            $schedules = (new CourseScheduleModel())
                ->whereIn('course_id', $courseIds)
                ->where('day_of_week', $dow)
                ->orderBy('start_time', 'ASC')
                ->findAll();

            $coursesById = [];
            foreach ((new CourseModel())->whereIn('id', $courseIds)->findAll() as $c) {
                $coursesById[(int) $c['id']] = $c;
            }

            $locationsById = [];
            foreach ((new LocationModel())->findAll() as $loc) {
                $locationsById[(int) $loc['id']] = $loc;
            }

            $openSessionsByCourse = [];
            $openSessions         = (new AttendanceSessionModel())
                ->whereIn('course_id', $courseIds)
                ->where('status', 'open')
                ->where('expires_at >=', $nowDb)
                ->orderBy('id', 'ASC')
                ->findAll();
            foreach ($openSessions as $sess) {
                $cid = (int) $sess['course_id'];
                if (! isset($openSessionsByCourse[$cid])) {
                    $openSessionsByCourse[$cid] = $sess;
                }
            }

            $currentTime = $now->format('H:i:s');
            $isToday     = $targetDate === ServerTime::todayDate($now);

            foreach ($schedules as $sch) {
                $cid      = (int) $sch['course_id'];
                $course   = $coursesById[$cid] ?? null;
                $location = $locationsById[(int) $sch['location_id']] ?? null;
                $openSess = $openSessionsByCourse[$cid] ?? null;

                $scheduleStatus = 'akan_datang';
                if ($openSess !== null) {
                    $scheduleStatus = 'berlangsung';
                } elseif ($isToday && $sch['end_time'] < $currentTime) {
                    $scheduleStatus = 'selesai';
                } elseif ($isToday && $sch['start_time'] <= $currentTime && $sch['end_time'] >= $currentTime) {
                    $scheduleStatus = 'berlangsung';
                }

                $items[] = [
                    'schedule_id'     => (int) $sch['id'],
                    'course_id'       => $cid,
                    'course_code'     => $course['code'] ?? '',
                    'course_name'     => $course['name'] ?? '',
                    'class_name'      => $course['class_name'] ?? '',
                    'sks'             => (int) ($course['sks'] ?? 0),
                    'day_of_week'     => (int) $sch['day_of_week'],
                    'day_name'        => ServerTime::indonesianDayName((int) $sch['day_of_week']),
                    'start_time'      => substr($sch['start_time'], 0, 5),
                    'end_time'        => substr($sch['end_time'], 0, 5),
                    'status'          => $scheduleStatus,
                    'open_session_id' => $openSess ? (int) $openSess['id'] : null,
                    'location'        => $location ? $this->formatLocation($location) : null,
                ];
            }
        }

        return $this->ok([
            'date'        => $targetDate,
            'day_of_week' => $dow,
            'day_name'    => ServerTime::indonesianDayName($dow),
            'schedules'   => $items,
        ], 'Jadwal kuliah berhasil diambil');
    }

    public function courseDetail(int $courseId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions($courseId);

        $studentId  = $this->currentUserId();
        $enrolled   = (new CourseEnrollmentModel())
            ->where('course_id', $courseId)
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->failResponse('Anda tidak terdaftar pada mata kuliah ini.', 403, 'NOT_ENROLLED');
        }

        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return $this->failResponse('Mata kuliah tidak ditemukan.', 404, 'COURSE_NOT_FOUND');
        }

        $lecturer = (new UserModel())->find((int) $course['lecturer_id']);
        $location = $course['default_location_id']
            ? (new LocationModel())->find((int) $course['default_location_id'])
            : null;

        $schedules = (new CourseScheduleModel())
            ->where('course_id', $courseId)
            ->orderBy('day_of_week', 'ASC')
            ->findAll();

        $formattedSchedules = [];
        foreach ($schedules as $sch) {
            $formattedSchedules[] = [
                'id'          => (int) $sch['id'],
                'day_of_week' => (int) $sch['day_of_week'],
                'day_name'    => ServerTime::indonesianDayName((int) $sch['day_of_week']),
                'start_time'  => substr($sch['start_time'], 0, 5),
                'end_time'    => substr($sch['end_time'], 0, 5),
            ];
        }

        $sessionModel  = new AttendanceSessionModel();
        $allSessions   = $sessionModel->where('course_id', $courseId)->findAll();
        $sessionIds    = array_map(static fn (array $s): int => (int) $s['id'], $allSessions);
        $totalSessions = count($allSessions);

        $hadirCount = 0;
        if ($sessionIds !== []) {
            $hadirCount = (new AttendanceRecordModel())
                ->where('student_id', $studentId)
                ->whereIn('session_id', $sessionIds)
                ->where('status', AttendanceStatus::HADIR)
                ->countAllResults();
        }

        $pct = $totalSessions > 0 ? round(($hadirCount / $totalSessions) * 100, 1) : 100.0;

        $nowDb       = ServerTime::toDb();
        $openSession = $sessionModel
            ->where('course_id', $courseId)
            ->where('status', 'open')
            ->where('expires_at >=', $nowDb)
            ->first();

        return $this->ok([
            'course' => [
                'id'                     => (int) $course['id'],
                'code'                   => $course['code'],
                'name'                   => $course['name'],
                'sks'                    => (int) $course['sks'],
                'class_name'             => $course['class_name'],
                'semester_label'         => $course['semester_label'],
                'lecturer_name'          => $lecturer['full_name'] ?? '-',
                'min_attendance_pct'     => (int) $course['min_attendance_pct'],
                'total_planned_meetings' => (int) $course['total_planned_meetings'],
            ],
            'location'  => $location ? $this->formatLocation($location) : null,
            'schedules' => $formattedSchedules,
            'attendance_progress' => [
                'attended_count'     => $hadirCount,
                'total_sessions'     => $totalSessions,
                'percentage'         => $pct,
                'min_attendance_pct' => (int) $course['min_attendance_pct'],
                'meets_minimum'      => $pct >= (int) $course['min_attendance_pct'],
            ],
            'open_session' => $openSession ? [
                'session_id'     => (int) $openSession['id'],
                'meeting_number' => (int) $openSession['meeting_number'],
                'opened_at'      => $openSession['opened_at'],
                'expires_at'     => $openSession['expires_at'],
            ] : null,
        ], 'Detail perkuliahan berhasil diambil');
    }

    public function attendances(): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $status    = strtolower(trim((string) ($this->request->getGet('status') ?? 'all')));
        $courseId  = $this->request->getGet('course_id');

        if ($status !== '' && $status !== 'all' && ! AttendanceStatus::isValid($status)) {
            return $this->failResponse(
                'Filter status tidak valid. Gunakan: all, hadir, izin, sakit, atau tanpa_keterangan.',
                422,
                'INVALID_STATUS'
            );
        }

        $db      = db_connect();
        $builder = $db->table('attendance_records ar')
            ->select('ar.*, s.meeting_number, s.session_date, s.course_id, s.location_id, c.code AS course_code, c.name AS course_name, c.class_name, l.building_name, l.room_name')
            ->join('attendance_sessions s', 's.id = ar.session_id')
            ->join('courses c', 'c.id = s.course_id')
            ->join('locations l', 'l.id = s.location_id')
            ->where('ar.student_id', $studentId)
            ->orderBy('ar.recorded_at', 'DESC');

        if ($status !== '' && $status !== 'all') {
            $builder->where('ar.status', $status);
        }

        if ($courseId !== null && $courseId !== '') {
            $builder->where('s.course_id', (int) $courseId);
        }

        $rows  = $builder->get()->getResultArray();
        $items = [];
        foreach ($rows as $row) {
            $recTime = ServerTime::parseDb($row['recorded_at']);
            $items[] = [
                'id'                    => (int) $row['id'],
                'attendance_code'       => $row['attendance_code'],
                'session_id'            => (int) $row['session_id'],
                'course_id'             => (int) $row['course_id'],
                'course_code'           => $row['course_code'],
                'course_name'           => $row['course_name'],
                'class_name'            => $row['class_name'],
                'meeting_number'        => (int) $row['meeting_number'],
                'session_date'          => $row['session_date'],
                'status'                => $row['status'],
                'status_label'          => AttendanceStatus::label($row['status']),
                'is_late'               => (bool) $row['is_late'],
                'recorded_at'           => $row['recorded_at'],
                'recorded_at_display'   => ServerTime::toDisplayWita($recTime),
                'location_label'        => $row['building_name'] . ' · ' . $row['room_name'],
                'distance_meters'       => $row['distance_meters'] !== null ? (float) $row['distance_meters'] : null,
                'face_similarity_score' => $row['face_similarity_score'] !== null ? (float) $row['face_similarity_score'] : null,
            ];
        }

        return $this->ok([
            'filter'  => $status === '' ? 'all' : $status,
            'records' => $items,
        ], 'Riwayat presensi berhasil diambil');
    }

    public function attendanceDetail(int $attendanceId): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $db        = db_connect();
        $row       = $db->table('attendance_records ar')
            ->select('ar.*, s.meeting_number, s.session_date, s.course_id, c.code AS course_code, c.name AS course_name, c.class_name, l.building_name, l.room_name, l.radius_meters')
            ->join('attendance_sessions s', 's.id = ar.session_id')
            ->join('courses c', 'c.id = s.course_id')
            ->join('locations l', 'l.id = s.location_id')
            ->where('ar.id', $attendanceId)
            ->where('ar.student_id', $studentId)
            ->get()
            ->getRowArray();

        if (! $row) {
            return $this->failResponse('Detail presensi tidak ditemukan.', 404, 'ATTENDANCE_NOT_FOUND');
        }

        $recTime = ServerTime::parseDb($row['recorded_at']);

        return $this->ok([
            'id'                    => (int) $row['id'],
            'attendance_code'       => $row['attendance_code'],
            'session_id'            => (int) $row['session_id'],
            'meeting_number'        => (int) $row['meeting_number'],
            'session_date'          => $row['session_date'],
            'course'                => [
                'id'         => (int) $row['course_id'],
                'code'       => $row['course_code'],
                'name'       => $row['course_name'],
                'class_name' => $row['class_name'],
            ],
            'location'              => [
                'building_name' => $row['building_name'],
                'room_name'     => $row['room_name'],
                'radius_meters' => (int) $row['radius_meters'],
            ],
            'status'                => $row['status'],
            'status_label'          => AttendanceStatus::label($row['status']),
            'is_late'               => (bool) $row['is_late'],
            'recorded_at'           => $row['recorded_at'],
            'recorded_at_display'   => ServerTime::toDisplayWita($recTime),
            'distance_meters'       => $row['distance_meters'] !== null ? (float) $row['distance_meters'] : null,
            'gps_accuracy_meters'   => $row['gps_accuracy_meters'] !== null ? (float) $row['gps_accuracy_meters'] : null,
            'face_similarity_score' => $row['face_similarity_score'] !== null ? (float) $row['face_similarity_score'] : null,
            'liveness_passed'       => (bool) $row['liveness_passed'],
            'is_manual'             => (bool) $row['is_manual'],
            'note'                  => $row['note'],
        ], 'Detail presensi berhasil diambil');
    }

    public function notifications(): ResponseInterface
    {
        $items = (new NotificationModel())
            ->where('user_id', $this->currentUserId())
            ->orderBy('created_at', 'DESC')
            ->findAll(50);

        $formatted = array_map(static fn (array $n): array => [
            'id'           => (int) $n['id'],
            'type'         => $n['type'],
            'title'        => $n['title'],
            'body'         => $n['body'],
            'reference_id' => $n['reference_id'] !== null ? (int) $n['reference_id'] : null,
            'is_read'      => (bool) $n['is_read'],
            'created_at'   => $n['created_at'],
        ], $items);

        return $this->ok(['notifications' => $formatted], 'Notifikasi berhasil diambil');
    }

    public function readNotification(int $notificationId): ResponseInterface
    {
        $notifModel = new NotificationModel();
        $notif      = $notifModel
            ->where('id', $notificationId)
            ->where('user_id', $this->currentUserId())
            ->first();

        if (! $notif) {
            return $this->failResponse('Notifikasi tidak ditemukan.', 404, 'NOTIFICATION_NOT_FOUND');
        }

        $notifModel->update($notificationId, ['is_read' => 1]);

        return $this->ok(['id' => $notificationId, 'is_read' => true], 'Notifikasi ditandai sudah dibaca');
    }

    /**
     * @param array<string, mixed> $location
     * @return array<string, mixed>
     */
    private function formatLocation(array $location): array
    {
        return [
            'id'            => (int) $location['id'],
            'code'          => $location['code'],
            'building_name' => $location['building_name'],
            'room_name'     => $location['room_name'],
            'latitude'      => (float) $location['latitude'],
            'longitude'     => (float) $location['longitude'],
            'radius_meters' => (int) $location['radius_meters'],
        ];
    }
}
