<?php

/**
 * Issue #1907, lot 2 : un procès-verbal d'effacement dans A et un dans B, et le droit dédié pour le seul
 * gestionnaire de A (le Super-Admin ne l'a pas). Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1907-lot2-effacement.sh. Données fictives, rien n'est effacé.
 */

$disposalProfile = $DB->request([
    'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Securite ISO - gestionnaire A'],
])->current();
ProfileRight::updateProfileRights((int) ($disposalProfile['id'] ?? 0), ['plugin_grcmanager_gdpr_disposal' => PURGE]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $disposal = [
        'entities_id' => $entity, 'users_id' => 0, 'action' => 'trash', 'status' => 'done',
        'plugin_grcmanager_retentionrules_id' => $ids['retention_' . $suffix] ?? 0,
    ];
    $ids['disposal_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_retentiondisposals', $disposal + [
        'rule_snapshot'  => json_encode([
            'name' => 'Effacement securite ' . $suffix, 'reference' => 'RGPD, article 5.1.e', 'start_point' => '',
            'duration_value' => 1, 'duration_unit' => 'year', 'final_action' => 'delete',
            'last_review_date' => '2026-01-04',
        ]),
        'date_creation'  => '2026-01-05 10:00:00',
        'date_execution' => '2026-01-05 10:05:00',
    ]);
}
// Ligne qui suit les comptes : GLPI 12 fait ressaisir le mot de passe avant de les lire.
$ids['retention_accounts'] = $insertOnce('glpi_plugin_grcmanager_retentionrules', [
    'name' => 'Conservation comptes securite', 'entities_id' => 0, 'is_recursive' => 1, 'duration_value' => 5,
    'duration_unit' => 'year', 'final_action' => 'anonymize', 'source' => 'user',
]);
