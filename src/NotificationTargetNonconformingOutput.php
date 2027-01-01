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

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use NotificationTarget;
use Override;

/**
 * Issue #1507 (lot 5) : décision attendue sur un élément de sortie non conforme (ISO 9001, 8.7),
 * envoyée à la personne habilitée quand l'élément se met à attendre sa décision
 * (NonconformingOutput::post_addItem() et post_updateItem()).
 *
 * Quelle que soit la cible (personne habilitée, profil, groupe...), validateSendTo() n'accepte qu'un
 * compte qui, dans l'entité de l'élément, lit la rubrique « Qualité » et a accès à ISO 9001, norme
 * active.
 */
class NotificationTargetNonconformingOutput extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Services\Notification\StandardManagerTargets;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_DECIDER = 1841;

    #[Override]
    public function getEvents()
    {
        return [NonconformingOutput::EVENT => __('Decision expected on a nonconforming output', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_DECIDER, __('Person authorised to decide', 'grcmanager'));
        $this->addStandardManagerTargets();
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $this->addStandardManagerRecipients((array) $data);
        $usersId = (int) ($this->obj->fields['users_id_decision'] ?? 0);
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_DECIDER && $usersId > 0) {
            $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($this->isGenericAddress($infos)) {
            return $this->acceptGenericAddress((string) $event, $infos);
        }
        if (!self::canReceive((int) ($infos['users_id'] ?? 0), $this->obj->fields ?? [])) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    /**
     * Le compte $usersId peut-il être prévenu de l'élément ($fields : entité, récursivité) ? Droit de
     * la rubrique « Qualité » et accès à ISO 9001 sur un même profil dans l'entité, norme active.
     *
     * @param array<string, mixed> $fields
     */
    public static function canReceive(int $usersId, array $fields): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO9001)
            && NonconformingOutput::canDecide(
                $usersId,
                (int) ($fields['entities_id'] ?? 0),
                (bool) ($fields['is_recursive'] ?? false)
            );
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $fields = $this->obj->fields ?? [];
        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        $date = (string) ($fields['detection_date'] ?? '');
        $quantity = trim((string) ($fields['quantity'] ?? ''));
        $description = trim((string) ($fields['description'] ?? ''));

        $this->data['##nonconformingoutput.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##nonconformingoutput.name##'] = (string) ($fields['name'] ?? '');
        $this->data['##nonconformingoutput.detectiondate##'] = $date === '' ? '-' : \Html::convDate($date);
        $this->data['##nonconformingoutput.quantity##'] = $quantity === '' ? '-' : $quantity;
        $this->data['##nonconformingoutput.description##'] = $description === '' ? '-' : $description;
        $this->data['##nonconformingoutput.url##'] = $base
            . NonconformingOutput::getFormURLWithID((int) ($fields['id'] ?? 0), false);
        $this->data['##nonconformingoutput.listurl##'] = $base . NonconformingOutput::getSearchURL(false);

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
            'nonconformingoutput.action'        => _n('Event', 'Events', 1),
            'nonconformingoutput.name'          => __('Product or service', 'grcmanager'),
            'nonconformingoutput.detectiondate' => __('Detection date', 'grcmanager'),
            'nonconformingoutput.quantity'      => __('Quantity or batch', 'grcmanager'),
            'nonconformingoutput.description'   => __('Description'),
            'nonconformingoutput.url'           => __('URL'),
            'nonconformingoutput.listurl'       => NonconformingOutput::getTypeName(2),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
