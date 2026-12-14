<?php

/**
 * Issue #1558 : classification des actifs (droit commun du SMSI) dans l'analyse d'impact (rubrique
 * Risques). Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1558-classification-impact.sh.
 *
 * Profil « Securite ISO - risques et applications » (compte iso-risques-app, entité A) : lecture de la
 * rubrique « Risques » et des applications, sans le droit commun du SMSI ni les registres sensibles.
 * « Application securite A », déjà classée au jeu de données (disponibilité haute, RTO, RPO), ne doit
 * pas figurer dans l'export pour le plan de continuité de ce profil ; le super-admin l'y voit.
 *
 * Rien n'est créé au second passage : profil et compte sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;

$userId('iso-risques-app', $a, $profileId('Securite ISO - risques et applications', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::RISK                  => READ,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    'appliance'                          => READ,
]));
