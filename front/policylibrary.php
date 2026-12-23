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

use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\PolicyLibrary;

/**
 * Issue #1783 (lot 1) : « Mes politiques ». Une session suffit, comme « Politiques à lire » : la page
 * ne montre que les politiques diffusées à la personne connectée (campagne en vigueur, hors
 * politiques retirées). Lecture seule : aucun envoi n'est traité ici.
 */
Session::checkLoginUser();

AuditorAccess::header(PolicyLibrary::getTypeName(), PolicyLibrary::getSearchURL());
\GlpiPlugin\Grcmanager\PageHelp::show('policylibrary');
// Issue #1783 : un paramètre en tableau (search[]=...) est ignoré, sans avertissement PHP.
PolicyLibrary::show(
    (int) Session::getLoginUserID(),
    \GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules::normalizeQuery($_GET['search'] ?? '')
);
AuditorAccess::footer();
