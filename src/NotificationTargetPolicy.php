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
use Notification;
use NotificationTarget;
use Override;
use User;

/**
 * GLPI notification target for Policy (issue #28 review-date reminders, see
 * src/Services/Policy/PolicyReviewReminderService.php and its Cron entry point
 * Policy::cronReviewreminder()). Class name/file location are dictated by GLPI
 * core (NotificationTarget::getInstanceClass()): for a plugin item "Policy", GLPI
 * expects a global class "NotificationTargetPolicy" in
 * "inc/notificationtargetpolicy.class.php", same convention already confirmed live for
 * inc/notificationtargetrisk.class.php (see its own docblock).
 */
class NotificationTargetPolicy extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Services\Notification\StandardManagerTargets;

    /**
     * Issue #535 : personnes du public cible qui n'ont pas encore pris connaissance de la politique
     * (pour une relance, seulement celles que la tâche planifiée a désignées, option « users »).
     * Identifiant hors de la plage des constantes de Notification.
     */
    public const TARGET_AUDIENCE = 1190;

    #[Override]
    public function getEvents()
    {
        return [
            Policy::REVIEW_DUE_EVENT => __('Policy review due', 'grcmanager'),
            PolicyAcknowledgement::REQUEST_EVENT  => __('Policy to acknowledge', 'grcmanager'),
            PolicyAcknowledgement::REMINDER_EVENT => __('Policy acknowledgement reminder', 'grcmanager'),
        ];
    }

    /**
     * Default recipient: the policy's own owner (`users_id`), same generic "item owner"
     * resolution GLPI core uses for any CommonDBTM with a `users_id` field
     * (NotificationTarget::addItemOwner()), same convention as
     * NotificationTargetRisk::addAdditionalTargets().
     */
    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(Notification::ITEM_USER, __('Policy owner', 'grcmanager'));
        $this->addTarget(
            self::TARGET_AUDIENCE,
            __('Audience members who have not acknowledged the policy', 'grcmanager')
        );
        // Les demandes de lecture s'adressent au public de la politique, pas au responsable de la norme.
        if ($event === '' || $event === Policy::REVIEW_DUE_EVENT) {
            $this->addStandardManagerTargets();
        }
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        if ($this->raiseevent === Policy::REVIEW_DUE_EVENT) {
            $this->addStandardManagerRecipients((array) $data);
        }
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_AUDIENCE) {
            return;
        }
        $users = PolicyAcknowledgement::getPendingUserIds((int) ($this->obj->fields['id'] ?? 0));
        if (isset($options['users']) && is_array($options['users'])) {
            $users = array_values(array_intersect($users, array_map('intval', $options['users'])));
        }
        foreach ($users as $usersId) {
            $user = new User();
            if (!$user->getFromDB($usersId)) {
                continue;
            }
            $this->addToRecipientsList([
                'users_id' => $usersId,
                'email'    => $user->getDefaultEmail(),
                'language' => (string) ($user->fields['language'] ?? ''),
            ]);
        }
    }

    /**
     * Issue #1592 : le rappel de revue d'une politique rattachée à des normes ne prévient que les
     * personnes qui ont accès à l'une d'elles dans son entité. Les demandes de lecture restent
     * adressées à tout le public de la politique, qui n'a pas besoin de droit sur le plugin.
     */
    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($this->isGenericAddress($infos)) {
            return $this->acceptGenericAddress((string) $event, $infos);
        }
        if (
            $event === Policy::REVIEW_DUE_EVENT
            && !ItemStandard::canReceiveItem(Policy::class, $this->obj->fields ?? [], (int) ($infos['users_id'] ?? 0))
        ) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        /** @var Policy $policy */
        $policy = $this->obj;

        $statuses = Policy::getStatuses();

        $this->data['##policy.action##']     = $events[$event] ?? '';
        $this->data['##policy.title##']      = $policy->fields['title'] ?? '';
        $this->data['##policy.version##']    = $policy->fields['version'] ?? '';
        $this->data['##policy.status##']     = $statuses[$policy->fields['status'] ?? ''] ?? '';
        $this->data['##policy.reviewdate##'] = Html::convDate($policy->fields['next_review_date'] ?? null);
        $campaign = PolicyAcknowledgement::getCurrentCampaign($policy->getID());
        $this->data['##policy.duedate##']    = Html::convDate(
            ($options['due_date'] ?? '') !== '' ? $options['due_date'] : ($campaign['due_date'] ?? null)
        );
        $this->data['##policy.acknowledgeurl##'] = PolicyAcknowledgement::getMineAbsoluteURL();
        $this->data['##policy.url##']        = $this->formatURL(
            $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
            Policy::class . '_' . $policy->getID()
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
            'policy.action'     => _n('Event', 'Events', 1),
            'policy.title'      => __('Title', 'grcmanager'),
            'policy.version'    => __('Version', 'grcmanager'),
            'policy.status'     => __('Status', 'grcmanager'),
            'policy.reviewdate' => __('Next review', 'grcmanager'),
            'policy.duedate'    => __('Acknowledgement deadline', 'grcmanager'),
            'policy.acknowledgeurl' => __('Acknowledgement page URL', 'grcmanager'),
            'policy.url'        => __('URL'),
        ];

        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
