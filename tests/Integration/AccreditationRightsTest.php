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

use Appliance;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Risk;

/**
 * Issue #1552 : le contenu d'un dossier d'homologation (onglet, PDF) ne reprend un risque, une étude
 * EBIOS RM, un processus métier ou une application qu'avec le droit de lecture de sa rubrique, en plus
 * de son entité ; le dossier figé à la soumission se lit avec le droit Risques, ou par l'autorité
 * d'homologation et la personne qui l'a soumis. Aucune assertion dépendante de la langue : seuls les
 * noms des données du test, les identifiants et les compteurs sont vérifiés.
 */
final class AccreditationRightsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedProfile = [];
    private int $savedUserId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedUserId = (int) $_SESSION['glpiID'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['glpiID'] = $this->savedUserId;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    /** Droits de lecture de la session pour les rubriques reprises par le dossier. */
    private function grant(int $risk, int $continuity, int $appliance): void
    {
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $risk;
        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = $continuity;
        $_SESSION['glpiactiveprofile'][Appliance::$rightname] = $appliance;
    }

    /**
     * Dossier avec une application, un processus, une étude EBIOS RM et un risque accepté.
     *
     * @return array{0: Accreditation, 1: int} [dossier, risque]
     */
    private function fullDossier(int $authority = 0): array
    {
        $applianceId = (int) (new Appliance())->add(['name' => 'PHPU-1552-APP', 'entities_id' => 0]);
        $processId = (int) (new BusinessProcess())->add(['name' => 'PHPU-1552-PROCESS', 'entities_id' => 0]);
        $studyId = (int) (new EbiosStudy())->add(['name' => 'PHPU-1552-STUDY', 'entities_id' => 0]);
        $riskId = (int) (new Risk())->add([
            'title' => 'PHPU-1552-RISK', 'entities_id' => 0, 'treatment' => 'accept',
            'justification' => 'PHPU-1552-JUSTIFICATION',
        ]);
        foreach ([$applianceId, $processId, $studyId, $riskId] as $id) {
            $this->assertGreaterThan(0, $id);
        }
        $item = new Accreditation();
        $id = (int) $item->add([
            'name'                                   => 'PHPU-1552-DOSSIER',
            'entities_id'                            => 0,
            'scope'                                  => 'Perimetre fictif',
            'appliances_id'                          => $applianceId,
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'plugin_grcmanager_ebiosstudies_id'      => $studyId,
            'users_id_authority'                     => $authority,
            Accreditation::LINKS_MARKER              => 1,
            '_risks'                                 => [$riskId],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return [$item, $riskId];
    }

    public function testEveryPartIsShownWithTheRightsOfItsSection(): void
    {
        [$item, $riskId] = $this->fullDossier();
        $this->grant(READ, READ, READ);

        $dossier = $item->dossier();
        $this->assertSame('PHPU-1552-APP', $dossier['appliance']['name']);
        $this->assertSame('PHPU-1552-PROCESS', $dossier['process']['name']);
        $this->assertSame('PHPU-1552-STUDY', $dossier['study']['name']);
        $this->assertSame([$riskId], array_column($dossier['risks'], 'id'));
        $this->assertSame([$riskId], array_column($dossier['accepted'], 'id'));
        $this->assertSame(0, $dossier['hidden']);
    }

    public function testNoRiskStudyProcessNorApplianceWithoutTheirRights(): void
    {
        [$item] = $this->fullDossier();
        $this->grant(0, 0, 0);

        $dossier = $item->dossier();
        $this->assertNull($dossier['appliance']);
        $this->assertNull($dossier['process']);
        $this->assertNull($dossier['study']);
        $this->assertSame([], $dossier['risks']);
        $this->assertSame([], $dossier['accepted']);
        $this->assertSame(4, $dossier['hidden'], 'application, processus, étude et risque comptés comme masqués');

        // Le PDF à la demande passe par le même contenu.
        $html = $item->renderDossier();
        $this->assertStringContainsString('PHPU-1552-DOSSIER', $html);
        foreach (['PHPU-1552-APP', 'PHPU-1552-PROCESS', 'PHPU-1552-STUDY', 'PHPU-1552-RISK'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
        $this->assertStringNotContainsString('PHPU-1552-JUSTIFICATION', $html);

        // Avec le seul droit Risques : risques et étude, ni processus ni application.
        $this->grant(READ, 0, 0);
        $dossier = $item->dossier();
        $this->assertNotNull($dossier['study']);
        $this->assertCount(1, $dossier['risks']);
        $this->assertNull($dossier['process']);
        $this->assertSame(2, $dossier['hidden']);
    }

    public function testALinkIsRefusedToAnItemOfASectionWithoutItsRight(): void
    {
        [$item] = $this->fullDossier();
        $other = (int) (new Risk())->add(['title' => 'PHPU-1552-OTHER-RISK', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $other);
        $studyId = (int) (new EbiosStudy())->add(['name' => 'PHPU-1552-OTHER-STUDY', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $studyId);

        $this->grant(0, READ, READ);
        $this->assertFalse(
            $item->update(['id' => $item->getID(), 'plugin_grcmanager_ebiosstudies_id' => $studyId]),
            'étude choisie sans le droit Risques'
        );
        $this->grant(READ, READ, READ);
        $this->assertTrue($item->update(['id' => $item->getID(), 'plugin_grcmanager_ebiosstudies_id' => $studyId]));
    }

    public function testTheFrozenDossierIsReadWithTheRiskRightOrByTheDecisionCircuit(): void
    {
        $authority = $this->createTestUser('Ada', 'Autorite1552');
        $stranger = $this->createTestUser('Sam', 'Lecteur1552');
        $this->assertGreaterThan(0, $authority);
        $this->assertGreaterThan(0, $stranger);
        [$item] = $this->fullDossier($authority);
        $this->grant(READ, READ, READ);
        $submitter = (int) $_SESSION['glpiID'];
        $this->assertTrue($item->submitDossier());
        $this->assertTrue($item->getFromDB($item->getID()));
        $documentId = (int) $item->fields['documents_id'];
        $this->assertGreaterThan(0, $documentId);
        $id = (int) $item->getID();

        // Avec le droit Risques : lu par toute personne qui lit le dossier.
        $_SESSION['glpiID'] = $stranger;
        $this->assertTrue(Accreditation::canReadFrozenDossier($id));
        $this->assertTrue(RestrictedDocument::canReadSource($documentId));

        // Sans le droit Risques : seulement l'autorité et la personne qui l'a soumis.
        $this->grant(0, READ, READ);
        $this->assertFalse(Accreditation::canReadFrozenDossier($id));
        $this->assertFalse(RestrictedDocument::canReadSource($documentId));
        $_SESSION['glpiID'] = $authority;
        $this->assertTrue(Accreditation::canReadFrozenDossier($id));
        $_SESSION['glpiID'] = $submitter;
        $this->assertTrue(Accreditation::canReadFrozenDossier($id));

        // Sans la lecture du dossier : personne.
        $_SESSION['glpiactiveprofile'][Accreditation::RIGHTNAME] = 0;
        $this->assertFalse(Accreditation::canReadFrozenDossier($id));
        $this->assertFalse(Accreditation::canReadFrozenDossier(0));
    }
}
