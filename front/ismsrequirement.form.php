<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

$item = new \GlpiPlugin\Grcmanager\IsmsRequirement();

// Issue #403 : écran propre à ISO 27001, refusé (lecture et modification) quand ce référentiel
// est désactivé.
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::checkEnabled(
    \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::ISO27001
);
// Issue #1567 : refusé aussi quand ISO 27001 n'est pas une norme active, avec un message qui la nomme.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(\GlpiPlugin\Grcmanager\IsmsRequirement::class);

// Catalogue fixe (30 sous-articles seedés à l'installation) : seule la mise à jour est possible,
// pas d'ajout ni de suppression (voir \GlpiPlugin\Grcmanager\IsmsRequirement::canCreate()/canDelete()).
if (isset($_POST['update'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\IsmsRequirement::$rightname, UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    // displayFullPageForItem() plutôt que showForm() : seul display() affiche la barre d'onglets,
    // nécessaire ici pour l'onglet natif Documents (preuves), même raison que front/policy.form.php.
    \GlpiPlugin\Grcmanager\IsmsRequirement::displayFullPageForItem(
        $_GET['id'] ?? 0,
        [
            'central'  => \GlpiPlugin\Grcmanager\Menu::sectorPath(\GlpiPlugin\Grcmanager\IsmsRequirement::class),
            'helpdesk' => [],
        ]
    );
}
