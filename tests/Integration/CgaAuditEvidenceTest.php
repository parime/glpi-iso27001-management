<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CgaAuditEvidence;
use GlpiPlugin\Grcmanager\Config\Block\CgaAuditBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Feature\CgaAuditFeature;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\CgaAuditGapTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Control\CgaAuditRules as Rules;

/**
 * Issue #1908 : audit de configuration de Configuration GLPI Auto (CGA) comme preuve. Sans CGA, rien
 * ne s'affiche ; avec lui, la preuve cite le dernier audit et propose un écart, jamais créé seul.
 * Sans CGA sur l'instance (CI), ses deux tables lues par GRC sont créées avec leurs colonnes réelles et
 * le plugin est déclaré actif pour la durée d'un test. Marqueurs, statuts et noms fictifs seulement,
 * jamais de libellé traduit.
 */
final class CgaAuditEvidenceTest extends GrcmanagerIntegrationTestCase
{
    use SettingsBlockSession;

    private const MARKER = 'id="grc-cga-audit-evidence"';

    private const CHECK = 'default_credentials_still_active';

    /** @var list<string> tables de CGA créées par ce test */
    private static array $created = [];

    /** @var array<string, mixed> */
    private array $profile = [];

    /** @var array{0: mixed, 1: mixed} entités actives de la session, rendues dans tearDown() */
    private array $entities = [null, null];

    /** @var list<string> */
    private array $activePlugins = [];

    public static function setUpBeforeClass(): void
    {
        global $DB;

        parent::setUpBeforeClass();
        $tables = [
            Rules::RUNS_TABLE    => "`date_creation` timestamp NULL DEFAULT NULL,
                `users_id` int unsigned NOT NULL DEFAULT 0, `source` varchar(20) NOT NULL DEFAULT 'page',
                `score` int DEFAULT NULL, `statuses` text",
            Rules::HISTORY_TABLE => '`is_manual` tinyint NOT NULL DEFAULT 0',
        ];
        foreach ($tables as $table => $columns) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery(
                    "CREATE TABLE `$table` (`id` int unsigned NOT NULL AUTO_INCREMENT, $columns, PRIMARY KEY (`id`))"
                );
                self::$created[] = $table;
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        global $DB;

        foreach (self::$created as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
        }
        self::$created = [];
        parent::tearDownAfterClass();
    }

    private static function activePlugins(): \ReflectionProperty
    {
        return new \ReflectionProperty(\Plugin::class, 'activated_plugins');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'];
        $this->entities = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']];
        $this->activePlugins = (array) self::activePlugins()->getValue();
    }

