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

/**
 * Objet avec un champ confidentiel, déclaré dans $undisclosedFields (classe de Compat\Base) : l'API de GLPI ne le
 * rend pas, et il ne fait pas partie de la saisie que GLPI remet dans le formulaire après un refus. Un tel champ
 * est donc à saisir de nouveau. Vérifié pour tous les objets par ConfidentialFieldsTest.
 */
trait ConfidentialFieldsTrait
{
    protected function saveInput()
    {
        $input = $this->input;
        if (is_array($input)) {
            $this->input = array_diff_key($input, array_flip(static::$undisclosedFields));
        }
        parent::saveInput();
        $this->input = $input;
    }
}
