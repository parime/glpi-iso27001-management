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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\CraConformity;
use GlpiPlugin\Grcmanager\CraDeclaration;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

// Issue #1895 : déclaration UE de conformité d'un produit du Cyber Resilience Act en PDF, brouillon ou, avec
// « version », PDF figé à l'approbation. Droit de lire le produit, entité comprise ; refusé quand le
// référentiel est désactivé.
Session::checkRight(CraProduct::RIGHTNAME, READ);
if (!CraProduct::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$product = new CraProduct();
$productId = (int) ($_GET['id'] ?? 0);
$product->check($productId, READ);

$version = (int) ($_GET['version'] ?? 0);
$pdf = $version > 0
    ? CraDeclaration::frozenPdf($productId, $version)
    : PdfRenderer::renderHtmlToPdf(CraDeclaration::render($product, CraConformity::rowOf($productId)));
if ($pdf === null && $version > 0 && CraDeclaration::hasVersion($productId, $version)) {
    // Issue #2056 : PDF figé absent du disque ou modifié depuis, dit à qui pouvait le lire.
    \GlpiPlugin\Grcmanager\DocumentOpening::showMissing(
        sprintf(__('%1$s, version %2$d', 'grcmanager'), CraDeclaration::getTypeName(1), $version),
        __('The frozen PDF of this version is no longer on the server, or it was changed after the approval. Ask your GLPI administrator to restore it from a backup.', 'grcmanager'),
        $product->getLinkURL(),
        $product->getName()
    );

    return;
}
if ($pdf === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}

// Chaque export est tracé (Administration > Journaux, et journal d'audit).
SensitiveNotification::logExport(CraDeclaration::class, CraDeclaration::getTypeName(1) . ' (PDF)');
AuditLog::record('export', CraProduct::class, $productId, 0, 'success', ['version' => $version]);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="declaration-ue-' . $productId
    . ($version > 0 ? '-v' . $version : '-brouillon') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
