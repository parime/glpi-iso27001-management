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

namespace GlpiPlugin\Grcmanager\Services\Access;

use Closure;

/**
 * Issue #917 : temps d'attente accordé à une lecture quand le fournisseur demande de ralentir
 * (réponse 429). Sur clic, aucun budget : la page répond tout de suite par un message. Dans la
 * tâche automatique, la lecture attend le délai indiqué par le fournisseur, dans la limite du budget.
 *
 * - Microsoft Graph : attendre le nombre de secondes de l'en-tête Retry-After, sinon un
 *   « exponential backoff » (https://learn.microsoft.com/en-us/graph/throttling).
 * - Okta : en-tête X-Rate-Limit-Reset, heure de remise à zéro en secondes depuis l'époque UTC
 *   (https://developer.okta.com/docs/reference/rl-best-practices/).
 * - Google Workspace : 429 rateLimitExceeded, attendre environ 1, 2, 4, 8 puis 16 secondes, cinq essais
 *   au plus (https://developers.google.com/workspace/admin/directory/v1/limits).
 */
final class RetryBudget
{
    /** Essais au plus pour une même requête (Google : cinq). */
    public const MAX_ATTEMPTS = 5;

    /** Attente au plus pour une seule réponse 429. */
    public const MAX_SINGLE_WAIT = 120;

    private int $remaining;

    /** @var Closure(int): void */
    private Closure $sleep;

    /**
     * @param Closure(int): void|null $sleep attente (sleep() par défaut ; remplacée dans les tests)
     */
    public function __construct(int $seconds, ?Closure $sleep = null)
    {
        $this->remaining = max(0, $seconds);
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /** Aucun budget : la lecture sur clic s'arrête à la première réponse 429. */
    public static function none(): self
    {
        return new self(0);
    }

    /**
     * Attend $seconds si le budget le permet et si l'essai $attempt (à partir de 1) reste sous la limite.
     * Renvoie false sans attendre sinon : la lecture s'arrête alors sur « trop de requêtes ».
     */
    public function wait(int $seconds, int $attempt): bool
    {
        $seconds = max(1, $seconds);
        if ($attempt > self::MAX_ATTEMPTS || $seconds > self::MAX_SINGLE_WAIT || $seconds > $this->remaining) {
            return false;
        }
        $this->remaining -= $seconds;
        ($this->sleep)($seconds);

        return true;
    }

    /** Attente exponentielle de l'essai $attempt (1, 2, 4, 8, 16 secondes). */
    public static function backoff(int $attempt): int
    {
        return 2 ** max(0, min(4, $attempt - 1));
    }

    public function remaining(): int
    {
        return $this->remaining;
    }
}
