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

use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #547 : dossier d'homologation en PDF, à la demande (état actuel du dossier). Le dossier figé
// à la soumission est le document joint, dans l'onglet Documents.
Session::checkRight(Accreditation::RIGHTNAME, READ);

$item = new Accreditation();
if (!$item->getFromDB((int) ($_GET['id'] ?? 0)) || !$item->can($item->getID(), READ)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

// Le dossier cite le registre des risques : chaque export est tracé (Administration > Journaux).
SensitiveNotification::logExport(Accreditation::class, Accreditation::getTypeName(1) . ' (PDF)');

$pdf = PdfRenderer::renderHtmlToPdf($item->renderDossier());

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="homologation-' . $item->getID() . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
