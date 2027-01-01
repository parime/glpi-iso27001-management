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
use GlpiPlugin\Grcmanager\GrundschutzCheck;
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\Services\Export\RegisterDownload;

// Issue #1873 : vérification d'un objet cible d'IT-Grundschutz, en CSV ou en PDF, à la demande, jamais
// enregistrée. Droit de la rubrique, puis droit ET entité de la fiche (check), comme l'onglet.
Session::checkRight(GrundschutzObject::RIGHTNAME, READ);
if (!GrundschutzObject::isModuleEnabled()) {
    throw new AccessDeniedHttpException();
}
$objectId = (int) ($_GET['id'] ?? 0);
$object = new GrundschutzObject();
if ($objectId <= 0) {
    throw new NotFoundHttpException();
}
$object->check($objectId, READ);

RegisterDownload::send(
    GrundschutzCheck::class,
    $objectId,
    'it-grundschutz-' . $objectId . '-' . date('Y-m-d'),
    ($_GET['format'] ?? '') === 'pdf'
);
