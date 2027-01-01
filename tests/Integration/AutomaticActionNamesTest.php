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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\TrainingCycle;

/**
 * Une page ne montre jamais le nom interne d'une action automatique (« trainingcycle ») : elle la nomme par son
 * libellé, celui que GLPI montre dans sa liste des actions automatiques.
 */
final class AutomaticActionNamesTest extends GrcmanagerIntegrationTestCase
{
    /** Écran de la PR #2050, qui corrige et contrôle déjà son propre texte. */
    private const ELSEWHERE = ['_personal_digest_preference.html.twig'];

    /** @return list<string> noms internes des actions automatiques du plugin, et de celle de GLPI qu'il cite */
    private function names(): array
    {
        global $DB;

        $names = ['checkupdate'];
        $tasks = $DB->request(['FROM' => 'glpi_crontasks', 'WHERE' => ['itemtype' => ['LIKE', '%Grcmanager%']]]);
        foreach ($tasks as $task) {
            $names[] = (string) $task['name'];
        }
        $this->assertContains('trainingcycle', $names);
        $this->assertContains('breachmonitor', $names);

        return $names;
    }

    public function testTheSettingsPagesNeverShowAnInternalName(): void
    {
        // « zabbix », « virtualization » : aussi le nom courant du produit ou du sujet, permis hors guillemets.
        // Casse respectée : la page « Virtualization » se cite par son titre, l'action s'écrit en minuscules.
        $names = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $this->names()));
        $quoted = '/["«“]\s*(' . $names . ')\s*["»”]/u';
        $tabs = 0;
        foreach (ConfigTabs::tabClasses() as $tab) {
            $page = ConfigTabs::pageData($tab::key());
            if ($page['blocks'] === []) {
                continue;
            }
            $tabs++;
            $html = TemplateRenderer::getInstance()->render('@grcmanager/config_form.html.twig', $page + [
                'csrf_token' => 'phpunit', 'can_edit_config' => true, 'can_edit_sensitive' => true,
            ]);
            $html = (string) preg_replace('~<(script|style)\b.*?</\1>~s', '', $html);
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
            $this->assertDoesNotMatchRegularExpression($quoted, $text, 'Onglet ' . $tab::key());
            // Un nom fabriqué d'un seul tenant (« trainingcycle ») n'a pas d'autre sens : jamais, même sans guillemets.
            $this->assertDoesNotMatchRegularExpression(
                '/\b(trainingcycle|breachmonitor|backupcoverageimport|configscanimport|licenseexpiry|checkupdate)\b/',
                $text,
                'Onglet ' . $tab::key()
            );
        }
        $this->assertGreaterThan(3, $tabs, 'Les onglets de réglages sont bien affichés.');
    }

    /** Textes affichés sous condition (tâche arrêtée, module inactif) : lus dans les gabarits. */
    public function testNoTranslatedTextOfATemplateQuotesAnInternalName(): void
    {
        $names = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $this->names()));
        $root = dirname(__DIR__, 2) . '/templates';
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        $read = 0;
        $found = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'twig' || in_array($file->getFilename(), self::ELSEWHERE, true)) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $read += preg_match_all("/_[_nx]\\('((?:[^'\\\\]|\\\\.)*)'/", $source, $texts);
            foreach ($texts[1] as $text) {
                if (preg_match('/"(' . $names . ')"/i', $text) === 1) {
                    $found[] = $file->getFilename() . ' : ' . $text;
                }
            }
        }
        $this->assertGreaterThan(1000, $read);
        $this->assertSame([], $found);
    }

    /** Sans libellé, la liste des actions automatiques de GLPI n'a que le nom interne à montrer. */
    public function testEveryActionOfThePluginHasALabel(): void
    {
        global $DB;

        $without = [];
        $tasks = $DB->request(['FROM' => 'glpi_crontasks', 'WHERE' => ['itemtype' => ['LIKE', '%Grcmanager%']]]);
        foreach ($tasks as $task) {
            $class = (string) $task['itemtype'];
            $info = method_exists($class, 'cronInfo') ? $class::cronInfo((string) $task['name']) : [];
            if (trim((string) ($info['description'] ?? '')) === '') {
                $without[] = $class . ' : ' . $task['name'];
            }
        }
        $this->assertSame([], $without);
    }

    public function testTheTrainingProgrammeNamesTheActionByItsLabel(): void
    {
        $label = TrainingCycle::cronInfo(TrainingCycle::CRON_NAME)['description'];
        $page = ConfigTabs::blockClasses();
        $block = array_values(array_filter($page, static fn (string $class): bool => $class::key() === 'TrainingReminders'))[0];
        $html = TemplateRenderer::getInstance()->render(
            $block::template(),
            $block::data() + ['csrf_token' => '', 'can_edit_config' => true]
        );
        $this->assertNotSame('', $label);
        $this->assertStringContainsString($label, html_entity_decode($html, ENT_QUOTES | ENT_HTML5));
    }
}
