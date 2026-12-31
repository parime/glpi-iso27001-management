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

use Document;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\PhysicalSecurityCheck;
use GlpiPlugin\Grcmanager\PhysicalSecurityReport;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules as Rules;
use Location;

/**
 * Issue #2004 : rapport de l'évaluation d'un site archivé comme preuve sur les mesures A.7.x, et lien PDF
 * de l'onglet du lieu. Sites fictifs.
 */
final class PhysicalSecurityReportTest extends GrcmanagerIntegrationTestCase
{
    private PhysicalSecurityAssessment $assessment;

    private int $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = (int) (new Location())->add(['name' => 'PHPUnit Site archivé', 'entities_id' => 0]);
        $this->assessment = new PhysicalSecurityAssessment();
        $this->assertGreaterThan(0, (int) $this->assessment->add([
            'locations_id' => $this->site, 'entities_id' => 0, 'assessment_date' => '2026-03-02',
        ]));
        $this->setState('A.7.1', Rules::STATE_COMPLIANT);
        $this->setState('A.7.2', Rules::STATE_NONCOMPLIANT);
    }

    /** @return array<string, mixed> */
    private function line(string $code): array
    {
        return array_column(PhysicalSecurityCheck::getLines($this->assessment->getID()), null, 'code')[$code];
    }

    private function setState(string $code, string $state): void
    {
        $this->assertTrue(PhysicalSecurityCheck::updateLine(
            $this->assessment,
            (int) $this->line($code)['id'],
            ['state' => $state]
        ));
    }

    private function complete(): void
    {
        $this->assertTrue($this->assessment->update([
            'id' => $this->assessment->getID(), 'status' => Rules::STATUS_COMPLETED,
        ]));
        $this->assessment->getFromDB($this->assessment->getID());
    }

    public function testOnlyACompletedAssessmentIsArchived(): void
    {
        $this->assertFalse(PhysicalSecurityReport::cardData($this->assessment)['ready']);
        $result = PhysicalSecurityReport::archive($this->assessment);
        $this->assertSame(PhysicalSecurityReport::ERROR_NOT_READY, $result['error']);
        $this->assertNotSame('', PhysicalSecurityReport::message($result));
        $this->assertSame([], PhysicalSecurityReport::archives($this->assessment));
    }

    public function testArchiveJoinsTheReportToTheAssessedControls(): void
    {
        $this->complete();
        $result = PhysicalSecurityReport::archive($this->assessment);
        $this->assertSame('', $result['error']);
        $this->assertSame(2, $result['controls'], 'Mesures évaluées seulement.');
        $this->assertStringContainsString('2', PhysicalSecurityReport::message($result));

        $ids = EntityPerimeter::controlIdsByCode(0);
        $documentsId = $result['documents_id'];
        $this->assertTrue(Evidence::isDocumentLinked(Control::class, $ids['A.7.1'], $documentsId));
        $this->assertTrue(Evidence::isDocumentLinked(Control::class, $ids['A.7.2'], $documentsId));
        $this->assertFalse(Evidence::isDocumentLinked(Control::class, $ids['A.7.3'], $documentsId));

        $document = new Document();
        $this->assertTrue($document->getFromDB($documentsId));
        $this->assertSame('application/pdf', $document->fields['mime']);
        $this->assertStringContainsString('PHPUnit Site archivé', (string) $document->fields['name']);
        $this->assertSame(
            ['itemtype' => PhysicalSecurityAssessment::class, 'items_id' => $this->assessment->getID()],
            RestrictedDocument::sourceOf($documentsId)
        );
        $card = PhysicalSecurityReport::cardData($this->assessment);
        $this->assertTrue($card['can_archive'] && $card['ready']);
        $this->assertSame([2], array_column($card['archives'], 'controls'));

        // Sans le droit de lire l'évaluation, le rapport ne se lit pas non plus depuis la mesure.
        $right = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        try {
            $this->assertFalse(Evidence::canReadDocument($documentsId));
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $right;
        }
        $this->assertTrue(Evidence::canReadDocument($documentsId));

        $this->assertFalse(
            $this->assessment->delete(['id' => $this->assessment->getID()], true),
            'Une évaluation qui porte une preuve archivée ne disparaît pas.'
        );
        $this->assertTrue($document->delete(['id' => $documentsId], true));
        $this->assertTrue($this->assessment->delete(['id' => $this->assessment->getID()], true));
    }

    public function testArchiveNeedsTheRightOnTheControlsAndTheDocuments(): void
    {
        $this->complete();
        foreach ([SectionRights::CONTROL, SectionRights::ASSET] as $name) {
            $right = $_SESSION['glpiactiveprofile'][$name];
            $_SESSION['glpiactiveprofile'][$name] = $name === SectionRights::CONTROL ? READ : 0;
            try {
                $this->assertFalse(PhysicalSecurityReport::canArchive());
                $result = PhysicalSecurityReport::archive($this->assessment);
                $this->assertSame(PhysicalSecurityReport::ERROR_FAILED, $result['error']);
                $this->assertNotSame('', PhysicalSecurityReport::message($result));
            } finally {
                $_SESSION['glpiactiveprofile'][$name] = $right;
            }
        }
        $this->assertSame([], PhysicalSecurityReport::archives($this->assessment));
    }

    public function testControlsOfAnotherEntityAreLeftAside(): void
    {
        $this->complete();
        $child = $this->createTestEntity(0, 'PHPUnit filiale ' . random_int(1000, 9999));
        global $DB;
        $DB->update(PhysicalSecurityAssessment::getTable(), ['entities_id' => $child], [
            'id' => $this->assessment->getID(),
        ]);
        $this->assessment->getFromDB($this->assessment->getID());
        $saved = $_SESSION;
        $_SESSION['glpiactiveentities'] = [$child];
        $_SESSION['glpiactiveentities_string'] = (string) $child;
        $_SESSION['glpiactive_entity'] = $child;
        try {
            // La filiale suit la SoA de la racine, que la personne ne peut pas modifier.
            $result = PhysicalSecurityReport::archive($this->assessment);
            $this->assertSame(PhysicalSecurityReport::ERROR_NO_CONTROL, $result['error']);
            $this->assertNotSame('', PhysicalSecurityReport::message($result));
        } finally {
            $_SESSION = $saved;
        }
    }

    public function testArchivedReportKeepsOnlyTheNumberOfTheNonconformity(): void
    {
        global $DB;

        $finding = new Nonconformity();
        $findingId = (int) $finding->add([
            'title' => 'PHPUnit constat réservé', 'entities_id' => 0, 'severity' => 'major',
            'finding_type' => 'nonconformity',
        ]);
        $this->assertGreaterThan(0, $findingId);
        $DB->update(PhysicalSecurityCheck::TABLE, ['plugin_grcmanager_nonconformities_id' => $findingId], [
            'id' => (int) $this->line('A.7.2')['id'],
        ]);
        $this->assertStringContainsString(
            'PHPUnit constat réservé',
            PhysicalSecurityAssessment::renderPdf($this->assessment)
        );
        $archived = PhysicalSecurityAssessment::renderPdf($this->assessment, true);
        $this->assertStringNotContainsString('PHPUnit constat réservé', $archived);
        $this->assertStringContainsString('#' . $findingId, $archived);
    }

    public function testSiteTabLinksThePdfOfEachAssessment(): void
    {
        $location = new Location();
        $location->getFromDB($this->site);
        ob_start();
        $shown = PhysicalSecurityAssessment::displayTabContentForItem($location);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString(
            'physicalsecurityassessment.pdf.php?id=' . $this->assessment->getID(),
            $html
        );
    }
}
