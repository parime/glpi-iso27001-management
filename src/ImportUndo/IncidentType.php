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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\ImportUndo;

use CommonDBTM;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use PluginGrcmanagerSecurityIncident;

/**
 * Incidents de sécurité créés à partir des alertes d'un fichier EDR / XDR. Leur suppression libère les identifiants
 * d'alerte : le bon fichier peut être importé ensuite.
 *
 * Un incident existant que le fichier a complété n'est pas annulable : les alertes et indicateurs ajoutés sont des
 * traces sur lesquelles une enquête a pu s'appuyer.
 */
final class IncidentType extends ImportedType
{
    public const NOTE_COMPLETED = 'completed';

    protected function itemtype(): string
    {
        return PluginGrcmanagerSecurityIncident::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return SecurityIncidentEdrImport::getImportURL();
    }

    public function menuPage(): string
    {
        return SecurityIncidentEdrImport::class;
    }

    public function canUndo(?CommonDBTM $owner): bool
    {
        return (bool) PluginGrcmanagerSecurityIncident::canPurge();
    }

    public function noteLabel(string $note): string
    {
        return $note === self::NOTE_COMPLETED ? __(
            'The incident completed by this file keeps the added alerts, indicators and links: an investigation may '
                . 'rely on them. Remove them from the incident if needed.',
            'grcmanager'
        ) : '';
    }
}
