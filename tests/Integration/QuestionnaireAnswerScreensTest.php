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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules as Rules;

/**
 * Issue #1513 (couverture) : écrans de la bibliothèque de réponses (#544). Onglet des versions,
 * badges, bibliothèque limitée aux entités de la session, fiche, encadré de la page et boutons de
 * navigation. Aucune assertion sur un libellé traduit : seuls les codes saisis et les classes sont comparés.
 */
final class QuestionnaireAnswerScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactive_entity'] = 0;
        $this->north = $this->createTestEntity(0, 'PHPU-1513-QA-NORTH');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-QA-SOUTH');
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function answer(string $name, int $entityId, array $fields = []): int
    {
        $id = (int) (new QuestionnaireAnswer())->add($fields + [
            'name' => $name, 'answer' => $name . '-TXT-1', 'entities_id' => $entityId,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function restrictTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testTheVersionsTabShowsEveryVersionInsideTheSessionOnly(): void
    {
        $id = $this->answer('PHPU-1513-QA-N1', $this->north);
        $answer = new QuestionnaireAnswer();
        $this->assertTrue($answer->update(['id' => $id, 'answer' => 'PHPU-1513-QA-N1-TXT-2']));
        $this->assertTrue($answer->getFromDB($id));
        $this->assertSame(2, (int) $answer->fields['version']);

        $tabs = $answer->defineTabs();
        $this->assertArrayHasKey(QuestionnaireAnswer::class . '$1', $tabs);
        $this->assertNotSame('', (string) $answer->getTabNameForItem($answer));
        $this->assertSame('', (string) (new QuestionnaireAnswer())->getTabNameForItem(new QuestionnaireAnswer()));

        ob_start();
        $this->assertTrue(QuestionnaireAnswer::displayTabContentForItem($answer));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-QA-N1-TXT-2', $html, 'Version en cours.');
        $this->assertStringContainsString('PHPU-1513-QA-N1-TXT-1', $html, 'Version archivée.');

        // Fiche d'une autre entité que celle de la session : onglet fermé, rien d'affiché.
        $this->restrictTo($this->south);
        ob_start();
        $this->assertFalse(QuestionnaireAnswer::displayTabContentForItem($answer));
        $this->assertSame('', (string) ob_get_clean());
        $this->assertFalse(QuestionnaireAnswer::displayTabContentForItem(new QuestionnaireAnswer()));
    }

    public function testBadgesFallBackOnTheNeutralState(): void
    {
        $this->assertSame('bg-green-lt', QuestionnaireAnswer::statusBadge(Rules::STATUS_VALIDATED)['class']);
        $this->assertSame('bg-secondary-lt', QuestionnaireAnswer::statusBadge(Rules::STATUS_RETIRED)['class']);
        $unknownStatus = QuestionnaireAnswer::statusBadge('x<script>');
        $this->assertSame('bg-blue-lt', $unknownStatus['class'], 'État inconnu : brouillon.');
        $this->assertCount(3, QuestionnaireAnswer::statusLabels());

        $this->assertSame('bg-red-lt', QuestionnaireAnswer::evidenceBadge(EvidenceValidity::STATUS_EXPIRED)['class']);
        $expiring = QuestionnaireAnswer::evidenceBadge(EvidenceValidity::STATUS_EXPIRING);
        $this->assertSame('bg-orange-lt', $expiring['class']);
        $this->assertSame('bg-green-lt', QuestionnaireAnswer::evidenceBadge(EvidenceValidity::STATUS_VALID)['class']);
        $unknown = QuestionnaireAnswer::evidenceBadge('PHPU-1513');
        $this->assertSame(EvidenceValidity::STATUS_NONE, $unknown['key']);
        $this->assertSame('bg-secondary-lt', $unknown['class']);

        $this->assertSame(
            ApprovedApplicationRules::REVIEW_OVERDUE,
            QuestionnaireAnswer::reviewBadge(ApprovedApplicationRules::REVIEW_OVERDUE)['key']
        );
        $this->assertSame(ApprovedApplicationRules::REVIEW_NONE, QuestionnaireAnswer::reviewBadge('PHPU-1513')['key']);
    }

    public function testTheLibraryOnlyListsAnswersOfTheSessionEntities(): void
    {
        $validated = $this->answer('PHPU-1513-QA-N2', $this->north, ['status' => Rules::STATUS_VALIDATED]);
        $draft = $this->answer('PHPU-1513-QA-S1', $this->south);

        $all = array_map('intval', array_column(QuestionnaireAnswer::library(), 'id'));
        $this->assertContains($validated, $all);
        $this->assertContains($draft, $all);
        $onlyValidated = array_map('intval', array_column(QuestionnaireAnswer::library(null, true), 'id'));
        $this->assertContains($validated, $onlyValidated);
        $this->assertNotContains($draft, $onlyValidated, 'Brouillon écarté des réponses proposées.');
        $fromSouth = array_map('intval', array_column(QuestionnaireAnswer::library($this->south), 'id'));
        $this->assertContains($draft, $fromSouth);
        $this->assertNotContains($validated, $fromSouth, 'Entité sœur : pas de réponse partagée.');

        // Session limitée au Sud : la réponse du Nord n'apparaît ni dans la liste ni dans l'encadré.
        $this->restrictTo($this->south);
        $south = array_map('intval', array_column(QuestionnaireAnswer::library(), 'id'));
        $this->assertContains($draft, $south);
        $this->assertNotContains($validated, $south);

        // Sans le droit du plugin : rien.
        $_SESSION['glpiactiveprofile'][QuestionnaireAnswer::RIGHTNAME] = 0;
        $this->assertSame([], QuestionnaireAnswer::library());
    }

    public function testTheFormAndTheOverviewFlagAnswersToReview(): void
    {
        global $DB;

        $overdue = $this->answer('PHPU-1513-QA-N3', $this->north, ['status' => Rules::STATUS_VALIDATED]);
        $this->assertTrue($DB->update(
            QuestionnaireAnswer::getTable(),
            ['review_date' => date('Y-m-d', strtotime('-10 days'))],
            ['id' => $overdue]
        ));
        $this->answer('PHPU-1513-QA-N4', $this->north, ['status' => Rules::STATUS_RETIRED]);

        $answer = new QuestionnaireAnswer();
        ob_start();
        $this->assertTrue($answer->showForm($overdue));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-QA-N3', $html);
        $this->assertStringContainsString(QuestionnaireAnswer::LINKS_MARKER, $html, 'Marqueur des liens envoyé.');

        // Nouvelle fiche : brouillon, au nom de la personne connectée.
        $new = new QuestionnaireAnswer();
        ob_start();
        $this->assertTrue($new->showForm(-1));
        ob_end_clean();
        $this->assertSame(Rules::STATUS_DRAFT, $new->fields['status']);
        $this->assertSame((int) \Session::getLoginUserID(), (int) $new->fields['users_id_owner']);

        ob_start();
        QuestionnaireAnswer::showOverview();
        $overview = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-QA-N3', $overview, 'Revue dépassée signalée.');
        $this->assertStringNotContainsString('PHPU-1513-QA-N4', $overview, 'Réponse retirée ignorée.');

        $nav = QuestionnaireAnswer::navigation('library');
        $this->assertCount(2, $nav);
        $this->assertTrue($nav[0]['active']);
        $this->assertFalse($nav[1]['active']);
        $this->assertTrue(QuestionnaireAnswer::navigation('customer')[1]['active']);
    }

    public function testSearchValuesAndPurgeCleanTheVersions(): void
    {
        global $DB;

        $this->assertStringContainsString(
            htmlescape(QuestionnaireAnswer::statusLabels()[Rules::STATUS_VALIDATED]),
            (string) QuestionnaireAnswer::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_VALIDATED])
        );
        $select = (string) QuestionnaireAnswer::getSpecificValueToSelect('status', 'phpu_status', Rules::STATUS_DRAFT);
        $this->assertStringContainsString('phpu_status', $select);
        $this->assertContains(
            QuestionnaireAnswer::SEARCH_STATUS,
            array_column((new QuestionnaireAnswer())->rawSearchOptions(), 'id')
        );

        $id = $this->answer('PHPU-1513-QA-N5', $this->north);
        $answer = new QuestionnaireAnswer();
        $this->assertTrue($answer->update(['id' => $id, 'answer' => 'PHPU-1513-QA-N5-TXT-2']));
        $this->assertSame(1, countElementsInTable(Tables::VERSIONS, [Tables::ANSWER_FK => $id]));
        $DB->insert(Tables::LINKS, [
            Tables::ANSWER_FK => $id, 'itemtype' => QuestionnaireAnswer::class, 'items_id' => 1,
        ]);
        $this->assertTrue($answer->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::VERSIONS, [Tables::ANSWER_FK => $id]));
        $this->assertSame(0, countElementsInTable(Tables::LINKS, [Tables::ANSWER_FK => $id]));
    }
}
