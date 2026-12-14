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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ParkSoftwareMachines;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1493 : postes d'un logiciel surveillé, avec l'architecture, l'adresse IP de l'agent (droit
// de lecture des ordinateurs) et le dernier inventaire. Mêmes droits que les vulnérabilités du parc ;
// lecture seule, dans les entités actives ; les exports sont journalisés.
Session::checkRight(ParkVulnerability::RIGHTNAME, READ);
Session::checkRight(Software::$rightname, READ);

$canonicalId = (int) ($_GET['id'] ?? 0);
$versions = array_values(array_filter(
    array_map(static fn ($v): string => substr(trim((string) $v), 0, 255), (array) ($_GET['versions'] ?? [])),
    static fn (string $v): bool => $v !== ''
));
$product = ParkSoftwareMachines::productLabel($canonicalId);
if ($product === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
$withIp = ParkSoftwareMachines::canSeeIp();
$export = (string) ($_GET['export'] ?? '');

if ($export === 'csv' || $export === 'pdf') {
    $rows = ParkSoftwareMachines::rows($canonicalId, $versions, $withIp);
    \GlpiPlugin\Grcmanager\AuditLog::record(
        'export',
        ParkVulnerability::class,
        0,
        0,
        'success',
        ['format' => $export, 'list' => 'software_machines', 'canonical_id' => $canonicalId, 'rows' => count($rows)]
    );
    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        $filename = ParkSoftwareMachines::filename($canonicalId, 'csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
        foreach (ParkSoftwareMachines::csvRows($rows, $withIp) as $line) {
            fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
        }
        fclose($out);
        exit;
    }
    $pdf = \GlpiPlugin\Grcmanager\Pdf\PdfRenderer::renderHtmlToPdf(
        ParkSoftwareMachines::renderPdfHtml($canonicalId, $versions),
        'landscape'
    );
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . ParkSoftwareMachines::filename($canonicalId, 'pdf') . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

\GlpiPlugin\Grcmanager\Menu::header(
    ParkVulnerability::class,
    ParkVulnerability::getTypeName(),
    ParkVulnerability::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(ParkVulnerability::class);
\GlpiPlugin\Grcmanager\PageHelp::show('parksoftwaremachines');

TemplateRenderer::getInstance()->display('@grcmanager/park_software_machines.html.twig', [
    'product'     => $product,
    'versions'    => $versions,
    'rows'        => ParkSoftwareMachines::rows($canonicalId, $versions, $withIp),
    'max_rows'    => ParkSoftwareMachines::MAX_ROWS,
    'with_ip'     => $withIp,
    'multi'       => \GlpiPlugin\Grcmanager\EntityPerimeter::isMultiEntity(),
    'back_url'    => ParkVulnerability::getSearchURL(),
    'csv_url'     => ParkSoftwareMachines::getURL($canonicalId, $versions, 'csv'),
    'pdf_url'     => ParkSoftwareMachines::getURL($canonicalId, $versions, 'pdf'),
]);

Html::footer();
