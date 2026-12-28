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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1866 : réglages du plan de communication (page de configuration du plugin, onglet « Personnes
 * et politiques ») : délai de rappel avant l'échéance, pièce jointe obligatoire pour clore.
 */
final class IsmsCommunicationConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const LEAD_KEY = 'isms_communication_lead_days';
    public const ATTACHMENT_KEY = 'isms_communication_attachment_required';

    /** Plan prérempli déjà proposé : état technique (suffixe « _at », jamais exporté). */
    public const SEEDED_KEY = 'isms_communication_seeded_at';

    public const DEFAULT_LEAD = 30;
    public const MIN_LEAD = 1;
    public const MAX_LEAD = 90;

    public static function leadDays(): int
    {
        return self::normalizeLead(self::read(self::LEAD_KEY));
    }

    public static function normalizeLead(mixed $value): int
    {
        return is_numeric($value) ? max(self::MIN_LEAD, min(self::MAX_LEAD, (int) $value)) : self::DEFAULT_LEAD;
    }

    /** Obligatoire par défaut : une communication sans trace ne se prouve pas. */
    public static function attachmentRequired(): bool
    {
        return self::read(self::ATTACHMENT_KEY) !== '0';
    }

    private static function read(string $key): ?string
    {
        $value = Config::getConfigurationValues(self::CONTEXT, [$key])[$key] ?? null;

        return $value === null ? null : (string) $value;
    }

    public static function save(mixed $leadDays, bool $attachmentRequired): void
    {
        $values = [
            self::LEAD_KEY       => (string) self::normalizeLead($leadDays),
            self::ATTACHMENT_KEY => $attachmentRequired ? '1' : '0',
        ];
        Config::setConfigurationValues(self::CONTEXT, $values);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $values]);
    }

    public static function isSeeded(): bool
    {
        return (string) self::read(self::SEEDED_KEY) !== '';
    }

    public static function markSeeded(): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::SEEDED_KEY => date('Y-m-d H:i:s')]);
    }
}
