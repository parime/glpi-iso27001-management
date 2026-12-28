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

use Appliance;
use Change;
use GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables as Tables;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAssuranceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Availability;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCapacityRules as Capacity;
use Html;
use Log;
use Session;
use SoftwareLicense;
use Ticket;
use User;

/**
 * Issue #1900 : écritures de l'onglet « Disponibilité et capacité » d'une application. La page qui poste
 * (front/serviceassurance.form.php) a vérifié les droits sur l'application ; chaque méthode vérifie que la
 * ligne visée est bien celle de cette application, et que les objets liés sont lisibles.
 *
 * Chaque méthode renvoie un message d'erreur, ou null si c'est enregistré. L'auteur vient de la session.
 */
final class ServiceAssuranceActions
{
    // ------------------------------------------------------------------ Objectif et revue.

    /** @param array<string, mixed> $input */
    public static function saveService(Appliance $service, array $input): ?string
    {
        global $DB;

        $id = (int) $service->getID();
        $current = ServiceAssurance::getService($id);
        $target = null;
        if (self::text($input, 'target') !== '') {
            $target = Availability::parseRate($input['target']);
            if ($target === null || $target === 0) {
                return __('The target is a percentage above 0 and up to 100, for example 99.5.', 'grcmanager');
            }
        }
        $calendar = max(0, (int) ($input['calendars_id'] ?? 0));
        // Un calendrier inchangé est gardé, même s'il n'est plus proposé pour cette entité.
        if (
            $calendar > 0 && $calendar !== (int) ($current['calendars_id'] ?? 0)
            && !isset(ServiceAssurance::calendarChoices($service)[$calendar])
        ) {
            return __('Choose a calendar of the entity of the service.', 'grcmanager');
        }
        $owner = self::user($input);
        if ($owner === null) {
            return __('This person does not exist.', 'grcmanager');
        }
        $now = ServiceAssurance::now();
        $values = [
            'target'        => $target === null ? null : Availability::toDecimal($target),
            'calendars_id'  => $calendar,
            'users_id'      => $owner,
            'comment'       => self::text($input, 'comment'),
            'demand'        => self::text($input, 'demand'),
            'review_months' => Settings::number('service_assurance_review_months', $input['review_months'] ?? null),
            'date_mod'      => $now,
        ];
        $saved = $current === null
            ? $DB->insert(Tables::SERVICES, $values + ['appliances_id' => $id, 'date_creation' => $now])
            : $DB->update(Tables::SERVICES, $values, ['appliances_id' => $id]);

        return self::done($id, (bool) $saved, sprintf(
            __('Availability target: %s', 'grcmanager'),
            $target === null ? __('none', 'grcmanager') : ServiceAssurance::rateLabel($target)
        ));
    }

    /** @param array<string, mixed> $input */
    public static function recordReview(Appliance $service, array $input): ?string
    {
        global $DB;

        $id = (int) $service->getID();
        $comment = self::text($input, 'review_comment');
        if ($comment === '') {
            return __('Write the conclusion of the review.', 'grcmanager');
        }
        $now = ServiceAssurance::now();
        $saved = $DB->update(Tables::SERVICES, [
            'date_review'     => substr($now, 0, 10),
            'users_id_review' => (int) Session::getLoginUserID(),
            'review_comment'  => $comment,
            'date_mod'        => $now,
        ], ['appliances_id' => $id]);

        return self::done($id, (bool) $saved, sprintf(__('Capacity plan reviewed: %s', 'grcmanager'), $comment));
    }

    // ------------------------------------------------------------------ Arrêts.

