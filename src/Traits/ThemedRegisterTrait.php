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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\Services\Acn\ThemedCatalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Registre dont les exigences sont rangées par thème (Cyber Essentials #1884, Swift CSCF #1886) :
 * adresses, thèmes du tableau et de la carte Référentiels. Complète NationalRegisterTrait,
 * NationalCodeRegisterTrait et NationalStatusRegisterTrait ; PAGE et FORM sont les pages du registre.
 */
trait ThemedRegisterTrait
{
    /** @return class-string<ThemedCatalog> */
    abstract protected static function themedCatalog(): string;

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::PAGE;
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::FORM;
    }

    public static function getNameField()
    {
        return 'code';
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return array_values(array_diff(self::themedCatalog()::codes(), $existing));
    }

    protected static function annexACodesOf(string $code): array
    {
        return self::themedCatalog()::annexAFor($code);
    }

    protected static function codeSearchLabel(): string
    {
        return __('Requirement', 'grcmanager');
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('A justification is required whenever a requirement is not fully applicable.', 'grcmanager');
    }

    /**
     * Synthèse et lignes de chaque thème.
     *
     * @param list<array<string, mixed>> $rows fiches du registre
     * @return list<array{key: string, name: string, summary: array<string, mixed>,
     *     lines: list<array<string, mixed>>}>
     */
    protected static function themeSections(array $rows, string $today): array
    {
        $catalog = self::themedCatalog();
        $documents = self::documentCounts();
        $themes = [];
        foreach ($catalog::themes() as $theme) {
            $own = array_values(array_filter(
                $rows,
                static fn (array $row): bool => $catalog::themeOf((string) $row['code']) === $theme
            ));
            $themes[] = [
                'key'     => $theme,
                'name'    => $catalog::themeTitle($theme),
                'summary' => RecyfRules::summary($own, $today),
                'lines'   => array_map(static fn (array $row): array => self::lineFor($row, $today, $documents), $own),
            ];
        }

        return $themes;
    }

    /**
     * Exigences par thème, pour la carte de la page Référentiels.
     *
     * @return list<array{name: string, lines: list<array{code: string, title: string, annex_a: list<string>}>}>
     */
    protected static function catalogThemes(): array
    {
        $catalog = self::themedCatalog();
        $themes = [];
        foreach ($catalog::codes() as $code) {
            $theme = $catalog::themeOf($code);
            $themes[$theme] ??= ['name' => $catalog::themeTitle($theme), 'lines' => []];
            $themes[$theme]['lines'][] = [
                'code' => $code, 'title' => $catalog::title($code), 'annex_a' => $catalog::annexAFor($code),
            ];
        }

        return array_values($themes);
    }
}
