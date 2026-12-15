<?php

namespace App\Commands;

use App\Libraries\ServerTime;
use App\Libraries\SessionLifecycleService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Closes expired attendance sessions and prunes stale tokens and challenges.
 */
class PruneAuthArtifacts extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'app:prune';
    protected $description = 'Close expired attendance sessions and prune old tokens & challenges.';
    protected $usage       = 'app:prune';

    public function run(array $params)
    {
        $now            = ServerTime::now();
        $tokenCutoff    = ServerTime::toDb($now->subDays(7));
        $challengeCutoff = ServerTime::toDb($now->subDays(1));
        $db             = db_connect();

        $closedSessions = SessionLifecycleService::closeExpiredSessions();

        $db->table('personal_access_tokens')
            ->groupStart()
                ->where('expires_at <', $tokenCutoff)
                ->orGroupStart()
                    ->where('revoked_at IS NOT NULL', null, false)
                    ->where('revoked_at <', $tokenCutoff)
                ->groupEnd()
            ->groupEnd()
            ->delete();
        $prunedTokens = $db->affectedRows();

        $db->table('attendance_challenges')
            ->where('expires_at <', $challengeCutoff)
            ->delete();
        $prunedChallenges = $db->affectedRows();

        CLI::write(sprintf('Closed expired sessions : %d', $closedSessions), 'green');
        CLI::write(sprintf('Pruned stale tokens     : %d', $prunedTokens), 'green');
        CLI::write(sprintf('Pruned stale challenges : %d', $prunedChallenges), 'green');
    }
}
