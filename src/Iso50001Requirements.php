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

use CommonDBTM;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\Iso50001ClauseCatalog as Catalog;
use Html;

/**
 * Issue #1812 : page « Exigences d'ISO 50001 » de la rubrique « Énergie (ISO 50001) », en lecture
 * seule : articles 4 à 10, chaque exigence résumée avec nos mots et l'écran du plugin qui aide à y
 * répondre (seulement s'il est ouvert à la session), et le rappel de l'obligation de la directive
 * (UE) 2023/1791, article 11, avec la consommation estimée des usages enregistrés convertie en TJ.
 *
 * Les intitulés sont des résumés rédigés par ce projet, JAMAIS le texte de la norme. Numéros et
 * sources : Iso50001ClauseCatalog. Droit : celui des usages énergétiques (même rubrique, même norme).
 */
final class Iso50001Requirements
{
    /** Clé de la sous-page dans la rubrique (page sans classe propre). */
    public const PAGE = 'iso50001requirements';

    /** Issue #1902 : exigences auxquelles une référence normalisée validée répond en partie. */
    private const BASELINE_CLAUSES = ['6.4', '6.5', '9.1.1'];

    /** Phrase de preuve : indicateurs qui ont une référence normalisée validée ; vide s'il n'y en a pas. */
    private static function baselineEvidence(): string
    {
        $counts = EnergyNormalisation::evidence();
        if ($counts === null) {
            return '';
        }
        $text = sprintf(
            __('Indicators with a validated normalised baseline: %1$d of %2$d.', 'grcmanager'),
            $counts['validated'],
            $counts['total']
        );

        return $counts['review'] === 0 ? $text : $text . ' ' . sprintf(
            __('To review after a major change: %d.', 'grcmanager'),
            $counts['review']
        );
    }

    public static function url(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/iso50001requirement.php';
    }

    /**
     * Titres des articles, par numéro d'article (clés entières, comme Iso50001ClauseCatalog::grouped()).
     *
     * @return array<int, string>
     */
    public static function clauseTitles(): array
    {
        return [
            '4'  => __('Context of the organisation', 'grcmanager'),
            '5'  => __('Leadership', 'grcmanager'),
            '6'  => __('Planning', 'grcmanager'),
            '7'  => __('Support', 'grcmanager'),
            '8'  => __('Operation', 'grcmanager'),
            '9'  => __('Performance evaluation', 'grcmanager'),
            '10' => __('Improvement', 'grcmanager'),
        ];
    }

    /**
     * Résumé de chaque exigence, rédigé par ce projet (jamais le texte de la norme).
     *
     * @return array<string, string>
     */
    public static function titles(): array
    {
        return [
            '4.1'   => __('Know the internal and external issues that affect energy performance', 'grcmanager'),
            '4.2'   => __(
                'Know the interested parties, their expectations and the legal requirements on energy',
                'grcmanager'
            ),
            '4.3'   => __('Set the boundaries and the scope of the energy management system', 'grcmanager'),
            '4.4'   => __('Set up, run and keep improving the energy management system', 'grcmanager'),
            '5.1'   => __('Top management commits to energy performance and supports the system', 'grcmanager'),
            '5.2'   => __('Write, approve and share an energy policy', 'grcmanager'),
            '5.3'   => __('Give roles and responsibilities, including an energy management team', 'grcmanager'),
            '6.1'   => __(
                'Plan how to handle risks and opportunities for the system and energy performance',
                'grcmanager'
            ),
            '6.2'   => __('Set energy objectives and targets, and plan the actions to reach them', 'grcmanager'),
            '6.3'   => __('Carry out the energy review and find the significant energy uses', 'grcmanager'),
            '6.4'   => __('Choose energy performance indicators suited to the organisation', 'grcmanager'),
            '6.5'   => __('Set the energy baseline the progress is measured from', 'grcmanager'),
            '6.6'   => __('Plan which energy data to collect, how and how often', 'grcmanager'),
            '7.1'   => __('Provide the resources the system needs', 'grcmanager'),
            '7.2'   => __('Make sure the people who influence energy performance are competent', 'grcmanager'),
            '7.3'   => __('Make people aware of the energy policy and of their impact on energy use', 'grcmanager'),
            '7.4'   => __('Decide what to communicate about energy, to whom and when', 'grcmanager'),
            '7.5.1' => __('Keep the documented information the system needs', 'grcmanager'),
            '7.5.2' => __('Identify, review and approve documents', 'grcmanager'),
            '7.5.3' => __('Control the documents: access, versions, retention', 'grcmanager'),
            '8.1'   => __('Run and maintain the significant energy uses under set criteria', 'grcmanager'),
            '8.2'   => __(
                'Consider energy performance when designing or changing facilities and processes',
                'grcmanager'
            ),
            '8.3'   => __('Consider energy performance when buying equipment, services and energy', 'grcmanager'),
            '9.1.1' => __('Monitor, measure and analyse energy performance and the indicators', 'grcmanager'),
            '9.1.2' => __('Check compliance with legal and other requirements on energy', 'grcmanager'),
            '9.2'   => __('Carry out internal audits of the system', 'grcmanager'),
            '9.3'   => __('Hold management reviews, with energy performance among the inputs', 'grcmanager'),
            '10.1'  => __('Handle nonconformities and take corrective action', 'grcmanager'),
            '10.2'  => __('Keep improving energy performance and the system', 'grcmanager'),
        ];
    }

