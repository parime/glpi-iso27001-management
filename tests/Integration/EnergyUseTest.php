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
use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\Feature\EnergyFeature;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\Iso50001Requirements;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\EnergySection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyUseRules as Rules;
use GlpiPlugin\Grcmanager\Services\Energy\Iso50001ClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;
use Profile;
use ProfileRight;

/**
 * Issue #1812 : norme ISO 50001 et usages énergétiques significatifs (6.3). Norme activable, droit de
 * la rubrique et accès à la norme exigés ensemble ; rubrique, ligne de profil et droit donné au seul
 * Super-Admin ; saisie vérifiée (raison d'un usage significatif, consommation, revue) ; prochaine revue
 * calculée ; liens oubliés à la suppression ; non-conformité rattachée à ISO 50001 ; compteurs limités
 * aux entités ; page des exigences. Données fictives ; aucun libellé comparé.
 */
final class EnergyUseTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = '2026-03-10 09:00:00';

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO50001]));
        $this->rights([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->freezeClock((int) strtotime(self::NOW));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $changes */
    private function rights(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENERGY       => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            StandardRights::ISO50001    => READ,
            StandardRights::ISO27001    => READ,
            Location::$rightname        => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function energyUse(array $input = []): EnergyUse
    {
        $use = new EnergyUse();
        $id = (int) $use->add(array_merge(['name' => 'Salle serveurs fictive 1812', 'entities_id' => 0], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($use->getFromDB($id));

        return $use;
    }

    public function testRightStandardAccessAndActiveStandardAreRequiredTogether(): void
    {
        $this->energyUse(['is_significant' => 1, 'significance_reason' => Rules::REASON_CONSUMPTION]);
        $this->assertTrue(EnergyUse::canView());
        $this->assertTrue(EnergyIndicator::canView());
        $this->assertTrue(EnergyAction::canView());
        $cards = EnergyFeature::dashboardCards();
        $expected = [
            'grcmanager_energy_significant_uses', 'grcmanager_energy_measures_due',
            'grcmanager_energy_uses_without_reading', 'grcmanager_energy_actions_overdue',
        ];
        $this->assertSame($expected, array_keys($cards));
        $this->assertGreaterThanOrEqual(1, EnergyUse::significantCard()['number']);
        $pages = ['energyuse', 'energyindicator', 'energyconsumption', 'energyaction', 'iso50001requirement'];
        foreach ($pages as $page) {
            $this->assertArrayHasKey($page, EnergyFeature::pageHelp());
        }
        ActiveStandards::checkFor(EnergyUse::class);
        $this->assertNotEmpty(EnergyUse::getMenuContent());

        $this->rights([SectionRights::ENERGY => 0]);
        $this->assertFalse(EnergyUse::canView());
        $this->assertSame([], EnergyFeature::dashboardCards());
        $this->assertSame('', EnergyUse::significantCard()['url']);
        $this->assertSame(0, EnergyUse::indicators()['total']);

        $this->rights([StandardRights::ISO50001 => 0]);
        $this->assertFalse(EnergyUse::canView());
        $this->assertFalse(EnergyAction::canCreate());
        $this->assertEmpty(EnergyUse::getMenuContent());

        // Norme ISO 50001 inactive : rien n'apparaît, même avec tous les droits.
        $this->rights([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(EnergyIndicator::canView());
        $this->assertNotContains(SectionRights::ENERGY, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertNotContains(StandardRights::ISO50001, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertFalse(EnergySection::enabled());
        $this->assertNotContains(EnergyUse::class, Sections::menuToAdd()[Sections::GRC] ?? []);
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(EnergyUse::class);
    }

    public function testStandardSectionAndProfileRowFollowIso50001(): void
    {
        $this->assertTrue(StandardRules::isKnown(StandardRules::ISO50001));
        $this->assertSame(StandardRights::ISO50001, StandardRights::rightOf(StandardRules::ISO50001));
        $this->assertNotSame('', ActiveStandards::label(StandardRules::ISO50001));
        $this->assertSame(SectionRights::ENERGY, EnergySection::right());
        $this->assertSame(EnergyUse::class, EnergySection::parent());
        $this->assertNotSame('', EnergySection::title());
        $this->assertSame(StandardRules::ISO50001, SectionRights::standard(SectionRights::ENERGY));
        $this->assertSame('', SectionRights::source(SectionRights::ENERGY));
        $matrix = array_column(GrcProfile::getRightsMatrix(), 'field');
        $this->assertContains(SectionRights::ENERGY, $matrix);
        $this->assertContains(StandardRights::ISO50001, $matrix);
        $this->assertTrue(EnergySection::enabled());
        $this->assertContains(EnergyUse::class, Sections::menuToAdd()[Sections::GRC] ?? []);
        $this->assertLessThanOrEqual(Sections::MAX_PAGES, count(EnergySection::pages()));
    }

    public function testOnlyTheSuperAdminReceivesTheEnergyRight(): void
    {
        global $DB;

        $manager = (int) (new Profile())->add(['name' => 'PHPUnit 1812 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($manager, [
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
        ]);
        $DB->delete('glpi_profilerights', ['name' => SectionRights::ENERGY]);
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $holders = [];
        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => SectionRights::ENERGY]]);
        foreach ($rows as $row) {
            if ((int) $row['rights'] > 0) {
                $holders[] = (int) $row['profiles_id'];
            }
        }
        $this->assertNotContains($manager, $holders);
        $this->assertNotEmpty($holders);
    }

    public function testInputRulesAndNextReview(): void
    {
        $item = new EnergyUse();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]));
        $this->assertFalse($item->add(['name' => 'Usage fictif', 'is_significant' => 1]), 'Raison exigée.');
        $this->assertFalse($item->add(['name' => 'Usage fictif', 'annual_consumption' => '-5']));
        $this->assertFalse($item->add(['name' => 'Usage fictif', 'last_review_date' => '2026-03-11']));
        $this->assertFalse($item->add(['name' => 'Usage fictif', 'locations_id' => 99999999]));

        $use = $this->energyUse([
            'energy_type' => 'coal', 'use_category' => 'odd', 'review_months' => '99',
            'annual_consumption' => '120 000,5', 'next_review_date' => '2030-01-01',
        ]);
        $this->assertSame(Rules::ENERGY_OTHER, $use->fields['energy_type']);
        $this->assertSame(Rules::USE_OTHER, $use->fields['use_category']);
        $this->assertSame(Rules::MAX_REVIEW_MONTHS, (int) $use->fields['review_months']);
        $this->assertEqualsWithDelta(120000.5, (float) $use->fields['annual_consumption'], 0.001);
        $this->assertNull($use->fields['next_review_date'], 'Jamais revu : rien de calculé.');
        $this->assertSame(0, (int) $use->fields['is_significant']);
        $this->assertGreaterThan(0, (int) $use->fields['users_id']);

        $id = (int) $use->getID();
        $this->assertTrue($use->update([
            'id' => $id, 'is_significant' => 1, 'significance_reason' => Rules::REASON_BOTH,
            'review_months' => 12, 'last_review_date' => '2026-01-31', 'users_id' => 999999,
        ]));
        $this->assertTrue($use->getFromDB($id));
        $this->assertSame('2027-01-31', $use->fields['next_review_date']);
        $this->assertNotSame(999999, (int) $use->fields['users_id']);
        $this->assertSame(Rules::STATE_REVIEWED, Rules::state($use->fields, '2026-03-10'));

        ob_start();
        $use->showForm($id);
        (new EnergyUse())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('energyindicator.form.php', $html);
        $this->assertStringContainsString('energyaction.form.php', $html);
        $this->assertStringContainsString('ti-bolt', $html);
    }

    public function testPurgeForgetsLinksAndNonconformity(): void
    {
        $use = $this->energyUse(['is_significant' => 1, 'significance_reason' => Rules::REASON_CONSUMPTION]);
        $useId = (int) $use->getID();
        $indicatorId = (int) (new EnergyIndicator())->add([
            'name' => 'IPE fictif 1812', 'entities_id' => 0, EnergyUse::FK => $useId,
        ]);
        $actionId = (int) (new EnergyAction())->add([
            'name' => 'Action fictive 1812', 'entities_id' => 0, EnergyUse::FK => $useId,
            EnergyIndicator::FK => $indicatorId,
        ]);
        $this->assertGreaterThan(0, $actionId);
        $this->assertArrayHasKey($useId, EnergyUse::linkChoices(EnergyUse::class));
        $this->assertSame('Salle serveurs fictive 1812', EnergyUse::linked(EnergyUse::class, $useId)['name'] ?? '');

        $ncId = $use->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO50001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(EnergyUse::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame(0, $use->createNonconformity(), 'Une seule non-conformité.');

        $this->assertTrue($use->delete(['id' => $useId], true));
        $indicator = new EnergyIndicator();
        $this->assertTrue($indicator->getFromDB($indicatorId));
        $this->assertSame(0, (int) $indicator->fields[EnergyUse::FK]);
        $action = new EnergyAction();
        $this->assertTrue($action->getFromDB($actionId));
        $this->assertSame(0, (int) $action->fields[EnergyUse::FK]);

        $this->assertTrue($indicator->delete(['id' => $indicatorId], true));
        $this->assertTrue($action->getFromDB($actionId));
        $this->assertSame(0, (int) $action->fields[EnergyIndicator::FK]);
    }

    public function testCountersAreLimitedToTheEntities(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1812 energie A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1812 energie B ' . bin2hex(random_bytes(3)));
        $significant = ['is_significant' => 1, 'significance_reason' => Rules::REASON_CONSUMPTION];
        $covered = $this->energyUse($significant + [
            'entities_id' => $entityA, 'annual_consumption' => 1000, 'last_review_date' => '2026-01-01',
        ]);
        $this->energyUse($significant + ['entities_id' => $entityA, 'annual_consumption' => 500]);
        $this->energyUse(['entities_id' => $entityA, 'annual_consumption' => 250]);
        $this->energyUse($significant + ['entities_id' => $entityB, 'annual_consumption' => 9000]);
        (new EnergyIndicator())->add([
            'name' => 'IPE fictif A', 'entities_id' => $entityA, EnergyUse::FK => (int) $covered->getID(),
        ]);

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $_SESSION['glpiactive_entity'] = $entityA;
        $this->assertSame(
            ['total' => 3, 'significant' => 2, 'review_due' => 1, 'uncovered' => 1, 'significant_kwh' => 1500.0],
            EnergyUse::indicators()
        );
        ob_start();
        EnergyUse::showOverview();
        $this->assertStringContainsString('grc-energy-uses', (string) ob_get_clean());

        // Page des exigences : 29 exigences, écrans ouverts à la session, consommation enregistrée en TJ.
        $data = Iso50001Requirements::data();
        $this->assertSame(count(Iso50001ClauseCatalog::SUBCLAUSES), $data['total']);
        $this->assertCount(count(Iso50001ClauseCatalog::CLAUSES), $data['clauses']);
        $this->assertGreaterThan(0, $data['covered']);
        $this->assertSame(Iso50001ClauseCatalog::EU_DIRECTIVE_URL, $data['directive_url']);
        $this->assertNotSame('', $data['recorded_tj']);
        foreach ($data['clauses'] as $clause) {
            foreach ($clause['rows'] as $row) {
                $this->assertNotSame('', $row['title'], $row['code']);
            }
        }
        $planning = $data['clauses'][2]['rows'];
        $this->assertSame('6.3', $planning[2]['code']);
        $this->assertTrue($planning[2]['screen']['own'] ?? false);
        $this->assertCount(29, Iso50001Requirements::titles());

        // Sans la rubrique, aucun écran propre n'est proposé ni aucune consommation affichée.
        $this->rights([SectionRights::ENERGY => 0]);
        $this->assertNull(Iso50001Requirements::data()['clauses'][2]['rows'][2]['screen']);
        $this->assertSame('', Iso50001Requirements::data()['recorded_tj']);
    }

    public function testSearchOptionsAndInstall(): void
    {
        global $DB;

        // Le cœur retrouve la classe depuis la table (lien du nom dans les listes des autres pages).
        $classes = [EnergyUse::class, EnergyIndicator::class, EnergyAction::class, EnergyConsumption::class];
        foreach ($classes as $class) {
            $this->assertSame($class, (new \DbUtils())->getItemTypeForTable($class::getTable()));
        }
        $ids = array_column((new EnergyUse())->rawSearchOptions(), 'id');
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 11, 12, 13, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertStringContainsString('badge', EnergyUse::getSpecificValueToDisplay('is_significant', 1));
        $this->assertNotSame('', EnergyUse::getSpecificValueToDisplay('energy_type', 'electricity'));
        $this->assertCount(count(Rules::ENERGIES), EnergyUse::energyLabels());
        $this->assertCount(count(Rules::USES), EnergyUse::useLabels());

        $tables = [EnergyTables::USES, EnergyTables::INDICATORS, EnergyTables::ACTIONS, EnergyTables::CONSUMPTIONS];
        foreach ($tables as $table) {
            $this->assertTrue($DB->tableExists($table), $table);
        }
        EnergyTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(EnergyTables::USES, 'next_review_date'));
        $this->assertSame(
            [EnergyUse::class, EnergyIndicator::class, EnergyAction::class, EnergyConsumption::class],
            EnergyTables::pluginClasses()
        );
    }
}
