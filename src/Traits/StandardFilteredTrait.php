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

use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardTab;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1529 : objet commun à plusieurs normes (audit, non-conformité, objectif, revue de direction,
 * politique), filtré par les normes de la session (ItemStandard) en plus du droit de sa rubrique :
 * - la classe n'est proposée qu'à un profil qui a accès à au moins une norme ;
 * - chaque objet n'est lu, modifié ou supprimé que s'il est visible (ItemStandard::isVisible()) ;
 * - les recherches passent par Hooks::ADD_DEFAULT_WHERE (ItemStandard::restrictSearch()).
 * Une classe qui a son propre cleanDBonPurge() appelle ItemStandard::forget() elle-même.
 */
trait StandardFilteredTrait
{
    public static function canView(): bool
    {
        return StandardRights::granted() !== [] && (bool) parent::canView();
    }

    public static function canCreate(): bool
    {
        return StandardRights::granted() !== [] && (bool) parent::canCreate();
    }

    public function canViewItem(): bool
    {
        return (bool) parent::canViewItem() && $this->isStandardVisible();
    }

    public function canUpdateItem(): bool
    {
        return (bool) parent::canUpdateItem() && $this->isStandardVisible();
    }

    public function canDeleteItem(): bool
    {
        return (bool) parent::canDeleteItem() && $this->isStandardVisible();
    }

    public function canPurgeItem(): bool
    {
        return (bool) parent::canPurgeItem() && $this->isStandardVisible();
    }

    private function isStandardVisible(): bool
    {
        $id = (int) $this->getID();

        return $id <= 0 || ItemStandard::isVisible(static::class, $id);
    }

    /**
     * Issue #1505 (lot 2) : action massive « Rattacher à une norme » (ItemStandardTab).
     *
     * @return array<string, string>
     */
    public function getSpecificMassiveActions($checkitem = null)
    {
        return parent::getSpecificMassiveActions($checkitem) + ItemStandardTab::massiveActions(static::class);
    }

    public function cleanDBonPurge()
    {
        ItemStandard::forget(static::class, (int) $this->getID());
        parent::cleanDBonPurge();
    }
}
