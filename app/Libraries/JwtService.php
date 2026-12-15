<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Pure PHP HS256 JWT encoder/decoder using server time and hash_equals.
 */
class JwtService
{
    private const MIN_SECRET_BYTES = 32;

    private string $secret;
    private int $ttl;

    public function __construct(?string $secret = null, ?int $ttl = null, bool $enforceStrongSecret = false)
    {
        $mustEnforce    = $enforceStrongSecret || (defined('ENVIRONMENT') && ENVIRONMENT === 'production');
        $resolvedSecret = $secret ?? (string) (env('jwt.secret') ?: env('JWT_SECRET') ?: '');

        if ($resolvedSecret === '' && ! $mustEnforce) {
            $resolvedSecret = (string) config('Encryption')->key;
        }

        if ($mustEnforce) {
            if (strlen($resolvedSecret) < self::MIN_SECRET_BYTES) {
                throw new RuntimeException('JWT_SECRET_NOT_CONFIGURED');
            }
        } elseif ($resolvedSecret === '') {
            $resolvedSecret = 'yuk-hadir-dev-fallback-secret-change-in-production';
        }

        $this->secret = $resolvedSecret;
        $this->ttl    = $ttl ?? (int) (env('jwt.ttl') ?: env('JWT_TTL') ?: 86400);
    }

    /**
     * @param array<string, mixed> $claims
     */
    public function encode(array $claims, ?int $ttl = null): string
    {
        $now = ServerTime::now()->getTimestamp();
        $exp = $now + ($ttl ?? $this->ttl);

        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256',
        ];

        $payload = array_merge($claims, [
            'iat' => $claims['iat'] ?? $now,
            'exp' => $claims['exp'] ?? $exp,
        ]);

        $segments = [
            $this->base64UrlEncode((string) json_encode($header, JSON_UNESCAPED_SLASHES)),
            $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES)),
        ];

        $signingInput = implode('.', $segments);
        $signature    = hash_hmac('sha256', $signingInput, $this->secret, true);
        $segments[]   = $this->base64UrlEncode($signature);

        return implode('.', $segments);
    }

    /**
     * @return array<string, mixed>
     */
    public function decode(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('TOKEN_INVALID');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $headerJson  = $this->base64UrlDecode($encodedHeader);
        $payloadJson = $this->base64UrlDecode($encodedPayload);
        $signature   = $this->base64UrlDecode($encodedSignature);

        if ($headerJson === false || $payloadJson === false || $signature === false) {
            throw new RuntimeException('TOKEN_INVALID');
        }

        $header  = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload) || ($header['alg'] ?? '') !== 'HS256') {
            throw new RuntimeException('TOKEN_INVALID');
        }

        $expectedSignature = hash_hmac('sha256', $encodedHeader . '.' . $encodedPayload, $this->secret, true);
        if (! hash_equals($expectedSignature, $signature)) {
            throw new RuntimeException('TOKEN_INVALID');
        }

        $now = ServerTime::now()->getTimestamp();
        if (isset($payload['exp']) && (int) $payload['exp'] < $now) {
            throw new RuntimeException('TOKEN_EXPIRED');
        }

        return $payload;
    }

    public function getTtl(): int
    {
        return $this->ttl;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
