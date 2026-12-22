<?php

namespace Config;

use CodeIgniter\Database\Config;

/**
 * Database Configuration
 */
class Database extends Config
{
    /**
     * The directory that holds the Migrations and Seeds directories.
     */
    public string $filesPath = APPPATH . 'Database' . DIRECTORY_SEPARATOR;

    /**
     * Lets you choose which connection group to use if no other is specified.
     */
    public string $defaultGroup = 'default';

    /**
     * The default database connection.
     *
     * @var array<string, mixed>
     */
    public array $default = [
        'DSN'          => '',
        'hostname'     => 'localhost',
        'username'     => '',
        'password'     => '',
        'database'     => '',
        'DBDriver'     => 'MySQLi',
        'DBPrefix'     => '',
        'pConnect'     => false,
        'DBDebug'      => ENVIRONMENT !== 'production',
        'charset'      => 'utf8mb4',
        'DBCollat'     => 'utf8mb4_general_ci',
        'swapPre'      => '',
        'encrypt'      => false,
        'compress'     => false,
        'strictOn'     => true,
        'failover'     => [],
        'port'         => 3306,
        'numberNative' => false,
        'foundRows'    => false,
        'dateFormat'   => [
            'date'     => 'Y-m-d',
            'datetime' => 'Y-m-d H:i:s',
            'time'     => 'H:i:s',
        ],
    ];

    //    /**
    //     * Sample database connection for SQLite3.
    //     *
    //     * @var array<string, mixed>
    //     */
    //    public array $default = [
    //        'database'    => 'database.db',
    //        'DBDriver'    => 'SQLite3',
    //        'DBPrefix'    => '',
    //        'DBDebug'     => true,
    //        'swapPre'     => '',
    //        'failover'    => [],
    //        'foreignKeys' => true,
    //        'busyTimeout' => 1000,
    //        'synchronous' => null,
    //        'dateFormat'  => [
    //            'date'     => 'Y-m-d',
    //            'datetime' => 'Y-m-d H:i:s',
    //            'time'     => 'H:i:s',
    //        ],
    //    ];

    //    /**
    //     * Sample database connection for Postgre.
    //     *
    //     * @var array<string, mixed>
    //     */
    //    public array $default = [
    //        'DSN'        => '',
    //        'hostname'   => 'localhost',
    //        'username'   => 'root',
    //        'password'   => 'root',
    //        'database'   => 'ci4',
    //        'schema'     => 'public',
    //        'DBDriver'   => 'Postgre',
    //        'DBPrefix'   => '',
    //        'pConnect'   => false,
    //        'DBDebug'    => true,
    //        'charset'    => 'utf8',
    //        'swapPre'    => '',
    //        'failover'   => [],
    //        'port'       => 5432,
    //        'dateFormat' => [
    //            'date'     => 'Y-m-d',
    //            'datetime' => 'Y-m-d H:i:s',
    //            'time'     => 'H:i:s',
    //        ],
    //    ];

    //    /**
    //     * Sample database connection for SQLSRV.
    //     *
    //     * @var array<string, mixed>
    //     */
    //    public array $default = [
    //        'DSN'        => '',
    //        'hostname'   => 'localhost',
    //        'username'   => 'root',
    //        'password'   => 'root',
    //        'database'   => 'ci4',
    //        'schema'     => 'dbo',
    //        'DBDriver'   => 'SQLSRV',
    //        'DBPrefix'   => '',
    //        'pConnect'   => false,
    //        'DBDebug'    => true,
    //        'charset'    => 'utf8',
    //        'swapPre'    => '',
    //        'encrypt'    => false,
    //        'failover'   => [],
    //        'port'       => 1433,
    //        'dateFormat' => [
    //            'date'     => 'Y-m-d',
    //            'datetime' => 'Y-m-d H:i:s',
    //            'time'     => 'H:i:s',
    //        ],
    //    ];

    //    /**
    //     * Sample database connection for OCI8.
    //     *
    //     * You may need the following environment variables:
    //     *   NLS_LANG                = 'AMERICAN_AMERICA.UTF8'
    //     *   NLS_DATE_FORMAT         = 'YYYY-MM-DD HH24:MI:SS'
    //     *   NLS_TIMESTAMP_FORMAT    = 'YYYY-MM-DD HH24:MI:SS'
    //     *   NLS_TIMESTAMP_TZ_FORMAT = 'YYYY-MM-DD HH24:MI:SS'
    //     *
    //     * @var array<string, mixed>
    //     */
    //    public array $default = [
    //        'DSN'        => 'localhost:1521/FREEPDB1',
    //        'username'   => 'root',
    //        'password'   => 'root',
    //        'DBDriver'   => 'OCI8',
    //        'DBPrefix'   => '',
    //        'pConnect'   => false,
    //        'DBDebug'    => true,
    //        'charset'    => 'AL32UTF8',
    //        'swapPre'    => '',
    //        'failover'   => [],
    //        'dateFormat' => [
    //            'date'     => 'Y-m-d',
    //            'datetime' => 'Y-m-d H:i:s',
    //            'time'     => 'H:i:s',
    //        ],
    //    ];

