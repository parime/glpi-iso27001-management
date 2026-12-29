<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\DoraClassification;
use GlpiPlugin\Grcmanager\DoraClassificationConfig;
use GlpiPlugin\Grcmanager\DoraClassificationForm;
use GlpiPlugin\Grcmanager\DoraFunction;
use GlpiPlugin\Grcmanager\DoraIncidentReport;
use GlpiPlugin\Grcmanager\DoraReportFields;
use GlpiPlugin\Grcmanager\SecurityIncidentPostMortem;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dora\ClassificationAnswers;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules as Rules;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1894 : classement DORA d'un incident de sécurité. Assertions sur les champs et les clés, jamais
 * sur les libellés traduits.
 */
final class DoraClassificationTest extends GrcmanagerIntegrationTestCase
{
    private const MAJOR = [
        'critical_functions' => 'yes', 'rep_media' => 'yes', 'cost_total' => '250000',
        'clients_affected' => '1200', 'clients_total' => '10000',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enable(true);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        FrameworkConfig::reset();
    }

    private function enable(bool $enabled): void
    {
        FrameworkConfig::setEnabled(FrameworkSelection::DORA, $enabled);
        FrameworkConfig::reset();
    }

    /** @param array<string, mixed> $fields */
    private function newIncident(array $fields = []): PluginGrcmanagerSecurityIncident
    {
        $incident = new PluginGrcmanagerSecurityIncident();
        $id = (int) $incident->add($fields + [
            'name' => 'PHPUnit DORA', 'content' => '<p>Panne fictive</p>', 'entities_id' => 0,
            'date' => '2026-12-01 08:00:00',
        ]);
        $this->assertGreaterThan(0, $id);
        $incident->getFromDB($id);

        return $incident;
    }

    /** @param array<string, mixed> $input */
    private function decide(PluginGrcmanagerSecurityIncident $incident, string $decision, array $input = []): bool
    {
        $kind = $input['kind'] ?? ClassificationAnswers::INCIDENT;
        $saved = DoraClassification::recordDecision($incident, $input + [
            'decision' => $decision, 'justification' => 'Motif fictif',
            'assessment_id' => DoraClassification::history((int) $incident->getID(), $kind)[0]['id'] ?? 0,
        ]);
        $incident->getFromDB((int) $incident->getID());

        return $saved;
    }

    private function tab(PluginGrcmanagerSecurityIncident $incident): string
    {
        ob_start();
        DoraClassification::displayTabContentForItem($incident);

        return (string) ob_get_clean();
    }

    public function testAnAssessmentProposesButNeverChangesTheIncident(): void
    {
        $incident = $this->newIncident();
        $id = (int) $incident->getID();
        $this->assertStringContainsString('name="save_assessment"', $this->tab($incident));
        $this->assertStringNotContainsString('name="save_decision"', $this->tab($incident));

        $this->assertTrue(DoraClassification::saveAssessment($incident, self::MAJOR));
        $incident->getFromDB($id);
        $history = DoraClassification::history($id);
        $this->assertCount(1, $history);
        $this->assertSame([Rules::MAJOR, ''], [$history[0]['proposal'], $history[0]['decision']]);
        $this->assertSame(0, (int) $incident->fields['dora_major']);
        $this->assertEmpty($incident->fields['dora_classified_at']);

        $html = $this->tab($incident);
        $this->assertStringContainsString('data-dora-proposal="major"', $html);
        $this->assertMatchesRegularExpression('/data-dora-condition="clients_percent" data-dora-state="yes"/', $html);
        $this->assertMatchesRegularExpression('/data-dora-condition="rep_loss" data-dora-state="unknown"/', $html);
    }

