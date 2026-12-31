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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\CrisisScenario;
use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\EnvironmentalEmergency;
use GlpiPlugin\Grcmanager\Feature\EnvironmentalEmergencyFeature;
use GlpiPlugin\Grcmanager\Install\EnvironmentalEmergencyTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\EnvironmentSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalEmergencyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;

/**
 * Issue #1506 (lot 2) : situations d'urgence environnementales (ISO 14001, 8.2). Mêmes droits que la
 * rubrique ; prochain exercice calculé ; erreurs de saisie (exercice futur, date et résultat ensemble,
 * retour d'expérience) ; aspect et scénario de crise lisibles ; aspect repris de l'adresse ; liens
 * oubliés à la suppression d'un aspect ou d'une obligation ; non-conformité rattachée à ISO 14001 ;
 * indicateurs limités aux entités. Données fictives ; aucun libellé comparé.
 */
final class EnvironmentalEmergencyTest extends GrcmanagerIntegrationTestCase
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
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO14001]));
        $this->allow([]);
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
    private function allow(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENVIRONMENT  => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
            StandardRights::ISO14001    => READ,
            StandardRights::ISO27001    => READ,
            Installer::CONTINUITY_RIGHT => ALLSTANDARDRIGHT,
            Location::$rightname        => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function emergency(array $input = []): EnvironmentalEmergency
    {
        $item = new EnvironmentalEmergency();
        $id = (int) $item->add(array_merge(['name' => 'Fuite fictive 1506', 'entities_id' => 0], $input));
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** @param array<string, mixed> $input */
    private function aspectId(array $input = []): int
    {
        $id = (int) (new EnvironmentalAspect())->add(array_merge([
            'name' => 'Cuve fictive 1506', 'activity' => 'Groupe electrogene fictif', 'entities_id' => 0,
            'situation' => AspectRules::SITUATION_EMERGENCY, 'severity' => 4, 'frequency' => 1,
        ], $input));
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testRightsFollowTheEnvironmentSection(): void
    {
        $this->emergency();
        $this->assertTrue(EnvironmentalEmergency::canView());
        $this->assertArrayHasKey(
            'grcmanager_environmental_exercises_due',
            EnvironmentalEmergencyFeature::dashboardCards()
        );
        $this->assertArrayHasKey('environmentalemergency', EnvironmentalEmergencyFeature::pageHelp());
        $this->assertArrayHasKey(
            EnvironmentalEmergency::class,
            EnvironmentalEmergencyFeature::menuPages()[EnvironmentalAspect::class]
        );
        $this->assertGreaterThanOrEqual(1, EnvironmentalEmergency::exercisesDueCard()['number']);
        $this->assertTrue(EnvironmentSection::hub());
        $this->assertNotSame('', EnvironmentSection::description());

        $this->allow([SectionRights::ENVIRONMENT => 0]);
        $this->assertFalse(EnvironmentalEmergency::canView());
        $this->assertSame([], EnvironmentalEmergencyFeature::dashboardCards());
        $this->assertSame('', EnvironmentalEmergency::exercisesDueCard()['url']);
        $this->assertSame(0, EnvironmentalEmergency::indicators()['total']);

        $this->allow([StandardRights::ISO14001 => 0]);
        $this->assertFalse(EnvironmentalEmergency::canCreate());

        $this->allow([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(EnvironmentalEmergency::canView());
    }

    public function testExerciseRulesOnSave(): void
    {
        $item = new EnvironmentalEmergency();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]));
        $this->assertFalse($item->add([
            'name' => 'Incendie fictif', 'last_exercise_date' => '2026-03-11', 'last_exercise_result' => 'success',
        ]), 'Exercice dans le futur.');
        $this->assertFalse($item->add(['name' => 'Incendie fictif', 'last_exercise_result' => 'success']));
        $this->assertFalse($item->add(['name' => 'Incendie fictif', 'last_exercise_date' => '2026-02-01']));
        $this->assertFalse($item->add([
            'name' => 'Incendie fictif', 'last_exercise_date' => '2026-02-01', 'last_exercise_result' => 'failed',
        ]), 'Retour d\'expérience manquant.');

        $emergency = $this->emergency(['exercise_months' => '99', 'last_exercise_result' => 'odd']);
        $this->assertSame(Rules::MAX_MONTHS, (int) $emergency->fields['exercise_months']);
        $this->assertNull($emergency->fields['next_exercise_date'], 'Jamais exercé.');
        $this->assertGreaterThan(0, (int) $emergency->fields['users_id']);

        $id = (int) $emergency->getID();
        $this->assertTrue($emergency->update([
            'id' => $id, 'exercise_months' => 6, 'last_exercise_date' => '2026-02-01',
            'last_exercise_result' => Rules::RESULT_PARTIAL, 'lessons_learned' => 'Kit absorbant fictif trop loin',
            'next_exercise_date' => '2030-01-01', 'users_id' => 999999,
        ]));
        $this->assertTrue($emergency->getFromDB($id));
        $this->assertSame('2026-08-01', $emergency->fields['next_exercise_date'], 'Calculée, jamais saisie.');
        $this->assertNotSame(999999, (int) $emergency->fields['users_id']);

        ob_start();
        $emergency->showForm($id);
        (new EnvironmentalEmergency())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Kit absorbant fictif trop loin', $html);
        $this->assertStringContainsString('alert-warning', $html, 'Réponse pas encore décrite.');
    }

    public function testLinksAreCheckedPresetAndForgotten(): void
    {
        $aspectId = $this->aspectId();
        $crisisId = (int) (new CrisisScenario())->add([
            'name' => 'Crise fictive 1506', 'entities_id' => 0, 'is_recursive' => 0,
        ]);
        $this->assertGreaterThan(0, $crisisId);
        $emergency = $this->emergency([
            EnvironmentalEmergency::ASPECT_FK => $aspectId, EnvironmentalEmergency::CRISIS_FK => $crisisId,
        ]);
        $id = (int) $emergency->getID();
        $this->assertSame($crisisId, (int) $emergency->fields[EnvironmentalEmergency::CRISIS_FK]);
        $linked = EnvironmentalEmergency::linked(EnvironmentalAspect::class, $aspectId);
        $this->assertSame('Cuve fictive 1506', $linked['name'] ?? '');
        $this->assertArrayHasKey($crisisId, EnvironmentalEmergency::linkChoices(CrisisScenario::class, $crisisId));

        // Sans le droit de la continuité, le scénario de crise n'est ni proposé ni accepté.
        $this->allow([Installer::CONTINUITY_RIGHT => 0]);
        $this->assertSame([0], array_keys(EnvironmentalEmergency::linkChoices(CrisisScenario::class)));
        $this->assertNull(EnvironmentalEmergency::linked(CrisisScenario::class, $crisisId));
        $this->assertFalse($emergency->update([
            'id' => $id, EnvironmentalEmergency::CRISIS_FK => $crisisId + 999999,
        ]));
        $this->allow([]);

        // Aspect repris de l'adresse : nom et lieu préremplis.
        ob_start();
        (new EnvironmentalEmergency())->showForm(-1, [EnvironmentalEmergency::ASPECT_FK => $aspectId]);
        $this->assertStringContainsString('Cuve fictive 1506', (string) ob_get_clean());

        // La fiche de l'aspect en urgence propose de préparer la réponse.
        $aspect = new EnvironmentalAspect();
        $this->assertTrue($aspect->getFromDB($aspectId));
        ob_start();
        $aspect->showForm($aspectId);
        $this->assertStringContainsString('environmentalemergency.form.php', (string) ob_get_clean());

        // Aspect supprimé : la situation d'urgence ne le cite plus.
        $this->assertTrue($aspect->delete(['id' => $aspectId], true));
        $this->assertTrue($emergency->getFromDB($id));
        $this->assertSame(0, (int) $emergency->fields[EnvironmentalEmergency::ASPECT_FK]);
    }

    public function testDeletedObligationNoLongerMakesAnAspectSignificant(): void
    {
        $obligation = new ComplianceObligation();
        $obligationId = (int) $obligation->add([
            'title' => 'Arrete fictif 1506', 'type' => 'legal', 'compliance_status' => 'compliant',
            'users_id' => (int) $_SESSION['glpiID'], 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $obligationId);
        ItemStandard::set(ComplianceObligation::class, $obligationId, [StandardRules::ISO14001]);
        $aspectId = $this->aspectId([
            'situation' => AspectRules::SITUATION_NORMAL, 'severity' => 1, 'complianceobligations_id' => $obligationId,
        ]);
        $aspect = new EnvironmentalAspect();
        $this->assertTrue($aspect->getFromDB($aspectId));
        $this->assertSame(1, (int) $aspect->fields['is_significant']);

        $this->assertTrue($obligation->delete(['id' => $obligationId], true));
        $this->assertTrue($aspect->getFromDB($aspectId));
        $this->assertSame(0, (int) $aspect->fields['complianceobligations_id']);
        $this->assertSame(0, (int) $aspect->fields['is_significant']);
        $this->assertSame([], ItemStandard::of(ComplianceObligation::class, $obligationId));
    }

    public function testNonconformityAndIndicators(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1506 urgences A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1506 urgences B ' . bin2hex(random_bytes(3)));
        $covered = $this->aspectId(['entities_id' => $entityA]);
        $this->aspectId(['entities_id' => $entityA, 'name' => 'Aspect sans reponse fictif']);
        $this->aspectId(['entities_id' => $entityA, 'name' => 'Urgence mineure fictive', 'severity' => 2]);
        $ready = $this->emergency([
            'entities_id' => $entityA, EnvironmentalEmergency::ASPECT_FK => $covered,
            'response_means' => 'Kit fictif', 'response_actions' => 'Contenir', 'alert_contacts' => '18',
            'users_id_owner' => (int) $_SESSION['glpiID'], 'last_exercise_date' => '2025-01-15',
            'last_exercise_result' => Rules::RESULT_SUCCESS,
        ]);
        $this->emergency(['entities_id' => $entityA]);
        $this->emergency(['entities_id' => $entityB]);

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $_SESSION['glpiactive_entity'] = $entityA;
        $this->assertSame(
            ['total' => 2, 'never' => 1, 'overdue' => 1, 'not_ready' => 1, 'uncovered' => 1],
            EnvironmentalEmergency::indicators()
        );
        ob_start();
        EnvironmentalEmergency::showOverview();
        $this->assertStringContainsString('grc-environmental-emergencies', (string) ob_get_clean());
        parse_str((string) parse_url(EnvironmentalEmergency::dueUrl(), PHP_URL_QUERY), $query);
        $this->assertCount(1, $query['criteria'], 'Un seul groupe de critères.');
        $this->assertCount(2, $query['criteria'][0]['criteria']);

        $ncId = $ready->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO14001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(EnvironmentalEmergency::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame(0, $ready->createNonconformity(), 'Une seule non-conformité.');
    }

    public function testSearchOptionsAndInstall(): void
    {
        global $DB;

        $ids = array_column((new EnvironmentalEmergency())->rawSearchOptions(), 'id');
        foreach ([1, 2, 3, 4, 5, 6, 12, 13, 14, 15, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertStringContainsString(
            'bg-red-subtle',
            EnvironmentalEmergency::getSpecificValueToDisplay(
                'last_exercise_result',
                ['last_exercise_result' => 'failed']
            )
        );
        $this->assertSame('', EnvironmentalEmergency::getSpecificValueToDisplay('last_exercise_result', ''));
        $this->assertCount(count(Rules::RESULTS), EnvironmentalEmergency::resultLabels());
        $this->assertCount(4, EnvironmentalEmergency::stateLabels());

        $this->assertTrue($DB->tableExists(EnvironmentalEmergencyTables::TABLE));
        EnvironmentalEmergencyTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(EnvironmentalEmergencyTables::TABLE, 'next_exercise_date'));
        $this->assertSame([EnvironmentalEmergency::class], EnvironmentalEmergencyTables::pluginClasses());
    }
}
