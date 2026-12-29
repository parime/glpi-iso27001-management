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
use GlpiPlugin\Grcmanager\Services\Export\RegisterDownload;
use GlpiPlugin\Grcmanager\SwiftRequirement;

// Issue #1886 : état du registre Swift CSCF (CSV ou PDF), à la demande, jamais enregistré. Même
// entité que l'écran du registre (registres de la session seulement).
Session::checkRight(SwiftRequirement::$rightname, READ);
if (!SwiftRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}
$entityId = SwiftRequirement::selectedRegister(SwiftRequirement::availableRegisters(), $_GET['entities_id'] ?? null);
if ($entityId === null) {
    throw new AccessDeniedHttpException();
}

RegisterDownload::send(
    SwiftRequirement::class,
    $entityId,
    'swift-cscf-' . $entityId . '-' . date('Y-m-d'),
    ($_GET['format'] ?? '') === 'pdf'
);
