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
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\CmmcRegister;
use GlpiPlugin\Grcmanager\CmmcTitles;
use GlpiPlugin\Grcmanager\Config\Block\UsFederalBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\UsFederalFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nist80053Register;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcCatalog;
use GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog;
use GlpiPlugin\Grcmanager\StandardAssessment;
use GlpiPlugin\Grcmanager\UsFederalConfig;

/**
 * Issue #1885 : registres NIST SP 800-53 et CMMC. Désactivés par défaut, droit de la rubrique exigé ;
 * catalogue importé, évaluation par entité, score. Données fictives ; aucun libellé comparé.
 */
final class UsFederalRegisterTest extends GrcmanagerIntegrationTestCase
{
    private const CMMC_CODE = 'AC.L2-3.1.1';

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        FrameworkConfig::reset();
        FrameworkConfig::setEnabled(FrameworkSelection::NIST_80053, true);
        FrameworkConfig::setEnabled(FrameworkSelection::CMMC, true);
        UsFederalConfig::reset();
        Sections::reset();
        $this->right(ALLSTANDARDRIGHT);
        UsFederalConfig::save(0, Nist80053Catalog::LOW, CmmcCatalog::LEVEL_2);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        FrameworkConfig::reset();
        UsFederalConfig::reset();
        Sections::reset();
        EntityPerimeter::reset();
    }

    private function right(int $right): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::REGULATION] = $right;
    }

    /** @param array<string, mixed> $input */
    private function assess(array $input): string
    {
        $url = CmmcRegister::handle($input + [
            'entities_id' => 0, 'code' => self::CMMC_CODE, 'status' => Rules::COMPLIANT, 'comment' => '',
            'documents_id' => 0,
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        return $url;
    }

    /** @return array<string, array<string, mixed>> */
    private static function stored(int $entityId = 0): array
    {
        return StandardAssessment::rows(FrameworkSelection::CMMC, $entityId);
    }

    /** Référentiel personnalisé fictif qui porte les numéros de la ligne de base LOW. */
    private function importCatalog(string $prefix): int
    {
        $groups = [];
        foreach (Nist80053Catalog::baseline(Nist80053Catalog::LOW) as $id) {
            $family = substr($id, 0, 2);
            $groups[$family] ??= ['id' => $family, 'title' => 'Family ' . $family, 'controls' => []];
            $groups[$family]['controls'][] = [
                'id' => $id, 'title' => $prefix . ' ' . $id,
                'parts' => [['id' => $id . '_smt', 'name' => 'statement', 'prose' => 'Fictive statement.']],
            ];
        }
        $parsed = OscalCatalogImport::parse(OscalBuilder::encode(['catalog' => [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('PHPUnit 1885', '5', '2026-12-08T09:30:00Z'),
            'groups'   => array_values($groups),
        ]]), CustomFramework::annexACodes());
        $this->assertSame([], $parsed['errors']);
        $framework = new CustomFramework();
        $id = (int) $framework->add(['name' => 'PHPUnit 1885 ' . $prefix, 'version' => '5']);
        $this->assertGreaterThan(0, $id);
        CustomFramework::applyPlan($id, CustomFrameworkSync::plan([], $parsed['rows']));

        return $id;
    }

    public function testFrameworksAreOptionalAndTheRightIsRequired(): void
    {
        $this->assertContains(FrameworkSelection::NIST_80053, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::CMMC, FrameworkSelection::OPTIONAL);
        foreach ([Nist80053Register::class, CmmcRegister::class] as $register) {
            $this->right(READ);
            $this->assertTrue($register::canView());
            $this->assertFalse($register::canUpdate());
            $this->right(0);
            $this->assertFalse($register::canView());
            $this->assertFalse($register::getMenuContent());
            $this->assertNull($register::assessmentMeasures());
        }
        $this->assertSame([], UsFederalFeature::dashboardCards());

        $this->right(ALLSTANDARDRIGHT);
        $this->assertCount(2, UsFederalFeature::dashboardCards());
        FrameworkConfig::setEnabled(FrameworkSelection::CMMC, false);
        $this->assertFalse(CmmcRegister::canView());
        $this->assertFalse(CmmcRegister::canUpdate());
        $this->assertTrue(Nist80053Register::canView());
        $this->expectException(AccessDeniedHttpException::class);
        CmmcRegister::check(READ);
    }

    public function testEveryRequirementAndFamilyHasATitle(): void
    {
        foreach ([CmmcCatalog::LEVEL_1 => 15, CmmcCatalog::LEVEL_2 => 110] as $level => $count) {
            UsFederalConfig::save(0, Nist80053Catalog::LOW, $level);
            $titles = array_column(CmmcRegister::items(), 'title');
            $this->assertCount($count, $titles);
            $this->assertNotContains('', $titles);
            $this->assertSame($titles, array_values(array_unique($titles)));
        }
        $this->assertSame(array_keys(Nist80053Catalog::FAMILIES), array_keys(CmmcTitles::families()));
    }

    public function testAssessmentIsCheckedAndSaved(): void
    {
        $this->assertStringContainsString('family=ac#', $this->assess(['comment' => 'Fait fictif']));
        $this->assertSame('Fait fictif', self::stored()[self::CMMC_CODE]['comment']);

        // Refus : exclusion sans justification, crédit partiel non prévu, numéro inconnu, autre entité.
        $this->assess(['status' => Rules::NOT_APPLICABLE]);
        $this->assess(['status' => Rules::PARTIAL]);
        $this->assess(['status' => ['compliant']]);
        $this->assess(['code' => 'AC.L2-9.9.9']);
        $this->assess(['code' => ['x']]);
        $this->assess(['entities_id' => 12, 'status' => Rules::NON_COMPLIANT]);
        $this->assertCount(1, self::stored());
        $this->assertSame(Rules::COMPLIANT, self::stored()[self::CMMC_CODE]['status']);

        $this->assess(['code' => 'IA.L2-3.5.3', 'status' => Rules::PARTIAL]);
        $this->assertSame(Rules::PARTIAL, self::stored()['IA.L2-3.5.3']['status']);
    }

    public function testFamilyTableWritesOnlyWhatChanged(): void
    {
        $this->assess(['comment' => 'Note gardee']);
        CmmcRegister::handle([
            'save_family' => '1', 'entities_id' => 0, 'family' => 'ac',
            'before'      => [self::CMMC_CODE => '', 'AC.L2-3.1.2' => '', 'AC.L2-3.1.3' => '', 'AT.L2-3.2.1' => ''],
            'status'      => [
                // Inchangé à l'écran, alors qu'une autre personne vient de l'évaluer.
                self::CMMC_CODE => '',
                'AC.L2-3.1.2'   => Rules::NON_COMPLIANT,
                // Sans justification : refusé, les autres sont enregistrés.
                'AC.L2-3.1.3'   => Rules::NOT_APPLICABLE,
                // Autre famille que celle du formulaire.
                'AT.L2-3.2.1'   => Rules::COMPLIANT,
            ],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $stored = self::stored();
        $this->assertEqualsCanonicalizing([self::CMMC_CODE, 'AC.L2-3.1.2'], array_keys($stored));
        $this->assertSame(Rules::COMPLIANT, $stored[self::CMMC_CODE]['status']);

        CmmcRegister::handle([
            'save_family' => '1', 'entities_id' => 0, 'family' => 'ac',
            'before'      => [self::CMMC_CODE => Rules::COMPLIANT],
            'status'      => [self::CMMC_CODE => Rules::NON_COMPLIANT],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertSame(Rules::NON_COMPLIANT, self::stored()[self::CMMC_CODE]['status']);
        $this->assertSame('Note gardee', self::stored()[self::CMMC_CODE]['comment']);
    }

    public function testScoreOnThePage(): void
    {
        $this->assertNull(CmmcRegister::data()['cmmc']['score']);
        $this->assess(['code' => CmmcCatalog::PLAN]);
        $this->assertSame(-203, CmmcRegister::data()['cmmc']['score']);
        UsFederalConfig::save(0, Nist80053Catalog::LOW, CmmcCatalog::LEVEL_1);
        $data = CmmcRegister::data();
        $this->assertNull($data['cmmc']['score']);
        $this->assertSame(15, $data['summary']['total']);
        // Changer de niveau n'efface rien.
        $this->assertArrayHasKey(CmmcCatalog::PLAN, self::stored());
    }

    public function testNistControlsComeFromTheImportedCatalog(): void
    {
        $this->assertSame([], Nist80053Register::items());
        $this->assertNull(Nist80053Register::assessmentMeasures());
        $this->assertSame([], Nist80053Register::data()['families']);

        $other = (int) (new CustomFramework())->add(['name' => 'PHPUnit 1885 autre', 'version' => '1']);
        $this->assertNull(UsFederalConfig::save($other, Nist80053Catalog::LOW, 2), 'Pas le SP 800-53.');
        $id = $this->importCatalog('Fictif');
        $this->assertArrayHasKey($id, UsFederalConfig::candidates());
        $this->assertArrayNotHasKey($other, UsFederalConfig::candidates());
        $this->assertNotNull(UsFederalConfig::save($id, Nist80053Catalog::LOW, 2));

        $this->assertCount(149, Nist80053Register::items());
        $this->assertSame('Fictif ac-2', Nist80053Register::items()['AC-2']['title']);
        $data = Nist80053Register::data('sr');
        $this->assertSame('sr', $data['open']);
        $this->assertSame([], $data['nist']['missing']);
        Nist80053Register::handle(['entities_id' => 0, 'code' => 'AC-2', 'status' => 'partial', 'comment' => '']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertSame(1, Nist80053Register::data()['summary']['assessed']);
        $this->assertCount(150, Nist80053Register::csvRows());

        // Ligne de base plus large : les mesures absentes du fichier sont signalées, rien n'est effacé.
        UsFederalConfig::save($id, Nist80053Catalog::HIGH, 2);
        $data = Nist80053Register::data();
        $this->assertCount(370 - 149, $data['nist']['missing']);
        $this->assertSame(1, $data['summary']['assessed']);

        $names = array_column(FrameworkAssessment::assessAll([]), 'key');
        $this->assertContains(FrameworkSelection::NIST_80053, $names);
        $this->assertContains(FrameworkSelection::CMMC, $names);
    }

    public function testEntityFollowsItsParentUntilItCreatesItsOwn(): void
    {
        $this->assess(['comment' => 'Racine']);
        $child = $this->createTestEntity(0, 'CMMC fictif 1885');
        EntityPerimeter::reset();
        $_SESSION['glpiactive_entity'] = $child;
        $_SESSION['glpiactiveentities'] = [$child => $child];
        $_SESSION['glpiactiveentities_string'] = "'" . $child . "'";

        $data = CmmcRegister::data(null, self::CMMC_CODE);
        $this->assertFalse($data['is_own']);
        $this->assertTrue($data['can_create']);
        // Sans accès à la racine, son évaluation est lue mais jamais modifiée.
        $this->assertFalse($data['can_edit']);
        $this->assertNull($data['selected']);
        $this->assess(['comment' => 'Ecriture refusee']);
        $this->assertSame('Racine', self::stored()[self::CMMC_CODE]['comment']);

        CmmcRegister::handle(['create_own' => '1']);
        $this->assess(['entities_id' => $child, 'comment' => 'Filiale']);
        $this->assertSame('Filiale', self::stored($child)[self::CMMC_CODE]['comment']);
        $this->assertSame('Racine', self::stored()[self::CMMC_CODE]['comment']);
    }

    public function testEvidenceMustBeReadable(): void
    {
        $documentId = (int) (new Document())->add(['name' => 'Preuve fictive 1885', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $documentId);
        $this->assess(['documents_id' => $documentId + 100000]);
        $this->assertSame([], self::stored());
        $this->assess(['documents_id' => $documentId]);
        $this->assertSame(
            'Preuve fictive 1885',
            CmmcRegister::data(null, self::CMMC_CODE)['selected']['document_name']
        );
    }

    public function testScreensRenderAndEscapeWhatIsTyped(): void
    {
        $id = $this->importCatalog('<script>alert(1885)</script>');
        UsFederalConfig::save($id, Nist80053Catalog::MODERATE, 2);
        $this->assess(['comment' => '<script>alert(1885)</script>']);
        $twig = TemplateRenderer::getInstance();
        $pages = [
            $twig->render('@grcmanager/us_federal_register.html.twig', CmmcRegister::data(null, self::CMMC_CODE)),
            $twig->render('@grcmanager/us_federal_register.html.twig', Nist80053Register::data(null, 'AC-2')),
        ];
        foreach ($pages as $html) {
            $this->assertStringContainsString('id="grc-us-cui"', $html);
            $this->assertStringContainsString('id="grc-us-form"', $html);
            $this->assertStringContainsString('id="grc-us-family"', $html);
        }
        $pages[] = $twig->render(
            '@grcmanager/config/blocks/_us_federal.html.twig',
            UsFederalBlock::data() + ['can_edit_config' => true, 'csrf_token' => 'x']
        );
        foreach ($pages as $html) {
            $this->assertStringNotContainsString('<script>alert(1885)', $html);
        }
        // Lecture seule : aucun formulaire.
        $readOnly = $twig->render(
            '@grcmanager/us_federal_register.html.twig',
            ['can_edit' => false, 'can_create' => false] + CmmcRegister::data()
        );
        $this->assertStringContainsString('id="grc-us-family"', $readOnly);
        $this->assertStringNotContainsString('<form', $readOnly);
        // Une famille par page : bien moins de champs que max_input_vars (1000 par défaut).
        $this->assertLessThan(200, substr_count($pages[1], ' name="'));
    }
}
