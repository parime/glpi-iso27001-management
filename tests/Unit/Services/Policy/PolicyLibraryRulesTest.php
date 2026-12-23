<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1783 : règles de la bibliothèque « Mes politiques ».
 */
final class PolicyLibraryRulesTest extends TestCase
{
    public function testAnEmptyCodeBecomesNull(): void
    {
        self::assertNull(PolicyLibraryRules::sanitizeCode(''));
        self::assertNull(PolicyLibraryRules::sanitizeCode('   '));
        self::assertNull(PolicyLibraryRules::sanitizeCode(null));
        self::assertNull(PolicyLibraryRules::sanitizeCode(['POL-SI-001']));
        self::assertSame('POL-SI-001', PolicyLibraryRules::sanitizeCode('  POL-SI-001 '));
    }

    public function testValidCodes(): void
    {
        self::assertTrue(PolicyLibraryRules::isValidCode(null));
        self::assertTrue(PolicyLibraryRules::isValidCode('POL-SI-001'));
        self::assertTrue(PolicyLibraryRules::isValidCode('RH_2.1/b'));
        self::assertTrue(PolicyLibraryRules::isValidCode(str_repeat('A', PolicyLibraryRules::CODE_MAX_LENGTH)));
    }

    public function testInvalidCodes(): void
    {
        self::assertFalse(PolicyLibraryRules::isValidCode('-POL'));
        self::assertFalse(PolicyLibraryRules::isValidCode('POL SI'));
        self::assertFalse(PolicyLibraryRules::isValidCode('<svg/onload=alert(1)>'));
        self::assertFalse(PolicyLibraryRules::isValidCode("POL'1"));
        self::assertFalse(PolicyLibraryRules::isValidCode(str_repeat('A', PolicyLibraryRules::CODE_MAX_LENGTH + 1)));
    }

    public function testOnlyAnApprovedVersionInForceIsInTheLibrary(): void
    {
        self::assertTrue(PolicyLibraryRules::hasApprovedVersion('approved', null));
        self::assertTrue(PolicyLibraryRules::hasApprovedVersion('approved', 'Texte'));
        // Nouvelle version en préparation : la version approuvée reste en vigueur.
        self::assertTrue(PolicyLibraryRules::hasApprovedVersion('draft', 'Texte'));
        // Premier brouillon, jamais approuvé.
        self::assertFalse(PolicyLibraryRules::hasApprovedVersion('draft', null));
        // Retirée.
        self::assertFalse(PolicyLibraryRules::hasApprovedVersion('archived', 'Texte'));
        self::assertFalse(PolicyLibraryRules::hasApprovedVersion('archived', null));
        self::assertTrue(PolicyLibraryRules::isWithdrawn('archived'));
        self::assertFalse(PolicyLibraryRules::isWithdrawn('draft'));
    }

    public function testDisplayedVersion(): void
    {
        self::assertSame('2.0', PolicyLibraryRules::displayedVersion('approved', '2.0', '1.0'));
        self::assertSame('1.0', PolicyLibraryRules::displayedVersion('draft', '2.0', '1.0'));
        self::assertSame('1.0', PolicyLibraryRules::displayedVersion('approved', '', '1.0'));
    }

    public function testAcknowledgementState(): void
    {
        self::assertSame(
            PolicyLibraryRules::STATE_CONFIRMED,
            PolicyLibraryRules::acknowledgementState('2026-12-01 10:00:00', 'open')
        );
        self::assertSame(
            PolicyLibraryRules::STATE_CONFIRMED,
            PolicyLibraryRules::acknowledgementState('2026-12-01 10:00:00', 'closed')
        );
        self::assertSame(PolicyLibraryRules::STATE_TO_CONFIRM, PolicyLibraryRules::acknowledgementState(null, 'open'));
        self::assertSame(
            PolicyLibraryRules::STATE_NOT_CONFIRMED,
            PolicyLibraryRules::acknowledgementState(null, 'closed')
        );
    }

    public function testSearchByCodeAndByNameIgnoresCase(): void
    {
        $row = ['code' => 'POL-SI-001', 'title' => 'Politique de chiffrement'];
        self::assertTrue(PolicyLibraryRules::matches($row, ''));
        self::assertTrue(PolicyLibraryRules::matches($row, 'pol-si'));
        self::assertTrue(PolicyLibraryRules::matches($row, 'CHIFFREMENT'));
        self::assertFalse(PolicyLibraryRules::matches($row, 'fournisseurs'));
        self::assertTrue(PolicyLibraryRules::matches(['code' => '', 'title' => 'Télétravail'], 'télé'));
        self::assertFalse(PolicyLibraryRules::matches(['code' => null, 'title' => 'Télétravail'], 'POL'));
    }

    public function testQueryIsTrimmedAndBounded(): void
    {
        self::assertSame('POL', PolicyLibraryRules::sanitizeQuery('  POL  '));
        self::assertSame('', PolicyLibraryRules::sanitizeQuery(['POL']));
        self::assertSame(
            PolicyLibraryRules::QUERY_MAX_LENGTH,
            mb_strlen(PolicyLibraryRules::sanitizeQuery(str_repeat('a', 500)))
        );
    }
}
