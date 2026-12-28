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

use GlpiPlugin\Grcmanager\ServiceReview;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1901 : PDF (revues de service), pour qui peut lire la fiche ; export noté dans les journaux.
Session::checkRight(ServiceReview::RIGHTNAME, READ);
if (!ServiceReview::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$item = new ServiceReview();
$item->check((int) ($_GET['id'] ?? 0), READ);
SensitiveNotification::logExport(ServiceReview::class, ServiceReview::getTypeName(1) . ' ' . $item->getID() . ' (PDF)');

$pdf = $item->renderPdf();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="servicereview-' . $item->getID() . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
