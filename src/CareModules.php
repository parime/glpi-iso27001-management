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

namespace GlpiPlugin\Grcmanager;

use Html;

/**
 * Issue #1883 : écrans du plugin où se trouvent déjà des preuves utiles aux objectifs CaRE, avec un fait
 * simple tiré de chacun (dernier exercice, dernier audit de l'annuaire...). Lecture seule : rien n'est
 * recopié dans le registre et aucun état n'en est déduit. Un écran que la personne ne peut pas ouvrir, ou
 * dont le module est désactivé, n'est pas proposé. Entités de la session.
 */
final class CareModules
{
    /** Exercices relus au plus pour trouver le dernier terminé. */
    private const MAX_EXERCISES = 50;

    /** @var array<string, class-string> clés de CareCatalogDefaults::OBJECTIVES['modules'] */
    private const MODULES = [
        'policies'       => Policy::class,
        'ad_audit'       => AdSecurityAudit::class,
        'attack_surface' => ExternalAttackSurface::class,
        'exercises'      => CrisisExercise::class,
        'continuity'     => ContinuityPlan::class,
        'processes'      => BusinessProcess::class,
        'backups'        => BackupCoverage::class,
        'assessment'     => FrameworkAssessment::class,
    ];

    /**
     * Écrans ouverts à la personne, par clé.
     *
     * @return array<string, array{label: string, url: string, icon: string, fact: string}>
     */
    public static function available(): array
    {
        $modules = [];
        foreach (self::MODULES as $key => $class) {
            if (!(bool) $class::canView() || ($key === 'attack_surface' && !ExternalAttackSurface::isEnabled())) {
                continue;
            }
            $modules[$key] = [
                'label' => $class::getTypeName(2),
                'url'   => $class::getSearchURL(),
                'icon'  => $class::getIcon(),
                'fact'  => self::fact($key),
            ];
        }

        return $modules;
    }

    private static function fact(string $key): string
    {
        return match ($key) {
            'exercises'  => self::exerciseFact(),
            'continuity' => self::continuityFact(),
            'ad_audit'   => self::lastDate((string) (AdSecurityAudit::audits()[0]['report_date'] ?? '')),
            'backups'    => sprintf(
                __('Critical assets without a recent restore trial: %d', 'grcmanager'),
                BackupCoverage::summary()['critical_untested']
            ),
            default      => '',
        };
    }

    /** « Dernier : 12/03/2026 », ou rien d'enregistré. */
    private static function lastDate(string $date): string
    {
        return $date === '' ? __('Nothing recorded', 'grcmanager')
            : sprintf(__('Latest: %s', 'grcmanager'), Html::convDate(substr($date, 0, 10)));
    }

    /** Dernier exercice de crise terminé (les crises réelles ne comptent pas). */
    private static function exerciseFact(): string
    {
        global $DB;

        $exercises = $DB->request([
            'FROM'  => CrisisExercise::getTable(),
            'WHERE' => ['NOT' => ['ended_at' => null]]
                + getEntitiesRestrictCriteria(CrisisExercise::getTable(), '', '', false),
            'ORDER' => 'ended_at DESC',
            'LIMIT' => self::MAX_EXERCISES,
        ]);
        foreach ($exercises as $row) {
            $exercise = new CrisisExercise();
            $exercise->getFromResultSet($row);
            $incident = $exercise->getIncident();
            if ($incident !== null && $exercise->isDrill() && $incident->can($incident->getID(), READ)) {
                return self::lastDate((string) $row['ended_at']);
            }
        }

        return self::lastDate('');
    }

    private static function continuityFact(): string
    {
        $plans = ContinuityPlan::register();
        $approved = array_filter($plans, static fn (array $plan): bool => $plan['status'] === 'approved');
        $tests = array_filter(array_column($plans, 'last_test'));

        return sprintf(__('Approved plans: %1$d of %2$d', 'grcmanager'), count($approved), count($plans))
            . ($tests === [] ? '' : ' (' . sprintf(
                __('last test: %s', 'grcmanager'),
                Html::convDate((string) max($tests))
            ) . ')');
    }
}
