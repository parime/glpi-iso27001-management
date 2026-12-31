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

namespace GlpiPlugin\Grcmanager;

use Dropdown;
use Html;
use NotificationTarget;
use Override;

/**
 * Lecture automatique d'un connecteur en échec, puis rétablie (ConnectorAlert::checkReadings()). Destinataires réglables
 * dans Configuration > Notifications (groupe RSSI par défaut) ; validateSendTo() n'accepte qu'un compte GLPI qui
 * peut lire la page du connecteur dans son entité, quelle que soit la cible. Ni adresse, ni secret.
 */
class NotificationTargetConnectorAlert extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_CISO_GROUP = 2060;

    #[Override]
    public function getEvents()
    {
        return [
            ConnectorAlert::EVENT_FAILURE   => __('Automatic reading of a connector failed', 'grcmanager'),
            ConnectorAlert::EVENT_RECOVERED => __('Automatic reading of a connector restored', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_CISO_GROUP, CisoGroupWording::notificationTarget());
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $groupsId = AuditTeam::getCisoGroupId();
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_CISO_GROUP && $groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $fields = $this->obj instanceof ConnectorAlert ? $this->obj->fields : [];
        $rights = ConnectorHealth::pageRights((string) ($fields['source_group'] ?? ''));
        $entity = (int) ($fields['entities_id'] ?? 0);
        if (!NotificationSupport::canReceive((int) ($infos['users_id'] ?? 0), $entity, false, $rights)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $fields = $this->obj instanceof ConnectorAlert ? $this->obj->fields : [];
        // Relu ici : nom et raisons dans la langue du destinataire, déjà chargée par GLPI.
        $reading = ConnectorHealth::automaticReadings()[(string) ($fields['source_key'] ?? '')] ?? null;
        $reasons = $event === ConnectorAlert::EVENT_FAILURE && ($reading['reasons'] ?? []) !== []
            ? implode("\n", $reading['reasons'])
            : (string) ($fields['reasons'] ?? '');
        $date = static fn (string $key): string => empty($fields[$key])
            ? __('Unknown')
            : (string) Html::convDateTime((string) $fields[$key]);
        $path = ConnectorHealth::pagePath((string) ($fields['source_group'] ?? ''));

        $this->data['##connector.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##connector.name##'] = $reading['name'] ?? (string) ($fields['name'] ?? '');
        $this->data['##connector.entity##'] = (string) Dropdown::getDropdownName(
            'glpi_entities',
            (int) ($fields['entities_id'] ?? 0)
        );
        $this->data['##connector.reasons##'] = $reasons;
        $this->data['##connector.failure##'] = $date('date_failure');
        $this->data['##connector.success##'] = $date('date_success');
        $this->data['##connector.recovery##'] = $date('date_recovery');
        $this->data['##connector.page##'] = $reading['page'] ?? '';
        $this->data['##connector.advice##'] = $event === ConnectorAlert::EVENT_RECOVERED
            ? __('Nothing to do: the data is up to date again.', 'grcmanager')
            : __(
                'Until the reading works again, the page keeps the old data. Correct the settings of the connector '
                    . '(Connectors tab of the plugin configuration), then test the connection. This failure is '
                    . 'reported only once; another message is sent when the reading works again.',
                'grcmanager'
            );
        $this->data['##connector.url##'] = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . $path;

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            $this->data[$tag] ??= $values['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'connector.action'   => _n('Event', 'Events', 1),
            'connector.name'     => __('Connector', 'grcmanager'),
            'connector.entity'   => _n('Entity', 'Entities', 1),
            'connector.reasons'  => __('Reason of the failure', 'grcmanager'),
            'connector.failure'  => __('Failure noticed on', 'grcmanager'),
            'connector.success'  => __('Last successful reading', 'grcmanager'),
            'connector.recovery' => __('Reading restored on', 'grcmanager'),
            'connector.page'     => __('Page of the connector', 'grcmanager'),
            'connector.advice'   => __('Advice', 'grcmanager'),
            'connector.url'      => __('Open the page of the connector', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
