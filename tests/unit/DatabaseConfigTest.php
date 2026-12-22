<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;
use Config\Exceptions;

/**
 * @internal
 */
final class DatabaseConfigTest extends CIUnitTestCase
{
    public function testAutoEnablesTlsForManagedCloudHostsWhenDbSslIsUnset(): void
    {
        $hosts = [
            'gateway01.ap-southeast-1.prod.aws.tidbcloud.com',
            'mysql-demo.aivencloud.com',
            'aws.connect.psdb.cloud',
            'myserver.mysql.database.azure.com',
        ];

        foreach ($hosts as $host) {
            $result = Database::resolveEncryptSetting(
                $host,
                false,
                null,
                null,
                null,
                '/etc/ssl/certs/ca-certificates.crt',
            );

            $this->assertSame([
                'ssl_verify' => true,
                'ssl_ca'     => '/etc/ssl/certs/ca-certificates.crt',
            ], $result, "Expected TLS array for host: {$host}");
        }
    }

    public function testExplicitDbSslFalseOverridesManagedCloudHost(): void
    {
        $host = 'gateway01.ap-southeast-1.prod.aws.tidbcloud.com';

        $this->assertFalse(Database::resolveEncryptSetting($host, false, false, null, null));
        $this->assertFalse(Database::resolveEncryptSetting($host, false, 'false', null, null));
        $this->assertFalse(Database::resolveEncryptSetting($host, true, false, null, null));
    }

    public function testExplicitDbSslTrueEnablesTlsOnLocalhost(): void
    {
        $expected = [
            'ssl_verify' => true,
            'ssl_ca'     => '/etc/ssl/certs/ca-certificates.crt',
        ];

        $this->assertSame(
            $expected,
            Database::resolveEncryptSetting('localhost', false, true, null, null, '/etc/ssl/certs/ca-certificates.crt'),
        );
        $this->assertSame(
            $expected,
            Database::resolveEncryptSetting('localhost', false, 'true', null, null, '/etc/ssl/certs/ca-certificates.crt'),
        );
    }

    public function testUpgradesBooleanTrueCurrentEncryptToArray(): void
    {
        $result = Database::resolveEncryptSetting(
            'localhost',
            true,
            null,
            null,
            null,
            '/etc/ssl/certs/ca-certificates.crt',
        );

        $this->assertSame([
            'ssl_verify' => true,
            'ssl_ca'     => '/etc/ssl/certs/ca-certificates.crt',
        ], $result);
    }

    public function testPreservesExistingArrayEncryptWhenDbSslIsUnset(): void
    {
        $custom = [
            'ssl_verify' => false,
            'ssl_ca'     => '/custom/ca.pem',
        ];

        $this->assertSame(
            $custom,
            Database::resolveEncryptSetting('localhost', $custom, null, null, null),
        );
    }

    public function testRespectsDbSslVerifyFalseAndCustomCaEnablesTls(): void
    {
        $this->assertSame([
            'ssl_verify' => false,
            'ssl_ca'     => '/tmp/mysql-ca.pem',
        ], Database::resolveEncryptSetting('localhost', false, null, '/tmp/mysql-ca.pem', false));

        $this->assertSame([
            'ssl_verify' => false,
            'ssl_ca'     => '/tmp/mysql-ca.pem',
        ], Database::resolveEncryptSetting('localhost', false, null, '/tmp/mysql-ca.pem', 'false'));
    }

    public function testKeepsEncryptFalseForLocalhostWithoutSslConfig(): void
    {
        $this->assertFalse(Database::resolveEncryptSetting('localhost', false, null, null, null));
    }

    public function testExceptionsSensitiveDataInTraceOmitsBarePassword(): void
    {
        $exceptions = new Exceptions();

        $this->assertNotContains('password', $exceptions->sensitiveDataInTrace);
    }
}
