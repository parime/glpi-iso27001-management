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

use GlpiPlugin\Grcmanager\Iso27035Requirement;

// Issue #1877 : fiche d'un point ISO/IEC 27035. Catalogue fixe : seule la modification existe. Droit de
// la rubrique, référentiel actif et entité de la fiche (check() du cœur) ; jeton CSRF contrôlé par GLPI
// sur tout POST.
$item = new Iso27035Requirement();

if (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(Iso27035Requirement::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(Iso27035Requirement::class, Iso27035Requirement::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
