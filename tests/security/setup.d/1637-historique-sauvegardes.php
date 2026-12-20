<?php

/**
 * Issue #1637 : historique des exécutions de sauvegarde. Fragment inclus par tests/security/setup.php
 * (jeu de données) : une exécution rattachée à l'ordinateur de chaque entité.
 */

use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $run = ['run_key' => hash('sha256', 'securite-1637-' . $suffix)];
    if (countElementsInTable(BackupCoverageTables::RUNS, $run) === 0) {
        $DB->insert(BackupCoverageTables::RUNS, $run + [
            'entities_id' => $entity, 'source' => 'acronis', 'origin' => 'csv',
            'host' => 'pc-securite-' . strtolower($suffix), 'itemtype' => 'Computer',
            'items_id' => (int) $ids['computer_' . $suffix], 'job' => 'Execution sauvegarde securite ' . $suffix,
            'run_date' => date('Y-m-d H:i:s'), 'result' => 'success', 'duration_seconds' => 120,
        ]);
    }
}
