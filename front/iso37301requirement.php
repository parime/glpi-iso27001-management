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
use GlpiPlugin\Grcmanager\Iso37301Requirements;

// Issue #1880 : exigences d'ISO 37301 évaluées par entité, et formulaire d'évaluation d'une exigence
// (?code=4.5). Norme active et accessible, droit de la rubrique ; l'envoi va à iso37301requirement.form.php.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(Iso37301Requirements::class);
Session::checkRight(Iso37301Requirements::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(Iso37301Requirements::class, Iso37301Requirements::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(Iso37301Requirements::class);
\GlpiPlugin\Grcmanager\PageHelp::show('iso37301requirement');
TemplateRenderer::getInstance()->display(
    '@grcmanager/iso37301_requirements.html.twig',
    Iso37301Requirements::data($_GET['code'] ?? null)
);

Html::footer();
