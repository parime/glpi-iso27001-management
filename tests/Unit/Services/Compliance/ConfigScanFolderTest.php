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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Compliance;

use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder as F;
use PHPUnit\Framework\TestCase;

/**
 * Issue #933 : dossier surveillé, toujours sous la base (GLPI_VAR_DIR), sans remontée de chemin.
 */
final class ConfigScanFolderTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grc933-' . bin2hex(random_bytes(4));
        mkdir($this->base . DIRECTORY_SEPARATOR . 'var', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->base);
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->remove($path . DIRECTORY_SEPARATOR . $name);
            }
        }
        @rmdir($path);
    }

    public function testNormalizeRefusesEscapes(): void
    {
        $this->assertSame('', F::normalize('  '));
        $this->assertSame('_plugins/grcmanager/configscan', F::normalize('_plugins\\grcmanager//configscan/'));
        $refused = ['../etc', 'a/../../b', '/etc', 'C:/Windows', 'a/./b', '.hidden', 'a b', 'a/~', "a\0b"];
        foreach ([...$refused, str_repeat('a/', 7) . 'b'] as $bad) {
            $this->assertNull(F::normalize($bad), $bad);
        }
    }

    public function testEnsureCreatesTheFolderUnderTheBaseOnly(): void
    {
        $var = $this->base . DIRECTORY_SEPARATOR . 'var';
        $dir = F::ensure($var, 'scans/lynis');

        $this->assertNotNull($dir);
        $this->assertDirectoryExists($dir . DIRECTORY_SEPARATOR . F::IMPORTED);
        $this->assertDirectoryExists($dir . DIRECTORY_SEPARATOR . F::REJECTED);
        $this->assertSame($dir, F::resolve($var, 'scans/lynis'));
        $this->assertNull(F::resolve($var, 'missing'));
        $this->assertNull(F::ensure($var, '../outside'));
        $this->assertDirectoryDoesNotExist($this->base . DIRECTORY_SEPARATOR . 'outside');
    }

    public function testSymbolicLinkOutsideTheBaseIsRefused(): void
    {
        $var = $this->base . DIRECTORY_SEPARATOR . 'var';
        $outside = $this->base . DIRECTORY_SEPARATOR . 'outside';
        mkdir($outside);
        if (!@symlink($outside, $var . DIRECTORY_SEPARATOR . 'link')) {
            $this->markTestSkipped('Symbolic links are not available here.');
        }

        $this->assertNull(F::resolve($var, 'link'));
        $this->assertNull(F::ensure($var, 'link'));
    }

    public function testPendingListsRegularFilesOnly(): void
    {
        $dir = (string) F::ensure($this->base . DIRECTORY_SEPARATOR . 'var', 'scans');
        file_put_contents($dir . '/b-lynis-report.dat', 'x');
        touch($dir . '/b-lynis-report.dat', 2000000000);
        file_put_contents($dir . '/a-results.xml', 'x');
        touch($dir . '/a-results.xml', 1900000000);
        file_put_contents($dir . '/notes.txt', 'x');
        file_put_contents($dir . '/.hidden.xml', 'x');
        mkdir($dir . '/folder.xml');
        @symlink($dir . '/a-results.xml', $dir . '/link.xml');

        $this->assertSame(['a-results.xml', 'b-lynis-report.dat'], F::pending($dir));
        $this->assertSame(['a-results.xml'], F::pending($dir, 1));
    }

    public function testArchiveNameIsRebuilt(): void
    {
        $this->assertSame('20260110080000-lynis-report.dat', F::archiveName('lynis-report.dat', '2026-01-10 08:00:00'));
        $this->assertSame('20260110080000-a-b-c.xml', F::archiveName('a b;c.XML', '2026-01-10 08:00:00'));
        $this->assertSame('20260110080000-scan', F::archiveName('...', '2026-01-10 08:00:00'));
    }

    /** Issue #1452 : le dossier des sauvegardes donne ses propres extensions. */
    public function testPendingAcceptsTheGivenExtensionsOnly(): void
    {
        $dir = (string) F::ensure($this->base . DIRECTORY_SEPARATOR . 'var', 'backups');
        file_put_contents($dir . '/b-export.CSV', 'x');
        touch($dir . '/b-export.CSV', 2000000000);
        file_put_contents($dir . '/a-export.txt', 'x');
        touch($dir . '/a-export.txt', 1900000000);
        file_put_contents($dir . '/results.xml', 'x');
        file_put_contents($dir . '/lynis-report.dat', 'x');
        file_put_contents($dir . '/export.csv.php', 'x');

        $this->assertSame(['a-export.txt', 'b-export.CSV'], F::pending($dir, F::MAX_FILES, ['csv', 'txt']));
        $this->assertSame(['lynis-report.dat', 'results.xml'], F::pending($dir));
    }

    public function testArchiveNameKeepsOnlyTheGivenExtensions(): void
    {
        $this->assertSame(
            '20260110080000-veeam-export.csv',
            F::archiveName('veeam export.CSV', '2026-01-10 08:00:00', ['csv', 'txt'])
        );
        $this->assertSame('20260110080000-results', F::archiveName('results.xml', '2026-01-10 08:00:00', ['csv']));
        $this->assertSame('20260110080000-export', F::archiveName('export.csv', '2026-01-10 08:00:00'));
    }
}
