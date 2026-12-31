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

use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeRules;
use GlpiPlugin\Grcmanager\Services\Audit\SamplingPlanRules;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use Plugin;
use Session;

/**
 * Issue #2013 : processus d'un constat d'audit, désigné par son identifiant (activité de la matrice des
 * responsabilités) et plus seulement par son nom : le constat suit le processus quand celui-ci change de
 * nom, et deux processus de même nom ne se confondent pas.
 *
 * Le texte saisi (`audited_process`) reste tel quel : c'est le nom employé dans le rapport d'audit, et le
 * seul repère d'un constat sans processus choisi.
 */
final class FindingProcess
{
    public const COLUMN = ResponsibilityActivity::FK;

    /**
     * Processus proposés pour un constat : ceux des entités de la session, et celui déjà enregistré même
     * s'il n'est pas visible (il n'est alors pas nommé).
     *
     * @return array<int, string>
     */
    public static function choices(int $current): array
    {
        $choices = array_column(CertificationSampling::processes(), 'label', 'id');
        $counts = array_count_values($choices);
        foreach ($choices as $id => $label) {
            // Homonymes : l'identifiant les distingue.
            if ($counts[$label] > 1) {
                $choices[$id] = sprintf('%s (%d)', $label, $id);
            }
        }
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = __('Process of another entity', 'grcmanager');
        }

        return $choices;
    }

    /**
     * Processus et texte d'un constat enregistré : un processus que la session ne voit pas est refusé
     * (sauf celui déjà en place) ; sans texte, le nom du processus choisi est repris.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current champs du constat avant la modification
     * @return array<string, mixed>
     */
    public static function normalize(array $input, array $current): array
    {
        if (!array_key_exists(self::COLUMN, $input)) {
            return $input;
        }
        $id = max(0, (int) $input[self::COLUMN]);
        $before = (int) ($current[self::COLUMN] ?? 0);
        $process = $id > 0 ? CertificationSampling::process($id) : null;
        if ($id > 0 && $process === null && $id !== $before) {
            $id = $before;
        }
        $input[self::COLUMN] = $id;
        $text = (string) ($input['audited_process'] ?? ($current['audited_process'] ?? ''));
        if ($process !== null && trim($text) === '') {
            $input['audited_process'] = mb_substr($process['label'], 0, 255);
        }

        return $input;
    }

    /** Processus supprimé : les constats gardent son nom, sans lien. */
    public static function purgeProcess(int $processId, string $label): void
    {
        global $DB;

        $table = Nonconformity::getTable();
        if ($label !== '') {
            $DB->update(
                $table,
                ['audited_process' => mb_substr($label, 0, 255)],
                [self::COLUMN => $processId, 'audited_process' => '']
            );
        }
        $DB->update($table, [self::COLUMN => 0], [self::COLUMN => $processId]);
    }

    /**
     * Mise à jour : relie les constats existants au processus qui porte le nom saisi, s'il est le seul
     * parmi ceux de l'entité du constat. Le texte n'est jamais modifié ; sans correspondance certaine, le
     * constat reste comme avant. Rejouable : un constat déjà relié n'est pas repris.
     *
     * @return int constats reliés
     */
    public static function linkByName(): int
    {
        global $DB;

        $findings = $DB->request([
            'SELECT' => ['id', 'entities_id', 'audited_process'],
            'FROM'   => Nonconformity::getTable(),
            'WHERE'  => [self::COLUMN => 0, 'NOT' => ['audited_process' => '']],
        ]);
        if (count($findings) === 0 || !$DB->tableExists(ResponsibilityActivity::getTable())) {
            return 0;
        }
        $activities = iterator_to_array($DB->request(['FROM' => ResponsibilityActivity::getTable()]), false);
        $labels = self::labelsInEveryLanguage($activities);
        $parents = EntityPerimeter::parents();
        $linked = 0;
        foreach ($findings as $finding) {
            $name = SamplingPlanRules::normalizeLabel((string) $finding['audited_process']);
            $chain = PerimeterRules::chain((int) $finding['entities_id'], $parents);
            $matches = [];
            foreach ($activities as $row) {
                if (
                    $name !== ''
                    && in_array($name, $labels[(int) $row['id']] ?? [], true)
                    && ProgrammeRules::processFitsAudit(
                        (int) $row['entities_id'],
                        !empty($row['is_recursive']),
                        $chain,
                        [],
                        false
                    )
                ) {
                    $matches[] = (int) $row['id'];
                }
            }
            if (count($matches) === 1) {
                $DB->update(Nonconformity::getTable(), [self::COLUMN => $matches[0]], ['id' => (int) $finding['id']]);
                $linked++;
            }
        }

        return $linked;
    }

    /**
     * Noms comparables de chaque processus. Une activité proposée par défaut n'a pas de nom en base : son
     * nom dépend de la langue de la personne qui a saisi le constat.
     *
     * @param list<array<string, mixed>> $activities
     * @return array<int, list<string>>
     */
    private static function labelsInEveryLanguage(array $activities): array
    {
        global $DB, $CFG_GLPI;

        $languages = ['en_GB', (string) ($CFG_GLPI['language'] ?? '')];
        foreach (
            $DB->request(['SELECT' => ['language'], 'DISTINCT' => true, 'FROM' => 'glpi_users']) as $row
        ) {
            $languages[] = (string) ($row['language'] ?? '');
        }
        $labels = [];
        try {
            foreach (array_unique(array_filter($languages)) as $language) {
                Session::loadLanguage($language);
                Plugin::loadLang('grcmanager', $language);
                foreach ($activities as $row) {
                    $label = ResponsibilityActivity::label($row);
                    $labels[(int) $row['id']][] = SamplingPlanRules::normalizeLabel($label);
                }
            }
        } finally {
            Session::loadLanguage((string) ($_SESSION['glpilanguage'] ?? ''));
            Plugin::loadLang('grcmanager', (string) ($_SESSION['glpilanguage'] ?? ''));
        }

        return array_map(
            static fn (array $list): array => array_values(array_unique(array_filter($list))),
            $labels
        );
    }
}