    public function testTheDecisionIsKeptWithItsReasonsAndDrivesTheExistingDeadlines(): void
    {
        $incident = $this->newIncident();
        $id = (int) $incident->getID();
        DoraClassification::saveAssessment($incident, self::MAJOR);
        $status = (int) $incident->fields['status'];

        $this->assertFalse($this->decide($incident, Rules::MAJOR, ['justification' => '  ']), 'motif obligatoire');
        $this->assertFalse($this->decide($incident, 'other'), 'énumération fermée');
        $this->assertFalse($this->decide($incident, Rules::MAJOR, ['classified_at' => '2099-01-01T00:00']));
        $this->assertFalse($this->decide($incident, Rules::MAJOR, ['assessment_id' => 0]), 'évaluation périmée');
        $this->assertSame(0, (int) $incident->fields['dora_major']);
        $this->assertCount(1, DoraClassification::history($id));

        $this->assertTrue($this->decide($incident, Rules::MAJOR, ['classified_at' => '2026-12-01T10:00']));
        $this->assertSame(1, (int) $incident->fields['dora_major']);
        $this->assertSame('2026-12-01 10:00:00', $incident->fields['dora_classified_at']);
        $this->assertSame($status, (int) $incident->fields['status'], 'statut inchangé');

        // Reclassement après la notification initiale : la case tombe, les dates restent, rappel affiché.
        $incident->update(['id' => $id, 'dora_initial_at' => '2026-12-01 11:00:00']);
        $this->assertTrue($this->decide($incident, Rules::NOT_MAJOR, ['justification' => 'Coûts revus']));
        $this->assertSame(0, (int) $incident->fields['dora_major']);
        $this->assertSame('2026-12-01 11:00:00', $incident->fields['dora_initial_at']);
        $history = DoraClassification::history($id);
        $this->assertSame([Rules::NOT_MAJOR, Rules::MAJOR, ''], array_column($history, 'decision'));
        $this->assertSame('Coûts revus', $history[0]['justification']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $history[0]['users_id']);
        $html = $this->tab($incident);
        $this->assertStringContainsString('data-dora-reclassified', $html);
        $this->assertStringContainsString('report=reclassification', $html);
        $rows = array_column(DoraIncidentReport::rows($incident, 'reclassification'), 'value', 'number');
        $this->assertSame('Coûts revus', $rows['2.10']);

        // Case modifiée ensuite dans la fiche : l'écart est signalé, jamais corrigé.
        $incident->update(['id' => $id, 'dora_major' => 1]);
        $incident->getFromDB($id);
        $this->assertStringContainsString('data-dora-box-differs', $this->tab($incident));

        $report = SecurityIncidentPostMortem::collect($incident)['dora'];
        $this->assertCount(1, $report);
        $this->assertSame('Coûts revus', $report[0]['justification']);
    }

    /** Le rapport de reclassement suppose une décision « majeur » ou une notification déjà envoyée. */
    public function testReclassificationReportNeedsAnEarlierMajorDecisionOrANotification(): void
    {
        $incident = $this->newIncident();
        DoraClassification::saveAssessment($incident, self::MAJOR);
        $this->assertFalse(DoraClassification::isReportAvailable($incident, 'reclassification'), 'aucune décision');

        $this->assertTrue($this->decide($incident, Rules::NOT_MAJOR));
        $this->assertFalse(DoraClassification::isReportAvailable($incident, 'reclassification'), 'jamais majeur');
        $html = $this->tab($incident);
        $this->assertStringContainsString('report=initial', $html);
        $this->assertStringNotContainsString('report=reclassification', $html);

        $this->assertTrue($this->decide($incident, Rules::MAJOR, ['classified_at' => '2026-12-01T10:00']));
        $this->assertFalse(DoraClassification::isReportAvailable($incident, 'reclassification'), 'encore majeur');

        $this->assertTrue($this->decide($incident, Rules::NOT_MAJOR));
        $this->assertTrue(DoraClassification::isReportAvailable($incident, 'reclassification'));
        $this->assertStringContainsString('report=reclassification', $this->tab($incident));
        $this->assertTrue(DoraClassification::isReportAvailable($incident, 'initial'));
        $this->assertFalse(DoraClassification::isReportAvailable($incident, 'unknown'));
    }

