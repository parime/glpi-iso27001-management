<?php

/**
 * Issue #1691 : biens confiés par les clients ou les prestataires externes (ISO 9001, 8.5.3). Fragment
 * inclus par tests/security/setup.php, lu par access-matrix.d/1691-biens-confies.sh et
 * xss-check.d/1691-biens-confies.sh.
 *
 * - un bien confié dans l'entité A (« Bien confie A ») et un dans l'entité B, chacun avec un dommage
 *   enregistré ;
 * - les profils de contrôle sont ceux du fragment setup.d/1507-elements-non-conformes.php
 *   (iso-sortie-nc, iso-sortie-nc-sans-norme, iso-sortie-nc-sans-rubrique) : mêmes droits attendus.
 * Rien n'est créé au second passage : biens et événements sont retrouvés.
 */

use GlpiPlugin\Grcmanager\EntrustedProperty;
use GlpiPlugin\Grcmanager\Install\EntrustedPropertyTables;

foreach (['A' => $a, 'B' => $b] as $suffixProperty1691 => $entityProperty1691) {
    $ids['entrusted_' . $suffixProperty1691] = $insertOnce(EntrustedPropertyTables::TABLE, [
        'entities_id'   => $entityProperty1691,
        'name'          => 'Bien confie ' . $suffixProperty1691,
        'owner_type'    => 'customer',
        'owner_name'    => 'Client 1691-' . $suffixProperty1691,
        'received_date' => '2020-01-01',
        'status'        => 'held',
    ]);
    $ids['entrusted_event_' . $suffixProperty1691] = $insertOnce(EntrustedPropertyTables::EVENTS, [
        EntrustedProperty::FK => $ids['entrusted_' . $suffixProperty1691],
        'kind'                => 'damage',
        'event_date'          => '2020-01-02',
        'description'         => 'Dommage 1691-' . $suffixProperty1691,
    ]);
}
