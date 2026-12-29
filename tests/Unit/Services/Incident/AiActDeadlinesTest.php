<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Incident;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Incident\AiActDeadlines;
use GlpiPlugin\Grcmanager\Services\Incident\PostMortem;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1888 : règlement (UE) 2024/1689, articles 26.5, 73 et 113 (version consolidée du 27/07/2026).
 */
final class AiActDeadlinesTest extends TestCase
{
    private const DETECTED = '2027-12-10 08:00:00';

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function incident(array $extra = []): array
    {
        return $extra + [
            'date'        => self::DETECTED,
            'ai_act_case' => AiActDeadlines::CASE_GENERAL,
            'ai_act_role' => AiSystemRules::ROLE_PROVIDER,
        ];
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, array{key: string, due: ?string, done_at: ?string, status: string, reason: ?string}>
     */
    private static function rows(array $extra = [], ?int $now = null): array
    {
        return array_column(
            RegulatoryDeadlines::compute(self::incident($extra), $now ?? (int) strtotime(self::DETECTED)),
            null,
            'key'
        );
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function cases(): array
    {
        return [
            'cas général, 73.2'               => [AiActDeadlines::CASE_GENERAL, '2027-12-25 08:00:00'],
            'décès, 73.4'                     => [AiActDeadlines::CASE_DEATH, '2027-12-20 08:00:00'],
            'infrastructure critique, 73.3'   => [AiActDeadlines::CASE_INFRASTRUCTURE, '2027-12-12 08:00:00'],
            'infraction grande ampleur, 73.3' => [AiActDeadlines::CASE_WIDESPREAD, '2027-12-12 08:00:00'],
        ];
    }

    #[DataProvider('cases')]
    public function testProviderReportDeadlineFollowsTheCase(string $case, string $due): void
    {
        $rows = self::rows(['ai_act_case' => $case]);

        self::assertSame([AiActDeadlines::REPORT, AiActDeadlines::COMPLETE_REPORT], array_keys($rows));
        self::assertSame($due, $rows[AiActDeadlines::REPORT]['due']);
        self::assertSame(RegulatoryDeadlines::STATUS_PENDING, $rows[AiActDeadlines::REPORT]['status']);
    }

    public function testCompleteReportHasNoInventedDeadline(): void
    {
        $late = (int) strtotime('2028-06-01 00:00:00');
        $row = self::rows([], $late)[AiActDeadlines::COMPLETE_REPORT];

        self::assertNull($row['due']);
        self::assertSame(RegulatoryDeadlines::STATUS_WAITING, $row['status']);
        self::assertSame(AiActDeadlines::REASON_NO_FIXED_DEADLINE, $row['reason']);
        self::assertSame(
            [AiActDeadlines::REPORT],
            array_column(RegulatoryDeadlines::toAlert(self::incident(), [], $late), 'key')
        );
    }

    public function testProviderReportGoesThroughTheUsualStatuses(): void
    {
        $status = static fn (string $now, array $extra = []): string
            => self::rows($extra, (int) strtotime($now))[AiActDeadlines::REPORT]['status'];

        self::assertSame(RegulatoryDeadlines::STATUS_DUE_SOON, $status('2027-12-23 08:00:00'));
        self::assertSame(RegulatoryDeadlines::STATUS_OVERDUE, $status('2027-12-25 08:00:01'));
        self::assertSame(
            RegulatoryDeadlines::STATUS_DONE,
            $status('2027-12-26 08:00:00', ['ai_act_report_at' => '2027-12-20 10:00:00'])
        );
    }

    public function testDeployerInformsTheProviderImmediately(): void
    {
        $deployer = ['ai_act_role' => AiSystemRules::ROLE_DEPLOYER];
        $rows = self::rows($deployer);

        self::assertSame([AiActDeadlines::INFORM_PROVIDER, AiActDeadlines::INFORM_AUTHORITY], array_keys($rows));
        self::assertSame(RegulatoryDeadlines::STATUS_IMMEDIATE, $rows[AiActDeadlines::INFORM_PROVIDER]['status']);
        $now = (int) strtotime('2027-12-10 09:00:00');
        self::assertCount(2, RegulatoryDeadlines::banners(self::incident($deployer), $now));
        self::assertSame(
            [AiActDeadlines::INFORM_AUTHORITY],
            array_column(RegulatoryDeadlines::toAlert(
                self::incident($deployer),
                [AiActDeadlines::INFORM_PROVIDER . ':' . RegulatoryDeadlines::STATUS_IMMEDIATE],
                $now
            ), 'key'),
            'une seule alerte par étape'
        );
        $done = self::incident($deployer + ['ai_act_inform_provider_at' => '2027-12-10 09:00:00']);
        self::assertSame(
            [AiActDeadlines::INFORM_AUTHORITY],
            array_column(RegulatoryDeadlines::banners($done, $now), 'key')
        );
    }

    /** Article 26.5 : fournisseur injoignable, l'article 73 s'applique au déployeur. */
    public function testDeployerTakesOverTheReportWhenTheProviderCannotBeReached(): void
    {
        $rows = self::rows(['ai_act_role' => AiSystemRules::ROLE_DEPLOYER, 'ai_act_provider_unreachable' => 1]);

        self::assertSame('2027-12-25 08:00:00', $rows[AiActDeadlines::REPORT]['due']);
        self::assertArrayNotHasKey(AiActDeadlines::INFORM_PROVIDER, $rows);
    }

    public function testUnknownRoleAsksForItAndOtherRolesHaveNoDeadline(): void
    {
        $rows = self::rows(['ai_act_role' => '']);
        self::assertSame(AiActDeadlines::REASON_ROLE_MISSING, $rows[AiActDeadlines::REPORT]['reason']);
        self::assertNull($rows[AiActDeadlines::REPORT]['due']);

        self::assertSame([], self::rows(['ai_act_role' => AiSystemRules::ROLE_IMPORTER]));
        self::assertSame([], self::rows(['ai_act_role' => AiSystemRules::ROLE_DISTRIBUTOR]));
        self::assertSame([], self::rows(['ai_act_case' => 'other']));
    }

    /** Article 113, c) : 2 décembre 2027 (annexe III), 2 août 2028 (annexe I). */
    public function testApplicationDatesDependOnTheAnnex(): void
    {
        $status = static fn (string $date, string $annex): string
            => self::rows(
                ['date' => $date, 'ai_act_annex' => $annex],
                (int) strtotime($date)
            )[AiActDeadlines::REPORT]['status'];

        $no = RegulatoryDeadlines::STATUS_NOT_APPLICABLE;
        $yes = RegulatoryDeadlines::STATUS_PENDING;
        self::assertSame($no, $status('2027-12-01 23:59:59', AiActDeadlines::ANNEX_III));
        self::assertSame($yes, $status('2027-12-02 00:00:00', AiActDeadlines::ANNEX_III));
        self::assertSame($no, $status('2028-08-01 23:59:59', AiActDeadlines::ANNEX_I));
        self::assertSame($yes, $status('2028-08-02 00:00:00', AiActDeadlines::ANNEX_I));

        $before = self::incident(['date' => '2026-12-01 08:00:00']);
        self::assertSame([], RegulatoryDeadlines::banners($before));
        self::assertSame([], RegulatoryDeadlines::toAlert($before, []));
    }

    /** Non-régression : NIS2, RGPD, DORA et CRA rendent exactement les mêmes lignes avec ou sans AI Act. */
    public function testOtherRegimesAreUnchanged(): void
    {
        $others = [
            'date' => self::DETECTED, 'nis2_applicable' => 1, 'personal_data_breach' => 1, 'dora_major' => 1,
            'cra_report_type' => RegulatoryDeadlines::CRA_VULNERABILITY,
            'dora_classified_at' => '2027-12-10 10:00:00', 'nis2_early_warning_at' => '2027-12-10 12:00:00',
        ];
        $expected = [
            ['nis2_early_warning', '2027-12-11 08:00:00', 'done', null],
            ['nis2_notification', '2027-12-13 08:00:00', 'overdue', null],
            ['nis2_final_report', '2028-01-10 08:00:00', 'pending', null],
            ['gdpr_notification', '2027-12-13 08:00:00', 'overdue', null],
            ['dora_initial', '2027-12-10 14:00:00', 'overdue', null],
            ['dora_intermediate', '2027-12-13 14:00:00', 'overdue', null],
            ['dora_final', '2028-01-13 14:00:00', 'pending', null],
            ['cra_early_warning', '2027-12-11 08:00:00', 'overdue', null],
            ['cra_notification', '2027-12-13 08:00:00', 'overdue', null],
            ['cra_final_report', null, 'waiting', 'awaiting_fix'],
        ];
        $now = (int) strtotime('2027-12-14 08:00:00');
        $flat = static fn (array $rows): array => array_map(
            static fn (array $r): array => [$r['key'], $r['due'], $r['status'], $r['reason']],
            $rows
        );

        self::assertSame($expected, $flat(RegulatoryDeadlines::compute($others, $now)));
        $with = RegulatoryDeadlines::compute(self::incident($others), $now);
        self::assertSame($expected, $flat(array_slice($with, 0, 10)));
        self::assertCount(12, $with);
    }

    public function testPostIncidentOutcomeNeverJudgesAStepWithoutFixedDeadline(): void
    {
        $outcome = static fn (?string $done, string $reason): string
            => PostMortem::outcomeOf('any', $done, self::DETECTED, $reason);

        $done = '2027-12-12 08:00:00';
        self::assertSame(PostMortem::DEADLINE_DONE, $outcome($done, AiActDeadlines::REASON_IMMEDIATE));
        self::assertSame(PostMortem::DEADLINE_MISSING, $outcome(null, AiActDeadlines::REASON_IMMEDIATE));
        self::assertSame(PostMortem::DEADLINE_DONE, $outcome($done, AiActDeadlines::REASON_NO_FIXED_DEADLINE));
        self::assertSame(PostMortem::DEADLINE_NO_FIXED, $outcome(null, AiActDeadlines::REASON_NO_FIXED_DEADLINE));
        self::assertSame(
            PostMortem::DEADLINE_LATE,
            PostMortem::outcomeOf(RegulatoryDeadlines::STATUS_DONE, $done, self::DETECTED)
        );
    }
}
