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

use GlpiPlugin\Grcmanager\ChannelNotification;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use Notification;
use Session;

/**
 * Issue #1906 : événements envoyés à l'adresse d'un canal d'équipe (onglet Général, après le contenu
 * des notifications des registres sensibles). Vide et inactif par défaut.
 */
final class ChannelNotificationBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-channel-config';

    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 21;
    }

    public static function after(): string
    {
        return 'SensitiveNotifications';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_channel_notification.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        global $CFG_GLPI;

        $canManage = ChannelNotification::canManage();
        $settings = ChannelNotification::settings();
        $active = ChannelNotification::activeEvents();
        $events = [];
        foreach (ChannelNotification::labels() as $key => $label) {
            $events[] = ['key' => $key, 'label' => $label, 'active' => in_array($key, $active, true)];
        }

        return [
            'channel' => [
                'can_manage'       => $canManage,
                // L'adresse n'est montrée qu'à qui peut la modifier.
                'email'            => $canManage ? $settings['email'] : '',
                'entities_id'      => $canManage ? $settings['entities_id'] : 0,
                'is_recursive'     => $canManage && $settings['is_recursive'],
                'with_title'       => $settings['with_title'],
                'enabled'          => $settings['email'] !== '' && $active !== [],
                'events'           => $events,
                'risk_minimal'     => SensitiveNotification::isMinimal(),
                'notifications_on' => !empty($CFG_GLPI['use_notifications'])
                    && !empty($CFG_GLPI['notifications_mailing']),
                'notification_url' => (bool) Notification::canView() ? Notification::getSearchURL() : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_channel_notification'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $events = is_array($_POST['channel_events'] ?? null) ? $_POST['channel_events'] : [];
        $email = $_POST['channel_email'] ?? '';
        $error = ChannelNotification::save(
            is_string($email) ? $email : '',
            (int) ($_POST['channel_entities_id'] ?? 0),
            !empty($_POST['channel_is_recursive']),
            !empty($_POST['channel_with_title']),
            array_values(array_filter($events, 'is_string'))
        );
        $message = match ($error) {
            ''       => __('Team channel settings saved.', 'grcmanager'),
            'email'  => __('This email address is not valid: nothing was saved.', 'grcmanager'),
            'entity' => __('You do not have access to this whole entity: nothing was saved.', 'grcmanager'),
            default  => __(
                'Another entity uses this team channel: only its administrators can change it.',
                'grcmanager'
            ),
        };
        Session::addMessageAfterRedirect(htmlescape($message), false, $error === '' ? INFO : ERROR);
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
