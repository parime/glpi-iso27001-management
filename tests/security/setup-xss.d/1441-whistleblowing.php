<?php

/**
 * Issue #1441 : canal de signalement anonyme. Fragment inclus par tests/security/setup.php xss
 * (données piégées) : objet, texte et messages du signalement de A piégés.
 *
 * Le droit dédié n'est donné à aucun profil par défaut : il est donné ici au super-admin, sur
 * l'instance jetable du test XSS seulement, pour que xss-check.sh ouvre la liste et la fiche.
 */

$superAdmin = new Profile();
if ($superAdmin->getFromDBByCrit(['name' => 'Super-Admin'])) {
    ProfileRight::updateProfileRights((int) $superAdmin->getID(), [
        'plugin_grcmanager_whistleblowing' => READ | UPDATE | PURGE,
    ]);
}
$update('whistleblowreports', ['name' => $canary, 'content' => $canary], (int) $ids['whistleblow_A']);
foreach (['reporter', 'handler'] as $direction) {
    $insert('whistleblowmessages', [
        'plugin_grcmanager_whistleblowreports_id' => (int) $ids['whistleblow_A'],
        'direction' => $direction, 'content' => $canary, 'is_feedback' => 0, 'users_id' => 0,
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
}
$out['whistleblow_A'] = (int) $ids['whistleblow_A'];
