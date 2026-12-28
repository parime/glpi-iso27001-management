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

use CommonDBTM;
use GlpiPlugin\Grcmanager\AuditLog;
use Log;
use Session;

/**
 * Objet rattaché à une fiche dont il reprend les droits et l'entité (analyses d'une fiche du registre des
 * traitements, évaluation d'impact d'un système d'IA). La classe dit quelle fiche et par quel champ.
 */
trait ParentItemTrait
{
    abstract private static function newParent(): CommonDBTM;

    abstract private static function parentKey(): string;

    private static function parentCan(int $parentId, int $right): bool
    {
        return $parentId > 0 && (bool) self::newParent()->can($parentId, $right);
    }

    public function canViewItem(): bool
    {
        return self::parentCan((int) ($this->fields[self::parentKey()] ?? 0), READ);
    }

    public function canCreateItem(): bool
    {
        return self::parentCan((int) ($this->input[self::parentKey()] ?? 0), UPDATE);
    }

    public function canUpdateItem(): bool
    {
        return self::parentCan((int) ($this->fields[self::parentKey()] ?? 0), UPDATE);
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    /**
     * Change l'état, avec une ligne dans l'historique de la fiche et une dans le journal d'audit.
     *
     * @param array<string, mixed> $state
     */
    protected function changeState(array $state, string $message): bool
    {
        if (!$this->update($state + ['id' => (int) $this->getID()])) {
            return false;
        }
        $this->logOnParent($message);

        return true;
    }

    private function logOnParent(string $message): void
    {
        Log::history(
            (int) $this->fields[self::parentKey()],
            self::newParent()::class,
            [0, '', $message],
            0,
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
        AuditLog::record('update', self::class, (int) $this->getID());
        Session::addMessageAfterRedirect($message);
    }
}
