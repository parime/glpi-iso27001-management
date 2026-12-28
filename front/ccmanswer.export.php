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
use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1875 : réponses CAIQ en CSV, à la demande, jamais enregistrées ni envoyées. Mêmes registres que
// l'écran, et aucun texte de la CSA.
Session::checkRight(CcmAnswer::$rightname, READ);
$entityId = CcmAnswer::isFrameworkEnabled()
    ? CcmAnswer::selectedRegister(CcmAnswer::availableRegisters(), $_GET['entities_id'] ?? null)
    : null;
if ($entityId === null) {
    throw new AccessDeniedHttpException();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="caiq-' . $entityId . '-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (Csv::neutralizeRows(CcmRegister::csvRows($entityId)) as $row) {
    fputcsv($out, $row, ';');
}
fclose($out);
exit;
