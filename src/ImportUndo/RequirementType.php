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
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/** Exigences ajoutées, modifiées ou retirées par la nouvelle version d'un référentiel personnalisé. */
final class RequirementType extends ImportedType
{
    protected function itemtype(): string
    {
        return CustomRequirement::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return (new FrameworkType())->pageUrl($owner);
    }

    public function describe(array $row): array
    {
        return [
            'name' => trim($row['code'] . ' ' . $row['title']),
            'url'  => CustomFramework::getFormURL() . '?id=' . (int) $row['plugin_grcmanager_customframeworks_id'],
        ];
    }

    public function linkedLabel(): string
    {
        return __('Assessed or linked to another item since the import', 'grcmanager');
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        FrameworkConfig::reset();

        return $deleted;
    }

    public function restore(int $id, array $values): bool
    {
        $restored = parent::restore($id, $values);
        FrameworkConfig::reset();

        return $restored;
    }

    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'code'        => __('Code'),
            'theme'       => __('Theme', 'grcmanager'),
            'title'       => _x('label', 'Title', 'grcmanager'),
            'description' => __('Description'),
            'annex_a'     => __('Annex A', 'grcmanager'),
            'levels'      => __('Levels', 'grcmanager'),
            'is_removed'  => __('Removed', 'grcmanager'),
            'rank'        => __('Position in the file', 'grcmanager'),
            default       => '',
        };
    }

    public function fieldValue(string $field, mixed $value): string
    {
        return match ($field) {
            'annex_a'    => implode(', ', CustomFrameworkSync::decodeAnnexA((string) $value)),
            'is_removed' => (int) $value === 1 ? __('Yes') : __('No'),
            default      => parent::fieldValue($field, $value),
        };
    }
}
