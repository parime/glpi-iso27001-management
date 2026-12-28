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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Iec62443Zone;
use GlpiPlugin\Grcmanager\Iec62443ZoneItem;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1871 : zones et conduits IEC 62443. Données fictives ; assertions sur les données et les noms
 * saisis, jamais sur des libellés traduits.
 */
final class Iec62443ZoneTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $site = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save([...$this->frameworks, FrameworkSelection::IEC62443]);
        $_SESSION['glpiactive_entity'] = 0;
        $this->site = $this->createTestEntity(0, 'PHPUnit IEC zones site');
        $this->other = $this->createTestEntity(0, 'PHPUnit IEC zones other');
        Iec62443Requirement::resetCategories();
        $this->limitTo([$this->site]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        EntityPerimeter::reset();
        Iec62443Requirement::resetCategories();
        parent::tearDown();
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
    private function zone(string $name, array $input = []): Iec62443Zone
    {
        $zone = new Iec62443Zone();
        $id = (int) $zone->add($input + ['name' => $name, 'entities_id' => $this->site]);
        $this->assertGreaterThan(0, $id, $name);
        $this->assertTrue($zone->getFromDB($id));

        return $zone;
    }

    private function computer(string $name, int $entityId): int
    {
        $id = (int) (new Computer())->add(['name' => $name, 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Contenu d'un onglet de la fiche. */
    private function tabOf(string $class, Iec62443Zone $zone): string
    {
        ob_start();
        $class::displayTabContentForItem($zone);

        return (string) ob_get_clean();
    }

    public function testNothingExistsWhileTheFrameworkIsDisabled(): void
    {
        $id = (int) $this->zone('PHPUnit zone')->getID();
        $visible = static fn (): array => [
            Iec62443Zone::canView(), Iec62443Zone::canCreate(), (new Iec62443Zone())->can($id, READ),
            Iec62443Zone::overview()['zones'] !== [],
        ];
        $this->assertSame([true, true, true, true], $visible());
        FrameworkConfig::save(array_values(array_diff($this->frameworks, [FrameworkSelection::IEC62443])));
        $this->assertSame([false, false, false, false], $visible());
    }

    public function testInputIsValidated(): void
    {
        $zone = $this->zone('PHPUnit zone', ['target_levels' => [1 => '2', 2 => '9'], 'kind' => 'bogus']);
        $this->assertSame(['zone', '2000000'], [$zone->fields['kind'], $zone->fields['target_levels']]);
        $this->assertFalse((new Iec62443Zone())->add(['name' => ' ', 'entities_id' => $this->site]));

        // Un niveau à la fois : les autres restent, comme la nature de la fiche ; une valeur brute est ignorée.
        $id = (int) $zone->getID();
        $this->assertTrue($zone->update(['id' => $id, 'achieved_levels' => [7 => '3'], 'kind' => 'conduit']));
        $this->assertTrue($zone->update(['id' => $id, 'target_levels' => 'xxxxxxx']));
        $zone->getFromDB($id);
        $this->assertSame(
            ['zone', '2000000', '0000003'],
            [$zone->fields['kind'], $zone->fields['target_levels'], $zone->fields['achieved_levels']]
        );
    }

    public function testConduitLinksTwoReadableZones(): void
    {
        [$first, $second] = Iec62443Zone::ENDS;
        $a = $this->zone('PHPUnit zone A');
        $b = $this->zone('PHPUnit zone B');
        $this->limitTo([$this->site, $this->other]);
        $hidden = $this->zone('PHPUnit zone hidden', ['entities_id' => $this->other]);
        $this->limitTo([$this->site]);

        $base = ['name' => 'PHPUnit conduit', 'kind' => 'conduit', 'entities_id' => $this->site];
        foreach ([0, (int) $a->getID(), (int) $hidden->getID()] as $end) {
            $this->assertFalse(
                (new Iec62443Zone())->add($base + [$first => (int) $a->getID(), $second => $end]),
                'Bout refusé : ' . $end
            );
        }
        $conduit = $this->zone('PHPUnit conduit', $base + [
            $first => (int) $a->getID(), $second => (int) $b->getID(),
        ]);
        $this->assertFalse((new Iec62443Zone())->add($base + [
            $first => (int) $a->getID(), $second => (int) $conduit->getID(),
        ]), 'Un conduit ne relie pas un conduit.');

        $ends = Iec62443Zone::overview()['conduits'][0]['ends'];
        $this->assertSame(['PHPUnit zone A', 'PHPUnit zone B'], array_column($ends, 'name'));
        $this->assertFalse($a->delete(['id' => (int) $a->getID()], true), 'Zone encore reliée.');
        $this->assertTrue($conduit->delete(['id' => (int) $conduit->getID()], true));
        $this->assertTrue($a->delete(['id' => (int) $a->getID()], true));
    }

    public function testUnreadableZoneIsNeitherNamedNorLost(): void
    {
        [$first, $second] = Iec62443Zone::ENDS;
        $this->limitTo([$this->site, $this->other]);
        $a = $this->zone('PHPUnit zone A');
        $hidden = $this->zone('PHPUnit zone hidden', ['entities_id' => $this->other]);
        $conduit = $this->zone('PHPUnit conduit', [
            'kind' => 'conduit', $first => (int) $a->getID(), $second => (int) $hidden->getID(),
        ]);
        $this->limitTo([$this->site]);
        $id = (int) $conduit->getID();
        $this->assertTrue($conduit->update([
            'id' => $id, 'comment' => 'x', $first => (int) $a->getID(), $second => (int) $hidden->getID(),
        ]));
        $conduit->getFromDB($id);
        $this->assertSame((int) $hidden->getID(), (int) $conduit->fields[$second]);

        ob_start();
        $conduit->showForm($id);
        $html = ob_get_clean() . json_encode(Iec62443Zone::overview());
        $this->assertStringContainsString('PHPUnit zone A', $html);
        $this->assertStringNotContainsString('PHPUnit zone hidden', $html);
        $this->assertFalse((new Iec62443Zone())->can((int) $hidden->getID(), READ));
    }

    public function testDevicesAreLinkedOnlyWhenReadable(): void
    {
        $zone = $this->zone('PHPUnit zone');
        $id = (int) $zone->getID();
        $mine = $this->computer('PHPUnit-PLC-1', $this->site);
        $foreign = $this->computer('PHPUnit-PLC-2', $this->other);

        $this->assertTrue(Iec62443ZoneItem::link($zone, 'Computer', $mine));
        $this->assertFalse(Iec62443ZoneItem::link($zone, 'Computer', $mine), 'Déjà rattaché.');
        $this->assertFalse(Iec62443ZoneItem::link($zone, 'Computer', $foreign));
        $this->assertFalse(Iec62443ZoneItem::link($zone, 'User', 2), 'Type non liable.');

        $this->limitTo([$this->site, $this->other]);
        $this->assertTrue(Iec62443ZoneItem::link($zone, 'Computer', $foreign));
        $foreignLink = (int) Iec62443ZoneItem::itemsOf($id)['items'][1]['link_id'];
        $this->limitTo([$this->site]);
        $linked = Iec62443ZoneItem::itemsOf($id);
        $this->assertSame(['PHPUnit-PLC-1'], array_column($linked['items'], 'name'));
        $this->assertTrue($linked['has_hidden']);
        $html = $this->tabOf(Iec62443ZoneItem::class, $zone);
        $this->assertStringContainsString('PHPUnit-PLC-1', $html);
        $this->assertStringNotContainsString('PHPUnit-PLC-2', $html);
        $this->assertFalse(Iec62443ZoneItem::unlink($zone, $foreignLink));

        // Entité lisible, mais plus le droit de lire les ordinateurs : ni nommé, ni retiré.
        $rights = $_SESSION['glpiactiveprofile']['computer'];
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        $this->assertSame([], Iec62443ZoneItem::itemsOf($id)['items']);
        $this->assertFalse(Iec62443ZoneItem::unlink($zone, (int) $linked['items'][0]['link_id']));
        $_SESSION['glpiactiveprofile']['computer'] = $rights;

        $second = $this->zone('PHPUnit zone 2');
        $this->assertTrue(Iec62443ZoneItem::link($second, 'Computer', $mine));
        $this->assertSame(
            ['PHPUnit zone 2'],
            array_column(Iec62443ZoneItem::itemsOf($id)['items'][0]['others'], 'name')
        );
        $computer = new Computer();
        $computer->getFromDB($mine);
        Iec62443ZoneItem::forgetItem($computer);
        $this->assertSame([], Iec62443ZoneItem::itemsOf((int) $second->getID())['items']);
    }

    public function testGapsListRegisterRequirementsAndRisks(): void
    {
        Iec62443Requirement::setCategory($this->site, 'sl1');
        $zone = $this->zone('PHPUnit <b>zone</b>', [
            'target_levels' => [5 => '2', 6 => '1'], 'achieved_levels' => [5 => '1', 6 => '1'],
        ]);
        $gaps = $zone->gaps();
        $this->assertTrue($gaps['has_register']);
        $this->assertSame(['FR 5'], array_column($gaps['lines'], 'group'));
        $codes = array_column($gaps['lines'][0]['requirements'], 'code');
        $this->assertContains('SR 5.1 RE 1', $codes, 'Une zone peut viser plus haut que son entité.');
        $this->assertNotContains('SR 5.1', $codes);
        $this->assertSame(1, Iec62443Zone::overview($this->site)['gaps']);
        $this->assertSame([], Iec62443Zone::overview($this->other)['zones']);

        $riskId = $zone->proposeRisk();
        $this->assertGreaterThan(0, $riskId);
        $this->assertSame($riskId, $zone->proposeRisk(), 'Le même risque est repris.');
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $this->assertSame($this->site, (int) $risk->fields['entities_id']);
        $this->assertCount(1, Risk::getRisksLinkedToItem(Iec62443Zone::class, (int) $zone->getID()));
        $url = Risk::getFormURLWithID($riskId);
        $html = $this->tabOf(Iec62443Zone::class, $zone);
        $this->assertStringContainsString(htmlescape($url), $html);
        $this->assertStringContainsString('SR 5.1 RE 1', $html);
        $this->assertStringNotContainsString('<b>zone</b>', $html);

        // Sans le droit des risques : aucun risque montré ni proposé.
        $rights = $_SESSION['glpiactiveprofile'][Risk::$rightname];
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = 0;
        $html = $this->tabOf(Iec62443Zone::class, $zone);
        $this->assertStringNotContainsString(htmlescape($url), $html);
        $this->assertStringNotContainsString('propose_risk', $html);
        $this->assertSame(0, $this->zone('PHPUnit zone 3', ['target_levels' => [1 => '1']])->proposeRisk());
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = $rights;

        $this->assertTrue($zone->delete(['id' => (int) $zone->getID()], true));
        $this->assertSame([], Risk::getRisksLinkedToItem(Iec62443Zone::class, (int) $zone->getID()));
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>iec-zone</b>';
        Iec62443Requirement::setCategory($this->site, 'sl2');
        $zone = $this->zone($canary, [
            'comment' => $canary, 'protections' => $canary, 'target_levels' => array_fill(1, 7, '2'),
        ]);
        $twig = TemplateRenderer::getInstance();
        $page = Iec62443Zone::overview() + ['can_create' => true, 'form_url' => '/f', 'max_rows' => 500];
        $list = $twig->render('@grcmanager/iec62443_zones.html.twig', $page);
        ob_start();
        $zone->showForm((int) $zone->getID());
        $form = (string) ob_get_clean();
        ob_start();
        (new Iec62443Zone())->showForm(0, ['kind' => 'conduit']);
        $new = (string) ob_get_clean();
        $report = Iec62443Requirement::reportHtml($this->site);
        foreach ([$list, $form, $report] as $html) {
            $this->assertStringContainsString(htmlescape($canary), $html);
            $this->assertStringNotContainsString($canary, $html);
        }
        $this->assertSame(7, substr_count($list, '0 / 2'));
        $this->assertSame(14, substr_count($form, '_levels['));
        $this->assertMatchesRegularExpression('/<select name=.' . Iec62443Zone::ENDS[1] . './', $new);
        $this->assertSame(7, substr_count($new, 'value="2" selected'), 'Niveau visé par l\'entité proposé.');
        $empty = $twig->render(
            '@grcmanager/iec62443_zones.html.twig',
            ['zones' => [], 'conduits' => [], 'gaps' => 0, 'can_create' => false] + $page
        );
        $this->assertStringNotContainsString('kind=zone', $empty);
    }
}
