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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\Feature\EnvironmentalAspectFeature;
use GlpiPlugin\Grcmanager\Install\EnvironmentalAspectTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\EnvironmentSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;
use Profile;
use ProfileRight;

/**
 * Issue #1506 (lot 1) : aspects et impacts environnementaux (ISO 14001, 6.1.2). Droit de la rubrique
 * « Environnement », accès à ISO 14001 et norme active exigés ensemble ; droit donné au seul
 * Super-Admin ; significativité calculée à l'enregistrement (score, obligation liée, parties
 * intéressées, urgence) ; statut et ce qu'il exige ; non-conformité rattachée à ISO 14001 une seule
 * fois ; liens lisibles ; indicateurs limités aux entités. Données fictives ; aucun libellé comparé.
 */
final class EnvironmentalAspectTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-03-10 09:00:00';

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO14001]));
        $this->rights([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $changes */
    private function rights(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENVIRONMENT  => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            StandardRights::ISO14001    => READ,
            StandardRights::ISO27001    => READ,
            Location::$rightname        => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function aspect(array $input = []): EnvironmentalAspect
    {
        $aspect = new EnvironmentalAspect();
        $id = (int) $aspect->add(array_merge([
            'name'        => 'Consommation fictive 1506',
            'activity'    => 'Salle serveurs fictive',
            'entities_id' => 0,
        ], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($aspect->getFromDB($id));

        return $aspect;
    }

    public function testRightStandardAccessAndActiveStandardAreRequiredTogether(): void
    {
        $this->aspect(['severity' => 4, 'frequency' => 4]);
        $this->assertTrue(EnvironmentalAspect::canView());
        $this->assertArrayHasKey(
            'grcmanager_environmental_aspects_significant',
            EnvironmentalAspectFeature::dashboardCards()
        );
        $this->assertGreaterThanOrEqual(1, EnvironmentalAspect::significantCard()['number']);
        $this->assertArrayHasKey('environmentalaspect', EnvironmentalAspectFeature::pageHelp());
        ActiveStandards::checkFor(EnvironmentalAspect::class);
        $this->assertNotEmpty(EnvironmentalAspect::getMenuContent());

        $this->rights([SectionRights::ENVIRONMENT => 0]);
        $this->assertFalse(EnvironmentalAspect::canView());
        $this->assertSame([], EnvironmentalAspectFeature::dashboardCards());
        $this->assertSame(['number' => 0, 'url' => ''], array_intersect_key(
            EnvironmentalAspect::significantCard(),
            ['number' => 0, 'url' => '']
        ));
        $this->assertSame(0, EnvironmentalAspect::indicators()['total']);

        $this->rights([StandardRights::ISO14001 => 0]);
        $this->assertFalse(EnvironmentalAspect::canView());
        $this->assertFalse(EnvironmentalAspect::canCreate());
        $this->assertEmpty(EnvironmentalAspect::getMenuContent());

        // Norme ISO 14001 inactive : rien n'apparaît, même avec tous les droits.
        $this->rights([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(EnvironmentalAspect::canView());
        $this->assertNotContains(SectionRights::ENVIRONMENT, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertFalse(EnvironmentSection::enabled());
        $this->assertNotContains(EnvironmentalAspect::class, Sections::menuToAdd()[Sections::GRC] ?? []);
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(EnvironmentalAspect::class);
    }

    public function testSectionAndProfileRowFollowIso14001(): void
    {
        $this->assertSame(SectionRights::ENVIRONMENT, EnvironmentSection::right());
        $this->assertSame(EnvironmentalAspect::class, EnvironmentSection::parent());
        $this->assertNotSame('', EnvironmentSection::title());
        $this->assertSame(StandardRules::ISO14001, SectionRights::standard(SectionRights::ENVIRONMENT));
        $this->assertSame('', SectionRights::source(SectionRights::ENVIRONMENT));
        $this->assertContains(SectionRights::ENVIRONMENT, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertTrue(EnvironmentSection::enabled());
        $this->assertContains(EnvironmentalAspect::class, Sections::menuToAdd()[Sections::GRC] ?? []);
    }

    public function testOnlyTheSuperAdminReceivesTheEnvironmentRight(): void
    {
        global $DB;

        $manager = (int) (new Profile())->add(['name' => 'PHPUnit 1506 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($manager, [
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
        ]);
        $DB->delete('glpi_profilerights', ['name' => SectionRights::ENVIRONMENT]);
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $holders = [];
        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => SectionRights::ENVIRONMENT]]);
        foreach ($rows as $row) {
            if ((int) $row['rights'] > 0) {
                $holders[] = (int) $row['profiles_id'];
            }
        }
        $superAdmin = $DB->request([
            'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin'],
        ])->current();
        $this->assertSame([(int) $superAdmin['id']], $holders);
    }

    public function testSignificanceIsComputedOnSave(): void
    {
        $low = $this->aspect([
            'severity' => 2, 'frequency' => 2, 'score' => 16, 'is_significant' => 1, 'aspect_category' => 'lava',
            'situation' => 'odd', 'aspect_scope' => 'x', 'control_level' => 'x', 'status' => 'x',
        ]);
        $this->assertSame(4, (int) $low->fields['score'], 'Score calculé, jamais saisi.');
        $this->assertSame(0, (int) $low->fields['is_significant']);
        $this->assertSame(Rules::CATEGORY_OTHER, $low->fields['aspect_category']);
        $this->assertSame(Rules::SITUATION_NORMAL, $low->fields['situation']);
        $this->assertSame(Rules::SCOPE_DIRECT, $low->fields['aspect_scope']);
        $this->assertSame(Rules::CONTROL_NONE, $low->fields['control_level']);
        $this->assertSame(Rules::STATUS_IDENTIFIED, $low->fields['status']);
        $this->assertGreaterThan(0, (int) $low->fields['users_id']);

        $id = (int) $low->getID();
        $this->assertTrue($low->update(['id' => $id, 'stakeholder_concern' => 'on']));
        $this->assertTrue($low->getFromDB($id));
        $this->assertSame(1, (int) $low->fields['is_significant'], 'Attente des parties intéressées.');
        $this->assertTrue($low->update(['id' => $id, 'stakeholder_concern' => 0]));
        $this->assertTrue($low->getFromDB($id));
        $this->assertSame(0, (int) $low->fields['is_significant']);

        $obligation = (int) (new ComplianceObligation())->add([
            'title' => 'Obligation fictive 1506', 'type' => 'legal', 'compliance_status' => 'compliant',
            'users_id' => (int) $_SESSION['glpiID'], 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $obligation);
        ItemStandard::set(ComplianceObligation::class, $obligation, [StandardRules::ISO14001]);
        $this->assertTrue($low->update(['id' => $id, 'complianceobligations_id' => $obligation]));
        $this->assertTrue($low->getFromDB($id));
        $this->assertSame(1, (int) $low->fields['is_significant'], 'Obligation de conformité liée.');
        $this->assertFalse(
            $low->update(['id' => $id, 'complianceobligations_id' => $obligation + 999999]),
            'Obligation illisible.'
        );

        $emergency = $this->aspect(['situation' => Rules::SITUATION_EMERGENCY, 'severity' => 3, 'frequency' => 1]);
        $this->assertSame(1, (int) $emergency->fields['is_significant'], 'Urgence grave.');
        $this->assertSame(3, (int) $emergency->fields['score']);
    }

    public function testStatusRequirementsAndReviewDate(): void
    {
        $this->freezeClock((int) strtotime(self::TODAY));
        $item = new EnvironmentalAspect();
        $this->assertFalse($item->add(['name' => ' ', 'activity' => 'Atelier fictif', 'entities_id' => 0]));
        $this->assertFalse($item->add(['name' => 'Rejet fictif', 'activity' => '', 'entities_id' => 0]));
        $this->assertFalse($item->add([
            'name' => 'Rejet fictif', 'activity' => 'Atelier fictif', 'last_review_date' => '2026-03-11',
        ]), 'Revue dans le futur.');
        $this->assertFalse($item->add([
            'name' => 'Rejet fictif', 'activity' => 'Atelier fictif', 'status' => Rules::STATUS_CONTROLLED,
        ]), 'Maîtrisé sans moyens de maîtrise.');

        $aspect = $this->aspect(['severity' => 4, 'frequency' => 3, 'last_review_date' => '2026-03-10']);
        $id = (int) $aspect->getID();
        $this->assertFalse($aspect->update(['id' => $id, 'status' => Rules::STATUS_ACTIONS]));
        $this->assertTrue($aspect->update([
            'id' => $id, 'status' => Rules::STATUS_ACTIONS, 'planned_actions' => 'Virtualisation fictive',
            'action_due_date' => '2026-09-30',
        ]));
        $this->assertFalse($aspect->update([
            'id' => $id, 'status' => Rules::STATUS_CONTROLLED, 'existing_controls' => 'Sonde fictive',
            'control_level' => Rules::CONTROL_PARTIAL,
        ]), 'Maîtrise partielle.');
        $this->assertTrue($aspect->update([
            'id' => $id, 'status' => Rules::STATUS_CONTROLLED, 'existing_controls' => 'Sonde fictive',
            'control_level' => Rules::CONTROL_EFFECTIVE, 'users_id' => 999999,
        ]));
        $this->assertTrue($aspect->getFromDB($id));
        $this->assertNotSame(999999, (int) $aspect->fields['users_id'], 'Saisi par ne change pas.');

        ob_start();
        $aspect->showForm($id);
        (new EnvironmentalAspect())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('complianceobligations_id', $html);
        $this->assertStringContainsString('Virtualisation fictive', $html);
    }

    public function testNonconformityCreatedOnceAndAttachedToIso14001(): void
    {
        $aspect = $this->aspect([
            'severity' => 4, 'frequency' => 4, 'impact' => 'Impact fictif', 'existing_controls' => 'Bac fictif',
        ]);
        ob_start();
        $aspect->showForm((int) $aspect->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('alert-warning', $html, 'Significatif sans maîtrise ni action.');

        $this->assertTrue($aspect->canCreateNonconformity());
        $ncId = $aspect->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO14001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(EnvironmentalAspect::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertStringContainsString('Bac fictif', (string) $nc->fields['description']);
        $this->assertSame(0, $aspect->createNonconformity(), 'Une seule non-conformité.');

        $other = $this->aspect();
        $this->rights([Location::$rightname => 0]);
        $this->assertFalse($other->update(['id' => (int) $other->getID(), 'locations_id' => 999999]));
        $this->rights([SectionRights::IMPROVEMENT => READ]);
        $this->assertSame(0, $other->createNonconformity());
    }

    public function testIndicatorsStayWithinTheSessionEntities(): void
    {
        $this->freezeClock((int) strtotime(self::TODAY));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1506 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1506 B ' . bin2hex(random_bytes(3)));
        $this->aspect(['entities_id' => $entityA, 'severity' => 4, 'frequency' => 4]);
        $this->aspect([
            'entities_id' => $entityA, 'severity' => 3, 'frequency' => 3, 'status' => Rules::STATUS_ACTIONS,
            'planned_actions' => 'Action fictive', 'action_due_date' => '2026-03-01',
        ]);
        $this->aspect(['entities_id' => $entityA, 'situation' => Rules::SITUATION_EMERGENCY, 'severity' => 2]);
        $this->aspect(['entities_id' => $entityB, 'severity' => 4, 'frequency' => 4]);

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $_SESSION['glpiactive_entity'] = $entityA;
        $this->assertSame([
            'total' => 3, 'significant' => 2, 'needs_action' => 1, 'emergency' => 1, 'actions_overdue' => 1,
        ], EnvironmentalAspect::indicators());

        ob_start();
        EnvironmentalAspect::showOverview();
        $this->assertStringContainsString('grc-environmental-aspects', (string) ob_get_clean());
        $this->assertStringContainsString(
            'criteria',
            EnvironmentalAspect::filteredUrl(EnvironmentalAspect::SEARCH_SIGNIFICANT, '1')
        );
    }

    public function testSearchOptionsLabelsAndInstall(): void
    {
        global $DB;

        $ids = array_column((new EnvironmentalAspect())->rawSearchOptions(), 'id');
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 16, 17, 18, 19, 21, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertSame(count($ids), count(array_unique($ids)));
        foreach (
            [
                'is_significant' => ['1', 'bg-red-subtle'], 'status' => ['controlled', 'text-green-emphasis'],
                'situation' => ['emergency', 'bg-red-subtle'],
            ] as $field => [$value, $class]
        ) {
            $this->assertStringContainsString(
                $class,
                EnvironmentalAspect::getSpecificValueToDisplay($field, [$field => $value])
            );
        }
        $plain = ['aspect_category' => 'air', 'aspect_scope' => 'indirect', 'control_level' => 'partial'];
        foreach ($plain as $field => $value) {
            $this->assertNotSame('', EnvironmentalAspect::getSpecificValueToDisplay($field, [$field => $value]));
        }
        $select = EnvironmentalAspect::getSpecificValueToSelect('situation', 'criteria[0][value]', 'normal');
        $this->assertStringContainsString('criteria[0][value]', $select);
        $this->assertCount(count(Rules::CATEGORIES), EnvironmentalAspect::categoryLabels());
        $this->assertCount(count(Rules::SITUATIONS), EnvironmentalAspect::situationLabels());
        $this->assertCount(count(Rules::REASONS), EnvironmentalAspect::reasonLabels());
        $this->assertCount(Rules::SCALE_MAX, EnvironmentalAspect::severityScale());
        $this->assertCount(Rules::SCALE_MAX, EnvironmentalAspect::frequencyScale());

        $this->assertTrue($DB->tableExists(EnvironmentalAspectTables::TABLE));
        EnvironmentalAspectTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(EnvironmentalAspectTables::TABLE, 'is_significant'));
        $this->assertSame([EnvironmentalAspect::class], EnvironmentalAspectTables::pluginClasses());
    }
}
