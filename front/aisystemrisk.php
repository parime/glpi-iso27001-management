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
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemRisk;

// Issue #1878 : grilles des risques des systèmes d'IA ; avec ?id=, celle d'un système. Droit du registre des
// systèmes d'IA, entité du système, et référentiel ISO/IEC 23894 activé.
Session::checkRight(AiSystemRisk::RIGHTNAME, READ);
if (!AiSystemRisk::canView()) {
    throw new AccessDeniedHttpException();
}
$system = null;
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if ($id > 0) {
    $system = new AiSystem();
    $system->check($id, READ);
}

\GlpiPlugin\Grcmanager\Menu::header(
    AiSystemRisk::class,
    AiSystemRisk::getTypeName(Session::getPluralNumber()),
    AiSystemRisk::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(AiSystemRisk::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('aisystemrisk');
if ($system === null) {
    AiSystemRisk::showOverview();
} else {
    AiSystemRisk::showGrid($system, $_GET);
}

Html::footer();
