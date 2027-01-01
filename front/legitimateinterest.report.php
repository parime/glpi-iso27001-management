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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\LegitimateInterest;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(LegitimateInterest::class);

// Issue #1898 : PDF de l'analyse d'intérêt légitime d'une fiche. Avec « version », le PDF figé à
// l'approbation, servi ici (et non par front/document.send.php, qui exige des droits sur les Documents).
Session::checkRight(LegitimateInterest::RIGHTNAME, READ);

$activity = new ProcessingActivity();
$activity->check((int) ($_GET['id'] ?? 0), READ);
$activityId = (int) $activity->getID();
$version = (int) ($_GET['version'] ?? 0);

if ($version > 0) {
    $pdf = LegitimateInterest::frozenPdf($activityId, $version);
} else {
    $assessment = LegitimateInterest::forActivity($activityId);
    $pdf = $assessment === null
        ? null
        : PdfRenderer::renderHtmlToPdf(LegitimateInterest::renderReport($activity, $assessment->fields));
}
if ($pdf === null && $version > 0 && LegitimateInterest::forActivity($activityId)?->hasVersion($version)) {
    // Issue #2056 : PDF figé absent du disque ou modifié depuis, dit à qui pouvait le lire.
    \GlpiPlugin\Grcmanager\DocumentOpening::showMissing(
        sprintf(__('%1$s, version %2$d', 'grcmanager'), LegitimateInterest::getTypeName(1), $version),
        __('The frozen PDF of this version is no longer on the server, or it was changed after the approval. Ask your GLPI administrator to restore it from a backup.', 'grcmanager'),
        $activity->getLinkURL(),
        $activity->getName()
    );

    return;
}
if ($pdf === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

// Donnée sensible : chaque export est tracé (Administration > Journaux, et journal d'audit).
SensitiveNotification::logExport(LegitimateInterest::class, LegitimateInterest::getTypeName(1) . ' (PDF)');
AuditLog::record('export', LegitimateInterest::class, $activityId, 0, 'success', [
    'version' => $version,
], (int) $activity->fields['entities_id']);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="interet-legitime-' . $activityId
    . ($version > 0 ? '-v' . $version : '') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
