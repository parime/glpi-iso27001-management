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
 * Issue #1507 (lot 4) : alerte avant l'échéance de l'étalonnage d'un équipement de mesure, ou de
 * retard (CalibrationPlan::runAlerts()).
 *
 * Quelle que soit la cible (responsable de l'équipement, profil, groupe...), validateSendTo()
 * n'accepte qu'un compte qui, dans l'entité de l'équipement, lit la rubrique « Qualité » et a accès
 * à ISO 9001, norme active.
 */
class NotificationTargetCalibrationPlan extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use \GlpiPlugin\Grcmanager\Services\Notification\StandardManagerTargets;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_RESPONSIBLE = 1840;

    #[Override]
    public function getEvents()
    {
        return [CalibrationPlan::EVENT => __('Measuring equipment to calibrate', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_RESPONSIBLE, __('Responsible for the measuring equipment', 'grcmanager'));
        $this->addStandardManagerTargets();
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $this->addStandardManagerRecipients((array) $data);
        $usersId = (int) ($this->obj->fields['users_id'] ?? 0);
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_RESPONSIBLE && $usersId > 0) {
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
     * Le compte $usersId peut-il être prévenu de l'équipement ($fields : entité, récursivité) ? Droit
     * de la rubrique « Qualité » et accès à ISO 9001 sur un même profil dans l'entité, norme active.
     *
     * @param array<string, mixed> $fields
     */
    public static function canReceive(int $usersId, array $fields): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO9001)
            && NotificationSupport::canReceive(
                $usersId,
                (int) ($fields['entities_id'] ?? 0),
                (bool) ($fields['is_recursive'] ?? false),
                [SectionRights::QUALITY => READ, StandardRights::ISO9001 => READ]
            );
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        /** @var CalibrationPlan $plan */
        $plan = $this->obj;
        $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        $asset = $plan->asset();
        $status = $plan->currentStatus();
        $result = (string) ($plan->fields['last_result'] ?? '');
        $lastDate = (string) ($plan->fields['last_calibration_date'] ?? '');

        $this->data['##calibration.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##calibration.item##'] = $asset === null ? '' : (string) $asset->getName();
        $this->data['##calibration.itemtype##'] = $asset === null ? '' : (string) $asset::getTypeName(1);
        $this->data['##calibration.status##'] = CalibrationPlan::statusLabels()[$status] ?? '';
        $this->data['##calibration.duedate##'] = \Html::convDate((string) ($plan->fields['next_due_date'] ?? ''));
        $this->data['##calibration.lastdate##'] = $lastDate === '' ? '-' : \Html::convDate($lastDate);
        $this->data['##calibration.lastresult##'] = $result === ''
            ? '-'
            : (CalibrationPlan::resultLabels()[$result] ?? '');
        $this->data['##calibration.url##'] = $asset === null
            ? ''
            : $base . $asset::getFormURLWithID((int) $asset->getID(), false);
        $this->data['##calibration.listurl##'] = $base . CalibrationPlan::getSearchURL(false);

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
            'calibration.action'     => _n('Event', 'Events', 1),
            'calibration.item'       => __('Measuring equipment', 'grcmanager'),
            'calibration.itemtype'   => __('Type'),
            'calibration.status'     => __('Status'),
            'calibration.duedate'    => __('Due date', 'grcmanager'),
            'calibration.lastdate'   => __('Last calibration', 'grcmanager'),
            'calibration.lastresult' => __('Result of the last calibration', 'grcmanager'),
            'calibration.url'        => __('URL'),
            'calibration.listurl'    => __('Equipment due for calibration', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
