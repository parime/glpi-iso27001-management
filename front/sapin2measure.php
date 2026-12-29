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
use GlpiPlugin\Grcmanager\Sapin2Measures;

// Issue #1881 : mesures de l'article 17 de la loi Sapin II, évaluées par entité, et formulaire d'évaluation
// (?code=17.4).
// Norme active et accessible, droit de la rubrique ; l'envoi va à sapin2measure.form.php.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(Sapin2Measures::class);
Session::checkRight(Sapin2Measures::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(Sapin2Measures::class, Sapin2Measures::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(Sapin2Measures::class);
\GlpiPlugin\Grcmanager\PageHelp::show('sapin2measure');
TemplateRenderer::getInstance()->display(
    '@grcmanager/antibribery_requirements.html.twig',
    Sapin2Measures::data($_GET['code'] ?? null)
);

Html::footer();
