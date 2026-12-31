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

use GlpiPlugin\Grcmanager\ControlBlockerEvidence;
use GlpiPlugin\Grcmanager\Services\Control\AssetsignEvidence;
use GlpiPlugin\Grcmanager\Services\Control\AssetsignEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\People\PersonnelComplianceProvider;

/**
 * Issue #1513 : preuves lues dans les tables du plugin assetsign (remises et restitutions signées,
 * charte informatique), sur des tables de même structure créées pour la classe quand assetsign n'est
 * pas installé (jamais modifiées s'il l'est : la classe est alors sautée). Vérifie le cloisonnement
 * par entité, la campagne de charte la plus récente de chaque entité, et les liens réservés au droit
 * de lecture d'assetsign.
 */
final class AssetsignEvidenceProviderTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private static array $created = [];

    /** @var list<string>|null */
    private ?array $savedActive = null;

    /** @var array{0: mixed, 1: mixed}|null entités actives de la session, rendues dans tearDown() */
    private ?array $savedEntities = null;

    private int $mine = 0;
    private int $other = 0;

    public static function setUpBeforeClass(): void
    {
        global $DB;

        parent::setUpBeforeClass();
        if ($DB->tableExists(AssetsignEvidence::TABLE) || \Plugin::isPluginActive(AssetsignEvidence::PLUGIN_KEY)) {
            return;
        }
        $entity = '`entities_id` int unsigned NOT NULL DEFAULT 0, `is_recursive` tinyint NOT NULL DEFAULT 0';
        $tables = [
            AssetsignEvidence::TABLE => "$entity, `type` int NOT NULL DEFAULT 0, `status` int NOT NULL DEFAULT 0,
                `is_deleted` tinyint NOT NULL DEFAULT 0",
            AssetsignEvidence::CAMPAIGNS_TABLE => "$entity, `name` varchar(255) NOT NULL DEFAULT '',
                `type` int NOT NULL DEFAULT 0, `date_creation` timestamp NULL DEFAULT NULL",
            AssetsignEvidence::ATTESTATIONS_TABLE => '`plugin_assetsign_campaigns_id` int unsigned NOT NULL DEFAULT 0,
                `users_id` int unsigned NOT NULL DEFAULT 0, `status` int NOT NULL DEFAULT 0,
                `date_answered` timestamp NULL DEFAULT NULL, `date_creation` timestamp NULL DEFAULT NULL',
        ];
        foreach ($tables as $table => $columns) {
            $DB->doQuery(
                "CREATE TABLE `$table` (`id` int unsigned NOT NULL AUTO_INCREMENT, $columns, PRIMARY KEY (`id`))"
            );
            self::$created[] = $table;
        }
    }

    public static function tearDownAfterClass(): void
    {
        global $DB;

        foreach (self::$created as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
        }
        self::$created = [];
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$created === []) {
            $this->markTestSkipped('assetsign est installé sur cette instance : ses tables ne sont pas modifiées.');
        }
        $property = new \ReflectionProperty(\Plugin::class, 'activated_plugins');
        $this->savedActive = (array) $property->getValue();
        $property->setValue(null, array_merge($this->savedActive, [AssetsignEvidence::PLUGIN_KEY]));

        $this->savedEntities = [
            $_SESSION['glpiactiveentities'] ?? null,
            $_SESSION['glpiactiveentities_string'] ?? null,
        ];
        $suffix = bin2hex(random_bytes(3));
        $this->mine = $this->createTestEntity(0, 'PHPUnit assetsign ' . $suffix);
        $this->other = $this->createTestEntity(0, 'PHPUnit assetsign autre ' . $suffix);
        $_SESSION['glpiactiveentities'] = [$this->mine];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->mine]);
    }

    protected function tearDown(): void
    {
        if ($this->savedEntities !== null) {
            // Les entités de test disparaissent avec le rollback : la session retrouve les siennes.
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $this->savedEntities;
            $this->savedEntities = null;
        }
        if ($this->savedActive !== null) {
            (new \ReflectionProperty(\Plugin::class, 'activated_plugins'))->setValue(null, $this->savedActive);
            $this->savedActive = null;
        }
        parent::tearDown();
    }

    public function testHandoverAndReturnCountsOfTheActiveEntitiesOnly(): void
    {
        global $DB;

        self::assertTrue(AssetsignEvidenceProvider::isAvailable());
        // Statuts d'assetsign : 4 signée, 2 envoyée (en attente), 6 expirée.
        $rows = [
            [AssetsignEvidence::TYPE_HANDOVER, 4, $this->mine, 0],
            [AssetsignEvidence::TYPE_HANDOVER, 4, $this->mine, 0],
            [AssetsignEvidence::TYPE_HANDOVER, 2, $this->mine, 0],
            [AssetsignEvidence::TYPE_HANDOVER, 4, $this->mine, 1],
            [AssetsignEvidence::TYPE_RETURN, 6, $this->mine, 0],
            [AssetsignEvidence::TYPE_HANDOVER, 4, $this->other, 0],
            [7, 4, $this->mine, 0],
        ];
        foreach ($rows as [$type, $status, $entity, $deleted]) {
            $DB->insert(AssetsignEvidence::TABLE, [
                'type' => $type, 'status' => $status, 'entities_id' => $entity, 'is_deleted' => $deleted,
            ]);
        }

        $summary = AssetsignEvidenceProvider::fetchSummary();
        self::assertSame(
            ['signed' => 2, 'pending' => 1, 'expired' => 0],
            $summary[AssetsignEvidence::TYPE_HANDOVER] ?? null
        );
        self::assertSame(
            ['signed' => 0, 'pending' => 0, 'expired' => 1],
            $summary[AssetsignEvidence::TYPE_RETURN] ?? null
        );
    }

    public function testCharterRateComesFromTheLatestCampaignOfEachEntity(): void
    {
        global $DB;

        $campaign = function (int $entity, string $name, string $date, int $type, array $statuses) use ($DB): void {
            $DB->insert(AssetsignEvidence::CAMPAIGNS_TABLE, [
                'entities_id' => $entity, 'name' => $name, 'date_creation' => $date, 'type' => $type,
            ]);
            $id = (int) $DB->insertId();
            foreach ($statuses as $status) {
                $DB->insert(AssetsignEvidence::ATTESTATIONS_TABLE, [
                    'plugin_assetsign_campaigns_id' => $id, 'status' => $status,
                ]);
            }
        };
        $signed = AssetsignEvidence::ATTESTATION_SIGNED;
        $charter = AssetsignEvidence::CAMPAIGN_TYPE_CHARTER;
        $campaign($this->mine, 'Charte 2025', '2025-01-10 09:00:00', $charter, [$signed]);
        $campaign($this->mine, 'Charte 2026', '2026-01-10 09:00:00', $charter, [
            $signed, $signed, $signed, 0, AssetsignEvidence::ATTESTATION_IGNORED,
        ]);
        $campaign($this->mine, 'Autre campagne', '2026-02-01 09:00:00', 0, [$signed]);
        $campaign($this->other, 'Charte autre entité', '2026-03-01 09:00:00', $charter, [0]);

        $charter = AssetsignEvidenceProvider::fetchCharterSummary();
        self::assertSame([[
            'entities_id' => $this->mine,
            'campaign'    => 'Charte 2026',
            'date'        => '2026-01-10 09:00:00',
            'signed'      => 3,
            'total'       => 4,
            'rate'        => 75,
        ]], $charter);
    }

    public function testIgnoredPersonIsNotShownAsPending(): void
    {
        global $DB;

        $answers = [
            'Charte 2025' => [101 => AssetsignEvidence::ATTESTATION_SIGNED],
            'Charte 2026' => [
                101 => AssetsignEvidence::ATTESTATION_IGNORED, 102 => AssetsignEvidence::ATTESTATION_IGNORED, 103 => 0,
            ],
        ];
        foreach ($answers as $name => $people) {
            $DB->insert(AssetsignEvidence::CAMPAIGNS_TABLE, [
                'entities_id' => $this->mine, 'name' => $name, 'type' => AssetsignEvidence::CAMPAIGN_TYPE_CHARTER,
            ]);
            $id = (int) $DB->insertId();
            foreach ($people as $usersId => $status) {
                $DB->insert(AssetsignEvidence::ATTESTATIONS_TABLE, [
                    'plugin_assetsign_campaigns_id' => $id, 'users_id' => $usersId, 'status' => $status,
                ]);
            }
        }

        $charters = PersonnelComplianceProvider::charters([101, 102, 103]) ?? [];
        self::assertSame('signed', $charters[101]['status']);
        self::assertSame('Charte 2025', $charters[101]['campaign']);
        self::assertArrayNotHasKey(102, $charters);
        self::assertSame('pending', $charters[103]['status']);
    }

    public function testLinksRequireTheAssetsignReadRight(): void
    {
        $saved = $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] ?? null;
        try {
            $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = READ;
            self::assertStringEndsWith(
                '/plugins/assetsign/front/campaign.php',
                (string) AssetsignEvidenceProvider::campaignsUrl()
            );
            $url = (string) AssetsignEvidenceProvider::listUrl(AssetsignEvidence::TYPE_RETURN);
            self::assertStringContainsString('/plugins/assetsign/front/assetsign.php?', $url);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            self::assertSame((string) AssetsignEvidence::TYPE_RETURN, $query['criteria'][0]['value'] ?? null);

            $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = 0;
            self::assertNull(AssetsignEvidenceProvider::campaignsUrl());
            self::assertNull(AssetsignEvidenceProvider::listUrl(AssetsignEvidence::TYPE_HANDOVER));
        } finally {
            if ($saved === null) {
                unset($_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME]);
            } else {
                $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = $saved;
            }
        }
    }

    public function testWithoutThePluginNothingIsRead(): void
    {
        (new \ReflectionProperty(\Plugin::class, 'activated_plugins'))->setValue(null, array_values(array_diff(
            (array) $this->savedActive,
            [AssetsignEvidence::PLUGIN_KEY]
        )));
        self::assertFalse(AssetsignEvidenceProvider::isAvailable());
        self::assertNull(AssetsignEvidenceProvider::fetchSummary());
        self::assertNull(AssetsignEvidenceProvider::fetchCharterSummary());
    }

    /** Issue #2007 : fiches expirées et charte peu signée bloquent leurs mesures, entités actives seulement. */
    public function testExpiredFormsAndUnsignedCharterBlockTheirControls(): void
    {
        global $DB;

        foreach ([[$this->mine, 1], [$this->other, 5]] as [$entity, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $DB->insert(AssetsignEvidence::TABLE, [
                    'type' => AssetsignEvidence::TYPE_RETURN, 'status' => 6, 'entities_id' => $entity,
                    'is_deleted' => 0,
                ]);
            }
            $DB->insert(AssetsignEvidence::CAMPAIGNS_TABLE, [
                'entities_id' => $entity, 'name' => 'Charte ' . $count, 'date_creation' => '2026-01-10 09:00:00',
                'type' => AssetsignEvidence::CAMPAIGN_TYPE_CHARTER,
            ]);
            $DB->insert(AssetsignEvidence::ATTESTATIONS_TABLE, [
                'plugin_assetsign_campaigns_id' => (int) $DB->insertId(), 'status' => 0,
            ]);
        }
        $right = $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] ?? null;
        try {
            $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = 0;
            self::assertSame([], ControlBlockerEvidence::forControl('A.5.11', '2026-06-30'), 'Sans droit AssetSign.');

            $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = READ;
            $forms = ControlBlockerEvidence::forControl('A.5.11', '2026-06-30');
            self::assertCount(1, $forms);
            self::assertStringContainsString('1', $forms[0]['detail']);
            self::assertStringNotContainsString('6', $forms[0]['detail'], 'Fiches de l\'autre entité non comptées.');
            $charter = array_column(ControlBlockerEvidence::forControl('A.6.3', '2026-06-30'), 'name');
            self::assertCount(1, $charter);
            self::assertStringContainsString('Charte 1', $charter[0]);
            self::assertSame([], ControlBlockerEvidence::forControl('A.5.9', '2026-06-30'));
            self::assertSame([], ControlBlockerEvidence::forControl('A.6.3', '2026-01-20'), 'Délai de signature.');
        } finally {
            if ($right === null) {
                unset($_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME]);
            } else {
                $_SESSION['glpiactiveprofile'][AssetsignEvidence::RIGHTNAME] = $right;
            }
        }
    }
}
