<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Install\LegitimateInterestTables as Tables;
use GlpiPlugin\Grcmanager\LegitimateInterest;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Privacy\LegitimateInterestRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Session;

/**
 * Issue #1898 : analyse d'intérêt légitime (RGPD, article 6.1.f). Données fictives.
 */
final class LegitimateInterestTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profile;
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function activity(array $input = []): ProcessingActivity
    {
        $activity = new ProcessingActivity();
        $id = (int) $activity->add($input + [
            'name' => 'PHPUnit traitement LIA', 'entities_id' => 0, 'purpose' => 'Finalité fictive LIA',
            'legal_basis' => 'legitimate_interests',
        ]);
        $this->assertGreaterThan(0, $id);
        $activity->getFromDB($id);

        return $activity;
    }

    /** @return array<string, mixed> */
    private function completeForm(): array
    {
        return [
            'answers'           => array_fill_keys(
                array_merge(...array_values(Rules::QUESTIONS)),
                'Réponse fictive LIA'
            ),
            'conclusion'        => 'valid',
            'conclusion_detail' => 'Motif fictif',
            'dpo_opinion'       => 'Avis fictif',
        ];
    }

    private function tabHtml(ProcessingActivity $activity): string
    {
        ob_start();
        LegitimateInterest::displayTabContentForItem($activity);

        return (string) ob_get_clean();
    }

    public function testApprovalFreezesAVersionThatSurvivesReopening(): void
    {
        $activity = $this->activity();
        $id = (int) $activity->getID();

        // Brouillon incomplet : enregistré, mais pas approuvable.
        $this->assertTrue(LegitimateInterest::saveForm($id, ['answers' => ['interest' => 'Un intérêt']]));
        $item = LegitimateInterest::forActivity($id);
        $this->assertNotNull($item);
        $this->assertFalse($item->approve());

        $this->assertTrue(LegitimateInterest::saveForm($id, $this->completeForm()));
        $this->assertSame(1, countElementsInTable(Tables::ASSESSMENTS, [LegitimateInterest::ACTIVITY_FK => $id]));
        $item = LegitimateInterest::forActivity($id);
        $this->assertNotEmpty($item->fields['date_dpo_opinion']);

        // Le statut ne se force pas par une mise à jour ordinaire.
        $item->update(['id' => (int) $item->getID(), 'status' => 'approved', 'users_id_approval' => 2]);
        $this->assertSame('draft', LegitimateInterest::forActivity($id)->fields['status']);

        $this->assertTrue($item->approve());
        $item = LegitimateInterest::forActivity($id);
        $this->assertSame('approved', $item->fields['status']);
        $this->assertSame((int) Session::getLoginUserID(), (int) $item->fields['users_id_approval']);
        $this->assertFalse($item->approve(), 'Déjà approuvée.');

        // Figée : un nouvel envoi est refusé, par le formulaire comme par une mise à jour directe.
        $this->assertFalse(LegitimateInterest::saveForm($id, ['conclusion' => 'not_valid'] + $this->completeForm()));
        $this->assertFalse($item->update(['id' => (int) $item->getID(), 'conclusion' => 'not_valid']));
        $this->assertSame('valid', LegitimateInterest::forActivity($id)->fields['conclusion']);

        $versions = LegitimateInterest::versionRows((int) $item->getID());
        $this->assertCount(1, $versions);
        $pdf = LegitimateInterest::frozenPdf($id, 1);
        $this->assertNotNull($pdf);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame($versions[0]['sha256'], hash('sha256', $pdf));
        $this->assertNull(LegitimateInterest::frozenPdf($id, 2));
        $documentsId = (int) $versions[0]['documents_id'];
        $source = RestrictedDocument::sourceOf($documentsId);
        $this->assertSame(LegitimateInterest::class, $source['itemtype'] ?? null);
        $this->assertTrue(RestrictedDocument::canReadSource($documentsId));

        // Rouvrir retire l'approbation ; la version approuvée reste, la suivante a le numéro 2.
        $this->assertTrue($item->reopen());
        $item = LegitimateInterest::forActivity($id);
        $this->assertSame('draft', $item->fields['status']);
        $this->assertEmpty($item->fields['date_approval']);
        $this->assertNotNull(LegitimateInterest::frozenPdf($id, 1));
        $this->assertTrue($item->approve());
        $this->assertSame(
            [2, 1],
            array_map('intval', array_column(LegitimateInterest::versionRows((int) $item->getID()), 'version'))
        );

        // Supprimer définitivement la fiche supprime son analyse, ses versions et leurs PDF.
        $activity->delete(['id' => $id], true);
        $this->assertNull(LegitimateInterest::forActivity($id));
        $this->assertSame([], LegitimateInterest::versionRows((int) $item->getID()));
        $this->assertFalse((new Document())->getFromDB($documentsId));
    }

    public function testGapsAppearInTheRegisterConsistencyAndExport(): void
    {
        $activity = $this->activity();
        $id = (int) $activity->getID();
        $gapIds = static fn (string $rule): array => array_map(
            static fn (array $gap): int => (int) $gap['id'],
            ConsistencyCheck::run('2099-01-01')[$rule]['gaps']
        );
        $export = static fn (): array => array_values(array_filter(
            ProcessingActivity::registerRows(),
            static fn (array $row): bool => $row['name'] === 'PHPUnit traitement LIA'
        ))[0];

        $this->assertContains(Rules::GAP_MISSING, $activity->getChecks());
        $this->assertSame('', $export()['legitimate_interest']);
        // La liste de GLPI ne donne qu'une partie des colonnes : même écart.
        $this->assertSame([Rules::GAP_MISSING], LegitimateInterest::gapsOf([
            'id' => $id, 'legal_basis' => 'legitimate_interests', 'status' => 'draft', 'role' => 'controller',
        ]));

        LegitimateInterest::saveForm($id, $this->completeForm());
        $this->assertTrue(LegitimateInterest::forActivity($id)->approve());
        $this->assertNotContains(Rules::GAP_MISSING, $activity->getChecks());
        $this->assertNotSame('', $export()['legitimate_interest']);
        $evidence = LegitimateInterest::evidence('A.5.34');
        $this->assertGreaterThanOrEqual(1, $evidence['valid'] ?? 0);
        $this->assertNull(LegitimateInterest::evidence('A.5.1'));

        // Une revue ne remet pas l'analyse en cause, un changement de finalité si.
        $activity->update(['id' => $id, 'last_review_date' => date('Y-m-d')]);
        $activity->getFromDB($id);
        $this->assertNotContains(Rules::GAP_OUTDATED, $activity->getChecks());
        $activity->update(['id' => $id, 'purpose' => 'Autre finalité fictive']);
        $activity->getFromDB($id);
        $this->assertContains(Rules::GAP_OUTDATED, $activity->getChecks());
        $this->assertStringContainsString('grc-lia-outdated', $this->tabHtml($activity));
        $this->assertContains($id, $gapIds('processing_lia_outdated'));
        $this->assertNotContains($id, $gapIds('processing_lia_missing'));

        $activity->delete(['id' => $id], true);
    }

    public function testMySpaceShowsTheAssessmentToTheOwner(): void
    {
        $usersId = (int) Session::getLoginUserID();
        $activity = $this->activity(['users_id' => $usersId]);
        $id = (int) $activity->getID();
        $mine = static fn (): array => array_values(array_filter(
            MySpaceProvider::items($usersId, date('Y-m-d')),
            static fn (array $item): bool => $item['source'] === 'legitimate_interest' && $item['id'] === $id
        ));
        $this->assertCount(1, $mine());

        // Responsable métier retiré : seul le DPO désigné est sollicité, jusqu'à son avis.
        $activity->update(['id' => $id, 'users_id' => 0]);
        $this->assertCount(0, $mine());
        LegitimateInterest::saveForm($id, ['users_id_dpo' => $usersId]);
        $this->assertCount(1, $mine());
        LegitimateInterest::saveForm($id, ['users_id_dpo' => $usersId, 'dpo_opinion' => 'Avis fictif']);
        $this->assertCount(0, $mine());

        // Même responsable, sans le droit du registre : rien.
        $activity->update(['id' => $id, 'users_id' => $usersId]);
        $this->assertCount(1, $mine());
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = 0;
        $this->assertCount(0, $mine());
        $_SESSION['glpiactiveprofile'] = $this->profile;
        $activity->delete(['id' => $id], true);
    }

    public function testTabFollowsTheLegalBasisAndTheRight(): void
    {
        $other = $this->activity(['name' => 'PHPUnit traitement contrat', 'legal_basis' => 'contract']);
        $this->assertSame('', (new LegitimateInterest())->getTabNameForItem($other));
        $this->assertFalse(LegitimateInterest::displayTabContentForItem($other));

        $activity = $this->activity();
        $id = (int) $activity->getID();
        $this->assertNotSame('', (new LegitimateInterest())->getTabNameForItem($activity));
        LegitimateInterest::saveForm($id, ['safeguards' => '<img src=x onerror=alert(1)>'] + $this->completeForm());
        $html = $this->tabHtml($activity);
        $this->assertStringContainsString('Réponse fictive LIA', $html);
        $this->assertStringContainsString('name="save"', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $report = LegitimateInterest::renderReport($activity, LegitimateInterest::forActivity($id)->fields);
        $this->assertStringContainsString('Finalité fictive LIA', $report);
        $this->assertStringNotContainsString('<img src=x', $report);

        // Lecture seule : contenu visible, sans bouton.
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = READ;
        $readOnly = $this->tabHtml($activity);
        $this->assertStringContainsString('Réponse fictive LIA', $readOnly);
        $this->assertStringNotContainsString('name="save"', $readOnly);
        $this->assertStringNotContainsString('name="approve"', $readOnly);

        // Sans droit : ni onglet, ni contenu, ni preuve.
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = 0;
        $this->assertSame('', (new LegitimateInterest())->getTabNameForItem($activity));
        $this->assertFalse(LegitimateInterest::displayTabContentForItem($activity));
        $this->assertNull(LegitimateInterest::evidence('A.5.34'));
        $this->assertFalse(LegitimateInterest::forActivity($id)->can(
            (int) LegitimateInterest::forActivity($id)->getID(),
            READ
        ));
        $_SESSION['glpiactiveprofile'] = $this->profile;

        // Base légale changée : l'analyse reste consultable, sans être modifiable.
        $activity->update(['id' => $id, 'legal_basis' => 'consent']);
        $activity->getFromDB($id);
        $kept = $this->tabHtml($activity);
        $this->assertStringContainsString('grc-lia-not-concerned', $kept);
        $this->assertStringNotContainsString('name="save"', $kept);
        $this->assertFalse(LegitimateInterest::forActivity($id)->approve());

        $activity->delete(['id' => $id], true);
        $other->delete(['id' => (int) $other->getID()], true);
    }
}
