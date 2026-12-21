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

namespace GlpiPlugin\Grcmanager\Services\Control;

/**
 * Issue #1689 : recherche inverse commune aux catalogues ISO dont les objectifs portent leur
 * correspondance `annex_a` avec ISO/IEC 27001:2022 (ISO 27701, 27017, 27018). La classe qui
 * l'utilise déclare la constante OBJECTIVES.
 */
trait AnnexAObjectivesTrait
{
    /**
     * Objectifs du catalogue reliés à une mesure de l'Annexe A ISO 27001, dans l'ordre du catalogue.
     *
     * @return list<string>
     */
    public static function objectivesForControl(string $annexACode): array
    {
        $codes = [];
        foreach (static::OBJECTIVES as $code => $objective) {
            if (in_array($annexACode, $objective['annex_a'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }
}
