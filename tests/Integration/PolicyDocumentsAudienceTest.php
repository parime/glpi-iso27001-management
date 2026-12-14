<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Group;
use Profile_User;

/**
 * Issue #1584 : les documents joints à une politique ne sont remis, dans « Politiques à lire », qu'au
 * public de la campagne en cours, et seulement ceux destinés au lecteur : ni les preuves déclarées sur
 * la politique, ni les documents hors des entités de sa session. Aucune assertion ne dépend de la
 * langue : seuls des identifiants sont comparés.
 */
final class PolicyDocumentsAudienceTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEntities = $_SESSION['glpiactiveentities'] ?? [];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveentities'] = $this->savedEntities;
        parent::tearDown();
    }

    /**
     * Politique approuvée, public : un groupe de l'entité A (Alice), campagne lancée.
     *
     * @return array{policy: Policy, entityA: int, entityB: int, alice: int, outsider: int, groupId: int}
     */
    private function launchCampaign(): array
    {
        global $DB;

        $entityA = $this->createTestEntity(0, 'PHPUnit 1584 Siège');
        $entityB = $this->createTestEntity(0, 'PHPUnit 1584 Agence');
        $alice = $this->createTestUser('Alice', 'Lectrice1584');
        $outsider = $this->createTestUser('Oscar', 'Dehors1584');
        $groupId = (int) (new Group())->add(['name' => 'PHPUnit 1584 Comptabilité', 'entities_id' => $entityA]);
        $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $alice]);
        foreach ([$alice, $outsider] as $usersId) {
            $DB->insert(Profile_User::getTable(), [
                'users_id' => $usersId, 'profiles_id' => 1, 'entities_id' => $entityA, 'is_recursive' => 0,
            ]);
        }

        $policy = new Policy();
        $id = (int) $policy->add([
            'title'                => 'PHPUnit 1584 politique',
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'acknowledgement_days' => 15,
            // Indépendant du circuit d'approbation réglé sur l'instance.
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);
        $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Group', $groupId));
        PolicyAcknowledgement::launch($policy, 2);
        $this->assertNotNull(PolicyAcknowledgement::getCurrentCampaign($id));

        return compact('policy', 'entityA', 'entityB', 'alice', 'outsider', 'groupId');
    }

    private function attach(Policy $policy, string $name, int $entityId): int
    {
        $documentsId = (int) (new Document())->add(['name' => $name, 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $documentsId);
        (new Document_Item())->add(
            ['documents_id' => $documentsId, 'itemtype' => Policy::class, 'items_id' => $policy->getID()]
        );

        return $documentsId;
    }

    /**
     * @return list<int>
     */
    private static function delivered(Policy $policy): array
    {
        return array_column(PolicyAcknowledgement::getPolicyDocuments($policy->getID()), 'id');
    }

    public function testTheEvidenceOfThePolicyIsNeverDelivered(): void
    {
        global $DB;

        $data = $this->launchCampaign();
        $policy = $data['policy'];
        $text = $this->attach($policy, 'PHPUnit 1584 texte', $data['entityA']);
        $proof = $this->attach($policy, 'PHPUnit 1584 preuve', $data['entityA']);
        $DB->insert(Evidence::getTable(), [
            'itemtype'     => Policy::class,
            'items_id'     => $policy->getID(),
            'documents_id' => $proof,
            'entities_id'  => $data['entityA'],
            'valid_until'  => date('Y-m-d', strtotime('+1 year')),
        ]);

        $this->assertContains($text, self::delivered($policy));
        $this->assertNotContains($proof, self::delivered($policy));
        $this->assertTrue(PolicyAcknowledgement::canDownload($policy->getID(), $text, $data['alice']));
        $this->assertFalse(PolicyAcknowledgement::canDownload($policy->getID(), $proof, $data['alice']));
    }

    public function testOnlyTheDocumentsOfTheEntitiesOfTheSession(): void
    {
        $data = $this->launchCampaign();
        $policy = $data['policy'];
        $inA = $this->attach($policy, 'PHPUnit 1584 annexe A', $data['entityA']);
        $inB = $this->attach($policy, 'PHPUnit 1584 annexe B', $data['entityB']);

        $_SESSION['glpiactiveentities'] = [$data['entityA'] => $data['entityA']];
        $this->assertContains($inA, self::delivered($policy));
        $this->assertNotContains($inB, self::delivered($policy));
        $this->assertFalse(PolicyAcknowledgement::canDownload($policy->getID(), $inB, $data['alice']));
    }

    public function testOnlyTheAudienceOfTheCurrentCampaign(): void
    {
        global $DB;

        $data = $this->launchCampaign();
        $policy = $data['policy'];
        $text = $this->attach($policy, 'PHPUnit 1584 texte courant', $data['entityA']);
        $this->assertTrue(PolicyAcknowledgement::isInAudience($policy->getID(), $data['alice']));
        $this->assertFalse(PolicyAcknowledgement::isInAudience($policy->getID(), $data['outsider']));
        $this->assertFalse(PolicyAcknowledgement::isInAudience($policy->getID(), 0));

        // Nouvelle campagne dont Alice ne fait plus partie : l'ancienne ne donne plus accès.
        $DB->delete('glpi_groups_users', ['groups_id' => $data['groupId'], 'users_id' => $data['alice']]);
        $DB->insert('glpi_groups_users', ['groups_id' => $data['groupId'], 'users_id' => $data['outsider']]);
        $DB->update(PolicyAcknowledgement::CAMPAIGNS_TABLE, ['status' => 'closed'], [
            'plugin_grcmanager_policies_id' => $policy->getID(),
        ]);
        $DB->update(Policy::getTable(), ['version' => '2.0'], ['id' => $policy->getID()]);
        $policy->getFromDB($policy->getID());
        PolicyAcknowledgement::launch($policy, 2);

        $this->assertFalse(PolicyAcknowledgement::isInAudience($policy->getID(), $data['alice']));
        $this->assertFalse(PolicyAcknowledgement::canDownload($policy->getID(), $text, $data['alice']));
        $this->assertTrue(PolicyAcknowledgement::canDownload($policy->getID(), $text, $data['outsider']));
    }

    public function testNoAudienceWithoutCampaign(): void
    {
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'            => 'PHPUnit 1584 sans campagne',
            'version'          => '1.0',
            'status'           => PolicyLifecycle::STATUS_DRAFT,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertFalse(PolicyAcknowledgement::isInAudience($id, $this->createTestUser('Nina', 'Seule1584')));
    }
}
