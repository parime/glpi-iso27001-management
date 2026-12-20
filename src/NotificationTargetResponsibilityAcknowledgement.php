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

use GlpiPlugin\Grcmanager\Services\Workspace\PersonalDigestRules;
use NotificationTarget;
use Override;
use User;

/**
 * Issue #1414 : relance des personnes qui n'ont pas encore pris connaissance de leurs
 * responsabilités (ResponsibilityAcknowledgement::sendReminders()). Le message ne cite aucune
 * affectation : chacun ne voit les siennes qu'une fois connecté, dans « Mon espace GRC ». Les
 * textes sont produits dans la langue de chaque destinataire.
 */
class NotificationTargetResponsibilityAcknowledgement extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur (voir NotificationTargetEvidence::TARGET_RESPONSIBLE).
    public const TARGET_PERSON = 1414;

    #[Override]
    public function getEvents()
    {
        return [
            ResponsibilityAcknowledgement::REMINDER_EVENT => __('Responsibilities to acknowledge', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(
            self::TARGET_PERSON,
            __('People who have not acknowledged their responsibilities', 'grcmanager')
        );
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_PERSON) {
            return;
        }
        foreach (array_map('intval', (array) ($options['users'] ?? [])) as $usersId) {
            $user = new User();
            if ($usersId <= 0 || !$user->getFromDB($usersId)) {
                continue;
            }
            $this->addToRecipientsList([
                'users_id' => $usersId,
                'email'    => $user->getDefaultEmail(),
                'language' => (string) ($user->fields['language'] ?? ''),
            ]);
        }
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $tag = 'responsibilityack';
        // Issue #1567 : « système de management » quand ISO 27001 n'est pas active.
        $this->data["##{$tag}.subject##"] = SystemWording::pick(
            __('Please acknowledge your ISMS responsibilities', 'grcmanager'),
            __('Please acknowledge your management system responsibilities', 'grcmanager')
        );
        $this->data["##{$tag}.text##"] = SystemWording::pick(
            __(
                'Activities of the information security management system have been assigned to you, directly or '
                    . 'through one of your groups. Read the list of your activities and roles in My GRC space, then '
                    . 'confirm that you have taken note of them.',
                'grcmanager'
            ),
            __(
                'Activities of the management system have been assigned to you, directly or through one of your '
                    . 'groups. Read the list of your activities and roles in My GRC space, then confirm that you have '
                    . 'taken note of them.',
                'grcmanager'
            )
        );
        $this->data["##{$tag}.action##"] = __('Read and acknowledge my responsibilities', 'grcmanager');
        $this->data["##{$tag}.url##"] = PersonalDigestRules::absoluteUrl(
            ResponsibilityAcknowledgement::getMineURL(),
            (string) ($CFG_GLPI['root_doc'] ?? ''),
            (string) ($CFG_GLPI['url_base'] ?? '')
        );
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'responsibilityack.subject' => __('Subject', 'grcmanager'),
            'responsibilityack.text'    => __('Message', 'grcmanager'),
            'responsibilityack.action'  => __('Link text', 'grcmanager'),
            'responsibilityack.url'     => __('My GRC space page URL', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