    /**
     * This database connection is used when running PHPUnit database tests.
     *
     * @var array<string, mixed>
     */
    public array $tests = [
        'DSN'         => '',
        'hostname'    => '127.0.0.1',
        'username'    => '',
        'password'    => '',
        'database'    => ':memory:',
        'DBDriver'    => 'SQLite3',
        'DBPrefix'    => 'db_',  // Needed to ensure we're working correctly with prefixes live. DO NOT REMOVE FOR CI DEVS
        'pConnect'    => false,
        'DBDebug'     => true,
        'charset'     => 'utf8',
        'DBCollat'    => '',
        'swapPre'     => '',
        'encrypt'     => false,
        'compress'    => false,
        'strictOn'    => true,
        'failover'    => [],
        'port'        => 3306,
        'foreignKeys' => true,
        'busyTimeout' => 1000,
        'synchronous' => null,
        'dateFormat'  => [
            'date'     => 'Y-m-d',
            'datetime' => 'Y-m-d H:i:s',
            'time'     => 'H:i:s',
        ],
    ];

    public function __construct()
    {
        parent::__construct();

        // Ensure that we always set the database group to 'tests' if
        // we are currently running an automated test suite, so that
        // we don't overwrite live data on accident.
        if (ENVIRONMENT === 'testing') {
            $this->defaultGroup = 'tests';

            return;
        }

        if (env('database.default.hostname') === null && ($host = env('DB_HOST'))) {
            $this->default['hostname'] = trim((string) $host);
        }
        if (env('database.default.port') === null && ($port = env('DB_PORT'))) {
            $this->default['port'] = (int) $port;
        }
        if (env('database.default.database') === null && ($db = env('DB_NAME') ?? env('DB_DATABASE'))) {
            $this->default['database'] = trim((string) $db);
        }
        if (env('database.default.username') === null && ($user = env('DB_USERNAME') ?? env('DB_USER'))) {
            $this->default['username'] = trim((string) $user);
        }
        if (env('database.default.password') === null && ($pass = env('DB_PASSWORD')) !== null) {
            $this->default['password'] = (string) $pass;
        }

        $this->default['encrypt'] = self::resolveEncryptSetting(
            (string) ($this->default['hostname'] ?? ''),
            $this->default['encrypt'] ?? false,
            env('DB_SSL'),
            env('DB_SSL_CA'),
            env('DB_SSL_VERIFY'),
        );
    }

    /**
     * Resolve MySQLi-compatible SSL/TLS configuration.
     *
     * CI4's MySQLi driver only enables MYSQLI_CLIENT_SSL when `encrypt` is an array.
     * Automatically enables TLS for managed cloud MySQL hosts that prohibit plaintext
     * connections unless DB_SSL is explicitly set to false.
     *
     * @param array<string, mixed>|bool $currentEncrypt
     *
     * @return array<string, mixed>|bool
     */
    public static function resolveEncryptSetting(
        string $hostname,
        array|bool $currentEncrypt,
        mixed $dbSslEnv,
        mixed $dbSslCaEnv,
        mixed $dbSslVerifyEnv,
        ?string $defaultCaPath = null,
    ): array|bool {
        if (is_bool($dbSslEnv)) {
            $explicitSsl = $dbSslEnv;
        } elseif ($dbSslEnv !== null && trim((string) $dbSslEnv) !== '') {
            $explicitSsl = filter_var($dbSslEnv, FILTER_VALIDATE_BOOLEAN);
        } else {
            $explicitSsl = null;
        }

        if ($explicitSsl === false) {
            return false;
        }

        if (is_array($currentEncrypt) && $explicitSsl === null) {
            return $currentEncrypt;
        }

        $sslCa          = trim((string) ($dbSslCaEnv ?? ''));
        $normalizedHost = strtolower(trim($hostname));
        $tlsHostSuffixes = [
            '.tidbcloud.com',
            '.aivencloud.com',
            '.psdb.cloud',
            '.mysql.database.azure.com',
        ];

        $requiresTlsHost = false;
        foreach ($tlsHostSuffixes as $suffix) {
            if (str_ends_with($normalizedHost, $suffix)) {
                $requiresTlsHost = true;
                break;
            }
        }

        $shouldEnableSsl = ($explicitSsl === true)
            || ($currentEncrypt === true)
            || ($sslCa !== '')
            || $requiresTlsHost;

        if (! $shouldEnableSsl) {
            return false;
        }

        if ($sslCa === '') {
            if ($defaultCaPath !== null) {
                $sslCa = trim($defaultCaPath);
            } else {
                foreach ([
                    '/etc/ssl/certs/ca-certificates.crt',
                    '/etc/pki/tls/certs/ca-bundle.crt',
                    '/etc/ssl/cert.pem',
                ] as $candidate) {
                    if (is_file($candidate)) {
                        $sslCa = $candidate;
                        break;
                    }
                }
            }
        }

        if (is_bool($dbSslVerifyEnv)) {
            $sslVerify = $dbSslVerifyEnv;
        } elseif ($dbSslVerifyEnv === null || trim((string) $dbSslVerifyEnv) === '') {
            $sslVerify = true;
        } else {
            $sslVerify = filter_var($dbSslVerifyEnv, FILTER_VALIDATE_BOOLEAN);
        }

        $sslConfig = ['ssl_verify' => $sslVerify];
        if ($sslCa !== '') {
            $sslConfig['ssl_ca'] = $sslCa;
        }

        return $sslConfig;
    }
}
