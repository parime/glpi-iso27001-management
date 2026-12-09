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
use GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy;
use GlpiPlugin\Grcmanager\Services\Training\TrainingScore;
use Session;

/**
 * Issue #1426 : confidentialité des résultats des formations.
 *
 * - Seuil minimal de répondants (onglet « Personnes et politiques » de la configuration), sous
 *   lequel les taux de réussite et les statistiques par question sont masqués partout.
 * - Droit distinct « Lire les résultats nominatifs » (onglet GRC Manager des profils) : sans lui,
 *   la note et le résultat de chaque participant ne s'affichent ni ne s'exportent ; chacun voit
 *   toujours les siens dans « Mes formations » et « Mon espace GRC ».
 */
final class TrainingResultsPrivacy
{
    /** Droit « Lire les résultats nominatifs » des formations (READ seulement). */
    public const RIGHT = 'plugin_grcmanager_trainingresults';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_KEY = 'training_min_respondents';

    /** Seuil minimal de répondants réglé, 5 par défaut. */
    public static function minRespondents(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return ResultsPrivacy::normalize($values[self::CONFIG_KEY] ?? null);
    }

    /** @param array<string, mixed> $input */
    public static function saveMinRespondents(array $input): int
    {
        $value = ResultsPrivacy::normalize($input[self::CONFIG_KEY] ?? null);
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_KEY => (string) $value]);

        return $value;
    }

    /** L'utilisateur connecté lit les notes et résultats de chaque participant. */
    public static function canReadNominative(): bool
    {
        return (bool) Session::haveRight(self::RIGHT, READ);
    }

    /**
     * Taux de réussite d'une liste de résultats (session, formation, cycle), masqué sous le seuil.
     *
     * @param list<string> $results
     * @return array{passed: ?int, assessed: int, rate: ?int, masked: bool}
     */
    public static function rate(array $results): array
    {
        return ResultsPrivacy::maskRate(TrainingScore::sessionRate($results), self::minRespondents());
    }

    /** Message affiché à la place d'un taux masqué (pages, PDF, CSV). */
    public static function maskedMessage(): string
    {
        return __('Not enough respondents to show a rate', 'grcmanager');
    }
}
