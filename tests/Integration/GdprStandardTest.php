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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\Block\ActiveStandardsBlock;
use GlpiPlugin\Grcmanager\Config\Block\PrivacyRegisterActorsBlock;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Navigation\Section\PrivacySection;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Profile;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\TransferAssessment;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Issue #1531 : norme RGPD désactivable. SMSI seul, RGPD désactivé et ISO 9001 seule : les objets du
 * RGPD ne sont plus proposés (menus, onglets, recherches : canView()), leurs pages sont refusées avec
 * un message, leurs droits disparaissent de l'onglet des profils, et leurs données restent.
 * Données fictives ; aucun libellé comparé.
 */
final class GdprStandardTest extends GrcmanagerIntegrationTestCase
{
    private const GDPR_CLASSES = [
        ProcessingActivity::class,
        DataSubjectRequest::class,
        DataBreach::class,
        Dpia::class,
        RetentionRule::class,
        TransferAssessment::class,
        SubProcessor::class,
        DataDisclosure::class,
    ];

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
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
    }

    /** @return list<string> */
    private function rightFields(): array
    {
        return array_map(
            static fn (array $row): string => (string) ($row['field'] ?? ''),
            Profile::getRightsMatrix()
        );
    }

    public function testGdprActiveKeepsEverythingAsBefore(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);

        foreach (self::GDPR_CLASSES as $class) {
            $this->assertTrue($class::canView(), $class);
            $this->assertTrue($class::canCreate(), $class);
            $this->assertSame(StandardRules::GDPR, $class::activeStandard(), $class);
        }
        $this->assertNotEmpty(ProcessingActivity::getMenuContent());
        $this->assertTrue(PrivacyRegisterActorsBlock::canView());
        $this->assertContains(Installer::GDPR_RIGHT, $this->rightFields());
        ActiveStandards::checkFor(ProcessingActivity::class);
        ActiveStandards::checkActive(StandardRules::GDPR);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function withoutGdpr(): iterable
    {
        yield 'SMSI seul' => [[StandardRules::ISO27001]];
        yield 'ISO 9001 seule' => [[StandardRules::ISO9001]];
    }

    /** @param list<string> $standards */
    #[DataProvider('withoutGdpr')]
    public function testGdprInactiveHidesItsObjectsRightsAndPages(array $standards): void
    {
        $this->activate($standards);

        foreach (self::GDPR_CLASSES as $class) {
            $this->assertFalse($class::canView(), $class);
            $this->assertFalse($class::canCreate(), $class);
            $this->assertFalse($class::canUpdate(), $class);
            $this->assertFalse($class::canDelete(), $class);
            $this->assertFalse($class::canPurge(), $class);
        }
        // Plus d'entrée de menu ni de droit dans l'onglet des profils ; le reste du plugin est intact.
        $this->assertEmpty(ProcessingActivity::getMenuContent());
        $this->assertFalse(PrivacyRegisterActorsBlock::canView());
        $this->assertNotContains(Installer::GDPR_RIGHT, $this->rightFields());
        $this->assertNotContains(RetentionDisposal::RIGHT, $this->rightFields());
        $this->assertContains(Installer::RIGHT_NAME, $this->rightFields());
        $this->assertSame(ProcessingActivity::class, PrivacySection::parent());
        $this->assertTrue(Risk::canView());
        ActiveStandards::checkFor(Risk::class);

        try {
            ActiveStandards::checkFor(ProcessingActivity::class);
            $this->fail('La page du RGPD doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
            $this->assertStringContainsString(
                ActiveStandards::label(StandardRules::GDPR),
                (string) $exception->getMessageToDisplay()
            );
            $this->assertStringContainsString(ActiveStandardsBlock::ANCHOR, (string) $exception->getLinkUrl());
            $this->assertNotEmpty($exception->getLinkText());
        }
    }

    public function testLinkToTheSettingOnlyForWhoCanChangeIt(): void
    {
        $this->activate([StandardRules::ISO27001]);
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;

        try {
            ActiveStandards::checkActive(StandardRules::GDPR);
            $this->fail('La page du RGPD doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
            $this->assertNull($exception->getLinkUrl());
        }
    }

    public function testNoDataIsDeletedAndReactivationBringsItBack(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);
        $id = (int) (new ProcessingActivity())->add(['name' => 'Traitement fictif 1531', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        $this->activate([StandardRules::ISO27001]);
        $item = new ProcessingActivity();
        $this->assertTrue($item->getFromDB($id));
        $this->assertFalse($item->can($id, READ));
        $this->assertSame(1, countElementsInTable(ProcessingActivity::getTable(), ['id' => $id]));

        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);
        $this->assertTrue((new ProcessingActivity())->can($id, READ));
    }

    public function testFilterRightsRowsKeepsRowsWithoutField(): void
    {
        $this->activate([StandardRules::ISO27001]);
        $rows = [['label' => 'x'], ['field' => Installer::GDPR_RIGHT], ['field' => Installer::RIGHT_NAME]];

        $this->assertSame(
            [['label' => 'x'], ['field' => Installer::RIGHT_NAME]],
            ActiveStandards::filterRightsRows($rows)
        );
    }
}
