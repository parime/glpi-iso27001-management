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

namespace GlpiPlugin\Grcmanager\Services\Evidence;

/**
 * Issue #2013 : règles pures (sans GLPI) de la génération planifiée du dossier de preuves : période
 * couverte par un passage, reprise d'un passage interrompu, dossiers à retirer.
 */
final class EvidencePackScheduleRules
{
    public const FREQUENCY_WEEKLY = 'weekly';
    public const FREQUENCY_MONTHLY = 'monthly';
    public const FREQUENCY_QUARTERLY = 'quarterly';
    public const FREQUENCY_YEARLY = 'yearly';

    public const FREQUENCIES = [
        self::FREQUENCY_WEEKLY, self::FREQUENCY_MONTHLY, self::FREQUENCY_QUARTERLY, self::FREQUENCY_YEARLY,
    ];

    /** Dossiers planifiés conservés. */
    public const DEFAULT_KEEP = 6;
    public const MIN_KEEP = 1;
    public const MAX_KEEP = 60;

    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    /** Compte responsable absent, désactivé, supprimé ou hors de ses dates de validité. */
    public const ERROR_ACCOUNT = 'account';
    /** Aucun profil de la personne ne lui permet de générer le dossier de ce périmètre. */
    public const ERROR_RIGHTS = 'rights';
    public const ERROR_ZIP = 'zip';
    public const ERROR_ARCHIVE = 'archive';
    public const ERROR_STORAGE = 'storage';
    public const ERROR_INTERRUPTED = 'interrupted';
    public const ERROR_UNEXPECTED = 'unexpected';

    /** Au-delà, un passage resté « en cours » a été interrompu : il est repris. */
    public const STALE_HOURS = 6;

    /** L'action automatique passe chaque jour : au-delà, elle ne s'exécute plus. */
    public const LATE_DAYS = 2;

    public static function normalizeFrequency(mixed $value): string
    {
        return is_string($value) && in_array($value, self::FREQUENCIES, true) ? $value : self::FREQUENCY_MONTHLY;
    }

    public static function normalizeKeep(mixed $value): int
    {
        return is_numeric($value)
            ? max(self::MIN_KEEP, min(self::MAX_KEEP, (int) $value))
            : self::DEFAULT_KEEP;
    }

    /** Premier jour de la période (semaine du lundi, mois, trimestre, année) qui contient $date. */
    public static function periodStart(string $frequency, string $date): string
    {
        $day = new \DateTimeImmutable(substr($date, 0, 10));

        return match (self::normalizeFrequency($frequency)) {
            self::FREQUENCY_WEEKLY    => $day->modify('monday this week')->format('Y-m-d'),
            self::FREQUENCY_QUARTERLY => sprintf(
                '%s-%02d-01',
                $day->format('Y'),
                intdiv((int) $day->format('n') - 1, 3) * 3 + 1
            ),
            self::FREQUENCY_YEARLY    => $day->format('Y') . '-01-01',
            default                   => $day->format('Y-m') . '-01',
        };
    }

    /** Premier jour de la période suivante. */
    public static function nextPeriodStart(string $frequency, string $date): string
    {
        $start = new \DateTimeImmutable(self::periodStart($frequency, $date));
        $step = match (self::normalizeFrequency($frequency)) {
            self::FREQUENCY_WEEKLY    => '+7 days',
            self::FREQUENCY_QUARTERLY => '+3 months',
            self::FREQUENCY_YEARLY    => '+1 year',
            default                   => '+1 month',
        };

        return $start->modify($step)->format('Y-m-d');
    }

    /**
     * Un passage déjà enregistré pour la période peut-il être repris ? Jamais s'il a abouti ; un passage
     * en cours seulement s'il a été interrompu ; un échec est retenté au passage suivant.
     */
    public static function canRetry(string $status, ?string $lastChange, string $now): bool
    {
        return match ($status) {
            self::STATUS_DONE    => false,
            self::STATUS_RUNNING => $lastChange === null
                || strtotime($lastChange) < strtotime($now) - self::STALE_HOURS * 3600,
            default              => true,
        };
    }

    /**
     * Dossiers planifiés à retirer : au-delà des $keep plus récents, sauf ceux que quelqu'un a rattachés à
     * une fiche.
     *
     * @param list<int> $packIds du plus récent au plus ancien
     * @param list<int> $attached dossiers dont le document est rattaché à une fiche
     * @return list<int>
     */
    public static function toRemove(array $packIds, array $attached, int $keep): array
    {
        return array_values(array_diff(array_slice($packIds, self::normalizeKeep($keep)), $attached));
    }

    /** L'action automatique n'est pas passée depuis LATE_DAYS jours alors que la planification est active. */
    public static function isLate(?string $lastRun, ?string $enabledSince, string $now): bool
    {
        $reference = max((string) $lastRun, (string) $enabledSince);

        return $reference !== '' && strtotime($reference) < strtotime($now) - self::LATE_DAYS * 86400;
    }
}
