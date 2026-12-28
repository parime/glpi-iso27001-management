<?php

/**
 * Issue #1901 : accords de service. Fragment inclus par tests/security/setup.php (jeu de donnees). Le
 * referentiel ISO/IEC 20000-1 est active par 1810-iso20000.
 *
 * - client A : accord, brouillon de rapport, rapport emis, revue ;
 * - client B : accord, rapport et revue (jamais montres aux profils de A).
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso20000', true);
foreach (['A' => $a, 'B' => $b] as $customer => $entity) {
    $ids['serviceagreement_' . $customer] = $insertOnce('glpi_plugin_grcmanager_serviceagreements', [
        'name' => 'Accord de service fictif securite ' . $customer, 'entities_id' => $entity, 'status' => 'active',
        'start_date' => '2026-01-01',
    ]);
    $parent = ['plugin_grcmanager_serviceagreements_id' => $ids['serviceagreement_' . $customer]];
    $ids['servicereport_' . $customer] = $insertOnce('glpi_plugin_grcmanager_servicereports', [
        'name' => 'Rapport de service fictif securite ' . $customer, 'entities_id' => $entity,
        'period_start' => '2026-01-01', 'period_end' => '2026-03-31',
    ] + $parent);
    $ids['servicereview_' . $customer] = $insertOnce('glpi_plugin_grcmanager_servicereviews', [
        'name' => 'Revue de service fictive securite ' . $customer, 'entities_id' => $entity,
        'review_date' => '2026-04-15',
    ] + $parent);
}
$ids['servicereport_issued_A'] = $insertOnce('glpi_plugin_grcmanager_servicereports', [
    'name' => 'Rapport de service emis securite A', 'entities_id' => $a, 'status' => 'issued',
    'plugin_grcmanager_serviceagreements_id' => $ids['serviceagreement_A'],
    'period_start' => '2025-10-01', 'period_end' => '2025-12-31', 'date_issued' => '2026-01-05 10:00:00',
    'comment' => 'Analyse figee securite',
]);
