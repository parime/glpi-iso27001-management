<?php

/**
 * Issue #1783 : code piégé de la politique piégée, diffusée à glpi (campagne du jeu XSS) : liste,
 * recherche et onglet « Mes politiques ». Le code n'est posé qu'une fois (index unique).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

if (countElementsInTable('glpi_plugin_grcmanager_policies', ['code' => $canary]) === 0) {
    $update('policies', ['code' => $canary], (int) $out['policy']);
}
