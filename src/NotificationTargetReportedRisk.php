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
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;
use Html;
use NotificationTarget;
use Override;
use User;
use UserEmail;

/**
 * Issue #872 : la personne qui a signalé un risque est prévenue de la décision du tri. Le message
 * ne cite que son propre signalement, la décision et la réponse écrite : ni le registre ni le
 * risque retenu (la personne n'a souvent aucun droit sur le plugin).
 *
 * Issue #1958 : un nouveau signalement prévient les personnes qui peuvent le trier dans son entité.
 * Quelle que soit la cible choisie par l'administrateur, ce message ne part qu'à un compte qui peut lire
 * le registre des risques dans cette entité ; sans détail par défaut (SensitiveNotification).
 */
class NotificationTargetReportedRisk extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur (voir NotificationTargetEvidence::TARGET_RESPONSIBLE).
    public const TARGET_AUTHOR = 1872;
    public const TARGET_TRIAGERS = 1958;

    #[Override]
    public function getEvents()
    {
        return [
            ReportedRisk::REPORTED_EVENT => __('Reported risk to triage', 'grcmanager'),
            ReportedRisk::DECIDED_EVENT => __('Your risk report has been examined', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        if ($event !== ReportedRisk::REPORTED_EVENT) {
            $this->addTarget(self::TARGET_AUTHOR, __('Person who reported the risk', 'grcmanager'));
        }
        if ($event === '' || $event === ReportedRisk::REPORTED_EVENT) {
            $this->addTarget(
                self::TARGET_TRIAGERS,
                __('People who can triage the reported risks of the entity', 'grcmanager')
            );
        }
    }

    /** @return array<string, mixed> */
    private function reportFields(): array
    {
        return $this->obj instanceof ReportedRisk ? $this->obj->fields : [];
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_TRIAGERS) {
            foreach (ReportedRisk::triageProfiles() as $profileId) {
                // addForProfile() limite aux personnes du profil dans l'entité du signalement.
                $this->addForProfile($profileId);
            }

            return;
        }
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_AUTHOR) {
            return;
        }
        $usersId = (int) ($this->reportFields()['users_id'] ?? 0);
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

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if (
            $event === ReportedRisk::REPORTED_EVENT
            && !NotificationSupport::canReceive(
                (int) ($infos['users_id'] ?? 0),
                (int) ($this->reportFields()['entities_id'] ?? 0),
                false,
                [ReportedRisk::RIGHTNAME => READ]
            )
        ) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        $fields = $this->reportFields();
        $styles = ReportedRisk::statusStyles();

        $this->data['##reportedrisk.action##']  = $events[$event] ?? '';
        $this->data['##reportedrisk.name##']    = (string) ($fields['name'] ?? '');
        $this->data['##reportedrisk.status##']  = $styles[(string) ($fields['status'] ?? '')]['mine'] ?? '';
        $this->data['##reportedrisk.comment##'] = (string) ($fields['decision_comment'] ?? '');
        $this->data['##reportedrisk.mineurl##'] = ReportedRisk::getMineAbsoluteURL();
        $this->addTriageData((string) $event, $fields);

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    /**
     * Issue #1958 : balises du message aux personnes qui trient ; vides pour la décision, dont le
     * destinataire n'a souvent aucun droit sur le registre.
     *
     * @param array<string, mixed> $fields
     */
    private function addTriageData(string $event, array $fields): void
    {
        $id = (int) ($fields['id'] ?? 0);
        $isNew = $event === ReportedRisk::REPORTED_EVENT;
        $severity = ReportedRisk::severityStyles()[(string) ($fields['severity'] ?? '')]['label'] ?? '';
        $values = [
            'date'        => (string) Html::convDateTime($fields['date_creation'] ?? null),
            'entity'      => (string) Dropdown::getDropdownName('glpi_entities', (int) ($fields['entities_id'] ?? 0)),
            'author'      => (string) getUserName((int) ($fields['users_id'] ?? 0)),
            'severity'    => $severity,
            'description' => (string) ($fields['description'] ?? ''),
            'help'        => __(
                'Add it to the risk register, link it to an existing risk or reject it with a reason. The person '
                    . 'who reported it is informed of the decision.',
                'grcmanager'
            ),
            'queueurl'    => ReportedRisk::getReportAbsoluteURL($id),
        ];
        foreach ($values as $tag => $value) {
            $this->data["##reportedrisk.{$tag}##"] = $isNew ? $value : '';
        }
        if ($isNew && SensitiveNotification::isMinimal()) {
            $this->data = SensitiveNotification::reduce($this->data, [
                '##reportedrisk.name##' => sprintf(__('Reported risk no. %d', 'grcmanager'), $id),
            ], ['##reportedrisk.author##', '##reportedrisk.severity##', '##reportedrisk.description##']);
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'reportedrisk.action'  => _n('Event', 'Events', 1),
            'reportedrisk.name'    => __('Title', 'grcmanager'),
            'reportedrisk.status'  => __('Decision', 'grcmanager'),
            'reportedrisk.comment' => __('Answer from the person in charge of risks', 'grcmanager'),
            'reportedrisk.mineurl' => __('My risk reports page URL', 'grcmanager'),
            // Issue #1958 : nouveau signalement seulement.
            'reportedrisk.date'        => __('Date', 'grcmanager'),
            'reportedrisk.entity'      => __('Entity', 'grcmanager'),
            'reportedrisk.author'      => __('Reported by', 'grcmanager'),
            'reportedrisk.severity'    => __('Seriousness as felt by the author', 'grcmanager'),
            'reportedrisk.description' => __('Description', 'grcmanager'),
            'reportedrisk.help'        => __('What to do', 'grcmanager'),
            'reportedrisk.queueurl'    => __('Reports to sort', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
