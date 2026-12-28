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

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcCatalog;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcRules;
use Html;

/**
 * Issue #1885 : exigences du CMMC (32 CFR partie 170), niveau 1 ou 2, avec le score du niveau 2 calculé
 * selon la méthode du règlement (CmmcRules). Fonctionnement et droits : UsFederalRegister.
 */
final class CmmcRegister extends UsFederalRegister
{
    public static function framework(): string
    {
        return FrameworkSelection::CMMC;
    }

    public static function getTypeName($nb = 0)
    {
        return __('CMMC requirements', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-star';
    }

    protected static function page(): string
    {
        return 'cmmcregister';
    }

    public static function items(): array
    {
        $items = [];
        foreach (CmmcCatalog::requirements(UsFederalConfig::level()) as $code => $row) {
            $items[$code] = $row + ['title' => CmmcTitles::title($code, $row['source']), 'text' => ''];
        }

        return $items;
    }

    /** « Partiel » n'est proposé que pour les exigences où le règlement le reconnaît. */
    public static function statuses(string $code): array
    {
        return array_filter(
            parent::statuses($code),
            static fn (string $status): bool => $code === '' || CmmcRules::allows($code, $status),
            ARRAY_FILTER_USE_KEY
        );
    }

    /** @return array<int, string> */
    public static function levelLabels(): array
    {
        return [
            CmmcCatalog::LEVEL_1 => __('Level 1: federal contract information (FCI), 15 requirements', 'grcmanager'),
            CmmcCatalog::LEVEL_2 => __(
                'Level 2: controlled unclassified information (CUI), 110 requirements of NIST SP 800-171 Rev. 2',
                'grcmanager'
            ),
        ];
    }

    protected static function specific(array $stored): array
    {
        $level = UsFederalConfig::level();
        $phase = CmmcCatalog::phase(date('Y-m-d'));

        return ['cmmc' => CmmcRules::summary($level, $stored) + [
            'name'          => self::levelLabels()[$level],
            'closeout_days' => CmmcRules::CLOSEOUT_DAYS,
            'phase'         => $phase,
            'phase_start'   => $phase > 0 ? (string) Html::convDate(CmmcCatalog::PHASES[$phase]) : '',
            'next_start'    => isset(CmmcCatalog::PHASES[$phase + 1])
                ? (string) Html::convDate(CmmcCatalog::PHASES[$phase + 1]) : '',
            'rule_url'      => CmmcCatalog::RULE_URL,
            'clause_url'    => CmmcCatalog::CLAUSE_URL,
        ]];
    }
}