    /**
     * Ajoute ou modifie un arrêt. Sans aucune date, un ticket choisi donne les siennes (ouverture et
     * résolution). Les mois confirmés que l'arrêt touche sont à confirmer de nouveau.
     *
     * @param array<string, mixed> $input
     */
    public static function saveOutage(Appliance $service, array $input): ?string
    {
        global $DB;

        $id = (int) $service->getID();
        $outageId = max(0, (int) ($input['id'] ?? 0));
        $current = self::ownRow(Tables::OUTAGES, $service, $outageId);
        if ($outageId > 0 && $current === null) {
            return self::missingRow();
        }
        $ticketsId = self::linkedItem($service, Ticket::class, $input['tickets_id'] ?? null, $current);
        $changesId = self::linkedItem($service, Change::class, $input['changes_id'] ?? null, $current);
        if ($ticketsId === null || $changesId === null) {
            return __('Choose a ticket or a change linked to this appliance that you can view.', 'grcmanager');
        }
        $begin = self::text($input, 'date_begin');
        $end = self::text($input, 'date_end');
        if ($begin === '' && $end === '') {
            $ticket = ServiceAssurance::readable(Ticket::class, $ticketsId);
            $begin = (string) ($ticket->fields['date'] ?? '');
            $end = (string) ($ticket->fields['solvedate'] ?? '');
        }
        $values = [
            'date_begin' => Availability::dateTime($begin),
            'date_end'   => Availability::dateTime($end),
            'is_planned' => (int) !empty($input['is_planned']),
            'comment'    => self::text($input, 'comment'),
            'tickets_id' => $ticketsId,
            'changes_id' => $changesId,
            'date_mod'   => ServiceAssurance::now(),
        ];
        $after = ServiceAssurance::outage($values);
        $refusal = $end !== '' && $values['date_end'] === null
            ? Availability::REFUSED_END
            : Availability::outageRefusal(
                $values['date_begin'] === null ? null : $after['start'],
                $after['end'],
                $after['planned'],
                (int) strtotime(ServiceAssurance::now())
            );
        if ($refusal !== null) {
            return self::outageMessage($refusal);
        }
        $saved = $current === null
            ? $DB->insert(Tables::OUTAGES, $values + [
                'appliances_id' => $id,
                'users_id'      => (int) Session::getLoginUserID(),
                'date_creation' => ServiceAssurance::now(),
            ])
            : $DB->update(Tables::OUTAGES, $values, ['id' => $outageId]);
        self::markStale($id, $current, $values);

        return self::done($id, (bool) $saved, sprintf(
            __('Outage recorded, from %1$s to %2$s', 'grcmanager'),
            Html::convDateTime($values['date_begin']),
            $values['date_end'] === null ? __('(in progress)', 'grcmanager') : Html::convDateTime($values['date_end'])
        ));
    }

    public static function deleteOutage(Appliance $service, int $outageId): ?string
    {
        global $DB;

        $id = (int) $service->getID();
        $current = self::ownRow(Tables::OUTAGES, $service, $outageId);
        if ($current === null) {
            return self::missingRow();
        }
        $deleted = $DB->delete(Tables::OUTAGES, ['id' => $outageId]);
        self::markStale($id, $current, null);

        return self::done($id, (bool) $deleted, sprintf(
            __('Outage of %s deleted', 'grcmanager'),
            Html::convDateTime((string) $current['date_begin'])
        ));
    }

    /**
     * Un mois confirmé d'après le journal des arrêts ne vaut plus quand ces arrêts changent. Un taux relevé
     * dans un outil n'en dépend pas.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private static function markStale(int $id, ?array $before, ?array $after): void
    {
        global $DB;

        $months = Availability::affectedMonths(
            $before === null ? null : ServiceAssurance::outage($before),
            $after === null ? null : ServiceAssurance::outage($after),
            (int) strtotime(ServiceAssurance::now()),
            ServiceAssurance::zone()
        );
        if ($months !== []) {
            $DB->update(Tables::MONTHS, ['is_stale' => 1], [
                'appliances_id' => $id, 'month' => $months, 'source' => Availability::SOURCE_OUTAGES,
            ]);
        }
    }

    private static function outageMessage(string $refusal): string
    {
        return match ($refusal) {
            Availability::REFUSED_START       => __(
                'Give the start of the outage, or choose a ticket to use its dates.',
                'grcmanager'
            ),
            Availability::REFUSED_END         => __('The end of the outage is not a valid date.', 'grcmanager'),
            Availability::REFUSED_ORDER       => __('The outage must end after it starts.', 'grcmanager'),
            Availability::REFUSED_FUTURE      => __('Only a planned outage can be in the future.', 'grcmanager'),
            Availability::REFUSED_PLANNED_END => __('Give the end of the planned outage.', 'grcmanager'),
            default                           => __(
                'An outage longer than two years is not accepted: check the dates.',
                'grcmanager'
            ),
        };
    }

    // ------------------------------------------------------------------ Mois.

    /** Confirme un mois terminé : le journal des arrêts est complet, le taux calculé et l'objectif sont figés. */
    public static function confirmMonth(Appliance $service, mixed $rawMonth): ?string
    {
        $month = self::completeMonth($rawMonth);
        if ($month === null) {
            return self::monthRefused();
        }
        $id = (int) $service->getID();
        $figures = ServiceAssurance::figures(
            (int) (ServiceAssurance::getService($id)['calendars_id'] ?? 0),
            ServiceAssurance::rows(Tables::OUTAGES, ['appliances_id' => $id]),
            $month
        );

        return self::storeMonth($id, $month, $figures['rate'], [
            'source'          => Availability::SOURCE_OUTAGES,
            'service_seconds' => $figures['service'],
            'planned_seconds' => $figures['planned'],
            'down_seconds'    => $figures['down'],
            'comment'         => '',
        ]);
    }

