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

namespace GlpiPlugin\Grcmanager\Tests\Services\Settings;

use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixDefaults;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1450 : format du fichier de réglages, sans GLPI. Données fictives.
 */
final class SettingsFileTest extends TestCase
{
    private const SECURED = ['vendor_api_token'];

    /** @return array<string, string> */
    private static function settings(): array
    {
        return [
            'park_sla_days_kev'   => '7',
            'park_ticket_epss'    => '0.5',
            'vendor_enabled'      => '1',
            'vendor_url'          => 'https://vendor.example.test',
            'vendor_api_token'    => 'fictitious-token-123',
            'other_password'      => 'fictitious-password',
            'empty_secret_key'    => '',
            'frameworks_disabled' => '["pci_dss","hds"]',
            'lead_days'           => '{"scope":150,"context":120}',
            'trust_center_title'  => 'Security & trust',
            'leading_zero'        => '007',
            'when'                => '2026-01-15',
            'ciso_groups_id'      => '12',
            'vendor_last_run'     => '{"date":"2026-01-01 00:00:00"}',
            'park_kev_fetched_at' => '2026-01-01 00:00:00',
        ];
    }

    /** @return array{size: int, matrix: array<mixed>, labels: array<mixed>} */
    private static function risk(): array
    {
        return [
            'size'   => 4,
            'matrix' => RiskMatrixDefaults::MATRIX,
            'labels' => ['probability' => ['rare' => 'Almost never'], 'impact' => []],
        ];
    }

    private static function export(): string
    {
        $document = SettingsFile::document(self::settings(), self::SECURED, self::risk());

        return SettingsFile::dump($document, "Fictitious\nheader");
    }

    /**
     * @param array<string, mixed> $document
     * @return array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int}
     */
    private static function compare(array $document, ?callable $exists = null): array
    {
        return SettingsFile::compare($document, self::settings(), self::SECURED, self::risk(), $exists);
    }

    /** @return array<string, mixed> */
    private static function parsed(string $yaml): array
    {
        $parsed = SettingsFile::parse($yaml);
        self::assertSame('', $parsed['error']);

        return $parsed['document'];
    }

    /**
     * @param array{lines: list<array<string, mixed>>} $diff
     * @return array<string, array<string, mixed>>
     */
    private static function byKey(array $diff): array
    {
        $out = [];
        foreach ($diff['lines'] as $line) {
            $out[$line['key']] = $line;
        }

        return $out;
    }

    public function testRoundTripChangesNothing(): void
    {
        $diff = self::compare(self::parsed(self::export()));

        $this->assertSame([], $diff['lines']);
        $this->assertSame(2, $diff['secrets_kept']);
        $this->assertGreaterThan(5, $diff['unchanged']);
    }

