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
use GlpiPlugin\Grcmanager\AiSystemLiteracy;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1891 : personnes à former d'un système d'IA (ou de tous ceux du registre visible sans
// systems_id), calculées à la demande, jamais enregistrées. Données nominatives : lecture du registre,
// des formations et des résultats nominatifs. Cellules protégées contre l'injection de formules.
Session::checkRight(AiSystem::RIGHTNAME, READ);
if (!AiSystemLiteracy::canSeeNominative()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$systemId = (int) ($_GET['systems_id'] ?? 0);
if ($systemId > 0) {
    (new AiSystem())->check($systemId, READ);
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="formation-utilisateurs-ia-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (AiSystemLiteracy::csvRows($systemId) as $row) {
    fputcsv($out, Csv::neutralizeRow($row), ';', '"', '');
}
fclose($out);
exit;
