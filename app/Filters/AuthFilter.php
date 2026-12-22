<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use App\Libraries\JwtService;
use App\Libraries\ServerTime;
use App\Models\PersonalAccessTokenModel;
use App\Models\UserDeviceModel;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use RuntimeException;

/**
 * Validates Bearer JWT token, DB revocation state, active user, and student device binding.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        AuthContext::clear();

        $authHeader = $request->getHeaderLine('Authorization');
        if ($authHeader === '' || ! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            return $this->unauthorized('Token autentikasi tidak ditemukan.', 'TOKEN_MISSING');
        }

        $jwt = trim($matches[1]);

        try {
            $payload = (new JwtService())->decode($jwt);
        } catch (RuntimeException $e) {
            $code = $e->getMessage() === 'TOKEN_EXPIRED' ? 'TOKEN_EXPIRED' : 'TOKEN_INVALID';
            $msg  = $code === 'TOKEN_EXPIRED'
                ? 'Sesi login telah berakhir. Silakan masuk kembali.'
                : 'Token autentikasi tidak valid.';

            return $this->unauthorized($msg, $code);
        }

        $jti    = (string) ($payload['jti'] ?? '');
        $userId = (int) ($payload['sub'] ?? 0);
        if ($jti === '' || $userId <= 0) {
            return $this->unauthorized('Payload token tidak valid.', 'TOKEN_INVALID');
        }

        $nowDb      = ServerTime::toDb();
        $tokenModel = new PersonalAccessTokenModel();
        $tokenRow   = $tokenModel
            ->where('token_jti', $jti)
            ->where('user_id', $userId)
            ->first();

        $tokenError = self::classifyTokenRow($tokenRow, $nowDb);
        if ($tokenError !== null) {
            if ($tokenRow === null) {
                log_message('warning', 'AuthFilter: token_jti not found in personal_access_tokens for user_id={userId}', [
                    'userId' => $userId,
                ]);
            }

            return $this->unauthorized($tokenError['message'], $tokenError['code']);
        }

        $userModel = new UserModel();
        $user      = $userModel->find($userId);

        if (! $user || (int) $user['is_active'] !== 1) {
            return $this->unauthorized('Akun tidak ditemukan atau tidak aktif.', 'ACCOUNT_INACTIVE');
        }

        $tokenDeviceId  = $payload['device_id'] ?? $tokenRow['device_id'] ?? null;
        $headerDeviceId = trim($request->getHeaderLine('X-Device-Id'));

        if ($user['role'] === 'student') {
            $deviceModel  = new UserDeviceModel();
            $activeDevice = $deviceModel
                ->where('user_id', $userId)
                ->where('is_active', 1)
                ->first();

            if (! $activeDevice || empty($tokenDeviceId) || $activeDevice['device_id'] !== $tokenDeviceId) {
                return $this->forbidden(
                    'Perangkat tidak cocok dengan akun yang terdaftar.',
                    'DEVICE_MISMATCH'
                );
            }

            if ($headerDeviceId !== '' && $headerDeviceId !== $activeDevice['device_id']) {
                return $this->forbidden(
                    'ID perangkat pada header tidak cocok.',
                    'DEVICE_MISMATCH'
                );
            }
        }

        // Throttle last_used_at writes (update at most once every 5 minutes) to avoid write contention.
        $lastUsedAt  = $tokenRow['last_used_at'] ?? null;
        $shouldTouch = $lastUsedAt === null
            || (ServerTime::now()->getTimestamp() - ServerTime::parseDb((string) $lastUsedAt)->getTimestamp()) >= 300;
        if ($shouldTouch) {
            $tokenModel->update((int) $tokenRow['id'], ['last_used_at' => $nowDb]);
        }

        AuthContext::setUser($user, $jti, $tokenDeviceId !== null ? (string) $tokenDeviceId : null);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /**
     * Classify DB token lookup state.
     *
     * @param array<string, mixed>|null $tokenRow
     *
     * @return array{code: string, message: string}|null Null when token row is valid.
     */
    public static function classifyTokenRow(?array $tokenRow, string $nowDb): ?array
    {
        if ($tokenRow === null) {
            return [
                'code'    => 'TOKEN_INVALID',
                'message' => 'Sesi login tidak ditemukan di server. Silakan masuk kembali.',
            ];
        }

        if ($tokenRow['revoked_at'] !== null && $tokenRow['revoked_at'] !== '') {
            return [
                'code'    => 'TOKEN_REVOKED',
                'message' => 'Token telah dicabut. Silakan masuk kembali.',
            ];
        }

        if ((string) ($tokenRow['expires_at'] ?? '') < $nowDb) {
            return [
                'code'    => 'TOKEN_EXPIRED',
                'message' => 'Sesi login telah berakhir.',
            ];
        }

        return null;
    }

    private function unauthorized(string $message, string $code): ResponseInterface
    {
        return $this->jsonError($message, 401, $code);
    }

    private function forbidden(string $message, string $code): ResponseInterface
    {
        return $this->jsonError($message, 403, $code);
    }

    private function jsonError(string $message, int $status, string $code): ResponseInterface
    {
        $now = ServerTime::now();

        return Services::response()
            ->setStatusCode($status)
            ->setJSON([
                'success'             => false,
                'code'                => $code,
                'message'             => $message,
                'server_time'         => ServerTime::toIso($now),
                'server_time_display' => ServerTime::toDisplayWita($now),
            ]);
    }
}
