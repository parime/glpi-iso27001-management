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

use NotificationTarget;
use Override;

/**
 * Issue #1893 : rappel avant l'échéance du test de pénétration fondé sur la menace suivant
 * (DoraTlpt::runAlerts()).
 *
 * Quelle que soit la cible (chef de l'équipe chargée du contrôle, profil, groupe...), validateSendTo()
 * n'accepte qu'un compte qui a le droit dédié au TLPT dans l'entité de la fiche.
 */
class NotificationTargetDoraTlpt extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_LEAD = 1893;

    #[Override]
    public function getEvents()
    {
        return [DoraTlpt::EVENT => __('Next TLPT due', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_LEAD, __('Control team lead', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $usersId = (int) ($this->obj->fields['users_id_lead'] ?? 0);
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_LEAD && $usersId > 0) {
            $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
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
     * Le compte $usersId peut-il être prévenu de ce TLPT ($fields : entité, récursivité) ?
     *
     * @param array<string, mixed> $fields
     */
    public static function canReceive(int $usersId, array $fields): bool
    {
        return DoraTestingConfig::tlptEnabled()
            && NotificationSupport::canReceive(
                $usersId,
                (int) ($fields['entities_id'] ?? 0),
                (bool) ($fields['is_recursive'] ?? false),
                [DoraTlpt::RIGHTNAME => READ]
            );
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        /** @var DoraTlpt $tlpt */
        $tlpt = $this->obj;
        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');

        $this->data['##tlpt.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##tlpt.name##'] = (string) ($tlpt->fields['name'] ?? '');
        $this->data['##tlpt.status##'] = DoraTlpt::statusLabels()[$tlpt->currentStatus()] ?? '';
        $this->data['##tlpt.duedate##'] = \Html::convDate((string) ($tlpt->fields['next_due_date'] ?? ''));
        $this->data['##tlpt.lastdate##'] = \Html::convDate((string) ($tlpt->fields['red_end_date'] ?? ''));
        $this->data['##tlpt.advice##'] = __(
            'Contact the competent authority and prepare the next test. The frequency can be changed on the '
                . 'form of the last TLPT if the authority has set another one.',
            'grcmanager'
        );
        $this->data['##tlpt.url##'] = $base . DoraTlpt::getFormURLWithID((int) $tlpt->getID(), false);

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
            'tlpt.action'   => _n('Event', 'Events', 1),
            'tlpt.name'     => __('Code name', 'grcmanager'),
            'tlpt.status'   => __('Status'),
            'tlpt.duedate'  => __('Next TLPT due', 'grcmanager'),
            'tlpt.lastdate' => __('Last TLPT', 'grcmanager'),
            'tlpt.advice'   => __('What to do', 'grcmanager'),
            'tlpt.url'      => __('View the TLPT', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
