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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;

/**
 * Issue #1783 (lots 2 à 4) : champs de la fiche d'une politique propres à « Mes politiques » : type
 * (catalogue), classification de confidentialité et journal de consultation. Gardés ici pour ne
 * pas allonger Policy : contrôle de la saisie et données du gabarit _policy_library_fields.
 */
final class PolicyLibraryFields
{
    /**
     * Saisie normalisée : type court sans balise (vide : NULL), classification connue (interne
     * sinon), case 0 ou 1. Seuls les champs envoyés sont touchés.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function prepareInput(array $input): array
    {
        if (array_key_exists('policy_type', $input)) {
            $type = PolicyCatalogRules::sanitizeType($input['policy_type']);
            $input['policy_type'] = $type === '' ? null : $type;
        }
        if (array_key_exists('confidentiality', $input)) {
            $input['confidentiality'] = PolicyLibraryRules::sanitizeConfidentiality($input['confidentiality']);
        }
        if (array_key_exists('log_consultations', $input)) {
            $input['log_consultations'] = empty($input['log_consultations']) ? 0 : 1;
        }

        return $input;
    }

    /**
     * Libellés des classifications.
     *
     * @return array<string, string>
     */
    public static function confidentialityLabels(): array
    {
        return [
            PolicyLibraryRules::CONFIDENTIALITY_PUBLIC     => _x('policy confidentiality', 'Public', 'grcmanager'),
            PolicyLibraryRules::CONFIDENTIALITY_INTERNAL   => _x('policy confidentiality', 'Internal', 'grcmanager'),
            PolicyLibraryRules::CONFIDENTIALITY_RESTRICTED => _x('policy confidentiality', 'Restricted', 'grcmanager'),
        ];
    }

    public static function confidentialityLabel(string $value): string
    {
        return self::confidentialityLabels()[PolicyLibraryRules::sanitizeConfidentiality($value)];
    }

    /**
     * Variables du gabarit de la fiche.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function formData(array $fields): array
    {
        $type = PolicyCatalogRules::sanitizeType($fields['policy_type'] ?? '');

        return [
            'library_type'             => $type,
            'library_types'            => PolicyCatalog::typeChoices($type),
            'library_confidentiality'  => PolicyLibraryRules::sanitizeConfidentiality(
                $fields['confidentiality'] ?? null
            ),
            'library_confidentialities' => self::confidentialityLabels(),
            'library_log'              => (int) !empty($fields['log_consultations']),
        ];
    }
}
