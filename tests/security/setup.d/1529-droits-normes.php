<?php

/**
 * Issue #1529 : profil « mesures sans le SMSI » : lecture de la rubrique des mesures, sans l'accès à
 * la norme ISO 27001. Les mesures s'ouvrent, la Déclaration d'applicabilité (propre au SMSI) non.
 * Fragment inclus par tests/security/setup.php (mêmes variables).
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

$rights = array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
    Installer::RIGHT_NAME      => 0,
    Installer::SENSITIVE_RIGHT => 0,
    Installer::GDPR_RIGHT      => 0,
];
$rights[SectionRights::CONTROL] = READ;
$ids['user_control_without_isms'] = $userId(
    'iso-mesures-sans-smsi',
    $a,
    $profileId('Securite ISO - mesures sans SMSI', $rights)
);
