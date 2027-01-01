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

use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\EffectivenessBlock;
use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\NonconformityActionTables as Tables;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformityAction;
use GlpiPlugin\Grcmanager\NonconformityActionTab;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Capa\OverdueCapaService;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\TaskQuota;
use Log;
use ReflectionMethod;
use Search;

/**
 * Issue #2060 : plusieurs actions par non-conformité et vérification de leur efficacité. Données
 * fictives ; aucun texte traduit n'est comparé.
 */
final class NonconformityEffectivenessTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $actor = 0;
    private int $reviewer = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        unset($_SESSION['saveInput']);
        $this->actor = $this->createTestUser('Alice', 'Actrice2060');
        $this->reviewer = $this->createTestUser('Bruno', 'Verificateur2060');
        EffectivenessReview::setSeparationRequired(true);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function finding(array $fields = []): Nonconformity
    {
        $finding = new Nonconformity();
        $this->assertGreaterThan(0, (int) $finding->add($fields + [
            'title' => 'Constat fictif 2060', 'finding_type' => 'nonconformity', 'severity' => 'minor',
            'status' => 'open', 'entities_id' => 0, 'users_id' => $this->actor,
            'corrective_action' => 'Former une équipe fictive',
        ]));

        return $this->reload($finding);
    }

    private function reload(Nonconformity $finding): Nonconformity
    {
        $this->assertTrue($finding->getFromDB($finding->getID()));

        return $finding;
    }

    /** @return list<array<string, mixed>> */
    private function actions(Nonconformity $finding): array
    {
        return NonconformityAction::forFinding((int) $finding->getID());
    }

    private function finishActions(Nonconformity $finding): void
    {
        foreach ($this->actions($finding) as $action) {
            $this->assertSame('', NonconformityAction::save($finding, ['action_status' => 'done'], $action));
        }
    }

    /** @param array<string, mixed> $input */
    private function record(Nonconformity $finding, array $input = []): string
    {
        return EffectivenessReview::record($this->reload($finding), $input + [
            'result' => 'effective', 'users_id_reviewer' => $this->reviewer, 'comment' => 'Aucun nouveau cas fictif',
            'mark_verified' => '1',
        ]);
    }

    private function verified(): Nonconformity
    {
        $finding = $this->finding();
        $this->finishActions($finding);
        $this->assertSame('', $this->record($finding));

        return $this->reload($finding);
    }

    public function testEachTextBecomesAnActionAndFollowsItBothWays(): void
    {
        $finding = $this->finding(['correction' => 'Isoler le poste fictif', 'due_date' => '2031-04-01']);
        $actions = array_column($this->actions($finding), null, 'source_field');
        $this->assertSame(['correction', 'corrective_action'], array_keys($actions));
        $this->assertSame('correction', $actions['correction']['action_type']);
        $this->assertSame($this->actor, (int) $actions['corrective_action']['users_id']);
        $this->assertSame('2031-04-01', $actions['corrective_action']['due_date']);

        // Le texte change : son action aussi, sans doublon.
        $this->assertTrue($finding->update([
            'id' => $finding->getID(), 'corrective_action' => 'Former deux équipes', 'preventive_action' => 'Afficher',
        ]));
        $actions = array_column($this->actions($finding), null, 'source_field');
        $this->assertCount(3, $actions);
        $this->assertSame('Former deux équipes', $actions['corrective_action']['description']);

        // L'action change : le texte aussi. Une deuxième action du même type ne le touche pas.
        $this->assertSame('', NonconformityAction::save(
            $finding,
            ['description' => 'Former trois équipes'],
            $actions['corrective_action']
        ));
        $this->assertSame('', NonconformityAction::save(
            $finding,
            ['description' => 'Changer la procédure', 'action_type' => 'corrective']
        ));
        $this->assertSame('Former trois équipes', $this->reload($finding)->fields['corrective_action']);
        $this->assertCount(4, $this->actions($finding));

        // Un texte vidé ne supprime pas l'action suivie ; une action supprimée laisse le texte.
        $this->assertTrue($finding->update(['id' => $finding->getID(), 'preventive_action' => '']));
        $this->assertCount(4, $this->actions($finding));
        $this->assertSame('', NonconformityAction::delete($this->reload($finding), $actions['correction']));
        $this->assertSame('Isoler le poste fictif', $this->reload($finding)->fields['correction']);
    }

    public function testAnActionAddedFirstFillsTheEmptyText(): void
    {
        $finding = $this->finding(['corrective_action' => '']);
        $this->assertSame([], $this->actions($finding));
        $this->assertNotSame('', NonconformityAction::save($finding, ['description' => '  ']));
        $this->assertNotSame('', NonconformityAction::save($finding, ['description' => 'X', 'due_date' => '2031-13-45']));
        $this->assertSame([], $this->actions($finding), 'Refus : rien d\'enregistré.');
        $this->assertSame('', NonconformityAction::save($finding, [
            'description' => 'Revoir le contrat fictif', 'action_type' => 'bogus', 'action_status' => 'bogus',
        ]));
        $this->assertSame('Revoir le contrat fictif', $this->reload($finding)->fields['corrective_action']);
        $action = $this->actions($finding)[0];
        $this->assertSame(['corrective', 'planned'], [$action['action_type'], $action['action_status']]);
    }

    public function testEvidenceMustBeADocumentOfTheFinding(): void
    {
        $finding = $this->finding();
        $action = $this->actions($finding)[0];
        $linked = (int) (new Document())->add(['name' => 'Preuve fictive 2060', 'entities_id' => 0]);
        $other = (int) (new Document())->add(['name' => 'Document étranger 2060', 'entities_id' => 0]);
        (new Document_Item())->add([
            'documents_id' => $linked, 'itemtype' => Nonconformity::class, 'items_id' => $finding->getID(),
        ]);
        $this->assertSame([$linked], array_keys(NonconformityAction::documentChoices($finding)));
        $this->assertNotSame('', NonconformityAction::save($finding, ['documents_id' => $other], $action));
        $this->assertSame('', NonconformityAction::save($finding, ['documents_id' => $linked], $action));
        $this->assertSame($linked, (int) $this->actions($finding)[0]['documents_id']);
        $row = NonconformityAction::decorate($this->actions($finding), true, $this->today())[0];
        $this->assertStringContainsString((string) $linked, $row['document']['url']);
    }

    public function testVerifiedIsRefusedOnEveryPathWithoutAnEffectiveReview(): void
    {
        $finding = $this->finding();
        $id = (int) $finding->getID();
        $this->assertFalse((new Nonconformity())->add([
            'title' => 'Créée vérifiée', 'status' => 'verified', 'corrective_action' => 'X', 'entities_id' => 0,
        ]), 'Création directe.');
        $this->assertFalse($finding->update(['id' => $id, 'status' => 'verified']), 'Formulaire et API.');
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);

        $this->assertSame('open', $this->reload($finding)->fields['status']);

        // La clôture reste possible ; une date de vérification envoyée est ignorée.
        $this->assertTrue($finding->update([
            'id' => $id, 'status' => 'closed', 'closure_verification_date' => '2030-01-01',
        ]));
        $this->assertNull($this->reload($finding)->fields['closure_verification_date']);
        $this->assertFalse($finding->update(['id' => $id, 'status' => 'verified']), 'Depuis « Clôturée ».');
        $this->assertSame('closed', $this->reload($finding)->fields['status']);
    }

    public function testACompleteReviewVerifiesTheFinding(): void
    {
        $finding = $this->finding();
        $this->assertNotSame('', $this->record($finding), 'Action pas terminée.');
        $this->finishActions($finding);
        $this->assertNotSame('', $this->record($finding, ['comment' => ' ']));
        $this->assertNotSame('', $this->record($finding, ['users_id_reviewer' => '0']));
        $this->assertNotSame('', $this->record($finding, ['result' => '']));
        $this->assertNotSame('', $this->record($finding, ['review_date' => $this->today('+2 days')]));
        $this->assertSame([], EffectivenessReview::concluded((int) $finding->getID()), 'Refus : rien.');

        $this->assertSame('', $this->record($finding, ['review_date' => $this->today('-3 days')]));
        $fields = $this->reload($finding)->fields;
        $this->assertSame('verified', $fields['status']);
        $this->assertSame($this->today('-3 days'), $fields['closure_verification_date']);

        // Fiche vérifiée : ses actions ne changent plus, le reste de la fiche si.
        $this->assertNotSame('', NonconformityAction::save($finding, ['description' => 'Encore une']));
        $this->assertNotSame('', NonconformityAction::delete($finding, $this->actions($finding)[0]));
        $this->assertTrue($finding->update(['id' => $finding->getID(), 'title' => 'Titre fictif corrigé']));
        $this->assertSame('verified', $this->reload($finding)->fields['status']);
    }

    public function testAReviewWithoutTheBoxLetsTheStatusBeChangedLater(): void
    {
        $finding = $this->finding();
        $this->finishActions($finding);
        $this->assertSame('', $this->record($finding, ['mark_verified' => '']));
        $this->assertSame('open', $this->reload($finding)->fields['status']);
        $this->assertTrue($finding->update(['id' => $finding->getID(), 'status' => 'verified']));
        $this->assertSame($this->today(), $this->reload($finding)->fields['closure_verification_date']);
    }

    public function testNotEffectiveReopensTheFindingAndKeepsTheHistory(): void
    {
        $finding = $this->verified();
        $id = (int) $finding->getID();
        $this->assertSame('', $this->record($finding, ['result' => 'ineffective', 'comment' => 'Revenu en mai']));
        $fields = $this->reload($finding)->fields;
        $this->assertSame('open', $fields['status']);
        $this->assertNull($fields['closure_verification_date']);

        $history = EffectivenessReview::concluded($id);
        $this->assertSame(['ineffective', 'effective'], array_column($history, 'result'));
        $this->assertSame('Aucun nouveau cas fictif', $history[1]['comment']);
        $this->assertFalse($finding->update(['id' => $id, 'status' => 'verified']), 'Nouvelle vérification exigée.');

        $this->assertSame('', NonconformityAction::save($finding, ['description' => 'Deuxième essai fictif']));
        $this->finishActions($finding);
        $this->assertSame('', $this->record($finding));
        $this->assertSame('verified', $this->reload($finding)->fields['status']);
        $this->assertCount(3, EffectivenessReview::concluded($id));
        $this->assertGreaterThan(3, countElementsInTable(Log::getTable(), [
            'itemtype' => Nonconformity::class, 'items_id' => $id,
            'linked_action' => Log::HISTORY_LOG_SIMPLE_MESSAGE,
        ]));
    }

    public function testReopeningByHandAlsoAsksForANewReview(): void
    {
        $finding = $this->verified();
        $id = (int) $finding->getID();
        $this->assertTrue($finding->update(['id' => $id, 'status' => 'in_progress']));
        $this->assertSame([1], array_map('intval', array_column(
            EffectivenessReview::concluded($id),
            'is_superseded'
        )));
        $this->assertFalse($finding->update(['id' => $id, 'status' => 'verified']));
    }

    public function testTheOwnerOfAnActionCannotCheckAloneUnlessTheRuleIsOff(): void
    {
        $finding = $this->finding();
        $this->finishActions($finding);
        $own = ['users_id_reviewer' => $this->actor];
        $plan = ['planned_date' => '2031-06-01', 'criterion' => 'Aucun cas'];
        $this->assertNotSame('', EffectivenessReview::plan($finding, $plan + $own));
        $this->assertNotSame('', $this->record($finding, $own));
        // Le responsable qui enregistre le résultat au nom d'un autre : refusé aussi.
        $_SESSION['glpiID'] = $this->actor;
        $this->assertNotSame('', $this->record($finding));

        EffectivenessReview::setSeparationRequired(false);
        $this->assertSame('', EffectivenessReview::plan($finding, $plan + $own));
        $this->assertSame('', $this->record($finding, $own));
        $data = NonconformityActionTab::data($this->reload($finding));
        $this->assertTrue($data['history'][0]['own'], 'La page le montre.');

        // La règle revient : la fiche déjà vérifiée le reste.
        EffectivenessReview::setSeparationRequired(true);
        $this->assertTrue($finding->update(['id' => $finding->getID(), 'title' => 'Autre titre fictif']));
        $this->assertSame('verified', $this->reload($finding)->fields['status']);
    }

    public function testAPlannedReviewIsChangedThenConcludedOnce(): void
    {
        $finding = $this->finding();
        $id = (int) $finding->getID();
        $this->assertNotSame('', EffectivenessReview::plan($finding, ['criterion' => 'X']));
        $this->assertNotSame('', EffectivenessReview::plan($finding, ['planned_date' => '2031-06-01']));
        foreach (['2031-06-01', '2031-07-01'] as $date) {
            $this->assertSame('', EffectivenessReview::plan($finding, [
                'planned_date' => $date, 'criterion' => 'Aucun cas', 'users_id_reviewer' => $this->reviewer,
            ]));
        }
        $this->assertSame('2031-07-01', EffectivenessReview::planned($id)['planned_date'] ?? null);
        $this->assertSame(1, countElementsInTable(EffectivenessReview::TABLE, [EffectivenessReview::FK => $id]));
        $this->finishActions($finding);
        $this->assertSame('', $this->record($finding));
        $this->assertNull(EffectivenessReview::planned($id));
        $this->assertSame('Aucun cas', EffectivenessReview::concluded($id)[0]['criterion']);
    }

    public function testTextsAreTakenOverOnceWithoutLoss(): void
    {
        global $DB;

        $finding = $this->finding(['correction' => 'Isoler', 'preventive_action' => 'Afficher', 'status' => 'closed']);
        $id = (int) $finding->getID();
        // Fiche d'avant la mise à jour : vérifiée, sans action ni vérification.
        $DB->update(Nonconformity::getTable(), [
            'status' => 'verified', 'closure_verification_date' => '2030-02-03',
        ], ['id' => $id]);
        NonconformityAction::forget($id);
        $this->assertSame([], $this->actions($finding));

        Tables::takeOverTexts();
        $this->assertSame(0, Tables::takeOverTexts(), 'Rejouée : rien de plus.');
        $actions = $this->actions($finding);
        $this->assertSame(
            ['Isoler', 'Former une équipe fictive', 'Afficher'],
            array_column($actions, 'description')
        );
        $this->assertSame(['done'], array_values(array_unique(array_column($actions, 'action_status'))));
        $fields = $this->reload($finding)->fields;
        $this->assertSame(['Isoler', 'verified', '2030-02-03'], [
            $fields['correction'], $fields['status'], $fields['closure_verification_date'],
        ]);
        // Toujours modifiable sans perdre son statut ; l'onglet dit que la vérification est ancienne.
        $this->assertTrue($finding->update(['id' => $id, 'severity' => 'major', 'status' => 'verified']));
        $this->assertSame('verified', $this->reload($finding)->fields['status']);
        $this->assertTrue(NonconformityActionTab::data($finding)['old_verified']);

        // Action supprimée après la reprise : une nouvelle installation du plugin ne la recrée pas.
        $DB->delete(Tables::ACTIONS, [Tables::FK => $id]);
        Tables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertSame([], $this->actions($finding));
        $this->assertTrue(EffectivenessReview::separationRequired(), 'Réglage gardé.');
    }

    public function testPurgeRemovesActionsAndReviews(): void
    {
        $finding = $this->verified();
        $id = (int) $finding->getID();
        $this->assertTrue($finding->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::ACTIONS, [Tables::FK => $id]));
        $this->assertSame(0, countElementsInTable(Tables::REVIEWS, [Tables::FK => $id]));
    }

    public function testMySpaceListsOnlyWhatWaitsForThePerson(): void
    {
        EffectivenessReview::setSeparationRequired(false);
        $finding = $this->finding(['due_date' => $this->today('+5 days')]);
        $add = fn (Nonconformity $to, string $text, int $user, string $status = 'planned'): string =>
            NonconformityAction::save($to, [
                'description' => $text, 'users_id' => $user, 'action_status' => $status,
                'due_date' => $this->today('+3 days'),
            ]);
        $this->assertSame('', $add($finding, 'A faire par moi', $this->reviewer));
        $this->assertSame('', $add($finding, 'Déjà faite', $this->reviewer, 'done'));
        $this->assertSame('', $add($finding, 'Pour une autre personne', $this->actor));
        $closed = $this->finding(['title' => 'Close fictive']);
        $this->assertSame('', $add($closed, 'Action d\'une fiche close', $this->reviewer));
        $this->assertTrue($closed->update(['id' => $closed->getID(), 'status' => 'closed']));
        $this->assertSame('', EffectivenessReview::plan($closed, [
            'planned_date' => $this->today('+200 days'), 'criterion' => 'Aucun cas',
            'users_id_reviewer' => $this->reviewer,
        ]));
        $elsewhere = $this->finding(['title' => 'Autre entité', 'entities_id' => $this->createTestEntity(0, 'E2060')]);
        $this->assertSame('', $add($elsewhere, 'Action d\'une autre entité', $this->reviewer));
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);

        $mine = static fn (int $user): array => array_values(array_filter(
            MySpaceProvider::items($user, date('Y-m-d')),
            static fn (array $i): bool => in_array($i['source'], ['nonconformity_action', 'effectiveness_review'], true)
        ));
        $items = $mine($this->reviewer);
        $names = array_column($items, 'name');
        sort($names);
        $this->assertSame(['A faire par moi', 'Close fictive'], $names);
        // L'action née du texte répète la fiche, déjà dans la liste de son responsable.
        $this->assertSame(['Pour une autre personne'], array_column($mine($this->actor), 'name'));

        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;
        $this->assertSame([], $mine($this->reviewer), 'Sans droit de lecture : rien.');
    }

    public function testLateActionsAndReviewsAreRemindedOnce(): void
    {
        global $CFG_GLPI, $DB;

        EffectivenessReview::setSeparationRequired(false);
        $saved = array_intersect_key($CFG_GLPI, ['use_notifications' => 1, 'notifications_mailing' => 1]);
        $CFG_GLPI['use_notifications'] = $CFG_GLPI['notifications_mailing'] = 1;
        try {
            // Plus rien d'autre à rappeler dans la base de test.
            $DB->update(Tables::ACTIONS, ['reminder_date' => $this->today()], [1]);
            $DB->update(Tables::REVIEWS, ['reminder_date' => $this->today()], [1]);
            $finding = $this->finding();
            $late = ['due_date' => $this->today('-2 days'), 'users_id' => $this->reviewer];
            $this->assertSame('', NonconformityAction::save($finding, ['description' => 'En retard'] + $late));
            $this->assertSame('', NonconformityAction::save($finding, ['description' => 'Aussi en retard'] + $late));
            $this->assertSame('', NonconformityAction::save(
                $finding,
                ['description' => 'Faite', 'action_status' => 'done'] + $late
            ));
            $closed = $this->finding(['status' => 'closed']);
            $this->assertSame('', NonconformityAction::save($closed, ['description' => 'Fiche close'] + $late));
            $this->assertSame('', EffectivenessReview::plan($closed, [
                'planned_date' => $this->today(), 'criterion' => 'Aucun cas', 'users_id_reviewer' => $this->reviewer,
            ]));

            $none = new TaskQuota(0);
            $this->assertSame(0, (new OverdueCapaService())->notifyActions($none));
            $this->assertSame(2, $none->postponed(), 'Plafond atteint : reporté, pas perdu.');
            $this->assertSame(2, (new OverdueCapaService())->notifyActions(new TaskQuota()), 'Un message par fiche.');
            $this->assertSame(0, (new OverdueCapaService())->notifyActions(new TaskQuota()), 'Une seule fois.');
            $this->assertSame('Constat fictif 2060', $this->reload($finding)->fields['title']);
            $this->assertSame($this->actor, (int) $finding->fields['users_id'], 'La fiche ne change pas.');

            // Nouvelle échéance dépassée : nouveau rappel.
            $action = array_column($this->actions($finding), null, 'description')['En retard'];
            $this->assertSame('', NonconformityAction::save(
                $finding,
                ['due_date' => $this->today('-1 day')],
                $action
            ));
            $this->assertSame(1, (new OverdueCapaService())->notifyActions(new TaskQuota()));

            // Fiche en retard du même responsable : déjà rappelée chaque jour.
            $this->finding(['due_date' => $this->today('-1 day')]);
            $this->assertSame(0, (new OverdueCapaService())->notifyActions(new TaskQuota()));
        } finally {
            $CFG_GLPI = array_merge($CFG_GLPI, $saved);
        }
    }

    public function testReportsCountTheActionsJudgedNotEffective(): void
    {
        $start = $this->today('-20 days');
        $before = EffectivenessReview::countIneffective($start, $this->today());
        $report = static fn (): int => GapStockReport::report(GapStockReport::filters([]))['summary']['ineffective'];
        $inReport = $report();
        $finding = $this->finding(['title' => 'Constat jugé non efficace']);
        $this->assertSame('', $this->record($finding, ['result' => 'ineffective']));
        $this->assertSame('', $this->record($finding, [
            'result' => 'ineffective', 'review_date' => $this->today('-30 days'),
        ]));
        $elsewhere = $this->finding(['entities_id' => $this->createTestEntity(0, 'F2060')]);
        $this->assertSame('', $this->record($elsewhere, ['result' => 'ineffective']));
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);

        $this->assertSame($before + 1, EffectivenessReview::countIneffective($start, $this->today()));
        $this->assertSame($inReport + 2, $report());
        $csv = GapStockReport::csvRows(GapStockReport::filters([]));
        $line = array_values(array_filter($csv, static fn (array $l): bool => $l[2] === 'Constat jugé non efficace'));
        $this->assertSame('2', end($line[0]));
        $this->assertSame(count($csv[0]), count($line[0]));
        $section = (new ReflectionMethod(ManagementReviewDossier::class, 'nonconformities'))
            ->invoke(null, $start, $this->today());
        $this->assertSame($before + 1, $section['ineffective']);
    }

    public function testTabShowsWhatThePersonMayDo(): void
    {
        $finding = $this->finding(['corrective_action' => '<b>Action fictive</b>']);
        $render = function () use ($finding): string {
            ob_start();
            NonconformityActionTab::displayTabContentForItem($finding);

            return (string) ob_get_clean();
        };
        $html = $render();
        foreach (['save_action', 'delete_action', 'save_plan', 'save_result'] as $button) {
            $this->assertStringContainsString('name="' . $button . '"', $html);
        }
        $this->assertStringNotContainsString('<b>Action fictive</b>', $html);

        $this->finishActions($finding);
        $this->assertSame('', $this->record($finding));
        $this->reload($finding);
        $html = $render();
        $this->assertStringNotContainsString('name="save_action"', $html, 'Vérifiée : actions figées.');
        $this->assertStringContainsString('grc-nc-review-history', $html);

        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = READ;
        $html = $render();
        $this->assertStringContainsString('grc-nc-review-history', $html);
        $this->assertStringNotContainsString('<form', $html, 'Lecteur : aucun formulaire.');
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;
        $this->assertSame('', $render());
        $this->assertSame('', (new NonconformityActionTab())->getTabNameForItem(new Nonconformity()));
    }

    public function testRefusedInputIsKept(): void
    {
        $finding = $this->finding();
        $id = (int) $finding->getID();
        NonconformityActionTab::keep(NonconformityActionTab::FORM_RESULT, $id, [
            'comment' => 'Saisie fictive à garder', 'result' => 'effective', 'liste' => ['x'],
        ]);
        $other = $this->finding();
        $this->assertSame('', NonconformityActionTab::data($other)['outcome']['comment'], 'Pas sur une autre fiche.');
        $outcome = NonconformityActionTab::data($finding)['outcome'];
        $this->assertSame(['Saisie fictive à garder', ''], [$outcome['comment'], $outcome['mark_verified']]);
        $this->assertSame('', NonconformityActionTab::data($finding)['outcome']['comment'], 'Une seule fois.');

        // Fiche : le statut refusé et le reste de la saisie reviennent dans le formulaire.
        $_SESSION['saveInput'][Nonconformity::class] = [
            'id' => $id, 'title' => 'Titre saisi puis refusé', 'status' => 'verified',
        ];
        ob_start();
        $other->showForm($other->getID());
        $this->assertStringNotContainsString('Titre saisi puis refusé', (string) ob_get_clean());
        $_SESSION['saveInput'][Nonconformity::class] = [
            'id' => $id, 'title' => 'Titre saisi puis refusé', 'status' => 'verified',
        ];
        ob_start();
        $finding->showForm($id);
        $this->assertStringContainsString('Titre saisi puis refusé', (string) ob_get_clean());
        $this->assertSame('Constat fictif 2060', $this->reload($finding)->fields['title']);
    }

    public function testRegisterSearchFindsFindingsByTheirActionsAndReviews(): void
    {
        $finding = $this->finding(['title' => 'Recherche fictive 2060']);
        $other = $this->finding(['title' => 'Hors recherche 2060', 'users_id' => $this->reviewer]);
        $this->assertSame('', $this->record($finding, ['result' => 'ineffective']));
        $search = static function (int $option, string $value): array {
            $data = Search::getDatas(Nonconformity::class, [
                'criteria' => [['field' => $option, 'searchtype' => 'equals', 'value' => $value]],
                'reset' => 'reset', 'list_limit' => 500, 'start' => 0,
            ], [40, 41, 42, 43, 44, 45]);

            return array_map('intval', array_column($data['data']['rows'] ?? [], 'id'));
        };
        foreach ([40 => $this->actor, 43 => $this->reviewer, 45 => 'ineffective'] as $option => $value) {
            $ids = $search($option, (string) $value);
            $this->assertContains((int) $finding->getID(), $ids, "Option $option");
            $this->assertNotContains((int) $other->getID(), $ids, "Option $option");
        }
        $this->assertContains((int) $finding->getID(), $search(42, 'planned'));
        $this->assertNotSame('', Nonconformity::getSpecificValueToDisplay('result', ['result' => 'ineffective']));
        $this->assertSame('', Nonconformity::getSpecificValueToDisplay('result', ['result' => '']));
        $this->assertNotSame('', Nonconformity::getSpecificValueToDisplay('action_status', 'done'));
        foreach (['result', 'action_status'] as $field) {
            $select = Nonconformity::getSpecificValueToSelect($field, 'f', '', ['display' => false]);
            $this->assertStringContainsString('<select', (string) $select);
        }
    }

    public function testSettingBlock(): void
    {
        $render = static fn (bool $canEdit): string => TemplateRenderer::getInstance()->render(
            EffectivenessBlock::template(),
            EffectivenessBlock::data() + ['csrf_token' => 'token', 'can_edit_config' => $canEdit]
        );
        $this->assertStringContainsString('name="save_effectiveness"', $render(true));
        $this->assertMatchesRegularExpression('/value="1"[^>]* checked/', $render(true));
        EffectivenessReview::setSeparationRequired(false);
        $this->assertStringNotContainsString(' checked', $render(true));
        $this->assertStringNotContainsString('name="save_effectiveness"', $render(false));
        $this->assertFalse(EffectivenessBlock::handle(), 'Autre formulaire de la page.');
        foreach ([...Rules::RESULTS] as $result) {
            $this->assertArrayHasKey($result, EffectivenessReview::results());
        }
    }
}
