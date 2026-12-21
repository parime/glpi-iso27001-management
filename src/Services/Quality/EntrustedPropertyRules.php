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

namespace GlpiPlugin\Grcmanager\Services\Quality;

/**
 * Issue #1691 : règles du registre des biens confiés par les clients ou les prestataires externes
 * (ISO 9001, 8.5.3), sans GLPI ni base.
 *
 * Un bien confié est identifié (propriétaire, élément de GLPI facultatif), vérifié à la réception
 * (état constaté), protégé (conditions convenues) puis restitué. Chaque perte, dommage ou bien devenu
 * inutilisable est un événement daté du bien, avec la date à laquelle le propriétaire a été prévenu.
 * Rien ne change automatiquement : le statut est choisi par l'utilisateur, ces règles refusent
 * seulement un statut incohérent (restitution sans date, bien clos alors qu'un propriétaire n'a pas
 * été prévenu).
 */
final class EntrustedPropertyRules
{
    public const STATUS_HELD = 'held';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_LOST = 'lost';

    public const STATUSES = [self::STATUS_HELD, self::STATUS_RETURNED, self::STATUS_LOST];

    public const OWNER_CUSTOMER = 'customer';
    public const OWNER_PROVIDER = 'provider';

    public const OWNERS = [self::OWNER_CUSTOMER, self::OWNER_PROVIDER];

    public const EVENT_LOSS = 'loss';
    public const EVENT_DAMAGE = 'damage';
    public const EVENT_UNUSABLE = 'unusable';

    public const EVENTS = [self::EVENT_LOSS, self::EVENT_DAMAGE, self::EVENT_UNUSABLE];

    /** Erreurs de la saisie du bien. */
    public const ERROR_OWNER = 'owner';
    public const ERROR_RETURN_BEFORE_RECEPTION = 'return_before_reception';
    public const ERROR_RETURNED_DATE = 'returned_date';
    public const ERROR_RETURNED_BEFORE_RECEPTION = 'returned_before_reception';
    public const ERROR_LOST_WITHOUT_EVENT = 'lost_without_event';
    public const ERROR_OWNER_NOT_INFORMED = 'owner_not_informed';

    /** Erreurs d'un événement. */
    public const EVENT_MISSING_KIND = 'kind';
    public const EVENT_MISSING_DATE = 'event_date';
    public const EVENT_DATE_FUTURE = 'event_date_future';
    public const EVENT_MISSING_DESCRIPTION = 'description';
    public const EVENT_INFORMED_FUTURE = 'informed_future';
    public const EVENT_INFORMED_BEFORE = 'informed_before';

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_HELD;
    }

    public static function owner(mixed $value): string
    {
        return in_array($value, self::OWNERS, true) ? (string) $value : self::OWNER_CUSTOMER;
    }

    public static function event(mixed $value): string
    {
        return in_array($value, self::EVENTS, true) ? (string) $value : '';
    }

    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /**
     * Erreurs du bien : propriétaire nommé (fournisseur de GLPI ou nom), dates dans l'ordre, date de
     * restitution pour un bien restitué, événement enregistré pour un bien perdu ou inutilisable, et
     * propriétaire prévenu de chaque événement avant de clore.
     *
     * @param array<string, mixed> $fields
     * @param list<array<string, mixed>> $events
     * @return list<string>
     */
    public static function errors(array $fields, array $events): array
    {
        $errors = [];
        if ((int) ($fields['suppliers_id'] ?? 0) <= 0 && trim((string) ($fields['owner_name'] ?? '')) === '') {
            $errors[] = self::ERROR_OWNER;
        }
        $received = self::date($fields['received_date'] ?? null);
        $planned = self::date($fields['return_date'] ?? null);
        $returned = self::date($fields['returned_date'] ?? null);
        if ($received !== null && $planned !== null && strcmp($planned, $received) < 0) {
            $errors[] = self::ERROR_RETURN_BEFORE_RECEPTION;
        }
        $status = self::status($fields['status'] ?? '');
        if ($status === self::STATUS_RETURNED && $returned === null) {
            $errors[] = self::ERROR_RETURNED_DATE;
        }
        if ($received !== null && $returned !== null && strcmp($returned, $received) < 0) {
            $errors[] = self::ERROR_RETURNED_BEFORE_RECEPTION;
        }
        if ($status === self::STATUS_LOST && !self::hasDefinitiveEvent($events)) {
            $errors[] = self::ERROR_LOST_WITHOUT_EVENT;
        }
        if ($status !== self::STATUS_HELD && self::uninformed($events) > 0) {
            $errors[] = self::ERROR_OWNER_NOT_INFORMED;
        }

        return $errors;
    }

    /** @param list<array<string, mixed>> $events */
    private static function hasDefinitiveEvent(array $events): bool
    {
        foreach ($events as $event) {
            if (in_array(self::event($event['kind'] ?? ''), [self::EVENT_LOSS, self::EVENT_UNUSABLE], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Événements dont le propriétaire n'a pas encore été prévenu.
     *
     * @param list<array<string, mixed>> $events
     */
    public static function uninformed(array $events): int
    {
        return count(array_filter(
            $events,
            static fn (array $event): bool => self::date($event['owner_informed_date'] ?? null) === null
        ));
    }

    /**
     * Erreurs d'un événement : type, date (pas dans le futur), description, date d'information du
     * propriétaire ni future ni antérieure à l'événement.
     *
     * @param array<string, mixed> $event
     * @return list<string>
     */
    public static function eventErrors(array $event, string $today): array
    {
        $errors = [];
        if (self::event($event['kind'] ?? '') === '') {
            $errors[] = self::EVENT_MISSING_KIND;
        }
        $date = self::date($event['event_date'] ?? null);
        if ($date === null) {
            $errors[] = self::EVENT_MISSING_DATE;
        } elseif (strcmp($date, $today) > 0) {
            $errors[] = self::EVENT_DATE_FUTURE;
        }
        if (trim((string) ($event['description'] ?? '')) === '') {
            $errors[] = self::EVENT_MISSING_DESCRIPTION;
        }
        $informed = self::date($event['owner_informed_date'] ?? null);
        if ($informed !== null && strcmp($informed, $today) > 0) {
            $errors[] = self::EVENT_INFORMED_FUTURE;
        } elseif ($informed !== null && $date !== null && strcmp($informed, $date) < 0) {
            $errors[] = self::EVENT_INFORMED_BEFORE;
        }

        return $errors;
    }

    /**
     * Bien encore détenu dont la restitution prévue est dépassée ?
     *
     * @param array<string, mixed> $fields
     */
    public static function isOverdue(array $fields, string $today): bool
    {
        $planned = self::date($fields['return_date'] ?? null);

        return self::status($fields['status'] ?? '') === self::STATUS_HELD
            && $planned !== null && strcmp($planned, $today) < 0;
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_HELD     => ['color' => 'azure', 'icon' => 'ti-lock-square-rounded'],
            self::STATUS_RETURNED => ['color' => 'green', 'icon' => 'ti-arrow-back-up'],
            default               => ['color' => 'red', 'icon' => 'ti-alert-triangle'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function eventStyle(string $kind): array
    {
        return match (self::event($kind)) {
            self::EVENT_LOSS   => ['color' => 'red', 'icon' => 'ti-help-hexagon'],
            self::EVENT_DAMAGE => ['color' => 'orange', 'icon' => 'ti-hammer'],
            default            => ['color' => 'purple', 'icon' => 'ti-ban'],
        };
    }
}
