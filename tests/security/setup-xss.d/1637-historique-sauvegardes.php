<?php

/**
 * Issue #1637 : historique des exécutions de sauvegarde. Fragment inclus par tests/security/setup.php xss
 * (données piégées) : machine et travail d'une exécution de l'ordinateur de l'entité A.
 */

use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;

$DB->update(BackupCoverageTables::RUNS, [
    'host' => mb_substr($canary, 0, 255), 'job' => mb_substr($canary, 0, 255),
], ['run_key' => hash('sha256', 'securite-1637-A')]);
$out['backup_history_computer'] = (int) $ids['computer_A'];
