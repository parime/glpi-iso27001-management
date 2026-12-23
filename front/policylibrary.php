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
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;

/**
 * Issue #1783 : bibliothèque « Mes politiques », en lecture seule. Une session suffit, comme pour
 * « Politiques à lire » : la page ne montre que les politiques diffusées à l'utilisateur connecté
 * (campagne en cours, version approuvée en vigueur). Une politique hors de sa bibliothèque est
 * refusée (403), qu'elle existe ou non, même avec le droit de gestion : celui-ci ouvre la fiche de
 * la politique, pas cette page. Aucune écriture.
 */
Session::checkLoginUser();
$usersId = (int) Session::getLoginUserID();

if (isset($_GET['id'])) {
    $entry = is_scalar($_GET['id']) ? PolicyLibrary::getEntry((int) $_GET['id'], $usersId) : null;
    if ($entry === null) {
        throw new AccessDeniedHttpException();
    }
    AuditorAccess::header(PolicyLibrary::getTypeName(), PolicyLibrary::getSearchURL());
    PolicyLibrary::showEntry($entry);
    AuditorAccess::footer();

    return;
}

AuditorAccess::header(PolicyLibrary::getTypeName(), PolicyLibrary::getSearchURL());
PolicyLibrary::showList($usersId, PolicyLibraryRules::sanitizeQuery($_GET['q'] ?? ''));
AuditorAccess::footer();
