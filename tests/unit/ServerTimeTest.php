<?php

use App\Libraries\ServerTime;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ServerTimeTest extends CIUnitTestCase
{
    public function testUsesAsiaMakassarTimezone(): void
    {
        $now = ServerTime::now();

        $this->assertSame('Asia/Makassar', $now->getTimezoneName());
        $this->assertStringEndsWith('+08:00', ServerTime::toIso($now));
        $this->assertMatchesRegularExpression('/^\d{2}\.\d{2} WITA$/', ServerTime::toDisplayWita($now));
    }

    public function testIndonesianDayNames(): void
    {
        $this->assertSame('Senin', ServerTime::indonesianDayName(1));
        $this->assertSame('Minggu', ServerTime::indonesianDayName(7));
    }
}
