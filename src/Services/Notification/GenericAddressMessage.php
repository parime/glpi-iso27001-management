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

namespace GlpiPlugin\Grcmanager\Services\Notification;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\ReadinessAlert;
use GlpiPlugin\Grcmanager\SoaVersion;
use GlpiPlugin\Grcmanager\StandardManagers;
use Notification_NotificationTemplate;
use NotificationMailing;
use NotificationSetting;
use NotificationTarget;
use Plugin;
use QueuedNotification;
use Session;

/**
 * Issue #2058 : message envoyé à une adresse e-mail générique (qualite@, dpo@...).
 *
 * Une telle adresse n'est pas un compte GLPI : aucun droit ne peut être vérifié, et personne ne sait qui lit
 * la boîte. Elle reçoit donc toujours le même message court, écrit ici : l'événement, le nombre de fiches
 * concernées et le lien, lu ensuite dans GLPI avec les droits de la personne. Le modèle choisi dans la
 * notification n'est pas utilisé pour elle : son objet et son texte sont remplacés à l'entrée dans la file
 * d'attente (replaceQueued(), hook pre_item_add), et aucun document n'est joint.
 */
final class GenericAddressMessage
{
    /** @var array<string, array{name: string, body_text: string, body_html: string}> */
    private static array $pending = [];

    /**
     * Prépare le message de l'adresse, juste avant que GLPI ne le mette dans la file d'attente.
     */
    public static function prepare(
        NotificationTarget $target,
        CommonGLPI $item,
        string $event,
        string $email,
        string $language,
        int $count
    ): void {
        $key = self::key([
            'recipient' => $email, 'itemtype' => $item::class, 'items_id' => self::idOf($item), 'event' => $event,
        ]);
        self::$pending[$key] = self::inLanguage($language, static fn (): array => self::content(
            $target->getSubjectPrefix($event),
            (string) ($target->getAllEvents()[$event] ?? ''),
            $count,
            self::url($target, $item)
        ));
    }

    /** Hook pre_item_add de la file d'attente : le message d'une adresse générique remplace celui du modèle. */
    public static function replaceQueued(QueuedNotification $queued): void
    {
        if (!is_array($queued->input)) {
            return;
        }
        $key = self::key($queued->input);
        if (!isset(self::$pending[$key])) {
            return;
        }
        $queued->input = array_merge($queued->input, self::$pending[$key], [
            'recipientname'    => '',
            'attach_documents' => NotificationSetting::ATTACH_NO_DOCUMENT,
        ]);
        unset($queued->input['documents'], self::$pending[$key]);
    }

    /**
     * Essai demandé depuis le réglage : même forme de message, vers l'adresse enregistrée seulement.
     *
     * @return bool faux si les courriels de GLPI ne sont pas actifs, ou si la file d'attente le refuse
     */
    public static function sendTest(string $email, string $url): bool
    {
        global $CFG_GLPI;

        if (!self::isMailActive() || !NotificationMailing::isUserAddressValid($email)) {
            return false;
        }
        $target = new NotificationTarget(0);
        $sender = $target->getSender();
        $content = self::inLanguage((string) ($CFG_GLPI['language'] ?? ''), static fn (): array => self::content(
            $target->getSubjectPrefix(),
            __('Test message, no action needed', 'grcmanager'),
            0,
            $url
        ));

        return (new NotificationMailing())->sendNotification([
            '_itemtype'                 => '',
            '_items_id'                 => 0,
            '_notificationtemplates_id' => 0,
            '_entities_id'              => 0,
            'from'                      => $sender['email'] ?? '',
            'fromname'                  => $sender['name'] ?? '',
            'subject'                   => $content['name'],
            'content_text'              => $content['body_text'],
            'content_html'              => $content['body_html'],
            'to'                        => $email,
            'toname'                    => '',
            'attach_documents'          => NotificationSetting::ATTACH_NO_DOCUMENT,
        ]);
    }

    /** Les notifications par courriel de GLPI sont-elles actives ? */
    public static function isMailActive(): bool
    {
        global $CFG_GLPI;

        return !empty($CFG_GLPI['use_notifications'])
            && !empty($CFG_GLPI['notifications_' . Notification_NotificationTemplate::MODE_MAIL]);
    }

    /**
     * @return array{name: string, body_text: string, body_html: string}
     */
    private static function content(string $prefix, string $event, int $count, string $url): array
    {
        $lines = [];
        if ($count > 0) {
            $lines[] = sprintf(__('Number of items concerned: %d', 'grcmanager'), $count);
        }
        $lines[] = __(
            'This address is shared and is not a GLPI account: the details can only be read in GLPI, after signing in.',
            'grcmanager'
        );
        $link = __('Open in GLPI', 'grcmanager');

        return [
            'name'      => $prefix . $event,
            'body_text' => implode("\n\n", array_filter([$event, ...$lines, $url !== '' ? $link . "\n" . $url : ''])),
            'body_html' => trim(TemplateRenderer::getInstance()->render(
                '@grcmanager/notifications/generic_address.html.twig',
                ['event' => $event, 'lines' => $lines, 'url' => $url, 'link' => $link]
            )),
        ];
    }

    /** Adresse absolue de la fiche, ou de la liste quand l'objet n'a pas de fiche propre à ouvrir. */
    private static function url(NotificationTarget $target, CommonGLPI $item): string
    {
        $subject = StandardManagers::subject($item);
        if ($subject instanceof Evidence) {
            $subject = $subject->getParent();
        }
        if ($subject === null) {
            return '';
        }
        $path = match (true) {
            $subject instanceof ReadinessAlert  => '/plugins/grcmanager/front/certificationreadiness.php',
            $subject instanceof SoaVersion      => '/plugins/grcmanager/front/soaapproval.php',
            $subject instanceof CalibrationPlan => CalibrationPlan::getSearchURL(false),
            default                             => $subject::getFormURLWithID(self::idOf($subject), false),
        };

        return rtrim($target->getUrlBase(), '/') . $path;
    }

    private static function idOf(CommonGLPI $item): int
    {
        return $item instanceof CommonDBTM ? max(0, (int) $item->getID()) : 0;
    }

    /** @param array<string, mixed> $row */
    private static function key(array $row): string
    {
        return implode('|', [
            mb_strtolower(trim((string) ($row['recipient'] ?? ''))),
            (string) ($row['itemtype'] ?? ''),
            (string) (int) ($row['items_id'] ?? 0),
            (string) ($row['event'] ?? ''),
        ]);
    }

    /**
     * Textes dans la langue de l'adresse (celle de GLPI), la langue de la session étant rétablie ensuite.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private static function inLanguage(string $language, callable $callback): mixed
    {
        $previous = $_SESSION['glpilanguage'] ?? null;
        if ($language === '' || $language === $previous) {
            return $callback();
        }
        try {
            Session::loadLanguage($language);
            Plugin::loadLang('grcmanager', $language);

            return $callback();
        } finally {
            Session::loadLanguage(is_string($previous) ? $previous : '');
            Plugin::loadLang('grcmanager', is_string($previous) ? $previous : null);
        }
    }
}
