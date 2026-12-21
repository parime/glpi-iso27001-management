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
use GlpiPlugin\Grcmanager\IsmsWording;

/** Registres sensibles : contenu des notifications. */
final class SensitiveNotificationsBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 20;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_sensitive_notifications.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-sensitive-config'];
    }

    public static function data(): array
    {
        return [
            'notifications_minimal' => \GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::isMinimal(),
            // Issue #1694 : pas de RSSI dans le conseil quand ISO 27001 n'est pas une norme active.
            'sensitive_right_hint' => IsmsWording::pick(
                __(
                    'The risk register, fleet vulnerabilities and network flow matrix describe the organisation\'s '
                        . 'weak points. They have their own right (GRC Manager tab of profiles): give it only to the '
                        . 'CISO and risk owners.',
                    'grcmanager'
                ),
                __(
                    'The risk register, fleet vulnerabilities and network flow matrix describe the organisation\'s '
                        . 'weak points. They have their own right (GRC Manager tab of profiles): give it only to the '
                        . 'management system manager and risk owners.',
                    'grcmanager'
                )
            ),
        ];
    }
}
