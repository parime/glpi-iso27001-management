<?php

/**
 * Issue #885 : validation en plusieurs etapes des modifications de cotation. Fragment inclus par
 * tests/security/setup.php (jeu de donnees), rejouable sans doublon ; nomme pour passer avant
 * 1037-menu-sections.php (file de « Mon espace »). La validation reste desactivee (les scenarios
 * d'edition modifient la cotation des autres risques) : l'onglet « Validation de la cotation » est
 * montre parce que ces risques ont une demande.
 *
 * - un risque dans A et un dans B, chacun avec une demande en attente faite par le super-admin ;
 * - groupe valideur dont le gestionnaire limite a A est membre (pas le lecteur) : il peut trancher
 *   la demande de A, jamais celle de B (autre entite).
 */

$ids['rating_group'] = $add(new \Group(), [
    'name'         => 'Groupe valideurs cotation securite',
    'entities_id'  => 0,
    'is_recursive' => 1,
]);
$insertOnce('glpi_groups_users', ['groups_id' => (int) $ids['rating_group'], 'users_id' => (int) $manager]);

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $riskKey = 'rating_risk_' . $suffix;
    $ids[$riskKey] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
        'title'       => 'Risque cotation securite ' . $suffix,
        'entities_id' => $entity,
        'probability' => 'possible',
        'impact'      => 'medium',
    ]);
    $ids['rating_request_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_riskratingrequests', [
        'plugin_grcmanager_risks_id' => (int) $ids[$riskKey],
        'entities_id'                => (int) $entity,
        'users_id'                   => 2,
        'status'                     => 'pending',
        'current_step'               => 1,
        'total_steps'                => 1,
        'step_groups'                => (string) json_encode([(int) $ids['rating_group']]),
        'changes'                    => (string) json_encode([
            'probability' => ['before' => 'possible', 'after' => 'probable'],
        ]),
        'levels'                     => (string) json_encode([
            'before' => ['initial' => 'medium', 'residual' => ''],
            'after'  => ['initial' => 'high', 'residual' => ''],
        ]),
        'comment'                    => 'Motif cotation securite ' . $suffix,
        'date_creation'              => '2026-10-01 10:00:00',
        'date_mod'                   => '2026-10-01 10:00:00',
    ]);
}
