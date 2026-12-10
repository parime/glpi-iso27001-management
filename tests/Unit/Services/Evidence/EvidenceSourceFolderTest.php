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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Evidence;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceFolder as F;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1449 : dossier surveillé d'une preuve, toujours sous la base, sans remontée de chemin ni
 * lien symbolique qui en sorte ; seuls les fichiers ordinaires acceptés sont retenus.
 */
final class EvidenceSourceFolderTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'grc1449-' . bin2hex(random_bytes(4));
        mkdir($this->base . DIRECTORY_SEPARATOR . 'var', 0777, true);
        mkdir($this->base . DIRECTORY_SEPARATOR . 'outside', 0777, true);
        file_put_contents($this->base . DIRECTORY_SEPARATOR . 'outside' . DIRECTORY_SEPARATOR . 'secret.pdf', 'x');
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

    private function var(): string
    {
        return $this->base . DIRECTORY_SEPARATOR . 'var';
    }

    public function testPathsOutsideTheAllowedFolderAreRefused(): void
    {
        foreach (['../outside', 'a/../../outside', '/etc', 'C:/Windows', '..', 'a/./b', 'a b'] as $path) {
            $this->assertNull(F::normalize($path), $path);
            $this->assertNull(F::resolve($this->var(), $path), $path);
            $this->assertNull(F::ensure($this->var(), $path), $path);
        }
        $this->assertFalse(is_dir($this->base . DIRECTORY_SEPARATOR . 'a'));
    }

    public function testSymbolicLinkLeavingTheBaseIsRefused(): void
    {
        $link = $this->var() . DIRECTORY_SEPARATOR . 'escape';
        if (!@symlink($this->base . DIRECTORY_SEPARATOR . 'outside', $link)) {
            $this->markTestSkipped('Symbolic links are not available here.');
        }
        $this->assertNull(F::resolve($this->var(), 'escape'));
        $this->assertNull(F::ensure($this->var(), 'escape/sub'));
    }

    public function testScanKeepsOnlyAcceptedRegularFiles(): void
    {
        $dir = F::ensure($this->var(), 'evidence/backups');
        $this->assertNotNull($dir);
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'report-march.pdf', str_repeat('a', 10));
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'huge.pdf', str_repeat('a', 200));
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'script.php', '<?php echo 1;');
        file_put_contents($dir . DIRECTORY_SEPARATOR . '.hidden.pdf', 'x');
        mkdir($dir . DIRECTORY_SEPARATOR . 'sub.pdf');
        $secret = $this->base . DIRECTORY_SEPARATOR . 'outside' . DIRECTORY_SEPARATOR . 'secret.pdf';
        @symlink($secret, $dir . DIRECTORY_SEPARATOR . 'link.pdf');
        touch($dir . DIRECTORY_SEPARATOR . 'report-march.pdf', 1772611200);

        $scan = F::scan($dir, 100);
        $this->assertSame(['report-march.pdf'], array_column($scan['files'], 'name'));
        $this->assertSame(10, $scan['files'][0]['size']);
        $this->assertSame(date('Y-m-d H:i:s', 1772611200), $scan['files'][0]['date']);
        $this->assertSame(2, $scan['ignored'], 'Trop gros, script ; ni lien, ni dossier, ni fichier caché.');
        $this->assertSame(['files' => [], 'ignored' => 0], F::scan($this->base . DIRECTORY_SEPARATOR . 'missing', 100));
    }
}
