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

use Config;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1513 (couverture) : règles du contrôle de cohérence du SMSI non couvertes par
 * ConsistencyCheckTest (exclusion de la SoA mal justifiée, action de traitement en retard,
 * dérogation expirée, preuve expirée), profil sans aucun droit (aucune règle évaluée, rien
 * divulgué) et réglages. Seuls identifiants et clés sont comparés.
 */
final class ConsistencyCheckRulesTest extends GrcmanagerIntegrationTestCase
{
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
        Config::deleteConfigurationValues(AuditTeam::CONFIG_CONTEXT, [ConsistencyCheck::CONFIG_KEY]);
        parent::tearDown();
    }

    /**
     * @param array<string, array<string, mixed>> $results
     * @return list<int>
     */
    private static function gapIds(array $results, string $rule): array
    {
        return array_map(static fn (array $gap): int => (int) $gap['id'], $results[$rule]['gaps']);
    }

    private function control(string $code): int
    {
        global $DB;

        $row = $DB->request([
            'FROM' => Control::getTable(), 'WHERE' => ['code' => $code, 'entities_id' => 0],
        ])->current();
        $this->assertIsArray($row, $code);

        return (int) $row['id'];
    }

    public function testWeakExclusionsOverdueActionsAndExpiredWaiversAreListed(): void
    {
        global $DB;

        $weak = $this->control('A.5.8');
        $justified = $this->control('A.5.9');
        $DB->update(Control::getTable(), ['applicability' => 'no', 'justification' => 'n/a'], ['id' => $weak]);
        $DB->update(Control::getTable(), [
            'applicability' => 'no',
            'justification' => 'PHPU-1513 the organisation develops no software and outsources all hosting',
        ], ['id' => $justified]);

        $DB->insert(Risk::getTable(), [
            'title' => 'PHPU-1513-CC-01', 'status' => 'in_treatment', 'users_id' => 2, 'risk_level' => 'high',
        ]);
        $riskId = (int) $DB->insertId();
        $DB->insert(RiskTreatmentAction::getTable(), [
            'plugin_grcmanager_risks_id' => $riskId, 'description' => 'PHPU-1513-ACT-LATE', 'status' => 'planned',
            'due_date' => date('Y-m-d', strtotime('-60 days')),
        ]);
        $DB->insert(Risk::getTable(), [
            'title' => 'PHPU-1513-CC-02', 'status' => 'in_treatment', 'users_id' => 2, 'risk_level' => 'high',
        ]);
        $doneRisk = (int) $DB->insertId();
        $DB->insert(RiskTreatmentAction::getTable(), [
            'plugin_grcmanager_risks_id' => $doneRisk, 'description' => 'PHPU-1513-ACT-DONE', 'status' => 'done',
            'due_date' => date('Y-m-d', strtotime('-60 days')),
        ]);

        $DB->insert(Waiver::getTable(), [
            'name' => 'PHPU-1513-WVR-OLD', 'status' => 'approved', 'is_deleted' => 0,
            'date_end' => date('Y-m-d', strtotime('-5 days')),
        ]);
        $expired = (int) $DB->insertId();
        $DB->insert(Waiver::getTable(), [
            'name' => 'PHPU-1513-WVR-NEW', 'status' => 'approved', 'is_deleted' => 0,
            'date_end' => date('Y-m-d', strtotime('+30 days')),
        ]);
        $current = (int) $DB->insertId();

        $results = ConsistencyCheck::run();

        $this->assertContains($weak, self::gapIds($results, 'control_exclusion_weak_justification'));
        $this->assertNotContains($justified, self::gapIds($results, 'control_exclusion_weak_justification'));
        $this->assertContains($riskId, self::gapIds($results, 'treatment_action_overdue'));
        $this->assertNotContains($doneRisk, self::gapIds($results, 'treatment_action_overdue'), 'action terminée');
        $this->assertContains($expired, self::gapIds($results, 'waiver_expired'));
        $this->assertNotContains($current, self::gapIds($results, 'waiver_expired'));
        foreach ($results['waiver_expired']['gaps'] as $gap) {
            if ((int) $gap['id'] === $expired) {
                $this->assertSame(Waiver::class, $gap['itemtype']);
            }
        }

        // Contrôle en lecture seule : la dérogation expirée reste « validée ».
        $this->assertSame('approved', Waiver::getById($expired)->fields['status']);
    }

    public function testAnExpiredEvidenceOfAControlIsListed(): void
    {
        global $DB;

        $control = $this->control('A.5.10');
        $DB->insert('glpi_documents', ['name' => 'PHPU-1513-DOC-01', 'entities_id' => 0, 'is_recursive' => 1]);
        $documentId = (int) $DB->insertId();
        $DB->insert('glpi_documents_items', [
            'documents_id' => $documentId, 'itemtype' => Control::class, 'items_id' => $control, 'entities_id' => 0,
        ]);
        $DB->insert(Evidence::getTable(), [
            'itemtype' => Control::class, 'items_id' => $control, 'documents_id' => $documentId,
            'entities_id' => 0, 'valid_until' => date('Y-m-d', strtotime('-2 days')),
        ]);

        $results = ConsistencyCheck::run();
        $this->assertContains($control, self::gapIds($results, 'evidence_expired'));

        // Preuve renouvelée : plus signalée.
        $DB->update(Evidence::getTable(), ['valid_until' => date('Y-m-d', strtotime('+200 days'))], [
            'documents_id' => $documentId,
        ]);
        $this->assertNotContains($control, self::gapIds(ConsistencyCheck::run(), 'evidence_expired'));
    }

    public function testAProfileWithoutRightsGetsNoRuleEvaluated(): void
    {
        foreach (array_keys($_SESSION['glpiactiveprofile']) as $right) {
            if ($right !== 'interface' && is_int($_SESSION['glpiactiveprofile'][$right])) {
                $_SESSION['glpiactiveprofile'][$right] = 0;
            }
        }

        $results = ConsistencyCheck::run();

        $this->assertSame(array_keys(ConsistencyCheck::availableRules()), array_keys($results));
        foreach ($results as $rule => $result) {
            $this->assertFalse($result['evaluated'], $rule);
            $this->assertSame([], $result['gaps'], $rule);
        }
        $this->assertSame(count($results), ConsistencyCheck::summarize($results)['not_evaluated']);
    }

    public function testConfigurationRowsAndSettings(): void
    {
        $rows = ConsistencyCheck::getConfigRows();
        $this->assertSame(array_keys(ConsistencyCheck::availableRules()), array_column($rows, 'key'));
        foreach ($rows as $row) {
            $spec = ConsistencyRules::RULES[$row['key']]['threshold'];
            $this->assertSame($spec['unit'] ?? '', $row['unit'], $row['key']);
            $this->assertTrue($row['enabled'], 'règles actives par défaut');
            $this->assertNotSame('', $row['label']);
        }
        $this->assertSame(
            [
                ConsistencyRules::UNIT_DAYS, ConsistencyRules::UNIT_MONTHS, ConsistencyRules::UNIT_CHARS,
                ConsistencyRules::UNIT_LEVEL,
            ],
            array_keys(ConsistencyCheck::getUnitLabels())
        );

        $defaults = array_map(static fn (): array => ['enabled' => '1'], ConsistencyRules::RULES);
        $this->assertFalse(ConsistencyCheck::saveSettings($defaults), 'rien de changé');
        $this->assertTrue(ConsistencyCheck::saveSettings(['waiver_expired' => ['enabled' => '0']] + $defaults));
        $this->assertFalse(ConsistencyCheck::getSettings()['waiver_expired']['enabled']);
        $this->assertFalse(ConsistencyCheck::run()['waiver_expired']['evaluated']);

        // Le lien d'export ne garde que les filtres renseignés.
        $url = ConsistencyCheck::getExportURL('csv', ['area' => 'risks', 'severity' => '']);
        $this->assertStringContainsString('format=csv', $url);
        $this->assertStringContainsString('area=risks', $url);
        $this->assertStringNotContainsString('severity', $url);
    }
}
