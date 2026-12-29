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
use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1882 : état des règles II 901 d'un système (CSV ou PDF), à la demande, jamais enregistré.
// Systèmes accessibles seulement ; un système demandé mais refusé n'est pas remplacé par un autre.
Session::checkRight(Ii901Requirement::$rightname, READ);
$systems = Ii901Requirement::isModuleEnabled() ? Ii901Requirement::systems() : [];
$system = $systems[(int) ($_GET['system'] ?? 0)] ?? null;
if ($system === null) {
    throw new AccessDeniedHttpException();
}
$dashboard = Ii901Requirement::dashboard($system);
$pdf = ($_GET['format'] ?? '') === 'pdf';
header('Content-Type: ' . ($pdf ? 'application/pdf' : 'text/csv; charset=UTF-8'));
header(sprintf(
    'Content-Disposition: attachment; filename="ii901-%d-%s.%s"',
    $system['id'],
    date('Y-m-d'),
    $pdf ? 'pdf' : 'csv'
));
if ($pdf) {
    echo PdfRenderer::renderHtmlToPdf(Ii901Requirement::reportHtml($dashboard));
    exit;
}
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (Ii901Requirement::csvRows($dashboard) as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';');
}
fclose($out);
exit;
