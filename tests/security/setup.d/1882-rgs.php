<?php

/**
 * Issue #1882 : registre RGS. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1882-rgs.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant). Dossiers
 * de A et de B (0547) suivis. Rien n'est recréé au
 * second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('rgs', true);
foreach (['A', 'B'] as $suffix) {
    $dossier = new \GlpiPlugin\Grcmanager\Accreditation();
    $dossier->getFromDB((int) $ids['accreditation_' . $suffix]);
    \GlpiPlugin\Grcmanager\RgsRequirement::setProfile($dossier, 'all');
    $rgs = new \GlpiPlugin\Grcmanager\RgsRequirement();
    $rgs->getFromDBByCrit([
        'plugin_grcmanager_accreditations_id' => (int) $dossier->getID(), 'code' => '2.4',
    ]);
    $ids['rgs_' . $suffix] = (int) $rgs->getID();
}
