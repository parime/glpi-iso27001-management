<?php

// Test de .semgrep/item-rights.yml (semgrep scan --test .semgrep/) : « ruleid » annonce une ligne signalée,
// « ok » une ligne permise. Fichier jamais exécuté ni livré.

final class ItemMethodWithoutCan extends CommonDBTM
{
    public function canViewItem(): bool
    {
        // ok: glpi-item-method-without-can
        return parent::canViewItem() && $this->getParent()->can($this->getParent()->getID(), READ);
    }

    public function canPurgeItem(): bool
    {
        // ok: glpi-item-method-without-can
        return $this->canUpdateItem();
    }

    public function show(CommonDBTM $item, ?CommonDBTM $parent): array
    {
        // ruleid: glpi-item-method-without-can
        if ($item->isNewItem() || !self::canView() || !$item->canViewItem()) {
            return [];
        }

        return [
            // ruleid: glpi-item-method-without-can
            'can_edit'   => $item->canUpdateItem(),
            // ruleid: glpi-item-method-without-can
            'can_delete' => self::canDelete() && $item->canDeleteItem(),
            // ruleid: glpi-item-method-without-can
            'can_purge'  => (bool) $parent?->canPurgeItem(),
            // ok: glpi-item-method-without-can
            'can_update' => $item->can($item->getID(), UPDATE),
        ];
    }
}
