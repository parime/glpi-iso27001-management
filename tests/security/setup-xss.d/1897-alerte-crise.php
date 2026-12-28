<?php

/**
 * Issue #1897 : alertes de crise piégées (objet, message, nom de la chaîne), adressées au super-admin et
 * lancées depuis le plan piégé et l'exercice piégé. Fragment inclus par tests/security/setup.php xss.
 */

\Config::setConfigurationValues('plugin:grcmanager', ['crisis_alert_enabled' => '1']);
foreach (
    [
        'crisisalert_plan' => ['GlpiPlugin\Grcmanager\ContinuityPlan', (int) $out['continuityplan'], (int) $ids['a']],
        'crisisalert_room' => ['GlpiPlugin\Grcmanager\CrisisExercise', (int) $out['exercise'], (int) $ids['b']],
    ] as $key => [$itemtype, $itemsId, $entity]
) {
    $out[$key] = $insert('crisisalerts', [
        'entities_id' => $entity, 'itemtype' => $itemtype, 'items_id' => $itemsId, 'subject' => $canary,
        'message' => $canary, 'status' => 'running', 'delay_minutes' => 240, 'users_id' => 2,
        'started_at' => date('Y-m-d H:i:s'),
    ]);
    $insert('crisisalertrecipients', [
        'plugin_grcmanager_crisisalerts_id' => $out[$key], 'chain_label' => $canary, 'users_id' => 2,
        'state' => 'notified', 'notified_at' => date('Y-m-d H:i:s'),
    ]);
}
