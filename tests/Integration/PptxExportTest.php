<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use DOMDocument;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\Pptx\ManagementReviewDeck;
use GlpiPlugin\Grcmanager\Pptx\PptxWriter;
use GlpiPlugin\Grcmanager\Pptx\RiskCommitteeDeck;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;
use ZipArchive;

/**
 * Issue #1451 : revue de direction et rapport au comité des risques en PowerPoint. Les diaporamas
 * sont des archives valides, reprennent les données du PDF et rien de ce que la personne ne peut
 * pas lire. Aucune assertion sur un libellé traduit : seulement sur les données fictives du test.
 */
final class PptxExportTest extends GrcmanagerIntegrationTestCase
{
    private function risk(string $title, string $probability, string $impact): int
    {
        $id = (int) (new Risk())->add([
            'title' => $title, 'category' => 'technical', 'entities_id' => 0,
            'treatment' => 'mitigate', 'probability' => $probability, 'impact' => $impact,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * Textes de toutes les diapositives, dans l'ordre ; vérifie au passage que l'archive et chaque
     * partie XML sont valides.
     *
     * @return list<string> texte de chaque diapositive
     */
    private function slides(PptxWriter $writer): array
    {
        $path = (string) tempnam(GLPI_TMP_DIR, 'pptx-test-');
        try {
            file_put_contents($path, $writer->render());
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            $texts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $dom = new DOMDocument();
                $this->assertTrue(@$dom->loadXML((string) $zip->getFromName($name), LIBXML_NONET), $name);
                if (preg_match('~^ppt/slides/slide(\d+)\.xml$~', $name, $m) === 1) {
                    $texts[(int) $m[1]] = $dom->textContent;
                }
            }
            $zip->close();
            ksort($texts);

            return array_values($texts);
        } finally {
            @unlink($path);
        }
    }

    public function testCommitteeDeckListsOverdueActionsOfTheCurrentQuarter(): void
    {
        $today = date('Y-m-d');
        $riskId = $this->risk('Risque fictif 1451 comite', 'certain', 'critical');
        $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add([
            'plugin_grcmanager_risks_id' => $riskId, 'description' => 'Action fictive 1451 a replanifier',
            'status' => 'planned', 'due_date' => date('Y-m-d', strtotime('-3 days')),
        ]));

        $quarter = RiskCommitteeRules::quarterOf($today);
        $report = RiskCommitteeReport::report(0, $quarter, $today);
        $overdue = RiskCommitteeDeck::overdueActions(['entities_id' => RiskIndicator::perimeter(0)], $today);
        $this->assertContains('Action fictive 1451 a replanifier', array_column($overdue, 'description'));

        $writer = RiskCommitteeDeck::build($report, $overdue);
        $slides = $this->slides($writer);
        // Titre, chiffres clés, KRI, deux cartes (risques SI et fournisseurs), actions, décisions.
        $this->assertGreaterThanOrEqual(7, count($slides));
        $this->assertStringContainsString((string) $report['entity'], $slides[0]);
        $this->assertStringContainsString('Action fictive 1451 a replanifier', implode("\n", $slides));
        $this->assertStringContainsString('Risque fictif 1451 comite', implode("\n", $slides));
    }

    public function testCommitteeDeckLeavesOutRegistersTheUserCannotRead(): void
    {
        $today = date('Y-m-d');
        $this->risk('Risque fictif 1451 masque', 'certain', 'critical');
        $quarter = RiskCommitteeRules::quarterOf($today);
        $full = count($this->slides(RiskCommitteeDeck::build(RiskCommitteeReport::report(0, $quarter, $today), null)));

        $right = Risk::$rightname;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        try {
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $report = RiskCommitteeReport::report(0, $quarter, $today);
            $this->assertNull($report['risks']);
            $slides = $this->slides(RiskCommitteeDeck::build($report, null));
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
        // Sans le registre des risques : une carte des risques de moins, aucun titre de risque.
        $this->assertLessThan($full, count($slides));
        $this->assertStringNotContainsString('Risque fictif 1451 masque', implode("\n", $slides));
    }

    public function testManagementReviewDeckFollowsThePeriodAndTheReview(): void
    {
        $review = new ManagementReview();
        $id = (int) $review->add([
            'title'       => 'Revue fictive 1451',
            'status'      => 'planned',
            'review_date' => date('Y-m-d'),
            'decisions'   => "- Décision fictive 1451 & \"citée\"\n",
        ]);
        $this->assertGreaterThan(0, $id);
        $review->getFromDB($id);
        $this->risk('Risque fictif 1451 revue', 'possible', 'high');

        $start = date('Y-m-d', strtotime('-90 days'));
        $end = date('Y-m-d');
        $slides = $this->slides(ManagementReviewDeck::build($review, $start, $end));
        // Titre, chiffres clés, objectifs, carte, actions en retard, décisions.
        $this->assertGreaterThanOrEqual(6, count($slides));
        $this->assertStringContainsString('Revue fictive 1451', $slides[0]);
        $this->assertStringContainsString(\Html::convDate($start), $slides[0]);
        // Décision notée sur la revue, texte échappé puis relu tel quel.
        $this->assertStringContainsString('Décision fictive 1451 & "citée"', $slides[count($slides) - 1]);
    }
}
