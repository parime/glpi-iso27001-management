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
use GlpiPlugin\Grcmanager\Services\Risk\LossCriteriaConfig;
use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules;
use Html;
use Session;

/**
 * Issue #1183 : critères quantitatifs de l'historique des pertes (onglet « Risques ») : borne
 * financière de chaque niveau d'impact (critères d'impact économique) et borne de fréquence
 * annuelle de chaque niveau de probabilité. Réglages seulement : la base des événements est dans
 * le menu Risques.
 */
final class LossCriteriaBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-loss-criteria-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 15;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_loss_criteria.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $criteria = LossCriteriaConfig::load();
        $impacts = Risk::getImpacts();
        $probabilities = Risk::getProbabilities();

        return [
            'loss_amount_rows'    => self::rows($impacts, $criteria['amount']),
            'loss_frequency_rows' => self::rows($probabilities, $criteria['frequency']),
            'loss_window_years'   => LossEventRules::WINDOW_YEARS,
        ];
    }

    /**
     * Une ligne par niveau : sa clé, son libellé et sa borne haute (aucune pour le dernier).
     *
     * @param array<string, string>     $labels
     * @param array<string, float|null> $bounds
     *
     * @return list<array{key: string, label: string, value: string, last: bool}>
     */
    private static function rows(array $labels, array $bounds): array
    {
        $rows = [];
        $keys = array_keys($labels);
        foreach ($keys as $i => $key) {
            $value = $bounds[$key] ?? null;
            $rows[] = [
                'key'   => (string) $key,
                'label' => $labels[$key],
                'value' => $value === null ? '' : (string) $value,
                'last'  => $i === count($keys) - 1,
            ];
        }

        return $rows;
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_loss_criteria'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $amount = $_POST['loss_amount'] ?? [];
        $frequency = $_POST['loss_frequency'] ?? [];
        LossCriteriaConfig::save(is_array($amount) ? $amount : [], is_array($frequency) ? $frequency : []);
        Session::addMessageAfterRedirect(htmlescape(__('Loss history criteria saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
