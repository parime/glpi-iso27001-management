<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Group;

/**
 * Issue #1783 (lot 1) : « Mes politiques ». Le public est appliqué avant la recherche : une politique
 * qui n'est pas destinée à la personne n'apparaît ni dans ses résultats, ni dans ses compteurs, ni
 * dans ses suggestions. Une politique retirée disparaît, ses accusés restent. Code court unique.
 * Données fictives ; seuls des identifiants, codes et titres de test sont comparés (aucun libellé
 * traduit).
 */
final class PolicyLibraryTest extends GrcmanagerIntegrationTestCase
{
    private const GENERAL_CODE = 'TST-1783-SI';
    private const GENERAL_TITLE = 'PHPUnit 1783 politique générale';
    private const SUPPLIER_CODE = 'TST-1783-FRN';
    private const SUPPLIER_TITLE = 'PHPUnit 1783 politique fournisseurs';

    /**
     * Politique approuvée, diffusée à un groupe (campagne lancée).
     */
    private function distribute(string $code, string $title, array $members): Policy
    {
        global $DB;

        $groupId = (int) (new Group())->add(['name' => 'PHPUnit 1783 ' . $code, 'entities_id' => 0]);
        foreach ($members as $usersId) {
            $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $usersId]);
        }
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'                => $title,
            'code'                 => $code,
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'description'          => 'Texte approuvé de ' . $code,
            'acknowledgement_days' => 15,
            // Indépendant du circuit d'approbation réglé sur l'instance.
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $policy->getFromDB($id);
        $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Group', $groupId));
        $this->assertGreaterThan(0, PolicyAcknowledgement::launch($policy, 2));

        return $policy;
    }

    /**
     * @return array{general: Policy, supplier: Policy, alice: int, bob: int, oscar: int}
     */
    private function library(): array
    {
        $alice = $this->createTestUser('Alice', 'Lectrice1783');
        $bob = $this->createTestUser('Bob', 'Achats1783');
        $oscar = $this->createTestUser('Oscar', 'Dehors1783');
        $general = $this->distribute(self::GENERAL_CODE, self::GENERAL_TITLE, [$alice, $bob]);
        // Politique fournisseurs : destinée aux achats seulement (Bob).
        $supplier = $this->distribute(self::SUPPLIER_CODE, self::SUPPLIER_TITLE, [$bob]);

        return compact('general', 'supplier', 'alice', 'bob', 'oscar');
    }

    private function render(int $usersId, string $query): string
    {
        ob_start();
        PolicyLibrary::show($usersId, $query);

        return (string) ob_get_clean();
    }

    /** Nombre affiché dans le compteur de la bibliothèque. */
    private static function total(string $html): string
    {
        preg_match('#id="grc-policylibrary-total"><i[^>]*></i>\s*(\d+)#', $html, $match);

        return $match[1] ?? '';
    }

    /**
     * @return list<int>
     */
    private static function ids(int $usersId): array
    {
        return array_column(PolicyLibrary::getEntries($usersId), 'policies_id');
    }

    public function testOnlyThePoliciesSentToThePerson(): void
    {
        $data = $this->library();
        $this->assertSame([$data['general']->getID()], self::ids($data['alice']));
        $this->assertEqualsCanonicalizing(
            [$data['general']->getID(), $data['supplier']->getID()],
            self::ids($data['bob'])
        );
        $this->assertSame([], self::ids($data['oscar']));
        $this->assertSame([], self::ids(0));
        $this->assertSame(1, PolicyLibrary::countFor($data['alice']));
        $this->assertSame(0, PolicyLibrary::countFor($data['oscar']));
    }

    public function testTheAudienceIsFilteredBeforeTheSearch(): void
    {
        $data = $this->library();

        // Alice cherche la politique fournisseurs, qui ne lui est pas destinée.
        foreach ([self::SUPPLIER_CODE, 'fournisseurs', strtolower(self::SUPPLIER_CODE)] as $query) {
            $this->assertSame([], PolicyLibraryRules::search(PolicyLibrary::getEntries($data['alice']), $query));
            $html = $this->render($data['alice'], $query);
            $this->assertStringNotContainsString(self::SUPPLIER_TITLE, $html);
            // La recherche saisie est reprise dans la zone de recherche, jamais en suggestion ni en résultat.
            $this->assertStringNotContainsString('<option value="' . self::SUPPLIER_CODE . '"', $html);
            $this->assertStringContainsString('<option value="' . self::GENERAL_CODE . '"', $html);
            $this->assertStringContainsString('id="grc-policylibrary-noresult"', $html);
            $this->assertStringNotContainsString('data-state=', $html);
            // Compteur : 1 politique, jamais 2.
            $this->assertSame('1', self::total($html));
        }

        // Suggestions d'Alice : seulement ce qui lui est destiné.
        $suggestions = PolicyLibraryRules::suggestions(PolicyLibrary::getEntries($data['alice']));
        $this->assertContains(self::GENERAL_CODE, $suggestions);
        $this->assertNotContains(self::SUPPLIER_CODE, $suggestions);
        $this->assertNotContains(self::SUPPLIER_TITLE, $suggestions);

        // Bob, destinataire, la trouve par son code et par son nom.
        foreach ([self::SUPPLIER_CODE, 'fournisseurs'] as $query) {
            $found = PolicyLibraryRules::search(PolicyLibrary::getEntries($data['bob']), $query);
            $this->assertSame([$data['supplier']->getID()], array_column($found, 'policies_id'));
            $html = $this->render($data['bob'], $query);
            $this->assertStringContainsString(self::SUPPLIER_TITLE, $html);
            $this->assertSame('2', self::total($html));
        }
    }

    public function testAPersonWhoIsNotARecipientSeesNothing(): void
    {
        $data = $this->library();
        foreach (['', self::GENERAL_CODE, self::SUPPLIER_CODE, '1783'] as $query) {
            $html = $this->render($data['oscar'], $query);
            $this->assertStringNotContainsString(self::GENERAL_TITLE, $html);
            $this->assertStringNotContainsString(self::SUPPLIER_TITLE, $html);
            $this->assertStringNotContainsString('TST-1783', $html);
            $this->assertStringContainsString('id="grc-policylibrary-empty"', $html);
            // Ni zone de recherche ni suggestions quand rien ne lui est destiné.
            $this->assertStringNotContainsString('<datalist', $html);
        }
    }

    public function testAcknowledgementStateAndApprovedText(): void
    {
        global $DB;

        $data = $this->library();
        $entry = PolicyLibrary::getEntries($data['alice'])[0];
        $this->assertSame(PolicyLibraryRules::ACK_TO_CONFIRM, $entry['ack_state']);
        $this->assertSame('1.0', $entry['version']);
        $this->assertSame(self::GENERAL_CODE, $entry['code']);
        $this->assertStringContainsString(self::GENERAL_CODE, $entry['text']);

        $line = $DB->request([
            'FROM'  => PolicyAcknowledgement::LINES_TABLE,
            'WHERE' => [
                'users_id'                             => $data['alice'],
                'plugin_grcmanager_policycampaigns_id' => (int) PolicyAcknowledgement::getCurrentCampaign(
                    $data['general']->getID()
                )['id'],
            ],
        ])->current();
        $this->assertSame('', PolicyAcknowledgement::acknowledge((int) $line['id'], $data['alice']));

        $entry = PolicyLibrary::getEntries($data['alice'])[0];
        $this->assertSame(PolicyLibraryRules::ACK_CONFIRMED, $entry['ack_state']);
        $this->assertNotSame('', $entry['acknowledged']);
        // Une fois confirmée, elle quitte « Politiques à lire » mais reste dans « Mes politiques ».
        $this->assertSame(0, PolicyAcknowledgement::countPending($data['alice']));
        $this->assertSame([$data['general']->getID()], self::ids($data['alice']));
    }

    public function testAWithdrawnPolicyDisappearsButItsAcknowledgementsRemain(): void
    {
        global $DB;

        $data = $this->library();
        $policyId = $data['general']->getID();
        $campaignId = (int) PolicyAcknowledgement::getCurrentCampaign($policyId)['id'];
        $lines = countElementsInTable(PolicyAcknowledgement::LINES_TABLE, [
            'plugin_grcmanager_policycampaigns_id' => $campaignId,
        ]);
        $this->assertSame(2, $lines);

        $DB->update(Policy::getTable(), ['status' => PolicyLifecycle::STATUS_ARCHIVED], ['id' => $policyId]);

        $this->assertSame([], self::ids($data['alice']));
        $this->assertSame([$data['supplier']->getID()], self::ids($data['bob']));
        $this->assertSame($lines, countElementsInTable(PolicyAcknowledgement::LINES_TABLE, [
            'plugin_grcmanager_policycampaigns_id' => $campaignId,
        ]));
    }

    public function testAReplacedCampaignNoLongerGivesAccess(): void
    {
        global $DB;

        $data = $this->library();
        $policy = $data['general'];
        // Nouvelle version diffusée à un autre public : Alice n'en fait plus partie.
        $DB->delete('glpi_groups_users', ['users_id' => $data['alice']]);
        $DB->update(PolicyAcknowledgement::CAMPAIGNS_TABLE, ['status' => 'closed'], [
            'plugin_grcmanager_policies_id' => $policy->getID(),
        ]);
        $DB->update(Policy::getTable(), ['version' => '2.0'], ['id' => $policy->getID()]);
        $policy->getFromDB($policy->getID());
        PolicyAcknowledgement::launch($policy, 2);

        $this->assertSame([], self::ids($data['alice']));
        $bobEntries = PolicyLibrary::getEntries($data['bob']);
        $general = array_values(array_filter(
            $bobEntries,
            static fn (array $e): bool => $e['policies_id'] === $policy->getID()
        ))[0];
        $this->assertSame('2.0', $general['version']);
    }

    public function testTheCodeIsUniqueAndOptional(): void
    {
        $first = new Policy();
        $this->assertGreaterThan(0, (int) $first->add([
            'title' => 'PHPUnit 1783 code A', 'code' => ' TST-1783-UNI ', 'status' => PolicyLifecycle::STATUS_DRAFT,
        ]));
        $this->assertSame('TST-1783-UNI', $first->fields['code']);

        // Même code, casse différente : refusé.
        $this->assertFalse((new Policy())->add([
            'title' => 'PHPUnit 1783 code B', 'code' => 'tst-1783-uni', 'status' => PolicyLifecycle::STATUS_DRAFT,
        ]));
        // Code invalide : refusé.
        $this->assertFalse((new Policy())->add([
            'title' => 'PHPUnit 1783 code C', 'code' => 'TST 1783', 'status' => PolicyLifecycle::STATUS_DRAFT,
        ]));

        // Sans code : autant de politiques que voulu.
        foreach (['D', 'E'] as $suffix) {
            $policy = new Policy();
            $this->assertGreaterThan(0, (int) $policy->add([
                'title' => 'PHPUnit 1783 code ' . $suffix, 'code' => '', 'status' => PolicyLifecycle::STATUS_DRAFT,
            ]));
            $this->assertNull($policy->fields['code']);
        }

        // Garder son propre code à la mise à jour, pas prendre celui d'une autre.
        $this->assertTrue($first->update(['id' => $first->getID(), 'code' => 'TST-1783-UNI']));
        $other = new Policy();
        $otherId = (int) $other->add(['title' => 'PHPUnit 1783 code F', 'status' => PolicyLifecycle::STATUS_DRAFT]);
        $this->assertFalse($other->update(['id' => $otherId, 'code' => 'TST-1783-UNI']));
    }
}
