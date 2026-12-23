<?php

/**
 * Issue #850 : alerte CrowdStrike Falcon proposée (titre, poste, compte et description piégés) et
 * poste CrowdStrike sans ordinateur GLPI (nom, série, système piégés), affichés dans la revue de
 * l'import EDR. Fragment inclus par tests/security/setup.php xss. Relancé : rien n'est recréé.
 */

use GlpiPlugin\Grcmanager\Install\CrowdStrikeFalconTables;

if (countElementsInTable(CrowdStrikeFalconTables::ALERTS, ['external_id' => 'xss-850-falcon-alerte']) === 0) {
    $insert('crowdstrikefalconalerts', [
        'external_id'   => 'xss-850-falcon-alerte',
        'kind'          => 'alert',
        'name'          => mb_substr($canary, 0, 255),
        'detected_at'   => '2099-01-01 10:00:00',
        'severity'      => 'major',
        'hostname'      => mb_substr($canary, 0, 255),
        'username'      => mb_substr($canary, 0, 255),
        'agent_id'      => 'xss-850-falcon-poste',
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
        'data'          => (string) json_encode([
            'classification' => $canary, 'tactic' => $canary, 'technique' => $canary,
            'console_url'    => 'javascript:alert(1)',
        ], JSON_UNESCAPED_UNICODE),
        'status'        => 'pending',
        'date_creation' => '2099-01-01 10:00:00',
        'date_mod'      => '2099-01-01 10:00:00',
    ]);
}
if (countElementsInTable(CrowdStrikeFalconTables::DEVICES, ['device_id' => 'xss-850-falcon-poste']) === 0) {
    $insert('crowdstrikefalcondevices', [
        'device_id'     => 'xss-850-falcon-poste',
        'computer_name' => mb_substr($canary, 0, 255),
        'serial'        => mb_substr($canary, 0, 255),
        'os'            => mb_substr($canary, 0, 255),
        'agent_version' => mb_substr($canary, 0, 64),
        'status'        => mb_substr($canary, 0, 32),
        'is_active'     => 1,
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
    ]);
}
