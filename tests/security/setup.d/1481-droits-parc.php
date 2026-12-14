<?php

/**
 * Issue #1481 : droit de la rubrique « Sécurité du parc ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-parc.sh.
 *
 * Profil « Securite ISO - parc seul » (compte iso-parc, entité A) : lecture de la seule rubrique
 * de la sécurité du parc. Jeu commun : tests/security/section-only-profile.php.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$parkOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::ASSET,
    'Securite ISO - parc seul',
    'iso-parc',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_park_only'] = $parkOnly['user'];
$ids['park_rights_pages'] = $parkOnly['pages'];
