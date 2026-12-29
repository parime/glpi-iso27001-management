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

use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowDigest;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use Html;
use NotificationTarget;
use Override;

/**
 * Issue #1441 : prévient les gestionnaires du canal d'alerte (profils qui ont le droit de lecture
 * des signalements, dans l'entité des signalements) des nouveaux signalements ou des nouveaux messages
 * d'auteurs, par un avis groupé quotidien (WhistleblowDigest). Le courriel, mis dans la file d'envoi de
 * GLPI, ne contient que leur nombre, la première échéance d'accusé de réception et le lien vers la
 * liste : ni numéro, ni objet, ni catégorie, ni texte.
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
        $digest = is_array($options[WhistleblowDigest::OPTION] ?? null) ? $options[WhistleblowDigest::OPTION] : [];
        $count = max(0, (int) ($digest['count'] ?? 0));
        $oldest = (string) ($digest['oldest'] ?? '');
        if ($oldest === '') {
            $oldest = Rules::publicDate();
        }

        $this->data['##whistleblow.action##'] = $events[$event] ?? '';
        // Balise gardée pour les modèles déjà en place : le nombre remplace le numéro.
        $this->data['##whistleblow.id##'] = (string) $count;
        $this->data['##whistleblow.count##'] = (string) $count;
        $this->data['##whistleblow.ackdue##'] = (string) Html::convDate(Rules::acknowledgementDue($oldest));
        $this->data['##whistleblow.notice##'] = __(
            'For confidentiality, this message does not contain the reports. Open them in GLPI with your account.',
            'grcmanager'
        );
        $moderate = (int) ($digest['moderate'] ?? 0);
        if ($moderate > 0) {
            $this->data['##whistleblow.notice##'] .= ' ' . sprintf(_n(
                '%d report arrived above the hourly limit of the channel: it is marked "To moderate" in the list.',
                '%d reports arrived above the hourly limit of the channel: they are marked "To moderate" in the list.',
                $moderate,
                'grcmanager'
            ), $moderate);
        }
        $this->data['##whistleblow.url##'] = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . WhistleblowReport::getSearchURL(false);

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
            'whistleblow.id'     => __('Number of reports or messages', 'grcmanager'),
            'whistleblow.count'  => __('Number of reports or messages', 'grcmanager'),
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
