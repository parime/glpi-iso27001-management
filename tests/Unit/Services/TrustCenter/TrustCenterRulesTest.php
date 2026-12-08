<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\TrustCenter;

use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #874 : page de confiance (jeton, clé de téléchargement, élément montré ou ouvert, adresse
 * publique, durée des liens).
 */
final class TrustCenterRulesTest extends TestCase
{
    private const NOW = '2026-03-10 12:00:00';
    private const TODAY = '2026-03-10';

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function item(array $fields = []): array
    {
        return $fields + [
            'kind' => Rules::KIND_DOCUMENT, 'is_published' => 1, 'audience' => Rules::AUDIENCE_NDA,
            'entities_id' => 3, 'date_expiration' => null,
        ];
    }

    public function testTokenIsLongRandomAndOnlyItsHashIsKept(): void
    {
        $token = Rules::generateToken();
        $this->assertSame(64, strlen($token));
        $this->assertTrue(Rules::isWellFormed($token));
        $this->assertNotSame($token, Rules::generateToken());
        $this->assertSame(hash('sha256', $token), Rules::hashToken($token));
        $this->assertNotSame($token, Rules::hashToken($token));
    }

    public function testMalformedTokensAreRejectedBeforeAnyLookup(): void
    {
        $bads = ['', 'abc', str_repeat('g', 64), str_repeat('a', 63), str_repeat('a', 65), "a\n", null, 42, ['x']];
        foreach ($bads as $bad) {
            $this->assertFalse(Rules::isWellFormed($bad), var_export($bad, true));
        }
        $this->assertFalse(Rules::isWellFormed(str_repeat('a', 64) . "\n"), 'pas de fin de ligne acceptée');
    }

    public function testDownloadKeysAreRandomAndNotIdentifiers(): void
    {
        $key = Rules::generateKey();
        $this->assertTrue(Rules::isKey($key));
        $this->assertNotSame($key, Rules::generateKey());
        foreach (['1', '42', '', str_repeat('a', 31), str_repeat('z', 32), null] as $bad) {
            $this->assertFalse(Rules::isKey($bad), var_export($bad, true));
        }
    }

    public function testNothingIsPublicWithoutAnExplicitChoice(): void
    {
        $this->assertSame(Rules::AUDIENCE_NDA, Rules::normalizeAudience(null));
        $this->assertSame(Rules::AUDIENCE_NDA, Rules::normalizeAudience('everyone'));
        $this->assertSame(Rules::AUDIENCE_PUBLIC, Rules::normalizeAudience('public'));
        $this->assertNull(Rules::normalizeKind('user'));
        $this->assertSame(Rules::KIND_POLICY, Rules::normalizeKind('policy'));
    }

    public function testTokenStatus(): void
    {
        $token = ['is_revoked' => 0, 'date_expiration' => '2026-03-11 12:00:00'];
        $this->assertSame(Rules::STATUS_ACTIVE, Rules::tokenStatus($token, self::NOW));
        $expired = ['date_expiration' => self::NOW] + $token;
        $this->assertSame(Rules::STATUS_EXPIRED, Rules::tokenStatus($expired, self::NOW));
        $this->assertSame(Rules::STATUS_EXPIRED, Rules::tokenStatus(['date_expiration' => ''] + $token, self::NOW));
        $this->assertSame(Rules::STATUS_REVOKED, Rules::tokenStatus(['is_revoked' => 1] + $token, self::NOW));
    }

    public function testOnlyPublishedAndValidElementsAreShown(): void
    {
        $this->assertTrue(Rules::isShown(self::item(), true, self::TODAY));
        $this->assertFalse(Rules::isShown(self::item(['is_published' => 0]), true, self::TODAY), 'non publié');
        $this->assertFalse(Rules::isShown(self::item(), false, self::TODAY), 'source retirée');
        $this->assertFalse(Rules::isShown(self::item(['kind' => 'other']), true, self::TODAY), 'type inconnu');
        $certificate = self::item(['kind' => Rules::KIND_CERTIFICATE, 'date_expiration' => '2026-03-09']);
        $this->assertFalse(Rules::isShown($certificate, true, self::TODAY), 'certificat expiré');
        $this->assertTrue(Rules::isShown(['date_expiration' => self::TODAY] + $certificate, true, self::TODAY));
    }

    public function testReservedElementsOpenOnlyWithATokenOfTheirEntity(): void
    {
        $this->assertTrue(Rules::isOpen(self::item(['audience' => Rules::AUDIENCE_PUBLIC]), null));
        $this->assertFalse(Rules::isOpen(self::item(), null), 'réservé sans jeton');
        $this->assertTrue(Rules::isOpen(self::item(), [3, 4]));
        $this->assertFalse(Rules::isOpen(self::item(), [1, 2]), 'jeton d\'une autre entité');
        $this->assertFalse(Rules::isOpen(self::item(), []));
    }

    public function testPublicAddress(): void
    {
        $this->assertSame('', Rules::normalizePublicAddress(''));
        $this->assertSame('https://glpi.example.com', Rules::normalizePublicAddress(' https://glpi.example.com/ '));
        $plain = 'http://glpi.example.com/glpi';
        $this->assertSame($plain, Rules::normalizePublicAddress($plain));
        foreach (
            [
                'ftp://glpi.example.com', 'javascript:alert(1)', 'https://user:pass@glpi.example.com',
                'https://glpi.example.com/?x=1', 'https://glpi.example.com/#x', 'glpi.example.com',
                'https://glpi.example.com/"onmouseover', 'https://',
            ] as $bad
        ) {
            $this->assertNull(Rules::normalizePublicAddress($bad), $bad);
        }
    }

    public function testDaysAreBounded(): void
    {
        $this->assertSame(Rules::DEFAULT_DAYS, Rules::normalizeDays(null));
        $this->assertSame(10, Rules::normalizeDays('abc', 10));
        $this->assertSame(1, Rules::normalizeDays(0));
        $this->assertSame(Rules::MAX_DAYS, Rules::normalizeDays(5000));
        $this->assertSame(7, Rules::normalizeDays('7'));
    }

    public function testTextAndFileNamesAreCleaned(): void
    {
        $this->assertSame('alert(1) ok', Rules::cleanText('<script>alert(1)</script> ok', 100));
        $this->assertSame('abc', Rules::cleanText("abc\x00", 100));
        $this->assertSame('ab', Rules::cleanText('abcdef', 2));
        $this->assertSame('', Rules::cleanText(['x'], 10));
        $this->assertSame('passwd', Rules::downloadName('../../etc/passwd'));
        $this->assertSame('rapport_.pdf', Rules::downloadName('rapport".pdf'));
        $this->assertSame('document', Rules::downloadName(''));
    }
}
