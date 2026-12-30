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

use GlpiPlugin\Grcmanager\Config\FrameworkFamilyBlock;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1053 : guides nationaux ; un seul bloc ANSSI (hygiène, MonServiceSécurisé, ReCyF et, issue
 * #1813, SecNumCloud ; issue #1882, II 901 et RGS).
 * Issue #1872 : BSI C5 (Allemagne), hors du bloc ANSSI. Issue #1884 : Cyber Essentials (Royaume-Uni).
 */
final class FrameworksNationalBlock extends FrameworkFamilyBlock
{
    public static function order(): int
    {
        return 40;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_frameworks_national.html.twig';
    }

    public static function label(): string
    {
        return __('National guides', 'grcmanager');
    }

    public static function icon(): string
    {
        return 'ti-map-pin';
    }

    public static function members(): array
    {
        return [
            [
                'group'    => 'anssi',
                'children' => [
                    FrameworkSelection::ANSSI, FrameworkSelection::MSS, FrameworkSelection::RECYF,
                    FrameworkSelection::SECNUMCLOUD, FrameworkSelection::II901, FrameworkSelection::RGS,
                ],
            ],
            FrameworkSelection::BSI_C5,
            // Issue #1874 : Espagne, hors du bloc ANSSI et sans lien d'activation avec NIS2.
            FrameworkSelection::ENS_ES,
            FrameworkSelection::CYBER_ESSENTIALS,
        ];
    }

    public static function groupTexts(): array
    {
        return ['anssi' => [
            'title'  => 'ANSSI',
            'hint'   => __(
                'Complementary publications of the French cybersecurity agency, each with its own measures and score. '
                    . 'ReCyF is also the French implementation of NIS2: ticking it here or under NIS2 is the same '
                    . 'setting.',
                'grcmanager'
            ),
            'labels' => [
                FrameworkSelection::ANSSI => __('IT hygiene guide', 'grcmanager'),
                FrameworkSelection::MSS   => 'MonServiceSécurisé',
                FrameworkSelection::RECYF => 'ReCyF',
                FrameworkSelection::SECNUMCLOUD => 'SecNumCloud',
                FrameworkSelection::II901 => 'II 901 (Diffusion Restreinte)',
                FrameworkSelection::RGS => 'RGS 2.0',
            ],
        ]];
    }
}
