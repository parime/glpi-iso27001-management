<?php

/**
 * Issue #1869 : veille reglementaire (A.5.31, 4.2). Fragment inclus par tests/security/setup.php (jeu de
 * donnees).
 *
 * - evolution applicable dans A et dans B, avec une action ouverte chacune (B jamais montree a A) ;
 * - publication a trier, commune a toutes les entites.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['regulatorychange_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_regulatorychanges', [
        'name' => 'Evolution fictive securite ' . $suffix, 'entities_id' => $entity, 'nature' => 'guidance',
        'status' => 'applicable', 'users_id' => 2, 'impact' => 'Impact fictif securite ' . $suffix,
        'users_id_qualification' => 2, 'date_qualification' => date('Y-m-d 08:00:00'),
        'date_creation' => date('Y-m-d 08:00:00'),
    ]);
    $ids['regulatorychangetask_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_regulatorychangetasks', [
        'plugin_grcmanager_regulatorychanges_id' => (int) $ids['regulatorychange_' . $suffix],
        'entities_id' => $entity, 'area' => 'policy', 'name' => 'Action fictive securite ' . $suffix,
        'status' => 'open',
    ]);
}
$ids['regulatoryfeeditem'] = $insertOnce('glpi_plugin_grcmanager_regulatoryfeeditems', [
    'source' => 'cnil', 'hash' => hash('sha256', 'https://www.cnil.fr/fr/fictif-securite'),
    'name' => 'Publication fictive securite', 'link' => 'https://www.cnil.fr/fr/fictif-securite',
    'status' => 'new', 'published' => date('Y-m-d'), 'last_seen' => date('Y-m-d'),
]);
