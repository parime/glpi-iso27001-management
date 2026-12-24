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

use CommonITILObject;
use CommonITILValidation;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000GlpiEvidence;
use Ticket;

/**
 * Issue #1810 : preuves ISO/IEC 20000-1 calculées sur les objets ITIL de GLPI, dans les entités de la
 * session seulement, en lecture seule, et masquées sans le droit de lire les objets. Les données sont
 * créées dans une entité dédiée, seule active pendant le test. Aucun libellé traduit comparé : seules
 * les valeurs (« 50 % (1 / 2) ») le sont.
 */
final class Iso20000GlpiEvidenceTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<int> */
    private array $savedEntities = [];
    private int $entity = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEntities = $_SESSION['glpiactiveentities'];
        $this->entity = $this->createTestEntity(0, 'Iso20000 evidence test entity');
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveentities'] = $this->savedEntities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($this->savedEntities);

        parent::tearDown();
    }

    /** @return array<string, array<string, mixed>> */
    private function rows(int $months = 3): array
    {
        $rows = [];
        foreach (Iso20000GlpiEvidence::compute($months) as $row) {
            $rows[$row['key']] = $row;
        }

        return $rows;
    }

    /** @param array<string, mixed> $fields */
    private function insert(string $table, array $fields): void
    {
        global $DB;
        $this->assertTrue((bool) $DB->insert($table, $fields + ['entities_id' => $this->entity]), $table);
    }

    private function ago(string $delay): string
    {
        return date('Y-m-d H:i:s', (int) strtotime($delay));
    }

    public function testTicketsAndServiceLevelsOfTheEntity(): void
    {
        $incident = ['name' => 'Iso20000 incident', 'content' => 'Test', 'type' => Ticket::INCIDENT_TYPE];
        // Résolu dans le délai, résolu en retard, en cours et échéance passée, sans échéance, et un
        // incident trop ancien.
        $this->insert('glpi_tickets', $incident + [
            'date' => $this->ago('-10 days'), 'solvedate' => $this->ago('-9 days'),
            'time_to_resolve' => $this->ago('-8 days'), 'status' => CommonITILObject::SOLVED, 'slas_id_ttr' => 1,
        ]);
        $this->insert('glpi_tickets', $incident + [
            'date' => $this->ago('-10 days'), 'solvedate' => $this->ago('-5 days'),
            'time_to_resolve' => $this->ago('-8 days'), 'status' => CommonITILObject::SOLVED,
        ]);
        $this->insert('glpi_tickets', $incident + [
            'date' => $this->ago('-4 days'), 'time_to_resolve' => $this->ago('-1 day'),
            'status' => CommonITILObject::ASSIGNED,
        ]);
        $this->insert('glpi_tickets', $incident + [
            'date' => $this->ago('-3 days'), 'status' => CommonITILObject::INCOMING,
        ]);
        $this->insert('glpi_tickets', $incident + [
            'date' => $this->ago('-200 days'), 'status' => CommonITILObject::CLOSED,
        ]);
        $this->insert('glpi_tickets', [
            'name' => 'Iso20000 request', 'content' => 'Test', 'type' => Ticket::DEMAND_TYPE,
            'date' => $this->ago('-2 days'), 'status' => CommonITILObject::INCOMING,
        ]);

        $rows = $this->rows();
        $this->assertTrue($rows['incidents']['allowed']);
        $this->assertSame('4', $rows['incidents']['lines'][0]['value'], 'Incidents des trois derniers mois.');
        $this->assertSame('33 % (1 / 3)', $rows['incidents']['lines'][1]['value']);
        $this->assertSame('danger', $rows['incidents']['lines'][1]['level']);
        $this->assertSame(['8.6.1'], $rows['incidents']['clauses']);
        $this->assertSame('1', $rows['requests']['lines'][0]['value']);
        $this->assertSame('secondary', $rows['requests']['lines'][1]['level'], 'Aucune échéance : pas de taux.');
        $this->assertNotSame('', $rows['requests']['note']);
        $this->assertSame('5', $this->rows(12)['incidents']['lines'][0]['value'], 'Douze mois : l\'ancien compte.');
        $this->assertSame(
            '20 % (1 / 5)',
            $rows['service_levels']['lines'][2]['value'],
            'Un ticket sur cinq a un SLA.'
        );
        foreach ($rows['incidents']['links'] as $link) {
            $this->assertStringContainsString('criteria', $link['url']);
            $this->assertStringContainsString('-3MONTH', urldecode($link['url']));
        }
    }

    public function testProblemsChangesAndReleases(): void
    {
        $this->insert('glpi_problems', [
            'name' => 'Iso20000 problem', 'content' => 'Test', 'date' => $this->ago('-5 days'),
            'status' => CommonITILObject::ASSIGNED, 'causecontent' => 'Disque plein',
        ]);
        $this->insert('glpi_problems', [
            'name' => 'Iso20000 problem 2', 'content' => 'Test', 'date' => $this->ago('-5 days'),
            'status' => CommonITILObject::INCOMING,
        ]);
        $this->insert('glpi_changes', [
            'name' => 'Iso20000 change', 'content' => 'Test', 'date' => $this->ago('-5 days'),
            'global_validation' => CommonITILValidation::ACCEPTED,
            'rolloutplancontent' => 'Plan', 'backoutplancontent' => 'Retour',
        ]);
        $this->insert('glpi_changes', [
            'name' => 'Iso20000 change 2', 'content' => 'Test', 'date' => $this->ago('-5 days'),
            'global_validation' => CommonITILValidation::WAITING, 'rolloutplancontent' => 'Plan',
        ]);

        $rows = $this->rows();
        $this->assertSame('2', $rows['problems']['lines'][0]['value']);
        $this->assertSame('2', $rows['problems']['lines'][1]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['problems']['lines'][2]['value']);
        $this->assertSame('2', $rows['changes']['lines'][0]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['changes']['lines'][1]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['releases']['lines'][0]['value'], 'Plan de retour arrière exigé.');
        $this->assertSame(['8.5.1'], $rows['changes']['clauses']);
        $this->assertSame(['8.5.3'], $rows['releases']['clauses']);
    }

    public function testOtherEntitiesAreNotCountedAndNothingIsWritten(): void
    {
        global $DB;
        $other = $this->createTestEntity(0, 'Iso20000 other entity');
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $this->assertTrue((bool) $DB->insert('glpi_tickets', [
            'name' => 'Iso20000 other', 'content' => 'Test', 'type' => Ticket::INCIDENT_TYPE,
            'date' => $this->ago('-1 day'), 'entities_id' => $other,
        ]));
        $tickets = countElementsInTable('glpi_tickets');
        $changes = countElementsInTable('glpi_changes');

        $rows = $this->rows();
        $this->assertSame('0', $rows['incidents']['lines'][0]['value']);
        $this->assertSame('0', $rows['assets']['lines'][0]['value']);
        $this->assertSame($tickets, countElementsInTable('glpi_tickets'));
        $this->assertSame($changes, countElementsInTable('glpi_changes'));
    }

    public function testIndicatorsAreHiddenWithoutTheRightToReadTheItems(): void
    {
        $saved = $_SESSION['glpiactiveprofile'];
        try {
            $_SESSION['glpiactiveprofile']['ticket'] = Ticket::READMY;
            $_SESSION['glpiactiveprofile']['change'] = 0;
            $rows = $this->rows();
            $this->assertFalse($rows['incidents']['allowed']);
            $this->assertFalse($rows['requests']['allowed']);
            $this->assertFalse($rows['changes']['allowed']);
            $this->assertFalse($rows['releases']['allowed']);
            $this->assertTrue($rows['problems']['allowed']);
            $this->assertCount(2, $rows['service_levels']['lines'], 'Pas de taux de tickets sans le droit.');
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }
}
