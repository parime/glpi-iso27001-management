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

namespace GlpiPlugin\Grcmanager\Services\Breach;

use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use Log;
use Notification;
use Notification_NotificationTemplate;
use NotificationEvent;
use NotificationMailing;
use Profile_User;
use QueuedNotification;
use Session;
use User;
use UserEmail;

/**
 * Issue #1960 : message adressé à la personne concernée par une exposition, par la notification GLPI
 * BreachExposure::PERSON_EVENT (désactivée à l'installation).
 *
 * - Un seul message par personne et par envoi, qui réunit toutes ses expositions.
 * - Une exposition n'est jamais envoyée deux fois : la ligne de la personne est verrouillée, les
 *   expositions déjà datées sont écartées, puis la date d'envoi et le message en file d'attente sont
 *   enregistrés dans la même transaction. Aucun message produit : rien n'est daté.
 * - Une exposition sans compte GLPI ou sans adresse n'est pas envoyée ; elle reste sans date dans le
 *   registre du RSSI.
 */
final class PersonNotice
{
    public const SENT = 'sent';
    public const ALREADY_SENT = 'already_sent';
    public const NO_USER = 'no_user';
    public const NO_ADDRESS = 'no_address';
    public const DISABLED = 'disabled';
    public const NOT_QUEUED = 'not_queued';

    /** La notification est active dans au moins une entité, et GLPI envoie des notifications. */
    public static function isEnabled(): bool
    {
        return self::modeEnabled() && countElementsInTable(Notification::getTable(), [
            'itemtype'  => BreachExposure::class,
            'event'     => BreachExposure::PERSON_EVENT,
            'is_active' => 1,
        ]) > 0;
    }

    private static function modeEnabled(): bool
    {
        global $CFG_GLPI;

        return !empty($CFG_GLPI['use_notifications']) && Notification_NotificationTemplate::hasActiveMode();
    }

    /**
     * Raison pour laquelle cette personne ne peut pas recevoir de message, '' sinon.
     */
    public static function obstacle(int $usersId): string
    {
        $user = new User();
        if (
            $usersId <= 0
            || !$user->getFromDB($usersId)
            || empty($user->fields['is_active'])
            || !empty($user->fields['is_deleted'])
        ) {
            return self::NO_USER;
        }
        $entity = self::entityOf($usersId);
        if ($entity === null) {
            return self::NO_USER;
        }
        if (!NotificationMailing::isUserAddressValid((string) UserEmail::getDefaultForUser($usersId))) {
            return self::NO_ADDRESS;
        }

        return self::modeEnabled() && Notification::getNotificationsByEventAndType(
            BreachExposure::PERSON_EVENT,
            BreachExposure::class,
            $entity
        )->count() > 0 ? '' : self::DISABLED;
    }

    /** Explication affichée au RSSI ('' pour un envoi réussi). */
    public static function explain(string $result): string
    {
        return match ($result) {
            self::ALREADY_SENT => __(
                'The person was already notified of this exposure: no second message is sent.',
                'grcmanager'
            ),
            self::NO_USER      => __(
                'No active GLPI user with a profile is linked to this exposure: contact the person yourself.',
                'grcmanager'
            ),
            self::NO_ADDRESS   => __(
                'The user has no valid email address in GLPI: contact the person yourself.',
                'grcmanager'
            ),
            self::DISABLED     => __(
                'The message to the person concerned is not enabled (Setup > Notifications).',
                'grcmanager'
            ),
            self::NOT_QUEUED   => __(
                'No message was created: check the recipients and template of the notification, and the '
                    . 'preferences of the user.',
                'grcmanager'
            ),
            default            => '',
        };
    }

    /**
     * La session voit cette personne : une de ses entités est accessible (même règle que la fiche
     * utilisateur de GLPI). Une exposition sans utilisateur n'a personne à protéger.
     */
    public static function canReach(int $usersId): bool
    {
        if ($usersId <= 0) {
            return true;
        }
        $entities = Profile_User::getUserEntities($usersId, true);

        // Sans aucun profil, la personne n'est dans aucune entité et ne reçoit rien (obstacle()).
        return $entities === [] || (bool) Session::haveAccessToOneOfEntities($entities);
    }

    /**
     * Un seul message à cette personne pour les expositions données, sans celles déjà envoyées.
     *
     * @param list<int> $exposureIds
     * @return array<int, string> exposition => résultat (constantes de la classe)
     */
    public static function send(int $usersId, array $exposureIds): array
    {
        if ($exposureIds === []) {
            return [];
        }
        $obstacle = self::obstacle($usersId);
        if ($obstacle !== '') {
            return array_fill_keys($exposureIds, $obstacle);
        }

        $pending = [];
        // Verrou sur la personne, et non sur une exposition : deux envois simultanés pour elle (tâche
        // planifiée et action du RSSI) se suivent toujours, même avec des expositions différentes.
        $sent = SourceLock::run(
            User::getTable(),
            $usersId,
            static function () use ($usersId, $exposureIds, &$pending): ?bool {
                global $DB;

                $table = BreachExposure::getTable();
                $rows = [];
                foreach (
                    $DB->request([
                        'FROM'  => $table,
                        'WHERE' => ['id' => $exposureIds, 'users_id' => $usersId, 'date_user_notified' => null],
                        'ORDER' => ['breach_date DESC', 'id'],
                    ]) as $row
                ) {
                    $rows[(int) $row['id']] = $row;
                }
                $pending = array_keys($rows);
                if ($rows === []) {
                    return null;
                }
                $now = date('Y-m-d H:i:s');
                $DB->update($table, ['date_user_notified' => $now], ['id' => $pending]);
                if (!self::queue($usersId, $rows)) {
                    return null;
                }
                foreach ($pending as $id) {
                    Log::history($id, BreachExposure::class, [BreachExposure::OPTION_NOTIFIED, '', $now]);
                }

                return true;
            }
        );

        $results = [];
        foreach ($exposureIds as $id) {
            $results[$id] = match (true) {
                !in_array($id, $pending, true) => self::ALREADY_SENT,
                $sent === true                 => self::SENT,
                default                        => self::NOT_QUEUED,
            };
        }

        return $results;
    }

    /**
     * Met le message en file d'attente, et vérifie qu'il y est : un administrateur a pu retirer le
     * destinataire ou le modèle, et la personne refuser les notifications.
     *
     * @param non-empty-array<int, array<string, mixed>> $rows
     */
    private static function queue(int $usersId, array $rows): bool
    {
        $exposure = new BreachExposure();
        if (!$exposure->getFromDB(array_key_first($rows))) {
            return false;
        }
        $criteria = [
            'itemtype' => BreachExposure::class,
            'items_id' => (int) $exposure->getID(),
            'event'    => BreachExposure::PERSON_EVENT,
        ];
        $before = countElementsInTable(QueuedNotification::getTable(), $criteria);
        // Entité de la personne : GLPI n'écrit qu'aux comptes qui ont un profil dans l'entité du message.
        NotificationEvent::raiseEvent(BreachExposure::PERSON_EVENT, $exposure, [
            'entities_id'     => (int) self::entityOf($usersId),
            'person_users_id' => $usersId,
            'exposures'       => array_values($rows),
        ]);

        return countElementsInTable(QueuedNotification::getTable(), $criteria) > $before;
    }

    /** Entité par défaut de la personne, sinon une entité où elle a un profil. */
    private static function entityOf(int $usersId): ?int
    {
        $entities = array_values(Profile_User::getUserEntities($usersId, true, true));

        return $entities === [] ? null : (int) $entities[0];
    }
}
