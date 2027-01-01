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

use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use GlpiPlugin\Grcmanager\SettingLabel;

/** Réglages lisibles dans la comparaison d'un fichier : nom, valeur, et rien de plus que ce que la personne peut lire. */
final class SettingLabelTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    public function testAKnownModuleNamesTheSetting(): void
    {
        $this->assertStringContainsString('Uptime Kuma', SettingLabel::label('uptimekuma_url'));
        $this->assertStringNotContainsString('url', SettingLabel::label('uptimekuma_url'));
        $this->assertNotSame(SettingLabel::label('zabbix_enabled'), SettingLabel::label('zabbix_url'));
        $this->assertStringStartsWith('GitLab', SettingLabel::label('codesecurity_gitlab_url'), 'Le plus précis.');
        $this->assertStringStartsWith('Zabbix', SettingLabel::label('zabbix_nms_type'));
        foreach (['zabbix_nms_type', 'consistency_rules'] as $key) {
            $this->assertStringEndsNotWith(SettingLabel::other(), SettingLabel::label($key));
            $this->assertStringNotContainsString(str_replace('_', ' ', $key), SettingLabel::label($key));
        }
        $this->assertStringNotContainsString('_', SettingLabel::label('ciso_groups_id'));
    }

    /** Un réglage inconnu n'est jamais nommé d'après son nom technique, qui resterait en anglais. */
    public function testAnUnknownSettingIsNotNamedAfterItsTechnicalName(): void
    {
        $this->assertSame(SettingLabel::other(), SettingLabel::label('brand_new_thing'));
        $this->assertStringStartsWith('Zabbix', SettingLabel::label('zabbix_brand_new'));
        $this->assertStringEndsWith(SettingLabel::other(), SettingLabel::label('zabbix_brand_new'));
        $this->assertStringNotContainsString('brand', SettingLabel::label('zabbix_brand_new'));
    }

    /** Chaque réglage enregistré par le plugin a son nom : un nouveau réglage s'ajoute à SettingLabel. */
    public function testEverySettingWrittenByTheCodeHasAName(): void
    {
        $keys = array_keys(\Config::getConfigurationValues('plugin:grcmanager'));
        $root = dirname(__DIR__, 2) . '/src';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());
            if (!str_contains($source, 'setConfigurationValues(')) {
                continue;
            }
            $constant = "/const (?:CONFIG_\\w+|\\w*_KEY|CONFIG_KEY) = '([a-z0-9]+_[a-z0-9_]+)'/";
            preg_match_all($constant, $source, $constants);
            preg_match_all("/setConfigurationValues\\([^;]*?'([a-z0-9]+_[a-z0-9_]+)'\\s*=>/s", $source, $literals);
            array_push($keys, ...$constants[1], ...$literals[1]);
        }
        $keys = array_filter(
            array_unique($keys),
            // « grcmanager_… » et « plugin_grcmanager_… » : clés de session et de verrou, pas des réglages.
            static fn (string $key): bool => !SettingsFile::isState($key)
                && preg_match('/^(plugin_)?grcmanager_/', $key) !== 1
        );
        $this->assertGreaterThan(120, count($keys));
        $unnamed = array_filter(
            $keys,
            static fn (string $key): bool => str_ends_with(SettingLabel::label($key), SettingLabel::other())
        );
        $this->assertSame([], array_values($unnamed));
    }

    public function testValuesAreReadable(): void
    {
        $this->assertSame('Yes', SettingLabel::value('zabbix_enabled', '1'));
        $this->assertSame('No', SettingLabel::value('zabbix_enabled', '0'));
        $this->assertSame('iso27001, gdpr', SettingLabel::value('active_standards', '["iso27001","gdpr"]'));
        $this->assertSame('[["a"]]', SettingLabel::value('x', '[["a"]]'));
        $this->assertSame('["coupé...', SettingLabel::value('x', '["coupé...'));
        $this->assertSame('30', SettingLabel::value('license_expiring_days', '30'));
        $this->assertSame('', SettingLabel::value('ciso_groups_id', '0'));
    }

    public function testNamesOfEntitiesAndGroupsFollowTheRightsOfThePerson(): void
    {
        $entity = $this->createTestEntity(0, 'PhpUnitDemo entité lisible');
        $group = (int) (new \Group())->add(['name' => 'PhpUnitDemo groupe lisible', 'entities_id' => 0]);
        $this->assertSame(
            'PhpUnitDemo entité lisible',
            SettingLabel::value('zabbix_entities_id', (string) $entity)
        );
        $this->assertSame('PhpUnitDemo groupe lisible', SettingLabel::value('ciso_groups_id', (string) $group));

        $saved = $_SESSION;
        $_SESSION['glpiactiveentities'] = [$entity + 100000 => $entity + 100000];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $_SESSION['glpiactiveprofile']['group'] = 0;
        $hidden = [
            SettingLabel::value('zabbix_entities_id', (string) $entity),
            SettingLabel::value('ciso_groups_id', (string) $group),
        ];
        $_SESSION = $saved;
        foreach ($hidden as $text) {
            $this->assertStringNotContainsString('PhpUnitDemo', $text);
        }
        $this->assertStringContainsString((string) $entity, $hidden[0]);
    }

    public function testTheRecordedValuesAreUntouchedAndTheTechnicalNameStaysVisible(): void
    {
        $line = SettingLabel::describe([
            'key' => 'settings.zabbix_enabled', 'section' => SettingsFile::SECTION_SETTINGS, 'name' => 'zabbix_enabled',
            'status' => SettingsFile::STATUS_CHANGE, 'reason' => '', 'old' => '0', 'new' => '1', 'value' => '1',
        ]);
        $this->assertSame(['0', '1', '1'], [$line['old'], $line['new'], $line['value']]);
        $risk = SettingLabel::describe([
            'key' => 'risk_matrix.matrix', 'section' => SettingsFile::SECTION_RISK, 'name' => 'matrix',
            'status' => SettingsFile::STATUS_REFUSED, 'reason' => SettingsFile::REASON_SCALE_SIZE, 'old' => '',
            'new' => '{}', 'value' => null,
        ]);
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            '@grcmanager/settings_file_preview.html.twig',
            [
                'title' => 'x', 'page_url' => '/x', 'config_url' => '/y', 'can_apply' => true, 'reasons' => [],
                'diff' => ['lines' => [$line, $risk], 'unchanged' => 0, 'secrets_kept' => 0],
                'status_change' => SettingsFile::STATUS_CHANGE, 'max_kb' => 1,
            ]
        );
        $this->assertStringContainsString('<code>settings.zabbix_enabled</code>', $html);
        $this->assertStringContainsString('value="settings.zabbix_enabled"', $html);
        $this->assertStringContainsString($line['label'], $html);
        $this->assertStringContainsString('<code>risk_matrix.matrix</code>', $html);
    }

    /** Colonnes du dernier import CSV : mémoire du plugin, pas un réglage du fichier. */
    public function testColumnsOfTheLastImportAreNotSettings(): void
    {
        $this->assertTrue(SettingsFile::isState('import_columns_edr'));
    }
}
