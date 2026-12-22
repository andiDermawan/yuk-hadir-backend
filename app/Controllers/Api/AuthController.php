<?php

namespace App\Controllers\Api;

use App\Libraries\AuthContext;
use App\Libraries\JwtService;
use App\Libraries\ServerTime;
use App\Models\FaceProfileModel;
use App\Models\PersonalAccessTokenModel;
use App\Models\UserDeviceModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends ApiBaseController
{
    public function login(): ResponseInterface
    {
        $input          = $this->getInput();
        $identityNumber = trim((string) ($input['identity_number'] ?? $input['nim'] ?? ''));
        $password       = (string) ($input['password'] ?? '');
        $deviceId       = trim((string) ($input['device_id'] ?? $this->request->getHeaderLine('X-Device-Id')));
        $deviceName     = trim((string) ($input['device_name'] ?? ''));

        if ($identityNumber === '' || $password === '') {
            return $this->failResponse(
                'NIM/NIDN dan kata sandi wajib diisi.',
                422,
                'VALIDATION_ERROR',
                ['identity_number' => 'NIM/NIDN wajib diisi', 'password' => 'Kata sandi wajib diisi']
            );
        }

        $userModel = new UserModel();
        $user      = $userModel->where('identity_number', $identityNumber)->first();

        if (! $user || ! password_verify($password, $user['password_hash'])) {
            return $this->failResponse('NIM/NIDN atau kata sandi salah.', 401, 'INVALID_CREDENTIALS');
        }

        if ((int) $user['is_active'] !== 1) {
            return $this->failResponse('Akun sedang dinonaktifkan. Hubungi bagian akademik.', 403, 'ACCOUNT_INACTIVE');
        }

        $now   = ServerTime::now();
        $nowDb = ServerTime::toDb($now);

        $deviceName  = mb_substr($deviceName, 0, 150);
        $deviceModel = new UserDeviceModel();
        $boundDevice = null;

        if ($user['role'] === 'student' && $deviceId === '') {
            return $this->failResponse(
                'ID perangkat wajib dikirim untuk login mahasiswa.',
                422,
                'DEVICE_ID_REQUIRED'
            );
        }

        if ($deviceId !== '' && strlen($deviceId) > 128) {
            return $this->failResponse(
                'ID perangkat terlalu panjang (maksimal 128 karakter).',
                422,
                'VALIDATION_ERROR'
            );
        }

        $jwtService = new JwtService();
        $jti        = bin2hex(random_bytes(16));
        $ttl        = $jwtService->getTtl();
        $expiresAt  = ServerTime::toDb($now->addSeconds($ttl));

        $token = $jwtService->encode([
            'sub'       => (int) $user['id'],
            'role'      => $user['role'],
            'jti'       => $jti,
            'device_id' => $deviceId !== '' ? $deviceId : null,
        ], $ttl);

        $db = db_connect();
        $db->transBegin();
        try {
            if ($user['role'] === 'student') {
                // Serialize concurrent logins for this student row
                $db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);

                // Enforce 1:1 rule:
                // 1) Student's active device must match device_id (or bind if none yet).
                // 2) This device_id must not be actively bound to another student.
                $userActiveDevice = $deviceModel
                    ->where('user_id', (int) $user['id'])
                    ->where('is_active', 1)
                    ->first();

                $deviceOwner = $deviceModel
                    ->where('device_id', $deviceId)
                    ->where('is_active', 1)
                    ->first();

                if ($userActiveDevice && $userActiveDevice['device_id'] !== $deviceId) {
                    $db->transRollback();
                    return $this->failResponse(
                        'Akun mahasiswa hanya bisa dipakai di 1 HP aktif. Hubungi bagian akademik untuk reset perangkat.',
                        403,
                        'DEVICE_MISMATCH'
                    );
                }

                if ($deviceOwner && (int) $deviceOwner['user_id'] !== (int) $user['id']) {
                    $db->transRollback();
                    return $this->failResponse(
                        'Perangkat ini sudah terikat dengan akun mahasiswa lain (1 HP untuk 1 mahasiswa).',
                        403,
                        'DEVICE_MISMATCH'
                    );
                }

                if (! $userActiveDevice) {
                    $newDeviceId = $deviceModel->insert([
                        'user_id'     => (int) $user['id'],
                        'device_id'   => $deviceId,
                        'device_name' => $deviceName !== '' ? $deviceName : 'Android Device',
                        'is_active'   => 1,
                        'bound_at'    => $nowDb,
                        'created_at'  => $nowDb,
                        'updated_at'  => $nowDb,
                    ]);
                    if ($newDeviceId === false) {
                        $dbError = $db->error();
                        $db->transRollback();
                        log_message('error', 'AuthController::login failed to persist device binding for user_id={userId}: [{code}] {message}', [
                            'userId'  => (int) $user['id'],
                            'code'    => $dbError['code'] ?? 0,
                            'message' => $dbError['message'] ?? 'unknown',
                        ]);
                        return $this->failResponse('Gagal menyimpan sesi login di server. Silakan coba lagi.', 500, 'SESSION_PERSIST_FAILED');
                    }
                    $boundDevice = $deviceModel->find($newDeviceId);
                    if (! $boundDevice) {
                        $dbError = $db->error();
                        $db->transRollback();
                        log_message('error', 'AuthController::login failed to reload device binding for user_id={userId}: [{code}] {message}', [
                            'userId'  => (int) $user['id'],
                            'code'    => $dbError['code'] ?? 0,
                            'message' => $dbError['message'] ?? 'unknown',
                        ]);
                        return $this->failResponse('Gagal menyimpan sesi login di server. Silakan coba lagi.', 500, 'SESSION_PERSIST_FAILED');
                    }
                } else {
                    if ($deviceName !== '' && $userActiveDevice['device_name'] !== $deviceName) {
                        $deviceUpdated = $deviceModel->update((int) $userActiveDevice['id'], [
                            'device_name' => $deviceName,
                            'updated_at'  => $nowDb,
                        ]);
                        if ($deviceUpdated === false) {
                            $dbError = $db->error();
                            $db->transRollback();
                            log_message('error', 'AuthController::login failed to update device name for user_id={userId}: [{code}] {message}', [
                                'userId'  => (int) $user['id'],
                                'code'    => $dbError['code'] ?? 0,
                                'message' => $dbError['message'] ?? 'unknown',
                            ]);
                            return $this->failResponse('Gagal menyimpan sesi login di server. Silakan coba lagi.', 500, 'SESSION_PERSIST_FAILED');
                        }
                        $userActiveDevice['device_name'] = $deviceName;
                    }
                    $boundDevice = $userActiveDevice;
                }
            }

            $tokenSaved = $db->table('personal_access_tokens')->insert([
                'user_id'    => (int) $user['id'],
                'token_jti'  => $jti,
                'device_id'  => $deviceId !== '' ? $deviceId : null,
                'expires_at' => $expiresAt,
                'created_at' => $nowDb,
            ]);

            if ($tokenSaved === false || $db->transStatus() === false) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'AuthController::login failed to persist session for user_id={userId}: [{code}] {message}', [
                    'userId'  => (int) $user['id'],
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);
                return $this->failResponse('Gagal menyimpan sesi login di server. Silakan coba lagi.', 500, 'SESSION_PERSIST_FAILED');
            }

            if (! $db->transCommit()) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'AuthController::login failed to commit session for user_id={userId}: [{code}] {message}', [
                    'userId'  => (int) $user['id'],
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);
                return $this->failResponse('Gagal menyimpan sesi login di server. Silakan coba lagi.', 500, 'SESSION_PERSIST_FAILED');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $faceProfile = (new FaceProfileModel())->where('user_id', (int) $user['id'])->first();

        return $this->ok([
            'access_token'    => $token,
            'token_type'      => 'Bearer',
            'expires_in'      => $ttl,
            'expires_at'      => $expiresAt,
            'user'            => $this->formatUser($user),
            'device'          => $boundDevice ? [
                'device_id'   => $boundDevice['device_id'],
                'device_name' => $boundDevice['device_name'],
                'is_bound'    => true,
                'bound_at'    => $boundDevice['bound_at'],
            ] : null,
            'face_registered' => $faceProfile !== null && $faceProfile['status'] === 'registered',
            'face_status'     => $faceProfile['status'] ?? 'unregistered',
        ], 'Login berhasil');
    }

    public function logout(): ResponseInterface
    {
        $jti = AuthContext::jti();
        if ($jti !== null) {
            (new PersonalAccessTokenModel())
                ->where('token_jti', $jti)
                ->set(['revoked_at' => ServerTime::toDb()])
                ->update();
        }

        return $this->ok(null, 'Berhasil keluar');
    }

    public function me(): ResponseInterface
    {
        $user        = $this->currentUser();
        $userId      = (int) $user['id'];
        $device      = (new UserDeviceModel())->where('user_id', $userId)->where('is_active', 1)->first();
        $faceProfile = (new FaceProfileModel())->where('user_id', $userId)->first();

        return $this->ok([
            'user'   => $this->formatUser($user),
            'device' => $device ? [
                'device_id'   => $device['device_id'],
                'device_name' => $device['device_name'],
                'is_bound'    => true,
                'bound_at'    => $device['bound_at'],
            ] : null,
            'face' => [
                'status'            => $faceProfile['status'] ?? 'unregistered',
                'is_locked'         => $faceProfile ? (bool) $faceProfile['is_locked'] : false,
                'model_version'     => $faceProfile['model_version'] ?? null,
                'consent_agreed_at' => $faceProfile['consent_agreed_at'] ?? null,
            ],
        ], 'Profil berhasil diambil');
    }

    public function changePassword(): ResponseInterface
    {
        $input   = $this->getInput();
        $current = (string) ($input['current_password'] ?? '');
        $newPass = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['new_password_confirmation'] ?? $newPass);

        if ($current === '' || strlen($newPass) < 8) {
            return $this->failResponse(
                'Kata sandi baru minimal 8 karakter dan kata sandi lama wajib diisi.',
                422,
                'VALIDATION_ERROR'
            );
        }

        if ($newPass !== $confirm) {
            return $this->failResponse('Konfirmasi kata sandi baru tidak cocok.', 422, 'PASSWORD_CONFIRMATION_MISMATCH');
        }

        $user = $this->currentUser();
        if (! password_verify($current, $user['password_hash'])) {
            return $this->failResponse('Kata sandi lama salah.', 400, 'INVALID_CURRENT_PASSWORD');
        }

        $nowDb  = ServerTime::toDb();
        $userId = (int) $user['id'];

        (new UserModel())->update($userId, [
            'password_hash' => password_hash($newPass, PASSWORD_BCRYPT),
            'updated_at'    => $nowDb,
        ]);

        $currentJti   = AuthContext::jti();
        $tokenBuilder = (new PersonalAccessTokenModel())
            ->where('user_id', $userId)
            ->where('revoked_at', null);
        if ($currentJti !== null) {
            $tokenBuilder->where('token_jti !=', $currentJti);
        }
        $tokenBuilder->set(['revoked_at' => $nowDb])->update();

        return $this->ok(null, 'Kata sandi berhasil diperbarui');
    }

    public function updateSettings(): ResponseInterface
    {
        $input = $this->getInput();
        if (! array_key_exists('reminder_enabled', $input)) {
            return $this->failResponse('Field reminder_enabled wajib dikirim.', 422, 'VALIDATION_ERROR');
        }

        $enabled = filter_var($input['reminder_enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            return $this->failResponse('Nilai reminder_enabled harus boolean.', 422, 'VALIDATION_ERROR');
        }

        (new UserModel())->update($this->currentUserId(), [
            'reminder_enabled' => $enabled ? 1 : 0,
            'updated_at'       => ServerTime::toDb(),
        ]);

        return $this->ok(['reminder_enabled' => $enabled], 'Pengaturan berhasil diperbarui');
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function formatUser(array $user): array
    {
        return [
            'id'                    => (int) $user['id'],
            'identity_number'       => $user['identity_number'],
            'role'                  => $user['role'],
            'full_name'             => $user['full_name'],
            'prodi'                 => $user['prodi'],
            'semester_active'       => $user['semester_active'],
            'class_name'            => $user['class_name'],
            'academic_advisor_name' => $user['academic_advisor_name'],
            'reminder_enabled'      => (bool) $user['reminder_enabled'],
        ];
    }
}
