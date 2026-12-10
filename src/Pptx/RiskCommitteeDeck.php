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

use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use Html;
use Session;

/**
 * Issue #1451 : rapport au comité des risques en PowerPoint. Mêmes données et mêmes droits que le
 * PDF (RiskCommitteeReport::report(), déjà réduit à ce que la personne connectée peut voir) : page
 * de titre, indicateurs (chiffres clés et KRI), carte des risques de chaque registre, actions en
 * retard et décisions attendues du comité.
 */
final class RiskCommitteeDeck
{
    /** Actions en retard listées au plus (au-delà, le nombre total est donné). */
    public const MAX_ACTIONS = 27;

    /**
     * @param array<string, mixed> $report résultat de RiskCommitteeReport::report()
     * @param list<array<string, string>>|null $overdue actions en retard (overdueActions()), null : non listées
     */
    public static function build(array $report, ?array $overdue): PptxWriter
    {
        $title = RiskCommitteeReport::getTypeName();
        $writer = new PptxWriter(
            $title . ' - ' . (string) $report['quarter_label'],
            getUserName((int) Session::getLoginUserID()),
            PptxWriter::language((string) ($_SESSION['glpilanguage'] ?? 'en_GB'))
        );
        $layout = new DeckLayout(
            $writer,
            $title . ' - ' . (string) $report['quarter_label'] . ' - ' . (string) $report['entity'],
            __('(%1$d of %2$d)', 'grcmanager')
        );

        $lines = [
            sprintf(__('Perimeter: %s', 'grcmanager'), (string) $report['entity']),
            __('Situation on', 'grcmanager') . ' : ' . ((string) $report['current_date'] ?: '-'),
            __('Compared with', 'grcmanager') . ' : ' . (!empty($report['has_previous'])
                ? $report['previous_label'] . ' (' . $report['previous_date'] . ')'
                : __('No snapshot of the previous quarter: no comparison.', 'grcmanager')),
            sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s'))),
        ];
        $layout->titleSlide($title, (string) $report['quarter_label'], $lines);

        self::indicators($layout, $report);
        foreach (self::registers($report) as [$registerTitle, $data]) {
            $slide = $layout->contentSlide(
                __('Risk map', 'grcmanager') . ' : ' . $registerTitle,
                __('Open risks by probability and impact.', 'grcmanager')
            );
            $layout->heatmap(
                $slide,
                __('Probability', 'grcmanager') . ' \\ ' . __('Impact', 'grcmanager'),
                (array) $report['probabilities'],
                (array) $report['impacts'],
                (array) $data['heatmap']
            );
            self::levelTable($slide, $report, $data);
        }
        self::overdueSlide($layout, $report, $overdue);
        $slide = $layout->contentSlide(__('Decisions expected from the committee', 'grcmanager'));
        $layout->bullets($slide, self::decisions($report));

        return $writer;
    }

