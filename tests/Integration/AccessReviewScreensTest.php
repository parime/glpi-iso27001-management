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
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic;

/**
 * Issue #1513 (couverture) : campagnes de revue des accès (mesure A.5.18). Saisie contrôlée (nom
 * obligatoire, fréquence connue, statut jamais pris du formulaire), campagne suivante calculée
 * d'après la fréquence, onglet de la mesure limité aux entités de la session et au droit de
 * lecture, purge des comptes figés. Aucune assertion sur un libellé traduit.
 */
final class AccessReviewScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        parent::tearDown();
    }

    private function campaign(int $entityId, array $input = []): AccessReview
    {
        $campaign = new AccessReview();
        $id = (int) $campaign->add($input + [
            'name'        => 'PHPU-1513-AR-01',
            'entities_id' => $entityId,
            'frequency'   => 'quarterly',
            'date_start'  => '2026-01-10',
            'due_date'    => '2026-02-09',
        ]);
        $this->assertGreaterThan(0, $id);
        $campaign->getFromDB($id);

        return $campaign;
    }

    private function restrictTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testTheInputIsControlledAndTheStatusNeverComesFromTheForm(): void
    {
        $this->assertFalse((new AccessReview())->add(['name' => '  ', 'entities_id' => 0]), 'nom obligatoire');

        $campaign = $this->campaign(0, [
            'frequency' => 'weekly', 'status' => AccessReviewLogic::STATUS_CLOSED, 'date_start' => '',
            'due_date' => '',
        ]);
        $this->assertSame(AccessReviewLogic::STATUS_DRAFT, $campaign->fields['status']);
        $this->assertSame('annual', $campaign->fields['frequency'], 'fréquence inconnue : annuelle');
        $this->assertSame((int) \Session::getLoginUserID(), (int) $campaign->fields['users_id']);
        $this->assertSame(date('Y-m-d'), $campaign->fields['date_start']);
        $this->assertSame(date('Y-m-d', strtotime('+30 days')), $campaign->fields['due_date']);
        $this->assertNotSame('', (string) $campaign->fields['suggestion_rules']);

        $this->assertTrue($campaign->update([
            'id' => $campaign->getID(), 'status' => AccessReviewLogic::STATUS_CLOSED, 'frequency' => 'never',
            'documents_id' => 42, 'suggestion_rules' => '{"x":1}',
        ]));
        $campaign->getFromDB($campaign->getID());
        $this->assertSame(AccessReviewLogic::STATUS_DRAFT, $campaign->fields['status']);
        $this->assertSame('annual', $campaign->fields['frequency']);
        $this->assertSame(0, (int) $campaign->fields['documents_id']);
        $this->assertNotSame('{"x":1}', (string) $campaign->fields['suggestion_rules']);
    }

    public function testTheNextCampaignFollowsTheFrequencyAndKeepsTheLength(): void
    {
        $entityId = $this->createTestEntity(0, 'PHPU-1513-AR-NEXT');
        $campaign = $this->campaign($entityId, ['frequency' => 'semiannual']);

        $nextId = $campaign->prepareNext();
        $this->assertGreaterThan(0, $nextId);
        $next = AccessReview::getById($nextId);
        $this->assertSame('2026-07-10', $next->fields['date_start'], 'six mois plus tard');
        $this->assertSame('2026-08-09', $next->fields['due_date'], 'même durée (30 jours)');
        $this->assertSame($entityId, (int) $next->fields['entities_id']);
        $this->assertSame('semiannual', $next->fields['frequency']);
        $this->assertSame(AccessReviewLogic::STATUS_DRAFT, $next->fields['status']);
        $this->assertSame(
            (int) $campaign->fields['plugin_grcmanager_controls_id'],
            (int) $next->fields['plugin_grcmanager_controls_id']
        );
    }

    public function testTheControlTabOnlyListsCampaignsOfTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-AR-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-AR-SOUTH');
        $controlId = AccessReview::getDefaultControlId();
        if ($controlId === 0) {
            $this->markTestSkipped('A.5.18 control not seeded.');
        }
        $control = Control::getById($controlId);
        $this->campaign($north, ['name' => 'PHPU-1513-AR-N', 'plugin_grcmanager_controls_id' => $controlId]);
        $this->campaign($south, ['name' => 'PHPU-1513-AR-S', 'plugin_grcmanager_controls_id' => $controlId]);

        $render = static function () use ($control): string {
            ob_start();
            AccessReview::displayTabContentForItem($control);

            return (string) ob_get_clean();
        };
        $all = $render();
        $this->assertStringContainsString('PHPU-1513-AR-N', $all);
        $this->assertStringContainsString('PHPU-1513-AR-S', $all);
        $this->assertIsArray((new AccessReview())->getTabNameForItem($control));

        $this->restrictTo($south);
        $mine = $render();
        $this->assertStringContainsString('PHPU-1513-AR-S', $mine);
        $this->assertStringNotContainsString('PHPU-1513-AR-N', $mine);

        // Sans droit de lecture sur les revues d'accès : ni onglet, ni contenu.
        $_SESSION['glpiactiveprofile'][AccessReview::$rightname] = 0;
        $this->assertSame('', (new AccessReview())->getTabNameForItem($control));
        ob_start();
        $this->assertFalse(AccessReview::displayTabContentForItem($control));
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testTheCampaignScreensRenderAndThePurgeRemovesTheFrozenAccounts(): void
    {
        global $DB;

        $campaign = $this->campaign(0);
        $tabs = $campaign->defineTabs();
        $this->assertNotEmpty($tabs);
        $this->assertIsArray($campaign->getTabNameForItem($campaign));
        $this->assertSame('', $campaign->getTabNameForItem(new AccessReview()));

        ob_start();
        $this->assertTrue($campaign->showForm($campaign->getID()));
        $this->assertTrue(AccessReview::displayTabContentForItem($campaign));
        (new AccessReview())->showForm(0);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-AR-01', $html);

        // Valeurs de recherche : code interne traduit, valeur inconnue restituée échappée.
        $this->assertSame(
            htmlescape(AccessReview::getStatuses()[AccessReviewLogic::STATUS_OPEN]),
            AccessReview::getSpecificValueToDisplay('status', AccessReviewLogic::STATUS_OPEN)
        );
        $this->assertSame('&lt;b&gt;', AccessReview::getSpecificValueToDisplay('frequency', ['frequency' => '<b>']));
        $select = AccessReview::getSpecificValueToSelect('frequency', 'f', 'quarterly');
        $this->assertStringContainsString('quarterly', $select);
        $this->assertStringContainsString(
            AccessReviewLogic::STATUS_CLOSED,
            AccessReview::getSpecificValueToSelect('status', 's', ['status' => AccessReviewLogic::STATUS_CLOSED])
        );
        $this->assertArrayHasKey(0, AccessReview::getControlChoices());
        $this->assertStringEndsWith('/front/accessreview.mine.php', AccessReview::getMineURL());
        $this->assertCount(4, AccessReview::getDecisionLabels());
        $this->assertCount(3, AccessReview::getSourceLabels());

        $DB->insert(AccessReview::LINES_TABLE, [
            'plugin_grcmanager_accessreviews_id' => $campaign->getID(),
            'users_id'                           => 2,
            'reviewers_id'                       => 2,
            'decision'                           => AccessReviewLogic::DECISION_PENDING,
        ]);
        $this->assertSame(1, countElementsInTable(AccessReview::LINES_TABLE, [
            'plugin_grcmanager_accessreviews_id' => $campaign->getID(),
        ]));
        $this->assertTrue($campaign->delete(['id' => $campaign->getID()], true));
        $this->assertSame(0, countElementsInTable(AccessReview::LINES_TABLE, [
            'plugin_grcmanager_accessreviews_id' => $campaign->getID(),
        ]), 'comptes figés purgés avec la campagne');
    }

    public function testTheCronCountsTheRemindedReviewers(): void
    {
        global $DB;

        $campaign = $this->campaign(0, ['due_date' => date('Y-m-d', strtotime('-20 days'))]);
        $DB->update(AccessReview::getTable(), ['status' => AccessReviewLogic::STATUS_OPEN], [
            'id' => $campaign->getID(),
        ]);
        $DB->insert(AccessReview::LINES_TABLE, [
            'plugin_grcmanager_accessreviews_id' => $campaign->getID(),
            'users_id'                           => 2,
            'reviewers_id'                       => 2,
            'decision'                           => AccessReviewLogic::DECISION_PENDING,
        ]);
        $this->assertContains(2, AccessReview::getPendingReviewerIds($campaign->getID()));
        $this->assertArrayHasKey('description', AccessReview::cronInfo('accessreviewreminder'));

        $task = new \CronTask();
        $this->assertSame(1, AccessReview::cronAccessreviewreminder($task));
        $this->assertSame(0, AccessReview::cronAccessreviewreminder($task), 'au plus une relance par semaine');
    }
}
