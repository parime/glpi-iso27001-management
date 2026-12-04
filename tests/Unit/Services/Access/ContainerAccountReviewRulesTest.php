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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Access;

use GlpiPlugin\Grcmanager\Services\Access\ContainerAccountReviewRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1269 : suggestion, filtre par entité, normalisation et fraîcheur de lecture des comptes
 * des plateformes de conteneurs (format de Evidence::accessReview() du plugin Inventaire Docker).
 */
final class ContainerAccountReviewRulesTest extends TestCase
{
    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function account(array $override = []): array
    {
        return $override + [
            'platform' => 'portainer', 'source' => 'portainer-demo', 'connections_id' => 3,
            'account' => 'alice', 'kind' => 'user', 'privileged' => false, 'role' => 'Standard user',
            'scope' => 'production', 'findings' => [], 'severity' => '', 'glpi_users_id' => 12,
            'glpi_user_active' => true, 'entities_id' => 5,
            'url' => '/plugins/dockerinventory/front/portaineraccess.php',
        ];
    }

    public function testCleanAccountIsKept(): void
    {
        $this->assertSame(['suggestion' => 'keep', 'reasons' => [Rules::R_NO_SIGNAL]], Rules::suggest(self::account()));
    }

    public function testDisabledGlpiUserIsRemoved(): void
    {
        $result = Rules::suggest(self::account(['glpi_user_active' => false, 'privileged' => true]));
        $this->assertSame('remove', $result['suggestion']);
        $this->assertSame([Rules::R_GLPI_DISABLED, Rules::R_ADMIN], $result['reasons']);
    }

    public function testAdminUnmatchedOrAllEnvironmentsAreExamined(): void
    {
        $this->assertSame([Rules::R_ADMIN], Rules::suggest(self::account(['privileged' => true]))['reasons']);
        $unmatched = Rules::suggest(self::account(['glpi_users_id' => 0, 'glpi_user_active' => null]));
        $this->assertSame(['examine', [Rules::R_NO_GLPI_USER]], [$unmatched['suggestion'], $unmatched['reasons']]);
        $all = Rules::suggest(self::account(['findings' => [
            ['code' => 'all_environments', 'label' => 'All environments', 'severity' => 'medium'],
        ]]));
        $this->assertSame(['examine', [Rules::R_ALL_ENVIRONMENTS]], [$all['suggestion'], $all['reasons']]);
    }

    public function testServiceAccountWithoutGlpiUserIsNotAPerson(): void
    {
        $result = Rules::suggest(self::account([
            'platform' => 'kubernetes', 'kind' => 'service_account', 'glpi_users_id' => 0, 'glpi_user_active' => null,
        ]));
        $this->assertSame('keep', $result['suggestion']);
        $high = Rules::suggest(self::account(['kind' => 'group', 'glpi_users_id' => 0, 'severity' => 'critical']));
        $this->assertSame(['examine', [Rules::R_HIGH_FINDING]], [$high['suggestion'], $high['reasons']]);
    }

    public function testAccountsOfTheCampaignEntitiesOnly(): void
    {
        $review = [
            'accounts' => [
                self::account(),
                self::account(['account' => 'bob', 'entities_id' => 9]),
                self::account(['platform' => 'other']),
                self::account(['account' => ' ']),
                'not an array',
                self::account(['platform' => 'kubernetes', 'connections_id' => 4, 'account' => 'ns/robot',
                    'kind' => 'service_account', 'glpi_users_id' => 0, 'glpi_user_active' => null,
                    'url' => 'javascript:alert(1)', 'severity' => 'bogus']),
            ],
            'sources' => [
                ['platform' => 'portainer', 'connections_id' => 3, 'name' => 'portainer-demo',
                    'date' => '2026-01-10 08:00:00'],
                ['platform' => 'kubernetes', 'connections_id' => 4, 'name' => 'cluster', 'date' => ''],
            ],
        ];
        $rows = Rules::accountsFor($review, [5]);
        $this->assertSame(['alice', 'ns/robot'], array_column($rows, 'account'));
        $this->assertSame('2026-01-10 08:00:00', $rows[0]['source_date']);
        $this->assertSame(Rules::USER_ACTIVE, $rows[0]['user_state']);
        $this->assertNull($rows[1]['source_date']);
        $this->assertSame('', $rows[1]['url'], 'Only http(s) or relative links are kept.');
        $this->assertSame('', $rows[1]['severity']);
        $this->assertSame('', $rows[1]['user_state']);
        $this->assertSame([], Rules::accountsFor(null, [5]));
        $this->assertSame([], Rules::accountsFor(['accounts' => 'x'], [5]));
    }

    public function testStaleReading(): void
    {
        $this->assertFalse(Rules::isStale('2026-01-10 08:00:00', '2026-01-12 08:00:00'));
        $this->assertTrue(Rules::isStale('2026-01-01 08:00:00', '2026-01-12 08:00:00'));
        $this->assertTrue(Rules::isStale(null, '2026-01-12 08:00:00'));
        $this->assertTrue(Rules::isStale('', '2026-01-12 08:00:00'));
    }

    public function testSafeUrl(): void
    {
        $this->assertSame('https://portainer.example.test/', Rules::safeUrl('https://portainer.example.test/'));
        $this->assertSame('/plugins/x.php', Rules::safeUrl('/plugins/x.php'));
        $this->assertSame('', Rules::safeUrl('//evil.example.test'));
        $this->assertSame('', Rules::safeUrl('data:text/html,x'));
        $this->assertTrue(Rules::isDecision('keep'));
        $this->assertFalse(Rules::isDecision('modify'));
    }
}
