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

use CommonITILActor;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentCopy;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use PluginGrcmanagerSecurityIncident as Incident;
use PluginGrcmanagerSecurityIncident_User;

/**
 * Issue #1947 : la copie d'un incident (action « Dupliquer » de GLPI) est un nouvel incident ouvert, avec
 * sa propre référence, sans date, notification ni décision de l'original.
 */
final class SecurityIncidentCopyTest extends GrcmanagerIntegrationTestCase
{
    /**
     * Incident clos dont toutes les dates d'échéance et de phase sont remplies.
     *
     * @param array<string, mixed> $fields
     */
    private function closedIncident(array $fields = []): Incident
    {
        global $DB;

        $incident = new Incident();
        $id = (int) $incident->add([
            'name' => 'PHPUnit 1947 original', 'content' => 'PHPUnit 1947', 'entities_id' => 0,
            'date' => '2031-03-01 10:00:00', 'severity' => 'major', 'category' => 'malware',
        ]);
        $this->assertGreaterThan(0, $id);
        $dates = array_merge(
            array_column(RegulatoryDeadlines::DEADLINES, 2),
            RegulatoryDeadlines::START_FIELDS,
            array_values(IncidentPhases::PHASES),
            ['solvedate', 'time_to_resolve', 'begin_waiting_date']
        );
        $DB->update(Incident::getTable(), $fields + array_fill_keys($dates, '2031-03-02 10:00:00') + [
            'status'               => Incident::CLOSED,
            'root_cause'           => 'PHPUnit cause',
            'lessons_learned'      => 'PHPUnit enseignements',
            'external_id'          => 'EDR-1947',
            'source'               => 'edr',
            'nis2_applicable'      => 1,
            'dora_major'           => 1,
            'regulatory_alerts'    => '["nis2_early_warning:overdue"]',
            'waiting_duration'     => 60,
            'close_delay_stat'     => 60,
            'solve_delay_stat'     => 60,
            'ai_act_provider_unreachable' => 1,
        ], ['id' => $id]);
        $this->assertTrue($incident->getFromDB($id));

        return $incident;
    }

    private function copy(Incident $source): Incident
    {
        $id = (int) $source->clone();
        $this->assertGreaterThan(0, $id);
        $copy = new Incident();
        $this->assertTrue($copy->getFromDB($id));

        return $copy;
    }

    public function testACopyOfAClosedIncidentIsANewOpenIncidentWithItsOwnReference(): void
    {
        $original = $this->closedIncident();
        $before = $original->fields;
        $now = date('Y-m-d H:i:s', $this->freezeClock());
        $copy = $this->copy($original);

        $this->assertMatchesRegularExpression('/^SEC-\d{4}-\d{4,}$/', $copy->fields['reference']);
        $this->assertNotSame($before['reference'], $copy->fields['reference']);
        $this->assertStringStartsWith('SEC-' . substr($now, 0, 4) . '-', $copy->fields['reference']);
        $this->assertSame(Incident::INCOMING, (int) $copy->fields['status']);
        // Détection, point de départ des délais : l'heure de la copie, à corriger par l'équipe au besoin.
        $this->assertSame($now, $copy->fields['date']);
        $own = ['reference', 'status', 'date', 'users_id_recipient', 'users_id_lastupdater'];
        foreach (array_diff(IncidentCopy::resetFields(), $own) as $field) {
            $this->assertEmpty($copy->fields[$field], $field);
        }

        foreach (['content', 'severity', 'category', 'source', 'nis2_applicable'] as $field) {
            $this->assertEquals($before[$field], $copy->fields[$field], $field);
        }

        // L'original ne change pas.
        $this->assertTrue($original->getFromDB((int) $before['id']));
        $this->assertSame($before, $original->fields);
    }

    /** La référence suit celle de l'original quand ils sont de la même année, et chaque copie a la sienne. */
    public function testEachCopyGetsTheNextReference(): void
    {
        $now = date('Y-m-d H:i:s', $this->freezeClock());
        $original = $this->closedIncident();
        $first = new Incident();
        $firstId = (int) $first->add([
            'name' => 'PHPUnit 1947 numéro', 'content' => 'x', 'entities_id' => 0, 'date' => $now,
        ]);
        $this->assertTrue($first->getFromDB($firstId));
        $number = static fn (Incident $incident): int => (int) substr((string) $incident->fields['reference'], 9);

        $this->assertSame($number($first) + 1, $number($this->copy($original)));
        $this->assertSame($number($first) + 2, $number($this->copy($first)));
    }

    /** Incident clos avant que la cause et les enseignements ne soient exigés : sa copie reste possible. */
    public function testAClosedIncidentWithoutLessonsCanBeCopiedButTheCopyNeedsItsOwn(): void
    {
        $copy = $this->copy($this->closedIncident(['root_cause' => '', 'lessons_learned' => '']));
        $this->assertSame(Incident::INCOMING, (int) $copy->fields['status']);

        $other = $this->copy($this->closedIncident());
        $other->update(['id' => $other->getID(), 'status' => Incident::CLOSED]);
        $this->assertTrue($other->getFromDB($other->getID()));
        $this->assertNotSame(Incident::CLOSED, (int) $other->fields['status'], 'Cause et enseignements à établir.');
    }

    /** Le technicien attribué est copié par GLPI, qui passe alors la copie « En cours ». */
    public function testACopyWithAnAssignedTechnicianIsBeingProcessed(): void
    {
        $original = $this->closedIncident();
        $this->assertGreaterThan(0, (int) (new PluginGrcmanagerSecurityIncident_User())->add([
            'plugin_grcmanager_securityincidents_id' => $original->getID(),
            'users_id' => 2,
            'type'     => CommonITILActor::ASSIGN,
        ]));
        $this->assertTrue($original->getFromDB($original->getID()));
        $this->assertSame(Incident::CLOSED, (int) $original->fields['status']);

        $this->assertSame(Incident::ASSIGNED, (int) $this->copy($original)->fields['status']);
    }
}
