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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\AnsibleInventoryRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1359 : inventaire Ansible au format INI
 * (https://docs.ansible.com/ansible/latest/inventory_guide/intro_inventory.html), noms fictifs.
 */
final class AnsibleInventoryRulesTest extends TestCase
{
    public function testGroupNamesFollowTheVariableNameRules(): void
    {
        $this->assertSame('grc_update_google_chrome_12', Rules::groupName('Google Chrome', 12));
        $this->assertSame('grc_update_notepad_7', Rules::groupName('Notepad++', 7));
        $this->assertSame('grc_update_7_zip_3', Rules::groupName('7-Zip', 3));
        $this->assertSame('grc_update_lecteur_vid_o_5', Rules::groupName('Lecteur vidéo', 5));
        $this->assertSame('grc_update_9', Rules::groupName('*** ', 9));
        $this->assertSame('grc_update_' . str_repeat('a', 40) . '_1', Rules::groupName(str_repeat('a', 60), 1));

        foreach (['Google Chrome', '7-Zip', 'é', '', 'async'] as $label) {
            $this->assertTrue(Rules::isValidGroupName(Rules::groupName($label, 4)), $label);
        }
        foreach (['5foo', 'foo-port', 'foo port', 'foo.port', '*foo', ''] as $invalid) {
            $this->assertFalse(Rules::isValidGroupName($invalid), $invalid);
        }
    }

    public function testHostNamesMustBeUsableAsIs(): void
    {
        foreach (['pc-001', 'PC001', 'srv01.example.test', '1host', 'a'] as $host) {
            $this->assertTrue(Rules::isValidHost($host), $host);
        }
        $invalid = ['', 'pc 001', 'pc_001', '-pc', 'pc-', 'pc..test', 'pc[01:50]', 'pc:22', 'pc=1', 'é', "pc\n[all]"];
        foreach ($invalid as $host) {
            $this->assertFalse(Rules::isValidHost($host), $host);
        }
        $this->assertFalse(Rules::isValidHost(str_repeat('a', 64)));
        $this->assertFalse(Rules::isValidHost(str_repeat('abcdefghi.', 26) . 'test'));
    }

    public function testRenderOneSectionPerSoftwareAndAParentGroup(): void
    {
        $inventory = Rules::render([
            ['name' => 'grc_update_vlc_8', 'hosts' => ['pc-002', 'pc 003', 'pc-001', 'pc-002']],
            ['name' => 'grc_update_google_chrome_12', 'hosts' => ['srv01.example.test']],
            ['name' => 'grc_update_empty_9', 'hosts' => ['nom invalide']],
            ['name' => 'invalide-groupe', 'hosts' => ['pc-009']],
        ]);

        $this->assertSame(
            "[grc_update_google_chrome_12]\n"
            . "srv01.example.test\n"
            . "\n"
            . "[grc_update_vlc_8]\n"
            . "pc-001\n"
            . "pc-002\n"
            . "\n"
            . "[grc_updates:children]\n"
            . "grc_update_google_chrome_12\n"
            . "grc_update_vlc_8\n",
            $inventory
        );
    }

    public function testRenderWithoutHostIsEmpty(): void
    {
        $this->assertSame('', Rules::render([]));
        $this->assertSame('', Rules::render([['name' => 'grc_update_vlc_8', 'hosts' => ['pc 1']]]));
    }
}