    /** L'autorité déjà prévenue doit l'être du reclassement ; la copie de l'incident repart sans ces dates (#1947). */
    public function testANotifiedIncidentCanBeReportedAsReclassified(): void
    {
        foreach (['dora_initial_at', 'dora_intermediate_at', 'dora_final_at'] as $field) {
            $incident = $this->newIncident([$field => '2026-12-01 11:00:00']);
            DoraClassification::saveAssessment($incident, self::MAJOR);
            $this->assertFalse(
                DoraClassification::isReportAvailable($incident, 'reclassification'),
                "$field : à décider"
            );
            $this->assertTrue($this->decide($incident, Rules::NOT_MAJOR));
            $this->assertTrue(DoraClassification::isReportAvailable($incident, 'reclassification'), $field);
            $this->assertStringContainsString('report=reclassification', $this->tab($incident));

            $copy = new PluginGrcmanagerSecurityIncident();
            $this->assertTrue($copy->getFromDB((int) $incident->clone()));
            $this->assertEmpty($copy->fields[$field]);
            $this->assertFalse(DoraClassification::isReportAvailable($copy, 'reclassification'), "$field : copie");
            DoraClassification::saveAssessment($copy, self::MAJOR);
            $this->assertTrue($this->decide($copy, Rules::NOT_MAJOR));
            $this->assertFalse(
                DoraClassification::isReportAvailable($copy, 'reclassification'),
                "$field : copie décidée"
            );
            $this->assertStringNotContainsString('report=reclassification', $this->tab($copy));
        }
    }

    public function testHistoryCannotBeRewritten(): void
    {
        $incident = $this->newIncident();
        DoraClassification::saveAssessment($incident, self::MAJOR);
        $row = new DoraClassification();
        $row->getFromDB((int) DoraClassification::history((int) $incident->getID())[0]['id']);

        $this->assertFalse($row->update(['id' => $row->getID(), 'proposal' => Rules::NOT_MAJOR]));
        $this->assertFalse($row->can($row->getID(), PURGE));
        // Conclusion et auteur recalculés : la saisie ne les fournit pas.
        $id = (int) (new DoraClassification())->add([
            'plugin_grcmanager_securityincidents_id' => (int) $incident->getID(),
            'kind' => ClassificationAnswers::INCIDENT, 'answers' => '[]', 'proposal' => Rules::MAJOR,
            'users_id' => 9999,
        ]);
        $this->assertTrue($row->getFromDB($id));
        $this->assertSame(Rules::UNKNOWN, $row->fields['proposal']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $row->fields['users_id']);

        $this->assertTrue($incident->delete(['id' => (int) $incident->getID()], true));
        $this->assertSame([], DoraClassification::history((int) $incident->getID()));
    }

    public function testInvalidAnswersAreRefused(): void
    {
        $incident = $this->newIncident();

        $this->assertFalse(DoraClassification::saveAssessment($incident, ['clients_affected' => '-3']));
        $this->assertSame([], DoraClassification::history((int) $incident->getID()));
    }

    public function testNothingWithoutTheDoraFramework(): void
    {
        $incident = $this->newIncident();
        DoraClassification::saveAssessment($incident, self::MAJOR);
        $id = (int) $incident->getID();
        $this->assertNotNull(DoraClassification::incident($id, UPDATE));

        $this->enable(false);
        $this->assertSame('', (new DoraClassification())->getTabNameForItem($incident));
        $this->assertSame('', $this->tab($incident));
        $this->assertNull(DoraClassification::incident($id));
        $this->assertFalse(DoraClassification::saveAssessment($incident, self::MAJOR));
        $this->assertSame([], SecurityIncidentPostMortem::collect($incident)['dora']);
        $this->assertCount(1, DoraClassification::history($id), 'rien n\'est effacé');
    }

