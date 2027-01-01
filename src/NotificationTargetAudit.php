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
 * Issue #2013 : rapport d'audit interne remis à la direction (AuditManagement).
 *
 * Quelle que soit la cible, validateSendTo() n'accepte qu'un compte qui lit les audits (et, pour un
 * délai, les non-conformités) dans l'entité de l'audit, et a accès à l'une de ses normes.
 */
class NotificationTargetAudit extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Services\Notification\StandardManagerTargets;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_OWNER = 2005;
    public const TARGET_FINDING_OWNERS = 2006;
    public const TARGET_MANAGEMENT = 2007;
    public const TARGET_DELIVERY_RECIPIENT = 2008;

    #[Override]
    public function getEvents()
    {
        return [
            CertificationReminder::EVENT => __('Certification body deadline approaching', 'grcmanager'),
            AuditManagement::EVENT       => __('Audit report delivered to management', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_OWNER, __('Audit owner', 'grcmanager'));
        if ($event !== AuditManagement::EVENT) {
            $this->addTarget(self::TARGET_FINDING_OWNERS, __('Owners of the findings still to send', 'grcmanager'));
        }
        if ($event !== CertificationReminder::EVENT) {
            $this->addTarget(
                self::TARGET_MANAGEMENT,
                __('Management receiving the audit reports (plugin configuration)', 'grcmanager')
            );
            $this->addTarget(self::TARGET_DELIVERY_RECIPIENT, __('Recipient of the report', 'grcmanager'));
        }
        $this->addStandardManagerTargets();
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $this->addStandardManagerRecipients((array) $data);
        $users = match ((int) ($data['items_id'] ?? 0)) {
            self::TARGET_OWNER          => [(int) ($this->obj->fields['users_id_responsible'] ?? 0)],
            self::TARGET_FINDING_OWNERS => array_map('intval', (array) ($options['owners'] ?? [])),
            self::TARGET_MANAGEMENT     => $this->obj instanceof Audit
                ? array_keys(AuditManagement::members($this->obj))
                : [],
            self::TARGET_DELIVERY_RECIPIENT => [(int) ($options['recipient'] ?? 0)],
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
        if ($this->isGenericAddress($infos)) {
            return $this->acceptGenericAddress((string) $event, $infos);
        }
        if (!self::canReceive((int) ($infos['users_id'] ?? 0), $this->obj->fields ?? [], (string) $event)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    /**
     * @param array<string, mixed> $fields champs de l'audit
     */
    public static function canReceive(int $usersId, array $fields, string $event = ''): bool
    {
        // Le message de remise du rapport ne dit rien des constats.
        $rights = [Audit::RIGHTNAME => READ]
            + ($event === AuditManagement::EVENT ? [] : [Nonconformity::RIGHTNAME => READ]);

        return NotificationSupport::canReceive(
            $usersId,
            (int) ($fields['entities_id'] ?? 0),
            (bool) ($fields['is_recursive'] ?? false),
            $rights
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
        $url = $base . Audit::getFormURLWithID((int) ($this->obj->fields['id'] ?? 0), false);
        $this->data['##auditdeadline.url##'] = $url;
        $recipient = (int) ($options['recipient'] ?? 0);
        $this->data['##auditreport.action##'] = $this->data['##auditdeadline.action##'];
        $this->data['##auditreport.audit##'] = $this->data['##auditdeadline.audit##'];
        $this->data['##auditreport.date##'] = (string) Html::convDate($options['delivery_date'] ?? null);
        $this->data['##auditreport.recipient##'] = $recipient > 0 ? (string) getUserName($recipient) : '';
        $this->data['##auditreport.advice##'] = __(
            'Open the audit to read its conclusions. The report itself is not attached to this message.',
            'grcmanager'
        );
        $this->data['##auditreport.url##'] = $url;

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
            'auditreport.action'     => _n('Event', 'Events', 1),
            'auditreport.audit'      => __('Audit', 'grcmanager'),
            'auditreport.date'       => __('Delivery date', 'grcmanager'),
            'auditreport.recipient'  => __('Recipient', 'grcmanager'),
            'auditreport.advice'     => __('What to do', 'grcmanager'),
            'auditreport.url'        => __('View the audit', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
