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

// Issue #542 : génère le dossier préparatoire d'une revue de direction (9.3.2) sur la période
// choisie, l'archive sur la revue et revient sur l'onglet du dossier. Il faut pouvoir modifier la
// revue (un document y est joint).
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Pptx\ManagementReviewDeck;
use GlpiPlugin\Grcmanager\Pptx\PptxWriter;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules;
use GlpiPlugin\Grcmanager\TabLink;

$review = new ManagementReview();

// Issue #1451 : la même revue en PowerPoint, téléchargée sans être archivée. Mêmes droits que le PDF
// (pouvoir modifier la revue) et même période ; en GET (aucune modification) pour que le formulaire
// reste utilisable après le téléchargement, la page ne se rechargeant pas.
if (($_GET['pptx'] ?? '') === '1') {
    Session::checkRight(ManagementReview::$rightname, UPDATE);
    $reviewId = (int) ($_GET['id'] ?? 0);
    $review->check($reviewId, UPDATE);
    $period = ManagementReviewDossierRules::normalizePeriod($_GET['period_start'] ?? '', $_GET['period_end'] ?? '');
    if ($period === null) {
        throw new \Glpi\Exception\Http\BadRequestHttpException();
    }
    SensitiveNotification::logExport(ManagementReview::class, $review->fields['title'] . ' (PowerPoint)');
    $pptx = ManagementReviewDeck::build($review, $period['start'], $period['end'])->render();
    header('Content-Type: ' . PptxWriter::MIME);
    header('Content-Disposition: attachment; filename="revue-direction-' . $reviewId . '-' . $period['end'] . '.pptx"');
    header('Content-Length: ' . strlen($pptx));
    echo $pptx;
    exit;
}

$reviewId = (int) ($_POST['id'] ?? 0);

if (!isset($_POST['generate'])) {
    Session::checkRight(ManagementReview::$rightname, READ);
    // Issue #1114 : sans action (ouverture directe), pas d'écran : requête invalide.
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

Session::checkRight(ManagementReview::$rightname, UPDATE);
$review->check($reviewId, UPDATE);
$period = ManagementReviewDossierRules::normalizePeriod($_POST['period_start'] ?? '', $_POST['period_end'] ?? '');
if ($period === null) {
    Session::addMessageAfterRedirect(
        __('Choose a valid period: a start date before the end date, ten years at most.', 'grcmanager'),
        false,
        ERROR
    );
} elseif (
    // Issue #1865 : montants du budget du SMSI sur demande seulement ; leur droit est vérifié par collect().
    ManagementReviewDossier::generate($review, $period['start'], $period['end'], !empty($_POST['with_amounts'])) > 0
) {
    Session::addMessageAfterRedirect(
        __('Preparatory file generated and attached to the review.', 'grcmanager'),
        false,
        INFO
    );
} else {
    Session::addMessageAfterRedirect(__('The preparatory file could not be generated.', 'grcmanager'), false, ERROR);
}

Html::redirect(
    TabLink::forItem(ManagementReview::class, $reviewId, ManagementReviewDossier::class)
);
