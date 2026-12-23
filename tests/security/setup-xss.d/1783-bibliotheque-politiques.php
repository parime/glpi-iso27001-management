<?php

/**
 * Issue #1783 : code piégé de la politique piégée, diffusée à glpi (campagne de setup.php) : liste,
 * recherche et fiche de la bibliothèque « Mes politiques », onglet des préférences. Fragment inclus par
 * tests/security/setup.php xss.
 */

$DB->update('glpi_plugin_grcmanager_policies', ['code' => $canary], ['id' => (int) $out['policy']]);
