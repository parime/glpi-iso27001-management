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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiToolUsage;

// Issue #1825 : usages d'IA repérés sur le parc (rubrique Réglementations, après le registre des
// systèmes d'IA). Droits du registre (référentiel AI Act ou ISO/IEC 42001 activé) et lecture native
// des logiciels ; jeton CSRF vérifié par GLPI. Seule écriture : le ticket demandé par la personne,
// avec le droit natif de créer un ticket, dans l'entité active.
Session::checkRight(AiToolUsage::RIGHTNAME, READ);
if (!AiSystem::isModuleEnabled() || !AiToolUsage::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (isset($_POST['open_ai_tool_ticket'])) {
    if (!AiToolUsage::canOpenTicket()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $ticketId = AiToolUsage::openTicket((int) ($_POST['ai_tool_id'] ?? 0));
    if ($ticketId > 0) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(__('Ticket #%d opened.', 'grcmanager'), $ticketId)));
    } else {
        Session::addMessageAfterRedirect(
            htmlescape(__(
                'No ticket was opened: the tool is no longer found or a ticket is already in progress.',
                'grcmanager'
            )),
            false,
            ERROR
        );
    }
    Html::redirect(AiToolUsage::getSearchURL());
}

\GlpiPlugin\Grcmanager\Menu::header(
    AiToolUsage::class,
    AiToolUsage::getTypeName(Session::getPluralNumber()),
    AiToolUsage::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(AiToolUsage::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('aitoolusage');
AiToolUsage::showPage();

Html::footer();
