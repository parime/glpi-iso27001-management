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
use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Services\Export\RegisterDownload;

// Issue #1872 : déclaration d'applicabilité BSI C5 (CSV ou PDF), à la demande, jamais enregistré. Même
// entité que l'écran du registre (registres de la session seulement).
Session::checkRight(C5Requirement::$rightname, READ);
if (!C5Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}
$entityId = C5Requirement::selectedRegister(C5Requirement::availableRegisters(), $_GET['entities_id'] ?? null);
if ($entityId === null) {
    throw new AccessDeniedHttpException();
}

RegisterDownload::send(
    C5Requirement::class,
    $entityId,
    'bsi-c5-' . $entityId . '-' . date('Y-m-d'),
    ($_GET['format'] ?? '') === 'pdf'
);
