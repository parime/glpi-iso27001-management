<?php

/**
 * Issue #1811 : licence d'une bibliothèque CISO Assistant importée. Fragment inclus par
 * tests/security/setup.php xss (données piégées).
 */

use GlpiPlugin\Grcmanager\Install\FrameworkLicenceTables;

// Licence piégée du référentiel personnalisé piégé (fiche du référentiel, vérifiée par xss-check.sh).
$DB->update(FrameworkLicenceTables::FRAMEWORKS, ['copyright' => $canary], ['id' => (int) $out['customframework']]);
