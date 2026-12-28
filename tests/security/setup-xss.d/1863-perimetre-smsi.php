<?php

/**
 * Issue #1863 : perimetre du SMSI pieges (declaration, elements, version en attente avec copie
 * figee et changements). Fragment inclus par tests/security/setup.php xss.
 */

// Une seule declaration par entite (cle unique) : celle de l'entite racine est remplacee.
$DB->delete('glpi_plugin_grcmanager_ismsscopes', ['entities_id' => 0]);
$out['isms_scope'] = $insert('ismsscopes', [
    'entities_id' => 0, 'is_recursive' => 1, 'statement' => $canary, 'boundaries_org' => $canary,
    'boundaries_physical' => $canary, 'boundaries_technical' => $canary, 'users_id_lastupdater' => 2,
]);
foreach (['included', 'excluded', 'interface'] as $kind) {
    $insert('ismsscopeitems', [
        'entities_id' => 0, 'kind' => $kind, 'itemtype' => '', 'items_id' => 0, 'label' => $canary,
        'justification' => $canary, 'nature' => $canary,
    ]);
}
$frozenItem = ['kind' => 'excluded', 'itemtype' => '', 'items_id' => 0, 'name' => $canary, 'label' => $canary,
    'justification' => $canary, 'nature' => $canary];
$out['isms_scope_version'] = $insert('ismsscopeversions', [
    'entities_id' => 0, 'is_recursive' => 1, 'version' => 999, 'status' => 'pending',
    'fingerprint' => hash('sha256', $canary),
    'snapshot' => json_encode(['statement' => $canary, 'items' => [$frozenItem]], JSON_UNESCAPED_UNICODE),
    'changes' => json_encode([
        'texts' => ['statement'], 'added' => [$frozenItem], 'removed' => [$frozenItem], 'since' => 1,
    ], JSON_UNESCAPED_UNICODE),
    'reason' => $canary, 'comment' => $canary, 'users_id' => 2, 'date_next_review' => '2099-01-01',
]);
$insert('ismsscopeversions_users', [
    'plugin_grcmanager_ismsscopeversions_id' => $out['isms_scope_version'],
    'users_id' => 2, 'status' => 'pending', 'comment' => $canary,
]);
