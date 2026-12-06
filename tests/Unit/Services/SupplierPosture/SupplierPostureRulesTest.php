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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\SupplierPosture;

use GlpiPlugin\Grcmanager\Services\SupplierPosture\SupplierPostureRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #875 : règles pures de la posture externe passive des fournisseurs (réponses DNS, TLS et
 * RDAP fictives, domaines réservés à la documentation). Assertions sur des codes, jamais sur des textes.
 */
final class SupplierPostureRulesTest extends TestCase
{
    private const TODAY = '2026-06-01';

    /**
     * @param array<string, mixed> $tls
     * @param array<string, mixed> $rdap
     * @param list<string> $txt
     * @param list<string> $dmarc
     * @param list<string> $caa
     * @return array<string, mixed>
     */
    private static function posture(
        array $tls = [],
        array $rdap = [],
        array $txt = ['v=spf1 include:_spf.example.net -all'],
        array $dmarc = ['v=DMARC1; p=reject; rua=mailto:dmarc@example.com'],
        array $caa = ['issue ca.example.net']
    ): array {
        return Rules::analyse(
            ['resolved' => true, 'mx' => ['mx1.example.com'], 'txt' => $txt, 'dmarc' => $dmarc, 'caa' => $caa],
            $tls + [
                'status' => 'ok', 'host' => 'example.com', 'trusted' => true, 'issuer' => 'Example CA',
                'expires' => '2027-01-01', 'protocol' => 'TLSv1.3',
            ],
            $rdap + ['status' => 'ok', 'expires' => '2027-03-01']
        );
    }

    /**
     * @param array<string, mixed>|null $result
     * @return list<string>
     */
    private static function codes(?array $result): array
    {
        return array_column(Rules::findings($result, self::TODAY), 'code');
    }

    public function testCleanDomainHasNoGap(): void
    {
        $result = self::posture();
        $this->assertSame([], self::codes($result));
        $this->assertSame('success', Rules::worst(Rules::findings($result, self::TODAY)));
        $this->assertSame('-all', $result['spf']['all']);
        $this->assertSame('reject', $result['dmarc']['policy']);
    }

    public function testNeverCheckedOrUnresolved(): void
    {
        $this->assertSame([], self::codes(null));
        $unresolved = Rules::analyse(
            ['resolved' => false, 'mx' => [], 'txt' => [], 'dmarc' => [], 'caa' => []],
            [],
            []
        );
        $this->assertSame(['unresolved'], self::codes($unresolved));
        $this->assertSame('danger', Rules::worst(Rules::findings($unresolved, self::TODAY)));
    }

    public function testMailGaps(): void
    {
        $this->assertSame(['spf_missing', 'dmarc_missing'], self::codes(self::posture([], [], [], [])));
        $this->assertSame(
            ['spf_pass_all', 'dmarc_none'],
            self::codes(self::posture([], [], ['v=spf1 +all'], ['v=DMARC1; p=none']))
        );
        $this->assertSame(['spf_softfail'], self::codes(self::posture([], [], ['v=spf1 mx ~all'])));
        $this->assertSame(
            ['spf_neutral', 'dmarc_invalid'],
            self::codes(self::posture([], [], ['v=spf1 mx'], ['v=DMARC1; p=bad']))
        );
    }

    public function testTlsGaps(): void
    {
        $this->assertSame(['tls_untrusted'], self::codes(self::posture(['trusted' => false])));
        $this->assertSame(['tls_expired'], self::codes(self::posture(['expires' => '2026-05-01'])));
        $this->assertSame(['tls_expiring'], self::codes(self::posture(['expires' => '2026-06-20'])));
        $this->assertSame(['tls_old_protocol'], self::codes(self::posture(['protocol' => 'TLSv1.1'])));
        $this->assertSame(['tls_unreachable'], self::codes(self::posture(['status' => 'unreachable'])));
        $this->assertSame(['tls_internal'], self::codes(self::posture(['status' => 'internal'])));
        $this->assertSame([], self::codes(self::posture(['status' => 'unavailable'])));
    }

