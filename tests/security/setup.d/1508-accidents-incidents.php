<?php

/**
 * Issue #1508 (lot 2) : accidents du travail, incidents et presque-accidents (ISO 45001, 10.2).
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1508-accidents-incidents.sh et
 * xss-check.d/1508-accidents-incidents.sh.
 *
 * - un presque-accident dans l'entité A (« Evenement SST A ») et un dans l'entité B.
 * Les comptes iso-sst, iso-sst-sans-norme et iso-sst-sans-rubrique du fragment
 * 1508-risques-professionnels.php servent aussi à cette page : mêmes droits exigés. Rien n'est créé
 * au second passage.
 */

use GlpiPlugin\Grcmanager\Install\WorkIncidentTables;

foreach (['A' => $a, 'B' => $b] as $suffixEvent1508 => $entityEvent1508) {
    $ids['work_incident_' . $suffixEvent1508] = $insertOnce(WorkIncidentTables::TABLE, [
        'entities_id' => $entityEvent1508,
        'name'        => 'Evenement SST ' . $suffixEvent1508,
        'event_type'  => 'near_miss',
        'event_date'  => '2020-01-01',
        'work_unit'   => 'Unite 1508-' . $suffixEvent1508,
        'status'      => 'reported',
    ]);
}
