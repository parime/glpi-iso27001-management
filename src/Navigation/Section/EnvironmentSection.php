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
use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\EnvironmentalEmergency;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1506 : rubrique « Environnement (ISO 14001) » du menu GRC, sous son propre droit
 * (SectionRights::ENVIRONMENT). Elle n'apparaît que si ISO 14001 est active et que le profil y a accès
 * (canView() de ses écrans, Iso14001ScopedTrait). Placée après la rubrique « Santé et sécurité au
 * travail (ISO 45001) ».
 *
 * Lot 1 : aspects et impacts environnementaux (page parente). Les lots suivants y ajoutent leurs
 * écrans par leur descripteur (MenuPagesProvider).
 *
 * Lot 2 : avec la préparation et la réponse aux situations d'urgence (EnvironmentalEmergencyFeature),
 * la rubrique a plusieurs écrans : page d'accueil (hub()) avec sa description.
 *
 * Lot 3 : indicateurs de performance environnementale (EnvironmentalIndicatorFeature).
 */
final class EnvironmentSection extends AbstractSection
{
    public static function parent(): string
    {
        return EnvironmentalAspect::class;
    }

    public static function after(): string
    {
        return OccupationalRisk::class;
    }

    public static function title(): string
    {
        return __('Environment (ISO 14001)', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'Environmental management (ISO 14001): environmental aspects and impacts with their significance, '
                . 'the preparation of the response to environmental emergencies with its exercises, and the '
                . 'environmental performance indicators linked to the objectives.',
            'grcmanager'
        );
    }

    /** Norme inactive : la rubrique sort du menu, au lieu d'une entrée qui mènerait à un refus. */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO14001);
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            EnvironmentalEmergency::class => _x('tab', 'Emergency preparedness', 'grcmanager'),
        ];
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO14001];
    }
}
