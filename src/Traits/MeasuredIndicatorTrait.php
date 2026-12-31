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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\EnvironmentalIndicator;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use Session;

/**
 * Issue #1812 : mesures communes aux indicateurs environnementaux (ISO 14001, #1506) et aux
 * indicateurs de performance énergétique (ISO 50001) : dernière valeur et sa date, valeur précédente
 * gardée à chaque nouvelle valeur, prochaine mesure et atteinte de la cible recalculées, valeur
 * ajoutée aux mesures de l'objectif lié, affichage de la cible et du sens, compteurs, liste et carte
 * des mesures à faire. Règles : EnvironmentalIndicatorRules.
 *
 * La classe qui l'utilise déclare OBJECTIVE_FK, OBJECTIVE_MAX, SEARCH_NEXT, getTable(), canView(),
 * getSearchURL() et les deux libellés ci-dessous.
 */
trait MeasuredIndicatorTrait
{
    /** Une nouvelle valeur datée vient d'être saisie (ajoutée ensuite aux mesures de l'objectif). */
    private bool $newMeasure = false;

    /** Commentaire de la mesure ajoutée à l'objectif, avec %s pour le nom de l'indicateur. */
    abstract protected static function objectiveMeasurementComment(): string;

    /** Libellé par défaut de la carte « indicateurs à mesurer ». */
    abstract protected static function measuresDueLabel(): string;

