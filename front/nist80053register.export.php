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

use GlpiPlugin\Grcmanager\Nist80053Register;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #1885 : déclaration de l'entité active en CSV (état, justification, preuve), à la demande, jamais
// enregistrée ni envoyée. Mêmes droits et même évaluation que la page.
Session::checkRight(Nist80053Register::RIGHTNAME, READ);
Nist80053Register::check(READ);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="nist-sp-800-53-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (Nist80053Register::csvRows() as $row) {
    fputcsv($out, Csv::neutralizeRow($row), ';');
}
fclose($out);
exit;
