<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1621 : exclusion d'une CVE du parc (faux positif) avec justification.
 */
final class ParkCveExclusionRulesTest extends TestCase
{
    private const TODAY = '2099-03-10';

    public function testValidInputIsNormalized(): void
    {
        $checked = Rules::validate([
            'canonical_id' => '12',
            'cve_id'       => ' cve-2099-0001 ',
            'reason'       => Rules::REASON_PLATFORM,
            'comment'      => '  Windows only fleet, the CVE targets the Linux edition.  ',
            'review_date'  => '2099-09-10',
        ], self::TODAY);
        $this->assertTrue($checked['ok']);
        $this->assertSame([], $checked['errors']);
        $this->assertSame([
            'canonical_id' => 12,
            'cve_id'       => 'CVE-2099-0001',
            'reason'       => Rules::REASON_PLATFORM,
            'comment'      => 'Windows only fleet, the CVE targets the Linux edition.',
            'review_date'  => '2099-09-10',
        ], $checked['values']);
    }

    public function testJustificationAndReasonAreRequired(): void
    {
        $checked = Rules::validate([
            'canonical_id' => 0,
            'cve_id'       => 'CVE-99-1',
            'reason'       => 'because',
            'comment'      => "   \n ",
        ], self::TODAY);
        $this->assertFalse($checked['ok']);
        $this->assertSame(['cve', 'product', 'reason', 'comment'], $checked['errors']);
    }

    public function testReviewDateMustBeAValidFutureDate(): void
    {
        $base = ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0001', 'reason' => Rules::REASON_VERSION, 'comment' => 'x'];
        foreach (['2099-03-10', '2099-01-01', '2099-02-30', 'tomorrow', '10/09/2099'] as $date) {
            $errors = Rules::validate($base + ['review_date' => $date], self::TODAY)['errors'];
            $this->assertSame(['review_date'], $errors, $date);
        }
        $this->assertNull(Rules::validate($base + ['review_date' => ''], self::TODAY)['values']['review_date']);
    }

    public function testLongCommentIsCut(): void
    {
        $checked = Rules::validate([
            'canonical_id' => 1,
            'cve_id'       => 'CVE-2099-0001',
            'reason'       => Rules::REASON_ABSENT,
            'comment'      => str_repeat('é', Rules::COMMENT_MAX + 10),
        ], self::TODAY);
        $this->assertSame(Rules::COMMENT_MAX, mb_strlen($checked['values']['comment']));
    }

    public function testStatus(): void
    {
        $this->assertSame(Rules::STATUS_ACTIVE, Rules::status(null, null, self::TODAY));
        $this->assertSame(Rules::STATUS_ACTIVE, Rules::status('2099-03-11', null, self::TODAY));
        $this->assertSame(Rules::STATUS_TO_REVIEW, Rules::status('2099-03-10', null, self::TODAY), 'Le jour même.');
        $this->assertSame(Rules::STATUS_CANCELLED, Rules::status('2099-03-11', '2099-03-01 10:00:00', self::TODAY));
        $this->assertSame(Rules::key(3, 'cve-2099-0001'), Rules::key(3, 'CVE-2099-0001'));
    }

    public function testExclusionCoversOnlyItsEntityAndSubEntitiesWhenRecursive(): void
    {
        $this->assertSame([5 => 5], Rules::coveredEntities(5, false, [5, 7, 8]), 'Non récursive : son entité.');
        $this->assertSame([5 => 5, 7 => 7, 8 => 8], Rules::coveredEntities(5, true, [5, 7, 8]));

        $keys = [Rules::key(3, 'CVE-2099-0001') => Rules::coveredEntities(5, false, [])];
        $this->assertTrue(Rules::covers($keys, 3, 'cve-2099-0001', 5));
        $this->assertFalse(Rules::covers($keys, 3, 'CVE-2099-0001', 6), 'Autre entité : non couverte.');
        $this->assertFalse(Rules::covers($keys, 4, 'CVE-2099-0001', 5), 'Autre produit.');
        $this->assertFalse(Rules::covers($keys, 3, 'CVE-2099-0002', 5), 'Autre CVE.');
    }

    public function testMachinesOfExcludedEntitiesAreLeftOut(): void
    {
        $a = ['itemtype' => 'Computer', 'items_id' => 1, 'entities_id' => 5];
        $b = ['itemtype' => 'Computer', 'items_id' => 2, 'entities_id' => 6];
        $keys = [Rules::key(3, 'CVE-2099-0001') => Rules::coveredEntities(5, false, [])];

        $this->assertSame([$a, $b], Rules::uncoveredMachines([$a, $b], 3, ['CVE-2099-0001'], []));
        $this->assertSame([$b], Rules::uncoveredMachines([$a, $b], 3, ['CVE-2099-0001'], $keys));
        // Ticket par logiciel : la machine de A garde une CVE non exclue, elle reste.
        $this->assertSame(
            [$a, $b],
            Rules::uncoveredMachines([$a, $b], 3, ['CVE-2099-0001', 'CVE-2099-0002'], $keys)
        );
        $this->assertSame([$a, $b], Rules::uncoveredMachines([$a, $b], 4, ['CVE-2099-0001'], $keys));
    }
}
