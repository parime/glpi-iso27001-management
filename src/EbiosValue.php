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

namespace GlpiPlugin\Grcmanager;

use Session;

/**
 * Issue #376, atelier 1 : valeur métier (ce que l'organisation doit protéger), éventuellement
 * reliée à un processus métier du registre (issue #377) et aux données métier qu'elle recouvre
 * (issue #1372, BusinessDataEbiosValue).
 */
class EbiosValue extends EbiosElement
{
    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_ebiosvalues';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Business value', 'Business values', $nb, 'grcmanager');
    }

    protected static function allowedFields(): array
    {
        return ['name', 'description', 'plugin_grcmanager_businessprocesses_id'];
    }

    protected function normalize(array $input)
    {
        if (isset($input['plugin_grcmanager_businessprocesses_id'])) {
            $processId = max(0, (int) $input['plugin_grcmanager_businessprocesses_id']);
            $current = $this->isNewItem() ? 0 : (int) ($this->fields['plugin_grcmanager_businessprocesses_id'] ?? 0);
            if (FormPreset::isHidden(BusinessProcess::class, $current)) {
                // Processus déjà relié que la personne ne peut pas lire : gardé.
                unset($input['plugin_grcmanager_businessprocesses_id']);

                return $input;
            }
            if ($processId > 0 && $processId !== $current && !(new BusinessProcess())->can($processId, READ)) {
                Session::addMessageAfterRedirect(
                    htmlescape(__('A linked item cannot be found.', 'grcmanager')),
                    false,
                    ERROR
                );

                return false;
            }
            $input['plugin_grcmanager_businessprocesses_id'] = $processId;
        }

        return $input;
    }

    /**
     * Retirer une valeur métier retire aussi ses événements redoutés, ses biens supports et ses liens
     * vers les données métier.
     */
    public function cleanDBonPurge()
    {
        $criteria = ['plugin_grcmanager_ebiosvalues_id' => $this->getID()];
        (new EbiosFearedEvent())->deleteByCriteria($criteria);
        (new EbiosSupport())->deleteByCriteria($criteria);
        // Issue #1372 : ni ses liens vers les données métier (les données restent).
        BusinessDataEbiosValue::forgetValue((int) $this->getID());
    }
}
