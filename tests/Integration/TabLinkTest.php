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
use CommonGLPI;
use Computer;
use Document_Item;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\CrisisCommunication;
use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\MaturityCampaign;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyCoverage;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTrajectory;
use GlpiPlugin\Grcmanager\SecurityIncidentIoc;
use GlpiPlugin\Grcmanager\TabLink;
use Impact;
use PluginGrcmanagerSecurityIncident;
use Preference;
use Session;

/**
 * Issue #1317 : un lien direct vers un onglet (`forcetab`) ouvre l'onglet demandé.
 *
 * Deux conditions : le nom de l'onglet est une clé que la fiche déclare (`defineAllTabs()`, que
 * `Ajax::createTabs()` compare à l'onglet actif), et l'onglet demandé est enregistré dans la session
 * sous le type que la fiche lit (`Session::getActiveTab(<classe de la fiche>)`).
 */
final class TabLinkTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedTabs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedTabs = $_SESSION['glpi_tabs'] ?? [];
        // Lus par les onglets du cœur (éléments liés d'un incident) ; présents dans une vraie session.
        $_SESSION['glpishow_count_on_tabs'] ??= 1;
        $_SESSION['glpiactiveprofile']['helpdesk_item_type'] ??= [];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpi_tabs'] = $this->savedTabs;
        parent::tearDown();
    }

    public function testLinkFormMatchesTheCoreTabKey(): void
    {
        $this->assertSame('GlpiPlugin\Grcmanager\RiskTrajectory$1', TabLink::name('\\' . RiskTrajectory::class));
        $this->assertSame('GlpiPlugin\Grcmanager\MaturityCampaign$3', TabLink::name(MaturityCampaign::class, 3));

        // Antislash et « $ » encodés ; « ? » ou « & » selon l'adresse reçue.
        $this->assertSame(
            '/front/preference.php?forcetab=GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement%241',
            TabLink::url('/front/preference.php', PolicyAcknowledgement::class)
        );
        $this->assertSame(
            Risk::getFormURLWithID(12) . '&forcetab=GlpiPlugin%5CGrcmanager%5CRiskTrajectory%241',
            TabLink::forItem(Risk::class, 12, RiskTrajectory::class)
        );
    }

    public function testForcedTabIsStoredUnderTheTypeThePluginFormReads(): void
    {
        $tab = TabLink::name(RiskTrajectory::class);
        TabLink::restoreForcedTab('/plugins/grcmanager/front/risk.form.php', $tab);
        $this->assertSame($tab, Session::getActiveTab(Risk::class));

        // Installation par le catalogue, sous-dossier d'installation de GLPI, page sans « .form ».
        $tab = TabLink::name(AuditChecklist::class);
        TabLink::restoreForcedTab('/glpi/marketplace/grcmanager/front/audit.form.php', $tab);
        $this->assertSame($tab, Session::getActiveTab(Audit::class));

        // Pages du cœur et des autres plugins, valeurs qui ne sont pas des noms d'onglet : rien.
        $before = $_SESSION['glpi_tabs'] ?? [];
        TabLink::restoreForcedTab('/front/computer.form.php', 'x$1');
        TabLink::restoreForcedTab('/plugins/other/front/risk.form.php', 'x$1');
        TabLink::restoreForcedTab('/plugins/grcmanager/front/risk.form.php', ['x$1']);
        TabLink::restoreForcedTab('/plugins/grcmanager/front/risk.form.php', '');
        $this->assertSame($before, $_SESSION['glpi_tabs'] ?? []);
    }

    /**
     * Les liens produits par le plugin nomment un onglet que la fiche visée déclare.
     */
    public function testPluginLinksNameATabTheTargetFormDeclares(): void
    {
        $risk = $this->item(new Risk(), ['title' => 'PHPUnit risque onglets', 'entities_id' => 0]);
        $this->assertTabExists($risk, TabLink::forItem(Risk::class, $risk->getID(), RiskTrajectory::class));
        $this->assertTabExists($risk, TabLink::forItem(Risk::class, $risk->getID(), LossEvent::class));

        // Mesures de l'annexe A, installées avec le plugin.
        global $DB;
        $control = new Control();
        $row = $DB->request([
            'SELECT' => ['id'], 'FROM' => Control::getTable(), 'ORDER' => 'id', 'LIMIT' => 1,
        ])->current();
        $this->assertIsArray($row);
        $this->assertTrue($control->getFromDB((int) $row['id']));
        $this->assertTabExists($control, ControlTest::getControlTabURL($control->getID()));
        $this->assertTabExists($control, ControlBlocker::getControlTabURL($control->getID()));
        $this->assertTabExists($control, PolicyCoverage::getControlTabURL($control->getID()));
        $this->assertTabExists($control, TabLink::forItem(Control::class, $control->getID(), Document_Item::class));

        $policy = $this->item(new Policy(), ['title' => 'PHPUnit politique onglets', 'status' => 'draft']);
        $this->assertTabExists($policy, PolicyCoverage::getPolicyTabURL($policy->getID()));

        $audit = $this->item(new Audit(), ['title' => 'PHPUnit audit onglets', 'entities_id' => 0]);
        $this->assertTabExists($audit, AuditChecklist::getAuditTabURL($audit->getID()));
        $this->assertTabExists($audit, AuditEvidenceRequest::getAuditTabURL($audit->getID()));

        $incident = $this->item(new PluginGrcmanagerSecurityIncident(), [
            'name' => 'PHPUnit incident onglets', 'content' => 'Fictif', 'entities_id' => 0,
        ]);
        foreach ($incident->getHeaderCounters() as $counter) {
            $this->assertTabExists($incident, $counter['url']);
        }
        $this->assertTabExists($incident, TabLink::url($incident->getLinkURL(), SecurityIncidentIoc::class));
        $this->assertTabExists($incident, TabLink::url($incident->getLinkURL(), CrisisCommunication::class));

        // Fiches du cœur : onglets ajoutés par le plugin, et onglet « Impact » du cœur.
        $computer = $this->item(new Computer(), ['name' => 'PHPUnit ordinateur onglets', 'entities_id' => 0]);
        $this->assertTabExists($computer, TabLink::forItem(
            Computer::class,
            $computer->getID(),
            ParkVulnerability::class
        ));
        $this->assertTabExists($computer, TabLink::forItem(Computer::class, $computer->getID(), ImpactAnalysis::class));
        $this->assertTabExists($computer, TabLink::forItem(Computer::class, $computer->getID(), Impact::class));

        $appliance = $this->item(new Appliance(), ['name' => 'PHPUnit application onglets', 'entities_id' => 0]);
        $this->assertTabExists(
            $appliance,
            TabLink::forItem(Appliance::class, $appliance->getID(), ApplicationSecurity::class)
        );

        $this->assertTabExists(new Preference(), PolicyAcknowledgement::getMineURL());
    }

    /**
     * @template T of \CommonDBTM
     * @param T $item
     * @param array<string, mixed> $fields
     * @return T
     */
    private function item(\CommonDBTM $item, array $fields): \CommonDBTM
    {
        $id = (int) $item->add($fields);
        $this->assertGreaterThan(0, $id, $item::class);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function assertTabExists(CommonGLPI $item, string $url): void
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['forcetab'] ?? null, $url);
        $this->assertArrayHasKey(
            $query['forcetab'],
            $item->defineAllTabs(),
            sprintf('%s : onglet %s absent de la fiche %s', $url, $query['forcetab'], $item::class)
        );
    }
}
