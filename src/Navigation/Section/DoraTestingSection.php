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

use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTestingConfig;
use GlpiPlugin\Grcmanager\DoraTlpt;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1893 : rubrique « Tests de résilience (DORA) », à la suite de « Réglementations » dont la barre
 * d'onglets est pleine. Absente du menu tant que le référentiel DORA n'est pas activé ; la page des TLPT,
 * tant que l'établissement ne s'est pas déclaré désigné, ou sans le droit dédié.
 */
final class DoraTestingSection extends AbstractSection
{
    public static function parent(): string
    {
        return DoraTest::class;
    }

    public static function after(): string
    {
        return Referentials::class;
    }

    public static function title(): string
    {
        return __('Resilience tests (DORA)', 'grcmanager');
    }

    public static function enabled(): bool
    {
        return DoraTest::moduleEnabled();
    }

    public static function pages(): array
    {
        return [DoraTlpt::class => ['active' => DoraTestingConfig::tlptEnabled()]];
    }
}
