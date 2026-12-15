<?php

/**
 * Issue #1481 : droit de la rubrique « Accès et comptes ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-acces.sh.
 *
 * Profil « Securite ISO - acces seuls » (compte iso-acces, entité A) : lecture de la seule rubrique
 * des accès et des comptes. Jeu commun : tests/security/section-only-profile.php.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$accessOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::ACCESS,
    'Securite ISO - acces seuls',
    'iso-acces',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_access_only'] = $accessOnly['user'];
$ids['access_rights_pages'] = $accessOnly['pages'];
