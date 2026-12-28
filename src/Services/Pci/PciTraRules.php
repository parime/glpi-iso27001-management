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

namespace GlpiPlugin\Grcmanager\Services\Pci;

use DateTimeImmutable;

/**
 * Issue #1903 : règles des analyses de risque ciblées de PCI DSS (PciTra). Logique pure, sans GLPI.
 *
 * - Trois sortes de fiche : fréquence ou méthode à justifier (12.3.1), approche personnalisée
 *   (12.3.2), analyse sans objet pour une exigence de la liste (avec sa justification).
 * - Éléments attendus (missing()), revue au moins tous les douze mois (reviewDate()), approbation
 *   obligatoire pour l'approche personnalisée, facultative sinon (needsApproval()).
 * - L'approbation porte sur un contenu (contentHash()) : si la fiche change ensuite, elle est signalée
 *   « modifiée depuis l'approbation », sans que rien soit effacé.
 * - Couverture : chaque exigence de la liste prend l'état le moins bon de ses fiches.
 */
final class PciTraRules
{
    public const TYPE_FREQUENCY = 'frequency';
    public const TYPE_CUSTOMIZED = 'customized';
    public const TYPE_NOT_NEEDED = 'not_needed';

    public const TYPES = [self::TYPE_FREQUENCY, self::TYPE_CUSTOMIZED, self::TYPE_NOT_NEEDED];

    /** États, du moins bon au meilleur. */
    public const STATE_MISSING = 'missing';
    public const STATE_INCOMPLETE = 'incomplete';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_MODIFIED = 'modified';
    public const STATE_TO_APPROVE = 'to_approve';
    public const STATE_CURRENT = 'current';

    public const STATES = [
        self::STATE_MISSING, self::STATE_INCOMPLETE, self::STATE_OVERDUE, self::STATE_MODIFIED,
        self::STATE_TO_APPROVE, self::STATE_CURRENT,
    ];

    /** Une analyse est revue au moins une fois tous les douze mois. */
    public const REVIEW_MONTHS = 12;

    /** Contenu approuvé : tout ce qui fait l'analyse, sans les dates ni les personnes. */
    private const CONTENT_FIELDS = [
        'tra_type', 'requirement', 'assets', 'threats', 'likelihood_factors', 'impact_factors', 'decision',
        'justification', 'customized_control',
    ];

    public static function sanitizeType(mixed $value): string
    {
        return is_string($value) && in_array($value, self::TYPES, true) ? $value : self::TYPE_FREQUENCY;
    }

    public static function isCustomized(mixed $type): bool
    {
        return $type === self::TYPE_CUSTOMIZED;
    }

    /**
     * Numéro d'exigence recevable pour cette sorte de fiche : une exigence de la liste, ou pour
     * l'approche personnalisée tout numéro des exigences 1 à 12 (x.y.z et au-delà ; celles de l'annexe A
     * n'y ont pas droit).
     */
    public static function isRequirement(string $type, string $code): bool
    {
        if (!self::isCustomized($type)) {
            return in_array($code, PciTraCatalogDefaults::codes(), true);
        }

        return preg_match('/^(?:[1-9]|1[0-2])(?:\.[1-9]\d?){2,5}\z/', $code) === 1;
    }

