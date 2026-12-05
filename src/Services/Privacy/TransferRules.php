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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #615 : règles des sous-traitants ultérieurs et des évaluations de transfert hors de l'Espace
 * économique européen (EEE), sans dépendance à GLPI (testées unitairement). Les libellés sont
 * traduits par les appelants (\GlpiPlugin\Grcmanager\SubProcessor et TransferAssessment).
 *
 * Sources officielles (aucun texte recopié, seulement les numéros d'articles) :
 * - RGPD, règlement (UE) 2016/679, article 28.2 et 28.4 (sous-traitants ultérieurs) et chapitre V,
 *   articles 44 à 49 (transferts) : https://eur-lex.europa.eu/eli/reg/2016/679/oj
 * - Clauses contractuelles types de 2021, décision d'exécution (UE) 2021/914 de la Commission
 *   (modules 1 à 4) : https://eur-lex.europa.eu/eli/dec_impl/2021/914/oj
 * - Décisions d'adéquation de la Commission européenne :
 *   https://commission.europa.eu/law/law-topic/data-protection/international-dimension-data-protection/adequacy-decisions_en
 * - Recommandations 01/2020 de l'EDPB sur les mesures complémentaires (évaluation de l'impact du
 *   transfert) : https://www.edpb.europa.eu/our-work-tools/our-documents/recommendations/recommendations-012020-measures-supplement-transfer_en
 *
 * MISE À JOUR DE LA LISTE DES PAYS ADÉQUATS : modifier ADEQUACY et ADEQUACY_AS_OF ci-dessous
 * d'après la page de la Commission, puis lancer tests/Unit/Services/Privacy/TransferRulesTest.php.
 * La date est affichée à l'utilisateur à côté de chaque conclusion qui en dépend, et un pays absent
 * de la liste peut toujours être évalué (l'outil « décision d'adéquation » est alors signalé, pas
 * refusé) : une liste en retard n'empêche jamais de travailler.
 */
final class TransferRules
{
    /** Date de la dernière vérification de ADEQUACY sur la page de la Commission. */
    public const ADEQUACY_AS_OF = '2026-12-05';

    public const ADEQUACY_SOURCE = 'https://commission.europa.eu/law/law-topic/data-protection/'
        . 'international-dimension-data-protection/adequacy-decisions_en';

    public const SCC_SOURCE = 'https://eur-lex.europa.eu/eli/dec_impl/2021/914/oj';

    public const EDPB_SOURCE = 'https://www.edpb.europa.eu/our-work-tools/our-documents/recommendations/'
        . 'recommendations-012020-measures-supplement-transfer_en';

    /**
     * Pays et territoires couverts par une décision d'adéquation (code ISO 3166-1 alpha-2) =>
     * portée limitée (clé de libellé) ou '' si la décision couvre tout transfert relevant du RGPD.
     * L'Organisation européenne des brevets, organisation internationale, n'a pas de code pays.
     *
     * @var array<string, string>
     */
    public const ADEQUACY = [
        'AD' => '',
        'AR' => '',
        'BR' => '',
        'CA' => 'commercial',
        'FO' => '',
        'GG' => '',
        'IL' => '',
        'IM' => '',
        'JP' => '',
        'JE' => '',
        'NZ' => '',
        'KR' => '',
        'CH' => '',
        'GB' => '',
        'US' => 'dpf',
        'UY' => '',
    ];

