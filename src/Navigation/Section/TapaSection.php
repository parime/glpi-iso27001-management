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
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\TapaSites;

/**
 * Issue #2057 : entrée « Sûreté de la chaîne logistique (TAPA) » du menu GRC, avec la norme active. Les
 * évaluations restent dans Parc > Sécurité du parc > Sécurité physique.
 */
final class TapaSection extends AbstractSection
{
    public static function parent(): string
    {
        return TapaSites::class;
    }

    public static function after(): string
    {
        return Iso37001Requirements::class;
    }

    public static function title(): string
    {
        return __('Supply chain security (TAPA)', 'grcmanager');
    }

    /** Norme inactive : l'entrée sort du menu. */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::TAPA);
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::TAPA];
    }
}
