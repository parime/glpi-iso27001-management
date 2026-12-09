<?php

/**
 * Issue #839 : conformité des postes (Intune, Defender for Endpoint). Fragment inclus par
 * tests/security/setup.php xss (données piégées).
 */

// Issue #839 : appareils piégés (page Conformité des postes, preuve A.8.8).
foreach (['intune', 'defender'] as $source) {
    $DB->update(
        'glpi_plugin_grcmanager_endpointdevices',
        [
            'name' => mb_substr($canary, 0, 255), 'os' => mb_substr($canary, 0, 255),
            'serial' => mb_substr($canary, 0, 255), 'health_status' => mb_substr($canary, 0, 64),
            'exposure_level' => mb_substr($canary, 0, 16), 'compliance' => mb_substr($canary, 0, 32),
            'cves' => mb_substr($canary, 0, 4000),
        ],
        ['device_key' => 'securite-839-' . $source . '-A']
    );
}
$out['control_a88'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.8.8'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
