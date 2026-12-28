<?php

/**
 * Issue #1900 : service dont chaque champ saisi est piégé, pour xss-check.d/1900-service-assurance.sh.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso20000', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::reset();
$DB->insert('glpi_appliances', ['name' => $canary, 'entities_id' => (int) $ids['a'], 'is_recursive' => 0]);
$out['appliance_1900'] = (int) $DB->insertId();
$service1900 = ['appliances_id' => $out['appliance_1900']];
$insert('serviceassurances', $service1900 + [
    'target' => '99.500', 'comment' => $canary, 'demand' => $canary, 'date_review' => date('Y-m-d'),
    'review_comment' => $canary, 'users_id_review' => 2,
]);
$insert('serviceoutages', $service1900 + [
    'date_begin' => '2026-01-05 08:00:00', 'date_end' => '2026-01-05 09:00:00', 'comment' => $canary,
]);
$insert('servicemonths', $service1900 + [
    'month' => date('Y-m', (int) strtotime('first day of last month')), 'source' => 'entered', 'rate' => '99.900',
    'target' => '99.500', 'comment' => $canary, 'users_id' => 2, 'date_mod' => date('Y-m-d H:i:s'),
]);
$insert('servicecapacities', $service1900 + [
    'name' => $canary, 'unit' => mb_substr($canary, 0, 32), 'capacity' => 10, 'action' => $canary,
]);
