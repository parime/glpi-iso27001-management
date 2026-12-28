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
use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Services\Export\RegisterDownload;

// Issue #1884 : état du registre Cyber Essentials (CSV ou PDF), à la demande, jamais enregistré. Même
// entité que l'écran du registre (registres de la session seulement).
Session::checkRight(CeRequirement::$rightname, READ);
if (!CeRequirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}
$entityId = CeRequirement::selectedRegister(CeRequirement::availableRegisters(), $_GET['entities_id'] ?? null);
if ($entityId === null) {
    throw new AccessDeniedHttpException();
}

RegisterDownload::send(
    CeRequirement::class,
    $entityId,
    'cyber-essentials-' . $entityId . '-' . date('Y-m-d'),
    ($_GET['format'] ?? '') === 'pdf'
);
