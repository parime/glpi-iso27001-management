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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1531 : objet du RGPD (registre des traitements, demandes, violations, AIPD, transferts,
 * sous-traitants ultérieurs), proposé seulement quand la norme RGPD est active.
 */
trait GdprScopedTrait
{
    use StandardScopedTrait;

    public static function activeStandard(): string
    {
        return StandardRules::GDPR;
    }
}
