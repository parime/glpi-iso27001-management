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
use GlpiPlugin\Grcmanager\Services\License\LicenseExpiryRules;
use Html;
use NotificationTarget;
use Override;
use Software;
use SoftwareLicense;

/**
 * Issue #2007 : licences logicielles arrivant à échéance (LicenseExpiryAlert::runAlerts()), une
 * alerte par entité des licences. Destinataires réglables dans Configuration > Notifications (groupe
 * RSSI par défaut, technicien responsable de chaque licence au choix) ; validateSendTo() n'accepte
 * qu'un compte GLPI qui lit la page des licences logicielles dans l'entité de l'alerte (registres
 * sensibles du plugin, logiciels et licences), quelle que soit la cible.
 */
class NotificationTargetLicenseExpiryAlert extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_CISO_GROUP = 2007;
    public const TARGET_LICENSE_TECH = 20070;

    #[Override]
    public function getEvents()
    {
        return [
            LicenseExpiryAlert::EVENT => __('Software licenses about to expire', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_CISO_GROUP, CisoGroupWording::notificationTarget());
        $this->addTarget(self::TARGET_LICENSE_TECH, __('Technician in charge of the license', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $target = (int) ($data['items_id'] ?? 0);
        $groupsId = AuditTeam::getCisoGroupId();
        if ($target === self::TARGET_CISO_GROUP && $groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
        if ($target === self::TARGET_LICENSE_TECH && $this->obj instanceof LicenseExpiryAlert) {
            foreach (self::technicians(array_column($this->obj->licences(), 'id')) as $usersId) {
                $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
            }
        }
    }

    /**
     * @param list<int> $licenceIds
     * @return list<int>
     */
    private static function technicians(array $licenceIds): array
    {
        global $DB;

        $ids = [];
        if ($licenceIds === []) {
            return $ids;
        }
        foreach (
            $DB->request([
                'SELECT'   => ['users_id_tech'],
                'DISTINCT' => true,
                'FROM'     => SoftwareLicense::getTable(),
                'WHERE'    => ['id' => $licenceIds, 'users_id_tech' => ['>', 0]],
            ]) as $row
        ) {
            $ids[] = (int) $row['users_id_tech'];
        }

        return $ids;
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        $entity = $this->obj instanceof LicenseExpiryAlert ? (int) ($this->obj->fields['entities_id'] ?? 0) : 0;
        $rights = [
            LicenseExpiryAlert::RIGHTNAME => READ,
            Software::$rightname          => READ,
            SoftwareLicense::$rightname   => READ,
        ];
        if (!NotificationSupport::canReceive((int) ($infos['users_id'] ?? 0), $entity, false, $rights)) {
            return false;
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        /** @var LicenseExpiryAlert $alert */
        $alert = $this->obj;
        $licences = $alert->licences();
        $lines = [];
        foreach (array_slice($licences, 0, LicenseExpiryRules::MAX_LISTED) as $licence) {
            $software = $licence['publisher'] !== ''
                ? sprintf(__('%1$s (%2$s)', 'grcmanager'), $licence['software'], $licence['publisher'])
                : $licence['software'];
            $lines[] = sprintf(
                __('- %1$s: license "%2$s" expires on %3$s', 'grcmanager'),
                $software,
                $licence['name'] !== '' ? $licence['name'] : (string) $licence['id'],
                (string) Html::convDate($licence['expire'])
            );
        }
        $more = count($licences) - count($lines);
        if ($more > 0) {
            $lines[] = sprintf(__('Other licenses not listed here: %d', 'grcmanager'), $more);
        }

        $this->data['##licenseexpiry.action##']   = $this->getAllEvents()[$event] ?? '';
        $this->data['##licenseexpiry.entity##']   = (string) Dropdown::getDropdownName(
            'glpi_entities',
            (int) ($alert->fields['entities_id'] ?? 0)
        );
        $this->data['##licenseexpiry.licenses##'] = implode("\n", $lines);
        $this->data['##licenseexpiry.count##']    = (string) count($licences);
        $this->data['##licenseexpiry.advice##']   = __(
            'Renew each license or plan its replacement, then record the new license or the new date in GLPI. A '
                . 'license is reported once per expiration date. Nothing is changed automatically.',
            'grcmanager'
        );
        $this->data['##licenseexpiry.url##']      = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . SoftwareLicenseCompliance::getSearchURL(false);

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            $this->data[$tag] ??= $values['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'licenseexpiry.action'   => _n('Event', 'Events', 1),
            'licenseexpiry.entity'   => _n('Entity', 'Entities', 1),
            'licenseexpiry.licenses' => __('Licenses about to expire', 'grcmanager'),
            'licenseexpiry.count'    => __('Number of licenses about to expire', 'grcmanager'),
            'licenseexpiry.advice'   => __('Advice', 'grcmanager'),
            'licenseexpiry.url'      => __('View the software licenses', 'grcmanager'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
