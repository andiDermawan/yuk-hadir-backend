<?php

namespace App\Controllers\Api;

use App\Libraries\FaceResetService;
use App\Libraries\ServerTime;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\FaceProfileModel;
use App\Models\LocationModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;

/**
 * Academic / Admin operational endpoints referenced by the Flutter UI.
 */
class AdminController extends ApiBaseController
{
    public function resetDevice(int $userId): ResponseInterface
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return $this->failResponse('Pengguna tidak ditemukan.', 404, 'USER_NOT_FOUND');
        }

        $nowDb = ServerTime::toDb();
        $db    = db_connect();

        $db->transBegin();
        try {
            $db->table('user_devices')
                ->where('user_id', $userId)
                ->where('is_active', 1)
                ->update([
                    'is_active'  => 0,
                    'revoked_at' => $nowDb,
                    'revoked_by' => $this->currentUserId(),
                    'updated_at' => $nowDb,
                ]);

            $db->table('personal_access_tokens')
                ->where('user_id', $userId)
                ->where('revoked_at IS NULL', null, false)
                ->update(['revoked_at' => $nowDb]);

            (new NotificationModel())->insert([
                'user_id'      => $userId,
                'type'         => 'device_reset',
                'title'        => 'Perangkat direset',
                'body'         => 'Ikatan perangkat HP Anda telah direset oleh bagian akademik. Silakan login kembali di HP baru.',
                'reference_id' => $userId,
                'is_read'      => 0,
                'created_at'   => $nowDb,
            ]);

            if ($db->transStatus() === false) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'AdminController::resetDevice failed for user_id={userId}: [{code}] {message}', [
                    'userId'  => $userId,
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);

                return $this->failResponse('Gagal mereset perangkat karena kesalahan database. Silakan coba lagi.', 500, 'DEVICE_RESET_FAILED');
            }

            if (! $db->transCommit()) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'AdminController::resetDevice commit failed for user_id={userId}: [{code}] {message}', [
                    'userId'  => $userId,
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);

                return $this->failResponse('Gagal mereset perangkat karena kesalahan database. Silakan coba lagi.', 500, 'DEVICE_RESET_FAILED');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $this->ok(['user_id' => $userId], 'Device binding berhasil direset. Pengguna dapat login dari HP baru.');
    }

    public function resetPassword(int $userId): ResponseInterface
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return $this->failResponse('Pengguna tidak ditemukan.', 404, 'USER_NOT_FOUND');
        }

        $input       = $this->getInput();
        $newPassword = (string) ($input['new_password'] ?? '');
        if (strlen($newPassword) < 8) {
            return $this->failResponse('Kata sandi baru minimal 8 karakter.', 422, 'VALIDATION_ERROR');
        }

        $nowDb = ServerTime::toDb();
        $db    = db_connect();

        $db->transBegin();
        try {
            (new UserModel())->update($userId, [
                'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT),
                'updated_at'    => $nowDb,
            ]);

            $db->table('personal_access_tokens')
                ->where('user_id', $userId)
                ->where('revoked_at IS NULL', null, false)
                ->update(['revoked_at' => $nowDb]);

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $this->ok(['user_id' => $userId], 'Kata sandi pengguna berhasil direset');
    }

    public function listFaceRequests(): ResponseInterface
    {
        $status = trim((string) ($this->request->getGet('status') ?? 'pending_reregistration'));
        $search = trim((string) ($this->request->getGet('q') ?? ''));

        $requests = FaceResetService::listFaceRequests($status, $search);

        return $this->ok(['requests' => $requests], 'Daftar permintaan reset wajah berhasil diambil');
    }

    public function listFaceAuditLogs(): ResponseInterface
    {
        $limit = max(1, min(200, (int) ($this->request->getGet('limit') ?? 50)));

        return $this->ok([
            'logs' => FaceResetService::recentLogs($limit),
        ], 'Log audit reset wajah berhasil diambil');
    }

    public function approveFaceReregistration(int $userId): ResponseInterface
    {
        $input = $this->getInput();
        $note  = isset($input['note']) ? trim((string) $input['note']) : null;

        try {
            $result = FaceResetService::approve($userId, $this->currentUserId(), $note);
        } catch (DomainException $e) {
            return $this->failResponse('Profil wajah tidak ditemukan.', 404, 'FACE_PROFILE_NOT_FOUND');
        }

        return $this->ok($result, 'Permintaan daftar ulang wajah disetujui');
    }

    public function rejectFaceReregistration(int $userId): ResponseInterface
    {
        $input = $this->getInput();
        $note  = trim((string) ($input['note'] ?? $input['reason'] ?? ''));

        if (strlen($note) < 3) {
            return $this->failResponse('Catatan penolakan minimal 3 karakter.', 422, 'VALIDATION_ERROR');
        }

        try {
            $result = FaceResetService::reject($userId, $this->currentUserId(), $note);
        } catch (DomainException $e) {
            if ($e->getMessage() === 'NOT_PENDING') {
                return $this->failResponse(
                    'Pengguna ini tidak memiliki permintaan daftar ulang yang menunggu.',
                    409,
                    'NOT_PENDING'
                );
            }

            return $this->failResponse('Profil wajah tidak ditemukan.', 404, 'FACE_PROFILE_NOT_FOUND');
        }

        return $this->ok($result, 'Permintaan daftar ulang wajah ditolak');
    }

    public function deleteFaceProfile(int $userId): ResponseInterface
    {
        $input = $this->getInput();
        $note  = isset($input['note']) ? trim((string) $input['note']) : null;

        try {
            $result = FaceResetService::deleteBiometric($userId, $this->currentUserId(), $note);
        } catch (DomainException $e) {
            return $this->failResponse('Profil wajah tidak ditemukan.', 404, 'FACE_PROFILE_NOT_FOUND');
        }

        return $this->ok($result, 'Data biometrik wajah berhasil dihapus');
    }

    public function listUsers(): ResponseInterface
    {
        $role    = trim((string) ($this->request->getGet('role') ?? ''));
        $search  = trim((string) ($this->request->getGet('q') ?? ''));
        $db      = db_connect();
        $builder = $db->table('users u')
            ->select('u.*, fp.status AS face_status, fp.is_locked AS face_is_locked, ud.device_id AS bound_device_id')
            ->join('face_profiles fp', 'fp.user_id = u.id', 'left')
            ->join('user_devices ud', 'ud.user_id = u.id AND ud.is_active = 1', 'left')
            ->orderBy('u.id', 'ASC');

        if ($role !== '') {
            $builder->where('u.role', $role);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('u.identity_number', $search)
                ->orLike('u.full_name', $search)
                ->groupEnd();
        }

        $rows  = $builder->get()->getResultArray();
        $users = array_map(static fn (array $u): array => [
            'id'              => (int) $u['id'],
            'identity_number' => $u['identity_number'],
            'role'            => $u['role'],
            'full_name'       => $u['full_name'],
            'email'           => $u['email'],
            'prodi'           => $u['prodi'],
            'semester_active' => $u['semester_active'],
            'class_name'      => $u['class_name'],
            'is_active'       => (bool) $u['is_active'],
            'bound_device_id' => $u['bound_device_id'],
            'face_status'     => $u['face_status'] ?? ($u['role'] === 'student' ? 'unregistered' : null),
            'face_is_locked'  => (bool) ($u['face_is_locked'] ?? false),
        ], $rows);

        return $this->ok(['users' => $users], 'Daftar pengguna berhasil diambil');
    }

    public function createUser(): ResponseInterface
    {
        $input    = $this->getInput();
        $identity = trim((string) ($input['identity_number'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $role     = trim((string) ($input['role'] ?? 'student'));
        $fullName = trim((string) ($input['full_name'] ?? ''));

        if ($identity === '' || strlen($password) < 8 || $fullName === '' || ! in_array($role, ['student', 'lecturer', 'admin'], true)) {
            return $this->failResponse('Data pengguna tidak valid (password min 8 karakter).', 422, 'VALIDATION_ERROR');
        }

        $userModel = new UserModel();
        if ($userModel->where('identity_number', $identity)->first()) {
            return $this->failResponse('NIM/NIDN sudah terdaftar.', 409, 'DUPLICATE_IDENTITY');
        }

        $nowDb  = ServerTime::toDb();
        $userId = $userModel->insert([
            'identity_number'       => $identity,
            'password_hash'         => password_hash($password, PASSWORD_BCRYPT),
            'role'                  => $role,
            'full_name'             => $fullName,
            'prodi'                 => $input['prodi'] ?? null,
            'semester_active'       => $input['semester_active'] ?? null,
            'class_name'            => $input['class_name'] ?? null,
            'academic_advisor_name' => $input['academic_advisor_name'] ?? null,
            'reminder_enabled'      => 1,
            'is_active'             => 1,
            'created_at'            => $nowDb,
            'updated_at'            => $nowDb,
        ]);

        if ($role === 'student') {
            (new FaceProfileModel())->insert([
                'user_id'    => (int) $userId,
                'status'     => 'unregistered',
                'is_locked'  => 0,
                'created_at' => $nowDb,
                'updated_at' => $nowDb,
            ]);
        }

        return $this->created([
            'id'              => (int) $userId,
            'identity_number' => $identity,
            'role'            => $role,
            'full_name'       => $fullName,
        ], 'Pengguna berhasil dibuat');
    }

    public function listLocations(): ResponseInterface
    {
        $rows = (new LocationModel())->orderBy('id', 'ASC')->findAll();

        return $this->ok(['locations' => $rows], 'Daftar lokasi berhasil diambil');
    }

    public function createLocation(): ResponseInterface
    {
        $input    = $this->getInput();
        $code     = trim((string) ($input['code'] ?? ''));
        $building = trim((string) ($input['building_name'] ?? ''));
        $room     = trim((string) ($input['room_name'] ?? ''));
        $lat      = $input['latitude'] ?? null;
        $lng      = $input['longitude'] ?? null;
        $radius   = (int) ($input['radius_meters'] ?? 100);

        if ($code === '' || $building === '' || $room === '' || ! is_numeric($lat) || ! is_numeric($lng) || $radius <= 0) {
            return $this->failResponse('Data lokasi tidak lengkap atau tidak valid.', 422, 'VALIDATION_ERROR');
        }

        $model = new LocationModel();
        if ($model->where('code', $code)->first()) {
            return $this->failResponse('Kode lokasi sudah terdaftar.', 409, 'DUPLICATE_LOCATION');
        }

        $nowDb = ServerTime::toDb();
        $id    = $model->insert([
            'code'          => $code,
            'building_name' => $building,
            'room_name'     => $room,
            'latitude'      => (float) $lat,
            'longitude'     => (float) $lng,
            'radius_meters' => $radius,
            'is_active'     => 1,
            'created_at'    => $nowDb,
            'updated_at'    => $nowDb,
        ]);

        return $this->created($model->find($id), 'Lokasi berhasil dibuat');
    }

    public function listCourses(): ResponseInterface
    {
        $rows = (new CourseModel())->orderBy('id', 'ASC')->findAll();

        return $this->ok(['courses' => $rows], 'Daftar mata kuliah berhasil diambil');
    }

    public function createCourse(): ResponseInterface
    {
        $input      = $this->getInput();
        $code       = trim((string) ($input['code'] ?? ''));
        $name       = trim((string) ($input['name'] ?? ''));
        $className  = trim((string) ($input['class_name'] ?? 'A'));
        $lecturerId = (int) ($input['lecturer_id'] ?? 0);

        if ($code === '' || $name === '' || $lecturerId <= 0) {
            return $this->failResponse('Kode, nama mata kuliah, dan lecturer_id wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        $lecturer = (new UserModel())->where('id', $lecturerId)->where('role', 'lecturer')->first();
        if (! $lecturer) {
            return $this->failResponse('Dosen tidak ditemukan.', 404, 'LECTURER_NOT_FOUND');
        }

        $nowDb = ServerTime::toDb();
        $model = new CourseModel();
        if ($model->where('code', $code)->where('class_name', $className)->first()) {
            return $this->failResponse('Mata kuliah untuk kode dan kelas ini sudah ada.', 409, 'DUPLICATE_COURSE');
        }

        $defaultLocationId = isset($input['default_location_id']) ? (int) $input['default_location_id'] : null;
        if ($defaultLocationId !== null && $defaultLocationId > 0 && ! (new LocationModel())->find($defaultLocationId)) {
            return $this->failResponse('Lokasi default tidak ditemukan.', 404, 'LOCATION_NOT_FOUND');
        }

        $id = $model->insert([
            'code'                   => $code,
            'name'                   => $name,
            'sks'                    => (int) ($input['sks'] ?? 3),
            'class_name'             => $className,
            'semester_label'         => $input['semester_label'] ?? null,
            'lecturer_id'            => $lecturerId,
            'default_location_id'    => ($defaultLocationId !== null && $defaultLocationId > 0) ? $defaultLocationId : null,
            'min_attendance_pct'     => (int) ($input['min_attendance_pct'] ?? 75),
            'total_planned_meetings' => (int) ($input['total_planned_meetings'] ?? 16),
            'created_at'             => $nowDb,
            'updated_at'             => $nowDb,
        ]);

        return $this->created($model->find($id), 'Mata kuliah berhasil dibuat');
    }

    public function enrollStudent(int $courseId): ResponseInterface
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return $this->failResponse('Mata kuliah tidak ditemukan.', 404, 'COURSE_NOT_FOUND');
        }

        $input     = $this->getInput();
        $studentId = (int) ($input['student_id'] ?? 0);
        $student   = (new UserModel())->where('id', $studentId)->where('role', 'student')->first();
        if (! $student) {
            return $this->failResponse('Mahasiswa tidak ditemukan.', 404, 'STUDENT_NOT_FOUND');
        }

        $enrModel = new CourseEnrollmentModel();
        if ($enrModel->where('course_id', $courseId)->where('student_id', $studentId)->first()) {
            return $this->failResponse('Mahasiswa sudah terdaftar pada mata kuliah ini.', 409, 'ALREADY_ENROLLED');
        }

        $id = $enrModel->insert([
            'course_id'  => $courseId,
            'student_id' => $studentId,
            'created_at' => ServerTime::toDb(),
        ]);

        return $this->created(['id' => (int) $id, 'course_id' => $courseId, 'student_id' => $studentId], 'Mahasiswa didaftarkan ke kelas');
    }

    public function createSchedule(int $courseId): ResponseInterface
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return $this->failResponse('Mata kuliah tidak ditemukan.', 404, 'COURSE_NOT_FOUND');
        }

        $input      = $this->getInput();
        $dow        = (int) ($input['day_of_week'] ?? 0);
        $startTime  = trim((string) ($input['start_time'] ?? ''));
        $endTime    = trim((string) ($input['end_time'] ?? ''));
        $locationId = (int) ($input['location_id'] ?? 0);

        if ($dow < 1 || $dow > 7 || $startTime === '' || $endTime === '' || $locationId <= 0) {
            return $this->failResponse('Hari (1-7), jam mulai/selesai, dan location_id wajib diisi.', 422, 'VALIDATION_ERROR');
        }

        if (! (new LocationModel())->find($locationId)) {
            return $this->failResponse('Lokasi tidak ditemukan.', 404, 'LOCATION_NOT_FOUND');
        }

        $nowDb = ServerTime::toDb();
        $model = new CourseScheduleModel();
        $id    = $model->insert([
            'course_id'   => $courseId,
            'day_of_week' => $dow,
            'start_time'  => $startTime,
            'end_time'    => $endTime,
            'location_id' => $locationId,
            'created_at'  => $nowDb,
            'updated_at'  => $nowDb,
        ]);

        return $this->created($model->find($id), 'Jadwal kuliah berhasil ditambahkan');
    }
}
