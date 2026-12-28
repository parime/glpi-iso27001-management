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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

/**
 * Issue #1892 : modèles, versions et jeux de données des systèmes d'IA. Logique pure, sans GLPI : état d'une
 * version d'après ses vérifications et validations, écarts d'un jeu de données et d'un système, contrôle
 * des saisies.
 *
 * Vocabulaire propre à ce projet : une vérification compare le modèle à ce qui était demandé ; une
 * validation dit s'il convient à l'usage prévu. Seule une validation rend une version « validée ».
 */
final class AiResourceRules
{
    public const KIND_VERIFICATION = 'verification';
    public const KIND_VALIDATION = 'validation';
    public const KINDS = [self::KIND_VERIFICATION, self::KIND_VALIDATION];

    public const RESULT_PASSED = 'passed';
    public const RESULT_RESERVED = 'reserved';
    public const RESULT_FAILED = 'failed';
    public const RESULTS = [self::RESULT_PASSED, self::RESULT_RESERVED, self::RESULT_FAILED];

    /** État d'une version qui n'a pas encore de validation. */
    public const STATE_NONE = 'none';

    public const PROVIDER_INTERNAL = 'internal';
    public const PROVIDER_SUPPLIER = 'supplier';
    public const PROVIDER_OPEN = 'open';
    public const PROVIDERS = [self::PROVIDER_SUPPLIER, self::PROVIDER_INTERNAL, self::PROVIDER_OPEN];

    public const PERSONAL_UNKNOWN = '';
    public const PERSONAL_YES = 'yes';
    public const PERSONAL_NO = 'no';
    public const PERSONAL = [self::PERSONAL_UNKNOWN, self::PERSONAL_YES, self::PERSONAL_NO];

    /** Valeurs livrées des listes réglables (page de configuration du plugin). */
    public const DEFAULT_ORIGINS = ['internal', 'supplier', 'customer', 'public', 'synthetic'];
    public const DEFAULT_PURPOSES = ['training', 'validation', 'test', 'operation'];

    public const GAP_NO_PROVENANCE = 'no_provenance';
    public const GAP_PERSONAL_UNKNOWN = 'personal_unknown';
    public const GAP_NO_PROCESSING = 'no_processing';
    public const GAP_NO_QUALITY = 'no_quality';
    public const GAP_NO_BIAS = 'no_bias';

    public const GAP_NO_MODEL = 'no_model';
    public const GAP_NO_VERSION = 'no_version';
    public const GAP_NOT_VALIDATED = 'not_validated';

    public const ERROR_VERSION = 'version';
    public const ERROR_DUPLICATE = 'duplicate';
    public const ERROR_DATE = 'date';
    public const ERROR_ORDER = 'order';
    public const ERROR_KIND = 'kind';
    public const ERROR_RESULT = 'result';
    public const ERROR_CRITERIA = 'criteria';
    public const ERROR_COMMENT = 'comment';

    private const MAX_TEXT = 10000;

    /** @param list<string> $allowed */
    public static function choice(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    public static function text(mixed $value, int $max = self::MAX_TEXT): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }

