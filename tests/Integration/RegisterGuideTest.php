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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Ui\FirstSteps;
use GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide;

/**
 * Au-dessus des registres : vues toutes prêtes (elles filtrent vraiment), registre vide (quoi faire,
 * selon les droits) et « Par où commencer ? » du tableau de bord. Rien ne dépend de la langue : les
 * vues sont repérées par leur rang et leur icône.
 */
final class RegisterGuideTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** Session limitée à une entité neuve : registres vides, quelles que soient les données de l'instance. */
    private function emptyEntity(): int
    {
        $entity = $this->createTestEntity(0, 'Registre vide ' . random_int(1000, 9999));
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiparententities'] = [];
        EntityPerimeter::reset();

        return $entity;
    }

    /**
     * Identifiants trouvés par le moteur de recherche de GLPI pour une vue.
     *
     * @param class-string $itemtype
     * @return list<int>
     */
    private function found(string $itemtype, string $icon): array
    {
        foreach (RegisterGuide::views($itemtype, (int) $_SESSION['glpiID'], $this->today()) as $view) {
            if ($view['icon'] === $icon) {
                $data = \Search::getDatas($itemtype, [
                    'criteria' => $view['criteria'], 'reset' => 'reset', 'list_limit' => 500, 'start' => 0,
                ]);
                $ids = array_map(static fn (array $row): int => (int) $row['id'], $data['data']['rows']);
                sort($ids);

                return $ids;
            }
        }
        self::fail("Vue $icon absente pour $itemtype");
    }

    /** @param array<string, mixed> $fields */
    private function add(string $itemtype, array $fields): int
    {
        global $DB;

        $table = $itemtype::getTable();
        $entity = $DB->fieldExists($table, 'entities_id') ? ['entities_id' => $_SESSION['glpiactive_entity']] : [];
        $DB->insert($table, $fields + $entity);

        return (int) $DB->insertId();
    }

    public function testRiskViewsKeepOnlyWhatNeedsAction(): void
    {
        $this->emptyEntity();
        $me = (int) $_SESSION['glpiID'];
        $later = $this->today('+60 days');
        $urgent = $this->add(Risk::class, [
            'title' => 'Urgent', 'risk_level' => 'critical', 'status' => 'identified', 'review_date' => $later,
        ]);
        $closed = $this->add(Risk::class, [
            'title' => 'Clos', 'risk_level' => 'critical', 'status' => 'closed',
            'review_date' => $this->today('-9 days'),
        ]);
        $toReview = $this->add(Risk::class, [
            'title' => 'À revoir', 'risk_level' => 'low', 'status' => 'accepted', 'users_id' => $me,
            'review_date' => $this->today(),
        ]);

        $this->assertSame([$urgent, $closed, $toReview], $this->found(Risk::class, 'ti-list'));
        $this->assertSame([$urgent], $this->found(Risk::class, 'ti-flame'));
        $this->assertSame([$toReview], $this->found(Risk::class, 'ti-calendar-due'));
        $this->assertSame([$toReview], $this->found(Risk::class, 'ti-user-check'));
    }

    public function testAuditViews(): void
    {
        $this->emptyEntity();
        $late = $this->add(Audit::class, [
            'title' => 'Dépassé', 'status' => 'planned', 'planned_date' => $this->today('-3 days'),
        ]);
        $this->add(Audit::class, [
            'title' => 'Fait', 'status' => 'completed', 'planned_date' => $this->today('-3 days'),
        ]);
        $mine = $this->add(Audit::class, [
            'title' => 'À venir', 'status' => 'planned', 'planned_date' => $this->today('+30 days'),
            'users_id' => (int) $_SESSION['glpiID'],
        ]);

        $this->assertSame([$late], $this->found(Audit::class, 'ti-alarm'));
        $this->assertSame([$mine], $this->found(Audit::class, 'ti-user-check'));
    }

    public function testActionViews(): void
    {
        $this->emptyEntity();
        $risk = $this->add(Risk::class, ['title' => 'Porteur']);
        $line = ['plugin_grcmanager_risks_id' => $risk];
        $late = $this->add(RiskTreatmentAction::class, $line + ['due_date' => $this->today('-1 day')]);
        $this->add(RiskTreatmentAction::class, $line + ['due_date' => $this->today('-1 day'), 'status' => 'done']);
        $mine = $this->add(RiskTreatmentAction::class, $line + [
            'due_date' => $this->today(), 'users_id' => (int) $_SESSION['glpiID'],
        ]);

        $this->assertSame([$late], $this->found(RiskTreatmentAction::class, 'ti-alarm'));
        $this->assertSame([$mine], $this->found(RiskTreatmentAction::class, 'ti-user-check'));
    }

    public function testControlViews(): void
    {
        $this->emptyEntity();
        $line = ['theme' => 'organizational'];
        $new = $this->add(Control::class, $line + ['code' => 'A.5.1']);
        $done = $this->add(Control::class, $line + ['code' => 'A.5.2', 'implementation_status' => 'implemented']);
        $this->add(Control::class, $line + ['code' => 'A.5.3', 'applicability' => 'no', 'is_reviewed' => 1]);
        EntityPerimeter::reset(); // L'entité a désormais ses propres mesures.

        $this->assertSame([$new, $done], $this->found(Control::class, 'ti-pencil'));
        $this->assertSame([$new], $this->found(Control::class, 'ti-progress'));
    }

    public function testEvidenceViews(): void
    {
        $this->emptyEntity();
        $risk = $this->add(Risk::class, ['title' => 'Porteur']);
        $ids = [];
        foreach (['-1 day', 'now', '+30 days', '+31 days'] as $rank => $shift) {
            $ids[] = $this->add(Evidence::class, [
                'itemtype' => Risk::class, 'items_id' => $risk, 'documents_id' => 900000 + $rank,
                'valid_until' => $this->today($shift),
            ]);
        }

        $this->assertSame([$ids[0]], $this->found(Evidence::class, 'ti-alarm'));
        $this->assertSame([$ids[1], $ids[2]], $this->found(Evidence::class, 'ti-calendar-due'));
    }

    public function testNonconformityViews(): void
    {
        $this->emptyEntity();
        $late = $this->add(Nonconformity::class, ['title' => 'En retard', 'due_date' => $this->today('-1 day')]);
        foreach (['closed', 'verified'] as $status) {
            $this->add(Nonconformity::class, [
                'title' => $status, 'status' => $status, 'due_date' => $this->today('-1 day'),
            ]);
        }
        $mine = $this->add(Nonconformity::class, ['title' => 'La mienne', 'users_id' => (int) $_SESSION['glpiID']]);

        $this->assertSame([$late], $this->found(Nonconformity::class, 'ti-alarm'));
        $this->assertSame([$mine], $this->found(Nonconformity::class, 'ti-user-check'));
    }

    public function testActiveView(): void
    {
        $views = RegisterGuide::views(Risk::class, 7, '2026-05-10');
        $active = static fn (array $criteria): array => array_keys(
            array_filter(array_column(RegisterGuide::withActive($views, $criteria), 'active'))
        );
        // Recherche par défaut de GLPI, puis chaque vue telle que GLPI la relit (chaînes, lien ajouté).
        $this->assertSame([0], $active([
            ['link' => 'AND', 'field' => 'view', 'searchtype' => 'contains', 'value' => ''],
        ]));
        foreach ($views as $rank => $view) {
            parse_str((string) parse_url($view['url'], PHP_URL_QUERY), $query);
            $this->assertSame([$rank], $active((array) ($query['criteria'] ?? [])));
        }
        $this->assertSame([], $active([['field' => 1, 'searchtype' => 'contains', 'value' => 'portable']]));
        $this->assertSame([], RegisterGuide::views(ControlTest::class, 7, '2026-05-10'));
    }

    public function testEmptyRegisterExplainsAndRespectsRights(): void
    {
        $this->emptyEntity();
        $this->assertTrue(RegisterGuide::isEmpty(Risk::class));
        $types = [
            Risk::class, RiskTreatmentAction::class, Evidence::class, Audit::class, Nonconformity::class,
            ControlTest::class,
        ];
        foreach ($types as $type) {
            $this->assertNotSame([], RegisterGuide::guide($type)['actions'] ?? [], $type);
        }
        $this->assertSame([], RegisterGuide::guide(\Computer::class));
        // Chaque page affiche son encadré sans erreur, tests d'efficacité compris (table sans entité).
        foreach ([...$types, Control::class] as $type) {
            ob_start();
            RegisterGuide::show($type, ['criteria' => []]);
            $this->assertIsString(ob_get_clean(), $type);
        }
        global $DB;
        $DB->delete(ControlTest::getTable(), [new \Glpi\DBAL\QueryExpression('true')]);
        $this->assertTrue(RegisterGuide::isEmpty(ControlTest::class));
        $this->add(ControlTest::class, ['plugin_grcmanager_controls_id' => 1]);
        $this->assertFalse(RegisterGuide::isEmpty(ControlTest::class));
        ob_start();
        RegisterGuide::show(Risk::class);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-grc-register-empty', $html);
        $this->assertStringContainsString(Risk::getFormURL(), $html);
        $this->assertStringNotContainsString('data-grc-register-views', $html);

        // Lecture seule : le texte reste, sans bouton de création.
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = READ;
        ob_start();
        RegisterGuide::show(Risk::class);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-grc-register-empty', $html);
        $this->assertStringNotContainsString('class="btn', $html);

        $this->add(Risk::class, ['title' => 'Premier']);
        ob_start();
        RegisterGuide::show(Risk::class, ['criteria' => []]);
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('data-grc-register-empty', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="true"'));
    }

    public function testFirstStepsUntilSomethingIsRecorded(): void
    {
        $this->emptyEntity();
        $urls = array_column(FirstSteps::steps(), 'url');
        $this->assertContains(Audit::getFormURL(), $urls);
        $html = TemplateRenderer::getInstance()->render('@grcmanager/dashboard_first_steps.html.twig', [
            'steps' => FirstSteps::steps(),
        ]);
        $this->assertStringContainsString(Audit::getFormURL(), $html);

        $rights = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'];
        $this->assertSame([], FirstSteps::steps(), 'Sans droit, rien n\'est proposé.');
        $_SESSION['glpiactiveprofile'] = $rights;

        $this->add(Nonconformity::class, ['title' => 'Première']);
        $this->assertSame([], FirstSteps::steps());
        $this->assertSame('', trim(TemplateRenderer::getInstance()->render(
            '@grcmanager/dashboard_first_steps.html.twig',
            ['steps' => []]
        )));
    }
}
