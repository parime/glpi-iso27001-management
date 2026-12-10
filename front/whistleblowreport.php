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

use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1441 : registre des signalements du canal d'alerte anonyme (GRC > Organisation du SMSI).
 * Droit dédié, accordé à aucun profil par défaut ; signalements des entités de la session.
 */
Session::checkRight(WhistleblowReport::RIGHTNAME, READ);

Menu::header(
    WhistleblowReport::class,
    WhistleblowReport::getTypeName(Session::getPluralNumber()),
    WhistleblowReport::getSearchURL()
);
Menu::showSection(WhistleblowReport::class);
PageHelp::show('whistleblowreport');
$filter = (string) ($_GET['filter'] ?? 'open');
WhistleblowReport::showList(in_array($filter, ['open', 'closed', 'all'], true) ? $filter : 'open');
Html::footer();
