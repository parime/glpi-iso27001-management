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

use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidenceSource;

// Issue #1449 : source surveillée d'une preuve et renouvellement proposé, depuis l'onglet
// « Validités des preuves » de l'élément porteur, puis retour sur sa fiche. Envoi POST seulement
// (jeton CSRF vérifié par GLPI) ; droit de modification sur CET élément (entité comprise), document
// rattaché et lisible, comme front/evidence.form.php.
Session::checkRight(EvidenceSource::RIGHTNAME, UPDATE);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

$itemtype = (string) ($_POST['itemtype'] ?? '');
$itemsId = (int) ($_POST['items_id'] ?? 0);
$documentsId = (int) ($_POST['documents_id'] ?? 0);

$parent = Evidence::loadParent($itemtype, $itemsId);
if ($parent === null || !Evidence::isDocumentLinked($itemtype, $itemsId, $documentsId)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
$evidence = EvidenceSource::editableEvidence($itemtype, $itemsId, $documentsId);
if ($evidence === null) {
    if (!$parent->can($itemsId, UPDATE) || !Evidence::canReadDocument($documentsId)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    // Pas encore de validité pour ce document : rien à rattacher.
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

if (isset($_POST['save_source'])) {
    $error = EvidenceSource::saveFor($evidence, [
        'source_type'    => (string) ($_POST['source_type'] ?? ''),
        'folder'         => (string) ($_POST['folder'] ?? ''),
        'library_key'    => (string) ($_POST['library_key'] ?? ''),
        'library_folder' => (string) ($_POST['library_folder'] ?? ''),
        'validity_days'  => (int) ($_POST['validity_days'] ?? 0),
    ]);
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape(EvidenceSource::errorMessage($error)), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(htmlescape(__('Watched source saved.', 'grcmanager')));
    }
} elseif (isset($_POST['check_source'])) {
    $source = new EvidenceSource();
    if ($source->getFromDBByCrit(['plugin_grcmanager_evidences_id' => $evidence->getID()])) {
        $proposed = EvidenceSource::checkSource($source->getID());
        $source->getFromDB($source->getID());
        $error = EvidenceSource::errorMessage((string) $source->fields['last_error']);
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
        } else {
            Session::addMessageAfterRedirect(htmlescape($proposed
                ? __('A newer file was found: a renewal of the validity is proposed.', 'grcmanager')
                : __('No new file in the watched source.', 'grcmanager')));
        }
    }
} elseif (isset($_POST['accept_renewal'])) {
    $validUntil = EvidenceSource::accept($evidence);
    if ($validUntil !== null) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Validity renewed until %s.', 'grcmanager'),
            Html::convDate($validUntil)
        )));
    }
} elseif (isset($_POST['import_renewal'])) {
    // Issue #2021 : le fichier n'est copié dans GLPI que sur ce clic.
    $import = EvidenceSource::import($evidence);
    if ($import['valid_until'] !== null) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('File imported and attached to the item. Validity renewed until %s.', 'grcmanager'),
            Html::convDate($import['valid_until'])
        )));
    } elseif ($import['error'] !== EvidenceSource::ERROR_REFUSED) {
        Session::addMessageAfterRedirect(
            htmlescape(EvidenceSource::errorMessage($import['error'])),
            false,
            ERROR
        );
    }
} elseif (isset($_POST['dismiss_renewal'])) {
    EvidenceSource::dismiss($evidence);
}

Html::redirect($parent::getFormURLWithID($itemsId));
