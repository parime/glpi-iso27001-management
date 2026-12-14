<?php

/**
 * Issue #924 : hôtes émetteurs lus par l'API d'une plateforme de journaux. Fragment inclus par
 * tests/security/setup.php (jeu de données) ; rejouable : une ligne par entité, jamais ajoutée deux fois.
 */

use GlpiPlugin\Grcmanager\Install\LogCoverageTables;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $logHost = ['entities_id' => $entity, 'platform' => 'graylog', 'host' => 'Hote journaux API securite ' . $suffix];
    if (countElementsInTable(LogCoverageTables::HOSTS, $logHost) === 0) {
        $DB->insert(LogCoverageTables::HOSTS, $logHost + [
            'origin' => 'api', 'ip' => '192.0.2.97', 'last_event' => date('Y-m-d H:i:s'),
            'date_import' => date('Y-m-d H:i:s'),
        ]);
    }
}
