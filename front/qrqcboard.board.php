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

// Issue #1832 : tableau QRQC d'une équipe, semaine par semaine. Norme ISO 45001 active et accessible, droit
// de la rubrique « Santé et sécurité au travail », droit ET entité du tableau (check) pour l'afficher. Chaque
// envoi revérifie ce qu'il exige (tableau en modification, droits du registre des accidents ou des
// non-conformités, fiche liée à CE tableau) : QrqcBoard::handleBoardPost(). Jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(QrqcBoard::class);
Session::checkRight(QrqcBoard::RIGHTNAME, READ);

$board = new QrqcBoard();
$board->check((int) ($_REQUEST['id'] ?? 0), READ);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $board->handleBoardPost($_POST);
    $board->redirectToBoard($_POST['week'] ?? null);
}

$title = sprintf('%s : %s', QrqcBoard::getTypeName(1), (string) $board->fields['name']);
\GlpiPlugin\Grcmanager\Menu::header(QrqcBoard::class, $title);
\GlpiPlugin\Grcmanager\Menu::showSection(QrqcBoard::class);
$board->showBoard($_GET['week'] ?? null);
Html::footer();
