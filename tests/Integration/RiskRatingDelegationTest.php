<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use Group;
use Group_User;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationConfig;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #1361 : validation des modifications de cotation (#885) pendant l'absence d'un valideur,
 * sur une vraie instance. Exemple fictif : Vera Valideuse, seule membre du groupe de l'étape, est
 * absente et suppléée par Simon Suppleant (suppléants de GLPI, #618). Le suppléant tranche pour son
 * compte pendant la période seulement, la décision garde les deux noms, il est prévenu et voit la
 * demande dans Mon espace ; jamais l'auteur de la demande, même par délégation. Aucune comparaison
 * de texte traduit.
 */
final class RiskRatingDelegationTest extends GrcmanagerIntegrationTestCase
{
    private int $holder = 0;
    private int $substitute = 0;
    private int $group = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->holder = $this->createTestUser('Vera', 'Valideuse');
        $this->substitute = $this->createTestUser('Simon', 'Suppleant');
        $this->absence('-1 day', '+7 days');
        $DB->insert('glpi_validatorsubstitutes', [
            'users_id'            => $this->holder,
            'users_id_substitute' => $this->substitute,
        ]);
        DelegationConfig::save([DelegationRules::TYPE_RATING_APPROVAL]);
        $this->group = (int) (new Group())->add([
            'name'        => 'Comite des risques ' . random_int(1000, 9999),
            'entities_id' => 0,
        ]);
        (new Group_User())->add(['groups_id' => $this->group, 'users_id' => $this->holder]);
        Config::setConfigurationValues('plugin:grcmanager', [
            RatingApprovalSettings::ENABLED_KEY => '1',
            RatingApprovalSettings::GROUPS_KEY  => (string) json_encode([$this->group]),
        ]);
        RatingApprovalSettings::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        RatingApprovalSettings::reset();
    }

    private function absence(string $start, string $end): void
    {
        global $DB;

        $DB->update('glpi_users', [
            'substitution_start_date' => date('Y-m-d H:i:s', strtotime($start)),
            'substitution_end_date'   => date('Y-m-d H:i:s', strtotime($end)),
        ], ['id' => $this->holder]);
    }

    /** @return array<string, mixed> demande en attente d'une modification de cotation */
    private function request(): array
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title'       => 'Panne de la climatisation (fictif)',
            'category'    => 'physical',
            'probability' => 'possible',
            'impact'      => 'medium',
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);
        $this->assertTrue($risk->update(['id' => $id, 'probability' => 'probable']));
        $request = RiskRatingRequest::pendingForRisk($id);
        $this->assertIsArray($request);

        return $request;
    }

    public function testTheSubstituteDecidesForTheAbsentValidatorAndIsTraced(): void
    {
        $request = $this->request();
        $requestId = (int) $request['id'];

        // Le suppléant n'est pas membre du groupe : il ne tranche pas en son nom.
        $this->assertFalse(RiskRatingRequest::canDecide($request, $this->substitute));
        $this->assertTrue(RiskRatingRequest::canDecideOnBehalf($request, $this->holder, $this->substitute));
        // Il est prévenu avec le titulaire et voit la demande dans sa file de Mon espace.
        $this->assertEqualsCanonicalizing(
            [$this->holder, $this->substitute],
            RiskRatingRequest::stepDeciders($request)
        );
        $onBehalf = RiskRatingRequest::pendingOnBehalf($this->substitute);
        $this->assertSame([$requestId], array_map('intval', array_column($onBehalf, 'id')));
        $this->assertSame($this->holder, (int) $onBehalf[0]['on_behalf_of']);
        $items = MySpaceProvider::items($this->substitute, date('Y-m-d'));
        $this->assertContains('rating_approval', array_column($items, 'source'));
        $view = RiskRatingRequest::present($request, $this->substitute);
        $this->assertSame([$this->holder], array_column($view['on_behalf'], 'id'));

        // Décision pour le compte de la titulaire : la cotation est appliquée, les deux noms gardés.
        $this->assertTrue(RiskRatingRequest::decide($requestId, $this->holder, true, '', $this->substitute));
        $risk = new Risk();
        $risk->getFromDB((int) $request['plugin_grcmanager_risks_id']);
        $this->assertSame('probable', $risk->fields['probability']);
        $decision = RiskRatingRequest::decisions($requestId)[0];
        $this->assertSame($this->holder, (int) $decision['users_id']);
        $this->assertSame($this->substitute, (int) $decision['users_id_substitute']);
        $closed = RiskRatingRequest::forRisk((int) $request['plugin_grcmanager_risks_id'])[0];
        $this->assertSame(Rules::STATUS_APPROVED, $closed['status']);
        $this->assertTrue(RiskRatingRequest::present($closed, 0)['steps'][0]['delegated']);
        // Journal des décisions déléguées (#618).
        $this->assertSame(1, countElementsInTable(Delegation::TABLE, [
            'decision_type'       => DelegationRules::TYPE_RATING_APPROVAL,
            'users_id_holder'     => $this->holder,
            'users_id_substitute' => $this->substitute,
            'items_id'            => (int) $request['plugin_grcmanager_risks_id'],
        ]));
        $this->assertGreaterThan(0, countElementsInTable('glpi_plugin_grcmanager_auditlogs', [
            'action'   => 'delegated_decision',
            'itemtype' => Risk::class,
            'items_id' => (int) $request['plugin_grcmanager_risks_id'],
        ]));
    }

    public function testNoDelegationOutsideThePeriodOrWhenTheTypeIsNotDelegable(): void
    {
        $request = $this->request();

        $this->absence('-10 days', '-1 hour');
        $this->assertFalse(RiskRatingRequest::canDecideOnBehalf($request, $this->holder, $this->substitute));
        $this->assertFalse(RiskRatingRequest::decide((int) $request['id'], $this->holder, true, '', $this->substitute));
        $this->assertSame([], RiskRatingRequest::pendingOnBehalf($this->substitute));
        $this->assertSame([$this->holder], RiskRatingRequest::stepDeciders($request));

        $this->absence('-1 day', '+7 days');
        DelegationConfig::save([DelegationRules::TYPE_POLICY_APPROVAL]);
        $this->assertFalse(RiskRatingRequest::canDecideOnBehalf($request, $this->holder, $this->substitute));
    }

    public function testTheRequesterNeverValidatesEvenAsASubstitute(): void
    {
        // La demande est faite par le suppléant lui-même (session de test : super-administrateur).
        $request = $this->request();
        $request['users_id'] = $this->substitute;
        $this->assertFalse(RiskRatingRequest::canDecideOnBehalf($request, $this->holder, $this->substitute));

        // Ni pour le compte de l'auteur absent.
        $request['users_id'] = $this->holder;
        $this->assertFalse(RiskRatingRequest::canDecideOnBehalf($request, $this->holder, $this->substitute));
    }
}
