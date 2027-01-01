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

use CommonDBTM;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Competence;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\FormErrors;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\MaturityCampaign;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\RequiredField;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\SecurityIncidentTicket;
use MassiveAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PluginGrcmanagerSecurityIncident;
use ReflectionClass;
use Ticket;

/**
 * Issue #2035 : aucune fiche ne s'enregistre sans son information indispensable, quel que soit le chemin
 * (formulaire, action en masse, API, import), et aucune création automatique n'échoue pour autant.
 */
final class RequiredFieldTest extends GrcmanagerIntegrationTestCase
{
    /** Types qui ont un nom, un titre ou un sujet, volontairement hors du contrôle : raison. */
    private const EXCEPTIONS = [
        'ControlAutoTest'            => 'nom facultatif : la source du test s\'affiche',
        'ConnectorAlert'             => 'panne d\'un connecteur, écrite par l\'action automatique, jamais saisie',
        'CrowdStrikeFalconAlert'     => 'alerte reçue d\'un EDR, jamais saisie',
        'CustomRequirement'          => 'exigence importée : son code la désigne',
        'EsetProtectAlert'           => 'alerte reçue d\'un EDR, jamais saisie',
        'PhysicalSecurityAssessment' => 'nom facultatif : le site évalué s\'affiche',
        'RegulatoryFeedItem'         => 'élément lu dans un flux, jamais saisi',
        'SentinelOneAlert'           => 'alerte reçue d\'un EDR, jamais saisie',
        'SophosCentralAlert'         => 'alerte reçue d\'un EDR, jamais saisie',
        'SupplierCertification'      => 'nom facultatif : le type de certification s\'affiche',
        'TrendVisionOneAlert'        => 'alerte reçue d\'un EDR, jamais saisie',
    ];

