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

use GlpiPlugin\Grcmanager\Install\ResponsibilityVersionTables;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Responsibility\ResponsibilityRules as Roles;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Profile_User;

/**
 * Issue #1415 : approbation de la matrice des responsabilités par la direction, historique des
 * révisions, revue annuelle, export tableur et revue de direction, sur une matrice fictive.
 */
final class ResponsibilityVersionTest extends GrcmanagerIntegrationTestCase
{
    private function member(string $firstname): int
    {
        $id = $this->createTestUser($firstname, 'Exemple');
        (new Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1]);

        return $id;
    }

    private function activity(string $name): ResponsibilityActivity
    {
        $activity = new ResponsibilityActivity();
        $id = (int) $activity->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);
        $activity->getFromDB($id);

        return $activity;
    }

    private function assign(ResponsibilityActivity $activity, string $role, int $userId): void
    {
        $activity->update(['id' => $activity->getID(), '_add_role' => $role, '_add_users_id' => $userId]);
    }

    public function testApprovalHistoryAndReview(): void
    {
        global $DB;

        $director = $this->member('Diane');
        $alice = $this->member('Alice');
        $backups = $this->activity('PHPUnit sauvegardes Exemple');
        $this->assign($backups, Roles::ROLE_ACCOUNTABLE, $alice);

        // Sans motif, sans approbateur ou en s'approuvant soi-même : rien n'est créé.
        $this->assertSame(0, ResponsibilityVersion::requestApproval([$director], '', '', null));
        $this->assertSame(0, ResponsibilityVersion::requestApproval([], 'Revue annuelle', '', null));
        $this->assertSame(0, ResponsibilityVersion::requestApproval([2], 'Revue annuelle', '', null));

        $first = ResponsibilityVersion::requestApproval([$director], 'Première approbation', '', '2000-01-01');
        $this->assertGreaterThan(0, $first);
        $version = new ResponsibilityVersion();
        $this->assertTrue($version->getFromDB($first));
        $this->assertSame(Approval::VERSION_PENDING, $version->fields['status']);
        // Date passée refusée : un an par défaut.
        $this->assertSame(Rules::nextReviewDate(date('Y-m-d')), (string) $version->fields['date_next_review']);
        $snapshot = ResponsibilityVersion::decode($version->fields, 'snapshot');
        $this->assertNotEmpty($snapshot['activities']);

        // L'approbateur voit sa tâche ; un autre ne peut pas répondre à sa place.
        $this->assertContains(
            'responsibility_approval',
            array_column(MySpaceProvider::items($director, date('Y-m-d')), 'source')
        );
        $this->assertFalse(ResponsibilityVersion::answer($first, $alice, true, ''));
        $this->assertTrue(ResponsibilityVersion::answer($first, $director, true, 'Validé en comité'));
        $this->assertFalse(ResponsibilityVersion::answer($first, $director, true, ''));
        $version->getFromDB($first);
        $this->assertSame(Approval::VERSION_APPROVED, $version->fields['status']);

        $status = ResponsibilityVersion::status();
        $this->assertSame('up_to_date', $status['state']);
        $this->assertSame(Rules::REVIEW_OK, $status['review_state']);
        $this->assertSame(0, $status['change_count']);

        // Une affectation ajoutée : la matrice a changé, la revue est proposée, les changements listés.
        $logs = $this->activity('PHPUnit revue des journaux Exemple');
        $this->assign($logs, Roles::ROLE_RESPONSIBLE, $alice);
        $status = ResponsibilityVersion::status();
        $this->assertSame('changed', $status['state']);
        $this->assertTrue($status['proposed']);
        $this->assertSame(2, $status['change_count']);

        $second = ResponsibilityVersion::requestApproval([$director], 'Nouvelle activité', 'Merci', null);
        $this->assertGreaterThan($first, $second);
        $history = ResponsibilityVersion::history();
        $this->assertSame($second, $history[0]['id']);
        $this->assertSame('Nouvelle activité', $history[0]['reason']);
        $this->assertSame(2, $history[0]['change_count']);
        $this->assertSame([true, true], array_column($history[0]['changes'], 'added'));

        // Un refus suffit ; une nouvelle révision rend obsolète celle qui attendait.
        $third = ResponsibilityVersion::requestApproval([$director], 'Correction', '', null);
        $version->getFromDB($second);
        $this->assertSame(Approval::VERSION_OBSOLETE, $version->fields['status']);
        $this->assertTrue(ResponsibilityVersion::answer($third, $director, false, 'Approbateur manquant'));
        $version->getFromDB($third);
        $this->assertSame(Approval::VERSION_REJECTED, $version->fields['status']);
        // La dernière version approuvée reste la première.
        $this->assertSame($first, (int) ResponsibilityVersion::latest(Approval::VERSION_APPROVED)['id']);

        // Revue annuelle dépassée : tâche de l'auteur de la version approuvée.
        $DB->update(ResponsibilityVersionTables::VERSIONS, ['date_next_review' => '2001-01-01'], ['id' => $first]);
        $this->assertSame(Rules::REVIEW_OVERDUE, ResponsibilityVersion::status()['review_state']);
        $due = ResponsibilityVersion::reviewsDueFor(2, date('Y-m-d'));
        $this->assertSame([$first], array_column($due, 'id'));
        $this->assertSame([], ResponsibilityVersion::reviewsDueFor($director, date('Y-m-d')));

        // PDF figé : rendu depuis la copie, même après un changement de la matrice.
        $version->getFromDB($first);
        $html = ResponsibilityVersion::renderPdf($version->fields);
        $this->assertStringContainsString('PHPUnit sauvegardes Exemple', $html);
        $this->assertStringNotContainsString('PHPUnit revue des journaux Exemple', $html);
        $this->assertStringContainsString((string) $version->fields['fingerprint'], $html);
        $this->assertTrue(ResponsibilityVersion::canReadVersion($version->fields, 2));

        // Revue de direction : section de la matrice.
        $summary = ResponsibilityVersion::managementReviewSummary();
        $this->assertNotNull($summary);
        $this->assertSame((int) $version->fields['version'], $summary['approved']['version'] ?? null);
        $this->assertSame(Rules::REVIEW_OVERDUE, $summary['review_state']);
    }

    public function testCsvExportNeutralisesFormulas(): void
    {
        $alice = $this->member('Alice');
        $activity = $this->activity('=HYPERLINK("http://example.invalid") PHPUnit Exemple');
        $this->assign($activity, Roles::ROLE_RESPONSIBLE, $alice);

        $csv = ResponsibilityActivity::renderCsv();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://example.invalid\"\") PHPUnit Exemple\"", $csv);
        $this->assertStringNotContainsString("\n=HYPERLINK", $csv);
    }

    public function testManagementReviewDossierHasAResponsibilitySection(): void
    {
        $review = new ManagementReview();
        $id = (int) $review->add([
            'title' => 'PHPUnit revue Exemple', 'entities_id' => 0, 'review_date' => date('Y-m-d'),
        ]);
        $this->assertGreaterThan(0, $id);
        $review->getFromDB($id);
        $keys = array_column(
            ManagementReviewDossier::collect($review, date('Y-m-d', strtotime('-1 year')), date('Y-m-d'))['sections'],
            'included',
            'key'
        );
        $this->assertTrue($keys['responsibilities'] ?? false);
    }
}
