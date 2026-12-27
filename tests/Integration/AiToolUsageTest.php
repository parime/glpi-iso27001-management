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
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiToolUsage;
use GlpiPlugin\Grcmanager\Config\Block\AiToolCatalogBlock;
use GlpiPlugin\Grcmanager\Install\AiToolUsageTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogStore as Store;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolUsageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Item_SoftwareVersion;
use Software;
use SoftwareVersion;
use Ticket;

/**
 * Issue #1825 : usages d'IA repérés sur le parc, sur des logiciels et des outils fictifs. Seuls les
 * codes, nombres et identifiants sont comparés (la CI tourne en anglais, l'instance de dev en
 * français).
 */
final class AiToolUsageTest extends GrcmanagerIntegrationTestCase
{
    private const TOOL = 'PHPUnit outil IA fictif';
    private const TERM = 'PHPUnit assistant fictif';

    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::AI_ACT])
        )));
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    private function tool(): int
    {
        $id = Store::add([
            'name' => self::TOOL, 'vendor' => 'Éditeur fictif', 'kind' => 'agent',
            'terms' => self::TERM, 'is_active' => 1,
        ]);
        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Logiciel fictif installé sur $count postes ; identifiant du logiciel. */
    private function installed(string $name, int $count, int $entityId = 0): int
    {
        $softwareId = (int) (new Software())->add(['name' => $name, 'entities_id' => $entityId]);
        $versionId = (int) (new SoftwareVersion())->add([
            'softwares_id' => $softwareId, 'name' => '1.0', 'entities_id' => $entityId,
        ]);
        for ($i = 0; $i < $count; $i++) {
            $computerId = (int) (new Computer())->add([
                'name' => 'PHPUnit poste IA ' . $name . ' ' . $i, 'entities_id' => $entityId,
                'users_id' => (int) \Session::getLoginUserID(),
            ]);
            $this->assertGreaterThan(0, (int) (new Item_SoftwareVersion())->add([
                'itemtype' => Computer::class, 'items_id' => $computerId,
                'softwareversions_id' => $versionId, 'entities_id' => $entityId,
                'date_install' => '2026-0' . ($i + 1) . '-15',
            ]));
        }

        return $softwareId;
    }

    /** @return array<string, mixed>|null */
    private function detection(int $toolId): ?array
    {
        foreach (AiToolUsage::detections() as $row) {
            if ($row['id'] === $toolId) {
                return $row;
            }
        }

        return null;
    }

    public function testCatalogIsSeededAndEditable(): void
    {
        $names = array_column(Store::all(), 'name');
        foreach (AiToolCatalogDefaults::TOOLS as $tool) {
            $this->assertContains($tool['name'], $names, 'Catalogue livré installé.');
        }
        $this->assertSame(Store::ERROR_NAME, Store::add(['name' => ' ', 'terms' => 'x']));
        $this->assertSame(Store::ERROR_TERMS, Store::add(['name' => 'PHPUnit sans terme', 'terms' => ' , ']));
        $id = $this->tool();
        $this->assertSame(Store::ERROR_DUPLICATE, Store::add(['name' => self::TOOL, 'terms' => 'y']));
        $this->assertNull(Store::update($id, [
            'name' => self::TOOL, 'kind' => 'inconnu', 'terms' => "a\nb", 'is_active' => 0,
        ]));
        $tool = Store::find($id);
        $this->assertNotNull($tool);
        $this->assertSame(Rules::KIND_ASSISTANT, $tool['kind'], 'Type inconnu ramené au type par défaut.');
        $this->assertSame(['a', 'b'], $tool['terms']);
        $this->assertFalse($tool['is_active']);
        $this->assertSame(Store::ERROR_NOT_FOUND, Store::update(99999999, ['name' => 'x', 'terms' => 'x']));

        $shipped = AiToolCatalogDefaults::TOOLS[0]['name'];
        $shippedId = 0;
        foreach (Store::all() as $row) {
            if ($row['name'] === $shipped) {
                $shippedId = $row['id'];
            }
        }
        $this->assertTrue(Store::delete($shippedId));
        $this->assertFalse(Store::delete($shippedId));
        $this->assertSame(1, Store::restoreDefaults(), 'Seul l\'outil supprimé est rétabli.');
        $this->assertSame(0, Store::restoreDefaults());
        $this->assertNotNull(Store::find($id), 'Outil ajouté conservé.');

        $this->assertSame('', AiToolCatalogBlock::action(['save' => 1]));
        $this->assertSame('delete_ai_tool', AiToolCatalogBlock::action(['delete_ai_tool' => 1]));
    }

    public function testDetectionAndRegisterStatus(): void
    {
        $toolId = $this->tool();
        $softwareId = $this->installed(self::TERM . ' 2.0', 2);
        $this->installed('PHPUnit logiciel sans rapport', 1);

        $row = $this->detection($toolId);
        $this->assertNotNull($row, 'Outil repéré dans l\'inventaire.');
        $this->assertSame(Rules::REGISTER_UNDECLARED, $row['register']);
        $this->assertSame(2, $row['computers']);
        $this->assertSame(1, $row['users']);
        $this->assertSame($softwareId, $row['software_id']);
        $this->assertNotSame('', $row['first_seen']);
        $this->assertCount(2, $row['computer_list']);
        $this->assertSame('agent', $row['kind']);

        // Inscrit au registre (refusé), par le logiciel lié à la fiche.
        $systemId = (int) (new AiSystem())->add([
            'name' => 'PHPUnit système IA fictif', 'entities_id' => 0, 'status' => 'refused',
            'softwares_id' => $softwareId,
        ]);
        $this->assertGreaterThan(0, $systemId);
        $this->assertSame(Rules::REGISTER_REFUSED, $this->detection($toolId)['register'] ?? null);
        $this->assertTrue((new AiSystem())->update(['id' => $systemId, 'status' => 'evaluation']));
        $this->assertSame(Rules::REGISTER_DECLARED, $this->detection($toolId)['register'] ?? null);

        // Outil désactivé : plus recherché.
        $this->assertNull(Store::update($toolId, [
            'name' => self::TOOL, 'terms' => self::TERM, 'is_active' => 0,
        ]));
        $this->assertNull($this->detection($toolId));
    }

    public function testRightsAndModule(): void
    {
        $toolId = $this->tool();
        $this->installed(self::TERM, 1);
        $this->assertNotNull($this->detection($toolId));

        FrameworkConfig::save([]);
        $this->assertFalse(AiToolUsage::canView(), 'Registre désactivé : page absente.');
        $this->assertSame([], AiToolUsage::detections());
        $this->assertSame(0, AiToolUsage::undeclaredCard()['number']);
        $this->assertFalse(AiToolUsage::getMenuContent());
        FrameworkConfig::save([FrameworkSelection::ISO42001]);
        $this->assertTrue(AiToolUsage::canView(), 'ISO/IEC 42001 seul suffit.');

        $saved = $_SESSION['glpiactiveprofile'][Software::$rightname];
        $_SESSION['glpiactiveprofile'][Software::$rightname] = 0;
        $this->assertFalse(AiToolUsage::canView(), 'Lecture des logiciels exigée.');
        $_SESSION['glpiactiveprofile'][Software::$rightname] = $saved;
    }

    public function testEntitiesAreRespected(): void
    {
        $other = $this->createTestEntity(0, 'PHPUnit entité IA B');
        $toolId = $this->tool();
        $this->installed(self::TERM . ' B', 1, $other);
        $this->assertSame(1, $this->detection($toolId)['computers'] ?? null);

        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $this->assertNull($this->detection($toolId), 'Installation d\'une autre entité jamais montrée.');
    }

    public function testTicketIsOpenedOnceWhileInProgress(): void
    {
        global $DB;

        $toolId = $this->tool();
        $this->installed(self::TERM, 1);
        $ticketId = AiToolUsage::openTicket($toolId);
        $this->assertGreaterThan(0, $ticketId);
        $this->assertSame(0, AiToolUsage::openTicket($toolId), 'Un seul ticket tant qu\'il reste ouvert.');
        $this->assertSame($ticketId, $this->detection($toolId)['ticket']['id'] ?? null);
        $this->assertSame(1, countElementsInTable(AiToolUsageTables::TICKETS, ['tickets_id' => $ticketId]));
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($ticketId));
        $this->assertSame(Ticket::DEMAND_TYPE, (int) $ticket->fields['type']);

        $DB->update('glpi_tickets', ['status' => Ticket::CLOSED], ['id' => $ticketId]);
        $this->assertGreaterThan(0, AiToolUsage::openTicket($toolId), 'Nouveau ticket une fois le premier clos.');
        $this->assertSame(0, AiToolUsage::openTicket(99999999), 'Outil inconnu : aucun ticket.');
    }
}
