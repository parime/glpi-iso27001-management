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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #850 : brique commune des clients EDR en lecture seule. Transport Http::send() par défaut
 * (#658 : proxy de GLPI, délai, adresses internes refusées, redirections refusées), injectable
 * pour les tests ; appels espacés d'un intervalle minimal ; code d'erreur commun de chaque
 * réponse. Aucun en-tête ni corps n'est journalisé.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string,
 *     headers?: array<string, string>}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class EdrHttpCaller
{
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    /** Adresse interne refusée par Http::send(). */
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_STATUS = 'http_error';
    /** 500, 502, 503 ou 504. */
    public const ERROR_UNAVAILABLE = 'unavailable';

    /** Codes HTTP lus comme une erreur précise ; les autres hors 2xx donnent ERROR_STATUS. */
    private const STATUS_ERRORS = [
        0   => self::ERROR_UNREACHABLE,
        401 => self::ERROR_UNAUTHORIZED,
        403 => self::ERROR_FORBIDDEN,
        404 => self::ERROR_NOT_FOUND,
        429 => self::ERROR_RATE_LIMITED,
        500 => self::ERROR_UNAVAILABLE,
        502 => self::ERROR_UNAVAILABLE,
        503 => self::ERROR_UNAVAILABLE,
        504 => self::ERROR_UNAVAILABLE,
    ];

    /** Refus du transport lus comme une adresse interne. */
    private const INTERNAL_REFUSALS = [Http::ERROR_INTERNAL, Http::ERROR_GLPI_CONTEXT];

    /** @var Transport|null */
    private ?Closure $transport;

    /** @var (Closure(int): void)|null */
    private ?Closure $sleeper;

    private float $previous = 0.0;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() si null)
     * @param (Closure(int): void)|null $sleeper attente en microsecondes (usleep() si null)
     */
    public function __construct(
        private readonly int $timeout,
        ?Closure $transport,
        ?Closure $sleeper,
        private readonly int $minIntervalUs,
        private readonly bool $withHeaders = false
    ) {
        $this->transport = $transport;
        $this->sleeper = $sleeper;
    }

    /**
     * Un appel, espacé d'au moins l'intervalle minimal du précédent.
     *
     * @param array<string, string> $headers
     * @return HttpResult
     */
    public function call(string $method, string $url, array $headers, ?string $body): array
    {
        $wait = $this->previous > 0
            ? $this->minIntervalUs - (int) ((microtime(true) - $this->previous) * 1000000)
            : 0;
        if ($wait > 0) {
            if ($this->sleeper !== null) {
                ($this->sleeper)($wait);
            } else {
                usleep($wait);
            }
        }
        $this->previous = microtime(true);
        if ($this->transport !== null) {
            return ($this->transport)($method, $url, $headers, $body);
        }
        $failure = null;
        $responseHeaders = [];
        $result = Http::send($method, $url, $headers, $failure, $this->timeout, $body, true, $responseHeaders)
            + ['error' => (string) $failure];

        // En-têtes de la réponse seulement pour qui les lit (ESET PROTECT : response-id).
        return $this->withHeaders ? $result + ['headers' => $responseHeaders] : $result;
    }

    /**
     * Délai saisi ramené entre $min et $max ; vide ou non numérique : $default.
     */
    public static function boundedTimeout(mixed $value, int $default, int $min, int $max): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d+$/', $value) === 1)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    /** Code d'erreur d'un statut HTTP ('' pour 2xx). */
    public static function statusError(int $status): string
    {
        if ($status >= 200 && $status < 300) {
            return '';
        }

        return self::STATUS_ERRORS[$status] ?? self::ERROR_STATUS;
    }

    /**
     * Code d'erreur d'une réponse ('' si elle a réussi), refus d'adresse interne compris.
     *
     * @param HttpResult $result
     */
    public static function resultError(array $result): string
    {
        if ($result['status'] === 0) {
            $refusal = (string) ($result['error'] ?? '');
            foreach (self::INTERNAL_REFUSALS as $prefix) {
                if (str_starts_with($refusal, $prefix)) {
                    return self::ERROR_INTERNAL;
                }
            }
        }

        return self::statusError($result['status']);
    }
}