    /** États membres de l'Union européenne et autres pays de l'EEE (Islande, Liechtenstein, Norvège). */
    public const EEA = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV',
        'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO',
    ];

    /** Codes ISO 3166-1 alpha-2 (norme stable, noms affichés par l'extension intl de PHP). */
    public const COUNTRIES = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ',
        'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS',
        'BT', 'BV', 'BW', 'BY', 'BZ', 'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN',
        'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE',
        'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK', 'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF',
        'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY', 'HK', 'HM',
        'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT', 'JE', 'JM',
        'JO', 'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC',
        'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK',
        'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA',
        'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG',
        'PH', 'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW',
        'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS',
        'ST', 'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO',
        'TR', 'TT', 'TV', 'TW', 'TZ', 'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI',
        'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
    ];

    /** Situation d'un pays de destination. */
    public const ZONE_EEA = 'eea';
    public const ZONE_ADEQUATE = 'adequate';
    public const ZONE_THIRD = 'third';
    public const ZONE_UNKNOWN = 'unknown';

    /**
     * Outils de transfert : décision d'adéquation (art. 45), garanties appropriées (art. 46 :
     * clauses contractuelles types, règles d'entreprise contraignantes de l'art. 47, code de
     * conduite ou certification, clauses ad hoc autorisées) et dérogations (art. 49).
     */
    public const TOOLS = ['adequacy', 'scc', 'bcr', 'code_certification', 'ad_hoc', 'derogation'];

    /** Outils pour lesquels une évaluation de l'impact du transfert (TIA) est attendue. */
    public const TOOLS_NEEDING_TIA = ['scc', 'bcr', 'code_certification', 'ad_hoc'];

    /** Modules des clauses contractuelles types de 2021. */
    public const SCC_MODULES = ['c2c', 'c2p', 'p2p', 'p2c'];

    public const ACCESS_RISKS = ['low', 'medium', 'high'];

    public const CONCLUSIONS = ['pending', 'acceptable', 'acceptable_with_measures', 'not_acceptable'];
    public const DEFAULT_CONCLUSION = 'pending';

    /** Autorisation du recours à un sous-traitant ultérieur (art. 28.2) : générale ou spécifique. */
    public const AUTHORIZATIONS = ['general', 'specific'];
    public const DEFAULT_AUTHORIZATION = 'general';

    /** Décision du responsable sur un sous-traitant ultérieur notifié. */
    public const DECISIONS = ['pending', 'accepted', 'objected', 'ended'];
    public const DEFAULT_DECISION = 'pending';

    /** Revue proposée d'une évaluation, en mois. */
    public const REVIEW_MONTHS = 12;

    public const ALERT_NO_BASIS = 'no_basis';
    public const ALERT_TIA_MISSING = 'tia_missing';
    public const ALERT_REVIEW_OVERDUE = 'review_overdue';
    public const ALERT_NOT_ACCEPTABLE = 'not_acceptable';
    public const ALERT_ADEQUACY_NOT_LISTED = 'adequacy_not_listed';
    public const ALERT_SUBPROCESSOR_UNASSESSED = 'subprocessor_unassessed';
    public const ALERT_DECISION_PENDING = 'decision_pending';
    public const ALERT_ACTIVITY_UNASSESSED = 'activity_unassessed';

    public static function normalizeCountry(mixed $value): string
    {
        $code = strtoupper(trim(is_scalar($value) ? (string) $value : ''));

        return in_array($code, self::COUNTRIES, true) ? $code : '';
    }

    public static function zone(string $country): string
    {
        $country = self::normalizeCountry($country);
        if ($country === '') {
            return self::ZONE_UNKNOWN;
        }
        if (in_array($country, self::EEA, true)) {
            return self::ZONE_EEA;
        }

        return array_key_exists($country, self::ADEQUACY) ? self::ZONE_ADEQUATE : self::ZONE_THIRD;
    }

    /** Pays hors EEE (adéquat ou non) : un transfert au sens du chapitre V. */
    public static function isTransfer(string $country): bool
    {
        return in_array(self::zone($country), [self::ZONE_ADEQUATE, self::ZONE_THIRD], true);
    }

    /** Portée limitée de la décision d'adéquation ('commercial', 'dpf') ou ''. */
    public static function adequacyScope(string $country): string
    {
        return self::ADEQUACY[self::normalizeCountry($country)] ?? '';
    }

    public static function normalizeTool(mixed $value): string
    {
        return self::oneOf($value, self::TOOLS, '');
    }

    public static function normalizeSccModule(mixed $value): string
    {
        return self::oneOf($value, self::SCC_MODULES, '');
    }

    public static function normalizeAccessRisk(mixed $value): string
    {
        return self::oneOf($value, self::ACCESS_RISKS, '');
    }

    public static function normalizeConclusion(mixed $value): string
    {
        return self::oneOf($value, self::CONCLUSIONS, self::DEFAULT_CONCLUSION);
    }

    public static function normalizeAuthorization(mixed $value): string
    {
        return self::oneOf($value, self::AUTHORIZATIONS, self::DEFAULT_AUTHORIZATION);
    }

    public static function normalizeDecision(mixed $value): string
    {
        return self::oneOf($value, self::DECISIONS, self::DEFAULT_DECISION);
    }

    /** Date AAAA-MM-JJ valide, sinon ''. */
    public static function normalizeDate(mixed $value): string
    {
        $value = trim(is_scalar($value) ? (string) $value : '');
        $value = substr($value, 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    /** Prochaine revue proposée : date de l'évaluation + REVIEW_MONTHS, '' sans date. */
    public static function suggestedReview(string $assessmentDate): string
    {
        $date = self::normalizeDate($assessmentDate);
        if ($date === '') {
            return '';
        }

        return (new \DateTimeImmutable($date))->modify('+' . self::REVIEW_MONTHS . ' months')->format('Y-m-d');
    }

    /**
     * Alertes d'une évaluation de transfert (clés ALERT_*), de la plus grave à la moins grave.
     *
     * @param array<string, mixed> $fields destination_country, transfer_tool, assessment_date,
     *                                     conclusion, next_review_date
     * @return list<string>
     */
    public static function assessmentAlerts(array $fields, string $today): array
    {
        $country = self::normalizeCountry($fields['destination_country'] ?? '');
        $zone = self::zone($country);
        $tool = self::normalizeTool($fields['transfer_tool'] ?? '');
        $conclusion = self::normalizeConclusion($fields['conclusion'] ?? '');
        $alerts = [];
        if ($zone === self::ZONE_EEA) {
            return [];
        }
        if ($conclusion === 'not_acceptable') {
            $alerts[] = self::ALERT_NOT_ACCEPTABLE;
        }
        if ($tool === '' && $zone !== self::ZONE_ADEQUATE) {
            $alerts[] = self::ALERT_NO_BASIS;
        }
        if ($tool === 'adequacy' && $zone !== self::ZONE_ADEQUATE) {
            $alerts[] = self::ALERT_ADEQUACY_NOT_LISTED;
        }
        if (
            in_array($tool, self::TOOLS_NEEDING_TIA, true)
            && (self::normalizeDate($fields['assessment_date'] ?? '') === '' || $conclusion === 'pending')
        ) {
            $alerts[] = self::ALERT_TIA_MISSING;
        }
        $review = self::normalizeDate($fields['next_review_date'] ?? '');
        if ($review !== '' && $review < $today) {
            $alerts[] = self::ALERT_REVIEW_OVERDUE;
        }

        return $alerts;
    }

    /**
     * Un sous-traitant ultérieur demande-t-il une évaluation ? Oui s'il traite ou stocke hors de
     * l'EEE dans un pays sans décision d'adéquation.
     */
    public static function subProcessorNeedsAssessment(string $processingCountry, string $storageCountry): bool
    {
        return self::zone($processingCountry) === self::ZONE_THIRD || self::zone($storageCountry) === self::ZONE_THIRD;
    }

    /**
     * Alertes d'un sous-traitant ultérieur.
     *
     * @param array<string, mixed> $fields processing_country, storage_country, decision
     * @param bool $hasAssessment une évaluation conclue (hors « en cours ») le vise
     * @return list<string>
     */
    public static function subProcessorAlerts(array $fields, bool $hasAssessment): array
    {
        $decision = self::normalizeDecision($fields['decision'] ?? '');
        if ($decision === 'ended') {
            return [];
        }
        $alerts = [];
        if (
            !$hasAssessment
            && self::subProcessorNeedsAssessment(
                (string) ($fields['processing_country'] ?? ''),
                (string) ($fields['storage_country'] ?? '')
            )
        ) {
            $alerts[] = self::ALERT_SUBPROCESSOR_UNASSESSED;
        }
        if ($decision === 'pending') {
            $alerts[] = self::ALERT_DECISION_PENDING;
        }

        return $alerts;
    }

    /**
     * Un traitement déclare-t-il un transfert hors UE qui attend une évaluation ? Oui sans
     * évaluation, sauf si la garantie déclarée est une décision d'adéquation.
     */
    public static function activityNeedsAssessment(bool $transfersOutsideEu, string $safeguard, int $assessments): bool
    {
        return $transfersOutsideEu && $safeguard !== 'adequacy' && $assessments === 0;
    }

    /** Alertes bloquantes (rouge) ; les autres sont des points d'attention (orange). */
    public static function isBlocking(string $alert): bool
    {
        return in_array($alert, [
            self::ALERT_NO_BASIS, self::ALERT_NOT_ACCEPTABLE, self::ALERT_SUBPROCESSOR_UNASSESSED,
            self::ALERT_ACTIVITY_UNASSESSED,
        ], true);
    }

    /**
     * Chaîne des sous-traitants ultérieurs : rang de chacun (1 = engagé directement par le
     * fournisseur) et ordre d'affichage parent puis enfants. Un parent inconnu ou une boucle
     * ramène la ligne au rang 1.
     *
     * @param list<array<string, mixed>> $rows lignes avec id et plugin_grcmanager_subprocessors_id
     * @return list<array<string, mixed>> mêmes lignes, ordonnées, avec la clé 'tier'
     */
    public static function chain(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $children = [];
        $roots = [];
        foreach ($byId as $id => $row) {
            $parent = (int) ($row['plugin_grcmanager_subprocessors_id'] ?? 0);
            if ($parent > 0 && $parent !== $id && isset($byId[$parent]) && !self::loops($byId, $id)) {
                $children[$parent][] = $id;
            } else {
                $roots[] = $id;
            }
        }
        $out = [];
        $walk = static function (int $id, int $tier) use (&$walk, &$out, $byId, $children): void {
            $out[] = $byId[$id] + ['tier' => $tier];
            foreach ($children[$id] ?? [] as $child) {
                $walk($child, $tier + 1);
            }
        };
        foreach ($roots as $root) {
            $walk($root, 1);
        }

        return $out;
    }

    /**
     * Le parent choisi pour $id créerait-il une boucle ?
     *
     * @param array<int, array<string, mixed>> $byId
     */
    public static function loops(array $byId, int $id): bool
    {
        $seen = [$id => true];
        $current = (int) ($byId[$id]['plugin_grcmanager_subprocessors_id'] ?? 0);
        while ($current > 0 && isset($byId[$current])) {
            if (isset($seen[$current])) {
                return true;
            }
            $seen[$current] = true;
            $current = (int) ($byId[$current]['plugin_grcmanager_subprocessors_id'] ?? 0);
        }

        return false;
    }

    /**
     * @param list<string> $allowed
     */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return in_array($value, $allowed, true) ? $value : $default;
    }
}
