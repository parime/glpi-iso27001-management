<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use CommonDBTM;
use Computer;
use Document;
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditBatch;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\BackupEvidenceReport;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\CausalLink;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\IsmsScopeTables;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\LinkedItems;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OperatingProcedure;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Pdf\RiskRegisterReport;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyCoverage;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskResidualSuggestion;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\RiskTreatmentItem;
use GlpiPlugin\Grcmanager\Services\License\LicenseComplianceRules;
use GlpiPlugin\Grcmanager\Services\License\LicenseInventory;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SoftwareLicenseCompliance;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\Waiver;
use Group;
use KnowbaseItem;
use KnowbaseItem_Item;
use Supplier;
use User;

/**
 * Issue #2042 : écrans et exports avec beaucoup de fiches.
 *
 * - Chaque lecture groupée est comparée à l'ancien calcul (une fiche à la fois), avec des éléments d'une
 *   entité que la session ne voit pas, pour plusieurs sessions.
 * - Le nombre de requêtes de chaque écran reste le même quand le nombre de fiches triple : ce garde-fou ne
 *   dépend pas de la vitesse de la machine.
 */
final class LargeVolumeBatchTest extends GrcmanagerIntegrationTestCase
{
    /** Écart toléré : ce que GLPI lit une fois de temps en temps (session, lots de 1 000). */
    private const TOLERANCE = 5;

    private int $visible;

    private int $hidden;

    /** @var array<class-string, list<int>> */
    private array $ids = [];

