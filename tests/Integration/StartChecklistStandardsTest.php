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
use Glpi\Exception\RedirectException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\Block\ActiveStandardsBlock;
use GlpiPlugin\Grcmanager\Config\Block\StartChecklistBlock;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\Install\ActiveStandardsTables;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1568 : choix des normes dans la liste de démarrage de l'administrateur (première étape),
 * enregistré par le réglage « Normes actives ». Données fictives ; aucun libellé comparé.
 */
final class StartChecklistStandardsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $post = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->post = $_POST;
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        $_POST = $this->post;
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** Installation neuve : rien de confirmé. */
    private function freshInstall(): void
    {
        Config::setConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [ActiveStandards::CONFIRMED_KEY => '0']);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001], false));
        $this->assertFalse(ActiveStandards::isConfirmed());
    }

    /**
     * Envoi du formulaire de la liste de démarrage.
     *
     * @param list<string> $standards
     */
    private function submitFromChecklist(array $standards): void
    {
        $_POST = [
            ActiveStandardsBlock::SUBMIT         => '1',
            ActiveStandardsBlock::FROM_CHECKLIST => '1',
            ActiveStandardsBlock::FIELD          => $standards,
        ];
        try {
            ActiveStandardsBlock::handle();
            $this->fail('The form redirects after saving.');
        } catch (RedirectException) {
            // Retour à la liste de démarrage.
        }
        ActiveStandards::reset();
    }

    /** @return list<string> */
    private function stepKeys(): array
    {
        return array_column(StartChecklist::build()['steps'], 'key');
    }

    private function render(): string
    {
        return TemplateRenderer::getInstance()->render(
            StartChecklistBlock::template(),
            StartChecklistBlock::data() + ['csrf_token' => 'token', 'can_edit_config' => true]
        );
    }

    public function testAFreshInstallAsksForTheStandardsFirst(): void
    {
        $this->freshInstall();

        $checklist = StartChecklist::build();
        $this->assertSame('standards', $checklist['steps'][0]['key']);
        $this->assertFalse($checklist['steps'][0]['done']);

        $html = $this->render();
        $this->assertStringContainsString('data-grc-start-standards', $html);
        $this->assertStringContainsString('name="' . ActiveStandardsBlock::FROM_CHECKLIST . '"', $html);
        $this->assertStringContainsString('name="' . ActiveStandardsBlock::SUBMIT . '"', $html);
        foreach (StandardRules::KNOWN as $key) {
            $this->assertStringContainsString('id="grc-start-standard-' . $key . '"', $html);
        }
        $this->assertMatchesRegularExpression('/value="iso27001"\s+checked/', $html);
    }

    public function testChoosingIso9001AloneAdaptsTheNextSteps(): void
    {
        $this->freshInstall();
        $this->submitFromChecklist([StandardRules::ISO9001]);

        $this->assertTrue(ActiveStandards::isConfirmed());
        $this->assertSame([StandardRules::ISO9001], ActiveStandards::all());
        $keys = $this->stepKeys();
        $this->assertSame(['standards', 'frameworks', 'risk_matrix', 'profiles', 'roles'], $keys);
        $this->assertTrue(StartChecklist::build()['steps'][0]['done']);

        // Étape faite : plus de formulaire, un bouton vers l'encadré « Normes actives ».
        $html = $this->render();
        $this->assertStringNotContainsString('data-grc-start-standards', $html);
        $this->assertStringContainsString('#' . ActiveStandardsBlock::ANCHOR, html_entity_decode($html));
    }

    public function testAnEmptyChoiceIsRefusedAndNothingChanges(): void
    {
        $this->freshInstall();
        $this->submitFromChecklist([]);

        $this->assertFalse(ActiveStandards::isConfirmed());
        $this->assertSame([StandardRules::ISO27001], ActiveStandards::all());
        $this->assertContains('soa_scope', $this->stepKeys());
    }

    public function testRunningTheStepAgainKeepsTheChoice(): void
    {
        $this->freshInstall();
        $this->submitFromChecklist([StandardRules::ISO27001, StandardRules::GDPR]);
        $this->submitFromChecklist([StandardRules::ISO27001, StandardRules::GDPR]);

        $this->assertTrue(ActiveStandards::isConfirmed());
        $this->assertSame([StandardRules::ISO27001, StandardRules::GDPR], ActiveStandards::all());
    }

    public function testAnUpdateIsNotConcernedAndAChoiceIsNeverReset(): void
    {
        global $DB;

        $DB->delete('glpi_configs', [
            'context' => ActiveStandards::CONFIG_CONTEXT,
            'name'    => ActiveStandards::CONFIRMED_KEY,
        ]);
        ActiveStandards::storeConfirmationIfMissing(true);
        $this->assertTrue(ActiveStandards::isConfirmed(), 'An update counts as confirmed.');

        $this->freshInstall();
        ActiveStandards::storeConfirmationIfMissing(true);
        $this->assertFalse(ActiveStandards::isConfirmed(), 'A value already set is kept.');

        // La migration (plugin déjà installé dans l'instance de test) ne confirme rien à la place
        // de l'administrateur.
        ActiveStandardsTables::migrate(new \Migration('1.0.0'));
        $this->assertFalse(ActiveStandards::isConfirmed());
    }

    public function testTheDefaultsStoredByTheInstallationAreNotAConfirmation(): void
    {
        global $DB;

        $DB->delete('glpi_configs', [
            'context' => ActiveStandards::CONFIG_CONTEXT,
            'name'    => [ActiveStandards::CONFIG_KEY, ActiveStandards::CONFIRMED_KEY],
        ]);
        ActiveStandards::reset();
        ActiveStandards::storeDefaultsIfMissing();
        $this->assertFalse(ActiveStandards::isConfirmed());
        ActiveStandards::storeConfirmationIfMissing(false);
        $this->assertFalse(ActiveStandards::isConfirmed(), 'A fresh installation waits for the choice.');
    }
}
