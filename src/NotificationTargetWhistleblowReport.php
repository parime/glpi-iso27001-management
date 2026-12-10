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

use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use Html;
use NotificationTarget;
use Override;

/**
 * Issue #1441 : prévient les gestionnaires du canal d'alerte (profils qui ont le droit de lecture
 * des signalements, dans l'entité du signalement) d'un nouveau signalement ou d'un nouveau message
 * de l'auteur. Le courriel, mis dans la file d'envoi de GLPI, ne contient que le numéro, l'échéance
 * de l'accusé de réception et le lien : ni l'objet, ni la catégorie, ni le texte.
 */
class NotificationTargetWhistleblowReport extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Hors de la plage des cibles du cœur (voir NotificationTargetEvidence::TARGET_RESPONSIBLE).
    public const TARGET_HANDLERS = 1441;

    #[Override]
    public function getEvents()
    {
        return [
            WhistleblowChannel::RECEIVED_EVENT => __('New alert report received', 'grcmanager'),
            WhistleblowChannel::MESSAGE_EVENT  => __('New message from the author of an alert report', 'grcmanager'),
        ];
    }

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_HANDLERS, __('People who handle alert reports (dedicated right)', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        global $DB;

        if ((int) ($data['items_id'] ?? 0) !== self::TARGET_HANDLERS) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['profiles_id', 'rights'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => ['name' => WhistleblowReport::RIGHTNAME],
            ]) as $row
        ) {
            if (((int) $row['rights'] & READ) !== 0) {
                // addForProfile() limite aux personnes du profil dans l'entité du signalement.
                $this->addForProfile((int) $row['profiles_id']);
            }
        }
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        global $CFG_GLPI;

        $events = $this->getAllEvents();
        $fields = $this->obj instanceof WhistleblowReport ? $this->obj->fields : [];
        $id = (int) ($fields['id'] ?? 0);
        $received = (string) ($fields['date_creation'] ?? date('Y-m-d H:i:s'));

        $this->data['##whistleblow.action##'] = $events[$event] ?? '';
        $this->data['##whistleblow.id##'] = (string) $id;
        $this->data['##whistleblow.ackdue##'] = (string) Html::convDate(Rules::acknowledgementDue($received));
        $this->data['##whistleblow.notice##'] = __(
            'For confidentiality, this message does not contain the report. Open it in GLPI with your account.',
            'grcmanager'
        );
        $this->data['##whistleblow.url##'] = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . WhistleblowReport::getFormURL(false) . '?id=' . $id;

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
            'whistleblow.action' => _n('Event', 'Events', 1),
            'whistleblow.id'     => __('Report number', 'grcmanager'),
            'whistleblow.ackdue' => __('Acknowledgement of receipt due by', 'grcmanager'),
            'whistleblow.notice' => __('Confidentiality notice', 'grcmanager'),
            'whistleblow.url'    => __('URL'),
        ];
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
