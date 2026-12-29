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

use Config;
use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\Install\SwiftTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCampaign as Campaign;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftRules;
use Html;
use Session;

/**
 * Issue #1886 : suivi de l'attestation annuelle envoyée à Swift, une ligne par entité suivie : responsable,
 * date de la dernière évaluation indépendante, date de la dernière attestation et vérification du
 * classement. Le plugin rappelle la campagne (registre et « Mon espace ») ; il n'envoie rien à Swift.
 */
final class SwiftAttestation
{
    public const CONFIG_KEY = 'swift_campaign';

    /** @return array{opening: string, closing: string} dates de la campagne, au format MM-JJ */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
        $stored = json_decode((string) ($values[self::CONFIG_KEY] ?? ''), true);
        $stored = is_array($stored) ? $stored : [];

        return Campaign::settings($stored['opening'] ?? null, $stored['closing'] ?? null);
    }

    /** Enregistre les dates de la campagne ; false si elles ne sont pas valides (rien n'est changé). */
    public static function saveSettings(?string $opening, ?string $closing): bool
    {
        if ($opening === null || $closing === null || $opening >= $closing) {
            return false;
        }
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [
            self::CONFIG_KEY => (string) json_encode(['opening' => $opening, 'closing' => $closing]),
        ]);

        return true;
    }

    /**
     * Suivi d'une entité et état de la campagne en cours.
     *
     * @return array<string, mixed>
     */
    public static function forEntity(int $entityId, string $today): array
    {
        return self::describe(self::rowOf($entityId), $today);
    }

    /** @return array<string, mixed> ligne de suivi de l'entité, vide si rien n'est noté */
    private static function rowOf(int $entityId): array
    {
        global $DB;

        return $DB->request([
            'FROM'  => SwiftTables::ATTESTATIONS,
            'WHERE' => ['entities_id' => $entityId],
        ])->current() ?? [];
    }

    /**
     * Classement obligatoire ou recommandé : reconstitué par le projet, tant qu'une personne de l'entité ne
     * l'a pas vérifié sur le document de Swift. Une modification du classement ramène l'avertissement.
     *
     * @return array{hash: string, checked: bool, notice: string}
     */
    public static function levelsCheck(int $entityId): array
    {
        $row = self::rowOf($entityId);
        $rows = SwiftRequirement::registerRows($entityId);
        $hash = SwiftRules::levelsFingerprint(SwiftRequirement::categoryOf($entityId), $rows);
        $checked = $rows !== [] && hash_equals($hash, (string) ($row['levels_hash'] ?? ''));

        return [
            'hash'    => $hash,
            'checked' => $checked,
            'notice'  => $checked
                ? sprintf(
                    __('Mandatory or advisory: checked against the Swift document by %1$s on %2$s.', 'grcmanager'),
                    getUserName((int) $row['levels_checked_by']),
                    Html::convDate((string) $row['levels_checked_on'])
                )
                : __(
                    'Mandatory or advisory: pieced together by this project from public sources, not checked against '
                        . 'the Swift document. Check it in your Swift account before your attestation.',
                    'grcmanager'
                ),
        ];
    }

    /**
     * Note que le classement affiché a été vérifié sur le document de Swift, par la personne connectée. La
     * page appelante a contrôlé le droit de modifier et l'entité.
     *
     * @param string $hash empreinte du classement affiché
     * @return bool false si le classement a changé depuis l'affichage (rien n'est changé)
     */
    public static function confirmLevels(int $entityId, string $hash, string $today): bool
    {
        global $DB;

        if (!hash_equals(self::levelsCheck($entityId)['hash'], $hash)) {
            return false;
        }
        $DB->updateOrInsert(SwiftTables::ATTESTATIONS, [
            'levels_checked_on' => $today,
            'levels_checked_by' => (int) Session::getLoginUserID(),
            'levels_hash'       => $hash,
            'date_mod'          => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['entities_id' => $entityId]);
        AuditLog::record('update', Entity::class, $entityId, 0, 'success', ['swift_levels_checked' => $hash]);

        return true;
    }

    /**
     * Enregistre le suivi d'une entité. La page appelante a contrôlé le droit de modifier et l'entité.
     *
     * @param array<string, mixed> $input users_id, assessed_on, attested_on
     * @return bool false si une date est invalide ou dans le futur (rien n'est changé)
     */
    public static function save(int $entityId, array $input, string $today): bool
    {
        global $DB;

        $values = ['users_id' => max(0, (int) ($input['users_id'] ?? 0))];
        foreach (['assessed_on', 'attested_on'] as $field) {
            $given = $input[$field] ?? '';
            $date = in_array($given, ['', 'NULL'], true) ? null : Campaign::date($given);
            if (($date === null && !in_array($given, ['', 'NULL'], true)) || ($date !== null && $date > $today)) {
                return false;
            }
            $values[$field] = $date;
        }
        $DB->updateOrInsert(
            SwiftTables::ATTESTATIONS,
            $values + ['date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')],
            ['entities_id' => $entityId]
        );
        AuditLog::record('update', Entity::class, $entityId, 0, 'success', ['swift_attestation' => $values]);

        return true;
    }

    /**
     * Attestations à faire dont la personne est responsable, dans les entités de sa session.
     *
     * @return list<array{id: int, name: string, due: string, url: string}>
     */
    public static function remindersOf(int $usersId, string $today): array
    {
        global $DB;

        if (!SwiftRequirement::canView()) {
            return [];
        }
        $reminders = [];
        foreach (
            $DB->request(['FROM' => SwiftTables::ATTESTATIONS, 'WHERE' => ['users_id' => $usersId]]) as $row
        ) {
            $entityId = (int) $row['entities_id'];
            $campaign = self::describe($row, $today)['campaign'];
            if (
                $campaign['state'] === Campaign::DONE
                || SwiftRequirement::categoryOf($entityId) === ''
                || !Session::haveAccessToEntity($entityId)
            ) {
                continue;
            }
            $reminders[] = [
                'id'   => (int) $row['id'],
                'name' => sprintf(
                    'Swift %1$d - %2$s',
                    $campaign['year'],
                    Dropdown::getDropdownName(Entity::getTable(), $entityId)
                ),
                'due'  => $campaign['closes'],
                'url'  => SwiftRequirement::getSearchURL() . '?entities_id=' . $entityId,
            ];
        }

        return $reminders;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function describe(array $row, string $today): array
    {
        $usersId = (int) ($row['users_id'] ?? 0);
        $attestedOn = Campaign::date($row['attested_on'] ?? null);

        return [
            'users_id'    => $usersId,
            'owner'       => $usersId > 0 ? getUserName($usersId) : '',
            'assessed_on' => Campaign::date($row['assessed_on'] ?? null),
            'attested_on' => $attestedOn,
            'campaign'    => Campaign::state(self::settings(), $attestedOn, $today),
        ];
    }
}
