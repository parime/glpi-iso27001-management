<?php

/**
 * Issue #1646 : profil de sauvegarde attendu au nom piégé. Fragment inclus par
 * tests/security/setup.php xss (données piégées).
 */

// Profil piégé : son nom s'affiche dans le bloc de l'onglet Parc de la configuration, dans le cadre
// des profils de la page de couverture des sauvegardes et sous l'état des actifs qu'il vise.
\GlpiPlugin\Grcmanager\BackupProfiles::setProfiles([
    ['name' => $canary, 'target' => 'all', 'max_age_hours' => 1, 'restore_months' => 1, 'copies' => 3],
]);
