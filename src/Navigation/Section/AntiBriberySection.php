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
use GlpiPlugin\Grcmanager\Iso37001Requirements;
use GlpiPlugin\Grcmanager\Iso37301Requirements;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Sapin2Measures;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1881 : rubrique « Anticorruption » du menu GRC, sous son propre droit
 * (SectionRights::ANTIBRIBERY). ISO 37001 et la loi Sapin II s'activent séparément : la rubrique paraît
 * dès que l'une est active, et ne montre que la page de celle que le profil peut ouvrir (canView()).
 */
final class AntiBriberySection extends AbstractSection
{
    public static function parent(): string
    {
        return Iso37001Requirements::class;
    }

    public static function after(): string
    {
        return Iso37301Requirements::class;
    }

    public static function title(): string
    {
        return __('Anti-corruption', 'grcmanager');
    }

    public static function pages(): array
    {
        return [Sapin2Measures::class];
    }

    /** Aucune des deux normes active : la rubrique sort du menu. */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO37001)
            || ActiveStandards::isActive(StandardRules::SAPIN2);
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO37001, StandardRules::SAPIN2];
    }
}
