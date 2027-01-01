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
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\Iso37301Requirements;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1880 : rubrique « Conformité (ISO 37301) » du menu GRC, sous son propre droit
 * (SectionRights::COMPLIANCE), affichée seulement si la norme est active et accessible au profil.
 * Elle mène droit à son seul écran, les exigences évaluées ; les obligations et les alertes restent
 * dans la rubrique « Organisation », où tout le monde les trouve déjà.
 */
final class ComplianceSection extends AbstractSection
{
    public static function parent(): string
    {
        return Iso37301Requirements::class;
    }

    public static function after(): string
    {
        return EnergyUse::class;
    }

    public static function title(): string
    {
        return __('Compliance (ISO 37301)', 'grcmanager');
    }

    /** Norme inactive : la rubrique sort du menu, au lieu d'une entrée qui mènerait à un refus. */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO37301);
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO37301];
    }
}
