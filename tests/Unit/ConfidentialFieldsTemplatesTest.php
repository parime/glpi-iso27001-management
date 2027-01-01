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

namespace GlpiPlugin\Grcmanager\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Champs confidentiels des formulaires : jamais gardés avec la saisie en cours (public/js/grcmanager-a11y.js).
 * Un champ « password » l'est d'office ; un autre champ, ou tout un formulaire, porte data-grcmanager-no-draft.
 */
final class ConfidentialFieldsTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const MARK = 'data-grcmanager-no-draft';
    private const CONFIDENTIAL = '/token|secret|passw|passphrase|credential|private|(^|_)key$/';

    /** Champs au nom ressemblant, qui portent un choix, un numéro ou un repère d'étape. */
    private const ORDINARY = [
        'import_token', 'item_key', 'library_key', 'product_key', 'sbom_license_key', 'http_allow_private_networks',
        'mcp_token_id', 'mcp_token_name', 'mcp_token_days', 'calendar_token_lifetime_days', 'trust_center_token_days',
    ];

    /** @return array<string, string> gabarit => contenu */
    private static function templates(): array
    {
        $files = [];
        $directory = new \RecursiveDirectoryIterator(self::ROOT . '/templates', \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($directory) as $file) {
            if (str_ends_with((string) $file, '.twig')) {
                $path = str_replace('\\', '/', substr((string) $file, strlen(self::ROOT . '/templates/')));
                $files[$path] = (string) file_get_contents((string) $file);
            }
        }

        return $files;
    }

    public function testConfidentialFieldsAreMarked(): void
    {
        $found = 0;
        $unmarked = [];
        foreach (self::templates() as $path => $source) {
            preg_match_all(
                '#<(?:input|textarea)\b(?:\{%.*?%\}|\{\{.*?\}\}|"[^"]*"|[^>])*+>#s',
                $source,
                $fields
            );
            foreach ($fields[0] as $field) {
                if (preg_match('/\sname="([^"]+)"/', $field, $name) !== 1) {
                    continue;
                }
                $plain = strtolower((string) preg_replace('/\{\{.*?\}\}/', '', $name[1]));
                $plain = trim((string) preg_replace('/[^a-z0-9]+/', '_', $plain), '_');
                if (
                    preg_match(self::CONFIDENTIAL, $plain) !== 1 || str_contains($plain, 'csrf')
                    || in_array($plain, self::ORDINARY, true) || str_contains($field, 'type="checkbox"')
                ) {
                    continue;
                }
                $found++;
                if (!str_contains($field, 'type="password"') && !str_contains($field, self::MARK)) {
                    $unmarked[] = $path . ' : ' . $name[1];
                }
            }
        }

        self::assertGreaterThan(20, $found);
        self::assertSame([], $unmarked);
    }

    public function testAlertReportFormsAreMarked(): void
    {
        $unmarked = [];
        foreach (self::templates() as $path => $source) {
            if (!str_contains($path, 'whistleblow_report')) {
                continue;
            }
            $form = strpos($source, '<form');
            if ($form !== false && !str_contains(substr($source, 0, $form), self::MARK)) {
                $unmarked[] = $path;
            }
        }

        self::assertSame([], $unmarked);
        // La page publique ne charge aucun script : rien n'y garde la saisie.
        self::assertStringNotContainsString(
            '<script',
            (string) file_get_contents(self::ROOT . '/templates/whistleblowing_public.html.twig')
        );
    }

    public function testTheScriptLeavesConfidentialFieldsOut(): void
    {
        $script = (string) file_get_contents(self::ROOT . '/public/js/grcmanager-a11y.js');
        self::assertStringContainsString("'[" . self::MARK . "]'", $script);
        self::assertMatchesRegularExpression('/isConfidential = function .{0,120}\'password\'/s', $script);
    }
}
