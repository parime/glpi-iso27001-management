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

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Issue #884 : validation d'un document OSCAL contre le schéma JSON officiel publié par le NIST
 * (OSCAL 1.2.3, copie dans tests/fixtures/oscal/v1.2.3, voir le README.md de ce dossier).
 */
final class OscalSchema
{
    private const FILES = [
        'catalog'              => 'oscal_catalog_schema.json',
        'profile'              => 'oscal_profile_schema.json',
        'system-security-plan' => 'oscal_ssp_schema.json',
        'assessment-results'   => 'oscal_assessment-results_schema.json',
    ];

    /**
     * Erreurs de validation du document JSON $json contre le schéma du modèle $model (racine du
     * document) ; liste vide si le document est valide.
     *
     * @return array<string, mixed>
     */
    public static function errors(string $model, string $json): array
    {
        $file = dirname(__DIR__, 3) . '/fixtures/oscal/v1.2.3/' . self::FILES[$model];
        $schema = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        $validator = new Validator();
        $validator->setMaxErrors(20);
        $validator->resolver()->registerRaw($schema, $schema->{'$id'});
        $result = $validator->validate(json_decode($json, false, 512, JSON_THROW_ON_ERROR), $schema->{'$id'});
        if ($result->isValid()) {
            return [];
        }
        $error = $result->error();

        return $error === null ? ['/' => 'invalid'] : (new ErrorFormatter())->format($error, true);
    }
}
