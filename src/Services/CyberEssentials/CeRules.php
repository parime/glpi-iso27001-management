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

namespace GlpiPlugin\Grcmanager\Services\CyberEssentials;

use GlpiPlugin\Grcmanager\Services\Acn\ThemedRegisterRules;

/**
 * Issue #1884 : règles du registre Cyber Essentials, sans dépendance à GLPI. La « catégorie » de
 * NationalRegisterRules est ici le périmètre évalué (CeCatalogDefaults::SCOPES) : les exigences sont les
 * mêmes dans les deux cas. Applicabilité, état et taux : même calcul que les autres registres.
 */
final class CeRules extends ThemedRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-ce';

    protected static function catalog(): string
    {
        return CeCatalogDefaults::class;
    }

    protected static function categories(): array
    {
        return CeCatalogDefaults::SCOPES;
    }
}
