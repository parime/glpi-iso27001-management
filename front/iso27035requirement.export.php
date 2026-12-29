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
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1877 : déclaration d'applicabilité ISO/IEC 27035 (CSV ou PDF), à la demande, jamais enregistrée.
// Même entité que l'écran du registre (registres de la session seulement).
Session::checkRight(Iso27035Requirement::$rightname, READ);
$entityId = Iso27035Requirement::isFrameworkEnabled()
    ? Iso27035Requirement::selectedRegister(
        Iso27035Requirement::availableRegisters(),
        $_GET['entities_id'] ?? null
    )
    : null;
if ($entityId === null) {
    throw new AccessDeniedHttpException();
}

$asPdf = ($_GET['format'] ?? '') === 'pdf';
$pdf = $asPdf ? PdfRenderer::renderHtmlToPdf(Iso27035Requirement::reportHtml($entityId)) : '';
$name = 'iso27035-' . $entityId . '-' . date('Y-m-d') . ($asPdf ? '.pdf' : '.csv');
header('Content-Type: ' . ($asPdf ? 'application/pdf' : 'text/csv; charset=UTF-8'));
header('Content-Disposition: attachment; filename="' . $name . '"');
if ($asPdf) {
    echo $pdf;
    exit;
}
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (Iso27035Requirement::csvRows($entityId) as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';');
}
fclose($out);
exit;
