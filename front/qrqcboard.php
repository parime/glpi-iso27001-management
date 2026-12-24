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

use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\QrqcBoard;

// Issue #1832 : tableaux QRQC d'équipe, page de la rubrique « Santé et sécurité au travail (ISO 45001) ».
// Refusée avec un message clair tant que la norme n'est pas active ou sans accès à la norme ; droit de la
// rubrique, entités de la session. Un bouton par tableau l'ouvre directement sur la semaine en cours.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(QrqcBoard::class);
Session::checkRight(QrqcBoard::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(QrqcBoard::class, QrqcBoard::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(QrqcBoard::class);
\GlpiPlugin\Grcmanager\PageHelp::show('qrqcboard');
QrqcBoard::showOverview();

$params = QueryBuilder::manageParams(QrqcBoard::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(QrqcBoard::class, $params, [1, 3, 4, 5, 6, 7]);

Html::footer();