    protected function tearDown(): void
    {
        unset($_SESSION['glpicronuserrunning'], $_SESSION['grcmanager_form_errors'], $_SESSION['saveInput']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    public function testEveryNamedTypeIsCheckedOrExcused(): void
    {
        global $DB;

        $missing = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            $class = 'GlpiPlugin\\Grcmanager\\' . $name;
            if (!is_a($class, CommonDBTM::class, true) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $table = $class::getTable();
            $named = $DB->tableExists($table)
                && ($DB->fieldExists($table, 'name') || $DB->fieldExists($table, 'title')
                    || $DB->fieldExists($table, 'subject'));
            if ($named && RequiredField::fieldOf($class) === null && !isset(self::EXCEPTIONS[$name])) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing, 'Type à ranger dans RequiredField ou dans EXCEPTIONS, avec sa raison');
    }

    public function testEveryCheckedFieldExists(): void
    {
        global $DB, $PLUGIN_HOOKS;

        foreach (RequiredField::ENTERED + RequiredField::COMPLETED as $itemtype => $field) {
            $this->assertTrue($DB->fieldExists($itemtype::getTable(), $field), $itemtype . '.' . $field);
            $before = isset(RequiredField::ENTERED[$itemtype]);
            $this->assertArrayHasKey(
                $itemtype,
                $PLUGIN_HOOKS[$before ? 'pre_item_add' : 'post_prepareadd']['grcmanager'] ?? []
            );
        }
    }

    /** @return array<string, array{class-string<CommonDBTM>, string}> */
    public static function entered(): array
    {
        $cases = [];
        foreach (RequiredField::ENTERED as $itemtype => $field) {
            $cases[$itemtype] = [$itemtype, $field];
        }

        return $cases;
    }

    /** @param class-string<CommonDBTM> $itemtype */
    #[DataProvider('entered')]
    public function testCreationWithoutTheFieldIsRefused(string $itemtype, string $field): void
    {
        $count = countElementsInTable($itemtype::getTable());
        foreach ([[], [$field => ''], [$field => " \t\u{00A0}\u{200B}"]] as $input) {
            $this->assertFalse((new $itemtype())->add($input + ['entities_id' => 0]));
        }
        $this->assertSame($count, countElementsInTable($itemtype::getTable()));
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }

    public function testUpdateNeverErasesTheTitle(): void
    {
        $risk = new Risk();
        $id = (int) $risk->add(['title' => 'Risque titré', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        $this->assertFalse($risk->update(['id' => $id, 'title' => '  ', 'description' => 'PHPUnit-2035-T']));
        $risk->getFromDB($id);
        $this->assertSame('Risque titré', $risk->fields['title']);
        $this->assertNotSame('PHPUnit-2035-T', $risk->fields['description']);
        // Une modification qui ne porte pas sur le titre n'est pas concernée.
        $this->assertTrue($risk->update(['id' => $id, 'description' => 'PHPUnit-2035-T']));
    }

    public function testRecordAlreadyUntitledStaysEditableAndIsReported(): void
    {
        global $DB;

        $risk = new Risk();
        $id = (int) $risk->add(['title' => 'PHPUnit-2035-R', 'entities_id' => 0]);
        $titled = (int) (new Risk())->add(['title' => 'Autre risque', 'entities_id' => 0]);
        $DB->update(Risk::getTable(), ['title' => ''], ['id' => $id]);

        $this->assertTrue((new Risk())->update(['id' => $id, 'title' => '', 'description' => 'Complété']));
        $found = array_filter(
            RequiredField::untitled() ?? [],
            static fn (array $row): bool => $row['itemtype'] === Risk::class
        );
        $this->assertContains($id, array_column($found, 'id'));
        $this->assertNotContains($titled, array_column($found, 'id'));

        $gaps = ConsistencyCheck::run(null, ['record_without_title'])['record_without_title']['gaps'];
        $urls = array_column($gaps, 'url');
        $this->assertContains(Risk::getFormURLWithID($id), $urls);
        $this->assertNotContains(Risk::getFormURLWithID($titled), $urls);

        $this->assertTrue((new Risk())->update(['id' => $id, 'title' => 'Titre donné']));
        $this->assertFalse((new Risk())->update(['id' => $id, 'title' => '']));
    }

    public function testUntitledRecordsFollowTheRights(): void
    {
        global $DB;

        $id = (int) (new Risk())->add(['title' => 'PHPUnit-2035-R', 'entities_id' => 0]);
        $DB->update(Risk::getTable(), ['title' => ''], ['id' => $id]);
        $profile = $_SESSION['glpiactiveprofile'];
        try {
            $_SESSION['glpiactiveprofile'] = ['interface' => 'central', Audit::$rightname => READ];
            $types = array_column(RequiredField::untitled() ?? [], 'itemtype');
            $this->assertNotContains(Risk::class, $types);
            $_SESSION['glpiactiveprofile'] = ['interface' => 'central'];
            $this->assertNull(RequiredField::untitled());
        } finally {
            $_SESSION['glpiactiveprofile'] = $profile;
        }
    }

    public function testScheduledTaskNeverFailsForAMissingTitle(): void
    {
        $_SESSION['glpicronuserrunning'] = 'cron_grcmanager';

        $nonconformity = new Nonconformity();
        $id = (int) $nonconformity->add(['title' => '', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $nonconformity->getFromDB($id);
        $title = (string) $nonconformity->fields['title'];
        $this->assertNotSame('', trim($title));

        $this->assertTrue($nonconformity->update(['id' => $id, 'title' => '', 'description' => 'Relevé']));
        $nonconformity->getFromDB($id);
        $this->assertSame($title, $nonconformity->fields['title']);
        $this->assertSame('Relevé', $nonconformity->fields['description']);
    }

    public function testTypesThatCompleteTheirNameStillDo(): void
    {
        $campaign = new MaturityCampaign();
        $id = (int) $campaign->add(['name' => '', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $campaign->getFromDB($id);
        $this->assertNotSame('', $campaign->fields['name']);
        $this->assertFalse($campaign->update(['id' => $id, 'name' => '']));
    }

    public function testDefaultCatalogueEntriesKeepTheirTranslatedName(): void
    {
        global $DB;

        foreach ([Competence::class, IsmsFunction::class] as $itemtype) {
            $id = (int) $DB->request([
                'SELECT' => ['MAX' => 'id AS id'], 'FROM' => $itemtype::getTable(),
            ])->current()['id'];
            $DB->insert($itemtype::getTable(), ['name' => '', 'default_key' => 'cle_fournie', 'entities_id' => 0]);
            $found = array_filter(
                RequiredField::untitled() ?? [],
                static fn (array $row): bool => $row['itemtype'] === $itemtype && $row['id'] > $id
            );
            $this->assertSame([], $found);
        }
    }

    public function testTreatmentActionNeedsADescription(): void
    {
        $riskId = (int) (new Risk())->add(['title' => 'PHPUnit-2035-R', 'entities_id' => 0]);
        $input = ['plugin_grcmanager_risks_id' => $riskId];
        $this->assertFalse((new RiskTreatmentAction())->add($input + ['description' => '']));
        $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add($input + ['description' => 'Chiffrer']));
    }

    public function testUntitledSourceStillCreatesTheIncident(): void
    {
        global $DB;

        $ticketsId = (int) (new Ticket())->add(['name' => 'Ticket', 'content' => 'PHPUnit-2035-T', 'entities_id' => 0]);
        $DB->update('glpi_tickets', ['name' => ''], ['id' => $ticketsId]);
        $ticket = new Ticket();
        $ticket->getFromDB($ticketsId);

        $incidentsId = SecurityIncidentTicket::qualify($ticket);
        $this->assertGreaterThan(0, $incidentsId);
        $incident = new PluginGrcmanagerSecurityIncident();
        $incident->getFromDB($incidentsId);
        $this->assertNotSame('', trim((string) $incident->fields['name']));
    }

    public function testUntitledReportStillBecomesARisk(): void
    {
        global $DB;

        $reportId = (int) (new ReportedRisk())->add([
            'name' => 'PHPUnit-2035-S', 'entities_id' => 0, 'users_id' => 2, 'status' => 'new',
        ]);
        $DB->update(ReportedRisk::getTable(), ['name' => ''], ['id' => $reportId]);
        $title = RequiredField::orPlaceholder('', Risk::class);
        $this->assertNotSame('', trim($title));
        $this->assertSame('PHPUnit-2035-S', RequiredField::orPlaceholder('PHPUnit-2035-S', Risk::class));
        $this->assertGreaterThan(0, (int) (new Risk())->add(['title' => $title, 'entities_id' => 0]));
    }

    public function testMassiveActionReportsTheRefusal(): void
    {
        $id = (int) (new Risk())->add(['title' => 'PHPUnit-2035-R', 'entities_id' => 0]);
        $results = [];
        $action = $this->createStub(MassiveAction::class);
        $action->method('getAction')->willReturn('update');
        $action->method('getInput')->willReturn(['id_field' => 1, 'title' => '', 'field' => 'title']);
        $action->method('itemDone')->willReturnCallback(
            static function ($itemtype, $itemId, $result) use (&$results): void {
                $results[$itemId] = $result;
            }
        );
        $action->POST = ['title' => ''];
        MassiveAction::processMassiveActionsForOneItemtype($action, new Risk(), [$id => $id]);
        $this->assertNotSame(MassiveAction::ACTION_OK, $results[$id] ?? null);
        $risk = new Risk();
        $risk->getFromDB($id);
        $this->assertSame('PHPUnit-2035-R', $risk->fields['title']);
    }

    public function testRefusedFormNamesItsFieldOnTheNextPage(): void
    {
        $page = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/plugins/grcmanager/front/risk.form.php?id=0'];
        // API ou import : personne n'attend de champ.
        (new Risk())->add(['title' => '']);
        $this->assertNull(FormErrors::headerTag($page));

        (new Risk())->add(['title' => '', 'add' => '1']);
        $this->assertNull(FormErrors::headerTag(['REQUEST_METHOD' => 'POST'] + $page));
        $this->assertNull(FormErrors::headerTag(['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] + $page));
        $this->assertNull(FormErrors::headerTag(['REQUEST_URI' => '/ajax/common.tabs.php'] + $page));
        $tag = FormErrors::headerTag($page);
        $this->assertNotNull($tag);
        $this->assertSame(['title'], array_keys((array) json_decode($tag['properties']['content'], true)));
        $this->assertNull(FormErrors::headerTag($page), 'une seule fois');
    }

    public function testRefusedUpdateDoesNotFillTheNextCreationForm(): void
    {
        $id = (int) (new Risk())->add(['title' => 'PHPUnit-2035-R', 'entities_id' => 0]);
        (new Risk())->update(['id' => $id, 'title' => '', 'update' => '1']);
        $this->assertArrayNotHasKey(Risk::class, $_SESSION['saveInput'] ?? []);
    }
}
