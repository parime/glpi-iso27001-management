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
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use GlpiPlugin\Grcmanager\TransferAssessment;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(TransferAssessment::class);

// Issue #615 : rapport PDF d'une évaluation de transfert, à la demande et jamais persisté, réservé
// au droit du registre des traitements et à l'entité de l'évaluation.
Session::checkRight(TransferAssessment::RIGHTNAME, READ);

$assessment = new TransferAssessment();
$assessment->check((int) ($_GET['id'] ?? 0), READ);

// Donnée sensible : chaque export est tracé (Administration > Journaux, et journal d'audit).
SensitiveNotification::logExport(TransferAssessment::class, TransferAssessment::getTypeName(1) . ' (PDF)');
AuditLog::record('export', TransferAssessment::class, (int) $assessment->getID());

$pdf = PdfRenderer::renderHtmlToPdf($assessment->renderReport());

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="evaluation-transfert-' . $assessment->getID() . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
