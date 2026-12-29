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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CmmcRegister;

// Issue #1885 : exigences du CMMC, niveau 1 ou 2, et score du niveau 2, une famille à la fois (?family=ac),
// et formulaire d'évaluation (?code=). Refusé sans le droit de la rubrique ou référentiel désactivé.
Session::checkRight(CmmcRegister::RIGHTNAME, READ);
CmmcRegister::check(READ);

\GlpiPlugin\Grcmanager\Menu::header(CmmcRegister::class, CmmcRegister::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(CmmcRegister::class);
\GlpiPlugin\Grcmanager\PageHelp::show('cmmcregister');
TemplateRenderer::getInstance()->display(
    '@grcmanager/us_federal_register.html.twig',
    CmmcRegister::data($_GET['family'] ?? null, $_GET['code'] ?? null)
);

Html::footer();
