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

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\SettingsFileBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFileStore;

/**
 * Issue #1450 : export et import des réglages du plugin en YAML, sur une vraie instance. Aucun
 * libellé traduit n'est comparé (la CI tourne en anglais, l'instance de développement en français).
 * Données fictives.
 */
final class SettingsFileTest extends GrcmanagerIntegrationTestCase
{
    private const FAKE_VALUE = 'not-a-real-value';

    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'];
        Config::setConfigurationValues(SettingsFileStore::CONTEXT, [
            'evidencepack_max_mb'    => '150',
            'endoflife_warning_days' => '90',
            'frameworks_disabled'    => '["pci_dss"]',
            'sentinelone_api_token'  => self::FAKE_VALUE,
        ]);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profile;
        unset($_SESSION[SettingsFileStore::SESSION_KEY]);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private static function document(string $yaml): array
    {
        $parsed = SettingsFile::parse($yaml);
        self::assertSame('', $parsed['error']);

        return $parsed['document'];
    }

    /** Valeur enregistrée du secret (chiffrée par GLPI ou non selon la version). */
    private static function storedSecret(): string
    {
        return (string) Config::getConfigurationValues(
            SettingsFileStore::CONTEXT,
            ['sentinelone_api_token']
        )['sentinelone_api_token'];
    }

    private static function auditRows(): int
    {
        return countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']);
    }

    public function testBlockIsInTheGeneralTabForThoseWhoCanUpdateTheConfiguration(): void
    {
        $this->assertSame('general', ConfigTabs::tabOfAnchor(SettingsFileBlock::ANCHOR));
        $this->assertTrue(SettingsFileBlock::canView());

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $this->assertFalse(SettingsFileBlock::canView());
    }

    public function testExportHoldsNoSecretAndRoundTripChangesNothing(): void
    {
        $yaml = SettingsFileStore::export();

        // Ni le secret, ni sa forme chiffrée par GLPI.
        $stored = self::storedSecret();
        $this->assertStringNotContainsString(self::FAKE_VALUE, $yaml);
        $this->assertStringNotContainsString($stored, $yaml);
        $this->assertStringContainsString(SettingsFile::SECRET_PLACEHOLDER, $yaml);
        $document = self::document($yaml);
        $this->assertSame(150, $document['settings']['evidencepack_max_mb']);
        $this->assertSame(SettingsFile::SECRET_PLACEHOLDER, $document['settings']['sentinelone_api_token']);

        $before = self::auditRows();
        $diff = SettingsFileStore::diff($document);
        $this->assertSame([], $diff['lines']);
        $this->assertGreaterThanOrEqual(1, $diff['secrets_kept']);
        $this->assertSame(0, SettingsFileStore::apply($document, ['settings.evidencepack_max_mb']));
        $this->assertSame($before, self::auditRows());
        $this->assertSame(self::storedSecret(), $stored);
    }

    public function testOnlyTickedLinesAreAppliedAndEachChangeIsLogged(): void
    {
        $secret = self::storedSecret();
        $document = self::document(SettingsFileStore::export());
        $document['settings']['evidencepack_max_mb'] = 175;
        $document['settings']['endoflife_warning_days'] = 60;
        $document['settings']['frameworks_disabled'] = ['pci_dss', 'hds'];

        $keys = array_column(SettingsFileStore::diff($document)['lines'], 'key');
        sort($keys);
        $this->assertSame(
            ['settings.endoflife_warning_days', 'settings.evidencepack_max_mb', 'settings.frameworks_disabled'],
            $keys
        );

        $before = self::auditRows();
        $ticked = ['settings.evidencepack_max_mb', 'settings.frameworks_disabled'];
        $this->assertSame(2, SettingsFileStore::apply($document, $ticked));
        $values = Config::getConfigurationValues(
            SettingsFileStore::CONTEXT,
            ['evidencepack_max_mb', 'endoflife_warning_days', 'frameworks_disabled', 'sentinelone_api_token']
        );
        $this->assertSame('175', $values['evidencepack_max_mb']);
        $this->assertSame('90', $values['endoflife_warning_days']);
        $this->assertSame(['pci_dss', 'hds'], json_decode($values['frameworks_disabled'], true));
        $this->assertSame($secret, $values['sentinelone_api_token']);
        $this->assertSame($before + 2, self::auditRows());

        global $DB;
        $last = $DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => 'config_change'],
            'ORDER' => 'id DESC',
            'LIMIT' => 2,
        ]);
        $logged = [];
        foreach ($last as $row) {
            $details = json_decode((string) $row['details'], true);
            $logged[] = $details['key'];
            $this->assertSame('settings_file', $details['source']);
        }
        sort($logged);
        $this->assertSame(['settings.evidencepack_max_mb', 'settings.frameworks_disabled'], $logged);
    }

    public function testUnknownKeysAreRefusedAndNeverWritten(): void
    {
        $document = self::document(SettingsFileStore::export());
        $document['settings']['not_a_setting_1450'] = 1;
        $document['settings']['url_rewriting'] = 1;
        $document['settings']['evidencepack_max_mb'] = 'a lot';

        $lines = [];
        foreach (SettingsFileStore::diff($document)['lines'] as $line) {
            $lines[$line['key']] = $line;
        }
        $this->assertSame(SettingsFile::REASON_UNKNOWN, $lines['settings.not_a_setting_1450']['reason']);
        $this->assertSame(SettingsFile::REASON_UNKNOWN, $lines['settings.url_rewriting']['reason']);
        $this->assertSame(SettingsFile::REASON_INVALID, $lines['settings.evidencepack_max_mb']['reason']);

        $this->assertSame(0, SettingsFileStore::apply($document, array_keys($lines)));
        $this->assertSame(
            [],
            Config::getConfigurationValues(SettingsFileStore::CONTEXT, ['not_a_setting_1450', 'url_rewriting'])
        );
        $this->assertSame(
            '150',
            Config::getConfigurationValues(SettingsFileStore::CONTEXT, ['evidencepack_max_mb'])['evidencepack_max_mb']
        );
    }

    public function testWithoutTheRightNothingIsExportedNorWritten(): void
    {
        $document = self::document(SettingsFileStore::export());
        $document['settings']['evidencepack_max_mb'] = 175;
        $before = self::auditRows();

        // Sans le droit de modifier la configuration du plugin : ni export, ni aperçu, ni écriture.
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $this->assertFalse(SettingsFileStore::canUse());
        $this->assertSame('', SettingsFileStore::export());
        $empty = "format: grcmanager-settings\nformat_version: 1\n";
        $this->assertNotSame('', SettingsFileStore::preview($empty)['error']);
        $this->assertSame(0, SettingsFileStore::apply($document, ['settings.evidencepack_max_mb']));

        // Avec ce droit mais sans celui de la configuration générale de GLPI : aperçu seulement.
        $_SESSION['glpiactiveprofile'] = $this->profile;
        $_SESSION['glpiactiveprofile']['config'] = READ;
        $this->assertTrue(SettingsFileStore::canUse());
        $this->assertFalse(SettingsFileStore::canApply());
        $this->assertSame(0, SettingsFileStore::apply($document, ['settings.evidencepack_max_mb']));

        $this->assertSame($before, self::auditRows());
        $this->assertSame(
            '150',
            Config::getConfigurationValues(SettingsFileStore::CONTEXT, ['evidencepack_max_mb'])['evidencepack_max_mb']
        );
    }
}
