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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Http\Firewall;
use Glpi\Plugin\Hooks;

/**
 * Issue #1513 (couverture) : déclarations de setup.php, exécutées par GLPI à chaque page avant que
 * la mesure de couverture ne commence. Garde-fou de sécurité d'abord : les seules pages ouvertes
 * sans session sont celles qui s'authentifient elles-mêmes par un jeton dédié (calendrier, portail
 * fournisseur, signalement fournisseur, page de confiance, signalement anonyme, serveur MCP). Toute
 * nouvelle page sans session doit être ajoutée ici sciemment. Ensuite : chaque crochet déclaré
 * mène à une fonction ou une méthode qui existe, et les métadonnées du plugin sont cohérentes.
 */
final class PluginSetupTest extends GrcmanagerIntegrationTestCase
{
    /** Pages du plugin ouvertes sans session, chacune protégée par son propre jeton. */
    private const SESSION_FREE_PAGES = [
        '#^/front/compliancecalendar\.ics\.php$#',
        '#^/front/mcp\.php$#',
        '#^/front/supplierportal\.php$#',
        '#^/front/supplierreport\.public\.php$#',
        '#^/front/trustcenter\.public\.php$#',
        '#^/front/whistleblowing\.php$#',
    ];

    /** @var array<string, mixed> */
    private array $hooks = [];

    /** @var array<string, mixed> */
    private array $config = [];

    /** @var array<string, mixed> */
    private array $tabs = [];

    /** @var array<string, mixed> */
    private array $strategies = [];

    protected function setUp(): void
    {
        global $PLUGIN_HOOKS, $CFG_GLPI;

        parent::setUp();
        // plugin_init_grcmanager() ajoute à des listes globales (types, onglets) : tout est rendu
        // en fin de test pour ne pas changer les tests suivants.
        $this->hooks = $PLUGIN_HOOKS;
        $this->config = $CFG_GLPI instanceof \ArrayObject ? $CFG_GLPI->getArrayCopy() : (array) $CFG_GLPI;
        $this->tabs = (array) $this->staticProperty(\CommonGLPI::class, 'othertabs');
        $this->strategies = (array) $this->staticProperty(Firewall::class, 'plugins_legacy_scripts_strategies');
    }

    protected function tearDown(): void
    {
        global $PLUGIN_HOOKS, $CFG_GLPI;

        $PLUGIN_HOOKS = $this->hooks;
        $current = $CFG_GLPI instanceof \ArrayObject ? $CFG_GLPI->getArrayCopy() : (array) $CFG_GLPI;
        foreach (array_keys($current) as $key) {
            if (!array_key_exists($key, $this->config)) {
                unset($CFG_GLPI[$key]);
            }
        }
        foreach ($this->config as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $this->setStaticProperty(\CommonGLPI::class, 'othertabs', $this->tabs);
        $this->setStaticProperty(Firewall::class, 'plugins_legacy_scripts_strategies', $this->strategies);
        parent::tearDown();
    }

    private function staticProperty(string $class, string $name): mixed
    {
        $property = new \ReflectionProperty($class, $name);

        return $property->getValue();
    }

    private function setStaticProperty(string $class, string $name, mixed $value): void
    {
        (new \ReflectionProperty($class, $name))->setValue(null, $value);
    }

    private function init(): void
    {
        $this->setStaticProperty(Firewall::class, 'plugins_legacy_scripts_strategies', []);
        plugin_init_grcmanager();
    }

    public function testOnlyPagesProtectedByTheirOwnTokenAreOpenWithoutSession(): void
    {
        $this->init();

        $strategies = (array) $this->staticProperty(Firewall::class, 'plugins_legacy_scripts_strategies');
        $open = array_keys(array_filter(
            (array) ($strategies['grcmanager'] ?? []),
            static fn ($strategy): bool => $strategy === Firewall::STRATEGY_NO_CHECK
        ));
        sort($open);
        $this->assertSame(self::SESSION_FREE_PAGES, $open);
        $this->assertSame([], array_diff(array_keys((array) ($strategies['grcmanager'] ?? [])), $open));

        // Aucune autre page de front/ ne correspond à l'un de ces motifs.
        $matched = [];
        foreach (glob(dirname(__DIR__, 2) . '/front/*.php') ?: [] as $file) {
            $path = '/front/' . basename($file);
            foreach ($open as $pattern) {
                if (preg_match($pattern, $path) === 1) {
                    $matched[] = $path;
                }
            }
        }
        sort($matched);
        $this->assertSame([
            '/front/compliancecalendar.ics.php',
            '/front/mcp.php',
            '/front/supplierportal.php',
            '/front/supplierreport.public.php',
            '/front/trustcenter.public.php',
            '/front/whistleblowing.php',
        ], $matched, 'chaque motif vise exactement une page existante');
    }

    public function testEveryDeclaredHookLeadsToExistingCode(): void
    {
        global $PLUGIN_HOOKS;

        $this->init();

        $this->assertTrue($PLUGIN_HOOKS['csrf_compliant']['grcmanager']);
        $this->assertSame('front/config.php', $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['grcmanager']);
        $root = dirname(__DIR__, 2);
        $this->assertFileExists($root . '/' . $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['grcmanager']);
        foreach ([Hooks::ADD_CSS, Hooks::ADD_JAVASCRIPT] as $hook) {
            foreach ((array) $PLUGIN_HOOKS[$hook]['grcmanager'] as $asset) {
                $this->assertFileExists($root . '/public/' . $asset, $asset);
            }
        }

        $missing = [];
        foreach ($PLUGIN_HOOKS as $hook => $plugins) {
            if (!is_array($plugins) || !isset($plugins['grcmanager'])) {
                continue;
            }
            $declared = $plugins['grcmanager'];
            $candidates = is_array($declared) && !is_callable($declared) ? $declared : [$declared];
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && str_starts_with($candidate, 'plugin_grcmanager_')) {
                    if (!function_exists($candidate)) {
                        $missing[] = $hook . ' -> ' . $candidate;
                    }
                } elseif (is_array($candidate) && count($candidate) === 2 && is_string($candidate[0] ?? null)) {
                    if (str_starts_with($candidate[0], 'GlpiPlugin\\Grcmanager\\') && !is_callable($candidate)) {
                        $missing[] = $hook . ' -> ' . $candidate[0] . '::' . (string) $candidate[1];
                    }
                }
            }
        }
        $this->assertSame([], $missing);

