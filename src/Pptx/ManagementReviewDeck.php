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

namespace GlpiPlugin\Grcmanager\Pptx;

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskHeatmapGrid;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use Html;

/**
 * Issue #1451 : revue de direction (clause 9.3) en PowerPoint. Mêmes données, même période et
 * mêmes droits que le dossier préparatoire en PDF (ManagementReviewDossier::collect() : une rubrique
 * dont la personne ne lit pas le registre n'est pas montrée) : page de titre, indicateurs, objectifs,
 * carte des risques, actions en retard et décisions attendues de la direction.
 */
final class ManagementReviewDeck
{
    public static function build(ManagementReview $review, string $start, string $end): PptxWriter
    {
        $data = ManagementReviewDossier::collect($review, $start, $end);
        $sections = [];
        foreach ($data['sections'] as $section) {
            $sections[$section['key']] = $section['included'] ? $section['data'] : null;
        }
        $title = (string) $data['review']['title'];
        $period = sprintf(
            __('Period from %1$s to %2$s', 'grcmanager'),
            $data['period']['start'],
            $data['period']['end']
        );
        $writer = new PptxWriter(
            ManagementReview::getTypeName(1) . ' - ' . $title,
            (string) $data['author'],
            PptxWriter::language((string) ($_SESSION['glpilanguage'] ?? 'en_GB'))
        );
        $layout = new DeckLayout(
            $writer,
            ManagementReview::getTypeName(1) . ' - ' . $title . ' - ' . $period,
            __('(%1$d of %2$d)', 'grcmanager')
        );

        $lines = [
            $period,
            sprintf(__('Perimeter: %s', 'grcmanager'), (string) $data['perimeter']),
        ];
        // Issue #1505 (lot 3) : normes de la revue, seules reprises.
        if ($data['standards'] !== []) {
            $lines[] = sprintf(__('Standards: %s', 'grcmanager'), implode(', ', $data['standards']));
        }
        if ((string) $data['review']['date'] !== '') {
            $lines[] = __('Review date', 'grcmanager') . ' : ' . $data['review']['date'];
        }
        $lines[] = sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s')))
            . ' - ' . $data['author'];
        $layout->titleSlide($title, __('Management review (clause 9.3)', 'grcmanager'), $lines);

        $slide = $layout->contentSlide(__('Key figures', 'grcmanager'), $period);
        $tiles = self::tiles($sections);
        if ($tiles === []) {
            $layout->bullets($slide, [__('No register of this report is readable with your rights.', 'grcmanager')]);
        } else {
            $layout->tiles($slide, array_slice($tiles, 0, 8));
        }
        self::objectivesSlides($layout, $sections['objectives'] ?? null, $period);
        self::riskMapSlide($layout, $sections['risks'] ?? null, $period);
        self::overdueSlides($layout, $sections, $period);

        $slide = $layout->contentSlide(__('Decisions expected from top management', 'grcmanager'), $period);
        $layout->bullets($slide, self::decisions($sections, (string) ($review->fields['decisions'] ?? '')));

        return $writer;
    }

