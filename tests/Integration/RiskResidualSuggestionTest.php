<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use Group;
use Group_User;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\RiskResidualSuggestion;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;

/**
 * Issue #1444 : cotation résiduelle proposée d'après les mesures liées et les actions terminées,
 * sur une vraie instance : calcul, acceptation par le propriétaire seulement, passage par la
 * validation des modifications de cotation (#885), alerte « mesure en échec » sur un risque jugé
 * acceptable, et rien d'écrit sans droit. Indépendant de la langue : aucune comparaison de texte
 * traduit.
 */
final class RiskResidualSuggestionTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::setConfigurationValues('plugin:grcmanager', [
            ResidualSuggestionSettings::ENABLED_KEY   => '1',
            ResidualSuggestionSettings::MAX_STEPS_KEY => '2',
            RatingApprovalSettings::ENABLED_KEY       => '0',
        ]);
        ResidualSuggestionSettings::reset();
        RatingApprovalSettings::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ResidualSuggestionSettings::reset();
        RatingApprovalSettings::reset();
    }

    /** @return list<string> */
    private static function probabilities(): array
    {
        return RiskScale::probabilityKeys(RiskMatrixConfig::size());
    }

    /** @param array<string, mixed> $extra */
    private function risk(array $extra = []): Risk
    {
        $probabilities = self::probabilities();
        $impacts = RiskScale::impactKeys(RiskMatrixConfig::size());
        $risk = new Risk();
        $id = (int) $risk->add($extra + [
            'title'       => 'Vol de données clients (fictif) ' . random_int(1000, 9999),
            'category'    => 'technical',
            'probability' => end($probabilities),
            'impact'      => $impacts[1],
            'treatment'   => 'mitigate',
            'users_id'    => (int) $_SESSION['glpiID'],
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    /** Mesure de l'Annexe A liée au risque, au statut donné, avec un test (résultat ou aucun). */
    private function linkControl(Risk $risk, string $code, string $status, ?string $result): int
    {
        global $DB;

        $control = new Control();
        $soa = EntityPerimeter::controlIdsByCode((int) $risk->fields['entities_id']);
        $this->assertTrue($control->getFromDB($soa[$code] ?? 0));
        $DB->update(Control::getTable(), ['implementation_status' => $status, 'applicability' => 'yes'], [
            'id' => $control->getID(),
        ]);
        $DB->insert('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_controls_id' => $control->getID(),
            'plugin_grcmanager_risks_id'    => $risk->getID(),
        ]);
        if ($result !== null) {
            $this->assertGreaterThan(0, (int) (new ControlTest())->add([
                'plugin_grcmanager_controls_id' => $control->getID(),
                'result'                        => $result,
                'comment'                       => 'Constat fictif phpunit 1444',
                'test_date'                     => date('Y-m-d'),
            ]));
            // Le test peut avoir changé le statut (vérifiée, ou retour en mise en œuvre) : on le fixe.
            $DB->update(Control::getTable(), ['implementation_status' => $status], ['id' => $control->getID()]);
        }

        return $control->getID();
    }

    /** @param array<string, mixed> $suggestion */
    private function acceptSuggestion(Risk $risk, array $suggestion): string
    {
        return RiskResidualSuggestion::accept(
            $risk,
            (string) $suggestion['probability'],
            (string) $suggestion['impact']
        );
    }

    public function testFullyEffectiveControlLowersTheProbabilityByTheMaximum(): void
    {
        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $result = RiskResidualSuggestion::compute($risk->fields);

        $probabilities = self::probabilities();
        $this->assertSame(1.0, $result['coverage']);
        $this->assertIsArray($result['suggestion']);
        $this->assertSame($probabilities[count($probabilities) - 3], $result['suggestion']['probability']);
        $this->assertSame($risk->fields['impact'], $result['suggestion']['impact']);
        $this->assertSame(2, $result['suggestion']['steps']);
        $this->assertTrue($result['differs']);
        $this->assertFalse($result['alert']);
    }

    public function testCompletedActionsCountWithTheControls(): void
    {
        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'in_progress', null);
        foreach (['done', 'todo'] as $status) {
            $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add([
                'plugin_grcmanager_risks_id' => $risk->getID(),
                'description'                => 'Action fictive phpunit 1444',
                'users_id'                   => (int) $_SESSION['glpiID'],
                'status'                     => $status,
            ]));
        }
        $result = RiskResidualSuggestion::compute($risk->fields);
        // Mesure en cours : 0,25 ; une action sur deux terminée : 0,5 ; moyenne 0,375.
        $this->assertSame(0.375, $result['coverage']);
        $this->assertSame(1, $result['suggestion']['steps'] ?? null);
        $this->assertSame(2, $result['actions_total']);
        $this->assertSame(1, $result['actions_done']);
    }

    public function testNoControlAndNoActionGivesNoSuggestion(): void
    {
        $result = RiskResidualSuggestion::compute($this->risk()->fields);
        $this->assertNull($result['coverage']);
        $this->assertNull($result['suggestion']);
        $this->assertFalse($result['differs']);
    }

    public function testTheOwnerAcceptsAndTheResidualRatingChanges(): void
    {
        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $suggestion = RiskResidualSuggestion::compute($risk->fields)['suggestion'];
        $this->assertIsArray($suggestion);

        $this->assertSame('changed', RiskResidualSuggestion::accept($risk, 'unknown', $suggestion['impact']));
        $this->assertSame('', (string) $risk->fields['residual_probability']);

        $this->assertSame('applied', $this->acceptSuggestion($risk, $suggestion));
        $risk->getFromDB($risk->getID());
        $this->assertSame($suggestion['probability'], $risk->fields['residual_probability']);
        $this->assertSame($suggestion['impact'], $risk->fields['residual_impact']);
        $this->assertSame($suggestion['level'], $risk->fields['residual_level']);
        $this->assertFalse(RiskResidualSuggestion::compute($risk->fields)['differs']);
    }

    public function testSomeoneElseThanTheOwnerCannotAccept(): void
    {
        $risk = $this->risk(['users_id' => $this->createTestUser('Olivia', 'Proprietaire')]);
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $suggestion = RiskResidualSuggestion::compute($risk->fields)['suggestion'];
        $this->assertIsArray($suggestion);
        $this->assertFalse(RiskResidualSuggestion::canAccept($risk));
        $this->assertSame('denied', $this->acceptSuggestion($risk, $suggestion));
        $risk->getFromDB($risk->getID());
        $this->assertSame('', (string) $risk->fields['residual_probability']);
    }

    public function testAcceptanceGoesThroughTheRatingValidationWhenEnabled(): void
    {
        $groupId = (int) (new Group())->add([
            'name'        => 'Comite phpunit 1444 ' . random_int(1000, 9999),
            'entities_id' => 0,
        ]);
        (new Group_User())->add(['groups_id' => $groupId, 'users_id' => $this->createTestUser('Victor', 'Valideur')]);
        Config::setConfigurationValues('plugin:grcmanager', [
            RatingApprovalSettings::ENABLED_KEY => '1',
            RatingApprovalSettings::GROUPS_KEY  => (string) json_encode([$groupId]),
        ]);
        RatingApprovalSettings::reset();

        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $suggestion = RiskResidualSuggestion::compute($risk->fields)['suggestion'];
        $this->assertIsArray($suggestion);
        $this->assertSame('requested', $this->acceptSuggestion($risk, $suggestion));
        $risk->getFromDB($risk->getID());
        $this->assertSame('', (string) $risk->fields['residual_probability'], 'cotation inchangée avant validation');
        $request = RiskRatingRequest::pendingForRisk($risk->getID());
        $this->assertIsArray($request);
        $changes = json_decode((string) $request['changes'], true);
        $this->assertSame($suggestion['probability'], $changes['residual_probability']['after'] ?? null);
    }

    public function testFailingControlOnAnAcceptedRiskRaisesTheAlert(): void
    {
        $risk = $this->risk(['treatment' => 'accept']);
        $this->linkControl($risk, 'A.8.24', 'implemented', 'ineffective');
        $result = RiskResidualSuggestion::compute($risk->fields);
        $this->assertSame(1, $result['failing']);
        $this->assertTrue($result['acceptable']);
        $this->assertTrue($result['alert']);
        $this->assertContains($risk->getID(), RiskResidualSuggestion::alertingRiskIds());
    }

    public function testWithoutTheRightNothingIsWritten(): void
    {
        global $DB;

        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $suggestion = RiskResidualSuggestion::compute($risk->fields)['suggestion'];
        $this->assertIsArray($suggestion);
        $requests = countElementsInTable(RiskRatingRequest::getTable());
        $logs = countElementsInTable('glpi_logs');

        $right = $_SESSION['glpiactiveprofile'][Risk::$rightname];
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = 0;
        try {
            $this->assertFalse(RiskResidualSuggestion::canAccept($risk));
            $this->assertSame('denied', $this->acceptSuggestion($risk, $suggestion));
            $this->assertSame([], RiskResidualSuggestion::alertingRiskIds());
        } finally {
            $_SESSION['glpiactiveprofile'][Risk::$rightname] = $right;
        }
        $this->assertSame($requests, countElementsInTable(RiskRatingRequest::getTable()));
        $this->assertSame($logs, countElementsInTable('glpi_logs'));
        $row = $DB->request(['FROM' => Risk::getTable(), 'WHERE' => ['id' => $risk->getID()]])->current();
        $this->assertSame('', (string) $row['residual_probability']);
    }

    public function testTurnedOffNothingCanBeAccepted(): void
    {
        $risk = $this->risk();
        $this->linkControl($risk, 'A.8.24', 'verified', 'effective');
        $suggestion = RiskResidualSuggestion::compute($risk->fields)['suggestion'];
        $this->assertIsArray($suggestion);
        Config::setConfigurationValues('plugin:grcmanager', [ResidualSuggestionSettings::ENABLED_KEY => '0']);
        ResidualSuggestionSettings::reset();
        $this->assertSame('denied', $this->acceptSuggestion($risk, $suggestion));
    }
}
