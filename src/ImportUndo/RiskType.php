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
use GlpiPlugin\Grcmanager\Navigation\Section\RiskSection;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskRegisterImport;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterSync;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;

/**
 * Risques importés dans le registre. Les anciennes valeurs repassent par Risk::update() : niveau recalculé par la
 * matrice, règles du registre et historique. Les liens vers les mesures et les actifs se remettent aussi.
 */
final class RiskType extends ImportedType
{
    private const CONTROLS = 'glpi_plugin_grcmanager_controls_risks';
    private const ASSETS = 'glpi_plugin_grcmanager_risks_items';
    private const FK = 'plugin_grcmanager_risks_id';

    protected function itemtype(): string
    {
        return Risk::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return self::front('riskimport.php');
    }

    public function menuPage(): string
    {
        return RiskSection::IMPORT;
    }

    /** Champs du fichier, mesures liées (identifiants : un code existe dans la SoA de chaque entité) et actifs liés. */
    public function values(array $ids): array
    {
        global $DB;

        $values = [];
        foreach ($this->rows($ids) as $id => $row) {
            $values[$id] = array_intersect_key($row, array_flip(RiskRegisterSync::FIELDS))
                + ['annex_a' => [], 'assets' => []];
        }
        if ($values === []) {
            return [];
        }
        $where = ['WHERE' => [self::FK => array_keys($values)]];
        foreach ($DB->request(['FROM' => self::CONTROLS] + $where) as $row) {
            $values[(int) $row[self::FK]]['annex_a'][] = (int) $row['plugin_grcmanager_controls_id'];
        }
        foreach ($DB->request(['FROM' => self::ASSETS] + $where) as $row) {
            $values[(int) $row[self::FK]]['assets'][] = $row['itemtype'] . ':' . (int) $row['items_id'];
        }
        foreach (array_keys($values) as $id) {
            sort($values[$id]['annex_a']);
            sort($values[$id]['assets']);
        }

        return $values;
    }

    public function held(array $row, array $current, array $restore, array $touched): array
    {
        $held = [];
        if (isset($restore['assets']) && !$this->linksAreReadable($current['assets'], (array) $restore['assets'])) {
            $held['assets'] = self::HELD_LINK;
        }
        if (isset($restore['annex_a'])) {
            $missing = array_diff((array) $restore['annex_a'], $current['annex_a']);
            if ($missing !== [] && countElementsInTable(Control::getTable(), ['id' => $missing]) < count($missing)) {
                $held['annex_a'] = self::HELD_LINK;
            }
        }
        $fields = array_diff_key($restore, ['assets' => true, 'annex_a' => true]);
        if ($fields === []) {
            return $held;
        }
        // Cotation soumise à validation : elle se change par une demande, depuis la fiche du risque.
        $rating = array_intersect_key($fields, array_flip(RatingApprovalRules::FIELDS));
        if ($rating !== [] && RatingApprovalSettings::isEnabled()) {
            $held += array_fill_keys(array_keys($rating), self::HELD_DECISION);
            $fields = array_diff_key($fields, $rating);
        }
        if ($fields !== [] && $this->needsDecision($row, $fields)) {
            $held += array_fill_keys(array_keys($fields), self::HELD_DECISION);
        }

        return $held;
    }

    /**
     * Le registre refuserait ces valeurs (clôture sans plan de traitement), ou ferait signer l'acceptation du risque
     * par la personne qui annule : cela se décide depuis la fiche.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $fields
     */
    private function needsDecision(array $row, array $fields): bool
    {
        $after = $fields + $row;
        $treatment = (string) $after['treatment'];
        if (
            (string) $after['status'] === 'closed' && TreatmentPlanRules::isTreatmentPlanRelevant($treatment)
            && RiskTreatmentAction::countForRisk((int) $row['id']) === 0
        ) {
            return true;
        }
        $scoring = RiskMatrixConfig::scoring();
        $after['risk_level'] = $scoring->level((string) $after['probability'], (string) $after['impact']);
        $after['residual_level'] = (string) $after['residual_probability'] !== ''
            && (string) $after['residual_impact'] !== ''
            ? $scoring->level((string) $after['residual_probability'], (string) $after['residual_impact']) : '';
        $signed = (int) $row['users_id_acceptance'] > 0 && $row['treatment'] === 'accept'
            && (int) $row['users_id_acceptance'] !== (int) $after['users_id'];

        return !$signed && RiskAppetiteRules::isFormalAcceptance(RiskAppetite::positionForRisk($after), $treatment);
    }

    /**
     * @param list<string> $current
     * @param array<mixed> $old
     */
    private function linksAreReadable(array $current, array $old): bool
    {
        foreach (array_merge(array_diff($current, $old), array_diff($old, $current)) as $key) {
            [$itemtype, $id] = explode(':', (string) $key, 2) + ['', '0'];
            if (!in_array($itemtype, Risk::getLinkableItemtypes(), true) || !is_a($itemtype, CommonDBTM::class, true)) {
                return false;
            }
            $item = new $itemtype(); // nosemgrep
            if (!$item->can((int) $id, READ)) {
                return false;
            }
        }

        return true;
    }

    public function restore(int $id, array $values): bool
    {
        global $DB;

        $fields = array_diff_key($values, ['assets' => true, 'annex_a' => true]);
        if ($fields !== [] && !parent::restore($id, $fields)) {
            return false;
        }
        if (isset($values['annex_a'])) {
            $current = $this->values([$id])[$id]['annex_a'] ?? [];
            $old = array_map('intval', (array) $values['annex_a']);
            $added = array_values(array_diff($current, $old));
            if ($added !== []) {
                $DB->delete(self::CONTROLS, [self::FK => $id, 'plugin_grcmanager_controls_id' => $added]);
            }
            foreach (array_diff($old, $current) as $controlId) {
                $DB->insert(self::CONTROLS, [
                    'plugin_grcmanager_controls_id' => $controlId,
                    self::FK                        => $id,
                    'date_creation'                 => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                ]);
            }
        }
        if (isset($values['assets'])) {
            Risk::syncImportedAssets($id, array_map(static function ($key): array {
                [$itemtype, $itemsId] = explode(':', (string) $key, 2) + ['', '0'];

                return ['itemtype' => $itemtype, 'items_id' => (int) $itemsId];
            }, array_values((array) $values['assets'])));
        }

        return true;
    }

    public function fieldLabel(string $field): string
    {
        return RiskRegisterImport::columnLabels()[$field] ?? '';
    }

    public function fieldValue(string $field, mixed $value): string
    {
        if ($field === 'annex_a') {
            $value = array_column((new ControlType())->rows(array_map('intval', (array) $value)), 'code');
            sort($value);
        }

        return RiskRegisterImport::displayValue($field, $value);
    }
}
