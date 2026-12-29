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
use GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog;

/**
 * Issue #1885 : mesures du NIST SP 800-53 rév. 5 retenues par la ligne de base choisie, lues dans le
 * catalogue OSCAL que l'administrateur a importé (UsFederalConfig). Textes du NIST en anglais, tels
 * qu'importés. Fonctionnement et droits : UsFederalRegister.
 */
final class Nist80053Register extends UsFederalRegister
{
    public static function framework(): string
    {
        return FrameworkSelection::NIST_80053;
    }

    public static function getTypeName($nb = 0)
    {
        return __('NIST SP 800-53 controls', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-building-bank';
    }

    protected static function page(): string
    {
        return 'nist80053register';
    }

    public static function items(): array
    {
        return UsFederalConfig::selection()['items'];
    }

    /** @return array<string, string> */
    public static function baselineLabels(): array
    {
        return [
            Nist80053Catalog::LOW      => __('LOW: limited harm if the system is compromised', 'grcmanager'),
            Nist80053Catalog::MODERATE => __('MODERATE: serious harm', 'grcmanager'),
            Nist80053Catalog::HIGH     => __('HIGH: severe or catastrophic harm', 'grcmanager'),
            Nist80053Catalog::PROFILE  => __('The OSCAL profile applied to the imported file', 'grcmanager'),
        ];
    }

    protected static function specific(array $stored): array
    {
        $baseline = UsFederalConfig::baseline();

        return ['nist' => [
            'framework'       => UsFederalConfig::framework(),
            'baseline'        => self::baselineLabels()[$baseline],
            'is_profile'      => $baseline === Nist80053Catalog::PROFILE,
            'missing'         => UsFederalConfig::selection()['missing'],
            'publication_url' => Nist80053Catalog::PUBLICATION_URL,
        ]];
    }
}
