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

use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;
use GlpiPlugin\Grcmanager\Services\Ui\SearchPage;
use User;

/**
 * Issue #1201 (point 2) : le bouton « Épingler ce panneau » des recherches enregistrées du registre
 * des risques.
 *
 * Le gestionnaire du gabarit du cœur (layout/parts/saved_searches.html.twig) écrit l'itemtype dans
 * une chaîne JavaScript sans l'échapper : « GlpiPlugin\Grcmanager\Risk » devient
 * « GlpiPluginGrcmanagerRisk », que User::toggleSavedSearchPin() refuse. La page de liste du plugin
 * reprend donc le bouton avec l'itemtype lu dans un attribut de données.
 */
final class SavedSearchPinTest extends GrcmanagerIntegrationTestCase
{
    private mixed $previousPinned = null;
    private mixed $previousShowForm = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousPinned   = $_SESSION['glpisavedsearches_pinned'] ?? null;
        $this->previousShowForm = $_SESSION['glpishow_search_form'] ?? null;
    }

    protected function tearDown(): void
    {
        $_SESSION['glpisavedsearches_pinned'] = $this->previousPinned;
        $_SESSION['glpishow_search_form']     = $this->previousShowForm;
        $user = new User();
        if ($user->getFromDB(2)) {
            $user->update(['id' => 2, 'savedsearches_pinned' => exportArrayToDB([])]);
        }
        parent::tearDown();
    }

    private function render(): string
    {
        $_SESSION['glpishow_search_form'] = 0;
        $params = QueryBuilder::manageParams(Risk::class, []);

        ob_start();
        SearchPage::show(Risk::class, $params, DefaultSearchColumns::COLUMNS[Risk::class]);

        return (string) ob_get_clean();
    }

    public function testMangledItemtypeIsRefusedByCore(): void
    {
        // Cause du bug : l'itemtype tel que le script du cœur l'envoie, sans barres obliques inverses.
        $user = new User();
        $this->assertTrue($user->getFromDB(2));
        $this->assertFalse($user->toggleSavedSearchPin(str_replace('\\', '', Risk::class)));
        $this->assertTrue($user->toggleSavedSearchPin(Risk::class));

        $this->assertTrue($user->getFromDB(2));
        $pinned = importArrayFromDB($user->fields['savedsearches_pinned']);
        $this->assertSame(1, (int) ($pinned[Risk::class] ?? 0));
    }

    public function testPinButtonReadsTheItemtypeFromADataAttribute(): void
    {
        $_SESSION['glpisavedsearches_pinned'] = exportArrayToDB([]);
        $html = $this->render();

        // L'itemtype complet, barres obliques inverses comprises, est lisible par le script du plugin.
        $this->assertStringContainsString(
            'data-grc-saved-searches data-itemtype="' . Risk::class . '"',
            $html
        );
        $this->assertStringContainsString("[data-grc-saved-searches] .pin-saved-searches-panel", $html);
        $this->assertStringContainsString("e.stopPropagation()", $html);
        $this->assertStringContainsString('pin-saved-searches-panel', $html);
        // Le gestionnaire du cœur, lui, envoie l'itemtype amputé (c'est la cause du bug).
        $this->assertStringContainsString("itemtype: '" . Risk::class . "'", $html);
        // Panneau fermé tant que rien n'est épinglé.
        $this->assertMatchesRegularExpression('/class="card[^"]*\bd-none\b[^"]*saved-searches-panel/', $html);
    }

    public function testPinnedPanelStaysOpenOnTheNextDisplay(): void
    {
        // Préférence telle que User::toggleSavedSearchPin() l'enregistre avec le bon itemtype.
        $_SESSION['glpisavedsearches_pinned'] = exportArrayToDB([Risk::class => 1]);
        $html = $this->render();

        $this->assertMatchesRegularExpression('/class="card[^"]*\bpinned\b[^"]*saved-searches-panel/', $html);
        $this->assertDoesNotMatchRegularExpression('/class="card[^"]*\bd-none\b[^"]*saved-searches-panel/', $html);
    }
}
