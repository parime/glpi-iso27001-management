<?php

/**
 * Issue #832, lot 2 : flux Telnet entre deux sites (lieux GLPI) des entites A et B, pour que le
 * bloc du protocole applicatif et des sites de la fiche, ses controles et la vue par site de la
 * matrice soient parcourus. Objets nommes pour ce fragment (aucun objet partage remplace).
 * Fragment inclus par tests/security/setup.php.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['site_flux_' . $suffix . '1'] = $add(new \Location(), [
        'name' => 'Site flux securite ' . $suffix . '1', 'entities_id' => $entity,
    ]);
    $ids['site_flux_' . $suffix . '2'] = $add(new \Location(), [
        'name' => 'Site flux securite ' . $suffix . '2', 'entities_id' => $entity,
    ]);
    $ids['flow_detail_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\NetworkFlow(), [
        'name' => 'Flux Telnet securite ' . $suffix, 'flow_type' => 'internal',
        'source_label' => 'Admins securite ' . $suffix, 'destination_label' => 'Switchs securite ' . $suffix,
        'protocol' => 'tcp', 'ports' => '23', 'justification' => 'Ancien equipement', 'entities_id' => $entity,
        '_detail' => [
            'source_locations_id' => $ids['site_flux_' . $suffix . '1'],
            'destination_locations_id' => $ids['site_flux_' . $suffix . '2'],
        ],
    ]);
}
