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

/**
 * Resolved automatically by `NotificationTarget::getInstanceClass()` for the legacy-global-
 * namespace `PluginGrcmanagerSecurityIncident` itemtype (`isPluginItemType()` parses
 * "Securityincidents" as the plugin key and "SecurityIncident" as the class, producing
 * `Plugin` + `Securityincidents` + `NotificationTarget` + `SecurityIncident` - confirmed by
 * reading GLPI core, no extra hook registration needed). Same minimal shape as core's own
 * `NotificationTargetChange`: only the event labels are specific to this plugin.
 */
class PluginGrcmanagerNotificationTargetSecurityIncident extends NotificationTargetCommonITILObject
{
    use \GlpiPlugin\Grcmanager\Traits\ChannelNotificationTargetTrait;

    public function getEvents()
    {
        return [
           'new' => __('New security incident', 'grcmanager'),
           'update' => __('Update of a security incident', 'grcmanager'),
           'solved' => __('Security incident solved', 'grcmanager'),
           'closed' => __('Security incident closed', 'grcmanager'),
           \GlpiPlugin\Grcmanager\ChannelNotification::EVENT_INCIDENT_QUALIFIED
              => __('Security incident qualified', 'grcmanager'),
        ];
    }

    public function addSpecificTargets($data, $options)
    {
        $this->addChannelRecipient($data);
        parent::addSpecificTargets($data, $options);
    }

    /** Issue #1906 : le canal d'équipe n'a pas de compte GLPI, il suit ses propres règles. */
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        return $this->isChannelRecipient($infos)
            ? $this->channelAccepts((string) $event)
            : parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }
}
