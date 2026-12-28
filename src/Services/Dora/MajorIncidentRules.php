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

namespace GlpiPlugin\Grcmanager\Services\Dora;

/**
 * Issue #1894 : classement proposé d'un incident lié aux TIC selon le règlement délégué (UE) 2024/1772.
 *
 * Texte vérifié : https://eur-lex.europa.eu/eli/reg_del/2024/1772/oj (JO L du 25.6.2024), versions
 * française et anglaise ; ni modification ni rectificatif au 28/12/2026. Chaque règle cite son article.
 *
 * - Article 8.1 : majeur si des services critiques sont touchés (article 6) ET si le seuil de l'article
 *   9.5 b) est atteint, ou au moins deux des autres seuils de l'article 9, paragraphes 1 à 6.
 * - Article 8.2 : incidents récurrents, jugés ensemble (deux en six mois, même cause apparente).
 * - Article 10 : cybermenace importante.
 *
 * Logique à trois états : une réponse absente reste « inconnue » et n'est jamais comptée comme « non ».
 * La conclusion n'est « majeur » ou « non majeur » que si aucune réponse manquante ne peut la changer.
 * PHP pur, sans GLPI.
 */
final class MajorIncidentRules
{
    public const YES = 'yes';
    public const NO = 'no';
    public const UNKNOWN = 'unknown';
    public const STATES = [self::YES, self::NO, self::UNKNOWN];

    public const MAJOR = 'major';
    public const NOT_MAJOR = 'not_major';

    public const SIGNIFICANT = 'significant';
    public const NOT_SIGNIFICANT = 'not_significant';

    /** Seuils du texte ; tous se dépassent strictement (« dépasse », « higher than », « longer than »). */
    public const THRESHOLDS = [
        'clients_percent'            => 10,      // article 9.1 a)
        'clients_number'             => 100000,  // article 9.1 b)
        'counterparts_percent'       => 30,      // article 9.1 c)
        'transactions_percent'       => 10,      // article 9.1 d)
        'transactions_value_percent' => 10,      // article 9.1 e)
        'duration_hours'             => 24,      // article 9.3 a)
        'downtime_hours'             => 2,       // article 9.3 b)
        'cost_eur'                   => 100000,  // article 9.6
    ];

    /** Article 9.4 : une incidence dans deux États membres ou plus. */
    public const MEMBER_STATES = 2;

    /** Article 8.2 a) : au moins deux fois en six mois. */
    public const RECURRENCES = 2;

    public const SCOPE_SINGLE = 'single';
    public const SCOPE_RECURRING = 'recurring';

    /** Critères comptés par l'article 8.1 b). Les pertes de données ne comptent que pour l'article 9.5 a). */
    public const CRITERIA = ['clients', 'reputation', 'duration', 'geography', 'data', 'economic'];

    /** Motifs de la conclusion. */
    public const REASON_ACCESS = 'access';
    public const REASON_TWO_THRESHOLDS = 'two_thresholds';
    public const REASON_NO_CRITICAL_SERVICE = 'no_critical_service';
    public const REASON_NOT_ENOUGH = 'not_enough_thresholds';
    public const REASON_MISSING = 'missing';
    public const REASON_ASSESS_ALONE = 'assess_alone';
    public const REASON_RECURRENCE_MISSING = 'recurrence_missing';

