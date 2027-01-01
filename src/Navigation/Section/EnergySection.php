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

namespace GlpiPlugin\Grcmanager\Navigation\Section;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\Iso50001Requirements;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1812 : rubrique « Énergie (ISO 50001) » du menu GRC, sous son propre droit
 * (SectionRights::ENERGY). Elle n'apparaît que si ISO 50001 est active et que le profil y a accès
 * (canView() de ses écrans, Iso50001ScopedTrait). Placée après la rubrique « Environnement
 * (ISO 14001) » : les deux normes vont souvent ensemble, mais chacune s'active seule.
 *
 * Écrans : usages énergétiques significatifs (page parente), indicateurs de performance
 * énergétique, relevés de consommation par période (lot 3), plans d'action énergie, exigences
 * d'ISO 50001 avec le rappel de l'obligation de la directive (UE) 2023/1791.
 */
final class EnergySection extends AbstractSection
{
    public static function parent(): string
    {
        return EnergyUse::class;
    }

    public static function after(): string
    {
        return EnvironmentalAspect::class;
    }

    public static function title(): string
    {
        return __('Energy (ISO 50001)', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    /** @return array{title?: string, description?: string} */
    public static function parentCard(): array
    {
        return [
            'description' => __(
                'The energy review: where energy goes, which uses are significant and who influences them.',
                'grcmanager'
            ),
        ];
    }

    public static function description(): string
    {
        return __(
            'Energy management (ISO 50001): the energy review with its significant energy uses, the energy '
                . 'performance indicators with their baseline and target, the energy action plans, and the '
                . 'requirements of the standard with the screens that answer them.',
            'grcmanager'
        );
    }

    public static function pages(): array
    {
        return [
            EnergyIndicator::class     => [
                'card_description' => __(
                    'Values measured over time, compared with the energy baseline and the target.',
                    'grcmanager'
                ),
            ],
            EnergyConsumption::class   => [
                'card_description' => __(
                    'Consumption by period, entered by hand or imported from a CSV file, for a use, a '
                        . 'location or an item of the inventory.',
                    'grcmanager'
                ),
            ],
            EnergyAction::class        => [
                'card_description' => __(
                    'Actions to improve energy performance, with their owner, deadline and expected and '
                        . 'verified savings.',
                    'grcmanager'
                ),
            ],
            Iso50001Requirements::PAGE => [
                'title'            => __('ISO 50001 requirements', 'grcmanager'),
                'page'             => '/plugins/grcmanager/front/iso50001requirement.php',
                'icon'             => 'ti ti-list-check',
                'rights_of'        => EnergyUse::class,
                'card_description' => __(
                    'Clauses 4 to 10 summarised in our own words, the screen that answers each one, and the '
                        . 'EU energy efficiency directive obligation.',
                    'grcmanager'
                ),
            ],
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            EnergyUse::class         => _x('tab', 'Energy uses', 'grcmanager'),
            EnergyIndicator::class   => _x('tab', 'Performance indicators', 'grcmanager'),
            EnergyConsumption::class => _x('tab', 'Consumption readings', 'grcmanager'),
            EnergyAction::class      => _x('tab', 'Action plans', 'grcmanager'),
        ];
    }

    /** Norme inactive : la rubrique sort du menu, au lieu d'une entrée qui mènerait à un refus. */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO50001);
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO50001];
    }
}
