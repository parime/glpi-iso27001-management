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
use GlpiPlugin\Grcmanager\Services\Backup\BackupAlertRules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules;
use Html;
use NotificationTarget;
use Override;

/**
 * Issue #1637 : sauvegardes attendues non arrivées (BackupAlert::runAlerts()), une alerte par
 * entité des actifs. Destinataires réglables dans Configuration > Notifications (groupe RSSI par
 * défaut, profils, groupes et utilisateurs de GLPI) ; validateSendTo() n'accepte qu'un compte GLPI
 * qui lit la rubrique Sécurité du parc et les ordinateurs dans l'entité de l'alerte, quelle que soit
 * la cible.
 */
class NotificationTargetBackupAlert extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_CISO_GROUP = 1897;

    #[Override]
    public function getEvents()
    {
        return [
            BackupAlert::EVENT => __('Expected backup missing', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_CISO_GROUP, \GlpiPlugin\Grcmanager\CisoGroupWording::notificationTarget());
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
        $entity = $this->obj instanceof BackupAlert ? (int) ($this->obj->fields['entities_id'] ?? 0) : 0;
        $rights = [BackupCoverage::RIGHTNAME => READ, Computer::$rightname => READ];
        if (!NotificationSupport::canReceive((int) ($infos['users_id'] ?? 0), $entity, false, $rights)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $events = $this->getAllEvents();
        /** @var BackupAlert $alert */
        $alert = $this->obj;
        $assets = $alert->assets();

        $lines = [];
        foreach (array_slice($assets, 0, BackupAlertRules::MAX_LISTED) as $asset) {
            $name = $asset['critical']
                ? sprintf(__('%s (critical asset)', 'grcmanager'), $asset['name'])
                : $asset['name'];
            $expected = BackupCoverage::formatHours($asset['max_age_hours']);
            $lines[] = $asset['gap'] === BackupProfileRules::GAP_NO_BACKUP || $asset['last_success'] === ''
                ? sprintf(
                    __('- %1$s: no successful backup known, expected at least every %2$s (profile %3$s)', 'grcmanager'),
                    $name,
                    $expected,
                    $asset['profile']
                )
                : sprintf(
                    __(
                        '- %1$s: last successful backup on %2$s, expected at least every %3$s (profile %4$s)',
                        'grcmanager'
                    ),
                    $name,
                    (string) Html::convDateTime($asset['last_success']),
                    $expected,
                    $asset['profile']
                );
        }
        $more = count($assets) - count($lines);
        if ($more > 0) {
            $lines[] = sprintf(__('Other assets not listed here: %d', 'grcmanager'), $more);
        }

        $entity = (int) ($alert->fields['entities_id'] ?? 0);
        $this->data['##backupalert.action##'] = $events[$event] ?? '';
        $this->data['##backupalert.entity##'] = (string) Dropdown::getDropdownName('glpi_entities', $entity);
        $this->data['##backupalert.assets##'] = implode("\n", $lines);
        $this->data['##backupalert.count##']  = (string) count($assets);
        $this->data['##backupalert.total##']  = (string) (int) ($alert->fields['total'] ?? count($assets));
        $this->data['##backupalert.advice##'] = __(
            'Check the backup jobs of these assets, or adjust their backup profile in the plugin configuration. '
                . 'Each late backup is reported once; it is reported again only if it is resolved and then comes '
                . 'back. Nothing is changed automatically.',
            'grcmanager'
        );
        $this->data['##backupalert.url##']    = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . '/plugins/grcmanager/front/backupcoverage.php#grc-backup-profile-gaps';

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
            'backupalert.action' => _n('Event', 'Events', 1),
            'backupalert.entity' => _n('Entity', 'Entities', 1),
            'backupalert.assets' => __('Assets whose expected backup has not arrived', 'grcmanager'),
            'backupalert.count'  => __('Number of newly reported assets', 'grcmanager'),
            'backupalert.total'  => __('Number of assets with a late backup', 'grcmanager'),
            'backupalert.advice' => __('Advice', 'grcmanager'),
            'backupalert.url'    => __('View the backup coverage', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
