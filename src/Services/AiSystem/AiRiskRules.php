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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults as Catalog;

/**
 * Issue #1878 : règles pures de la grille des risques d'un système d'IA. Rien n'est coté ici : la gravité, le
 * traitement et le suivi restent ceux du registre des risques.
 */
final class AiRiskRules
{
    /** Au moins un risque lisible est lié au point. */
    public const STATE_LINKED = 'linked';
    /** Point écarté, avec sa raison. */
    public const STATE_ASIDE = 'aside';
    /** Ni risque, ni raison : reste à examiner. */
    public const STATE_OPEN = 'open';
    /** Seulement des risques que la personne ne peut pas lire : aucune conclusion possible. */
    public const STATE_HIDDEN = 'hidden';

    public const MAX_REASON = 2000;

    /** Code d'un point de la grille, '' s'il est inconnu. */
    public static function topic(mixed $code): string
    {
        return is_string($code) && isset(Catalog::TOPICS[$code]) ? $code : '';
    }

    public static function reason(mixed $text): string
    {
        return is_string($text) ? mb_substr(trim($text), 0, self::MAX_REASON) : '';
    }

    public static function state(bool $hasReadableRisk, bool $hasHiddenRisk, bool $isAside): string
    {
        return match (true) {
            $hasReadableRisk => self::STATE_LINKED,
            $hasHiddenRisk   => self::STATE_HIDDEN,
            $isAside         => self::STATE_ASIDE,
            default          => self::STATE_OPEN,
        };
    }

    /**
     * Nombre de points par état. Un point caché n'est pas compté : une phrase le signale à part.
     *
     * @param array<string, string> $states point => état
     * @return array{linked: int, aside: int, open: int, has_hidden: bool}
     */
    public static function summary(array $states): array
    {
        $counts = array_count_values($states);

        return [
            'linked'     => $counts[self::STATE_LINKED] ?? 0,
            'aside'      => $counts[self::STATE_ASIDE] ?? 0,
            'open'       => $counts[self::STATE_OPEN] ?? 0,
            'has_hidden' => isset($counts[self::STATE_HIDDEN]),
        ];
    }

    /** Date de revue dépassée d'un risque qui n'est pas clos. */
    public static function isReviewOverdue(?string $reviewDate, string $status, string $today): bool
    {
        return $reviewDate !== null && $reviewDate !== '' && $status !== 'closed' && $reviewDate < $today;
    }
}
