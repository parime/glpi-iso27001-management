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
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules;
use Html;
use NotificationTarget;
use Override;

/**
 * Issue #2013 : échec de la génération planifiée du dossier de preuves (EvidencePackRun) ; issue #2021 :
 * dossier prêt (désactivée au départ), annoncé seulement à qui peut le lire. Destinataires
 * par défaut : la personne responsable et celle qui a réglé la planification, car le compte de la
 * première peut être la cause de l'échec. Quelle que soit la cible, validateSendTo() n'accepte qu'un
 * compte qui lit les mesures dans l'entité du périmètre.
 */
class NotificationTargetEvidencePackRun extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_RESPONSIBLE = 2013;
    public const TARGET_SCHEDULE_AUTHOR = 2014;

    #[Override]
    public function getEvents()
    {
        return [
            EvidencePackRun::EVENT_FAILED => __('Scheduled evidence pack not generated', 'grcmanager'),
            EvidencePackRun::EVENT_READY  => __('Scheduled evidence pack ready', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_RESPONSIBLE, __('Person responsible for the evidence pack', 'grcmanager'));
        $this->addTarget(self::TARGET_SCHEDULE_AUTHOR, __('Person who set up the schedule', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $usersId = match ((int) ($data['items_id'] ?? 0)) {
            self::TARGET_RESPONSIBLE     => (int) ($this->obj->fields['users_id'] ?? 0),
            self::TARGET_SCHEDULE_AUTHOR => EvidencePackRun::scheduleOf(
                (int) ($this->obj->fields['entities_id'] ?? 0)
            )['users_id_author'] ?? 0,
            default                      => 0,
        };
        if ($usersId > 0) {
            $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $usersId = (int) ($infos['users_id'] ?? 0);
        $entity = (int) ($this->obj->fields['entities_id'] ?? 0);
        $rights = [EvidencePack::RIGHTNAME => READ];
        if (!NotificationSupport::canReceive($usersId, $entity, false, $rights)) {
            return false;
        }
        if ($event === EvidencePackRun::EVENT_READY && !$this->canReadPack($usersId)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    /** Un même profil de la personne lui permet-il de lire le dossier, comme sur la page des dossiers ? */
    private function canReadPack(int $usersId): bool
    {
        $packId = (int) ($this->obj->fields['plugin_grcmanager_evidencepacks_id'] ?? 0);

        return UserSessionScope::isUsable($usersId) && in_array(true, UserSessionScope::eachProfile(
            $usersId,
            static fn (): bool => EvidencePack::canRead($packId)
        ), true);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $fields = $this->obj->fields ?? [];
        $entity = (int) ($fields['entities_id'] ?? 0);
        $this->data['##evidencepack.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##evidencepack.perimeter##'] = (string) Dropdown::getDropdownName('glpi_entities', $entity);
        $this->data['##evidencepack.period##'] = (string) Html::convDate($fields['period_start'] ?? null);
        $this->data['##evidencepack.responsible##'] = (string) getUserName((int) ($fields['users_id'] ?? 0));
        $ready = $event === EvidencePackRun::EVENT_READY;
        $this->data['##evidencepack.error##'] = $ready ? '' : EvidencePackRun::errorMessage(
            (string) ($fields['error'] ?? '') ?: EvidencePackScheduleRules::ERROR_UNEXPECTED
        );
        $this->data['##evidencepack.advice##'] = $ready
            ? __(
                'The evidence pack is ready. It is not attached to this message: download it from GLPI, with your '
                    . 'own rights.',
                'grcmanager'
            )
            : __(
                'The generation is tried again every day until it succeeds. The packs already archived are kept.',
                'grcmanager'
            );
        $this->data['##evidencepack.url##'] = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . EvidencePack::getSearchURL(false) . '?entities_id=' . $entity;

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            $this->data[$tag] ??= $values['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'evidencepack.action'      => _n('Event', 'Events', 1),
            'evidencepack.perimeter'   => __('Perimeter (entity)', 'grcmanager'),
            'evidencepack.period'      => __('Start of the period', 'grcmanager'),
            'evidencepack.responsible' => __('Responsible person', 'grcmanager'),
            'evidencepack.error'       => __('Cause of the failure', 'grcmanager'),
            'evidencepack.advice'      => __('What to do', 'grcmanager'),
            'evidencepack.url'         => __('Open the evidence packs', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