    /**
     * @param array<string, mixed> $a réponses normalisées (ClassificationAnswers::normalize())
     * @param array<string, int> $thresholds seuils internes plus stricts ; ceux du texte par défaut
     * @return array{verdict: string, reason: string, critical: string, reached: list<string>,
     *     criteria: array<string, array{state: string, conditions: array<string, array{state: string,
     *     article: string, value: ?string, threshold: ?int}>}>}
     */
    public static function evaluate(array $a, array $thresholds = []): array
    {
        $limits = self::limits($thresholds);
        $criteria = ['critical' => self::critical($a)] + [
            'clients'    => self::clients($a, $limits),
            'reputation' => self::group([
                'rep_media'      => self::answer($a, 'rep_media', '2.1 a)'),
                'rep_complaints' => self::answer($a, 'rep_complaints', '2.1 b)'),
                'rep_regulatory' => self::answer($a, 'rep_regulatory', '2.1 c)'),
                'rep_loss'       => self::answer($a, 'rep_loss', '2.1 d)'),
            ]),
            'duration'   => self::duration($a, $limits),
            'geography'  => self::geography($a),
            'data'       => self::data($a),
            'economic'   => self::group(['cost_total' => self::condition(
                self::over(self::number($a, 'cost_total'), $limits['cost_eur']),
                '9.6',
                self::number($a, 'cost_total'),
                $limits['cost_eur']
            )]),
        ];

        // Article 8.1 b) : seuils atteints et encore possibles parmi les « autres » seuils.
        $states = [];
        foreach (self::CRITERIA as $key) {
            $states[$key] = $key === 'data' ? $criteria['data']['conditions']['data_harm']['state']
                : $criteria[$key]['state'];
        }
        $yes = array_keys($states, self::YES, true);
        $open = array_keys($states, self::UNKNOWN, true);
        $access = $criteria['data']['conditions']['data_access']['state'];
        $critical = $criteria['critical']['state'];
        $threshold = self::any([
            $access,
            count($yes) >= 2 ? self::YES : (count($yes) + count($open) >= 2 ? self::UNKNOWN : self::NO),
        ]);

        $state = self::all([$critical, $threshold]);
        [$verdict, $reason] = match (true) {
            $state === self::YES && $access === self::YES => [self::MAJOR, self::REASON_ACCESS],
            $state === self::YES                          => [self::MAJOR, self::REASON_TWO_THRESHOLDS],
            $critical === self::NO                        => [self::NOT_MAJOR, self::REASON_NO_CRITICAL_SERVICE],
            $state === self::NO                           => [self::NOT_MAJOR, self::REASON_NOT_ENOUGH],
            default                                       => [self::UNKNOWN, self::REASON_MISSING],
        };
        if (($a['scope'] ?? self::SCOPE_SINGLE) === self::SCOPE_RECURRING) {
            $criteria['recurrence'] = self::recurrence($a);
            // Réponses données pour l'ensemble : sans les conditions de l'article 8.2, elles ne disent
            // rien de chaque incident pris seul.
            if ($verdict === self::MAJOR && $criteria['recurrence']['state'] !== self::YES) {
                $reason = $criteria['recurrence']['state'] === self::NO
                    ? self::REASON_ASSESS_ALONE : self::REASON_RECURRENCE_MISSING;
                $verdict = self::UNKNOWN;
            }
        }
        if ($access === self::YES) {
            $yes[] = 'data_access';
        }

        return [
            'verdict'  => $verdict,
            'reason'   => $reason,
            'critical' => $critical,
            'reached'  => $yes,
            'criteria' => $criteria,
        ];
    }

    /**
     * Article 10 : cybermenace importante quand les trois conditions sont remplies ; c) l'est dès qu'un
     * de ses trois points l'est.
     *
     * @param array<string, mixed> $a
     * @return array{verdict: string, criteria: array<string, array{state: string, conditions: array<string,
     *     array{state: string, article: string, value: ?string, threshold: ?int}>}>}
     */
    public static function evaluateThreat(array $a): array
    {
        $criteria = [
            'threat_functions'   => self::group([
                'threat_functions' => self::answer($a, 'threat_functions', '10 a)'),
            ]),
            'threat_probability' => self::group([
                'threat_probability' => self::answer($a, 'threat_probability', '10 b)'),
            ]),
            'threat_thresholds'  => self::group([
                'threat_critical'  => self::answer($a, 'threat_critical', '10 c) i)'),
                'threat_clients'   => self::answer($a, 'threat_clients', '10 c) ii)'),
                'threat_geography' => self::answer($a, 'threat_geography', '10 c) iii)'),
            ]),
        ];
        $verdict = match (self::all(array_column($criteria, 'state'))) {
            self::YES => self::SIGNIFICANT,
            self::NO  => self::NOT_SIGNIFICANT,
            default   => self::UNKNOWN,
        };

        return ['verdict' => $verdict, 'criteria' => $criteria];
    }

    /**
     * Seuils appliqués : un seuil interne ne peut qu'être plus strict (plus bas) que le texte.
     *
     * @param array<string, mixed> $thresholds
     * @return array<string, int>
     */
    public static function limits(array $thresholds): array
    {
        $limits = self::THRESHOLDS;
        foreach ($limits as $key => $legal) {
            $value = $thresholds[$key] ?? null;
            if (is_int($value) && $value >= 0 && $value < $legal) {
                $limits[$key] = $value;
            }
        }

        return $limits;
    }

