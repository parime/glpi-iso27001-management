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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;

/**
 * Issue #1888 : délais de signalement d'un incident grave lié à un système d'IA à haut risque
 * (règlement (UE) 2024/1689, version consolidée du 27/07/2026 qui intègre le règlement (UE)
 * 2026/1744 : https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02024R1689-20260727).
 *
 * - Fournisseur (article 73) : signalement à l'autorité de surveillance du marché immédiatement
 *   après avoir établi le lien de causalité avec le système (ou sa probabilité raisonnable), et au
 *   plus tard, depuis la prise de connaissance par le fournisseur ou, le cas échéant, le déployeur :
 *   15 jours (73.2), 10 jours en cas de décès (73.4), 2 jours pour une infraction de grande ampleur
 *   ou une perturbation grave et irréversible d'une infrastructure critique (73.3). Un signalement
 *   initial incomplet est admis, suivi d'un signalement complet (73.5) pour lequel le règlement ne
 *   fixe aucun délai chiffré.
 * - Déployeur (article 26.5) : informer immédiatement le fournisseur d'abord, puis l'importateur ou
 *   le distributeur et l'autorité. S'il ne parvient pas à joindre le fournisseur, l'article 73
 *   s'applique à lui.
 * - Importateur, distributeur : aucun délai de ces articles.
 *
 * Dates d'application : l'article 73 vise les systèmes à haut risque, dont la qualification (article 6)
 * et les obligations des déployeurs (article 26) s'appliquent au 2 décembre 2027 pour l'annexe III et au
 * 2 août 2028 pour l'annexe I (article 113, troisième alinéa, point c). La première date est celle du
 * catalogue AI Act du plugin.
 *
 * Comme pour les autres régimes, la prise de connaissance est la date de détection de l'incident, et
 * le délai compté depuis l'heure de détection, sans report au jour ouvré, est le plus prudent.
 * PHP pur, appelé par RegulatoryDeadlines et testé unitairement.
 */
final class AiActDeadlines
{
    /** Champ de l'incident qui déclenche le régime (vide : pas un incident grave au sens de l'AI Act). */
    public const FLAG = 'ai_act_case';

    public const CASE_GENERAL = 'general';
    public const CASE_DEATH = 'death';
    public const CASE_INFRASTRUCTURE = 'infrastructure';
    public const CASE_WIDESPREAD = 'widespread';

    /** Délai maximal du signalement selon le cas (article 73, paragraphes 2 à 4). */
    private const DELAYS = [
        self::CASE_GENERAL        => '+15 days',
        self::CASE_DEATH          => '+10 days',
        self::CASE_INFRASTRUCTURE => '+2 days',
        self::CASE_WIDESPREAD     => '+2 days',
    ];
    public const CASES = [
        self::CASE_GENERAL, self::CASE_DEATH, self::CASE_INFRASTRUCTURE, self::CASE_WIDESPREAD,
    ];

    /** Fondement du haut risque : annexe III (article 6.2) ou produit de l'annexe I (article 6.1). */
    public const ANNEX_III = 'annex3';
    public const ANNEX_I = 'annex1';
    public const ANNEXES = [self::ANNEX_III, self::ANNEX_I];

    /** Article 113, troisième alinéa, point c) ii) : systèmes de l'annexe I. */
    private const ANNEX_I_APPLIES = '2028-08-02';

    public const REPORT = 'ai_act_report';
    public const COMPLETE_REPORT = 'ai_act_complete_report';
    public const INFORM_PROVIDER = 'ai_act_inform_provider';
    public const INFORM_AUTHORITY = 'ai_act_inform_authority';

    /** Champ du système d'IA concerné (registre AiSystem). */
    public const SYSTEM_FIELD = 'plugin_grcmanager_aisystems_id';

    /** Champs de l'incident lus par le calcul, en plus des dates « notifié le ». */
    public const FIELDS = [self::FLAG, 'ai_act_role', 'ai_act_annex', 'ai_act_provider_unreachable'];

    /** Le plus tôt possible : le règlement écrit « immédiatement », sans délai chiffré. */
    public const REASON_IMMEDIATE = 'immediate';
    /** Signalement complet : aucun délai chiffré dans le règlement. */
    public const REASON_NO_FIXED_DEADLINE = 'no_fixed_deadline';
    /** Rôle de l'organisation pas encore indiqué : l'obligation n'est pas connue. */
    public const REASON_ROLE_MISSING = 'role_missing';
    /** Incident détecté avant l'application des règles des systèmes à haut risque. */
    public const REASON_BEFORE_HIGH_RISK_RULES = 'before_high_risk_rules';

    /** @param array<string, mixed> $fields */
    public static function applies(array $fields): bool
    {
        return self::sanitizeCase($fields[self::FLAG] ?? '') !== '';
    }

    public static function sanitizeCase(mixed $value): string
    {
        return is_string($value) && in_array($value, self::CASES, true) ? $value : '';
    }

    /** Vide tant que le rôle n'est pas indiqué. */
    public static function sanitizeRole(mixed $value): string
    {
        return is_string($value) && in_array($value, AiSystemRules::ROLES, true) ? $value : '';
    }

    /** Par défaut l'annexe III, dont la date d'application est la plus proche. */
    public static function sanitizeAnnex(mixed $value): string
    {
        return $value === self::ANNEX_I ? self::ANNEX_I : self::ANNEX_III;
    }

    /**
     * Étapes attendues de l'organisation selon son rôle.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function steps(array $fields): array
    {
        if (!self::applies($fields)) {
            return [];
        }

        return match (self::sanitizeRole($fields['ai_act_role'] ?? '')) {
            AiSystemRules::ROLE_PROVIDER => [self::REPORT, self::COMPLETE_REPORT],
            AiSystemRules::ROLE_DEPLOYER => empty($fields['ai_act_provider_unreachable'])
                ? [self::INFORM_PROVIDER, self::INFORM_AUTHORITY]
                : [self::REPORT, self::COMPLETE_REPORT],
            ''                           => [self::REPORT],
            default                      => [],
        };
    }

    /**
     * Date d'application des règles des systèmes à haut risque.
     *
     * @param array<string, mixed> $fields
     */
    public static function applicableFrom(array $fields): string
    {
        $date = self::sanitizeAnnex($fields['ai_act_annex'] ?? '') === self::ANNEX_I
            ? self::ANNEX_I_APPLIES
            : AiActCatalogDefaults::ARTICLES['73']['applies'];

        return $date . ' 00:00:00';
    }

    /**
     * Point de départ, échéance et motif d'une étape.
     *
     * @param array<string, mixed> $fields
     * @return array{0: ?int, 1: ?int, 2: ?string}
     */
    public static function window(string $key, array $fields, int $detected): array
    {
        if ($key === self::INFORM_PROVIDER || $key === self::INFORM_AUTHORITY) {
            return [$detected, $detected, self::REASON_IMMEDIATE];
        }
        if (self::sanitizeRole($fields['ai_act_role'] ?? '') === '') {
            return [null, null, self::REASON_ROLE_MISSING];
        }
        if ($key === self::COMPLETE_REPORT) {
            return [null, null, self::REASON_NO_FIXED_DEADLINE];
        }
        $delay = self::DELAYS[self::sanitizeCase($fields[self::FLAG] ?? '')] ?? self::DELAYS[self::CASE_GENERAL];

        return [$detected, (int) strtotime($delay, $detected), null];
    }
}
