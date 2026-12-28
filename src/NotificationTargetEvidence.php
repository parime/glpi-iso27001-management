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

namespace GlpiPlugin\Grcmanager;

use Html;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * Issue #145 : prévient le responsable du renouvellement qu'une preuve arrive à échéance
 * (Evidence::runReminders()).
 */
class NotificationTargetEvidence extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Traits\ChannelNotificationTargetTrait;

    // Hors de la plage des cibles du cœur (1 = administrateur global) : sinon GLPI envoie à
    // l'administrateur et n'appelle jamais addSpecificTargets() (revue de sécurité 2.11.0).
    public const TARGET_RESPONSIBLE = 1140;

    #[Override]
    public function getEvents()
    {
        return [
            Evidence::EXPIRING_EVENT => __('Evidence to renew', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_RESPONSIBLE, __('Renewal owner', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $this->addChannelRecipient($data);
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_RESPONSIBLE) {
            return;
        }
        $usersId = (int) ($this->obj->fields['users_id'] ?? 0);
        $user = new User();
        if ($usersId <= 0 || !$user->getFromDB($usersId)) {
            return;
        }
        $email = UserEmail::getDefaultForUser($usersId);
        if (empty($email)) {
            return;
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

    /** Issue #1906 : le canal d'équipe n'a pas de compte GLPI, il suit ses propres règles. */
    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        return $this->isChannelRecipient($infos)
            ? $this->channelAccepts((string) $event)
            : parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        /** @var Evidence $evidence */
        $evidence = $this->obj;
        $parent = $evidence->getParent();

        $this->data['##evidence.action##']     = $events[$event] ?? '';
        $this->data['##evidence.document##']   = $evidence->getDocumentName();
        $this->data['##evidence.item##']       = $parent !== null
            ? $parent::getTypeName(1) . ' - ' . $parent->getName()
            : '';
        // Issue #886 : rappel d'une preuve récurrente, prochaine échéance calculée ; sans date de
        // validité fixe, le modèle existant montre l'échéance dans « Valide jusqu'au ».
        $nextDue = (string) ($options['next_due'] ?? '');
        $this->data['##evidence.nextdue##']    = $nextDue !== '' ? (string) Html::convDate($nextDue) : '';
        $this->data['##evidence.validuntil##'] = (string) Html::convDate(
            ($evidence->fields['valid_until'] ?? null) ?: ($nextDue !== '' ? $nextDue : null)
        );
        $this->data['##evidence.url##']        = $parent !== null
            ? $this->formatURL(
                $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
                $parent->getType() . '_' . $parent->getID()
            )
            : '';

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
            'evidence.action'     => _n('Event', 'Events', 1),
            'evidence.document'   => __('Document', 'grcmanager'),
            'evidence.item'       => __('Item', 'grcmanager'),
            'evidence.validuntil' => __('Valid until', 'grcmanager'),
            'evidence.nextdue'    => __('Next renewal due', 'grcmanager'),
            'evidence.url'        => __('URL'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
