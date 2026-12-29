<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyLibrary;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\People\PersonnelComplianceProvider;
use GlpiPlugin\Grcmanager\Services\Policy\AcknowledgementRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Group;
use KnowbaseItem;
use KnowbaseItem_Item;
use Profile_User;

/**
 * L'accès au texte et aux documents d'une politique suit le public du moment ; les lignes de campagne
 * restent la preuve des confirmations.
 */
final class PolicyLiveAudienceTest extends GrcmanagerIntegrationTestCase
{
    private const TITLE = 'PHPUnit public du moment';
    private const TEXT_1 = 'Texte de la version une';
    private const TEXT_2 = 'Texte de la version deux';

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * Politique 1.0 approuvée, diffusée à un groupe (Alice et Bob) ; Nina n'en fait pas partie.
     *
     * @return array{policy: Policy, id: int, entity: int, group: int, alice: int, bob: int, nina: int}
     */
    private function launched(): array
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit public du moment');
        $group = (int) (new Group())->add(['name' => 'PHPUnit public', 'entities_id' => $entity]);
        $people = [];
        foreach (['alice', 'bob', 'nina'] as $name) {
            $people[$name] = $this->createTestUser(ucfirst($name), 'Public');
            $DB->insert(Profile_User::getTable(), [
                'users_id' => $people[$name], 'profiles_id' => 1, 'entities_id' => $entity, 'is_recursive' => 0,
            ]);
        }
        $this->join($group, $people['alice']);
        $this->join($group, $people['bob']);
        $policy = new Policy();
        $id = (int) $policy->add([
            'title'                => self::TITLE,
            'description'          => self::TEXT_1,
            'version'              => '1.0',
            'status'               => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'        => date('Y-m-d'),
            'acknowledgement_days' => 15,
            '_policy_approval'     => true,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue(PolicyAcknowledgement::addAudience($id, 'Group', $group));
        $policy->getFromDB($id);
        $this->assertSame(2, PolicyAcknowledgement::launch($policy, 2));

        return compact('policy', 'id', 'entity', 'group') + $people;
    }

    private function join(int $groupId, int $usersId): void
    {
        global $DB;

        $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $usersId]);
    }

    private function leave(int $groupId, int $usersId): void
    {
        global $DB;

        $DB->delete('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $usersId]);
    }

    private function attach(int $policyId, int $entityId): int
    {
        $documentsId = (int) (new Document())->add(['name' => 'PHPUnit annexe', 'entities_id' => $entityId]);
        (new Document_Item())->add([
            'documents_id' => $documentsId, 'itemtype' => Policy::class, 'items_id' => $policyId,
        ]);

        return $documentsId;
    }

    /** Version 2.0 approuvée avec un autre texte : nouvelle campagne. */
    private function publishVersion2(Policy $policy): void
    {
        $this->assertTrue($policy->update([
            'id' => $policy->getID(), 'version' => '2.0', 'description' => self::TEXT_2, '_policy_approval' => true,
        ]));
        $this->assertSame('2.0', PolicyAcknowledgement::getCurrentCampaign($policy->getID())['version']);
    }

    /**
     * @return array<string, mixed>
     */
    private function lineOf(int $policyId, int $usersId): array
    {
        global $DB;

        $campaign = PolicyAcknowledgement::getCurrentCampaign($policyId);

        return $DB->request([
            'FROM'  => PolicyAcknowledgement::LINES_TABLE,
            'WHERE' => ['plugin_grcmanager_policycampaigns_id' => $campaign['id'], 'users_id' => $usersId],
        ])->current() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function progress(int $policyId): array
    {
        return PolicyAcknowledgement::summarize(PolicyAcknowledgement::getCurrentCampaign($policyId))['progress'];
    }

    public function testAReplacedVersionNeverShowsTheTextInForce(): void
    {
        $data = $this->launched();
        foreach (['alice', 'bob'] as $name) {
            $line = (int) $this->lineOf($data['id'], $data[$name])['id'];
            $this->assertSame('', PolicyAcknowledgement::acknowledge($line, $data[$name]));
        }
        $this->leave($data['group'], $data['alice']);
        $this->publishVersion2($data['policy']);

        // Sortie du public : la preuve de sa confirmation, sans aucun texte.
        $alice = PolicyAcknowledgement::getMine($data['alice']);
        $this->assertSame(['1.0'], array_column($alice, 'version'));
        $this->assertNotNull($alice[0]['acknowledged']);
        $this->assertSame('', $alice[0]['description']);

        // Toujours du public : version en vigueur à lire ; l'ancienne ligne, sans texte figé, n'en montre pas.
        $bob = PolicyAcknowledgement::getMine($data['bob']);
        $this->assertSame(['2.0', '1.0'], array_column($bob, 'version'));
        $this->assertStringContainsString(self::TEXT_2, $bob[0]['description']);
        $this->assertSame('', $bob[1]['description']);
    }

    public function testTheFrozenTextOfTheConfirmedVersionIsShownToTheAudience(): void
    {
        global $DB;

        $data = $this->launched();
        $DB->insert(PolicyVersion::getTable(), [
            'plugin_grcmanager_policies_id' => $data['id'], 'version' => '1.0', 'revision' => 1,
            'status' => PolicyApprovalRules::VERSION_APPROVED, 'rendered_text' => self::TEXT_1,
        ]);
        foreach (['alice', 'bob'] as $name) {
            PolicyAcknowledgement::acknowledge((int) $this->lineOf($data['id'], $data[$name])['id'], $data[$name]);
        }
        $this->leave($data['group'], $data['alice']);
        $this->publishVersion2($data['policy']);

        $this->assertStringContainsString(
            self::TEXT_1,
            PolicyAcknowledgement::getMine($data['bob'])[1]['description']
        );
        $this->assertSame('', PolicyAcknowledgement::getMine($data['alice'])[0]['description']);
    }

    public function testAPersonWhoLeavesLosesAccessButHerConfirmationRemains(): void
    {
        $data = $this->launched();
        $document = $this->attach($data['id'], $data['entity']);
        $aliceLine = (int) $this->lineOf($data['id'], $data['alice'])['id'];
        $this->assertSame('', PolicyAcknowledgement::acknowledge($aliceLine, $data['alice']));
        $this->assertTrue(PolicyAcknowledgement::canDownload($data['id'], $document, $data['alice']));

        $this->leave($data['group'], $data['alice']);
        $this->leave($data['group'], $data['bob']);

        foreach (['alice', 'bob'] as $name) {
            $this->assertFalse(PolicyAcknowledgement::isInAudience($data['id'], $data[$name]), $name);
            $this->assertFalse(PolicyAcknowledgement::canDownload($data['id'], $document, $data[$name]), $name);
            $this->assertFalse(PolicyLibrary::isReadable($data['id'], $data[$name]), $name);
        }
        $alice = PolicyAcknowledgement::getMine($data['alice']);
        $this->assertCount(1, $alice);
        $this->assertSame('', $alice[0]['description']);
        $this->assertNotNull($alice[0]['acknowledged']);

        // Bob n'avait pas confirmé : plus rien à lire, ni à confirmer, ni à relancer.
        $bobLine = (int) $this->lineOf($data['id'], $data['bob'])['id'];
        $this->assertSame([], PolicyAcknowledgement::getMine($data['bob']));
        $this->assertNotContains(
            'policy_acknowledgement',
            array_column(MySpaceProvider::items($data['bob'], date('Y-m-d')), 'source')
        );
        $this->assertNotSame('', PolicyAcknowledgement::acknowledge($bobLine, $data['bob']));
        $this->assertSame([], PolicyAcknowledgement::getPendingUserIds($data['id']));
        $this->assertEmpty($this->lineOf($data['id'], $data['bob'])['date_acknowledged']);

        // Taux : la confirmation compte, la personne sortie sans confirmer n'est plus attendue.
        $progress = $this->progress($data['id']);
        $this->assertSame([1, 1, 100], [$progress['done'], $progress['total'], $progress['rate']]);
    }

    public function testAPersonWhoJoinsReadsAndConfirms(): void
    {
        $data = $this->launched();
        $document = $this->attach($data['id'], $data['entity']);
        $campaignId = (int) PolicyAcknowledgement::getCurrentCampaign($data['id'])['id'];
        $this->assertNotSame('', PolicyAcknowledgement::acknowledgeCampaign($campaignId, $data['nina']));
        $this->assertSame([], $this->lineOf($data['id'], $data['nina']), 'hors du public : aucune ligne');

        $this->join($data['group'], $data['nina']);

        $this->assertTrue(PolicyAcknowledgement::canDownload($data['id'], $document, $data['nina']));
        $mine = PolicyAcknowledgement::getMine($data['nina']);
        $this->assertCount(1, $mine);
        $this->assertTrue($mine[0]['pending']);
        $this->assertSame($campaignId, $mine[0]['campaigns_id']);
        $this->assertStringContainsString(self::TEXT_1, $mine[0]['description']);
        $this->assertSame([$data['id']], array_column(PolicyLibrary::getEntries($data['nina']), 'policies_id'));
        $this->assertContains(
            'policy_acknowledgement',
            array_column(MySpaceProvider::items($data['nina'], date('Y-m-d')), 'source')
        );
        $this->assertSame(3, $this->progress($data['id'])['total'], 'attendue dès son arrivée');
        $this->assertSame([], $this->lineOf($data['id'], $data['nina']), 'la lecture ne crée rien');

        $this->assertSame('', PolicyAcknowledgement::acknowledgeCampaign($campaignId, $data['nina']));
        $this->assertSame('', PolicyAcknowledgement::acknowledgeCampaign($campaignId, $data['nina']), 'idempotent');
        $line = $this->lineOf($data['id'], $data['nina']);
        $this->assertNotEmpty($line['date_acknowledged']);
        $this->assertSame(
            PolicyAcknowledgement::resolveMembers($data['id'])[$data['nina']],
            (int) $line['entities_id'],
            'même entité de décompte qu\'au lancement'
        );
        $this->assertFalse(PolicyAcknowledgement::getMine($data['nina'])[0]['pending']);
        $progress = $this->progress($data['id']);
        $this->assertSame([1, 3], [$progress['done'], $progress['total']]);
    }

    public function testRemindersFollowTheAudience(): void
    {
        global $DB;

        $data = $this->launched();
        $campaignId = (int) PolicyAcknowledgement::getCurrentCampaign($data['id'])['id'];
        // Campagne lancée il y a 20 jours, échéance passée de 5 jours.
        $launch = date('Y-m-d H:i:s', strtotime('-20 days'));
        $DB->update(PolicyAcknowledgement::CAMPAIGNS_TABLE, [
            'date_launch' => $launch, 'due_date' => date('Y-m-d', strtotime('-5 days')),
        ], ['id' => $campaignId]);
        $DB->update(PolicyAcknowledgement::LINES_TABLE, ['date_creation' => $launch], [
            'plugin_grcmanager_policycampaigns_id' => $campaignId,
        ]);
        $this->leave($data['group'], $data['bob']);
        $this->join($data['group'], $data['nina']);

        PolicyAcknowledgement::sendReminders(date('Y-m-d'));

        $this->assertNotEmpty($this->lineOf($data['id'], $data['alice'])['date_reminder']);
        $bob = $this->lineOf($data['id'], $data['bob']);
        $this->assertEmpty($bob['date_reminder'], 'sortie du public : pas relancée');
        $this->assertNotEmpty($bob['date_left']);
        $nina = $this->lineOf($data['id'], $data['nina']);
        $this->assertNotSame([], $nina, 'attendue');
        $this->assertEmpty($nina['date_reminder'], 'son délai commence à son arrivée');
        $this->assertSame(
            date('Y-m-d', strtotime('+15 days')),
            PolicyAcknowledgement::getMine($data['nina'])[0]['due_date']
        );
        $this->assertSame(
            [$data['alice']],
            array_column(
                PolicyAcknowledgement::summarize(PolicyAcknowledgement::getCampaign($campaignId))['latecomers'],
                'users_id'
            )
        );

        // De retour dans le public : de nouveau attendue, avec l'échéance de la campagne.
        $this->join($data['group'], $data['bob']);
        PolicyAcknowledgement::sendReminders(date('Y-m-d'));
        $this->assertEmpty($this->lineOf($data['id'], $data['bob'])['date_left']);
    }

    public function testAClosedCampaignKeepsTheAudienceOfItsReport(): void
    {
        $data = $this->launched();
        PolicyAcknowledgement::acknowledge(
            (int) $this->lineOf($data['id'], $data['alice'])['id'],
            $data['alice']
        );
        $this->leave($data['group'], $data['bob']);
        $this->join($data['group'], $data['nina']);
        $campaignId = (int) PolicyAcknowledgement::getCurrentCampaign($data['id'])['id'];
        $this->assertGreaterThan(0, PolicyAcknowledgement::close($campaignId));
        $atClosing = $this->progress($data['id']);
        $this->assertSame([1, 2], [$atClosing['done'], $atClosing['total']]);

        $this->join($data['group'], $data['bob']);
        $this->leave($data['group'], $data['nina']);
        $this->assertSame($atClosing, $this->progress($data['id']));
        $this->assertNotSame('', PolicyAcknowledgement::acknowledgeCampaign($campaignId, $data['bob']));
        // Close : plus rien à confirmer, mais le public du moment lit toujours la politique.
        $this->assertTrue(PolicyLibrary::isReadable($data['id'], $data['bob']));
        $this->assertFalse(PolicyLibrary::isReadable($data['id'], $data['nina']));
    }

    public function testThePersonSideAndThePolicySideGiveTheSameAudience(): void
    {
        global $DB;

        $data = $this->launched();
        $child = $this->createTestEntity($data['entity'], 'PHPUnit sous-entité');
        $DB->update('glpi_entities', ['ancestors_cache' => json_encode([0 => 0, $data['entity'] => $data['entity']])], [
            'id' => $child,
        ]);
        $omar = $this->createTestUser('Omar', 'Public');
        $DB->insert(Profile_User::getTable(), [
            'users_id' => $omar, 'profiles_id' => 1, 'entities_id' => $child, 'is_recursive' => 0,
        ]);
        $ines = $this->createTestUser('Ines', 'Public', ['is_active' => 0]);
        $this->join($data['group'], $ines);
        $people = [$data['alice'], $data['nina'], $omar, $ines];
        $compare = function (string $message) use ($data, $people): void {
            $members = PolicyAcknowledgement::resolveMembers($data['id']);
            foreach ($people as $usersId) {
                $this->assertSame(
                    $members[$usersId] ?? null,
                    PolicyAcknowledgement::policiesOfMember($usersId, $data['id'])[$data['id']] ?? null,
                    $message
                );
            }
        };
        $compare('groupe');
        PolicyAcknowledgement::addAudience($data['id'], 'Entity', $data['entity'], false);
        $compare('entité seule');
        $this->assertFalse(PolicyAcknowledgement::isInAudience($data['id'], $omar));
        PolicyAcknowledgement::addAudience($data['id'], 'Entity', $data['entity'], true);
        $this->assertTrue(PolicyAcknowledgement::isInAudience($data['id'], $omar), 'sous-entité');
        $this->assertFalse(PolicyAcknowledgement::isInAudience($data['id'], $ines), 'compte inactif');
        PolicyAcknowledgement::addAudience($data['id'], 'Profile', 1);
        $compare('profil');
    }

    public function testTheTitleIsNotShownFromALinkedArticle(): void
    {
        $data = $this->launched();
        $article = new KnowbaseItem();
        $articleId = (int) $article->add(['name' => 'PHPUnit article', 'answer' => 'Texte', 'users_id' => 2]);
        (new KnowbaseItem_Item())->add([
            'knowbaseitems_id' => $articleId, 'itemtype' => Policy::class, 'items_id' => $data['id'],
        ]);
        $article->getFromDB($articleId);
        $render = static function () use ($article): string {
            $_GET['start'] = 0;
            $_SESSION['glpilist_limit'] ??= 20;
            ob_start();
            KnowbaseItem_Item::showForItem($article);

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString(self::TITLE, $render(), 'droit de lecture des politiques');

        $_SESSION['glpiactiveprofile'][SectionRights::POLICY] = 0;
        $_SESSION['glpiactiveprofile']['plugin_grcmanager'] = 0;
        $_SESSION['glpiID'] = $data['nina'];
        $this->assertStringNotContainsString(self::TITLE, $render());

        $_SESSION['glpiID'] = $data['alice'];
        $html = $render();
        $this->assertStringContainsString(self::TITLE, $html, 'public de la politique');
        $this->assertStringNotContainsString('policy.form.php', $html);
    }

    public function testTheTabsAndTheReportShowTheCurrentAudience(): void
    {
        $data = $this->launched();
        $this->leave($data['group'], $data['bob']);
        $this->join($data['group'], $data['nina']);
        $campaign = PolicyAcknowledgement::getCurrentCampaign($data['id']);
        $render = static function (\CommonGLPI $item): string {
            ob_start();
            PolicyAcknowledgement::displayTabContentForItem($item);

            return (string) ob_get_clean();
        };

        $tab = $render($data['policy']);
        $this->assertSame(1, substr_count($tab, 'ti-user-minus'));
        $this->assertStringContainsString('0 / 2', $tab);
        $this->assertStringContainsString('0 / 2', PolicyAcknowledgement::renderReport($campaign));

        $_SESSION['glpiID'] = $data['nina'];
        $mine = $render(new \Preference());
        $this->assertStringContainsString('name="lines_id" value="0"', $mine);
        $this->assertStringContainsString('name="campaigns_id" value="' . $campaign['id'] . '"', $mine);
        $this->assertStringContainsString(self::TEXT_1, $mine);

        $_SESSION['glpiID'] = $data['bob'];
        $this->assertStringNotContainsString(self::TITLE, $render(new \Preference()));
    }

    public function testThePersonnelRecordIgnoresAPersonWhoLeft(): void
    {
        $data = $this->launched();
        $this->leave($data['group'], $data['bob']);
        PolicyAcknowledgement::sendReminders(date('Y-m-d'));

        $read = new \ReflectionMethod(PersonnelComplianceProvider::class, 'policies');
        $byUser = $read->invoke(null, [$data['alice'], $data['bob']]);
        $this->assertSame([self::TITLE], array_column($byUser[$data['alice']], 'title'));
        $this->assertArrayNotHasKey($data['bob'], $byUser);
        $this->assertSame(
            AcknowledgementRules::STATUS_OPEN,
            PolicyAcknowledgement::getCurrentCampaign($data['id'])['status']
        );
    }
}
