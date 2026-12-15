<?php

use App\Libraries\JwtService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class JwtServiceTest extends CIUnitTestCase
{
    public function testEncodeAndDecodeRoundtrip(): void
    {
        $jwt   = new JwtService('test-secret-key-1234567890', 3600);
        $token = $jwt->encode([
            'sub'       => 42,
            'role'      => 'student',
            'jti'       => 'abc123',
            'device_id' => 'DEV-01',
        ]);

        $decoded = $jwt->decode($token);

        $this->assertSame(42, $decoded['sub']);
        $this->assertSame('student', $decoded['role']);
        $this->assertSame('abc123', $decoded['jti']);
        $this->assertSame('DEV-01', $decoded['device_id']);
    }

    public function testExpiredTokenThrowsException(): void
    {
        $jwt   = new JwtService('test-secret-key-1234567890', 3600);
        $token = $jwt->encode(['sub' => 1], -60);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('TOKEN_EXPIRED');

        $jwt->decode($token);
    }

    public function testTamperedSignatureThrowsException(): void
    {
        $jwt   = new JwtService('test-secret-key-1234567890', 3600);
        $token = $jwt->encode(['sub' => 1]);
        $parts = explode('.', $token);
        $parts[2] = str_repeat('a', strlen($parts[2]));
        $tampered = implode('.', $parts);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('TOKEN_INVALID');

        $jwt->decode($tampered);
    }

    public function testEnforceStrongSecretRejectsWeakOrEmptySecret(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('JWT_SECRET_NOT_CONFIGURED');

        new JwtService('short-secret', 3600, true);
    }
}
