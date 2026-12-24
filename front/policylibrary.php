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

/**
 * Issue #1783 : « Mes politiques ». Une session suffit, comme « Politiques à lire » : la page ne montre
 * que les politiques destinées à la personne connectée (diffusion en vigueur ; politiques publiques
 * de son entité et restreintes dont elle est gestionnaire, lot 3), hors politiques retirées.
 * Lecture seule : aucun envoi n'est traité ici.
 * - ?search=...&type=... : recherche (code, nom, texte approuvé) puis filtre par type (lot 2) ;
 * - ?id=N : page de lecture d'une politique, refusée (403) si elle n'est pas destinée à la personne ;
 *   ouverture notée au journal de consultation si la politique le demande (lot 4).
 */
Session::checkLoginUser();

$policyId = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (isset($_GET['id']) && !PolicyLibrary::isReadable($policyId, (int) Session::getLoginUserID())) {
    // Même réponse qu'elle existe ou non : rien n'apprend l'existence d'une politique non destinée.
    throw new AccessDeniedHttpException();
}

AuditorAccess::header(PolicyLibrary::getTypeName(), PolicyLibrary::getSearchURL());
\GlpiPlugin\Grcmanager\PageHelp::show('policylibrary');
if (isset($_GET['id'])) {
    PolicyLibrary::showOne((int) Session::getLoginUserID(), $policyId);
} else {
    // Issue #1783 : un paramètre en tableau (search[]=...) est ignoré, sans avertissement PHP.
    PolicyLibrary::show(
        (int) Session::getLoginUserID(),
        \GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules::normalizeQuery($_GET['search'] ?? ''),
        \GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules::sanitizeGroup($_GET['type'] ?? '')
    );
}
AuditorAccess::footer();
