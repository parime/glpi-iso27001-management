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

namespace GlpiPlugin\Grcmanager\Services\Standard;

/**
 * Issue #1881 : exigences d'ISO 37001:2025 (articles 4 à 10), numéros seulement ; les résumés affichés
 * sont rédigés par le projet (Iso37001Requirements::titles()), jamais le texte de la norme.
 *
 * Numéros relevés le 28/12/2026 dans deux sommaires publics qui concordent : celui de DIN Media
 * (sourceUrl()) et celui de l'échantillon d'iTeh Standards
 * (https://cdn.standards.iteh.ai/samples/85816/d19d9b16e3f2479ab6e21c58d374e268/ISO-37001-2025.pdf).
 * Granularité : le niveau le plus fin numéroté au sommaire, soit 47 exigences.
 *
 * Correspondances INDICATIVES, choisies par le projet : articles 4 à 10 et Annexe A d'ISO/IEC
 * 27001:2022. Aucune avec le RGPD.
 */
final class Iso37001Catalog implements RequirementCatalog
{
    /**
     * Numéro => écran, articles d'ISO 27001, mesures de l'Annexe A (listes séparées par une espace).
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const ROWS = [
        '4.1'   => ['ContextItem', '4.1', ''],
        '4.2'   => ['ContextItem', '4.2', ''],
        '4.3'   => ['', '4.3', ''],
        '4.4'   => ['', '4.4', ''],
        '4.5'   => ['Risk', '6.1.2 8.2', ''],
        '5.1.1' => ['ManagementReview', '5.1', 'A.5.4'],
        '5.1.2' => ['ManagementReview', '5.1', 'A.5.4'],
        '5.1.3' => ['Training', '5.1 7.3', 'A.5.4 A.6.3'],
        '5.2'   => ['Policy', '5.2', 'A.5.1'],
        '5.3.1' => ['ResponsibilityActivity', '5.3', 'A.5.2'],
        '5.3.2' => ['ResponsibilityActivity', '5.3', 'A.5.2'],
        '5.3.3' => ['ResponsibilityActivity', '5.3', 'A.5.3'],
        '6.1'   => ['Risk', '6.1.1 6.1.3', ''],
        '6.2'   => ['Objective', '6.2', ''],
        '6.3'   => ['', '6.3', ''],
        '7.1'   => ['', '7.1', ''],
        '7.2.1' => ['Competence', '7.2', ''],
        '7.2.2' => ['PersonnelCompliance', '7.2', 'A.6.1 A.6.2 A.6.4'],
        '7.3.1' => ['Training', '7.3', 'A.6.3'],
        '7.3.2' => ['Training', '7.2 7.3', 'A.6.3'],
        '7.3.3' => ['SupplierRisk', '7.3', 'A.5.19'],
        '7.3.4' => ['Training', '7.3', 'A.6.3'],
        '7.4'   => ['', '7.4', ''],
        '7.5.1' => ['Policy', '7.5.1', 'A.5.37'],
        '7.5.2' => ['Policy', '7.5.2', ''],
        '7.5.3' => ['Policy', '7.5.3', 'A.5.33'],
        '8.1'   => ['OperatingProcedure', '8.1', 'A.5.37'],
        '8.2'   => ['SupplierRisk', '8.1', 'A.5.19'],
        '8.3'   => ['OperatingProcedure', '', 'A.5.3'],
        '8.4'   => ['OperatingProcedure', '', 'A.5.3'],
        '8.5'   => ['SupplierRisk', '8.1', 'A.5.19 A.5.20'],
        '8.6'   => ['SupplierRisk', '', 'A.5.20'],
        '8.7'   => ['Policy', '', ''],
        '8.8'   => ['SupplierRisk', '', 'A.5.22'],
        '8.9'   => ['WhistleblowReport', '', 'A.6.8'],
        '8.10'  => ['WhistleblowReport', '', 'A.5.27 A.5.28 A.6.4'],
        '9.1'   => ['RiskIndicator', '9.1', 'A.5.36'],
        '9.2.1' => ['Audit', '9.2.1', 'A.5.35'],
        '9.2.2' => ['AuditProgramme', '9.2.2', 'A.5.35'],
        '9.2.3' => ['Audit', '9.2.1', 'A.5.35'],
        '9.2.4' => ['Audit', '9.2.2', 'A.5.35'],
        '9.3.1' => ['ManagementReview', '9.3.1', ''],
        '9.3.2' => ['ManagementReview', '9.3.2', ''],
        '9.3.3' => ['ManagementReview', '9.3.3', ''],
        '9.4'   => ['ManagementReview', '9.1', ''],
        '10.1'  => ['Objective', '10.1', ''],
        '10.2'  => ['Nonconformity', '10.2', ''],
    ];

    public static function edition(): string
    {
        return 'ISO 37001:2025';
    }

    public static function sourceUrl(): string
    {
        return 'https://www.din.de/de/mitwirken/normenausschuesse/naorg/veroeffentlichungen/'
            . 'wdc-beuth:din21:390254284/toc-3609824/download';
    }

    public static function requirements(): array
    {
        return array_map(static fn (array $row): array => [
            'module'  => $row[0],
            'isms'    => $row[1] === '' ? [] : explode(' ', $row[1]),
            'annex_a' => $row[2] === '' ? [] : explode(' ', $row[2]),
            'gdpr'    => [],
        ], self::ROWS);
    }
}
