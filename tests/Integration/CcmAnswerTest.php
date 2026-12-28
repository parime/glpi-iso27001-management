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
use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmCatalog;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Config\Block\CcmBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\CcmFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\CcmTables;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireQuestion;

/**
 * Issue #1875 : catalogue CCM / CAIQ choisi parmi les référentiels importés, registre des réponses par
 * entité, export et modèle fournisseur. Numéros et textes inventés ; aucun libellé traduit comparé.
 */
final class CcmAnswerTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $entity = 0;

    private int $foreign = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->frameworks, [FrameworkSelection::CSA_CCM]));
        $DB->delete(CcmTables::ENTITIES, ['id' => ['>', 0]]);
        $this->entity = $this->createTestEntity(0, 'PHPUnit CCM A');
        $this->foreign = $this->createTestEntity(0, 'PHPUnit CCM B');
        CcmAnswer::resetCategories();
        CcmCatalog::choose(0, false);
        $this->enter($this->entity);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        EntityPerimeter::reset();
        CcmAnswer::resetCategories();
        CcmCatalog::choose(0, false);

        parent::tearDown();
    }

    private function enter(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    /**
     * Lignes d'un import OSCAL : un contrôle fictif et ses questions par domaine.
     *
     * @param array<string, int> $controls contrôle => nombre de questions
     * @return list<array<string, mixed>>
     */
    private static function lines(array $controls): array
    {
        $rows = [];
        foreach ($controls as $code => $questions) {
            for ($number = 0; $number <= $questions; $number++) {
                $own = $number === 0 ? $code : $code . '.' . $number;
                $rows[] = [
                    'line' => count($rows) + 1, 'code' => $own, 'theme' => 'Domaine ' . $code,
                    'title' => 'Titre fictif ' . $code, 'description' => 'Texte fictif ' . $own, 'annex_a' => [],
                    'oscal_id' => $own, 'oscal_parent' => $number === 0 ? '' : $code, 'oscal_params' => '',
                ];
            }
        }

        return $rows;
    }

    /** @param array<string, int> $controls */
    private function import(int $frameworkId, array $controls): int
    {
        if ($frameworkId === 0) {
            $frameworkId = (int) (new CustomFramework())->add([
                'name' => 'PHPUnit CCM fictive', 'version' => '9.9',
            ]);
        }
        CustomFramework::applyPlan(
            $frameworkId,
            CustomFrameworkSync::plan(CustomFramework::getExistingForSync($frameworkId), self::lines($controls))
        );
        CcmCatalog::reset();

        return $frameworkId;
    }

    private function openRegister(): int
    {
        $framework = $this->import(0, ['Z&Z-01' => 2, 'YYY-01' => 1]);
        $this->assertSame('', CcmCatalog::choose($framework, true));
        $this->assertSame(3, CcmAnswer::setCategory($this->entity, 'saas'));

        return $framework;
    }

    private function idOf(string $code): int
    {
        $answer = new CcmAnswer();
        $this->assertTrue($answer->getFromDBByCrit(['entities_id' => $this->entity, 'code' => $code]));

        return (int) $answer->getID();
    }

    public function testOnlyAnAllowedFileWithTheStructureOfTheCcmIsChosen(): void
    {
        $other = $this->import(0, ['SEC-01' => 0, 'SEC-02' => 0]);
        $this->assertSame(CcmCatalog::ERROR_STRUCTURE, CcmCatalog::choose($other, true));
        $this->assertSame([], CcmCatalog::items());

        $framework = $this->import(0, ['Z&Z-01' => 1]);
        $this->assertSame([$framework], array_keys(CcmCatalog::candidates()));
        $this->assertSame(CcmCatalog::ERROR_LICENCE, CcmCatalog::choose($framework, false));
        $this->assertSame(0, CcmCatalog::framework()['id']);
        $this->assertSame('', CcmCatalog::choose($framework, true));
        $this->assertSame(['Z&Z-01.1'], CcmCatalog::codes());

        // Référentiel supprimé : plus de question, aucune erreur.
        $this->assertTrue((new CustomFramework())->delete(['id' => $framework], true));
        CcmCatalog::reset();
        $this->assertSame([], CcmCatalog::codes());
    }

    public function testNothingIsShownWhileTheFrameworkIsDisabled(): void
    {
        $this->openRegister();
        $id = $this->idOf('Z&Z-01.1');
        $this->assertTrue((new CcmAnswer())->can($id, UPDATE));
        $this->assertIsArray(CcmAnswer::getMenuContent());
        $this->assertNotSame([], CcmFeature::dashboardCards());
        $this->assertNotNull(CcmBlock::data()['ccm']);

        FrameworkConfig::setEnabled(FrameworkSelection::CSA_CCM, false);
        $this->assertFalse((new CcmAnswer())->can($id, READ));
        $this->assertFalse(CcmAnswer::getMenuContent());
        $this->assertSame([], CcmFeature::dashboardCards());
        $this->assertNull(CcmBlock::data()['ccm']);
        $this->assertNull(CcmRegister::assessmentMeasures(static fn (int $id): string => ''));
        $this->assertSame(0, CcmAnswer::saveTable([$id => ['answer' => 'yes', 'before' => ['answer' => '']]]));
    }

    public function testAnswersAreCheckedAndClosedToOtherEntities(): void
    {
        $this->openRegister();
        $id = $this->idOf('Z&Z-01.1');
        $answer = new CcmAnswer();
        $this->assertFalse($answer->update(['id' => $id, 'answer' => 'na']), 'Sans objet : raison exigée.');
        $this->assertTrue($answer->update([
            'id' => $id, 'answer' => 'na', 'implementation' => 'Raison fictive', 'ownership' => 'provider',
            'code' => 'YYY-01.1', 'entities_id' => $this->foreign,
        ]));
        $this->assertSame($id, $this->idOf('Z&Z-01.1'), 'Question et entité ne changent pas.');
        $this->assertTrue($answer->getFromDB($id));
        $this->assertSame('', $answer->fields['ownership']);
        $this->assertFalse((new CcmAnswer())->add(['entities_id' => $this->entity, 'code' => 'inconnu']));

        $row = ['answer' => 'yes', 'ownership' => 'shared_customer', 'before' => ['answer' => '', 'ownership' => '']];
        $second = $this->idOf('Z&Z-01.2');
        $this->enter($this->foreign);
        $this->assertFalse((new CcmAnswer())->can($id, READ));
        $this->assertSame(0, CcmAnswer::saveTable([$second => $row]));
        $this->assertNull(CcmAnswer::selectedRegister(CcmAnswer::availableRegisters(), $this->entity));

        $this->enter($this->entity);
        $this->assertSame(1, CcmAnswer::saveTable([$second => $row, 'x' => 'y', 0 => $row]));
        $this->assertSame(0, CcmAnswer::saveTable([$second => $row]), 'Rien à changer.');
        $summary = CcmRegister::overview($this->entity, '')['summary'];
        $this->assertSame([1, 0, 1, 2], [$summary['yes'], $summary['no'], $summary['na'], $summary['answered']]);
        $this->assertSame(67, CcmRegister::dashboardCard()['number']);
    }

    public function testANewVersionOfTheFileKeepsTheAnswers(): void
    {
        $framework = $this->openRegister();
        $this->assertTrue((new CcmAnswer())->update(['id' => $this->idOf('YYY-01.1'), 'answer' => 'yes']));

        $this->import($framework, ['Z&Z-01' => 3]);
        $overview = CcmRegister::overview($this->entity, 'YYY');
        $this->assertSame(['Z&Z'], array_column($overview['domains'], 'key'));
        $this->assertSame('Z&Z', $overview['open'], 'Domaine retiré : le premier est ouvert.');
        $this->assertSame(1, $overview['missing']);
        $this->assertSame(1, CcmAnswer::setCategory($this->entity, 'saas'));
        $this->assertSame(0, CcmRegister::overview($this->entity, '')['missing']);

        $this->import($framework, ['Z&Z-01' => 3, 'YYY-01' => 1]);
        $this->assertSame(1, CcmRegister::overview($this->entity, '')['summary']['yes'], 'Réponse retrouvée.');
    }

    public function testExportHoldsNoTextOfTheImportedFile(): void
    {
        $this->openRegister();
        $this->assertTrue((new CcmAnswer())->update([
            'id' => $this->idOf('YYY-01.1'), 'answer' => 'no', 'ownership' => 'customer',
            'implementation' => 'Prévu', 'customer_duties' => 'Part du client', 'comment' => 'Note interne',
        ]));
        $rows = CcmRegister::csvRows($this->entity);
        $this->assertCount(4, $rows);
        $this->assertSame(['Z&Z-01.1', 'Z&Z-01.2', 'YYY-01.1'], array_column(array_slice($rows, 1), 0));
        $this->assertSame(['Prévu', 'Part du client', '0', 'SaaS', '9.9'], array_slice($rows[3], 4));
        $text = (string) json_encode($rows, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('fictif', $text);
        $this->assertStringNotContainsString('Note interne', $text);
    }

    public function testAssessmentReadsTheAnswers(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::CSA_CCM];
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Aucun registre.');
        $this->openRegister();
        $this->assertTrue((new CcmAnswer())->update(['id' => $this->idOf('Z&Z-01.1'), 'answer' => 'yes']));
        $this->assertTrue((new CcmAnswer())->update([
            'id' => $this->idOf('Z&Z-01.2'), 'answer' => 'na', 'implementation' => 'Raison fictive',
        ]));

        $assessment = FrameworkAssessment::assessAll([])[$label];
        $this->assertSame(2, $assessment['applicable']);
        $this->assertSame(1, $assessment['done']);
        $this->assertSame(0, $assessment['compliant'], 'Oui sans preuve : écart.');
    }

    public function testSupplierTemplateHoldsQuestionNumbersOnly(): void
    {
        $this->openRegister();
        $this->assertSame(0, CcmRegister::createSupplierTemplate(['inconnu']));
        $templateId = CcmRegister::createSupplierTemplate(['Z&Z']);
        $this->assertGreaterThan(0, $templateId);
        $questions = SupplierQuestionnaireQuestion::getQuestions($templateId);
        $this->assertSame(['Z&Z', 'Z&Z'], array_column($questions, 'section'));
        $this->assertStringContainsString('Z&Z-01.2', (string) $questions[1]['question']);
        $this->assertStringNotContainsString('fictif', (string) json_encode($questions));
    }

    public function testScreensAreRendered(): void
    {
        $renderer = TemplateRenderer::getInstance();
        $page = static fn (?array $overview): string => $renderer->render('@grcmanager/ccm_register.html.twig', [
            'registers' => CcmAnswer::availableRegisters(), 'entity_id' => 1, 'overview' => $overview,
            'has_catalog' => CcmCatalog::items() !== [], 'answers' => CcmAnswer::answerLabels(),
            'ownerships' => CcmAnswer::ownershipLabels(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'config_url' => '', 'can_create_template' => true, 'csrf_token' => 'x',
            'source' => CcmRegister::source(),
        ]);
        $this->assertStringContainsString('id="grc-ccm-empty"', $page(null));
        $this->openRegister();
        $html = $page(CcmRegister::overview($this->entity, 'YYY'));
        $this->assertStringContainsString('Texte fictif YYY-01.1', $html);
        $this->assertStringContainsString('domain=Z%26Z', $html);
        $this->assertStringContainsString('Cloud Security Alliance', $html);
        $this->assertStringContainsString('name="create_template"', $html);

        $card = $renderer->render('@grcmanager/referentiels_ccm_card.html.twig', [
            'card' => CcmRegister::referentialCard(),
        ]);
        $this->assertStringContainsString('ccmanswer.php', $card);
        $config = $renderer->render('@grcmanager/config/blocks/_ccm.html.twig', CcmBlock::data() + [
            'can_edit_config' => true, 'csrf_token' => 'x',
        ]);
        $this->assertStringContainsString('name="ccm_allowed"', $config);
        $this->assertStringContainsString('name="ccm_model[' . $this->entity . ']"', $config);

        ob_start();
        (new CcmAnswer())->showForm($this->idOf('YYY-01.1'));
        $this->assertStringContainsString('Texte fictif YYY-01.1', (string) ob_get_clean());
    }
}
