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

/**
 * Issue #1201 : les colonnes choisies pour une liste du plugin (vue personnelle de l'utilisateur
 * ou vue globale réglée par un administrateur) restent affichées au chargement suivant de la page
 * et dans une nouvelle session ; les colonnes par défaut ne s'appliquent que sans préférence.
 */
final class DisplayPreferenceColumnsTest extends GrcmanagerIntegrationTestCase
{
    /** Colonne « Risque cible », absente des colonnes par défaut du registre des risques. */
    private const EXTRA_COLUMN = 19;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        // Sans session réelle, GLPI écrit « entities_id IN () » pour les parents de l'entité
        // active : même contournement que CertificationReadinessTest.
        $_SESSION['glpiparententities'] = [0 => 0];
        self::assertNotContains(self::EXTRA_COLUMN, DefaultSearchColumns::COLUMNS[Risk::class]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * @param list<int> $columns
     */
    private function setPreference(int $usersId, array $columns): void
    {
        global $DB;

        $where = ['itemtype' => Risk::class, 'users_id' => $usersId, 'interface' => 'central'];
        $DB->delete('glpi_displaypreferences', $where);
        foreach ($columns as $index => $num) {
            $DB->insert('glpi_displaypreferences', $where + ['num' => $num, 'rank' => $index + 1]);
        }
    }

    /**
     * @return list<int>
     */
    private function storedPreference(int $usersId): array
    {
        global $DB;

        $columns = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_displaypreferences',
                'WHERE' => ['itemtype' => Risk::class, 'users_id' => $usersId, 'interface' => 'central'],
                'ORDER' => 'rank',
            ]) as $row
        ) {
            $columns[] = (int) $row['num'];
        }

        return $columns;
    }

    /**
     * Affiche la liste comme front/risk.php, au premier chargement d'une session neuve (aucune
     * recherche gardée en session), et renvoie les colonnes de l'en-tête du tableau.
     *
     * @return list<int>
     */
    private function renderedColumns(): array
    {
        unset($_SESSION['glpisearch']);
        $params = QueryBuilder::manageParams(Risk::class, []);

        ob_start();
        SearchPage::show(Risk::class, $params, DefaultSearchColumns::COLUMNS[Risk::class]);
        $html = (string) ob_get_clean();

        preg_match_all('/<th data-searchopt-id="(\d+)"/', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    public function testPersonalViewIsKeptAcrossDisplaysAndSessions(): void
    {
        $usersId = (int) $_SESSION['glpiID'];
        $global  = DefaultSearchColumns::COLUMNS[Risk::class];
        $this->setPreference(0, $global);
        $personal = [...$global, self::EXTRA_COLUMN, 80];
        $this->setPreference($usersId, $personal);

        $first = $this->renderedColumns();
        $this->assertContains(self::EXTRA_COLUMN, $first);
        $this->assertContains(80, $first);

        // Nouvelle session : même résultat, et la préférence n'a pas été réécrite.
        $this->assertSame($first, $this->renderedColumns());
        $this->assertSame($personal, $this->storedPreference($usersId));
        $this->assertSame($global, $this->storedPreference(0));
    }

    public function testGlobalViewSetByAnAdministratorIsKept(): void
    {
        $usersId = (int) $_SESSION['glpiID'];
        $this->setPreference($usersId, []);
        $global = [10, 1, 8, self::EXTRA_COLUMN];
        $this->setPreference(0, $global);

        $columns = $this->renderedColumns();
        $this->assertContains(self::EXTRA_COLUMN, $columns);
        // Colonne par défaut retirée par l'administrateur : elle ne revient pas.
        $this->assertNotContains(9, $columns);

        $this->assertSame($columns, $this->renderedColumns());
        $this->assertSame($global, $this->storedPreference(0));
        $this->assertSame([], $this->storedPreference($usersId));
    }

    public function testDefaultColumnsWithoutAnyPreference(): void
    {
        $usersId = (int) $_SESSION['glpiID'];
        $this->setPreference($usersId, []);
        $this->setPreference(0, []);

        $this->assertSame(
            DefaultSearchColumns::COLUMNS[Risk::class],
            SearchPage::columnsToForce(Risk::class, DefaultSearchColumns::COLUMNS[Risk::class])
        );
        $columns = $this->renderedColumns();
        foreach (DefaultSearchColumns::COLUMNS[Risk::class] as $num) {
            $this->assertContains($num, $columns);
        }
        // Les colonnes par défaut sont affichées, pas enregistrées à la place de l'utilisateur.
        $this->assertSame([], $this->storedPreference($usersId));
        $this->assertSame([], $this->storedPreference(0));
    }

    /**
     * Toutes les listes qui passent des colonnes par défaut : une vue personnelle l'emporte.
     */
    public function testEveryListKeepsAPersonalView(): void
    {
        global $DB;

        $usersId = (int) $_SESSION['glpiID'];
        foreach (DefaultSearchColumns::COLUMNS as $itemtype => $defaults) {
            $where = ['itemtype' => $itemtype, 'users_id' => $usersId, 'interface' => 'central'];
            $DB->delete('glpi_displaypreferences', $where);
            $DB->insert('glpi_displaypreferences', $where + ['num' => $defaults[0], 'rank' => 1]);

            $this->assertSame([], SearchPage::columnsToForce($itemtype, $defaults), $itemtype);
        }
    }
}
