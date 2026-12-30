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

use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/**
 * Issue #1882 : jeu de données des registres suivis par système homologué (II 901, RGS) : deux entités,
 * un dossier d'homologation dans la première, référentiel activé.
 */
abstract class AccreditedRegisterTestCase extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    protected int $entity = 0;

    protected int $other = 0;

    protected Accreditation $dossier;

    abstract protected function framework(): string;

    abstract protected function systemsTable(): string;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (
            ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'] as $key
        ) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->savedFrameworks, [$this->framework()]));

        // Systèmes de l'instance écartés (annulé avec la transaction) : ceux de ce test seulement.
        global $DB;
        $DB->delete($this->systemsTable(), ['id' => ['>', 0]]);

        $this->entity = $this->createTestEntity(0, 'PHPUnit registre A');
        $this->other = $this->createTestEntity(0, 'PHPUnit registre B');
        $this->limitTo($this->entity);
        $id = (int) (new Accreditation())->add(['name' => 'PHPUNIT-REGISTRE', 'entities_id' => $this->entity]);
        $this->dossier = new Accreditation();
        $this->assertTrue($this->dossier->getFromDB($id));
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
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        FrameworkConfig::save($this->savedFrameworks);
        EntityPerimeter::reset();

        parent::tearDown();
    }

    protected function limitTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }
}