    /** @var list<int> */
    private array $users = [];

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->visible = $this->createTestEntity(0, 'PHPU volume visible');
        $this->hidden = $this->createTestEntity(0, 'PHPU volume cachée');
        $this->useEntities([0, $this->visible]);
        for ($i = 0; $i < 4; $i++) {
            $this->users[] = $this->createTestUser("Prénom$i", "Volume$i");
        }
        $this->grow(12);
        self::resetCaches();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        self::resetCaches();
        parent::tearDown();
    }

    private static function resetCaches(): void
    {
        ItemStandard::reset();
        EntityPerimeter::reset();
    }

    /** @param list<int> $entities */
    private function useEntities(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = in_array(0, $entities, true) ? [] : [0];
    }

    /** @param array<string, mixed> $row */
    private static function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    /**
     * Ajoute $count fiches de chaque registre, réparties entre la racine, l'entité visible et la cachée.
     */
    private function grow(int $count): void
    {
        $controls = array_values(EntityPerimeter::controlIdsByCode(0));
        $p = 'glpi_plugin_grcmanager_';
        for ($k = 0; $k < $count; $k++) {
            $i = count($this->ids[Risk::class] ?? []);
            $entity = [
                'entities_id' => [0, $this->visible, $this->hidden][$i % 3], 'is_recursive' => intdiv($i, 3) % 2,
            ];
            $user = $this->users[$i % count($this->users)];
            $past = $this->today('-' . ($i % 20 + 5) . ' days');
            $new = fn (string $itemtype, array $row): int
                => $this->ids[$itemtype][] = self::insert($itemtype::getTable(), $row);

            $supplier = $new(Supplier::class, ['name' => "PHPU fournisseur $i"] + $entity);
            $document = $new(Document::class, ['name' => "PHPU document $i", 'filename' => "d$i.pdf"] + $entity);
            $computer = $new(Computer::class, ['name' => "PHPU poste $i"] + $entity);
            $article = $new(KnowbaseItem::class, ['name' => "PHPU article $i"] + $entity);
            $risk = $new(Risk::class, [
                'title' => "PHPU risque $i", 'users_id' => $user, 'treatment' => $i % 4 === 0 ? 'accept' : 'mitigate',
                'probability' => 'high', 'impact' => 'high', 'status' => 'in_progress',
            ] + $entity);
            self::insert(RiskTreatmentAction::getTable(), [
                'plugin_grcmanager_risks_id' => $risk, 'description' => "PHPU action $i", 'status' => 'open',
                'due_date' => $past, 'users_id' => $user,
            ] + $entity);
            self::insert("{$p}controls_risks", [
                'plugin_grcmanager_controls_id' => $controls[$i % 20], 'plugin_grcmanager_risks_id' => $risk,
            ]);
            $policy = $new(Policy::class, [
                'title' => "PHPU procédure $i", 'status' => 'approved', 'users_id' => $user, 'version' => '1.0',
                'policy_type' => 'procedure', 'users_id_lastreviewer' => $user,
            ]);
            if ($i % 4 === 0) {
                ItemStandard::set(Policy::class, $policy, [StandardRules::ISO9001]);
            }
            self::insert("{$p}policies_controls", [
                'plugin_grcmanager_policies_id' => $policy, 'plugin_grcmanager_controls_id' => $controls[$i % 20],
            ]);
            self::insert("{$p}policyaudiences", [
                'plugin_grcmanager_policies_id' => $policy, 'itemtype' => 'Entity', 'items_id' => 0,
            ]);
            $campaign = self::insert("{$p}policycampaigns", [
                'plugin_grcmanager_policies_id' => $policy, 'version' => '1.0', 'status' => 'open',
                'date_launch' => "$past 08:00:00", 'due_date' => $past, 'users_id' => $user,
            ]);
            foreach ([0, $this->visible, $this->hidden] as $n => $line) {
                self::insert("{$p}policycampaigns_users", [
                    'plugin_grcmanager_policycampaigns_id' => $campaign, 'users_id' => $this->users[$n],
                    'entities_id' => $line, 'date_acknowledged' => ($i + $n) % 2 === 0 ? "$past 09:00:00" : null,
                ]);
            }
            foreach ([[Policy::class, $policy], [Control::class, $controls[$i % 20]]] as [$itemtype, $itemsId]) {
                self::insert(Document_Item::getTable(), [
                    'documents_id' => $document, 'itemtype' => $itemtype, 'items_id' => $itemsId,
                ] + $entity);
                self::insert(Evidence::getTable(), [
                    'documents_id' => $document, 'itemtype' => $itemtype, 'items_id' => $itemsId,
                    'valid_until' => $past, 'users_id' => $user,
                ] + $entity);
            }
            self::insert(KnowbaseItem_Item::getTable(), [
                'knowbaseitems_id' => $article, 'itemtype' => Policy::class, 'items_id' => $policy,
            ]);
            $new(SupplierRisk::class, [
                'title' => "PHPU risque fournisseur $i", 'suppliers_id' => $supplier, 'risk_level' => 'high',
                'status' => 'open',
            ] + $entity);
            $process = $new(BusinessProcess::class, [
                'name' => "PHPU processus $i", 'rto_hours' => 4, 'rpo_hours' => 2, 'users_id' => $user,
            ] + $entity);
            foreach ([10, 40] as $days) {
                $this->ids[BusinessProcessRecovery::class][] = self::insert(BusinessProcessRecovery::getTable(), [
                    'plugin_grcmanager_businessprocesses_id' => $process, 'measured_minutes' => 60 * ($i % 8 + 1),
                    'test_date' => $this->today("-$days days"), 'measured_rpo_minutes' => 30,
                ]);
            }
            self::insert(Document_Item::getTable(), [
                'documents_id' => $document, 'itemtype' => BusinessProcessRecovery::class,
                'items_id' => end($this->ids[BusinessProcessRecovery::class]),
            ] + $entity);
            $context = $new(ContextItem::class, [
                'name' => "PHPU enjeu $i", 'kind' => 'issue', 'users_id' => $user, 'users_id_lastreviewer' => $user,
            ] + $entity);
            $activity = $new(ProcessingActivity::class, [
                'name' => "PHPU traitement $i", 'status' => 'active', 'users_id' => $user,
                'legal_basis' => $i % 2 === 0 ? 'legitimate_interests' : 'contract',
            ] + $entity);
            // Un lien vers la fiche visible, un vers une fiche de l'entité cachée, un vers une fiche absente.
            foreach (array_unique([$risk, $this->ids[Risk::class][min(2, $i)], 99999999]) as $riskId) {
                self::insert("{$p}contextitems_items", [
                    'plugin_grcmanager_contextitems_id' => $context, 'itemtype' => Risk::class, 'items_id' => $riskId,
                ]);
            }
            $activityLinks = [[Supplier::class, $supplier], [Control::class, $controls[$i % 20]]];
            if ($i < 12) {
                // GLPI lit lui-même les groupes de chaque poste : pas compté par le garde-fou.
                $activityLinks[] = [Computer::class, $computer];
            }
            foreach ($activityLinks as $link) {
                self::insert("{$p}processingactivities_items", [
                    'plugin_grcmanager_processingactivities_id' => $activity, 'itemtype' => $link[0],
                    'items_id' => $link[1],
                ]);
            }
            $audit = $new(Audit::class, [
                'title' => "PHPU audit $i", 'audit_type' => 'internal', 'status' => 'planned', 'users_id' => $user,
                'planned_date' => $this->today('+10 days'),
            ] + $entity);
            self::insert(AuditTeam::TABLE, [
                'plugin_grcmanager_audits_id' => $audit, 'users_id' => $this->users[($i + 1) % 4],
                'role' => AuditTeam::ROLE_AUDITOR,
            ]);
            self::insert("{$p}audits_businessprocesses", [
                'plugin_grcmanager_audits_id' => $audit, 'plugin_grcmanager_businessprocesses_id' => $process,
            ]);
            self::insert("{$p}auditchecklistitems", [
                'plugin_grcmanager_audits_id' => $audit, 'ref_type' => 'control', 'code' => 'A.5.1',
            ]);
            self::insert(Nonconformity::getTable(), [
                'title' => "PHPU écart $i", 'status' => 'open', 'users_id' => $user, 'severity' => 'minor',
                'plugin_grcmanager_audits_id' => $audit, 'due_date' => $past, 'date_creation' => "$past 08:00:00",
            ] + $entity);
            self::insert(Waiver::getTable(), [
                'name' => "PHPU dérogation $i", 'status' => 'approved', 'users_id' => $user,
                'date_end' => $this->today('+' . ($i % 5 + 1) . ' days'),
            ] + $entity);
            self::insert(IsmsScopeTables::ITEMS, [
                'entities_id' => 0, 'kind' => 'interface', 'itemtype' => 'Supplier', 'items_id' => $supplier,
            ]);
        }
    }

    /**
     * Les sessions de comparaison : entités, compte et droits.
     *
     * @return iterable<string, null>
     */
    private function sessions(): iterable
    {
        $base = $_SESSION;
        $sessions = [
            'deux entités'      => [[0, $this->visible], []],
            'visible seule'     => [[$this->visible], []],
            'cachée seule'      => [[$this->hidden], []],
            'sans documents'    => [[0, $this->visible], [Document::$rightname]],
            'sans fournisseurs' => [[0, $this->visible], [Supplier::$rightname]],
            'sans risques'      => [[0, $this->visible], [Risk::$rightname]],
        ];
        foreach ($sessions as $name => [$entities, $removed]) {
            $_SESSION = $base;
            $this->useEntities($entities);
            foreach ($removed as $right) {
                $_SESSION['glpiactiveprofile'][$right] = 0;
            }
            self::resetCaches();
            yield $name => null;
        }
        $_SESSION = $base;
        self::resetCaches();
    }

    private static function queries(callable $run): int
    {
        global $DB;

        $counter = static fn (): int
            => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
        self::resetCaches();
        $before = $counter();
        $run();

        // La seconde lecture du compteur se compte elle-même.
        return $counter() - $before - 1;
    }

    // ------------------------------------------------------------------ Lectures communes.

    public function testLinkedItemsAnswerLikeReadingEachItem(): void
    {
        $types = [
            Risk::class, Policy::class, Document::class, Supplier::class, SupplierRisk::class, Computer::class,
            BusinessProcess::class, KnowbaseItem::class,
        ];
        $hidden = 0;
        foreach ($this->sessions() as $session => $nothing) {
            $linked = new LinkedItems();
            foreach ($types as $itemtype) {
                $linked->load($itemtype, [...$this->ids[$itemtype], 0, null, 99999999]);
                foreach ([...$this->ids[$itemtype], 0, 99999999] as $id) {
                    $message = "$session, $itemtype $id";
                    ItemStandard::reset();
                    $readable = FormPreset::readableId($itemtype, $id) > 0;
                    $can = $id > 0 && (new $itemtype())->can($id, READ);
                    $update = $id > 0 && (new $itemtype())->can($id, UPDATE);
                    $name = FormPreset::linkName($itemtype, $id);
                    $this->assertSame($readable, $linked->canRead($itemtype, $id), $message);
                    $this->assertSame($can, $linked->can($itemtype, $id), $message);
                    $this->assertSame($update, $linked->can($itemtype, $id, UPDATE), $message);
                    $this->assertSame($name, $linked->linkName($itemtype, $id), $message);
                    $hidden += $id > 0 && $id !== 99999999 && !$can ? 1 : 0;
                }
            }
        }
        $this->assertGreaterThan(20, $hidden, 'Des éléments que la session ne voit pas.');
    }

    public function testNamesAreThoseOfGlpi(): void
    {
        $linked = (new LinkedItems())->load(User::class, $this->users);
        foreach ([...$this->users, 2, 99999999] as $id) {
            $this->assertSame((string) getUserName($id), $linked->userName($id));
        }
        $this->assertSame('', $linked->userName(0));
        foreach ([$this->users[0], 2] as $id) {
            $this->assertSame(FormPreset::linkName(User::class, $id), $linked->linkName(User::class, $id));
        }
        $group = self::insert(Group::getTable(), ['name' => 'PHPU groupe', 'completename' => 'PHPU groupe']);
        $this->assertSame(FormPreset::linkName(Group::class, $group), $linked->linkName(Group::class, $group));

        // Au-delà de quelques entités, les noms sont lus ensemble : même réponse, entité absente comprise.
        $entities = [0, $this->visible, $this->hidden];
        for ($i = 0; $i < 8; $i++) {
            $entities[] = $this->createTestEntity(0, "PHPU entité $i");
        }
        foreach ([...$entities, 99999999] as $id) {
            $this->assertSame(
                (string) Dropdown::getDropdownName(Entity::getTable(), $id),
                EntityPerimeter::entityName($id)
            );
        }
        $this->assertSame([], LinkedItems::rowsBy(Risk::getTable(), 'id', []));
        $this->assertNull($linked->get(Risk::class, 99999999));
    }

    public function testReadableRowsForUpdateKeepsOnlyEditableItems(): void
    {
        global $DB;

        foreach ([[0, $this->visible], [$this->visible]] as $entities) {
            $this->useEntities($entities);
            $rows = iterator_to_array($DB->request([
                'FROM' => SupplierRisk::getTable(), 'WHERE' => ['id' => $this->ids[SupplierRisk::class]],
            ]), false);
            $expected = array_values(array_filter(
                $rows,
                static fn (array $row): bool => (new SupplierRisk())->can((int) $row['id'], UPDATE)
            ));
            $this->assertSame($expected, EntityPerimeter::readableRows(new SupplierRisk(), $rows, UPDATE));
            $this->assertLessThan(count($rows), count($expected));
        }
    }

    // ------------------------------------------------------------------ Registres et exports.

    public function testRiskRegisterRowsAreTheSame(): void
    {
        global $DB;

        foreach ($this->sessions() as $session => $nothing) {
            $register = RiskRegisterReport::build();
            $expected = [];
            foreach (
                $DB->request([
                    'FROM'  => Risk::getTable(),
                    'WHERE' => EntityPerimeter::criteria(Risk::getTable()),
                    'ORDER' => 'title ASC',
                ]) as $row
            ) {
                $this->assertSame(
                    RiskTreatmentItem::planSummary((int) $row['id']),
                    RiskTreatmentItem::planSummary(
                        (int) $row['id'],
                        RiskTreatmentAction::getActionsForRisks([(int) $row['id']])[(int) $row['id']] ?? []
                    )
                );
                $line = RiskRegisterReport::row($row);
                $line['owner'] = (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '';
                $expected[] = $line;
            }
            $this->assertSame($expected, $register['risks'], $session);
        }
    }

    public function testTheRiskRegisterPdfHasEverySectionInOneFile(): void
    {
        $empty = array_fill_keys(array_keys(RiskRegisterReport::build()['risks'][0]), '');
        $pages = static function (int $count, ?array $exposure) use ($empty): int {
            $risks = [];
            for ($i = 0; $i < $count; $i++) {
                $risks[] = ['title' => "Ligne-$i."] + $empty;
            }
            $pdf = PdfRenderer::renderHtmlToPdf(
                TemplateRenderer::getInstance()->render('@grcmanager/pdf/risk_register_report.html.twig', [
                    'report_title' => 'PHPU', 'generated_at_label' => '', 'risks' => $risks, 'accepted' => [],
                    'levels' => Risk::getRiskLevels(), 'positions' => [], 'by_level' => ['data' => []],
                    'matrix_size' => '5', 'open_count' => ['label' => '', 'number' => 0],
                    'total_count' => $count, 'financial_exposure' => $exposure,
                ]),
                'landscape'
            );
            self::assertStringStartsWith('%PDF-', $pdf);

            return (int) preg_match_all('~/Type /Page\b(?!s)~', $pdf);
        };
        $this->assertSame(2, $pages(3, null), 'Le tableau, puis les acceptations sur une nouvelle page.');
        $total = ['count' => 0, 'before' => '', 'after' => '', 'avoided' => ''];
        $this->assertSame(3, $pages(3, ['rows' => [], 'total' => $total]), 'Exposition financière à la fin.');
        $this->assertGreaterThan(8, $pages(300, null));
    }

    public function testResidualSuggestionReadsTheSameControls(): void
    {
        global $DB;

        $risks = iterator_to_array($DB->request([
            'FROM' => Risk::getTable(), 'WHERE' => ['id' => $this->ids[Risk::class]],
        ]), false);
        $controls = RiskResidualSuggestion::linkedControlsOf($risks);
        $plans = RiskTreatmentAction::getActionsForRisks($this->ids[Risk::class]);
        $found = 0;
        foreach ($risks as $risk) {
            $id = (int) $risk['id'];
            $codes = [];
            foreach (
                $DB->request([
                    'SELECT'     => ['c.code'],
                    'FROM'       => 'glpi_plugin_grcmanager_controls_risks AS l',
                    'INNER JOIN' => [
                        Control::getTable() . ' AS c' => [
                            'FKEY' => ['l' => 'plugin_grcmanager_controls_id', 'c' => 'id'],
                        ],
                    ],
                    'WHERE'      => [
                        'l.plugin_grcmanager_risks_id' => $id,
                        ['NOT' => ['c.applicability' => 'no']],
                    ] + EntityPerimeter::controlCriteria((int) $risk['entities_id'], 'c'),
                    'ORDER'      => 'c.code ASC',
                ]) as $row
            ) {
                $codes[] = $row['code'];
            }
            $found += count($codes);
            $this->assertSame($codes, array_column($controls[$id], 'code'));
            $this->assertSame(RiskTreatmentAction::getActionsForRisk($id), $plans[$id] ?? []);
            $this->assertSame(
                RiskResidualSuggestion::compute($risk),
                RiskResidualSuggestion::compute($risk, $controls[$id], $plans[$id] ?? [])
            );
        }
        $this->assertGreaterThan(5, $found);
    }

    public function testContextExportNamesOnlyReadableItems(): void
    {
        global $DB;

        foreach ($this->sessions() as $session => $nothing) {
            $expected = [];
            foreach ($this->ids[ContextItem::class] as $id) {
                $context = new ContextItem();
                $context->getFromDB($id);
                $names = [];
                foreach (Risk::canView() ? ContextItem::getLinkedIds($id, Risk::class) : [] as $riskId) {
                    $risk = new Risk();
                    if ($risk->can($riskId, READ)) {
                        $names[] = $risk->fields['title'];
                    }
                }
                sort($names, SORT_NATURAL);
                $expected[$context->fields['name']] = $names;
            }
            foreach (ContextItem::exportLines() as $line) {
                if (isset($expected[$line['name']])) {
                    $this->assertSame($expected[$line['name']], $line['risks'], $session);
                    $this->assertStringStartsWith('Volume', $line['owner']);
                    $this->assertSame($line['owner'], $line['last_reviewer']);
                }
            }
        }
        $this->assertNotSame([], $DB->request(['FROM' => ContextItem::getTable()])->current());
    }

    public function testProcessingRegisterIsTheSame(): void
    {
        foreach ($this->sessions() as $session => $nothing) {
            $rows = array_column(ProcessingActivity::registerRows(), null, 'name');
            foreach ($this->ids[ProcessingActivity::class] as $id) {
                $activity = new ProcessingActivity();
                $activity->getFromDB($id);
                $row = $rows[$activity->fields['name']] ?? null;
                $this->assertSame($activity->can($id, READ), $row !== null, $session);
                if ($row === null) {
                    continue;
                }
                $items = [];
                foreach (ProcessingActivity::getLinks($id) as $link) {
                    $item = new $link['itemtype']();
                    if (
                        ProcessingActivity::canSeeLinkedItem($link['itemtype'], $link['items_id'])
                        && !$item instanceof Control && $item->getFromDB($link['items_id'])
                    ) {
                        $items[] = $item::getTypeName(1) . ' : ' . $item->getName();
                    }
                }
                $this->assertSame(implode("\n", $items), $row['items'], $session);
                $this->assertSame(
                    implode(', ', array_map(ProcessingActivity::getCheckLabel(...), $activity->getChecks())),
                    $row['checks'],
                    $session
                );
                $this->assertSame((string) getUserName((int) $activity->fields['users_id']), $row['owner']);
            }
        }
    }

    public function testGapStockNamesTheSameOwners(): void
    {
        $report = GapStockReport::report(GapStockReport::filters([]));
        $this->assertNotSame([], $report['open_rows']);
        foreach ($report['open_rows'] as $row) {
            $this->assertSame($row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '', $row['owner']);
            $this->assertNotSame($this->hidden, (int) $row['entities_id']);
        }
    }

    // ------------------------------------------------------------------ Procédures et politiques.

    public function testProceduresAreThoseReadOneByOne(): void
    {
        $ids = $this->ids[Policy::class];
        foreach ($this->sessions() as $session => $nothing) {
            $progress = PolicyAcknowledgement::currentProgress($ids);
            $documents = PolicyVersion::countPolicyDocuments($ids);
            foreach ($ids as $id) {
                $campaign = PolicyAcknowledgement::getCurrentCampaign($id);
                $this->assertNotNull($campaign);
                $this->assertSame($campaign, $progress[$id]['campaign'], $session);
                $this->assertSame(
                    PolicyAcknowledgement::summarize($campaign)['progress'],
                    $progress[$id]['progress'],
                    $session
                );
                $this->assertSame(count(PolicyVersion::policyDocuments($id)), $documents[$id] ?? 0);
            }
        }
        $this->assertSame([], PolicyAcknowledgement::currentProgress([]));
        $this->assertSame([], PolicyVersion::countPolicyDocuments([]));
    }

    public function testPolicyChoicesAreTheEditablePolicies(): void
    {
        global $DB;

        foreach ($this->sessions() as $session => $nothing) {
            $expected = [];
            foreach ($DB->request(['FROM' => Policy::getTable(), 'ORDER' => 'title']) as $row) {
                ItemStandard::reset();
                if ((new Policy())->can((int) $row['id'], UPDATE)) {
                    $expected[(int) $row['id']] = (string) $row['title'];
                }
            }
            ItemStandard::reset();
            $this->assertSame($expected, PolicyCoverage::policyChoices(), $session);
        }
    }

    // ------------------------------------------------------------------ Contrôles, calendrier, liens.

    public function testOverdueActionsAreThoseOfReadableRisks(): void
    {
        global $DB;

        foreach ($this->sessions() as $session => $nothing) {
            $result = ConsistencyCheck::run($this->today(), ['treatment_action_overdue'])['treatment_action_overdue'];
            $expected = [];
            if (Risk::canView() && RiskTreatmentAction::canView()) {
                foreach (
                    $DB->request([
                        'FROM'  => RiskTreatmentAction::getTable(),
                        'WHERE' => [
                            'plugin_grcmanager_risks_id' => $this->ids[Risk::class],
                        ] + getEntitiesRestrictCriteria(RiskTreatmentAction::getTable(), '', '', true),
                    ]) as $action
                ) {
                    if ((new Risk())->can((int) $action['plugin_grcmanager_risks_id'], READ)) {
                        $expected[] = (int) $action['plugin_grcmanager_risks_id'];
                    }
                }
            }
            $found = array_values(array_intersect(array_column($result['gaps'], 'id'), $this->ids[Risk::class]));
            sort($expected);
            sort($found);
            $this->assertSame($expected, $found, $session);
        }
    }

    public function testCalendarShowsTheReadableEvidencesOfThePeriod(): void
    {
        global $DB;

        $begin = $this->today('-12 days');
        $end = $this->today();
        $shown = 0;
        foreach ($this->sessions() as $session => $nothing) {
            foreach ([null, $this->users[1]] as $usersId) {
                $expected = 0;
                foreach (
                    $DB->request([
                        'FROM'  => Evidence::getTable(),
                        'WHERE' => ['documents_id' => $this->ids[Document::class]],
                    ]) as $row
                ) {
                    $expected += $row['valid_until'] >= $begin && $row['valid_until'] <= $end
                        && ($usersId === null || (int) $row['users_id'] === $usersId)
                        && (new Evidence())->can((int) $row['id'], READ) ? 1 : 0;
                }
                $events = array_filter(
                    ComplianceEvent::collect($begin, $end, $usersId),
                    static fn (array $event): bool => str_contains(serialize($event), 'PHPU document')
                        || (
                            !Document::canView() && str_contains(
                                serialize($event),
                                FormPreset::hiddenName(Document::class)
                            )
                        )
                );
                $this->assertCount($expected, $events, "$session, $usersId");
                $shown += count($events);
            }
        }
        $this->assertGreaterThan(10, $shown);
    }

    public function testCausalChoicesAreTheReadableItems(): void
    {
        foreach ($this->sessions() as $session => $nothing) {
            $choices = array_keys(array_merge([], ...array_values(CausalLink::getChoices())));
            foreach ([Risk::class, SupplierRisk::class] as $itemtype) {
                foreach ($this->ids[$itemtype] as $id) {
                    $this->assertSame(
                        (new $itemtype())->can($id, READ),
                        in_array(CausalLink::key($itemtype, $id), $choices, true),
                        "$session, $itemtype"
                    );
                }
            }
        }
    }

    // ------------------------------------------------------------------ Preuves et périmètre.

    public function testEvidencePackHoldsOnlyReadableDocuments(): void
    {
        foreach ($this->sessions() as $session => $nothing) {
            $entityId = (int) $_SESSION['glpiactive_entity'];
            $documents = EvidencePack::collect($entityId, $this->today())['documents'];
            foreach ($this->ids[Document::class] as $id) {
                if (isset($documents[$id])) {
                    $this->assertTrue((new Document())->can($id, READ), $session);
                }
            }
            if ($session === 'deux entités') {
                $this->assertArrayHasKey($this->ids[Document::class][0], $documents);
                $this->assertArrayNotHasKey($this->ids[Document::class][2], $documents, 'Entité cachée.');
            }
            // Dossier fait par une autre personne : lisible si chacune de ses pièces l'est.
            foreach ([[0, 3], [0, 2]] as $pair) {
                $files = array_map(fn (int $i): int => $this->ids[Document::class][$i], $pair);
                $pack = self::insert(EvidencePack::TABLE, [
                    'entities_id' => $entityId, 'users_id' => $this->users[0], 'documents' => json_encode($files),
                    'items' => json_encode([[Policy::class, $this->ids[Policy::class][1]]]),
                ]);
                $expected = EvidencePack::canView()
                    && (new Document())->can($files[0], READ) && (new Document())->can($files[1], READ)
                    && (new Policy())->can($this->ids[Policy::class][1], READ);
                $this->assertSame($expected, EvidencePack::canRead($pack), "$session, {$pair[1]}");
            }
        }
    }

    public function testScopeItemsAreNamedOnlyWhenReadable(): void
    {
        foreach ($this->sessions() as $session => $nothing) {
            $items = array_column(
                array_filter(IsmsScope::items(0), static fn (array $item): bool => $item['itemtype'] === 'Supplier'),
                null,
                'items_id'
            );
            foreach ($this->ids[Supplier::class] as $i => $id) {
                $this->assertSame(
                    FormPreset::readableId(Supplier::class, $id) > 0,
                    $items[$id]['name'] === "PHPU fournisseur $i",
                    $session
                );
                $this->assertSame($items[$id]['url'] !== '', $items[$id]['name'] === "PHPU fournisseur $i");
            }
        }
    }

    // ------------------------------------------------------------------ Continuité et audits.

    public function testRecoveryProgrammeIsTheSame(): void
    {
        foreach ($this->sessions() as $session => $nothing) {
            $rows = array_column(BusinessProcessRecovery::programme($this->today())['rows'], null, 'name');
            foreach ($this->ids[BusinessProcess::class] as $i => $id) {
                $process = new BusinessProcess();
                $readable = $process->can($id, READ);
                $this->assertSame($readable, isset($rows["PHPU processus $i"]), $session);
                if ($readable) {
                    $tests = BusinessProcessRecovery::getForProcess($process);
                    $this->assertCount(1, $tests[0]['evidence'] === [] ? $tests[1]['evidence'] : $tests[0]['evidence']);
                    $this->assertSame(
                        BusinessProcessRecovery::processProgramme($process, $tests, $this->today()) + [
                            'last' => $tests[0], 'count' => 2,
                        ],
                        array_diff_key($rows["PHPU processus $i"], ['name' => 1, 'url' => 1])
                    );
                }
            }
        }
    }

    public function testAuditChecksAreTheSameInABatch(): void
    {
        global $DB;

        $activity = self::insert('glpi_plugin_grcmanager_responsibilityactivities', [
            'name' => 'PHPU activité', 'control_codes' => 'A.5.1', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        self::insert('glpi_plugin_grcmanager_responsibilityassignments', [
            'plugin_grcmanager_responsibilityactivities_id' => $activity, 'itemtype' => 'User',
            'items_id' => $this->users[0], 'role' => 'accountable',
        ]);
        $rows = [];
        foreach ($DB->request(['FROM' => Audit::getTable(), 'WHERE' => ['id' => $this->ids[Audit::class]]]) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        $batch = new AuditBatch($rows);
        $conflicts = 0;
        foreach (array_keys($rows) as $id) {
            $audit = new Audit();
            $audit->getFromDB($id);
            $checks = AuditProgramme::auditChecks($audit);
            $this->assertSame($checks, AuditProgramme::auditChecks($audit, $batch));
            $this->assertSame(AuditTeam::getMembers($id), $batch->members($id));
            $conflicts += count($checks['conflicts']);
        }
        $this->assertGreaterThan(0, $conflicts, 'Jeu de données utile.');
    }

    public function testLicenceFindingsIgnoreOnlySoftwareThatNeverCounts(): void
    {
        global $DB;

        $watched = self::insert('glpi_manufacturers', ['name' => 'Microsoft']);
        $other = self::insert('glpi_manufacturers', ['name' => 'PHPU atelier']);
        $ids = [];
        foreach (
            [
                'surveillé' => [$watched, []], 'surveillé, sous licence' => [$watched, [['number' => 1]]],
                'autre' => [$other, []], 'sans éditeur' => [0, []],
                'autre, sous licence' => [$other, [['number' => 1]]],
                'sans éditeur, expirée' => [0, [['number' => 9, 'expire' => '2020-01-01']]],
                'autre, licence cachée' => [
                    $other, [['number' => 1, 'entities_id' => $this->hidden, 'is_recursive' => 0]],
                ],
            ] as $name => [$manufacturer, $licences]
        ) {
            $ids[$name] = self::insert(\Software::getTable(), [
                'name' => "PHPU $name", 'manufacturers_id' => $manufacturer, 'entities_id' => 0, 'is_recursive' => 1,
            ]);
            $version = self::insert('glpi_softwareversions', ['name' => '1', 'softwares_id' => $ids[$name]]);
            foreach ($this->ids[Computer::class] as $i => $computer) {
                self::insert('glpi_items_softwareversions', [
                    'items_id' => $computer, 'itemtype' => Computer::class, 'softwareversions_id' => $version,
                    'entities_id' => [0, $this->visible, $this->hidden][$i % 3],
                ]);
            }
            foreach ($licences as $licence) {
                self::insert('glpi_softwarelicenses', $licence + [
                    'name' => "PHPU licence $name", 'softwares_id' => $ids[$name], 'entities_id' => 0,
                    'is_recursive' => 1,
                ]);
            }
        }

        $seen = [];
        foreach ([[0, $this->visible], [$this->visible], [$this->hidden]] as $entities) {
            $this->useEntities($entities);
            SoftwareLicenseCompliance::reset();
            $data = LicenseInventory::visible();
            // L'ancienne lecture : toutes les installations des postes de la session.
            $installs = [];
            $software = [];
            foreach (
                $DB->request([
                    'SELECT'     => [
                        'c.id', 'c.name', 'c.entities_id', 's.id AS software', 's.name AS software_name',
                        'm.name AS manufacturer',
                    ],
                    'FROM'       => 'glpi_items_softwareversions AS l',
                    'INNER JOIN' => [
                        'glpi_softwareversions AS v' => ['FKEY' => ['l' => 'softwareversions_id', 'v' => 'id']],
                        'glpi_softwares AS s'        => ['FKEY' => ['v' => 'softwares_id', 's' => 'id']],
                        'glpi_computers AS c'        => ['FKEY' => ['l' => 'items_id', 'c' => 'id']],
                    ],
                    'LEFT JOIN'  => ['glpi_manufacturers AS m' => ['FKEY' => ['s' => 'manufacturers_id', 'm' => 'id']]],
                    'WHERE'      => ['l.itemtype' => Computer::class, 's.id' => array_values($ids)]
                        + getEntitiesRestrictCriteria('c', '', $entities, true),
                ]) as $row
            ) {
                $id = (int) $row['software'];
                $software[$id] = [
                    'id' => $id, 'name' => $row['software_name'], 'manufacturer' => (string) $row['manufacturer'],
                ];
                $installs[] = [
                    'software_id' => $id, 'entity_id' => (int) $row['entities_id'], 'itemtype' => Computer::class,
                    'items_id' => (int) $row['id'], 'item_name' => $row['name'],
                ];
            }
            $settings = LicenseInventory::settings();
            $expected = LicenseComplianceRules::evaluate(
                $software,
                $installs,
                $data['licences'],
                $data['assignments'],
                array_fill_keys($entities, [0]) + $data['ancestors'],
                $settings['publishers'],
                $settings['ignored'],
                $this->today(),
                $settings['expiring_days']
            );
            $found = array_values(array_filter(
                SoftwareLicenseCompliance::findings($this->today()),
                static fn (array $finding): bool => in_array($finding['software_id'], $ids, true)
            ));
            $this->assertEquals($expected, $found);
            $this->assertNotContains($ids['autre'], array_column($data['installs'], 'software_id'));
            $seen = [...$seen, ...array_column($found, 'type')];
        }
        SoftwareLicenseCompliance::reset();
        $this->assertContains(LicenseComplianceRules::FINDING_UNLICENSED, $seen);
        $this->assertContains(LicenseComplianceRules::FINDING_OVERDEPLOYED, $seen);
        $this->assertContains(LicenseComplianceRules::FINDING_EXPIRED, $seen);
    }

    // ------------------------------------------------------------------ Rappels.

    public function testRemindersReadOnlyWhatIsDue(): void
    {
        global $DB;

        $first = Waiver::runReminders($this->today());
        $this->assertGreaterThanOrEqual(12, $first['notified']);
        $second = [];
        $queries = self::queries(function () use (&$second): void {
            $second = Waiver::runReminders($this->today());
        });
        $this->assertSame(0, $second['notified'] + $second['tickets'], 'Rien de nouveau.');
        $this->assertLessThan(10, $queries);
        $this->assertSame(12, countElementsInTable(Waiver::getTable(), [
            'name' => ['LIKE', 'PHPU dérogation%'], 'NOT' => ['date_notified' => null],
        ]));

        $DB->update(
            Evidence::getTable(),
            ['date_notified' => date('Y-m-d H:i:s'), 'tickets_id' => 1],
            [new \Glpi\DBAL\QueryExpression('1')]
        );
        $queries = self::queries(function () use (&$second): void {
            $second = Evidence::runReminders($this->today());
        });
        $this->assertSame(['notified' => 0, 'tickets' => 0], $second);
        $this->assertLessThan(10, $queries);
    }

    // ------------------------------------------------------------------ Garde-fou : nombre de requêtes.

    public function testTheNumberOfQueriesDoesNotGrowWithTheNumberOfRecords(): void
    {
        $today = $this->today();
        $screens = [
            'registre des risques'       => static fn () => RiskRegisterReport::build(),
            'contexte, export'           => static fn () => ContextItem::exportLines(),
            'registre des traitements'   => static fn () => ProcessingActivity::registerRows(),
            'procédures'                 => static fn () => OperatingProcedure::procedures(),
            'politiques proposées'       => static fn () => PolicyCoverage::policyChoices(),
            'stock des écarts'           => static fn () => GapStockReport::report(GapStockReport::filters([])),
            'actions en retard'          => static fn () => ConsistencyCheck::run($today, ['treatment_action_overdue']),
            'calendrier'                 => fn () => ComplianceEvent::collect($this->today('-30 days'), $today),
            'liens de cause'             => static fn () => CausalLink::getChoices(),
            'dossier de preuves'         => static fn () => EvidencePack::collect(0, $today),
            'périmètre'                  => static fn () => IsmsScope::items(0),
            'programme de reprise'       => static fn () => BusinessProcessRecovery::programme($today),
            'rapport de sauvegarde'      => static fn () => BackupEvidenceReport::formData(),
            'audits prévus'             => static fn () => AuditProgramme::programme((int) date('Y'), $today),
        ];
        $before = [];
        foreach ($screens as $name => $screen) {
            // Premier passage : ce que GLPI lit une fois par processus (structure des tables...).
            $screen();
            $before[$name] = self::queries($screen);
        }
        $this->grow(24);
        $grown = [];
        foreach ($screens as $name => $screen) {
            $after = self::queries($screen);
            if ($after > $before[$name] + self::TOLERANCE) {
                $grown[$name] = $before[$name] . ' -> ' . $after;
            }
        }
        $this->assertSame([], $grown, 'Requêtes en plus pour trois fois plus de fiches.');
    }
}