    /**
     * Cartes d'indicateurs, des rubriques lisibles seulement.
     *
     * @param array<string, array<string, mixed>|null> $sections
     * @return list<array{label: string, value: string, tone?: string, hint?: string}>
     */
    private static function tiles(array $sections): array
    {
        $tiles = [];
        if (is_array($risks = $sections['risks'] ?? null)) {
            $tiles[] = ['label' => __('Open risks', 'grcmanager'), 'value' => (string) $risks['open'],
                'hint' => sprintf(__('%d identified during the period', 'grcmanager'), (int) $risks['identified'])];
            $tiles[] = ['label' => __('Risks above appetite', 'grcmanager'),
                'value' => (string) $risks['above_appetite'],
                'tone' => DeckLayout::badWhenPositive((int) $risks['above_appetite'])];
        }
        if (is_array($nc = $sections['nonconformities'] ?? null)) {
            $tiles[] = ['label' => __('Open nonconformities', 'grcmanager'), 'value' => (string) $nc['open'],
                'tone' => DeckLayout::badWhenPositive((int) $nc['open'], 'warning')];
            $tiles[] = ['label' => __('Overdue corrective actions', 'grcmanager'), 'value' => (string) $nc['overdue'],
                'tone' => DeckLayout::badWhenPositive((int) $nc['overdue'])];
        }
        if (is_array($measurement = $sections['measurement'] ?? null)) {
            if (is_array($measurement['incidents'] ?? null)) {
                $tiles[] = ['label' => __('Security incidents in the period', 'grcmanager'),
                    'value' => (string) $measurement['incidents']['total'],
                    'hint' => sprintf(__('%d still open', 'grcmanager'), (int) $measurement['incidents']['open_now'])];
            }
            if (is_array($measurement['kri'] ?? null)) {
                $red = self::kriCount($measurement['kri'], KriRules::RED);
                $tiles[] = ['label' => __('Indicators in red', 'grcmanager'), 'value' => (string) $red,
                    'tone' => DeckLayout::badWhenPositive($red),
                    'hint' => sprintf(
                        __('%d in orange', 'grcmanager'),
                        self::kriCount($measurement['kri'], KriRules::ORANGE)
                    )];
            }
        }
        if (is_array($improvement = $sections['improvement'] ?? null)) {
            $tiles[] = ['label' => __('Maturity score', 'grcmanager'), 'value' => $improvement['score'] . ' %',
                'hint' => (string) $improvement['level']];
        }
        if (is_array($previous = $sections['previous_actions'] ?? null) && $previous['summary']['total'] > 0) {
            $tiles[] = ['label' => __('Actions from previous reviews done', 'grcmanager'),
                'value' => $previous['summary']['percent'] . ' %',
                'tone' => $previous['summary']['overdue'] > 0 ? 'warning' : 'success',
                'hint' => sprintf(__('%d overdue', 'grcmanager'), (int) $previous['summary']['overdue'])];
        }

        return $tiles;
    }

    /**
     * @param array<string, mixed>|null $objectives
     */
    private static function objectivesSlides(DeckLayout $layout, ?array $objectives, string $period): void
    {
        if ($objectives === null) {
            return;
        }
        $tones = ['on_track' => 'success', 'achieved' => 'success', 'at_risk' => 'warning', 'missed' => 'danger'];
        $rows = [];
        foreach ($objectives['objectives'] as $objective) {
            $tone = $tones[$objective['status']] ?? 'secondary';
            $rows[] = [
                (string) $objective['title'],
                ['text' => (string) $objective['status_label'], 'bold' => true,
                    'fill' => DeckLayout::TONES[$tone][0], 'color' => DeckLayout::TONES[$tone][1]],
                ['text' => (string) $objective['target'], 'align' => 'ctr'],
                ['text' => $objective['last_value'] !== ''
                    ? $objective['last_value'] . ' (' . $objective['last_date'] . ')' : '-', 'align' => 'ctr'],
                ['text' => (string) ($objective['target_date'] ?: '-'), 'align' => 'ctr'],
            ];
        }
        $layout->tableSlides(
            __('Objectives', 'grcmanager'),
            $period,
            [Objective::getTypeName(1), __('Status', 'grcmanager'),
                ['text' => __('Target', 'grcmanager'), 'align' => 'ctr'],
                ['text' => __('Last measurement', 'grcmanager'), 'align' => 'ctr'],
                ['text' => __('Target date', 'grcmanager'), 'align' => 'ctr']],
            $rows,
            [4.6, 1.8, 1.8, 2.3, 1.6],
            __('No objective in this perimeter.', 'grcmanager')
        );
    }

