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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use GlpiPlugin\Grcmanager\ChannelNotification;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use PluginGrcmanagerNotificationTargetSecurityIncident;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1685 : cible de notification de l'incident de sécurité, bâtie sur celle des objets ITIL de
 * GLPI (écartée du balayage, qui l'appelle sans incident). Avec un incident enregistré : cinq
 * événements, balises décrites et données remplies pour chacun. Aucun libellé comparé.
 */
final class SecurityIncidentNotificationTargetTest extends GrcmanagerIntegrationTestCase
{
    public function testEventsTagsAndDataOfARealIncident(): void
    {
        $incident = new PluginGrcmanagerSecurityIncident();
        $id = (int) $incident->add([
            'name' => 'PHPUnit 1685 incident', 'content' => 'PHPUnit 1685', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($incident->getFromDB($id));

        $target = new PluginGrcmanagerNotificationTargetSecurityIncident(0, 'new', $incident);
        $this->assertSame(
            ['new', 'update', 'solved', 'closed', ChannelNotification::EVENT_INCIDENT_QUALIFIED],
            array_keys($target->getEvents())
        );
        $target->getTags();
        $this->assertNotEmpty($target->tag_descriptions);

        $prefix = '##' . strtolower($incident->getType()) . '.';
        foreach (array_keys($target->getEvents()) as $event) {
            $eventTarget = new PluginGrcmanagerNotificationTargetSecurityIncident(0, $event, $incident);
            $eventTarget->addDataForTemplate($event, ['additionnaloption' => ['usertype' => 1]]);
            $this->assertSame($id, (int) ($eventTarget->data[$prefix . 'id##'] ?? 0), $event);
            $this->assertSame('PHPUnit 1685 incident', $eventTarget->data[$prefix . 'title##'] ?? null, $event);
        }
    }
}
