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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterExport;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DataBreach::class);

// Issue #620 : export du registre des violations (article 33.5) pour l'autorité de contrôle, à la demande
// et jamais persisté. Seules les fiches des entités de la session ; un incident ou un traitement que la
// personne ne peut pas lire n'est pas nommé.
Session::checkRight(DataBreach::$rightname, READ);

$format = ($_GET['format'] ?? 'pdf') === 'csv' ? 'csv' : 'pdf';
// Donnée sensible : chaque export est tracé (Administration > Journaux, et journal d'audit).
SensitiveNotification::logExport(
    DataBreach::class,
    __('Breach register', 'grcmanager') . ' (' . strtoupper($format) . ')'
);
AuditLog::record('export', DataBreach::class, 0, 0, 'success', ['format' => $format]);

RegisterExport::send(
    $format,
    'registre-violations-' . date('Y-m-d'),
    DataBreach::registerColumns(),
    DataBreach::registerRows(),
    [
        'title' => __('Register of personal data breaches', 'grcmanager'),
        'count' => __('Breaches in the register', 'grcmanager'),
        'empty' => __('The register contains no breach.', 'grcmanager'),
    ]
);

exit;
