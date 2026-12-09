<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditions;
use ReflectionMethod;

/**
 * Issue #1429 : conditions « module » et « entité » d'une politique sur une vraie instance. Texte
 * remis selon l'entité du lecteur (avec ou sans sous-entités), blocs d'entité en attente dans le texte
 * figé, aperçu par entité sur la fiche, blocs masqués notés dans le PDF. Aucun texte traduit comparé.
 */
final class PolicyConditionEntityModuleTest extends GrcmanagerIntegrationTestCase
{
    private int $parent = 0;
    private int $child = 0;
    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parent = $this->createTestEntity(0, 'Entite fictive Nord');
        $this->child = $this->createTestEntity($this->parent, 'Entite fictive Nord > Lille');
        $this->other = $this->createTestEntity(0, 'Entite fictive Sud');
        $this->approvalWorkflow(false);
    }

    protected function tearDown(): void
    {
        PolicyConditions::reset();

        parent::tearDown();
    }

    private function approvalWorkflow(bool $enabled): void
    {
        Config::setConfigurationValues(
            PolicyApprovalConfig::CONTEXT,
            [PolicyApprovalConfig::ENABLED_KEY => $enabled ? '1' : '0']
        );
        PolicyConditions::reset();
    }

    private function text(): string
    {
        return "Commun.\n\n[[if entity_tree:{$this->parent}]]\nGroupe Nord.\n[[endif]]\n\n"
            . "[[if entity:{$this->child}]]\nSeulement Lille.\n[[endif]]\n\n"
            . "[[if not entity_tree:{$this->parent}]]\nHors Nord.\n[[endif]]\n\n"
            . "[[if module:policy_approval]]\nCircuit actif.\n[[endif]]";
    }

    private function policy(): Policy
    {
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'       => 'Politique par entite fictive',
            'version'     => '1.0',
            'status'      => 'draft',
            'entities_id' => 0,
            'is_recursive' => 1,
            'description' => $this->text(),
            'users_id'    => 2,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);

        return $policy;
    }

    public function testReadersReceiveTheTextOfTheirEntity(): void
    {
        $policy = $this->policy();

        $nord = $policy->publishedText($this->parent);
        $this->assertStringContainsString('Groupe Nord.', $nord);
        $this->assertStringNotContainsString('Seulement Lille.', $nord);
        $this->assertStringNotContainsString('Hors Nord.', $nord);

        $lille = $policy->publishedText($this->child);
        $this->assertStringContainsString('Groupe Nord.', $lille, 'sous-entité comprise');
        $this->assertStringContainsString('Seulement Lille.', $lille);

        $sud = $policy->publishedText($this->other);
        $this->assertStringContainsString('Hors Nord.', $sud);
        $this->assertStringNotContainsString('Groupe Nord.', $sud);
        $this->assertStringNotContainsString('[[', $sud);
    }

    public function testModuleConditionFollowsTheSetting(): void
    {
        $policy = $this->policy();
        $this->assertStringNotContainsString('Circuit actif.', $policy->renderedText());
        $this->assertSame(1, PolicyConditions::preview($this->text())['hidden']);

        $this->approvalWorkflow(true);
        $this->assertStringContainsString('Circuit actif.', $policy->renderedText());
        $this->assertSame(0, PolicyConditions::preview($this->text())['hidden']);
    }

    public function testApprovedTextKeepsEntityBlocksForTheReaders(): void
    {
        $policy = $this->policy();
        $this->assertTrue($policy->update([
            'id' => $policy->getID(), 'status' => 'approved', 'approval_date' => '2026-02-01',
        ]));
        $policy->getFromDB($policy->getID());
        $approved = (string) $policy->fields['approved_text'];
        $this->assertStringContainsString('[[if entity:' . $this->child . ']]', $approved, 'bloc d\'entité en attente');
        $this->assertStringNotContainsString('module:', $approved, 'bloc de module résolu à l\'approbation');
        $this->assertFalse($policy->renderedChangedSinceApproval());
        $this->assertStringContainsString('Seulement Lille.', $policy->publishedText($this->child));
        $this->assertStringNotContainsString('Seulement Lille.', $policy->publishedText($this->other));
    }

    public function testFormOffersModulesEntitiesAndThePreviewEntity(): void
    {
        $policy = $this->policy();
        ob_start();
        $policy->showForm($policy->getID());
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('value="module:policy_approval"', $html);
        $this->assertStringContainsString('value="entity:' . $this->child . '"', $html);
        $this->assertStringContainsString('id="grc-policy-preview-entity"', $html);
        $this->assertStringContainsString('policyconditionpreview.php', $html);
        $this->assertStringContainsString('data-count="', $html);
    }

    public function testPdfNotesTheHiddenBlocksAndFramesEntityParagraphs(): void
    {
        $policy = $this->policy();
        $version = new PolicyVersion();
        $version->fields = [
            'id'            => 0,
            'version'       => '1.0',
            'users_id'      => 2,
            'date_creation' => '2026-02-01 10:00:00',
            'comment'       => '',
            'quorum'        => 0,
            'fingerprint'   => 'empreinte-fictive',
            'rendered_text' => $policy->renderedText(),
        ];
        $render = new ReflectionMethod(PolicyVersion::class, 'renderFrozenHtml');
        $html = (string) $render->invoke(null, $policy, $version);

        $this->assertStringContainsString('id="grc-policy-hidden-blocks"', $html);
        $this->assertStringContainsString('Entite fictive Nord', $html);
        $this->assertStringNotContainsString('[[if', $html);
        $this->assertStringNotContainsString('Circuit actif.', $html);
    }
}
