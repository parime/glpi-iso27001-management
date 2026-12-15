<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\ArchivedReportRightsTables;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SectionRights;

/**
 * Issue #1554 : les rapports PDF archivés se lisent avec les droits de leur contenu. Le stock
 * d'écarts exige le droit « Non-conformités et amélioration » ; le dossier préparatoire de revue
 * de direction exige le droit de chacune de ses parties (toutes pour un dossier archivé avant
 * l'enregistrement de ses parties), et ses sections sont limitées au périmètre de la revue.
 * Aucune assertion ne dépend de la langue.
 */
final class ArchivedReportRightsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedProfile = [];

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        foreach ($this->documents as $documentsId) {
            (new \Document())->delete(['id' => $documentsId], true);
        }
        parent::tearDown();
    }

    private function createReview(string $title, array $extra = []): ManagementReview
    {
        $review = new ManagementReview();
        $id = (int) $review->add($extra + [
            'title'       => $title,
            'status'      => 'planned',
            'review_date' => date('Y-m-d', strtotime('+1 day')),
        ]);
        $this->assertGreaterThan(0, $id);
        $review->getFromDB($id);

        return $review;
    }

    /** Dossier généré et archivé : identifiant de son Document. */
    private function archiveDossier(ManagementReview $review): int
    {
        global $DB;

        $dossierId = ManagementReviewDossier::generate($review, date('Y-m-d', strtotime('-1 year')), date('Y-m-d'));
        $this->assertGreaterThan(0, $dossierId);
        $row = $DB->request(['FROM' => ManagementReviewDossier::TABLE, 'WHERE' => ['id' => $dossierId]])->current();
        $documentsId = (int) $row['documents_id'];
        $this->documents[] = $documentsId;

        return $documentsId;
    }

    public function testGapStockArchiveNeedsTheImprovementRight(): void
    {
        global $DB;

        $documentsId = GapStockReport::archive(GapStockReport::filters([]));
        $this->assertGreaterThan(0, $documentsId);
        $this->documents[] = $documentsId;
        $source = RestrictedDocument::sourceOf($documentsId);
        $this->assertNotNull($source);
        $this->assertSame(GapStockReport::class, $source['itemtype']);

        $this->assertTrue(RestrictedDocument::canReadSource($documentsId));
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;
        $this->assertFalse(RestrictedDocument::canReadSource($documentsId), 'Lecture de l\'exigence seule.');
        $this->assertFalse((new \Document())->can($documentsId, READ));
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['glpiactiveprofile'][IsmsRequirement::RIGHTNAME] = 0;
        $this->assertFalse(RestrictedDocument::canReadSource($documentsId), 'Droit de la rubrique seul.');
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;

        // Rapport archivé avant la correction : source « exigence du SMSI », reprise par la migration.
        $DB->update(
            RestrictedDocument::TABLE,
            ['itemtype' => IsmsRequirement::class],
            ['documents_id' => $documentsId]
        );
        ArchivedReportRightsTables::migrate(new \Migration(PLUGIN_GRCMANAGER_VERSION));
        $row = $DB->request(['FROM' => RestrictedDocument::TABLE, 'WHERE' => ['documents_id' => $documentsId]])
            ->current();
        $this->assertSame(GapStockReport::class, $row['itemtype']);
        $this->assertSame(0, countElementsInTable(RestrictedDocument::TABLE, ['itemtype' => IsmsRequirement::class]));
    }

    public function testDossierArchiveNeedsTheRightOfEachOfItsParts(): void
    {
        global $DB;

        $review = $this->createReview('PHPUnit 1554 revue complete');
        $documentsId = $this->archiveDossier($review);
        $stored = $DB->request([
            'FROM'  => ArchivedReportRightsTables::PARTS,
            'WHERE' => ['documents_id' => $documentsId],
        ])->current();
        $parts = json_decode((string) $stored['parts'], true);
        $this->assertContains('risks', $parts);
        $this->assertContains('audits', $parts);

        $this->assertTrue(RestrictedDocument::canReadSource($documentsId), 'Tous les droits.');
        foreach ([SectionRights::RISK, SectionRights::AUDIT, SectionRights::IMPROVEMENT] as $right) {
            $_SESSION['glpiactiveprofile'] = $this->savedProfile;
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertFalse(RestrictedDocument::canReadSource($documentsId), "Sans le droit $right.");
        }

        // Dossier généré sans le droit des risques : il ne les contient pas, et se lit sans ce droit.
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['glpiactiveprofile'][SectionRights::RISK] = 0;
        $partial = $this->archiveDossier($this->createReview('PHPUnit 1554 revue partielle'));
        $this->assertTrue(RestrictedDocument::canReadSource($partial));

        // Dossier archivé avant l'enregistrement de ses parties : toutes sont exigées.
        $DB->delete(ArchivedReportRightsTables::PARTS, ['documents_id' => $partial]);
        $this->assertFalse(RestrictedDocument::canReadSource($partial));
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $this->assertTrue(RestrictedDocument::canReadSource($partial));
        $this->assertFalse(ManagementReviewDossier::canReadPart('unknown'));
    }

    public function testDossierSectionsFollowTheReviewPerimeter(): void
    {
        $inside = $this->createTestEntity(0, 'PHPUnit 1554 entite revue');
        $outside = $this->createTestEntity(0, 'PHPUnit 1554 autre entite');
        $before = $_SESSION['glpiactiveentities'];
        foreach ([$inside => 'PHPUnit 1554 objectif revue', $outside => 'PHPUnit 1554 objectif autre'] as $e => $t) {
            $this->assertGreaterThan(0, (int) (new Objective())->add([
                'title'        => $t,
                'entities_id'  => $e,
                'is_recursive' => 0,
            ]));
        }
        $review = $this->createReview('PHPUnit 1554 revue entite', ['entities_id' => $inside, 'is_recursive' => 0]);
        $this->assertSame($inside, (int) $review->fields['entities_id']);

        $data = ManagementReviewDossier::collect($review, date('Y-m-d', strtotime('-1 year')), date('Y-m-d'));
        $sections = array_column($data['sections'], null, 'key');
        $titles = array_column($sections['objectives']['data']['objectives'], 'title');
        $this->assertContains('PHPUnit 1554 objectif revue', $titles);
        $this->assertNotContains('PHPUnit 1554 objectif autre', $titles);
        $this->assertSame($before, $_SESSION['glpiactiveentities'], 'Entités de la session rétablies.');

        // Hors session (tâche sans entités), le calcul n'est pas restreint.
        $saved = $_SESSION['glpiactiveentities'];
        unset($_SESSION['glpiactiveentities']);
        try {
            $this->assertSame(7, ManagementReviewDossier::withinReviewPerimeter($review, static fn (): int => 7));
        } finally {
            $_SESSION['glpiactiveentities'] = $saved;
        }
    }
}
