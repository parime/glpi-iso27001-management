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

namespace GlpiPlugin\Grcmanager\Services\Red;

use GlpiPlugin\Grcmanager\Services\Cra\CraRules;

/**
 * Issue #1879 : règles de l'évaluation d'un équipement radio (RedCatalog). Logique pure, sans GLPI.
 *
 * Aucune conclusion n'est déduite : la personne dit quelles exigences essentielles s'appliquent, note
 * chaque exigence de la norme et chaque restriction, puis choisit elle-même la façon dont la norme est
 * appliquée et la procédure d'évaluation. Ces règles contrôlent la saisie, comptent les réponses et
 * disent ce qui manque avant de figer l'évaluation.
 */
final class RedRules
{
    public const YES = 'yes';
    public const NO = 'no';

    /** Façon dont la norme harmonisée est appliquée, dans les termes de l'article 17 de la RED. */
    public const BASIS_FULL = 'full';
    public const BASIS_PARTIAL = 'partial';
    public const BASIS_NONE = 'none';
    public const BASES = [self::BASIS_FULL, self::BASIS_PARTIAL, self::BASIS_NONE];

    /** Procédures de l'article 17 : contrôle interne (annexe II), examen UE de type (III), qualité (IV). */
    public const PROCEDURE_II = 'II';
    public const PROCEDURE_III = 'III';
    public const PROCEDURE_IV = 'IV';
    public const PROCEDURES = [self::PROCEDURE_II, self::PROCEDURE_III, self::PROCEDURE_IV];

    /** Réponse à une restriction : le produit est dans ce cas, ou non (motif obligatoire). */
    public const CONCERNED = 'concerned';
    public const NOT_CONCERNED = 'not_concerned';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    /** Refus propre aux restrictions ; les autres sont ceux de CraRules::check(). */
    public const ERROR_REASON = 'reason';

    private const CHOICES = [
        'applies'   => [self::YES, self::NO],
        'basis'     => self::BASES,
        'procedure' => self::PROCEDURES,
    ];

    private const TEXTS = ['reason', 'conclusion'];

    private const MAX_TEXT = 5000;

