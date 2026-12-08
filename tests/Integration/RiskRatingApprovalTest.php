<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use Group;
use Group_User;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #885 : validation en plusieurs étapes d'une modification de cotation, sur une vraie
 * instance : modification retenue, étapes dans l'ordre, séparation des tâches, refus motivé,
 * application à la dernière étape, retrait, désactivation. Indépendant de la langue de l'instance :
 * aucune comparaison de texte traduit.
 */
final class RiskRatingApprovalTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        RatingApprovalSettings::reset();
    }

    private function group(string $name, array $members): int
    {
        $id = (int) (new Group())->add(['name' => $name . ' ' . random_int(1000, 9999), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        foreach ($members as $usersId) {
            (new Group_User())->add(['groups_id' => $id, 'users_id' => $usersId]);
        }

        return $id;
    }

    /** @param list<int> $groups */
    private function enable(array $groups): void
    {
        Config::setConfigurationValues('plugin:grcmanager', [
            RatingApprovalSettings::ENABLED_KEY => '1',
            RatingApprovalSettings::GROUPS_KEY  => (string) json_encode($groups),
        ]);
        RatingApprovalSettings::reset();
    }

    private function risk(): Risk
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title'       => 'Perte de la salle serveurs (fictif)',
            'category'    => 'physical',
            'probability' => 'possible',
            'impact'      => 'medium',
            'users_id'    => $this->createTestUser('Paul', 'Proprietaire'),
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    private function reload(Risk $risk): Risk
    {
        $risk->getFromDB($risk->getID());

        return $risk;
    }

    public function testDisabledByDefaultTheRatingChangesDirectly(): void
    {
        Config::setConfigurationValues('plugin:grcmanager', [RatingApprovalSettings::ENABLED_KEY => '0']);
        RatingApprovalSettings::reset();
        $this->assertFalse(RatingApprovalSettings::isEnabled());
        $risk = $this->risk();
        $this->assertTrue($risk->update(['id' => $risk->getID(), 'probability' => 'probable']));
        $this->assertSame('probable', $this->reload($risk)->fields['probability']);
        $this->assertNull(RiskRatingRequest::pendingForRisk($risk->getID()));
    }

    public function testEnabledWithoutGroupStaysInactive(): void
    {
        Config::setConfigurationValues('plugin:grcmanager', [
            RatingApprovalSettings::ENABLED_KEY => '1',
            RatingApprovalSettings::GROUPS_KEY  => '[]',
        ]);
        RatingApprovalSettings::reset();
        $this->assertFalse(RatingApprovalSettings::isEnabled());
    }

    public function testTwoStepValidationAppliesTheRatingAtTheLastStep(): void
    {
        $first = $this->createTestUser('Fanny', 'Premiere');
        $second = $this->createTestUser('Simon', 'Second');
        $groupA = $this->group('Comite des risques', [$first, (int) $_SESSION['glpiID']]);
        $groupB = $this->group('Direction', [$second, $first]);
        $this->enable([$groupA, $groupB]);
        $risk = $this->risk();
        $levelBefore = (string) $risk->fields['risk_level'];

        // La modification de cotation est retenue, le reste de la saisie est enregistré.
        $this->assertTrue($risk->update([
            'id'                    => $risk->getID(),
            'title'                 => 'Perte de la salle serveurs principale (fictif)',
            'probability'           => 'probable',
            'impact'                => 'medium',
            '_rating_change_reason' => 'Deux coupures en un mois',
        ]));
        $this->reload($risk);
        $this->assertSame('Perte de la salle serveurs principale (fictif)', $risk->fields['title']);
        $this->assertSame('possible', $risk->fields['probability']);
        $this->assertSame($levelBefore, $risk->fields['risk_level']);
        $request = RiskRatingRequest::pendingForRisk($risk->getID());
        $this->assertIsArray($request);
        $this->assertSame(1, (int) $request['current_step']);
        $this->assertSame(2, (int) $request['total_steps']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $request['users_id']);
        $this->assertSame(
            ['probability' => ['before' => 'possible', 'after' => 'probable']],
            json_decode((string) $request['changes'], true)
        );
        $this->assertSame('Deux coupures en un mois', $request['comment']);

        // Une seconde modification pendant l'attente est refusée.
        $risk->update(['id' => $risk->getID(), 'impact' => 'high']);
        $this->assertSame('medium', $this->reload($risk)->fields['impact']);
        $this->assertCount(1, RiskRatingRequest::forRisk($risk->getID()));

        // L'auteur ne valide jamais sa propre demande, même membre du groupe.
        $requestId = (int) $request['id'];
        $this->assertFalse(RiskRatingRequest::canDecide($request, (int) $_SESSION['glpiID']));
        $this->assertFalse(RiskRatingRequest::decide($requestId, (int) $_SESSION['glpiID'], true, ''));
        $this->assertFalse(RiskRatingRequest::decide($requestId, $second, true, ''), 'hors du groupe de l\'étape 1');
        $this->assertSame([$first], RiskRatingRequest::stepDeciders($request));
        $this->assertContains('rating_approval', array_column(MySpaceProvider::items($first, date('Y-m-d')), 'source'));

        // Étape 1 validée : la cotation ne change pas encore.
        $this->assertTrue(RiskRatingRequest::decide($requestId, $first, true, ''));
        $this->assertSame('possible', $this->reload($risk)->fields['probability']);
        $request = RiskRatingRequest::pendingForRisk($risk->getID());
        $this->assertSame(2, (int) $request['current_step']);
        // Une même personne ne valide pas deux étapes.
        $this->assertFalse(RiskRatingRequest::decide($requestId, $first, true, ''));
        $this->assertSame([$second], RiskRatingRequest::stepDeciders($request));

        // Étape 2 validée : la cotation est appliquée, niveau recalculé.
        $this->assertTrue(RiskRatingRequest::decide($requestId, $second, true, 'D\'accord'));
        $this->reload($risk);
        $this->assertSame('probable', $risk->fields['probability']);
        $this->assertNotSame('', (string) $risk->fields['risk_level']);
        $this->assertNull(RiskRatingRequest::pendingForRisk($risk->getID()));
        $closed = RiskRatingRequest::forRisk($risk->getID())[0];
        $this->assertSame(Rules::STATUS_APPROVED, $closed['status']);
        $this->assertNotNull($closed['date_decision']);
        $decisions = RiskRatingRequest::decisions($requestId);
        $this->assertSame([$first, $second], array_map('intval', array_column($decisions, 'users_id')));
        $this->assertSame([$groupA, $groupB], array_map('intval', array_column($decisions, 'groups_id')));
        $view = RiskRatingRequest::present($closed, $second);
        $this->assertCount(2, $view['steps']);
        $this->assertSame(['approved', 'approved'], array_column($view['steps'], 'state'));
        $this->assertFalse($view['can_decide']);
    }

    public function testARejectionNeedsAReasonAndKeepsTheRating(): void
    {
        $validator = $this->createTestUser('Rita', 'Refus');
        $this->enable([$this->group('Comite', [$validator])]);
        $risk = $this->risk();
        $risk->update(['id' => $risk->getID(), 'residual_probability' => 'rare', 'residual_impact' => 'low']);
        $request = RiskRatingRequest::pendingForRisk($risk->getID());
        $this->assertIsArray($request);
        $this->assertSame('', (string) $this->reload($risk)->fields['residual_probability']);

        $this->assertFalse(RiskRatingRequest::decide((int) $request['id'], $validator, false, ' '));
        $this->assertTrue(RiskRatingRequest::decide((int) $request['id'], $validator, false, 'Mesures non prouvées'));
        $this->assertSame('', (string) $this->reload($risk)->fields['residual_probability']);
        $this->assertSame(Rules::STATUS_REJECTED, RiskRatingRequest::forRisk($risk->getID())[0]['status']);

        // Une nouvelle demande est possible après le refus.
        $risk->update(['id' => $risk->getID(), 'residual_probability' => 'rare']);
        $this->assertIsArray(RiskRatingRequest::pendingForRisk($risk->getID()));
    }

    public function testWithdrawAndDisablingCancelPendingRequests(): void
    {
        $validator = $this->createTestUser('Vera', 'Valideuse');
        $this->enable([$this->group('Comite', [$validator])]);
        $risk = $this->risk();
        $risk->update(['id' => $risk->getID(), 'impact' => 'high']);
        $request = RiskRatingRequest::pendingForRisk($risk->getID());
        $this->assertFalse(RiskRatingRequest::withdraw((int) $request['id'], $validator), 'ni auteur ni droit');
        $this->assertTrue(RiskRatingRequest::withdraw((int) $request['id'], (int) $_SESSION['glpiID']));
        $this->assertSame(Rules::STATUS_WITHDRAWN, RiskRatingRequest::forRisk($risk->getID())[0]['status']);
        $this->assertSame('medium', $this->reload($risk)->fields['impact']);

        $risk->update(['id' => $risk->getID(), 'impact' => 'high']);
        $this->assertGreaterThanOrEqual(1, RiskRatingRequest::cancelAllPending());
        $this->assertNull(RiskRatingRequest::pendingForRisk($risk->getID()));
        $this->assertFalse(RiskRatingRequest::decide(
            (int) RiskRatingRequest::forRisk($risk->getID())[0]['id'],
            $validator,
            true,
            ''
        ));
    }

    public function testCreatingARiskIsNotSubjectToValidationAndPurgeForgetsRequests(): void
    {
        $this->enable([$this->group('Comite', [$this->createTestUser('Cora', 'Comite')])]);
        $risk = $this->risk();
        $this->assertSame('possible', $risk->fields['probability']);
        $this->assertSame([], RiskRatingRequest::forRisk($risk->getID()));

        $risk->update(['id' => $risk->getID(), 'probability' => 'rare']);
        $this->assertCount(1, RiskRatingRequest::forRisk($risk->getID()));
        $risk->delete(['id' => $risk->getID()], true);
        $this->assertSame([], RiskRatingRequest::forRisk($risk->getID()));
    }
}
