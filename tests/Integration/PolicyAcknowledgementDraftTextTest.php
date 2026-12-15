<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use Group;
use Profile_User;

/**
 * Issue #1555 : « Politiques à lire » (préférences, ouvert sans droit sur le plugin) montre le texte
 * figé à la dernière approbation, jamais le brouillon d'une nouvelle version en préparation. Aucune
 * assertion ne dépend de la langue : seuls les textes des politiques (données du test) sont comparés.
 */
final class PolicyAcknowledgementDraftTextTest extends GrcmanagerIntegrationTestCase
{
    private const APPROVED_TEXT = 'PHPUnit 1555 texte approuve de la version 1.0';
    private const DRAFT_TEXT = 'PHPUnit 1555 brouillon confidentiel de la version 2.0';

    /**
     * Politique approuvée, avec une campagne ouverte dont le seul membre est la personne renvoyée.
     *
     * @return array{0: Policy, 1: int} [politique, lecteur]
     */
    private function approvedPolicyWithCampaign(): array
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit 1555 Siege');
        $reader = $this->createTestUser('Lea', 'Lectrice1555');
        $DB->insert(Profile_User::getTable(), [
            'users_id' => $reader, 'profiles_id' => 1, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);
        $groupId = (int) (new Group())->add(['name' => 'PHPUnit 1555 lecteurs', 'entities_id' => $entity]);
        $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $reader]);

        $policy = new Policy();
        $id = (int) $policy->add([
            'title'                => 'PHPUnit 1555 politique',
            'description'          => self::APPROVED_TEXT,
            'version'              => '1.0',
            'status'               => 'approved',
            'approval_date'        => date('Y-m-d'),
            'acknowledgement_days' => 15,
            // Comme au terme du circuit d'approbation, quel que soit son réglage sur l'instance.
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Group', $groupId));
        $policy->getFromDB($id);
        $this->assertSame(1, PolicyAcknowledgement::launch($policy, 2));

        return [$policy, $reader];
    }

    public function testTheReaderSeesTheApprovedTextWhileTheNextVersionIsADraft(): void
    {
        global $DB;

        [$policy, $reader] = $this->approvedPolicyWithCampaign();
        $mine = PolicyAcknowledgement::getMine($reader);
        $this->assertCount(1, $mine);
        $this->assertStringContainsString(self::APPROVED_TEXT, $mine[0]['description']);

        // Nouvelle version en préparation : la politique repasse en brouillon, la campagne de la
        // version approuvée reste ouverte.
        $DB->update(Policy::getTable(), [
            'status'      => 'draft',
            'version'     => '2.0',
            'description' => self::DRAFT_TEXT,
        ], ['id' => $policy->getID()]);

        $mine = PolicyAcknowledgement::getMine($reader);
        $this->assertCount(1, $mine);
        $this->assertTrue($mine[0]['pending']);
        $this->assertSame('1.0', $mine[0]['version']);
        $this->assertStringContainsString(self::APPROVED_TEXT, $mine[0]['description']);
        $this->assertStringNotContainsString(self::DRAFT_TEXT, $mine[0]['description']);
    }

    public function testTextGivenToTheReaderDependsOnTheFrozenText(): void
    {
        // Texte figé : remis quel que soit le statut actuel.
        foreach (['approved', 'draft', 'archived'] as $status) {
            $this->assertSame(self::APPROVED_TEXT, PolicyAcknowledgement::approvedTextOf([
                'description'   => self::DRAFT_TEXT,
                'status'        => $status,
                'approved_text' => self::APPROVED_TEXT,
                'entities_id'   => 0,
            ], 0), $status);
        }
        // Politique approuvée avant le texte figé : son texte publié.
        $this->assertSame(self::APPROVED_TEXT, PolicyAcknowledgement::approvedTextOf([
            'description'   => self::APPROVED_TEXT,
            'status'        => 'approved',
            'approved_text' => null,
            'entities_id'   => 0,
        ], 0));
        // Jamais approuvée : aucun texte.
        $this->assertSame('', PolicyAcknowledgement::approvedTextOf([
            'description'   => self::DRAFT_TEXT,
            'status'        => 'draft',
            'approved_text' => null,
            'entities_id'   => 0,
        ], 0));
    }
}
