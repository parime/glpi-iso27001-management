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

use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SessionRightsRefresh;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile;
use ProfileRight;

/**
 * Issue #1600 : les droits du plugin du profil actif sont relus sans reconnexion, dans les deux sens
 * (droit ajouté, droit retiré), au plus une fois toutes les 5 minutes, ou tout de suite pour un droit
 * qui manque à la session.
 */
final class SessionRightsRefreshTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = 1_900_000_000;

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    private mixed $savedReadAt = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedReadAt = $_SESSION[SessionRightsRefresh::SESSION_KEY] ?? null;
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION[SessionRightsRefresh::SESSION_KEY] = $this->savedReadAt;
        parent::tearDown();
    }

    /**
     * Profil de test dont la session contient tous les droits connus du plugin, avec $sessionRights,
     * et dont la base porte $storedRights.
     *
     * @param array<string, int> $storedRights
     * @param array<string, int> $sessionRights
     */
    private function openSession(array $storedRights, array $sessionRights, int $readAt): int
    {
        $id = (int) (new Profile())->add([
            'name' => 'session-1600-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, $storedRights);
        $known = array_fill_keys([...SectionRights::names(), ...StandardRights::names()], 0);
        $_SESSION['glpiactiveprofile'] = ['id' => $id, 'interface' => 'central', 'ticket' => READ]
            + $sessionRights + $known;
        $_SESSION[SessionRightsRefresh::SESSION_KEY] = $readAt;

        return $id;
    }

    public function testARemovedRightLeavesTheSessionAfterTheDelayOnly(): void
    {
        $this->openSession([SectionRights::PEOPLE => 0], [SectionRights::PEOPLE => READ], self::NOW - 10);

        SessionRightsRefresh::apply(self::NOW);
        $this->assertSame(READ, $_SESSION['glpiactiveprofile'][SectionRights::PEOPLE], 'avant le délai');

        SessionRightsRefresh::apply(self::NOW + SessionRightsRefresh::DELAY);
        $this->assertSame(0, $_SESSION['glpiactiveprofile'][SectionRights::PEOPLE], 'après le délai');
        $this->assertSame(self::NOW + SessionRightsRefresh::DELAY, $_SESSION[SessionRightsRefresh::SESSION_KEY]);
        // Les droits de GLPI ne sont pas touchés.
        $this->assertSame(READ, $_SESSION['glpiactiveprofile']['ticket']);
    }

    public function testAnAddedRightEntersTheSessionAfterTheDelay(): void
    {
        $this->openSession([SectionRights::AUDIT => READ | UPDATE], [], self::NOW - SessionRightsRefresh::DELAY);

        SessionRightsRefresh::apply(self::NOW);

        $this->assertSame(READ | UPDATE, $_SESSION['glpiactiveprofile'][SectionRights::AUDIT]);
        $this->assertSame(0, $_SESSION['glpiactiveprofile'][SectionRights::RISK]);
    }

    public function testAMissingRightIsReadAtOnceAndKeptAtZeroWhenNotStored(): void
    {
        $this->openSession([SectionRights::CONTROL => READ], [], self::NOW);
        unset(
            $_SESSION['glpiactiveprofile'][SectionRights::CONTROL],
            $_SESSION['glpiactiveprofile'][StandardRights::TAPA]
        );

        SessionRightsRefresh::apply(self::NOW);

        $this->assertSame(READ, $_SESSION['glpiactiveprofile'][SectionRights::CONTROL]);
        // Droit absent en base : 0 dans la session, sans nouvelle relecture à la requête suivante.
        $this->assertSame(0, $_SESSION['glpiactiveprofile'][StandardRights::TAPA]);
    }

    public function testNothingHappensWithoutAnActiveProfile(): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'];
        $_SESSION[SessionRightsRefresh::SESSION_KEY] = 0;

        SessionRightsRefresh::apply(self::NOW);

        $this->assertSame(['interface' => 'central'], $_SESSION['glpiactiveprofile']);
        $this->assertSame(0, $_SESSION[SessionRightsRefresh::SESSION_KEY]);
    }
}
