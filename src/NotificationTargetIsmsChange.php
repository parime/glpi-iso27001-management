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

use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeConfig;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules;
use NotificationTarget;
use Override;

/**
 * Issue #1864 : modification du SMSI à approuver, envoyée aux approbateurs réglés (configuration de
 * GRC Manager) quand une modification est proposée (IsmsChange::post_addItem() et post_updateItem()).
 *
 * Quelle que soit la cible (approbateurs, profil, groupe...), validateSendTo() n'accepte qu'un compte
 * qui peut modifier le registre dans l'entité de la modification, jamais le demandeur.
 */
class NotificationTargetIsmsChange extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Services\Notification\StandardManagerTargets;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_APPROVERS = 1864;

    #[Override]
    public function getEvents()
    {
        return [IsmsChange::EVENT_APPROVAL => __('ISMS change to approve', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_APPROVERS, __('Approvers of the ISMS changes', 'grcmanager'));
        $this->addStandardManagerTargets();
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $this->addStandardManagerRecipients((array) $data);
        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_APPROVERS) {
            return;
        }
        foreach (IsmsChangeConfig::approvers() as $usersId) {
            $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($this->isGenericAddress($infos)) {
            return $this->acceptGenericAddress((string) $event, $infos);
        }
        $usersId = (int) ($infos['users_id'] ?? 0);
        $fields = $this->obj->fields ?? [];
        if ($usersId === (int) ($fields['users_id_requester'] ?? 0) || !IsmsChange::canApproveIn($usersId, $fields)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $fields = $this->obj->fields ?? [];
        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        $planned = (string) ($fields['date_planned'] ?? '');
        $description = trim((string) ($fields['description'] ?? ''));
        $requester = (int) ($fields['users_id_requester'] ?? 0);

        $this->data['##ismschange.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##ismschange.name##'] = (string) ($fields['name'] ?? '');
        $reason = IsmsChangeRules::reason($fields['reason'] ?? '');
        $this->data['##ismschange.reason##'] = IsmsChange::reasonLabels()[$reason];
        $this->data['##ismschange.dateplanned##'] = $planned === '' ? '-' : \Html::convDate($planned);
        $this->data['##ismschange.requester##'] = $requester > 0 ? getUserName($requester) : '-';
        $this->data['##ismschange.description##'] = $description === '' ? '-' : $description;
        $this->data['##ismschange.url##'] = $base . IsmsChange::getFormURLWithID((int) ($fields['id'] ?? 0), false);
        $this->data['##ismschange.listurl##'] = $base . IsmsChange::getSearchURL(false);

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
            'ismschange.action'      => _n('Event', 'Events', 1),
            'ismschange.name'        => __('Change to the management system', 'grcmanager'),
            'ismschange.reason'      => __('Reason for the change', 'grcmanager'),
            'ismschange.dateplanned' => __('Planned date', 'grcmanager'),
            'ismschange.requester'   => __('Requested by', 'grcmanager'),
            'ismschange.description' => __('Description'),
            'ismschange.url'         => __('URL'),
            'ismschange.listurl'     => IsmsChange::getTypeName(2),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
