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

use Html;
use NotificationTarget;
use Override;

/**
 * Issue #2005 : rappel d'un délai fixé par l'organisme de certification (CertificationReminder).
 *
 * Quelle que soit la cible, validateSendTo() n'accepte qu'un compte qui lit les audits et les
 * non-conformités dans l'entité de l'audit, et a accès à l'une de ses normes.
 */
class NotificationTargetAudit extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_OWNER = 2005;
    public const TARGET_FINDING_OWNERS = 2006;

    #[Override]
    public function getEvents()
    {
        return [CertificationReminder::EVENT => __('Certification body deadline approaching', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_OWNER, __('Audit owner', 'grcmanager'));
        $this->addTarget(self::TARGET_FINDING_OWNERS, __('Owners of the findings still to send', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $users = match ((int) ($data['items_id'] ?? 0)) {
            self::TARGET_OWNER          => [(int) ($this->obj->fields['users_id_responsible'] ?? 0)],
            self::TARGET_FINDING_OWNERS => array_map('intval', (array) ($options['owners'] ?? [])),
            default                     => [],
        };
        foreach ($users as $usersId) {
            if ($usersId > 0) {
                $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
            }
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if (!self::canReceive((int) ($infos['users_id'] ?? 0), $this->obj->fields ?? [])) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    /**
     * @param array<string, mixed> $fields champs de l'audit
     */
    public static function canReceive(int $usersId, array $fields): bool
    {
        return NotificationSupport::canReceive(
            $usersId,
            (int) ($fields['entities_id'] ?? 0),
            (bool) ($fields['is_recursive'] ?? false),
            [Audit::RIGHTNAME => READ, Nonconformity::RIGHTNAME => READ]
        ) && ItemStandard::canReceiveItem(Audit::class, $fields, $usersId);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        $this->data['##auditdeadline.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##auditdeadline.audit##'] = (string) ($this->obj->fields['title'] ?? '');
        $this->data['##auditdeadline.kind##']
            = CertificationReminder::kindLabels()[(string) ($options['kind'] ?? '')] ?? '';
        $this->data['##auditdeadline.duedate##'] = (string) Html::convDate($options['due_date'] ?? null);
        $this->data['##auditdeadline.daysleft##'] = (string) (int) ($options['days'] ?? 0);
        $this->data['##auditdeadline.count##'] = (string) (int) ($options['count'] ?? 0);
        $this->data['##auditdeadline.advice##'] = __(
            'Complete the findings, send the document to the certification body, then record the sending date. '
                . 'Nothing is changed automatically.',
            'grcmanager'
        );
        $this->data['##auditdeadline.url##'] = $base
            . Audit::getFormURLWithID((int) ($this->obj->fields['id'] ?? 0), false);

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
            'auditdeadline.action'   => _n('Event', 'Events', 1),
            'auditdeadline.audit'    => __('Audit', 'grcmanager'),
            'auditdeadline.kind'     => __('Deadline', 'grcmanager'),
            'auditdeadline.duedate'  => __('Due date', 'grcmanager'),
            'auditdeadline.daysleft' => __('Days left', 'grcmanager'),
            'auditdeadline.count'    => __('Findings still to send', 'grcmanager'),
            'auditdeadline.advice'   => __('What to do', 'grcmanager'),
            'auditdeadline.url'      => __('View the audit', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
