<?php

/**
 * Issue #1625 : profil technicien qui n'a, dans le plugin, que la ligne « Incidents de sécurité »
 * (toutes ses cases, comme dans le parcours de l'issue) et l'accès à ISO 27001 (ajouté par
 * $profileId). Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1625-droits-incidents.sh.
 *
 * Compte iso-incidents (entité A). Rien n'est créé au second passage : profil et compte sont
 * retrouvés par leur nom.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;

$incidentsOnly = [
    Installer::RIGHT_NAME                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => CommonITILObject::READMY | CommonITILObject::READALL
        | UPDATE | CREATE | DELETE | READNOTE | UPDATENOTE,
];
foreach (SectionRights::names() as $sectionRight) {
    $incidentsOnly[$sectionRight] = 0;
}
$incidentsOnlyProfile = $profileId('Securite ISO - incidents seuls', $incidentsOnly);
$ids['user_incidents_only'] = $userId('iso-incidents', $a, $incidentsOnlyProfile);
