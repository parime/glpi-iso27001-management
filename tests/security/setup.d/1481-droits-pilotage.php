<?php

/**
 * Issue #1481 : droit de la rubrique « Pilotage ». Fragment inclus par tests/security/setup.php
 * (jeu de données), lu par access-matrix.d/1481-droits-pilotage.sh.
 *
 * Profil « Securite ISO - pilotage seul » (compte iso-pilotage, entité A) : lecture de la seule
 * rubrique du pilotage. Jeu commun : tests/security/section-only-profile.php.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$pilotageOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::PILOTAGE,
    'Securite ISO - pilotage seul',
    'iso-pilotage',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_pilotage_only'] = $pilotageOnly['user'];
$ids['pilotage_rights_pages'] = $pilotageOnly['pages'];
