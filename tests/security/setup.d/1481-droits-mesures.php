<?php

/**
 * Issue #1481 : droit de la rubrique « Mesures de sécurité (SoA) ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-mesures.sh.
 *
 * Profil « Securite ISO - mesures seules » (compte iso-mesures, entité A) : lecture de la seule
 * rubrique des mesures. Jeu commun : tests/security/section-only-profile.php (le droit est recréé
 * par la migration, chaque profil du jeu reçoit la valeur de son droit commun).
 */

use GlpiPlugin\Grcmanager\SectionRights;

$sectionOnly = require __DIR__ . '/../section-only-profile.php';
$controlOnly = $sectionOnly(
    SectionRights::CONTROL,
    'Securite ISO - mesures seules',
    'iso-mesures',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_control_only'] = $controlOnly['user'];
$ids['control_rights_pages'] = $controlOnly['pages'];
