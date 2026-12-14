<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccessReviewSuggestion;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewSuggestionRules as Rules;
use GlpiPlugin\Grcmanager\Training;
use Profile_User;
use User;

/**
 * Issue #1550 : les écarts de conformité du personnel (formations, charte, prise de connaissance des
 * politiques) affichés dans une revue des accès suivent les droits de la personne qui consulte. Sans
 * le droit « Personnes et sensibilisation », un relecteur ne voit qu'une raison neutre, sans le titre
 * des formations ni des politiques ; sans le droit « Politiques et procédures », les titres des
 * politiques restent cachés. Aucune assertion ne dépend de la langue : seuls les titres (données du
 * test) et le nombre de raisons sont vérifiés.
 */
final class AccessReviewComplianceRightsTest extends GrcmanagerIntegrationTestCase
{
    private const TRAINING_TITLE = 'PHPUnit 1550 formation obligatoire';
    private const POLICY_TITLE = 'PHPUnit 1550 politique';

    /** @var array<string, mixed> */
    private array $savedProfile = [];
    private int $savedUserId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedUserId = (int) $_SESSION['glpiID'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['glpiID'] = $this->savedUserId;
        parent::tearDown();
    }

    /**
     * Droits de la session : rubrique « Personnes », rubrique « Politiques », lecture des utilisateurs.
     */
    private function grant(int $people, int $policy, int $users): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::PEOPLE] = $people;
        $_SESSION['glpiactiveprofile'][SectionRights::POLICY] = $policy;
        $_SESSION['glpiactiveprofile'][User::$rightname] = $users;
    }

    /**
     * Collaborateur habilité dans l'entité racine (visible de la session), et son responsable.
     *
     * @return array{0: int, 1: int} [collaborateur, responsable]
     */
    private function createStaff(): array
    {
        global $DB;

        $chief = $this->createTestUser('Chloe', 'Cheffe1550');
        $staff = $this->createTestUser('Sam', 'Salarie1550', ['users_id_supervisor' => $chief]);
        $DB->insert(Profile_User::getTable(), [
            'users_id'     => $staff,
            'profiles_id'  => 2,
            'entities_id'  => 0,
            'is_recursive' => 0,
        ]);

        return [$staff, $chief];
    }

    /**
     * Ligne de revue « à examiner » avec un écart de formation, un écart de politiques et une
     * raison sans rapport avec la conformité.
     *
     * @return array<string, mixed>
     */
    private static function line(int $usersId): array
    {
        return [
            'users_id'           => $usersId,
            'decision'           => 'pending',
            'suggestion'         => Rules::EXAMINE,
            'suggestion_reasons' => json_encode([
                ['code' => Rules::R_COMPLIANCE_GAP, 'params' => [
                    'component' => 'training', 'detail' => 'pending', 'titles' => [self::TRAINING_TITLE],
                ]],
                ['code' => Rules::R_COMPLIANCE_GAP, 'params' => [
                    'component' => 'policies', 'detail' => 'pending', 'titles' => [self::POLICY_TITLE],
                ]],
                ['code' => Rules::R_NEVER_USED, 'params' => ['days' => 30]],
            ]),
        ];
    }

    /**
     * @return array{text: string, count: int, suggestion: string}
     */
    private static function shown(int $usersId): array
    {
        $decorated = AccessReviewSuggestion::decorate(self::line($usersId));

        return [
            'text'       => $decorated['suggestion_reasons_text'],
            'count'      => count($decorated['suggestion_reasons_list']),
            'suggestion' => $decorated['suggestion'],
        ];
    }

    public function testAllDetailsWithThePeopleAndPolicyRights(): void
    {
        [$staff] = $this->createStaff();
        $this->grant(READ, READ, READ);

        $shown = self::shown($staff);
        $this->assertStringContainsString(self::TRAINING_TITLE, $shown['text']);
        $this->assertStringContainsString(self::POLICY_TITLE, $shown['text']);
        $this->assertSame(3, $shown['count']);
    }

    public function testNoComplianceDetailWithoutThePeopleRight(): void
    {
        [$staff] = $this->createStaff();
        // Relecteur sans aucun droit sur le plugin (« Mes revues d'accès »), puis avec le seul droit
        // des politiques : aucun détail, une seule raison neutre à la place des deux écarts.
        foreach ([[0, 0, READ], [0, READ, READ], [0, ALLSTANDARDRIGHT, 0]] as [$people, $policy, $users]) {
            $this->grant($people, $policy, $users);
            $shown = self::shown($staff);
            $this->assertStringNotContainsString(self::TRAINING_TITLE, $shown['text']);
            $this->assertStringNotContainsString(self::POLICY_TITLE, $shown['text']);
            $this->assertSame(2, $shown['count'], 'une raison neutre et la raison sans rapport');
            $this->assertSame(Rules::EXAMINE, $shown['suggestion'], 'la suggestion reste « à examiner »');
        }
    }

    public function testPolicyTitlesNeedThePolicyRight(): void
    {
        [$staff] = $this->createStaff();
        $this->grant(READ, 0, READ);

        $shown = self::shown($staff);
        $this->assertStringContainsString(self::TRAINING_TITLE, $shown['text']);
        $this->assertStringNotContainsString(self::POLICY_TITLE, $shown['text']);
        $this->assertSame(3, $shown['count']);
    }

    public function testSupervisorAndOwnAccountKeepTheirAccess(): void
    {
        [$staff, $chief] = $this->createStaff();

        // Responsable hiérarchique, sans le droit « Personnes » : il voit déjà la fiche de conformité.
        $_SESSION['glpiID'] = $chief;
        $this->grant(0, READ, READ);
        $shown = self::shown($staff);
        $this->assertStringContainsString(self::TRAINING_TITLE, $shown['text']);
        $this->assertStringContainsString(self::POLICY_TITLE, $shown['text']);

        $this->grant(0, 0, READ);
        $shown = self::shown($staff);
        $this->assertStringContainsString(self::TRAINING_TITLE, $shown['text']);
        $this->assertStringNotContainsString(self::POLICY_TITLE, $shown['text']);

        // Son propre compte : tout, sans aucun droit.
        $_SESSION['glpiID'] = $staff;
        $this->grant(0, 0, 0);
        $shown = self::shown($staff);
        $this->assertStringContainsString(self::TRAINING_TITLE, $shown['text']);
        $this->assertStringContainsString(self::POLICY_TITLE, $shown['text']);
    }

    /**
     * De bout en bout : écart de formation réel, campagne lancée avec tous les droits, puis lignes du
     * relecteur (« Mes revues d'accès ») lues sans le droit « Personnes ».
     */
    public function testReviewerWithoutThePeopleRightDoesNotSeeTrainingTitles(): void
    {
        global $DB;

        [$staff] = $this->createStaff();
        $entityId = $this->createTestEntity(0, 'PHPUnit Revue 1550');
        $DB->insert(Profile_User::getTable(), [
            'users_id'     => $staff,
            'profiles_id'  => 2,
            'entities_id'  => $entityId,
            'is_recursive' => 0,
        ]);
        $longAgo = date('Y-m-d H:i:s', strtotime('-400 days'));
        $DB->update('glpi_users', [
            'begin_date'    => $longAgo,
            'date_creation' => $longAgo,
            'last_login'    => date('Y-m-d H:i:s', strtotime('-1 day')),
        ], ['id' => $staff]);
        $training = (int) (new Training())->add([
            'title'        => self::TRAINING_TITLE,
            'is_mandatory' => 1,
            'participants' => [$staff],
        ]);
        $this->assertGreaterThan(0, $training);
        $DB->update(
            'glpi_plugin_grcmanager_trainings_users',
            ['date_creation' => date('Y-m-d H:i:s', strtotime('-100 days'))],
            ['plugin_grcmanager_trainings_id' => $training, 'users_id' => $staff]
        );
        $campaign = new AccessReview();
        $campaignId = (int) $campaign->add([
            'name'         => 'PHPUnit revue 1550',
            'entities_id'  => $entityId,
            'is_recursive' => 0,
            'frequency'    => 'annual',
        ]);
        $this->assertGreaterThan(0, $campaignId);
        $campaign->getFromDB($campaignId);
        $campaign->launch();

        $lines = array_values(array_filter(
            AccessReview::getLines($campaignId),
            static fn (array $line): bool => $line['users_id'] === $staff
        ));
        $this->assertCount(1, $lines);
        $this->assertStringContainsString(self::TRAINING_TITLE, $lines[0]['suggestion_reasons_text']);
        $reviewer = (int) $lines[0]['reviewers_id'];
        $this->assertGreaterThan(0, $reviewer);
        $this->assertNotSame($staff, $reviewer);

        // Le relecteur, sans droit sur le plugin et qui n'est plus le responsable du collaborateur,
        // ouvre « Mes revues d'accès ».
        $DB->update(
            'glpi_users',
            ['users_id_supervisor' => $this->createTestUser('Nora', 'Nouvelle1550')],
            ['id' => $staff]
        );
        $_SESSION['glpiID'] = $reviewer;
        $this->grant(0, 0, READ);
        $mine = array_values(array_filter(
            AccessReview::getLinesForReviewer($reviewer),
            static fn (array $line): bool => $line['users_id'] === $staff
        ));
        $this->assertCount(1, $mine);
        $this->assertSame(Rules::EXAMINE, $mine[0]['suggestion']);
        $this->assertStringNotContainsString(self::TRAINING_TITLE, $mine[0]['suggestion_reasons_text']);
        $this->assertCount(1, $mine[0]['suggestion_reasons_list']);
    }
}