        // Onglets du plugin posés sur les fiches du cœur (risques sur les ordinateurs, par exemple).
        $tabs = (array) $this->staticProperty(\CommonGLPI::class, 'othertabs');
        $this->assertArrayHasKey(\GlpiPlugin\Grcmanager\Risk::class, (array) ($tabs[\Computer::class] ?? []));
    }

    public function testThePluginDescribesItselfConsistently(): void
    {
        $version = plugin_version_grcmanager();
        $this->assertSame(PLUGIN_GRCMANAGER_VERSION, $version['version']);
        $this->assertSame('GPL-3.0-or-later', $version['license']);
        $this->assertSame(PLUGIN_GRCMANAGER_MIN_PHP, $version['requirements']['php']['min']);
        $this->assertTrue(version_compare(PHP_VERSION, $version['requirements']['php']['min'], '>='));
        $this->assertTrue(version_compare(
            $version['requirements']['glpi']['min'],
            $version['requirements']['glpi']['max'],
            '<'
        ));

        ob_start();
        $this->assertTrue(plugin_grcmanager_check_prerequisites(), 'instance de test conforme');
        $this->assertSame('', (string) ob_get_clean(), 'aucun message quand tout est conforme');
        $this->assertTrue(plugin_grcmanager_check_config());
        $this->assertTrue(plugin_grcmanager_check_config(true));
    }

    public function testAnEmptyPluginSectorIsRemovedFromTheMenu(): void
    {
        // Aucune rubrique visible pour ce profil : le secteur disparaît au lieu de mener à une erreur.
        $menu = plugin_grcmanager_redefine_menus([
            'grcmanager' => ['title' => 'GRC', 'content' => [
                strtolower(\GlpiPlugin\Grcmanager\Menu::class) => ['title' => 'anchor'],
            ]],
            'assets'     => ['title' => 'Assets', 'content' => ['computer' => ['title' => 'Computers']]],
        ]);
        $this->assertArrayNotHasKey('grcmanager', $menu);
        $this->assertArrayHasKey('assets', $menu);

        // Une rubrique visible : le secteur reste, sans l'ancre technique.
        $menu = plugin_grcmanager_redefine_menus([
            'grcmanager' => ['title' => 'GRC', 'content' => [
                strtolower(\GlpiPlugin\Grcmanager\Menu::class) => ['title' => 'anchor'],
                'risks' => ['title' => 'Risks'],
            ]],
        ]);
        $this->assertArrayHasKey('grcmanager', $menu);
        $this->assertArrayHasKey('risks', $menu['grcmanager']['content']);
        $this->assertArrayNotHasKey(
            strtolower(\GlpiPlugin\Grcmanager\Menu::class),
            $menu['grcmanager']['content']
        );
    }
}
