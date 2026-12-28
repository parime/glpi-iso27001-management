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

use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\Menu;

// Issue #1876 : fiche d'un point ISO/IEC 27036. Catalogue fixe : seule la modification existe. Droit des
// risques fournisseurs, référentiel actif et entité de la fiche (check() du cœur) ; jeton CSRF contrôlé
// par GLPI sur tout POST.
$point = new Iso27036Requirement();

if (isset($_POST['update'])) {
    $point->check((int) ($_POST['id'] ?? 0), UPDATE);
    $point->update($_POST);
    Html::back();
}

$id = (int) ($_GET['id'] ?? 0);
$point->check($id, READ);
Menu::header(Iso27036Requirement::class, Iso27036Requirement::getTypeName(1));
$point->display(['id' => $id]);
Html::footer();
