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
use GlpiPlugin\Grcmanager\Feature\OccupationalRiskFeature;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\OccupationalRiskTables;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\HseSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Hse\OccupationalRiskRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;
use Profile;
use ProfileRight;

/**
 * Issue #1508 (lot 1) : dangers et risques professionnels (ISO 45001, 6.1.2). Droit de la rubrique
 * « Santé et sécurité au travail », accès à ISO 45001 et norme active exigés ensemble ; droit donné au
 * seul Super-Admin ; règles à l'enregistrement (cotations, scores, statut) ; non-conformité rattachée
 * à ISO 45001 une seule fois ; liens lisibles ; indicateurs limités aux entités. Données fictives ;
 * aucun libellé comparé.
 */
final class OccupationalRiskTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO45001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $override */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::HSE         => ALLSTANDARDRIGHT,
            StandardRights::ISO45001   => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Location::$rightname       => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** Session limitée à l'entité $entityId. */
    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiactive_entity'] = $entityId;
    }

    /** @param array<string, mixed> $input */
    private function newRisk(array $input = []): OccupationalRisk
    {
        $item = new OccupationalRisk();
        $id = (int) $item->add($input + [
            'name' => 'Risque fictif 1508', 'work_unit' => 'Entrepot fictif', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    public function testSectionRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $this->newRisk(['severity' => 4, 'probability' => 4]);
        $this->assertTrue(OccupationalRisk::canView());
        $this->assertArrayHasKey('grcmanager_occupational_risks_high', OccupationalRiskFeature::dashboardCards());
        $this->assertGreaterThanOrEqual(1, OccupationalRisk::highRisksCard()['number']);
        $this->assertNotSame('', OccupationalRisk::highRisksCard()['url']);
        $this->assertArrayHasKey('occupationalrisk', OccupationalRiskFeature::pageHelp());
        ActiveStandards::checkFor(OccupationalRisk::class);
        $this->assertNotEmpty(OccupationalRisk::getMenuContent());

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::HSE => 0]);
        $this->assertFalse(OccupationalRisk::canView());
        $this->assertSame([], OccupationalRiskFeature::dashboardCards());
        $this->assertSame(0, OccupationalRisk::highRisksCard()['number']);
        $this->assertSame('', OccupationalRisk::highRisksCard()['url']);
        $this->assertSame(0, OccupationalRisk::indicators()['total']);

        // Sans l'accès à ISO 45001.
        $this->grant([StandardRights::ISO45001 => 0]);
        $this->assertFalse(OccupationalRisk::canView());
        $this->assertFalse(OccupationalRisk::canCreate());
        $this->assertEmpty(OccupationalRisk::getMenuContent());
        try {
            ActiveStandards::checkFor(OccupationalRisk::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Norme ISO 45001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(OccupationalRisk::canView());
        $this->assertSame([], OccupationalRiskFeature::dashboardCards());
        $this->assertNotContains(SectionRights::HSE, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertFalse(HseSection::enabled());
        $this->assertNotContains(OccupationalRisk::class, Sections::menuToAdd()[Sections::GRC] ?? []);
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(OccupationalRisk::class);
    }

    public function testTheSectionAndTheProfileRowFollowTheStandard(): void
    {
        $this->assertSame(SectionRights::HSE, HseSection::right());
        $this->assertSame(OccupationalRisk::class, HseSection::parent());
        $this->assertNotSame('', HseSection::title());
        $this->assertSame(StandardRules::ISO45001, SectionRights::standard(SectionRights::HSE));
        $this->assertSame('', SectionRights::source(SectionRights::HSE));
        $this->assertContains(SectionRights::HSE, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertTrue(HseSection::enabled());
        $this->assertContains(OccupationalRisk::class, Sections::menuToAdd()[Sections::GRC] ?? []);
    }

    public function testTheHseRightIsGivenToTheSuperAdminOnly(): void
    {
        global $DB;

        $general = (int) (new Profile())->add([
            'name' => 'PHPUnit 1508 gestion ' . mt_rand(), 'interface' => 'central',
        ]);
        ProfileRight::updateProfileRights($general, [
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
        ]);
        $DB->delete('glpi_profilerights', ['name' => SectionRights::HSE]);

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $granted = [];
        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => SectionRights::HSE]]);
        foreach ($rows as $row) {
            if ((int) $row['rights'] !== 0) {
                $granted[(int) $row['profiles_id']] = (int) $row['rights'];
            }
        }
        $superAdmin = (int) $DB->request([
            'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin'],
        ])->current()['id'];
        $this->assertSame([$superAdmin => ALLSTANDARDRIGHT], $granted);
    }

    public function testRulesAreEnforcedOnSave(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $item = new OccupationalRisk();
        $this->assertFalse($item->add(['name' => '  ', 'work_unit' => 'Atelier', 'entities_id' => 0]));
        $this->assertFalse($item->add(['name' => 'Chute', 'work_unit' => ' ', 'entities_id' => 0]));
        $this->assertFalse($item->add([
            'name' => 'Chute', 'work_unit' => 'Atelier', 'severity' => 3, 'probability' => 3,
            'residual_severity' => 2,
        ]), 'Cotation résiduelle incomplète.');
        $this->assertFalse($item->add([
            'name' => 'Chute', 'work_unit' => 'Atelier', 'severity' => 1, 'probability' => 1,
            'residual_severity' => 2, 'residual_probability' => 2,
        ]), 'Résiduel au-dessus de l\'initial.');
        $this->assertFalse($item->add([
            'name' => 'Chute', 'work_unit' => 'Atelier', 'last_review_date' => '2026-03-11',
        ]), 'Mise à jour dans le futur.');
        $this->assertFalse($item->add([
            'name' => 'Chute', 'work_unit' => 'Atelier', 'status' => Rules::STATUS_CONTROLLED,
        ]), 'Maîtrisé sans mesures ni cotation résiduelle.');

        $risk = $this->newRisk([
            'hazard_category' => 'meteor', 'status' => 'bogus', 'severity' => '9', 'probability' => '3',
            'measure_type' => 'magic', 'exposed_count' => '-4', 'initial_score' => 1, 'current_level' => 'low',
        ]);
        $this->assertSame(Rules::CATEGORY_OTHER, $risk->fields['hazard_category']);
        $this->assertSame(Rules::STATUS_IDENTIFIED, $risk->fields['status']);
        $this->assertSame(4, (int) $risk->fields['severity']);
        $this->assertSame(12, (int) $risk->fields['initial_score'], 'Score calculé, jamais saisi.');
        $this->assertSame(Rules::LEVEL_HIGH, $risk->fields['current_level']);
        $this->assertSame('', $risk->fields['measure_type']);
        $this->assertSame(0, (int) $risk->fields['exposed_count']);
        $this->assertGreaterThan(0, (int) $risk->fields['users_id']);

        // Actions en cours : actions prévues et échéance ; puis maîtrisé avec la cotation résiduelle.
        $id = (int) $risk->getID();
        $this->assertFalse($risk->update(['id' => $id, 'status' => Rules::STATUS_ACTIONS]));
        $this->assertTrue($risk->update([
            'id' => $id, 'status' => Rules::STATUS_ACTIONS, 'planned_actions' => 'Garde-corps fictif',
            'action_due_date' => '2026-06-30', 'measure_type' => Rules::MEASURE_COLLECTIVE,
        ]));
        $this->assertTrue($risk->update([
            'id' => $id, 'status' => Rules::STATUS_CONTROLLED, 'existing_measures' => 'Garde-corps posé',
            'residual_severity' => 4, 'residual_probability' => 1, 'last_review_date' => '2026-03-10',
            'users_id' => 999999,
        ]));
        $this->assertTrue($risk->getFromDB($id));
        $this->assertSame(4, (int) $risk->fields['residual_score']);
        $this->assertSame(Rules::LEVEL_MEDIUM, $risk->fields['current_level']);
        $this->assertNotSame(999999, (int) $risk->fields['users_id'], 'Saisi par ne change pas.');

        // Fiche (gabarit compilé) et fiche nouvelle.
        ob_start();
        $risk->showForm($id);
        (new OccupationalRisk())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('residual_probability', $html);
        $this->assertStringContainsString('Garde-corps fictif', $html);
    }

    public function testANonconformityIsCreatedOnceAndLinksAreChecked(): void
    {
        $risk = $this->newRisk([
            'severity' => 4, 'probability' => 3, 'measure_type' => Rules::MEASURE_INDIVIDUAL,
            'existing_measures' => 'Gants fictifs', 'planned_actions' => 'Capotage fictif',
        ]);
        $this->assertTrue($risk->canCreateNonconformity());
        $ncId = $risk->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, (int) $risk->fields['nonconformities_id']);
        $this->assertSame([StandardRules::ISO45001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(OccupationalRisk::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertStringContainsString('Capotage fictif', (string) $nc->fields['description']);
        $this->assertFalse($risk->canCreateNonconformity());
        $this->assertSame(0, $risk->createNonconformity(), 'Une seule non-conformité.');

        // Fiche : protection individuelle seule sur un risque élevé, non-conformité liée.
        ob_start();
        $risk->showForm((int) $risk->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString('nonconformities_id', $html);

        // Lieu illisible : refusé.
        $second = $this->newRisk();
        $location = new Location();
        $locationId = (int) $location->add(['name' => 'Lieu fictif 1508', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $locationId);
        $this->assertTrue($second->update(['id' => (int) $second->getID(), 'locations_id' => $locationId]));
        $this->grant([Location::$rightname => 0]);
        $this->assertFalse($second->update(['id' => (int) $second->getID(), 'locations_id' => $locationId + 99999]));
        $this->grant([]);

        // Sans le droit de créer une non-conformité, rien n'est créé.
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertFalse($second->canCreateNonconformity());
        $this->assertSame(0, $second->createNonconformity());
    }

    public function testIndicatorsAreLimitedToTheEntities(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1508 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1508 B ' . bin2hex(random_bytes(3)));
        $this->newRisk(['entities_id' => $entityA, 'severity' => 4, 'probability' => 3]);
        $this->newRisk([
            'entities_id' => $entityA, 'severity' => 2, 'probability' => 2, 'status' => Rules::STATUS_ACTIONS,
            'planned_actions' => 'Action fictive', 'action_due_date' => '2026-03-01',
            'last_review_date' => '2026-01-15',
        ]);
        $this->newRisk([
            'entities_id' => $entityA, 'severity' => 1, 'probability' => 2, 'last_review_date' => '2025-01-15',
        ]);
        $this->newRisk(['entities_id' => $entityB, 'severity' => 4, 'probability' => 4]);

        $this->onlyEntity($entityA);
        $indicators = OccupationalRisk::indicators();
        $this->assertSame(1, $indicators['levels'][Rules::LEVEL_HIGH]);
        $this->assertSame(1, $indicators['levels'][Rules::LEVEL_MEDIUM]);
        $this->assertSame(1, $indicators['levels'][Rules::LEVEL_LOW]);
        $this->assertSame(3, $indicators['total']);
        $this->assertSame(1, $indicators['actions_overdue']);
        $this->assertSame(2, $indicators['review_due'], 'Jamais mis à jour, ou il y a plus de 12 mois.');

        ob_start();
        OccupationalRisk::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-occupational-risks', $html);
        $url = OccupationalRisk::listUrl(OccupationalRisk::SEARCH_LEVEL, Rules::LEVEL_HIGH);
        $this->assertStringContainsString('criteria', $url);
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new OccupationalRisk())->rawSearchOptions(), 'id');
        foreach ([1, 2, OccupationalRisk::SEARCH_LEVEL, OccupationalRisk::SEARCH_STATUS, 5, 6, 7, 8, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertStringContainsString(
            'bg-red-subtle',
            OccupationalRisk::getSpecificValueToDisplay('current_level', ['current_level' => Rules::LEVEL_HIGH])
        );
        $this->assertStringContainsString(
            'text-green-emphasis',
            OccupationalRisk::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_CONTROLLED])
        );
        $this->assertNotSame(
            '',
            OccupationalRisk::getSpecificValueToDisplay('hazard_category', ['hazard_category' => 'falls'])
        );
        $this->assertSame('', OccupationalRisk::getSpecificValueToDisplay('measure_type', ['measure_type' => '']));
        $this->assertNotSame(
            '',
            OccupationalRisk::getSpecificValueToDisplay('measure_type', ['measure_type' => 'avoid'])
        );
        $select = OccupationalRisk::getSpecificValueToSelect('current_level', 'criteria[0][value]', 'high');
        $this->assertStringContainsString('criteria[0][value]', $select);
        $this->assertSame(count(Rules::CATEGORIES), count(OccupationalRisk::categoryLabels()));
        $this->assertSame(count(Rules::MEASURES), count(OccupationalRisk::measureLabels()));
        $this->assertSame(count(Rules::STATUSES), count(OccupationalRisk::statusLabels()));
        $this->assertSame(count(Rules::LEVELS), count(OccupationalRisk::levelLabels()));
        $this->assertCount(Rules::MAX_RATING, OccupationalRisk::severityLabels());
        $this->assertCount(Rules::MAX_RATING, OccupationalRisk::probabilityLabels());
        $this->assertNotSame('', OccupationalRisk::getMenuName());
    }

    public function testInstallIsReplayable(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(OccupationalRiskTables::TABLE));
        OccupationalRiskTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(OccupationalRiskTables::TABLE, 'residual_score'));
        $this->assertSame([OccupationalRisk::class], OccupationalRiskTables::pluginClasses());
    }
}
