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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Training;

use GlpiPlugin\Grcmanager\Services\Training\EnrolmentRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1956 : inscription à une formation (message, accès au contenu, rappel de l'accueil).
 */
final class EnrolmentRulesTest extends TestCase
{
    public function testAPastTrainingIsNoLongerOpen(): void
    {
        $today = '2027-03-10';
        $this->assertTrue(EnrolmentRules::isOpen('', '', $today), 'Sans date.');
        $this->assertTrue(EnrolmentRules::isOpen($today, '', $today), 'Le jour même.');
        $this->assertTrue(EnrolmentRules::isOpen('', '2027-04-09', $today));
        $this->assertFalse(EnrolmentRules::isOpen('2027-03-09', '', $today));
        $this->assertFalse(EnrolmentRules::isOpen('', '2027-03-09', $today), 'Échéance du cycle passée.');
    }

    public function testOnlyAPastInPersonSessionIsMissed(): void
    {
        $this->assertTrue(EnrolmentRules::isMissedSession('in_person', '2027-03-09', '2027-03-10'));
        $this->assertFalse(EnrolmentRules::isMissedSession('in_person', '2027-03-10', '2027-03-10'));
        $this->assertFalse(EnrolmentRules::isMissedSession('in_person', '', '2027-03-10'));
        $this->assertFalse(EnrolmentRules::isMissedSession('e_learning', '2027-03-09', '2027-03-10'));
    }

    #[DataProvider('locations')]
    public function testOnlyAWholeWebAddressIsALink(string $location, string $expected): void
    {
        $this->assertSame($expected, EnrolmentRules::accessUrl($location));
    }

    /** @return array<string, array{string, string}> */
    public static function locations(): array
    {
        return [
            'https'             => ['https://formation.example.org/m?id=1', 'https://formation.example.org/m?id=1'],
            'http et espaces'   => [" http://formation.example.org \n", 'http://formation.example.org'],
            'casse'             => ['HTTPS://formation.example.org', 'HTTPS://formation.example.org'],
            'vide'              => ['', ''],
            'salle'             => ['Salle 3, bâtiment B', ''],
            'texte et lien'     => ['Salle 3 https://formation.example.org', ''],
            'javascript'        => ['javascript:alert(1)', ''],
            'javascript masqué' => ["java\nscript:alert(1)//https://example.org", ''],
            'javascript + hôte' => ['javascript://example.org/%0aalert(1)', ''],
            'data'              => ['data:text/html,<script>alert(1)</script>', ''],
            'sans protocole'    => ['//formation.example.org', ''],
            'fichier'           => ['file://serveur/partage', ''],
        ];
    }
}
