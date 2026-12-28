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
use GlpiPlugin\Grcmanager\Iso37001Requirements;

// Issue #1881 : exigences d'ISO 37001, évaluées par entité, et formulaire d'évaluation (?code=8.2).
// Norme active et accessible, droit de la rubrique ; l'envoi va à iso37001requirement.form.php.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(Iso37001Requirements::class);
Session::checkRight(Iso37001Requirements::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(Iso37001Requirements::class, Iso37001Requirements::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(Iso37001Requirements::class);
\GlpiPlugin\Grcmanager\PageHelp::show('iso37001requirement');
TemplateRenderer::getInstance()->display(
    '@grcmanager/antibribery_requirements.html.twig',
    Iso37001Requirements::data($_GET['code'] ?? null)
);

Html::footer();
