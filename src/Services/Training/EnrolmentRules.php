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

namespace GlpiPlugin\Grcmanager\Services\Training;

use GlpiPlugin\Grcmanager\Services\Cve\SafeUrl;

/**
 * Issue #1956 : règles de l'inscription à une formation, sans base de données. Dates au format
 * AAAA-MM-JJ, vides si elles ne sont pas renseignées.
 */
final class EnrolmentRules
{
    /** Reste-t-il quelque chose à faire ? Ni la date de la formation ni l'échéance ne sont passées. */
    public static function isOpen(string $date, string $dueDate, string $today): bool
    {
        return !self::isPast($date, $today) && !self::isPast($dueDate, $today);
    }

    /** Séance en présentiel déjà tenue : la personne ne peut plus la suivre. */
    public static function isMissedSession(string $format, string $date, string $today): bool
    {
        return $format === 'in_person' && self::isPast($date, $today);
    }

    /**
     * Adresse à ouvrir du champ libre « lieu ou lien » : la valeur entière si c'est un lien http(s),
     * vide sinon (salle, texte, autre protocole), qui reste alors un simple texte.
     */
    public static function accessUrl(string $location): string
    {
        $location = trim($location);

        return SafeUrl::isWebUrl($location) ? $location : '';
    }

    private static function isPast(string $date, string $today): bool
    {
        return $date !== '' && substr($date, 0, 10) < $today;
    }
}
