<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditions;
use User;

/**
 * Issue #882 : blocs conditionnels d'une politique sur une vraie instance. Rendu selon les
 * référentiels activés, texte figé à l'approbation (sans et avec circuit), signalement d'un texte
 * rendu changé depuis, formulaire avec l'aperçu. Aucune comparaison de texte traduit.
 */
final class PolicyConditionalTextTest extends GrcmanagerIntegrationTestCase
{
    private const NIS2_PARAGRAPH = 'Paragraphe NIS2 fictif.';

    private const TEXT = "Introduction fictive.\n\n[[if framework:nis2]]\n" . self::NIS2_PARAGRAPH
        . "\n[[endif]]\n\n[[if not framework:nis2]]\nHors NIS2.\n[[endif]]\n\nFin.";

    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        $this->nis2(true);
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        PolicyConditions::reset();

        parent::tearDown();
    }

    private function nis2(bool $enabled): void
    {
        $current = array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::NIS2]));
        FrameworkConfig::save($enabled ? array_merge($current, [FrameworkSelection::NIS2]) : $current);
        PolicyConditions::reset();
    }

    private function policy(): Policy
    {
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'       => 'Politique conditionnelle fictive',
            'version'     => '1.0',
            'status'      => 'draft',
            'description' => self::TEXT,
            'users_id'    => 2,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);

        return $policy;
    }

    public function testRenderingFollowsTheEnabledFrameworks(): void
    {
        $policy = $this->policy();
        $this->assertStringContainsString(self::NIS2_PARAGRAPH, $policy->renderedText());
        $this->assertStringNotContainsString('Hors NIS2', $policy->renderedText());
        $this->assertStringNotContainsString('[[', $policy->publishedText());

        $this->nis2(false);
        $this->assertStringNotContainsString(self::NIS2_PARAGRAPH, $policy->renderedText());
        $this->assertStringContainsString('Hors NIS2', $policy->publishedText(), 'brouillon : texte rendu actuel');
        $this->assertSame(self::TEXT, $policy->fields['description'], 'le texte source garde ses repères');
    }

    public function testApprovedTextIsFrozenAndAChangeIsReported(): void
    {
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [PolicyApprovalConfig::ENABLED_KEY => '0']);
        $policy = $this->policy();
        $this->assertTrue($policy->update([
            'id' => $policy->getID(), 'status' => 'approved', 'approval_date' => '2026-02-01',
        ]));
        $policy->getFromDB($policy->getID());
        $this->assertStringContainsString(self::NIS2_PARAGRAPH, (string) $policy->fields['approved_text']);
        $this->assertFalse($policy->renderedChangedSinceApproval());

        // Le référentiel est désactivé après l'approbation : le texte approuvé ne change pas en silence.
        $this->nis2(false);
        $this->assertStringContainsString(self::NIS2_PARAGRAPH, $policy->publishedText());
        $this->assertTrue($policy->renderedChangedSinceApproval());
        $this->assertSame('rendered_changed', PolicyVersion::currentState($policy));

        // Modifier soi-même le texte d'une politique approuvée (sans circuit) fige le nouveau rendu.
        $this->assertTrue($policy->update(['id' => $policy->getID(), 'description' => self::TEXT . "\nAjout."]));
        $policy->getFromDB($policy->getID());
        $this->assertStringContainsString('Hors NIS2', $policy->publishedText());
        $this->assertFalse($policy->renderedChangedSinceApproval());
    }

    public function testWorkflowApprovesTheTextTheApproversRead(): void
    {
        $alice = $this->createTestUser('Alice', 'Direction');
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [
            PolicyApprovalConfig::ENABLED_KEY   => '1',
            PolicyApprovalConfig::APPROVERS_KEY => (string) json_encode([]),
            PolicyApprovalConfig::QUORUM_KEY    => (string) Rules::QUORUM_ALL,
        ]);
        $policy = $this->policy();
        PolicyVersion::setDesignated(
            $policy,
            [['itemtype' => User::class, 'items_id' => $alice]],
            Rules::QUORUM_DEFAULT
        );
        $policy->getFromDB($policy->getID());
        $versionId = PolicyVersion::submit($policy, 'PHPUnit');
        $this->assertGreaterThan(0, $versionId);
        $version = new PolicyVersion();
        $version->getFromDB($versionId);
        $this->assertStringContainsString(self::NIS2_PARAGRAPH, (string) $version->fields['rendered_text']);
        $this->assertStringNotContainsString('[[', (string) $version->fields['rendered_text']);

        // Changement pendant l'approbation : le texte approuvé reste celui de la demande.
        $this->nis2(false);
        $this->assertTrue(PolicyVersion::answer($versionId, $alice, true, ''));
        $policy->getFromDB($policy->getID());
        $this->assertSame('approved', $policy->fields['status']);
        $this->assertSame((string) $version->fields['rendered_text'], (string) $policy->fields['approved_text']);
        $this->assertSame('rendered_changed', PolicyVersion::currentState($policy));
    }

    public function testFormShowsTheInsertionToolAndThePreview(): void
    {
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [PolicyApprovalConfig::ENABLED_KEY => '0']);
        $policy = $this->policy();
        ob_start();
        $policy->showForm($policy->getID());
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('id="grc-policy-condition-insert"', $html);
        $this->assertStringContainsString('value="framework:nis2"', $html);
        $this->assertStringContainsString('value="connector:veeam"', $html);
        $this->assertStringContainsString('id="grc-policy-condition-preview"', $html);
        $this->assertSame(2, substr_count($html, 'class="grc-policy-condition-block"'));
        $this->assertStringContainsString('data-reason="shown"', $html);
        $this->assertStringContainsString('data-reason="hidden"', $html);
    }
}
