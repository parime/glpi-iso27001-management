<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemImpact;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\Install\AiSystemImpactTables as Tables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiImpactRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1889 : évaluations d'impact des systèmes d'IA. Données fictives.
 */
final class AiSystemImpactTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'];
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        $this->enable([FrameworkSelection::AI_ACT, FrameworkSelection::ISO42001]);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profile;
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    /** @param list<string> $frameworks */
    private function enable(array $frameworks): void
    {
        $others = array_diff($this->savedFrameworks, [FrameworkSelection::AI_ACT, FrameworkSelection::ISO42001]);
        FrameworkConfig::save(array_values(array_merge($others, $frameworks)));
    }

    /** @param array<string, mixed> $input */
    private function system(array $input = []): AiSystem
    {
        $system = new AiSystem();
        $id = (int) $system->add($input + [
            'name' => 'PHPUnit système impact', 'entities_id' => 0, 'org_role' => 'deployer',
            'risk_category' => 'high', 'status' => 'evaluation', 'purpose' => 'Usage fictif impact',
        ]);
        $this->assertGreaterThan(0, $id);
        $system->getFromDB($id);

        return $system;
    }

    /** @return array<string, mixed> */
    private function completeForm(string $kind = Rules::KIND_FRIA): array
    {
        return [
            'ground'            => $kind === Rules::KIND_FRIA ? 'public_body' : '',
            'ground_detail'     => 'Situation fictive',
            'answers'           => array_fill_keys(
                array_merge(...array_values(Rules::steps($kind))),
                'Réponse fictive impact'
            ),
            'rights'            => ['dignity'],
            'conclusion'        => 'conditions',
            'conclusion_detail' => 'Motif fictif',
        ];
    }

    private function tabHtml(AiSystem $system, string $kind = Rules::KIND_FRIA): string
    {
        ob_start();
        AiSystemImpact::displayTabContentForItem($system, Rules::TABS[$kind]);

        return (string) ob_get_clean();
    }

    public function testApprovalFreezesAVersionAndPurgeRemovesIt(): void
    {
        $system = $this->system();
        $id = (int) $system->getID();
        $this->assertStringContainsString('Usage fictif impact', $this->tabHtml($system));
        $this->assertNull(AiSystemImpact::forSystem($id, Rules::KIND_FRIA), 'Proposer n\'enregistre rien.');

        $draft = ['answers' => ['process' => 'Un usage']];
        $this->assertTrue(AiSystemImpact::saveForm($system, Rules::KIND_FRIA, $draft));
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertNotNull($item);
        $this->assertFalse($item->approve());

        $this->assertTrue(AiSystemImpact::saveForm($system, Rules::KIND_FRIA, $this->completeForm()));
        $this->assertSame(1, countElementsInTable(Tables::ASSESSMENTS, [AiSystemImpact::SYSTEM_FK => $id]));
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);

        // Ni le statut ni le type ne se forcent par une mise à jour ordinaire.
        $item->update([
            'id' => (int) $item->getID(), 'status' => 'approved', 'kind' => 'iso42001', 'workflowUpdate' => 1,
        ]);
        $this->assertSame('draft', AiSystemImpact::forSystem($id, Rules::KIND_FRIA)->fields['status']);

        $this->assertTrue($item->approve());
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertSame('approved', $item->fields['status']);
        $refused = ['conclusion' => 'not_acceptable'] + $this->completeForm();
        $this->assertFalse(AiSystemImpact::saveForm($system, Rules::KIND_FRIA, $refused));
        $this->assertSame('conditions', AiSystemImpact::forSystem($id, Rules::KIND_FRIA)->fields['conclusion']);

        $version = AiSystemImpact::versionRows((int) $item->getID())[0];
        $pdf = $item->frozenVersion(1);
        $this->assertNotNull($pdf);
        $this->assertSame($version['sha256'], hash('sha256', $pdf));
        $documentsId = (int) $version['documents_id'];
        $this->assertSame(AiSystemImpact::class, RestrictedDocument::sourceOf($documentsId)['itemtype'] ?? null);
        $this->assertTrue(RestrictedDocument::canReadSource($documentsId));

        // Notification : une date notée, jamais future, effaçable.
        $this->assertFalse($item->recordNotification('2099-01-01', 'Autorité fictive'));
        $this->assertTrue($item->recordNotification('2026-01-02', 'Autorité fictive'));
        $this->assertSame(
            '2026-01-02',
            AiSystemImpact::versionRows((int) $item->getID())[0]['date_notification']
        );
        $this->assertStringContainsString('Autorité fictive', $this->tabHtml($system));
        $this->assertTrue($item->recordNotification('', ''));
        $this->assertNull(AiSystemImpact::versionRows((int) $item->getID())[0]['date_notification']);

        $this->assertTrue($item->reopen());
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertFalse($item->recordNotification('2026-01-02', ''), 'Seulement une version en vigueur.');
        $this->assertNotNull($item->frozenVersion(1));
        $this->assertTrue($item->approve());
        $this->assertCount(2, AiSystemImpact::versionRows((int) $item->getID()));

        // Issue #2056 : PDF figé absent du disque, signalé sans lien ; la version reste connue.
        $this->assertStringNotContainsString('grc-document-missing', $this->tabHtml($system));
        $frozen = new Document();
        $this->assertTrue($frozen->getFromDB($documentsId));
        unlink(GLPI_DOC_DIR . '/' . $frozen->fields['filepath']);
        $this->assertNull($item->frozenVersion(1));
        $this->assertTrue($item->hasVersion(1));
        $this->assertFalse($item->hasVersion(9));
        $this->assertStringContainsString('grc-document-missing', $this->tabHtml($system));

        $system->delete(['id' => $id], true);
        $this->assertNull(AiSystemImpact::forSystem($id, Rules::KIND_FRIA));
        $this->assertSame([], AiSystemImpact::versionRows((int) $item->getID()));
        $this->assertFalse((new Document())->getFromDB($documentsId));
    }

    public function testDpiaIsReusedAndStaysHiddenWithoutTheGdprRight(): void
    {
        $activity = new ProcessingActivity();
        $activityId = (int) $activity->add([
            'name' => 'PHPUnit traitement secret', 'entities_id' => 0, 'purpose' => 'Finalité fictive',
        ]);
        $this->assertGreaterThan(0, $activityId);
        $scales = [
            'severity' => 2, 'likelihood' => 2, 'residual_severity' => 1, 'residual_likelihood' => 1,
        ];
        $this->assertTrue(Dpia::saveForm($activityId, [
            'description' => 'Description secrète AIPD', 'necessity' => 'Nécessité', 'measures' => 'Mesures secrètes',
            'dpo_opinion' => 'Avis fictif',
            'risks'       => [
                'illegitimate_access' => $scales, 'unwanted_change' => $scales, 'disappearance' => $scales,
            ],
        ]));
        $system = $this->system([Dpia::ACTIVITY_FK => $activityId]);
        $id = (int) $system->getID();
        $form = $this->completeForm();
        $form['answers']['groups'] = '';
        $form['dpia_answers'] = ['groups', 'governance'];

        $this->assertTrue(AiSystemImpact::saveForm($system, Rules::KIND_FRIA, $form));
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertSame('["groups"]', $item->fields['dpia_answers']);
        $this->assertStringContainsString('Description secrète AIPD', $this->tabHtml($system));
        $this->assertFalse($item->approve(), 'AIPD pas encore approuvée.');
        $this->assertTrue(Dpia::forActivity($activityId)->approve());

        // Sans le droit du registre des traitements : rien de l'AIPD, et pas de nouveau renvoi.
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = 0;
        $html = $this->tabHtml($system);
        $this->assertStringContainsString('Réponse fictive impact', $html);
        $this->assertStringNotContainsString('secrète', $html);
        $this->assertStringNotContainsString('PHPUnit traitement secret', $html);
        $this->assertStringNotContainsString('-dpia"', $html);
        $this->assertFalse($item->approve(), 'AIPD illisible pour cette personne.');
        $this->assertTrue(AiSystemImpact::saveForm(
            $system,
            Rules::KIND_FRIA,
            ['dpia_answers' => ['groups', 'process']] + $form
        ));
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertSame('["groups"]', $item->fields['dpia_answers']);
        $_SESSION['glpiactiveprofile'] = $this->profile;

        $report = AiSystemImpact::renderReport($system, $item->fields);
        $this->assertStringContainsString('Réponse fictive impact', $report);
        $this->assertStringNotContainsString('secrète', $report);
        $this->assertStringNotContainsString('PHPUnit traitement secret', $report);
        $this->assertTrue($item->approve());

        $system->delete(['id' => $id], true);
        $activity->delete(['id' => $activityId], true);
    }

    public function testGapsFollowTheFrameworksAndTheSheet(): void
    {
        $system = $this->system();
        $id = (int) $system->getID();
        $gaps = static fn (string $rule): array => array_map(
            static fn (array $gap): int => (int) $gap['id'],
            ConsistencyCheck::run('2099-01-01')[$rule]['gaps'] ?? []
        );
        $this->assertCount(2, AiSystemImpact::gapTexts($system->fields));
        $this->assertContains($id, $gaps('aisystem_impact_missing'));
        $this->assertCount(2, (new AiSystemImpact())->getTabNameForItem($system));

        $this->enable([FrameworkSelection::AI_ACT]);
        $this->assertSame([1], array_keys((new AiSystemImpact())->getTabNameForItem($system)));
        $this->assertFalse(AiSystemImpact::displayTabContentForItem($system, Rules::TABS[Rules::KIND_ISO]));
        $this->assertCount(1, AiSystemImpact::gapTexts($system->fields));

        // Pas concerné : les motifs suffisent, et l'écart disparaît une fois approuvé.
        AiSystemImpact::saveForm($system, Rules::KIND_FRIA, [
            'ground' => Rules::GROUND_NOT_CONCERNED, 'ground_detail' => 'Motif fictif', 'conclusion' => 'acceptable',
        ]);
        $item = AiSystemImpact::forSystem($id, Rules::KIND_FRIA);
        $this->assertSame('', $item->fields['conclusion']);
        $this->assertContains($id, $gaps('aisystem_impact_missing'));
        $this->assertTrue($item->approve());
        $this->assertNotContains($id, $gaps('aisystem_impact_missing'));
        $this->assertFalse(AiSystemImpact::forSystem($id, Rules::KIND_FRIA)->recordNotification('2026-01-02', ''));
        $this->assertGreaterThanOrEqual(1, AiSystemImpact::evidence('A.5.34')['valid'] ?? 0);
        $this->assertNull(AiSystemImpact::evidence('A.5.1'));

        $this->assertTrue($system->update(['id' => $id, 'purpose' => 'Autre usage fictif']));
        $system->getFromDB($id);
        $this->assertContains($id, $gaps('aisystem_impact_outdated'));
        $this->assertStringContainsString('grc-aiimpact-fria-outdated', $this->tabHtml($system));
        $system->delete(['id' => $id], true);
    }

    public function testTabFollowsTheRightAndEscapesInput(): void
    {
        $system = $this->system();
        $id = (int) $system->getID();
        $form = ['consulted' => '<img src=x onerror=alert(1)>'] + $this->completeForm(Rules::KIND_ISO);
        $this->assertTrue(AiSystemImpact::saveForm($system, Rules::KIND_ISO, $form));
        $html = $this->tabHtml($system, Rules::KIND_ISO);
        $this->assertStringContainsString('name="save"', $html);
        $this->assertStringNotContainsString('name="ground"', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $item = AiSystemImpact::forSystem($id, Rules::KIND_ISO);
        $this->assertStringNotContainsString('<img src=x', AiSystemImpact::renderReport($system, $item->fields));

        $_SESSION['glpiactiveprofile'][AiSystem::RIGHTNAME] = READ;
        $readOnly = $this->tabHtml($system, Rules::KIND_ISO);
        $this->assertStringContainsString('Réponse fictive impact', $readOnly);
        $this->assertStringNotContainsString('name="save"', $readOnly);
        $this->assertStringNotContainsString('name="approve"', $readOnly);

        $_SESSION['glpiactiveprofile'][AiSystem::RIGHTNAME] = 0;
        $this->assertSame('', (new AiSystemImpact())->getTabNameForItem($system));
        $this->assertFalse(AiSystemImpact::displayTabContentForItem($system, 2));
        $this->assertNull(AiSystemImpact::evidence('A.5.34'));
        $this->assertFalse($item->can((int) $item->getID(), READ));
        $_SESSION['glpiactiveprofile'] = $this->profile;
        $system->delete(['id' => $id], true);
    }
}
