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
use GlpiPlugin\Grcmanager\ReadableLink;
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

    public function testNothingToOpen(): void
    {
        $this->assertFalse(ReadableLink::opens(Ticket::class, 0));
        $this->assertFalse(ReadableLink::opens(Ticket::class, null));
        $this->assertFalse(ReadableLink::opens(Ticket::class, 'abc'));
        $this->assertFalse(ReadableLink::opens(Ticket::class, 999999999));
        $this->assertSame('', ReadableLink::url('PasUneClasse', 1));
    }
}
