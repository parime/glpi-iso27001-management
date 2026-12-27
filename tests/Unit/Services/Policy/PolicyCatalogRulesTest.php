<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\OperatingProcedureRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1783 (lot 2) : catalogue par type de « Mes politiques ». Données fictives ; aucun libellé
 * traduit n'est comparé.
 */
final class PolicyCatalogRulesTest extends TestCase
{
    public function testTypeIsShortPlainText(): void
    {
        $this->assertSame('Orion qualité 1783', PolicyCatalogRules::sanitizeType("  Orion   qualité 1783 \n"));
        $this->assertSame('Achats', PolicyCatalogRules::sanitizeType('<b>Achats</b>'));
        $this->assertSame('', PolicyCatalogRules::sanitizeType(['Achats']));
        $this->assertSame('other', PolicyCatalogRules::sanitizeType('_other'));
        $this->assertSame(
            PolicyCatalogRules::MAX_TYPE_LENGTH,
            mb_strlen(PolicyCatalogRules::sanitizeType(str_repeat('é', 100)))
        );
    }

    public function testFormKeepsCheckedDefaultsThenOwnTypes(): void
    {
        $types = PolicyCatalogRules::fromForm(
            ['quality', 'information_security', 'unknown'],
            "Achats\n\nachats\nSûreté"
        );
        $this->assertSame(['information_security', 'quality', 'Achats', 'Sûreté'], $types);
        $this->assertSame(['Achats', 'Sûreté'], PolicyCatalogRules::customTypes($types));
    }

    public function testListIsBounded(): void
    {
        $many = array_map(static fn (int $i): string => 'Type ' . $i, range(1, 80));
        $this->assertCount(PolicyCatalogRules::MAX_TYPES, PolicyCatalogRules::sanitizeTypes($many));
    }

    public function testGroupReusesTheCategory(): void
    {
        $this->assertSame('quality', PolicyCatalogRules::groupOf(OperatingProcedureRules::CATEGORY_POLICY, 'quality'));
        $this->assertSame(
            PolicyCatalogRules::GROUP_OTHER,
            PolicyCatalogRules::groupOf(OperatingProcedureRules::CATEGORY_POLICY, '')
        );
        $this->assertSame(
            PolicyCatalogRules::GROUP_PROCEDURES,
            PolicyCatalogRules::groupOf(OperatingProcedureRules::CATEGORY_PROCEDURE, '')
        );
        // Un type choisi l'emporte, même pour une procédure.
        $this->assertSame(
            'quality',
            PolicyCatalogRules::groupOf(OperatingProcedureRules::CATEGORY_PROCEDURE, 'quality')
        );
    }

    public function testFilterAndCountsInCatalogueOrder(): void
    {
        $entries = [
            ['id' => 1, 'group' => PolicyCatalogRules::GROUP_OTHER],
            ['id' => 2, 'group' => 'Zèbre'],
            ['id' => 3, 'group' => 'quality'],
            ['id' => 4, 'group' => 'information_security'],
            ['id' => 5, 'group' => 'quality'],
            ['id' => 6, 'group' => PolicyCatalogRules::GROUP_PROCEDURES],
            ['id' => 7, 'group' => 'Achats'],
        ];
        $counts = PolicyCatalogRules::groupCounts($entries, ['information_security', 'quality', 'environment']);
        $this->assertSame([
            'information_security'               => 1,
            'quality'                            => 2,
            'Achats'                             => 1,
            'Zèbre'                              => 1,
            PolicyCatalogRules::GROUP_PROCEDURES => 1,
            PolicyCatalogRules::GROUP_OTHER      => 1,
        ], $counts);

        $this->assertSame([3, 5], array_column(PolicyCatalogRules::filterByGroup($entries, 'quality'), 'id'));
        $this->assertSame([3, 5], array_column(PolicyCatalogRules::filterByGroup($entries, 'QUALITY'), 'id'));
        $this->assertSame($entries, PolicyCatalogRules::filterByGroup($entries, ''));
        $this->assertSame([], PolicyCatalogRules::filterByGroup($entries, 'environment'));

        $groups = PolicyCatalogRules::groupEntries($entries, ['quality']);
        $this->assertSame('quality', array_key_first($groups));
        $this->assertSame([3, 5], array_column($groups['quality'], 'id'));
        $this->assertSame(PolicyCatalogRules::GROUP_OTHER, array_key_last($groups));
    }

    public function testRequestedGroupIsSanitized(): void
    {
        $this->assertSame('', PolicyCatalogRules::sanitizeGroup(['quality']));
        $other = PolicyCatalogRules::GROUP_OTHER;
        $this->assertSame($other, PolicyCatalogRules::sanitizeGroup($other));
        $this->assertSame('quality', PolicyCatalogRules::sanitizeGroup(' quality '));
        $this->assertSame('x', PolicyCatalogRules::sanitizeGroup('<i>x</i>'));
    }
}
