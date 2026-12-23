<?php

/**
 * Issue #1618 : copies hors ligne des sauvegardes. Fragment inclus par tests/security/setup.php (jeu de données).
 */

use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;

// Copie sur bande d'une machine inconnue de GLPI, par entité (liste des machines non rapprochées).
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $offlineCopy = [
        'entities_id' => $entity, 'source' => 'acronis', 'kind' => 'offline_copy',
        'host'        => 'Copie hors ligne securite ' . $suffix,
    ];
    if (countElementsInTable(BackupCoverageTables::HOSTS, $offlineCopy) === 0) {
        $DB->insert(BackupCoverageTables::HOSTS, $offlineCopy + [
            'ip' => '192.0.2.97', 'job' => 'Bande securite', 'last_result' => 'success',
            'last_success' => date('Y-m-d H:i:s'),
        ]);
    }
}
