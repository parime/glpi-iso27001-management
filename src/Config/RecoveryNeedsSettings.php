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

namespace GlpiPlugin\Grcmanager\Config;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules as Rules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;

/**
 * Issue #1896 : paliers de temps des besoins de reprise, dans le contexte de configuration du plugin
 * (supprimé à la désinstallation avec les autres réglages). Retirer un palier n'efface rien : une
 * fiche qui l'a déjà renseigné continue de le montrer.
 */
final class RecoveryNeedsSettings
{
    public const STEPS_KEY = 'recovery_needs_steps';

    /** @return list<int> heures */
    public static function steps(): array
    {
        $values = Config::getConfigurationValues(PolicyApprovalConfig::CONTEXT, [self::STEPS_KEY]);

        return Rules::normalizeSteps(json_decode((string) ($values[self::STEPS_KEY] ?? ''), true));
    }

    public static function saveSteps(mixed $steps): void
    {
        $before = self::steps();
        $after = Rules::normalizeSteps($steps);
        if ($after === $before) {
            return;
        }
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [
            self::STEPS_KEY => (string) json_encode($after),
        ]);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            self::STEPS_KEY => ['from' => $before, 'to' => $after],
        ]);
    }
}
