<?php

/**
 * Issue #880 : risque piégé de A et commentaire piégé de sa technique MITRE ATLAS (onglet du risque,
 * vue MITRE ATLAS du catalogue de risques). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['atlas_risk'] = $insert('risks', [
    'title' => $canary, 'description' => $canary, 'entities_id' => (int) $ids['a'],
    'status' => 'identified', 'date_creation' => date('Y-m-d H:i:s'),
]);
$out['atlas_link'] = $insert('riskatlastechniques', [
    'plugin_grcmanager_risks_id' => $out['atlas_risk'],
    'technique'                  => 'AML.T0051',
    'comment'                    => $canary,
    'date_creation'              => date('Y-m-d H:i:s'),
]);
