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

use CommonDBTM;
use GlpiPlugin\Grcmanager\ChannelNotification;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\Services\Notification\ChannelRules;
use Notification;
use NotificationSetting;

/**
 * Issue #1906 : destinataire « Canal d'équipe » d'une cible de notification (ChannelNotification).
 *
 * La classe appelle addChannelRecipient() dans addSpecificTargets() et isChannelRecipient() au début
 * de validateSendTo(). Le contenu est réduit ici, après le calcul des balises et les hooks de GLPI :
 * même ajouté à une notification détaillée, le canal ne reçoit que le contenu minimal.
 */
trait ChannelNotificationTargetTrait
{
    public function addNotificationTargets($entity)
    {
        parent::addNotificationTargets($entity);

        $event = (string) $this->raiseevent;
        if ($event === '' || ChannelNotification::isChannelEvent($event)) {
            $this->addTarget(NotificationSupport::TARGET_CHANNEL, __('Team channel', 'grcmanager'));
        }
        $labels = [
            'event' => _n('Event', 'Events', 1),
            'type'  => _n('Type', 'Types', 1),
            'id'    => __('Identifier', 'grcmanager'),
            'state' => __('Level or status', 'grcmanager'),
            'title' => __('Title', 'grcmanager'),
            'url'   => __('URL'),
        ];
        foreach ($labels as $tag => $label) {
            $this->addTagToList([
                'tag'   => 'channel.' . $tag,
                'label' => sprintf(__('%1$s: %2$s'), __('Team channel', 'grcmanager'), $label),
                'value' => true,
            ]);
        }
    }

    /**
     * Ajoute l'adresse du canal si $data est cette cible. Une notification qui joint des documents
     * n'y est jamais envoyée.
     *
     * @param array<string, mixed> $data ligne de glpi_notificationtargets
     */
    private function addChannelRecipient(array $data): void
    {
        global $CFG_GLPI;

        if (
            (int) ($data['type'] ?? 0) !== Notification::USER_TYPE
            || (int) ($data['items_id'] ?? 0) !== NotificationSupport::TARGET_CHANNEL
            || !$this->isMailMode()
        ) {
            return;
        }
        $notification = new Notification();
        $email = ChannelNotification::settings()['email'];
        if ($email === '' || !$notification->getFromDB((int) ($data['notifications_id'] ?? 0))) {
            return;
        }
        $documents = (int) $notification->fields['attach_documents'];
        if ($documents === NotificationSetting::ATTACH_INHERIT) {
            $documents = (int) ($CFG_GLPI['attach_ticket_documents_to_mail'] ?? 0);
        }
        if ($documents !== NotificationSetting::ATTACH_NO_DOCUMENT) {
            return;
        }
        $this->addToRecipientsList([
            'email'       => $email,
            'language'    => (string) ($CFG_GLPI['language'] ?? 'en_GB'),
            // Lien vers la fiche, lue après connexion avec les droits de la personne.
            'usertype'    => self::GLPI_USER,
            'grc_channel' => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addAdditionnalUserInfo(array $data)
    {
        $info = parent::addAdditionnalUserInfo($data);

        return empty($data['grc_channel']) ? $info : $info + ['grc_channel' => 1];
    }

    /**
     * @param array<string, mixed> $infos destinataire
     */
    private function isChannelRecipient(array $infos): bool
    {
        return !empty($infos['additionnaloption']['grc_channel']);
    }

    private function channelAccepts(string $event): bool
    {
        return ChannelNotification::accepts($event, $this->obj, (int) $this->getEntity());
    }

    public function &getForTemplate($event, $options)
    {
        parent::getForTemplate($event, $options);

        $content = $this->obj instanceof CommonDBTM
            ? ChannelNotification::content((string) $event, $this->obj, $this->data, $options)
            : [];
        $this->data = empty($options['additionnaloption']['grc_channel'])
            ? array_merge($this->data, ChannelRules::tags($content))
            : ChannelRules::reduce($this->data, $content);

        return $this->data;
    }
}
