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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\RgsRequirement;

// Issue #1882 : registre RGS d'un système (dossier d'homologation accessible). Sous-page de
// « Réglementations », refusée tant que le référentiel est désactivé.
Session::checkRight(RgsRequirement::$rightname, READ);
if (!RgsRequirement::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(
    RgsRequirement::class,
    RgsRequirement::getTypeName(Session::getPluralNumber()),
    RgsRequirement::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(RgsRequirement::class);
\GlpiPlugin\Grcmanager\PageHelp::show('rgsrequirement');
RgsRequirement::showRegister($_GET['system'] ?? null);

Html::footer();