    /**
     * Réponses par partie, complètes et nettoyées : une valeur inconnue devient vide.
     *
     * @param array<array-key, mixed> $stored
     * @return array<array-key, array{applies: string, basis: string, procedure: string, reason: string,
     *     conclusion: string}>
     */
    public static function parts(array $stored): array
    {
        $parts = [];
        foreach (array_keys(RedCatalog::PARTS) as $part) {
            $row = is_array($stored[$part] ?? null) ? $stored[$part] : [];
            $clean = [];
            foreach (self::CHOICES as $field => $allowed) {
                $clean[$field] = in_array($row[$field] ?? '', $allowed, true) ? $row[$field] : '';
            }
            foreach (self::TEXTS as $field) {
                $clean[$field] = self::text($row[$field] ?? '');
            }
            $parts[$part] = $clean;
        }

        return $parts;
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, self::MAX_TEXT) : '';
    }

    /**
     * Parties qui s'appliquent d'après la personne.
     *
     * @param array<array-key, array<string, string>> $parts
     * @return list<string>
     */
    public static function applicable(array $parts): array
    {
        $list = [];
        foreach ($parts as $part => $row) {
            if ($row['applies'] === self::YES) {
                $list[] = (string) $part;
            }
        }

        return $list;
    }

    /** @return list<string> statuts possibles d'une exigence ou d'une restriction */
    public static function statuses(string $code): array
    {
        return isset(RedCatalog::RESTRICTIONS[$code])
            ? [CraRules::STATUS_NOT_ASSESSED, self::CONCERNED, self::NOT_CONCERNED]
            : CraRules::STATUSES;
    }

    /** Contrôle d'une réponse : null si elle est acceptable, sinon le code de l'erreur. */
    public static function check(string $code, mixed $status, string $justification): ?string
    {
        if (!is_string($status) || !in_array($status, self::statuses($code), true)) {
            return CraRules::ERROR_STATUS;
        }
        if ($justification !== '') {
            return null;
        }

        return match ($status) {
            CraRules::STATUS_NOT_APPLICABLE => CraRules::ERROR_JUSTIFICATION,
            self::NOT_CONCERNED             => self::ERROR_REASON,
            default                         => null,
        };
    }

    /**
     * Synthèse des exigences des parties applicables : conforme = 1, partiel = 0,5, une exigence non
     * évaluée compte 0 et une exigence non applicable sort du calcul (même mesure que pour le CRA).
     *
     * @param list<string> $parts
     * @param array<string, array<string, mixed>> $rows réponses par code
     * @return array{total: int, assessed: int, rate: float|null, counts: array<string, int>}
     */
    public static function summary(array $parts, array $rows): array
    {
        $counts = array_fill_keys(CraRules::STATUSES, 0);
        $codes = RedCatalog::codes($parts);
        foreach ($codes as $code) {
            $counts[CraRules::sanitizeStatus($rows[$code]['status'] ?? '')]++;
        }
        $base = count($codes) - $counts[CraRules::STATUS_NOT_APPLICABLE];
        $points = $counts[CraRules::STATUS_COMPLIANT] + $counts[CraRules::STATUS_PARTIAL] / 2;

        return [
            'total'    => count($codes),
            'assessed' => count($codes) - $counts[CraRules::STATUS_NOT_ASSESSED],
            'rate'     => $base > 0 ? round($points * 100 / $base, 1) : null,
            'counts'   => $counts,
        ];
    }

    /**
     * Ce qui manque pour figer l'évaluation, par partie : `applies`, `reason` (partie écartée sans
     * motif), `basis`, `procedure`, `conclusion`, et `answers` quand la norme est dite appliquée en
     * entier alors que des exigences ou restrictions de la partie sont sans réponse.
     *
     * @param array<array-key, array<string, string>> $parts
     * @param array<string, array<string, mixed>> $rows
     * @return list<array{part: string, what: string}>
     */
    public static function missing(array $parts, array $rows): array
    {
        $missing = [];
        foreach ($parts as $part => $row) {
            $part = (string) $part;
            $needed = match ($row['applies']) {
                self::YES => ['basis', 'procedure', 'conclusion'],
                self::NO  => ['reason'],
                default   => ['applies'],
            };
            foreach ($needed as $field) {
                if ($row[$field] === '') {
                    $missing[] = ['part' => $part, 'what' => $field];
                }
            }
            $codes = array_merge(RedCatalog::codes([$part]), RedCatalog::restrictions([$part]));
            $open = array_filter($codes, static fn (string $code): bool => ($rows[$code]['status'] ?? '') === '');
            if ($row['applies'] === self::YES && $row['basis'] === self::BASIS_FULL && $open !== []) {
                $missing[] = ['part' => $part, 'what' => 'answers'];
            }
        }

        return $missing;
    }

    /**
     * Contenu figé à l'approbation, toujours écrit dans le même ordre : produit, réponses par partie,
     * exigences et restrictions des parties applicables, avec le nom et l'empreinte du document cité.
     *
     * @param array<string, mixed> $product
     * @param array<array-key, array<string, string>> $parts
     * @param array<string, array<string, mixed>> $rows
     * @param array<int, array{name: string, sha1: string}> $documents
     */
    public static function snapshot(array $product, array $parts, array $rows, array $documents): string
    {
        $applicable = self::applicable($parts);
        $answers = [];
        foreach (array_merge(RedCatalog::codes($applicable), RedCatalog::restrictions($applicable)) as $code) {
            $document = $documents[(int) ($rows[$code]['documents_id'] ?? 0)] ?? ['name' => '', 'sha1' => ''];
            $answers[$code] = [
                'status'        => (string) ($rows[$code]['status'] ?? ''),
                'justification' => (string) ($rows[$code]['justification'] ?? ''),
                'document_name' => $document['name'],
                'document_sha1' => $document['sha1'],
            ];
        }

        return (string) json_encode([
            'product' => [
                'name'    => (string) ($product['name'] ?? ''),
                'version' => (string) ($product['product_version'] ?? ''),
            ],
            'parts'   => $parts,
            'answers' => $answers,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function fingerprint(string $snapshot): string
    {
        return hash('sha256', $snapshot);
    }

    /**
     * Période d'application au jour donné, calculée avec les dates de RedCatalog : `before`, `active`
     * ou `ended`, et le nombre de jours avant la prochaine date (0 une fois l'abrogation effective).
     *
     * @return array{state: string, days: int}
     */
    public static function period(string $today): array
    {
        [$state, $next] = match (true) {
            $today < RedCatalog::APPLIES_FROM  => ['before', RedCatalog::APPLIES_FROM],
            $today < RedCatalog::REPEALED_FROM => ['active', RedCatalog::REPEALED_FROM],
            default                            => ['ended', $today],
        };
        $days = (int) round((strtotime($next . ' UTC') - strtotime($today . ' UTC')) / 86400);

        return ['state' => $state, 'days' => $days];
    }
}
