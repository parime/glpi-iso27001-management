<?php

/**
 * Issue #1106 : ticket Forgejo piege (titre, etiquettes, lien) sur l'application Forgejo de A.
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$DB->update('glpi_plugin_grcmanager_codesecurityalerts', [
    'title' => mb_substr($canary, 0, 255), 'detail' => mb_substr($canary, 0, 255), 'url' => $canary,
], ['appliances_id' => (int) ($ids['appliance_forgejo_A'] ?? 0)]);
