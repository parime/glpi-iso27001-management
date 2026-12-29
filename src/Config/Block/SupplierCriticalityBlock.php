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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\SupplierCriticalitySettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules as Rules;
use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierCriticality;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;
use Html;
use Session;

/**
 * Issue #1867 : grille de criticité inhérente des fournisseurs. Onglet « Risques et incidents » : la
 * configuration garde au plus sept onglets (#1114), un onglet « Fournisseurs » les dépasserait.
 */
final class SupplierCriticalityBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-supplier-criticality-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 35;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_supplier_criticality.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $rubric = SupplierCriticalitySettings::load();
        $templates = self::templates();
        foreach ($rubric['tiers'] as $row) {
            // Modèle réglé par un administrateur d'une autre entité, désactivé ou supprimé depuis.
            if ($row['template'] > 0) {
                $templates[$row['template']] ??= '#' . $row['template'];
            }
        }

        return [
            'supplier_criticality' => [
                'rubric'     => $rubric,
                'criteria'   => SupplierCriticality::criterionLabels(),
                'tiers'      => SupplierCriticality::tierInfos(),
                'documents'  => SupplierCertification::documentLabels(),
                'templates'  => $templates,
                'max_weight' => Rules::MAX_WEIGHT,
                'max_months' => Rules::MAX_MONTHS,
            ],
        ];
    }

    /**
     * Modèles de questionnaire actifs des entités de la session.
     *
     * @return array<int, string>
     */
    private static function templates(): array
    {
        $templates = [];
        $criteria = ['is_active' => 1] + getEntitiesRestrictCriteria(
            SupplierQuestionnaireTemplate::getTable(),
            '',
            '',
            true
        );
        foreach ((new SupplierQuestionnaireTemplate())->find($criteria, ['name', 'id']) as $row) {
            $templates[(int) $row['id']] = (string) $row['name'];
        }

        return $templates;
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_supplier_criticality'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $posted = is_array($_POST['supplier_criticality'] ?? null) ? $_POST['supplier_criticality'] : [];
        $current = SupplierCriticalitySettings::load();
        $templates = self::templates();
        foreach (Rules::TIERS as $tier) {
            if (!is_array($posted['tiers'][$tier] ?? null)) {
                continue;
            }
            $template = is_scalar($posted['tiers'][$tier]['template'] ?? null)
                ? (int) $posted['tiers'][$tier]['template'] : 0;
            // Un modèle visible dans la session, ou celui qui était déjà réglé.
            $posted['tiers'][$tier]['template'] = isset($templates[$template])
                || $template === $current['tiers'][$tier]['template'] ? $template : 0;
        }
        if (SupplierCriticalitySettings::save($posted)) {
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        } else {
            Session::addMessageAfterRedirect(
                htmlescape(__(
                    'Settings not saved: the thresholds must decrease from Critical to Medium.',
                    'grcmanager'
                )),
                false,
                ERROR
            );
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
