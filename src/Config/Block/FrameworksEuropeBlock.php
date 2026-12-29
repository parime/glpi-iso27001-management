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

/** Issue #1053 : réglementations européennes ; NIS2 avec ses déclinaisons nationales (ReCyF, ACN, DL 125/2025). */
final class FrameworksEuropeBlock extends FrameworkFamilyBlock
{
    public static function order(): int
    {
        return 30;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_frameworks_europe.html.twig';
    }

    public static function label(): string
    {
        return __('European regulations', 'grcmanager');
    }

    public static function icon(): string
    {
        return 'ti-building-bank';
    }

    public static function members(): array
    {
        return [
            [
                'group'    => 'nis2',
                'parent'   => FrameworkSelection::NIS2,
                'children' => [FrameworkSelection::RECYF, FrameworkSelection::ACN_IT, FrameworkSelection::DL125_PT],
            ],
            // Issue #617 : règlement d'exécution de NIS2 pour les fournisseurs de services numériques.
            FrameworkSelection::NIS2_2690,
            FrameworkSelection::DORA,
            FrameworkSelection::AI_ACT,
            // Issue #1809 : Cyber Resilience Act, évalué par produit.
            // Issue #1879 : la RED (EN 18031) évalue les produits du registre du CRA, d'où ce lien.
            ['group' => 'cra', 'parent' => FrameworkSelection::CRA, 'children' => [FrameworkSelection::EN18031]],
        ];
    }

    public static function groupTexts(): array
    {
        return ['cra' => [
            'title'          => __('Cyber Resilience Act', 'grcmanager'),
            'hint'           => __(
                'Rules for makers of digital products. Radio equipment is assessed on the same register of products.',
                'grcmanager'
            ),
            'children_label' => __('Radio equipment', 'grcmanager'),
            'labels'         => [FrameworkSelection::EN18031 => __('RED directive (EN 18031)', 'grcmanager')],
        ], 'nis2' => [
            'title'          => 'NIS2',
            'hint'           => __(
                'European directive (EU) 2022/2555: the common obligations. A national implementation adds its own '
                    . 'measures, register and score, shown under NIS2; it is active only while NIS2 is.',
                'grcmanager'
            ),
            'children_label' => __('National implementation', 'grcmanager'),
            'labels'         => [
                FrameworkSelection::RECYF    => __('France (ReCyF)', 'grcmanager'),
                FrameworkSelection::ACN_IT   => __('Italy (ACN)', 'grcmanager'),
                FrameworkSelection::DL125_PT => __('Portugal (DL 125/2025)', 'grcmanager'),
            ],
        ]];
    }
}
