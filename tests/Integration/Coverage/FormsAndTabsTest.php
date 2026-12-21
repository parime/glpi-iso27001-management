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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Coverage;

use CommonDBTM;
use CommonGLPI;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use ReflectionClass;

/**
 * Issue « Couverture des tests » : formulaires des objets du plugin (nouvel élément et élément
 * enregistré) et onglets que le plugin ajoute aux objets de GLPI et aux siens, rendus sans erreur
 * pour le super-administrateur. Les éléments sont créés dans la transaction du test, annulée à la fin.
 */
final class FormsAndTabsTest extends GrcmanagerIntegrationTestCase
{
    /** Objets de GLPI qui reçoivent des onglets du plugin, créés avec un simple nom. */
    private const CORE_HOSTS = [
        \Computer::class, \Supplier::class, \Appliance::class, \Software::class, \Contract::class,
        \Change::class, \Ticket::class, \Problem::class, \Group::class, \Document::class, \Project::class,
        \Database::class, \Certificate::class, \Domain::class, \NetworkEquipment::class, \Location::class,
    ];

    private static function render(callable $display): string
    {
        ob_start();
        try {
            $display();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /** @return list<class-string<CommonDBTM>> */
    private static function pluginItemtypes(): array
    {
        return array_values(array_filter(
            PluginClasses::all(),
            static fn (string $class): bool => is_subclass_of($class, CommonDBTM::class)
        ));
    }

    private static function ownsMethod(string $class, string $method): bool
    {
        $reflection = new ReflectionClass($class);

        return $reflection->hasMethod($method) && $reflection->getMethod($method)->class === $class;
    }

    public function testNewItemFormsRender(): void
    {
        $checked = 0;
        foreach (self::pluginItemtypes() as $class) {
            $item = new $class();
            if (!self::ownsMethod($class, 'showForm') || !$class::canCreate() || !$item->can(-1, CREATE)) {
                continue;
            }
            $html = self::render(static fn () => $item->showForm(0));
            $this->assertStringContainsString('<', $html, $class);
            $checked++;
        }
        $this->assertGreaterThan(40, $checked);
    }

    /** @return list<CommonDBTM> éléments enregistrés (GLPI et plugin) */
    private function hosts(): array
    {
        $hosts = [];
        foreach (self::CORE_HOSTS as $class) {
            $item = new $class();
            if ($item->add(['name' => 'PhpUnitCov ' . $class, 'entities_id' => 0, 'content' => 'PhpUnitCov'])) {
                $hosts[] = $item;
            }
        }
        foreach ([\User::class => 2, \Entity::class => 0] as $class => $id) {
            $item = new $class();
            $this->assertTrue($item->getFromDB($id));
            $hosts[] = $item;
        }
        // Objets du plugin qui se créent avec un nom seul ; les autres (liens, lignes d'un registre...)
        // refusent l'ajout ou exigent une colonne sans valeur par défaut (erreur SQL : RuntimeException
        // sous GLPI 11, StatementException qui en hérite sous GLPI 12) : ils sont laissés de côté.
        foreach (self::pluginItemtypes() as $class) {
            $item = new $class();
            try {
                $id = $item->add(['name' => 'PhpUnitCov', 'entities_id' => 0, 'comment' => 'PhpUnitCov']);
            } catch (\RuntimeException | \TypeError) {
                continue;
            }
            if ($id && $item->getFromDB((int) $id) && $item->can((int) $id, READ)) {
                $hosts[] = $item;
            }
        }

        return $hosts;
    }

    public function testSavedItemFormsAndPluginTabsRender(): void
    {
        $hosts = $this->hosts();
        $this->assertGreaterThan(60, count($hosts));

        $forms = 0;
        foreach ($hosts as $host) {
            $class = get_class($host);
            if (str_starts_with($class, 'GlpiPlugin\\') && self::ownsMethod($class, 'showForm')) {
                $html = self::render(static fn () => $host->showForm((int) $host->getID()));
                $this->assertStringContainsString('<', $html, $class);
                $forms++;
            }
        }
        $this->assertGreaterThan(20, $forms, (string) $forms);

        $tabs = 0;
        foreach (PluginClasses::all() as $tabClass) {
            if (!is_subclass_of($tabClass, CommonGLPI::class) || !self::ownsMethod($tabClass, 'getTabNameForItem')) {
                continue;
            }
            $tab = new $tabClass();
            foreach ($hosts as $host) {
                $name = $tab->getTabNameForItem($host);
                if ($name === '' || $name === [] || $name === false) {
                    continue;
                }
                foreach (array_keys(is_array($name) ? $name : [1 => $name]) as $tabnum) {
                    self::render(static fn () => $tabClass::displayTabContentForItem($host, $tabnum));
                    $tabs++;
                }
            }
        }
        // Onglets que chaque élément déclare lui-même (defineTabs), hors objets ITIL de GLPI dont la
        // liste d'onglets exige une session web complète.
        foreach ($hosts as $host) {
            if ($host instanceof \CommonITILObject) {
                continue;
            }
            foreach (array_keys($host->defineTabs()) as $key) {
                $key = (string) $key;
                if (!str_contains($key, 'Grcmanager') || str_ends_with($key, '$main')) {
                    continue;
                }
                self::render(static fn () => CommonGLPI::displayStandardTab($host, $key));
                $tabs++;
            }
        }
        $this->assertGreaterThan(80, $tabs, (string) $tabs);
    }
}