    /**
     * @param array<string, mixed>|null $risks
     */
    private static function riskMapSlide(DeckLayout $layout, ?array $risks, string $period): void
    {
        $slide = $layout->contentSlide(
            __('Risk map', 'grcmanager'),
            __('Open risks by probability and impact.', 'grcmanager')
        );
        if ($risks === null) {
            $layout->bullets($slide, [__('You cannot read the risk register.', 'grcmanager')]);

            return;
        }
        $layout->heatmap(
            $slide,
            __('Probability', 'grcmanager') . ' \\ ' . __('Impact', 'grcmanager'),
            Risk::getProbabilities(),
            Risk::getImpacts(),
            RiskHeatmapGrid::build(RiskMatrixConfig::load(), self::heatmapCounts())
        );
        $rows = [[__('Level', 'grcmanager'), ['text' => __('Open risks', 'grcmanager'), 'align' => 'ctr']]];
        foreach ($risks['by_level'] as $level) {
            $rows[] = [
                ['text' => (string) $level['label'], 'bold' => true,
                    'fill' => DeckLayout::LEVEL_FILLS[$level['key']] ?? 'FFFFFF'],
                ['text' => (string) $level['number'], 'align' => 'ctr', 'bold' => true, 'size' => 16],
            ];
        }
        $rows[] = [__('Above appetite', 'grcmanager'), ['text' => (string) $risks['above_appetite'], 'align' => 'ctr']];
        $rows[] = [__('Above tolerance', 'grcmanager'),
            ['text' => (string) $risks['above_tolerance'], 'align' => 'ctr']];
        $rows[] = [__('Without treatment plan', 'grcmanager'),
            ['text' => (string) $risks['without_plan'], 'align' => 'ctr']];
        $slide->table(
            PptxWriter::inch(8.7),
            PptxWriter::inch(1.6),
            [PptxWriter::inch(2.6), PptxWriter::inch(1.53)],
            $rows,
            PptxWriter::inch(0.5),
            12
        );
    }

