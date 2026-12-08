<?php

/**
 * Issue #1350 : état piégé de la dernière lecture des versions des éditeurs (produit, plateforme et
 * résultat affichés dans le bloc « Statut des versions installées » de l'onglet Parc). Les lignes du
 * statut des versions reprennent déjà le produit et la version piégés du jeu XSS. Fragment inclus
 * par tests/security/setup.php xss ; se relance sans doublon (valeur remplacée).
 */

Config::setConfigurationValues('plugin:grcmanager', [
    'park_vendor_versions_status' => (string) json_encode([
        'checked_at' => $canary,
        'results'    => [$canary => [$canary => $canary]],
    ], JSON_UNESCAPED_UNICODE),
]);
