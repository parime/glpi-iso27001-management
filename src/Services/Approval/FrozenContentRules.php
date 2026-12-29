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

namespace GlpiPlugin\Grcmanager\Services\Approval;

/**
 * Règles d'un contenu figé et approuvé par la direction (matrice des responsabilités #1415,
 * périmètre du SMSI #1863) : ce que ApprovedVersionTrait demande à chaque contenu.
 */
interface FrozenContentRules
{
    /**
     * Empreinte du contenu ; chaîne vide quand il n'y a rien à approuver.
     *
     * @param array<string, mixed> $snapshot
     */
    public static function fingerprint(array $snapshot): string;

    /**
     * Changements entre deux copies (null : aucune version de référence, tout est nouveau).
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return array<string, mixed>
     */
    public static function changes(?array $before, array $after): array;

    /** @param array<string, mixed> $changes */
    public static function changeCount(array $changes): int;

    /** Date de prochaine revue saisie si elle est valide et future, sinon dans $months mois. */
    public static function chosenReviewDate(mixed $input, string $today, int $months = 12): string;
}
