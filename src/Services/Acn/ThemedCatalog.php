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

namespace GlpiPlugin\Grcmanager\Services\Acn;

/**
 * Catalogue d'exigences rangées par thème, tenu par entité (ThemedRegisterTrait) : Cyber Essentials
 * (#1884) et Swift CSCF (#1886). Logique pure, sans GLPI.
 */
interface ThemedCatalog
{
    /** @return list<string> codes des exigences, dans l'ordre du référentiel */
    public static function codes(): array;

    /** @return list<string> repères des thèmes, dans l'ordre du référentiel */
    public static function themes(): array;

    /** Repère du thème d'une exigence. */
    public static function themeOf(string $code): string;

    /** Numéro et nom d'un thème, '' s'il est inconnu. */
    public static function themeTitle(string $theme, ?string $language = null): string;

    /** Libellé d'une exigence, '' si elle est inconnue. */
    public static function title(string $code, ?string $language = null): string;

    /** @return list<string> mesures de l'Annexe A reliées (indicatif) */
    public static function annexAFor(string $code): array;
}
