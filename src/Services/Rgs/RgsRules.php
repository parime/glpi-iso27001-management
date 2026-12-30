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

namespace GlpiPlugin\Grcmanager\Services\Rgs;

use GlpiPlugin\Grcmanager\Services\Accreditation\SystemRules;

/**
 * Issue #1882 : règles du registre RGS, sans dépendance à GLPI. Le RGS ne définit pas de profil : tout
 * le corps du texte est proposé, et ce qui est sans objet s'exclut règle par règle.
 */
final class RgsRules extends SystemRules
{
    public const CATALOG = RgsCatalog::class;

    public const PROFILE_ALL = 'all';

    /** @var array<string, list<string>> profil => parties du texte */
    public const PROFILES = [
        self::PROFILE_ALL => ['chap1', 'chap2', 'chap3', 'chap4', 'chap5', 'chap6', 'chap7'],
    ];
}