    /**
     * Registres lisibles : [titre, données].
     *
     * @param array<string, mixed> $report
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private static function registers(array $report): array
    {
        $registers = [];
        if (is_array($report['risks'] ?? null)) {
            $registers[] = [__('Information security risks', 'grcmanager'), $report['risks']];
        }
        if (is_array($report['supplier_risks'] ?? null)) {
            $registers[] = [__('Supplier risks', 'grcmanager'), $report['supplier_risks']];
        }

        return $registers;
    }

    /**
     * @param array<string, mixed> $report
     */
    private static function indicators(DeckLayout $layout, array $report): void
    {
        $tiles = [];
        foreach (self::registers($report) as [$registerTitle, $data]) {
            $tiles[] = [
                'label' => __('Open risks', 'grcmanager'),
                'value' => (string) $data['open']['value'],
                'tone'  => 'secondary',
                'hint'  => $registerTitle . self::deltaText($data['open'], $report),
            ];
            $severe = self::severe($data);
            $tiles[] = [
                'label' => __('High or critical risks', 'grcmanager'),
                'value' => (string) $severe,
                'tone'  => DeckLayout::badWhenPositive($severe),
                'hint'  => $registerTitle,
            ];
        }
        if (isset($report['risks']['overdue_actions'])) {
            $overdue = (int) $report['risks']['overdue_actions']['value'];
            $tiles[] = [
                'label' => __('Overdue risk treatment actions', 'grcmanager'),
                'value' => (string) $overdue,
                'tone'  => DeckLayout::badWhenPositive($overdue),
                'hint'  => trim(self::deltaText($report['risks']['overdue_actions'], $report), ' ()'),
            ];
        }
        if (is_array($report['kris'] ?? null)) {
            $counts = self::kriCounts($report['kris']);
            $tiles[] = [
                'label' => __('Indicators in red', 'grcmanager'),
                'value' => (string) $counts[KriRules::RED],
                'tone'  => DeckLayout::badWhenPositive($counts[KriRules::RED]),
                'hint'  => sprintf(__('%d indicator(s) in total', 'grcmanager'), count($report['kris'])),
            ];
            $tiles[] = [
                'label' => __('Indicators in orange', 'grcmanager'),
                'value' => (string) $counts[KriRules::ORANGE],
                'tone'  => DeckLayout::badWhenPositive($counts[KriRules::ORANGE], 'warning'),
            ];
        }
        $slide = $layout->contentSlide(__('Key figures', 'grcmanager'), (string) $report['quarter_label']);
        if ($tiles === []) {
            $layout->bullets($slide, [__('No register of this report is readable with your rights.', 'grcmanager')]);
        } else {
            $layout->tiles($slide, array_slice($tiles, 0, 8));
        }

        if (!is_array($report['kris'] ?? null)) {
            return;
        }
        $rows = [];
        foreach ($report['kris'] as $kri) {
            $status = (string) ($kri['status']['class'] ?? '');
            $tone = str_contains($status, 'red') ? 'danger' : (str_contains($status, 'orange') ? 'warning'
                : (str_contains($status, 'green') ? 'success' : 'secondary'));
            $rows[] = [
                (string) $kri['name'],
                ['text' => self::value($kri['value'], (string) $kri['unit']), 'align' => 'r'],
                ['text' => (string) ($kri['status']['label'] ?? ''), 'bold' => true,
                    'fill' => DeckLayout::TONES[$tone][0], 'color' => DeckLayout::TONES[$tone][1]],
                ['text' => self::value($kri['previous_value'], (string) $kri['unit'])
                    . (is_array($kri['previous_status'] ?? null) ? ' (' . $kri['previous_status']['label'] . ')' : ''),
                    'align' => 'r'],
                ['text' => self::delta($kri), 'align' => 'ctr', 'bold' => true,
                    'color' => !empty($kri['worse']) ? 'A61E1E' : ($kri['trend'] === 'none' || $kri['trend'] === 'same'
                        ? DeckLayout::MUTED : '1E7A3A')],
            ];
        }
        $layout->tableSlides(
            __('Risk indicators (KRI)', 'grcmanager'),
            (string) $report['quarter_label'],
            [__('Name'), $report['quarter_label'], __('Status', 'grcmanager'), $report['previous_label'],
                __('Since the previous quarter', 'grcmanager')],
            $rows,
            [4.2, 1.6, 1.8, 2.4, 1.6],
            __('No active indicator in this perimeter.', 'grcmanager')
        );
    }

