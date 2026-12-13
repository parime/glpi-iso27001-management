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

use Computer;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use Supplier;

/**
 * Issue #1513 : règles du registre des risques qui produisent des preuves (ISO/IEC 27001, 6.1.2 et
 * 6.1.3) : pas de clôture d'un risque réduit ou transféré sans plan de traitement, pas de
 * déplacement vers une entité hors de la session, actifs et fournisseurs liés limités au périmètre
 * de l'utilisateur, scores affichés et formulaire rendu avec les liens visibles seulement.
 */
final class RiskFormRulesTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEntities = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEntities as $key => $value) {
            $_SESSION[$key] = $value;
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function risk(string $title, array $extra = []): int
    {
        $id = (int) (new Risk())->add($extra + [
            'title'       => $title,
            'entities_id' => 0,
            'probability' => 'possible',
            'impact'      => 'high',
            'status'      => 'identified',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function onlyEntities(array $entities): void
    {
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
    }

    public function testAMitigatedRiskCannotBeClosedWithoutATreatmentPlan(): void
    {
        $id = $this->risk('PHPUnit clôture sans plan', ['treatment' => 'mitigate']);
        $risk = new Risk();
        $risk->getFromDB($id);
        $this->assertFalse($risk->update(['id' => $id, 'status' => 'closed']));
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $this->assertSame('identified', (string) Risk::getById($id)->fields['status']);

        // Création directement close : refusée aussi.
        $this->assertFalse((new Risk())->add([
            'title' => 'PHPUnit créé clos', 'entities_id' => 0, 'probability' => 'possible',
            'impact' => 'high', 'treatment' => 'transfer', 'status' => 'closed',
        ]));

        // Avec une action au plan, la clôture passe.
        $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add([
            'plugin_grcmanager_risks_id' => $id, 'description' => 'PHPUnit action du plan',
            'due_date' => date('Y-m-d', strtotime('+5 days')),
        ]));
        $risk->getFromDB($id);
        $this->assertTrue($risk->update(['id' => $id, 'status' => 'closed']));
        $this->assertSame('closed', (string) Risk::getById($id)->fields['status']);

        // Un risque accepté se clôt sans plan.
        $accepted = $this->risk(
            'PHPUnit accepté',
            ['treatment' => 'accept', 'justification' => 'Coût disproportionné']
        );
        $risk->getFromDB($accepted);
        $this->assertTrue($risk->update(['id' => $accepted, 'status' => 'closed']));
    }

    public function testARiskIsNeverMovedToAnEntityOutsideTheSession(): void
    {
        $inside = $this->createTestEntity(0, 'PHPUnit entité visible');
        $outside = $this->createTestEntity(0, 'PHPUnit entité hors session');
        $id = $this->risk('PHPUnit déplacement');
        $this->onlyEntities([0, $inside]);

        $risk = new Risk();
        $risk->getFromDB($id);
        $this->assertTrue($risk->update([
            'id' => $id, 'entities_id' => $outside, 'title' => 'PHPUnit déplacement refusé',
        ]));
        $after = Risk::getById($id);
        $this->assertSame(0, (int) $after->fields['entities_id'], 'entité hors session ignorée');
        $this->assertSame('PHPUnit déplacement refusé', (string) $after->fields['title'], 'le reste est enregistré');

        $this->assertFalse((new Risk())->add([
            'title' => 'PHPUnit créé hors session', 'entities_id' => $outside,
            'probability' => 'possible', 'impact' => 'high',
        ]));
        $this->assertSame(0, countElementsInTable(Risk::getTable(), ['title' => 'PHPUnit créé hors session']));

        $risk->getFromDB($id);
        $this->assertTrue($risk->update(['id' => $id, 'entities_id' => $inside]));
        $this->assertSame($inside, (int) Risk::getById($id)->fields['entities_id']);
    }

    public function testLinkedAssetsAndSuppliersAreLimitedToTheSessionEntities(): void
    {
        $outside = $this->createTestEntity(0, 'PHPUnit entité des actifs');
        $visible = (int) (new Computer())->add(['name' => 'PHPUnit poste visible', 'entities_id' => 0]);
        $hidden = (int) (new Computer())->add(['name' => 'PHPUnit poste caché', 'entities_id' => $outside]);
        $supplier = (int) (new Supplier())->add(['name' => 'PHPUnit fournisseur lié', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $visible * $hidden * $supplier);
        $id = $this->risk('PHPUnit actifs liés');
        $otherRisk = $this->risk('PHPUnit risque filiale', ['entities_id' => $outside]);
        Risk::syncImportedAssets($id, [
            ['itemtype' => Computer::class, 'items_id' => $visible],
            ['itemtype' => Computer::class, 'items_id' => $hidden],
            ['itemtype' => Supplier::class, 'items_id' => $supplier],
        ]);
        Risk::syncImportedAssets($otherRisk, [['itemtype' => Supplier::class, 'items_id' => $supplier]]);

        $this->onlyEntities([0]);
        $linked = Risk::getLinkedAssets($id);
        $names = array_column($linked, 'name');
        $this->assertContains('PHPUnit poste visible', $names);
        $this->assertNotContains('PHPUnit poste caché', $names, 'actif d\'une entité hors session');
        $byType = Risk::getLinkedAssetIdsByType($id);
        $this->assertSame([$visible], $byType[Computer::class]);

        $titles = array_column(Risk::getRisksLinkedToSupplier($supplier), 'title');
        $this->assertContains('PHPUnit actifs liés', $titles);
        $this->assertNotContains('PHPUnit risque filiale', $titles, 'risque d\'une entité hors session');
        $this->assertSame([], Risk::getRisksLinkedToSupplier(0));

        // Fournisseur supprimé définitivement : il n'est plus lié à aucun risque.
        $item = new Supplier();
        $item->getFromDB($supplier);
        Risk::forgetLinkedItem($item);
        $this->assertSame([], Risk::getRisksLinkedToItem(Supplier::class, $supplier));
    }

    public function testScoresAreDisplayedAsComputedFromTheRating(): void
    {
        $id = $this->risk('PHPUnit score affiché', ['residual_probability' => 'rare', 'residual_impact' => 'low']);
        $fields = Risk::getById($id)->fields;
        $scoring = RiskMatrixConfig::scoring();
        $this->assertEqualsWithDelta($scoring->score('possible', 'high'), (float) $fields['computed_score'], 0.01);
        $this->assertSame(
            htmlescape(Risk::formatScore($fields['computed_score'])),
            Risk::getSpecificValueToDisplay('computed_score', ['computed_score' => $fields['computed_score']])
        );
        $this->assertSame(
            htmlescape(Risk::formatScore($fields['residual_score'])),
            Risk::getSpecificValueToDisplay('residual_score', $fields['residual_score'])
        );

        // Résiduel non évalué : jamais le même affichage qu'un score.
        $empty = Risk::getSpecificValueToDisplay('residual_score', '');
        $this->assertNotSame(htmlescape(Risk::formatScore(0)), $empty);
        $this->assertSame($empty, Risk::getSpecificValueToDisplay('residual_level', ''));
        $this->assertNotSame($empty, Risk::getSpecificValueToDisplay('residual_level', 'low'));
        $this->assertSame(
            Risk::getSpecificValueToDisplay('risk_level', 'high'),
            Risk::getSpecificValueToDisplay('target_level', 'high')
        );
        $this->assertNotSame(
            Risk::getSpecificValueToDisplay('target_level', 'high'),
            Risk::getSpecificValueToDisplay('target_level', '')
        );

        // Filtres de recherche : une vraie liste pour les niveaux résiduels et le risque cible.
        foreach (['residual_level', 'target_level', 'risk_level'] as $field) {
            $select = (string) Risk::getSpecificValueToSelect($field, 'filtre', 'high');
            $this->assertStringContainsString('<select', $select);
        }
    }

    public function testTheFormShowsOnlyVisibleLinksAndTheTreatmentPlan(): void
    {
        $outside = $this->createTestEntity(0, 'PHPUnit entité du formulaire');
        $visible = (int) (new Computer())->add(['name' => 'PHPUnit poste du formulaire', 'entities_id' => 0]);
        $hidden = (int) (new Computer())->add(['name' => 'PHPUnit poste secret', 'entities_id' => $outside]);
        $id = $this->risk('PHPUnit formulaire du risque', ['treatment' => 'mitigate']);
        Risk::syncImportedAssets($id, [
            ['itemtype' => Computer::class, 'items_id' => $visible],
            ['itemtype' => Computer::class, 'items_id' => $hidden],
        ]);
        $this->onlyEntities([0]);

        $risk = new Risk();
        ob_start();
        $risk->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPUnit formulaire du risque', $html);
        $this->assertStringContainsString('PHPUnit poste du formulaire', $html);
        $this->assertStringNotContainsString('PHPUnit poste secret', $html);

        // Nouveau risque : le formulaire s'affiche vide, sans lien.
        ob_start();
        (new Risk())->showForm(0);
        $new = (string) ob_get_clean();
        $this->assertStringNotContainsString('PHPUnit formulaire du risque', $new);
        $this->assertStringContainsString('name="title"', $new);
    }
}
