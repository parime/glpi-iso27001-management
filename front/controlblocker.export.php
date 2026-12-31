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

use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// Issue #2007 : blocages de la vue « Mesures bloquées » en CSV, avec son filtre et son tri, calculés à
// la demande avec les droits et les entités de la personne (rien n'est conservé). Cellules protégées
// contre l'injection de formules (Csv::neutralizeRow()).
Session::checkRight(ControlBlocker::RIGHTNAME, READ);
if (!ControlBlocker::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$category = ControlBlockerRules::normalizeCategory($_GET['category'] ?? null);
$lines = ControlBlocker::csvRows(
    ControlBlocker::rows(
        ControlBlocker::collect(),
        ControlBlockerRules::normalizeSort($_GET['sort'] ?? null),
        ControlBlockerRules::normalizeOrder($_GET['order'] ?? null),
        $category
    ),
    ControlBlockerRules::ofCategory(ControlBlocker::soaBlockers(), $category)
);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="mesures-bloquees-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
foreach ($lines as $line) {
    fputcsv($out, Csv::neutralizeRow($line), ';', '"', '');
}
fclose($out);
exit;
