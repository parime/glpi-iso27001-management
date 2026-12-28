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

use GlpiPlugin\Grcmanager\DoraTestFindings;

// Issue #1893 : constats d'un test de résilience ou d'un TLPT (créer, lier ou retirer une non-conformité).
// Droit et entité de la fiche visée, puis droit de lire ou de créer la non-conformité, vérifiés par
// handleRequest() ; jeton CSRF vérifié par GLPI.
Session::checkLoginUser();

DoraTestFindings::handleRequest($_POST);
