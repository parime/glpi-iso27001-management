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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderAccess;
use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderException;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use GlpiPlugin\Grcmanager\Services\Scanner\XmlReport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2017 : dossier surveillé des rapports de tests d'intrusion (racines, liens, copie en cours, rangement)
 * et fichiers piégés ou incomplets.
 */
final class ScanFolderAccessTest extends TestCase
{
    private string $base = '';

    protected function setUp(): void
    {
        $this->base = (string) realpath(sys_get_temp_dir()) . '/grc2017-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/scans/web', 0770, true);
        mkdir($this->base . '/glpi/files', 0770, true);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->base);
    }

    /**
     * @param list<string>|null $roots
     */
    private function access(?array $roots = null): ScanFolderAccess
    {
        return new ScanFolderAccess($roots ?? [$this->base . '/scans'], [$this->base . '/glpi', '', '/absent-2017']);
    }

    private function reason(string $folder, ?array $roots = null): string
    {
        try {
            $this->access($roots)->resolve($folder);

            return '';
        } catch (ScanFolderException $e) {
            return $e->reason;
        }
    }

    private function put(string $name, string $content, int $age = 600): string
    {
        $path = $this->base . '/scans/' . $name;
        file_put_contents($path, $content);
        touch($path, time() - $age);

        return $path;
    }

    /** Heure de lecture assez tardive pour que la date de création du fichier de test ne compte plus. */
    private static function later(): int
    {
        return time() + 3600;
    }

    public function testOnlyFoldersUnderAnAllowedRoot(): void
    {
        $this->assertSame('', $this->reason($this->base . '/scans'));
        $this->assertSame('', $this->reason($this->base . '/scans/web/'));
        $this->assertSame(ScanFolderException::MISSING, $this->reason($this->base . '/scans/none'));
        foreach (
            [
                $this->base, $this->base . '/scans-other', $this->base . '/scans/../glpi', $this->base . '/scans/./web',
                'scans', '', '/', 'phar://' . $this->base . '/scans', $this->base . "/scans/\0web", '/etc',
            ] as $folder
        ) {
            $this->assertSame(ScanFolderException::DENIED, $this->reason($folder), $folder);
        }
        $this->assertSame(ScanFolderException::DENIED, $this->reason($this->base . '/scans', []), 'Aucune racine.');
    }

    public function testRootsInsideOrAboveGlpiAreNeverUsable(): void
    {
        $bad = [
            '/', $this->base, $this->base . '/glpi', $this->base . '/glpi/files', 'relative', $this->base . '/none',
        ];
        $this->assertSame([], $this->access($bad)->roots());
        $this->assertSame(ScanFolderException::DENIED, $this->reason($this->base . '/glpi/files', $bad));
        $good = $this->base . '/scans';
        $this->assertSame([$good], $this->access([$good . '/', $good])->roots());
    }

    public function testSymbolicLinksAreRefused(): void
    {
        if (!@symlink($this->base . '/glpi/files', $this->base . '/scans/link')) {
            $this->markTestSkipped('Liens symboliques non disponibles.');
        }
        symlink($this->base . '/scans/web', $this->base . '/scans/inner');
        $this->assertSame(ScanFolderException::LINK, $this->reason($this->base . '/scans/link'));
        $this->assertSame(ScanFolderException::LINK, $this->reason($this->base . '/scans/inner'));

        file_put_contents($this->base . '/glpi/secret.xml', '<a/>');
        symlink($this->base . '/glpi/secret.xml', $this->base . '/scans/report.xml');
        $listing = $this->access()->listing($this->base . '/scans', self::later());
        $this->assertSame([], $listing['files']);
        $this->assertGreaterThanOrEqual(1, $listing['ignored']);
        $this->assertFalse(
            $this->access()->copy($this->base . '/scans', 'report.xml', '4-0-0', $this->base . '/glpi/copy')
        );

        // Rangement remplacé par un lien : le fichier reste en place.
        symlink($this->base . '/glpi/files', $this->base . '/scans/imported');
        $path = $this->put('ok.xml', '<a/>');
        $file = $this->access()->listing($this->base . '/scans', self::later())['files'][0];
        $this->assertFalse($this->access()->move(
            $this->base . '/scans',
            'ok.xml',
            $file['version'],
            ScanFolderAccess::IMPORTED,
            '2026-01-02'
        ));
        $this->assertFileExists($path);
    }

    public function testListingWaitsForCopiesAndIgnoresTheRest(): void
    {
        $this->put('b.xml', '<b/>', 300);
        $this->put('a.JSON', '{}', 900);
        $this->put('notes.txt', 'x');
        $this->put('.hidden.xml', '<h/>');
        $folder = $this->base . '/scans';
        $now = $this->access()->listing($folder);
        $this->assertSame([0, 2, 2], [count($now['files']), $now['waiting'], $now['ignored']], 'Copie récente.');

        $later = $this->access()->listing($folder, self::later());
        $this->assertSame(['a.JSON', 'b.xml'], array_column($later['files'], 'name'), 'Du plus ancien au plus récent.');
        $this->assertSame(0, $later['waiting']);
    }

    public function testCopyRefusesAChangedFile(): void
    {
        $folder = $this->base . '/scans';
        $path = $this->put('a.xml', '<a/>');
        $file = $this->access()->listing($folder, self::later())['files'][0];
        $this->assertTrue($this->access()->copy($folder, 'a.xml', $file['version'], $this->base . '/glpi/one'));
        $this->assertSame('<a/>', file_get_contents($this->base . '/glpi/one'));

        file_put_contents($path, '<a><b/></a>');
        clearstatcache();
        $this->assertFalse($this->access()->copy($folder, 'a.xml', $file['version'], $this->base . '/glpi/two'));
        $this->assertFalse($this->access()->copy($folder, '../glpi/one', $file['version'], $this->base . '/glpi/x'));
        $this->assertFalse($this->access()->copy($folder, 'gone.xml', $file['version'], $this->base . '/glpi/y'));
        $this->assertFalse($this->access()->move($folder, 'a.xml', $file['version'], 'imported', '2026-01-02'));

        $this->expectException(ScanFolderException::class);
        $this->access()->copy($folder, 'a.xml', $file['version'], $this->base . '/glpi/one');
    }

    public function testMoveNeverOverwrites(): void
    {
        $folder = $this->base . '/scans';
        foreach (['first', 'second'] as $content) {
            $this->put('my scan é.xml', $content);
            $file = $this->access()->listing($folder, self::later())['files'][0];
            $this->assertTrue($this->access()->move(
                $folder,
                $file['name'],
                $file['version'],
                ScanFolderAccess::REJECTED,
                '2026-01-02 03:04:05'
            ));
        }
        $this->assertSame('first', file_get_contents($folder . '/rejected/20260102030405-my-scan.xml'));
        $this->assertSame('second', file_get_contents($folder . '/rejected/20260102030405-my-scan-1.xml'));
        $this->assertSame([], $this->access()->listing($folder, self::later())['files']);
        $this->assertFalse($this->access([])->move($folder, 'x.xml', '', 'imported', ''));
    }

    public function testIncompleteFiles(): void
    {
        $xml = $this->put('a.xml', '<?xml version="1.0"?><nmaprun><host/></nmaprun>');
        $this->assertFalse(ScanFolderAccess::isIncomplete($xml, 'XML'));
        file_put_contents($xml, '<?xml version="1.0"?><nmaprun><host/>');
        $this->assertTrue(ScanFolderAccess::isIncomplete($xml, 'xml'));
        $this->assertTrue(XmlReport::isBroken($this->base . '/scans/none.xml'));

        $json = $this->put('a.jsonl', '');
        foreach (
            [
                "{\"a\":1}\n{\"b\":2}\n"      => false,
                "{\"a\":1}\n{\"b\":"          => true,
                "{\"a\":"                    => true,
                "{\n \"a\": {\n }\n}\n"     => false,
                "[\n{\"a\":1},\n{\"b\":2}]" => false,
                ''                           => false,
            ] as $content => $incomplete
        ) {
            file_put_contents($json, $content);
            clearstatcache();
            $this->assertSame($incomplete, ScanFolderAccess::isIncomplete($json, 'jsonl'), $content);
        }
    }

    public function testHiddenDoctypeIsRefused(): void
    {
        $bomb = '<!DOCTYPE nmaprun [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;"><!ENTITY x SYSTEM "file:///etc/'
            . 'passwd">]><nmaprun><host><status state="up"/><address addr="192.0.2.1"/><hostnames>'
            . '<hostname name="&b;&x;"/></hostnames></host></nmaprun>';
        // DTD repoussée après le début contrôlé, derrière un commentaire qui imite un rapport.
        $path = $this->put('bomb.xml', '<?xml version="1.0"?><!-- <nmaprun ' . str_repeat('x', R::HEAD_BYTES)
            . ' -->' . $bomb);
        $this->assertSame(R::ERROR_INVALID, R::parseFile($path)['error']);
        file_put_contents($path, '<?xml version="1.0"?>' . $bomb);
        $this->assertSame(R::ERROR_DOCTYPE, R::parseFile($path)['error']);

        $this->assertTrue(R::hiddenProlog('<?xml version="1.0" encoding="UTF-7"?><!-- <nmaprun --> +ADw-!DOCTYPE'));
        $this->assertTrue(R::hiddenProlog('<?xml never closed'));
        $prolog = "\xEF\xBB\xBF <?xml version=\"1.0\"?><!DOCTYPE nmaprun>\n<!-- c --><nmaprun>";
        $this->assertFalse(R::hiddenProlog($prolog));
        $this->assertFalse(R::hiddenProlog('<!DOCTYPE issues [<!ELEMENT issues (issue*)>]><issues>'));
        $this->assertFalse(R::hiddenProlog('{"site": []}'));
    }
}