    /**
     * Tableau des risques ouverts par niveau, à droite de la carte.
     *
     * @param array<string, mixed> $report
     * @param array<string, mixed> $data
     */
    private static function levelTable(PptxSlide $slide, array $report, array $data): void
    {
        $rows = [[__('Level', 'grcmanager'), ['text' => (string) $report['quarter_label'], 'align' => 'ctr'],
            ['text' => __('Since the previous quarter', 'grcmanager'), 'align' => 'ctr']]];
        foreach ((array) $data['by_level'] as $level) {
            $rows[] = [
                ['text' => (string) $level['label'], 'bold' => true,
                    'fill' => DeckLayout::LEVEL_FILLS[$level['key']] ?? 'FFFFFF'],
                ['text' => (string) $level['value'], 'align' => 'ctr', 'size' => 16, 'bold' => true],
                ['text' => self::delta($level), 'align' => 'ctr'],
            ];
        }
        $rows[] = [__('Open risks', 'grcmanager'),
            ['text' => (string) $data['open']['value'], 'align' => 'ctr', 'bold' => true],
            ['text' => self::delta($data['open']), 'align' => 'ctr']];
        $rows[] = [__('Identified during the quarter', 'grcmanager'),
            ['text' => (string) $data['identified'], 'align' => 'ctr'], ''];
        $slide->table(
            PptxWriter::inch(8.7),
            PptxWriter::inch(1.6),
            [PptxWriter::inch(1.9), PptxWriter::inch(0.95), PptxWriter::inch(1.28)],
            $rows,
            PptxWriter::inch(0.55),
            11
        );
    }

    /**
     * @param array<string, mixed> $report
     * @param list<array<string, string>>|null $overdue
     */
    private static function overdueSlide(DeckLayout $layout, array $report, ?array $overdue): void
    {
        $title = __('Overdue actions', 'grcmanager');
        if (!isset($report['risks']['overdue_actions'])) {
            $slide = $layout->contentSlide($title);
            $layout->bullets($slide, [__('You cannot read the risk treatment plan.', 'grcmanager')]);

            return;
        }
        $count = (int) $report['risks']['overdue_actions']['value'];
        $notes = [sprintf(__('%d overdue risk treatment action(s)', 'grcmanager'), $count)
            . self::deltaText($report['risks']['overdue_actions'], $report)];
        if ($overdue === null) {
            // Trimestre passé : seul le nombre relevé ce jour-là est connu.
            $slide = $layout->contentSlide($title, (string) $report['quarter_label']);
            $layout->bullets($slide, array_merge($notes, [
                __('Past quarter: the list of actions is only available for the current quarter.', 'grcmanager'),
            ]));

            return;
        }
        if ($count > count($overdue)) {
            $notes[] = sprintf(__('The %d oldest are listed below.', 'grcmanager'), count($overdue));
        }
        $rows = [];
        foreach ($overdue as $action) {
            $rows[] = [$action['risk'], $action['description'], $action['owner'],
                ['text' => $action['due'], 'align' => 'ctr', 'color' => 'A61E1E', 'bold' => true]];
        }
        $layout->tableSlides(
            $title,
            (string) $report['quarter_label'],
            [Risk::getTypeName(1), __('Action', 'grcmanager'), __('Owner', 'grcmanager'),
                ['text' => __('Due date', 'grcmanager'), 'align' => 'ctr']],
            $rows,
            [3.0, 5.0, 2.3, 1.6],
            __('No overdue action.', 'grcmanager'),
            $notes
        );
    }

    /**
     * Décisions attendues du comité, déduites des chiffres (rien n'est décidé à sa place).
     *
     * @param array<string, mixed> $report
     * @return list<string>
     */
    public static function decisions(array $report): array
    {
        $items = [];
        if (is_array($report['kris'] ?? null)) {
            $red = self::kriCounts($report['kris'])[KriRules::RED];
            if ($red > 0) {
                $items[] = sprintf(__('Decide on the response to %d indicator(s) in red.', 'grcmanager'), $red);
            }
            $worse = count(array_filter($report['kris'], static fn (array $k): bool => !empty($k['worse'])));
            if ($worse > 0) {
                $items[] = sprintf(
                    __('Review %d indicator(s) that got worse since the previous quarter.', 'grcmanager'),
                    $worse
                );
            }
        }
        foreach (self::registers($report) as [$registerTitle, $data]) {
            $severe = self::severe($data);
            if ($severe > 0) {
                $items[] = sprintf(
                    __('%1$s: confirm the treatment or the acceptance of %2$d high or critical risk(s).', 'grcmanager'),
                    $registerTitle,
                    $severe
                );
            }
            if (($data['open']['trend'] ?? '') === 'up') {
                $items[] = sprintf(
                    __('%1$s: %2$d more open risk(s) than the previous quarter.', 'grcmanager'),
                    $registerTitle,
                    (int) $data['open']['delta']
                );
            }
        }
        $overdue = (int) ($report['risks']['overdue_actions']['value'] ?? 0);
        if ($overdue > 0) {
            $items[] = sprintf(
                __('Re-plan or reassign %d overdue risk treatment action(s).', 'grcmanager'),
                $overdue
            );
        }
        if ($items === []) {
            $items[] = __('The figures of this report call for no particular decision.', 'grcmanager');
        }

        return $items;
    }

