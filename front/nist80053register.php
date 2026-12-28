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
use GlpiPlugin\Grcmanager\Nist80053Register;

// Issue #1885 : mesures du NIST SP 800-53 retenues par la ligne de base, une famille à la fois (?family=ac),
// et formulaire d'évaluation (?code=). Refusé sans le droit de la rubrique ou référentiel désactivé.
Session::checkRight(Nist80053Register::RIGHTNAME, READ);
Nist80053Register::check(READ);

\GlpiPlugin\Grcmanager\Menu::header(Nist80053Register::class, Nist80053Register::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(Nist80053Register::class);
\GlpiPlugin\Grcmanager\PageHelp::show('nist80053register');
TemplateRenderer::getInstance()->display(
    '@grcmanager/us_federal_register.html.twig',
    Nist80053Register::data($_GET['family'] ?? null, $_GET['code'] ?? null)
);

Html::footer();