    /**
     * Part touchée, en pourcentage ; null si elle n'est pas connue.
     *
     * @param array<string, mixed> $a
     */
    public static function share(array $a, string $affected, string $total, string $percent): ?float
    {
        $part = self::number($a, $affected);
        $whole = self::number($a, $total);
        if ($part !== null && $whole !== null && $whole > 0) {
            return $part * 100 / $whole;
        }
        if ($part === 0.0) {
            return 0.0;
        }

        return self::number($a, $percent);
    }

    /**
     * Article 6 : une seule des trois situations suffit.
     *
     * @param array<string, mixed> $a
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function critical(array $a): array
    {
        return self::group([
            'critical_functions' => self::answer($a, 'critical_functions', '6 a)'),
            'critical_services'  => self::answer($a, 'critical_services', '6 b)'),
            'critical_access'    => self::answer($a, 'critical_access', '6 c)'),
        ]);
    }

    /**
     * Article 9.1.
     *
     * @param array<string, mixed> $a
     * @param array<string, int> $limits
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function clients(array $a, array $limits): array
    {
        $shares = [
            'clients_percent'            => ['clients_affected', 'clients_total', '9.1 a)'],
            'counterparts_percent'       => ['counterparts_affected', 'counterparts_total', '9.1 c)'],
            'transactions_percent'       => ['transactions_affected', 'transactions_daily', '9.1 d)'],
            'transactions_value_percent' => ['transactions_value', 'transactions_daily_value', '9.1 e)'],
        ];
        $conditions = [];
        foreach ($shares as $key => [$affected, $total, $article]) {
            $conditions[$key] = self::condition(
                self::overShare($a, $affected, $total, $key, $limits[$key]),
                $article,
                self::share($a, $affected, $total, $key),
                $limits[$key]
            );
        }
        $clients = self::number($a, 'clients_affected');
        $conditions['clients_number'] = self::condition(
            self::over($clients, $limits['clients_number']),
            '9.1 b)',
            $clients,
            $limits['clients_number']
        );
        $conditions['relevant_clients'] = self::answer($a, 'relevant_clients', '9.1 f)');

        return self::group($conditions);
    }

    /**
     * Comparaison sans division : 10 % exactement ne dépasse pas 10 %, quels que soient les arrondis.
     *
     * @param array<string, mixed> $a
     */
    private static function overShare(array $a, string $affected, string $total, string $percent, int $limit): string
    {
        $part = self::number($a, $affected);
        $whole = self::number($a, $total);
        if ($part !== null && $whole !== null && $whole > 0) {
            // En centièmes : les montants ont deux décimales au plus.
            return round($part * 100) * 100 > round($whole * 100) * $limit ? self::YES : self::NO;
        }

        return self::over(self::share($a, $affected, $total, $percent), $limit);
    }

