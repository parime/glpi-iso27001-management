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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskScoringLabels;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringMethodSettings;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection;
use Html;
use Session;

/**
 * Issue #1904 : méthodes de cotation proposées sur les risques et correspondance de leurs résultats
 * vers la matrice (onglet « Risques », après la validation des modifications de cotation). Les seuils
 * affichés sont ceux de la taille actuelle de la matrice.
 */
final class RiskScoringMethodBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-risk-scoring-method-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 14;
    }

    public static function after(): string
    {
        return 'RiskResidualSuggestion';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_risk_scoring_method.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    /** Nombre de niveaux de l'axe d'une correspondance, pour la taille actuelle de la matrice. */
    private static function levels(string $key): int
    {
        $size = RiskMatrixConfig::size();

        return (ScoringProjection::SCALES[$key]['axis'] ?? 'probability') === 'impact'
            ? RiskScale::impactLevels($size) : RiskScale::probabilityLevels($size);
    }

    public static function data(): array
    {
        $scales = [];
        foreach (RiskScoringLabels::scales() as $key => $label) {
            $scale = ScoringProjection::SCALES[$key];
            $names = array_values($scale['axis'] === 'impact' ? Risk::getImpacts() : Risk::getProbabilities());
            $thresholds = [];
            foreach (ScoringMethodSettings::mapping($key, self::levels($key)) as $index => $value) {
                $thresholds[] = ['level' => $names[$index + 1] ?? '', 'value' => $value];
            }
            $scales[$key] = [
                'label' => $label, 'first' => $names[0] ?? '', 'min' => $scale['min'], 'max' => $scale['max'],
                'thresholds' => $thresholds,
            ];
        }
        $states = [];
        $ranks = ScoringMethodSettings::mapping(ScoringProjection::THREAT, self::levels(ScoringProjection::THREAT));
        foreach (array_values(RiskScoringLabels::threats()) as $index => $label) {
            $states[] = ['label' => $label, 'rank' => $ranks[$index]];
        }

        return [
            'risk_scoring_method' => [
                'methods'    => RiskScoringLabels::methods(),
                'enabled'    => ScoringMethodSettings::methods(),
                'scales'     => $scales,
                'threat_key' => ScoringProjection::THREAT,
                'states'     => $states,
                'levels'     => array_values(Risk::getProbabilities()),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_risk_scoring_method'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $posted = is_array($_POST['risk_scoring_mapping'] ?? null) ? $_POST['risk_scoring_mapping'] : [];
        $mappings = [];
        $invalid = [];
        foreach (array_keys(RiskScoringLabels::scales() + [ScoringProjection::THREAT => '']) as $key) {
            $levels = self::levels($key);
            $values = !empty($_POST['risk_scoring_reset'])
                ? ScoringProjection::defaults($key, $levels)
                : ScoringProjection::validate($key, $levels, $posted[$key] ?? null);
            if ($values === null) {
                $invalid[] = RiskScoringLabels::scales()[$key] ?? __('CVSS: likelihood', 'grcmanager');
                continue;
            }
            $mappings[$key] = ['levels' => $levels, 'values' => $values];
        }
        $methods = $_POST['risk_scoring_methods'] ?? [];
        ScoringMethodSettings::save(is_array($methods) ? $methods : [], $mappings);
        if ($invalid !== []) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Values not saved, they must increase and stay within the scale: %s', 'grcmanager'),
                implode(', ', $invalid)
            )), false, ERROR);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Rating method settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
