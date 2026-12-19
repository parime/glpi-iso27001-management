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

use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeReport;

// Export à la demande, jamais persisté (pas de Document GLPI créé) : ROADMAP.md "Version 1.5".
Session::checkRight(\GlpiPlugin\Grcmanager\Audit::$rightname, READ);
// Issue #1505 (lot 3) : rapport d'une norme choisie ; une norme non proposée est refusée.
$standard = \GlpiPlugin\Grcmanager\StandardReportFilter::fromRequest($_GET);

// Issue #1553 : non-conformités et actions correctives seulement avec le droit de leur rubrique.
$html = \Glpi\Application\View\TemplateRenderer::getInstance()->render('@grcmanager/pdf/audit_report.html.twig', [
    'report_title'       => __('Internal audit program and CAPA', 'grcmanager'),
    'generated_at_label' => sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s'))),
] + ProgrammeReport::data($standard));

$pdf = PdfRenderer::renderHtmlToPdf($html);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="audit-capa-'
    . ($standard !== '' ? $standard . '-' : '') . date('Y-m-d') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
