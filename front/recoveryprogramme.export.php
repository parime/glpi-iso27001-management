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

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #834 : programme des tests de reprise en CSV, avec les droits et les entités de la personne (droit de
// la continuité, processus lisibles seulement). Cellules protégées contre l'injection de formules.
Session::checkRight(BusinessProcess::$rightname, READ);

$lines = BusinessProcessRecovery::programmeCsvRows(BusinessProcessRecovery::programme(date('Y-m-d')));

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="tests-de-reprise-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach ($lines as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
}
fclose($out);
exit;
