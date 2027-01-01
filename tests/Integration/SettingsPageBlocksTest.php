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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CgaAuditEvidence;
use GlpiPlugin\Grcmanager\Config\Block\CgaAuditBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1513 : page de configuration du plugin (Configuration > Plugins > GRC Manager), tous
 * onglets confondus. Chaque onglet s'affiche pour un administrateur avec tous ses blocs, aucun
 * secret enregistré (configuration sécurisée de GLPI) n'apparaît jamais dans la page, et avec un
 * profil en lecture seule chaque bloc refuse l'enregistrement sans rien écrire. Garde-fou : un bloc
 * ajouté plus tard est contrôlé de la même façon sans modifier ce test.
 */
final class SettingsPageBlocksTest extends GrcmanagerIntegrationTestCase
{
    use SettingsBlockSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openBlockSession();
        // Tous les référentiels actifs : les blocs propres à un référentiel (DORA, ReCyF, ACN...)
        // sont contrôlés quelle que soit la configuration de l'instance (installation neuve en CI).
        FrameworkConfig::save(FrameworkConfig::keys());
        // De même pour les normes : bloc de l'énergie (ISO 50001), par exemple.
        ActiveStandards::save(StandardRules::KNOWN, false);
    }

    protected function tearDown(): void
    {
        $this->closeBlockSession();
        parent::tearDown();
        FrameworkConfig::reset();
        ActiveStandards::reset();
    }

    /** Page d'un onglet, comme front/config.php l'affiche. */
    private function page(string $tab): string
    {
        $renderer = TemplateRenderer::getInstance();

        return $renderer->render('@grcmanager/config_form.html.twig', ConfigTabs::pageData($tab) + [
            'csrf_token'         => 'phpunit-csrf',
            'can_edit_config'    => true,
            'can_edit_sensitive' => true,
        ]);
    }

    /** Sommaire de l'onglet : un emplacement, et un repère unique par bloc affiché. */
    public function testEachBlockIsReachableFromTheTabSummary(): void
    {
        foreach (ConfigTabs::visibleTabs() as $tab) {
            $html = $this->page($tab);
            $this->assertSame(1, substr_count($html, 'id="grc-config-toc"'), $tab);
            preg_match_all('/data-grc-config-block="([^"]*)"/', $html, $blocks);
            $this->assertNotSame([], $blocks[1], $tab);
            $this->assertSame(array_unique($blocks[1]), $blocks[1], $tab);
        }
    }

    /**
     * Boutons d'envoi reconnus par un bloc : clés de $_POST testées par la première condition de
     * son handle().
     *
     * @param class-string $block
     * @return list<string>
     */
    private static function buttons(string $block): array
    {
        $method = new \ReflectionMethod($block, 'handle');
        if ($method->getDeclaringClass()->getName() !== $block) {
            return [];
        }
        $lines = file((string) $method->getFileName()) ?: [];
        $body = implode('', array_slice(
            $lines,
            (int) $method->getStartLine() - 1,
            (int) $method->getEndLine() - (int) $method->getStartLine() + 1
        ));
        if (preg_match('/if\s*\((.*?)\)\s*\{\s*return false;/s', $body, $m) !== 1) {
            return [];
        }
        preg_match_all("/\\\$_POST\\['([a-z0-9_]+)'\\]/", $m[1], $keys);

        return array_values(array_unique($keys[1]));
    }

    public function testEveryTabShowsAllItsBlocksToAnAdministrator(): void
    {
        $tabs = ConfigTabs::visibleTabs();
        $this->assertNotEmpty($tabs);
        $this->assertSame($tabs[0], ConfigTabs::current('PHPU1513-unknown'), 'onglet inconnu : le premier');
        $this->assertSame($tabs[1] ?? $tabs[0], ConfigTabs::current($tabs[1] ?? $tabs[0]));

        $missing = [];
        foreach ($tabs as $tab) {
            $html = $this->page($tab);
            $this->assertStringContainsString('data-current="' . $tab . '"', $html, $tab);
            foreach (ConfigTabs::blocksOf($tab) as $block) {
                $this->assertSame($tab, $block::tab());
                // Issue #1908 : cadre propre au plugin Configuration GLPI Auto, absent sans lui.
                if ($block === CgaAuditBlock::class && !CgaAuditEvidence::isAvailable()) {
                    $this->assertStringNotContainsString('id="' . CgaAuditBlock::ANCHOR . '"', $html);
                    continue;
                }
                foreach (array_slice($block::anchors(), 0, 1) as $anchor) {
                    $this->assertSame($tab, ConfigTabs::tabOfAnchor($anchor), $anchor);
                    $this->assertStringContainsString('#' . rawurlencode($anchor), ConfigTabs::anchorUrl($anchor));
                    if (!str_contains($html, 'id="' . $anchor . '"')) {
                        $missing[] = $block . ' #' . $anchor;
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'chaque bloc affiché porte son identifiant (anciens liens)');
        $this->assertSame('', ConfigTabs::tabOfAnchor('PHPU1513-none'));
        $this->assertStringEndsWith('/front/config.php', ConfigTabs::anchorUrl('PHPU1513-none'));
        // Envoi qu'aucun bloc ne reconnaît : rien n'est traité.
        $_POST = ['PHPU1513_unknown_button' => '1'];
        try {
            $this->assertFalse(ConfigTabs::handlePost());
        } finally {
            $_POST = [];
        }
    }

    public function testNoStoredSecretIsEverPrintedInThePage(): void
    {
        global $PLUGIN_HOOKS;

        $secured = (array) ($PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['grcmanager'] ?? []);
        $this->assertNotEmpty($secured, 'secrets déclarés en configuration sécurisée');
        $values = [];
        foreach (array_values($secured) as $i => $key) {
            $values[$key] = 'PHPU1513SECRET' . $i . 'X' . bin2hex(random_bytes(4));
        }
        \Config::setConfigurationValues('plugin:grcmanager', $values);

        // Chiffrés en base par GLPI.
        global $DB;
        foreach ($values as $key => $plain) {
            $raw = (string) ($DB->request([
                'SELECT' => ['value'], 'FROM' => 'glpi_configs',
                'WHERE'  => ['context' => 'plugin:grcmanager', 'name' => $key],
            ])->current()['value'] ?? '');
            $this->assertStringNotContainsString($plain, $raw, $key);
        }

        $leaks = [];
        foreach (ConfigTabs::visibleTabs() as $tab) {
            $html = $this->page($tab);
            foreach ($values as $key => $plain) {
                if (str_contains($html, $plain)) {
                    $leaks[] = $tab . ' : ' . $key;
                }
            }
        }
        $this->assertSame([], $leaks);
    }

    public function testEveryBlockRefusesToSaveForAReadOnlyProfile(): void
    {
        $before = $this->configRows();
        $this->readOnlyProfile();

        $checked = 0;
        $accepted = [];
        foreach (ConfigTabs::blockClasses() as $block) {
            foreach (self::buttons($block) as $button) {
                $result = $this->submit($block, [$button => '1']);
                $checked++;
                if ($result['result'] !== 'denied') {
                    $accepted[] = $block . ' ' . $button . ' : ' . $result['result'];
                }
            }
        }
        $this->assertGreaterThan(40, $checked, 'boutons des blocs trouvés');
        $this->assertSame([], $accepted, 'envoi accepté sans le droit de modification');
        $this->assertSame($before, $this->configRows(), 'aucun réglage écrit');
    }

    /**
     * Formulaire vide ou tronqué (navigateur, extension, ancien onglet) : chaque bloc l'enregistre
     * avec ses valeurs par défaut ou le refuse par un message, jamais par une erreur. Les boutons
     * qui appellent un serveur externe (essai de connexion, envoi, lecture) ne sont pas pressés.
     */
    public function testAnEmptyFormIsHandledWithoutErrorByEveryBlock(): void
    {
        $failures = [];
        $handled = 0;
        foreach (ConfigTabs::blockClasses() as $block) {
            foreach (self::buttons($block) as $button) {
                if (preg_match('/^(test|send|run|fetch|read|sync|import|check|refresh|probe)_/', $button) === 1) {
                    continue;
                }
                try {
                    $result = $this->submit($block, [$button => '1']);
                } catch (\Throwable $e) {
                    $failures[] = $block . ' ' . $button . ' : ' . get_class($e) . ' ' . $e->getMessage();
                    continue;
                }
                if (!in_array($result['result'], ['redirect', 'handled'], true)) {
                    $failures[] = $block . ' ' . $button . ' : ' . $result['result'];
                    continue;
                }
                $handled++;
            }
        }
        $this->assertSame([], $failures);
        $this->assertGreaterThan(30, $handled);
    }

    public function testATabWithoutAnyVisibleBlockIsHidden(): void
    {
        $all = ConfigTabs::visibleTabs();
        foreach ($_SESSION['glpiactiveprofile'] as $name => $value) {
            if (is_int($value) && $name !== 'id') {
                $_SESSION['glpiactiveprofile'][$name] = 0;
            }
        }
        $this->assertSame([], ConfigTabs::visibleTabs(), 'aucun droit : aucun onglet');
        $this->assertSame('', ConfigTabs::current($all[0] ?? ''));
    }
}
