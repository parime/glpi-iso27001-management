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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\Block\ActiveStandardsBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\ActiveStandardsTables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1531 : réglage « Normes actives » (valeur par défaut, mise à jour, enregistrement, au moins
 * une norme, formulaire de l'onglet Général). Données fictives ; aucun libellé comparé.
 */
final class ActiveStandardsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        unset($_POST[ActiveStandardsBlock::SUBMIT]);
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** Instance d'avant le réglage : rien d'enregistré. */
    private function forgetSetting(): void
    {
        global $DB;

        $DB->delete('glpi_configs', [
            'context' => ActiveStandards::CONFIG_CONTEXT,
            'name'    => ActiveStandards::CONFIG_KEY,
        ]);
        ActiveStandards::reset();
    }

    private function emptyGdprRegister(): void
    {
        global $DB;

        foreach (
            [
                'glpi_plugin_grcmanager_processingactivities',
                'glpi_plugin_grcmanager_datasubjectrequests',
                'glpi_plugin_grcmanager_databreaches',
                'glpi_plugin_grcmanager_dpias',
            ] as $table
        ) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
    }

    private function stored(): string
    {
        $values = Config::getConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [ActiveStandards::CONFIG_KEY]);

        return (string) ($values[ActiveStandards::CONFIG_KEY] ?? '');
    }

    public function testUpdateKeepsOnlyTheIsmsWhenTheGdprRegisterIsUnused(): void
    {
        $this->emptyGdprRegister();
        $this->forgetSetting();

        $this->assertFalse(ActiveStandards::gdprRegisterInUse());
        $this->assertSame([StandardRules::ISO27001], ActiveStandards::all());

        ActiveStandardsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame('["iso27001"]', $this->stored());
        $this->assertTrue(ActiveStandards::isActive(StandardRules::ISO27001));
        $this->assertFalse(ActiveStandards::isActive(StandardRules::GDPR));
        $this->assertFalse(ActiveStandards::isActive(StandardRules::ISO9001));
    }

    public function testUpdateKeepsTheGdprActiveWhenItsRegisterIsUsed(): void
    {
        $this->forgetSetting();
        $id = (int) (new ProcessingActivity())->add([
            'name'        => 'Traitement fictif 1531',
            'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);

        $this->assertTrue(ActiveStandards::gdprRegisterInUse());
        ActiveStandardsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame([StandardRules::ISO27001, StandardRules::GDPR], ActiveStandards::all());
        $this->assertTrue(ActiveStandards::isActive(StandardRules::GDPR));
    }

    public function testUpdateNeverChangesAChoiceAlreadyMade(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        ActiveStandardsTables::migrate(new \Migration('1.0.0'));

        $this->assertSame([StandardRules::ISO9001], ActiveStandards::all());
        $this->assertFalse(ActiveStandards::isActive(StandardRules::ISO27001));
    }

    public function testAtLeastOneStandardStaysActive(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::GDPR, StandardRules::ISO27001]));
        $this->assertSame('["iso27001","gdpr"]', $this->stored());

        $this->assertFalse(ActiveStandards::save([]));
        $this->assertFalse(ActiveStandards::save(['unknown']));
        $this->assertFalse(ActiveStandards::save('iso9001'));
        $this->assertSame([StandardRules::ISO27001, StandardRules::GDPR], ActiveStandards::all());

        // Valeur abîmée en base : le SMSI reste actif plutôt qu'aucune norme.
        Config::setConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [ActiveStandards::CONFIG_KEY => '["other"]']);
        ActiveStandards::reset();
        $this->assertSame([StandardRules::ISO27001], ActiveStandards::all());
    }

    public function testDescribeListsEveryKnownStandardWithItsState(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO45001]));
        $rows = ActiveStandards::describe();

        $this->assertSame(StandardRules::KNOWN, array_column($rows, 'key'));
        foreach ($rows as $row) {
            $this->assertNotSame('', $row['label']);
            $this->assertNotSame('', $row['description']);
            $this->assertStringStartsWith('ti-', $row['icon']);
            $this->assertSame(in_array($row['key'], ['iso27001', 'iso45001'], true), $row['active'], $row['key']);
            $this->assertSame($row['label'], ActiveStandards::label($row['key']));
        }
        $this->assertSame('', ActiveStandards::label('unknown'));
    }

    public function testBlockIsInTheGeneralTabWithACheckboxPerStandard(): void
    {
        $this->assertSame('general', ConfigTabs::tabOfAnchor(ActiveStandardsBlock::ANCHOR));
        $this->assertContains(ActiveStandardsBlock::class, ConfigTabs::blocksOf('general'));
        $this->assertTrue(ActiveStandardsBlock::canView());
        $this->assertFalse(ActiveStandardsBlock::handle());

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $render = fn (bool $edit): string => TemplateRenderer::getInstance()->render(
            ActiveStandardsBlock::template(),
            ActiveStandardsBlock::data() + [
                'csrf_token'         => 'token',
                'can_edit_config'    => $edit,
                'can_edit_sensitive' => $edit,
            ]
        );
        $html = $render(true);
        $this->assertStringContainsString('id="' . ActiveStandardsBlock::ANCHOR . '"', $html);
        foreach (StandardRules::KNOWN as $key) {
            $this->assertStringContainsString('value="' . $key . '"', $html);
        }
        // ISO 9001, et la case « Citer les normes inactives » (issue #2057).
        $this->assertSame(2, substr_count($html, 'checked'));
        $this->assertMatchesRegularExpression('/value="iso9001"\s+checked/', $html);
        $this->assertStringContainsString('name="' . ActiveStandardsBlock::SUBMIT . '"', $html);

        // Lecture seule : cases désactivées, sans bouton d'enregistrement.
        $readOnly = $render(false);
        $this->assertStringContainsString('disabled', $readOnly);
        $this->assertStringNotContainsString('name="' . ActiveStandardsBlock::SUBMIT . '"', $readOnly);
    }
}
