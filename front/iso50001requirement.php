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
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\Iso50001Requirements;

// Issue #1812 : exigences d'ISO 50001 (articles 4 à 10, résumés avec nos mots), écran qui aide à
// répondre à chacune et rappel de la directive (UE) 2023/1791, article 11. Lecture seule. Mêmes
// conditions que les usages énergétiques : norme ISO 50001 active et accessible, droit de la rubrique.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyUse::class);
Session::checkRight(EnergyUse::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(Iso50001Requirements::PAGE, __('ISO 50001 requirements', 'grcmanager'));
\GlpiPlugin\Grcmanager\Menu::showSection(Iso50001Requirements::PAGE);
\GlpiPlugin\Grcmanager\PageHelp::show('iso50001requirement');
TemplateRenderer::getInstance()->display('@grcmanager/iso50001_requirements.html.twig', Iso50001Requirements::data());

Html::footer();
