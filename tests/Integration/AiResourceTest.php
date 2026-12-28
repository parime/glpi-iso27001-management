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

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\AiDataset;
use GlpiPlugin\Grcmanager\AiModel;
use GlpiPlugin\Grcmanager\AiModelVersion;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemResource;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AiResourceTables as Tables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceLists as Lists;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Supplier;

/**
 * Issue #1892 : modèles, versions, validations et jeux de données des systèmes d'IA, sur des données
 * fictives. Codes et valeurs enregistrées seulement, aucun libellé traduit.
 */
final class AiResourceTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::ISO42001])
        )));
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function model(string $name, array $fields = []): AiModel
    {
        $model = new AiModel();
        $this->assertGreaterThan(0, (int) $model->add($fields + ['name' => $name, 'entities_id' => 0]));

        return $model;
    }

    /** @param array<string, mixed> $fields */
    private function system(string $name, array $fields = []): AiSystem
    {
        $system = new AiSystem();
        $this->assertGreaterThan(0, (int) $system->add(
            $fields + ['name' => $name, 'entities_id' => 0, 'risk_category' => 'minimal', 'status' => 'approved']
        ));

        return $system;
    }

    private function version(AiModel $model, string $name): int
    {
        $this->assertNull(AiModelVersion::saveVersion($model, 0, [
            'name' => $name, 'date_production' => '2026-01-01',
        ]));
        $ids = array_column(AiModelVersion::versions([(int) $model->getID()]), 'id', 'name');

        return (int) $ids[$name];
    }

    /** @return array<string, mixed> */
    private function result(string $result = 'passed'): array
    {
        return [
            'kind' => 'validation', 'criteria' => 'PHPU-1892-CRITERIA', 'result' => $result,
            'comment' => 'PHPU-1892-WHY', 'date_done' => '2026-01-02',
        ];
    }

    private function restrictTo(int $entity): void
    {
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testAPronouncedValidationIsKept(): void
    {
        global $DB;

        $model = $this->model('PHPU-1892-KEPT');
        $id = (int) $model->getID();
        $versionId = $this->version($model, 'v1');
        $this->assertNotNull(AiModelVersion::saveVersion($model, 0, ['name' => 'V1']), 'version en double');
        $this->assertNotNull(AiModelVersion::addRecord($model, $versionId, ['criteria' => ''] + $this->result()));
        $this->assertNull(AiModelVersion::addRecord($model, $versionId, ['users_id' => 99] + $this->result()));

        $this->assertSame(Rules::RESULT_PASSED, AiModelVersion::describeAll([$id])[0]['state_key']);
        $before = $DB->request([
            'FROM' => Tables::RECORDS, 'WHERE' => ['plugin_grcmanager_aimodelversions_id' => $versionId],
        ])->current();
        $this->assertSame((int) $_SESSION['glpiID'], (int) $before['users_id'], 'personne connectée');

        // Nom et contenu figés, dates encore modifiables, suppressions refusées.
        $this->assertNull(AiModelVersion::saveVersion($model, $versionId, [
            'name' => 'PHPU-1892-RENAMED', 'changes' => 'PHPU-1892-REWRITTEN', 'date_production' => '2026-01-01',
            'date_end' => '2026-02-01',
        ]));
        $version = AiModelVersion::versions([$id])[0];
        $this->assertSame('v1', $version['name']);
        $this->assertSame('', (string) $version['changes']);
        $this->assertSame('2026-02-01', $version['date_end']);
        $this->assertNotNull(AiModelVersion::deleteVersion($model, $versionId));
        $this->assertFalse((new AiModel())->delete(['id' => $id], true));
        $this->assertTrue((new AiModel())->getFromDB($id));

        // Une correction s'ajoute ; la première ligne n'a pas changé.
        $this->assertNull(AiModelVersion::addRecord($model, $versionId, $this->result('failed')));
        $this->assertSame(Rules::RESULT_FAILED, AiModelVersion::describeAll([$id])[0]['state_key']);
        $this->assertSame($before, $DB->request([
            'FROM' => Tables::RECORDS, 'WHERE' => ['id' => (int) $before['id']],
        ])->current());
    }

    public function testAVersionOfAnotherModelIsRefused(): void
    {
        $versionId = $this->version($this->model('PHPU-1892-ONE'), 'v1');
        $other = $this->model('PHPU-1892-TWO');
        $this->assertNotNull(AiModelVersion::addRecord($other, $versionId, $this->result()));
        $this->assertNotNull(AiModelVersion::saveVersion($other, $versionId, ['name' => 'v9']));
        $this->assertNotNull(AiModelVersion::deleteVersion($other, $versionId));
        $this->assertFalse(AiSystemResource::addModel(
            $this->system('PHPU-1892-SYS'),
            $other->getID() . ':' . $versionId
        ));
    }

    public function testTheEvidenceIsADocumentOfTheModel(): void
    {
        $model = $this->model('PHPU-1892-DOC');
        $versionId = $this->version($model, 'v1');
        $documentId = (int) (new Document())->add(['name' => 'PHPU-1892-REPORT', 'entities_id' => 0]);
        $input = ['documents_id' => $documentId] + $this->result();
        $this->assertNotNull(AiModelVersion::addRecord($model, $versionId, $input), 'document non joint');

        (new Document_Item())->add([
            'documents_id' => $documentId, 'itemtype' => AiModel::class, 'items_id' => $model->getID(),
        ]);
        $this->assertNull(AiModelVersion::addRecord($model, $versionId, $input));
        $record = AiModelVersion::describeAll([(int) $model->getID()])[0]['records'][0];
        $this->assertSame('PHPU-1892-REPORT', $record['document']['name']);
        $this->assertSame('ok', $record['document']['state']);

        $_SESSION['glpiactiveprofile']['document'] = 0;
        $record = AiModelVersion::describeAll([(int) $model->getID()])[0]['records'][0];
        $this->assertSame(['state' => 'hidden', 'name' => '', 'url' => ''], $record['document']);
    }

    public function testAModelServesSeveralSystemsAndUnreadableItemsAreNotNamed(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1892-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1892-SOUTH');
        EntityPerimeter::reset();
        $model = $this->model('PHPU-1892-SOUTH-MODEL', ['entities_id' => $south]);
        $modelId = (int) $model->getID();
        $versionId = $this->version($model, 'v1');
        $northSystem = $this->system('PHPU-1892-NORTH-SYS', ['entities_id' => $north]);
        $southSystem = $this->system('PHPU-1892-SOUTH-SYS', ['entities_id' => $south]);
        $choice = $modelId . ':' . $versionId;
        $this->assertTrue(AiSystemResource::addModel($northSystem, $choice));
        $this->assertTrue(AiSystemResource::addModel($southSystem, $choice));
        $this->assertFalse(AiSystemResource::addModel($southSystem, $choice), 'lien en double');
        $this->assertCount(2, AiSystemResource::usedBy(AiModel::class, $modelId));

        $northId = (int) $northSystem->getID();
        $this->assertArrayHasKey($northId, AiSystemResource::modelCheck()['details'], 'version non validée');
        $linkId = (int) AiSystemResource::forSystems([$northId])[$northId]['models'][0]['link_id'];

        $this->restrictTo($north);
        $resources = AiSystemResource::forSystems([$northId])[$northId];
        $this->assertSame([], $resources['models']);
        $this->assertTrue($resources['hidden']);
        $this->assertArrayNotHasKey($northId, AiSystemResource::modelCheck()['details']);
        $this->assertFalse(AiSystemResource::remove($northSystem, $linkId));
        $this->assertFalse(AiSystemResource::addModel($northSystem, $modelId . ':0'));

        ob_start();
        $northSystem->showForm($northId);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-ai-system-resources-hidden', $html);
        $this->assertStringNotContainsString('PHPU-1892-SOUTH-MODEL', $html);

        $this->restrictTo($south);
        $used = array_column(AiSystemResource::usedBy(AiModel::class, $modelId), 'name');
        $this->assertSame(['PHPU-1892-SOUTH-SYS'], $used);
    }

    public function testDatasetWithPersonalDataPointsToItsProcessingActivity(): void
    {
        $activityId = (int) (new ProcessingActivity())->add(['name' => 'PHPU-1892-ACT', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $activityId);
        $dataset = new AiDataset();
        $id = (int) $dataset->add([
            'name' => 'PHPU-1892-DATA', 'entities_id' => 0, 'personal_data' => 'yes', 'origin' => 'bogus',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($dataset->getFromDB($id));
        $this->assertSame('', $dataset->fields['origin']);
        $this->assertArrayHasKey($id, AiDataset::processingCheck()['details']);

        $field = 'plugin_grcmanager_processingactivities_id';
        $this->assertFalse($dataset->update(['id' => $id, $field => 99999999]));
        $this->assertTrue($dataset->update(['id' => $id, $field => $activityId]));
        $this->assertArrayNotHasKey($id, AiDataset::processingCheck()['details']);

        // Sans le droit du registre des traitements : ni nom, ni champ, et le lien ne se remplace pas.
        $_SESSION['glpiactiveprofile'][ProcessingActivity::$rightname] = 0;
        ob_start();
        $dataset->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('PHPU-1892-ACT', $html);
        $this->assertStringNotContainsString($field, $html);
        $this->assertFalse($dataset->update(['id' => $id, $field => 0]));
        $this->assertTrue($dataset->update(['id' => $id, 'version' => '2026-02']));
        $this->assertTrue($dataset->getFromDB($id));
        $this->assertSame($activityId, (int) $dataset->fields[$field]);
    }

    public function testLinksFollowDeletions(): void
    {
        $supplierId = (int) (new Supplier())->add(['name' => 'PHPU-1892-SUP', 'entities_id' => 0]);
        $model = $this->model('PHPU-1892-GONE', ['suppliers_id' => $supplierId, 'provider_type' => 'bogus']);
        $this->assertSame(Rules::PROVIDER_SUPPLIER, $model->fields['provider_type']);
        $versionId = $this->version($model, 'v1');
        $dataset = new AiDataset();
        $datasetId = (int) $dataset->add(['name' => 'PHPU-1892-SET', 'entities_id' => 0]);
        $system = $this->system('PHPU-1892-LINKS');
        $id = (int) $system->getID();
        $this->assertTrue(AiSystemResource::addModel($system, $model->getID() . ':' . $versionId));
        $this->assertFalse(AiSystemResource::addDataset($system, $datasetId, 'bogus'));
        $this->assertTrue(AiSystemResource::addDataset($system, $datasetId, 'training'));
        $this->assertTrue(AiSystemResource::addDataset($system, $datasetId, 'test'));

        // Version supprimée : le modèle reste lié, sans version.
        $this->assertNull(AiModelVersion::deleteVersion($model, $versionId));
        $resources = AiSystemResource::forSystems([$id])[$id];
        $this->assertNull($resources['models'][0]['version']);
        $this->assertCount(2, $resources['datasets']);

        $this->assertTrue($dataset->delete(['id' => $datasetId], true));
        $this->assertTrue((new AiModel())->delete(['id' => $model->getID()], true));
        $this->assertSame(
            ['models' => [], 'datasets' => [], 'hidden_models' => false, 'hidden' => false],
            AiSystemResource::forSystems([$id])[$id]
        );
    }

    public function testScreensListsAndEvidence(): void
    {
        $model = $this->model('PHPU-1892-SCREEN');
        $this->version($model, 'v7');
        $this->assertGreaterThan(0, (int) (new AiDataset())->add([
            'name' => 'PHPU-1892-SCREEN-SET', 'entities_id' => 0,
        ]));

        ob_start();
        AiModel::showOverview();
        AiDataset::showOverview();
        $model->showForm($model->getID());
        $this->assertTrue(AiModelVersion::displayTabContentForItem($model));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1892-SCREEN-SET', $html);
        $this->assertStringContainsString('name="add_validation"', $html);
        $this->assertNotSame('', (new AiModelVersion())->getTabNameForItem($model));

        $this->assertNull(AiSystemResource::evidence('A.5.1'));
        $this->assertGreaterThanOrEqual(1, AiSystemResource::evidence('A.8.29')['production']);

        Lists::save(Lists::PURPOSES, "PHPU-1892-USE\n\ntraining\nPHPU-1892-USE");
        $this->assertSame(['PHPU-1892-USE'], Lists::custom(Lists::PURPOSES));
        $this->assertSame('PHPU-1892-USE', Lists::choose(Lists::PURPOSES, 'PHPU-1892-USE'));

        FrameworkConfig::save([]);
        $this->assertFalse(AiModel::canView());
        $this->assertFalse(AiDataset::getMenuContent());
        $this->assertSame([], AiModel::rowsOf());
        $this->assertNull(AiSystemResource::modelCheck());
        $this->assertNull(AiSystemResource::evidence('A.8.29'));
    }
}
