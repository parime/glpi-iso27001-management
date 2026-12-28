<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Regulatory;

use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryFeedRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1869 : lecture des flux publics. Structure reprise des flux réels (EUR-Lex, CNIL) lus le
 * 28/12/2026, contenu fictif.
 */
final class RegulatoryFeedRulesTest extends TestCase
{
    private static function rss(string $items): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Flux fictif</title>'
            . $items . '</channel></rss>';
    }

    private static function item(string $title, string $link, string $description = ''): string
    {
        return "<item><title>$title</title><description>$description</description><link>$link</link>"
            . '<pubDate>Mon, 28 Dec 2026 00:00:00 +0100</pubDate></item>';
    }

    public function testEverySourceIsAnHttpsOfficialAddressOnItsOwnHost(): void
    {
        foreach (Rules::SOURCES as $source) {
            self::assertSame('https', parse_url($source['url'], PHP_URL_SCHEME));
            self::assertContains(parse_url($source['url'], PHP_URL_HOST), $source['hosts']);
        }
        self::assertSame(['cnil'], Rules::sources(['cnil', 'https://exemple.test/flux']));
        self::assertSame([], Rules::sources(null));
    }

    public function testBroadSourcesAreFilteredByKeywords(): void
    {
        $base = 'https://eur-lex.europa.eu/./legal-content/AUTO/?uri=CELEX:';
        $xml = self::rss(
            self::item('CELEX:1: Implementing Regulation on cybersecurity risk management', $base . '1')
            . self::item('CELEX:2: Regulation on fishing quotas', $base . '2')
            . self::item('CELEX:1: Implementing Regulation on cybersecurity risk management', $base . '1')
        );
        $items = Rules::parse($xml, 'eurlex_oj_l', Rules::DEFAULT_KEYWORDS, $error);
        self::assertNull($error);
        self::assertCount(1, $items);
        self::assertSame('https://eur-lex.europa.eu/legal-content/AUTO/?uri=CELEX:1', $items[0]['link']);
        self::assertSame('2026-12-28', $items[0]['published']);
        self::assertSame(64, strlen($items[0]['hash']));
        self::assertCount(2, Rules::parse($xml, 'eurlex_oj_l', []));
    }

    public function testUntrustedContentIsReducedToPlainTextAndSafeLinks(): void
    {
        $xml = self::rss(
            self::item(
                'Guide &lt;script&gt;alert(1)&lt;/script&gt;',
                'https://www.cnil.fr/fr/guide',
                '&lt;p&gt;Texte&amp;amp;nbsp;fictif &amp;lt;img src=x onerror=alert(1)&amp;gt;&lt;/p&gt;'
            )
            . self::item('Script', 'javascript:alert(1)')
            . self::item('Autre site', 'https://exemple.test/fr/guide')
            . self::item('En clair', 'http://www.cnil.fr/fr/guide')
            . self::item('', 'https://www.cnil.fr/fr/sans-titre')
        );
        $items = Rules::parse($xml, 'cnil', Rules::DEFAULT_KEYWORDS, $error);
        self::assertNull($error);
        self::assertCount(1, $items);
        self::assertSame('Texte fictif', $items[0]['summary']);
        self::assertStringNotContainsString('<', $items[0]['title']);
    }

    public function testDangerousOrInvalidDocumentsAreRefused(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<rss><channel><item><title>&x;</title></item></channel></rss>';
        foreach ([$xxe, '', '<html><body>Bloque</body></html>', 'pas du xml', '<rss></rss>'] as $xml) {
            self::assertSame([], Rules::parse($xml, 'cnil', [], $error));
            self::assertSame(Rules::ERROR_FORMAT, $error);
        }
        self::assertSame([], Rules::parse(str_repeat('a', Rules::MAX_BYTES + 1), 'cnil', [], $error));
        self::assertSame(Rules::ERROR_SIZE, $error);
        self::assertSame([], Rules::parse(self::rss(''), 'inconnue', [], $error));
        self::assertSame(Rules::ERROR_FORMAT, $error);
        // Un flux valide mais vide n'est pas une erreur.
        self::assertSame([], Rules::parse(self::rss(''), 'cnil', [], $error));
        self::assertNull($error);
    }

    public function testTheNumberOfItemsIsLimited(): void
    {
        $items = '';
        for ($i = 0; $i < Rules::MAX_ITEMS + 10; $i++) {
            $items .= self::item('Actualite ' . $i, 'https://www.cnil.fr/fr/' . $i);
        }
        self::assertCount(Rules::MAX_ITEMS, Rules::parse(self::rss($items), 'cnil', []));
    }

    public function testKeywords(): void
    {
        self::assertSame(['Données', 'cloud'], Rules::keywords("Données\n ab \r\nDonnées\ncloud\n"));
        self::assertTrue(Rules::matches('Protection des DONNEES', ['données']));
        self::assertFalse(Rules::matches('Pêche', ['données']));
    }
}
