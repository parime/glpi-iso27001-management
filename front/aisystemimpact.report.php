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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemImpact;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiImpactRules;

// Issue #1889 : PDF de l'évaluation d'impact d'un système d'IA. Avec « version », le PDF figé à
// l'approbation, servi ici (et non par front/document.send.php, qui exige des droits sur les Documents).
Session::checkRight(AiSystemImpact::RIGHTNAME, READ);

$system = new AiSystem();
$system->check((int) ($_GET['id'] ?? 0), READ);
$kind = AiImpactRules::sanitizeKind($_GET['kind'] ?? '');
$version = (int) ($_GET['version'] ?? 0);
$assessment = AiSystemImpact::forSystem((int) $system->getID(), $kind);
if ($assessment === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
$pdf = $version > 0
    ? $assessment->frozenVersion($version)
    : PdfRenderer::renderHtmlToPdf(AiSystemImpact::renderReport($system, $assessment->fields));
if ($pdf === null && $version > 0 && $assessment->hasVersion($version)) {
    // Issue #2056 : PDF figé absent du disque ou modifié depuis, dit à qui pouvait le lire.
    \GlpiPlugin\Grcmanager\DocumentOpening::showMissing(
        sprintf(__('%1$s, version %2$d', 'grcmanager'), AiSystemImpact::getTypeName(1), $version),
        __('The frozen PDF of this version is no longer on the server, or it was changed after the approval. Ask your GLPI administrator to restore it from a backup.', 'grcmanager'),
        $system->getLinkURL(),
        $system->getName()
    );

    return;
}
if ($pdf === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

AuditLog::record('export', AiSystemImpact::class, (int) $assessment->getID(), 0, 'success', ['version' => $version]);

$suffix = $version > 0 ? '-v' . $version : '';
header('Content-Type: application/pdf');
header(sprintf('Content-Disposition: attachment; filename="impact-ia-%s-%d%s.pdf"', $kind, $system->getID(), $suffix));
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
