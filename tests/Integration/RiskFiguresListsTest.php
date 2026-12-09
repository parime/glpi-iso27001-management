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

use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskEffectiveness;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;
use GlpiPlugin\Grcmanager\SupplierRisk;

/**
 * Issue #1198 : chaque chiffre du tableau de bord des risques et du rapport au comité ouvre la
 * liste exacte qu'il compte : la recherche de GLPI vers laquelle mène le lien trouve autant
 * d'éléments que le chiffre affiché (même cloisonnement par entité). Aucun libellé comparé.
 */
final class RiskFiguresListsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
        // La recherche de GLPI lit ces valeurs de session ; le rapport au comité porte sur l'entité
        // racine et toutes ses sous-entités : la session les montre toutes.
        $this->savedSession = [
            'entities' => $_SESSION['glpiactiveentities'],
            'string'   => $_SESSION['glpiactiveentities_string'],
        ];
        $_SESSION['glpiactive_entity'] = 0;
        $_SESSION['glpiactiveentities'] = RiskIndicator::perimeter(0);
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $_SESSION['glpiparententities'] ??= [0];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveentities'] = $this->savedSession['entities'];
        $_SESSION['glpiactiveentities_string'] = $this->savedSession['string'];
        RiskAppetite::clearCache();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function risk(array $fields): int
    {
        $id = (int) (new Risk())->add($fields + [
            'title' => 'Risque fictif ' . uniqid(), 'category' => 'technical', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function action(int $riskId, string $status, ?string $dueDate): void
    {
        $this->assertGreaterThan(0, (int) (new RiskTreatmentAction())->add([
            'plugin_grcmanager_risks_id' => $riskId, 'description' => 'Action fictive',
            'status' => $status, 'due_date' => $dueDate,
        ]));
    }

    /** Registre de risques fictif qui donne un chiffre non nul à chaque carte. */
    private function createRegister(): void
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $nextMonth = date('Y-m-d', strtotime('+30 days'));

        // À atténuer, sans plan : « sans plan de traitement ».
        $this->risk(['treatment' => 'mitigate', 'probability' => 'certain', 'impact' => 'critical']);
        $this->risk([
            'treatment' => 'transfer', 'probability' => 'rare', 'impact' => 'low', 'status' => 'in_treatment',
        ]);
        // Avec un plan : une action en retard, une terminée en retard (pas comptée), une à venir,
        // une sans échéance.
        $planned = $this->risk(['treatment' => 'mitigate', 'probability' => 'possible', 'impact' => 'high']);
        $this->action($planned, 'planned', $yesterday);
        $this->action($planned, 'in_progress', $yesterday);
        $this->action($planned, 'done', $yesterday);
        $this->action($planned, 'planned', $nextMonth);
        $this->action($planned, 'planned', null);
        // Plan terminé sans atteindre la cible.
        $target = $this->risk([
            'treatment' => 'mitigate', 'probability' => 'certain', 'impact' => 'high',
            'residual_probability' => 'probable', 'residual_impact' => 'high', 'target_level' => 'low',
        ]);
        $this->action($target, 'done', $yesterday);
        // Acceptation signée qui expire bientôt (signée par la personne connectée, pas propriétaire).
        $owner = $this->createTestUser('Lina', 'Fictive');
        $accepted = $this->risk([
            'users_id' => $owner, 'treatment' => 'accept', 'probability' => 'rare', 'impact' => 'medium',
        ]);
        $this->assertTrue((new Risk())->update([
            'id' => $accepted, 'sign_acceptance' => 1,
            'acceptance_expiry' => date('Y-m-d', strtotime('+20 days')),
        ]));
        // Risques fournisseurs : un fournisseur à risque élevé (deux risques), un à risque faible.
        $high = (int) (new \Supplier())->add(['name' => 'Fournisseur fictif 1198 A', 'entities_id' => 0]);
        $low = (int) (new \Supplier())->add(['name' => 'Fournisseur fictif 1198 B', 'entities_id' => 0]);
        foreach ([[$high, 'certain', 'critical'], [$high, 'probable', 'high'], [$low, 'rare', 'low']] as $row) {
            $this->assertGreaterThan(0, (int) (new SupplierRisk())->add([
                'title' => 'Risque fournisseur fictif ' . uniqid(), 'suppliers_id' => $row[0],
                'probability' => $row[1], 'impact' => $row[2], 'entities_id' => 0,
            ]));
        }
    }

    /** Nombre d'éléments de la liste vers laquelle mène l'adresse. */
    private function listCount(string $itemtype, string $url): int
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $this->assertStringStartsWith($itemtype::getSearchURL(), $url);
        $search = \Search::getDatas($itemtype, $params, [1]);

        return (int) $search['data']['totalcount'];
    }

    public function testEveryRiskDashboardFigureOpensAListOfTheSameSize(): void
    {
        $this->createRegister();

        $numbers = [
            [Risk::class, DashboardCardService::openRisksCount()],
            [Risk::class, DashboardCardService::risksPendingReviewCount()],
            [Risk::class, DashboardCardService::risksMissingTreatmentPlanCount()],
            [RiskTreatmentAction::class, DashboardCardService::overdueTreatmentActionsCount()],
            [\Supplier::class, DashboardCardService::suppliersWithHighRiskCount()],
            [RiskIndicator::class, DashboardCardService::riskIndicatorsRedCount()],
            [Risk::class, RiskEffectiveness::targetNotReachedCard()],
            [Risk::class, RiskEffectiveness::acceptancesToRenewCard()],
            [Risk::class, LossEvent::underestimatedCard()],
        ];
        foreach ($numbers as [$itemtype, $card]) {
            $this->assertArrayHasKey('url', $card, $card['label']);
            $this->assertSame($card['number'], $this->listCount($itemtype, $card['url']), $card['url']);
        }
        // Les cas du registre fictif sont bien comptés (et donc listés).
        $this->assertGreaterThanOrEqual(2, DashboardCardService::risksMissingTreatmentPlanCount()['number']);
        $this->assertGreaterThanOrEqual(2, DashboardCardService::overdueTreatmentActionsCount()['number']);
        $this->assertGreaterThanOrEqual(1, DashboardCardService::suppliersWithHighRiskCount()['number']);
        $this->assertGreaterThanOrEqual(1, RiskEffectiveness::targetNotReachedCard()['number']);
        $this->assertGreaterThanOrEqual(1, RiskEffectiveness::acceptancesToRenewCard()['number']);

        $breakdowns = [
            [Risk::class, DashboardCardService::risksByLevel()],
            [Risk::class, DashboardCardService::risksByCategory()],
            [SupplierRisk::class, DashboardCardService::supplierRisksByLevel()],
            [RiskIndicator::class, DashboardCardService::riskIndicatorsByStatus()],
        ];
        foreach ($breakdowns as [$itemtype, $card]) {
            foreach ($card['data'] as $entry) {
                $this->assertSame($entry['number'], $this->listCount($itemtype, $entry['url']), $entry['url']);
            }
        }
    }

    public function testAppetiteFiguresOpenTheListOfThePageThatShowsExactlyThem(): void
    {
        // Appétence fixée après la création : les positions sont recalculées à la lecture.
        $this->createRegister();
        RiskAppetite::save(['technical' => [
            'appetite_level' => 'low', 'tolerance_level' => 'medium', 'statement' => 'Validé en comité',
        ]]);

        foreach ([false, true] as $toleranceOnly) {
            $card = $toleranceOnly
                ? DashboardCardService::risksAboveToleranceCount()
                : DashboardCardService::risksAboveAppetiteCount();
            $this->assertGreaterThan(0, $card['number']);
            $this->assertSame($card['number'], count(RiskAppetite::risksAbove($toleranceOnly)));
            $this->assertSame(RiskAppetite::aboveListUrl($toleranceOnly), $card['url']);
            $this->assertStringContainsString('#' . RiskAppetite::ABOVE_LIST_ANCHOR, $card['url']);
            $this->assertSame(
                $toleranceOnly,
                str_contains($card['url'], 'position=' . RiskAppetite::TOLERANCE_FILTER)
            );
        }
        $this->assertLessThanOrEqual(
            DashboardCardService::risksAboveAppetiteCount()['number'],
            DashboardCardService::risksAboveToleranceCount()['number']
        );
    }

    public function testEveryFigureOfTheCurrentCommitteeReportOpensAListOfTheSameSize(): void
    {
        $this->createRegister();
        $today = date('Y-m-d');
        $quarter = RiskCommitteeRules::quarterOf($today);
        $report = RiskCommitteeReport::report(0, $quarter, $today);

        $this->assertTrue($report['links']);
        $this->assertGreaterThanOrEqual(2, $report['risks']['overdue_actions']['value']);
        $this->assertSame(
            $report['risks']['overdue_actions']['value'],
            $this->listCount(RiskTreatmentAction::class, $report['risks']['overdue_actions']['url'])
        );
        foreach ([Risk::class => 'risks', SupplierRisk::class => 'supplier_risks'] as $itemtype => $part) {
            $data = $report[$part];
            $this->assertGreaterThan(0, $data['open']['value'], $part);
            $this->assertSame($data['open']['value'], $this->listCount($itemtype, $data['urls']['open']), $part);
            $this->assertGreaterThan(0, $data['identified'], $part);
            $this->assertSame($data['identified'], $this->listCount($itemtype, $data['urls']['identified']), $part);
            foreach ($data['by_level'] as $level) {
                $this->assertSame(
                    $level['value'],
                    $this->listCount($itemtype, $data['urls']['levels'][$level['key']]),
                    $part . ' ' . $level['key']
                );
            }
            foreach ($data['heatmap'] as $probability => $impacts) {
                foreach ($impacts as $impact => $cell) {
                    $this->assertSame(
                        $cell['count'],
                        $this->listCount($itemtype, $data['urls']['cells'][$probability][$impact]),
                        "$part $probability x $impact"
                    );
                }
            }
        }
    }

    public function testCommitteeFiguresAreNotLinkedWhenTheListsCannotShowTheWholePerimeter(): void
    {
        $this->createRegister();
        $today = date('Y-m-d');
        $quarter = RiskCommitteeRules::quarterOf($today);

        // Un trimestre passé est un instantané : les listes d'aujourd'hui ne le montrent pas.
        $past = RiskCommitteeReport::report(0, RiskCommitteeRules::previousQuarter($quarter), $today);
        $this->assertFalse($past['links']);
        $this->assertArrayNotHasKey('urls', $past['risks']);
        $this->assertArrayNotHasKey('url', $past['risks']['overdue_actions']);

        // Listes qui ne voient pas tout le périmètre (ici, sans l'entité racine) : pas de lien.
        $partial = array_values(array_diff(RiskIndicator::perimeter(0), [0]));
        $_SESSION['glpiactiveentities'] = $partial;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($partial);
        $this->assertFalse(RiskCommitteeReport::listsCoverPerimeter(0));
        $this->assertFalse(RiskCommitteeReport::report(0, $quarter, $today)['links']);
    }

    public function testTreatmentActionListIsReadOnlyAndFiltersByStatusAndDueDate(): void
    {
        $this->createRegister();
        $options = \Search::getOptions(RiskTreatmentAction::class);
        $expected = [
            RiskTreatmentAction::SEARCH_RISK, RiskTreatmentAction::SEARCH_DUE_DATE,
            RiskTreatmentAction::SEARCH_STATUS, 80,
        ];
        foreach ($expected as $id) {
            $this->assertArrayHasKey($id, $options);
        }
        foreach (RiskTreatmentAction::DEFAULT_COLUMNS as $id) {
            $this->assertArrayHasKey($id, $options);
        }
        $actions = static fn (int $id): array => \Search::getActionsFor(RiskTreatmentAction::class, $id);
        $this->assertArrayHasKey('notequals', $actions(RiskTreatmentAction::SEARCH_STATUS));
        $this->assertArrayHasKey('lessthan', $actions(RiskTreatmentAction::SEARCH_DUE_DATE));
        $menu = RiskTreatmentAction::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayNotHasKey('links', $menu, 'Les actions se créent depuis la fiche de leur risque.');
        $this->assertStringEndsWith('/front/risktreatmentaction.php', $menu['page']);

        // Sans la lecture du registre sensible : ni menu, ni liste.
        $right = RiskTreatmentAction::$rightname;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        $_SESSION['glpiactiveprofile'][$right] = 0;
        try {
            $this->assertFalse(RiskTreatmentAction::getMenuContent());
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }
}
