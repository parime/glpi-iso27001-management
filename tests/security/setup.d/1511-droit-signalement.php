<?php

/**
 * Issue #1511 : droit dédié au signalement de risques en libre-service. Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1511-droit-signalement.sh.
 *
 * - Les profils de la matrice (« Securite ISO - ... ») sont créés après l'installation du plugin :
 *   ils reçoivent ici lecture et création du droit, comme la migration le fait pour chaque profil
 *   existant à la création du droit. Les attentes de access-matrix.d/872-reported-risks.sh (page
 *   ouverte à toute session, 200 et 302) restent donc valables.
 * - Profil « Securite ISO - sans signalement » (compte iso-sans-signalement, entité A) : le droit
 *   retiré par l'administrateur, aucun autre droit du plugin ; la page et l'envoi lui sont refusés.
 * - Profil « Securite ISO - simplifiee signalement » (compte iso-simplifie, entité A), en interface
 *   simplifiée, avec le seul droit de signalement : GLPI garde ce droit dans sa session, il signale.
 *
 * Rien n'est créé au second passage : profils et comptes sont retrouvés par leur nom.
 */

use GlpiPlugin\Grcmanager\Install\Installer;

$withoutReport = 'Securite ISO - sans signalement';
$helpdeskReport = 'Securite ISO - simplifiee signalement';
$matrixProfiles = $DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => ['LIKE', 'Securite ISO - %']]]);
foreach ($matrixProfiles as $matrixProfile) {
    if (!in_array($matrixProfile['name'], [$withoutReport, $helpdeskReport], true)) {
        ProfileRight::updateProfileRights((int) $matrixProfile['id'], [Installer::REPORT_RISK_RIGHT => READ | CREATE]);
    }
}

$ids['user_without_report'] = $userId('iso-sans-signalement', $a, $profileId($withoutReport, [
    Installer::RIGHT_NAME                => 0,
    Installer::REPORT_RISK_RIGHT         => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
]));

$simplified = new Profile();
if (!$simplified->getFromDBByCrit(['name' => $helpdeskReport])) {
    $simplified->add(['name' => $helpdeskReport, 'interface' => 'helpdesk']);
}
ProfileRight::updateProfileRights((int) $simplified->getID(), [Installer::REPORT_RISK_RIGHT => READ | CREATE]);
$ids['user_helpdesk_report'] = $userId('iso-simplifie', $a, (int) $simplified->getID());
