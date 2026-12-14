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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\SupplierQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;

/**
 * Issue #1513 (couverture) : écrans des modèles de questionnaires fournisseurs (#864). Version et
 * repère de reprise jamais saisis, copie d'un modèle avec ses questions, modèle repris non
 * supprimable, onglet des questions et modèles proposés limités aux entités de la session,
 * valeurs de recherche. Aucune assertion sur un libellé traduit.
 */
final class SupplierQuestionnaireTemplateScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactive_entity'] = 0;
        $this->north = $this->createTestEntity(0, 'PHPU-1513-SQT-NORTH');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-SQT-SOUTH');
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function restrictTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function template(string $name, int $entityId, array $fields = []): SupplierQuestionnaireTemplate
    {
        $template = new SupplierQuestionnaireTemplate();
        $id = (int) $template->add($fields + ['name' => $name, 'domain' => 'security', 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($template->getFromDB($id));

        return $template;
    }

    public function testVersionAndLegacyMarkAreNeverTakenFromTheForm(): void
    {
        $this->assertFalse((bool) (new SupplierQuestionnaireTemplate())->add([
            'name' => ' ', 'domain' => 'security', 'entities_id' => $this->north,
        ]));
        $template = $this->template('PHPU-1513-SQT-N1', $this->north, [
            'version' => 9, 'is_legacy' => 1, 'domain' => 'PHPU-1513',
        ]);
        $this->assertSame(1, (int) $template->fields['version']);
        $this->assertSame(0, (int) $template->fields['is_legacy']);
        $this->assertArrayHasKey((string) $template->fields['domain'], SupplierQuestionnaireTemplate::getDomains());
        $this->assertSame(
            array_keys(SupplierQuestionnaireTemplate::getDomains()),
            array_keys(SupplierQuestionnaireTemplate::getDomainBadges())
        );

        $this->assertTrue($template->update(['id' => $template->getID(), 'version' => 7, 'is_legacy' => 1]));
        $this->assertTrue($template->getFromDB($template->getID()));
        $this->assertSame(1, (int) $template->fields['version']);
        $this->assertSame(0, (int) $template->fields['is_legacy']);
        $this->assertTrue($template->canPurgeItem());

        $template->bumpVersion();
        $this->assertTrue($template->getFromDB($template->getID()));
        $this->assertSame(2, (int) $template->fields['version']);

        // Modèle repris : désactivable, jamais supprimable.
        global $DB;
        $DB->update(SupplierQuestionnaireTemplate::getTable(), ['is_legacy' => 1], ['id' => $template->getID()]);
        $this->assertTrue($template->getFromDB($template->getID()));
        $this->assertFalse($template->canPurgeItem());
    }

    public function testACopyKeepsTheQuestionsButNotTheVersion(): void
    {
        $this->assertSame(0, (new SupplierQuestionnaireTemplate())->duplicate());
        $template = $this->template('PHPU-1513-SQT-N2', $this->north);
        SupplierQuestionnaireQuestion::saveQuestions($template, [], [
            ['section' => 'PHPU-1513-SEC', 'question' => 'PHPU-1513-SQT-Q1', 'weight' => 3],
            ['section' => 'PHPU-1513-SEC', 'question' => 'PHPU-1513-SQT-Q2', 'weight' => 1],
        ]);
        $this->assertTrue($template->getFromDB($template->getID()));
        $this->assertSame(2, (int) $template->fields['version']);

        $copyId = $template->duplicate();
        $this->assertGreaterThan(0, $copyId);
        $copy = new SupplierQuestionnaireTemplate();
        $this->assertTrue($copy->getFromDB($copyId));
        $this->assertSame(1, (int) $copy->fields['version']);
        $this->assertSame($template->fields['domain'], $copy->fields['domain']);
        $this->assertSame(
            ['PHPU-1513-SQT-Q1', 'PHPU-1513-SQT-Q2'],
            array_column(SupplierQuestionnaireQuestion::getQuestions($copyId), 'question')
        );
        $this->assertSame($template->fingerprint(), $copy->fingerprint(), 'Mêmes questions, même empreinte.');

        // Purge de la copie : ses questions partent, celles du modèle d'origine restent.
        $this->assertTrue($copy->delete(['id' => $copyId], true));
        $this->assertSame(0, countElementsInTable(Tables::QUESTIONS, [Tables::TEMPLATE_FK => $copyId]));
        $this->assertCount(2, SupplierQuestionnaireQuestion::getQuestions($template->getID()));
    }

    public function testTheQuestionsTabAndTheOfferedTemplatesStayInsideTheSession(): void
    {
        $north = $this->template('PHPU-1513-SQT-N3', $this->north);
        SupplierQuestionnaireQuestion::saveQuestions($north, [], [['question' => 'PHPU-1513-SQT-Q3']]);
        $this->assertTrue($north->getFromDB($north->getID()));
        $south = $this->template('PHPU-1513-SQT-S1', $this->south);
        $inactive = $this->template('PHPU-1513-SQT-S2', $this->south, ['is_active' => 0]);

        $this->assertArrayHasKey(SupplierQuestionnaireTemplate::class . '$1', $north->defineTabs());
        $this->assertNotSame('', (string) $north->getTabNameForItem($north));
        $this->assertSame('', (string) $north->getTabNameForItem(new SupplierQuestionnaireTemplate()));
        ob_start();
        $this->assertTrue(SupplierQuestionnaireTemplate::displayTabContentForItem($north));
        $this->assertStringContainsString('PHPU-1513-SQT-Q3', (string) ob_get_clean());
        ob_start();
        $this->assertTrue($north->showForm($north->getID()));
        $this->assertStringContainsString('PHPU-1513-SQT-N3', (string) ob_get_clean());
        $this->assertSame(0, SupplierQuestionnaireTemplate::evaluationCount($north->getID()));

        $offered = SupplierQuestionnaireTemplate::availableFor($this->south);
        $this->assertArrayHasKey($south->getID(), $offered);
        $this->assertArrayNotHasKey($inactive->getID(), $offered, 'Modèle désactivé non proposé.');
        $this->assertArrayNotHasKey($north->getID(), $offered, 'Entité sœur : modèle non proposé.');

        // Session limitée au Sud : l'onglet du modèle du Nord est fermé, rien n'est affiché.
        $this->restrictTo($this->south);
        ob_start();
        $this->assertFalse(SupplierQuestionnaireTemplate::displayTabContentForItem($north));
        $this->assertSame('', (string) ob_get_clean());
        $this->assertArrayNotHasKey($north->getID(), SupplierQuestionnaireTemplate::availableFor($this->north));

        // Sans le droit du registre : pas d'onglet.
        $_SESSION['glpiactiveprofile'][SupplierQuestionnaireTemplate::RIGHTNAME] = 0;
        $this->assertSame('', (string) $south->getTabNameForItem($south));
    }

    public function testTheNewFormAndTheSearchValues(): void
    {
        $new = new SupplierQuestionnaireTemplate();
        ob_start();
        $this->assertTrue($new->showForm(-1));
        ob_end_clean();
        $this->assertSame('security', $new->fields['domain']);
        $this->assertSame(1, (int) $new->fields['is_active']);

        $domains = SupplierQuestionnaireTemplate::getDomains();
        $this->assertSame(
            htmlescape($domains['security']),
            SupplierQuestionnaireTemplate::getSpecificValueToDisplay('domain', ['domain' => 'security'])
        );
        $this->assertSame('', SupplierQuestionnaireTemplate::getSpecificValueToDisplay('domain', ['domain' => 'x']));
        $this->assertStringContainsString(
            'phpu_domain',
            (string) SupplierQuestionnaireTemplate::getSpecificValueToSelect('domain', 'phpu_domain', [])
        );
        $this->assertNotEmpty((new SupplierQuestionnaireTemplate())->rawSearchOptions());
    }
}
