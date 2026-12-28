<?php

/**
 * Issue #1897 : alertes de crise. Fragment inclus par tests/security/setup.php (jeu de données).
 *
 * Une alerte réelle en cours par plan de continuité (A et B), sans suite automatique. Celle de A appelle
 * iso-sans-droit, qui n'a aucun droit sur le plugin : il répond à son alerte, et à elle seule. Heure de
 * lancement et réponses remises à neuf à chaque passage (une alerte s'éteint après 24 heures).
 */

use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\Install\CrisisAlertTables;

\Config::setConfigurationValues('plugin:grcmanager', ['crisis_alert_enabled' => '1']);
foreach (['A' => [$a, $noRight], 'B' => [$b, 2]] as $suffix => [$entity, $person]) {
    $ids['crisisalert_' . $suffix] = $insertOnce(CrisisAlertTables::ALERTS, [
        'entities_id' => $entity, 'itemtype' => ContinuityPlan::class,
        'items_id'    => (int) $ids['continuityplan_' . $suffix],
        'subject'     => 'Alerte securite ' . $suffix, 'message' => 'Message securite ' . $suffix,
        'users_id'    => 2,
    ]);
    $DB->update(CrisisAlertTables::ALERTS, [
        'status'     => 'running', 'is_auto' => 0, 'delay_minutes' => 240, 'started_at' => date('Y-m-d H:i:s'),
        'ended_at'   => null, 'end_reason' => '',
    ], ['id' => $ids['crisisalert_' . $suffix]]);
    $recipient = $insertOnce(CrisisAlertTables::RECIPIENTS, [
        CrisisAlertTables::ALERT_FK => $ids['crisisalert_' . $suffix],
        'chain_label'               => 'Chaine securite ' . $suffix, 'users_id' => $person,
    ]);
    $DB->update(CrisisAlertTables::RECIPIENTS, [
        'state' => 'notified', 'notified_at' => date('Y-m-d H:i:s'), 'answered_at' => null, 'confirmed_at' => null,
    ], ['id' => $recipient]);
}
