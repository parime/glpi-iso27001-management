<?php

/**
 * Issue #1901 : accord, rapport et revue pieges (textes saisis, noms figes dans les donnees). Fragment
 * inclus par tests/security/setup.php xss.
 */

$out['serviceagreement_xss'] = $insert('serviceagreements', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'customer_contacts' => $canary, 'comment' => $canary,
    'status' => 'active',
]);
$serviceParent = [
    'entities_id' => (int) $ids['a'], 'name' => $canary,
    'plugin_grcmanager_serviceagreements_id' => $out['serviceagreement_xss'],
];
$insert('serviceagreementitems', [
    'plugin_grcmanager_serviceagreements_id' => $out['serviceagreement_xss'], 'itemtype' => 'Appliance',
    'items_id' => (int) $ids['appliance_A'],
]);
$out['servicereport_xss'] = $insert('servicereports', $serviceParent + [
    'comment' => $canary, 'period_start' => '2026-01-01', 'period_end' => '2026-03-31',
]);
$out['servicereview_xss'] = $insert('servicereviews', $serviceParent + [
    'review_date' => '2026-04-15', 'participants' => $canary, 'performance' => $canary, 'complaints' => $canary,
    'upcoming_changes' => $canary, 'conclusions' => $canary,
]);
$out['servicereview_closed_xss'] = $insert('servicereviews', $serviceParent + [
    'review_date' => '2026-04-15', 'participants' => $canary, 'conclusions' => $canary, 'status' => 'closed',
    'date_closed' => '2026-04-16 10:00:00',
    'data' => json_encode(['actions' => [['id' => 99999999, 'name' => $canary, 'status' => 'open']]]),
]);