    public function testDomainExpiryAndCaa(): void
    {
        $this->assertSame(['domain_expired'], self::codes(self::posture([], ['expires' => '2026-01-01'])));
        $this->assertSame(['domain_expiring'], self::codes(self::posture([], ['expires' => '2026-06-15'])));
        $this->assertSame(
            ['domain_expiry_unknown'],
            self::codes(self::posture([], ['status' => 'unavailable', 'expires' => null]))
        );
        $this->assertSame(['caa_missing'], self::codes(self::posture([], [], caa: [])));
        $danger = Rules::findings(self::posture(['trusted' => false], ['expires' => '2026-06-15']), self::TODAY);
        $this->assertSame('danger', Rules::worst($danger));
    }

    public function testDomainFrom(): void
    {
        $this->assertSame('example.com', Rules::domainFrom('https://www.Example.com/contact?x=1'));
        $this->assertSame('example.com', Rules::domainFrom('sales@example.com'));
        $this->assertSame('example.org', Rules::domainFrom(' example.org. '));
        $this->assertSame('shop.example.net', Rules::domainFrom('shop.example.net:8443/path'));
        foreach (['', '192.0.2.1', 'localhost', 'not a domain'] as $value) {
            $this->assertNull(Rules::domainFrom($value), $value);
        }
    }

    public function testRdapBootstrapAndExpiration(): void
    {
        // Forme de l'annuaire de l'IANA (RFC 9224, section 4), adresses fictives.
        $bootstrap = [
            'version'  => '1.0',
            'services' => [
                [['com', 'net'], ['https://rdap.registry.example/com/v1/']],
                [['org'], ['http://rdap.plain.example/', 'https://rdap.org.example']],
                [['example'], ['https://rdap.example.test/']],
            ],
        ];
        $this->assertSame('https://rdap.registry.example/com/v1/', Rules::rdapBaseUrl($bootstrap, 'example.com'));
        $this->assertSame('https://rdap.org.example/', Rules::rdapBaseUrl($bootstrap, 'shop.example.org'));
        $this->assertNull(Rules::rdapBaseUrl($bootstrap, 'example.fr'));
        $this->assertNull(Rules::rdapBaseUrl($bootstrap, 'com'));
        $this->assertNull(Rules::rdapBaseUrl([], 'example.com'));

        // Événements d'une réponse « domain » (RFC 9083, section 4.5).
        $response = ['objectClassName' => 'domain', 'ldhName' => 'EXAMPLE.COM', 'events' => [
            ['eventAction' => 'registration', 'eventDate' => '1995-08-14T04:00:00Z'],
            ['eventAction' => 'expiration', 'eventDate' => '2027-08-13T04:00:00Z'],
        ]];
        $this->assertSame('2027-08-13', Rules::rdapExpiration($response));
        $this->assertNull(Rules::rdapExpiration(['events' => [['eventAction' => 'last changed']]]));
        $this->assertNull(Rules::rdapExpiration([]));
    }

    public function testIssuer(): void
    {
        $this->assertSame('Example Trust', Rules::issuer(['issuer' => ['O' => 'Example Trust', 'CN' => 'R1']]));
        $this->assertSame('R1', Rules::issuer(['issuer' => ['CN' => 'R1']]));
        $this->assertSame('', Rules::issuer([]));
    }

    public function testStoredResultIsBounded(): void
    {
        $result = self::posture(['issuer' => str_repeat('x', 400), 'expires' => 'not a date']);
        $this->assertSame(255, mb_strlen($result['tls']['issuer']));
        $this->assertNull($result['tls']['expires']);
        $this->assertSame(['spf', 'dmarc', 'caa', 'tls', 'rdap'], array_values(array_intersect(
            ['spf', 'dmarc', 'caa', 'tls', 'rdap'],
            array_keys($result)
        )));
    }
}
