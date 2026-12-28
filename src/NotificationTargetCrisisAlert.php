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

use GlpiPlugin\Grcmanager\Services\Crisis\CrisisCommunicationRules;
use Html;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * Issue #1897 : notification « Alerte de crise », adressée à une personne à la fois (voir
 * CrisisAlert::contact()). Le courriel contient l'adresse de la page de réponse, sans jeton : la personne
 * se connecte à GLPI. Aucun numéro de téléphone n'est proposé en balise. Un exercice est annoncé dans
 * l'objet et en tête du message, même si l'administrateur réécrit le modèle.
 */
class NotificationTargetCrisisAlert extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur (voir NotificationTargetEvidence::TARGET_RESPONSIBLE).
    public const TARGET_PERSON = 18970;

    #[Override]
    public function getEvents()
    {
        return [CrisisAlert::EVENT => CrisisAlert::getTypeName(1)];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_PERSON, __('Person called by the crisis alert', 'grcmanager'));
    }

    private function personId(): int
    {
        return $this->obj instanceof CrisisAlert ? $this->obj->notifiedUserId : 0;
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $usersId = $this->personId();
        $user = new User();
        if (
            (int) ($data['items_id'] ?? 0) !== self::TARGET_PERSON
            || $usersId <= 0
            || !$user->getFromDB($usersId)
        ) {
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

    /** Seulement la personne appelée, même si elle a lancé l'alerte elle-même. */
    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $usersId = (int) ($infos['users_id'] ?? 0);
        if ($usersId <= 0 || $usersId !== $this->personId()) {
            return false;
        }

        return parent::validateSendTo($event, $infos, true, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $events = $this->getAllEvents();
        /** @var CrisisAlert $alert */
        $alert = $this->obj;
        $notice = empty($alert->fields['is_exercise']) ? '' : __(
            'THIS IS AN EXERCISE. No real crisis is in progress; answer as you would in a real one.',
            'grcmanager'
        );
        $message = (string) ($alert->fields['message'] ?? '');

        $this->data['##crisisalert.action##']   = $events[$event] ?? '';
        $this->data['##crisisalert.subject##']  = CrisisCommunicationRules::subject($alert->subjectLine());
        $this->data['##crisisalert.exercise##'] = $notice;
        $this->data['##crisisalert.message##']  = $notice === '' ? $message : $notice . "\n\n" . $message;
        $this->data['##crisisalert.author##']   = (string) getUserName((int) ($alert->fields['users_id'] ?? 0));
        $this->data['##crisisalert.date##']     = (string) Html::convDateTime(
            (string) ($alert->fields['started_at'] ?? '')
        );
        $this->data['##crisisalert.howto##']    = __(
            'Open the page below, sign in to GLPI, then answer Received, Available or Unavailable. Replying to this '
                . 'e-mail confirms nothing.',
            'grcmanager'
        );
        $this->data['##crisisalert.url##']      = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . CrisisAlert::getPageURL(false) . '?id=' . (int) $alert->getID();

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
            'crisisalert.action'   => _n('Event', 'Events', 1),
            'crisisalert.subject'  => __('Subject', 'grcmanager'),
            'crisisalert.exercise' => __('Exercise notice (empty for a real alert)', 'grcmanager'),
            'crisisalert.message'  => __('Message', 'grcmanager'),
            'crisisalert.author'   => __('Alert launched by', 'grcmanager'),
            'crisisalert.date'     => __('Launched on', 'grcmanager'),
            'crisisalert.howto'    => __('How to answer', 'grcmanager'),
            'crisisalert.url'      => __('Answer the alert', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
