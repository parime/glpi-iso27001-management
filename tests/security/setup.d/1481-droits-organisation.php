<?php

/**
 * Issue #1481 : droit de la rubrique « Organisation du SMSI ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-organisation.sh.
 *
 * Profil « Securite ISO - organisation seule » (compte iso-organisation, entité A) : lecture de la
 * seule rubrique de l'organisation du SMSI. Jeu commun : tests/security/section-only-profile.php.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$organisationOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::ORGANISATION,
    'Securite ISO - organisation seule',
    'iso-organisation',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_organisation_only'] = $organisationOnly['user'];
$ids['organisation_rights_pages'] = $organisationOnly['pages'];
