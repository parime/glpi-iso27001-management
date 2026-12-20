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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567 : textes des modules communs à toutes les normes. Ils parlent du SMSI quand ISO 27001
 * est une norme active, comme avant, et du « système de management » sinon (ISO 9001 seule, par
 * exemple). Même règle que le nom de la rubrique « Organisation du SMSI » (#1531) et que les
 * chapitres de la préparation à la certification (#1566).
 *
 * Les deux textes sont écrits en entier à l'appel (__() de chaque côté) pour rester extraits dans le
 * .pot. Dans un gabarit Twig : {% set isms = call('GlpiPlugin\\Grcmanager\\SystemWording::isms') %}.
 */
final class SystemWording
{
    /** Les textes communs parlent-ils du SMSI (ISO 27001 active) ? */
    public static function isms(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO27001);
    }

    /** Texte du SMSI si ISO 27001 est active, texte neutre sinon. */
    public static function pick(string $isms, string $neutral): string
    {
        return self::isms() ? $isms : $neutral;
    }
}
