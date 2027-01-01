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
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\DocumentOpening;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules;

/**
 * Issue #535 : document d'une politique, pour une personne de son public (même sans droit Documents
 * ni droit sur le plugin). Seuls les documents joints à cette politique ; chaque téléchargement est
 * historisé (\GlpiPlugin\Grcmanager\DocumentAccess).
 */

Session::checkLoginUser();

$policyId = (int) ($_GET['policies_id'] ?? 0);
$documentsId = (int) ($_GET['documents_id'] ?? 0);
$usersId = (int) Session::getLoginUserID();
if (!PolicyAcknowledgement::canDownload($policyId, $documentsId, $usersId)) {
    throw new AccessDeniedHttpException();
}
$document = new Document();
if (!$document->getFromDB($documentsId)) {
    throw new NotFoundHttpException();
}
if (DocumentState::of($document->fields) === DocumentStateRules::MISSING) {
    // Issue #2056 : ni fichier ni lien web, dit seulement à qui peut lire ce document.
    DocumentOpening::showMissing(
        $document->getName(),
        PolicyAcknowledgement::missingDocumentHelp([$policyId])[$policyId],
        PolicyAcknowledgement::getMineURL(),
        __('Policies to read', 'grcmanager')
    );

    return;
}

\GlpiPlugin\Grcmanager\DocumentAccess::log($documentsId, \GlpiPlugin\Grcmanager\Policy::class, $policyId, $usersId);
// Issue #1783 (lot 4) : ouverture d'un document de la politique, au journal de consultation si demandé.
\GlpiPlugin\Grcmanager\PolicyConsultation::recordIfEnabled($policyId, $usersId);

return DocumentOpening::respond($document);
