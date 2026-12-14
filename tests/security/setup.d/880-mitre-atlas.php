<?php

/**
 * Issue #880 : catalogue MITRE ATLAS (activé dans tests/security/setup.php). Fragment inclus par
 * tests/security/setup.php (jeu de donnees).
 *
 * Une technique ATLAS rattachée au risque de A et une autre au risque de B, avec un commentaire
 * propre à chaque entité : l'onglet du risque de B n'est jamais montré aux profils de A.
 */

$atlasLinks = [
    'atlas_A' => ['risk', 'AML.T0051', 'Atlas securite A'],
    'atlas_B' => ['risk_B', 'AML.T0020', 'Atlas securite B'],
];
foreach ($atlasLinks as $key => [$riskKey, $technique, $comment]) {
    $ids[$key] = $insertOnce('glpi_plugin_grcmanager_riskatlastechniques', [
        'plugin_grcmanager_risks_id' => (int) $ids[$riskKey],
        'technique'                  => $technique,
        'comment'                    => $comment,
    ]);
}
