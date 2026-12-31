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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use GlpiPlugin\Grcmanager\FindingDecision;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\PentestFindings;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Cve\RemediationRules;
use GlpiPlugin\Grcmanager\Services\Scanner\FindingDecisionRules as Rules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #2012 : suites données à un constat (risque accepté par une dérogation, faux positif,
 * non-conformité), historique des contre-tests et sa reprise, droits et entités. Données fictives ;
 * aucune comparaison de texte traduit.
 */
final class FindingDecisionTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $DB->delete(Tables::RETESTS, ['id' => ['>', 0]]);
        $DB->delete(Tables::FINDINGS, ['id' => ['>', 0]]);
        \Config::setConfigurationValues('plugin:grcmanager', ['park_sla_enabled' => 1, 'park_sla_days_high' => 30]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function finding(int $entity = 0, int $computer = 0): int
    {
        global $DB;

        $DB->insert(Tables::FINDINGS, [
            'entities_id' => $entity, 'scanner' => 'manual', 'finding_key' => bin2hex(random_bytes(32)),
            'host' => 'app2012.example.test', 'port' => '443/tcp', 'test_id' => 'phpunit-2012',
            'name' => 'Fictive finding 2012', 'severity' => 8.0, 'score_source' => 'tool', 'computers_id' => $computer,
            'first_seen' => date('Y-m-d H:i:s', (int) strtotime('-90 days')), 'last_seen' => date('Y-m-d H:i:s'),
        ]);

        return (int) $DB->insertId();
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        $finding = ScannerImport::getFinding($id);
        $this->assertNotNull($finding);

        return FindingDecision::present(ScannerImport::annotate([$finding]))[0];
    }

    private function onlyEntity(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
    }

    private function in(string $shift): string
    {
        return date('Y-m-d', (int) strtotime($shift));
    }

    public function testAcceptedRiskGoesThroughTheWaiverAndComesBackWhenItExpires(): void
    {
        global $DB;

        $id = $this->finding();
        $before = countElementsInTable(Waiver::getTable());
        $this->assertSame(0, FindingDecision::requestAcceptance($id, '  ', $this->in('+30 days')), 'Sans motif.');
        $this->assertSame(0, FindingDecision::requestAcceptance($id, 'Fictive reason', ''), 'Sans date.');
        $this->assertSame(0, FindingDecision::requestAcceptance($id, 'Fictive reason', date('Y-m-d')));
        $this->assertSame($before, countElementsInTable(Waiver::getTable()));

        $waiverId = FindingDecision::requestAcceptance($id, 'Fictive reason', $this->in('+30 days'));
        $this->assertGreaterThan(0, $waiverId);
        $waiver = new Waiver();
        $this->assertTrue($waiver->getFromDB($waiverId));
        $this->assertSame('requested', $waiver->fields['status']);
        $this->assertSame('Fictive reason', $waiver->fields['description']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $waiver->fields['users_id_requester']);
        $row = $this->row($id);
        $this->assertSame(Rules::REQUESTED, $row['decision']);
        $this->assertFalse($row['can_decide']);
        $this->assertSame(0, FindingDecision::requestAcceptance($id, 'Again', $this->in('+40 days')), 'Sans doublon.');
        $this->assertFalse(FindingDecision::markFalsePositive($id, 'Again'));

        // Le demandeur n'approuve pas sa propre demande.
        $this->assertFalse($waiver->update(['id' => $waiverId, 'status' => 'approved']));
        $DB->update(Waiver::getTable(), ['status' => 'approved'], ['id' => $waiverId]);
        $row = $this->row($id);
        $this->assertSame(Rules::ACCEPTED, $row['decision']);
        $this->assertNotSame(RemediationRules::STATUS_OVERDUE, $row['remediation']['status']);
        $this->assertSame('Fictive reason', $row['decision_view']['reason']);
        $this->assertSame([$id], FindingDecision::idsByState()[Rules::ACCEPTED]);
        // Reste ouvert et compté.
        $this->assertSame(1.0, ScannerImport::openHighFindings([0]));
        $this->assertCount(1, ScannerImport::pageData(['source' => 'all', 'status' => 'open'])['rows']);
        $this->assertCount(1, ScannerImport::pageData(['source' => 'all', 'status' => Rules::ACCEPTED])['rows']);
        $this->assertSame(1, PentestFindings::evidence('A.8.29')['decisions'][Rules::ACCEPTED] ?? 0);

        // Lien retour depuis la dérogation.
        $lines = FindingDecision::linesFor(Waiver::class, $waiverId);
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('finding=' . $id, $lines[0]['url']);

        $DB->update(Waiver::getTable(), [
            'date_begin' => $this->in('-20 days'), 'date_end' => $this->in('-1 day'),
        ], ['id' => $waiverId]);
        $row = $this->row($id);
        $this->assertSame(Rules::EXPIRED, $row['decision']);
        $this->assertTrue($row['can_decide'], 'De nouveau à traiter.');
        $this->assertSame(RemediationRules::STATUS_OVERDUE, $row['remediation']['status']);
        $counters = array_column(FindingDecision::counters(FindingDecision::idsByState()), 'count', 'state');
        $this->assertSame([Rules::EXPIRED => 1], $counters);
        $this->assertGreaterThan(0, FindingDecision::requestAcceptance($id, 'Renewed', $this->in('+10 days')));
    }

    public function testAFalsePositiveLeavesTheOpenFindingsAndCanBeReopened(): void
    {
        $id = $this->finding();
        $this->assertFalse(FindingDecision::markFalsePositive($id, ''), 'Motif obligatoire.');
        $this->assertTrue(FindingDecision::markFalsePositive($id, 'Fictive false alarm'));
        $row = $this->row($id);
        $this->assertSame(Rules::FALSE_POSITIVE, $row['decision']);
        $this->assertSame('Fictive false alarm', $row['decision_view']['reason']);
        $this->assertNotSame('', $row['decision_view']['author']);
        $this->assertNotSame('', $row['decision_view']['date']);
        $this->assertTrue($row['can_reopen']);
        $this->assertSame(0.0, (float) ScannerImport::openHighFindings([0]));
        $this->assertSame([], ScannerImport::pageData(['source' => 'all', 'status' => 'open'])['rows']);
        $this->assertCount(1, ScannerImport::pageData(['source' => 'all', 'status' => Rules::FALSE_POSITIVE])['rows']);
        $this->assertSame(0, FindingDecision::openNonconformity($id));
        $this->assertSame(0, ScannerImport::createTicket($id));
        $this->assertFalse(PentestFindings::recordRetest($id, date('Y-m-d'), PentestFindings::RESULT_FIXED, ''));

        $this->assertTrue(FindingDecision::reopenFalsePositive($id));
        $this->assertFalse(FindingDecision::reopenFalsePositive($id));
        $this->assertSame(Rules::NONE, $this->row($id)['decision']);
        $this->assertSame(1.0, ScannerImport::openHighFindings([0]));
    }

    public function testOneNonconformityLinkedBothWays(): void
    {
        $id = $this->finding();
        $this->assertTrue($this->row($id)['can_open_nc']);
        $ncId = FindingDecision::openNonconformity($id);
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, FindingDecision::openNonconformity($id), 'Sans doublon.');
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame('A.8.29', $nc->fields['requirement_reference']);
        $this->assertSame('major', $nc->fields['severity']);
        $row = $this->row($id);
        $this->assertFalse($row['can_open_nc']);
        $this->assertStringContainsString((string) $ncId, $row['nc_url']);
        $this->assertCount(1, FindingDecision::linesFor(Nonconformity::class, $ncId));
        $this->assertSame([], FindingDecision::linesFor(Computer::class, 1));

        ob_start();
        $nc->showForm($ncId);
        $this->assertStringContainsString('finding=' . $id, (string) ob_get_clean());
    }

    public function testEveryRetestIsKeptAndTheMostRecentDecides(): void
    {
        $id = $this->finding();
        $present = PentestFindings::RESULT_PRESENT;
        $fixed = PentestFindings::RESULT_FIXED;
        $this->assertTrue(PentestFindings::recordRetest($id, $this->in('-10 days'), $present, 'first'));
        $this->assertTrue(PentestFindings::recordRetest($id, $this->in('-20 days'), $fixed, 'older'));
        $this->assertSame(0, (int) ScannerImport::getFinding($id)['is_resolved'], 'Plus ancien : ne décide pas.');
        $this->assertTrue(PentestFindings::recordRetest($id, $this->in('-2 days'), $fixed, 'last'));
        $this->assertSame(1, (int) ScannerImport::getFinding($id)['is_resolved']);
        $this->assertSame(['last', 'first', 'older'], array_column(PentestFindings::retests([$id])[$id], 'comment'));
        $this->assertSame(3, PentestFindings::evidence('A.8.29')['retests']);
        $this->assertSame([], PentestFindings::retests([]));

        $this->assertTrue(PentestFindings::deleteManual($id));
        $this->assertSame(0, countElementsInTable(Tables::RETESTS, [Tables::FINDING_FK => $id]));
    }

    public function testTheExistingRetestIsCopiedOnce(): void
    {
        global $DB;

        $id = $this->finding();
        $DB->update(Tables::FINDINGS, [
            'retest_date' => '2026-02-03', 'retest_result' => 'present', 'retest_comment' => 'Before',
            'retest_users_id' => 2,
        ], ['id' => $id]);
        $copy = new \ReflectionMethod(Tables::class, 'copyLastRetests');
        $copy->invoke(null);
        $copy->invoke(null);
        $rows = PentestFindings::retests([$id])[$id];
        $this->assertCount(1, $rows, 'Rejouable.');
        $this->assertSame('Before', $rows[0]['comment']);
        $this->assertFalse($rows[0]['fixed']);
        $this->assertNotSame('', $rows[0]['author']);
    }

    public function testAnotherEntitySeesNothingAndChangesNothing(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit 2012 A');
        $other = $this->createTestEntity(0, 'PHPUnit 2012 B');
        $computer = (int) (new Computer())->add(['name' => 'pc-2012-a', 'entities_id' => $entity]);
        $id = $this->finding($entity, $computer);
        $waiverId = FindingDecision::requestAcceptance($id, 'Fictive reason', $this->in('+30 days'));
        $this->assertGreaterThan(0, $waiverId);
        $waiver = new Waiver();
        $waiver->getFromDB($waiverId);
        $this->assertSame($entity, (int) $waiver->fields['entities_id'], 'Entité du constat.');
        $ncId = FindingDecision::openNonconformity($id);
        $this->assertGreaterThan(0, $ncId);

        $this->onlyEntity($other);
        $this->assertNull(ScannerImport::getFinding($id));
        $this->assertSame([], FindingDecision::linesFor(Waiver::class, $waiverId));
        $this->assertSame([], FindingDecision::linesFor(Nonconformity::class, $ncId));
        $this->assertSame([], FindingDecision::counters(FindingDecision::idsByState()));
        $this->assertSame(0, FindingDecision::openNonconformity($id));
        $this->assertFalse(FindingDecision::markFalsePositive($id, 'No'));
        $this->assertFalse(FindingDecision::reopenFalsePositive($id));
        $this->assertSame(0, FindingDecision::requestAcceptance($id, 'No', $this->in('+30 days')));

        // Constat lisible, mais dérogation, non-conformité et ordinateur d'une autre entité : ni nom ni lien.
        $DB->update(Tables::FINDINGS, ['entities_id' => $other], ['id' => $id]);
        $row = $this->row($id);
        $this->assertSame(Rules::REQUESTED, $row['decision']);
        $this->assertSame('', $row['decision_view']['reason']);
        $this->assertSame('', $row['decision_view']['author']);
        $this->assertSame('', $row['decision_view']['url']);
        $this->assertTrue($row['has_nc']);
        $this->assertSame('', $row['nc_url']);
        ob_start();
        ScannerImport::showPage(['source' => 'all', 'status' => 'all']);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Fictive finding 2012', $html);
        $this->assertStringNotContainsString('pc-2012-a', $html);
        $this->assertStringNotContainsString('Fictive reason', $html);
    }

    public function testReadOnlyWritesNothing(): void
    {
        $id = $this->finding();
        $waivers = countElementsInTable(Waiver::getTable());
        $ncs = countElementsInTable(Nonconformity::getTable());
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        $this->assertSame(0, FindingDecision::requestAcceptance($id, 'No', $this->in('+30 days')));
        $this->assertFalse(FindingDecision::markFalsePositive($id, 'No'));
        $this->assertSame(0, FindingDecision::openNonconformity($id));
        $this->assertSame($waivers, countElementsInTable(Waiver::getTable()));
        $this->assertSame($ncs, countElementsInTable(Nonconformity::getTable()));
        $row = $this->row($id);
        foreach (['can_decide', 'can_accept', 'can_reopen', 'can_open_nc'] as $action) {
            $this->assertFalse($row[$action], $action);
        }
        ob_start();
        ScannerImport::showPage(['source' => 'all', 'status' => 'all']);
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('name="finding_decision"', $html);
        $this->assertStringNotContainsString('name="finding_nonconformity"', $html);
    }

    public function testThePageShowsActionsDecisionsAndHistory(): void
    {
        $id = $this->finding();
        PentestFindings::recordRetest($id, $this->in('-3 days'), PentestFindings::RESULT_PRESENT, 'Fictive retest A');
        PentestFindings::recordRetest($id, $this->in('-1 day'), PentestFindings::RESULT_PRESENT, 'Fictive retest B');
        ob_start();
        ScannerImport::showPage(['source' => 'all', 'status' => 'all', 'finding' => $id]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="finding_decision"', $html);
        $this->assertStringContainsString('name="finding_nonconformity"', $html);
        $this->assertStringContainsString('Fictive retest A', $html);
        $this->assertStringContainsString('Fictive retest B', $html);

        FindingDecision::markFalsePositive($id, 'Fictive false alarm');
        ob_start();
        ScannerImport::showPage(['source' => 'all', 'status' => 'all']);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('id="grc-finding-decisions"', $html);
        $this->assertStringContainsString('name="finding_reopen"', $html);
        $this->assertStringContainsString('Fictive false alarm', $html);
    }
}
