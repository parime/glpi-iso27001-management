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

use Computer;
use Document;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\GrundschutzCheck;
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\GrundschutzObjectItem;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties;
use Location;

/**
 * Issue #1873 : objets cibles d'IT-Grundschutz et vérification de leurs exigences. Catalogue entièrement
 * inventé ; assertions sur les données et les noms saisis, jamais sur des libellés traduits.
 */
final class GrundschutzObjectTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $framework = 0;

    private int $site = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        $_SESSION['glpiactive_entity'] = 0;
        $this->site = $this->createTestEntity(0, 'PHPUnit GS site');
        $this->other = $this->createTestEntity(0, 'PHPUnit GS other');
        // Un catalogue déjà activé dans la base d'essai fausserait les comptes.
        FrameworkConfig::save(array_values(array_filter(
            $this->frameworks,
            static fn (string $key): bool => !CustomFrameworkCatalog::isCustomKey($key)
        )));
        $this->framework = $this->import(0, self::rows());
        FrameworkConfig::setEnabled(CustomFrameworkCatalog::key($this->framework), true);
        $this->limitTo([$this->site]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        FrameworkConfig::reset();
        GrundschutzObject::resetFrameworks();
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    private static function rows(): array
    {
        $rows = [];
        foreach (
            [
                ['XX.1', 'XX Alpha', 'must', 'normal', ['Serveurs']],
                ['XX.2', 'XX Alpha', 'should', 'high', ['Serveurs', 'Postes']],
                ['YY.1', 'YY Beta', 'may', 'normal', ['Postes']],
                ['YY.2', 'YY Beta', 'must', 'normal', []],
            ] as $index => [$code, $module, $obligation, $level, $categories]
        ) {
            $rows[] = [
                'line' => $index + 1, 'code' => $code, 'theme' => 'Fictif', 'title' => 'PHPUnit <b>' . $code . '</b>',
                'description' => 'Texte <i>inventé</i> ' . $code, 'annex_a' => [], 'module' => $module,
                'obligation' => $obligation, 'security_level' => $level,
                'target_categories' => GrundschutzProperties::encode($categories),
            ];
        }

        return $rows;
    }

    /** @param list<array<string, mixed>> $rows */
    private function import(int $id, array $rows): int
    {
        return CustomFramework::import($id, ['name' => 'PHPUnit catalogue GS', 'version' => '1'], $rows)['id'];
    }

    /** @param list<int> $entities */
    private function limitTo(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    /** @param array<string, mixed> $input */
    private function object(string $name, array $input = []): GrundschutzObject
    {
        $object = new GrundschutzObject();
        $id = (int) $object->add($input + [
            'name' => $name, 'entities_id' => $this->site, 'categories' => ['', 'Serveurs'],
            GrundschutzObject::FRAMEWORK_FK => $this->framework,
        ]);
        $this->assertGreaterThan(0, $id, $name);
        $this->assertTrue($object->getFromDB($id));

        return $object;
    }

    /** @return array<string, int> code => identifiant de l'exigence */
    private function ids(): array
    {
        return array_map('intval', array_column(GrundschutzObject::requirements($this->framework), 'id', 'code'));
    }

    /** @return list<string> codes des exigences applicables */
    private static function codes(GrundschutzObject $object): array
    {
        return array_values(array_column($object->applicable(), 'code'));
    }

    /** @param array<string, mixed> $get */
    private function tabOf(string $class, GrundschutzObject $object, array $get = []): string
    {
        $saved = $_GET;
        $_GET = $get;
        ob_start();
        $class::displayTabContentForItem($object);
        $_GET = $saved;

        return (string) ob_get_clean();
    }

    public function testNothingExistsWithoutAnEnabledCatalog(): void
    {
        $id = (int) $this->object('PHPUnit serveur')->getID();
        $visible = static fn (): array => [
            GrundschutzObject::canView(), GrundschutzObject::canCreate(), (new GrundschutzObject())->can($id, READ),
            GrundschutzObject::overview()['objects'] !== [], GrundschutzObject::getMenuContent() !== false,
        ];
        $this->assertSame([true, true, true, true, true], $visible());
        FrameworkConfig::setEnabled(CustomFrameworkCatalog::key($this->framework), false);
        $this->assertSame([false, false, false, false, false], $visible());

        // Un référentiel activé qui ne vient pas du BSI n'ouvre pas la page.
        $plain = CustomFramework::import(0, ['name' => 'PHPUnit simple'], [[
            'line' => 1, 'code' => 'Z', 'theme' => '', 'title' => 'Z', 'description' => '', 'annex_a' => [],
        ]])['id'];
        FrameworkConfig::setEnabled(CustomFrameworkCatalog::key($plain), true);
        $this->assertFalse(GrundschutzObject::canView());
    }

    public function testModellingFollowsTheCatalog(): void
    {
        $object = $this->object('PHPUnit serveur', ['security_level' => 'bogus', 'modules' => ['inconnu']]);
        $this->assertSame(['["Serveurs"]', '', 'normal'], [
            (string) $object->fields['categories'], (string) $object->fields['modules'],
            $object->fields['security_level'],
        ]);
        $this->assertSame(['XX.1'], self::codes($object));
        $id = (int) $object->getID();
        $this->assertTrue($object->update([
            'id' => $id, 'security_level' => 'high', 'categories' => ['Serveurs', 'Postes', 'inconnue'],
            'covers_general' => '1', GrundschutzObject::FRAMEWORK_FK => 999999,
        ]));
        $object->getFromDB($id);
        $this->assertSame($this->framework, (int) $object->fields[GrundschutzObject::FRAMEWORK_FK]);
        $this->assertSame(['XX.1', 'XX.2', 'YY.1', 'YY.2'], self::codes($object));
        $this->assertTrue($object->update(['id' => $id, 'modules' => ['', 'YY Beta']]));
        $object->getFromDB($id);
        $this->assertSame(['YY.1', 'YY.2'], self::codes($object));

        // Nouvelle version du catalogue : une exigence retirée ne s'applique plus.
        $this->import($this->framework, array_slice(self::rows(), 0, 3));
        $this->assertSame(['YY.1'], self::codes($object));

        $base = ['name' => 'PHPUnit refus', 'entities_id' => $this->site];
        foreach ([[], ['categories' => ['inconnue']], [GrundschutzObject::FRAMEWORK_FK => 0]] as $input) {
            $this->assertFalse((new GrundschutzObject())->add($input + $base + [
                GrundschutzObject::FRAMEWORK_FK => $this->framework,
            ]));
        }
        $this->assertFalse($object->update(['id' => $id, 'categories' => [''], 'covers_general' => '0']));
    }

    public function testCheckIsSavedAndValidated(): void
    {
        $object = $this->object('PHPUnit serveur', ['categories' => ['Serveurs', 'Postes']]);
        ['XX.1' => $first, 'YY.1' => $second, 'YY.2' => $general] = $this->ids();
        $documentId = (int) (new Document())->add(['name' => 'PHPUnit preuve', 'entities_id' => $this->site]);
        $foreign = (int) (new Document())->add(['name' => 'PHPUnit preuve cachée', 'entities_id' => $this->other]);
        $save = static fn (array $ids, array $input): array => array_values(
            GrundschutzCheck::save($object, $ids, $input)
        );
        $this->assertSame([0, 'requirement'], $save([$general, 'x'], ['status' => 'compliant']));
        $this->assertSame([0, 'status'], $save([$first], ['status' => 'bogus']));
        $this->assertSame([0, 'status'], $save([$first], ['status' => 'compliant_plus']));
        $this->assertSame([0, 'justification'], $save([$first, $second], ['status' => 'not_applicable']));
        $this->assertSame([0, 'date'], $save([$first], ['date_due' => '2026-02-30']));
        $this->assertSame([0, 'document'], $save([$first], ['documents_id' => $foreign]));
        $this->assertSame([0, 'user'], $save([$first], ['users_id' => 99999999]));
        $this->assertSame([], GrundschutzCheck::rowsByObject([(int) $object->getID()]));

        $this->assertSame([1, ''], $save([$first], [
            'status' => 'non_compliant', 'comment' => 'PHPUnit motif', 'users_id' => '2', 'date_due' => '2020-01-31',
            'documents_id' => $documentId,
        ]));
        $this->assertSame([0, ''], $save([$first], ['status' => 'non_compliant']), 'Aucun changement.');
        // Un champ absent garde sa valeur ; la justification déjà saisie suffit pour écarter l'exigence.
        $this->assertSame([2, ''], $save([$first, $second, $general], ['date_due' => '2020-02-01']));
        $row = GrundschutzCheck::rowsByObject([(int) $object->getID()])[(int) $object->getID()][$first];
        $this->assertSame(
            ['non_compliant', 'PHPUnit motif', 2, '2020-02-01', $documentId],
            [$row['status'], $row['comment'], (int) $row['users_id'], $row['date_due'], (int) $row['documents_id']]
        );

        $overview = GrundschutzObject::overview();
        $this->assertSame(
            ['applicable' => 1, 'assessed' => 1, 'must_gaps' => 1, 'late' => 2, 'rate' => 0],
            $overview['total']
        );
        $this->assertSame(1, $overview['frameworks'][0]['uncovered']);
        $this->assertSame(0, GrundschutzObject::dashboardCard()['number']);
        $this->assertSame([1, ''], $save([$first], ['status' => 'compliant', 'date_due' => '']));
        $this->assertSame(100, GrundschutzObject::dashboardCard()['number']);
    }

    public function testHiddenEvidenceIsKeptAndNotNamed(): void
    {
        $object = $this->object('PHPUnit serveur');
        $first = $this->ids()['XX.1'];
        $this->limitTo([$this->site, $this->other]);
        $hidden = (int) (new Document())->add(['name' => 'PHPUnit preuve cachée', 'entities_id' => $this->other]);
        $this->assertSame(1, GrundschutzCheck::save($object, [$first], ['documents_id' => $hidden])['saved']);
        $this->limitTo([$this->site]);
        $this->assertSame(1, GrundschutzCheck::save($object, [$first], [
            'documents_id' => 0, 'comment' => 'x',
        ])['saved']);
        $row = GrundschutzCheck::rowsByObject([(int) $object->getID()])[(int) $object->getID()][$first];
        $this->assertSame($hidden, (int) $row['documents_id']);
        $html = $this->tabOf(GrundschutzCheck::class, $object, ['gs_requirement' => (string) $first]);
        $this->assertStringNotContainsString('PHPUnit preuve cachée', $html);
        $this->assertStringContainsString('grc-hidden-link', $html);
    }

    public function testFormPostsReturnToTheFilteredTab(): void
    {
        $object = $this->object('PHPUnit serveur', ['categories' => ['Serveurs', 'Postes']]);
        ['XX.1' => $first, 'YY.1' => $second] = $this->ids();
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $url = GrundschutzCheck::handle($object, [
            'save_checks' => '1', 'requirements' => [$first, $second], 'status' => 'partial', 'comment' => '',
            'date_due' => '', 'users_id' => '0', 'documents_id' => '0', 'gs_state' => 'gap', 'gs_obligation' => 'xx',
            'gs_page' => '2',
        ]);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(
            [(string) $object->getID(), GrundschutzCheck::class . '$1', 'gap', '2'],
            [$query['id'], $query['forcetab'], $query['gs_state'], $query['gs_page']]
        );
        $this->assertArrayNotHasKey('gs_obligation', $query);
        $this->assertCount(2, $object->gaps());
        $refused = GrundschutzCheck::handle($object, [
            'save_check' => '1', 'gs_requirement' => (string) $first, 'status' => 'not_applicable', 'comment' => ' ',
        ]);
        $this->assertStringContainsString('gs_requirement=' . $first, $refused);
        foreach ([['requirements' => []], ['requirements' => [$first]]] as $post) {
            GrundschutzCheck::handle($object, $post + ['save_checks' => '1', 'status' => '']);
        }
        $this->assertCount(2, $object->gaps());

        $data = GrundschutzCheck::data($object, ['gs_module' => 'YY Beta', 'gs_state' => 'gap']);
        $this->assertSame(['YY.1'], array_column($data['lines'], 'code'));
        $this->assertSame([], GrundschutzCheck::data($object, ['gs_state' => 'todo'])['lines']);
    }

    public function testObjectsOfOtherEntitiesStayHidden(): void
    {
        $this->object('PHPUnit visible');
        $this->limitTo([$this->site, $this->other]);
        $hidden = $this->object('PHPUnit caché', ['entities_id' => $this->other]);
        $first = $this->ids()['XX.1'];
        $this->assertSame(1, GrundschutzCheck::save($hidden, [$first], ['status' => 'partial'])['saved']);
        $this->limitTo([$this->site]);
        $this->assertSame(['PHPUnit visible'], array_column(GrundschutzObject::overview()['objects'], 'name'));
        $this->assertFalse($hidden->can((int) $hidden->getID(), READ));
        $this->assertSame(0, GrundschutzCheck::save($hidden, [$first], ['status' => 'compliant'])['saved']);
        $this->assertSame('', $this->tabOf(GrundschutzCheck::class, $hidden));
        $this->assertSame('', $this->tabOf(GrundschutzObject::class, $hidden));
        $this->assertSame(0, $hidden->proposeRisk());
    }

    public function testReadOnlyProfileSeesWithoutForms(): void
    {
        $object = $this->object('PHPUnit serveur', ['security_level' => 'high']);
        $first = $this->ids()['XX.1'];
        $this->assertStringContainsString('save_checks', $this->tabOf(GrundschutzCheck::class, $object));
        $_SESSION['glpiactiveprofile'][GrundschutzObject::RIGHTNAME] = READ;
        $html = $this->tabOf(GrundschutzCheck::class, $object, ['gs_requirement' => (string) $first]);
        $this->assertStringContainsString('XX.1', $html);
        $this->assertStringNotContainsString('save_check', $html);
        $this->assertStringNotContainsString('propose_risk', $this->tabOf(GrundschutzObject::class, $object));
        $this->assertSame(0, GrundschutzCheck::save($object, [$first], ['status' => 'compliant'])['saved']);
    }

    public function testItemsAndRisks(): void
    {
        $object = $this->object('PHPUnit serveur');
        $id = (int) $object->getID();
        $this->assertSame(0, $object->proposeRisk(), 'Ni écart, ni niveau élevé.');
        $items = [
            Computer::class        => ['name' => 'PHPUnit-SRV'],
            Location::class        => ['name' => 'PHPUnit salle'],
            BusinessProcess::class => ['name' => 'PHPUnit processus'],
        ];
        foreach ($items as $itemtype => $input) {
            $item = new $itemtype();
            $itemId = (int) $item->add($input + ['entities_id' => $this->site]);
            $this->assertGreaterThan(0, $itemId);
            $this->assertTrue(GrundschutzObjectItem::link($object, $itemtype, $itemId), $itemtype);
            $items[$itemtype] = $itemId;
        }
        $html = $this->tabOf(GrundschutzObjectItem::class, $object);
        foreach (['PHPUnit-SRV', 'PHPUnit salle', 'PHPUnit processus'] as $name) {
            $this->assertStringContainsString($name, $html);
        }
        foreach ($items as $itemtype => $itemId) {
            $this->assertTrue((new $itemtype())->delete(['id' => $itemId], true));
        }
        $this->assertSame(['items' => [], 'has_hidden' => false], GrundschutzObjectItem::itemsOf($id));

        $first = $this->ids()['XX.1'];
        GrundschutzCheck::save($object, [$first], ['status' => 'non_compliant']);
        $riskId = $object->proposeRisk();
        $this->assertGreaterThan(0, $riskId);
        $this->assertSame($riskId, $object->proposeRisk(), 'Le même risque est repris.');
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $this->assertStringContainsString('XX.1', (string) $risk->fields['description']);
        $this->assertStringContainsString(
            htmlescape(Risk::getFormURLWithID($riskId)),
            $this->tabOf(GrundschutzObject::class, $object)
        );

        $framework = new CustomFramework();
        $this->assertFalse($framework->delete(['id' => $this->framework], true), 'Référentiel encore utilisé.');
        $this->assertTrue($object->delete(['id' => $id], true));
        $this->assertSame([], GrundschutzCheck::rowsByObject([$id]));
        $this->assertSame([], Risk::getRisksLinkedToItem(GrundschutzObject::class, $id));
        $this->assertTrue($framework->delete(['id' => $this->framework], true));
    }

    public function testExportListsEveryRequirementWithItsSource(): void
    {
        $canary = '<b>gs-motif</b>';
        $framework = new CustomFramework();
        $this->assertTrue($framework->update([
            'id' => $this->framework, 'source' => 'https://example.org/catalogue', 'copyright' => 'Licence inventée',
        ]));
        $object = $this->object('PHPUnit serveur', [
            'security_level' => 'high', 'categories' => ['Serveurs', 'Postes'],
        ]);
        $id = (int) $object->getID();
        $this->limitTo([$this->site, $this->other]);
        $hidden = (int) (new Document())->add(['name' => 'PHPUnit preuve cachée', 'entities_id' => $this->other]);
        GrundschutzCheck::save($object, [$this->ids()['XX.1']], [
            'status' => 'non_compliant', 'comment' => $canary, 'date_due' => '2020-01-31', 'users_id' => 2,
            'documents_id' => $hidden,
        ]);
        $this->limitTo([$this->site]);
        GrundschutzObject::resetFrameworks();

        $rows = GrundschutzCheck::csvRows($id);
        $this->assertSame(['XX.1', 'XX.2', 'YY.1'], array_slice(array_column($rows, 1), 1), 'Évaluées ou non.');
        foreach ($rows as $row) {
            $this->assertCount(14, $row);
        }
        $this->assertSame(['PHPUnit serveur', $canary, '2020-01-31'], [$rows[1][0], $rows[1][7], $rows[1][9]]);
        $this->assertNotSame('', $rows[1][8]);
        $this->assertNotSame('', $rows[1][10], 'La preuve est signalée.');
        $this->assertSame('', $rows[2][10]);
        $this->assertSame(
            ['PHPUnit catalogue GS 1', 'https://example.org/catalogue', 'Licence inventée'],
            array_slice($rows[3], 11)
        );

        $parts = GrundschutzCheck::reportHtml($id);
        $this->assertCount(1, $parts);
        foreach (['XX.1', 'XX.2', 'YY.1', 'https://example.org/catalogue', 'Licence inventée'] as $text) {
            $this->assertStringContainsString($text, $parts[0]);
        }
        $this->assertStringContainsString(htmlescape($canary), $parts[0]);
        $this->assertStringNotContainsString($canary, $parts[0]);
        $this->assertStringNotContainsString('PHPUnit preuve cachée', $parts[0] . implode('', array_merge(...$rows)));
        $this->assertStringStartsWith('%PDF', PdfRenderer::renderPartsToPdf($parts));

        // Hors des entités de la session : la ligne de titres seulement.
        $this->limitTo([$this->other]);
        $this->assertCount(1, GrundschutzCheck::csvRows($id));
    }

    public function testLinkedItemLeadsBackToReadableObjectsOnly(): void
    {
        $tab = new GrundschutzObjectItem();
        $computer = new Computer();
        $computer->add(['name' => 'PHPUnit-SRV', 'entities_id' => $this->site]);
        $id = (int) $computer->getID();
        $this->assertSame('', $tab->getTabNameForItem($computer), 'Pas d\'onglet sans objet cible.');
        $this->assertFalse(GrundschutzObjectItem::displayTabContentForItem($computer));

        $visible = $this->object('PHPUnit <b>visible</b>');
        $this->limitTo([$this->site, $this->other]);
        $hidden = $this->object('PHPUnit caché', ['entities_id' => $this->other]);
        $this->assertTrue(GrundschutzObjectItem::link($visible, Computer::class, $id));
        $this->assertTrue(GrundschutzObjectItem::link($hidden, Computer::class, $id));
        $this->assertCount(2, GrundschutzObjectItem::recordsOf(Computer::class, $id));

        $this->limitTo([$this->site]);
        $this->assertSame(
            [(int) $visible->getID()],
            array_keys(GrundschutzObjectItem::recordsOf(Computer::class, $id))
        );
        $this->assertNotSame('', $tab->getTabNameForItem($computer));
        ob_start();
        $this->assertTrue(GrundschutzObjectItem::displayTabContentForItem($computer));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString(htmlescape($visible->getLinkURL()), $html);
        $this->assertStringContainsString(htmlescape('PHPUnit <b>visible</b>'), $html);
        $this->assertStringNotContainsString('PHPUnit <b>visible</b>', $html);
        $this->assertStringNotContainsString('PHPUnit caché', $html);

        $_SESSION['glpiactiveprofile'][GrundschutzObject::RIGHTNAME] = 0;
        $this->assertSame('', $tab->getTabNameForItem($computer), 'Sans le droit du registre.');
        $this->assertFalse(GrundschutzObjectItem::displayTabContentForItem($computer));
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>gs-objet</b>';
        $object = $this->object($canary, ['comment' => $canary, 'covers_general' => 1]);
        $first = $this->ids()['XX.1'];
        GrundschutzCheck::save($object, [$first], ['status' => 'partial', 'comment' => $canary]);
        $list = TemplateRenderer::getInstance()->render(
            '@grcmanager/grundschutz_objects.html.twig',
            GrundschutzObject::overview() + ['can_create' => true, 'form_url' => '/f', 'max_rows' => 500,
                'licence_url' => '/l', 'library' => 'x']
        );
        ob_start();
        $object->showForm((int) $object->getID());
        $form = (string) ob_get_clean();
        $tab = $this->tabOf(GrundschutzCheck::class, $object, ['gs_requirement' => (string) $first]);
        foreach ([$list, $form, $tab] as $html) {
            $this->assertStringContainsString(htmlescape($canary), $html);
            $this->assertStringNotContainsString($canary, $html);
        }
        $this->assertStringNotContainsString('<b>XX.1', $tab . $this->tabOf(GrundschutzObject::class, $object));
        $this->assertStringNotContainsString('<i>inventé', $tab);
        ob_start();
        (new GrundschutzObject())->showForm(0, ['general' => '1', 'framework' => (string) $this->framework]);
        $new = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('/name="covers_general" value="1" checked/', $new);
        $this->assertSame(3, substr_count($new, 'name="categories[]"'));
    }
}
