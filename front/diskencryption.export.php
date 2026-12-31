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

use GlpiPlugin\Grcmanager\DiskEncryption;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #2004 : écarts de chiffrement en CSV, à la demande, jamais enregistrés. Mêmes droits que la page ;
// seuls les ordinateurs que la personne peut lire y figurent. Aucune clé de récupération : le plugin n'en a pas.
Session::checkRight(DiskEncryption::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="ecarts-chiffrement-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach (DiskEncryption::csvRows() as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
}
fclose($out);
exit;
