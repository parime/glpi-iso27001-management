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

use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\ServiceReport;
use GlpiPlugin\Grcmanager\ServiceReview;

/**
 * Issue #1901 : « Assistance > Accords de service », après « Crise et continuité » : accords par client,
 * rapports et revues de service. Absente du menu tant que le référentiel ISO/IEC 20000-1 est désactivé
 * (enabled(), et getMenuContent() de chaque écran).
 */
final class ServiceAgreementSection extends AbstractSection
{
    public static function sector(): string
    {
        return 'helpdesk';
    }

    public static function parent(): string
    {
        return ServiceAgreement::class;
    }

    public static function after(): string
    {
        return CrisisContinuity::class;
    }

    public static function enabled(): bool
    {
        return ServiceAgreement::isModuleEnabled();
    }

    public static function pages(): array
    {
        return [ServiceReport::class, ServiceReview::class];
    }
}
