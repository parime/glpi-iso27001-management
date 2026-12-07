<?php

/**
 * Issue #547 : dossiers d'homologation de securite. Fragment inclus par tests/security/setup.php
 * (jeu de donnees). Nom en 0547 : charge avant 1037-menu-sections, qui releve les ecrans du menu.
 *
 * - dossier de A, homologue, lie a l'application de A et au risque de A (liste, fiche, onglets) ;
 * - dossier de B, en preparation, lie a l'application de B (jamais montre aux profils de A).
 */

// 1082-cartography-lot3 remplace ensuite $ids['appliance_A'] par une autre application : la matrice
// lit l'onglet de l'application vraiment liee au dossier (accreditation_appliance_A / _B).
$ids['accreditation_appliance_A'] = (int) $ids['appliance_A'];
$ids['accreditation_appliance_B'] = (int) $ids['appliance_B'];
$ids['accreditation_A'] = $insertOnce('glpi_plugin_grcmanager_accreditations', [
    'name' => 'Homologation fictive securite A', 'entities_id' => $a, 'framework' => 'rgs',
    'status' => 'accredited', 'appliances_id' => $ids['accreditation_appliance_A'], 'users_id' => 2,
    'users_id_authority' => 2, 'scope' => 'Portail fictif', 'decision_date' => '2099-01-15',
    'validity_months' => 36, 'expiry_date' => '2102-01-15', 'signature_method' => 'session',
]);
$insertOnce('glpi_plugin_grcmanager_accreditations_items', [
    'plugin_grcmanager_accreditations_id' => (int) $ids['accreditation_A'],
    'itemtype' => \GlpiPlugin\Grcmanager\Risk::class, 'items_id' => (int) $ids['risk'],
]);
$ids['accreditation_B'] = $insertOnce('glpi_plugin_grcmanager_accreditations', [
    'name' => 'Homologation fictive securite B', 'entities_id' => $b, 'framework' => 'pssie',
    'status' => 'draft', 'appliances_id' => $ids['accreditation_appliance_B'],
]);
