<?php

/**
 * Issue #850 : alerte Sophos Central proposée (titre, poste, compte et catégorie piégés) et poste
 * Sophos sans ordinateur GLPI (nom, série, système piégés), affichés dans la revue de l'import EDR.
 * Fragment inclus par tests/security/setup.php xss. Relancé : rien n'est recréé.
 */

use GlpiPlugin\Grcmanager\Install\SophosCentralTables;

if (countElementsInTable(SophosCentralTables::ALERTS, ['external_id' => 'xss-850-alerte-fictive']) === 0) {
    $insert('sophoscentralalerts', [
        'external_id'   => 'xss-850-alerte-fictive',
        'kind'          => 'alert',
        'name'          => mb_substr($canary, 0, 255),
        'detected_at'   => '2099-01-01 10:00:00',
        'severity'      => 'major',
        'hostname'      => mb_substr($canary, 0, 255),
        'username'      => mb_substr($canary, 0, 255),
        'agent_id'      => 'xss-850-poste',
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
        'data'          => (string) json_encode([
            'classification' => $canary, 'console_url' => 'javascript:alert(1)',
        ], JSON_UNESCAPED_UNICODE),
        'status'        => 'pending',
        'date_creation' => '2099-01-01 10:00:00',
        'date_mod'      => '2099-01-01 10:00:00',
    ]);
}
if (countElementsInTable(SophosCentralTables::ENDPOINTS, ['endpoint_id' => 'xss-850-poste']) === 0) {
    $insert('sophoscentralendpoints', [
        'endpoint_id'   => 'xss-850-poste',
        'computer_name' => mb_substr($canary, 0, 255),
        'serial'        => mb_substr($canary, 0, 255),
        'os'            => mb_substr($canary, 0, 255),
        'health'        => 'bad',
        'is_active'     => 1,
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
    ]);
}
