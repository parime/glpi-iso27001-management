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
use Change;
use Change_Item;
use Computer;
use Document;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\AdAttackPath;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\ApprovedApplication;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Cartography;
use GlpiPlugin\Grcmanager\CausalLink;
use GlpiPlugin\Grcmanager\CloudSecurity;
use GlpiPlugin\Grcmanager\Competence;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\CraConformity;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\CrisisCommunication;
use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\EbiosValue;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\IacScan;
use GlpiPlugin\Grcmanager\Install\AdAttackPathTables;
use GlpiPlugin\Grcmanager\Install\CloudSecurityTables;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\StandardAssessmentTables;
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\IsmsScopeVersion;
use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\ReleaseValidation;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SecureDevelopment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use GlpiPlugin\Grcmanager\StandardAssessment;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierCriticality;
use GlpiPlugin\Grcmanager\SupplierPosture;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SupplierSecNumCloud;
use GlpiPlugin\Grcmanager\ThreatModel;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TransferAssessment;
use GlpiPlugin\Grcmanager\Waiver;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use Group;
use Location;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;
use Profile_User;
use Software;
use Supplier;
use Ticket;

/**
 * Droit de lecture des éléments liés d'une autre rubrique : un élément non lisible n'est pas nommé, et
 * un enregistrement garde le lien existant. Données fictives ; aucun libellé traduit n'est comparé.
 */
