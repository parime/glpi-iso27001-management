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

use GlpiPlugin\Grcmanager\PersonnelCompliance;
use GlpiPlugin\Grcmanager\Services\People\PersonnelComplianceProvider;
use GlpiPlugin\Grcmanager\Services\People\PersonnelComplianceRules as Rules;
use Preference;
use User;

/**
 * Issue #1513 (couverture) : conformité sécurité du personnel (issue #852), données personnelles.
 * Qui voit la fiche d'une personne (elle-même, le gestionnaire habilité dans l'entité, son
 * responsable hiérarchique), qui la modifie, onglets fermés sans droit, liste et exports limités au
 * périmètre, alerte du responsable au plus une fois par semaine et par personne, carte du tableau de
 * bord vide sans droit. Codes et valeurs enregistrées seulement, aucun libellé traduit.
 */
final class PersonnelComplianceScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function userIn(int $entitiesId, string $name, array $fields = []): int
    {
        global $DB;

        $id = $this->createTestUser('PHPU-1513', $name);
        (new \Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => $entitiesId]);
        if ($fields !== []) {
            $DB->update('glpi_users', $fields, ['id' => $id]);
        }

        return $id;
    }

    private function user(int $id): User
    {
        $user = new User();
        $this->assertTrue($user->getFromDB($id));

        return $user;
    }

    private function render(callable $display): string
    {
        ob_start();
        $display();

        return (string) ob_get_clean();
    }

    public function testOnlyTheSupervisorOrAnAuthorisedManagerSeesAnotherPerson(): void
    {
        $entity = $this->createTestEntity(0, 'PHPU-1513-PPL' . random_int(1000, 9999));
        $manager = $this->userIn($entity, 'PHPU1513Mgr');
        $person = $this->userIn($entity, 'PHPU1513Prs', ['users_id_supervisor' => $manager]);
        $colleague = $this->userIn($entity, 'PHPU1513Colleague');

        // Gestionnaire du plugin : fiche et onglet de la personne, saisie possible.
        $this->assertTrue(PersonnelCompliance::canViewFor($person, false));
        $this->assertTrue(PersonnelCompliance::canEditFor($person));
        $this->assertNotSame('', (new PersonnelCompliance())->getTabNameForItem($this->user($person)));
        $html = $this->render(fn () => PersonnelCompliance::displayTabContentForItem($this->user($person)));
        $this->assertStringContainsString('PHPU-1513', $html);

        // Sans le droit du plugin : seul le responsable hiérarchique (droit de lecture des
        // utilisateurs) voit la fiche, sans pouvoir la modifier.
        $_SESSION['glpiactiveprofile'][PersonnelCompliance::RIGHTNAME] = 0;
        $_SESSION['glpiID'] = $manager;
        $this->assertTrue(PersonnelCompliance::canViewFor($person, false), 'responsable hiérarchique');
        $this->assertFalse(PersonnelCompliance::canEditFor($person));
        $this->assertFalse(PersonnelCompliance::saveRecord($person, ['screening_status' => Rules::SCREENING_DONE]));
        $this->assertFalse(PersonnelCompliance::notifyManager($person));
        $this->assertFalse(PersonnelCompliance::canViewFor($colleague, false), 'pas son collaborateur');
        $this->assertSame('', (new PersonnelCompliance())->getTabNameForItem($this->user($colleague)));
        $this->assertFalse(PersonnelCompliance::displayTabContentForItem($this->user($colleague)));
        $menu = PersonnelCompliance::getMenuContent();
        $this->assertArrayNotHasKey(PersonnelCompliance::class, is_array($menu) ? ($menu['options'] ?? []) : []);
        $this->assertSame(0, PersonnelCompliance::dashboardCard()['number'], 'carte vide sans droit');

        // Sa propre fiche : toujours visible dans les préférences, en lecture seule.
        $_SESSION['glpiID'] = $colleague;
        $this->assertTrue(PersonnelCompliance::canViewFor($colleague));
        $this->assertFalse(PersonnelCompliance::canViewFor($colleague, false), 'onglet de la fiche utilisateur');
        $this->assertNotSame('', (new PersonnelCompliance())->getTabNameForItem(new Preference()));
        $html = $this->render(fn () => PersonnelCompliance::displayTabContentForItem(new Preference()));
        $this->assertStringContainsString('users_id=' . $colleague . '&', $html, 'sa propre fiche');
        $this->assertFalse(PersonnelCompliance::canViewFor(0));
    }

    public function testTheListAndTheExportsStayWithinTheSessionEntities(): void
    {
        $visible = $this->createTestEntity(0, 'PHPU-1513-VIS' . random_int(1000, 9999));
        $hidden = $this->createTestEntity(0, 'PHPU-1513-HID' . random_int(1000, 9999));
        $mine = $this->userIn($visible, 'PHPU1513Vis');
        $other = $this->userIn($hidden, 'PHPU1513Hid');
        $_SESSION['glpiactiveentities'] = [$visible];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$visible]);

        $html = $this->render(fn () => PersonnelCompliance::showList(PersonnelCompliance::filters([])));
        $this->assertStringContainsString('PHPU1513Vis', $html);
        $this->assertStringNotContainsString('PHPU1513Hid', $html);
        // Filtre sur une entité hors session : ignoré, aucune donnée de cette entité.
        $html = $this->render(fn () => PersonnelCompliance::showList(
            PersonnelCompliance::filters(['entities_id' => $hidden, 'page' => 99])
        ));
        $this->assertStringNotContainsString('PHPU1513Hid', $html);

        $rows = PersonnelCompliance::exportRows(PersonnelCompliance::filters([]));
        $this->assertContains($mine, array_column($rows, 'id'));
        $this->assertNotContains($other, array_column($rows, 'id'));
        $pdf = PersonnelCompliance::renderPdf($rows);
        $this->assertStringContainsString('PHPU1513Vis', $pdf);
        $this->assertStringNotContainsString('PHPU1513Hid', $pdf);

        // Filtres fermés : valeur inconnue ignorée.
        $filters = PersonnelCompliance::filters([
            'status' => 'bogus', 'component' => 'bogus', 'groups_id' => -5, 'page' => -2, 'entities_id' => '',
        ]);
        $this->assertSame(
            ['entities_id' => -1, 'groups_id' => 0, 'status' => '', 'component' => '', 'page' => 0],
            $filters
        );

        // Carte du tableau de bord : taux des personnes du périmètre, entre 0 et 100.
        $card = PersonnelCompliance::dashboardCard();
        $this->assertGreaterThanOrEqual(0, $card['number']);
        $this->assertLessThanOrEqual(100, $card['number']);
    }

    public function testEveryComponentOfARowHasADetail(): void
    {
        $entity = $this->createTestEntity(0, 'PHPU-1513-DTL' . random_int(1000, 9999));
        $person = $this->userIn($entity, 'PHPU1513Dtl', [
            'begin_date' => date('Y-m-d H:i:s', strtotime('-400 days')),
        ]);
        $this->assertTrue(PersonnelCompliance::saveRecord($person, [
            'screening_status' => Rules::SCREENING_DONE, 'screening_date' => '2025-01-10',
            'nda_date' => '2025-01-12', 'nda_version' => 'PHPU-v3',
        ]));
        $rows = PersonnelCompliance::exportRows(PersonnelCompliance::filters([]), $person);
        $this->assertCount(1, $rows);
        $components = array_column($rows[0]['components'], null, 'key');
        $this->assertSame(Rules::COMPONENTS, array_keys($components));
        foreach ($components as $key => $component) {
            $this->assertNotSame('', $component['detail'], $key);
            $this->assertSame(Rules::REFERENCES[$key], $component['reference']);
        }
        $this->assertStringContainsString('PHPU-v3', $components[Rules::NDA]['detail']);

        // Composante désactivée par un poids nul : détail propre, réglage rendu ensuite.
        $weights = PersonnelCompliance::weights();
        PersonnelCompliance::saveSettings(PersonnelCompliance::days(), [Rules::NDA => 0] + $weights);
        $data = PersonnelCompliance::configData();
        $this->assertSame(Rules::COMPONENTS, array_column($data['weights'], 'key'));
        $this->assertSame(0, array_column($data['weights'], 'weight', 'key')[Rules::NDA]);
        $rows = PersonnelCompliance::exportRows(PersonnelCompliance::filters([]), $person);
        $nda = array_column($rows[0]['components'], null, 'key')[Rules::NDA];
        $this->assertNotSame($components[Rules::NDA]['detail'], $nda['detail']);
    }

    public function testTheManagerIsAlertedAtMostOnceAWeekPerPerson(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU-1513-ALR' . random_int(1000, 9999));
        $manager = $this->userIn($entity, 'PHPU1513Boss');
        $longAgo = date('Y-m-d H:i:s', strtotime('-400 days'));
        $late = $this->userIn($entity, 'PHPU1513Lat', [
            'users_id_supervisor' => $manager, 'begin_date' => $longAgo, 'date_creation' => $longAgo,
        ]);
        $alone = $this->userIn($entity, 'PHPU1513Nmg', ['begin_date' => $longAgo, 'date_creation' => $longAgo]);

        // Issue #2042 : personne à prévenir dans toute l'instance, la tâche se termine sans erreur.
        $this->assertSame([], PersonnelComplianceProvider::records([]));

        // Personne sans responsable : rien à prévenir, aucune ligne créée.
        $this->assertFalse(PersonnelCompliance::notifyManager($alone));
        $this->assertSame(0, countElementsInTable(PersonnelComplianceProvider::RECORDS_TABLE, ['users_id' => $alone]));

        // Prévenir maintenant : date de notification enregistrée.
        PersonnelCompliance::notifyManager($late);
        $record = PersonnelComplianceProvider::records([$late])[$late];
        $this->assertNotEmpty($record['date_notified']);

        // La tâche planifiée ne la prévient pas de nouveau dans la semaine.
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(PersonnelCompliance::class, 'personnelcompliancereminder'));
        $DB->update(PersonnelComplianceProvider::RECORDS_TABLE, [
            'date_notified' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ], ['users_id' => $late]);
        PersonnelCompliance::cronPersonnelcompliancereminder($task);
        $this->assertSame(
            date('Y-m-d', strtotime('-1 day')),
            substr((string) PersonnelComplianceProvider::records([$late])[$late]['date_notified'], 0, 10)
        );

        // Passé le délai : la tâche la prévient de nouveau.
        $DB->update(PersonnelComplianceProvider::RECORDS_TABLE, [
            'date_notified' => date('Y-m-d H:i:s', strtotime('-30 days')),
        ], ['users_id' => $late]);
        PersonnelCompliance::cronPersonnelcompliancereminder($task);
        $this->assertSame(
            date('Y-m-d'),
            substr((string) PersonnelComplianceProvider::records([$late])[$late]['date_notified'], 0, 10)
        );
        $this->assertSame(0, countElementsInTable(PersonnelComplianceProvider::RECORDS_TABLE, ['users_id' => $alone]));
        $this->assertArrayHasKey('description', PersonnelCompliance::cronInfo('personnelcompliancereminder'));
        $this->assertSame([], PersonnelCompliance::cronInfo('other'));
    }
}
