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
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskIndicatorSavedSearch;
use SavedSearch;

/**
 * Issue #1184 (couverture) : KRI alimenté par une recherche enregistrée. Recherches proposées dans
 * la fiche (les siennes et les publiques, jamais la recherche privée d'un autre), libellé de la
 * recherche, relevé avec la session de la personne qui mesure (tâche automatique) puis session
 * restaurée, refus d'un compte désactivé, destinataires des alertes (recherche publique ou privée,
 * recherche disparue). Aucune assertion sur un libellé traduit.
 */
final class RiskIndicatorSavedSearchAlertTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $tag = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->tag = 'zzkri-' . bin2hex(random_bytes(4));
        $_SESSION['glpiparententities'] ??= [];
        $_SESSION['glpiparententities_string'] ??= '';
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
        $_SESSION['glpiactiveprofile']['entities'] = [['id' => 0, 'name' => 'root', 'is_recursive' => 1]];
        $_SESSION['glpiactiveentities'] = array_values(array_map('intval', getSonsOf('glpi_entities', 0)));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        RiskIndicatorSavedSearch::$forceCommandLine = null;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        RiskIndicatorSavedSearch::$forceCommandLine = null;
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function savedSearch(string $itemtype, array $fields = []): int
    {
        global $DB;

        $DB->insert(SavedSearch::getTable(), $fields + [
            'name'         => 'Recherche ' . $this->tag,
            'type'         => SavedSearch::SEARCH,
            'itemtype'     => $itemtype,
            'users_id'     => 2,
            'is_private'   => 1,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'query'        => http_build_query([
                'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => $this->tag]],
            ]),
        ]);

        return (int) $DB->insertId();
    }

    private function kri(int $searchId, int $entity = 0): RiskIndicator
    {
        $kri = new RiskIndicator();
        $id = (int) $kri->add([
            'name' => 'KRI ' . $this->tag, 'entities_id' => $entity,
            'source' => RiskIndicatorSavedSearch::SOURCE, 'savedsearches_id' => $searchId,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($kri->getFromDB($id));

        return $kri;
    }

    public function testChoicesAndLabels(): void
    {
        $other = $this->createTestUser('Emma', 'Roux');
        $own = $this->savedSearch(Computer::class, ['name' => 'Ma recherche ' . $this->tag]);
        $public = $this->savedSearch(Computer::class, [
            'name' => 'Recherche publique ' . $this->tag, 'users_id' => $other, 'is_private' => 0,
        ]);
        $private = $this->savedSearch(Computer::class, ['users_id' => $other]);
        $plugin = $this->savedSearch(RiskIndicator::class);

        $choices = RiskIndicatorSavedSearch::choices();
        $this->assertArrayHasKey($own, $choices);
        $this->assertArrayHasKey($public, $choices);
        $this->assertArrayNotHasKey($private, $choices, 'Recherche privée d\'un autre.');
        $this->assertArrayNotHasKey($plugin, $choices, 'Type d\'objet d\'un plugin.');
        $this->assertStringContainsString('Ma recherche ' . $this->tag, $choices[$own]);
        $this->assertSame($choices[$own], RiskIndicatorSavedSearch::label($own));

        $this->assertSame('', RiskIndicatorSavedSearch::label(0));
        $this->assertSame('', RiskIndicatorSavedSearch::label(PHP_INT_MAX));
        $unknown = $this->savedSearch('PhpuTypeDisparu', ['name' => 'Recherche orpheline ' . $this->tag]);
        $label = RiskIndicatorSavedSearch::label($unknown);
        $this->assertStringContainsString('Recherche orpheline ' . $this->tag, $label);
        $this->assertStringContainsString('PhpuTypeDisparu', $label, 'Type disparu cité tel quel.');

        // Sans personne connectée : aucune recherche proposée.
        $_SESSION['glpiID'] = 0;
        $this->assertSame([], RiskIndicatorSavedSearch::choices());
    }

    public function testScheduledMeasureOpensTheSessionOfTheMeasurerThenRestoresIt(): void
    {
        $entity = $this->createTestEntity(0, 'Entite KRI ' . $this->tag);
        foreach ([1, 2, 3] as $i) {
            (new Computer())->add(['name' => $this->tag . '-' . $i, 'entities_id' => $entity]);
        }
        $searchId = $this->savedSearch(Computer::class);
        $kri = $this->kri($searchId, $entity);
        RiskIndicatorSavedSearch::$forceCommandLine = true;

        // Tâche automatique : la session courante n'est pas celle de la personne qui mesure (glpi).
        $_SESSION['glpiID'] = 0;
        $before = $_SESSION;
        $this->assertSame(3.0, RiskIndicatorSavedSearch::measure($kri));
        $this->assertSame($before['glpiID'], $_SESSION['glpiID'], 'Session restaurée après le relevé.');
        $this->assertSame($before['glpiactiveentities'], $_SESSION['glpiactiveentities']);

        // Compte de la personne qui mesure désactivé : aucun relevé.
        $inactive = $this->createTestUser('Felix', 'Moreau', ['is_active' => 0]);
        RiskIndicatorSavedSearch::save($kri->getID(), $searchId, $inactive);
        $this->assertNull(RiskIndicatorSavedSearch::measure($kri));
        $this->assertSame(0, $_SESSION['glpiID']);

        // Aucun lien vers une recherche : aucun relevé.
        RiskIndicatorSavedSearch::save($kri->getID(), 0, 2);
        $this->assertNull(RiskIndicatorSavedSearch::measure($kri));
    }

    public function testAlertRecipients(): void
    {
        $other = $this->createTestUser('Gaelle', 'Simon');

        $public = $this->kri($this->savedSearch(Computer::class, ['is_private' => 0]));
        $this->assertSame(0, RiskIndicatorSavedSearch::alertRequirements($public)['owner']);
        $this->assertTrue(RiskIndicatorSavedSearch::canReceiveAlert(2, $public, []));
        $this->assertFalse(RiskIndicatorSavedSearch::canReceiveAlert($other, $public, []), 'Aucun profil.');

        $privateSearch = $this->savedSearch(Computer::class);
        $private = $this->kri($privateSearch);
        $requirements = RiskIndicatorSavedSearch::alertRequirements($private);
        $this->assertSame(2, $requirements['owner']);
        $this->assertArrayHasKey(Computer::$rightname, $requirements['rights']);
        $this->assertTrue(RiskIndicatorSavedSearch::canReceiveAlert(2, $private, []));
        $this->assertFalse(RiskIndicatorSavedSearch::canReceiveAlert($other, $private, []), 'Pas le propriétaire.');

        // Recherche supprimée : personne ne reçoit l'alerte.
        global $DB;
        $DB->delete(SavedSearch::getTable(), ['id' => $privateSearch]);
        $this->assertNull(RiskIndicatorSavedSearch::alertRequirements($private));
        $this->assertFalse(RiskIndicatorSavedSearch::canReceiveAlert(2, $private, []));
    }
}
