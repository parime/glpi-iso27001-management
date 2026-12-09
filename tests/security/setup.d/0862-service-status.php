<?php

/**
 * Issue #862 : état des services. Fragment inclus par tests/security/setup.php (jeu de données).
 *
 * Nommé 0862 pour passer avant 1037-menu-sections : la fonction est activée ici (désactivée par
 * défaut), ce qui ajoute l'onglet « État des services » à la rubrique « Crise et continuité ».
 *
 * - services affichés : les processus métier de A et de B ;
 * - A en panne (« Panne securite A »), B en maintenance (« Maintenance securite B ») : remis dans cet
 *   état à chaque passage ; les changements faits par la matrice d'accès sont retirés de
 *   l'historique.
 */

\Config::setConfigurationValues('plugin:grcmanager', [
    'service_status_enabled'   => '1',
    'service_status_processes' => json_encode([(int) $ids['process_A'], (int) $ids['process_B']]),
]);
$serviceStatuses = 'glpi_plugin_grcmanager_servicestatuses';
foreach (
    [
        'A' => [$a, 'outage', 'Panne securite A'],
        'B' => [$b, 'maintenance', 'Maintenance securite B'],
    ] as $suffix => [$entity, $state, $message]
) {
    $ids['servicestatus_' . $suffix] = $insertOnce($serviceStatuses, [
        'plugin_grcmanager_businessprocesses_id' => $ids['process_' . $suffix],
        'entities_id' => $entity, 'is_recursive' => 0, 'status' => $state, 'message' => $message,
        'users_id' => 2, 'date_status' => '2026-01-05 08:30:00', 'date_creation' => '2026-01-05 08:30:00',
    ]);
    $DB->update($serviceStatuses, [
        'entities_id' => $entity, 'status' => $state, 'message' => $message, 'problems_id' => 0,
    ], ['id' => $ids['servicestatus_' . $suffix]]);
}
$DB->delete('glpi_plugin_grcmanager_servicestatushistories', [
    'plugin_grcmanager_servicestatuses_id' => [$ids['servicestatus_A'], $ids['servicestatus_B']],
]);
