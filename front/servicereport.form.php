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

use GlpiPlugin\Grcmanager\ServiceReport;

// Issue #1901 : fiche (rapports de service) et ses envois. Droit ET entité de l'élément visé vérifiés
// pour chaque écriture (ServiceAgreementFormTrait::handleFormRequest) ; jeton CSRF vérifié par GLPI.
Session::checkRight(ServiceReport::RIGHTNAME, READ);
if (!ServiceReport::isModuleEnabled()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

ServiceReport::handleFormRequest($_POST, [
    'id'                                    => (int) ($_GET['id'] ?? 0),
    'plugin_grcmanager_serviceagreements_id' => (int) ($_GET['plugin_grcmanager_serviceagreements_id'] ?? 0),
]);
