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

namespace GlpiPlugin\Grcmanager\ImportUndo;

use CommonDBTM;
use GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\Install\FrameworkMappingTables;
use GlpiPlugin\Grcmanager\Install\RegulatoryWatchTables;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/**
 * Référentiels personnalisés importés. Un référentiel activé, évalué dans une entité, relié à un autre référentiel, à
 * une preuve ou à un audit depuis son import est gardé, même si c'est par une seule de ses exigences.
 */
final class FrameworkType extends ImportedType
{
    protected function itemtype(): string
    {
        return CustomFramework::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return CustomFrameworkImportBlock::url();
    }

    public function menuPage(): string
    {
        return FrameworkAssessment::class;
    }

    public function linkedLabel(): string
    {
        return __('Enabled, assessed or linked to another item since the import', 'grcmanager');
    }

    public function extraLinks(array $ids): array
    {
        global $DB;

        FrameworkConfig::reset();
        $links = [];
        foreach ($ids as $id) {
            $key = CustomFrameworkCatalog::key($id);
            $links[$id][] = ['enabled', FrameworkConfig::isEnabled($key)];
            foreach (
                [
                    FrameworkMappingTables::TABLE  => ['OR' => [
                        ['source_framework' => $key], ['target_framework' => $key],
                    ]],
                    RegulatoryWatchTables::CHANGES => ['frameworks' => ['LIKE', '%"' . $key . '"%']],
                ] as $table => $where
            ) {
                foreach ($DB->request(['SELECT' => ['id'], 'FROM' => $table, 'WHERE' => $where]) as $row) {
                    $links[$id][] = [$table, (int) $row['id']];
                }
            }
            $requirements = array_map(
                static fn (array $row): int => (int) $row['id'],
                CustomFramework::getRequirements($id)
            );
            foreach (ImportJournal::citations(CustomRequirement::class, $requirements) as $requirement => $cited) {
                $links[$id][] = [$requirement, $cited];
            }
        }

        return $links;
    }

    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'name'        => __('Name'),
            'version'     => __('Version', 'grcmanager'),
            'source'      => __('Source', 'grcmanager'),
            'copyright'   => __('Licence or terms of use', 'grcmanager'),
            'date_import' => __('Last import', 'grcmanager'),
            'users_id'    => __('Imported by', 'grcmanager'),
            default       => '',
        };
    }

    public function fieldValue(string $field, mixed $value): string
    {
        return match ($field) {
            'date_import' => (string) \Html::convDateTime((string) $value),
            'users_id'    => (int) $value > 0 ? (string) getUserName((int) $value) : '',
            default       => parent::fieldValue($field, $value),
        };
    }
}