    /**
     * Risques ouverts par probabilité et impact, dans les entités de la session (même périmètre que
     * la rubrique des risques du dossier).
     *
     * @return array<string, array<string, int>>
     */
    private static function heatmapCounts(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['probability', 'impact'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => array_merge(
                    ['status' => RiskCommitteeReport::OPEN_STATUSES],
                    EntityPerimeter::criteria(Risk::getTable())
                ),
            ]) as $row
        ) {
            $probability = (string) $row['probability'];
            $impact = (string) $row['impact'];
            $counts[$probability][$impact] = ($counts[$probability][$impact] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Actions en retard : celles des revues précédentes et celles du plan de traitement des risques.
     *
     * @param array<string, array<string, mixed>|null> $sections
     */
    private static function overdueSlides(DeckLayout $layout, array $sections, string $period): void
    {
        $notes = [];
        $rows = [];
        $previous = $sections['previous_actions'] ?? null;
        if (is_array($previous)) {
            $notes[] = sprintf(
                __('%d overdue action(s) from previous reviews', 'grcmanager'),
                (int) $previous['summary']['overdue']
            );
            foreach ($previous['actions'] as $action) {
                if (!$action['overdue']) {
                    continue;
                }
                $rows[] = [
                    ManagementReview::getTypeName(1) . ' : ' . $action['review_title'],
                    RiskCommitteeDeck::shorten((string) $action['description']),
                    (string) ($action['user'] ?: '-'),
                    ['text' => (string) $action['due_label'], 'align' => 'ctr', 'color' => 'A61E1E', 'bold' => true],
                ];
            }
        }
        if (is_array($sections['nonconformities'] ?? null)) {
            $notes[] = sprintf(
                __('%d overdue corrective action(s)', 'grcmanager'),
                (int) $sections['nonconformities']['overdue']
            );
            $ineffective = (int) ($sections['nonconformities']['ineffective'] ?? 0);
            $notes[] = sprintf(
                _n(
                    '%d check found the actions not effective',
                    '%d checks found the actions not effective',
                    $ineffective,
                    'grcmanager'
                ),
                $ineffective
            );
        }
        $risks = $sections['risks'] ?? null;
        if (is_array($risks) && RiskTreatmentAction::canView()) {
            $notes[] = sprintf(
                __('%d overdue risk treatment action(s)', 'grcmanager'),
                (int) $risks['overdue_actions']
            );
            $listed = RiskCommitteeDeck::overdueActions(
                EntityPerimeter::criteria(RiskTreatmentAction::getTable()),
                date('Y-m-d')
            );
            foreach ($listed as $action) {
                $rows[] = [
                    Risk::getTypeName(1) . ' : ' . $action['risk'],
                    $action['description'],
                    $action['owner'],
                    ['text' => $action['due'], 'align' => 'ctr', 'color' => 'A61E1E', 'bold' => true],
                ];
            }
            if ((int) $risks['overdue_actions'] > count($listed)) {
                $notes[] = sprintf(__('The %d oldest are listed below.', 'grcmanager'), count($listed));
            }
        }
        $layout->tableSlides(
            __('Overdue actions', 'grcmanager'),
            $period,
            [__('Origin', 'grcmanager'), __('Action', 'grcmanager'), __('Owner', 'grcmanager'),
                ['text' => __('Due date', 'grcmanager'), 'align' => 'ctr']],
            $rows,
            [3.2, 4.8, 2.3, 1.6],
            __('No overdue action.', 'grcmanager'),
            $notes
        );
    }

    /**
     * Points qui appellent une décision de la direction, déduits des chiffres, puis les décisions
     * déjà notées sur la revue.
     *
     * @param array<string, array<string, mixed>|null> $sections
     * @return list<string|array<string, mixed>>
     */
    public static function decisions(array $sections, string $recorded): array
    {
        $items = [];
        $risks = $sections['risks'] ?? null;
        if (is_array($risks)) {
            if ((int) $risks['above_appetite'] > 0) {
                $items[] = sprintf(
                    __('Decide on the treatment or the acceptance of %d risk(s) above appetite.', 'grcmanager'),
                    (int) $risks['above_appetite']
                );
            }
            if ((int) $risks['without_plan'] > 0) {
                $items[] = sprintf(
                    __('Assign a treatment plan to %d risk(s).', 'grcmanager'),
                    (int) $risks['without_plan']
                );
            }
        }
        $overdue = (int) ($sections['previous_actions']['summary']['overdue'] ?? 0)
            + (int) ($sections['nonconformities']['overdue'] ?? 0)
            + (int) ($risks['overdue_actions'] ?? 0);
        if ($overdue > 0) {
            $items[] = sprintf(__('Re-plan or reassign %d overdue action(s).', 'grcmanager'), $overdue);
        }
        $kri = $sections['measurement']['kri'] ?? null;
        $red = is_array($kri) ? self::kriCount($kri, KriRules::RED) : 0;
        if ($red > 0) {
            $items[] = sprintf(__('Decide on the response to %d indicator(s) in red.', 'grcmanager'), $red);
        }
        if (is_array($sections['objectives'] ?? null)) {
            $late = count(array_filter(
                $sections['objectives']['objectives'],
                static fn (array $o): bool => in_array($o['status'], ['at_risk', 'missed'], true)
            ));
            if ($late > 0) {
                $items[] = sprintf(__('Adjust %d objective(s) at risk or missed.', 'grcmanager'), $late);
            }
        }
        if (!empty($sections['soa']['approved']['changed'])) {
            $items[] = __('Approve the Statement of Applicability, changed since its last approval.', 'grcmanager');
        }
        if ((int) ($sections['improvement']['consistency']['gaps'] ?? 0) > 0) {
            $items[] = sprintf(
                __('Have %d consistency gap(s) fixed.', 'grcmanager'),
                (int) $sections['improvement']['consistency']['gaps']
            );
        }
        if ($items === []) {
            $items[] = __('The figures of this report call for no particular decision.', 'grcmanager');
        }
        $lines = Rules::decisionLines($recorded);
        if ($lines !== []) {
            $items[] = ['text' => __('Decisions already recorded on this review', 'grcmanager'),
                'bullet' => false, 'bold' => true];
            foreach (array_slice($lines, 0, 6) as $line) {
                $items[] = RiskCommitteeDeck::shorten($line);
            }
        }

        return $items;
    }

    /**
     * Nombre de KRI d'un statut dans la carte « KRI par statut » (libellés traduits).
     *
     * @param array<mixed> $rows
     */
    private static function kriCount(array $rows, string $status): int
    {
        $label = RiskIndicator::getStatuses()[$status] ?? $status;
        foreach ($rows as $row) {
            if (is_array($row) && ($row['label'] ?? null) === $label) {
                return (int) ($row['number'] ?? 0);
            }
        }

        return 0;
    }
}
