<?php

namespace App\Controllers\Api\V1;

use App\Libraries\AuthContext;
use App\Libraries\FaceResetService;
use App\Libraries\JwtService;
use App\Libraries\ServerTime;
use App\Libraries\V1Serializer;
use App\Models\FaceProfileModel;
use App\Models\PersonalAccessTokenModel;
use App\Models\UserDeviceModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

class AuthV1Controller extends V1BaseController
{
    public function login(): ResponseInterface
    {
        $input      = $this->getInput();
        $identifier = trim((string) ($input['identifier'] ?? $input['identity_number'] ?? $input['nim'] ?? ''));
        $password   = (string) ($input['password'] ?? '');
        $deviceId   = trim((string) ($input['device_id'] ?? $this->request->getHeaderLine('X-Device-Id')));
        $deviceName = trim((string) ($input['device_name'] ?? 'Android Device'));

        if ($identifier === '' || $password === '') {
            return $this->v1Error('VALIDATION_ERROR', 'NIM/NIDN dan kata sandi wajib diisi.', 422);
        }

        $user = (new UserModel())->where('identity_number', $identifier)->first();
        if (! $user || ! password_verify($password, $user['password_hash'])) {
            return $this->v1Error('INVALID_CREDENTIALS', 'NIM/NIDN atau kata sandi salah.', 401);
        }

        if ((int) $user['is_active'] !== 1) {
            return $this->v1Error('ACCOUNT_INACTIVE', 'Akun sedang dinonaktifkan. Hubungi bagian akademik.', 403);
        }

        if ($user['role'] === 'admin') {
            return $this->v1Error(
                'ROLE_NOT_SUPPORTED',
                'Akun admin hanya dapat digunakan melalui panel administrasi, bukan aplikasi mobile.',
                403
            );
        }

        $now         = ServerTime::now();
        $nowDb       = ServerTime::toDb($now);
        $deviceName  = mb_substr($deviceName, 0, 150);
        $deviceModel = new UserDeviceModel();
        $boundDevice = null;

        if ($user['role'] === 'student' && $deviceId === '') {
            return $this->v1Error('DEVICE_ID_REQUIRED', 'ID perangkat wajib dikirim untuk login mahasiswa.', 422);
        }

        if ($deviceId !== '' && strlen($deviceId) > 128) {
            return $this->v1Error('VALIDATION_ERROR', 'ID perangkat terlalu panjang (maksimal 128 karakter).', 422);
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
                    return $this->v1Error(
                        'DEVICE_MISMATCH',
                        'Akun ini sudah terikat pada perangkat lain. Hubungi admin untuk reset device binding.',
                        403
                    );
                }

                if ($deviceOwner && (int) $deviceOwner['user_id'] !== (int) $user['id']) {
                    $db->transRollback();
                    return $this->v1Error(
                        'DEVICE_MISMATCH',
                        'Perangkat ini sudah terikat dengan akun mahasiswa lain (1 HP untuk 1 mahasiswa).',
                        403
                    );
                }

                if (! $userActiveDevice) {
                    $newId = $deviceModel->insert([
                        'user_id'     => (int) $user['id'],
                        'device_id'   => $deviceId,
                        'device_name' => $deviceName !== '' ? $deviceName : 'Android Device',
                        'is_active'   => 1,
                        'bound_at'    => $nowDb,
                        'created_at'  => $nowDb,
                        'updated_at'  => $nowDb,
                    ]);
                    if ($newId === false) {
                        $dbError = $db->error();
                        $db->transRollback();
                        log_message('error', 'AuthV1Controller::login failed to persist device binding for user_id={userId}: [{code}] {message}', [
                            'userId'  => (int) $user['id'],
                            'code'    => $dbError['code'] ?? 0,
                            'message' => $dbError['message'] ?? 'unknown',
                        ]);
                        return $this->v1Error('SESSION_PERSIST_FAILED', 'Gagal menyimpan sesi login di server. Silakan coba lagi.', 500);
                    }
                    $boundDevice = $deviceModel->find($newId);
                    if (! $boundDevice) {
                        $dbError = $db->error();
                        $db->transRollback();
                        log_message('error', 'AuthV1Controller::login failed to reload device binding for user_id={userId}: [{code}] {message}', [
                            'userId'  => (int) $user['id'],
                            'code'    => $dbError['code'] ?? 0,
                            'message' => $dbError['message'] ?? 'unknown',
                        ]);
                        return $this->v1Error('SESSION_PERSIST_FAILED', 'Gagal menyimpan sesi login di server. Silakan coba lagi.', 500);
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
                            log_message('error', 'AuthV1Controller::login failed to update device name for user_id={userId}: [{code}] {message}', [
                                'userId'  => (int) $user['id'],
                                'code'    => $dbError['code'] ?? 0,
                                'message' => $dbError['message'] ?? 'unknown',
                            ]);
                            return $this->v1Error('SESSION_PERSIST_FAILED', 'Gagal menyimpan sesi login di server. Silakan coba lagi.', 500);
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
                log_message('error', 'AuthV1Controller::login failed to persist session for user_id={userId}: [{code}] {message}', [
                    'userId'  => (int) $user['id'],
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);
                return $this->v1Error('SESSION_PERSIST_FAILED', 'Gagal menyimpan sesi login di server. Silakan coba lagi.', 500);
            }

            if (! $db->transCommit()) {
                $dbError = $db->error();
                $db->transRollback();
                log_message('error', 'AuthV1Controller::login failed to commit session for user_id={userId}: [{code}] {message}', [
                    'userId'  => (int) $user['id'],
                    'code'    => $dbError['code'] ?? 0,
                    'message' => $dbError['message'] ?? 'unknown',
                ]);
                return $this->v1Error('SESSION_PERSIST_FAILED', 'Gagal menyimpan sesi login di server. Silakan coba lagi.', 500);
            }
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $faceProfile   = (new FaceProfileModel())->where('user_id', (int) $user['id'])->first();
        $faceEmbedding = $faceProfile && in_array($faceProfile['status'], ['registered', 'pending_reregistration'], true)
            ? $this->decryptEmbedding($faceProfile['embedding_encrypted'] ?? null)
            : null;

        return $this->v1Ok([
            'access_token'     => $token,
            'user'             => V1Serializer::user($user, $boundDevice, $faceProfile),
            'face_embedding'   => $faceEmbedding,
            'campus_locations' => $this->activeCampusLocations(),
        ]);
    }

    public function me(): ResponseInterface
    {
        $user        = $this->currentUser();
        $userId      = (int) $user['id'];
        $device      = (new UserDeviceModel())->where('user_id', $userId)->where('is_active', 1)->first();
        $faceProfile = (new FaceProfileModel())->where('user_id', $userId)->first();
        $embedding   = $faceProfile && in_array($faceProfile['status'], ['registered', 'pending_reregistration'], true)
            ? $this->decryptEmbedding($faceProfile['embedding_encrypted'] ?? null)
            : null;

        return $this->v1Ok([
            'user'             => V1Serializer::user($user, $device, $faceProfile),
            'face_embedding'   => $embedding,
            'campus_locations' => $this->activeCampusLocations(),
        ]);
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

        return $this->v1Ok(['message' => 'Berhasil keluar']);
    }

    public function enrollFace(): ResponseInterface
    {
        $input        = $this->getInput();
        $modelVersion = trim((string) ($input['model_version'] ?? 'mobilefacenet_v1'));
        $sampleCount  = (int) ($input['sample_count'] ?? 3);
        $embedding    = $input['embedding'] ?? null;

        if (! is_array($embedding) || $embedding === []) {
            return $this->v1Error('INVALID_EMBEDDING', 'Vektor embedding wajah tidak valid.', 400);
        }

        $cleanVector = [];
        foreach ($embedding as $val) {
            if (! is_numeric($val)) {
                return $this->v1Error('INVALID_EMBEDDING', 'Vektor embedding wajah harus berisi angka.', 400);
            }
            $cleanVector[] = (float) $val;
        }

        $userId    = $this->currentUserId();
        $faceModel = new FaceProfileModel();
        $existing  = $faceModel->where('user_id', $userId)->first();

        if ($existing && (int) $existing['is_locked'] === 1) {
            return $this->v1Error(
                'FACE_LOCKED',
                'Wajah sudah terdaftar dan terkunci. Hubungi bagian akademik untuk reset.',
                403
            );
        }

        try {
            $encrypter          = Services::encrypter();
            $encryptedEmbedding = base64_encode($encrypter->encrypt((string) json_encode($cleanVector)));
        } catch (Throwable $e) {
            return $this->v1Error('ENCRYPTION_ERROR', 'Konfigurasi enkripsi server gagal.', 500);
        }

        $nowDb = ServerTime::toDb();
        $hash  = hash('sha256', (string) json_encode($cleanVector));

        $data = [
            'user_id'                 => $userId,
            'status'                  => 'registered',
            'consent_agreed_at'       => $nowDb,
            'model_version'           => $modelVersion,
            'sample_count'            => max(1, $sampleCount),
            'face_template_hash'      => $hash,
            'embedding_encrypted'     => $encryptedEmbedding,
            'is_locked'               => 1,
            'reregister_reason'       => null,
            'reregister_requested_at' => null,
            'updated_at'              => $nowDb,
        ];

        if ($existing) {
            $faceModel->update((int) $existing['id'], $data);
        } else {
            $data['created_at'] = $nowDb;
            $faceModel->insert($data);
        }

        $user        = $this->currentUser();
        $device      = (new UserDeviceModel())->where('user_id', $userId)->where('is_active', 1)->first();
        $faceProfile = $faceModel->where('user_id', $userId)->first();

        return $this->v1Ok([
            'user' => V1Serializer::user($user, $device, $faceProfile),
        ]);
    }

    public function changePassword(): ResponseInterface
    {
        $input           = $this->getInput();
        $currentPassword = (string) ($input['current_password'] ?? '');
        $newPassword     = (string) ($input['new_password'] ?? '');
        $confirm         = (string) ($input['new_password_confirmation'] ?? $newPassword);

        if ($currentPassword === '' || strlen($newPassword) < 8) {
            return $this->v1Error(
                'VALIDATION_ERROR',
                'Kata sandi lama wajib diisi dan kata sandi baru minimal 8 karakter.',
                422
            );
        }

        if ($newPassword !== $confirm) {
            return $this->v1Error('PASSWORD_CONFIRMATION_MISMATCH', 'Konfirmasi kata sandi baru tidak cocok.', 422);
        }

        $user = $this->currentUser();
        if (! password_verify($currentPassword, (string) $user['password_hash'])) {
            return $this->v1Error('INVALID_CURRENT_PASSWORD', 'Kata sandi saat ini tidak cocok.', 400);
        }

        $nowDb  = ServerTime::toDb();
        $userId = (int) $user['id'];

        (new UserModel())->update($userId, [
            'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT),
            'updated_at'    => $nowDb,
        ]);

        // Revoke all other active tokens so compromised sessions cannot persist after password change.
        $currentJti   = AuthContext::jti();
        $tokenBuilder = (new PersonalAccessTokenModel())
            ->where('user_id', $userId)
            ->where('revoked_at', null);
        if ($currentJti !== null) {
            $tokenBuilder->where('token_jti !=', $currentJti);
        }
        $tokenBuilder->set(['revoked_at' => $nowDb])->update();

        return $this->v1Ok([
            'message' => 'Kata sandi berhasil diperbarui.',
        ]);
    }

    public function updateSettings(): ResponseInterface
    {
        $input = $this->getInput();
        if (! array_key_exists('reminder_enabled', $input)) {
            return $this->v1Error('VALIDATION_ERROR', 'Field reminder_enabled wajib dikirim.', 422);
        }

        $enabled = filter_var($input['reminder_enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            return $this->v1Error('VALIDATION_ERROR', 'Nilai reminder_enabled harus boolean.', 422);
        }

        (new UserModel())->update($this->currentUserId(), [
            'reminder_enabled' => $enabled ? 1 : 0,
            'updated_at'       => ServerTime::toDb(),
        ]);

        return $this->v1Ok([
            'reminder_enabled' => $enabled,
        ]);
    }

    public function requestFaceReregister(): ResponseInterface
    {
        $input  = $this->getInput();
        $reason = trim((string) ($input['reason'] ?? ''));

        if (strlen($reason) < 5) {
            return $this->v1Error(
                'VALIDATION_ERROR',
                'Tuliskan alasan daftar ulang wajah minimal 5 karakter.',
                422
            );
        }

        $userId    = $this->currentUserId();
        $faceModel = new FaceProfileModel();
        $existing  = $faceModel->where('user_id', $userId)->first();

        if (! $existing || in_array($existing['status'], ['unregistered', 'deleted'], true)) {
            return $this->v1Error(
                'FACE_NOT_REGISTERED',
                'Wajah belum terdaftar, silakan daftar langsung.',
                400
            );
        }

        if ($existing['status'] === 'pending_reregistration') {
            return $this->v1Error(
                'ALREADY_PENDING',
                'Permintaan daftar ulang wajah Anda masih menunggu persetujuan bagian akademik.',
                409
            );
        }

        $previousStatus = (string) $existing['status'];
        $nowDb          = ServerTime::toDb();
        $faceModel->update((int) $existing['id'], [
            'status'                  => 'pending_reregistration',
            'reregister_reason'       => $reason,
            'reregister_requested_at' => $nowDb,
            'updated_at'              => $nowDb,
        ]);

        FaceResetService::recordRequest($userId, $previousStatus, $reason);

        return $this->v1Ok([
            'status'  => 'pending_reregistration',
            'message' => 'Permintaan daftar ulang wajah berhasil dikirim ke bagian akademik.',
        ]);
    }
}
