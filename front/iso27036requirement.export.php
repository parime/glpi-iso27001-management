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
use GlpiPlugin\Grcmanager\Iso27036Register;
use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1876 : déclaration d'applicabilité ISO/IEC 27036 (format=csv ou pdf) ou étapes par fournisseur
// (format=suppliers, CSV), à la demande, jamais enregistrées. Mêmes registres que l'écran.
Session::checkRight(Iso27036Requirement::$rightname, READ);
if (!Iso27036Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}

$format = in_array($_GET['format'] ?? '', ['pdf', 'suppliers'], true) ? $_GET['format'] : 'csv';
$entityId = Iso27036Requirement::selectedRegister(
    Iso27036Requirement::availableRegisters(),
    $_GET['entities_id'] ?? null
);
if ($entityId === null && $format !== 'suppliers') {
    throw new AccessDeniedHttpException();
}

$name = 'iso27036-' . ($format === 'suppliers' ? 'fournisseurs' : $entityId) . '-' . date('Y-m-d');
if ($format === 'pdf') {
    $pdf = PdfRenderer::renderHtmlToPdf(Iso27036Register::reportHtml((int) $entityId));
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $name . '.pdf"');
    echo $pdf;
    exit;
}

$rows = $format === 'suppliers'
    ? Iso27036Relationship::csvRows(date('Y-m-d'))
    : Iso27036Register::csvRows((int) $entityId);
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $name . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (Csv::neutralizeRows($rows) as $row) {
    fputcsv($out, $row, ';');
}
fclose($out);
exit;
