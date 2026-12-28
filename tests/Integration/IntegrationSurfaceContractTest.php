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
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessCategory;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\SupplierRisk;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Issue #1634 : test de contrat de la surface d'intégration en lecture seule (docs/INTEGRATION.md et
 * docs/INTEGRATION.en.md). Chaque élément promis aux plugins tiers (classe, droit, champ, méthode,
 * valeur d'énumération) doit exister ET figurer sur les deux pages : un changement de l'un sans
 * l'autre fait échouer la CI. Idée reprise du test de contrat public du plugin ERM
 * (https://github.com/daniellopez6/glpi-plugin-erm, GPL-3.0), réécrite pour ce dépôt.
 *
 * Aucune assertion ne dépend d'un libellé traduit : seules les clés et les noms sont comparés.
 */
final class IntegrationSurfaceContractTest extends GrcmanagerIntegrationTestCase
{
    private const PAGES = ['docs/INTEGRATION.md', 'docs/INTEGRATION.en.md'];

    /** Classe lisible => droit de sa rubrique. */
    private const CLASSES = [
        Risk::class                 => 'plugin_grcmanager_risk',
        SupplierRisk::class         => 'plugin_grcmanager_supplier',
        Control::class              => 'plugin_grcmanager_control',
        ControlTest::class          => 'plugin_grcmanager_control',
        BusinessProcess::class      => 'plugin_grcmanager_continuity',
        BusinessProcessCategory::class => 'plugin_grcmanager_continuity',
        ComplianceObligation::class => 'plugin_grcmanager_organisation',
        Objective::class            => 'plugin_grcmanager_improvement',
    ];

    /** Champs stables de chaque classe, dans l'ordre des pages. */
    private const FIELDS = [
        Risk::class                 => ['id', 'entities_id', 'title', 'users_id', 'risk_level', 'residual_level'],
        SupplierRisk::class         => ['id', 'entities_id', 'title', 'suppliers_id', 'risk_level', 'users_id'],
        Control::class              => ['id', 'code', 'applicability', 'implementation_status'],
        ControlTest::class          => ['id', 'plugin_grcmanager_controls_id', 'test_date', 'result'],
        BusinessProcess::class      => [
            'id', 'entities_id', 'name', 'users_id', 'groups_id', 'businesscriticities_id',
            'plugin_grcmanager_businessprocesscategories_id', 'mtpd_hours', 'rto_hours', 'rpo_hours',
        ],
        BusinessProcessCategory::class => ['id', 'name', 'comment'],
        ComplianceObligation::class => ['id', 'entities_id', 'title'],
        Objective::class            => ['id', 'entities_id', 'title'],
    ];

    private const RISK_LEVELS = ['low', 'medium', 'high', 'critical'];

    private const TEST_RESULTS = ['effective', 'partial', 'ineffective'];

    /** Issue #1848 : applicabilité et état de mise en œuvre d'une mesure de la SoA. */
    private const APPLICABILITIES = ['yes', 'no', 'partial'];

    private const IMPLEMENTATION_STATUSES = ['not_started', 'in_progress', 'implemented', 'verified'];

    /** Méthodes de lecture : [classe, méthode, type du paramètre, type de retour]. */
    private const METHODS = [
        [Control::class, 'getLinkedRisks', 'int', 'array'],
        [ControlTest::class, 'getForControl', 'int', 'array'],
        [BackupCoverage::class, 'assetBackupStatus', CommonDBTM::class, 'array'],
        [BackupCoverage::class, 'assetBackupRuns', CommonDBTM::class, 'array'],
    ];

    private const BACKUP_KEYS = [
        'status', 'rpo_met', 'last_success', 'last_attempt', 'last_result', 'allowed_hours', 'limit_origin',
        'restore', 'restore_date',
    ];

    /** Issue #1637 : clés d'une exécution de l'historique des sauvegardes. */
    private const RUN_KEYS = [
        'date', 'started_at', 'duration_seconds', 'result', 'size_bytes', 'source', 'origin', 'job',
    ];

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
            'glpiactiveprofile'         => $_SESSION['glpiactiveprofile'],
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        BackupCoverage::reset();
        parent::tearDown();
    }

    private static function page(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($content, $path . ' est introuvable.');

        return $content;
    }

    private static function shortName(string $class): string
    {
        return substr($class, strrpos($class, '\\') + 1);
    }

    private static function hint(string $path): string
    {
        return ' Mettre à jour ' . $path . ' et annoncer le changement dans le CHANGELOG (issue #1634).';
    }

    public function testDocumentedClassesExposeTheirRights(): void
    {
        foreach (self::CLASSES as $class => $right) {
            $this->assertTrue(class_exists($class), $class . ' a disparu.' . self::hint(self::PAGES[0]));
            $this->assertTrue(is_subclass_of($class, CommonDBTM::class), $class . ' : plus un CommonDBTM.');
            $canView = new ReflectionMethod($class, 'canView');
            $this->assertTrue($canView->isStatic() && $canView->isPublic(), $class . '::canView() changée.');
            $this->assertSame($right, $class::$rightname, 'Droit de ' . $class . '.' . self::hint(self::PAGES[0]));
            foreach (self::PAGES as $path) {
                $row = '| `' . self::shortName($class) . '` |';
                $this->assertStringContainsString($row, self::page($path), $class . ' absente.' . self::hint($path));
                $this->assertMatchesRegularExpression(
                    '/^\| `' . self::shortName($class) . '` \|[^\n]*\| `' . $right . '`/m',
                    self::page($path),
                    'Droit de ' . $class . ' absent du tableau.' . self::hint($path)
                );
            }
        }
    }

    public function testDocumentedFieldsExistAndMatchThePages(): void
    {
        global $DB;

        foreach (self::FIELDS as $class => $fields) {
            foreach ($fields as $field) {
                $this->assertTrue(
                    $DB->fieldExists($class::getTable(), $field),
                    'Champ ' . $field . ' de ' . $class . ' disparu.' . self::hint(self::PAGES[0])
                );
            }
            foreach (self::PAGES as $path) {
                $this->assertSame(
                    $fields,
                    self::documentedFields($path, self::shortName($class)),
                    'Champs de ' . $class . ' différents de la page.' . self::hint($path)
                );
            }
        }
    }

    /**
     * Champs d'une classe dans le tableau « Champs stables » d'une page : la ligne de la classe dont
     * la deuxième colonne commence par `id`.
     *
     * @return list<string>
     */
    private static function documentedFields(string $path, string $class): array
    {
        $pattern = '/^\| `' . preg_quote($class, '/') . '` \| (`id`[^|\n]*) \|$/m';
        if (preg_match($pattern, self::page($path), $match) !== 1) {
            return [];
        }
        preg_match_all('/`([a-z_]+)`/', $match[1], $fields);

        return $fields[1];
    }

    public function testEnumerationValuesAreStable(): void
    {
        $this->assertSame(self::RISK_LEVELS, RiskScale::LEVELS);
        $this->assertSame(self::RISK_LEVELS, array_keys(Risk::getRiskLevels()));
        $this->assertSame(self::RISK_LEVELS, array_keys(SupplierRisk::getRiskLevels()));
        $this->assertSame(self::TEST_RESULTS, ControlTestRules::RESULTS);
        $this->assertSame(self::TEST_RESULTS, array_keys(ControlTest::getResults()));
        $this->assertSame(self::APPLICABILITIES, array_keys(Control::getApplicabilities()));
        $this->assertSame(self::IMPLEMENTATION_STATUSES, array_keys(Control::getImplementationStatuses()));
        $this->assertSame(['none', 'too_old', 'failed', 'ok'], Rules::STATUSES);

        foreach (self::PAGES as $path) {
            $page = self::page($path);
            $this->assertStringContainsString('`low`, `medium`, `high`, `critical`', $page, self::hint($path));
            $this->assertStringContainsString('`effective`, `partial`, `ineffective`', $page, self::hint($path));
            $this->assertStringContainsString('`yes`, `no`, `partial`', $page, self::hint($path));
            $this->assertStringContainsString(
                '`not_started`, `in_progress`, `implemented`, `verified`',
                $page,
                self::hint($path)
            );
            foreach (array_merge(self::APPLICABILITIES, self::IMPLEMENTATION_STATUSES) as $value) {
                $this->assertStringContainsString('| `' . $value . '` |', $page, $value . self::hint($path));
            }
            $this->assertStringContainsString('`success`, `warning`, `failed`, `unknown`', $page, self::hint($path));
            $this->assertStringContainsString('`recent`, `old`, `failed`, `never`', $page, self::hint($path));
            foreach (Rules::STATUSES as $status) {
                $this->assertStringContainsString('`' . $status . '`', $page, self::hint($path));
            }
            foreach (['asset', 'process', 'default'] as $limit) {
                $this->assertStringContainsString('`' . $limit . '`', $page, self::hint($path));
            }
        }
        $this->assertSame(
            ['success', 'warning', 'failed', 'unknown'],
            [Rules::RESULT_SUCCESS, Rules::RESULT_WARNING, Rules::RESULT_FAILED, Rules::RESULT_UNKNOWN]
        );
        $this->assertSame(
            ['recent', 'old', 'failed', 'never'],
            [Rules::RESTORE_RECENT, Rules::RESTORE_OLD, Rules::RESTORE_FAILED, Rules::RESTORE_NEVER]
        );
        $this->assertSame(
            ['asset', 'process', 'default'],
            [Rules::LIMIT_ASSET, Rules::LIMIT_PROCESS, Rules::LIMIT_DEFAULT]
        );
    }

    public function testDocumentedReadMethodsKeepTheirSignature(): void
    {
        foreach (self::METHODS as [$class, $method, $parameter, $return]) {
            $reflection = new ReflectionMethod($class, $method);
            $label = self::shortName($class) . '::' . $method . '()';
            $this->assertTrue($reflection->isPublic() && $reflection->isStatic(), $label . ' : plus publique.');
            $this->assertSame(1, $reflection->getNumberOfRequiredParameters(), $label . ' : paramètres changés.');
            $type = $reflection->getParameters()[0]->getType();
            $this->assertInstanceOf(ReflectionNamedType::class, $type);
            $this->assertSame($parameter, $type->getName(), $label . ' : type du paramètre changé.');
            $returned = $reflection->getReturnType();
            $this->assertInstanceOf(ReflectionNamedType::class, $returned);
            $this->assertSame($return, $returned->getName(), $label . ' : type de retour changé.');
            foreach (self::PAGES as $path) {
                $this->assertStringContainsString(
                    '`' . self::shortName($class) . '::' . $method . '(',
                    self::page($path),
                    $label . ' absente.' . self::hint($path)
                );
            }
        }
    }

    public function testBusinessProcessCategoryIsTheOnlyDocumentedGrouping(): void
    {
        global $DB;

        // Issue #1644 : la catégorie de processus est documentée ; toute autre colonne de type ou de
        // catégorie doit être ajoutée à la surface documentée en même temps que dans le schéma.
        $documented = self::FIELDS[BusinessProcess::class];
        foreach (array_keys($DB->listFields(BusinessProcess::getTable())) as $column) {
            if (in_array($column, $documented, true)) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression(
                '/type|categor/i',
                (string) $column,
                'Nouvelle colonne ' . $column . ' sur les processus métier.' . self::hint(self::PAGES[0])
            );
        }
        $this->assertSame(
            BusinessProcessCategory::PROCESS_FIELD,
            getForeignKeyFieldForTable(BusinessProcessCategory::getTable()),
            'Clé de la catégorie des processus changée.' . self::hint(self::PAGES[0])
        );
    }

    public function testRightsDecideWhatAThirdPartyCanRead(): void
    {
        $riskId = (int) (new Risk())->add(['title' => 'PHPU-1634-RISQUE', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $riskId);
        $controls = (new Control())->find([], ['id ASC'], 1);
        $this->assertNotSame([], $controls, 'Aucune mesure installée.');
        $controlId = (int) array_key_first($controls);
        global $DB;
        $DB->insert(ControlTest::getTable(), [
            'plugin_grcmanager_controls_id' => $controlId, 'test_date' => date('Y-m-d'), 'result' => 'effective',
        ]);
        $testId = (int) $DB->insertId();

        $this->assertTrue(Risk::canView());
        $this->assertTrue((new Risk())->can($riskId, READ));
        $this->assertTrue((new ControlTest())->can($testId, READ));

        $_SESSION['glpiactiveprofile'][SectionRights::RISK] = 0;
        $_SESSION['glpiactiveprofile'][SectionRights::CONTROL] = 0;
        $this->assertFalse(Risk::canView());
        $this->assertFalse((new Risk())->can($riskId, READ));
        $this->assertFalse(Control::canView());
        $this->assertFalse((new ControlTest())->can($testId, READ), 'Un test suit les droits des mesures.');
    }

    public function testAssetBackupStatusAppliesTheRightsItself(): void
    {
        $entity = $this->createTestEntity(0, 'PhpUnitDemo Contrat ' . random_int(1000, 9999));
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo Contrat cachee ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = (string) $entity;
        $_SESSION['glpiactive_entity'] = $entity;
        $suffix = (string) random_int(1000, 9999);
        $server = (int) (new \ComputerType())->import(['name' => 'Server']);
        $visible = new \Computer();
        $visible->getFromDB((int) $visible->add([
            'name' => 'phpunit-1634-srv-' . $suffix, 'entities_id' => $entity, 'computertypes_id' => $server,
        ]));
        $other = new \Computer();
        $other->getFromDB((int) $other->add([
            'name' => 'phpunit-1634-cache-' . $suffix, 'entities_id' => $hidden, 'computertypes_id' => $server,
        ]));
        $this->assertNull(BackupCoverage::assetBackupStatus($visible), 'Aucun outil importé.');

        $at = date('Y-m-d H:i:s', time() - 4 * 3600);
        $result = BackupCoverage::import('other', "host;last success;status\n"
            . 'phpunit-1634-srv-' . $suffix . ';' . $at . ";Success\n"
            . 'phpunit-1634-cache-' . $suffix . ';' . $at . ";Success\n");
        $this->assertSame([], $result['errors']);
        BackupCoverage::reset();

        $status = BackupCoverage::assetBackupStatus($visible);
        $this->assertNotNull($status);
        $this->assertSame(self::BACKUP_KEYS, array_keys($status));
        $this->assertSame(Rules::STATUS_OK, $status['status']);
        $this->assertTrue($status['rpo_met']);
        $this->assertSame(Rules::RESULT_SUCCESS, $status['last_result']);
        $this->assertSame(Rules::LIMIT_DEFAULT, $status['limit_origin']);
        $this->assertSame(Rules::RESTORE_NEVER, $status['restore']);
        $this->assertNull($status['restore_date']);
        $this->assertNull(BackupCoverage::assetBackupStatus($other), 'Actif hors des entités de la session.');
        $this->assertNull(BackupCoverage::assetBackupStatus(new \Computer()), 'Objet vide.');

        foreach (self::PAGES as $path) {
            foreach (self::BACKUP_KEYS as $key) {
                $this->assertStringContainsString('| `' . $key . '` |', self::page($path), $key . self::hint($path));
            }
        }

        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        BackupCoverage::reset();
        $this->assertNull(BackupCoverage::assetBackupStatus($visible), 'Sans le droit de la rubrique des actifs.');
    }

    public function testAssetBackupRunsAppliesTheRightsItself(): void
    {
        $entity = $this->createTestEntity(0, 'PhpUnitDemo Contrat historique ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = (string) $entity;
        $_SESSION['glpiactive_entity'] = $entity;
        $name = 'phpunit-1637-srv-' . random_int(1000, 9999);
        $visible = new \Computer();
        $visible->getFromDB((int) $visible->add(['name' => $name, 'entities_id' => $entity]));
        $this->assertSame([], BackupCoverage::assetBackupRuns($visible), 'Aucune exécution connue.');

        $start = date('Y-m-d H:i:s', time() - 5 * 3600);
        $end = date('Y-m-d H:i:s', time() - 4 * 3600);
        $result = BackupCoverage::import('other', "host;start time;end time;status;size\n"
            . $name . ';' . $start . ';' . $end . ";Success;1024\n");
        $this->assertSame([], $result['errors']);

        $runs = BackupCoverage::assetBackupRuns($visible);
        $this->assertNotNull($runs);
        $this->assertCount(1, $runs);
        $this->assertSame(self::RUN_KEYS, array_keys($runs[0]));
        $this->assertSame($end, $runs[0]['date']);
        $this->assertSame($start, $runs[0]['started_at']);
        $this->assertSame(3600, $runs[0]['duration_seconds']);
        $this->assertSame(Rules::RESULT_SUCCESS, $runs[0]['result']);
        $this->assertSame(1024, $runs[0]['size_bytes']);
        $this->assertSame('other', $runs[0]['source']);
        $this->assertSame('csv', $runs[0]['origin']);
        $this->assertNull(BackupCoverage::assetBackupRuns(new \Computer()), 'Objet vide.');

        foreach (self::PAGES as $path) {
            foreach (self::RUN_KEYS as $key) {
                $this->assertStringContainsString('| `' . $key . '` |', self::page($path), $key . self::hint($path));
            }
        }

        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        BackupCoverage::reset();
        $this->assertNull(BackupCoverage::assetBackupRuns($visible), 'Sans le droit de la rubrique des actifs.');
    }
}
