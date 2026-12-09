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

use GlpiPlugin\Grcmanager\Install\ServiceStatusTables;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use Html;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * Issue #1398 : « Changement d'état d'un service » (état des services, #862). Destinataires : les
 * abonnés du service qui le voient encore (ServiceStatusSubscription::recipients()), et toute autre
 * cible que l'administrateur ajoute dans Configuration > Notifications. Le message ne cite que ce
 * que montre le bandeau de l'interface simplifiée : nom du service, état, message court, date ;
 * jamais le Problème ni l'incident liés (l'abonné n'a souvent aucun droit sur le plugin).
 */
class NotificationTargetServiceStatus extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur (voir NotificationTargetEvidence::TARGET_RESPONSIBLE).
    public const TARGET_SUBSCRIBERS = 1398;

    #[Override]
    public function getEvents()
    {
        return [
            ServiceStatusSubscription::EVENT => __('Change of state of a service', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_SUBSCRIBERS, __('Subscribers of the service', 'grcmanager'));
    }

    /** @return array<string, mixed> */
    private function statusFields(): array
    {
        return $this->obj instanceof ServiceStatus ? $this->obj->fields : [];
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_SUBSCRIBERS) {
            return;
        }
        $processId = (int) ($this->statusFields()[ServiceStatusTables::PROCESS_FK] ?? 0);
        foreach (ServiceStatusSubscription::recipients($processId) as $usersId) {
            $user = new User();
            $email = UserEmail::getDefaultForUser($usersId);
            if (!$user->getFromDB($usersId) || empty($email)) {
                continue;
            }
            $this->addToRecipientsList([
                'language' => $user->fields['language'] ?: ($GLOBALS['CFG_GLPI']['language'] ?? 'en_GB'),
                'name'     => formatUserName(
                    0,
                    $user->fields['name'],
                    $user->fields['realname'],
                    $user->fields['firstname']
                ),
                'email'    => $email,
                'users_id' => $usersId,
            ]);
        }
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        $fields = $this->statusFields();
        $infos = ServiceStatus::statusInfos();
        $status = Rules::normalizeStatus((string) ($fields['status'] ?? ''));
        $before = Rules::normalizeStatus((string) ($options['status_before'] ?? ''));
        $process = new BusinessProcess();
        $name = $process->getFromDB((int) ($fields[ServiceStatusTables::PROCESS_FK] ?? 0))
            ? (string) $process->fields['name'] : '';

        $this->data['##servicestatus.action##']       = $events[$event] ?? '';
        $this->data['##servicestatus.service##']      = $name;
        $this->data['##servicestatus.status##']       = $infos[$status]['label'];
        $this->data['##servicestatus.statusbefore##'] = $infos[$before]['label'];
        $this->data['##servicestatus.message##']      = (string) ($fields['message'] ?? '');
        $this->data['##servicestatus.date##']         = empty($fields['date_status'])
            ? '' : (string) Html::convDateTime((string) $fields['date_status']);
        $this->data['##servicestatus.operational##']  = $status === Rules::OPERATIONAL ? '1' : '';
        $this->data['##servicestatus.url##']          = ServiceStatusSubscription::getPageAbsoluteURL();
        $this->data['##servicestatus.unsubscribe##']  = __(
            'You receive this message because you subscribed to this service. You can unsubscribe at any time '
                . 'from your service subscriptions.',
            'grcmanager'
        );

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'servicestatus.action'       => _n('Event', 'Events', 1),
            'servicestatus.service'      => __('Service', 'grcmanager'),
            'servicestatus.status'       => __('State', 'grcmanager'),
            'servicestatus.statusbefore' => __('Previous state', 'grcmanager'),
            'servicestatus.message'      => __('Message to the users', 'grcmanager'),
            'servicestatus.date'         => __('Since', 'grcmanager'),
            'servicestatus.operational'  => __('Back to operational', 'grcmanager'),
            'servicestatus.url'          => __('My service subscriptions page URL', 'grcmanager'),
            'servicestatus.unsubscribe'  => __('How to unsubscribe', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
