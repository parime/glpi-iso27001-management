<?php

/**
 * Issue #1894 : une évaluation DORA sur l'incident de A et une sur celui de B, dont le motif ne doit
 * jamais être lu par les profils de A. Fragment inclus par tests/security/setup.php (jeu de données) ; le
 * référentiel DORA est activé par setup.php.
 */

foreach (['A', 'B'] as $suffix) {
    $ids['dora_classification_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_doraclassifications', [
        'plugin_grcmanager_securityincidents_id' => (int) $ids['incident_' . $suffix], 'kind' => 'incident',
        'answers' => '{"critical_functions":"yes","data_access":"yes"}', 'thresholds' => '{}',
        'proposal' => 'major', 'decision' => 'major', 'justification' => 'Motif DORA securite ' . $suffix,
        'date_creation' => '2026-01-05 10:00:00',
    ]);
}
