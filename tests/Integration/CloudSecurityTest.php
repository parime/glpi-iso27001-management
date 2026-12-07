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

use GlpiPlugin\Grcmanager\CloudSecurity;
use GlpiPlugin\Grcmanager\Feature\CloudSecurityFeature;
use GlpiPlugin\Grcmanager\Install\CloudSecurityTables as Tables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;

/**
 * Issue #857 : import de rapports Prowler (JSON-OCSF) et ScoutSuite fictifs (tests/fixtures/cloud,
 * bâtis sur les exemples officiels), dans une entité de test seule active : suivi d'un import à
 * l'autre, rejeu sans doublon, lien avec un fournisseur, preuve, KRI, proposition sur clic, source
 * Sécurité 360°, et profil en lecture seule qui n'écrit rien. Aucun texte traduit n'est comparé.
 */
final class CloudSecurityTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private string $suffix;

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
            'rights'                    => $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? null,
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Cloud ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $_SESSION['glpiactiveentities'] = $this->savedSession['glpiactiveentities'];
        $_SESSION['glpiactiveentities_string'] = $this->savedSession['glpiactiveentities_string'];
        $_SESSION['glpiactive_entity'] = $this->savedSession['glpiactive_entity'];
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $this->savedSession['rights'];
        parent::tearDown();
    }

    private static function fixture(string $name): string
    {
        return dirname(__DIR__) . '/fixtures/cloud/' . $name;
    }

    /**
     * Rapport Prowler de l'exemple AWS, compte propre au test, horodaté $time ; $change modifie la
     * liste des constats (indexée par contrôle).
     *
     * @param callable(array<string, array<string, mixed>>): array<string, array<string, mixed>> $change
     */
    private function prowlerFile(int $time, ?callable $change = null): string
    {
        $items = json_decode((string) file_get_contents(self::fixture('prowler-aws.ocsf.json')), true);
        $byCheck = [];
        foreach ($items as $item) {
            $item['time'] = $time;
            $item['cloud']['account']['uid'] = $this->account();
            $byCheck[$item['metadata']['event_code']] = $item;
        }
        if ($change !== null) {
            $byCheck = $change($byCheck);
        }

        return $this->write((string) json_encode(array_values($byCheck)));
    }

    private function write(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc857');
        $this->files[] = $path;
        file_put_contents($path, $content);

        return $path;
    }

    private function account(): string
    {
        return '1234567' . $this->suffix . '9';
    }

    /**
     * @return array<string, array<string, mixed>> contrôle => constat
     */
    private static function findingsByCheck(): array
    {
        $found = [];
        foreach (CloudSecurity::findings([], null, 1000) as $row) {
            $found[(string) $row['check_id']] = $row;
        }

        return $found;
    }

    public function testImportTracksFindingsFromOneReportToTheNext(): void
    {
        $first = $this->prowlerFile(1764500000);
        $stats = CloudSecurity::importFile($first, 'prowler-output-aws.ocsf.json');

        $this->assertSame('', $stats['error']);
        $this->assertSame('prowler', $stats['tool']);
        $this->assertSame(1, $stats['accounts']);
        $this->assertSame(3, $stats['findings']);
        $this->assertSame(3, $stats['new']);
        $this->assertFalse($stats['replayed']);

        // Rejeu du même fichier : aucun doublon.
        $again = CloudSecurity::importFile($first, 'prowler-output-aws.ocsf.json');
        $this->assertTrue($again['replayed']);
        $this->assertSame(3, countElementsInTable(Tables::FINDINGS, ['entities_id' => $this->entity]));
        $this->assertSame(1, countElementsInTable(Tables::IMPORTS, ['entities_id' => $this->entity]));
        $this->assertSame(1, countElementsInTable(Tables::ACCOUNTS, ['entities_id' => $this->entity]));

        // Analyse suivante : Access Analyzer corrigé (PASS), un contrôle MANUAL passe en échec.
        $second = $this->prowlerFile(1764600000, static function (array $items): array {
            $items['accessanalyzer_enabled']['status_code'] = 'PASS';
            $items['account_security_contact_information_is_registered']['status_code'] = 'FAIL';

            return $items;
        });
        $stats = CloudSecurity::importFile($second, 'prowler-output-aws-2.ocsf.json');
        $this->assertSame('', $stats['error']);
        $this->assertSame(1, $stats['new']);
        $this->assertSame(1, $stats['resolved']);

        $findings = self::findingsByCheck();
        $this->assertSame('fixed', $findings['accessanalyzer_enabled']['status']);
        $contact = 'account_maintain_different_contact_details_to_security_billing_and_operations';
        $this->assertSame('still', $findings[$contact]['status']);
        $this->assertSame('still', $findings['ecs_task_definitions_no_environment_secrets']['status']);
        $this->assertSame('new', $findings['account_security_contact_information_is_registered']['status']);
        $this->assertSame('A.8.3', $findings['accessanalyzer_enabled']['iso_controls']);

        // Rapport plus ancien rejoué après : l'état de l'analyse la plus récente est gardé.
        CloudSecurity::importFile($first, 'prowler-output-aws.ocsf.json');
        $this->assertSame('fixed', self::findingsByCheck()['accessanalyzer_enabled']['status']);

        // Constats par compte et par service.
        $account = CloudSecurity::accounts()[0];
        $this->assertSame('aws', $account['provider']);
        $this->assertSame($this->account(), $account['account_uid']);
        $services = CloudSecurity::countsByService([$account['id']])[$account['id']];
        $this->assertSame(1, $services['ecs']['critical']);
        $this->assertSame(2, $services['account']['total']);

        $data = CloudSecurity::pageData(['account' => $account['id'], 'status' => 'new']);
        $this->assertSame(
            ['account_security_contact_information_is_registered'],
            array_column($data['rows'], 'check_id')
        );
    }

    public function testScoutSuiteReportSharesTheAccount(): void
    {
        $content = (string) file_get_contents(self::fixture('scoutsuite_results_aws-123456789012.txt'));
        $content = str_replace('"account_id": "123456789012"', '"account_id": "' . $this->account() . '"', $content);
        CloudSecurity::importFile($this->prowlerFile(1764500000), 'prowler.ocsf.json');
        $stats = CloudSecurity::importFile($this->write($content), 'scoutsuite_results_aws.js');

        $this->assertSame('', $stats['error']);
        $this->assertSame('scoutsuite', $stats['tool']);
        $this->assertSame(2, $stats['findings']);
        $this->assertCount(1, CloudSecurity::accounts(), 'Same provider and account: one cloud account.');
        $this->assertSame(
            2,
            countElementsInTable(Tables::FINDINGS, ['entities_id' => $this->entity, 'tool' => 'scoutsuite'])
        );
    }

    public function testSupplierLinkEvidenceKriAndProposal(): void
    {
        CloudSecurity::importFile($this->prowlerFile(1764500000), 'prowler.ocsf.json');
        $account = CloudSecurity::accounts()[0];
        $supplierId = (int) (new \Supplier())->add([
            'name'        => 'Amazon Web Services PhpUnitDemo ' . $this->suffix,
            'entities_id' => $this->entity,
        ]);
        $this->assertGreaterThan(0, $supplierId);
        $this->assertContains(CloudSecurity::supplierSuggestion('aws', $this->entity), [0, $supplierId]);
        $this->assertNull(CloudSecurity::supplierTabData($supplierId), 'Nothing is linked without a click.');

        $this->assertTrue(CloudSecurity::linkSupplier($account['id'], $supplierId));
        $tab = CloudSecurity::supplierTabData($supplierId);
        $this->assertNotNull($tab);
        $this->assertSame($account['id'], $tab['accounts'][0]['id']);
        $this->assertSame(1, $tab['accounts'][0]['counts']['critical']);

        $evidence = CloudSecurity::evidence('A.5.23');
        $this->assertNotNull($evidence);
        $this->assertSame(1, $evidence['accounts']);
        $this->assertSame(1, $evidence['linked']);
        $this->assertNotNull(CloudSecurity::evidence('A.8.9'));
        $this->assertNull(CloudSecurity::evidence('A.8.8'));
        $this->assertSame(1.0, CloudSecurity::openHighFindings([$this->entity]));
        $this->assertNull(CloudSecurity::openHighFindings([$this->entity + 999999]));

        $ecs = self::findingsByCheck()['ecs_task_definitions_no_environment_secrets'];
        $nonconformity = CloudSecurity::propose($ecs['id'], CloudSecurity::PROPOSE_NONCONFORMITY);
        $this->assertGreaterThan(0, $nonconformity);
        $created = new Nonconformity();
        $this->assertTrue($created->getFromDB($nonconformity));
        $this->assertSame($this->entity, (int) $created->fields['entities_id']);
        $this->assertSame('critical', $created->fields['severity']);
        $this->assertStringContainsString(
            'ecs_task_definitions_no_environment_secrets',
            (string) $created->fields['description']
        );
        // Une seule proposition par constat.
        $this->assertSame(0, CloudSecurity::propose($ecs['id'], CloudSecurity::PROPOSE_NONCONFORMITY));
        $this->assertSame(Nonconformity::class, CloudSecurity::getFinding($ecs['id'])['itemtype']);
        // Action de traitement sans risque modifiable : refusée.
        $other = self::findingsByCheck()['accessanalyzer_enabled'];
        $this->assertSame(0, CloudSecurity::propose($other['id'], CloudSecurity::PROPOSE_TREATMENT, 0));
    }

    public function testComputerNamedAsACloudResourceGetsASecurity360Source(): void
    {
        CloudSecurity::importFile($this->prowlerFile(1764500000), 'prowler.ocsf.json');
        $computer = new \Computer();
        $computer->add(['name' => 'manufacturer-api:7', 'entities_id' => $this->entity]);
        $other = new \Computer();
        $other->add(['name' => 'phpunitdemo-no-cloud-' . $this->suffix, 'entities_id' => $this->entity]);

        $source = CloudSecurityFeature::cloudFindings($computer);
        $this->assertNotNull($source);
        $this->assertSame(Security360Rules::STATUS_CRITICAL, $source['status']);
        $this->assertNull(CloudSecurityFeature::cloudFindings($other));
    }

    public function testReadOnlyProfileWritesNothing(): void
    {
        CloudSecurity::importFile($this->prowlerFile(1764500000), 'prowler.ocsf.json');
        $before = [
            countElementsInTable(Tables::ACCOUNTS, ['entities_id' => $this->entity]),
            countElementsInTable(Tables::IMPORTS, ['entities_id' => $this->entity]),
            countElementsInTable(Tables::FINDINGS, ['entities_id' => $this->entity]),
        ];
        $account = CloudSecurity::accounts()[0];
        $import = CloudSecurity::imports()[0];
        $finding = CloudSecurity::findings()[0];

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $this->assertTrue(CloudSecurity::canView());
        $this->assertFalse(CloudSecurity::canManage());
        $this->assertSame('rights', CloudSecurity::importFile($this->prowlerFile(1764700000), 'x.ocsf.json')['error']);
        $this->assertFalse(CloudSecurity::linkSupplier($account['id'], 0));
        $this->assertFalse(CloudSecurity::deleteImport($import['id']));
        $this->assertSame(0, CloudSecurity::propose($finding['id'], CloudSecurity::PROPOSE_NONCONFORMITY));

        $this->assertSame($before, [
            countElementsInTable(Tables::ACCOUNTS, ['entities_id' => $this->entity]),
            countElementsInTable(Tables::IMPORTS, ['entities_id' => $this->entity]),
            countElementsInTable(Tables::FINDINGS, ['entities_id' => $this->entity]),
        ]);
        $this->assertSame('', CloudSecurity::getFinding($finding['id'])['itemtype']);

        // Sans le droit du plugin : rien n'est lu.
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = 0;
        $this->assertSame([], CloudSecurity::accounts());
        $this->assertNull(CloudSecurity::evidence('A.5.23'));
    }

    public function testInvalidFilesAreRefused(): void
    {
        $this->assertSame('invalid', CloudSecurity::importFile($this->write('[{"a": 1},]'), 'x.json')['error']);
        $this->assertSame(
            'invalid',
            CloudSecurity::importFile($this->write('scoutsuite_results = alert(1)'), 'x.js')['error']
        );
        $this->assertSame('unknown_format', CloudSecurity::importFile($this->write('{"a": 1}'), 'x.json')['error']);
        $this->assertSame('empty', CloudSecurity::importFile($this->write('[]'), 'x.json')['error']);
        $this->assertSame(0, countElementsInTable(Tables::IMPORTS, ['entities_id' => $this->entity]));
    }
}
