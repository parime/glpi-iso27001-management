<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

use Config;
use CronTask;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Config\Block\RegulatoryWatchBlock;
use GlpiPlugin\Grcmanager\Feature\RegulatoryWatchFeature;
use GlpiPlugin\Grcmanager\Install\RegulatoryWatchTables;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryChangeTask;
use GlpiPlugin\Grcmanager\RegulatoryFeedItem;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryChangeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryWatchConfig;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Glpi\Application\View\TemplateRenderer;
use Log;

/**
 * Issue #1869 : veille réglementaire (mesure A.5.31, exigence 4.2). Qualification et clôture par une
 * personne seulement, actions, obligations citées sans changement de leur statut, sources publiques
 * désactivées par défaut et triées à la main, preuve, « Mon espace », revue de direction et droits.
 */
final class RegulatoryWatchTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactiveprofile'][SectionRights::REGULATION] = ALLSTANDARDRIGHT;
        $_SESSION['glpiactiveprofile'][SectionRights::ORGANISATION] = ALLSTANDARDRIGHT;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function newChange(array $input = []): RegulatoryChange
    {
        $item = new RegulatoryChange();
        $id = (int) $item->add($input + [
            'name' => 'Acte fictif 1869 ' . mt_rand(), 'entities_id' => 0, 'users_id' => (int) $_SESSION['glpiID'],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function newObligation(): int
    {
        $id = (int) (new ComplianceObligation())->add([
            'title' => 'Obligation fictive 1869 ' . mt_rand(), 'entities_id' => 0, 'compliance_status' => 'compliant',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function feed(string $title, string $link): callable
    {
        return static function (string $url, ?string &$error) use ($title, $link): string {
            return '<?xml version="1.0"?><rss version="2.0"><channel><item><title>' . $title . '</title><link>'
                . $link . '</link><description>Extrait fictif</description>'
                . '<pubDate>Mon, 28 Dec 2026 00:00:00 +0100</pubDate></item></channel></rss>';
        };
    }

    public function testFullLifecycle(): void
    {
        $obligationId = $this->newObligation();
        // Un état et une qualification forgés à la création sont ignorés.
        $change = $this->newChange([
            'status' => Rules::STATUS_CLOSED, 'users_id_qualification' => 99, 'origin' => 'forge',
            '_obligations' => [$obligationId, 999999999], 'frameworks' => ['inconnu'],
        ]);
        $id = (int) $change->getID();
        $this->assertSame(Rules::STATUS_TO_QUALIFY, $change->fields['status']);
        $this->assertSame(0, (int) $change->fields['users_id_qualification']);
        $this->assertSame(Rules::ORIGIN_MANUAL, $change->fields['origin']);
        $this->assertSame('[]', $change->fields['frameworks']);
        $this->assertSame(
            Rules::qualifyBy(date('Y-m-d'), RegulatoryWatchConfig::delay()),
            $change->fields['date_qualify_by']
        );
        $this->assertSame([$obligationId], array_keys(RegulatoryChange::obligations($id)));

        // « Mon espace » du responsable, puis la fiche ne change pas l'état.
        $mine = static fn (string $source): array => array_column(array_filter(
            MySpaceProvider::items((int) $_SESSION['glpiID'], date('Y-m-d')),
            static fn (array $item): bool => $item['source'] === $source
        ), 'id');
        $this->assertContains($id, $mine('regulatory_qualification'));
        $this->assertTrue($change->update(['id' => $id, 'status' => Rules::STATUS_APPLICABLE, 'deciding' => true]));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_TO_QUALIFY, $change->fields['status']);

        // Pas d'action ni de clôture avant la qualification, pas de qualification sans analyse.
        $this->assertFalse((new RegulatoryChangeTask())->add([RegulatoryChangeTask::FK => $id, 'area' => 'policy']));
        $this->assertFalse($change->close('x'));
        $this->assertFalse($change->qualify(true));
        $this->assertTrue($change->qualify(true, ['impact' => 'Delai de notification reduit']));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_APPLICABLE, $change->fields['status']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $change->fields['users_id_qualification']);
        $this->assertNotEmpty($change->fields['date_qualification']);
        $this->assertFalse($change->update(['id' => $id, 'impact' => '']));

        // Actions : une pour l'obligation liée, une par domaine, jamais en double, choix inconnu ignoré.
        $choices = ['obligation:' . $obligationId, 'policy', 'policy', 'x', 'obligation:999999999'];
        $this->assertSame(2, RegulatoryChangeTask::createFor($change, $choices));
        $this->assertSame(0, RegulatoryChangeTask::createFor($change, $choices));
        [$first, $second] = RegulatoryChangeTask::forChange($id);
        $this->assertSame($obligationId, (int) $first[RegulatoryChange::OBLIGATION_FK]);
        $this->assertFalse($change->close(''));
        $this->assertFalse($change->qualify(false, ['reason' => 'x']));

        $task = new RegulatoryChangeTask();
        $firstId = (int) $first['id'];
        $this->assertTrue($task->update(['id' => $firstId, 'users_id' => (int) $_SESSION['glpiID']]));
        $this->assertContains($firstId, $mine('regulatory_action'));
        $this->assertTrue($task->update(['id' => $firstId, 'status' => Rules::TASK_DONE]));
        $this->assertNotContains($firstId, $mine('regulatory_action'));
        $this->assertFalse($task->update(['id' => (int) $second['id'], 'status' => Rules::TASK_JUSTIFIED]));
        $this->assertTrue($task->update([
            'id' => (int) $second['id'], 'status' => Rules::TASK_JUSTIFIED, 'justification' => 'Deja a jour',
        ]));

        // L'obligation garde son statut.
        $obligation = new ComplianceObligation();
        $this->assertTrue($obligation->getFromDB($obligationId));
        $this->assertSame('compliant', $obligation->fields['compliance_status']);

        $this->assertTrue($change->close(''));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_CLOSED, $change->fields['status']);
        $this->assertFalse($task->update(['id' => $firstId, 'status' => Rules::TASK_OPEN]));
        $this->assertFalse($change->qualify(false, ['reason' => 'x']));
        $this->assertTrue($change->reopen());
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_APPLICABLE, $change->fields['status']);
        $this->assertGreaterThan(0, countElementsInTable(Log::getTable(), [
            'itemtype' => RegulatoryChange::class, 'items_id' => $id, 'itemtype_link' => RegulatoryChangeTask::class,
        ]));

        // Obligation supprimée : plus citée ; évolution purgée : ses actions partent avec elle.
        $this->assertTrue($obligation->delete(['id' => $obligationId], true));
        $this->assertSame([], RegulatoryChange::obligations($id));
        $this->assertSame(0, (int) RegulatoryChangeTask::forChange($id)[0][RegulatoryChange::OBLIGATION_FK]);
        $this->assertTrue($change->delete(['id' => $id], true));
        $this->assertSame([], RegulatoryChangeTask::forChange($id));
    }

    public function testNotApplicableNeedsAReasonAndLinksAreChecked(): void
    {
        $change = $this->newChange();
        $this->assertFalse($change->qualify(false));
        $this->assertTrue($change->qualify(false, ['reason' => 'Hors du secteur vise']));
        $this->assertTrue($change->getFromDB((int) $change->getID()));
        $this->assertSame(Rules::STATUS_NOT_APPLICABLE, $change->fields['status']);

        $this->assertFalse((new RegulatoryChange())->add(['name' => 'Lien', 'url' => 'javascript:alert(1)']));
        $this->assertFalse((new RegulatoryChange())->add(['name' => ' ', 'entities_id' => 0]));
        // Sans le droit sur les obligations, une obligation liée n'est ni montrée ni retirée.
        $obligationId = $this->newObligation();
        $linked = $this->newChange(['_obligations' => [$obligationId]]);
        $id = (int) $linked->getID();
        $_SESSION['glpiactiveprofile'][SectionRights::ORGANISATION] = 0;
        $this->assertSame([], RegulatoryChange::obligations($id));
        $this->assertTrue($linked->update(['id' => $id, '_obligations' => []]));
        $_SESSION['glpiactiveprofile'][SectionRights::ORGANISATION] = ALLSTANDARDRIGHT;
        $this->assertSame([$obligationId], array_keys(RegulatoryChange::obligations($id)));
        $this->assertTrue($linked->update(['id' => $id, '_obligations' => '']));
        $this->assertSame([], RegulatoryChange::obligations($id));
    }

    public function testNoSourceIsReadByDefaultAndSortingIsManual(): void
    {
        Config::deleteConfigurationValues(RegulatoryWatchConfig::CONTEXT, [
            RegulatoryWatchConfig::SOURCES, RegulatoryWatchConfig::KEYWORDS, RegulatoryWatchConfig::STATE,
        ]);
        $this->assertSame([], RegulatoryWatchConfig::sources());
        $this->assertSame(0, RegulatoryFeedItem::cronRegulatoryfeed(new CronTask()));
        $this->assertSame([], RegulatoryWatchConfig::state());
        $this->assertTrue((new CronTask())->getFromDBbyName(RegulatoryFeedItem::class, RegulatoryFeedItem::CRON_NAME));

        RegulatoryWatchConfig::save(9999, ['cnil', 'https://exemple.test'], "cyber\nab");
        $this->assertSame(['cnil'], RegulatoryWatchConfig::sources());
        $this->assertSame(['cyber'], RegulatoryWatchConfig::keywords());
        $this->assertSame(RegulatoryWatchConfig::MAX_DELAY, RegulatoryWatchConfig::delay());

        $before = countElementsInTable(RegulatoryChange::getTable());
        $link = 'https://www.cnil.fr/fr/fictif-1869-' . mt_rand();
        $fetch = $this->feed('Recommandation fictive', $link);
        $this->assertSame(1, RegulatoryFeedItem::readSource('cnil', $fetch));
        $this->assertSame(0, RegulatoryFeedItem::readSource('cnil', $fetch), 'Relire ne crée pas de doublon.');
        $this->assertTrue(RegulatoryWatchConfig::state()['cnil']['ok']);
        $this->assertSame($before, countElementsInTable(RegulatoryChange::getTable()));

        $item = new RegulatoryFeedItem();
        $this->assertTrue($item->getFromDBByCrit(['link' => $link]));
        $this->assertTrue($item->dismiss(true));
        $this->assertSame(0, RegulatoryFeedItem::readSource('cnil', $fetch));
        $this->assertTrue($item->getFromDB((int) $item->getID()));
        $this->assertSame(RegulatoryFeedItem::STATUS_DISMISSED, $item->fields['status'], 'Relire ne reprend rien.');
        $this->assertTrue($item->dismiss(false));

        ob_start();
        RegulatoryFeedItem::showInbox();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-regulatory-feed', $html);
        $this->assertStringContainsString($link, $html);

        $changeId = $item->follow();
        $change = new RegulatoryChange();
        $this->assertTrue($change->getFromDB($changeId));
        $this->assertSame(Rules::STATUS_TO_QUALIFY, $change->fields['status']);
        $this->assertSame('cnil', $change->fields['origin']);
        $this->assertSame($link, $change->fields['url']);
        $this->assertEmpty($change->fields['summary'], 'Le résumé du flux n\'est pas recopié.');
        $this->assertSame($changeId, $item->follow(), 'Suivre deux fois mène à la même évolution.');
        $this->assertFalse($item->dismiss(true));

        // Une lecture en échec est notée, sans rien changer.
        $blocked = static fn (string $url, ?string &$error): string => '<html>';
        $this->assertSame(0, RegulatoryFeedItem::readSource('cnil', $blocked));
        $this->assertFalse(RegulatoryWatchConfig::state()['cnil']['ok']);
        $this->assertSame(0, RegulatoryFeedItem::readSource('inconnue'));
    }

    public function testOldUnfollowedPublicationsLeaveTheList(): void
    {
        global $DB;

        foreach (['new' => 1, 'dismissed' => 2, 'followed' => 3] as $status => $n) {
            $DB->insert(RegulatoryFeedItem::getTable(), [
                'source' => 'cnil', 'hash' => hash('sha256', 'purge1869' . $n), 'name' => 'x', 'status' => $status,
                'last_seen' => '2020-01-01',
            ]);
        }
        RegulatoryFeedItem::purgeOld(date('Y-m-d'));
        $this->assertSame(1, countElementsInTable(RegulatoryFeedItem::getTable(), ['last_seen' => '2020-01-01']));
    }

    public function testScreensRender(): void
    {
        $obligationId = $this->newObligation();
        $change = $this->newChange([
            '_obligations' => [$obligationId], 'frameworks' => array_slice(FrameworkConfig::enabled(), 0, 1),
            'url' => 'https://eur-lex.europa.eu/fictif',
        ]);
        $id = (int) $change->getID();
        $render = static function (callable $show): string {
            ob_start();
            $show();

            return (string) ob_get_clean();
        };
        $html = $render(fn () => $change->showForm($id));
        $this->assertStringContainsString('name="qualify"', $html);
        $this->assertStringContainsString('https://eur-lex.europa.eu/fictif', $html);
        $this->assertStringContainsString('_obligations[]', $html);
        $this->assertStringNotContainsString('name="close_change"', $html);

        $change->qualify(true, ['impact' => 'x']);
        $change->getFromDB($id);
        $this->assertStringContainsString('name="close_change"', $render(fn () => $change->showForm($id)));
        $this->assertNotSame('', (new RegulatoryChangeTask())->getTabNameForItem($change));
        $tab = $render(fn () => RegulatoryChangeTask::displayTabContentForItem($change));
        $this->assertStringContainsString('value="obligation:' . $obligationId . '"', $tab);
        RegulatoryChangeTask::createFor($change, ['obligation:' . $obligationId]);
        $tab = $render(fn () => RegulatoryChangeTask::displayTabContentForItem($change));
        $this->assertStringContainsString('name="update"', $tab);
        $this->assertStringContainsString(ComplianceObligation::getFormURLWithID($obligationId), $tab);

        $obligation = new ComplianceObligation();
        $obligation->getFromDB($obligationId);
        $this->assertNotSame('', (new RegulatoryChange())->getTabNameForItem($obligation));
        $this->assertStringContainsString(
            RegulatoryChange::getFormURLWithID($id),
            $render(fn () => RegulatoryChange::displayTabContentForItem($obligation))
        );
        $new = $render(fn () => (new RegulatoryChange())->showForm(0, [
            RegulatoryChange::OBLIGATION_FK => $obligationId,
        ]));
        $this->assertMatchesRegularExpression('/value=.' . $obligationId . '.\s+selected/', $new);
        $this->assertStringContainsString('grc-regulatory-watch', $render(RegulatoryChange::showOverview(...)));

        $block = TemplateRenderer::getInstance()->render(
            RegulatoryWatchBlock::template(),
            RegulatoryWatchBlock::data() + [
                'csrf_token' => 'x', 'can_edit_config' => true, 'can_edit_sensitive' => true,
            ]
        );
        $this->assertStringContainsString('name="save_regulatory_watch"', $block);
        $this->assertStringNotContainsString('regulatorychange.php', $block);
    }

    public function testEvidenceReviewMenuAndRights(): void
    {
        $change = $this->newChange();
        $this->assertArrayHasKey(RegulatoryChange::class, Sections::pages(Referentials::class));
        foreach (RegulatoryChange::EVIDENCE_CODES as $code) {
            $evidence = RegulatoryWatchFeature::controlEvidence($code);
            $this->assertNotNull($evidence);
            $this->assertGreaterThanOrEqual(1, $evidence['total']);
            $this->assertStringContainsString('grc-regulatory-evidence', TemplateRenderer::getInstance()->render(
                RegulatoryWatchFeature::controlEvidenceTemplate(),
                ['evidence' => $evidence]
            ));
        }
        $this->assertNull(RegulatoryWatchFeature::controlEvidence('A.5.32'));
        $this->assertSame(
            array_keys(ManagementReviewDossierRules::SECTIONS),
            array_keys(ManagementReviewDossier::getSectionLabels())
        );
        $section = RegulatoryChange::managementReviewSummary(date('Y-m-d', strtotime('-1 month')), date('Y-m-d'));
        $this->assertNotNull($section);
        $this->assertContains($change->fields['name'], array_column($section['changes'], 'name'));
        $this->assertGreaterThanOrEqual(1, RegulatoryChange::toQualifyCard()['number']);
        $this->assertNotSame([], RegulatoryWatchFeature::dashboardCards());

        $_SESSION['glpiactiveprofile'][SectionRights::REGULATION] = 0;
        $this->assertFalse(RegulatoryChange::canView());
        $this->assertSame([], RegulatoryChange::rows());
        $this->assertSame(0, RegulatoryChange::toQualifyCard()['number']);
        $this->assertSame([], RegulatoryWatchFeature::dashboardCards());
        $this->assertNull(RegulatoryWatchFeature::controlEvidence('A.5.31'));
        $this->assertNull(RegulatoryChange::managementReviewSummary('2026-01-01', '2026-12-31'));
        $this->assertFalse(ManagementReviewDossier::canReadPart('regulatory_watch'));
        $this->assertFalse(RegulatoryChangeTask::displayTabContentForItem($change));
        ob_start();
        RegulatoryFeedItem::showInbox();
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testAnotherEntityIsNeverRead(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit 1869 ' . bin2hex(random_bytes(3)));
        $change = $this->newChange(['entities_id' => 0, 'is_recursive' => 0]);
        $_SESSION['glpiactiveentities'] = [$entity => $entity];
        $_SESSION['glpiactiveentities_string'] = "'" . $entity . "'";
        $_SESSION['glpiactive_entity'] = $entity;
        $ids = array_map(static fn (array $row): int => (int) $row['id'], RegulatoryChange::rows());
        $this->assertNotContains((int) $change->getID(), $ids);
        $this->assertFalse((bool) $change->can((int) $change->getID(), READ));
        $this->assertFalse(RegulatoryChangeTask::displayTabContentForItem($change));
    }

    public function testTheTablesAreReplayable(): void
    {
        global $DB;

        RegulatoryWatchTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        RegulatoryWatchTables::migrate(new \Migration('1.0.0'));
        foreach (
            [
                RegulatoryWatchTables::CHANGES, RegulatoryWatchTables::OBLIGATIONS, RegulatoryWatchTables::TASKS,
                RegulatoryWatchTables::FEED_ITEMS,
            ] as $table
        ) {
            $this->assertTrue($DB->tableExists($table));
        }
        $this->assertContains(RegulatoryChange::class, RegulatoryWatchTables::pluginClasses());
    }
}
