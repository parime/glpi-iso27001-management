<?php

/**
 * Issue #1890 : obligations AI Act piegees (nom du systeme, base de l'UE, lieu des journaux, justification,
 * document de preuve, responsable). Fragment inclus par tests/security/setup.php xss.
 */

$out['aisystem_1890'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'org_role' => 'deployer', 'risk_category' => 'high',
    'status' => 'approved', 'review_months' => 0,
]);
$DB->insert('glpi_users', ['name' => 'xss-1890', 'realname' => $canary, 'firstname' => $canary, 'is_active' => 1]);
$user1890 = (int) $DB->insertId();
$DB->insert('glpi_documents', ['name' => $canary, 'entities_id' => (int) $ids['a']]);
$document1890 = (int) $DB->insertId();
$DB->insert('glpi_documents_items', [
    'documents_id' => $document1890, 'itemtype' => \GlpiPlugin\Grcmanager\AiSystem::class,
    'items_id' => $out['aisystem_1890'], 'entities_id' => (int) $ids['a'],
]);
$insert('aisystems_aiact', [
    'plugin_grcmanager_aisystems_id' => $out['aisystem_1890'], 'also_provider' => 1,
    'eu_database_reference' => $canary, 'log_location' => $canary,
]);
$insert('aisystems_overseers', [
    'plugin_grcmanager_aisystems_id' => $out['aisystem_1890'], 'users_id' => $user1890,
]);
$insert('aisystems_obligations', [
    'plugin_grcmanager_aisystems_id' => $out['aisystem_1890'], 'code' => 'use_instructions', 'status' => 'done',
    'justification' => $canary, 'users_id' => $user1890, 'documents_id' => $document1890,
    'users_id_editor' => $user1890,
]);
