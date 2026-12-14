<?php

/**
 * Issue #1481 : droit de la rubrique « Réglementations ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-reglementations.sh.
 *
 * Profil « Securite ISO - reglementations seules » (compte iso-reglementations, entité A) : lecture
 * de la seule rubrique des réglementations. Jeu commun : tests/security/section-only-profile.php.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$regulationOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::REGULATION,
    'Securite ISO - reglementations seules',
    'iso-reglementations',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_regulation_only'] = $regulationOnly['user'];
$ids['regulation_rights_pages'] = $regulationOnly['pages'];
