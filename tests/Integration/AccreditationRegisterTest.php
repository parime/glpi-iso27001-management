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

use Appliance;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessRisk;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AccreditationTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Accreditation\AccreditationRules as Rules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1513 (couverture) : dossiers d'homologation (issue #547), registre qui produit la preuve de
 * la décision d'homologation. Réglages bornés, contenu du dossier limité à ce que la personne peut
 * lire (risques, dérogations, application d'une autre entité comptés comme masqués), liens refusés
 * vers un objet invisible, liens purgés avec le dossier, état calculé de chaque dossier (valide,
 * échéance proche, expiré), onglets et liste fermés sans le droit. Codes et valeurs enregistrées
 * seulement, aucun libellé traduit.
 */
final class AccreditationRegisterTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function dossier(array $fields): Accreditation
    {
        $item = new Accreditation();
        $id = (int) $item->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $item->getFromDB($id);

        return $item;
    }

    private function risk(string $title, int $entity = 0, array $extra = []): int
    {
        $id = (int) (new Risk())->add($extra + ['title' => $title, 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function restrictTo(int $entity): void
    {
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testSettingsAreBoundedAndAnUnknownAuthorityIsIgnored(): void
    {
        Accreditation::saveSettings([
            'reminder_days'      => 9999,
            'validity_months'    => 'abc',
            'users_id_authority' => 99999999,
            'authority_title'    => str_repeat('x', 300),
        ]);
        $settings = Accreditation::settings();
        $this->assertSame(Rules::MAX_REMINDER_DAYS, $settings['reminder_days']);
        $this->assertSame(Rules::DEFAULT_VALIDITY_MONTHS, $settings['validity_months']);
        $this->assertSame(0, $settings['users_id_authority'], 'compte inexistant refusé');
        $this->assertSame(255, mb_strlen($settings['authority_title']));

        Accreditation::saveSettings(['reminder_days' => 30, 'validity_months' => 24, 'users_id_authority' => 2]);
        $settings = Accreditation::settings();
        $this->assertSame(30, $settings['reminder_days']);
        $this->assertSame(24, $settings['validity_months']);
        $this->assertSame(2, $settings['users_id_authority']);

        // L'état d'un dossier suit le délai de rappel des réglages.
        $row = ['status' => Rules::STATUS_ACCREDITED, 'expiry_date' => '2026-03-20'];
        $this->assertSame(Rules::STATE_EXPIRING, Accreditation::stateOf($row, '2026-03-01'));
        $this->assertSame(Rules::STATE_VALID, Accreditation::stateOf($row, '2026-01-01'));
        $this->assertSame(Rules::STATE_EXPIRED, Accreditation::stateOf($row, '2026-03-21'));
        $this->assertSame(Rules::STATE_SUBMITTED, Accreditation::stateOf(['status' => Rules::STATUS_SUBMITTED]));
        foreach (Rules::STATES as $state) {
            $this->assertSame($state, Accreditation::stateBadge($state)['key']);
        }
    }

    public function testTheDossierGathersRisksFromTheProcessWithTheirMeasuresAndWaivers(): void
    {
        global $DB;

        $processId = (int) (new BusinessProcess())->add(['name' => 'PHPU-1513 payroll', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $processId);
        $processRisk = $this->risk('PHPU-1513 process risk', 0, ['treatment' => 'accept']);
        $this->assertGreaterThan(0, (int) (new BusinessProcessRisk())->add([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'plugin_grcmanager_risks_id'             => $processRisk,
        ]));
        $chosen = $this->risk('PHPU-1513 chosen risk', 0, ['treatment' => 'mitigate']);
        $control = $DB->request([
            'FROM' => Control::getTable(), 'WHERE' => ['entities_id' => 0], 'ORDER' => 'id', 'LIMIT' => 1,
        ])->current();
        $DB->insert('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_controls_id' => (int) $control['id'],
            'plugin_grcmanager_risks_id'    => $chosen,
        ]);
        $waiverId = (int) (new Waiver())->add([
            'name'        => 'PHPU-1513 legacy protocol',
            'entities_id' => 0,
            'date_end'    => date('Y-m-d', strtotime('+30 days')),
        ]);
        $this->assertGreaterThan(0, $waiverId);

        $item = $this->dossier([
            'name'                                   => 'PHPU-1513 payroll system',
            'plugin_grcmanager_businessprocesses_id' => $processId,
            Accreditation::LINKS_MARKER              => 1,
            '_risks'                                 => [$chosen, $chosen, 0, -4],
            '_waivers'                               => [$waiverId],
        ]);

        $sources = $item->riskSources();
        $this->assertSame(['selected'], $sources[$chosen]);
        $this->assertSame(['process'], $sources[$processRisk]);

        $dossier = $item->dossier();
        $this->assertSame('PHPU-1513 payroll', $dossier['process']['name']);
        $this->assertEqualsCanonicalizing([$chosen, $processRisk], array_column($dossier['risks'], 'id'));
        $this->assertSame([$processRisk], array_column($dossier['accepted'], 'id'), 'risque accepté seulement');
        $this->assertSame([(string) $control['code']], array_column($dossier['measures'], 'code'));
        $this->assertSame(['PHPU-1513 chosen risk'], $dossier['measures'][0]['risks']);
        $this->assertSame(['PHPU-1513 legacy protocol'], array_column($dossier['waivers'], 'name'));
        $this->assertSame(0, $dossier['hidden']);

        // Le PDF reprend le contenu du dossier.
        $html = $item->renderDossier();
        $this->assertStringContainsString('PHPU-1513 payroll system', $html);
        $this->assertStringContainsString('PHPU-1513 chosen risk', $html);
        $this->assertStringContainsString('PHPU-1513 legacy protocol', $html);

        // Purge : les liens du dossier disparaissent avec lui.
        $this->assertTrue($item->delete(['id' => $item->getID()], true));
        $this->assertSame(0, countElementsInTable(AccreditationTables::ITEMS, [
            'plugin_grcmanager_accreditations_id' => $item->getID(),
        ]));
    }

    public function testItemsOfAnotherEntityAreNeitherLinkedNorShown(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513 North');
        $south = $this->createTestEntity(0, 'PHPU-1513 South');
        EntityPerimeter::reset();
        $southRisk = $this->risk('PHPU-1513 south risk', $south);
        $northRisk = $this->risk('PHPU-1513 north risk', $north);
        $southAppliance = (int) (new Appliance())->add(['name' => 'PHPU-1513 south app', 'entities_id' => $south]);
        $item = $this->dossier([
            'name' => 'PHPU-1513 north dossier', 'entities_id' => $north, 'appliances_id' => $southAppliance,
            Accreditation::LINKS_MARKER => 1, '_risks' => [$northRisk, $southRisk],
        ]);
        $this->assertEqualsCanonicalizing(
            [$northRisk, $southRisk],
            Accreditation::linkedIds($item->getID(), Risk::class)
        );

        // Vu depuis une session limitée au Nord : risque et application du Sud masqués et comptés.
        $this->restrictTo($north);
        $item->getFromDB($item->getID());
        $dossier = $item->dossier();
        $this->assertSame([$northRisk], array_column($dossier['risks'], 'id'));
        $this->assertNull($dossier['appliance']);
        $this->assertSame(2, $dossier['hidden']);
        $this->assertStringNotContainsString('PHPU-1513 south risk', $item->renderDossier());

        // Une saisie du Nord ne peut ni retirer ni ajouter un risque qu'elle ne voit pas.
        $other = $this->risk('PHPU-1513 north second', $north);
        $this->assertTrue($item->update([
            'id' => $item->getID(), Accreditation::LINKS_MARKER => 1, '_risks' => [$other],
        ]));
        $this->assertEqualsCanonicalizing(
            [$southRisk, $other],
            Accreditation::linkedIds($item->getID(), Risk::class),
            'lien invisible conservé, lien visible remplacé'
        );

        // Le dossier du Nord n'est ni listé ni lisible depuis le Sud.
        $this->restrictTo($south);
        $this->assertSame([], Accreditation::dossiers(['id' => $item->getID()]));
        $this->assertFalse((bool) (new Accreditation())->can($item->getID(), READ));
        $this->assertFalse(Accreditation::displayTabContentForItem($item, 1));
    }

    public function testListAndTabsAreClosedWithoutTheRight(): void
    {
        $applianceId = (int) (new Appliance())->add(['name' => 'PHPU-1513 app', 'entities_id' => 0]);
        $appliance = new Appliance();
        $appliance->getFromDB($applianceId);
        $item = $this->dossier(['name' => 'PHPU-1513 app dossier', 'appliances_id' => $applianceId]);

        // Avec le droit : onglets du dossier, onglet de l'application, liste, encadré.
        $tabs = (new Accreditation())->getTabNameForItem($item);
        $this->assertIsArray($tabs);
        $this->assertCount(2, $tabs);
        foreach ([1, 2] as $tab) {
            ob_start();
            $this->assertTrue(Accreditation::displayTabContentForItem($item, $tab));
            $this->assertNotSame('', trim((string) ob_get_clean()));
        }
        ob_start();
        $this->assertTrue(Accreditation::displayTabContentForItem($appliance));
        $this->assertStringContainsString('PHPU-1513 app dossier', (string) ob_get_clean());
        ob_start();
        Accreditation::showOverview();
        $this->assertNotSame('', (string) ob_get_clean());
        ob_start();
        $this->assertTrue($item->showForm($item->getID()));
        $this->assertStringContainsString('PHPU-1513 app dossier', (string) ob_get_clean());
        $rows = Accreditation::rows(Accreditation::dossiers(['id' => $item->getID()]));
        $this->assertSame(Rules::STATE_DRAFT, $rows[0]['state']['key']);
        $this->assertSame('PHPU-1513 app', $rows[0]['appliance']);
        $this->assertIsArray(Accreditation::getMenuContent());

        // Nouveau dossier ouvert depuis l'application : application et nom proposés.
        ob_start();
        (new Accreditation())->showForm(0, ['appliances_id' => $applianceId]);
        $this->assertStringContainsString('PHPU-1513 app', (string) ob_get_clean());

        // Sans le droit du plugin : rien.
        $_SESSION['glpiactiveprofile'][Accreditation::RIGHTNAME] = 0;
        $this->assertSame('', (new Accreditation())->getTabNameForItem($appliance));
        $this->assertFalse(Accreditation::displayTabContentForItem($appliance));
        $this->assertSame([], Accreditation::dossiers());
        $this->assertFalse(Accreditation::getMenuContent());
    }

    public function testSearchValuesAreTheCodesLabels(): void
    {
        $status = Accreditation::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_REFUSED]);
        $this->assertSame(htmlescape(Accreditation::statusLabels()[Rules::STATUS_REFUSED]), $status);
        $unknown = Accreditation::getSpecificValueToDisplay('framework', ['framework' => 'bogus']);
        $this->assertSame(htmlescape(Accreditation::frameworkLabels()[Rules::FRAMEWORK_RGS]), $unknown);
        $select = Accreditation::getSpecificValueToSelect('status', 'status', '');
        foreach (Rules::STATUSES as $code) {
            $this->assertMatchesRegularExpression('/value=[\'"]' . $code . '[\'"]/', (string) $select);
        }
        $this->assertCount(count(Rules::DECISIONS), Accreditation::decisionLabels());
        $this->assertSame(
            [Rules::GAP_NO_APPLIANCE, Rules::GAP_NO_AUTHORITY, Rules::GAP_NO_RISK_ANALYSIS, Rules::GAP_NO_SCOPE],
            array_keys(Accreditation::gapLabels())
        );
    }
}
