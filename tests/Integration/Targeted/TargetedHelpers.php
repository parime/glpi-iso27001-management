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

use CommonDBTM;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1685 : outils des tests ciblés. Formulaire d'un élément enregistré, entité hors de la
 * session, refus signalé par un message d'erreur (compté, jamais comparé au texte traduit).
 */
trait TargetedHelpers
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** Formulaire de l'élément enregistré : rendu sans erreur, avec son identifiant. */
    private function assertSavedFormRenders(CommonDBTM $item): void
    {
        $id = (int) $item->getID();
        $this->assertGreaterThan(0, $id);
        ob_start();
        try {
            $item->showForm($id);
        } finally {
            $html = (string) ob_get_clean();
        }
        $this->assertStringContainsString('<form', $html, get_class($item));
        $this->assertStringContainsString((string) $id, $html, get_class($item));
    }

    /** Entité qui existe mais n'est pas dans les entités de la session. */
    private function entityOutsideSession(): int
    {
        $id = $this->createTestEntity(0, 'PHPUnit 1685 hors session ' . mt_rand());
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$id]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        return $id;
    }

    private function errorCount(): int
    {
        return count($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }

    /** L'appel est refusé (false) avec un message d'erreur. */
    private function assertRefused(callable $call, string $why): void
    {
        $before = $this->errorCount();
        $this->assertFalse($call(), $why);
        $this->assertGreaterThan($before, $this->errorCount(), $why . ' : message d\'erreur attendu');
    }

    /** @param array<string, mixed> $input */
    private function create(CommonDBTM $item, array $input): int
    {
        $id = (int) $item->add($input);
        $this->assertGreaterThan(0, $id, get_class($item));
        $this->assertTrue($item->getFromDB($id));

        return $id;
    }
}
