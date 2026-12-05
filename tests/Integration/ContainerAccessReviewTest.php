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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccessReviewContainerAccount;
use GlpiPlugin\Grcmanager\Feature\ContainerAccessReviewFeature;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\AccessReviewContainerTables;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic;
use GlpiPlugin\Grcmanager\Services\Control\DockerInventoryEvidence;
use GlpiPlugin\Grcmanager\Services\Control\DockerInventoryEvidenceProvider;

/**
 * Issue #1269 : comptes Portainer et sujets Kubernetes dans la revue des accès. Le plugin
 * Inventaire Docker n'est pas installé en CI : la revue est figée à partir d'un résultat factice de
 * Evidence::accessReview() (même format que l'API), et l'absence du plugin masque l'onglet.
 */
final class ContainerAccessReviewTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private int $other;

    private string $suffix;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo conteneurs ' . $this->suffix);
        $this->other = $this->createTestEntity(0, 'PhpUnitDemo conteneurs autre ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;
    }

    protected function tearDown(): void
    {
        // Les entités de test disparaissent au retour arrière : la session retrouve les siennes.
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        parent::tearDown();
    }

    private static function dockerUsable(): bool
    {
        return \Plugin::isPluginActive(DockerInventoryEvidence::PLUGIN_KEY)
            && class_exists(DockerInventoryEvidence::API_CLASS);
    }

    private function campaign(bool $open): AccessReview
    {
        global $DB;

        $campaign = new AccessReview();
        $id = (int) $campaign->add([
            'name' => 'PHPUnit revue conteneurs ' . $this->suffix, 'entities_id' => $this->entity, 'is_recursive' => 0,
            'frequency' => 'quarterly', 'due_date' => date('Y-m-d', strtotime('+15 days')),
        ]);
        $this->assertGreaterThan(0, $id);
        if ($open) {
            $DB->update(AccessReview::getTable(), [
                'status' => AccessReviewLogic::STATUS_OPEN, 'date_launch' => date('Y-m-d H:i:s'),
            ], ['id' => $id]);
        }
        $campaign->getFromDB($id);

        return $campaign;
    }

    /**
     * Résultat factice au format de Evidence::accessReview() (parime/glpi-docker-inventory 0.20.0).
     *
     * @return array<string, mixed>
     */
    private function fakeReview(): array
    {
        $account = static fn (array $values): array => $values + [
            'platform' => 'portainer', 'source' => 'portainer-demo', 'connections_id' => 7, 'kind' => 'user',
            'privileged' => false, 'role' => 'Standard user', 'scope' => 'production', 'findings' => [],
            'severity' => '', 'glpi_users_id' => 0, 'glpi_user_active' => null,
            'url' => '/plugins/dockerinventory/front/portaineraccess.php',
        ];

        return [
            'accounts' => [
                $account(['account' => 'demo-leaver', 'glpi_users_id' => 2, 'glpi_user_active' => false,
                    'entities_id' => $this->entity, 'severity' => 'critical',
                    'findings' => [
                        ['code' => 'glpi_disabled', 'label' => 'GLPI user disabled', 'severity' => 'critical'],
                    ]]),
                $account(['account' => 'demo-admin', 'privileged' => true, 'role' => 'Administrator',
                    'glpi_users_id' => 2, 'glpi_user_active' => true, 'entities_id' => $this->entity]),
                $account(['account' => 'demo-ops', 'glpi_users_id' => 2, 'glpi_user_active' => true,
                    'entities_id' => $this->entity]),
                $account(['platform' => 'kubernetes', 'source' => 'cluster-demo', 'connections_id' => 8,
                    'account' => 'monitoring/robot', 'kind' => 'service_account', 'entities_id' => $this->entity]),
                $account(['account' => 'demo-elsewhere', 'entities_id' => $this->other]),
            ],
            'accounts_total' => 5,
            'sources' => [
                ['platform' => 'portainer', 'connections_id' => 7, 'name' => 'portainer-demo',
                    'date' => date('Y-m-d H:i:s', strtotime('-1 day')), 'status' => 1, 'status_label' => 'OK'],
                ['platform' => 'kubernetes', 'connections_id' => 8, 'name' => 'cluster-demo',
                    'date' => date('Y-m-d H:i:s', strtotime('-30 days')), 'status' => 1, 'status_label' => 'OK'],
            ],
        ];
    }

    private function renderTab(AccessReview $campaign): string
    {
        ob_start();
        AccessReviewContainerAccount::displayTabContentForItem($campaign);

        return (string) ob_get_clean();
    }

    public function testWithoutTheDockerInventoryPluginNothingIsShown(): void
    {
        if (self::dockerUsable()) {
            $this->markTestSkipped('Le plugin Inventaire Docker est actif sur cette instance.');
        }
        $this->assertFalse(DockerInventoryEvidenceProvider::hasAccessReview());
        $this->assertNull(DockerInventoryEvidenceProvider::fetchAccessReview(10));
        $campaign = $this->campaign(true);
        $this->assertSame('', (new AccessReviewContainerAccount())->getTabNameForItem($campaign));
        $this->assertSame(0, AccessReviewContainerAccount::snapshot($campaign));
        $this->assertFalse(AccessReviewContainerAccount::tabData($campaign)['can_snapshot']);
    }

    public function testAccountsAreFrozenSuggestedAndDecided(): void
    {
        $draft = $this->campaign(false);
        $this->assertSame(0, AccessReviewContainerAccount::snapshot($draft, $this->fakeReview()), 'Draft.');

        $campaign = $this->campaign(true);
        $review = $this->fakeReview();
        $this->assertSame(4, AccessReviewContainerAccount::snapshot($campaign, $review), 'Campaign entity only.');
        $this->assertSame(0, AccessReviewContainerAccount::snapshot($campaign, $review), 'Copied once only.');

        // Une revue figée reste visible, même sans le plugin.
        $this->assertNotSame('', (new AccessReviewContainerAccount())->getTabNameForItem($campaign));

        $data = AccessReviewContainerAccount::tabData($campaign);
        $lines = [];
        foreach ($data['lines'] as $line) {
            $lines[$line['account']] = $line;
        }
        $this->assertArrayNotHasKey('demo-elsewhere', $lines);
        $this->assertSame('remove', $lines['demo-leaver']['suggestion_code']);
        $this->assertTrue($lines['demo-leaver']['user_inactive']);
        $this->assertSame('examine', $lines['demo-admin']['suggestion_code']);
        $this->assertSame('keep', $lines['demo-ops']['suggestion_code']);
        $this->assertSame('keep', $lines['monitoring/robot']['suggestion_code']);
        $this->assertTrue($data['has_stale'], 'The cluster was read 30 days before the launch.');
        $this->assertCount(2, $data['sources']);

        $html = $this->renderTab($campaign);
        $this->assertStringContainsString('id="grc-arcont-stale"', $html);
        $this->assertStringContainsString('demo-admin', $html);
        $this->assertStringContainsString('/plugins/dockerinventory/front/portaineraccess.php', $html);

        $actor = (int) \Session::getLoginUserID();
        $leaver = $lines['demo-leaver']['id'];
        $this->assertNotSame('', AccessReviewContainerAccount::decide($leaver, 'keep', '', $actor), 'Justify.');
        $this->assertNotSame('', AccessReviewContainerAccount::decide($leaver, 'modify', 'x', $actor));
        $this->assertSame('', AccessReviewContainerAccount::decide($leaver, 'remove', '', $actor));
        $admin = $lines['demo-admin']['id'];
        $this->assertSame('', AccessReviewContainerAccount::decide($admin, 'keep', 'Named admin', $actor));
        $data = AccessReviewContainerAccount::tabData($campaign);
        $this->assertSame([2, 2], [$data['pending'], $data['decided']]);

        // Preuve des mesures A.5.18 et A.8.2.
        $this->assertNull(AccessReviewContainerAccount::evidence('A.8.5'));
        $evidence = AccessReviewContainerAccount::evidence('A.5.18');
        $this->assertNotNull($evidence);
        $this->assertSame(
            [4, 2, 1, 1],
            [$evidence['accounts'], $evidence['pending'], $evidence['removed'], $evidence['stale']]
        );
        $this->assertContains(ContainerAccessReviewFeature::class, FeatureRegistry::implementing(
            \GlpiPlugin\Grcmanager\Feature\ControlEvidenceProvider::class
        ));

        $campaignId = $campaign->getID();
        $campaign->delete(['id' => $campaignId], true);
        $this->assertSame(0, countElementsInTable(AccessReviewContainerTables::LINES, [
            'plugin_grcmanager_accessreviews_id' => $campaignId,
        ]));
    }
}
