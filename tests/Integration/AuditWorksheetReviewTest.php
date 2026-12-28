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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\AuditWorksheetReview;
use GlpiPlugin\Grcmanager\Config\Block\AuditWorksheetBlock;
use GlpiPlugin\Grcmanager\Install\AuditWorksheetTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Audit\ChecklistRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #1905 : feuilles de travail d'un audit validées par un relecteur distinct du préparateur.
 * Données fictives ; aucun texte traduit n'est comparé.
 */
final class AuditWorksheetReviewTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private Audit $audit;
    private int $preparer = 0;
    private int $reviewer = 0;
    private int $lineId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->preparer = $this->createTestUser('Alice', 'Preparatrice');
        $this->reviewer = $this->createTestUser('Bruno', 'Relecteur');
        $this->audit = new Audit();
        $this->assertGreaterThan(0, (int) $this->audit->add([
            'title' => 'Audit interne 2031, société Exemple', 'status' => 'in_progress',
            'users_id' => $this->preparer, 'planned_date' => '2031-03-15',
        ]));
        $this->addToTeam($this->reviewer, AuditTeam::ROLE_AUDITOR);
        AuditWorksheetReview::setClosureNeedsReview(false);

        $this->actAs($this->preparer);
        $this->lineId = $this->newLine('P-1');
        $this->assertTrue($this->fill(['result' => ChecklistRules::RESULT_COMPLIANT, 'evidence' => 'Extrait fictif']));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function actAs(int $usersId): void
    {
        $_SESSION['glpiID'] = $usersId;
    }

    /** Insertion directe : les comptes de test n'ont pas de profil. */
    private function addToTeam(int $usersId, string $role): void
    {
        global $DB;

        $DB->insert(AuditTeam::TABLE, [
            'plugin_grcmanager_audits_id' => $this->audit->getID(), 'users_id' => $usersId, 'role' => $role,
        ]);
    }

    private function newLine(string $code): int
    {
        $this->assertTrue(AuditChecklist::addFreeLine($this->audit, $code, 'Point ' . $code, 'Question ?'));

        return (int) array_column(AuditChecklist::getLines($this->audit->getID()), 'id', 'code')[$code];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function fill(array $input): bool
    {
        return AuditChecklist::updateLine($this->audit, $this->lineId, $input + ['question' => 'Question ?']);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(): array
    {
        return (array) AuditChecklist::getLine($this->lineId);
    }

    private function fingerprint(): string
    {
        $rows = array_column(AuditChecklist::present($this->audit->getID()), null, 'id');

        return (string) $rows[$this->lineId]['review']['fingerprint'];
    }

    private function review(int $usersId): string
    {
        $this->actAs($usersId);

        return AuditWorksheetReview::review($this->audit, $this->lineId, $this->fingerprint());
    }

    private function assertNotReviewed(string $message = ''): void
    {
        $this->assertSame(0, (int) $this->line()['users_id_reviewer'], $message);
        $this->assertNull($this->line()['date_review'], $message);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function logged(string $action, string $result): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => [
                'action' => $action, 'result' => $result, 'itemtype' => Audit::class,
                'items_id' => $this->audit->getID(),
            ],
            'ORDER' => ['id'],
        ]), false));
    }

    public function testThePreparerCannotReviewTheirOwnWorksheet(): void
    {
        $this->assertSame($this->preparer, (int) $this->line()['users_id_preparer']);
        $this->assertNotSame('', $this->review($this->preparer));
        $this->assertNotReviewed();
        $this->assertCount(1, $this->logged(AuditWorksheetReview::ACTION_REVIEW, 'denied'));

        $this->assertSame('', $this->review($this->reviewer));
        $this->assertSame($this->reviewer, (int) $this->line()['users_id_reviewer']);
        $this->assertNotNull($this->line()['date_review']);
        $this->assertCount(1, $this->logged(AuditWorksheetReview::ACTION_REVIEW, 'success'));
        $this->assertNotSame('', $this->review($this->reviewer), 'déjà validée');
    }

    public function testAForgedFormNeverSetsTheRolesNorTheReview(): void
    {
        $forged = [
            'result'            => ChecklistRules::RESULT_COMPLIANT,
            'evidence'          => 'Extrait modifié',
            'users_id_preparer' => $this->reviewer,
            'users_id_reviewer' => $this->reviewer,
            'date_review'       => '2031-04-01 10:00:00',
            'review'            => 1,
        ];
        $this->assertTrue($this->fill($forged));
        $this->assertNotReviewed('champs forgés ignorés');
        $this->assertSame($this->preparer, (int) $this->line()['users_id_preparer']);
        $this->assertNotSame('', $this->review($this->preparer));
        $this->assertNotReviewed();
    }

    public function testAColleagueEditingTheWorksheetDoesNotFreeThePreparer(): void
    {
        // Le relecteur complète la feuille : il en devient contributeur, le préparateur ne change pas.
        $this->actAs($this->reviewer);
        $this->assertTrue($this->fill(['result' => ChecklistRules::RESULT_COMPLIANT, 'comment' => 'Complément']));
        $this->assertSame($this->preparer, (int) $this->line()['users_id_preparer']);
        $this->assertNotSame('', $this->review($this->preparer));
        $this->assertNotSame('', $this->review($this->reviewer));
        $this->assertNotReviewed();

        $third = $this->createTestUser('Chloe', 'Auditrice');
        $this->addToTeam($third, AuditTeam::ROLE_AUDITOR);
        $this->assertSame('', $this->review($third));
    }

    public function testOnlyTheAuditTeamReviews(): void
    {
        $stranger = $this->createTestUser('Denis', 'Exterieur');
        $this->assertNotSame('', $this->review($stranger));
        $auditee = $this->createTestUser('Emma', 'Auditee');
        $this->addToTeam($auditee, AuditTeam::ROLE_AUDITEE);
        $this->assertNotSame('', $this->review($auditee));

        // Session ouverte sous l'identité du relecteur : refusée.
        $_SESSION['impersonator_id'] = $this->preparer;
        $this->assertNotSame('', $this->review($this->reviewer));
        unset($_SESSION['impersonator_id']);
        $this->assertNotReviewed();
    }

    public function testStalePageIsRefused(): void
    {
        $seen = $this->fingerprint();
        $this->actAs($this->preparer);
        $this->assertTrue($this->fill(['result' => ChecklistRules::RESULT_NC_MAJOR]));
        $this->actAs($this->reviewer);
        $this->assertNotSame('', AuditWorksheetReview::review($this->audit, $this->lineId, $seen));
        $this->assertNotSame('', AuditWorksheetReview::review($this->audit, $this->lineId, ''));
        $this->assertNotReviewed();
    }

    public function testReviewedWorksheetIsFrozenUntilReopenedWithAReason(): void
    {
        $this->actAs($this->preparer);
        $this->fill(['result' => ChecklistRules::RESULT_NC_MINOR, 'evidence' => 'Extrait fictif']);
        $this->assertNotNull(AuditChecklist::findingDraft($this->lineId));
        $this->assertSame('', $this->review($this->reviewer));

        $before = $this->line();
        $this->actAs($this->preparer);
        $this->assertTrue(AuditChecklist::isFrozen($this->audit, $this->lineId));
        $this->assertFalse($this->fill(['result' => ChecklistRules::RESULT_COMPLIANT]));
        $this->assertFalse(AuditChecklist::deleteLine($this->audit, $this->lineId));
        $this->assertNull(AuditChecklist::findingDraft($this->lineId));
        (new Nonconformity())->add([
            'title' => 'Constat fictif', 'plugin_grcmanager_audits_id' => $this->audit->getID(),
            '_grcmanager_checklistitem' => $this->lineId,
        ]);
        $this->assertSame($before, $this->line());

        $reopen = fn (mixed $reason): string
            => AuditWorksheetReview::reopen($this->audit, $this->lineId, $reason);
        foreach (['', '   ', 'court', ['tableau']] as $reason) {
            $this->assertNotSame('', $reopen($reason));
        }
        $this->actAs($this->createTestUser('Denis', 'Exterieur'));
        $this->assertNotSame('', $reopen('Motif donné hors de l\'équipe'));
        $this->assertSame($before, $this->line());

        $this->actAs($this->preparer);
        $this->assertSame('', $reopen('Preuve complémentaire reçue'));
        $this->assertNotReviewed();
        $trace = $this->logged(AuditWorksheetReview::ACTION_REOPEN, 'success');
        $this->assertCount(1, $trace);
        $details = json_decode((string) $trace[0]['details'], true);
        $this->assertSame('Preuve complémentaire reçue', $details['reason']);
        $this->assertSame($this->reviewer, $details['reviewer']);
        $this->assertSame($this->preparer, (int) $trace[0]['users_id']);

        // Rouverte : modifiable, mais son préparateur ne peut toujours pas la valider.
        $this->assertTrue($this->fill(['result' => ChecklistRules::RESULT_COMPLIANT]));
        $this->assertNotSame('', $this->review($this->preparer));
        $this->assertSame('', $this->review($this->reviewer));
    }

    public function testClosureWaitsForTheReviewsWhenTheOptionIsOn(): void
    {
        AuditWorksheetReview::setClosureNeedsReview(true);
        $close = ['id' => $this->audit->getID(), 'status' => 'completed'];
        $this->assertFalse(AuditWorksheetReview::allowsUpdate($this->audit, $close));
        $this->assertTrue(AuditWorksheetReview::allowsUpdate($this->audit, ['status' => 'cancelled']));
        $this->assertFalse($this->audit->update($close));
        $this->audit->getFromDB($this->audit->getID());
        $this->assertSame('in_progress', $this->audit->fields['status']);

        AuditWorksheetReview::setClosureNeedsReview(false);
        $this->assertTrue(AuditWorksheetReview::allowsUpdate($this->audit, $close));

        AuditWorksheetReview::setClosureNeedsReview(true);
        $this->assertSame('', $this->review($this->reviewer));
        $this->assertTrue(AuditWorksheetReview::allowsUpdate($this->audit, $close));
    }

    public function testMySpaceListsTheWorksheetsOfOthersOnly(): void
    {
        $sources = function (int $usersId): array {
            $this->actAs($usersId);

            return array_column(MySpaceProvider::items($usersId, date('Y-m-d')), 'source');
        };
        $this->assertSame([$this->audit->getID() => 1], AuditWorksheetReview::awaiting($this->reviewer));
        $this->assertContains('worksheet_review', $sources($this->reviewer));
        $this->assertNotContains('worksheet_review', $sources($this->preparer));
        $this->assertSame('', $this->review($this->reviewer));
        $this->assertNotContains('worksheet_review', $sources($this->reviewer));
    }

    public function testScreensReportAndPurge(): void
    {
        $tab = function (int $usersId): string {
            $this->actAs($usersId);
            ob_start();
            AuditChecklist::showForAudit($this->audit);

            return (string) ob_get_clean();
        };
        $button = 'grc-worksheet-fingerprint-' . $this->lineId;
        $this->assertStringNotContainsString($button, $tab($this->preparer), 'aucun bouton pour le préparateur');
        $this->assertStringContainsString($button, $tab($this->reviewer));

        $this->assertSame('', $this->review($this->reviewer));
        $html = $tab($this->preparer);
        $this->assertStringContainsString('grc-worksheet-reviewed', $html);
        $this->assertStringContainsString('grc-worksheet-reason-' . $this->lineId, $html);
        $this->assertStringNotContainsString('grc-checklist-edit-row', $html, 'feuille figée');
        $this->assertStringContainsString('Relecteur', Audit::renderReport($this->audit));

        $this->assertGreaterThan(0, countElementsInTable(AuditWorksheetTables::EVENTS, [
            'plugin_grcmanager_auditchecklistitems_id' => $this->lineId,
        ]));
        AuditChecklist::purgeAudit($this->audit->getID());
        $this->assertSame(0, countElementsInTable(AuditWorksheetTables::EVENTS, [
            'plugin_grcmanager_auditchecklistitems_id' => $this->lineId,
        ]));
    }

    public function testSettingsBlock(): void
    {
        AuditWorksheetReview::setClosureNeedsReview(true);
        $render = static fn (bool $canEdit): string => TemplateRenderer::getInstance()->render(
            AuditWorksheetBlock::template(),
            AuditWorksheetBlock::data() + ['csrf_token' => 'token', 'can_edit_config' => $canEdit]
        );
        $this->assertStringContainsString('checked', $render(true));
        $this->assertStringContainsString('name="save_audit_worksheet"', $render(true));
        $this->assertStringNotContainsString('name="save_audit_worksheet"', $render(false));
    }
}