    /**
     * Article 9.3 : l'interruption (b) ne compte que pour les services TIC qui soutiennent des fonctions
     * critiques ou importantes (réponse de l'article 6 a).
     *
     * @param array<string, mixed> $a
     * @param array<string, int> $limits
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function duration(array $a, array $limits): array
    {
        $states = [];
        foreach (['duration' => 'duration_hours', 'downtime' => 'downtime_hours'] as $key => $limit) {
            $minutes = self::number($a, $key . '_minutes');
            $over = self::over($minutes, $limits[$limit] * 60);
            // Toujours en cours et sous le seuil : la durée peut encore le dépasser.
            $states[$key] = $over === self::NO && !empty($a[$key . '_ongoing']) ? self::UNKNOWN : $over;
        }

        return self::group([
            'duration' => self::condition(
                $states['duration'],
                '9.3 a)',
                self::number($a, 'duration_minutes'),
                $limits['duration_hours']
            ),
            'downtime' => self::condition(
                self::all([$states['downtime'], self::tri($a, 'critical_functions')]),
                '9.3 b)',
                self::number($a, 'downtime_minutes'),
                $limits['downtime_hours']
            ),
        ]);
    }

    /**
     * Article 9.4 : sous le seuil, « non » seulement si la personne déclare la liste complète.
     *
     * @param array<string, mixed> $a
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function geography(array $a): array
    {
        $count = count((array) ($a['member_states'] ?? []));
        $state = match (true) {
            $count >= self::MEMBER_STATES  => self::YES,
            !empty($a['states_complete'])  => self::NO,
            default                        => self::UNKNOWN,
        };

        return self::group([
            'member_states' => self::condition(
                $state,
                '9.4',
                $state === self::UNKNOWN && $count === 0 ? null : (float) $count,
                self::MEMBER_STATES
            ),
        ]);
    }

    /**
     * Article 9.5 : a) atteinte aux données (article 5) qui nuit aux objectifs ou aux obligations de
     * l'entité ; b) accès malveillant réussi pouvant entraîner des pertes de données. Le texte réserve b)
     * aux accès « non couverts par a) » : quand les deux réponses sont « oui », b) est retenu, car le
     * considérant 10 veut qu'un tel accès soit toujours déclaré.
     *
     * @param array<string, mixed> $a
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function data(array $a): array
    {
        $touched = self::any(array_map(
            static fn (string $key): string => self::tri($a, $key),
            ['data_availability', 'data_authenticity', 'data_integrity', 'data_confidentiality']
        ));

        return self::group([
            'data_harm'   => self::condition(self::all([$touched, self::tri($a, 'data_harm')]), '9.5 a)'),
            'data_access' => self::answer($a, 'data_access', '9.5 b)'),
        ]);
    }

    /**
     * Article 8.2 : toutes les conditions, et l'entité n'en est pas dispensée (dernier alinéa).
     *
     * @param array<string, mixed> $a
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function recurrence(array $a): array
    {
        $count = self::number($a, 'recurring_count');
        $exempt = self::tri($a, 'recurring_exempt');
        $conditions = [
            'recurring_count'  => self::condition(
                $count === null ? self::UNKNOWN : ($count >= self::RECURRENCES ? self::YES : self::NO),
                '8.2 a)',
                $count,
                self::RECURRENCES
            ),
            'recurring_cause'  => self::answer($a, 'recurring_cause', '8.2 b)'),
            // Condition affichée à l'endroit : « la règle s'applique à l'entité ».
            'recurring_exempt' => self::condition(
                [self::YES => self::NO, self::NO => self::YES][$exempt] ?? self::UNKNOWN,
                '8.2'
            ),
        ];

        return ['state' => self::all(array_column($conditions, 'state')), 'conditions' => $conditions];
    }

    /**
     * @param array<string, array{state: string, article: string, value: ?string, threshold: ?int}> $conditions
     * @return array{state: string, conditions: array<string, array{state: string, article: string,
     *     value: ?string, threshold: ?int}>}
     */
    private static function group(array $conditions): array
    {
        return ['state' => self::any(array_column($conditions, 'state')), 'conditions' => $conditions];
    }

    /**
     * @param array<string, mixed> $a
     * @return array{state: string, article: string, value: ?string, threshold: ?int}
     */
    private static function answer(array $a, string $key, string $article): array
    {
        return self::condition(self::tri($a, $key), $article);
    }

    /**
     * @return array{state: string, article: string, value: ?string, threshold: ?int}
     */
    private static function condition(
        string $state,
        string $article,
        ?float $value = null,
        ?int $threshold = null
    ): array {
        return [
            'state'     => $state,
            'article'   => $article,
            'value'     => $value === null ? null : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'),
            'threshold' => $threshold,
        ];
    }

    private static function over(?float $value, int $limit): string
    {
        return $value === null ? self::UNKNOWN : ($value > $limit ? self::YES : self::NO);
    }

    /** @param array<string, mixed> $a */
    private static function number(array $a, string $key): ?float
    {
        return is_numeric($a[$key] ?? null) ? (float) $a[$key] : null;
    }

    /** @param array<string, mixed> $a */
    private static function tri(array $a, string $key): string
    {
        $value = $a[$key] ?? null;

        return $value === self::YES || $value === self::NO ? $value : self::UNKNOWN;
    }

    /**
     * « Ou » à trois états.
     *
     * @param array<array-key, string> $states
     */
    private static function any(array $states): string
    {
        if (in_array(self::YES, $states, true)) {
            return self::YES;
        }

        return in_array(self::UNKNOWN, $states, true) ? self::UNKNOWN : self::NO;
    }

    /**
     * « Et » à trois états.
     *
     * @param array<array-key, string> $states
     */
    private static function all(array $states): string
    {
        if (in_array(self::NO, $states, true)) {
            return self::NO;
        }

        return in_array(self::UNKNOWN, $states, true) ? self::UNKNOWN : self::YES;
    }
}
