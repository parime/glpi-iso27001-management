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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\RecoveryNeedsSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules as Rules;
use Html;
use Session;

/** Issue #1896 : paliers de temps de l'onglet « Ressources de reprise » des processus métier. */
final class RecoveryNeedsBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-recovery-needs-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 65;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_recovery_needs.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'recovery_needs' => [
                'durations' => BusinessProcess::getDurationOptions(),
                'steps'     => RecoveryNeedsSettings::steps(),
                'max'       => Rules::MAX_STEPS,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_recovery_needs_steps'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        RecoveryNeedsSettings::saveSteps($_POST['recovery_needs_steps'] ?? []);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
