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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\VersionCurrencyRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issues #1351 (délai de déploiement) et #1352 (référence faible) : versions fictives.
 */
final class VersionCurrencyRulesTest extends TestCase
{
    private const TODAY = '2099-03-10';

    private const NO_SIGNAL = ['kev' => false, 'max_cvss' => null];

    public function testVendorReferenceGivesADeploymentDelayBeforeActionIsRequired(): void
    {
        $reference = self::vendor('900.0.2.0', '2099-03-05');

        $this->assertSame(
            ['status' => Rules::STATUS_TO_UPDATE, 'reason' => Rules::REASON_WITHIN_DELAY, 'until' => '2099-03-12'],
            Rules::evaluate('900.0.1.0', $reference, self::NO_SIGNAL, 7, self::TODAY)
        );
        // Le jour de la fin du délai, l'action est requise.
        $this->assertSame(
            ['status' => Rules::STATUS_ACTION, 'reason' => Rules::REASON_DELAY_OVER, 'until' => ''],
            Rules::evaluate('900.0.1.0', $reference, self::NO_SIGNAL, 7, '2099-03-12')
        );
        // Délai nul : action requise dès la publication.
        $noDelay = Rules::evaluate('900.0.1.0', $reference, self::NO_SIGNAL, 0, '2099-03-05');
        $this->assertSame(Rules::STATUS_ACTION, $noDelay['status']);
    }

    public function testNoDelayForAnExploitedOrHighScoreCveOnTheExactVersion(): void
    {
        $reference = self::vendor('900.0.2.0', '2099-03-09');

        $this->assertSame(
            Rules::REASON_KEV,
            Rules::evaluate('900.0.1.0', $reference, ['kev' => true, 'max_cvss' => 5.0], 7, self::TODAY)['reason']
        );
        $highScore = Rules::evaluate('900.0.1.0', $reference, ['kev' => false, 'max_cvss' => 7.0], 7, self::TODAY);
        $this->assertSame(
            [Rules::STATUS_ACTION, Rules::REASON_HIGH_CVSS],
            [$highScore['status'], $highScore['reason']]
        );
        $this->assertSame(
            Rules::REASON_WITHIN_DELAY,
            Rules::evaluate('900.0.1.0', $reference, ['kev' => false, 'max_cvss' => 6.9], 7, self::TODAY)['reason']
        );
    }

    public function testCurrentVersions(): void
    {
        $published = self::vendor('900.0.2.0', '2099-03-09');
        $this->assertSame(
            Rules::REASON_VENDOR_CURRENT,
            Rules::evaluate('900.0.2.0', $published, self::NO_SIGNAL, 7, self::TODAY)['reason']
        );
        // Plus récente que la référence (pilote d'une version suivante) : à jour.
        $this->assertSame(
            Rules::STATUS_CURRENT,
            Rules::evaluate('901.0.0.1', $published, self::NO_SIGNAL, 7, self::TODAY)['status']
        );
        $this->assertSame(
            Rules::REASON_WEAK_CURRENT,
            Rules::evaluate('5.2', self::weak('5.2'), self::NO_SIGNAL, 7, self::TODAY)['reason']
        );
    }

    public function testWeakReferenceNeverRequiresAction(): void
    {
        foreach ([self::NO_SIGNAL, ['kev' => true, 'max_cvss' => 9.8]] as $signals) {
            $this->assertSame(
                ['status' => Rules::STATUS_TO_UPDATE, 'reason' => Rules::REASON_WEAK_OLDER, 'until' => ''],
                Rules::evaluate('5.1', self::weak('5.2'), $signals, 0, self::TODAY)
            );
        }
    }

    public function testUnknownStatus(): void
    {
        $none = Rules::evaluate('5.1', null, self::NO_SIGNAL, 7, self::TODAY);
        $this->assertSame(Rules::REASON_NO_REFERENCE, $none['reason']);
        $notComparable = Rules::evaluate('5.1-2~deb12u1', self::weak('5.2'), self::NO_SIGNAL, 7, self::TODAY);
        $this->assertSame(
            [Rules::STATUS_UNKNOWN, Rules::REASON_NOT_COMPARABLE],
            [$notComparable['status'], $notComparable['reason']]
        );
    }

    public function testNewestVersionKeepsComparableVersionsOnly(): void
    {
        $this->assertSame('10.2', Rules::newestVersion(['9.9', ' 10.2 ', '10.1.5', '11.0-rc1', 'inconnue']));
        $this->assertNull(Rules::newestVersion(['inconnue', '']));
        $this->assertNull(Rules::newestVersion([]));
    }

    public function testVendorReferenceUsesTheOldestPublishedVersionAmongTheMachinesPlatforms(): void
    {
        $references = [
            'windows' => ['version' => '900.0.3.0', 'released' => '2099-03-08'],
            'linux'   => ['version' => '900.0.2.0', 'released' => '2099-03-06'],
            'mac'     => ['version' => '900.0.4.0', 'released' => '2099-03-09'],
        ];

        $this->assertSame(
            ['version' => '900.0.3.0', 'released' => '2099-03-08', 'platform' => 'windows'],
            Rules::vendorReference($references, ['windows', 'mac'])
        );
        // Plateformes inconnues : toutes celles qui ont une référence.
        $this->assertSame('linux', Rules::vendorReference($references, [])['platform'] ?? '');
        $this->assertNull(Rules::vendorReference(['windows' => $references['windows']], ['linux']));
    }

    public function testDelayDaysAndSort(): void
    {
        $this->assertSame(7, Rules::delayDays(null));
        $this->assertSame(7, Rules::delayDays(' '));
        $this->assertSame(7, Rules::delayDays('sept'));
        $this->assertSame(0, Rules::delayDays('-3'));
        $this->assertSame(14, Rules::delayDays(' 14 '));
        $this->assertSame(90, Rules::delayDays(500));

        $rows = Rules::sort([
            ['status' => Rules::STATUS_CURRENT, 'machines' => 50, 'product' => 'A', 'version' => '1'],
            ['status' => Rules::STATUS_TO_UPDATE, 'machines' => 2, 'product' => 'B', 'version' => '1'],
            ['status' => Rules::STATUS_ACTION, 'machines' => 1, 'product' => 'C', 'version' => '1'],
            ['status' => Rules::STATUS_TO_UPDATE, 'machines' => 9, 'product' => 'D', 'version' => '1'],
        ]);
        $this->assertSame(['C', 'D', 'B', 'A'], array_column($rows, 'product'));
    }

    /**
     * @return array{version: string, released: string, strength: string}
     */
    private static function vendor(string $version, string $released): array
    {
        return ['version' => $version, 'released' => $released, 'strength' => Rules::STRENGTH_VENDOR];
    }

    /**
     * @return array{version: string, released: string, strength: string}
     */
    private static function weak(string $version): array
    {
        return ['version' => $version, 'released' => '', 'strength' => Rules::STRENGTH_WEAK];
    }
}
