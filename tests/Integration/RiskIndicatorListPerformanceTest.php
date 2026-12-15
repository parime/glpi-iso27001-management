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
use Glpi\Debug\Profile;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskIndicatorSavedSearch;
use SavedSearch;
use Session;

/**
 * Issue #1263 : la liste des indicateurs de risque dépassait 3 s dans le parcours des pages de la CI.
 * Le filtre des KRI visibles (RiskIndicator::getSystemSQLCriteria(), appelé à chaque requête du
 * moteur de recherche) jugeait chaque couple source et entité et reconstruisait à chaque fois la
 * liste des sources des fonctionnalités, et chaque KRI de recherche enregistrée relisait sa
 * recherche. Ces tests gardent la même règle de visibilité et bornent le nombre de requêtes.
 */
final class RiskIndicatorListPerformanceTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $tag = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->tag = 'zz1263-' . bin2hex(random_bytes(4));
        $_SESSION['glpiparententities'] ??= [];
        $_SESSION['glpiparententities_string'] ??= '';
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
        $_SESSION['glpiactiveprofile']['entities'] = [['id' => 0, 'name' => 'root', 'is_recursive' => 1]];
        $_SESSION['glpiactiveentities'] = array_values(array_map('intval', getSonsOf('glpi_entities', 0)));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private static function visible(array $ids): array
    {
        $visible = [];
        $rows = getAllDataFromTable(RiskIndicator::getTable(), ['id' => $ids] + RiskIndicator::getSystemSQLCriteria());
        foreach ($rows as $row) {
            $visible[] = (int) $row['id'];
        }
        sort($visible);

        return $visible;
    }

    private function kri(string $source, int $entity): int
    {
        global $DB;

        // Insertion directe : seule la règle de visibilité est testée ici, pas la saisie.
        $DB->insert(RiskIndicator::getTable(), [
            'name' => 'KRI ' . $source . ' ' . $this->tag, 'source' => $source, 'entities_id' => $entity,
        ]);

        return (int) $DB->insertId();
    }

    /**
     * Le filtre de la liste suit canUseSource() pour chaque source automatique, y compris quand une
     * sous-entité n'est pas active (périmètre incomplet) ou qu'un droit natif manque. Issue #1273 :
     * une source globale exige aussi ses droits natifs ; seules la saisie manuelle et les sources
     * globales sans droit propre (registre des risques) restent visibles avec le seul droit des
     * registres sensibles, déjà exigé par la page.
     */
    public function testListFilterFollowsCanUseSourceForEverySource(): void
    {
        $parent = $this->createTestEntity(0, 'Parent ' . $this->tag);
        $child = $this->createTestEntity($parent, 'Enfant ' . $this->tag);
        self::assertContains($child, RiskIndicator::perimeter($parent));

        $byId = [$this->kri(RiskIndicator::SOURCE_MANUAL, $parent) => RiskIndicator::SOURCE_MANUAL];
        $globalWithRights = [];
        foreach (RiskIndicator::sourceDefinitions() as $source => $definition) {
            $byId[$this->kri($source, $parent)] = $source;
            if ($definition['global'] && $definition['rights'] !== []) {
                $globalWithRights[] = $source;
            }
        }
        // Les tests d'efficacité en retard sont mesurés sur le périmètre du KRI (suite de #1585).
        self::assertNotContains('overdue_control_tests', $globalWithRights);
        $all = array_keys($byId);

        $expected = static function () use ($byId, $parent): array {
            $ids = [];
            foreach ($byId as $id => $source) {
                if (RiskIndicator::canUseSource($source, $parent)) {
                    $ids[] = $id;
                }
            }
            sort($ids);

            return $ids;
        };
        $sourcesOf = static function (array $ids) use ($byId): array {
            $sources = array_map(static fn (int $id): string => $byId[$id], $ids);
            sort($sources);

            return $sources;
        };

        $complete = $expected();
        self::assertSame($complete, self::visible($all), 'toutes les entités actives');
        self::assertCount(count($all), $complete, 'super-administrateur : tout est visible');

        // Sans la lecture des ordinateurs : les sources qui la demandent disparaissent, elles seules.
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        $withoutRight = $expected();
        self::assertLessThan(count($complete), count($withoutRight));
        self::assertSame($withoutRight, self::visible($all), 'droit natif retiré');
        $_SESSION['glpiactiveprofile']['computer'] = $this->savedSession['glpiactiveprofile']['computer'] ?? READ;

        // Issue #1273 : sans le droit général du SMSI (mesures, non-conformités), les sources
        // globales qui le demandent disparaissent aussi de la liste, comme de la fiche.
        $general = $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] ?? null;
        $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] = 0;
        $withoutGeneral = $expected();
        $hidden = $sourcesOf(array_values(array_diff($complete, $withoutGeneral)));
        foreach ($globalWithRights as $source) {
            if (isset(RiskIndicator::sourceDefinitions()[$source]['rights'][Control::RIGHTNAME])) {
                self::assertContains($source, $hidden, 'source globale sans son droit natif : ' . $source);
            }
        }
        self::assertContains('overdue_control_tests', $hidden, 'source sans son droit natif');
        self::assertContains(RiskIndicator::SOURCE_MANUAL, $sourcesOf($withoutGeneral));
        self::assertContains('risks_above_tolerance', $sourcesOf($withoutGeneral));
        self::assertSame($withoutGeneral, self::visible($all), 'droit général du SMSI retiré');
        $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] = $general;

        // Sous-entité retirée des entités actives : périmètre du parent incomplet, seules les
        // sources globales (avec leurs droits) et la saisie manuelle restent.
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$child]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $partial = $expected();
        $definitions = RiskIndicator::sourceDefinitions();
        foreach ($sourcesOf($partial) as $source) {
            self::assertTrue(
                $source === RiskIndicator::SOURCE_MANUAL || ($definitions[$source]['global'] ?? false),
                'périmètre incomplet : ' . $source
            );
        }
        self::assertSame($partial, self::visible($all), 'périmètre incomplet');
    }

    /**
     * Les KRI de recherche enregistrée sont jugés sans requête par indicateur : ajouter des KRI et
     * des recherches ne change pas le nombre de requêtes du filtre.
     */
    public function testSavedSearchFilterRunsAFixedNumberOfQueries(): void
    {
        $first = $this->savedSearchKris(2);
        $before = self::queriesOf(static fn () => RiskIndicatorSavedSearch::visibleKriIds());
        $visible = RiskIndicatorSavedSearch::visibleKriIds();
        foreach ($first as $id) {
            self::assertContains($id, $visible);
        }

        $more = $this->savedSearchKris(6);
        $after = self::queriesOf(static fn () => RiskIndicatorSavedSearch::visibleKriIds());
        self::assertSame($before, $after, 'nombre de requêtes indépendant du nombre de KRI');
        $visible = RiskIndicatorSavedSearch::visibleKriIds();
        foreach ($more as $id) {
            self::assertContains($id, $visible);
        }

        // Toujours la règle de canUse() : sans la lecture des ordinateurs, plus aucun KRI.
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        self::assertSame([], array_values(array_intersect(
            array_merge($first, $more),
            RiskIndicatorSavedSearch::visibleKriIds()
        )));
    }

    /**
     * Le filtre complet de la liste reste borné : quelques requêtes, quel que soit le nombre de KRI.
     */
    public function testListFilterQueryCountDoesNotGrowWithIndicators(): void
    {
        $this->savedSearchKris(1);
        $before = self::queriesOf(static fn () => RiskIndicator::getSystemSQLCriteria());
        $this->savedSearchKris(5);
        foreach (array_keys(RiskIndicator::sourceDefinitions()) as $source) {
            $this->kri($source, 0);
        }
        self::assertSame($before, self::queriesOf(static fn () => RiskIndicator::getSystemSQLCriteria()));
    }

    /**
     * @return list<int> identifiants des KRI créés, chacun avec sa propre recherche
     */
    private function savedSearchKris(int $count): array
    {
        global $DB;

        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $DB->insert(SavedSearch::getTable(), [
                'name'         => 'Recherche ' . $this->tag . ' ' . $i,
                'type'         => SavedSearch::SEARCH,
                'itemtype'     => Computer::class,
                'users_id'     => (int) Session::getLoginUserID(),
                'is_private'   => 1,
                'entities_id'  => 0,
                'is_recursive' => 1,
                'query'        => http_build_query([
                    'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => $this->tag]],
                ]),
            ]);
            $searchId = (int) $DB->insertId();
            $kriId = $this->kri(RiskIndicatorSavedSearch::SOURCE, 0);
            RiskIndicatorSavedSearch::save($kriId, $searchId, (int) Session::getLoginUserID());
            $ids[] = $kriId;
        }

        return $ids;
    }

    /**
     * Nombre de requêtes SQL exécutées par $fn, caches chauds (journal du mode débogage de GLPI).
     */
    private static function queriesOf(callable $fn): int
    {
        $mode = $_SESSION['glpi_use_mode'] ?? null;
        $_SESSION['glpi_use_mode'] = Session::DEBUG_MODE;
        try {
            // Premier appel hors décompte : caches de GLPI (sous-entités, tables) déjà remplis.
            $fn();
            $profile = Profile::getCurrent();
            $start = count($profile->getDebugInfo()['sql']['queries'] ?? []);
            $fn();

            return count($profile->getDebugInfo()['sql']['queries'] ?? []) - $start;
        } finally {
            $_SESSION['glpi_use_mode'] = $mode;
        }
    }
}
