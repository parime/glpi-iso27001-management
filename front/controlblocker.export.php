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

use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #2007 : blocages de la vue « Mesures bloquées » en CSV, avec son filtre et son tri, calculés à
// la demande avec les droits et les entités de la personne (rien n'est conservé). Cellules protégées
// contre l'injection de formules (Csv::neutralizeRow()).
Session::checkRight(ControlBlocker::RIGHTNAME, READ);
if (!ControlBlocker::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$category = ControlBlockerRules::normalizeCategory($_GET['category'] ?? null);
$collected = ControlBlocker::collect();
$rows = ControlBlocker::rows(
    $collected,
    ControlBlockerRules::normalizeSort($_GET['sort'] ?? null),
    ControlBlockerRules::normalizeOrder($_GET['order'] ?? null),
    $category
);
$lines = ControlBlocker::csvRows(
    $rows,
    ControlBlockerRules::ofCategory(ControlBlocker::soaBlockers(), $category)
);

// Issue #2013 : les mêmes lignes en PDF.
if (($_GET['format'] ?? '') === 'pdf') {
    $pdf = PdfRenderer::renderHtmlToPdf(
        ControlBlocker::renderPdf($lines, count($rows), count($collected), $category),
        'landscape'
    );
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="mesures-bloquees-' . date('Y-m-d') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="mesures-bloquees-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach ($lines as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
}
fclose($out);
exit;
