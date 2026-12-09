<?php

/**
 * Issue #850 : détection ESET PROTECT proposée (titre, poste, compte et catégorie piégés) et poste
 * ESET sans ordinateur GLPI (nom, série, système piégés), affichés dans la revue de l'import EDR.
 * Fragment inclus par tests/security/setup.php xss. Relancé : rien n'est recréé.
 */

use GlpiPlugin\Grcmanager\Install\EsetProtectTables;

if (countElementsInTable(EsetProtectTables::ALERTS, ['external_id' => 'xss-850-eset-detection']) === 0) {
    $insert('esetprotectalerts', [
        'external_id'   => 'xss-850-eset-detection',
        'kind'          => 'alert',
        'name'          => mb_substr($canary, 0, 255),
        'detected_at'   => '2099-01-01 10:00:00',
        'severity'      => 'major',
        'hostname'      => mb_substr($canary, 0, 255),
        'username'      => mb_substr($canary, 0, 255),
        'agent_id'      => 'xss-850-eset-poste',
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
if (countElementsInTable(EsetProtectTables::DEVICES, ['device_uuid' => 'xss-850-eset-poste']) === 0) {
    $insert('esetprotectdevices', [
        'device_uuid'   => 'xss-850-eset-poste',
        'computer_name' => mb_substr($canary, 0, 255),
        'display_name'  => mb_substr($canary, 0, 255),
        'serial'        => mb_substr($canary, 0, 255),
        'os'            => mb_substr($canary, 0, 255),
        'components'    => mb_substr($canary, 0, 255),
        'functionality' => 'required',
        'enrollment'    => 'finished',
        'is_active'     => 1,
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
    ]);
}
