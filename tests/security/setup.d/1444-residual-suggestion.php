<?php

/**
 * Issue #1444 : cotation résiduelle proposée. Fragment inclus par tests/security/setup.php (jeu de
 * données).
 *
 * - un risque accepté dans A, sans propriétaire, lié à la mesure A.8.20 de la SoA de son entité dont
 *   le dernier test est inefficace : alerte « mesure en échec » et proposition à accepter ;
 * - le même dans B, jamais montré aux profils de A.
 */

// SoA créées plus tôt dans le jeu de données : relire la liste des entités qui ont la leur.
\GlpiPlugin\Grcmanager\EntityPerimeter::reset();
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    // Mesure A.8.20 de la SoA qui s'applique à l'entité (la sienne, sinon celle de la racine), avec un
    // dernier test inefficace. A.8.20 porte aussi la preuve de la surface d'attaque (#856) : la fiche de
    // la mesure, atteinte depuis l'onglet du risque, garde le lien vers front/attacksurface.php pour le
    // parcours des pages (5 variantes au plus par page).
    $suggestionControl = \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode((int) $entity)['A.8.20'] ?? 0;
    if ($suggestionControl > 0) {
        $insertOnce('glpi_plugin_grcmanager_controltests', [
            'plugin_grcmanager_controls_id' => $suggestionControl, 'test_date' => '2026-11-02',
            'method' => 'inspection', 'result' => 'ineffective', 'users_id' => 2, 'users_id_recorder' => 2,
            'review_status' => '', 'comment' => 'Test securite echec 1444', 'date_creation' => '2026-11-02 10:00:00',
        ]);
    }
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
