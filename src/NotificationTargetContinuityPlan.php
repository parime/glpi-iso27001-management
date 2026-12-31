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
use Entity;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules as Rules;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalRules;
use Html;
use NotificationTarget;
use Override;

/**
 * Issue #2026 : notifications des plans de continuité et de reprise, désactivées à l'installation.
 * - Demande : aux approbateurs qui n'ont pas répondu, et au remplaçant d'un approbateur absent.
 * - Décision : à la personne qui a soumis la version et au responsable du plan.
 * - Revue proche ou dépassée (ContinuityPlanReminder) : au responsable du plan et au groupe RSSI.
 *
 * Quelle que soit la cible, le message ne part qu'à une personne qui lit la continuité dans l'entité du
 * plan. Seule exception, la demande : son approbateur lit la version figée sur sa propre page.
 */
class NotificationTargetContinuityPlan extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_APPROVERS = 2026;
    public const TARGET_REQUESTER = 2027;
    public const TARGET_OWNER = 2028;
    public const TARGET_CISO_GROUP = 2029;

    #[Override]
    public function getEvents()
    {
        return [
            ContinuityPlanVersion::REQUEST_EVENT  => __('Continuity plan approval requested', 'grcmanager'),
            ContinuityPlanVersion::DECISION_EVENT => __('Continuity plan approval decision', 'grcmanager'),
            ContinuityPlanReminder::EVENT         => __('Continuity plan to review', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        if ($event === ContinuityPlanVersion::REQUEST_EVENT) {
            $this->addTarget(self::TARGET_APPROVERS, __('Designated approvers', 'grcmanager'));
        }
        if ($event === ContinuityPlanVersion::DECISION_EVENT) {
            $this->addTarget(self::TARGET_REQUESTER, __('Person who submitted the version', 'grcmanager'));
        }
        $this->addTarget(self::TARGET_OWNER, __('Owner of the plan', 'grcmanager'));
        $this->addTarget(self::TARGET_CISO_GROUP, CisoGroupWording::notificationTarget());
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $users = [];
        switch ((int) ($data['items_id'] ?? 0)) {
            case self::TARGET_APPROVERS:
                $users = $this->waitingApprovers();
                break;
            case self::TARGET_REQUESTER:
                $users[] = (int) ($this->version()['users_id'] ?? 0);
                break;
            case self::TARGET_OWNER:
                $users[] = (int) ($this->obj->fields['users_id'] ?? 0);
                break;
            case self::TARGET_CISO_GROUP:
                $groupsId = AuditTeam::getCisoGroupId();
                if ($groupsId > 0) {
                    $this->addForGroup(0, $groupsId);
                }
                break;
        }
        foreach (array_unique($users) as $usersId) {
            if ($usersId > 0) {
                $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
            }
        }
    }

    /**
     * Version concernée par le message, sinon la version en attente du plan.
     *
     * @return array<string, mixed>
     */
    private function version(): array
    {
        $planId = (int) ($this->obj->fields['id'] ?? 0);
        $versionId = (int) ($this->options['version_id'] ?? 0);

        return ($versionId > 0
            ? ContinuityPlanVersion::getVersion($planId, $versionId)
            : ContinuityPlanVersion::pending($planId)) ?? [];
    }

    /**
     * Personnes qui peuvent répondre maintenant : approbateurs en attente et remplaçants des absents.
     *
     * @return list<int>
     */
    private function waitingApprovers(): array
    {
        $versionId = (int) ($this->version()['id'] ?? 0);
        $users = [];
        foreach ($versionId > 0 ? ContinuityPlanVersion::getApprovers($versionId) : [] as $approver) {
            if ($approver['status'] !== PolicyApprovalRules::ANSWER_PENDING) {
                continue;
            }
            $holderId = $approver['users_id'];
            $users[] = $holderId;
            foreach (Delegation::substitutesOf($holderId, DelegationRules::TYPE_CONTINUITY_APPROVAL) as $substitute) {
                if (ContinuityPlanVersion::canAnswerOnBehalf($versionId, $holderId, $substitute)) {
                    $users[] = $substitute;
                }
            }
        }

        return array_values(array_unique($users));
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $usersId = (int) ($infos['users_id'] ?? 0);
        $reader = NotificationSupport::canReceive(
            $usersId,
            (int) ($this->obj->fields['entities_id'] ?? 0),
            !empty($this->obj->fields['is_recursive']),
            [ContinuityPlan::RIGHTNAME => READ]
        );
        $approver = $event === ContinuityPlanVersion::REQUEST_EVENT
            && in_array($usersId, $this->waitingApprovers(), true);
        if ($usersId <= 0 || (!$reader && !$approver)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $fields = $this->obj->fields ?? [];
        $version = $this->version();
        $comments = [];
        foreach (isset($version['id']) ? ContinuityPlanVersion::getApprovers((int) $version['id']) : [] as $approver) {
            if ($approver['comment'] !== '') {
                $comments[] = sprintf(__('%1$s: %2$s'), $approver['name'], $approver['comment']);
            }
        }
        $status = ContinuityPlanVersion::versionStatusLabels()[$version['status'] ?? ''][0] ?? '';
        $due = (string) ($options['due_date'] ?? $fields['next_review_date'] ?? '');
        $review = $event === ContinuityPlanReminder::EVENT;

        $this->data['##continuityplan.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##continuityplan.name##'] = (string) ($fields['name'] ?? '');
        $this->data['##continuityplan.type##']
            = ContinuityPlan::typeLabels()[(string) ($fields['plan_type'] ?? '')] ?? '';
        $this->data['##continuityplan.version##'] = (string) ($version['version'] ?? $fields['version'] ?? '');
        $this->data['##continuityplan.entity##'] = (string) Dropdown::getDropdownName(
            Entity::getTable(),
            (int) ($fields['entities_id'] ?? 0)
        );
        $this->data['##continuityplan.owner##'] = (int) ($fields['users_id'] ?? 0) > 0
            ? (string) getUserName((int) $fields['users_id']) : '';
        $this->data['##continuityplan.requester##'] = (int) ($version['users_id'] ?? 0) > 0
            ? (string) getUserName((int) $version['users_id']) : '';
        $this->data['##continuityplan.date##'] = (string) Html::convDateTime($version['date_creation'] ?? null);
        $this->data['##continuityplan.comment##'] = (string) ($version['comment'] ?? '');
        $this->data['##continuityplan.decision##'] = $review ? '' : (string) $status;
        $this->data['##continuityplan.comments##'] = implode("\n", $comments);
        $this->data['##continuityplan.reviewdate##'] = (string) Html::convDate($due);
        $this->data['##continuityplan.reviewstate##'] = match (true) {
            !$review                                                          => '',
            ($options['review_state'] ?? '') === Rules::REVIEW_OVERDUE => _x('deadline passed', 'Overdue', 'grcmanager'),
            default                                                           => __('Due soon', 'grcmanager'),
        };
        $this->data['##continuityplan.advice##'] = $review
            ? __(
                'Check that the plan still matches the organisation, then prepare a new version and have it approved. Nothing is changed automatically.',
                'grcmanager'
            )
            : '';
        $this->data['##continuityplan.approvalurl##'] = ContinuityPlanVersion::getPageURL(true);
        $this->data['##continuityplan.url##'] = $this->formatURL(
            $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
            ContinuityPlan::class . '_' . (int) ($fields['id'] ?? 0)
        );

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            $this->data[$tag] ??= $values['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'continuityplan.action'      => _n('Event', 'Events', 1),
            'continuityplan.name'        => ContinuityPlan::getTypeName(1),
            'continuityplan.type'        => __('Type'),
            'continuityplan.version'     => __('Version', 'grcmanager'),
            'continuityplan.entity'      => Entity::getTypeName(1),
            'continuityplan.owner'       => __('Owner of the plan', 'grcmanager'),
            'continuityplan.requester'   => __('Requester', 'grcmanager'),
            'continuityplan.date'        => __('Request date', 'grcmanager'),
            'continuityplan.comment'     => __('Comment', 'grcmanager'),
            'continuityplan.decision'    => __('Decision', 'grcmanager'),
            'continuityplan.comments'    => __('Comments of the approvers', 'grcmanager'),
            'continuityplan.reviewdate'  => __('Review date', 'grcmanager'),
            'continuityplan.reviewstate' => __('Deadline', 'grcmanager'),
            'continuityplan.approvalurl' => __('Approval page URL', 'grcmanager'),
            'continuityplan.advice'      => __('Advice', 'grcmanager'),
            'continuityplan.url'         => __('Open the continuity plan', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
