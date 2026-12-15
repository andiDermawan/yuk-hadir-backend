<?php

namespace App\Libraries;

/**
 * Generates unique server-side attendance codes (e.g., YH-20261215-1430-A1B2).
 */
class AttendanceCodeGenerator
{
    public static function generate(?\CodeIgniter\I18n\Time $time = null): string
    {
        $t      = ($time ?? ServerTime::now())->setTimezone(ServerTime::TIMEZONE);
        $suffix = strtoupper(bin2hex(random_bytes(2)));

        return sprintf('YH-%s-%s-%s', $t->format('Ymd'), $t->format('Hi'), $suffix);
    }
}
