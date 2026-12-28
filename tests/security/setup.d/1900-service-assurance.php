<?php

/**
 * Issue #1900 : disponibilité et capacité des applications des entités A et B, pour la matrice d'accès
 * (access-matrix.d/1900-service-assurance.sh). Le référentiel ISO/IEC 20000-1 est activé par le fragment
 * 1810. Le fragment se relance sans effet.
 */

foreach (['A', 'B'] as $suffix) {
    $service1900 = ['appliances_id' => (int) $ids['appliance_' . $suffix]];
    $insertOnce(\GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables::SERVICES, $service1900 + [
        'target' => '99.500', 'comment' => 'Mesure disponibilite service ' . $suffix,
    ]);
    $ids['outage_1900_' . $suffix] = $insertOnce(
        \GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables::OUTAGES,
        $service1900 + [
            'date_begin' => '2026-01-05 08:00:00', 'date_end' => '2026-01-05 09:00:00',
            'comment'    => 'Arret securite service ' . $suffix,
        ]
    );
}
