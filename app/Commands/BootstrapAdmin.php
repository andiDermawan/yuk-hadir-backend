<?php

namespace App\Commands;

use App\Libraries\ServerTime;
use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Creates the initial production admin account from environment variables idempotently.
 */
class BootstrapAdmin extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'admin:bootstrap';
    protected $description = 'Create initial admin account from BOOTSTRAP_ADMIN_* env vars if missing.';
    protected $usage       = 'admin:bootstrap';

    public function run(array $params)
    {
        $identifier = trim((string) env('BOOTSTRAP_ADMIN_IDENTIFIER', ''));
        $password   = (string) env('BOOTSTRAP_ADMIN_PASSWORD', '');
        $fullName   = trim((string) env('BOOTSTRAP_ADMIN_NAME', 'Administrator YUKHADIR!'));
        $email      = trim((string) env('BOOTSTRAP_ADMIN_EMAIL', ''));

        if ($identifier === '' || $password === '') {
            CLI::write('Bootstrap admin skipped: BOOTSTRAP_ADMIN_IDENTIFIER or BOOTSTRAP_ADMIN_PASSWORD not set.', 'yellow');

            return 0;
        }

        if (strlen($password) < 8) {
            CLI::error('Bootstrap admin failed: BOOTSTRAP_ADMIN_PASSWORD must be at least 8 characters.');

            return EXIT_ERROR;
        }

        if ($fullName === '') {
            $fullName = 'Administrator YUKHADIR!';
        }

        $users    = new UserModel();
        $existing = $users->where('identity_number', $identifier)->first();

        if ($existing !== null) {
            CLI::write(sprintf('Bootstrap admin skipped: account "%s" already exists.', $identifier), 'yellow');

            return 0;
        }

        $now  = ServerTime::toDb(ServerTime::now());
        $data = [
            'identity_number'  => $identifier,
            'password_hash'    => password_hash($password, PASSWORD_BCRYPT),
            'role'             => 'admin',
            'full_name'        => $fullName,
            'reminder_enabled' => 0,
            'is_active'        => 1,
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        if ($email !== '') {
            $data['email'] = $email;
        }

        $users->insert($data);
        CLI::write(sprintf('Bootstrap admin created: "%s".', $identifier), 'green');

        return 0;
    }
}
