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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/**
 * Mise en place commune aux registres nationaux tenus par entité (BSI C5 #1872, Cyber Essentials #1884) :
 * référentiel activé, une entité, sa sous-entité et une entité étrangère. Données fictives.
 */
abstract class NationalRegisterTestCase extends GrcmanagerIntegrationTestCase
{
    /** @return class-string registre testé */
    abstract protected static function register(): string;

    /** Clé du référentiel (FrameworkSelection). */
    abstract protected static function framework(): string;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    protected int $head = 0;

    protected int $site = 0;

    protected int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->savedFrameworks, [static::framework()]));

        // Réglages de l'instance écartés (annulé avec la transaction) : registres de ce test seulement.
        global $DB;
        $DB->delete(static::register()::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->head = $this->createTestEntity(0, 'PHPUnit register head');
        $this->site = $this->createTestEntity($this->head, 'PHPUnit register site');
        // Sous-entité : ses ancêtres comprennent la filiale (droits sur les fiches récursives).
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->head => $this->head])],
            ['id' => $this->site]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit register other');
        EntityPerimeter::reset();
        static::register()::resetCategories();
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        FrameworkConfig::save($this->savedFrameworks);
        EntityPerimeter::reset();
        static::register()::resetCategories();

        parent::tearDown();
    }

    /**
     * @param list<int> $parents entités parentes (vue d'une sous-entité)
     */
    protected function limitTo(int $entityId, array $parents = [0]): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $entityId === 0 ? [] : $parents;
        EntityPerimeter::reset();
    }

    protected function requirementId(int $entityId, string $code): int
    {
        $register = static::register();
        $requirement = new $register();
        $this->assertTrue($requirement->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return (int) $requirement->getID();
    }
}
