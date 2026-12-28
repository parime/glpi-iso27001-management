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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use Log;
use Session;

/**
 * Analyse rattachée à une fiche du registre des traitements, une seule par fiche (AIPD, issue #375 ;
 * analyse d'intérêt légitime, issue #1898) : elle reprend les droits et l'entité de la fiche. La classe
 * déclare la constante ACTIVITY_FK.
 */
trait ProcessingActivityChildTrait
{
    public static function forActivity(int $activityId): ?self
    {
        $item = new self();

        return $item->getFromDBByCrit([self::ACTIVITY_FK => $activityId]) ? $item : null;
    }

    private static function activityCan(int $activityId, int $right): bool
    {
        return $activityId > 0 && (new ProcessingActivity())->can($activityId, $right);
    }

    public function canViewItem(): bool
    {
        return self::activityCan((int) ($this->fields[self::ACTIVITY_FK] ?? 0), READ);
    }

    public function canCreateItem(): bool
    {
        return self::activityCan((int) ($this->input[self::ACTIVITY_FK] ?? 0), UPDATE);
    }

    public function canUpdateItem(): bool
    {
        return self::activityCan((int) ($this->fields[self::ACTIVITY_FK] ?? 0), UPDATE);
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    /**
     * @param array<string, mixed> $state
     */
    protected function changeState(array $state, string $message): bool
    {
        if (!$this->update($state + ['id' => (int) $this->getID()])) {
            return false;
        }
        $activityId = (int) $this->fields[self::ACTIVITY_FK];
        Log::history($activityId, ProcessingActivity::class, [0, '', $message], 0, Log::HISTORY_LOG_SIMPLE_MESSAGE);
        AuditLog::record('update', self::class, (int) $this->getID());
        Session::addMessageAfterRedirect($message);

        return true;
    }
}
