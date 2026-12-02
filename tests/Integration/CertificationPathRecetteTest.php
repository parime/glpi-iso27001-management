<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Training;

/**
 * Recette des parcours de certification : défauts relevés en parcourant les écrans et les exports.
 */
final class CertificationPathRecetteTest extends GrcmanagerIntegrationTestCase
{
    /**
     * Le titre tient lieu de nom : l'en-tête de la fiche et les listes déroulantes affichaient « N/A ».
     */
    public function testTitledItemsShowTheirTitleAsName(): void
    {
        foreach ([ManagementReview::class, Training::class, Objective::class, ComplianceObligation::class] as $class) {
            $this->assertSame('title', $class::getNameField(), $class);
        }

        $review = new ManagementReview();
        $id = (int) $review->add(['title' => 'Revue fictive de recette', 'review_date' => '2026-01-15']);
        $this->assertGreaterThan(0, $id);
        $review->getFromDB($id);
        $this->assertSame('Revue fictive de recette', $review->getName());
    }

    /**
     * Une revue datée dans le futur n'a pas encore eu lieu : elle n'ouvre pas la période du dossier
     * de la revue suivante (sinon une période d'un seul jour).
     */
    public function testFutureReviewIsNotThePreviousReview(): void
    {
        $held = date('Y-m-d', strtotime('-300 days'));
        foreach ([$held, date('Y-m-d', strtotime('+9 days'))] as $date) {
            $this->assertGreaterThan(0, (int) (new ManagementReview())->add([
                'title' => 'Revue fictive ' . $date, 'review_date' => $date,
            ]));
        }
        $next = new ManagementReview();
        $nextId = (int) $next->add([
            'title' => 'Revue fictive suivante', 'review_date' => date('Y-m-d', strtotime('+10 days')),
        ]);
        $next->getFromDB($nextId);

        $previous = (string) $next->previousReviewDate();
        $this->assertGreaterThanOrEqual($held, $previous);
        $this->assertLessThanOrEqual(date('Y-m-d'), $previous);
    }

    /**
     * L'en-tête du PDF d'un plan de continuité affichait « Périmètre : 1 » (booléen au lieu du nom de
     * l'entité).
     */
    public function testContinuityPlanPdfDoesNotPrintABooleanPerimeter(): void
    {
        $plan = new ContinuityPlan();
        $id = (int) $plan->add(['name' => 'Plan fictif de recette', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $plan->getFromDB($id);

        $html = $plan->pdfHtml();
        $this->assertStringContainsString('Plan fictif de recette', $html);
        $this->assertDoesNotMatchRegularExpression('/grcmanager-pdf-meta">[^<]*:\s*1\s*</', $html);
    }
}
