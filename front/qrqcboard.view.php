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
use GlpiPlugin\Grcmanager\QrqcBoardView;

// Issue #1832 : tableau QRQC d'une équipe, semaine par semaine (sécurité, objectifs, performance,
// actions). Norme ISO 45001 active et accessible, droit de la rubrique, lecture du tableau visé (droit et
// entité) ; chaque écriture vérifie le droit de modification du tableau et celui de l'objet réutilisé
// (registre des accidents, non-conformités) ; jeton CSRF vérifié par GLPI.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(QrqcBoard::class);
Session::checkRight(QrqcBoard::RIGHTNAME, READ);

// Sans tableau désigné : la liste des tableaux, d'où chacun s'ouvre.
$boardId = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($boardId <= 0) {
    Html::redirect(QrqcBoard::getSearchURL());
}
$board = new QrqcBoard();
$board->check($boardId, READ);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Html::redirect(QrqcBoardView::handle($board, $_POST));
}

\GlpiPlugin\Grcmanager\Menu::header(QrqcBoard::class, (string) $board->fields['name']);
\GlpiPlugin\Grcmanager\Menu::showSection(QrqcBoard::class);
\GlpiPlugin\Grcmanager\PageHelp::show('qrqcboard_view');
QrqcBoardView::show($board, $_GET['week'] ?? null);

Html::footer();
