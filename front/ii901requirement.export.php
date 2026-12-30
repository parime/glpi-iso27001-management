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
use GlpiPlugin\Grcmanager\Ii901Requirement;

// Issue #1882 : état des règles II 901 d'un système (CSV ou PDF), à la demande, jamais enregistré.
// Systèmes accessibles seulement ; un système demandé mais refusé n'est pas remplacé par un autre.
Session::checkRight(Ii901Requirement::$rightname, READ);
$export = Ii901Requirement::export($_GET['system'] ?? null, $_GET['format'] ?? '');
if ($export === null) {
    throw new AccessDeniedHttpException();
}
header('Content-Type: ' . $export['type']);
header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
echo $export['content'];
exit;