    /**
     * Actions de traitement en retard d'un périmètre (critères sur les entités), les plus anciennes
     * d'abord.
     *
     * @param array<mixed> $scope critères d'entités (['entities_id' => [...]] ou EntityPerimeter::criteria())
     * @return list<array{risk: string, description: string, owner: string, due: string}>
     */
    public static function overdueActions(array $scope, string $today): array
    {
        global $DB;

        $actions = [];
        $risk = new Risk();
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_risks_id', 'description', 'users_id', 'due_date'],
                'FROM'   => RiskTreatmentAction::getTable(),
                'WHERE'  => array_merge([
                    ['NOT' => ['status' => 'done']],
                    ['NOT' => ['due_date' => null]],
                    ['due_date' => ['<', $today]],
                ], $scope),
                'ORDER'  => ['due_date ASC', 'id ASC'],
                'LIMIT'  => self::MAX_ACTIONS,
            ]) as $row
        ) {
            $actions[] = [
                'risk'        => $risk->getFromDB((int) $row['plugin_grcmanager_risks_id'])
                    ? (string) $risk->fields['title'] : '',
                'description' => self::shorten((string) $row['description']),
                'owner'       => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '-',
                'due'         => (string) Html::convDate($row['due_date']),
            ];
        }

        return $actions;
    }

    /** Texte d'une cellule, sans balises, raccourci. */
    public static function shorten(string $text, int $length = 140): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function severe(array $data): int
    {
        $severe = 0;
        foreach ((array) $data['by_level'] as $level) {
            if (in_array($level['key'], ['high', 'critical'], true)) {
                $severe += (int) $level['value'];
            }
        }

        return $severe;
    }

    /**
     * @param list<array<string, mixed>> $kris
     * @return array<string, int>
     */
    private static function kriCounts(array $kris): array
    {
        $counts = [KriRules::RED => 0, KriRules::ORANGE => 0];
        foreach ($kris as $kri) {
            $class = (string) ($kri['status']['class'] ?? '');
            if (str_contains($class, 'red')) {
                $counts[KriRules::RED]++;
            } elseif (str_contains($class, 'orange')) {
                $counts[KriRules::ORANGE]++;
            }
        }

        return $counts;
    }

    private static function value(mixed $value, string $unit): string
    {
        if ($value === null || !is_numeric($value)) {
            return '-';
        }

        return trim(Html::formatNumber((float) $value, false, (float) $value == (int) $value ? 0 : 2) . ' ' . $unit);
    }

    /**
     * Écart avec le trimestre précédent : « - », « = » ou « +n ».
     *
     * @param array<string, mixed> $row
     */
    private static function delta(array $row): string
    {
        return match ($row['trend'] ?? 'none') {
            'none'  => '-',
            'same'  => '=',
            default => ((float) $row['delta'] > 0 ? '+' : '') . (string) ($row['delta'] + 0),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $report
     */
    private static function deltaText(array $row, array $report): string
    {
        return in_array($row['trend'] ?? 'none', ['up', 'down'], true)
            ? ' (' . self::delta($row) . ' / ' . $report['previous_label'] . ')'
            : '';
    }
}
