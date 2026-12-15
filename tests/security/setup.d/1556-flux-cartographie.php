<?php

/**
 * Issue #1556 : calque des flux de la cartographie sous le droit de la matrice des flux. Fragment
 * inclus par tests/security/setup.php (jeu de données), lu par access-matrix.d/1556-flux-cartographie.sh.
 *
 * - Profil « Securite ISO - risques et parc » (compte iso-risques-parc, entité A) : lecture de la
 *   rubrique « Risques » et des ordinateurs, sans le droit des registres sensibles (matrice des flux).
 * - Un flux de la matrice de A, du PC de A vers « PC garantie securite A » (déjà au jeu de données),
 *   avec des ports reconnaissables (15560) : le profil ci-dessus ne doit voir ni le flux ni ses ports
 *   dans la cartographie ; le lecteur et le super-admin, qui ont le droit des registres sensibles, les
 *   voient.
 *
 * Rien n'est créé au second passage : profil, compte et flux sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;

$userId('iso-risques-parc', $a, $profileId('Securite ISO - risques et parc', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::RISK                  => READ,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    'computer'                           => READ,
]));

$flowTarget = new Computer();
$flowTarget->getFromDBByCrit(['name' => 'PC garantie securite A', 'entities_id' => $a]);
$ids['computer_flow_A'] = (int) $flowTarget->getID();
$insertOnce('glpi_plugin_grcmanager_networkflows', [
    'name' => 'Flux 1556 securite', 'flow_type' => 'internal', 'entities_id' => $a,
    'source_itemtype' => 'Computer', 'source_items_id' => $ids['computer_A'],
    'destination_itemtype' => 'Computer', 'destination_items_id' => $ids['computer_flow_A'],
    'protocol' => 'tcp', 'ports' => '15560', 'is_active' => 1,
]);
