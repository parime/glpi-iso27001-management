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

use GlpiPlugin\Grcmanager\PciTra;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1903 : analyses de risque ciblées de PCI DSS en PDF, pour l'évaluateur : une fiche (id), ou
// toutes celles des entités de la session. Droit de la rubrique, référentiel PCI DSS activé, entité de la
// fiche (check) ; calculé à la demande, rien n'est conservé, chaque export est tracé.
Session::checkRight(PciTra::RIGHTNAME, READ);
if (!PciTra::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$id = (int) ($_GET['id'] ?? 0);
if ($id > 0) {
    $item = new PciTra();
    $item->check($id, READ);
    $analyses = [$item->fields];
} else {
    $analyses = PciTra::analyses();
}
SensitiveNotification::logExport(PciTra::class, PciTra::getTypeName(2) . ' (PDF)');

$pdf = PdfRenderer::renderHtmlToPdf(PciTra::renderPdf($analyses));
$filename = 'pci-dss-tra-' . ($id > 0 ? $id . '-' : '') . date('Y-m-d') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
