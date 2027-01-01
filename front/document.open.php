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
use GlpiPlugin\Grcmanager\DocumentOpening;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules;

/**
 * Issue #2056 : ouverture d'un document GLPI qui est un lien web, avec les droits de
 * front/document.send.php (qui ne sert que des fichiers) et la même trace qu'un téléchargement.
 */
Session::checkLoginUser();

$documentsId = (int) ($_GET['docid'] ?? 0);
$context = is_string($_GET['itemtype'] ?? null)
    ? ['itemtype' => $_GET['itemtype'], 'items_id' => (int) ($_GET['items_id'] ?? 0)]
    : [];
$document = new Document();
if ($documentsId <= 0 || !$document->getFromDB($documentsId) || !$document->canViewFile($context)) {
    // Même réponse que le document existe ou non.
    throw new AccessDeniedHttpException();
}

$state = DocumentState::of($document->fields);
if ($state === DocumentStateRules::FILE) {
    Html::redirect(DocumentState::coreURL(['docid' => $documentsId] + $context));
}
if ($state === DocumentStateRules::MISSING) {
    DocumentOpening::showMissing($document->getName(), '', MySpace::getSearchURL(), MySpace::getTypeName());

    return;
}
DocumentOpening::record($documentsId);

return DocumentOpening::respond($document);
