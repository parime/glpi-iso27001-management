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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BusinessImpact;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\Config\SupplierCriticalitySettings;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Install\SupplierCriticalityTables;
use GlpiPlugin\Grcmanager\Services\Supplier\CertificationRules;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules as Rules;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierCriticality;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SupplierSecurityTab;
use Supplier;

/**
 * Issue #1867 : criticité inhérente des fournisseurs et registre de leurs certifications : calcul
 * depuis la BIA et les sous-traitants ultérieurs, surcharge tracée, échéances inchangées sans action,
 * droits et entités, rappel, purge. Données fictives ; aucun libellé comparé.
 */
final class SupplierCriticalityTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-03-10';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->freezeClock((int) strtotime(self::TODAY . ' 09:00:00'));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function supplier(int $entity = 0, string $name = 'Fournisseur fictif 1867'): Supplier
    {
        $item = new Supplier();
        $id = (int) $item->add(['name' => $name, 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function risk(Supplier $supplier, ?string $review): int
    {
        $id = (int) (new SupplierRisk())->add([
            'suppliers_id' => $supplier->getID(),
            'title'        => 'Risque fictif 1867',
            'probability'  => 'possible',
            'impact'       => 'medium',
            'entities_id'  => (int) $supplier->fields['entities_id'],
        ] + ($review === null ? [] : ['review_date' => $review]));
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param array<string, string> $criteria
     * @param array<string, string> $input
     */
    private function classify(Supplier $supplier, array $criteria = [], array $input = []): string
    {
        return SupplierCriticality::save($supplier->getID(), $input + ['criteria' => $criteria + [
            'personal_data' => '3', 'system_access' => '3', 'substitutability' => '3',
        ]]);
    }

    /** @return array<string, mixed> */
    private function row(Supplier $supplier): array
    {
        global $DB;

        return $DB->request([
            'FROM'  => SupplierCriticalityTables::CRITICALITIES,
            'WHERE' => ['suppliers_id' => $supplier->getID()],
        ])->current() ?? [];
    }

    private function reviewDate(int $riskId): ?string
    {
        $risk = new SupplierRisk();
        $this->assertTrue($risk->getFromDB($riskId));

        return $risk->fields['review_date'];
    }

    public function testTheTierComesFromTheAnswersTheBiaAndTheSubProcessors(): void
    {
        global $DB;

        $supplier = $this->supplier();
        $id = $supplier->getID();
        $this->assertNull(SupplierCriticality::view($id, self::TODAY)['requirements']);
        $this->assertSame('answers', SupplierCriticality::save($id, ['criteria' => ['personal_data' => '1']]));
        $this->assertSame([], $this->row($supplier));

        $answers = ['personal_data' => '0', 'system_access' => '0', 'substitutability' => '0'];
        $this->assertSame('', $this->classify($supplier, $answers));
        $this->assertSame(Rules::TIER_LOW, SupplierCriticality::tierOf($id));
        $this->assertTrue(SupplierCriticality::view($id, self::TODAY)['criteria']['business_criticality']['unknown']);

        // Un processus critique et un sous-traitant ultérieur hors EEE apparaissent.
        $process = new BusinessProcess();
        $processId = (int) $process->add(['name' => 'Processus fictif 1867', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $processId);
        $this->assertGreaterThan(0, (int) (new BusinessProcessItem())->add([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'itemtype' => Supplier::class,
            'items_id' => $id,
        ]));
        $DB->insert(BusinessImpact::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'horizon_hours' => 24, 'financial' => 1, 'legal' => 0, 'reputation' => 4, 'operational' => 2,
        ]);
        foreach ([['US', 'accepted'], ['FR', 'ended']] as [$country, $decision]) {
            $DB->insert(SubProcessor::getTable(), [
                'suppliers_id' => $id, 'name' => 'Sous-traitant fictif', 'entities_id' => 0,
                'processing_country' => $country, 'storage_country' => $country, 'decision' => $decision,
            ]);
        }
        $sources = SupplierCriticality::sources([$id])[$id];
        $this->assertSame(3, $sources['business_criticality'], 'pire impact de la BIA');
        $this->assertSame(1, $sources['sub_processing'], 'un sous-traitant arrêté ne compte pas');
        $this->assertGreaterThan(0, $sources['location']);

        // Le niveau enregistré ne bouge pas seul : l'écart est signalé, puis pris à l'enregistrement.
        $view = SupplierCriticality::view($id, self::TODAY);
        $this->assertSame(Rules::TIER_LOW, $view['tier']);
        $this->assertSame(Rules::TIER_MEDIUM, $view['live']);
        $this->assertSame('', $this->classify($supplier, $answers));
        $this->assertSame(Rules::TIER_MEDIUM, SupplierCriticality::tierOf($id));
        $this->assertSame('', SupplierCriticality::view($id, self::TODAY)['live']);
    }

    public function testAManualTierNeedsAReasonAndKeepsItsAuthor(): void
    {
        $supplier = $this->supplier();
        $noReason = ['tier_override' => 'low', 'override_reason' => ' '];
        $this->assertSame('reason', $this->classify($supplier, [], $noReason));
        $this->assertSame([], $this->row($supplier));

        $this->assertSame('', $this->classify($supplier, [], [
            'tier_override' => 'low', 'override_reason' => 'Contrat résilié <b>1867</b>',
        ]));
        $row = $this->row($supplier);
        $this->assertSame(Rules::TIER_CRITICAL, $row['tier'], 'le niveau calculé reste visible');
        $this->assertSame(Rules::TIER_LOW, SupplierCriticality::tierOf($supplier->getID()));
        $this->assertSame((int) $_SESSION['glpiID'], (int) $row['users_id_override']);
        $this->assertSame(self::TODAY . ' 09:00:00', $row['date_override']);

        // Le motif inchangé garde sa date ; retirer la surcharge efface son auteur.
        $this->freezeClock((int) strtotime('2026-04-10 09:00:00'));
        $this->classify($supplier, [], ['tier_override' => 'low', 'override_reason' => 'Contrat résilié <b>1867</b>']);
        $this->assertSame(self::TODAY . ' 09:00:00', $this->row($supplier)['date_override']);
        $html = TemplateRenderer::getInstance()->render('@grcmanager/tabs/supplier_criticality.html.twig', [
            'c' => SupplierCriticality::view($supplier->getID(), self::TODAY),
        ]);
        $this->assertStringContainsString('id="grc-supplier-criticality-override"', $html);
        $this->assertStringNotContainsString('<b>1867</b>', $html);
        $this->assertSame('', $this->classify($supplier));
        $row = $this->row($supplier);
        $this->assertSame('', $row['tier_override']);
        $this->assertNull($row['date_override']);
        $this->assertSame(0, (int) $row['users_id_override']);
    }

    public function testReviewDatesOnlyChangeForTheTickedRisks(): void
    {
        $supplier = $this->supplier();
        $id = $supplier->getID();
        $kept = $this->risk($supplier, '2028-01-01');
        $ticked = $this->risk($supplier, '2028-02-02');
        $other = $this->risk($this->supplier(0, 'Autre fournisseur 1867'), '2028-03-03');

        $this->assertSame([], SupplierCriticality::proposals($id, self::TODAY), 'non classé : aucune proposition');
        $this->assertSame('', $this->classify($supplier));
        $this->assertTrue(SupplierCriticalitySettings::save(
            ['tiers' => ['critical' => ['months' => 3]]] + SupplierCriticalitySettings::load()
        ));
        $this->assertSame('2028-01-01', $this->reviewDate($kept), 'classer ou régler ne change aucune échéance');
        $this->assertCount(2, SupplierCriticality::proposals($id, self::TODAY));

        // Un risque d'un autre fournisseur, même coché, est ignoré.
        $this->assertSame(1, SupplierCriticality::applyReviews($id, [(string) $ticked, $other, 'x'], self::TODAY));
        $this->assertSame('2028-01-01', $this->reviewDate($kept));
        $this->assertSame('2026-06-10', $this->reviewDate($ticked));
        $this->assertSame('2028-03-03', $this->reviewDate($other));
    }

    public function testRightsAndEntitiesAreEnforced(): void
    {
        $supplier = $this->supplier();
        $id = $supplier->getID();
        $this->assertSame('', $this->classify($supplier));
        $certification = new SupplierCertification();
        $certificationId = (int) $certification->add(['suppliers_id' => $id, 'type' => 'iso27001']);
        $this->assertGreaterThan(0, $certificationId);

        // Lecture seule.
        $_SESSION['glpiactiveprofile'][SupplierCriticality::RIGHTNAME] = READ;
        $this->assertFalse(SupplierCriticality::view($id, self::TODAY)['can_manage']);
        $this->assertSame('rights', $this->classify($supplier));
        $this->assertNull(SupplierCriticality::applyReviews($id, [], self::TODAY));
        $this->assertSame('', SupplierCertification::view($id, self::TODAY)['add_url']);
        $this->assertFalse((bool) $certification->can($certificationId, UPDATE));

        // Sans le droit des risques fournisseurs.
        $_SESSION['glpiactiveprofile'][SupplierCriticality::RIGHTNAME] = 0;
        $this->assertNull(SupplierCriticality::view($id, self::TODAY));
        $this->assertNull(SupplierCertification::view($id, self::TODAY));
        $this->assertSame([], SupplierCriticality::overview(self::TODAY));
        $this->assertNull(SupplierCriticality::evidence('A.5.19'));
        $this->assertFalse(SupplierCriticality::getMenuContent());

        // Autre entité : ni lecture, ni écriture, ni liste.
        $_SESSION['glpiactiveprofile'][SupplierCriticality::RIGHTNAME] = ALLSTANDARDRIGHT;
        $entity = $this->createTestEntity(0, 'Entité fictive 1867');
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiparententities'] = [];
        $this->assertNull(SupplierCriticality::view($id, self::TODAY));
        $this->assertSame('rights', $this->classify($supplier));
        $this->assertFalse((bool) $certification->can($certificationId, READ));
        $input = ['suppliers_id' => $id, 'type' => 'hds', 'entities_id' => $entity];
        $this->assertFalse((bool) (new SupplierCertification())->can(-1, CREATE, $input), 'entité forgée');
        $this->assertNotContains(
            $id,
            array_column(SupplierCriticality::overview(self::TODAY), 'suppliers_id')
        );
    }

    public function testTheListShowsOverdueReviewsAndDocumentsToRequest(): void
    {
        $supplier = $this->supplier();
        $id = $supplier->getID();
        $this->risk($supplier, '2026-03-01');
        $find = static function () use ($id): array {
            foreach (SupplierCriticality::overview(self::TODAY) as $row) {
                if ($row['suppliers_id'] === $id) {
                    return $row;
                }
            }

            return [];
        };
        $row = $find();
        $this->assertTrue(SupplierCriticality::matches($row, SupplierCriticality::FILTER_UNCLASSIFIED));
        $this->assertTrue(SupplierCriticality::matches($row, SupplierCriticality::FILTER_OVERDUE));
        $this->assertSame([], $row['to_request']);

        $this->classify($supplier);
        $certificate = CertificationRules::DOCUMENT_CERTIFICATE;
        $this->assertContains($certificate, $find()['to_request']);
        $certification = new SupplierCertification();
        $certificationId = (int) $certification->add([
            'suppliers_id' => $id, 'type' => 'iso27001', 'valid_until' => '2027-01-01', 'scope_coverage' => 'full',
        ]);
        $row = $find();
        $this->assertNotContains($certificate, $row['to_request']);
        $this->assertTrue(SupplierCriticality::matches($row, Rules::TIER_CRITICAL));
        // Écart : le périmètre ne couvre pas le service acheté.
        $this->assertTrue($certification->update(['id' => $certificationId, 'scope_coverage' => 'none']));
        $this->assertContains($certificate, $find()['to_request']);

        $this->assertNull(SupplierCriticality::evidence('A.5.20'));
        foreach (['A.5.19', 'A.5.22'] as $code) {
            $this->assertNotEmpty(SupplierCriticality::evidence($code)['sources'][0]['badges']);
        }
        $supplierRow = new Supplier();
        $supplierRow->getFromDB($id);
        ob_start();
        $this->assertTrue(SupplierSecurityTab::displayTabContentForItem($supplierRow));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('id="grc-supplier-criticality"', $html);
        $this->assertStringContainsString('data-state="' . CertificationRules::PIECE_SCOPE_GAP . '"', $html);
    }

    public function testACertificationIsCheckedAndStaysWithItsSupplier(): void
    {
        $supplier = $this->supplier();
        $other = $this->supplier(0, 'Autre fournisseur 1867');
        $certification = new SupplierCertification();
        $this->assertFalse($certification->add(['suppliers_id' => $supplier->getID(), 'type' => 'forged']));
        $this->assertFalse($certification->add(['suppliers_id' => 0, 'type' => 'hds']));
        $id = (int) $certification->add([
            'suppliers_id' => $supplier->getID(), 'type' => 'hds', 'valid_until' => '2027-01-01', 'tickets_id' => 5,
        ]);
        $this->assertTrue($certification->getFromDB($id));
        $this->assertSame(0, (int) $certification->fields['tickets_id']);
        $this->assertFalse($certification->update(['id' => $id, 'issue_date' => '2027-05-01']), 'début après la fin');
        $this->assertTrue($certification->update(['id' => $id, 'suppliers_id' => $other->getID(), 'number' => 'N1']));
        $certification->getFromDB($id);
        $this->assertSame($supplier->getID(), (int) $certification->fields['suppliers_id']);
        $this->assertSame('N1', $certification->fields['number']);
        // Un formulaire ne peut pas se faire passer pour le plugin.
        $certification->update(['id' => $id, 'tickets_id' => 5, '_grc_internal' => true, 'number' => 'N2']);
        $certification->getFromDB($id);
        $this->assertSame(0, (int) $certification->fields['tickets_id']);
        $this->assertSame('N2', $certification->fields['number']);
    }

    public function testOneRenewalTicketPerDateWithTheEvidenceTask(): void
    {
        global $DB;

        $supplier = $this->supplier();
        $certification = new SupplierCertification();
        $id = (int) $certification->add([
            'suppliers_id' => $supplier->getID(), 'type' => 'iso27001', 'valid_until' => '2026-04-01',
        ]);
        $this->assertSame(1, SupplierCertification::runReminders(self::TODAY));
        $this->assertSame(0, SupplierCertification::runReminders(self::TODAY), 'un seul ticket par échéance');
        $certification->getFromDB($id);
        $ticket = new \Ticket();
        $this->assertTrue($ticket->getFromDB((int) $certification->fields['tickets_id']));
        $this->assertSame((int) $supplier->fields['entities_id'], (int) $ticket->fields['entities_id']);

        // Une nouvelle date réarme le rappel, un certificat plus récent le rend inutile.
        $this->assertTrue($certification->update(['id' => $id, 'valid_until' => '2026-04-02']));
        $newId = (int) (new SupplierCertification())->add([
            'suppliers_id' => $supplier->getID(), 'type' => 'iso27001', 'valid_until' => '2029-04-01',
        ]);
        $this->assertSame(0, SupplierCertification::runReminders(self::TODAY));
        $this->assertTrue((new SupplierCertification())->delete(['id' => $newId], true));
        $this->assertSame(1, SupplierCertification::runReminders(self::TODAY));

        // La tâche automatique des validités de preuves (#145) porte ce rappel.
        $certification->update(['id' => $id, 'valid_until' => date('Y-m-d', strtotime('+5 days'))]);
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(Evidence::class, 'evidencereminder'));
        Evidence::cronEvidencereminder($task);
        $this->assertGreaterThan(0, (int) ($DB->request([
            'SELECT' => 'tickets_id', 'FROM' => SupplierCertification::getTable(), 'WHERE' => ['id' => $id],
        ])->current()['tickets_id'] ?? 0));
    }

    public function testAPurgedSupplierTakesItsRecordsAway(): void
    {
        $supplier = $this->supplier();
        $this->classify($supplier);
        $id = (int) (new SupplierCertification())->add(['suppliers_id' => $supplier->getID(), 'type' => 'insurance']);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($supplier->delete(['id' => $supplier->getID()], true));
        plugin_grcmanager_forget_quality_item($supplier);
        $this->assertSame([], $this->row($supplier));
        $this->assertFalse((new SupplierCertification())->getFromDB($id));
    }
}
