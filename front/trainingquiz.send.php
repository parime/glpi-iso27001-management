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
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules;

/**
 * Issue #139 : téléchargement d'une copie de quiz, pour le participant, le formateur de la
 * session ou le groupe RSSI, même sans droit Documents ni droit sur le plugin. Chaque
 * téléchargement est historisé (\GlpiPlugin\Grcmanager\DocumentAccess).
 */

Session::checkLoginUser();

$participationId = (int) ($_GET['id'] ?? 0);
if (!\GlpiPlugin\Grcmanager\TrainingQuiz::canRead($participationId)) {
    throw new AccessDeniedHttpException();
}
$participation = \GlpiPlugin\Grcmanager\TrainingQuiz::getParticipation($participationId);
$document = new Document();
if (
    $participation === null || $participation['documents_id'] <= 0
    || !$document->getFromDB($participation['documents_id'])
) {
    throw new NotFoundHttpException();
}
if (DocumentState::of($document->fields) === DocumentStateRules::MISSING) {
    // Issue #2056 : ni fichier ni lien web ; le formateur revient à la formation, le participant aux siennes.
    $training = new \GlpiPlugin\Grcmanager\Training();
    $own = $participation['users_id'] === (int) Session::getLoginUserID();
    [$backUrl, $backLabel] = !$own && $training->can($participation['trainings_id'], READ)
        ? [$training->getLinkURL(), $training->getName()]
        : [\GlpiPlugin\Grcmanager\TrainingQuiz::getMyTrainingsURL(), __('My trainings', 'grcmanager')];
    DocumentOpening::showMissing($document->getName(), '', $backUrl, $backLabel);

    return;
}

\GlpiPlugin\Grcmanager\DocumentAccess::log(
    $document->getID(),
    \GlpiPlugin\Grcmanager\TrainingQuiz::class,
    $participationId,
    (int) Session::getLoginUserID()
);

return DocumentOpening::respond($document);
