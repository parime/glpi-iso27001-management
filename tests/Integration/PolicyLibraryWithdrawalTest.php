<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Profile_User;

/**
 * Issue #1783 : compléments de « Mes politiques ».
 * - une politique retirée (archivée) n'est plus « à lire » et ses documents ne sont plus remis à son
 *   public ; la confirmation déjà donnée reste en historique, sans le texte ;
 * - seule la version approuvée en vigueur : le brouillon d'une nouvelle version garde la version et
 *   le texte approuvés, un premier brouillon jamais approuvé n'apparaît pas ;
 * - une personne d'une autre entité que le public ne reçoit rien.
 * Aucune assertion ne dépend de la langue : seuls des identifiants et des textes de test sont comparés.
 */
final class PolicyLibraryWithdrawalTest extends GrcmanagerIntegrationTestCase
{
    private const TEXT = 'Texte1783 approuve retrait';
    private const DRAFT_TEXT = 'Brouillon1783 confidentiel retrait';

    /**
     * Politique approuvée diffusée à l'entité d'Alice et de Bruno, avec un document de lecture ;
     * Nina est dans une autre entité.
     *
     * @return array{policy: Policy, alice: int, bruno: int, nina: int, document: int}
     */
    private function campaign(): array
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit 1783 Siege retrait');
        $other = $this->createTestEntity(0, 'PHPUnit 1783 Agence retrait');
        $alice = $this->createTestUser('Alice', 'Retrait1783');
        $bruno = $this->createTestUser('Bruno', 'Retrait1783');
        $nina = $this->createTestUser('Nina', 'Agence1783');
        foreach ([$alice => $entity, $bruno => $entity, $nina => $other] as $usersId => $entityId) {
            $DB->insert(Profile_User::getTable(), [
                'users_id' => $usersId, 'profiles_id' => 1, 'entities_id' => $entityId, 'is_recursive' => 0,
            ]);
        }
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'                => 'PHPUnit 1783 politique retrait',
            'code'                 => 'RET-1783',
            'description'          => self::TEXT,
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'acknowledgement_days' => 15,
            // Indépendant du circuit d'approbation réglé sur l'instance.
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);
        $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Entity', $entity));
        $this->assertSame(2, PolicyAcknowledgement::launch($policy, 2));
        $document = (int) (new Document())->add(['name' => 'PHPUnit 1783 texte retrait', 'entities_id' => 0]);
        (new Document_Item())->add(['documents_id' => $document, 'itemtype' => Policy::class, 'items_id' => $id]);

        return compact('policy', 'alice', 'bruno', 'nina', 'document');
    }

    private function setStatus(Policy $policy, array $fields): void
    {
        global $DB;

        $DB->update(Policy::getTable(), $fields, ['id' => $policy->getID()]);
    }

    /**
     * @return list<int>
     */
    private static function ids(int $usersId): array
    {
        return array_column(PolicyLibrary::getEntries($usersId), 'policies_id');
    }

    public function testAWithdrawnPolicyIsNoLongerToRead(): void
    {
        $data = $this->campaign();
        $this->assertSame(1, PolicyAcknowledgement::countPending($data['bruno']));

        $this->setStatus($data['policy'], ['status' => PolicyLifecycle::STATUS_ARCHIVED]);

        $this->assertSame([], PolicyAcknowledgement::getMine($data['bruno']));
        $this->assertSame(0, PolicyAcknowledgement::countPending($data['bruno']));
    }

    public function testTheAcknowledgementHistoryStaysWithoutTheText(): void
    {
        $data = $this->campaign();
        $mine = PolicyAcknowledgement::getMine($data['alice']);
        $this->assertCount(1, $mine);
        $this->assertStringContainsString(self::TEXT, $mine[0]['description']);
        $this->assertSame('', PolicyAcknowledgement::acknowledge($mine[0]['line_id'], $data['alice']));

        $this->setStatus($data['policy'], ['status' => PolicyLifecycle::STATUS_ARCHIVED]);

        $mine = PolicyAcknowledgement::getMine($data['alice']);
        $this->assertSame([$data['policy']->getID()], array_column($mine, 'policies_id'));
        $this->assertFalse($mine[0]['pending']);
        $this->assertNotNull($mine[0]['acknowledged']);
        $this->assertSame('', $mine[0]['description']);
        $this->assertSame(1, countElementsInTable(PolicyAcknowledgement::LINES_TABLE, [
            'users_id' => $data['alice'],
            'NOT'      => ['date_acknowledged' => null],
        ]));
        $this->assertSame([], self::ids($data['alice']));
    }

    public function testTheDocumentsOfAWithdrawnPolicyAreNoLongerDelivered(): void
    {
        $data = $this->campaign();
        $policyId = $data['policy']->getID();
        $this->assertTrue(PolicyAcknowledgement::canDownload($policyId, $data['document'], $data['alice']));
        $this->assertFalse(PolicyAcknowledgement::canDownload($policyId, $data['document'], $data['nina']));

        $this->setStatus($data['policy'], ['status' => PolicyLifecycle::STATUS_ARCHIVED]);

        $this->assertFalse(PolicyAcknowledgement::canDownload($policyId, $data['document'], $data['alice']));
        $this->assertFalse(PolicyAcknowledgement::canDownload($policyId, $data['document'], $data['bruno']));
        $this->assertFalse(PolicyAcknowledgement::canDownload(999999999, $data['document'], $data['alice']));
    }

    public function testAnotherEntityReceivesNothing(): void
    {
        $data = $this->campaign();

        $this->assertSame([$data['policy']->getID()], self::ids($data['alice']));
        $this->assertSame([], self::ids($data['nina']));
        $this->assertSame([], PolicyLibraryRules::search(PolicyLibrary::getEntries($data['nina']), 'RET-1783'));
        $this->assertSame([], PolicyAcknowledgement::getMine($data['nina']));
    }

    public function testADraftOfANewVersionKeepsTheApprovedVersion(): void
    {
        $data = $this->campaign();
        $this->setStatus($data['policy'], [
            'status'      => PolicyLifecycle::STATUS_DRAFT,
            'version'     => '2.0',
            'description' => self::DRAFT_TEXT,
        ]);

        $entries = PolicyLibrary::getEntries($data['alice']);
        $this->assertSame([$data['policy']->getID()], array_column($entries, 'policies_id'));
        $this->assertSame('1.0', $entries[0]['version']);
        $this->assertStringContainsString(self::TEXT, $entries[0]['text']);
        $this->assertStringNotContainsString(self::DRAFT_TEXT, $entries[0]['text']);
        $this->assertSame([], PolicyLibraryRules::search($entries, 'Brouillon1783'));
    }

    public function testAFirstDraftNeverApprovedIsNotInTheLibrary(): void
    {
        $data = $this->campaign();
        $this->setStatus($data['policy'], ['status' => PolicyLifecycle::STATUS_DRAFT, 'approved_text' => null]);

        $this->assertSame([], self::ids($data['alice']));
    }
}