    /**
     * Enregistre le taux d'un mois terminé, lu par la personne dans son outil de supervision.
     *
     * @param array<string, mixed> $input
     */
    public static function enterRate(Appliance $service, array $input): ?string
    {
        $month = self::completeMonth($input['month'] ?? null);
        if ($month === null) {
            return self::monthRefused();
        }
        $rate = Availability::parseRate($input['rate'] ?? null);
        if ($rate === null) {
            return __('The availability is a percentage from 0 to 100, for example 99.95.', 'grcmanager');
        }
        $source = mb_substr(self::text($input, 'source'), 0, 255);
        if ($source === '') {
            return __('Say where the value comes from: tool and report.', 'grcmanager');
        }

        return self::storeMonth((int) $service->getID(), $month, $rate, [
            'source'          => Availability::SOURCE_ENTERED,
            'service_seconds' => 0,
            'planned_seconds' => 0,
            'down_seconds'    => 0,
            'comment'         => $source,
        ]);
    }

    /** @param array<string, int|string> $values */
    private static function storeMonth(int $id, string $month, ?int $rate, array $values): ?string
    {
        global $DB;

        $saved = $DB->updateOrInsert(Tables::MONTHS, $values + [
            'rate'     => $rate === null ? null : Availability::toDecimal($rate),
            // Objectif du moment : le changer ensuite ne réécrit pas les mois passés.
            'target'   => ServiceAssurance::getService($id)['target'] ?? null,
            'is_stale' => 0,
            'users_id' => (int) Session::getLoginUserID(),
            'date_mod' => ServiceAssurance::now(),
        ], ['appliances_id' => $id, 'month' => $month]);

        return self::done($id, (bool) $saved, sprintf(
            __('Availability of %1$s confirmed: %2$s', 'grcmanager'),
            $month,
            $rate === null ? __('no service hours', 'grcmanager') : ServiceAssurance::rateLabel($rate)
        ));
    }

    /** Mois terminé, parmi les 24 derniers. */
    private static function completeMonth(mixed $raw): ?string
    {
        $month = Availability::month($raw);
        $now = (int) strtotime(ServiceAssurance::now());
        $zone = ServiceAssurance::zone();

        return $month !== null && Availability::isComplete($month, $now, $zone)
            && in_array($month, Availability::lastMonths(25, $now, $zone), true) ? $month : null;
    }

    private static function monthRefused(): string
    {
        return __('Only a finished month of the last two years can be confirmed.', 'grcmanager');
    }

    // ------------------------------------------------------------------ Plan de capacité.

