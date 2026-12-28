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

use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\AiDatasetBase;
use GlpiPlugin\Grcmanager\Install\AiResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceLists as Lists;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use GlpiPlugin\Grcmanager\Traits\AiResourceRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\DocumentLogTabsTrait;
use Supplier;
use User;

/**
 * Issue #1892 : jeu de données utilisé par un ou plusieurs systèmes d'IA : provenance, version, contrôles de
 * qualité et recherche de biais. Avec des données personnelles, il renvoie au traitement du registre RGPD,
 * qui porte la base légale : rien n'est ressaisi, et rien n'en est montré sans le droit de le lire.
 */
class AiDataset extends AiDatasetBase
{
    use AiResourceRegisterTrait;
    use DocumentLogTabsTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    private const PROCESSING_FK = 'plugin_grcmanager_processingactivities_id';

    public static function getTable($classname = null)
    {
        return Tables::DATASETS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('AI dataset', 'AI datasets', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-database';
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->noteChangedLinks((bool) $history);
    }

    /** @return array<string, string> */
    public static function personalLabels(): array
    {
        return [
            Rules::PERSONAL_UNKNOWN => __('Not stated yet', 'grcmanager'),
            Rules::PERSONAL_YES     => __('Yes'),
            Rules::PERSONAL_NO      => __('No'),
        ];
    }

    /** @return array<string, string> */
    public static function gapLabels(): array
    {
        return [
            Rules::GAP_NO_PROVENANCE    => __('Provenance not described', 'grcmanager'),
            Rules::GAP_PERSONAL_UNKNOWN => __('Personal data: not stated', 'grcmanager'),
            Rules::GAP_NO_PROCESSING    => __('Personal data without a processing activity', 'grcmanager'),
            Rules::GAP_NO_QUALITY       => __('No dated quality check', 'grcmanager'),
            Rules::GAP_NO_BIAS          => __('No dated bias check', 'grcmanager'),
        ];
    }

    private static function linkFields(): array
    {
        return [
            'suppliers_id'      => Supplier::class,
            self::PROCESSING_FK => ProcessingActivity::class,
            'users_id_owner'    => User::class,
        ];
    }

    private static function linkLabels(): array
    {
        return [
            'suppliers_id'      => Supplier::getTypeName(1),
            self::PROCESSING_FK => __('Processing activity (GDPR)', 'grcmanager'),
        ];
    }

    private static function choicesByField(): array
    {
        return ['personal_data' => self::personalLabels(), 'origin' => Lists::choices(Lists::ORIGINS)];
    }

    private function cleanInput(array $input): array
    {
        if (array_key_exists('version', $input)) {
            $input['version'] = Rules::text($input['version'], 100);
        }
        if (array_key_exists('origin', $input)) {
            $input['origin'] = Lists::choose(
                Lists::ORIGINS,
                $input['origin'],
                (string) ($this->fields['origin'] ?? '')
            );
        }
        if (array_key_exists('personal_data', $input)) {
            $input['personal_data'] = Rules::choice(
                $input['personal_data'],
                Rules::PERSONAL,
                Rules::PERSONAL_UNKNOWN
            );
        }
        foreach (['quality_date', 'bias_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]) ?? 'NULL';
            }
        }

        return $input;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $shown = $this->shownLinks();
        $processingId = (int) ($this->fields[self::PROCESSING_FK] ?? 0);
        $processing = $shown[self::PROCESSING_FK] ? ProcessingActivity::getById($processingId) : false;
        TemplateRenderer::getInstance()->display('@grcmanager/ai_dataset_form.html.twig', [
            'item'             => $this,
            'params'           => $options,
            'shown'            => $shown,
            'origins'          => ['' => Dropdown::EMPTY_VALUE]
                + Lists::choices(Lists::ORIGINS, (string) ($this->fields['origin'] ?? '')),
            'personal'         => self::personalLabels(),
            'gaps'             => $this->isNewItem() ? [] : self::gapTexts([$this->fields])[(int) $this->getID()],
            'processing'       => $shown[self::PROCESSING_FK] ? self::processingChoices($processing) : [],
            'processing_url'   => $processing instanceof ProcessingActivity
                ? ProcessingActivity::getFormURLWithID($processingId) : '',
            'processing_name'  => $processing instanceof ProcessingActivity
                ? (string) $processing->fields['name'] : '',
            'processing_basis' => $processing instanceof ProcessingActivity
                ? ProcessingActivity::getLegalBases()[(string) $processing->fields['legal_basis']] ?? '' : '',
        ]);
        $this->showUsedBy();

        return true;
    }

    /**
     * Traitements des entités de la session, avec celui déjà lié (dont le droit de lecture est vérifié).
     *
     * @return array<int, string>
     */
    private static function processingChoices(ProcessingActivity|false $current): array
    {
        global $DB;

        $table = ProcessingActivity::getTable();
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $table,
                'WHERE'  => array_merge(['is_deleted' => 0], EntityPerimeter::criteria($table)),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $current === false ? $choices : $choices + [
            (int) $current->getID() => (string) $current->fields['name'],
        ];
    }

    /**
     * Écarts de chaque jeu de données ; un traitement supprimé ou à la corbeille ne compte pas comme lié.
     *
     * @param array<array<string, mixed>> $datasets
     * @return array<int, list<string>> id => codes
     */
    public static function gapsOf(array $datasets): array
    {
        global $DB;

        $wanted = array_values(array_unique(array_filter(
            array_map(static fn (array $row): int => (int) $row[self::PROCESSING_FK], $datasets)
        )));
        $existing = [];
        if ($wanted !== []) {
            foreach (
                $DB->request([
                    'SELECT' => 'id',
                    'FROM'   => ProcessingActivity::getTable(),
                    'WHERE'  => ['id' => $wanted, 'is_deleted' => 0],
                ]) as $row
            ) {
                $existing[(int) $row['id']] = true;
            }
        }
        $gaps = [];
        foreach ($datasets as $row) {
            $gaps[(int) $row['id']] = Rules::datasetGaps($row, isset($existing[(int) $row[self::PROCESSING_FK]]));
        }

        return $gaps;
    }

    /**
     * @param array<array<string, mixed>> $datasets
     * @return array<int, list<string>> id => libellés
     */
    public static function gapTexts(array $datasets): array
    {
        $labels = self::gapLabels();

        return array_map(
            static fn (array $gaps): array => array_map(static fn (string $gap): string => $labels[$gap], $gaps),
            self::gapsOf($datasets)
        );
    }

    public function rawSearchOptions()
    {
        return [
            ...self::commonColumns(),
            self::column(6, 'version', __('Version'), 'string'),
            self::column(7, 'origin', __('Origin', 'grcmanager'), 'specific'),
            self::column(8, 'personal_data', __('Contains personal data', 'grcmanager'), 'specific'),
            self::column(9, 'provenance', __('Provenance', 'grcmanager'), 'text'),
            self::column(10, 'quality_date', __('Last quality check', 'grcmanager'), 'date'),
            self::column(11, 'bias_date', __('Last bias check', 'grcmanager'), 'date'),
            self::column(12, 'quality_checks', __('Quality checks done', 'grcmanager'), 'text'),
            self::column(13, 'bias_checks', __('Bias checks done', 'grcmanager'), 'text'),
        ];
    }

    /** En-tête du registre : jeux de données à compléter. */
    public static function showOverview(): void
    {
        $datasets = self::rowsOf();
        $rows = [];
        foreach (array_filter(self::gapTexts($datasets)) as $id => $texts) {
            $rows[] = [
                'label'  => (string) $datasets[$id]['name'],
                'url'    => self::getFormURLWithID($id),
                'badges' => array_map(static fn (string $text): array => [
                    'label' => $text, 'class' => 'bg-warning-subtle text-warning-emphasis', 'icon' => 'ti-alert-circle',
                ], $texts),
            ];
        }
        $personal = count(array_filter(
            $datasets,
            static fn (array $row): bool => $row['personal_data'] === Rules::PERSONAL_YES
        ));
        TemplateRenderer::getInstance()->display('@grcmanager/ai_resource_overview.html.twig', [
            'id'         => 'grc-ai-dataset-overview',
            'title'      => __('Datasets to complete', 'grcmanager'),
            'icon'       => self::getIcon(),
            'counts'     => [
                sprintf(__('Datasets: %d', 'grcmanager'), count($datasets)),
                sprintf(__('With personal data: %d', 'grcmanager'), $personal),
            ],
            'rows'       => $rows,
            'empty'      => __('Every dataset is documented and checked.', 'grcmanager'),
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL(),
            'add_label'  => __('Add a dataset', 'grcmanager'),
        ]);
    }

    /**
     * Contrôle de cohérence : jeux de données personnelles sans traitement lié ; null sans le droit du registre.
     *
     * @return array{rows: array<int, array<string, mixed>>, details: array<int, string>}|null
     */
    public static function processingCheck(): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $rows = self::rowsOf(['personal_data' => Rules::PERSONAL_YES]);
        $details = [];
        foreach (self::gapsOf($rows) as $id => $gaps) {
            if (in_array(Rules::GAP_NO_PROCESSING, $gaps, true)) {
                $details[$id] = self::gapLabels()[Rules::GAP_NO_PROCESSING];
            }
        }

        return ['rows' => $rows, 'details' => $details];
    }
}