    public function testExportHasNoSecretAndNoStateAndIsSorted(): void
    {
        $yaml = self::export();

        $this->assertStringNotContainsString('fictitious-token-123', $yaml);
        $this->assertStringNotContainsString('fictitious-password', $yaml);
        $this->assertStringContainsString(SettingsFile::SECRET_PLACEHOLDER, $yaml);
        $this->assertStringNotContainsString('vendor_last_run', $yaml);
        $this->assertStringNotContainsString('park_kev_fetched_at', $yaml);
        $this->assertStringStartsWith("# Fictitious\n# header\n", $yaml);

        $settings = self::parsed($yaml)[SettingsFile::SECTION_SETTINGS];
        $keys = array_keys($settings);
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $keys);
        $this->assertSame(7, $settings['park_sla_days_kev']);
        $this->assertSame(0.5, $settings['park_ticket_epss']);
        $this->assertSame(['pci_dss', 'hds'], $settings['frameworks_disabled']);
        $this->assertSame(['context' => 120, 'scope' => 150], $settings['lead_days']);
        $this->assertSame('007', $settings['leading_zero']);
        $this->assertSame('2026-01-15', $settings['when']);
        $this->assertSame('', $settings['empty_secret_key']);
    }

    public function testChangesAreListedWithOldAndNewValue(): void
    {
        $document = self::parsed(self::export());
        $document['settings']['park_sla_days_kev'] = 10;
        $document['settings']['vendor_enabled'] = 0;
        $document['settings']['frameworks_disabled'] = ['hds'];
        $document['risk_matrix']['labels']['impact'] = ['low' => 'Minor'];

        $lines = self::byKey(self::compare($document));

        $this->assertCount(4, $lines);
        $this->assertSame(SettingsFile::STATUS_CHANGE, $lines['settings.park_sla_days_kev']['status']);
        $this->assertSame('7', $lines['settings.park_sla_days_kev']['old']);
        $this->assertSame('10', $lines['settings.park_sla_days_kev']['new']);
        $this->assertSame('10', SettingsFile::storeValue($lines['settings.park_sla_days_kev']['value']));
        $this->assertSame('0', SettingsFile::storeValue($lines['settings.vendor_enabled']['value']));
        $this->assertSame('["hds"]', SettingsFile::storeValue($lines['settings.frameworks_disabled']['value']));
        $this->assertSame(
            ['impact' => ['low' => 'Minor'], 'probability' => ['rare' => 'Almost never']],
            $lines['risk_matrix.labels']['value']
        );
    }

    public function testUnknownStateAndInvalidKeysAreRefused(): void
    {
        $document = self::parsed(self::export());
        $document['settings']['not_a_setting'] = 1;
        $document['settings']['url_rewriting'] = 1;
        $document['settings']['vendor_last_run'] = 'x';
        $document['settings']['park_sla_days_kev'] = 'soon';
        $document['settings']['vendor_enabled'] = 2;
        $document['settings']['frameworks_disabled'] = 'pci_dss';
        $document['settings']['trust_center_title'] = ['a' => 'b'];
        $document['settings']['vendor_url'] = SettingsFile::SECRET_PLACEHOLDER;
        $document['settings']['Bad Key'] = 1;
        $document['other_section'] = ['x' => 1];

        $lines = self::byKey(self::compare($document));

        $expected = [
            'settings.not_a_setting'       => SettingsFile::REASON_UNKNOWN,
            'settings.url_rewriting'       => SettingsFile::REASON_UNKNOWN,
            'settings.Bad Key'             => SettingsFile::REASON_UNKNOWN,
            'other_section'                => SettingsFile::REASON_UNKNOWN,
            'settings.vendor_last_run'     => SettingsFile::REASON_STATE,
            'settings.park_sla_days_kev'   => SettingsFile::REASON_INVALID,
            'settings.vendor_enabled'      => SettingsFile::REASON_INVALID,
            'settings.frameworks_disabled' => SettingsFile::REASON_INVALID,
            'settings.trust_center_title'  => SettingsFile::REASON_INVALID,
            'settings.vendor_url'          => SettingsFile::REASON_INVALID,
        ];
        $this->assertCount(count($expected), $lines);
        foreach ($expected as $key => $reason) {
            $this->assertSame(SettingsFile::STATUS_REFUSED, $lines[$key]['status'], $key);
            $this->assertSame($reason, $lines[$key]['reason'], $key);
            $this->assertNull($lines[$key]['value'], $key);
        }
    }

    public function testSecretsAreNeverImportedFromAFile(): void
    {
        $document = self::parsed(self::export());
        $document['settings']['vendor_api_token'] = 'another-fictitious-token';
        $document['settings']['other_password'] = '';

        $lines = self::byKey(self::compare($document));

        $this->assertSame(SettingsFile::REASON_SECRET, $lines['settings.vendor_api_token']['reason']);
        $this->assertSame(SettingsFile::REASON_SECRET, $lines['settings.other_password']['reason']);
        $this->assertStringNotContainsString('another-fictitious-token', (string) json_encode($lines));
    }

    public function testRiskMatrixSizeAndCellsAreChecked(): void
    {
        $document = self::parsed(self::export());
        $document['risk_matrix']['matrix']['rare']['low'] = 'huge';
        $line = self::byKey(self::compare($document))['risk_matrix.matrix'];
        $this->assertSame(SettingsFile::REASON_INVALID, $line['reason']);

        $document = self::parsed(self::export());
        $document['risk_matrix']['size'] = 5;
        $lines = self::byKey(self::compare($document));
        $this->assertSame(SettingsFile::REASON_SCALE_SIZE, $lines['risk_matrix.size']['reason']);
        $this->assertSame(SettingsFile::REASON_SCALE_SIZE, $lines['risk_matrix.matrix']['reason']);

        $document = self::parsed(self::export());
        $document['risk_matrix']['matrix']['rare']['low'] = 'critical';
        $line = self::byKey(self::compare($document))['risk_matrix.matrix'];
        $this->assertSame(SettingsFile::STATUS_CHANGE, $line['status']);
        $this->assertSame('critical', $line['value']['rare']['low']);
    }

    public function testMissingGroupIsRefused(): void
    {
        $document = self::parsed(self::export());
        $document['settings']['ciso_groups_id'] = 99;

        $lines = self::byKey(self::compare($document, static fn (string $type, int $id): bool => $id === 12));

        $this->assertSame(SettingsFile::REASON_MISSING_ITEM, $lines['settings.ciso_groups_id']['reason']);
    }

    public function testUnsafeOrForeignFilesAreRejected(): void
    {
        $head = "format: grcmanager-settings\nformat_version: 1\n";
        $cases = [
            SettingsFile::ERROR_EMPTY    => "  \n",
            SettingsFile::ERROR_SIZE     => str_repeat('#', SettingsFile::MAX_BYTES + 1),
            SettingsFile::ERROR_YAML     => $head . "settings: !php/object 'O:8:\"stdClass\":0:{}'\n",
            SettingsFile::ERROR_FORMAT   => "format: other\nformat_version: 1\n",
            SettingsFile::ERROR_TOO_DEEP => $head . 'deep: ' . str_repeat('[', 20) . str_repeat(']', 20) . "\n",
        ];
        foreach ($cases as $error => $yaml) {
            $this->assertSame($error, SettingsFile::parse($yaml)['error'], $error);
        }
        $constant = SettingsFile::parse($head . "settings:\n  x: !php/const PHP_VERSION\n");
        $this->assertNotSame('', $constant['error']);
        // Alias en cascade (« billion laughs ») : refusés sans tout développer en mémoire.
        $laughs = $head . "a0: &a0 [x, x, x, x, x, x, x, x, x, x]\n";
        for ($i = 1; $i < 12; $i++) {
            $laughs .= "a$i: &a$i [" . implode(', ', array_fill(0, 10, '*a' . ($i - 1))) . "]\n";
        }
        $this->assertContains(
            SettingsFile::parse($laughs)['error'],
            [SettingsFile::ERROR_YAML, SettingsFile::ERROR_TOO_DEEP]
        );
        // Un alias simple et une esperluette dans un texte restent du YAML valide.
        $this->assertSame('', SettingsFile::parse($head . "a: &x [1, 2]\nb: *x\n")['error']);
        $this->assertSame('', SettingsFile::parse($head . "settings:\n  title: 'Security & trust'\n")['error']);
    }
}
