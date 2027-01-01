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

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Training\CycleRules;
use GlpiPlugin\Grcmanager\TrainingCycle;
use Session;

/**
 * Issue #883 : relances par défaut des programmes de formation (délai entre deux relances, nombre
 * de relances), reprises par chaque programme qui n'en fixe pas. Réglage seulement : les programmes
 * et leurs cycles se gèrent sur la fiche de la formation.
 */
final class TrainingRemindersBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-training-reminders-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 35;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_training_reminders.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'training_reminders' => TrainingCycle::defaultReminders() + [
                'max_delay' => CycleRules::MAX_REMINDER_DELAY,
                'max_count' => CycleRules::MAX_REMINDER_COUNT,
                'task_label' => TrainingCycle::cronInfo(TrainingCycle::CRON_NAME)['description'] ?? '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_training_reminders'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        TrainingCycle::saveDefaultReminders($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
