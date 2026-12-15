<?php

namespace App\Controllers\Api;

use App\Libraries\ServerTime;
use App\Models\CourseEnrollmentModel;
use App\Models\CourseModel;
use App\Models\CourseScheduleModel;
use App\Models\FaceProfileModel;
use App\Models\LocationModel;
use App\Models\PersonalAccessTokenModel;
use App\Models\UserDeviceModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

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

        (new UserDeviceModel())
            ->where('user_id', $userId)
            ->where('is_active', 1)
            ->set([
                'is_active'  => 0,
                'revoked_at' => $nowDb,
                'revoked_by' => $this->currentUserId(),
                'updated_at' => $nowDb,
            ])
            ->update();

        (new PersonalAccessTokenModel())
            ->where('user_id', $userId)
            ->where('revoked_at', null)
            ->set(['revoked_at' => $nowDb])
            ->update();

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
        (new UserModel())->update($userId, [
            'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT),
            'updated_at'    => $nowDb,
        ]);

        (new PersonalAccessTokenModel())
            ->where('user_id', $userId)
            ->where('revoked_at', null)
            ->set(['revoked_at' => $nowDb])
            ->update();

        return $this->ok(['user_id' => $userId], 'Kata sandi pengguna berhasil direset');
    }

    public function approveFaceReregistration(int $userId): ResponseInterface
    {
        $faceModel = new FaceProfileModel();
        $profile   = $faceModel->where('user_id', $userId)->first();
        if (! $profile) {
            return $this->failResponse('Profil wajah tidak ditemukan.', 404, 'FACE_PROFILE_NOT_FOUND');
        }

        $nowDb = ServerTime::toDb();
        $faceModel->update((int) $profile['id'], [
            'status'      => 'unregistered',
            'is_locked'   => 0,
            'approved_by' => $this->currentUserId(),
            'approved_at' => $nowDb,
            'updated_at'  => $nowDb,
        ]);

        return $this->ok([
            'user_id'     => $userId,
            'status'      => 'unregistered',
            'is_locked'   => false,
            'approved_at' => $nowDb,
        ], 'Permintaan daftar ulang wajah disetujui');
    }

    public function deleteFaceProfile(int $userId): ResponseInterface
    {
        $faceModel = new FaceProfileModel();
        $profile   = $faceModel->where('user_id', $userId)->first();
        if (! $profile) {
            return $this->failResponse('Profil wajah tidak ditemukan.', 404, 'FACE_PROFILE_NOT_FOUND');
        }

        $nowDb = ServerTime::toDb();
        $faceModel->update((int) $profile['id'], [
            'status'              => 'deleted',
            'is_locked'           => 0,
            'face_template_hash'  => null,
            'embedding_encrypted' => null,
            'model_version'       => null,
            'approved_by'         => $this->currentUserId(),
            'approved_at'         => $nowDb,
            'updated_at'          => $nowDb,
        ]);

        return $this->ok(['user_id' => $userId, 'status' => 'deleted'], 'Data biometrik wajah berhasil dihapus');
    }

    public function listUsers(): ResponseInterface
    {
        $role  = trim((string) ($this->request->getGet('role') ?? ''));
        $model = new UserModel();
        if ($role !== '') {
            $model->where('role', $role);
        }

        $rows = $model->orderBy('id', 'ASC')->findAll();
        $users = array_map(static fn (array $u): array => [
            'id'              => (int) $u['id'],
            'identity_number' => $u['identity_number'],
            'role'            => $u['role'],
            'full_name'       => $u['full_name'],
            'prodi'           => $u['prodi'],
            'semester_active' => $u['semester_active'],
            'class_name'      => $u['class_name'],
            'is_active'       => (bool) $u['is_active'],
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
        $id    = $model->insert([
            'code'                   => $code,
            'name'                   => $name,
            'sks'                    => (int) ($input['sks'] ?? 3),
            'class_name'             => $className,
            'semester_label'         => $input['semester_label'] ?? null,
            'lecturer_id'            => $lecturerId,
            'default_location_id'    => isset($input['default_location_id']) ? (int) $input['default_location_id'] : null,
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
