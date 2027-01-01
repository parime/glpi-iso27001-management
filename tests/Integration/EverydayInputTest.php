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
use GlpiPlugin\Grcmanager\CanonicalProduct;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\CpeReference;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FieldLimits;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ProductAlias;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\SavedMessage;
use GlpiPlugin\Grcmanager\SecurityIncidentTeam;
use PluginGrcmanagerSecurityIncident;
use Profile;

/**
 * Saisie d'une personne pressée : texte trop long, nombre énorme, date impossible, bouton cliqué sans rien
 * choisir. Jamais de page d'erreur, toujours un message.
 */
final class EverydayInputTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testLongTextIsCutWithAWarning(): void
    {
        $risk = new Risk();
        $id = (int) $risk->add(['title' => str_repeat('é', 400), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);
        $this->assertSame(255, mb_strlen((string) $risk->fields['title']));
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][WARNING] ?? []);

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $indicator = new RiskIndicator();
        $id = (int) $indicator->add([
            'name' => 'PHPUnit unité', 'unit' => str_repeat('unité ', 60), 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][WARNING] ?? []);
    }

    public function testTheSameLongTextTwiceIsADuplicateNotAnError(): void
    {
        $product = ['manufacturer' => str_repeat('Éditeur ', 60), 'product' => str_repeat('Produit ', 60)];
        $id = (int) (new CanonicalProduct())->add($product);
        $this->assertGreaterThan(0, $id);
        $this->assertFalse((new CanonicalProduct())->add($product));

        foreach ([CpeReference::class => 'cpe', ProductAlias::class => 'alias'] as $class => $field) {
            $input = ['plugin_grcmanager_canonicalproducts_id' => $id, $field => str_repeat('texte', 120)];
            $this->assertGreaterThan(0, (int) (new $class())->add($input), $class);
            $this->assertFalse((new $class())->add($input), $class);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testImpossibleNumberOrDateIsRefusedWithAMessage(): void
    {
        foreach ([['target_value' => '99999999999999999999'], ['target_date' => '20277-01-01']] as $input) {
            $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
            $objective = new Objective();
            $this->assertFalse($objective->add(['title' => 'PHPUnit bornes', 'entities_id' => 0] + $input));
            $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        }

        $objective = new Objective();
        $id = (int) $objective->add(['title' => 'PHPUnit bornes', 'target_value' => '5', 'entities_id' => 0]);
        $this->assertFalse($objective->update(['id' => $id, 'target_value' => '99999999999999999999']));
        $objective->getFromDB($id);
        $this->assertEqualsWithDelta(5.0, (float) $objective->fields['target_value'], 0.001);
    }

    public function testEveryCheckedTypeExists(): void
    {
        global $DB;

        foreach (FieldLimits::types() as $itemtype) {
            $this->assertTrue(is_subclass_of($itemtype, CommonDBTM::class), $itemtype);
            $this->assertTrue($DB->tableExists($itemtype::getTable()), $itemtype);
        }
    }

    public function testTheResponseTeamSaysWhyNobodyWasAdded(): void
    {
        $incident = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => 'PHPUnit équipe', 'entities_id' => 0,
        ]);
        $input = [
            'plugin_grcmanager_securityincidents_id' => $incident, 'role' => SecurityIncidentTeam::RESPONDER,
        ];
        foreach ([0, 2, 2] as $step => $usersId) {
            $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
            $added = (new SecurityIncidentTeam())->add($input + ['users_id' => $usersId]);
            $this->assertSame($step === 1, $added !== false);
            $this->assertSame($step !== 1, isset($_SESSION['MESSAGE_AFTER_REDIRECT'][WARNING]));
        }
    }

    public function testSavedIsSaidOnlyWhenNothingElseIs(): void
    {
        SavedMessage::ensure();
        $this->assertCount(1, $_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] ?? []);

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [ERROR => ['refus']];
        SavedMessage::ensure();
        $this->assertSame([ERROR => ['refus']], $_SESSION['MESSAGE_AFTER_REDIRECT']);
    }

    public function testTheChecklistDoesNotLinkToARefusedPage(): void
    {
        $url = static fn (): array => array_values(array_filter(
            array_column(StartChecklist::build()['steps'], 'url'),
            static fn (string $link): bool => str_contains($link, 'profile.php')
        ));
        $this->assertNotEmpty($url());
        $saved = $_SESSION['glpiactiveprofile'][Profile::$rightname] ?? 0;
        $_SESSION['glpiactiveprofile'][Profile::$rightname] = 0;
        try {
            $this->assertSame([], $url());
        } finally {
            $_SESSION['glpiactiveprofile'][Profile::$rightname] = $saved;
        }
    }

    /** Personne rattachée à une entité fille : la page des retours clients finissait en erreur SQL. */
    public function testATableWithoutSubEntitiesIsReadFromAChildEntity(): void
    {
        $saved = [$_SESSION['glpiparententities'], $_SESSION['glpiactiveentities']];
        [$_SESSION['glpiparententities'], $_SESSION['glpiactiveentities']] = [[0 => 0], [999999 => 999999]];
        $tickets = (string) json_encode(EntityPerimeter::criteria('glpi_tickets'));
        $risks = (string) json_encode(EntityPerimeter::criteria(Risk::getTable()));
        $counted = EntityPerimeter::count('glpi_tickets');
        [$_SESSION['glpiparententities'], $_SESSION['glpiactiveentities']] = $saved;
        $this->assertSame(0, $counted);
        $this->assertStringNotContainsString('is_recursive', $tickets);
        $this->assertStringContainsString('is_recursive', $risks);
    }
}
