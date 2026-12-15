<?php

namespace App\Libraries;

/**
 * Request-scoped authenticated user holder populated by AuthFilter.
 */
class AuthContext
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static ?string $jti = null;
    private static ?string $deviceId = null;

    /**
     * @param array<string, mixed> $user
     */
    public static function setUser(array $user, ?string $jti = null, ?string $deviceId = null): void
    {
        self::$user     = $user;
        self::$jti      = $jti;
        self::$deviceId = $deviceId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        return self::$user;
    }

    public static function userId(): ?int
    {
        return self::$user !== null ? (int) self::$user['id'] : null;
    }

    public static function role(): ?string
    {
        return self::$user['role'] ?? null;
    }

    public static function jti(): ?string
    {
        return self::$jti;
    }

    public static function deviceId(): ?string
    {
        return self::$deviceId;
    }

    public static function clear(): void
    {
        self::$user     = null;
        self::$jti      = null;
        self::$deviceId = null;
    }
}
