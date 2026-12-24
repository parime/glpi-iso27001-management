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

namespace GlpiPlugin\Grcmanager\Tests\Services\DataBackup;

use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileReader;
use GlpiPlugin\Grcmanager\Services\DataBackup\BackupFileWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Issue #1800 : format du fichier d'export des données (JSON Lines compressé), écriture et relecture.
 */
final class BackupFileTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/grc-backup-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testWrittenFileIsReadBackWithTheSameValues(): void
    {
        $path = $this->dir . '/export.jsonl.gz';
        $binary = "\x00\xff\xfe binary";
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager', 'plugin_version' => '9.9.9']);
        $writer->beginTable('glpi_plugin_grcmanager_risks', 'replace', ['id', 'title', 'secret', 'blob']);
        $writer->row([1, 'Risque é', 'gAAAAencrypted==', $binary]);
        $writer->row([2, null, '', '']);
        $writer->beginTable('glpi_configs', 'replace', ['id', 'value']);
        $totals = $writer->finish();

        $this->assertSame(['tables' => 2, 'rows' => 2], $totals);
        $this->assertFileExists($path);
        $this->assertFileDoesNotExist($path . '.part');

        $reader = new BackupFileReader($path);
        $this->assertSame('9.9.9', $reader->header()['plugin_version']);
        $read = [];
        foreach ($reader->tables() as $section) {
            $read[$section['table']] = iterator_to_array($section['rows'], false);
        }
        $this->assertSame([
            ['id' => 1, 'title' => 'Risque é', 'secret' => 'gAAAAencrypted==', 'blob' => $binary],
            ['id' => 2, 'title' => null, 'secret' => '', 'blob' => ''],
        ], $read['glpi_plugin_grcmanager_risks']);
        $this->assertSame([], $read['glpi_configs']);
    }

    public function testTablesCanBeSkippedWithoutReadingTheirRows(): void
    {
        $path = $this->dir . '/export.jsonl.gz';
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager']);
        $writer->beginTable('a', 'replace', ['id']);
        $writer->row([1]);
        $writer->row([2]);
        $writer->beginTable('b', 'merge', ['id']);
        $writer->row([3]);
        $writer->finish();

        $names = [];
        foreach ((new BackupFileReader($path))->tables() as $section) {
            $names[] = $section['table'] . ':' . $section['mode'];
            if ($section['table'] === 'a') {
                $section['rows']->current();
            }
        }
        $this->assertSame(['a:replace', 'b:merge'], $names);
    }

    public function testTruncatedFileIsRefused(): void
    {
        $path = $this->dir . '/export.jsonl.gz';
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager']);
        $writer->beginTable('a', 'replace', ['id']);
        $writer->row([1]);
        $writer->finish();

        $lines = explode("\n", trim((string) gzdecode((string) file_get_contents($path))));
        array_pop($lines);
        file_put_contents($path, gzencode(implode("\n", $lines) . "\n"));

        $this->expectException(RuntimeException::class);
        foreach ((new BackupFileReader($path))->tables() as $section) {
            iterator_to_array($section['rows']);
        }
    }

    public function testRowCountMismatchIsRefused(): void
    {
        $path = $this->dir . '/export.jsonl.gz';
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager']);
        $writer->beginTable('a', 'replace', ['id']);
        $writer->row([1]);
        $writer->row([2]);
        $writer->finish();

        $content = (string) gzdecode((string) file_get_contents($path));
        file_put_contents($path, gzencode(str_replace("{\"r\":[2]}\n", '', $content)));

        $this->expectException(RuntimeException::class);
        foreach ((new BackupFileReader($path))->tables() as $section) {
            iterator_to_array($section['rows']);
        }
    }

    public function testOtherFileIsRefused(): void
    {
        $path = $this->dir . '/other.jsonl.gz';
        file_put_contents($path, gzencode("{\"format\":\"something-else\"}\n"));

        $this->expectException(RuntimeException::class);
        (new BackupFileReader($path))->header();
    }

    public function testAbortLeavesNoFile(): void
    {
        $path = $this->dir . '/export.jsonl.gz';
        $writer = new BackupFileWriter($path, ['plugin' => 'grcmanager']);
        $writer->beginTable('a', 'replace', ['id']);
        $writer->abort();

        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function testUnwritableFolderFails(): void
    {
        $this->expectException(RuntimeException::class);
        new BackupFileWriter($this->dir . '/missing/sub/export.jsonl.gz', ['plugin' => 'grcmanager']);
    }
}
