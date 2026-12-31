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

/**
 * Champs d'un formulaire refusés par le serveur : la page qui suit le refus les reçoit dans une balise meta
 * de son en-tête, et public/js/grcmanager-a11y.js écrit le message sous le champ (WCAG 3.3.1, RGAA 11.10).
 *
 * Seuls le nom du champ et le message passent par la session, jamais la saisie.
 */
final class FormErrors
{
    public const META_NAME = 'grcmanager-form-errors';

    private const SESSION_KEY = 'grcmanager_form_errors';

    /** Champs signalés sur une même page : au-delà, la liste ne guide plus. */
    private const MAX_FIELDS = 20;

    public static function add(string $field, string $message): void
    {
        $errors = self::pending();
        if (count($errors) < self::MAX_FIELDS) {
            $_SESSION[self::SESSION_KEY] = [$field => $message] + $errors;
        }
    }

    /**
     * Balise de la page affichée après un refus, une seule fois.
     *
     * @param array<string, mixed> $server $_SERVER
     * @return array{tag: string, properties: array{name: string, content: string}}|null
     */
    public static function headerTag(array $server): ?array
    {
        $errors = self::pending();
        if ($errors === [] || !self::isPage($server)) {
            return null;
        }
        unset($_SESSION[self::SESSION_KEY]);

        return [
            'tag'        => 'meta',
            'properties' => [
                'name'    => self::META_NAME,
                'content' => (string) json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ],
        ];
    }

    /** @return array<string, string> */
    private static function pending(): array
    {
        $errors = $_SESSION[self::SESSION_KEY] ?? [];

        return is_array($errors) ? $errors : [];
    }

    /**
     * Page demandée par le navigateur, et non un appel de script, une feuille de style ou un téléchargement.
     *
     * @param array<string, mixed> $server
     */
    private static function isPage(array $server): bool
    {
        $path = (string) parse_url((string) ($server['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        return ($server['REQUEST_METHOD'] ?? '') === 'GET'
            && strtolower((string) ($server['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest'
            && !str_contains($path, '/ajax/')
            && preg_match('#/front/(css|locale)\.php$#', $path) !== 1;
    }
}
