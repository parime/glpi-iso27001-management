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
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\DoraClassification;
use GlpiPlugin\Grcmanager\DoraIncidentReport;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1894 : contenu d'une notification DORA prérempli depuis l'incident, en CSV ou en PDF, à la
// demande et jamais conservé. Rien n'est envoyé à une autorité. Mêmes droits que l'incident.
Session::checkLoginUser();
$incident = DoraClassification::incident((int) ($_GET['id'] ?? 0));
if ($incident === null) {
    throw new AccessDeniedHttpException();
}
$report = is_string($_GET['report'] ?? null) ? $_GET['report'] : '';
// Rapport inconnu, ou reclassement d'un incident jamais classé majeur.
if (!DoraClassification::isReportAvailable((int) $incident->getID(), $report)) {
    throw new NotFoundHttpException();
}
$format = ($_GET['format'] ?? '') === 'pdf' ? 'pdf' : 'csv';
$id = (int) $incident->getID();
AuditLog::record('export', PluginGrcmanagerSecurityIncident::class, $id, $id, 'success', [
    'format' => 'dora-' . $report . '-' . $format,
]);
$filename = 'dora-' . $report . '-' . $id . '-' . date('Y-m-d');

if ($format === 'pdf') {
    $pdf = DoraIncidentReport::pdf($incident, $report);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (DoraIncidentReport::csvRows($incident, $report) as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
}
fclose($out);
exit;