    /** @return array<string, string> erreurs de mesure (EnvironmentalIndicatorRules) => message */
    private static function measurementErrors(): array
    {
        return [
            Rules::ERROR_MEASURE_FUTURE     => __('The date of the measurement cannot be in the future.', 'grcmanager'),
            Rules::ERROR_VALUE_WITHOUT_DATE => __('Give the date of the measurement with its value.', 'grcmanager'),
            Rules::ERROR_DATE_WITHOUT_VALUE => __('Give the value of the measurement with its date.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE       => __('This value is too large.', 'grcmanager'),
        ];
    }

    /**
     * Saisie acceptée : garde la valeur précédente quand une nouvelle valeur arrive, puis recalcule
     * la prochaine mesure et l'atteinte de la cible.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $merged saisie complétée par la fiche enregistrée
     * @return array<string, mixed>
     */
    private function withMeasure(array $input, array $merged, bool $isAdd): array
    {
        $this->newMeasure = $this->isNewMeasure($merged, $isAdd);
        if ($this->newMeasure && !$isAdd) {
            $input['previous_value'] = Rules::number($this->fields['last_value'] ?? null);
        }
        $input['next_measure_date'] = Rules::nextMeasure(
            Rules::date($merged['last_measure_date'] ?? null),
            Rules::months($merged['measure_months'] ?? null)
        );
        $input['target_reached'] = Rules::targetReached($merged);

        return $input;
    }

    /**
     * Une valeur datée arrive-t-elle (ajout avec une valeur, ou valeur ou date changée) ?
     *
     * @param array<string, mixed> $merged
     */
    private function isNewMeasure(array $merged, bool $isAdd): bool
    {
        $value = Rules::number($merged['last_value'] ?? null);
        $date = Rules::date($merged['last_measure_date'] ?? null);
        if ($value === null || $date === null) {
            return false;
        }
        if ($isAdd) {
            return true;
        }
        $before = Rules::number($this->fields['last_value'] ?? null);

        return $date !== Rules::date($this->fields['last_measure_date'] ?? null)
            || $before === null
            || abs($before - $value) >= 0.0005;
    }

    /**
     * Champs communs remis en forme : nom et unité coupés, sens, périodicité, nombres, dates,
     * identifiants ; les champs calculés ne sont jamais saisis.
     *
     * @param array<string, mixed> $input
     * @param list<string> $dates champs de date de l'indicateur
     * @param list<string> $links identifiants d'objets liés
     * @return array<string, mixed>
     */
    private static function cleanMeasureInput(array $input, bool $isAdd, array $dates, array $links): array
    {
        foreach (['name' => 255, 'unit' => 64] as $field => $length) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, $length);
            }
        }
        if ($isAdd || array_key_exists('direction', $input)) {
            $input['direction'] = Rules::direction($input['direction'] ?? '');
        }
        if ($isAdd || array_key_exists('measure_months', $input)) {
            $input['measure_months'] = Rules::months($input['measure_months'] ?? null);
        }
        foreach (['baseline_value', 'target_value', 'last_value'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::number($input[$field]);
            }
        }
        foreach (array_intersect($dates, array_keys($input)) as $field) {
            $input[$field] = Rules::date($input[$field]);
        }
        foreach (array_intersect($links, array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }
        unset($input['previous_value'], $input['next_measure_date'], $input['target_reached']);

        return $input;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- crochet de CommonDBTM
    public function post_addItem()
    {
        $this->addObjectiveMeasurement();
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- crochet de CommonDBTM
    public function post_updateItem($history = true)
    {
        $this->addObjectiveMeasurement();
    }

    /**
     * Nouvelle valeur : ajoutée aux mesures de l'objectif lié si la session peut modifier cet objectif
     * (mêmes contrôles que la saisie d'une mesure depuis l'objectif).
     */
    private function addObjectiveMeasurement(): void
    {
        if (!$this->newMeasure) {
            return;
        }
        $this->newMeasure = false;
        $objectiveId = (int) ($this->fields[self::OBJECTIVE_FK] ?? 0);
        $value = Rules::number($this->fields['last_value'] ?? null);
        $objective = new Objective();
        if (
            $objectiveId <= 0 || $value === null || abs($value) > self::OBJECTIVE_MAX
            || !$objective->getFromDB($objectiveId) || !$objective->can($objectiveId, UPDATE)
        ) {
            return;
        }
        $added = (new ObjectiveMeasurement())->add([
            'plugin_grcmanager_objectives_id' => $objectiveId,
            'measurement_date'                => (string) $this->fields['last_measure_date'],
            'value'                           => round($value, 2),
            'comment'                         => sprintf(
                static::objectiveMeasurementComment(),
                (string) $this->fields['name']
            ),
        ]);
        if ($added) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Measurement added to the objective %s.', 'grcmanager'),
                (string) $objective->fields['title']
            )));
        }
    }

    /** Badge de la cible atteinte ou libellé du sens attendu ; null pour un autre champ. */
    private static function measureValueToDisplay(string $field, mixed $value): ?string
    {
        if ($field === 'target_reached') {
            if ($value === null || $value === '') {
                return '';
            }
            $state = (int) $value === 1 ? Rules::STATE_ON_TARGET : Rules::STATE_OFF_TARGET;

            return self::badge(EnvironmentalIndicator::stateLabels()[$state], Rules::stateStyle($state));
        }
        if ($field === 'direction') {
            return htmlescape(EnvironmentalIndicator::directionLabels()[Rules::direction($value)]);
        }

        return null;
    }

    /**
     * Nombre de lignes de $table dans les entités de la session.
     *
     * @param array<int|string, mixed> $where
     */
    private static function countIn(string $table, array $where): int
    {
        return EntityPerimeter::count($table, $where);
    }

    /**
     * Compteurs des mesures, entités de la session : indicateurs, jamais mesurés, mesure en retard,
     * cible non atteinte (mesure à jour).
     *
     * @return array{total: int, never: int, overdue: int, off_target: int}
     */
    private static function measureCounts(): array
    {
        $table = self::getTable();
        $today = CalibrationPlan::today();

        return [
            'total'      => self::countIn($table, []),
            'never'      => self::countIn($table, ['last_measure_date' => null]),
            'overdue'    => self::countIn($table, ['next_measure_date' => ['<', $today]]),
            'off_target' => self::countIn($table, ['target_reached' => 0, 'next_measure_date' => ['>=', $today]]),
        ];
    }

    /** Liste des indicateurs jamais mesurés (pas de prochaine mesure) ou en retard. */
    public static function dueUrl(): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            // Un seul groupe, qui se combine en bloc avec les autres filtres de la liste.
            'criteria' => [['link' => 'AND', 'criteria' => [
                ['field' => self::SEARCH_NEXT, 'searchtype' => 'contains', 'value' => 'NULL'],
                [
                    'link'  => 'OR', 'field' => self::SEARCH_NEXT, 'searchtype' => 'lessthan',
                    'value' => CalibrationPlan::today(),
                ],
            ]]],
        ]);
    }

    /**
     * Carte « Indicateurs à mesurer » : jamais mesurés ou en retard. Vide sans le droit de la
     * rubrique, l'accès à la norme ou la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function measuresDueCard(array $params = []): array
    {
        $counts = self::indicators();

        return [
            'number' => $counts['never'] + $counts['overdue'],
            'url'    => self::canView() ? self::dueUrl() : '',
            'label'  => $params['label'] ?? static::measuresDueLabel(),
            'icon'   => 'ti ti-chart-line',
        ];
    }
}
