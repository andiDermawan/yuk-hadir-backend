<?php

use App\Libraries\AttendanceStatus;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AttendanceStatusTest extends CIUnitTestCase
{
    public function testStrictlyFourCanonicalStatuses(): void
    {
        $this->assertSame(
            ['hadir', 'izin', 'sakit', 'tanpa_keterangan'],
            AttendanceStatus::ALL
        );

        $this->assertTrue(AttendanceStatus::isValid('hadir'));
        $this->assertTrue(AttendanceStatus::isValid('izin'));
        $this->assertTrue(AttendanceStatus::isValid('sakit'));
        $this->assertTrue(AttendanceStatus::isValid('tanpa_keterangan'));

        $this->assertFalse(AttendanceStatus::isValid('terlambat'));
        $this->assertFalse(AttendanceStatus::isValid('alpa'));
    }

    public function testLabels(): void
    {
        $this->assertSame('Hadir', AttendanceStatus::label('hadir'));
        $this->assertSame('Izin', AttendanceStatus::label('izin'));
        $this->assertSame('Sakit', AttendanceStatus::label('sakit'));
        $this->assertSame('Tanpa Keterangan', AttendanceStatus::label('tanpa_keterangan'));
    }
}
