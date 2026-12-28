<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use CommonITILActor;
use CronTask;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\Install\AiActIncidentFields;
use GlpiPlugin\Grcmanager\SecurityIncidentPostMortem;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecurityIncidentCardProvider;
use GlpiPlugin\Grcmanager\Services\Incident\AiActDeadlines;
use GlpiPlugin\Grcmanager\Services\Incident\AiActReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\PostMortem;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use ITILFollowup;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1888 : incident grave d'un système d'IA (AI Act, articles 26 et 73) sur l'incident de
 * sécurité. Assertions sur les champs et les clés, jamais sur les libellés traduits.
 */
final class SecurityIncidentAiActTest extends GrcmanagerIntegrationTestCase
{
    /** Après le 2 décembre 2027 : les règles des systèmes à haut risque s'appliquent. */
    private const DETECTED = '2027-12-10 08:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enable(true, true);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        FrameworkConfig::reset();
        AiActReportingConfig::reset();
    }

    private function enable(bool $framework, bool $option): void
    {
        FrameworkConfig::setEnabled(FrameworkSelection::AI_ACT, $framework);
        FrameworkConfig::reset();
        AiActReportingConfig::save($option);
        AiActReportingConfig::reset();
    }

    private function system(string $role, string $category = AiSystemRules::CATEGORY_HIGH): int
    {
        $id = (int) (new AiSystem())->add([
            'name' => 'PHPUnit IA fictive', 'entities_id' => 0, 'org_role' => $role, 'risk_category' => $category,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Mise à jour en cours : le cron tourne avec le nouveau code sur une table sans les nouvelles colonnes. */
    public function testCriteriaIgnoreTheAiActColumnUntilTheTableHasIt(): void
    {
        $incidents = PluginGrcmanagerSecurityIncident::getTable();
        $this->assertSame(
            AiActDeadlines::CASES,
            PluginGrcmanagerSecurityIncident::regulatedCriteria()[AiActDeadlines::FLAG] ?? null
        );
        $this->assertArrayHasKey(
            $incidents . '.' . AiActDeadlines::FLAG,
            PluginGrcmanagerSecurityIncident::regulatedCriteria($incidents)
        );

        // Table sans la colonne : le régime AI Act est ignoré, les autres régimes restent cherchés.
        $before = PluginGrcmanagerSecurityIncident::regulatedCriteria('glpi_tickets');
        $this->assertArrayNotHasKey('glpi_tickets.' . AiActDeadlines::FLAG, $before);
        $this->assertSame(
            ['nis2_applicable', 'personal_data_breach', 'dora_major', 'cra_report_type'],
            array_map(static fn (string $key): string => substr($key, strlen('glpi_tickets.')), array_keys($before))
        );
    }

    /** @param array<string, mixed> $fields */
    private function incident(array $fields, string $detected = self::DETECTED): PluginGrcmanagerSecurityIncident
    {
        global $DB;

        $incident = new PluginGrcmanagerSecurityIncident();
        $id = (int) $incident->add($fields + ['name' => 'PHPUnit AI Act', 'content' => 'x', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $DB->update(PluginGrcmanagerSecurityIncident::getTable(), ['date' => $detected], ['id' => $id]);
        $incident->getFromDB($id);

        return $incident;
    }

    private function render(callable $hook, PluginGrcmanagerSecurityIncident $incident): string
    {
        ob_start();
        $hook(['item' => $incident]);

        return (string) ob_get_clean();
    }

    private function section(PluginGrcmanagerSecurityIncident $incident): string
    {
        return $this->render('plugin_grcmanager_post_itil_info_section', $incident);
    }

    /** @return list<string> */
    private function keys(PluginGrcmanagerSecurityIncident $incident): array
    {
        return array_column(
            RegulatoryDeadlines::compute(PluginGrcmanagerSecurityIncident::regulatoryFields($incident->fields)),
            'key'
        );
    }

    public function testNothingIsShownUnlessTheFrameworkAndTheOptionAreOn(): void
    {
        $incident = $this->incident([
            'ai_act_case' => AiActDeadlines::CASE_GENERAL, 'ai_act_role' => AiSystemRules::ROLE_PROVIDER,
        ]);
        $this->assertSame([AiActDeadlines::REPORT, AiActDeadlines::COMPLETE_REPORT], $this->keys($incident));
        $this->assertStringContainsString('name="ai_act_report_at"', $this->section($incident));

        foreach ([[false, true], [true, false]] as [$framework, $option]) {
            $this->enable($framework, $option);
            $this->assertSame([], $this->keys($incident));
            $html = $this->section($incident);
            $this->assertStringNotContainsString('name="ai_act_case"', $html);
            $this->assertStringNotContainsString('name="ai_act_report_at"', $html);
        }
        $incident->getFromDB((int) $incident->getID());
        $this->assertSame(AiActDeadlines::CASE_GENERAL, $incident->fields['ai_act_case'], 'rien n\'est effacé');
    }

    public function testOptionIsOnByDefault(): void
    {
        \Config::deleteConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [AiActReportingConfig::CONFIG_KEY]);
        AiActReportingConfig::reset();

        $this->assertTrue(AiActReportingConfig::isEnabled());
    }

    public function testRoleComesFromTheSystemRecordUnlessChosen(): void
    {
        $provider = $this->system(AiSystemRules::ROLE_PROVIDER);
        $deployer = $this->system(AiSystemRules::ROLE_DEPLOYER, AiSystemRules::CATEGORY_MINIMAL);
        $incident = $this->incident(['ai_act_case' => 'unknown', 'ai_act_annex' => 'unknown']);
        $id = (int) $incident->getID();
        $this->assertSame('', $incident->fields['ai_act_case'], 'énumération fermée');
        $this->assertSame(AiActDeadlines::ANNEX_III, $incident->fields['ai_act_annex']);

        $save = function (array $input) use ($incident, $id): void {
            $this->assertTrue($incident->update(['id' => $id] + $input));
            $incident->getFromDB($id);
        };
        // Le formulaire envoie toujours les deux listes : rôle encore vide, repris de la fiche.
        $save([
            'ai_act_case' => AiActDeadlines::CASE_DEATH, AiActDeadlines::SYSTEM_FIELD => $provider, 'ai_act_role' => '',
        ]);
        $this->assertSame(AiSystemRules::ROLE_PROVIDER, $incident->fields['ai_act_role']);
        $save([AiActDeadlines::SYSTEM_FIELD => $deployer, 'ai_act_role' => AiSystemRules::ROLE_PROVIDER]);
        $this->assertSame(AiSystemRules::ROLE_DEPLOYER, $incident->fields['ai_act_role'], 'nouveau système');
        $html = $this->section($incident);
        $this->assertStringContainsString('data-ai-act-suspend', $html);
        $this->assertStringContainsString('data-ai-act-not-high-risk', $html);
        $this->assertStringContainsString('name="ai_act_inform_provider_at"', $html);
        $save([AiActDeadlines::SYSTEM_FIELD => $deployer, 'ai_act_role' => AiSystemRules::ROLE_PROVIDER]);
        $this->assertSame(AiSystemRules::ROLE_PROVIDER, $incident->fields['ai_act_role'], 'choix de la personne');

        $this->assertTrue((new AiSystem())->delete(['id' => $deployer], true));
        $incident->getFromDB($id);
        $this->assertSame(0, (int) $incident->fields[AiActDeadlines::SYSTEM_FIELD]);
        $this->assertSame(AiSystemRules::ROLE_PROVIDER, $incident->fields['ai_act_role']);
    }

    public function testUnreadableSystemIsNeverLinked(): void
    {
        $system = $this->system(AiSystemRules::ROLE_PROVIDER);
        $incident = $this->incident(['ai_act_case' => AiActDeadlines::CASE_GENERAL]);
        $right = AiSystem::RIGHTNAME;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        try {
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $incident->update(['id' => (int) $incident->getID(), AiActDeadlines::SYSTEM_FIELD => $system]);
            $incident->getFromDB((int) $incident->getID());
            $this->assertSame(0, (int) $incident->fields[AiActDeadlines::SYSTEM_FIELD]);
            $this->assertSame('', $incident->fields['ai_act_role']);
            $this->assertStringNotContainsString('PHPUnit IA fictive', $this->section($incident));
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    public function testDatesBannerDashboardMySpaceAndPostMortem(): void
    {
        $before = SecurityIncidentCardProvider::regulatoryDeadlinesAtRisk();
        $incident = $this->incident([
            'ai_act_case'              => AiActDeadlines::CASE_GENERAL,
            AiActDeadlines::SYSTEM_FIELD => $this->system(AiSystemRules::ROLE_DEPLOYER),
            '_users_id_assign'         => (int) $_SESSION['glpiID'],
        ]);
        $id = (int) $incident->getID();
        $status = (int) $incident->fields['status'];
        $this->assertTrue($incident->isUser(CommonITILActor::ASSIGN, (int) $_SESSION['glpiID']));
        $this->assertSame($before + 2, SecurityIncidentCardProvider::regulatoryDeadlinesAtRisk());
        $this->assertStringContainsString(
            htmlescape(PluginGrcmanagerSecurityIncident::getRegulatoryLabels()[AiActDeadlines::INFORM_PROVIDER]),
            $this->render('plugin_grcmanager_pre_itil_info_section', $incident)
        );
        $mine = array_filter(
            MySpaceProvider::items((int) $_SESSION['glpiID'], date('Y-m-d')),
            static fn (array $item): bool => $item['source'] === 'regulatory_notification' && $item['id'] === $id
        );
        $this->assertCount(2, $mine);

        $incident->update(['id' => $id, 'ai_act_inform_provider_at' => '2027-12-10T09:30']);
        $incident->getFromDB($id);
        $this->assertSame('2027-12-10 09:30:00', $incident->fields['ai_act_inform_provider_at']);
        $this->assertSame($status, (int) $incident->fields['status'], 'statut inchangé');
        $this->assertSame($before + 1, SecurityIncidentCardProvider::regulatoryDeadlinesAtRisk());
        $this->assertSame(
            [PostMortem::DEADLINE_DONE, PostMortem::DEADLINE_MISSING],
            array_column(SecurityIncidentPostMortem::collect($incident)['deadlines'], 'outcome')
        );
    }

    public function testCronAlertsOncePerStep(): void
    {
        $incident = $this->incident([
            'ai_act_case' => AiActDeadlines::CASE_GENERAL, 'ai_act_role' => AiSystemRules::ROLE_DEPLOYER,
        ]);
        $id = (int) $incident->getID();
        $count = static fn (): int => countElementsInTable(
            ITILFollowup::getTable(),
            ['itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => $id]
        );
        $before = $count();
        PluginGrcmanagerSecurityIncident::cronRegulatorydeadlines(new CronTask());
        PluginGrcmanagerSecurityIncident::cronRegulatorydeadlines(new CronTask());

        $this->assertSame($before + 2, $count());
    }

    public function testIncidentDetectedBeforeTheHighRiskRulesHasNoDeadline(): void
    {
        $incident = $this->incident([
            'ai_act_case' => AiActDeadlines::CASE_INFRASTRUCTURE, 'ai_act_role' => AiSystemRules::ROLE_PROVIDER,
        ], '2026-12-01 08:00:00');
        $report = SecurityIncidentPostMortem::collect($incident)['deadlines'];

        $this->assertSame(
            [PostMortem::DEADLINE_NOT_APPLICABLE],
            array_values(array_unique(array_column($report, 'outcome')))
        );
        $this->assertStringContainsString('ti-circle-off', $this->section($incident));
    }

    public function testReadOnlyUserCannotEdit(): void
    {
        $incident = $this->incident([
            'ai_act_case' => AiActDeadlines::CASE_GENERAL, 'ai_act_role' => AiSystemRules::ROLE_PROVIDER,
        ]);
        $right = PluginGrcmanagerSecurityIncident::$rightname;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        try {
            $_SESSION['glpiactiveprofile'][$right] = PluginGrcmanagerSecurityIncident::READALL;
            $incident->getFromDB((int) $incident->getID());
            $html = $this->section($incident);
            $this->assertMatchesRegularExpression('/name="ai_act_report_at"[^>]*disabled/s', $html);
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    public function testSearchOptionsAreUniqueAndColumnsExist(): void
    {
        global $DB;

        $options = array_filter(
            (new PluginGrcmanagerSecurityIncident())->rawSearchOptions(),
            static fn (array $option): bool => is_int($option['id'] ?? null)
        );
        $ids = array_column($options, 'id');
        $this->assertSame($ids, array_unique($ids));
        $byField = array_column($options, 'id', 'field');
        $this->assertSame(270, $byField['cra_final_report_at'], 'numéros existants inchangés');
        foreach ([...AiActDeadlines::FIELDS, AiActDeadlines::SYSTEM_FIELD, 'ai_act_report_at'] as $field) {
            $this->assertTrue($DB->fieldExists(AiActIncidentFields::INCIDENTS, $field, false), $field);
        }
    }
}
