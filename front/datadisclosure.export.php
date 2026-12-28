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
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterExport;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DataDisclosure::class);

// Issue #1899 : export du registre des communications, à la demande et jamais persisté. Seules les fiches
// des entités de la session ; un traitement que la personne ne peut pas lire n'est pas nommé.
Session::checkRight(DataDisclosure::RIGHTNAME, READ);

$format = ($_GET['format'] ?? 'pdf') === 'csv' ? 'csv' : 'pdf';
// Donnée sensible : chaque export est tracé (Administration > Journaux, et journal d'audit).
SensitiveNotification::logExport(
    DataDisclosure::class,
    __('Register of data disclosures', 'grcmanager') . ' (' . strtoupper($format) . ')'
);
AuditLog::record('export', DataDisclosure::class, 0, 0, 'success', ['format' => $format]);

RegisterExport::send(
    $format,
    'registre-communications-' . date('Y-m-d'),
    DataDisclosure::registerColumns(),
    DataDisclosure::registerRows(),
    [
        'title' => __('Register of data disclosures', 'grcmanager'),
        'count' => __('Disclosures in the register', 'grcmanager'),
        'empty' => __('The register contains no disclosure.', 'grcmanager'),
    ]
);

exit;
