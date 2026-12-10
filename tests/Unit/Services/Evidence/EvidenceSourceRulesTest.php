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

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1449 : règles des sources surveillées des preuves (types et tailles de fichiers, fichier le
 * plus récent, date proposée, bibliothèques SharePoint autorisées, requêtes Graph en lecture).
 */
final class EvidenceSourceRulesTest extends TestCase
{
    public function testOnlyDocumentTypesWithinTheSizeLimitAreKept(): void
    {
        $this->assertTrue(R::acceptedFile('backup-report.PDF', 1000, 2000));
        $this->assertTrue(R::acceptedFile('review.xlsx', 2000, 2000));
        $this->assertFalse(R::acceptedFile('review.xlsx', 2001, 2000), 'Trop gros.');
        $refused = ['run.php', 'run.sh', 'setup.exe', 'page.html', 'img.svg', 'archive.zip', 'macro.xlsm', 'noext'];
        foreach ($refused as $name) {
            $this->assertFalse(R::acceptedFile($name, 10, 2000), $name);
        }
        $this->assertFalse(R::acceptedFile('.hidden.pdf', 10, 2000));
        $this->assertFalse(R::acceptedFile('', 10, 2000));
    }

    public function testNewestFileAndProposedValidity(): void
    {
        $newest = R::newest([
            ['name' => 'a.pdf', 'size' => 1, 'date' => '2026-03-01 08:00:00'],
            ['name' => 'c.pdf', 'size' => 1, 'date' => '2026-03-05 08:00:00'],
            ['name' => 'b.pdf', 'size' => 1, 'date' => 'invalid'],
        ]);
        $this->assertSame('c.pdf', $newest['name'] ?? null);
        $this->assertNull(R::newest([]));
        $this->assertSame('2027-03-05', R::proposedValidUntil('2026-03-05 08:00:00', 365));
        $this->assertSame('2026-04-04', R::proposedValidUntil('2026-03-05', 30));
        $this->assertSame('2027-03-05', R::proposedValidUntil('2026-03-05', 0), 'Durée par défaut.');
        $this->assertNull(R::proposedValidUntil('bad', 30));
    }

    public function testRenewalIsProposedOnlyForANewerFileThatExtendsTheValidity(): void
    {
        $this->assertTrue(R::shouldPropose('2026-03-05 08:00:00', null, null, 365));
        $this->assertTrue(R::shouldPropose('2026-03-05 08:00:00', '2026-01-01 00:00:00', '2026-06-30', 365));
        $this->assertFalse(R::shouldPropose('2026-03-05 08:00:00', '2026-03-05 08:00:00', null, 365), 'Déjà vu.');
        $this->assertFalse(R::shouldPropose('2026-03-05 08:00:00', null, '2030-01-01', 365), 'Jamais raccourcie.');
    }

    public function testSharePointSiteAndLibraryAreValidated(): void
    {
        $this->assertSame(
            'https://contoso.sharepoint.com/sites/Quality',
            R::normalizeSiteUrl(' https://CONTOSO.sharepoint.com/sites/Quality/ ')
        );
        $this->assertSame('https://contoso.sharepoint.com', R::normalizeSiteUrl('https://contoso.sharepoint.com'));
        foreach (
            [
            'http://contoso.sharepoint.com/sites/Q',
            'https://evil.example.com/sites/Q',
            'https://contoso.sharepoint.com.evil.com/sites/Q',
            'https://user:pw@contoso.sharepoint.com/sites/Q',
            'https://contoso.sharepoint.com/sites/../admin',
            'https://contoso.sharepoint.com/sites/Q?x=1',
            'https://contoso.sharepoint.com:8443/sites/Q',
            ] as $url
        ) {
            $this->assertNull(R::normalizeSiteUrl($url), $url);
        }
        $this->assertSame('Documents partagés', R::normalizeLibrary(' Documents partagés '));
        $this->assertNull(R::normalizeLibrary('a/b'));
        $this->assertNull(R::normalizeLibrary(''));

        $this->assertSame('', R::normalizeLibraryFolder(''));
        $this->assertSame('Audits/2026', R::normalizeLibraryFolder('/Audits//2026/'));
        $this->assertNull(R::normalizeLibraryFolder('Audits/../RH'));
        $this->assertNull(R::normalizeLibraryFolder('a:b'));
    }

    public function testAllowedLibrariesAreParsedOnePerLine(): void
    {
        $libraries = R::parseLibraries(
            "https://contoso.sharepoint.com/sites/Quality | Documents\n"
            . "not a line\n"
            . "https://contoso.sharepoint.com/sites/quality|documents\n"
            . "https://contoso.sharepoint.com/sites/IT | Evidence\n",
            $invalid
        );
        $this->assertSame(1, $invalid);
        $this->assertCount(2, $libraries, 'Doublon ignoré (casse).');
        $this->assertSame('Documents', $libraries[0]['library']);
        $key = R::libraryKey('https://contoso.sharepoint.com/sites/Quality', 'Documents');
        $this->assertSame($key, $libraries[0]['key']);
        $this->assertStringContainsString(' | Evidence', R::formatLibraries($libraries));
    }

    public function testGraphRequestsAreReadOnlyPaths(): void
    {
        $this->assertSame(
            'sites/contoso.sharepoint.com:/sites/Quality?$select=id,webUrl',
            R::siteRequest('https://contoso.sharepoint.com/sites/Quality')
        );
        $root = R::siteRequest('https://contoso.sharepoint.com');
        $this->assertSame('sites/contoso.sharepoint.com?$select=id,webUrl', $root);
        $this->assertSame(
            'drives/b!abc_-1/root:/Audits/Rapport%202026:/children'
                . '?$select=id,name,size,lastModifiedDateTime,file,folder&$top=200',
            R::childrenRequest('b!abc_-1', 'Audits/Rapport 2026')
        );
        $this->assertStringStartsWith('drives/b!x/root/children?', (string) R::childrenRequest('b!x', ''));
        $this->assertNull(R::childrenRequest('b!x/../y', ''));
        $this->assertNull(R::childrenRequest('', ''));
        $this->assertSame('', R::fromIso(''));
        $local = R::fromIso('2026-03-04T23:30:00Z');
        $this->assertMatchesRegularExpression('/^2026-03-0[45] \d{2}:\d{2}:\d{2}$/', $local);
    }
}
