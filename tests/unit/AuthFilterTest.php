<?php

use App\Filters\AuthFilter;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AuthFilterTest extends CIUnitTestCase
{
    public function testClassifyTokenRowReturnsTokenInvalidWhenMissing(): void
    {
        $result = AuthFilter::classifyTokenRow(null, '2026-12-22 22:00:00');

        $this->assertSame([
            'code'    => 'TOKEN_INVALID',
            'message' => 'Sesi login tidak ditemukan di server. Silakan masuk kembali.',
        ], $result);
    }

    public function testClassifyTokenRowReturnsTokenRevokedWhenRevokedAtIsSet(): void
    {
        $result = AuthFilter::classifyTokenRow([
            'revoked_at' => '2026-12-22 21:55:00',
            'expires_at' => '2026-12-23 21:55:00',
        ], '2026-12-22 22:00:00');

        $this->assertSame([
            'code'    => 'TOKEN_REVOKED',
            'message' => 'Token telah dicabut. Silakan masuk kembali.',
        ], $result);
    }

    public function testClassifyTokenRowReturnsTokenExpiredWhenPastExpiresAt(): void
    {
        $result = AuthFilter::classifyTokenRow([
            'revoked_at' => null,
            'expires_at' => '2026-12-22 21:59:59',
        ], '2026-12-22 22:00:00');

        $this->assertSame([
            'code'    => 'TOKEN_EXPIRED',
            'message' => 'Sesi login telah berakhir.',
        ], $result);
    }

    public function testClassifyTokenRowReturnsNullWhenValid(): void
    {
        $result = AuthFilter::classifyTokenRow([
            'revoked_at' => null,
            'expires_at' => '2026-12-22 22:00:00',
        ], '2026-12-22 22:00:00');

        $this->assertNull($result);
    }
}
