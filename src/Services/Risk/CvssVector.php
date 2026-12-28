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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1904 : lecture d'un vecteur CVSS et calcul de son score, d'après les spécifications de
 * FIRST, propriétaire de CVSS :
 * - version 3.1 : https://www.first.org/cvss/v3-1/specification-document (sections 6 et 7) ;
 * - version 4.0 : https://www.first.org/cvss/v4.0/specification-document (sections 7 et 8).
 *
 * Le score mesure une gravité, pas un risque (guide de l'utilisateur 3.1, section 2.1) : la
 * projection sur la matrice (ScoringProjection) n'en tire que l'impact, et la vraisemblance
 * seulement de la maturité de l'exploitation (métrique E) quand elle est renseignée.
 */
final class CvssVector
{
    public const V31 = '3.1';
    public const V40 = '4.0';

    /** Longueur maximale acceptée (colonne de la base). */
    public const MAX_LENGTH = 255;

    public const ERROR_FORMAT = 'format';
    public const ERROR_VERSION = 'version';
    public const ERROR_METRIC = 'metric';
    public const ERROR_DUPLICATE = 'duplicate';
    public const ERROR_MISSING = 'missing';
    public const ERROR_ORDER = 'order';

    public const THREAT_UNREPORTED = 'unreported';
    public const THREAT_POC = 'poc';
    public const THREAT_ATTACKED = 'attacked';

    /** Maturités de l'exploitation, de la moins à la plus avancée. */
    public const THREATS = [self::THREAT_UNREPORTED, self::THREAT_POC, self::THREAT_ATTACKED];

    /**
     * Métriques et valeurs admises, dans l'ordre de la spécification (imposé en 4.0).
     *
     * @var array<string, array<string, string>>
     */
    private const METRICS = [
        self::V31 => [
            'AV' => 'N A L P', 'AC' => 'L H', 'PR' => 'N L H', 'UI' => 'N R', 'S' => 'U C',
            'C' => 'H L N', 'I' => 'H L N', 'A' => 'H L N',
            'E' => 'X H F P U', 'RL' => 'X U W T O', 'RC' => 'X C R U',
            'CR' => 'X H M L', 'IR' => 'X H M L', 'AR' => 'X H M L',
            'MAV' => 'X N A L P', 'MAC' => 'X L H', 'MPR' => 'X N L H', 'MUI' => 'X N R', 'MS' => 'X U C',
            'MC' => 'X N L H', 'MI' => 'X N L H', 'MA' => 'X N L H',
        ],
        self::V40 => [
            'AV' => 'N A L P', 'AC' => 'L H', 'AT' => 'N P', 'PR' => 'N L H', 'UI' => 'N P A',
            'VC' => 'H L N', 'VI' => 'H L N', 'VA' => 'H L N', 'SC' => 'H L N', 'SI' => 'H L N', 'SA' => 'H L N',
            'E' => 'X A P U',
            'CR' => 'X H M L', 'IR' => 'X H M L', 'AR' => 'X H M L',
            'MAV' => 'X N A L P', 'MAC' => 'X L H', 'MAT' => 'X N P', 'MPR' => 'X N L H', 'MUI' => 'X N P A',
            'MVC' => 'X H L N', 'MVI' => 'X H L N', 'MVA' => 'X H L N',
            'MSC' => 'X H L N', 'MSI' => 'X S H L N', 'MSA' => 'X S H L N',
            'S' => 'X N P', 'AU' => 'X N Y', 'R' => 'X A U I', 'V' => 'X D C', 'RE' => 'X L M H',
            'U' => 'X Clear Green Amber Red',
        ],
    ];

    /** Nombre de métriques de base, toutes obligatoires (les premières de METRICS). */
    private const BASE_COUNT = [self::V31 => 8, self::V40 => 11];

    /** Métriques de menace (temporelles en 3.1). */
    private const THREAT_METRICS = [self::V31 => ['E', 'RL', 'RC'], self::V40 => ['E']];

    /** Métriques supplémentaires de la version 4.0 : sans effet sur le score. */
    private const SUPPLEMENTAL = ['S', 'AU', 'R', 'V', 'RE', 'U'];

    /**
     * Métriques du vecteur, ou la raison du refus (constantes ERROR_*).
     *
     * @return array{version: string, metrics: array<string, string>}|string
     */
    public static function parse(string $vector): array|string
    {
        $parts = explode('/', trim($vector));
        $prefix = array_shift($parts);
        if (strlen($vector) > self::MAX_LENGTH || $parts === [] || !str_starts_with($prefix, 'CVSS:')) {
            return self::ERROR_FORMAT;
        }
        $version = substr($prefix, 5);
        if (!isset(self::METRICS[$version])) {
            return self::ERROR_VERSION;
        }
        $allowed = self::METRICS[$version];
        $metrics = [];
        foreach ($parts as $part) {
            [$name, $value] = explode(':', $part, 2) + [1 => ''];
            if (!isset($allowed[$name]) || !in_array($value, explode(' ', $allowed[$name]), true)) {
                return self::ERROR_METRIC;
            }
            if (isset($metrics[$name])) {
                return self::ERROR_DUPLICATE;
            }
            $metrics[$name] = $value;
        }
        $names = array_keys($allowed);
        if (array_diff(array_slice($names, 0, self::BASE_COUNT[$version]), array_keys($metrics)) !== []) {
            return self::ERROR_MISSING;
        }
        // Section 7 de la spécification 4.0 : l'ordre des métriques est imposé.
        $given = array_keys($metrics);
        if ($version === self::V40 && array_values(array_intersect($names, $given)) !== $given) {
            return self::ERROR_ORDER;
        }

        return ['version' => $version, 'metrics' => $metrics];
    }

    /**
     * Score du vecteur, ou la raison du refus.
     *
     * - score, severity : score complet, avec toutes les métriques renseignées ;
     * - groups : métriques prises en compte, B (base), T (menace), E (environnement) ;
     * - base_score : gravité sans les métriques de menace, qui sert à proposer l'impact (la menace
     *   sert à la vraisemblance : elle ne compte pas deux fois) ;
     * - threat : maturité de l'exploitation (THREATS), vide si la métrique E n'est pas renseignée.
     *
     * @return array{version: string, groups: string, score: float, severity: string, base_score: float,
     *     threat: string}|string
     */
    public static function evaluate(string $vector): array|string
    {
        $parsed = self::parse($vector);
        if (is_string($parsed)) {
            return $parsed;
        }
        $version = $parsed['version'];
        $metrics = array_filter($parsed['metrics'], static fn (string $value): bool => $value !== 'X');
        $threatMetrics = self::THREAT_METRICS[$version];
        $withoutThreat = array_diff_key($metrics, array_flip($threatMetrics));
        $base = array_slice(array_keys(self::METRICS[$version]), 0, self::BASE_COUNT[$version]);
        $supplemental = $version === self::V40 ? self::SUPPLEMENTAL : [];
        $environmental = array_diff(array_keys($withoutThreat), $base, $supplemental) !== [];
        $score = self::score($version, $metrics, $environmental);

        return [
            'version'    => $version,
            'groups'     => 'B' . (count($withoutThreat) < count($metrics) ? 'T' : '') . ($environmental ? 'E' : ''),
            'score'      => $score,
            'severity'   => self::severity($score),
            'base_score' => self::score($version, $withoutThreat, $environmental),
            'threat'     => match ($metrics['E'] ?? '') {
                // 4.0 : A (attaques ou outils) ; 3.1 : H et F (code d'exploitation fonctionnel).
                'A', 'H', 'F' => self::THREAT_ATTACKED,
                'P'           => self::THREAT_POC,
                'U'           => self::THREAT_UNREPORTED,
                default       => '',
            },
        ];
    }

    /**
     * @param array<string, string> $metrics métriques renseignées (sans « X »)
     */
    private static function score(string $version, array $metrics, bool $environmental): float
    {
        return $version === self::V40 ? Cvss40::score($metrics) : Cvss31::score($metrics, $environmental);
    }

    /** Échelle qualitative de la gravité, identique en 3.1 (section 5) et en 4.0 (section 6). */
    public static function severity(float $score): string
    {
        return match (true) {
            $score >= 9.0 => 'critical',
            $score >= 7.0 => 'high',
            $score >= 4.0 => 'medium',
            $score > 0.0  => 'low',
            default       => 'none',
        };
    }
}
