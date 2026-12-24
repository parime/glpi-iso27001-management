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

// Issue #1832 (lot 2) : compte rendu de la semaine d'un tableau QRQC d'équipe, page autonome à imprimer, à
// enregistrer en PDF par le navigateur ou à télécharger en HTML (réunions, sécurité, objectifs, performance,
// actions, état d'esprit). Mêmes droits que le tableau : norme ISO 45001 active et accessible, droit de la
// rubrique, lecture du tableau visé (droit et entité). Aucune écriture.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(QrqcBoard::class);
Session::checkRight(QrqcBoard::RIGHTNAME, READ);

$boardId = (int) ($_GET['id'] ?? 0);
if ($boardId <= 0) {
    Html::redirect(QrqcBoard::getSearchURL());
}
$board = new QrqcBoard();
$board->check($boardId, READ);

QrqcBoardView::report($board, $_GET['week'] ?? null);
