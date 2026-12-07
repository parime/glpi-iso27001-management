<?php

/**
 * Issue #875 : domaine, émetteur du certificat, enregistrements SPF et CAA piégés (bloc « Posture
 * externe » de l'onglet Sécurité de la fiche Fournisseur, preuve A.5.19). Fragment inclus par
 * tests/security/setup.php xss.
 */

use GlpiPlugin\Grcmanager\Install\SupplierPostureTables;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\SupplierPostureRules;

$postureResult = (string) json_encode(SupplierPostureRules::analyse(
    ['resolved' => true, 'mx' => [$canary], 'txt' => ['v=spf1 ' . $canary . ' -all'],
        'dmarc' => ['v=DMARC1; p=reject; rua=' . $canary], 'caa' => ['issue ' . $canary]],
    ['status' => 'ok', 'host' => mb_substr($canary, 0, 253), 'trusted' => true, 'issuer' => $canary,
        'expires' => '2099-01-01', 'protocol' => mb_substr($canary, 0, 16)],
    ['status' => 'ok', 'expires' => '2099-01-01']
));
$postureRow = [
    'domain'     => mb_substr($canary, 0, 253),
    'result'     => $postureResult,
    'last_check' => date('Y-m-d H:i:s'),
];
if (countElementsInTable(SupplierPostureTables::POSTURES, ['suppliers_id' => $ids['supplier']]) === 0) {
    $DB->insert(SupplierPostureTables::POSTURES, $postureRow + [
        'suppliers_id' => $ids['supplier'],
        'entities_id'  => (int) ($DB->request([
            'SELECT' => 'entities_id', 'FROM' => 'glpi_suppliers', 'WHERE' => ['id' => $ids['supplier']],
        ])->current()['entities_id'] ?? 0),
    ]);
} else {
    $DB->update(SupplierPostureTables::POSTURES, $postureRow, ['suppliers_id' => $ids['supplier']]);
}
// Mesure A.5.19 (preuve de la posture externe des fournisseurs).
$out['control_a519'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.5.19'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
