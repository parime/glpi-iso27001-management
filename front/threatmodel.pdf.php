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

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\ThreatModel;

// Issue #1701 : rapport PDF de l'analyse des menaces (STRIDE) d'une application, calculé à la demande
// avec les droits de la personne : droit de lecture de la rubrique, puis application visible (droit
// natif ET entité), comme les envois de l'onglet.
Session::checkRight(ThreatModel::RIGHTNAME, READ);
$appliancesId = (int) ($_GET['appliances_id'] ?? 0);
if (!ThreatModel::canUseApplication($appliancesId)) {
    throw new NotFoundHttpException();
}

$pdf = PdfRenderer::renderHtmlToPdf(ThreatModel::renderPdf($appliancesId), 'landscape');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="analyse-menaces-' . $appliancesId . '-' . date('Y-m-d') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
