<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\AcknowledgementRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1783 (lot 1) : code court, recherche par code et par nom, suggestions et état de l'accusé
 * de « Mes politiques ». Données fictives ; aucun libellé traduit n'est comparé.
 */
final class PolicyLibraryRulesTest extends TestCase
{
    /**
     * @return list<array{code: string, title: string}>
     */
    private static function entries(): array
    {
        return [
            ['code' => 'POL-SI-002', 'title' => 'Politique de chiffrement'],
            ['code' => '', 'title' => 'Charte des postes de travail'],
            ['code' => 'POL-SI-001', 'title' => 'Politique de sécurité générale'],
            ['code' => 'POL-RH-001', 'title' => 'Télétravail'],
        ];
    }

    public function testCodeIsShortAndSimple(): void
    {
        $this->assertTrue(PolicyLibraryRules::isValidCode(''));
        $this->assertTrue(PolicyLibraryRules::isValidCode('POL-SI-001'));
        $this->assertTrue(PolicyLibraryRules::isValidCode('PSSI_2.1/A'));
        $this->assertFalse(PolicyLibraryRules::isValidCode('POL SI 001'));
        $this->assertFalse(PolicyLibraryRules::isValidCode('-POL'));
        $this->assertFalse(PolicyLibraryRules::isValidCode('<b>POL</b>'));
        $this->assertFalse(PolicyLibraryRules::isValidCode(str_repeat('A', PolicyLibraryRules::CODE_MAX_LENGTH + 1)));
        $this->assertTrue(PolicyLibraryRules::isValidCode(str_repeat('A', PolicyLibraryRules::CODE_MAX_LENGTH)));
        $this->assertSame('POL-SI-001', PolicyLibraryRules::normalizeCode('  POL-SI-001 '));
        $this->assertSame('', PolicyLibraryRules::normalizeCode(['POL']));
    }

    public function testEmptySearchKeepsEverything(): void
    {
        $this->assertSame(self::entries(), PolicyLibraryRules::search(self::entries(), '   '));
    }

    public function testSearchByCodeIgnoresCase(): void
    {
        $found = PolicyLibraryRules::search(self::entries(), 'pol-si-001');
        $this->assertSame(['POL-SI-001'], array_column($found, 'code'));
    }

    public function testSearchByNameIgnoresAccentsAndNeedsEveryWord(): void
    {
        $this->assertSame(
            ['Politique de sécurité générale'],
            array_column(PolicyLibraryRules::search(self::entries(), 'securite  generale'), 'title')
        );
        $this->assertSame(
            ['Télétravail'],
            array_column(PolicyLibraryRules::search(self::entries(), 'TELETRAVAIL'), 'title')
        );
        $this->assertSame([], PolicyLibraryRules::search(self::entries(), 'chiffrement fournisseurs'));
        // Un mot du code et un mot du nom.
        $this->assertSame(
            ['POL-SI-002'],
            array_column(PolicyLibraryRules::search(self::entries(), 'SI chiffrement'), 'code')
        );
    }

    public function testQueryIsBounded(): void
    {
        $query = PolicyLibraryRules::normalizeQuery(str_repeat('a', 500));
        $this->assertSame(PolicyLibraryRules::QUERY_MAX_LENGTH, mb_strlen($query));
        $this->assertSame('', PolicyLibraryRules::normalizeQuery(['x']));
        $this->assertSame('a b', PolicyLibraryRules::normalizeQuery("  a \t\n b "));
    }

    public function testSuggestionsComeOnlyFromTheGivenEntries(): void
    {
        $suggestions = PolicyLibraryRules::suggestions(self::entries());
        $this->assertContains('POL-SI-001', $suggestions);
        $this->assertContains('Télétravail', $suggestions);
        $this->assertNotContains('', $suggestions);
        $this->assertCount(7, $suggestions);
        // Liste vide : aucune suggestion (rien d'une politique non destinée à la personne).
        $this->assertSame([], PolicyLibraryRules::suggestions([]));
    }

    public function testSortPutsCodesFirst(): void
    {
        $sorted = PolicyLibraryRules::sort(self::entries());
        $this->assertSame(['POL-RH-001', 'POL-SI-001', 'POL-SI-002', ''], array_column($sorted, 'code'));
    }

    public function testAcknowledgementState(): void
    {
        $this->assertSame(
            PolicyLibraryRules::ACK_CONFIRMED,
            PolicyLibraryRules::ackState('2026-01-15 10:00:00', AcknowledgementRules::STATUS_CLOSED)
        );
        $this->assertSame(
            PolicyLibraryRules::ACK_TO_CONFIRM,
            PolicyLibraryRules::ackState(null, AcknowledgementRules::STATUS_OPEN)
        );
        $this->assertSame(
            PolicyLibraryRules::ACK_TO_CONFIRM,
            PolicyLibraryRules::ackState('', AcknowledgementRules::STATUS_OPEN)
        );
        $this->assertSame(
            PolicyLibraryRules::ACK_NOT_CONFIRMED,
            PolicyLibraryRules::ackState(null, AcknowledgementRules::STATUS_CLOSED)
        );
    }
}
