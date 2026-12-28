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
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\Iso37301Feature;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\Iso37301Requirements;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\ComplianceSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardAssessment;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1880 : ISO 37301. Norme désactivée par défaut, droit de la rubrique et accès à la norme exigés
 * ensemble ; évaluation par entité ; justification et preuve vérifiées ; obligation avec son contrôle ;
 * registre des alertes jamais nommé sans son droit. Données fictives ; aucun libellé comparé.
 */
final class Iso37301RequirementsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO37301]));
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

    /** @param array<string, int> $changes */
    private function rights(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::COMPLIANCE   => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            SectionRights::CONTROL      => ALLSTANDARDRIGHT,
            StandardRights::ISO37301    => READ,
            StandardRights::ISO27001    => READ,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function assess(array $input): string
    {
        return Iso37301Requirements::handle($input + [
            'entities_id' => 0, 'code' => '4.5', 'status' => 'compliant', 'comment' => '', 'documents_id' => 0,
        ]);
    }

    /** @return array<string, mixed> */
    private function rowOf(string $code): array
    {
        foreach (Iso37301Requirements::data()['clauses'] as $clause) {
            foreach ($clause['rows'] as $row) {
                if ($row['code'] === $code) {
                    return $row;
                }
            }
        }
        $this->fail($code);
    }

    public function testStandardIsInactiveByDefaultAndBothRightsAreRequired(): void
    {
        $this->assertNotContains(StandardRules::ISO37301, StandardRules::DEFAULT);
        $this->assertTrue(Iso37301Requirements::canView());
        $this->assertTrue(Iso37301Requirements::canUpdate());
        $this->assertTrue(ComplianceSection::enabled());
        $this->assertSame(SectionRights::COMPLIANCE, ComplianceSection::right());
        $this->assertSame('', SectionRights::source(SectionRights::COMPLIANCE));
        $fields = array_column(GrcProfile::getRightsMatrix(), 'field');
        $this->assertContains(SectionRights::COMPLIANCE, $fields);
        $this->assertContains(StandardRights::ISO37301, $fields);
        ActiveStandards::checkFor(Iso37301Requirements::class);

        $this->rights([SectionRights::COMPLIANCE => READ]);
        $this->assertTrue(Iso37301Requirements::canView());
        $this->assertFalse(Iso37301Requirements::canUpdate());
        $this->rights([SectionRights::COMPLIANCE => 0]);
        $this->assertFalse(Iso37301Requirements::canView());
        $this->rights([StandardRights::ISO37301 => 0]);
        $this->assertFalse(Iso37301Requirements::canView());
        $this->assertSame([], Iso37301Feature::dashboardCards());

        $this->rights([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(Iso37301Requirements::canView());
        $this->assertFalse(Iso37301Requirements::canUpdate());
        $this->assertFalse(ComplianceSection::enabled());
        $fields = array_column(GrcProfile::getRightsMatrix(), 'field');
        $this->assertNotContains(SectionRights::COMPLIANCE, $fields);
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(Iso37301Requirements::class);
    }

    public function testEveryRequirementHasASummaryAndAnExistingScreen(): void
    {
        $this->assertSame(Iso37301Requirements::codes(), array_map(
            'strval',
            array_keys(Iso37301Requirements::titles())
        ));
        foreach (Iso37301Requirements::catalog()::requirements() as $code => $row) {
            if ($row['module'] !== '') {
                $class = 'GlpiPlugin\\Grcmanager\\' . $row['module'];
                $this->assertTrue(class_exists($class), (string) $code);
                $this->assertNotSame('', (string) $class::getSearchURL(), (string) $code);
            }
        }
    }

    public function testAssessmentIsCheckedSavedAndCounted(): void
    {
        $this->assertSame(0, Iso37301Requirements::rateCard()['number']);
        $this->assertStringContainsString('grc-requirement-4-5', $this->assess(['comment' => 'Registre tenu']));
        $row = $this->rowOf('4.5');
        $this->assertSame(Rules::COMPLIANT, $row['status']);
        $this->assertSame('Registre tenu', $row['comment']);
        $this->assertSame(1, Iso37301Requirements::data()['summary']['assessed']);

        // Refus : exclusion sans justification, exigence inconnue, autre entité que celle affichée.
        $this->assertStringContainsString('code=4.5', $this->assess(['status' => Rules::NOT_APPLICABLE]));
        $this->assess(['code' => '9.9']);
        $this->assess(['entities_id' => 12, 'status' => Rules::PARTIAL]);
        $this->assertSame(Rules::COMPLIANT, $this->rowOf('4.5')['status']);
        $this->assertCount(1, StandardAssessment::rows(StandardRules::ISO37301, 0));

        // Une seule ligne par exigence, mise à jour.
        $this->assess(['status' => Rules::NOT_APPLICABLE, 'comment' => 'Raison fictive']);
        $this->assertCount(1, StandardAssessment::rows(StandardRules::ISO37301, 0));
        $this->assertSame(41, Iso37301Requirements::data()['summary']['applicable']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testEvidenceMustBeReadable(): void
    {
        $document = new Document();
        $documentId = (int) $document->add(['name' => 'Preuve fictive 1880', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $documentId);
        $this->assess(['documents_id' => $documentId + 100000]);
        $this->assertSame([], StandardAssessment::rows(StandardRules::ISO37301, 0));
        $this->assess(['documents_id' => $documentId]);
        $this->assertSame('Preuve fictive 1880', $this->rowOf('4.5')['document_name']);
        $this->assertSame(1, Iso37301Requirements::data()['summary']['proven']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testEntityFollowsItsParentUntilItCreatesItsOwn(): void
    {
        $this->assess(['comment' => 'Racine']);
        $child = $this->createTestEntity(0, 'Conformite fictive 1880');
        EntityPerimeter::reset();
        $_SESSION['glpiactive_entity'] = $child;
        $_SESSION['glpiactiveentities'] = [$child => $child];
        $_SESSION['glpiactiveentities_string'] = "'" . $child . "'";

        $data = Iso37301Requirements::data('4.5');
        $this->assertFalse($data['is_own']);
        $this->assertTrue($data['can_create']);
        // Sans accès à la racine, son évaluation est lue mais jamais modifiée.
        $this->assertFalse($data['can_edit']);
        $this->assertNull($data['selected']);
        $this->assess(['comment' => 'Ecriture refusee']);
        $this->assertSame('Racine', StandardAssessment::rows(StandardRules::ISO37301, 0)['4.5']['comment']);

        Iso37301Requirements::handle(['create_own' => '1']);
        $data = Iso37301Requirements::data('4.5');
        $this->assertTrue($data['is_own']);
        $this->assertSame('Racine', $data['selected']['comment']);
        $this->assess(['entities_id' => $child, 'comment' => 'Filiale']);
        $this->assertSame('Filiale', $this->rowOf('4.5')['comment']);
        $this->assertSame('Racine', StandardAssessment::rows(StandardRules::ISO37301, 0)['4.5']['comment']);
        $this->assertFalse(StandardAssessment::createOwn(
            StandardRules::ISO37301,
            $child,
            Iso37301Requirements::codes()
        ));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testReportingRegisterIsNeverNamedWithoutItsRight(): void
    {
        $this->rights([WhistleblowingTables::RIGHT => 0]);
        foreach (['8.3', '8.4'] as $code) {
            $row = $this->rowOf($code);
            $this->assertSame('', $row['screen_name']);
            $this->assertSame('', $row['screen_url']);
            $this->assertTrue($row['is_restricted']);
        }
        $this->rights([WhistleblowingTables::RIGHT => READ]);
        $this->assertNotSame('', $this->rowOf('8.3')['screen_url']);
    }

    public function testObligationControlAndGaps(): void
    {
        $controlId = (int) (EntityPerimeter::controlIdsByCode(0)['A.5.31'] ?? 0);
        $this->assertGreaterThan(0, $controlId);
        $before = ComplianceObligation::withGaps()['total'];
        $obligation = new ComplianceObligation();
        $id = (int) $obligation->add([
            'title' => 'Obligation fictive 1880', 'entities_id' => 0, 'users_id' => 2,
            'compliance_status' => 'compliant', 'plugin_grcmanager_controls_id' => 99999999,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($obligation->getFromDB($id));
        $this->assertSame(0, (int) $obligation->fields['plugin_grcmanager_controls_id'], 'Mesure inconnue.');
        $this->assertSame($before + 1, ComplianceObligation::withGaps()['total']);
        $this->assertContains('control', $this->gapsOf('Obligation fictive 1880'));

        $this->assertTrue($obligation->update(['id' => $id, 'plugin_grcmanager_controls_id' => $controlId]));
        $this->assertSame($controlId, (int) $obligation->fields['plugin_grcmanager_controls_id']);
        $this->assertNotContains('control', $this->gapsOf('Obligation fictive 1880'));

        // Sans l'accès aux mesures, un formulaire forgé ne change pas le lien.
        $this->rights([SectionRights::CONTROL => 0]);
        $obligation->update(['id' => $id, 'plugin_grcmanager_controls_id' => 0]);
        $this->assertTrue($obligation->getFromDB($id));
        $this->assertSame($controlId, (int) $obligation->fields['plugin_grcmanager_controls_id']);

        // Sans le registre des obligations, la page n'en dit rien.
        $this->rights([SectionRights::ORGANISATION => 0]);
        $this->assertNull(Iso37301Requirements::obligations());
        $this->assertSame(0, Iso37301Requirements::obligationsCard()['number']);
    }

    /** @return list<string> */
    private function gapsOf(string $title): array
    {
        foreach (ComplianceObligation::withGaps()['rows'] as $row) {
            if ($row['title'] === $title) {
                return $row['gaps'];
            }
        }

        return [];
    }

    public function testPageRendersAndEscapesWhatIsTyped(): void
    {
        $this->assess(['comment' => '<script>alert(1880)</script>']);
        $html = TemplateRenderer::getInstance()->render(
            '@grcmanager/iso37301_requirements.html.twig',
            Iso37301Requirements::data('4.5')
        );
        $this->assertStringContainsString('grc-requirement-form', $html);
        $this->assertStringContainsString('grc-compliance-obligations', $html);
        $this->assertStringNotContainsString('<script>alert(1880)', $html);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testRightsAreGivenToTheSuperAdminOnly(): void
    {
        global $DB;

        foreach ([SectionRights::COMPLIANCE, StandardRights::ISO37301] as $right) {
            $this->assertGreaterThan(0, $DB->request([
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['name' => $right, 'profiles_id' => 4, 'rights' => ['>', 0]],
            ])->count(), $right);
        }
        $this->assertNotSame(Installer::RIGHT_NAME, SectionRights::COMPLIANCE);
    }
}
