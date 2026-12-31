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

use Computer;
use Dropdown;
use NotificationTarget;
use Override;

/**
 * Issue #2017 : dossier surveillé illisible ou rapports refusés (ScanFolder::read()), un message par lecture
 * et par dossier. Destinataires réglables dans Configuration > Notifications (groupe RSSI par défaut) ;
 * validateSendTo() n'accepte qu'un compte GLPI qui lit la rubrique Sécurité du parc et les ordinateurs dans
 * l'entité du dossier. Le chemin sur le serveur n'est pas donné, seulement le nom du réglage.
 */
class NotificationTargetScanFolder extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_CISO_GROUP = 2017;

    /** Fichiers nommés au plus dans un message. */
    private const MAX_LISTED = 20;

    #[Override]
    public function getEvents()
    {
        return [ScanFolder::EVENT => __('Security test reports not read', 'grcmanager')];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_CISO_GROUP, CisoGroupWording::notificationTarget());
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $groupsId = AuditTeam::getCisoGroupId();
        if ((int) ($data['items_id'] ?? 0) === self::TARGET_CISO_GROUP && $groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $entity = $this->obj instanceof ScanFolder ? (int) ($this->obj->fields['entities_id'] ?? 0) : 0;
        $rights = [ScannerImport::RIGHTNAME => READ, Computer::$rightname => READ];
        if (!NotificationSupport::canReceive((int) ($infos['users_id'] ?? 0), $entity, false, $rights)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $folder = $this->obj instanceof ScanFolder ? $this->obj : new ScanFolder();
        $lines = [];
        $error = (string) ($folder->fields['last_error'] ?? '');
        if ($error !== '') {
            $lines[] = '- ' . ScanFolder::reasonLabel($error);
        }
        $problems = $folder->problems();
        foreach (array_slice($problems, 0, self::MAX_LISTED) as $problem) {
            $lines[] = sprintf('- %1$s: %2$s', $problem['file'], ScanFolder::reasonLabel($problem['reason']));
        }
        if (count($problems) > self::MAX_LISTED) {
            $lines[] = sprintf(__('Other files: %d', 'grcmanager'), count($problems) - self::MAX_LISTED);
        }
        $entity = (int) ($folder->fields['entities_id'] ?? 0);
        $this->data['##scanfolder.action##'] = $this->getAllEvents()[$event] ?? '';
        $this->data['##scanfolder.name##'] = (string) ($folder->fields['name'] ?? '');
        $this->data['##scanfolder.entity##'] = (string) Dropdown::getDropdownName('glpi_entities', $entity);
        $this->data['##scanfolder.problems##'] = implode("\n", $lines);
        $this->data['##scanfolder.advice##'] = __(
            'Each problem is reported once. The other reports of the folder are read normally, and no file is deleted.',
            'grcmanager'
        );
        $this->data['##scanfolder.url##'] = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . '/plugins/grcmanager/front/scannerimport.php#grc-scan-folders';

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            $this->data[$tag] ??= $values['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'scanfolder.action'   => _n('Event', 'Events', 1),
            'scanfolder.name'     => __('Watched folder', 'grcmanager'),
            'scanfolder.entity'   => _n('Entity', 'Entities', 1),
            'scanfolder.problems' => __('Problems found', 'grcmanager'),
            'scanfolder.advice'   => __('Advice', 'grcmanager'),
            'scanfolder.url'      => __('View the automatic readings', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
