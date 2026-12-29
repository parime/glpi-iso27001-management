<?php

/**
 * Issue #1918 : alerte Trend Vision One proposée (titre, poste, compte et description piégés) et
 * poste Trend sans ordinateur GLPI (nom, série, système piégés), affichés dans la revue de
 * l'import EDR. Fragment inclus par tests/security/setup.php xss. Relancé : rien n'est recréé.
 */

use GlpiPlugin\Grcmanager\Install\TrendVisionOneTables;

if (countElementsInTable(TrendVisionOneTables::ALERTS, ['external_id' => 'xss-1918-trendv1-alerte']) === 0) {
    $insert('trendvisiononealerts', [
        'external_id'   => 'xss-1918-trendv1-alerte',
        'kind'          => 'alert',
        'name'          => mb_substr($canary, 0, 255),
        'detected_at'   => '2099-01-01 10:00:00',
        'severity'      => 'major',
        'hostname'      => mb_substr($canary, 0, 255),
        'username'      => mb_substr($canary, 0, 255),
        'agent_id'      => 'xss-1918-trendv1-poste',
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
if (countElementsInTable(TrendVisionOneTables::ENDPOINTS, ['agent_guid' => 'xss-1918-trendv1-poste']) === 0) {
    $insert('trendvisiononeendpoints', [
        'agent_guid'    => 'xss-1918-trendv1-poste',
        'computer_name' => mb_substr($canary, 0, 255),
        'serial'        => mb_substr($canary, 0, 255),
        'os'            => mb_substr($canary, 0, 255),
        'agent_version' => mb_substr($canary, 0, 64),
        'type'          => mb_substr($canary, 0, 16),
        'sensor_status' => mb_substr($canary, 0, 16),
        'isolation'     => mb_substr($canary, 0, 16),
        'is_active'     => 1,
        'computers_id'  => 0,
        'entities_id'   => (int) $ids['a'],
    ]);
}
