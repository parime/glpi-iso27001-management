<?php

/**
 * Issue #1444 : cotation résiduelle proposée. Fragment inclus par tests/security/setup.php (jeu de
 * données).
 *
 * - un risque accepté dans A, sans propriétaire, lié à la mesure A.7.14 de la SoA racine dont le
 *   dernier test est inefficace : alerte « mesure en échec » et proposition à accepter ;
 * - le même dans B, jamais montré aux profils de A.
 */

$suggestionControl = \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode(0)['A.7.14'] ?? 0;
if ($suggestionControl > 0) {
    $insertOnce('glpi_plugin_grcmanager_controltests', [
        'plugin_grcmanager_controls_id' => $suggestionControl, 'test_date' => '2026-11-02',
        'method' => 'inspection', 'result' => 'ineffective', 'users_id' => 2, 'users_id_recorder' => 2,
        'review_status' => '', 'comment' => 'Test securite echec 1444', 'date_creation' => '2026-11-02 10:00:00',
    ]);
}
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $riskKey = 'suggestion_risk_' . $suffix;
    $ids[$riskKey] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
        'title'       => 'Risque propose securite ' . $suffix,
        'entities_id' => $entity,
        'probability' => 'probable',
        'impact'      => 'high',
        'treatment'   => 'accept',
        'status'      => 'accepted',
    ]);
    $link = [
        'plugin_grcmanager_controls_id' => $suggestionControl,
        'plugin_grcmanager_risks_id'    => (int) $ids[$riskKey],
    ];
    if ($suggestionControl > 0 && countElementsInTable('glpi_plugin_grcmanager_controls_risks', $link) === 0) {
        $insertOnce('glpi_plugin_grcmanager_controls_risks', $link + ['date_creation' => '2026-11-02 10:00:00']);
    }
}