    public function testReaderSeesButCannotSave(): void
    {
        $incident = $this->newIncident();
        DoraClassification::saveAssessment($incident, self::MAJOR);
        $id = (int) $incident->getID();
        $right = PluginGrcmanagerSecurityIncident::$rightname;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        try {
            $_SESSION['glpiactiveprofile'][$right] = PluginGrcmanagerSecurityIncident::READALL;
            $incident->getFromDB($id);
            $html = $this->tab($incident);
            $this->assertStringContainsString('data-dora-proposal="major"', $html);
            $this->assertStringNotContainsString('<form', $html);
            $this->assertNull(DoraClassification::incident($id, UPDATE));
            $this->assertFalse(DoraClassification::saveAssessment($incident, self::MAJOR));

            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertNull(DoraClassification::incident($id));
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    public function testRegisterFunctionsFollowTheRightsOfTheirProcess(): void
    {
        $process = (int) (new BusinessProcess())->add(['name' => 'PHPUnit paiements fictifs', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $process);
        $this->assertTrue(DoraFunction::saveFor($process, ['criticality' => 1]));
        $function = (int) DoraFunction::forProcess($process)['id'];
        $incident = $this->newIncident();
        DoraClassification::saveAssessment($incident, ['functions' => [$function, 999999]]);
        $this->assertSame(
            [$function],
            DoraClassification::history((int) $incident->getID())[0]['answers']['functions']
        );
        $this->assertStringContainsString('PHPUnit paiements fictifs', $this->tab($incident));

        $right = BusinessProcess::RIGHTNAME;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        try {
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertStringNotContainsString('PHPUnit paiements fictifs', $this->tab($incident));
            // Une personne sans ce droit n'efface pas le lien qu'elle ne voit pas.
            DoraClassification::saveAssessment($incident, ['rep_media' => 'no']);
            $this->assertSame(
                [$function],
                DoraClassification::history((int) $incident->getID())[0]['answers']['functions']
            );
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    public function testReportsArePrefilledAndShowWhatIsMissing(): void
    {
        $incident = $this->newIncident(['reference' => '']);
        DoraClassification::saveAssessment($incident, self::MAJOR + [
            'duration_minutes_h' => '26', 'duration_minutes_m' => '10', 'member_states' => ['FR', 'DE'],
        ]);
        $this->decide($incident, Rules::MAJOR, ['classified_at' => '2026-12-01T10:00']);

        $initial = array_column(DoraIncidentReport::rows($incident, 'initial'), null, 'number');
        $this->assertCount(25, $initial);
        $this->assertSame(gmdate('Y-m-d\TH:i:s', (int) strtotime('2026-12-01 10:00:00')), $initial['2.3']['value']);
        $this->assertSame('Panne fictive', $initial['2.4']['value']);
        $this->assertSame('FR, DE', $initial['2.6']['value']);
        $this->assertSame(DoraIncidentReport::MISSING, $initial['1.7']['status']);
        $this->assertSame(DoraIncidentReport::MISSING, $initial['2.9']['status'], 'inconnu, jamais « non »');
        $this->assertSame(DoraIncidentReport::OPTIONAL, $initial['2.8']['status']);

        $final = array_column(DoraIncidentReport::rows($incident, 'final'), 'value', 'number');
        $this->assertCount(76, $final);
        $this->assertSame(
            ['1200', '12.0', '01:02:10', '250000'],
            [$final['3.4'], $final['3.5'], $final['3.15'], $final['4.13']]
        );
        $this->assertCount(60, DoraIncidentReport::rows($incident, 'intermediate'));
        $this->assertCount(77, DoraIncidentReport::csvRows($incident, 'final'));
        $this->assertStringStartsWith('%PDF', DoraIncidentReport::pdf($incident, 'final'));
    }

    public function testCyberThreatIsVoluntaryAndLeavesTheIncidentAlone(): void
    {
        $incident = $this->newIncident();
        $threat = ['kind' => ClassificationAnswers::THREAT];
        $this->assertTrue(DoraClassification::saveAssessment($incident, $threat + [
            'threat_functions' => 'yes', 'threat_probability' => 'yes', 'threat_critical' => 'yes',
            'threat_impact' => 'Impact fictif',
        ]));
        $this->assertTrue($this->decide($incident, Rules::SIGNIFICANT, $threat));
        $this->assertSame(0, (int) $incident->fields['dora_major']);
        $this->assertSame([], DoraClassification::history((int) $incident->getID()), 'historiques séparés');
        $rows = array_column(DoraIncidentReport::rows($incident, 'threat'), 'value', 'number');
        $this->assertCount(20, $rows);
        $this->assertSame('Impact fictif', $rows['14']);
        $this->assertNotSame('', $rows['15']);
    }

    public function testInternalThresholdsAreShownNextToTheTextAndNeverLooser(): void
    {
        $this->assertNull(DoraClassificationConfig::clean(['cost_eur' => '100001']));
        $this->assertNull(DoraClassificationConfig::clean(['cost_eur' => 'x']));
        $this->assertSame(Rules::THRESHOLDS, DoraClassificationConfig::clean([]));
        $thresholds = (array) DoraClassificationConfig::clean(['cost_eur' => '50000']);
        DoraClassificationConfig::save($thresholds);
        $this->assertSame(50000, DoraClassificationConfig::thresholds()['cost_eur']);

        $incident = $this->newIncident();
        $calm = array_fill_keys([
            'relevant_clients', 'rep_complaints', 'rep_regulatory', 'rep_loss', 'data_availability',
            'data_authenticity', 'data_integrity', 'data_confidentiality', 'data_harm', 'data_access',
        ], 'no') + array_fill_keys(['clients_affected', 'counterparts_affected', 'transactions_affected',
            'transactions_value', 'duration_minutes_h', 'downtime_minutes_h'], '0');
        DoraClassification::saveAssessment($incident, $calm + [
            'critical_functions' => 'yes', 'rep_media' => 'yes', 'cost_total' => '60000', 'states_complete' => '1',
        ]);
        $html = $this->tab($incident);
        $this->assertStringContainsString('data-dora-proposal="not_major"', $html);
        $this->assertStringContainsString('data-dora-internal="major"', $html);
    }

    public function testEveryKeyHasALabel(): void
    {
        $conditions = DoraClassificationForm::conditionLabels();
        foreach (ClassificationAnswers::KINDS as $kind) {
            $fields = [];
            foreach (DoraClassificationForm::sections($kind) as $section) {
                foreach ($section['fields'] as $key => $field) {
                    $fields[$key] = $field['type'];
                }
            }
            $expected = ClassificationAnswers::FIELDS[$kind];
            ksort($fields);
            ksort($expected);
            $this->assertSame($expected, $fields, 'même liste de champs dans le formulaire et la saisie');
            foreach (DoraClassification::evaluate($kind, ['scope' => 'recurring'])['criteria'] as $criterion) {
                foreach (array_keys($criterion['conditions']) as $key) {
                    $this->assertArrayHasKey($key, $conditions);
                }
            }
        }
        $reasons = array_filter(
            (new \ReflectionClass(Rules::class))->getConstants(),
            static fn (string $name): bool => str_starts_with($name, 'REASON_'),
            ARRAY_FILTER_USE_KEY
        );
        $this->assertSame([], array_diff($reasons, array_keys(DoraClassificationForm::reasonLabels())));
        $this->assertSame(
            array_keys(Rules::THRESHOLDS),
            array_keys(DoraClassificationForm::thresholdLabels())
        );
        $this->assertCount(76, DoraReportFields::incidentFields());
    }
}