final class LinkedItemReadRightsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        LogCoverage::reset();
        ZabbixMonitoring::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        LogCoverage::reset();
        ZabbixMonitoring::reset();
        parent::tearDown();
    }

    private function revoke(string ...$rights): void
    {
        foreach ($rights as $right) {
            $_SESSION['glpiactiveprofile'][$right] = 0;
        }
    }

    private function restore(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->session['glpiactiveprofile'];
    }

    /**
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<string, mixed>      $fields
     */
    private function create(string $itemtype, array $fields): int
    {
        $id = (int) (new $itemtype())->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id, $itemtype);

        return $id;
    }

    /** @param array<mixed> $data */
    private function assertNotNamed(string $name, array $data): void
    {
        $this->assertStringNotContainsString($name, (string) json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    public function testAccreditationNeedsTheRightOnControlsAndWaivers(): void
    {
        global $DB;

        $riskId = $this->create(Risk::class, ['title' => 'PHPU-LIRE-RISQUE']);
        $controls = (new Control())->find([], ['id ASC'], 1);
        $this->assertNotSame([], $controls);
        $control = reset($controls);
        $this->assertTrue($DB->insert('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_risks_id' => $riskId, 'plugin_grcmanager_controls_id' => (int) $control['id'],
        ]) !== false);
        $waiverId = $this->create(Waiver::class, [
            'name' => 'PHPU-LIRE-DEROGATION', 'date_end' => date('Y-m-d', strtotime('+30 days')),
        ]);
        $item = new Accreditation();
        $id = (int) $item->add([
            'name' => 'PHPU-LIRE-DOSSIER', 'entities_id' => 0, Accreditation::LINKS_MARKER => 1,
            '_risks' => [$riskId], '_waivers' => [$waiverId],
        ]);
        $this->assertTrue($item->getFromDB($id));
        $dossier = $item->dossier();
        $this->assertSame(['PHPU-LIRE-DEROGATION'], array_column($dossier['waivers'], 'name'));
        $this->assertCount(1, $dossier['measures']);
        $this->assertSame(0, $dossier['hidden']);

        $this->revoke(SectionRights::CONTROL);
        $dossier = $item->dossier();
        $this->assertSame([], $dossier['waivers']);
        $this->assertSame([], $dossier['measures']);
        $this->assertCount(1, $dossier['risks']);
        $this->assertSame(2, $dossier['hidden']);
        $this->assertStringNotContainsString('PHPU-LIRE-DEROGATION', $item->renderDossier());

        // Un enregistrement garde la dérogation reliée.
        $this->assertTrue($item->update(['id' => $id, Accreditation::LINKS_MARKER => 1, '_risks' => [$riskId]]));
        $this->assertSame([$waiverId], Accreditation::linkedIds($id, Waiver::class));
    }

    public function testLogCoverageNeedsTheRightOnObligations(): void
    {
        $obligation = $this->create(ComplianceObligation::class, ['title' => 'PHPU-LIRE-OBLIGATION']);
        $input = ['platform' => 'graylog', 'retention_days' => '200', 'obligation_days' => '365'];
        $link = ['plugin_grcmanager_complianceobligations_id' => (string) $obligation];
        $this->assertTrue(LogCoverage::declarePlatform($input + $link));
        $row = static fn (): array => array_values(array_filter(
            LogCoverage::declarations(),
            static fn (array $line): bool => $line['platform'] === 'graylog'
        ))[0];
        $this->assertSame('PHPU-LIRE-OBLIGATION', $row()['obligation']);
        $this->assertFalse($row()['obligation_hidden']);

        $this->revoke(SectionRights::ORGANISATION);
        LogCoverage::reset();
        $this->assertSame([], LogCoverage::obligationChoices());
        $this->assertSame('', $row()['obligation']);
        $this->assertSame('', $row()['obligation_url']);
        $this->assertTrue($row()['obligation_hidden']);
        $this->assertSame(365, $row()['required_days']);

        // Le formulaire n'envoie pas l'obligation : lien gardé.
        $this->assertTrue(LogCoverage::declarePlatform(['retention_days' => '300'] + $input));
        $this->assertSame($obligation, $row()['obligation_id']);
        $this->assertSame(300, $row()['retention_days']);

        // Nouvelle déclaration : une obligation non lisible n'est pas reliée.
        $this->assertTrue(LogCoverage::declarePlatform(['platform' => 'splunk'] + $input + $link));
        $splunk = array_column(LogCoverage::declarations(), 'obligation_id', 'platform');
        $this->assertSame(0, $splunk['splunk']);
    }

    public function testEbiosStudyNeedsTheRightOnProcesses(): void
    {
        $process = $this->create(BusinessProcess::class, ['name' => 'PHPU-LIRE-PROCESSUS']);
        $other = $this->create(BusinessProcess::class, ['name' => 'PHPU-LIRE-PROCESSUS-2']);
        $studyId = $this->create(EbiosStudy::class, ['name' => 'PHPU-LIRE-ETUDE']);
        $value = [
            'plugin_grcmanager_ebiosstudies_id' => $studyId, 'name' => 'PHPU-LIRE-VALEUR',
            'plugin_grcmanager_businessprocesses_id' => $process,
        ];
        $valueId = (int) (new EbiosValue())->add($value);
        $this->assertGreaterThan(0, $valueId);
        $study = new EbiosStudy();
        $this->assertTrue($study->getFromDB($studyId));
        $html = static function () use ($study): string {
            ob_start();
            EbiosStudy::displayTabContentForItem($study, 1);

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('PHPU-LIRE-PROCESSUS', $html());

        $this->revoke(Installer::CONTINUITY_RIGHT);
        $page = $html();
        $this->assertStringContainsString('PHPU-LIRE-VALEUR', $page);
        $this->assertStringNotContainsString('PHPU-LIRE-PROCESSUS', $page);

        $this->assertFalse((new EbiosValue())->add(['name' => 'PHPU-LIRE-REFUS'] + $value));
        foreach ([0, $other] as $sent) {
            $item = new EbiosValue();
            $this->assertTrue($item->update([
                'id' => $valueId, 'name' => 'PHPU-LIRE-' . $sent, 'plugin_grcmanager_businessprocesses_id' => $sent,
            ]));
            $this->assertTrue($item->getFromDB($valueId));
            $this->assertSame('PHPU-LIRE-' . $sent, $item->fields['name']);
            $this->assertSame($process, (int) $item->fields['plugin_grcmanager_businessprocesses_id']);
        }
    }

    public function testAttackPathsNeedTheRightOnRisks(): void
    {
        global $DB;

        $riskId = $this->create(Risk::class, ['title' => 'PHPU-LIRE-CHEMIN']);
        $DB->insert(AdAttackPathTables::IMPORTS, [
            'entities_id' => 0, 'tool' => 'bloodhound', 'domain' => 'lire.exemple.test', 'path_count' => 3,
            'date_import' => date('Y-m-d H:i:s'), 'file_sha256' => hash('sha256', 'lire.exemple.test'),
            'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $id = (int) $DB->insertId();
        $detail = AdAttackPath::present((array) AdAttackPath::getImport($id), true);
        $this->assertSame('PHPU-LIRE-CHEMIN', $detail['risk_name']);

        $this->revoke(SectionRights::RISK);
        $detail = AdAttackPath::present((array) AdAttackPath::getImport($id), true);
        $this->assertTrue($detail['risk_hidden']);
        $this->assertSame('', $detail['risk_url']);
        $this->assertNotNamed('PHPU-LIRE-CHEMIN', $detail);
    }

    public function testRecoveryCausalAndCartographyNeedTheRightOnTheItem(): void
    {
        $processId = $this->create(BusinessProcess::class, ['name' => 'PHPU-LIRE-REPRISE']);
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR']);
        $computerId = $this->create(Computer::class, ['name' => 'PHPU-LIRE-SERVEUR']);
        foreach (['Supplier' => $supplierId, 'Computer' => $computerId] as $itemtype => $itemsId) {
            $this->assertGreaterThan(0, (int) (new BusinessProcessItem())->add([
                'plugin_grcmanager_businessprocesses_id' => $processId,
                'itemtype' => $itemtype, 'items_id' => $itemsId,
            ]));
        }
        $process = new BusinessProcess();
        $this->assertTrue($process->getFromDB($processId));
        $this->assertCount(2, BusinessProcessRecovery::assetChoices($process));
        $this->revoke(Supplier::$rightname);
        $this->assertSame(['Computer:' . $computerId], array_keys(BusinessProcessRecovery::assetChoices($process)));

        $this->restore();
        $cause = CausalLink::key(Risk::class, $this->create(Risk::class, ['title' => 'PHPU-LIRE-CAUSE']));
        $effect = CausalLink::key(Risk::class, $this->create(Risk::class, ['title' => 'PHPU-LIRE-EFFET']));
        $this->revoke(SectionRights::RISK);
        $this->assertFalse((new CausalLink())->prepareInputForAdd(['cause' => $cause, 'effect' => $effect]));
        $this->restore();
        $this->assertIsArray((new CausalLink())->prepareInputForAdd(['cause' => $cause, 'effect' => $effect]));

        $this->revoke(Installer::CONTINUITY_RIGHT);
        ob_start();
        $shown = Cartography::displayTabContentForItem($process);
        $this->assertStringNotContainsString('PHPU-LIRE-REPRISE', (string) ob_get_clean());
        $this->assertFalse($shown);
    }

    public function testSupplierLinksAreKeptWithoutTheRightOnSuppliers(): void
    {
        global $DB;

        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR']);
        $other = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-AUTRE']);

        $subId = $this->create(SubProcessor::class, [
            'name' => 'PHPU-LIRE-SOUS-TRAITANT', 'suppliers_id' => $supplierId,
            'processing_country' => 'FR', 'storage_country' => 'IN',
        ]);
        $activityId = $this->create(ProcessingActivity::class, [
            'name' => 'PHPU-LIRE-TRAITEMENT', 'transfers_outside_eu' => 1,
            'transfer_safeguards' => 'scc', 'transfer_countries' => 'IN',
        ]);
        $transfer = [
            'name' => 'PHPU-LIRE-TRANSFERT', 'destination_country' => 'IN',
            TransferAssessment::ACTIVITY_FK => $activityId, 'suppliers_id' => $supplierId,
        ];
        $transferId = $this->create(TransferAssessment::class, $transfer);
        $questionnaireId = $this->create(CustomerQuestionnaire::class, [
            'name' => 'PHPU-LIRE-QUESTIONNAIRE', 'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER,
            'suppliers_id' => $supplierId,
        ]);
        $product = new CraProduct();
        $productId = $this->create(CraProduct::class, ['name' => 'PHPU-LIRE-PRODUIT']);
        $this->assertTrue($product->getFromDB($productId));
        $this->assertTrue(CraConformity::save($product, ['category' => 'none', 'suppliers_id' => $supplierId]));
        $DB->insert(CloudSecurityTables::ACCOUNTS, [
            'entities_id' => 0, 'provider' => 'aws', 'account_uid' => '000011112222', 'suppliers_id' => $supplierId,
        ]);
        $accountId = (int) $DB->insertId();
        $account = static fn (): array => array_column(CloudSecurity::pageData()['accounts'], null, 'id')[$accountId];
        $this->assertSame('PHPU-LIRE-FOURNISSEUR', $account()['supplier_name']);

        $this->revoke(Supplier::$rightname);
        $this->assertTrue($account()['supplier_hidden']);
        $this->assertNotNamed('PHPU-LIRE-FOURNISSEUR', $account());
        foreach ([0, $other] as $sent) {
            $this->assertFalse(CloudSecurity::linkSupplier($accountId, $sent));
            $this->assertTrue((new SubProcessor())->update(['id' => $subId, 'suppliers_id' => $sent]));
            $this->assertTrue((new TransferAssessment())->update(['id' => $transferId, 'suppliers_id' => $sent]));
            $this->assertTrue((new CustomerQuestionnaire())->update([
                'id' => $questionnaireId, 'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY,
                'customer_entities_id' => 0, 'suppliers_id' => $sent,
            ]));
            $this->assertTrue(CraConformity::save($product, ['category' => 'none', 'suppliers_id' => $sent]));
        }
        $this->assertSame($supplierId, (int) $account()['suppliers_id']);
        $this->assertSame($supplierId, (int) SubProcessor::getById($subId)->fields['suppliers_id']);
        $this->assertSame($supplierId, (int) TransferAssessment::getById($transferId)->fields['suppliers_id']);
        $this->assertSame($supplierId, (int) CraConformity::rowOf($productId)['suppliers_id']);
        $questionnaire = CustomerQuestionnaire::getById($questionnaireId);
        $this->assertSame($supplierId, (int) $questionnaire->fields['suppliers_id']);
        $this->assertSame(CustomerQuestionnaire::CUSTOMER_SUPPLIER, $questionnaire->fields['customer_type']);

        // Onglet et rapport du transfert : le fournisseur n'est pas nommé.
        $activity = new ProcessingActivity();
        $this->assertTrue($activity->getFromDB($activityId));
        ob_start();
        TransferAssessment::displayTabContentForItem($activity);
        $this->assertStringNotContainsString('PHPU-LIRE-FOURNISSEUR', (string) ob_get_clean());

        // Aucun nouveau lien vers un fournisseur non lisible, même avec un sous-traitant transmis.
        $this->assertFalse((new TransferAssessment())->add(['name' => 'PHPU-LIRE-REFUS'] + $transfer));
        $this->assertFalse((new TransferAssessment())->add([
            'name' => 'PHPU-LIRE-REFUS', TransferAssessment::SUBPROCESSOR_FK => 99999999,
        ] + $transfer));
        $this->assertFalse((new SubProcessor())->add([
            'name' => 'PHPU-LIRE-REFUS', 'suppliers_id' => $supplierId, 'entities_id' => 0,
        ]));
    }

    public function testApplicationSheetsKeepUnreadableLinks(): void
    {
        $appliance = new Appliance();
        $id = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-APPLICATION']);
        $this->assertTrue($appliance->getFromDB($id));
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR']);
        $softwareId = $this->create(Software::class, ['name' => 'PHPU-LIRE-LOGICIEL']);
        $waiverId = $this->create(Waiver::class, [
            'name' => 'PHPU-LIRE-DEROGATION', 'date_end' => date('Y-m-d', strtotime('+30 days')),
        ]);
        $links = ['suppliers_id' => $supplierId, 'softwares_id' => $softwareId, 'waivers' => [$waiverId]];
        $development = ['outsourced' => 1, 'environments_separated' => 'yes', 'suppliers_id' => $supplierId];
        $this->assertNull(ApprovedApplication::saveFor($id, ['status' => 'evaluation'] + $links));
        $this->assertNull(ApplicationSecurity::saveFor($id, $development));
        $html = static function (string $class) use ($appliance): string {
            ob_start();
            $class::displayTabContentForItem($appliance);

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('PHPU-LIRE-FOURNISSEUR', $html(ApprovedApplication::class));

        $this->revoke(Supplier::$rightname, Software::$rightname, SectionRights::CONTROL);
        foreach ([ApprovedApplication::class, ApplicationSecurity::class] as $class) {
            $page = $html($class);
            $this->assertNotSame('', $page);
            foreach (['PHPU-LIRE-FOURNISSEUR', 'PHPU-LIRE-LOGICIEL', 'PHPU-LIRE-DEROGATION'] as $name) {
                $this->assertStringNotContainsString($name, $page);
            }
        }
        foreach ([[], ['suppliers_id' => 0, 'softwares_id' => 0, 'waivers' => []]] as $sent) {
            $this->assertNull(ApprovedApplication::saveFor($id, ['status' => 'evaluation'] + $sent));
            $this->assertNull(ApplicationSecurity::saveFor($id, $sent + ['outsourced' => 0]));
            $sheet = (array) ApprovedApplication::getForAppliance($id);
            $this->assertSame($supplierId, (int) $sheet['suppliers_id']);
            $this->assertSame($softwareId, (int) $sheet['softwares_id']);
            $this->assertSame([$waiverId], json_decode((string) $sheet['waivers'], true));
            $this->assertSame($supplierId, (int) ApplicationSecurity::getForAppliance($id)['suppliers_id']);
        }

        // Autre application : aucun lien non lisible n'est enregistré.
        $other = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-APPLICATION-2']);
        $this->assertNull(ApprovedApplication::saveFor($other, ['status' => 'evaluation'] + $links));
        $this->assertNull(ApplicationSecurity::saveFor($other, $development));
        $sheet = (array) ApprovedApplication::getForAppliance($other);
        $this->assertSame(0, (int) $sheet['suppliers_id']);
        $this->assertSame(0, (int) $sheet['softwares_id']);
        $this->assertStringNotContainsString((string) $waiverId, (string) $sheet['waivers']);
        $this->assertSame(0, (int) ApplicationSecurity::getForAppliance($other)['suppliers_id']);
    }

    public function testAuditAndContextKeepUnreadableLinks(): void
    {
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-ORGANISME']);
        $groupId = $this->create(Group::class, ['name' => 'PHPU-LIRE-GROUPE']);
        $auditId = $this->create(Audit::class, ['title' => 'PHPU-LIRE-AUDIT', 'suppliers_id' => $supplierId]);
        $party = ['kind' => 'party', 'name' => 'PHPU-LIRE-PARTIE', 'relevance' => 'to_assess'];
        $links = ['suppliers_id' => $supplierId, 'groups_id' => $groupId, 'groups_id_internal' => $groupId];
        $partyId = $this->create(ContextItem::class, $party + $links);

        $this->revoke(Supplier::$rightname, Group::$rightname);
        $this->assertTrue((new Audit())->update(['id' => $auditId, 'suppliers_id' => 0]));
        $this->assertSame($supplierId, (int) Audit::getById($auditId)->fields['suppliers_id']);
        $newAudit = $this->create(Audit::class, ['title' => 'PHPU-LIRE-AUDIT-2', 'suppliers_id' => $supplierId]);
        $this->assertSame(0, (int) Audit::getById($newAudit)->fields['suppliers_id']);

        $this->assertTrue((new ContextItem())->update(['id' => $partyId] + array_fill_keys(array_keys($links), 0)));
        $newParty = $this->create(ContextItem::class, $party + $links);
        foreach ($links as $field => $value) {
            $this->assertSame($value, (int) ContextItem::getById($partyId)->fields[$field], $field);
            $this->assertSame(0, (int) ContextItem::getById($newParty)->fields[$field], $field);
        }
        // Le nom par défaut ne vient jamais d'un objet non lisible.
        $this->assertFalse((new ContextItem())->update(['id' => $partyId, 'name' => '']));

        // Sans session (tâche automatique, import) : seule l'existence compte.
        $entities = $_SESSION['glpiactiveentities'];
        unset($_SESSION['glpiactiveentities']);
        $this->assertSame($supplierId, FormPreset::linkToSave(Supplier::class, $supplierId, 0));
        $this->assertSame(0, FormPreset::linkToSave(Supplier::class, $supplierId + 999999, 0));
        $this->assertFalse(FormPreset::isHidden(Supplier::class, $supplierId));
        $_SESSION['glpiactiveentities'] = $entities;
    }

    public function testEventsAndFindingsKeepUnreadableLinks(): void
    {
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-PRESTATAIRE']);
        $event = ['name' => 'PHPU-LIRE-EVENEMENT', 'date_begin' => date('Y-m-d'), 'suppliers_id' => $supplierId];
        $eventId = $this->create(ComplianceEvent::class, $event);
        $auditId = $this->create(Audit::class, ['title' => 'PHPU-LIRE-AUDIT-LIE']);
        $findingId = $this->create(Nonconformity::class, [
            'title' => 'PHPU-LIRE-CONSTAT', 'plugin_grcmanager_audits_id' => $auditId,
        ]);
        $form = static function (string $class, int $id, array $options = []): string {
            ob_start();
            (new $class())->showForm($id, $options);

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('PHPU-LIRE-AUDIT-LIE', $form(Nonconformity::class, $findingId));

        $this->revoke(Supplier::$rightname, Audit::$rightname);
        $this->assertStringNotContainsString('PHPU-LIRE-PRESTATAIRE', $form(ComplianceEvent::class, $eventId));
        $page = $form(Nonconformity::class, $findingId);
        $this->assertStringNotContainsString('PHPU-LIRE-AUDIT-LIE', $page);
        // Le lien reste dans la liste, sans le nom : enregistrer la fiche ne le perd pas.
        $this->assertMatchesRegularExpression('/<option[^>]*value=.' . $auditId . '\\D/', $page);
        $this->assertTrue((new Nonconformity())->update(['id' => $findingId, 'plugin_grcmanager_audits_id' => 0]));
        $this->assertSame($auditId, (int) Nonconformity::getById($findingId)->fields['plugin_grcmanager_audits_id']);
        $this->assertStringNotContainsString(
            'PHPU-LIRE-AUDIT-LIE',
            $form(Nonconformity::class, 0, ['audit' => $auditId])
        );
        $this->assertTrue((new ComplianceEvent())->update(['id' => $eventId, 'suppliers_id' => 0]));
        $this->assertSame($supplierId, (int) ComplianceEvent::getById($eventId)->fields['suppliers_id']);
        $newEvent = $this->create(ComplianceEvent::class, $event);
        $this->assertSame(0, (int) ComplianceEvent::getById($newEvent)->fields['suppliers_id']);
    }

    public function testSubProcessorChoicesDoNotNameAnUnreadableSupplier(): void
    {
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR-ST']);
        $subId = $this->create(SubProcessor::class, ['name' => 'PHPU-LIRE-ST', 'suppliers_id' => $supplierId]);
        $this->assertStringContainsString(
            'PHPU-LIRE-FOURNISSEUR-ST',
            TransferAssessment::subProcessorChoices()[$subId]
        );

        $this->revoke(Supplier::$rightname);
        $choice = TransferAssessment::subProcessorChoices()[$subId];
        $this->assertStringContainsString('PHPU-LIRE-ST', $choice);
        $this->assertStringNotContainsString('PHPU-LIRE-FOURNISSEUR-ST', $choice);
        ob_start();
        (new TransferAssessment())->showForm(0);
        $this->assertStringNotContainsString('PHPU-LIRE-FOURNISSEUR-ST', (string) ob_get_clean());
    }

    public function testSupplierRiskKeepsItsSupplierAndRefusesAnUnreadableOne(): void
    {
        $supplierId = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-RISQUE-FOURNISSEUR']);
        $risk = ['title' => 'PHPU-LIRE-RISQUE', 'suppliers_id' => $supplierId, 'entities_id' => 0];
        $riskId = $this->create(SupplierRisk::class, $risk);

        $this->revoke(Supplier::$rightname);
        ob_start();
        (new SupplierRisk())->showForm($riskId);
        $page = (string) ob_get_clean();
        $this->assertStringContainsString('grc-hidden-link', $page);
        $this->assertStringNotContainsString('PHPU-LIRE-RISQUE-FOURNISSEUR', $page);
        $this->assertTrue((new SupplierRisk())->update(['id' => $riskId, 'suppliers_id' => 0]));
        $this->assertTrue((new SupplierRisk())->update(['id' => $riskId, 'title' => 'PHPU-LIRE-RISQUE-2']));
        $this->assertSame($supplierId, (int) SupplierRisk::getById($riskId)->fields['suppliers_id']);
        $this->assertFalse((new SupplierRisk())->add($risk));
    }

    public function testRequirementEvidenceIsKeptWithoutTheRightOnDocuments(): void
    {
        global $DB;

        $documentId = $this->create(Document::class, ['name' => 'PHPU-LIRE-PREUVE']);
        $save = static fn (array $input): ?string => StandardAssessment::save(
            'phpu-lire',
            0,
            ['X.1', 'X.2'],
            $input + ['code' => 'X.1', 'status' => 'compliant', 'comment' => 'PHPU']
        );
        $stored = static fn (string $code): int => (int) ($DB->request([
            'FROM'  => StandardAssessmentTables::TABLE,
            'WHERE' => ['standard' => 'phpu-lire', 'code' => $code],
        ])->current()['documents_id'] ?? 0);
        $this->assertNull($save(['documents_id' => $documentId]));

        $this->revoke(Document::$rightname);
        $this->assertNull($save(['documents_id' => 0]));
        $this->assertSame($documentId, $stored('X.1'));
        $this->assertNotNull($save(['code' => 'X.2', 'documents_id' => $documentId]));
        $this->assertSame(0, $stored('X.2'));
    }

    public function testNamesOfApplicationsDocumentsAndTrainingsNeedTheRight(): void
    {
        $applianceId = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-APPLICATION-IAC']);
        $documentId = $this->create(Document::class, ['name' => 'PHPU-LIRE-DOCUMENT']);
        $trainingId = $this->create(Training::class, ['title' => 'PHPU-LIRE-FORMATION']);
        $this->assertTrue(IacScan::canUseApplication($applianceId));
        $this->assertSame('PHPU-LIRE-DOCUMENT', FormPreset::linkName(Document::class, $documentId));
        $this->assertSame([$trainingId => 'PHPU-LIRE-FORMATION'], Competence::trainingTitles([$trainingId]));

        $this->revoke(Appliance::$rightname, Document::$rightname, Training::$rightname);
        $this->assertFalse(IacScan::canUseApplication($applianceId));
        $this->assertSame([], IacScan::selectableApplications());
        $this->assertNotSame('PHPU-LIRE-DOCUMENT', FormPreset::linkName(Document::class, $documentId));
        $this->assertNotContains('PHPU-LIRE-FORMATION', Competence::trainingTitles([$trainingId]));
    }

    public function testMonitoredServiceKeepsAProcessThePersonCannotRead(): void
    {
        global $DB;

        $process = $this->create(BusinessProcess::class, ['name' => 'PHPU-LIRE-SERVICE']);
        $DB->insert(ZabbixTables::SERVICES, [
            'entities_id' => 0, 'is_recursive' => 1, 'slaid' => 'phpu-lire', 'sla_name' => 'PHPU',
            'serviceid' => 'phpu-lire', 'service_name' => 'PHPU service', 'date_import' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $DB->insertId();
        ZabbixMonitoring::reset();
        $this->assertTrue(ZabbixMonitoring::linkService($id, $process));

        $this->revoke(Installer::CONTINUITY_RIGHT);
        ZabbixMonitoring::reset();
        $service = array_column(ZabbixMonitoring::pageData()['services'], null, 'id')[$id];
        $this->assertTrue($service['process_hidden']);
        $this->assertNotNamed('PHPU-LIRE-SERVICE', $service);
        $this->assertFalse(ZabbixMonitoring::linkService($id, 0));
        $this->assertSame($process, array_column(
            ZabbixMonitoring::pageData()['services'],
            'process_id',
            'id'
        )[$id]);
    }

    public function testScopeKeepsOnlyApprovedNamesOfUnreadableItems(): void
    {
        $approver = $this->createTestUser('Diane', 'Exemple');
        (new Profile_User())->add([
            'users_id' => $approver, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $approved = $this->create(Location::class, ['name' => 'PHPU-LIRE-SITE-APPROUVE']);
        $draft = $this->create(Location::class, ['name' => 'PHPU-LIRE-SITE-BROUILLON']);
        $refused = $this->create(Location::class, ['name' => 'PHPU-LIRE-SITE-REFUSE']);
        $add = static fn (int $id): bool => IsmsScope::addItem([
            'kind' => 'included', 'itemtype' => 'Location', 'items_id' => $id,
        ]);
        $this->assertTrue(IsmsScope::saveStatement(['statement' => 'PHPU périmètre Exemple']));
        $this->assertTrue($add($approved));
        $version = IsmsScopeVersion::requestApproval([$approver], 'PHPU première version', '', null);
        $this->assertTrue(IsmsScopeVersion::answer($version, $approver, true, ''));
        $this->assertTrue($add($draft));

        $this->revoke(Location::$rightname);
        $this->assertFalse($add($refused));
        $items = array_column(IsmsScope::items(), null, 'items_id');
        $this->assertSame('PHPU-LIRE-SITE-APPROUVE', $items[$approved]['name']);
        $this->assertSame('', $items[$approved]['url']);
        $this->assertStringContainsString('#' . $draft, $items[$draft]['name']);
        $this->assertNotNamed('PHPU-LIRE-SITE-BROUILLON', $items);
        $this->assertArrayNotHasKey($refused, $items);
        $this->assertSame(1, IsmsScopeVersion::status()['change_count']);
    }

    public function testRegistersKeepUnreadableLinksAndRefuseNewOnes(): void
    {
        $supplier = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR']);
        $otherSupplier = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-AUTRE']);
        $appliance = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-APPLICATION']);
        $otherAppliance = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-AUTRE']);
        $ticket = $this->create(Ticket::class, ['name' => 'PHPU-LIRE-TICKET', 'content' => 'PHPU']);
        $otherTicket = $this->create(Ticket::class, ['name' => 'PHPU-LIRE-AUTRE', 'content' => 'PHPU']);
        $loss = [
            'event_date' => date('Y-m-d'),
            'plugin_grcmanager_risks_id' => $this->create(Risk::class, ['title' => 'PHPU-LIRE-RISQUE']),
        ];
        $cases = [
            [AiSystem::class, 'suppliers_id', $supplier, $otherSupplier, []],
            [CraProduct::class, 'appliances_id', $appliance, $otherAppliance, []],
            [LossEvent::class, 'tickets_id', $ticket, $otherTicket, $loss],
        ];
        $ids = [];
        foreach ($cases as [$class, $field, $linked, $other, $extra]) {
            $ids[$class] = $this->create($class, ['name' => 'PHPU-LIRE-FICHE', $field => $linked] + $extra);
        }

        $this->revoke(Supplier::$rightname, Appliance::$rightname, Ticket::$rightname);
        foreach ($cases as [$class, $field, $linked, $other, $extra]) {
            foreach ([0, $other, $linked] as $sent) {
                $item = new $class();
                $name = 'PHPU-LIRE-FICHE-' . $sent;
                $this->assertTrue($item->update(['id' => $ids[$class], 'name' => $name, $field => $sent]), $class);
                $this->assertTrue($item->getFromDB($ids[$class]));
                $this->assertSame($name, $item->fields['name']);
                $this->assertSame($linked, (int) $item->fields[$field], $class);
            }
            $this->assertFalse((new $class())->add(
                ['name' => 'PHPU-LIRE-REFUS', 'entities_id' => 0, $field => $other] + $extra
            ), $class);
        }
    }

    public function testSupplierSecurityNeedsTheRightOnSuppliers(): void
    {
        FrameworkConfig::setEnabled(FrameworkSelection::ISO27036, true);
        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, true);
        SupplierReport::setEnabled(true);
        $id = $this->create(Supplier::class, ['name' => 'PHPU-LIRE-FOURNISSEUR']);
        $this->create(SupplierRisk::class, ['title' => 'PHPU-LIRE-RISQUE', 'suppliers_id' => $id]);
        $certification = new SupplierCertification();
        $certificationId = (int) $certification->add([
            'suppliers_id' => $id, 'type' => 'iso27001', 'name' => 'PHPU-LIRE-CERTIFICAT',
        ]);
        $this->assertGreaterThan(0, $certificationId);
        $today = date('Y-m-d');
        $row = static fn (): array => array_column(
            SupplierCriticality::overview($today),
            null,
            'suppliers_id'
        )[$id];
        $this->assertSame('PHPU-LIRE-FOURNISSEUR', $row()['name']);
        $this->assertNotSame('', $row()['url']);
        $this->assertNotNull(SupplierCriticality::view($id, $today));
        $this->assertNotNull(SupplierCertification::view($id, $today));
        $this->assertNotNull(Iso27036Relationship::view($id, $today));
        $this->assertNotNull(SupplierSecNumCloud::view($id));
        $this->assertNotNull(SupplierReport::createLink($id, 7, 1));
        $this->assertTrue((new SupplierCertification())->can($certificationId, READ));

        $this->revoke(Supplier::$rightname);
        $this->assertNotNamed('PHPU-LIRE-FOURNISSEUR', $row());
        $this->assertSame('', $row()['url']);
        $this->assertNull(SupplierCriticality::view($id, $today));
        $this->assertNull(SupplierCertification::view($id, $today));
        $this->assertNull(Iso27036Relationship::view($id, $today));
        $this->assertNull(SupplierSecNumCloud::view($id));
        $this->assertNull(SupplierPosture::view($id));
        $this->assertNull(SupplierReport::createLink($id, 7, 1));
        $this->assertSame('rights', SupplierCriticality::save($id, []));
        $this->assertSame('rights', Iso27036Relationship::save($id, []));
        $this->assertSame('not_found', SupplierPosture::saveDomain($id, 'lire.exemple.test'));
        $this->assertSame('not_found', SupplierSecNumCloud::save($id, true, '', ''));
        foreach ([READ, UPDATE, PURGE] as $right) {
            $this->assertFalse((new SupplierCertification())->can($certificationId, $right));
        }
    }

    public function testApplicationsOfAChangeAndOfAThreatModelNeedTheRight(): void
    {
        global $DB;

        $id = $this->create(Appliance::class, ['name' => 'PHPU-LIRE-APPLICATION']);
        $this->assertNull(ApplicationSecurity::saveFor($id, ['outsourced' => 0]));
        $changeId = $this->create(Change::class, ['name' => 'PHPU-LIRE-CHANGEMENT', 'content' => 'PHPU']);
        $this->assertGreaterThan(0, (int) (new Change_Item())->add([
            'changes_id' => $changeId, 'itemtype' => Appliance::class, 'items_id' => $id,
        ]));
        $now = date('Y-m-d H:i:s');
        $DB->update(Change::getTable(), ['status' => Change::SOLVED, 'solvedate' => $now], ['id' => $changeId]);
        $change = new Change();
        $this->assertTrue($change->getFromDB($changeId));
        $tab = static function () use ($change): string {
            ob_start();
            ReleaseValidation::displayTabContentForItem($change);

            return (string) ob_get_clean();
        };
        $release = static fn (): array => array_column(SecureDevelopment::releases($now), null, 'id')[$changeId];
        $this->assertStringContainsString('PHPU-LIRE-APPLICATION', $tab());
        $this->assertSame(['PHPU-LIRE-APPLICATION'], $release()['applications']);
        $this->assertTrue(ThreatModel::canUseApplication($id));

        $this->revoke(Appliance::$rightname);
        $page = $tab();
        $this->assertNotSame('', $page);
        $this->assertStringNotContainsString('PHPU-LIRE-APPLICATION', $page);
        $this->assertCount(1, $release()['applications']);
        $this->assertNotNamed('PHPU-LIRE-APPLICATION', $release());
        $this->assertFalse(ThreatModel::canUseApplication($id));
    }

    public function testIncidentMessagesAlertsAndReportsNeedTheRightOnTheItem(): void
    {
        global $DB;

        $computerId = $this->create(Computer::class, ['name' => 'PHPU-LIRE-SERVEUR']);
        $incident = new PluginGrcmanagerSecurityIncident();
        $incidentId = $this->create(PluginGrcmanagerSecurityIncident::class, [
            'name' => 'PHPU-LIRE-INCIDENT', 'content' => 'PHPU',
        ]);
        $this->assertGreaterThan(0, (int) (new PluginGrcmanagerSecurityIncident_Item())->add([
            'plugin_grcmanager_securityincidents_id' => $incidentId,
            'itemtype' => Computer::class, 'items_id' => $computerId,
        ]));
        $this->assertTrue($incident->getFromDB($incidentId));
        $rows = new \ReflectionMethod(SophosCentralAlert::class, 'reviewRows');
        $review = static fn (): array => $rows->invoke(null, [[
            'id' => 1, 'kind' => 'alert', 'name' => 'PHPU', 'detected_at' => '', 'severity' => 'high',
            'hostname' => 'phpu', 'username' => '', 'computers_id' => $computerId, 'entities_id' => 0, 'data' => '{}',
        ]])[0];
        $documentId = $this->create(Document::class, ['name' => 'PHPU-LIRE-DOCUMENT']);
        $requestId = 987654321;
        $DB->insert(DataSubjectExecutionTables::EXECUTIONS, [
            'plugin_grcmanager_datasubjectrequests_id' => $requestId, 'action' => 'access_export',
            'documents_id' => $documentId, 'date' => date('Y-m-d H:i:s'),
        ]);
        $this->assertSame('PHPU-LIRE-SERVEUR', CrisisCommunication::valuesFor($incident)['affected_systems']);
        $this->assertSame('PHPU-LIRE-SERVEUR', $review()['computer']);
        $this->assertSame('PHPU-LIRE-DOCUMENT', DataSubjectExecution::executions($requestId)[0]['document_name']);

        $this->revoke(Computer::$rightname, Document::$rightname);
        $this->assertSame('', CrisisCommunication::valuesFor($incident)['affected_systems']);
        $this->assertNotNamed('PHPU-LIRE-SERVEUR', $review());
        $this->assertSame('', $review()['computer_url']);
        $execution = DataSubjectExecution::executions($requestId)[0];
        $this->assertSame('', $execution['document_name']);
        $this->assertSame('', $execution['document_url']);
    }
}
