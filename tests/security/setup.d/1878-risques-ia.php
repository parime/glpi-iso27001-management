<?php

/**
 * Issue #1878 : grille des risques d'IA. Le referentiel iso23894 est active par 1037-menu-sections.php. Un
 * systeme de A est relie a un risque de A et a un risque de B, que les profils limites a A ne doivent pas
 * voir nomme. Fragment inclus par tests/security/setup.php.
 */

use GlpiPlugin\Grcmanager\Install\AiSystemRiskTables;

$ids['aisystem_1878'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA grille securite A', 'entities_id' => $a, 'org_role' => 'deployer',
    'risk_category' => 'minimal', 'status' => 'evaluation', 'review_months' => 0,
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['airisk_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_risks', [
        'title' => 'Risque IA grille securite ' . $suffix, 'entities_id' => $entity, 'category' => 'technical',
        'status' => 'identified',
    ]);
    $insertOnce(AiSystemRiskTables::TABLE, [
        'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1878'], 'topic' => 'B.4',
        'plugin_grcmanager_risks_id' => (int) $ids['airisk_' . $suffix],
    ]);
}
