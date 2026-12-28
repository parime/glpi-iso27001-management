<?php

/**
 * Issue #1882 : registre II 901. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1882-ii-901.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant). Système
 * de A (dossier de 0547) de profil Diffusion Restreinte ; dossier de B suivi aussi. Rien n'est recréé au
 * second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('ii901', true);
foreach (['A', 'B'] as $suffix) {
    $dossier = new \GlpiPlugin\Grcmanager\Accreditation();
    $dossier->getFromDB((int) $ids['accreditation_' . $suffix]);
    \GlpiPlugin\Grcmanager\Ii901Requirement::setProfile($dossier, 'restricted');
    $ii901 = new \GlpiPlugin\Grcmanager\Ii901Requirement();
    $ii901->getFromDBByCrit([
        'plugin_grcmanager_accreditations_id' => (int) $dossier->getID(), 'code' => 'EXP-CONFIG',
    ]);
    $ids['ii901_' . $suffix] = (int) $ii901->getID();
}
