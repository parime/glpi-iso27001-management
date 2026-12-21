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

namespace GlpiPlugin\Grcmanager\Services\Oscal;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Issue #1369 : validation d'un document OSCAL contre le schéma JSON officiel publié par le NIST
 * (OSCAL 1.2.3, copie non modifiée dans resources/oscal/v1.2.3, voir son README.md), avec le
 * validateur opis/json-schema. Sert à l'import (aucune écriture si le fichier n'est pas valide) et aux
 * tests des exports (issue #884). Logique pure, sans GLPI.
 */
final class OscalSchemaValidator
{
    private const FILES = [
        OscalBuilder::MODEL_CATALOG            => 'oscal_catalog_schema.json',
        OscalBuilder::MODEL_PROFILE            => 'oscal_profile_schema.json',
        OscalBuilder::MODEL_SSP                => 'oscal_ssp_schema.json',
        OscalBuilder::MODEL_ASSESSMENT_RESULTS => 'oscal_assessment-results_schema.json',
        OscalBuilder::MODEL_MAPPING            => 'oscal_mapping_schema.json',
    ];

    /** Nombre d'erreurs rapportées au plus (le validateur s'arrête au-delà). */
    public const MAX_ERRORS = 10;

    public static function schemaFile(string $model): string
    {
        return dirname(__DIR__, 3) . '/resources/oscal/v' . OscalBuilder::OSCAL_VERSION . '/' . self::FILES[$model];
    }

    /**
     * Erreurs de validation du document déjà décodé (objets stdClass, json_decode(..., false)) contre le
     * schéma du modèle $model ; liste vide si le document est valide.
     *
     * @return list<string> « /chemin : message », au plus MAX_ERRORS
     */
    public static function errors(string $model, mixed $document): array
    {
        $schema = json_decode((string) file_get_contents(self::schemaFile($model)), false, 512, JSON_THROW_ON_ERROR);
        $validator = new Validator();
        $validator->setMaxErrors(self::MAX_ERRORS);
        $validator->resolver()?->registerRaw($schema, $schema->{'$id'});
        $result = $validator->validate($document, $schema->{'$id'});
        $error = $result->error();
        if ($result->isValid() || $error === null) {
            return [];
        }
        $lines = [];
        foreach ((new ErrorFormatter())->format($error, true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $lines[] = $path . ' : ' . $message;
            }
        }

        return array_slice($lines, 0, self::MAX_ERRORS);
    }
}
