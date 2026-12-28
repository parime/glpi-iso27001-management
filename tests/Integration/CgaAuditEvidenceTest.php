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
 * Marqueurs, statuts et noms fictifs seulement, jamais de libellé traduit.
 */
final class CgaAuditEvidenceTest extends GrcmanagerIntegrationTestCase
{
    private const MARKER = 'id="grc-cga-audit-evidence"';

    private const CHECK = 'default_credentials_still_active';

    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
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
        if (!CgaAuditEvidence::isAvailable()) {
            $this->markTestSkipped('Configuration GLPI Auto n\'est pas actif sur cette instance.');
        }
        global $DB;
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
        if (\Plugin::isPluginActive(Rules::PLUGIN_KEY)) {
            $this->markTestSkipped('Configuration GLPI Auto est actif sur cette instance.');
        }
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
        $this->assertStringContainsString('name="cga_mapping[' . self::CHECK . '][]"', $html);
        $this->assertStringContainsString('name="save_cga_audit"', $html);
        $html = TemplateRenderer::getInstance()->render(CgaAuditBlock::template(), CgaAuditBlock::data() + [
            'csrf_token' => 'jeton', 'can_edit_config' => false, 'can_edit_sensitive' => false,
        ]);
        $this->assertStringNotContainsString('name="save_cga_audit"', $html);
    }

    public function testEvidenceFollowsTheLatestAuditTheSettingsAndTheRights(): void
    {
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
        $this->assertStringContainsString('data-cga-check="blueprint_drift"', $this->render('A.8.9'));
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