    protected function tearDown(): void
    {
        self::activePlugins()->setValue(null, $this->activePlugins);
        [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $this->entities;
        $_SESSION['glpiactiveprofile'] = $this->profile;
        parent::tearDown();
    }

    private function render(string $code): string
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => $code]), $code);
        ob_start();
        $control->showForm($control->getID());

        return (string) ob_get_clean();
    }

    private function newNonconformityForm(string $check): string
    {
        ob_start();
        (new Nonconformity())->showForm(0, [CgaAuditEvidence::DRAFT_PARAM => $check]);

        return (string) ob_get_clean();
    }

    private function requireCga(): void
    {
        global $DB;
        self::activePlugins()->setValue(
            null,
            array_values(array_unique(array_merge($this->activePlugins, [Rules::PLUGIN_KEY])))
        );
        $this->assertTrue(CgaAuditEvidence::isAvailable());
        $_SESSION['glpiactiveprofile'][Rules::CGA_RIGHT] = READ | UPDATE;
        $_SESSION['glpiactiveprofile'][Rules::CORE_RIGHT] = READ | UPDATE;
        // Dans la transaction du test : les vrais audits reviennent à la fin.
        $DB->delete(Rules::RUNS_TABLE, [['id' => ['>', 0]]]);
        \Config::deleteConfigurationValues(CgaAuditEvidence::CONTEXT, [CgaAuditEvidence::SETTINGS_KEY]);
    }

    /**
     * @param array<string, string> $statuses
     */
    private function audit(int $now, int $daysAgo, array $statuses, int $score = 64): void
    {
        global $DB;
        $DB->insert(Rules::RUNS_TABLE, [
            'date_creation' => date('Y-m-d H:i:s', $now - $daysAgo * 86400),
            'source'        => 'page',
            'score'         => $score,
            'statuses'      => json_encode($statuses),
        ]);
    }

    public function testTheFeatureIsDiscovered(): void
    {
        $this->assertContains(
            CgaAuditFeature::class,
            FeatureRegistry::implementing(\GlpiPlugin\Grcmanager\Feature\ControlEvidenceProvider::class)
        );
    }

    public function testWithoutThePluginNothingIsShown(): void
    {
        self::activePlugins()->setValue(null, array_values(array_diff($this->activePlugins, [Rules::PLUGIN_KEY])));
        $this->assertFalse(CgaAuditEvidence::isAvailable());
        $this->assertFalse(CgaAuditBlock::canView());
        foreach (['A.5.17', 'A.8.2', 'A.8.9'] as $code) {
            $this->assertNull(CgaAuditFeature::controlEvidence($code), $code);
            $this->assertStringNotContainsString(self::MARKER, $this->render($code), $code);
        }
        $this->assertNull(CgaAuditEvidence::findingDraft(self::CHECK));
        $this->assertStringNotContainsString(
            CgaAuditEvidence::DRAFT_INPUT,
            $this->newNonconformityForm(self::CHECK)
        );
    }

    /**
     * Gabarits rendus sans CGA, sur un audit fictif : échappement, audit valable puis périmé.
     */
    public function testTheTemplatesEscapeAndShowAnExpiredAudit(): void
    {
        $runs = [
            ['date' => '2026-03-30 08:00:00', 'score' => 40, 'statuses' => [self::CHECK => 'critical']],
            ['date' => '2026-03-29 08:00:00', 'score' => 40, 'statuses' => [self::CHECK => 'critical']],
        ];
        foreach (['2026-03-31' => 'valid', '2026-06-30' => 'expired'] as $today => $state) {
            $evidence = Rules::evidence('A.5.17', $runs, Rules::mapping([]), 30, $today, true);
            $this->assertNotNull($evidence);
            $evidence = CgaAuditEvidence::present($evidence, 30);
            $this->assertSame($state === 'valid', $evidence['checks'][0]['propose_url'] !== '');
            $evidence['checks'][0]['label'] = '<img src=x onerror=alert(1)>';
            $html = TemplateRenderer::getInstance()->render(
                CgaAuditFeature::controlEvidenceTemplate(),
                ['evidence' => $evidence]
            );
            $this->assertStringContainsString('data-cga-validity="' . $state . '"', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $red = 'bg-danger-subtle text-danger-emphasis me-1"><i';
            $this->assertSame($state === 'valid', str_contains($html, $red));
        }

        $html = TemplateRenderer::getInstance()->render(CgaAuditBlock::template(), CgaAuditBlock::data() + [
            'csrf_token' => 'jeton', 'can_edit_config' => true, 'can_edit_sensitive' => true,
        ]);
        $this->assertStringContainsString('id="' . CgaAuditBlock::ANCHOR . '"', $html);
        $this->assertMatchesRegularExpression('/name=["\']cga_mapping\[' . self::CHECK . '\]\[\]["\']/', $html);
        $this->assertStringContainsString('name="save_cga_audit"', $html);
        $html = TemplateRenderer::getInstance()->render(CgaAuditBlock::template(), CgaAuditBlock::data() + [
            'csrf_token' => 'jeton', 'can_edit_config' => false, 'can_edit_sensitive' => false,
        ]);
        $this->assertStringNotContainsString('name="save_cga_audit"', $html);
    }

    public function testEvidenceFollowsTheLatestAuditTheSettingsAndTheRights(): void
    {
        global $DB;
        $this->requireCga();
        $now = $this->freezeClock();

        $this->assertTrue((CgaAuditEvidence::evidence('A.5.17') ?? [])['empty'], 'aucun audit enregistré');
        $this->audit($now, 1, [
            self::CHECK            => 'critical',
            'weak_password_policy' => 'ok',
            'blueprint_drift'      => 'warning',
        ]);
        $html = $this->render('A.5.17');
        $this->assertStringContainsString(self::MARKER, $html);
        $this->assertStringContainsString('data-cga-validity="valid"', $html);
        $this->assertStringContainsString('data-cga-check="' . self::CHECK . '" data-cga-status="critical"', $html);
        $this->assertStringContainsString('/plugins/configurationglpiauto/front/audit.php', $html);
        $this->assertStringNotContainsString(CgaAuditEvidence::DRAFT_PARAM . '=', $html, 'premier échec');
        // Dérive : sans Blueprint déjà appliqué, elle n'est pas évaluée.
        $drift = 'data-cga-check="blueprint_drift" data-cga-status="';
        $DB->delete(Rules::HISTORY_TABLE, [['id' => ['>', 0]]]);
        $this->assertStringContainsString($drift . 'na"', $this->render('A.8.9'));
        $DB->insert(Rules::HISTORY_TABLE, ['is_manual' => 0]);
        $this->assertStringContainsString($drift . 'warning"', $this->render('A.8.9'));
        $this->assertStringNotContainsString(self::MARKER, $this->render('A.5.1'));

        // Correspondance modifiée, puis réglage désactivé.
        CgaAuditEvidence::saveSettings(
            ['enabled' => true, 'max_age_days' => 30, 'mapping' => ['weak_password_policy' => ['A.5.1']]]
        );
        $this->assertStringContainsString('data-cga-check="weak_password_policy"', $this->render('A.5.1'));
        $this->assertStringNotContainsString('data-cga-check="weak_password_policy"', $this->render('A.5.17'));
        CgaAuditEvidence::saveSettings(['enabled' => false, 'max_age_days' => 30, 'mapping' => []]);
        $this->assertNull(CgaAuditEvidence::evidence('A.5.17'));
        CgaAuditEvidence::saveSettings(['enabled' => true, 'max_age_days' => 30, 'mapping' => []]);

        // Chacun des deux droits de la page d'audit de CGA est nécessaire.
        foreach ([Rules::CGA_RIGHT, Rules::CORE_RIGHT] as $right) {
            $kept = $_SESSION['glpiactiveprofile'][$right];
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertNull(CgaAuditEvidence::evidence('A.5.17'), $right);
            $this->assertSame('', CgaAuditEvidence::configData()['last_date'], $right);
            $_SESSION['glpiactiveprofile'][$right] = $kept;
        }
    }

    public function testTheSettingsBlockSavesAndRestoresTheMapping(): void
    {
        $this->openBlockSession();
        try {
            $this->requireCga();
            $this->audit($this->freezeClock(), 1, [self::CHECK => 'critical', 'controle_futur' => 'ok']);
            $this->assertTrue(CgaAuditBlock::canView());
            $html = $this->renderBlock(CgaAuditBlock::template(), CgaAuditBlock::data());
            $this->assertStringContainsString('value="controle_futur"', $html, 'contrôle d\'une CGA plus récente');

            $this->submit(CgaAuditBlock::class, [
                'save_cga_audit'   => '1',
                'cga_max_age_days' => '15',
                'cga_checks'       => [self::CHECK, 'controle_futur'],
                'cga_mapping'      => ['controle_futur' => ['A.5.1', 'inconnue']],
            ]);
            $settings = CgaAuditEvidence::settings();
            $this->assertFalse($settings['enabled']);
            $this->assertSame(15, $settings['max_age_days']);
            $this->assertSame([], $settings['mapping'][self::CHECK]);
            $this->assertSame(['A.5.1'], $settings['mapping']['controle_futur']);

            $this->submit(CgaAuditBlock::class, ['reset_cga_audit_mapping' => '1']);
            $settings = CgaAuditEvidence::settings();
            $this->assertSame([], $settings['mapping']);
            $this->assertSame(15, $settings['max_age_days'], 'seule la correspondance est rétablie');
        } finally {
            $this->closeBlockSession();
        }
    }

    public function testAnExpiredAuditProvesNothingAndProposesNoGap(): void
    {
        $this->requireCga();
        $now = $this->freezeClock();
        $this->audit($now, 40, [self::CHECK => 'critical']);
        $this->audit($now, 41, [self::CHECK => 'critical']);
        $html = $this->render('A.5.17');
        $this->assertStringContainsString('data-cga-validity="expired"', $html);
        $this->assertStringNotContainsString(CgaAuditEvidence::DRAFT_PARAM . '=', $html);
        $this->assertNull(CgaAuditEvidence::findingDraft(self::CHECK));
    }

    public function testAGapIsProposedThenLinkedOnceSaved(): void
    {
        global $DB;
        $this->requireCga();
        $now = $this->freezeClock();
        $this->audit($now, 1, [self::CHECK => 'critical', 'weak_password_policy' => 'warning']);
        $this->audit($now, 5, [self::CHECK => 'critical', 'weak_password_policy' => 'warning']);
        $before = countElementsInTable(Nonconformity::getTable());

        $this->assertStringContainsString(
            CgaAuditEvidence::DRAFT_PARAM . '=' . self::CHECK,
            $this->render('A.5.17')
        );
        $form = $this->newNonconformityForm(self::CHECK);
        $this->assertStringContainsString(
            'name="' . CgaAuditEvidence::DRAFT_INPUT . '" value="' . self::CHECK . '"',
            $form
        );
        $this->assertStringContainsString('A.5.17, A.8.2, A.8.5', $form);
        $this->assertSame($before, countElementsInTable(Nonconformity::getTable()), 'rien n\'est créé avant');
        // Alerte seulement, contrôle inconnu, clé mal formée : aucune proposition.
        foreach (['weak_password_policy', 'inconnu', '"><script>'] as $key) {
            $this->assertNull(CgaAuditEvidence::findingDraft($key), $key);
        }

        // Sans droit de création : la preuve reste, sans proposition.
        $kept = $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME] = READ;
        $this->assertStringNotContainsString(CgaAuditEvidence::DRAFT_PARAM . '=', $this->render('A.5.17'));
        $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME] = $kept;

        $draft = CgaAuditEvidence::findingDraft(self::CHECK);
        $this->assertNotNull($draft);
        $finding = new Nonconformity();
        $id = (int) $finding->add([
            'title'                       => 'Ecart fictif CGA',
            'description'                 => 'Description fictive',
            'finding_type'                => $draft['finding_type'],
            'severity'                    => $draft['severity'],
            'entities_id'                 => $draft['entities_id'],
            CgaAuditEvidence::DRAFT_INPUT => self::CHECK,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, countElementsInTable(CgaAuditGapTables::GAPS, ['check_key' => self::CHECK]));
        $html = $this->render('A.5.17');
        $this->assertStringContainsString('Ecart fictif CGA', $html);
        $this->assertStringNotContainsString(CgaAuditEvidence::DRAFT_PARAM . '=', $html, 'écart déjà ouvert');
        $this->assertNull(CgaAuditEvidence::findingDraft(self::CHECK));

        // Écart d'une entité hors de la session : jamais cité.
        $other = $this->createTestEntity(0, 'PHPUnit CGA ' . bin2hex(random_bytes(4)));
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $DB->update(Nonconformity::getTable(), ['entities_id' => $other, 'is_recursive' => 0], ['id' => $id]);
        $this->assertStringNotContainsString('Ecart fictif CGA', $this->render('A.5.17'));
        $DB->update(Nonconformity::getTable(), ['entities_id' => 0, 'status' => 'closed'], ['id' => $id]);

        // Écart clos mais contrôle toujours en échec : proposé de nouveau.
        $this->assertNotNull(CgaAuditEvidence::findingDraft(self::CHECK));
        $finding->delete(['id' => $id], true);
        $this->assertSame(0, countElementsInTable(CgaAuditGapTables::GAPS, ['check_key' => self::CHECK]));
    }
}
