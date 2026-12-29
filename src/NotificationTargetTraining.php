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

use GlpiPlugin\Grcmanager\Services\Training\EnrolmentRules;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * GLPI notification target for Training (Sprint 6 training renewal reminders, see
 * src/Services/Training/TrainingRenewalService.php and its Cron entry point
 * Training::cronRenewaldue()). Class name/file location follow the exact same GLPI
 * core naming convention already confirmed live for every other NotificationTarget in this plugin,
 * see inc/notificationtargetrisk.class.php's own docblock.
 *
 * Unlike every other NotificationTarget in this plugin (which resolve a single recipient from the
 * item's own `users_id` "owner" field via Notification::ITEM_USER), a training has no single
 * owner: it has a set of participants, of which zero, one or several can be overdue for renewal
 * at once. A single target, « Participants en retard de renouvellement », resolves that set when
 * the notification is sent (addSpecificTargets()), so a training with several overdue
 * participants sends one notification to every one of them.
 *
 * Revue de sécurité 2.11.0 : une cible était auparavant déclarée par participant, avec l'id de
 * l'utilisateur comme id de cible. Rien ne la résolvait (aucun destinataire), et un id égal à une
 * constante du cœur (1 = administrateur global, 2 = administrateur d'entité…) était traité comme
 * cette constante. L'id de la cible est hors de la plage du cœur.
 */
class NotificationTargetTraining extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    public const TARGET_OVERDUE_PARTICIPANTS = 1170;
    /** Issue #883 : participants d'un cycle qui n'ont pas encore fait leur formation. */
    public const TARGET_PENDING_PARTICIPANTS = 1171;
    /** Issue #1956 : personnes que l'enregistrement en cours vient d'inscrire. */
    public const TARGET_NEW_PARTICIPANTS = 1172;

    #[Override]
    public function getEvents()
    {
        return [
            Training::RENEWAL_DUE_EVENT => __('Training renewal overdue', 'grcmanager'),
            TrainingCycle::REMINDER_EVENT => __('Training to do (cycle reminder)', 'grcmanager'),
            Training::ENROLMENT_EVENT => __('Enrolment in a training', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(
            self::TARGET_OVERDUE_PARTICIPANTS,
            __('Participants overdue for renewal', 'grcmanager')
        );
        $this->addTarget(
            self::TARGET_PENDING_PARTICIPANTS,
            __('Participants who have not done the training yet', 'grcmanager')
        );
        $this->addTarget(
            self::TARGET_NEW_PARTICIPANTS,
            __('Newly enrolled participants', 'grcmanager')
        );
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $trainingId = (int) ($this->obj->fields['id'] ?? 0);
        $target = (int) ($data['items_id'] ?? 0);
        if ($trainingId <= 0) {
            return;
        }
        if ($target === self::TARGET_OVERDUE_PARTICIPANTS) {
            $userIds = array_keys(Training::getOverdueParticipants($trainingId));
        } elseif ($target === self::TARGET_PENDING_PARTICIPANTS) {
            $userIds = TrainingCycle::pendingUserIds($trainingId);
        } elseif ($target === self::TARGET_NEW_PARTICIPANTS) {
            // Seulement parmi les participants en attente : jamais une personne citée à tort.
            $userIds = array_intersect(
                TrainingCycle::pendingUserIds($trainingId),
                array_map('intval', (array) ($options['enrolled_users'] ?? []))
            );
        } else {
            return;
        }
        foreach ($userIds as $usersId) {
            $user = new User();
            $email = UserEmail::getDefaultForUser((int) $usersId);
            if (!$user->getFromDB((int) $usersId) || empty($email)) {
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
                'users_id' => (int) $usersId,
            ]);
        }
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events   = $this->getAllEvents();
        /** @var Training $training */
        $training = $this->obj;

        $formats = Training::getFormats();

        $this->data['##training.action##'] = $events[$event] ?? '';
        $this->data['##training.title##']  = $training->fields['title'] ?? '';
        $this->data['##training.format##'] = $formats[$training->fields['format'] ?? ''] ?? '';
        $this->data['##training.renewalmonths##'] = (string) (
            $training->fields['renewal_period_months'] ?? 0
        );
        $this->data['##training.url##'] = $this->formatURL(
            $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
            Training::class . '_' . $training->getID()
        );
        // Issue #883 : échéance du cycle et lien vers « Mes formations » (préférences), que la
        // personne formée ouvre sans droit sur le plugin.
        $cycle = TrainingCycle::forSession((int) $training->getID());
        $this->data['##training.duedate##'] = $cycle !== null ? \Html::convDate($cycle['date_due']) : '';
        $this->data['##training.mytrainingsurl##'] = TrainingQuiz::getMyTrainingsURL();
        // Issue #1956 : ce qu'il faut pour suivre la formation. Le champ « lieu ou lien » est un texte
        // libre : adresse seulement pour un lien http(s), texte sinon.
        $location = trim((string) ($training->fields['location'] ?? ''));
        $accessUrl = EnrolmentRules::accessUrl($location);
        $this->data['##training.description##'] = (string) ($training->fields['description'] ?? '');
        $this->data['##training.date##'] = empty($training->fields['date_delivered'])
            ? '' : \Html::convDate($training->fields['date_delivered']);
        $this->data['##training.accessurl##'] = $accessUrl;
        $this->data['##training.location##'] = $accessUrl === '' ? $location : '';
        $this->data['##training.quizurl##'] = TrainingAttempt::hasQuiz((int) $training->getID())
            ? TrainingQuiz::getMyTrainingsURL() : '';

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
            'training.action'        => _n('Event', 'Events', 1),
            'training.title'         => __('Title', 'grcmanager'),
            'training.format'        => __('Format', 'grcmanager'),
            'training.renewalmonths' => __('Renewal (months)', 'grcmanager'),
            'training.url'           => __('URL'),
            'training.duedate'       => __('Due date', 'grcmanager'),
            'training.mytrainingsurl' => __('My trainings', 'grcmanager'),
            'training.description'   => __('Description'),
            'training.date'          => _n('Date', 'Dates', 1),
            'training.location'      => _n('Location', 'Locations', 1),
            'training.accessurl'     => __('Open the training', 'grcmanager'),
            'training.quizurl'       => __('Online quiz', 'grcmanager'),
        ];

        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