    /** @param array<string, mixed> $input */
    public static function saveCapacity(Appliance $service, array $input): ?string
    {
        global $DB;

        $id = (int) $service->getID();
        $rowId = max(0, (int) ($input['id'] ?? 0));
        $current = self::ownRow(Tables::CAPACITIES, $service, $rowId);
        if ($rowId > 0 && $current === null) {
            return self::missingRow();
        }
        $name = mb_substr(self::text($input, 'name'), 0, 255);
        if ($name === '') {
            return __('Give the resource a name.', 'grcmanager');
        }
        $license = max(0, (int) ($input['softwarelicenses_id'] ?? $current['softwarelicenses_id'] ?? 0));
        if (
            $license > 0 && $license !== (int) ($current['softwarelicenses_id'] ?? 0)
            && !isset(ServiceAssurance::licenseChoices($service)[$license])
        ) {
            return __('Choose a license of the entity of the service that you can view.', 'grcmanager');
        }
        // Sans quantité saisie, la licence choisie donne son nombre de postes.
        $capacity = self::text($input, 'capacity') === ''
            ? (float) (ServiceAssurance::readable(SoftwareLicense::class, $license)->fields['number'] ?? 0)
            : Capacity::amount($input['capacity']);
        if ($capacity === null || $capacity <= 0) {
            return __('Give the available capacity: a number above 0.', 'grcmanager');
        }
        $change = self::linkedItem($service, Change::class, $input['changes_id'] ?? null, $current);
        $owner = self::user($input);
        if ($change === null || $owner === null) {
            return __(
                'Choose a change linked to this appliance that you can view, and an existing person.',
                'grcmanager'
            );
        }
        $date = self::text($input, 'action_date');
        if ($date !== '' && Capacity::day($date) === null) {
            return __('The date is not valid.', 'grcmanager');
        }
        $values = [
            'name'                => $name,
            'kind'                => Capacity::kind($input['kind'] ?? null),
            'unit'                => mb_substr(self::text($input, 'unit'), 0, 32),
            'capacity'            => $capacity,
            'threshold'           => Settings::number('service_assurance_threshold', $input['threshold'] ?? null),
            'softwarelicenses_id' => $license,
            'users_id'            => $owner,
            'action'              => self::text($input, 'action_text'),
            'action_date'         => $date === '' ? null : $date,
            'changes_id'          => $change,
            'date_mod'            => ServiceAssurance::now(),
        ];
        $saved = $current === null
            ? $DB->insert(Tables::CAPACITIES, $values + [
                'appliances_id' => $id, 'date_creation' => ServiceAssurance::now(),
            ])
            : $DB->update(Tables::CAPACITIES, $values, ['id' => $rowId]);

        return self::done($id, (bool) $saved, sprintf(__('Capacity plan, resource saved: %s', 'grcmanager'), $name));
    }

    public static function deleteCapacity(Appliance $service, int $rowId): ?string
    {
        global $DB;

        $current = self::ownRow(Tables::CAPACITIES, $service, $rowId);
        if ($current === null) {
            return self::missingRow();
        }
        $DB->delete(Tables::MEASURES, [Tables::CAPACITY_FK => $rowId]);
        $deleted = $DB->delete(Tables::CAPACITIES, ['id' => $rowId]);

        return self::done((int) $service->getID(), (bool) $deleted, sprintf(
            __('Capacity plan, resource deleted: %s', 'grcmanager'),
            (string) $current['name']
        ));
    }

    /** @param array<string, mixed> $input */
    public static function addMeasure(Appliance $service, array $input): ?string
    {
        $row = self::ownRow(Tables::CAPACITIES, $service, (int) ($input['id'] ?? 0));
        if ($row === null) {
            return self::missingRow();
        }
        $date = Capacity::day($input['date_measure'] ?? null);
        if ($date === null || $date > substr(ServiceAssurance::now(), 0, 10)) {
            return __('Give the date of the measure, today at the latest.', 'grcmanager');
        }
        $used = Capacity::amount($input['used'] ?? null);
        if ($used === null) {
            return __('Give the quantity used: a number, 0 or more.', 'grcmanager');
        }

        return self::storeMeasure($service, $row, $date, $used, (float) $row['capacity'], false);
    }

    /** Lit dans GLPI le nombre de postes de la licence liée et ses affectations du jour. */
    public static function readLicense(Appliance $service, int $rowId): ?string
    {
        global $DB;

        $row = self::ownRow(Tables::CAPACITIES, $service, $rowId);
        if ($row === null) {
            return self::missingRow();
        }
        $licenseId = (int) $row['softwarelicenses_id'];
        $seats = (int) (ServiceAssurance::readable(SoftwareLicense::class, $licenseId)->fields['number'] ?? 0);
        if ($seats <= 0) {
            return __('This license cannot be read, or its number of seats is unlimited.', 'grcmanager');
        }
        $used = countElementsInTable(
            'glpi_items_softwarelicenses',
            ['softwarelicenses_id' => $licenseId, 'is_deleted' => 0]
        ) + countElementsInTable('glpi_softwarelicenses_users', ['softwarelicenses_id' => $licenseId]);
        $DB->update(
            Tables::CAPACITIES,
            ['capacity' => $seats, 'date_mod' => ServiceAssurance::now()],
            ['id' => $rowId]
        );
        $today = substr(ServiceAssurance::now(), 0, 10);

        return self::storeMeasure($service, $row, $today, (float) $used, (float) $seats, true);
    }

