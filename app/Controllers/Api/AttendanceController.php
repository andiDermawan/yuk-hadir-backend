<?php

namespace App\Controllers\Api;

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
use App\Models\FaceProfileModel;
use App\Models\LocationModel;
use App\Models\NotificationModel;
use CodeIgniter\HTTP\ResponseInterface;

class AttendanceController extends ApiBaseController
{
    private const LIVENESS_POOL = ['blink', 'turn_left', 'turn_right', 'nod'];

    public function preflight(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $deviceId  = (string) ($this->currentDeviceId() ?? '');
        $input     = $this->getInput();

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session) {
            return $this->failResponse('Sesi presensi tidak ditemukan.', 404, 'SESSION_NOT_FOUND');
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        if ($session['status'] !== 'open' || $session['expires_at'] < $nowDb) {
            return $this->failResponse('Sesi presensi sudah ditutup atau telah berakhir.', 409, 'SESSION_CLOSED');
        }

        $enrolled = (new CourseEnrollmentModel())
            ->where('course_id', (int) $session['course_id'])
            ->where('student_id', $studentId)
            ->first();

        if (! $enrolled) {
            return $this->failResponse('Anda tidak terdaftar di kelas ini.', 403, 'NOT_ENROLLED');
        }

        $existingRecord = (new AttendanceRecordModel())
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        if ($existingRecord) {
            return $this->failResponse('Anda sudah tercatat pada sesi presensi ini.', 409, 'ALREADY_ATTENDED');
        }

        $faceProfile = (new FaceProfileModel())->where('user_id', $studentId)->first();
        if (! $faceProfile || $faceProfile['status'] !== 'registered') {
            return $this->failResponse('Wajah belum terdaftar atau sedang menunggu verifikasi akademik.', 403, 'FACE_NOT_REGISTERED');
        }

        $isMockLocation = filter_var($input['is_mock_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isRooted       = filter_var($input['is_rooted'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($isMockLocation || $isRooted) {
            return $this->failResponse(
                'Perangkat terdeteksi menggunakan Fake GPS atau akses root.',
                403,
                'DEVICE_SECURITY_VIOLATION',
                [
                    'is_mock_location' => $isMockLocation,
                    'is_rooted'        => $isRooted,
                ]
            );
        }

        if (! isset($input['latitude'], $input['longitude']) || ! is_numeric($input['latitude']) || ! is_numeric($input['longitude'])) {
            return $this->failResponse('Koordinat GPS (latitude & longitude) wajib dikirim.', 422, 'GPS_REQUIRED');
        }

        $lat      = (float) $input['latitude'];
        $lng      = (float) $input['longitude'];
        $accuracy = isset($input['gps_accuracy']) && is_numeric($input['gps_accuracy']) ? (float) $input['gps_accuracy'] : null;

        $location = (new LocationModel())->find((int) $session['location_id']);
        if (! $location) {
            return $this->failResponse('Lokasi sesi tidak ditemukan.', 500, 'LOCATION_NOT_FOUND');
        }

        $geo = GeofenceService::isWithinRadius(
            $lat,
            $lng,
            (float) $location['latitude'],
            (float) $location['longitude'],
            (int) $location['radius_meters']
        );

        if (! $geo['inside']) {
            return $this->failResponse(
                sprintf('Kamu di luar area kampus. Jarakmu %.0f m, maksimal %d m.', $geo['distance_meters'], $geo['radius_meters']),
                422,
                'OUTSIDE_RADIUS',
                $geo
            );
        }

        $actions = self::LIVENESS_POOL;
        shuffle($actions);
        $selectedActions = array_slice($actions, 0, 2);

        $ttlSeconds  = max(15, (int) env('attendance.challengeTtlSeconds', 60));
        $maxAttempts = max(1, (int) env('attendance.maxVerifyAttempts', 3));
        $token       = bin2hex(random_bytes(32));
        $expiresAt   = ServerTime::toDb($now->addSeconds($ttlSeconds));

        (new AttendanceChallengeModel())->insert([
            'token'            => $token,
            'session_id'       => $sessionId,
            'student_id'       => $studentId,
            'device_id'        => $deviceId,
            'liveness_actions' => (string) json_encode($selectedActions),
            'attempts_used'    => 0,
            'max_attempts'     => $maxAttempts,
            'expires_at'       => $expiresAt,
            'used_at'          => null,
            'created_at'       => $nowDb,
        ]);

        $course = (new CourseModel())->find((int) $session['course_id']);

        return $this->ok([
            'challenge_token'    => $token,
            'expires_in_seconds' => $ttlSeconds,
            'expires_at'         => $expiresAt,
            'max_attempts'       => $maxAttempts,
            'remaining_attempts' => $maxAttempts,
            'liveness_actions'   => $selectedActions,
            'min_face_similarity' => (float) env('attendance.minFaceSimilarity', 75),
            'geofence'           => [
                'inside'              => true,
                'distance_meters'     => $geo['distance_meters'],
                'radius_meters'       => $geo['radius_meters'],
                'gps_accuracy_meters' => $accuracy,
                'building_name'       => $location['building_name'],
                'room_name'           => $location['room_name'],
            ],
            'session'            => [
                'id'                        => (int) $session['id'],
                'course_name'               => $course['name'] ?? '',
                'meeting_number'            => (int) $session['meeting_number'],
                'opened_at'                 => $session['opened_at'],
                'on_time_deadline_at'       => $session['on_time_deadline_at'],
                'expires_at'                => $session['expires_at'],
            ],
        ], 'Preflight berhasil. Lanjutkan verifikasi wajah di perangkat.');
    }

    public function verifyFailed(int $sessionId): ResponseInterface
    {
        $studentId = $this->currentUserId();
        $input     = $this->getInput();
        $token     = trim((string) ($input['challenge_token'] ?? ''));

        if ($token === '') {
            return $this->failResponse('challenge_token wajib dikirim.', 422, 'VALIDATION_ERROR');
        }

        $challengeModel = new AttendanceChallengeModel();
        $challenge      = $challengeModel
            ->where('token', $token)
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        if (! $challenge) {
            return $this->failResponse('Token challenge tidak ditemukan.', 404, 'CHALLENGE_NOT_FOUND');
        }

        if ($challenge['used_at'] !== null) {
            return $this->failResponse('Token challenge sudah digunakan.', 409, 'CHALLENGE_ALREADY_USED');
        }

        $nowDb = ServerTime::toDb();
        if ($challenge['expires_at'] < $nowDb) {
            return $this->failResponse('Token verifikasi 60 detik telah habis.', 410, 'CHALLENGE_EXPIRED');
        }

        $attemptsUsed = (int) $challenge['attempts_used'] + 1;
        $maxAttempts  = (int) $challenge['max_attempts'];
        $challengeModel->update((int) $challenge['id'], ['attempts_used' => $attemptsUsed]);

        $remaining = max(0, $maxAttempts - $attemptsUsed);
        if ($attemptsUsed >= $maxAttempts) {
            return $this->failResponse(
                'Batas percobaan verifikasi wajah (3x) telah habis. Silakan ulangi preflight.',
                429,
                'MAX_ATTEMPTS_EXCEEDED',
                [
                    'attempts_used'      => $attemptsUsed,
                    'max_attempts'       => $maxAttempts,
                    'remaining_attempts' => 0,
                ]
            );
        }

        return $this->ok([
            'attempts_used'      => $attemptsUsed,
            'max_attempts'       => $maxAttempts,
            'remaining_attempts' => $remaining,
        ], 'Percobaan gagal dicatat');
    }

    public function submit(int $sessionId): ResponseInterface
    {
        SessionLifecycleService::closeExpiredSessions();

        $studentId = $this->currentUserId();
        $boundDev  = (string) ($this->currentDeviceId() ?? '');
        $input     = $this->getInput();

        $token    = trim((string) ($input['challenge_token'] ?? ''));
        $deviceId = trim((string) ($input['device_id'] ?? $this->request->getHeaderLine('X-Device-Id')));

        if ($token === '') {
            return $this->failResponse('challenge_token wajib dikirim.', 422, 'VALIDATION_ERROR');
        }

        if ($deviceId !== '' && $boundDev !== '' && $deviceId !== $boundDev) {
            return $this->failResponse('Perangkat tidak sesuai dengan akun terikat.', 403, 'DEVICE_MISMATCH');
        }

        $challengeModel = new AttendanceChallengeModel();
        $challenge      = $challengeModel
            ->where('token', $token)
            ->where('session_id', $sessionId)
            ->where('student_id', $studentId)
            ->first();

        if (! $challenge) {
            return $this->failResponse('Token challenge tidak valid.', 404, 'CHALLENGE_NOT_FOUND');
        }

        if ($challenge['used_at'] !== null) {
            return $this->failResponse('Token challenge sudah digunakan.', 409, 'CHALLENGE_ALREADY_USED');
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        if ($challenge['expires_at'] < $nowDb) {
            return $this->failResponse('Token verifikasi 60 detik telah kadaluarsa. Ulangi dari halaman presensi.', 410, 'CHALLENGE_EXPIRED');
        }

        if ((int) $challenge['attempts_used'] >= (int) $challenge['max_attempts']) {
            return $this->failResponse('Batas percobaan verifikasi telah habis.', 429, 'MAX_ATTEMPTS_EXCEEDED');
        }

        $session = (new AttendanceSessionModel())->find($sessionId);
        if (! $session || $session['status'] !== 'open' || $session['expires_at'] < $nowDb) {
            return $this->failResponse('Sesi presensi sudah ditutup.', 409, 'SESSION_CLOSED');
        }

        $recordModel = new AttendanceRecordModel();
        if ($recordModel->where('session_id', $sessionId)->where('student_id', $studentId)->first()) {
            return $this->failResponse('Anda sudah tercatat pada sesi ini.', 409, 'ALREADY_ATTENDED');
        }

        $isMockLocation = filter_var($input['is_mock_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isRooted       = filter_var($input['is_rooted'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isMockLocation || $isRooted) {
            return $this->failResponse('Perangkat tidak aman (Fake GPS / Root).', 403, 'DEVICE_SECURITY_VIOLATION');
        }

        if (! isset($input['latitude'], $input['longitude']) || ! is_numeric($input['latitude']) || ! is_numeric($input['longitude'])) {
            return $this->failResponse('Koordinat GPS wajib dikirim.', 422, 'GPS_REQUIRED');
        }

        $lat      = (float) $input['latitude'];
        $lng      = (float) $input['longitude'];
        $accuracy = isset($input['gps_accuracy']) && is_numeric($input['gps_accuracy']) ? (float) $input['gps_accuracy'] : null;

        $location = (new LocationModel())->find((int) $session['location_id']);
        if (! $location) {
            return $this->failResponse('Lokasi sesi tidak ditemukan.', 500, 'LOCATION_NOT_FOUND');
        }

        $geo = GeofenceService::isWithinRadius(
            $lat,
            $lng,
            (float) $location['latitude'],
            (float) $location['longitude'],
            (int) $location['radius_meters']
        );

        if (! $geo['inside']) {
            return $this->failResponse('Posisi GPS Anda berada di luar radius kampus.', 422, 'OUTSIDE_RADIUS', $geo);
        }

        $faceVerified   = filter_var($input['face_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $livenessPassed = filter_var($input['liveness_passed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $similarity     = isset($input['face_similarity_score']) && is_numeric($input['face_similarity_score'])
            ? (float) $input['face_similarity_score']
            : 0.0;
        $normSimilarity = V1Serializer::normalizeSimilarityScore($similarity);
        $minRaw         = (float) env('attendance.minFaceSimilarity', 75);
        $minNormalized  = $minRaw > 1.0 ? ($minRaw / 100.0) : $minRaw;

        $requiredActions  = json_decode((string) $challenge['liveness_actions'], true) ?: [];
        $completedActions = is_array($input['completed_actions'] ?? null) ? $input['completed_actions'] : [];
        $actionsMatch     = array_diff($requiredActions, $completedActions) === [];

        if (! $faceVerified || ! $livenessPassed || ! $actionsMatch || $normSimilarity < $minNormalized) {
            $attemptsUsed = (int) $challenge['attempts_used'] + 1;
            $challengeModel->update((int) $challenge['id'], ['attempts_used' => $attemptsUsed]);
            $remaining = max(0, (int) $challenge['max_attempts'] - $attemptsUsed);

            return $this->failResponse(
                'Verifikasi wajah atau liveness belum lolos.',
                422,
                'FACE_VERIFICATION_FAILED',
                [
                    'attempts_used'       => $attemptsUsed,
                    'remaining_attempts'  => $remaining,
                    'min_face_similarity' => $minNormalized,
                ]
            );
        }

        // Compute is_late based purely on server time, while status stays strictly 'hadir'.
        $isLate         = $nowDb > $session['on_time_deadline_at'] ? 1 : 0;
        $attendanceCode = AttendanceCodeGenerator::generate($now);
        $db             = db_connect();
        $recordId       = 0;

        $db->transBegin();
        try {
            $db->table('attendance_challenges')
                ->where('id', (int) $challenge['id'])
                ->where('used_at', null)
                ->update(['used_at' => $nowDb]);

            if ($db->affectedRows() === 0) {
                $db->transRollback();

                return $this->failResponse('Token challenge sudah digunakan.', 409, 'CHALLENGE_ALREADY_USED');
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
                'face_similarity_score' => $normSimilarity,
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
                return $this->failResponse('Anda sudah tercatat pada sesi ini.', 409, 'ALREADY_ATTENDED');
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

        return $this->created([
            'id'                    => (int) $recordId,
            'attendance_code'       => $attendanceCode,
            'session_id'            => $sessionId,
            'meeting_number'        => (int) $session['meeting_number'],
            'status'                => AttendanceStatus::HADIR,
            'status_label'          => AttendanceStatus::label(AttendanceStatus::HADIR),
            'is_late'               => (bool) $isLate,
            'recorded_at'           => $nowDb,
            'recorded_at_display'   => ServerTime::toDisplayWita($now),
            'distance_meters'       => $geo['distance_meters'],
            'face_similarity_score' => round($similarity, 2),
            'course'                => [
                'id'         => (int) ($course['id'] ?? 0),
                'code'       => $course['code'] ?? '',
                'name'       => $course['name'] ?? '',
                'class_name' => $course['class_name'] ?? '',
            ],
            'location'              => [
                'building_name' => $location['building_name'],
                'room_name'     => $location['room_name'],
            ],
        ], 'Presensi berhasil dicatat');
    }
}
