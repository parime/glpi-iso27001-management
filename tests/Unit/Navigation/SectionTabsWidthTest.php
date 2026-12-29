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

use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Navigation\MenuSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Tests\Navigation\Core\FakeConfig;
use GlpiPlugin\Grcmanager\Tests\Navigation\Core\FakeDatabase;
use GlpiPlugin\Grcmanager\Tests\Navigation\Core\FakeItem;
use GlpiPlugin\Grcmanager\Tests\Navigation\Core\FakeSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1949 : chaque barre d'onglets tient sur une ligne, sans défiler, à 1280 px de large, dans les
 * 7 langues et avec toutes les pages visibles. Une barre trop large cache ses derniers onglets.
 *
 * Largeur estimée : largeur de chaque caractère de la police de GLPI (tests/fixtures/section-tabs/
 * inter-14px.json) et largeurs fixes de public/css/grcmanager.css, mesurées dans Chromium avec les
 * feuilles de style de GLPI 11 et 12 (écart de 6 px au plus avec la mesure). Aucun libellé n'est comparé.
 *
 * En cas d'échec : donner un libellé court à la page dans tabLabels() de sa rubrique
 * (src/Navigation/Section/), ou raccourcir la traduction de ce libellé.
 *
 * Processus séparé : des classes réduites remplacent celles de GLPI, absent des tests unitaires.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionTabsWidthTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures/section-tabs';

    /** 1280 px, moins le menu latéral (240), les marges de la page (32) et la barre de défilement (17). */
    private const AVAILABLE = 991;

    /** Onglet hors libellé : marges intérieures (16), bordures (2), icône et son espace (21,7). */
    private const TAB = 39.7;

    /** Trait entre deux groupes d'onglets : 1 px et ses marges. */
    private const SEPARATOR = 9;

    /** Onglet d'une barre de pages repliées, hors libellé : sans bordure. */
    private const FOLDED_TAB = 37.7;

    /** L'onglet courant de la barre des pages repliées est en gras. */
    private const BOLD = 1.02;

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        $languages = ['en_GB', 'fr_FR', 'de_DE', 'es_ES', 'it_IT', 'pl_PL', 'pt_BR'];

        return array_combine($languages, array_map(static fn (string $language): array => [$language], $languages));
    }

    #[DataProvider('languages')]
    public function testEveryTabBarFitsOnOneLine(string $language): void
    {
        self::fakeCore($language);
        $widths = json_decode((string) file_get_contents(self::FIXTURES . '/inter-14px.json'), true);
        self::assertIsArray($widths);
        $glyphs = [];
        foreach ($widths as $width => $characters) {
            $glyphs += array_fill_keys(mb_str_split($characters), (float) $width);
        }

        $tooWide = [];
        $bars = 0;
        foreach (Sections::all() as $section) {
            foreach (self::bars($section) as $name => $tabs) {
                $bars++;
                $width = self::width($tabs, $glyphs, $name !== '');
                if ($width > self::AVAILABLE) {
                    $tooWide[] = sprintf(
                        '%s %s : %d px (%s)',
                        Sections::key($section),
                        $name,
                        $width,
                        implode(' | ', array_column($tabs, 'label'))
                    );
                }
            }
        }

        self::assertGreaterThan(30, $bars, 'Barres trouvées.');
        self::assertSame([], $tooWide, "$language : barres de plus de " . self::AVAILABLE . ' px.');
    }

    /** Un libellé court qui ne vise plus aucun onglet est oublié : page retirée ou groupe renommé. */
    public function testEveryShortLabelNamesATab(): void
    {
        self::fakeCore('en_GB');
        foreach (Sections::all() as $section) {
            if (!is_a($section, AbstractSection::class, true)) {
                continue;
            }
            $pages = Sections::pages($section::parent());
            $known = array_merge([$section::parent()], array_keys($pages), array_column($pages, 'tab_group'));
            self::assertSame([], array_diff(array_keys($section::tabLabels()), $known), $section);
        }
    }

    /**
     * Barre de la rubrique (clé vide) et barres de ses pages repliées, toutes pages visibles.
     *
     * @param class-string<MenuSection> $section
     * @return array<string, list<array<string, mixed>>>
     */
    private static function bars(string $section): array
    {
        $parent = $section::parent();
        $declared = Sections::pages($parent);
        if ($declared === []) {
            return [];
        }
        $pages = [$parent => self::menuEntry($parent, [])];
        foreach ($declared as $key => $options) {
            $pages[$key] = self::menuEntry($key, $options);
        }
        $bars = ['' => Menu::buildTabs($parent, $pages, $parent)[0]];
        foreach ($declared as $key => $options) {
            $group = (string) ($options['tab_group'] ?? '');
            $subTabs = $group === '' ? [] : Menu::buildTabs($parent, $pages, $key)[1];
            if ($subTabs !== []) {
                $bars[$group] = $subTabs;
            }
        }

        return $bars;
    }

    /**
     * Entrée de menu d'une page, même quand son module n'est pas réglé dans ce test.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private static function menuEntry(string $key, array $options): array
    {
        if (isset($options['title'])) {
            return $options;
        }
        $menu = $key::getMenuContent();
        if (!is_array($menu) || $menu === []) {
            $menu = ['title' => $key::getTypeName(2), 'page' => '', 'icon' => $key::getIcon()];
        }
        self::assertNotSame('', $menu['title'], $key);

        return $menu;
    }

    /**
     * @param list<array<string, mixed>> $tabs
     * @param array<string, float> $glyphs
     */
    private static function width(array $tabs, array $glyphs, bool $folded): int
    {
        $total = 0.0;
        $longest = 0.0;
        $group = '';
        foreach ($tabs as $tab) {
            $label = 0.0;
            foreach (mb_str_split((string) $tab['label']) as $character) {
                self::assertArrayHasKey($character, $glyphs, 'Caractère sans largeur connue.');
                $label += $glyphs[$character];
            }
            $total += ($folded ? self::FOLDED_TAB : self::TAB) + $label;
            $longest = max($longest, $label);
            if (!$folded && $tab['group'] !== '' && $tab['group'] !== $group) {
                $total += self::SEPARATOR;
            }
            $group = (string) $tab['group'];
        }

        return (int) ceil($folded ? $total + $longest * (self::BOLD - 1) : $total);
    }

    /** Remplace le cœur de GLPI, dans le processus de ce test seulement. */
    private static function fakeCore(string $language): void
    {
        PoCatalog::use($language);
        require_once self::FIXTURES . '/glpi-functions.php';
        $GLOBALS['DB'] = new FakeDatabase();
        $GLOBALS['CFG_GLPI'] = ['root_doc' => ''];
        foreach (['READ' => 1, 'UPDATE' => 2, 'CREATE' => 4, 'DELETE' => 8, 'PURGE' => 16] as $right => $value) {
            if (!defined($right)) {
                define($right, $value);
            }
        }
        class_alias(FakeSession::class, 'Session');
        class_alias(FakeConfig::class, 'Config');
        spl_autoload_register(static function (string $class): void {
            if (str_starts_with($class, 'PluginGrcmanager')) {
                $file = strtolower(substr($class, strlen('PluginGrcmanager')));
                require_once dirname(__DIR__, 3) . '/inc/' . $file . '.class.php';
            } elseif (!str_contains($class, '\\')) {
                // CommonGLPI, CommonDBTM, Change... : la même classe réduite.
                class_alias(FakeItem::class, $class);
            }
        });
    }
}
