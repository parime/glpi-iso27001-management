<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Profile_User;

/**
 * Issue #1783 : bibliothèque « Mes politiques ». Le filtre de public passe avant la recherche : une
 * personne ne voit, ne trouve, ne compte et n'ouvre que les politiques qu'elle a reçues par la
 * campagne en cours, dans leur version approuvée en vigueur. Aucune assertion ne dépend de la
 * langue : seuls des identifiants, des codes et des textes de test sont comparés.
 */
final class PolicyLibraryTest extends GrcmanagerIntegrationTestCase
{
    private const APPROVED_TEXT = 'Texte1783 approuve';
    private const DRAFT_TEXT = 'Brouillon1783 confidentiel';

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

    private function approvedPolicy(string $title, string $code = ''): Policy
    {
        $policy = new Policy();
        $input = [
            'title'                => $title,
            'description'          => self::APPROVED_TEXT,
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'acknowledgement_days' => 15,
            // Indépendant du circuit d'approbation réglé sur l'instance.
            '_policy_approval'     => true,
        ];
        if ($code !== '') {
            $input['code'] = $code;
        }
        $id = (int) $policy->add($input);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);

        return $policy;
    }

    private function grant(int $usersId, int $entityId): void
    {
        global $DB;

        $DB->insert(Profile_User::getTable(), [
            'users_id' => $usersId, 'profiles_id' => 1, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);
    }

    /**
     * Deux entités : Alice (siège) reçoit la politique de chiffrement, diffusée à l'entité du siège ;
     * Bruno (agence, autre entité) et Oscar (siège, aucune diffusion pour la politique fournisseurs)
     * servent de témoins.
     *
     * @return array{alice: int, bruno: int, oscar: int, entityA: int, entityB: int, encryption: Policy,
     *     suppliers: Policy}
     */
    private function library(): array
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1783 Siege');
        $entityB = $this->createTestEntity(0, 'PHPUnit 1783 Agence');
        $alice = $this->createTestUser('Alice', 'Lectrice1783');
        $bruno = $this->createTestUser('Bruno', 'Agence1783');
        $oscar = $this->createTestUser('Oscar', 'Direction1783');
        $this->grant($alice, $entityA);
        $this->grant($bruno, $entityB);

        $encryption = $this->approvedPolicy('PHPUnit 1783 Politique de chiffrement', 'POL-SI-1783');
        $this->assertTrue(PolicyAcknowledgement::addAudience($encryption->getID(), 'Entity', $entityA));
        $this->assertSame(1, PolicyAcknowledgement::launch($encryption, 2));

        // Politique réservée à Oscar (public : son seul compte, par une entité dédiée).
        $entityDirection = $this->createTestEntity(0, 'PHPUnit 1783 Direction');
        $this->grant($oscar, $entityDirection);
        $suppliers = $this->approvedPolicy('PHPUnit 1783 Politique fournisseurs', 'POL-FO-1783');
        $this->assertTrue(PolicyAcknowledgement::addAudience($suppliers->getID(), 'Entity', $entityDirection));
        $this->assertSame(1, PolicyAcknowledgement::launch($suppliers, 2));

        return compact('alice', 'bruno', 'oscar', 'entityA', 'entityB', 'encryption', 'suppliers');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private static function ids(array $rows): array
    {
        return array_map(static fn (array $row): int => (int) $row['policies_id'], $rows);
    }

    public function testThePersonSeesTheReceivedPolicyWithItsAcknowledgementState(): void
    {
        $data = $this->library();
        $policyId = $data['encryption']->getID();

        $library = PolicyLibrary::getLibrary($data['alice']);
        $this->assertSame([$policyId], self::ids($library));
        $this->assertSame('POL-SI-1783', $library[0]['code']);
        $this->assertSame('1.0', $library[0]['version']);
        $this->assertSame(PolicyLibraryRules::STATE_TO_CONFIRM, $library[0]['state']);
        $this->assertTrue(PolicyLibrary::canRead($policyId, $data['alice']));

        // Confirmée : la politique reste dans la bibliothèque, avec la date de confirmation.
        $this->assertSame('', PolicyAcknowledgement::acknowledge($library[0]['line_id'], $data['alice']));
        $library = PolicyLibrary::getLibrary($data['alice']);
        $this->assertSame([$policyId], self::ids($library));
        $this->assertSame(PolicyLibraryRules::STATE_CONFIRMED, $library[0]['state']);
        $this->assertNotNull($library[0]['acknowledged']);
    }

    public function testNoDistributionMeansNothingVisibleSearchableOrOpenable(): void
    {
        $data = $this->library();
        $outsider = $this->createTestUser('Nina', 'SansDiffusion1783');

        $this->assertSame([], PolicyLibrary::getLibrary($outsider));
        $this->assertSame([], PolicyLibrary::search($outsider, 'POL-SI-1783'));
        $this->assertSame([], PolicyLibrary::search($outsider, 'chiffrement'));
        $this->assertFalse(PolicyLibrary::canRead($data['encryption']->getID(), $outsider));
        $this->assertFalse(PolicyLibrary::canRead($data['suppliers']->getID(), $outsider));
        $this->assertNull(PolicyLibrary::getEntry($data['encryption']->getID(), $outsider));
        // Aucune session ou identifiant invalide : rien.
        $this->assertSame([], PolicyLibrary::getLibrary(0));
        $this->assertFalse(PolicyLibrary::canRead(0, $data['alice']));
        $this->assertFalse(PolicyLibrary::canRead(-1, $data['alice']));
    }

    public function testAnotherEntityDoesNotReceiveThePolicy(): void
    {
        $data = $this->library();

        // Bruno est dans une autre entité que le public de la politique de chiffrement.
        $this->assertSame([], PolicyLibrary::getLibrary($data['bruno']));
        $this->assertFalse(PolicyLibrary::canRead($data['encryption']->getID(), $data['bruno']));
        $this->assertSame([], PolicyLibrary::search($data['bruno'], 'POL'));
    }

    public function testTheAudienceFilterAppliesBeforeTheSearchAndTheCounts(): void
    {
        $data = $this->library();

        // « POL » et « Politique » correspondent aux deux politiques : Alice n'en trouve qu'une.
        $this->assertSame([$data['encryption']->getID()], self::ids(PolicyLibrary::search($data['alice'], 'pol')));
        $this->assertSame(
            [$data['encryption']->getID()],
            self::ids(PolicyLibrary::search($data['alice'], 'Politique'))
        );
        // La politique fournisseurs n'est trouvée ni par son code ni par son nom.
        $this->assertSame([], PolicyLibrary::search($data['alice'], 'POL-FO-1783'));
        $this->assertSame([], PolicyLibrary::search($data['alice'], 'fournisseurs'));
        $this->assertFalse(PolicyLibrary::canRead($data['suppliers']->getID(), $data['alice']));
        $this->assertCount(1, PolicyLibrary::getLibrary($data['alice']));
        // Oscar, lui, ne trouve que la sienne.
        $this->assertSame([$data['suppliers']->getID()], self::ids(PolicyLibrary::search($data['oscar'], 'POL')));
        $this->assertSame([], PolicyLibrary::search($data['oscar'], 'chiffrement'));
    }

    public function testSearchByCodeAndByName(): void
    {
        $data = $this->library();
        $policyId = $data['encryption']->getID();

        $this->assertSame([$policyId], self::ids(PolicyLibrary::search($data['alice'], 'pol-si-1783')));
        $this->assertSame([$policyId], self::ids(PolicyLibrary::search($data['alice'], 'CHIFFREMENT')));
        $this->assertSame([], PolicyLibrary::search($data['alice'], 'inexistant1783'));
        $this->assertSame([$policyId], self::ids(PolicyLibrary::search($data['alice'], '   ')));
    }

    public function testAWithdrawnPolicyLeavesTheLibraryButKeepsItsHistory(): void
    {
        global $DB;

        $data = $this->library();
        $policy = $data['encryption'];
        $line = PolicyLibrary::getLibrary($data['alice'])[0]['line_id'];
        $this->assertSame('', PolicyAcknowledgement::acknowledge($line, $data['alice']));

        $DB->update(Policy::getTable(), ['status' => PolicyLifecycle::STATUS_ARCHIVED], ['id' => $policy->getID()]);

        $this->assertSame([], PolicyLibrary::getLibrary($data['alice']));
        $this->assertSame([], PolicyLibrary::search($data['alice'], 'POL-SI-1783'));
        $this->assertFalse(PolicyLibrary::canRead($policy->getID(), $data['alice']));
        // Historique des confirmations conservé pour l'audit, sans le texte.
        $mine = PolicyAcknowledgement::getMine($data['alice']);
        $this->assertSame([$policy->getID()], array_column($mine, 'policies_id'));
        $this->assertFalse($mine[0]['pending']);
        $this->assertSame('', $mine[0]['description']);
        $this->assertSame(1, countElementsInTable(PolicyAcknowledgement::LINES_TABLE, [
            'users_id' => $data['alice'], 'NOT' => ['date_acknowledged' => null],
        ]));
    }

    public function testAWithdrawnPolicyIsNoLongerToReadNorDownloadable(): void
    {
        global $DB;

        $data = $this->library();
        $policy = $data['encryption'];
        $documentsId = (int) (new \Document())->add(['name' => 'PHPUnit 1783 texte', 'entities_id' => 0]);
        (new \Document_Item())->add(
            ['documents_id' => $documentsId, 'itemtype' => Policy::class, 'items_id' => $policy->getID()]
        );
        $this->assertTrue(PolicyAcknowledgement::canDownload($policy->getID(), $documentsId, $data['alice']));

        $DB->update(Policy::getTable(), ['status' => PolicyLifecycle::STATUS_ARCHIVED], ['id' => $policy->getID()]);

        $this->assertFalse(PolicyAcknowledgement::canDownload($policy->getID(), $documentsId, $data['alice']));
        $this->assertSame(0, PolicyAcknowledgement::countPending($data['alice']));
    }

    public function testOnlyTheApprovedVersionInForceIsShown(): void
    {
        global $DB;

        $data = $this->library();
        $policy = $data['encryption'];
        // Nouvelle version en préparation : brouillon 2.0, texte figé de la version 1.0 conservé.
        $DB->update(Policy::getTable(), [
            'status'      => PolicyLifecycle::STATUS_DRAFT,
            'version'     => '2.0',
            'description' => self::DRAFT_TEXT,
        ], ['id' => $policy->getID()]);

        $entry = PolicyLibrary::getEntry($policy->getID(), $data['alice']);
        $this->assertNotNull($entry);
        $this->assertSame('1.0', $entry['version']);
        $text = PolicyAcknowledgement::approvedTextOf($entry, 0);
        $this->assertStringContainsString(self::APPROVED_TEXT, $text);
        $this->assertStringNotContainsString(self::DRAFT_TEXT, $text);
        // Le brouillon n'est jamais cherché : la recherche ne porte que sur le code et le nom.
        $this->assertSame([], PolicyLibrary::search($data['alice'], 'Brouillon1783'));
    }

    public function testAFirstDraftIsNeverInTheLibrary(): void
    {
        global $DB;

        $data = $this->library();
        $DB->update(Policy::getTable(), [
            'status'        => PolicyLifecycle::STATUS_DRAFT,
            'approved_text' => null,
        ], ['id' => $data['encryption']->getID()]);

        $this->assertSame([], PolicyLibrary::getLibrary($data['alice']));
    }

    public function testAReplacedCampaignNoLongerOpensTheLibrary(): void
    {
        global $DB;

        $data = $this->library();
        $policy = $data['encryption'];
        // Nouvelle version diffusée à une autre entité : Alice n'est plus dans le public en cours.
        $DB->delete(PolicyAcknowledgement::AUDIENCE_TABLE, ['plugin_grcmanager_policies_id' => $policy->getID()]);
        $this->assertTrue(PolicyAcknowledgement::addAudience($policy->getID(), 'Entity', $data['entityB']));
        $DB->update(Policy::getTable(), ['version' => '2.0'], ['id' => $policy->getID()]);
        $policy->getFromDB($policy->getID());
        $this->assertSame(1, PolicyAcknowledgement::launch($policy, 2));

        $this->assertSame([], PolicyLibrary::getLibrary($data['alice']));
        $this->assertFalse(PolicyLibrary::canRead($policy->getID(), $data['alice']));
        $this->assertSame([$policy->getID()], self::ids(PolicyLibrary::getLibrary($data['bruno'])));
    }

    public function testTheCodeIsOptionalAndUnique(): void
    {
        $first = $this->approvedPolicy('PHPUnit 1783 sans code A');
        $second = $this->approvedPolicy('PHPUnit 1783 sans code B');
        $this->assertNull($first->fields['code']);
        $this->assertNull($second->fields['code']);

        $this->assertTrue($first->update(['id' => $first->getID(), 'code' => ' POL-RH-1783 ']));
        $first->getFromDB($first->getID());
        $this->assertSame('POL-RH-1783', $first->fields['code']);

        // Déjà pris : refusé, le code de la seconde reste vide.
        $this->assertFalse($second->update(['id' => $second->getID(), 'code' => 'POL-RH-1783']));
        $second->getFromDB($second->getID());
        $this->assertNull($second->fields['code']);
        // Caractères refusés.
        $this->assertFalse($second->update(['id' => $second->getID(), 'code' => '<b>POL</b>']));
        // Garder son propre code est permis ; le vider le remet à NULL.
        $this->assertTrue($first->update(['id' => $first->getID(), 'code' => 'POL-RH-1783']));
        $this->assertTrue($first->update(['id' => $first->getID(), 'code' => '']));
        $first->getFromDB($first->getID());
        $this->assertNull($first->fields['code']);
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
    }
}
