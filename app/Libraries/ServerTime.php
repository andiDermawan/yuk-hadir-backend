<?php

namespace App\Libraries;

use CodeIgniter\I18n\Time;

/**
 * Centralized server-time utility enforcing Asia/Makassar (WITA, UTC+8).
 */
class ServerTime
{
    public const TIMEZONE = 'Asia/Makassar';

    private const INDONESIAN_DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    private const INDONESIAN_DAYS_SHORT = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    public static function now(): Time
    {
        return Time::now(self::TIMEZONE);
    }

    public static function toDb(?Time $time = null): string
    {
        $t = ($time ?? self::now())->setTimezone(self::TIMEZONE);

        return $t->format('Y-m-d H:i:s');
    }

    public static function toIso(?Time $time = null): string
    {
        $t = ($time ?? self::now())->setTimezone(self::TIMEZONE);

        return $t->format(DATE_ATOM);
    }

    public static function toDisplayWita(?Time $time = null): string
    {
        $t = ($time ?? self::now())->setTimezone(self::TIMEZONE);

        return $t->format('H.i') . ' WITA';
    }

    public static function todayDate(?Time $time = null): string
    {
        $t = ($time ?? self::now())->setTimezone(self::TIMEZONE);

        return $t->format('Y-m-d');
    }

    public static function dayOfWeekIso(?Time $time = null): int
    {
        $t = ($time ?? self::now())->setTimezone(self::TIMEZONE);

        return (int) $t->format('N');
    }

    public static function indonesianDayName(int $dayOfWeek): string
    {
        return self::INDONESIAN_DAYS[$dayOfWeek] ?? '';
    }

    public static function indonesianDayShort(int $dayOfWeek): string
    {
        return self::INDONESIAN_DAYS_SHORT[$dayOfWeek] ?? '';
    }

    public static function parseDb(string $datetime): Time
    {
        return Time::createFromFormat('Y-m-d H:i:s', $datetime, self::TIMEZONE);
    }
}
