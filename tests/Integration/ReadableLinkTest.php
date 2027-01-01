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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccessReviewContainerAccount;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\ReadableLink;
use Plugin;
use PluginGrcmanagerSecurityIncident;
use Search;
use Ticket;

/** Un ticket cité par une page du plugin n'est un lien que pour qui peut l'ouvrir. */
final class ReadableLinkTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        ReadableLink::reset();
        parent::tearDown();
    }

    public function testATicketIsALinkOnlyForWhoCanOpenIt(): void
    {
        ReadableLink::reset();
        $id = (int) (new Ticket())->add(['name' => 'PHPUnit lien', 'content' => 'Texte', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $render = static fn (): string => TemplateRenderer::getInstance()->render(
            '@grcmanager/_readable_link.html.twig',
            ['itemtype' => 'Ticket', 'id' => $id, 'label' => 'Ouvrir', 'fallback' => 'Ticket 1', 'class' => 'badge']
        );
        $this->assertStringContainsString('ticket.form.php?id=' . $id, ReadableLink::url(Ticket::class, $id));
        $this->assertStringContainsString('class="badge"', $render());

        $saved = $_SESSION['glpiactiveprofile'][Ticket::$rightname] ?? 0;
        $_SESSION['glpiactiveprofile'][Ticket::$rightname] = 0;
        ReadableLink::reset();
        try {
            $this->assertSame('', ReadableLink::url(Ticket::class, $id));
            $html = $render();
            $this->assertStringNotContainsString('<a ', $html);
            $this->assertStringContainsString('Ticket 1', $html);
        } finally {
            $_SESSION['glpiactiveprofile'][Ticket::$rightname] = $saved;
        }
    }

    public function testTheTestRegisterOnlyOffersControlsThatOpen(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit registre');
        $tests = [];
        foreach ([0, $entity] as $owner) {
            $DB->insert(Control::getTable(), [
                'code'         => 'PU.99.9',
                'theme'        => 'organizational',
                'entities_id'  => $owner,
                'is_recursive' => 0,
            ]);
            $DB->insert(ControlTest::getTable(), [
                'plugin_grcmanager_controls_id' => $DB->insertId(),
                'test_date'                     => '2026-01-01',
            ]);
            $tests[$owner] = (int) $DB->insertId();
        }
        $found = static function () use ($tests): array {
            $data = Search::getDatas(ControlTest::class, ['list_limit' => 100000, 'reset' => 'reset']);
            $ids = array_map('intval', array_column($data['data']['rows'], 'id'));

            return array_values(array_intersect($tests, $ids));
        };
        $session = $_SESSION;
        try {
            foreach ([[$entity], [0, $entity]] as $entities) {
                $_SESSION['glpiactiveentities'] = $entities;
                $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
                $_SESSION['glpishowallentities'] = 0;
                $this->assertSame(array_values(array_intersect_key($tests, array_flip($entities))), $found());
            }
        } finally {
            $_SESSION = $session;
        }
    }

    public function testAReaderIsNotOfferedWhatTheProfileRefuses(): void
    {
        $control = new Control();
        $id = (int) $control->add(['code' => 'PU.98.1', 'theme' => 'organizational', 'entities_id' => 0]);
        $this->assertTrue($control->getFromDB($id));
        $type = static fn (): string => (string) array_column((new Evidence())->rawSearchOptions(), 'datatype', 'id')[2];
        $tab = static function () use ($control): string {
            ob_start();
            AccessReview::displayTabContentForItem($control);

            return (string) ob_get_clean();
        };
        $url = basename(AccessReview::getFormURL());
        $this->assertSame('itemlink', $type());
        $this->assertStringContainsString($url, $tab());

        $profile = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile']['document'] = 0;
        $_SESSION['glpiactiveprofile'][AccessReview::$rightname] = READ;
        try {
            $this->assertSame('string', $type());
            $this->assertStringNotContainsString($url, $tab());
        } finally {
            $_SESSION['glpiactiveprofile'] = $profile;
        }
    }

    public function testThePlatformLinkNeedsItsPlugin(): void
    {
        $url = '/plugins/dockerinventory/front/portaineraccess.php';
        $expected = Plugin::isPluginActive('dockerinventory') ? $url : '';
        $this->assertSame($expected, AccessReviewContainerAccount::platformUrl($url));
        $this->assertSame('https://a.example', AccessReviewContainerAccount::platformUrl('https://a.example'));
    }

    public function testNoKanbanButtonWithoutKanban(): void
    {
        $this->assertArrayNotHasKey('summary_kanban', PluginGrcmanagerSecurityIncident::getAdditionalMenuLinks());
    }

    public function testNothingToOpen(): void
    {
        $this->assertFalse(ReadableLink::opens(Ticket::class, 0));
        $this->assertFalse(ReadableLink::opens(Ticket::class, null));
        $this->assertFalse(ReadableLink::opens(Ticket::class, 'abc'));
        $this->assertFalse(ReadableLink::opens(Ticket::class, 999999999));
        $this->assertSame('', ReadableLink::url('PasUneClasse', 1));
    }
}
