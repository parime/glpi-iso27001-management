<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Mcp;

/**
 * Issue #876 : réponse HTTP du serveur MCP, avec ce qu'il faut pour le journal des accès (méthode,
 * outil appelé, nombre de résultats, erreur d'outil).
 */
final class McpResponse
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly string $method = '',
        public readonly string $tool = '',
        public readonly ?int $resultCount = null,
        public readonly bool $toolError = false,
    ) {}

    /**
     * Réponse JSON (Content-Type exigé par le transport : application/json).
     *
     * @param array<string, mixed> $message
     * @param array<string, string> $headers
     */
    public static function json(int $status, array $message, array $headers = [], string $method = ''): self
    {
        return new self(
            $status,
            ['Content-Type' => 'application/json'] + $headers,
            (string) json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            $method
        );
    }

    /**
     * Réponse d'erreur JSON-RPC ; sans identifiant lisible, le champ `id` est omis (autorisé par la
     * spécification 2026-07-28 : « except in error cases where the ID could not be read »).
     *
     * @param array<string, string> $headers
     */
    public static function error(
        int $status,
        int $code,
        string $message,
        string|int|null $id = null,
        mixed $data = null,
        array $headers = [],
        string $method = ''
    ): self {
        $error = ['code' => $code, 'message' => $message];
        if ($data !== null) {
            $error['data'] = $data;
        }
        $body = ['jsonrpc' => McpProtocol::JSONRPC];
        if ($id !== null) {
            $body['id'] = $id;
        }
        $body['error'] = $error;

        return self::json($status, $body, $headers, $method);
    }

    /**
     * Même réponse, complétée des informations du journal.
     */
    public function withCall(string $tool, ?int $resultCount, bool $toolError): self
    {
        return new self($this->status, $this->headers, $this->body, $this->method, $tool, $resultCount, $toolError);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function decoded(): ?array
    {
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : null;
    }
}
