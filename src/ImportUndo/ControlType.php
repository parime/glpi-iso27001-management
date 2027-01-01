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
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Services\Control\SoaSelectionRules;

/**
 * Mesures de la déclaration d'applicabilité modifiées par un fichier. L'import n'en crée jamais : l'annulation remet
 * seulement les anciennes valeurs.
 */
final class ControlType extends ImportedType
{
    private const COMPENSATING = 'compensating_controls';

    protected function itemtype(): string
    {
        return Control::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return self::front('control.csv.php');
    }

    public function canUndo(?CommonDBTM $owner): bool
    {
        return (bool) Control::canUpdate();
    }

    public function describe(array $row): array
    {
        $code = (string) $row['code'];

        return ['name' => trim($code . ' ' . Control::getControlTitle($code))] + parent::describe($row);
    }

    /** Avec les mesures compensatoires : une mesure redevenue applicable les perd. */
    public function values(array $ids): array
    {
        global $DB;

        $values = array_map(
            static fn (array $row): array => $row + [self::COMPENSATING => []],
            parent::values($ids)
        );
        if ($values !== []) {
            foreach (
                $DB->request([
                    'FROM'  => Control::COMPENSATIONS_TABLE,
                    'WHERE' => ['plugin_grcmanager_controls_id' => array_keys($values)],
                    'ORDER' => ['plugin_grcmanager_controls_id_compensating'],
                ]) as $row
            ) {
                $values[(int) $row['plugin_grcmanager_controls_id']][self::COMPENSATING][]
                    = (int) $row['plugin_grcmanager_controls_id_compensating'];
            }
        }

        return $values;
    }

    /**
     * L'applicabilité, la justification et le détail d'une exclusion vont ensemble (règles de Control) : rien de saisi
     * depuis n'est effacé, et une mesure non applicable garde une justification.
     */
    public function held(array $row, array $current, array $restore, array $touched): array
    {
        $held = [];
        $details = array_merge(SoaSelectionRules::EXCLUSION_FIELDS, [self::COMPENSATING]);
        $excluded = SoaSelectionRules::isExclusion((string) ($restore['applicability'] ?? $current['applicability']));
        $justified = trim((string) ($restore['justification'] ?? $current['justification'])) !== '';
        if ($excluded && !$justified) {
            $held += array_fill_keys(array_keys(array_intersect_key(
                $restore,
                ['applicability' => true, 'justification' => true]
            )), self::HELD_DEPENDENT);
        } elseif (isset($restore['applicability']) && !$excluded) {
            foreach (array_diff($details, array_keys($restore)) as $field) {
                if (!in_array($current[$field] ?? '', ['', null, []], true)) {
                    $held['applicability'] = self::HELD_DEPENDENT;
                }
            }
        }
        if (!isset($restore['applicability']) || isset($held['applicability'])) {
            $held += array_fill_keys(array_intersect($details, array_keys($restore)), self::HELD_DEPENDENT);
        }
        // Revue depuis : la mesure reste marquée comme revue.
        if (isset($restore['is_reviewed']) && ($held !== [] || $touched !== [])) {
            $held['is_reviewed'] = self::HELD_DEPENDENT;
        }

        return $held;
    }

    /** Remettre une ancienne valeur n'est pas une revue de la mesure : is_reviewed ne change que s'il est donné. */
    public function restore(int $id, array $values): bool
    {
        return parent::restore($id, $values + ['_grcmanager_new_soa' => true]);
    }

    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'applicability'         => __('Applicability', 'grcmanager'),
            'implementation_status' => __('Implementation status', 'grcmanager'),
            'justification'         => __('Justification', 'grcmanager'),
            'is_reviewed'           => __('Reviewed', 'grcmanager'),
            'exclusion_category'    => __('Exclusion category', 'grcmanager'),
            'compensating_measures' => __('Compensating measures', 'grcmanager'),
            'residual_risk'         => __('Residual risk', 'grcmanager'),
            self::COMPENSATING      => __('Compensating controls', 'grcmanager'),
            default                 => '',
        };
    }

    public function fieldValue(string $field, mixed $value): string
    {
        return match ($field) {
            'applicability'         => (string) (Control::getApplicabilities()[$value] ?? $value),
            'implementation_status' => (string) (Control::getImplementationStatuses()[$value] ?? $value),
            'exclusion_category'    => (string) (Control::getExclusionCategories()[$value] ?? $value),
            'residual_risk'         => (string) (Control::getResidualRiskLevels()[$value] ?? $value),
            'is_reviewed'           => (int) $value === 1 ? __('Yes') : __('No'),
            self::COMPENSATING      => implode(', ', array_column(
                $this->rows(array_map('intval', (array) $value)),
                'code'
            )),
            default                 => parent::fieldValue($field, $value),
        };
    }
}
