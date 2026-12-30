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

namespace GlpiPlugin\Grcmanager\Services\Ii901;

use GlpiPlugin\Grcmanager\Services\Accreditation\SystemRules;

/**
 * Issue #1882 : règles du registre II 901, sans dépendance à GLPI. Le profil d'un système dit quelles
 * parties du texte s'appliquent (article 4). Une administration de l'État dont le système est sensible
 * sans être Diffusion Restreinte n'applique que la PSSIE : aucun profil n'est proposé pour elle.
 */
final class Ii901Rules extends SystemRules
{
    public const CATALOG = Ii901Catalog::class;

    /** Entité hors État, système sensible : titre II et annexe 1. */
    public const PROFILE_SENSITIVE = 'sensitive';
    /** Entité hors État, système Diffusion Restreinte : titres II et III, annexe 1. */
    public const PROFILE_RESTRICTED = 'restricted';
    /** Administration de l'État, système Diffusion Restreinte : titre III (la PSSIE s'y ajoute). */
    public const PROFILE_STATE_RESTRICTED = 'state_dr';

    /** @var array<string, list<string>> profil => parties du texte */
    public const PROFILES = [
        self::PROFILE_RESTRICTED       => [
            Ii901Catalog::PART_SENSITIVE, Ii901Catalog::PART_RESTRICTED, Ii901Catalog::PART_ANNEX,
        ],
        self::PROFILE_SENSITIVE        => [Ii901Catalog::PART_SENSITIVE, Ii901Catalog::PART_ANNEX],
        self::PROFILE_STATE_RESTRICTED => [Ii901Catalog::PART_RESTRICTED],
    ];
}
