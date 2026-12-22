<?php

namespace App\Controllers\Admin;

use App\Libraries\ServerTime;
use App\Models\FaceProfileModel;
use App\Models\NotificationModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class UserManagementController extends AdminBaseController
{
    public function index(): string
    {
        $role   = trim((string) ($this->request->getGet('role') ?? ''));
        $search = trim((string) ($this->request->getGet('q') ?? ''));

        $db      = db_connect();
        $builder = $db->table('users u')
            ->select('u.*, fp.status AS face_status, fp.is_locked AS face_is_locked, ud.device_id AS bound_device_id, ud.device_name AS bound_device_name')
            ->join('face_profiles fp', 'fp.user_id = u.id', 'left')
            ->join('user_devices ud', 'ud.user_id = u.id AND ud.is_active = 1', 'left')
            ->orderBy('u.id', 'ASC');

        if (in_array($role, ['student', 'lecturer', 'admin'], true)) {
            $builder->where('u.role', $role);
        } else {
            $role = '';
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('u.identity_number', $search)
                ->orLike('u.full_name', $search)
                ->orLike('u.email', $search)
                ->orLike('ud.device_id', $search)
                ->groupEnd();
        }

        return $this->renderAdmin('admin/users', 'users', 'Manajemen Pengguna & Perangkat', [
            'roleFilter' => $role,
            'search'     => $search,
            'users'      => $builder->get()->getResultArray(),
        ]);
    }

    public function create(): RedirectResponse
    {
        $identity = trim((string) $this->request->getPost('identity_number'));
        $fullName = trim((string) $this->request->getPost('full_name'));
        $email    = trim((string) $this->request->getPost('email'));
        $role     = trim((string) $this->request->getPost('role'));
        $password = (string) $this->request->getPost('password');
        $prodi    = trim((string) $this->request->getPost('prodi'));
        $semInt   = $this->request->getPost('active_semester');
        $classGrp = trim((string) $this->request->getPost('class_name'));
        $advisor  = trim((string) $this->request->getPost('academic_advisor_name'));

        if ($identity === '' || $fullName === '' || strlen($password) < 8 || ! in_array($role, ['student', 'lecturer', 'admin'], true)) {
            return redirect()->back()->with('error', 'NIM/NIDN, nama lengkap, role valid, dan kata sandi minimal 8 karakter wajib diisi.');
        }

        $userModel = new UserModel();
        if ($userModel->where('identity_number', $identity)->first()) {
            return redirect()->back()->with('error', 'NIM/NIDN tersebut sudah terdaftar.');
        }

        $nowDb       = ServerTime::toDb();
        $activeSemNo = is_numeric($semInt) && (int) $semInt > 0 ? (int) $semInt : null;
        $semLabel    = $activeSemNo !== null ? sprintf('%d (2026/2027)', $activeSemNo) : null;

        $userId = (int) $userModel->insert([
            'identity_number'       => $identity,
            'password_hash'         => password_hash($password, PASSWORD_BCRYPT),
            'role'                  => $role,
            'full_name'             => $fullName,
            'email'                 => $email !== '' ? $email : strtolower($identity) . '@yukhadir.ac.id',
            'prodi'                 => $prodi !== '' ? $prodi : null,
            'semester_active'       => $semLabel,
            'active_semester'       => $activeSemNo,
            'class_name'            => $classGrp !== '' ? $classGrp : null,
            'academic_advisor_name' => $advisor !== '' ? $advisor : null,
            'reminder_enabled'      => 1,
            'is_active'             => 1,
            'created_at'            => $nowDb,
            'updated_at'            => $nowDb,
        ]);

        if ($role === 'student') {
            (new FaceProfileModel())->insert([
                'user_id'    => $userId,
                'status'     => 'unregistered',
                'is_locked'  => 0,
                'created_at' => $nowDb,
                'updated_at' => $nowDb,
            ]);
        }

        return redirect()->back()->with('success', 'Pengguna ' . $fullName . ' berhasil ditambahkan.');
    }

    public function resetDevice(int $userId): RedirectResponse
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'Pengguna tidak ditemukan.');
        }

        $nowDb = ServerTime::toDb();
        $db    = db_connect();

        $activeDevices = $db->table('user_devices')
            ->select('id, device_id')
            ->where('user_id', $userId)
            ->where('is_active', 1)
            ->get()
            ->getResultArray();

        $db->transBegin();
        try {
            $db->table('user_devices')
                ->where('user_id', $userId)
                ->where('is_active', 1)
                ->update([
                    'is_active'  => 0,
                    'revoked_at' => $nowDb,
                    'revoked_by' => $this->adminId(),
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
                log_message('error', 'UserManagementController::resetDevice failed for user_id={userId}: [{code}] {message}', [
                    'userId'  => $userId,
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);

                return redirect()->back()->with('error', 'Gagal mereset perangkat karena kesalahan database. Silakan coba lagi.');
            }

            if (! $db->transCommit()) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'UserManagementController::resetDevice commit failed for user_id={userId}: [{code}] {message}', [
                    'userId'  => $userId,
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);

                return redirect()->back()->with('error', 'Gagal mereset perangkat karena kesalahan database. Silakan coba lagi.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $releasedIds = array_values(array_unique(array_filter(array_map(
            static fn (array $d): string => (string) ($d['device_id'] ?? ''),
            $activeDevices
        ))));
        $suffix = $releasedIds !== [] ? ' (' . implode(', ', $releasedIds) . ')' : '';

        return redirect()->back()->with(
            'success',
            'Device binding' . $suffix . ' untuk ' . $user['full_name'] . ' berhasil direset. Jika saat login masih muncul "Perangkat tidak cocok", pastikan HP tersebut tidak sedang terikat pada akun mahasiswa lain di daftar ini.'
        );
    }

    public function resetPassword(int $userId): RedirectResponse
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'Pengguna tidak ditemukan.');
        }

        $newPassword = (string) $this->request->getPost('new_password');
        if (strlen($newPassword) < 8) {
            return redirect()->back()->with('error', 'Kata sandi baru minimal 8 karakter.');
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

        return redirect()->back()->with('success', 'Kata sandi ' . $user['full_name'] . ' berhasil direset.');
    }
}
