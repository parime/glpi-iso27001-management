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
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\AntiBriberyFeature;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\Iso37001Requirements;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Navigation\Section\AntiBriberySection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\RiskCatalog;
use GlpiPlugin\Grcmanager\Sapin2Measures;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\IntegrityQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardAssessment;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireQuestion;

/**
 * Issue #1881 : rubrique « Anticorruption ». ISO 37001 et loi Sapin II activées séparément, droits de la
 * rubrique et de la norme exigés ensemble, évaluations distinctes, liens vers les registres existants
 * limités aux droits de la session. Données fictives ; aucun libellé comparé.
 */
final class AntiBriberyTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->activate([StandardRules::ISO27001, StandardRules::ISO37001, StandardRules::SAPIN2]);
        $this->rights([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
        EntityPerimeter::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
        Sections::reset();
    }

    /** @param array<string, int> $changes */
    private function rights(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ANTIBRIBERY  => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            SectionRights::RISK         => ALLSTANDARDRIGHT,
            SectionRights::SUPPLIER     => ALLSTANDARDRIGHT,
            StandardRights::ISO37001    => READ,
            StandardRights::SAPIN2      => READ,
            StandardRights::ISO27001    => READ,
        ], $changes);
    }

    /** @return array<string, mixed> */
    private function rowOf(string $class, string $code): array
    {
        foreach ($class::data()['clauses'] as $clause) {
            foreach ($clause['rows'] as $row) {
                if ($row['code'] === $code) {
                    return $row;
                }
            }
        }
        $this->fail($code);
    }

    public function testEachStandardIsActivatedAndGrantedSeparately(): void
    {
        $this->assertSame(SectionRights::ANTIBRIBERY, AntiBriberySection::right());
        $this->assertSame('', SectionRights::source(SectionRights::ANTIBRIBERY));
        $this->assertCount(2, AntiBriberyFeature::dashboardCards());

        // La loi seule : la rubrique reste, sans la page de la norme.
        $this->activate([StandardRules::ISO27001, StandardRules::SAPIN2]);
        $this->assertTrue(AntiBriberySection::enabled());
        $this->assertFalse(Iso37001Requirements::canView());
        $this->assertTrue(Sapin2Measures::canView());
        $this->assertSame([], $this->rowOf(Sapin2Measures::class, '17.3')['iso37001']);
        $menu = Iso37001Requirements::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertNotEmpty($menu['parent_hidden']);
        $this->assertStringContainsString('sapin2measure.php', (string) $menu['page']);
        $fields = array_column(GrcProfile::getRightsMatrix(), 'field');
        $this->assertContains(SectionRights::ANTIBRIBERY, $fields);
        $this->assertContains(StandardRights::SAPIN2, $fields);
        $this->assertNotContains(StandardRights::ISO37001, $fields);

        // Droits : la rubrique et la norme, ensemble.
        $this->rights([StandardRights::SAPIN2 => 0]);
        $this->assertFalse(Sapin2Measures::canView());
        $this->rights([SectionRights::ANTIBRIBERY => 0]);
        $this->assertFalse(Sapin2Measures::canView());
        $this->rights([SectionRights::ANTIBRIBERY => READ]);
        $this->assertTrue(Sapin2Measures::canView());
        $this->assertFalse(Sapin2Measures::canUpdate());

        // Aucune des deux : plus rien.
        $this->rights([]);
        $this->activate([StandardRules::ISO27001]);
        $this->assertFalse(AntiBriberySection::enabled());
        $this->assertFalse(Sapin2Measures::canView());
        $this->assertNull(Menu::pageMenu(Sapin2Measures::class));
        $this->assertNotContains(
            SectionRights::ANTIBRIBERY,
            array_column(GrcProfile::getRightsMatrix(), 'field')
        );
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(Sapin2Measures::class);
    }

    public function testEveryRequirementHasASummaryAndAnExistingScreen(): void
    {
        foreach ([Iso37001Requirements::class, Sapin2Measures::class] as $page) {
            $this->assertSame($page::codes(), array_map('strval', array_keys($page::titles())), $page);
            foreach ($page::catalog()::requirements() as $code => $row) {
                if ($row['module'] !== '') {
                    $class = 'GlpiPlugin\\Grcmanager\\' . $row['module'];
                    $this->assertTrue(class_exists($class), (string) $code);
                    $this->assertNotSame('', (string) $class::getSearchURL(), (string) $code);
                }
            }
        }
        $this->assertSame(
            array_keys(IntegrityQuestionnaire::QUESTIONS),
            array_keys(Sapin2Measures::questions())
        );
    }

    public function testAssessmentsOfTheLawAndOfTheStandardAreSeparate(): void
    {
        $post = ['entities_id' => 0, 'status' => 'compliant', 'comment' => 'Carte fictive 1881', 'documents_id' => 0];
        Sapin2Measures::handle(['code' => '17.3'] + $post);
        Iso37001Requirements::handle(['code' => '17.3'] + $post);
        $this->assertCount(1, StandardAssessment::rows(StandardRules::SAPIN2, 0));
        $this->assertSame([], StandardAssessment::rows(StandardRules::ISO37001, 0));
        $this->assertSame(13, Sapin2Measures::rateCard()['number']);
        $this->assertSame(0, Iso37001Requirements::rateCard()['number']);
        $row = $this->rowOf(Sapin2Measures::class, '17.3');
        $this->assertSame('II, 3°', $row['label']);
        $this->assertSame(['4.5'], $row['iso37001']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testReportsAreNeverNamedNorCounted(): void
    {
        $this->rights([WhistleblowingTables::RIGHT => 0]);
        foreach ([[Iso37001Requirements::class, '8.9'], [Sapin2Measures::class, '17.2']] as [$page, $code]) {
            $row = $this->rowOf($page, $code);
            $this->assertTrue($row['is_restricted']);
            $this->assertSame('', $row['screen_url']);
        }
        $this->rights([WhistleblowingTables::RIGHT => READ]);
        foreach (Sapin2Measures::data()['resources'] as $resource) {
            $this->assertStringNotContainsString('whistleblow', $resource['url']);
        }
    }

    public function testResourcesFollowTheRightsAndCountLinkedObjects(): void
    {
        $id = (int) (new ComplianceObligation())->add(['title' => 'Obligation fictive 1881', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $count = fn (string $page): ?int => array_column($page::data()['resources'], 'count', 'url')[
            ComplianceObligation::getSearchURL()
        ] ?? null;
        $before = $count(Sapin2Measures::class);
        ItemStandard::set(ComplianceObligation::class, $id, [StandardRules::SAPIN2]);
        $this->assertSame($before + 1, $count(Sapin2Measures::class));
        $this->assertSame(0, $count(Iso37001Requirements::class));

        $this->rights([SectionRights::ORGANISATION => 0, SectionRights::SUPPLIER => 0]);
        $this->assertNull($count(Sapin2Measures::class));
        $data = Sapin2Measures::data();
        $this->assertSame('', $data['obligations_url']);
        $this->assertFalse($data['can_create_questionnaire']);
    }

    public function testIntegrityQuestionnaireIsCreatedOnceWithTheSupplierRight(): void
    {
        $this->rights([SectionRights::SUPPLIER => READ]);
        Sapin2Measures::handle(['create_questionnaire' => '1']);
        $this->assertSame(0, Sapin2Measures::questionnaireId());

        $this->rights([]);
        $this->assertTrue(Sapin2Measures::data()['can_create_questionnaire']);
        Sapin2Measures::handle(['create_questionnaire' => '1']);
        $id = Sapin2Measures::questionnaireId();
        $this->assertGreaterThan(0, $id);
        $questions = SupplierQuestionnaireQuestion::getQuestions($id);
        $this->assertSame(array_keys(IntegrityQuestionnaire::QUESTIONS), array_column($questions, 'code'));
        $this->assertFalse(Iso37001Requirements::data()['can_create_questionnaire']);
        $this->assertSame($id, Iso37001Requirements::createQuestionnaire());
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testBriberyRisksAreImportedOnlyWithAStandard(): void
    {
        $this->activate([StandardRules::ISO27001]);
        $this->assertFalse(RiskCatalog::isOffered('bribery_gifts'));
        $this->assertTrue(RiskCatalog::isOffered('spof_power'));
        $this->assertSame([], RiskCatalog::import(['bribery_gifts']));

        $this->activate([StandardRules::ISO27001, StandardRules::SAPIN2]);
        $this->assertCount(1, RiskCatalog::import(['bribery_gifts']));
        $this->assertArrayHasKey('bribery_gifts', RiskCatalog::importedRisks());
    }

    public function testPagesRenderAndEscapeWhatIsTyped(): void
    {
        $post = [
            'entities_id' => 0, 'status' => 'partial', 'documents_id' => 0,
            'comment'     => '<script>alert(1881)</script>',
        ];
        Sapin2Measures::handle(['code' => '17.1'] + $post);
        Iso37001Requirements::handle(['code' => '8.2'] + $post);
        foreach ([[Sapin2Measures::class, '17.1'], [Iso37001Requirements::class, '8.2']] as [$page, $code]) {
            $html = TemplateRenderer::getInstance()->render(
                '@grcmanager/antibribery_requirements.html.twig',
                $page::data($code)
            );
            $this->assertStringContainsString('grc-requirement-form', $html);
            $this->assertStringContainsString('grc-antibribery-resources', $html);
            $this->assertSame($page === Sapin2Measures::class, str_contains($html, 'grc-sapin2-scope'));
            $this->assertStringNotContainsString('<script>alert(1881)', $html);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testRightsAreGivenToTheSuperAdminOnly(): void
    {
        global $DB;

        foreach ([SectionRights::ANTIBRIBERY, StandardRights::ISO37001, StandardRights::SAPIN2] as $right) {
            $this->assertGreaterThan(0, $DB->request([
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['name' => $right, 'profiles_id' => 4, 'rights' => ['>', 0]],
            ])->count(), $right);
        }
    }
}
