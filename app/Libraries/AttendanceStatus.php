<?php

namespace App\Libraries;

/**
 * Canonical 4 attendance statuses required by the system.
 */
class AttendanceStatus
{
    public const HADIR            = 'hadir';
    public const IZIN             = 'izin';
    public const SAKIT            = 'sakit';
    public const TANPA_KETERANGAN = 'tanpa_keterangan';

    public const ALL = [
        self::HADIR,
        self::IZIN,
        self::SAKIT,
        self::TANPA_KETERANGAN,
    ];

    private const LABELS = [
        self::HADIR            => 'Hadir',
        self::IZIN             => 'Izin',
        self::SAKIT            => 'Sakit',
        self::TANPA_KETERANGAN => 'Tanpa Keterangan',
    ];

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function isValid(string $status): bool
    {
        return in_array($status, self::ALL, true);
    }
}
