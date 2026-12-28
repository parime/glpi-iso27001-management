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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Issue #1900 : heures de service d'un service, d'après un calendrier de GLPI (plages horaires par jour
 * de la semaine et périodes de fermeture). Logique pure, sans GLPI.
 *
 * Les heures sont celles de l'horloge murale du fuseau : une journée de changement d'heure compte 23 ou
 * 25 heures réelles pour un service ouvert en continu. Les fermetures suivent la règle de GLPI
 * (Calendar::isHoliday()) : annuelle, on compare le mois et le jour ; sinon la date entière.
 *
 * @phpstan-type Interval array{0: int, 1: int}
 * @phpstan-type Segment array{day: int, begin: string, end: string}
 * @phpstan-type Closure array{begin: string, end: string, perpetual: bool}
 */
final class ServiceHours
{
    /**
     * Plages de service comprises dans [from, to[, triées et disjointes.
     *
     * @param list<Segment>|null $segments jour 0 (dimanche) à 6, comme GLPI ; null : service continu
     * @param list<Closure> $closures
     * @return list<Interval>
     */
    public static function windows(?array $segments, array $closures, int $from, int $to, DateTimeZone $zone): array
    {
        if ($to <= $from) {
            return [];
        }
        if ($segments === null) {
            return [[$from, $to]];
        }
        $windows = [];
        $day = (new DateTimeImmutable('@' . $from))->setTimezone($zone)->setTime(0, 0);
        while ($day->getTimestamp() < $to) {
            $date = $day->format('Y-m-d');
            if (!self::isClosed($date, $closures)) {
                foreach ($segments as $segment) {
                    if ($segment['day'] === (int) $day->format('w')) {
                        $windows[] = [
                            self::at($date, $segment['begin'], $zone),
                            self::at($date, $segment['end'], $zone),
                        ];
                    }
                }
            }
            $day = $day->modify('+1 day');
        }

        return Intervals::clip(Intervals::merge($windows), $from, $to);
    }

    /** @param list<Closure> $closures */
    public static function isClosed(string $date, array $closures): bool
    {
        foreach ($closures as $closure) {
            $offset = $closure['perpetual'] ? 5 : 0;
            $value = substr($date, $offset);
            if (
                $value >= substr($closure['begin'], $offset, 10 - $offset)
                && $value <= substr($closure['end'], $offset, 10 - $offset)
            ) {
                return true;
            }
        }

        return false;
    }

    /** « 24:00:00 » (fin de journée dans GLPI) est le début du lendemain. */
    private static function at(string $date, string $time, DateTimeZone $zone): int
    {
        return (new DateTimeImmutable($date . ' ' . $time, $zone))->getTimestamp();
    }
}
