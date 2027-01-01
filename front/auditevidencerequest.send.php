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
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\DocumentAccess;
use GlpiPlugin\Grcmanager\DocumentOpening;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules;

/**
 * Issue #538 : pièce fournie pour une demande de preuves d'audit, même sans droit Documents ni
 * droit sur le plugin : la personne désignée, l'équipe de l'audit et le groupe RSSI, et l'auditeur
 * dont l'accès est en vigueur pour une pièce soumise (AuditEvidenceRequest::canDownloadPiece()).
 * Chaque téléchargement est historisé dans l'onglet « Accès aux documents » de l'audit.
 */
Session::checkLoginUser();
$usersId = (int) Session::getLoginUserID();

$piece = AuditEvidenceRequest::getPieceRow((int) ($_GET['id'] ?? 0));
if ($piece === null || !AuditEvidenceRequest::canDownloadPiece($piece, $usersId)) {
    throw new AccessDeniedHttpException();
}
$request = AuditEvidenceRequest::getRow((int) $piece['plugin_grcmanager_auditevidencerequests_id']);
$document = new Document();
if ($request === null || !$document->getFromDB((int) $piece['documents_id'])) {
    throw new NotFoundHttpException();
}
if (DocumentState::of($document->fields) === DocumentStateRules::MISSING) {
    // Issue #2056 : ni fichier ni lien web ; retour à la page d'où la personne lit cette pièce.
    $auditId = (int) $request['plugin_grcmanager_audits_id'];
    $audit = new Audit();
    [$backUrl, $backLabel] = match (true) {
        (int) $request['users_id'] === $usersId => [
            AuditEvidenceRequest::getMineURL(), __('My evidence requests', 'grcmanager'),
        ],
        $audit->can($auditId, READ)             => [$audit->getLinkURL(), $audit->getName()],
        default                                 => [
            AuditorAccess::getSpaceURL($auditId), AuditorAccess::getTypeName(1),
        ],
    };
    DocumentOpening::showMissing($document->getName(), '', $backUrl, $backLabel);

    return;
}

DocumentAccess::log($document->getID(), Audit::class, (int) $request['plugin_grcmanager_audits_id'], $usersId);

return DocumentOpening::respond($document);
