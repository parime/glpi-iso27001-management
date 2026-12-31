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

use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\CertificationSampling;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;

/**
 * Issue #2013 : plan d'échantillonnage de l'organisme de certification en PDF, pour le cycle affiché.
 * Lecture seule, à la demande, jamais enregistré ; mêmes droits et mêmes entités que la page.
 */
Session::checkRight(CertificationSampling::RIGHTNAME, READ);

$start = AuditProgramme::cycleStart($_GET['start'] ?? null);
$pdf = PdfRenderer::renderHtmlToPdf(
    CertificationSampling::renderPdf(CertificationSampling::plan($start)),
    'landscape'
);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="plan-echantillonnage-' . $start . '-' . date('Ymd') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