    /**
     * Données de la page : articles et exigences (résumé, écran ouvert à la session), obligation de
     * la directive européenne et consommation estimée des usages enregistrés.
     *
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        global $CFG_GLPI;

        $titles = self::titles();
        $clauseTitles = self::clauseTitles();
        $clauses = [];
        $covered = 0;
        $evidence = self::baselineEvidence();
        foreach (Catalog::grouped() as $clause => $codes) {
            $rows = [];
            foreach ($codes as $code) {
                $screen = self::screen(Catalog::SUBCLAUSES[$code]['module']);
                $covered += $screen === null ? 0 : 1;
                $proven = $screen !== null && in_array($code, self::BASELINE_CLAUSES, true);
                $rows[] = [
                    'code'     => $code,
                    'title'    => $titles[$code] ?? '',
                    'screen'   => $screen,
                    'evidence' => $proven ? $evidence : '',
                ];
            }
            $clauses[] = ['code' => $clause, 'title' => $clauseTitles[$clause] ?? '', 'rows' => $rows];
        }
        $kwh = self::recordedConsumption();
        $measured = EnergyConsumption::canView() && EnergyConsumption::indicators()['total'] > 0
            ? EnergyConsumption::recentKwh([])
            : null;

        return [
            'clauses'        => $clauses,
            'covered'        => $covered,
            'total'          => count(Catalog::SUBCLAUSES),
            'ems_threshold'  => Catalog::EU_EMS_THRESHOLD_TJ,
            'audit_threshold' => Catalog::EU_AUDIT_THRESHOLD_TJ,
            'ems_deadline'   => Html::convDate(Catalog::EU_EMS_DEADLINE),
            'audit_deadline' => Html::convDate(Catalog::EU_AUDIT_DEADLINE),
            'directive_url'  => Catalog::EU_DIRECTIVE_URL,
            'recorded_tj'    => $kwh === null ? '' : EnvironmentalIndicator::formatNumber(Catalog::kwhToTj($kwh)),
            'recorded_kwh'   => $kwh === null ? '' : EnvironmentalIndicator::formatNumber($kwh),
            'uses_url'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/energyuse.php',
            // Lot 3 : consommation relevée sur les 12 derniers mois, plus fiable que l'estimation.
            'measured_kwh'   => $measured === null ? '' : EnvironmentalIndicator::formatNumber($measured),
            'measured_tj'    => $measured === null
                ? ''
                : EnvironmentalIndicator::formatNumber(Catalog::kwhToTj($measured)),
            'readings_url'   => EnergyConsumption::canView() ? EnergyConsumption::recentUrl() : '',
        ];
    }

    /**
     * Écran d'une exigence, s'il est ouvert à la session : nom et adresse de sa liste.
     *
     * @return array{name: string, url: string, own: bool}|null
     */
    private static function screen(?string $module): ?array
    {
        if ($module === null || !is_a($module, CommonDBTM::class, true) || !(bool) $module::canView()) {
            return null;
        }
        $own = in_array(
            $module,
            [EnergyUse::class, EnergyIndicator::class, EnergyAction::class, EnergyConsumption::class],
            true
        );

        return ['name' => (string) $module::getMenuName(), 'url' => $module::getSearchURL(), 'own' => $own];
    }

    /** Consommation annuelle estimée des usages enregistrés (kWh, entités de la session), null sans usage chiffré. */
    private static function recordedConsumption(): ?float
    {
        global $DB;

        if (!EnergyUse::canView()) {
            return null;
        }
        $table = EnergyTables::USES;
        $row = $DB->request([
            'SELECT' => ['SUM' => 'annual_consumption AS total', 'COUNT' => 'annual_consumption AS cpt'],
            'FROM'   => $table,
            'WHERE'  => ['NOT' => ['annual_consumption' => null]] + EntityPerimeter::criteria($table),
        ])->current();

        return (int) ($row['cpt'] ?? 0) > 0 ? (float) ($row['total'] ?? 0) : null;
    }
}
