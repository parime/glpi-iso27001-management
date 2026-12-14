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
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;

/**
 * Issue #1513 (couverture) : onglet « SBOM et VEX » d'une application et page de lecture des
 * nomenclatures (issue #869). Onglet et page fermés sans le droit du plugin ou de l'application,
 * nomenclatures d'une application d'une autre entité ou supprimée jamais listées, données de
 * l'onglet exactes (nomenclature détaillée, déclarations, droit de modifier), refus expliqués.
 */
final class ProductSbomScreensTest extends GrcmanagerIntegrationTestCase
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

    private function appliance(int $entityId, string $name): Appliance
    {
        $appliance = new Appliance();
        $id = (int) $appliance->add(['name' => $name, 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $id);
        $appliance->getFromDB($id);

        return $appliance;
    }

    private static function cyclonedx(string $library): string
    {
        return (string) json_encode([
            'bomFormat' => 'CycloneDX', 'specVersion' => '1.6',
            'components' => [
                ['bom-ref' => 'c-1', 'name' => $library, 'version' => '1.0.0'],
                ['bom-ref' => 'c-2', 'name' => $library . '-extra', 'version' => '2.0.0'],
            ],
            'vulnerabilities' => [[
                'id' => 'CVE-2099-0151', 'ratings' => [['score' => 7.5]], 'affects' => [['ref' => 'c-1']],
            ]],
        ]);
    }

    public function testTheTabShowsTheImportedBillOfMaterialsAndStatements(): void
    {
        $appliance = $this->appliance(0, 'PHPU-1513-APP-01');
        $id = $appliance->getID();
        $imported = ProductSbom::importSbom($id, '1.0', self::cyclonedx('phpu1513-lib'), 'a.cdx.json');
        $this->assertSame('', $imported['error']);
        $this->assertSame('', ProductSbom::declare($id, [
            'product_version' => '1.0', 'vulnerability_id' => 'CVE-2099-0151', 'component' => 'phpu1513-lib',
            'status' => 'not_affected', 'justification' => 'vulnerable_code_not_present',
        ]));

        $tabs = (new ProductSbom())->getTabNameForItem($appliance);
        $this->assertIsArray($tabs);
        $this->assertCount(1, $tabs);

        $data = ProductSbom::tabData($appliance);
        $this->assertSame($id, $data['appliances_id']);
        $this->assertTrue($data['can_edit']);
        $this->assertCount(1, $data['sboms']);
        $this->assertSame(2, count($data['sboms'][0]['listed_components']));
        $this->assertCount(1, $data['statements']);
        $this->assertSame('not_affected', $data['statements'][0]['status']);
        $this->assertSame(SbomParser::MAX_COMPONENTS, $data['max_components']);
        $this->assertArrayHasKey('not_affected', $data['statuses']);
        $this->assertSame('success', $data['status_colors']['not_affected']);

        ob_start();
        $this->assertTrue(ProductSbom::displayTabContentForItem($appliance));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('CVE-2099-0151', $html);

        // Déclaration et nomenclature retrouvent leur application ; une inconnue renvoie 0.
        $sbomId = (int) $data['sboms'][0]['id'];
        $this->assertSame($id, ProductSbom::applianceOfSbom($sbomId));
        $this->assertSame($id, ProductSbom::applianceOfStatement((int) $data['statements'][0]['id']));
        $this->assertSame(0, ProductSbom::applianceOfSbom(0));
        $this->assertSame(0, ProductSbom::applianceOfStatement(0));

        ProductSbom::deleteStatement((int) $data['statements'][0]['id']);
        $this->assertSame([], ProductSbom::statements($id));
    }

    public function testTheListOnlyShowsBillsOfVisibleApplications(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-NORTH-SB');
        $south = $this->createTestEntity(0, 'PHPU-1513-SOUTH-SB');
        $visible = $this->appliance($north, 'PHPU-1513-APP-N');
        $foreign = $this->appliance($south, 'PHPU-1513-APP-S');
        $deleted = $this->appliance($north, 'PHPU-1513-APP-D');
        foreach ([$visible, $foreign, $deleted] as $appliance) {
            $this->assertSame('', ProductSbom::importSbom(
                $appliance->getID(),
                '1.0',
                self::cyclonedx('phpu1513-' . $appliance->getID()),
                'x.cdx.json'
            )['error']);
        }
        $deleted->delete(['id' => $deleted->getID()]);

        $_SESSION['glpiactive_entity'] = $north;
        $_SESSION['glpiactiveentities'] = [$north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        $listed = array_map('intval', array_column(ProductSbom::allSboms(), 'appliances_id'));
        $this->assertContains($visible->getID(), $listed);
        $this->assertNotContains($foreign->getID(), $listed, 'application d\'une autre entité');
        $this->assertNotContains($deleted->getID(), $listed, 'application supprimée');

        // Onglet de l'application d'une autre entité : refusé même appelé directement.
        $foreign->getFromDB($foreign->getID());
        ob_start();
        $this->assertFalse(ProductSbom::displayTabContentForItem($foreign));
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testNothingWithoutTheRightOfThePlugin(): void
    {
        $appliance = $this->appliance(0, 'PHPU-1513-APP-R');
        ProductSbom::importSbom($appliance->getID(), '1.0', self::cyclonedx('phpu1513-r'), 'r.cdx.json');

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $this->assertTrue(ProductSbom::canView());
        $this->assertFalse(ProductSbom::canEdit(), 'lecture seule');
        $this->assertFalse(ProductSbom::tabData($appliance)['can_edit']);

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = 0;
        $this->assertSame('', (new ProductSbom())->getTabNameForItem($appliance));
        $this->assertSame([], ProductSbom::allSboms());
        $this->assertNull(ProductSbom::evidence('A.8.8'));
        ob_start();
        $this->assertFalse(ProductSbom::displayTabContentForItem($appliance));
        ob_end_clean();

        // Droit du plugin sans droit sur les applications : fermé aussi.
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = ALLSTANDARDRIGHT;
        $_SESSION['glpiactiveprofile']['appliance'] = 0;
        $this->assertFalse(ProductSbom::canView());
    }

    public function testEveryRefusalHasItsOwnExplanation(): void
    {
        $codes = [
            SbomParser::ERROR_EMPTY, SbomParser::ERROR_TOO_LARGE, SbomParser::ERROR_INVALID,
            SbomParser::ERROR_NOT_SBOM, SbomParser::ERROR_NOT_VEX, SbomParser::ERROR_TOO_MANY, 'vulnerability',
            'status', 'justification', 'not_affected_without_reason', 'version', 'PHPU-1513-unknown',
        ];
        $messages = array_map([ProductSbom::class, 'errorMessage'], $codes);
        $this->assertCount(count($codes), array_unique($messages));
        $this->assertSame(
            [SbomParser::FORMAT_CYCLONEDX, SbomParser::FORMAT_SPDX],
            array_keys(ProductSbom::formatLabels())
        );
        $this->assertArrayHasKey('vulnerable_code_not_present', ProductSbom::justificationLabels());
        $this->assertArrayHasKey(SbomParser::FORMAT_OPENVEX, ProductSbom::sourceLabels());
    }
}