    /** Date AAAA-MM-JJ valide, sinon null. */
    public static function date(mixed $value): ?string
    {
        $text = substr(self::text($value), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        return $date !== false && $date->format('Y-m-d') === $text ? $text : null;
    }

    /**
     * État d'une version : la dernière validation décide ; une dernière vérification échouée l'emporte.
     *
     * @param list<array<string, mixed>> $records vérifications et validations, dans n'importe quel ordre
     */
    public static function state(array $records): string
    {
        $latest = [];
        foreach ($records as $record) {
            $kind = (string) ($record['kind'] ?? '');
            $rank = [(string) ($record['date_done'] ?? ''), (int) ($record['id'] ?? 0)];
            if (!isset($latest[$kind]) || $rank > $latest[$kind][0]) {
                $latest[$kind] = [$rank, (string) ($record['result'] ?? '')];
            }
        }
        $validation = $latest[self::KIND_VALIDATION][1] ?? self::STATE_NONE;
        $verification = $latest[self::KIND_VERIFICATION][1] ?? self::STATE_NONE;

        return $verification === self::RESULT_FAILED ? self::RESULT_FAILED : $validation;
    }

    public static function isValidated(string $state): bool
    {
        return in_array($state, [self::RESULT_PASSED, self::RESULT_RESERVED], true);
    }

    /** @param array<string, mixed> $version */
    public static function isRetired(array $version, string $today): bool
    {
        $end = self::date($version['date_end'] ?? null);

        return $end !== null && $end <= $today;
    }

    /** @param array<string, mixed> $version */
    public static function isInProduction(array $version, string $today): bool
    {
        $start = self::date($version['date_production'] ?? null);

        return $start !== null && $start <= $today && !self::isRetired($version, $today);
    }

    /**
     * Saisie d'une version : lignes à enregistrer, ou code d'erreur.
     *
     * @param array<string, mixed> $input
     * @param list<string> $others noms des autres versions du modèle
     * @return array{name: string, changes: string, date_production: ?string, date_end: ?string}|string
     */
    public static function version(array $input, array $others): array|string
    {
        $name = self::text($input['name'] ?? '', 100);
        if ($name === '') {
            return self::ERROR_VERSION;
        }
        if (in_array(mb_strtolower($name), array_map(mb_strtolower(...), $others), true)) {
            return self::ERROR_DUPLICATE;
        }
        $dates = [];
        foreach (['date_production', 'date_end'] as $field) {
            $dates[$field] = self::date($input[$field] ?? null);
            if ($dates[$field] === null && self::text($input[$field] ?? '') !== '') {
                return self::ERROR_DATE;
            }
        }
        if (
            $dates['date_production'] !== null && $dates['date_end'] !== null
            && $dates['date_end'] < $dates['date_production']
        ) {
            return self::ERROR_ORDER;
        }

        return ['name' => $name, 'changes' => self::text($input['changes'] ?? '')] + $dates;
    }

    /**
     * Saisie d'une vérification ou d'une validation : ligne à enregistrer, ou code d'erreur. Des réserves
     * ou un échec s'expliquent.
     *
     * @param array<string, mixed> $input
     * @return array{kind: string, criteria: string, result: string, comment: string, date_done: string}|string
     */
    public static function record(array $input, string $today): array|string
    {
        $kind = self::choice($input['kind'] ?? '', self::KINDS, '');
        $result = self::choice($input['result'] ?? '', self::RESULTS, '');
        $criteria = self::text($input['criteria'] ?? '');
        $comment = self::text($input['comment'] ?? '');
        $date = self::date($input['date_done'] ?? null);

        return match (true) {
            $kind === ''                                         => self::ERROR_KIND,
            $criteria === ''                                     => self::ERROR_CRITERIA,
            $result === ''                                       => self::ERROR_RESULT,
            $date === null || $date > $today                     => self::ERROR_DATE,
            $result !== self::RESULT_PASSED && $comment === ''   => self::ERROR_COMMENT,
            default => [
                'kind' => $kind, 'criteria' => $criteria, 'result' => $result, 'comment' => $comment,
                'date_done' => $date,
            ],
        };
    }

    /**
     * Ce qui manque à un jeu de données. $hasProcessing : le traitement lié existe encore dans le registre.
     *
     * @param array<string, mixed> $dataset
     * @return list<string>
     */
    public static function datasetGaps(array $dataset, bool $hasProcessing): array
    {
        $personal = (string) ($dataset['personal_data'] ?? '');
        $gaps = [];
        if (self::text($dataset['provenance'] ?? '') === '') {
            $gaps[] = self::GAP_NO_PROVENANCE;
        }
        if ($personal === self::PERSONAL_UNKNOWN) {
            $gaps[] = self::GAP_PERSONAL_UNKNOWN;
        } elseif ($personal === self::PERSONAL_YES && !$hasProcessing) {
            $gaps[] = self::GAP_NO_PROCESSING;
        }
        foreach (['quality' => self::GAP_NO_QUALITY, 'bias' => self::GAP_NO_BIAS] as $check => $gap) {
            if (
                self::text($dataset[$check . '_checks'] ?? '') === ''
                || self::date($dataset[$check . '_date'] ?? null) === null
            ) {
                $gaps[] = $gap;
            }
        }

        return $gaps;
    }

    /**
     * Ce qui manque aux modèles d'un système. Un modèle que la personne ne peut pas lire ne compte pas, mais
     * empêche de dire qu'aucun modèle n'est lié.
     *
     * @param list<string|null> $states état de la version de chaque modèle lisible, null sans version choisie
     * @return list<string>
     */
    public static function systemGaps(array $states, bool $hasHidden): array
    {
        if ($states === []) {
            return $hasHidden ? [] : [self::GAP_NO_MODEL];
        }
        $gaps = [];
        foreach ($states as $state) {
            if ($state === null) {
                $gaps[] = self::GAP_NO_VERSION;
            } elseif (!self::isValidated($state)) {
                $gaps[] = self::GAP_NOT_VALIDATED;
            }
        }

        return array_values(array_unique($gaps));
    }
}
