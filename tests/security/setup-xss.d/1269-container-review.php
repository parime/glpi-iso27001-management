<?php

/**
 * Issue #1269 : compte de plateforme de conteneurs piégé dans la campagne de A (onglet de la campagne).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$DB->update('glpi_plugin_grcmanager_accessreviews_containeraccounts', [
    'source' => mb_substr($canary, 0, 255), 'account' => mb_substr($canary, 0, 255),
    'role' => mb_substr($canary, 0, 255), 'scope' => $canary, 'kind' => mb_substr($canary, 0, 32),
    'findings' => json_encode([['code' => 'x', 'label' => mb_substr($canary, 0, 255), 'severity' => 'high']]),
    'reasons' => json_encode([$canary]), 'url' => 'javascript:alert(1)',
], ['plugin_grcmanager_accessreviews_id' => (int) $ids['campaign_A']]);