    /** Date AAAA-MM-JJ valide, sinon null. */
    public static function sanitizeDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        return $date !== false && $date->format('Y-m-d') === trim($value) ? trim($value) : null;
    }

    /** Dernier jour possible pour la revue d'une analyse faite à cette date. */
    public static function reviewLimit(string $analysisDate): string
    {
        return (new DateTimeImmutable($analysisDate))
            ->modify('+' . self::REVIEW_MONTHS . ' months')->format('Y-m-d');
    }

    /**
     * Date de revue à enregistrer : celle demandée, ou la limite des douze mois si rien n'est demandé ou
     * si l'analyse vient d'être refaite sans que la date de revue ait été changée. Null : date refusée
     * (avant l'analyse, ou à plus de douze mois).
     */
    public static function reviewDate(
        string $analysisDate,
        ?string $requested,
        ?string $storedAnalysis = null,
        ?string $storedReview = null
    ): ?string {
        $limit = self::reviewLimit($analysisDate);
        $redone = $storedAnalysis !== null && $storedAnalysis !== $analysisDate;
        if ($requested === null || ($redone && $requested === $storedReview)) {
            return $limit;
        }

        return $requested < $analysisDate || $requested > $limit ? null : $requested;
    }

    /**
     * Éléments attendus et absents.
     *
     * @param array<string, mixed> $tra
     * @return list<string>
     */
    public static function missing(array $tra): array
    {
        $type = $tra['tra_type'] ?? '';
        $expected = ['justification'];
        if ($type !== self::TYPE_NOT_NEEDED) {
            $expected = ['assets', 'threats', 'factors', 'decision', 'justification'];
        }
        if (self::isCustomized($type)) {
            $expected[] = 'customized_control';
        }
        $filled = static fn (string $field): bool => trim((string) ($tra[$field] ?? '')) !== '';
        $missing = array_values(array_filter($expected, static fn (string $field): bool => $field === 'factors'
            ? !$filled('likelihood_factors') && !$filled('impact_factors')
            : !$filled($field)));
        if (self::isCustomized($type) && (int) ($tra['users_id_approver'] ?? 0) <= 0) {
            $missing[] = 'approver';
        }

        return $missing;
    }

    /**
     * Empreinte du contenu soumis à l'approbation.
     *
     * @param array<string, mixed> $tra
     */
    public static function contentHash(array $tra): string
    {
        $content = [];
        foreach (self::CONTENT_FIELDS as $field) {
            $content[] = str_replace("\r\n", "\n", (string) ($tra[$field] ?? ''));
        }

        return hash('sha256', serialize($content));
    }

    /**
     * L'approche personnalisée est toujours approuvée ; une autre analyse, si un approbateur est désigné.
     *
     * @param array<string, mixed> $tra
     */
    public static function needsApproval(array $tra): bool
    {
        return self::isCustomized($tra['tra_type'] ?? '') || (int) ($tra['users_id_approver'] ?? 0) > 0;
    }

    /** @param array<string, mixed> $tra */
    public static function isApproved(array $tra): bool
    {
        return (string) ($tra['date_approval'] ?? '') !== ''
            && hash_equals(self::contentHash($tra), (string) ($tra['approval_hash'] ?? ''));
    }

    /**
     * La fiche attend-elle la décision de son approbateur ?
     *
     * @param array<string, mixed> $tra
     */
    public static function awaitsApproval(array $tra): bool
    {
        return self::needsApproval($tra) && self::missing($tra) === [] && !self::isApproved($tra);
    }

    /** @param array<string, mixed> $tra */
    public static function state(array $tra, string $today): string
    {
        if (self::missing($tra) !== []) {
            return self::STATE_INCOMPLETE;
        }
        if (substr((string) ($tra['next_review_date'] ?? ''), 0, 10) < $today) {
            return self::STATE_OVERDUE;
        }
        if (!self::awaitsApproval($tra)) {
            return self::STATE_CURRENT;
        }

        return (string) ($tra['date_approval'] ?? '') !== '' ? self::STATE_MODIFIED : self::STATE_TO_APPROVE;
    }

    /**
     * Couverture des exigences de la liste. Une exigence qui a plusieurs fiches prend l'état le moins bon.
     *
     * @param list<array<string, mixed>> $analyses
     * @return array{states: array<string, string>, covered: int, total: int, rate: int}
     */
    public static function coverage(array $analyses, string $today): array
    {
        $ranks = array_flip(self::STATES);
        $states = array_fill_keys(PciTraCatalogDefaults::codes(), self::STATE_MISSING);
        foreach ($analyses as $tra) {
            $code = (string) ($tra['requirement'] ?? '');
            if (self::isCustomized($tra['tra_type'] ?? '') || !isset($states[$code])) {
                continue;
            }
            $state = self::state($tra, $today);
            if ($states[$code] === self::STATE_MISSING || $ranks[$state] < $ranks[$states[$code]]) {
                $states[$code] = $state;
            }
        }
        $covered = count(array_keys($states, self::STATE_CURRENT, true));

        return [
            'states'  => $states,
            'covered' => $covered,
            'total'   => count($states),
            'rate'    => (int) round($covered * 100 / count($states)),
        ];
    }
}
