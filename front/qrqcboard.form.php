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

use GlpiPlugin\Grcmanager\QrqcBoard;

// Issue #1832 : réglages d'un tableau QRQC d'équipe (équipe, lieu, unité de travail, indicateur suivi).
// Norme ISO 45001 active et accessible, droit de la rubrique « Santé et sécurité au travail » ; droit ET
// entité du tableau visé (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(QrqcBoard::class);
Session::checkRight(QrqcBoard::RIGHTNAME, READ);

$board = new QrqcBoard();
if (isset($_POST['add'])) {
    $board->check(-1, CREATE, $_POST);
    $newId = (int) $board->add($_POST);
    if ($newId > 0) {
        Html::redirect(QrqcBoard::boardUrl($newId));
    }
    Html::back();
} elseif (isset($_POST['purge'])) {
    $board->check((int) ($_POST['id'] ?? 0), PURGE);
    $board->delete($_POST, true);
    Html::redirect(QrqcBoard::getSearchURL());
} elseif (isset($_POST['update'])) {
    $board->check((int) ($_POST['id'] ?? 0), UPDATE);
    $board->update($_POST);
    Html::back();
} else {
    \GlpiPlugin\Grcmanager\Menu::header(QrqcBoard::class, QrqcBoard::getTypeName(1));
    $board->display(['id' => (int) ($_GET['id'] ?? 0)]);
    Html::footer();
}
