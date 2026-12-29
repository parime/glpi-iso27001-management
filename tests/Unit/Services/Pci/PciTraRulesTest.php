<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Pci;

use GlpiPlugin\Grcmanager\Services\Pci\PciTraCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Pci\PciTraRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1903 : analyses de risque ciblées de PCI DSS (12.3.1 et 12.3.2). */
final class PciTraRulesTest extends TestCase
{
    private const TODAY = '2026-06-15';

    /**
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private static function analysis(array $more = []): array
    {
        return $more + [
            'tra_type' => Rules::TYPE_FREQUENCY, 'requirement' => '10.4.2.1', 'assets' => 'Journaux',
            'threats' => 'Intrus', 'likelihood_factors' => 'Peu exposé', 'impact_factors' => '',
            'decision' => 'Chaque semaine', 'justification' => 'Suffisant', 'customized_control' => '',
            'users_id_approver' => 0, 'date_approval' => null, 'approval_hash' => '',
            'next_review_date' => '2027-01-31',
        ];
    }

    public function testCatalogListsTheRequirementsThatReferTo1231InEveryLanguage(): void
    {
        self::assertSame(
            [
                '5.2.3.1', '5.3.2.1', '7.2.5.1', '8.6.3', '9.5.1.2.1', '10.4.2.1', '11.3.1.1', '11.6.1',
                '12.10.4.1',
            ],
            Catalog::codes()
        );
        foreach (Catalog::REQUIREMENTS as $code => $texts) {
            $exempt = $texts['when_en'] !== '';
            foreach (['fr', 'en', 'de', 'es', 'it', 'pl', 'pt'] as $language) {
                self::assertNotSame('', $texts[$language], "$code $language");
                self::assertSame($exempt, $texts['when_' . $language] !== '', "$code when_$language");
            }
        }
    }

    public function testRequirementNumbers(): void
    {
        self::assertTrue(Rules::isRequirement(Rules::TYPE_FREQUENCY, '11.6.1'));
        self::assertTrue(Rules::isRequirement(Rules::TYPE_NOT_NEEDED, '11.6.1'));
        self::assertFalse(Rules::isRequirement(Rules::TYPE_FREQUENCY, '8.3.6'));
        foreach (['8.3.6', '12.10.4.1', '9.5.1.2.1'] as $code) {
            self::assertTrue(Rules::isRequirement(Rules::TYPE_CUSTOMIZED, $code), $code);
        }
        foreach (['', '8', '8.3', '13.1.1', 'A1.1.1', '8.0.1', '8.3.6 ', "8.3.6\n", '<b>'] as $code) {
            self::assertFalse(Rules::isRequirement(Rules::TYPE_CUSTOMIZED, $code), json_encode($code) ?: '');
        }
        self::assertSame(Rules::TYPE_FREQUENCY, Rules::sanitizeType(['x']));
    }

    public function testReviewIsWithinTwelveMonths(): void
    {
        self::assertSame('2027-06-15', Rules::reviewDate(self::TODAY, null));
        self::assertSame('2026-12-01', Rules::reviewDate(self::TODAY, '2026-12-01'));
        self::assertSame('2027-06-15', Rules::reviewDate(self::TODAY, '2027-06-15'));
        self::assertNull(Rules::reviewDate(self::TODAY, '2027-06-16'));
        self::assertNull(Rules::reviewDate(self::TODAY, '2026-06-14'));
        // Analyse refaite, date de revue laissée telle quelle : repoussée de douze mois.
        self::assertSame('2027-06-15', Rules::reviewDate(self::TODAY, '2026-06-01', '2025-06-01', '2026-06-01'));
        // Rien de changé : la date choisie reste.
        self::assertSame('2026-09-01', Rules::reviewDate(self::TODAY, '2026-09-01', self::TODAY, '2026-09-01'));

        self::assertSame('2026-02-28', Rules::sanitizeDate('2026-02-28'));
        self::assertNull(Rules::sanitizeDate('2026-02-30'));
        self::assertNull(Rules::sanitizeDate(''));
        self::assertNull(Rules::sanitizeDate(null));
    }

    public function testExpectedElements(): void
    {
        self::assertSame([], Rules::missing(self::analysis()));
        self::assertSame(
            ['assets', 'factors', 'decision'],
            Rules::missing(self::analysis(['assets' => ' ', 'likelihood_factors' => '', 'decision' => '']))
        );
        self::assertSame([], Rules::missing(self::analysis(['likelihood_factors' => '', 'impact_factors' => 'x'])));
        self::assertSame([], Rules::missing([
            'tra_type' => Rules::TYPE_NOT_NEEDED, 'justification' => 'Aucun terminal',
        ]));
        self::assertSame(['justification'], Rules::missing(['tra_type' => Rules::TYPE_NOT_NEEDED]));
        self::assertSame(
            ['customized_control', 'approver'],
            Rules::missing(self::analysis(['tra_type' => Rules::TYPE_CUSTOMIZED]))
        );
    }

    public function testStatesAndApproval(): void
    {
        self::assertSame(Rules::STATE_CURRENT, Rules::state(self::analysis(), self::TODAY));
        self::assertSame(
            Rules::STATE_CURRENT,
            Rules::state(self::analysis(['next_review_date' => self::TODAY]), self::TODAY),
            'Le jour même est encore à temps.'
        );
        self::assertSame(
            Rules::STATE_OVERDUE,
            Rules::state(self::analysis(['next_review_date' => '2026-06-14']), self::TODAY)
        );
        self::assertSame(
            Rules::STATE_OVERDUE,
            Rules::state(self::analysis(['next_review_date' => null]), self::TODAY)
        );
        self::assertSame(Rules::STATE_INCOMPLETE, Rules::state(self::analysis(['threats' => '']), self::TODAY));

        $tra = self::analysis(['users_id_approver' => 7]);
        self::assertSame(Rules::STATE_TO_APPROVE, Rules::state($tra, self::TODAY));
        self::assertFalse(Rules::awaitsApproval(['threats' => ''] + $tra), 'Incomplet : rien à approuver.');

        $tra = ['date_approval' => '2026-06-01 10:00:00', 'approval_hash' => Rules::contentHash($tra)] + $tra;
        self::assertSame(Rules::STATE_CURRENT, Rules::state($tra, self::TODAY));
        self::assertFalse(Rules::awaitsApproval($tra));
        // Une date de revue ou une fin de ligne différente ne change pas le contenu approuvé.
        self::assertSame(Rules::STATE_CURRENT, Rules::state(['next_review_date' => '2026-12-31'] + $tra, self::TODAY));
        self::assertSame(
            Rules::contentHash(['assets' => "a\nb"] + $tra),
            Rules::contentHash(['assets' => "a\r\nb"] + $tra)
        );
        self::assertSame(Rules::STATE_MODIFIED, Rules::state(['decision' => 'Chaque mois'] + $tra, self::TODAY));
    }

    public function testCoverageKeepsTheWorstStateOfARequirement(): void
    {
        $empty = Rules::coverage([], self::TODAY);
        self::assertSame([0, 9, 0], [$empty['covered'], $empty['total'], $empty['rate']]);
        self::assertSame([Rules::STATE_MISSING], array_values(array_unique($empty['states'])));

        $coverage = Rules::coverage([
            self::analysis(),
            self::analysis(['requirement' => '11.6.1']),
            self::analysis(['requirement' => '11.6.1', 'next_review_date' => '2026-01-01']),
            self::analysis(['requirement' => '8.6.3', 'tra_type' => Rules::TYPE_CUSTOMIZED]),
            self::analysis(['requirement' => '9.5.1.2.1', 'tra_type' => Rules::TYPE_NOT_NEEDED]),
        ], self::TODAY);
        self::assertSame(Rules::STATE_CURRENT, $coverage['states']['10.4.2.1']);
        self::assertSame(Rules::STATE_OVERDUE, $coverage['states']['11.6.1']);
        self::assertSame(Rules::STATE_MISSING, $coverage['states']['8.6.3'], 'Approche personnalisée : à part.');
        self::assertSame(Rules::STATE_CURRENT, $coverage['states']['9.5.1.2.1']);
        self::assertSame([2, 22], [$coverage['covered'], $coverage['rate']]);
    }
}
