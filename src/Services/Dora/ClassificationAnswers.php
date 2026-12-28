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
 * Issue #1894 : réponses de l'évaluation DORA d'un incident. Liste fermée de champs typés ; un champ
 * vide n'est pas gardé (il reste inconnu), une valeur illisible est refusée et nommée plutôt que
 * transformée en « inconnu » ou en zéro. PHP pur.
 */
final class ClassificationAnswers
{
    public const INCIDENT = 'incident';
    public const THREAT = 'threat';
    public const KINDS = [self::INCIDENT, self::THREAT];

    private const NUMBER_MAX = 1.0e15;
    private const TEXT_MAX = 5000;

    /** Champs par type d'évaluation : clé => type. */
    public const FIELDS = [
        self::INCIDENT => [
            'scope'                      => 'scope',
            'recurring_count'            => 'integer',
            'recurring_cause'            => 'state',
            'recurring_exempt'           => 'state',
            'functions'                  => 'ids',
            'critical_functions'         => 'state',
            'critical_services'          => 'state',
            'critical_access'            => 'state',
            'clients_affected'           => 'integer',
            'clients_total'              => 'integer',
            'clients_percent'            => 'percent',
            'counterparts_affected'      => 'integer',
            'counterparts_total'         => 'integer',
            'counterparts_percent'       => 'percent',
            'transactions_affected'      => 'integer',
            'transactions_daily'         => 'integer',
            'transactions_percent'       => 'number',
            'transactions_value'         => 'number',
            'transactions_daily_value'   => 'number',
            'transactions_value_percent' => 'number',
            'relevant_clients'           => 'state',
            'numbers_estimated'          => 'flag',
            'rep_media'                  => 'state',
            'rep_complaints'             => 'state',
            'rep_regulatory'             => 'state',
            'rep_loss'                   => 'state',
            'rep_context'                => 'text',
            'occurred_at'                => 'date',
            'duration_minutes'           => 'duration',
            'duration_ongoing'           => 'flag',
            'downtime_minutes'           => 'duration',
            'downtime_ongoing'           => 'flag',
            'durations_estimated'        => 'flag',
            'member_states'              => 'states',
            'states_complete'            => 'flag',
            'geo_context'                => 'text',
            'data_availability'          => 'state',
            'data_authenticity'          => 'state',
            'data_integrity'             => 'state',
            'data_confidentiality'       => 'state',
            'data_harm'                  => 'state',
            'data_access'                => 'state',
            'data_context'               => 'text',
            'cost_total'                 => 'number',
            'cost_recovered'             => 'number',
            'continuity_plan'            => 'state',
            'client_interests'           => 'state',
        ],
        self::THREAT => [
            'threat_functions'   => 'state',
            'threat_probability' => 'state',
            'threat_critical'    => 'state',
            'threat_clients'     => 'state',
            'threat_geography'   => 'state',
            'threat_active'      => 'state',
            'threat_description' => 'text',
            'threat_impact'      => 'text',
            'threat_actions'     => 'text',
            'threat_informed'    => 'text',
        ],
    ];

    /** Une partie touchée ne dépasse pas l'ensemble (clients, contreparties ; pas les transactions). */
    private const PARTS = ['clients_affected' => 'clients_total', 'counterparts_affected' => 'counterparts_total'];

    /**
     * @param array<string, mixed> $input champs du formulaire
     * @param list<string> $countries codes admis pour les États membres
     * @return array{answers: array<string, mixed>, invalid: list<string>}
     */
    public static function normalize(string $kind, array $input, array $countries = []): array
    {
        $answers = [];
        $invalid = [];
        foreach (self::FIELDS[$kind] ?? [] as $key => $type) {
            $raw = $type === 'duration'
                ? [$input[$key . '_h'] ?? '', $input[$key . '_m'] ?? '']
                : ($input[$key] ?? null);
            $value = self::value($type, $raw, $countries);
            if ($value === false) {
                $invalid[] = $key;
            } elseif ($value !== null) {
                $answers[$key] = $value;
            }
        }
        foreach (self::PARTS as $part => $whole) {
            if (isset($answers[$part], $answers[$whole]) && $answers[$part] > $answers[$whole]) {
                $invalid[] = $part;
            }
        }

        return ['answers' => $answers, 'invalid' => $invalid];
    }

    /** Durée au format des modèles du règlement d'exécution (UE) 2025/302 : JJ:HH:MM. */
    public static function duration(int $minutes): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60);
    }

    /**
     * null : sans réponse ; false : illisible.
     *
     * @param list<string> $countries
     */
    private static function value(string $type, mixed $raw, array $countries): mixed
    {
        if ($type === 'ids' || $type === 'states') {
            $values = array_filter((array) $raw, 'is_scalar');
            $values = $type === 'ids'
                ? array_filter(array_map('intval', $values), static fn (int $id): bool => $id > 0)
                : array_intersect(array_map('strval', $values), $countries);

            return $values === [] ? null : array_values(array_unique($values));
        }
        if ($type === 'duration') {
            return self::minutes((array) $raw);
        }
        $text = is_scalar($raw) ? trim((string) $raw) : '';
        if ($text === '') {
            return null;
        }

        return match ($type) {
            'state'   => in_array($text, MajorIncidentRules::STATES, true)
                ? ($text === MajorIncidentRules::UNKNOWN ? null : $text) : false,
            'scope'   => $text === MajorIncidentRules::SCOPE_RECURRING ? $text : null,
            'flag'    => $text === '0' ? null : true,
            'text'    => mb_substr($text, 0, self::TEXT_MAX),
            'date'    => self::date($text),
            'integer' => self::number($text, true),
            'percent' => self::percent($text),
            default   => self::number($text, false),
        };
    }

    /** @param array<array-key, mixed> $parts heures, minutes */
    private static function minutes(array $parts): int|false|null
    {
        [$hours, $minutes] = array_map(
            static fn (mixed $part): string => is_scalar($part) ? trim((string) $part) : '',
            array_pad(array_values($parts), 2, '')
        );
        if ($hours === '' && $minutes === '') {
            return null;
        }
        $h = $hours === '' ? 0 : self::number($hours, true);
        $m = $minutes === '' ? 0 : self::number($minutes, true);
        // Cent ans au plus : au-delà, faute de frappe.
        if (!is_int($h) || !is_int($m) || $m > 59 || $h > 876000) {
            return false;
        }

        return $h * 60 + $m;
    }

    private static function percent(string $text): float|false
    {
        $value = self::number($text, false);

        return $value === false || $value > 100 ? false : (float) $value;
    }

    /** Nombre positif, deux décimales au plus ; virgule ou point décimal. */
    private static function number(string $text, bool $integer): int|float|false
    {
        $text = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], $text);
        if (preg_match($integer ? '/^\d+$/' : '/^\d+(\.\d{1,2})?$/', $text) !== 1 || (float) $text > self::NUMBER_MAX) {
            return false;
        }

        return $integer ? (int) $text : (float) $text;
    }

    private static function date(string $text): string|false
    {
        $time = strtotime(str_replace('T', ' ', $text));

        return $time === false ? false : date('Y-m-d H:i:s', $time);
    }
}
