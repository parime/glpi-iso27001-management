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
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1508 : rubrique « Santé et sécurité au travail (ISO 45001) » du menu GRC, sous son propre
 * droit (SectionRights::HSE). Elle n'apparaît que si ISO 45001 est active et que le profil y a accès
 * (canView() de ses écrans, Iso45001ScopedTrait). Placée après la rubrique « Qualité (ISO 9001) ».
 *
 * Lot 1 : dangers et risques professionnels (page parente). Les lots suivants y ajoutent leurs
 * écrans par leur descripteur (MenuPagesProvider).
 *
 * Lot 2 : avec les accidents, incidents et presque-accidents (WorkIncidentFeature), la rubrique a
 * plusieurs écrans : page d'accueil (hub()) avec sa description.
 */
final class HseSection extends AbstractSection
{
    public static function parent(): string
    {
        return OccupationalRisk::class;
    }

    public static function after(): string
    {
        return CalibrationPlan::class;
    }

    public static function title(): string
    {
        return __('Health and safety (ISO 45001)', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'Occupational health and safety (ISO 45001): hazards and risks by work unit with their prevention '
                . 'actions, work accidents, incidents and near misses with their analysis and the frequency and '
                . 'severity rates.',
            'grcmanager'
        );
    }

    /**
     * Norme inactive : la rubrique sort du menu (aucune entrée, aucune page proposée), au lieu d'une
     * entrée qui mènerait à un refus.
     */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO45001);
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO45001];
    }
}