    /** @param array<string, mixed> $row ressource */
    private static function storeMeasure(
        Appliance $service,
        array $row,
        string $date,
        float $used,
        float $capacity,
        bool $automatic
    ): ?string {
        global $DB;

        // Une mesure par jour : une nouvelle saisie du même jour corrige la précédente.
        $saved = $DB->updateOrInsert(Tables::MEASURES, [
            'used'          => $used,
            'capacity'      => $capacity,
            'is_automatic'  => (int) $automatic,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => ServiceAssurance::now(),
        ], [Tables::CAPACITY_FK => (int) $row['id'], 'date_measure' => $date]);

        return self::done((int) $service->getID(), (bool) $saved, sprintf(
            __('Capacity plan, %1$s: %2$s used out of %3$s', 'grcmanager'),
            (string) $row['name'],
            ServiceAssurance::amountLabel($used),
            ServiceAssurance::amountLabel($capacity)
        ));
    }

    public static function deleteMeasure(Appliance $service, int $measureId): ?string
    {
        global $DB;

        $measure = ServiceAssurance::rows(Tables::MEASURES, ['id' => $measureId])[0] ?? null;
        $row = self::ownRow(Tables::CAPACITIES, $service, (int) ($measure[Tables::CAPACITY_FK] ?? 0));
        if ($measure === null || $row === null) {
            return self::missingRow();
        }

        return self::done(
            (int) $service->getID(),
            (bool) $DB->delete(Tables::MEASURES, ['id' => $measureId]),
            sprintf(
                __('Capacity plan, %1$s: measure of %2$s deleted', 'grcmanager'),
                (string) $row['name'],
                Html::convDate((string) $measure['date_measure'])
            )
        );
    }

    // ------------------------------------------------------------------ Outils.

    /** @return array<string, mixed>|null ligne de cette application, null si elle est à une autre */
    private static function ownRow(string $table, Appliance $service, int $rowId): ?array
    {
        return $rowId <= 0 ? null
            : ServiceAssurance::rows($table, ['id' => $rowId, 'appliances_id' => (int) $service->getID()])[0] ?? null;
    }

    /**
     * Ticket ou changement choisi : lié à l'application et lisible, ou inchangé. Sans champ envoyé (élément
     * actuel caché à la personne), le lien reste.
     *
     * @param class-string<Ticket>|class-string<Change> $itemtype
     * @param array<string, mixed>|null $row ligne actuelle
     */
    private static function linkedItem(Appliance $service, string $itemtype, mixed $raw, ?array $row): ?int
    {
        $current = (int) ($row[$itemtype::getForeignKeyField()] ?? 0);
        $wanted = $raw === null ? $current : max(0, (int) $raw);

        return $wanted === 0 || $wanted === $current
            || isset(ServiceAssurance::linkedChoices($service, $itemtype)[$wanted]) ? $wanted : null;
    }

    /** @param array<string, mixed> $input */
    private static function user(array $input): ?int
    {
        $usersId = max(0, (int) ($input['users_id'] ?? 0));

        return $usersId === 0 || (new User())->getFromDB($usersId) ? $usersId : null;
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        return is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
    }

    private static function missingRow(): string
    {
        return __('This line does not exist any more.', 'grcmanager');
    }

    /** Fin d'une écriture : historique de l'application (qui a changé quoi), ou message d'échec. */
    private static function done(int $appliancesId, bool $saved, string $message): ?string
    {
        if (!$saved) {
            return __('The changes could not be saved.', 'grcmanager');
        }
        Log::history(
            $appliancesId,
            Appliance::class,
            [0, '', mb_substr($message, 0, 255)],
            ServiceAssurance::class,
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
        ServiceAssuranceReport::reset();

        return null;
    }
}
