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

namespace GlpiPlugin\Grcmanager\Tests\Services\Oscal;

use GlpiPlugin\Grcmanager\Services\Oscal\OscalSchemaValidator;

/**
 * Issue #884 : validation d'un document OSCAL contre le schéma JSON officiel publié par le NIST
 * (OSCAL 1.2.3, copie dans resources/oscal/v1.2.3), par le validateur du plugin (issue #1369).
 */
final class OscalSchema
{
    /**
     * Erreurs de validation du document JSON $json contre le schéma du modèle $model ; liste vide si
     * le document est valide.
     *
     * @return list<string>
     */
    public static function errors(string $model, string $json): array
    {
        return OscalSchemaValidator::errors($model, json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }
}
