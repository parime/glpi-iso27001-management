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

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;

/**
 * Issue #1507 : rubrique « Qualité (ISO 9001) » du menu GRC, sous son propre droit
 * (SectionRights::QUALITY). Elle n'apparaît que si ISO 9001 est active et que le profil y a accès
 * (canView() de ses écrans, Iso9001ScopedTrait).
 *
 * Lot 4 : équipements de surveillance et de mesure (page parente). Les lots suivants y ajoutent
 * leurs écrans (éléments de sortie non conformes, satisfaction du client) par pages() ou par leur
 * descripteur (MenuPagesProvider).
 */
final class QualitySection extends AbstractSection
{
    public static function parent(): string
    {
        return CalibrationPlan::class;
    }

    public static function after(): string
    {
        return PrivacySection::parent();
    }

    public static function title(): string
    {
        return __('Quality (ISO 9001)', 'grcmanager');
    }
}
