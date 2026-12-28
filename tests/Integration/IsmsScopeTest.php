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

use Config;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\IsmsScopeTables;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\IsmsScopeVersion;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use Location;
use Profile_User;
use Supplier;

/**
 * Issue #1863 : périmètre du SMSI (exigence 4.3) sur des données fictives : déclaration, éléments,
 * cloisonnement par entité, approbation par la direction, historique, PDF, cohérence et preuve.
 * Aucun libellé traduit n'est comparé (CI en anglais, instance de développement en français).
 */
final class IsmsScopeTest extends GrcmanagerIntegrationTestCase
{
    private function member(string $firstname): int
    {
        $id = $this->createTestUser($firstname, 'Exemple');
        (new Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1]);

        return $id;
    }

    public function testTablesAndCatalogue(): void
    {
        global $DB;

        $tables = [
            IsmsScopeTables::SCOPES, IsmsScopeTables::ITEMS, IsmsScopeTables::VERSIONS, IsmsScopeTables::APPROVERS,
        ];
        foreach ($tables as $table) {
            $this->assertTrue($DB->tableExists($table), $table);
        }
        $this->assertSame(IsmsScope::class, IsmsClauseCatalog::SUBCLAUSES['4.3']['module']);
        $this->assertTrue(IsmsScope::canView());
        $this->assertNotNull(IsmsRequirement::getLinkedModule('4.3'));
        // Repliée avec les exigences : la rubrique garde 7 onglets au plus.
        $this->assertSectionBarFits();
    }

    public function testRightsFollowTheSectionAndTheIsmsStandard(): void
    {
        $saved = $_SESSION['glpiactiveprofile'];
        try {
            $_SESSION['glpiactiveprofile'] = [
                'interface' => 'central', SectionRights::ORGANISATION => READ, StandardRights::ISO27001 => READ,
            ];
            $this->assertTrue(IsmsScope::canView());
            $this->assertFalse(IsmsScope::canUpdate());
            $_SESSION['glpiactiveprofile'] = [
                'interface'                 => 'central',
                SectionRights::ORGANISATION => ALLSTANDARDRIGHT,
                StandardRights::ISO27001    => 0,
            ];
            $this->assertFalse(IsmsScope::canView());
            $this->assertFalse(IsmsScope::canUpdate());
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testItemsAreCheckedAndKeptInTheirEntity(): void
    {
        $location = (int) (new Location())->add(['name' => 'PHPUnit siège Exemple', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $location);

        $this->assertTrue(IsmsScope::addItem([
            'kind' => 'included', 'itemtype' => 'Location', 'items_id' => $location,
        ]));
        // Exclusion sans motif, interface sans nature, type refusé.
        $this->assertFalse(IsmsScope::addItem(['kind' => 'excluded', 'label' => 'PHPUnit filiale']));
        $this->assertFalse(IsmsScope::addItem(['kind' => 'interface', 'label' => 'PHPUnit hébergeur']));
        $this->assertFalse(IsmsScope::addItem(['kind' => 'included', 'itemtype' => 'User', 'items_id' => 2]));
        // Objet inexistant : jamais enregistré comme lien.
        $this->assertFalse(IsmsScope::addItem([
            'kind' => 'included', 'itemtype' => 'Location', 'items_id' => 999999999,
        ]));

        $items = IsmsScope::items();
        $this->assertCount(1, $items);
        $this->assertSame('PHPUnit siège Exemple', $items[0]['name']);
        $this->assertNotSame('', $items[0]['url']);

        // Une autre entité ne voit pas ces éléments et ne peut pas les retirer.
        $other = $this->createTestEntity(0, 'PHPUnit entité B 1863');
        $_SESSION['glpiactive_entity'] = $other;
        try {
            $this->assertSame([], IsmsScope::items());
            $this->assertFalse(IsmsScope::removeItem($items[0]['id']));
        } finally {
            $_SESSION['glpiactive_entity'] = 0;
        }
        $this->assertTrue(IsmsScope::removeItem($items[0]['id']));
        $this->assertSame([], IsmsScope::items());
    }

    public function testApprovalHistoryPdfAndReview(): void
    {
        global $DB;

        $director = $this->member('Diane');
        // Rien à approuver tant que la déclaration et un élément inclus manquent.
        $this->assertSame(0, IsmsScopeVersion::requestApproval([$director], 'Première version', '', null));

        $this->assertTrue(IsmsScope::saveStatement([
            'statement'      => 'PHPUnit le SMSI couvre les services en ligne Exemple',
            'boundaries_org' => 'PHPUnit DSI Exemple',
        ]));
        $this->assertTrue(IsmsScope::addItem(['kind' => 'included', 'label' => 'PHPUnit service en ligne Exemple']));
        $this->assertTrue(IsmsScope::addItem([
            'kind' => 'excluded', 'label' => 'PHPUnit agence Exemple', 'justification' => 'PHPUnit aucun traitement',
        ]));
        $this->assertSame([], IsmsScopeVersion::status()['missing']);

        $this->assertSame(0, IsmsScopeVersion::requestApproval([], 'Première version', '', null));
        $this->assertSame(0, IsmsScopeVersion::requestApproval([$director], ' ', '', null));
        // Auto-approbation refusée.
        $this->assertSame(0, IsmsScopeVersion::requestApproval([2], 'Première version', '', null));

        $first = IsmsScopeVersion::requestApproval([$director], 'PHPUnit première version', '', '2000-01-01');
        $this->assertGreaterThan(0, $first);
        $version = new IsmsScopeVersion();
        $this->assertTrue($version->getFromDB($first));
        $this->assertSame(Approval::VERSION_PENDING, $version->fields['status']);
        $this->assertSame(64, strlen((string) $version->fields['fingerprint']));
        // Date passée refusée : prochaine revue à la fréquence réglée.
        $this->assertGreaterThan(date('Y-m-d'), (string) $version->fields['date_next_review']);
        $this->assertCount(1, IsmsScopeVersion::pendingForUser($director));
        $sources = array_column(MySpaceProvider::items($director, date('Y-m-d')), 'source');
        $this->assertContains('isms_scope_approval', $sources);

        $this->assertFalse(IsmsScopeVersion::answer($first, 2, true, ''), 'Pas approbateur.');
        $this->assertTrue(IsmsScopeVersion::answer($first, $director, true, 'PHPUnit validé'));
        $this->assertFalse(IsmsScopeVersion::answer($first, $director, true, ''), 'Déjà répondu.');
        $status = IsmsScopeVersion::status();
        $this->assertSame('up_to_date', $status['state']);
        $this->assertSame(1, $status['approved']['version'] ?? null);
        $this->assertSame(0, $status['change_count']);

        // Le périmètre change : nouvelle approbation demandée, changements listés.
        $this->assertTrue(IsmsScope::addItem([
            'kind' => 'interface', 'label' => 'PHPUnit maison mère Exemple', 'nature' => 'PHPUnit annuaire commun',
        ]));
        $status = IsmsScopeVersion::status();
        $this->assertSame('changed', $status['state']);
        $this->assertSame(1, $status['change_count']);

        $second = IsmsScopeVersion::requestApproval([$director], 'PHPUnit nouvelle interface', '', null);
        $this->assertTrue(IsmsScopeVersion::answer($second, $director, false, 'PHPUnit à préciser'));
        $this->assertSame($first, (int) IsmsScopeVersion::latest(Approval::VERSION_APPROVED)['id']);
        $history = IsmsScopeVersion::history();
        $this->assertCount(2, $history);
        $this->assertSame(Approval::VERSION_REJECTED, $history[0]['status']);
        $this->assertSame(1, $history[0]['since']);
        $this->assertSame(1, $history[0]['change_count']);

        // PDF figé : rendu depuis la copie, sans l'élément ajouté ensuite.
        $html = IsmsScopeVersion::renderPdf($version->fields);
        $this->assertStringContainsString('PHPUnit service en ligne Exemple', $html);
        $this->assertStringContainsString('PHPUnit aucun traitement', $html);
        $this->assertStringNotContainsString('PHPUnit maison mère Exemple', $html);
        $this->assertStringContainsString((string) $version->fields['fingerprint'], $html);
        $this->assertStringContainsString('PHPUnit maison mère Exemple', IsmsScopeVersion::renderDraftPdf());
        $this->assertTrue(IsmsScopeVersion::canReadVersion($version->fields, 2));

        // Revue dépassée : rappel à l'auteur de la version approuvée.
        $DB->update(IsmsScopeTables::VERSIONS, ['date_next_review' => '2001-01-01'], ['id' => $first]);
        $this->assertSame('overdue', IsmsScopeVersion::status()['review_state']);
        $this->assertCount(1, IsmsScopeVersion::reviewsDueFor(2, date('Y-m-d')));
        $this->assertSame([], IsmsScopeVersion::reviewsDueFor($director, date('Y-m-d')));

        // Preuve sur l'exigence 4.3 seulement.
        $this->assertNotNull(IsmsScope::clauseEvidence('4.3'));
        $this->assertNull(IsmsScope::clauseEvidence('4.2'));
        $evidence = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            '@grcmanager/_isms_scope_evidence.html.twig',
            ['evidence' => IsmsScope::clauseEvidence('4.3')]
        );
        $this->assertStringContainsString('id="grc-isms-scope-evidence"', $evidence);
        $this->assertStringContainsString('data-review="overdue"', $evidence);
        $this->assertNotSame([], array_filter(
            FeatureRegistry::controlEvidence('4.3'),
            static fn (array $box): bool => $box['template'] === '@grcmanager/_isms_scope_evidence.html.twig'
        ));
    }

    public function testConsistencyFlagsCriticalSuppliersMissingFromInterfaces(): void
    {
        $supplier = (int) (new Supplier())->add(['name' => 'PHPUnit hébergeur critique Exemple', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $supplier);
        $risk = (int) (new SupplierRisk())->add([
            'suppliers_id' => $supplier, 'title' => 'PHPUnit risque fournisseur 1863',
            'probability' => 'certain', 'impact' => 'critical',
        ]);
        $this->assertGreaterThan(0, $risk);
        $level = (string) (new SupplierRisk())->find(['id' => $risk])[$risk]['risk_level'];
        if (!in_array($level, ['high', 'critical'], true)) {
            $this->markTestSkipped('Niveau calculé inattendu : ' . $level);
        }

        $names = array_column(IsmsScope::consistency(IsmsScope::currentSnapshot()), 'name');
        $this->assertContains('PHPUnit hébergeur critique Exemple', $names);

        $this->assertTrue(IsmsScope::addItem([
            'kind'   => 'interface', 'itemtype' => 'Supplier', 'items_id' => $supplier,
            'nature' => 'PHPUnit hébergement',
        ]));
        $names = array_column(IsmsScope::consistency(IsmsScope::currentSnapshot()), 'name');
        $this->assertNotContains('PHPUnit hébergeur critique Exemple', $names);
        $ids = Rules::objectIds(IsmsScope::currentSnapshot(), Rules::KIND_INTERFACE, 'Supplier');
        $this->assertSame([$supplier], $ids);
    }

    public function testSettingsAreBounded(): void
    {
        IsmsScope::saveConfig('99', ['3', 'x', '0', 3]);
        $this->assertSame(Rules::MAX_REVIEW_MONTHS, IsmsScope::reviewMonths());
        $this->assertSame([3], IsmsScope::defaultApprovers());
        IsmsScope::saveConfig(12, []);
        $this->assertSame(12, IsmsScope::reviewMonths());
    }

    /**
     * Barre de la rubrique, page principale comprise, avec le centre de confiance et les alertes
     * internes activés : 7 onglets au plus.
     */
    private function assertSectionBarFits(): void
    {
        $keys = [TrustCenter::ENABLED_KEY, WhistleblowChannel::ENABLED_KEY];
        $saved = Config::getConfigurationValues(TrustCenter::CONFIG_CONTEXT, $keys) + array_fill_keys($keys, 0);
        try {
            Config::setConfigurationValues(TrustCenter::CONFIG_CONTEXT, array_fill_keys($keys, 1));
            Sections::reset();
            $pages = Sections::pages(ContextItem::class);
            $this->assertTrue($pages[TrustCenter::class]['active']);
            $this->assertTrue($pages[WhistleblowReport::class]['active']);
            $this->assertLessThanOrEqual(Sections::MAX_PAGES, Sections::tabCount(ContextItem::class) + 1);
        } finally {
            Config::setConfigurationValues(TrustCenter::CONFIG_CONTEXT, $saved);
            Sections::reset();
        }
    }
}
