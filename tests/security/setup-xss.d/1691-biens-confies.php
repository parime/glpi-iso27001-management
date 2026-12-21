<?php

/**
 * Issue #1691 : bien confié piégé (désignation, propriétaire, état à la réception, protection convenue)
 * de l'entité A et son événement piégé (description). Fragment inclus par tests/security/setup.php xss,
 * vérifié par xss-check.d/1691-biens-confies.sh (liste, fiche, onglet des événements).
 */

$update('entrustedproperties', [
    'name'                => mb_substr($canary, 0, 255),
    'owner_name'          => mb_substr($canary, 0, 255),
    'reception_condition' => $canary,
    'care_conditions'     => $canary,
], (int) $ids['entrusted_A']);
$update('entrustedpropertyevents', ['description' => $canary], (int) $ids['entrusted_event_A']);
