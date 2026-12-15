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

// The search/list page: PluginGrcmanagerSecurityIncident::getSearchURL() resolves here
// generically (Toolbox::getItemTypeSearchURL(), same convention core uses for
// Ticket/Change/Problem), unlike PluginGrcmanagerSecurityIncident::displayFullPageForItem()
// (front/securityincident.form.php with no id), which shows the "new item" creation form instead
// of a list.
Session::checkRightsOr(PluginGrcmanagerSecurityIncident::$rightname, [
    PluginGrcmanagerSecurityIncident::READALL,
    PluginGrcmanagerSecurityIncident::READMY,
]);
// Issue #1625 : hors du groupe sécurité, refus qui dit pourquoi (au lieu d'une liste vide).
\GlpiPlugin\Grcmanager\IncidentSecurityGroup::checkAccess();

\GlpiPlugin\Grcmanager\Menu::header(
    PluginGrcmanagerSecurityIncident::class,
    PluginGrcmanagerSecurityIncident::getTypeName(2)
);
// Issue #1041 : onglets de la rubrique (playbooks, import des alertes EDR, journal d'audit).
\GlpiPlugin\Grcmanager\Menu::showSection(PluginGrcmanagerSecurityIncident::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('securityincident');

Search::show(PluginGrcmanagerSecurityIncident::class);

Html::footer();
