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
 * Issue #1880 : exigences d'ISO 37301:2021 (articles 4 à 10), numéros seulement ; les résumés affichés
 * sont rédigés par le projet (Iso37301Requirements::titles()), jamais le texte de la norme.
 *
 * Numéros relevés le 28/12/2026 dans deux sommaires publics de DIN Media, qui concordent :
 * - ISO 37301:2021 (E) : adresse donnée par sourceUrl()
 * - DIN ISO 37301:2021-11 (E) : même dossier, wdc-beuth:din21:344577424/toc-3305755/download
 * Granularité : le niveau le plus fin numéroté au sommaire, soit 42 exigences. L'amendement 1:2024
 * (climat) n'ajoute pas d'entrée ici : son contenu n'a pas été vérifié.
 *
 * Correspondances INDICATIVES, choisies par le projet : articles 4 à 10 et Annexe A d'ISO/IEC
 * 27001:2022 (numéros déjà tenus par le plugin), articles du RGPD (vérifiés sur le texte publié par la
 * CNIL : https://www.cnil.fr/fr/reglement-europeen-protection-donnees).
 */
final class Iso37301Catalog implements RequirementCatalog
{
    /**
     * Numéro => écran, articles d'ISO 27001, mesures de l'Annexe A, articles du RGPD (listes séparées
     * par une espace).
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    private const ROWS = [
        '4.1'   => ['ContextItem', '4.1', '', ''],
        '4.2'   => ['ContextItem', '4.2', '', ''],
        '4.3'   => ['', '4.3', '', ''],
        '4.4'   => ['', '4.4', '', ''],
        '4.5'   => ['ComplianceObligation', '4.2', 'A.5.31 A.5.32 A.5.34', '5 24'],
        '4.6'   => ['Risk', '6.1.2 8.2', '', '35'],
        '5.1.1' => ['ManagementReview', '5.1', 'A.5.4', '24'],
        '5.1.2' => ['Training', '5.1 7.3', 'A.5.4 A.6.3', ''],
        '5.1.3' => ['ResponsibilityActivity', '5.3', 'A.5.2', '38'],
        '5.2'   => ['Policy', '5.2', 'A.5.1', '24'],
        '5.3.1' => ['ResponsibilityActivity', '5.1 5.3', 'A.5.2', ''],
        '5.3.2' => ['ResponsibilityActivity', '5.3', 'A.5.2', '37 38 39'],
        '5.3.3' => ['ResponsibilityActivity', '5.3', 'A.5.4', ''],
        '5.3.4' => ['ResponsibilityActivity', '5.3', 'A.6.2', ''],
        '6.1'   => ['Risk', '6.1.1 6.1.3', '', ''],
        '6.2'   => ['Objective', '6.2', '', ''],
        '6.3'   => ['', '6.3', '', ''],
        '7.1'   => ['', '7.1', '', ''],
        '7.2.1' => ['Competence', '7.2', '', ''],
        '7.2.2' => ['PersonnelCompliance', '7.2', 'A.6.1 A.6.2 A.6.4', ''],
        '7.2.3' => ['Training', '7.2', 'A.6.3', '39'],
        '7.3'   => ['Training', '7.3', 'A.6.3', '39'],
        '7.4'   => ['', '7.4', '', ''],
        '7.5.1' => ['Policy', '7.5.1', 'A.5.37', ''],
        '7.5.2' => ['Policy', '7.5.2', '', ''],
        '7.5.3' => ['Policy', '7.5.3', 'A.5.33', ''],
        '8.1'   => ['OperatingProcedure', '8.1', 'A.5.37', ''],
        '8.2'   => ['ComplianceObligation', '8.1', 'A.5.36', '24'],
        '8.3'   => ['WhistleblowReport', '', 'A.6.8', ''],
        '8.4'   => ['WhistleblowReport', '', 'A.5.27 A.5.28', ''],
        '9.1.1' => ['ComplianceObligation', '9.1', 'A.5.36', ''],
        '9.1.2' => ['', '9.1', '', ''],
        '9.1.3' => ['RiskIndicator', '9.1', '', ''],
        '9.1.4' => ['ManagementReview', '9.1', '', ''],
        '9.1.5' => ['', '', 'A.5.33', '30'],
        '9.2.1' => ['Audit', '9.2.1', 'A.5.35', ''],
        '9.2.2' => ['AuditProgramme', '9.2.2', 'A.5.35', ''],
        '9.3.1' => ['ManagementReview', '9.3.1', '', ''],
        '9.3.2' => ['ManagementReview', '9.3.2', '', ''],
        '9.3.3' => ['ManagementReview', '9.3.3', '', ''],
        '10.1'  => ['Objective', '10.1', '', ''],
        '10.2'  => ['Nonconformity', '10.2', '', ''],
    ];

    public static function edition(): string
    {
        return 'ISO 37301:2021';
    }

    public static function sourceUrl(): string
    {
        return 'https://www.din.de/de/mitwirken/normenausschuesse/naorg/veroeffentlichungen/'
            . 'wdc-beuth:din21:339998654/toc-3263503/download';
    }

    public static function requirements(): array
    {
        return array_map(static fn (array $row): array => [
            'module'  => $row[0],
            'isms'    => self::codes($row[1]),
            'annex_a' => self::codes($row[2]),
            'gdpr'    => self::codes($row[3]),
        ], self::ROWS);
    }

    /** @return list<string> */
    private static function codes(string $list): array
    {
        return $list === '' ? [] : explode(' ', $list);
    }
}
