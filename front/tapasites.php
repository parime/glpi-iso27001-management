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
use GlpiPlugin\Grcmanager\TapaSites;

// Issue #2057 : sites suivis pour la certification TAPA FSR. Norme active et accessible, droit de
// l'évaluation de sécurité physique ; seules les évaluations des entités de la session sont lues.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(TapaSites::class);
Session::checkRight(TapaSites::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(TapaSites::class, TapaSites::getTypeName());
\GlpiPlugin\Grcmanager\Menu::showSection(TapaSites::class);
\GlpiPlugin\Grcmanager\PageHelp::show('tapasites');
TemplateRenderer::getInstance()->display('@grcmanager/tapa_sites.html.twig', TapaSites::data(date('Y-m-d')));

Html::footer();
