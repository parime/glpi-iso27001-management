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

use GlpiPlugin\Grcmanager\ServiceReport;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1901 : PDF (rapports de service), pour qui peut lire la fiche ; export noté dans les journaux.
Session::checkRight(ServiceReport::RIGHTNAME, READ);
if (!ServiceReport::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$item = new ServiceReport();
$item->check((int) ($_GET['id'] ?? 0), READ);
SensitiveNotification::logExport(ServiceReport::class, ServiceReport::getTypeName(1) . ' ' . $item->getID() . ' (PDF)');

$pdf = $item->renderPdf();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="servicereport-' . $item->getID() . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
