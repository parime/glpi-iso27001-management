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

namespace GlpiPlugin\Grcmanager\Tests\Navigation;

/**
 * Issue #1949 : traductions d'une langue, lues dans locales/<langue>.po puis dans les fragments de
 * locales/unreleased (qui l'emportent), sans fichier compilé.
 */
final class PoCatalog
{
    private static ?self $current = null;

    /** @var array<string, list<string>> « contexte\x04msgid » ou « msgid » => formes traduites */
    private array $entries = [];

    private function __construct(string $language)
    {
        $locales = dirname(__DIR__, 3) . '/locales';
        $fragments = glob($locales . '/unreleased/*.' . $language . '.po') ?: [];
        foreach ([$locales . '/' . $language . '.po', ...$fragments] as $file) {
            $this->read($file);
        }
    }

    public static function use(string $language): void
    {
        self::$current = new self($language);
    }

    public static function current(): self
    {
        return self::$current ?? throw new \LogicException('PoCatalog::use() d\'abord.');
    }

    public function translate(string $text, string $context = ''): string
    {
        return $this->entries[self::key($text, $context)][0] ?? $text;
    }

    public function translatePlural(string $singular, string $plural, int $number, string $context = ''): string
    {
        $forms = $this->entries[self::key($singular, $context)] ?? [$singular, $plural];

        return $number > 1 ? ($forms[1] ?? $forms[0]) : $forms[0];
    }

    private static function key(string $text, string $context): string
    {
        return $context === '' ? $text : $context . "\x04" . $text;
    }

    private function read(string $file): void
    {
        // Entrées séparées par une ligne vide ; les commentaires et les entrées obsolètes sont ignorés.
        foreach (preg_split('/\R\s*\R/', (string) file_get_contents($file)) ?: [] as $block) {
            $fields = [];
            $field = '';
            $fuzzy = false;
            foreach (preg_split('/\R/', $block) ?: [] as $line) {
                if (str_starts_with($line, '#')) {
                    $fuzzy = $fuzzy || str_starts_with($line, '#, fuzzy');
                    continue;
                }
                if (preg_match('/^(msg\w+(?:\[\d\])?)\s+"(.*)"\s*$/', $line, $match) === 1) {
                    $field = $match[1];
                    $fields[$field] = stripcslashes($match[2]);
                } elseif ($field !== '' && preg_match('/^"(.*)"\s*$/', $line, $match) === 1) {
                    $fields[$field] .= stripcslashes($match[1]);
                }
            }
            $forms = [];
            foreach ($fields as $name => $value) {
                if (str_starts_with($name, 'msgstr') && $value !== '') {
                    $forms[] = $value;
                }
            }
            if (!$fuzzy && $forms !== [] && ($fields['msgid'] ?? '') !== '') {
                $this->entries[self::key($fields['msgid'], $fields['msgctxt'] ?? '')] = $forms;
            }
        }
    }
}
