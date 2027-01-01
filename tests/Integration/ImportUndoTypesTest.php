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

use Appliance;
use CommonDBTM;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\ImportRecorder;
use GlpiPlugin\Grcmanager\ImportUndo\ImportedType;
use GlpiPlugin\Grcmanager\ImportUndo\IncidentType;
use GlpiPlugin\Grcmanager\ImportUndo\PhishingType;
use GlpiPlugin\Grcmanager\ImportUndo\SbomType;
use GlpiPlugin\Grcmanager\ImportUndo\VexType;
use GlpiPlugin\Grcmanager\Install\ImportJournalTables as Tables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\PhishingTables;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\PhishingCampaign;
use GlpiPlugin\Grcmanager\PhishingResult;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Phishing\PhishingRules;
use Migration;
use PluginGrcmanagerSecurityIncident;
use Supplier;

/**
 * Annulation des imports autres que le registre des risques (ImportJournalTest) : déclaration d'applicabilité,
 * référentiels, alertes EDR / XDR, hameçonnage, SBOM et VEX. Pour chacun : ce qui part, ce qui revient, ce qui est
 * gardé, le droit demandé sur chaque élément et l'entité. Données fictives, assertions sur des codes et identifiants.
 */
final class ImportUndoTypesTest extends GrcmanagerIntegrationTestCase
{
    private const NOTHING = ['deleted' => 0, 'restored' => 0, 'kept' => 1];

    /** @var array<string, mixed> */
    private array $savedSession;

    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->suffix = (string) random_int(100000, 999999);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
        FrameworkConfig::reset();
    }

    private function openRun(int $id): ImportJournal
    {
        $run = ImportJournal::accessible($id);
        $this->assertNotNull($run);

        return $run;
    }

    private function lastRun(string $kind, ?CommonDBTM $owner = null): ImportJournal
    {
        return $this->openRun((int) (ImportJournal::latest($kind, $owner)['runs'][0]['id'] ?? 0));
    }

    private function without(string $right, int $bits): void
    {
        $_SESSION['glpiactiveprofile'][$right] = (int) $_SESSION['glpiactiveprofile'][$right] & ~$bits;
    }

    /** L'import de l'entité racine n'est ni listé ni accessible depuis une autre entité. */
    private function assertHiddenFromAnotherEntity(int $id, string $kind, ?CommonDBTM $owner = null): void
    {
        $saved = $_SESSION;
        $entity = $this->createTestEntity(0, 'PhpUnitDemo ' . $this->suffix);
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity => $entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $this->assertNull(ImportJournal::accessible($id));
        $this->assertNotContains($id, array_column(ImportJournal::latest($kind, $owner)['runs'], 'id'));
        $_SESSION = $saved;
    }

    // ------------------------------------------------------------------ Déclaration d'applicabilité.

    /** @param array<string, mixed> $before */
    private function control(array $before): int
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PhpUnitDemo SoA ' . random_int(100000, 999999));
        $_SESSION['glpiactiveentities'][$entity] = $entity;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString(array_values($_SESSION['glpiactiveentities']));
        $id = (int) (new Control())->add(['code' => 'A.5.1', 'theme' => 'organizational', 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Control::getTable(), $before, ['id' => $id]);

        return $id;
    }

    /** @param array<string, mixed> $values */
    private function importControl(int $id, array $values): ImportJournal
    {
        $recorder = new ImportRecorder(Control::class);
        $recorder->watch(Control::class, [$id]);
        $this->assertTrue((new Control())->update(['id' => $id, 'is_reviewed' => 1] + $values));
        $recorder->collect(Control::class, [$id]);

        return $this->openRun($recorder->save('soa.csv'));
    }

    /** @return array<string, mixed> */
    private function controlValues(int $id): array
    {
        return ImportedType::get(Control::class)?->values([$id])[$id] ?? [];
    }

    public function testControlsGetTheirOldValuesBack(): void
    {
        $id = $this->control([
            'applicability' => 'yes', 'implementation_status' => 'implemented',
            'justification' => 'Justification fictive', 'is_reviewed' => 0,
        ]);
        $run = $this->importControl($id, [
            'applicability' => 'no', 'implementation_status' => 'not_started',
            'justification' => 'Mauvais fichier',
        ]);
        $review = $run->review();
        $this->assertSame([[], []], [$review['removable'], $review['kept']]);
        $this->assertHiddenFromAnotherEntity((int) $run->getID(), Control::class);

        $this->assertSame(['deleted' => 0, 'restored' => 1, 'kept' => 0], $run->undo());
        $values = $this->controlValues($id);
        $this->assertSame('yes', $values['applicability']);
        $this->assertSame('implemented', $values['implementation_status']);
        $this->assertSame('Justification fictive', $values['justification']);
        $this->assertSame(0, (int) $values['is_reviewed'], 'Remettre une valeur n\'est pas une revue.');
        $this->assertGreaterThan(1, countElementsInTable('glpi_logs', [
            'itemtype' => Control::class, 'items_id' => $id,
        ]), 'Les valeurs remplacées restent dans l\'historique.');
    }

    public function testAControlFieldChangedSinceIsKept(): void
    {
        $id = $this->control([
            'applicability' => 'yes', 'implementation_status' => 'implemented', 'justification' => 'Avant',
        ]);
        $run = $this->importControl($id, [
            'applicability' => 'yes', 'implementation_status' => 'not_started', 'justification' => 'Import',
        ]);
        $this->assertTrue((new Control())->update(['id' => $id, 'justification' => 'Relu depuis']));

        $this->assertSame(['deleted' => 0, 'restored' => 1, 'kept' => 1], $run->undo());
        $values = $this->controlValues($id);
        $this->assertSame('Relu depuis', $values['justification']);
        $this->assertSame('implemented', $values['implementation_status']);
        $this->assertSame(1, (int) $values['is_reviewed'], 'Revue depuis : elle le reste.');
    }

    /** Une exclusion complétée depuis l'import n'est pas effacée par le retour à « applicable ». */
    public function testAnExclusionCompletedSinceIsKept(): void
    {
        global $DB;

        $id = $this->control(['applicability' => 'yes', 'justification' => 'Avant']);
        $run = $this->importControl($id, ['applicability' => 'no', 'justification' => 'Import']);
        $DB->update(Control::getTable(), ['compensating_measures' => 'Saisie depuis'], ['id' => $id]);

        $reasons = array_column($run->review()['kept'], 'fields', 'reason');
        $this->assertContains('applicability', $reasons[ImportedType::HELD_DEPENDENT]);
        $run->undo();
        $this->assertSame('Saisie depuis', $this->controlValues($id)['compensating_measures']);
        $this->assertSame('no', $this->controlValues($id)['applicability']);
    }

    public function testControlsNeedTheRightToUpdate(): void
    {
        $id = $this->control(['justification' => 'Avant']);
        $run = $this->importControl($id, ['justification' => 'Import']);
        $this->without(SectionRights::CONTROL, UPDATE);
        $this->assertFalse(ImportJournal::latest(Control::class)['can_undo']);
        $this->assertSame([ImportedType::HELD_RIGHT], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(self::NOTHING, $run->undo());
        $this->assertSame('Import', $this->controlValues($id)['justification']);
    }

    // ------------------------------------------------------------------ Référentiels personnalisés.

    /** @return array{run: ImportJournal, id: int} même suite que CustomFrameworkImportBlock */
    private function importFramework(int $id, string $lines, string $version): array
    {
        $rows = CustomFrameworkCsv::parse(
            "code;theme;title;description;annex_a\n" . $lines,
            CustomFramework::annexACodes()
        )['rows'];
        $requirements = fn (int $framework): array => array_values($this->requirements($framework));
        $recorder = new ImportRecorder(CustomFramework::class);
        if ($id > 0) {
            $recorder->watch(CustomFramework::class, [$id]);
            $recorder->watch(CustomRequirement::class, $requirements($id));
        }
        $info = ['version' => $version] + ($id > 0 ? [] : ['name' => 'PhpUnitDemo ' . $this->suffix]);
        $isNew = $id <= 0;
        $id = CustomFramework::import($id, $info, $rows)['id'];
        $this->assertGreaterThan(0, $id);
        $recorder->collect(CustomFramework::class, [$id]);
        if (!$isNew) {
            $recorder->collect(CustomRequirement::class, $requirements($id));
        }

        return ['run' => $this->openRun($recorder->save('referentiel.csv')), 'id' => $id];
    }

    /** @return array<string, int> code => identifiant */
    private function requirements(int $framework): array
    {
        return array_map('intval', array_column(CustomFramework::getRequirements($framework), 'id', 'code'));
    }

    public function testANewFrameworkIsDeletedWithItsRequirements(): void
    {
        ['run' => $run, 'id' => $id] = $this->importFramework(0, "X-1;T;Un;;A.5.1\nX-2;T;Deux;;\n", 'v1');
        $this->assertCount(1, $run->review()['removable']);
        $this->assertHiddenFromAnotherEntity((int) $run->getID(), CustomFramework::class);

        $right = $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME];
        $this->without(CustomFramework::RIGHTNAME, PURGE);
        $this->assertSame([ImportJournal::REASON_RIGHT], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(self::NOTHING, $run->undo());
        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = $right;

        $this->assertSame(['deleted' => 1, 'restored' => 0, 'kept' => 0], $run->undo());
        $this->assertFalse((new CustomFramework())->getFromDB($id));
        $this->assertSame([], $this->requirements($id));
    }

    /** @return iterable<string, array{0: string}> */
    public static function frameworkUses(): iterable
    {
        yield 'activé' => ['enabled'];
        yield 'exigence évaluée' => ['assessed'];
        yield 'preuve sur une exigence' => ['evidence'];
        yield 'document' => ['document'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('frameworkUses')]
    public function testAFrameworkInUseIsKept(string $use): void
    {
        ['run' => $run, 'id' => $id] = $this->importFramework(0, "X-1;T;Un;;A.5.1\n", 'v1');
        $requirement = $this->requirements($id)['X-1'];
        $document = (int) (new \Document())->add(['name' => 'Preuve fictive', 'entities_id' => 0]);
        match ($use) {
            'enabled'  => FrameworkConfig::setEnabled(CustomFrameworkCatalog::key($id), true),
            'assessed' => $this->assertTrue((new CustomRequirement())->update([
                'id' => $requirement, 'status' => 'compliant', 'comment' => 'Vu', 'users_id' => 2,
            ])),
            default    => (new \Document_Item())->add([
                'documents_id' => $document,
                'itemtype'     => $use === 'document' ? CustomFramework::class : CustomRequirement::class,
                'items_id'     => $use === 'document' ? $id : $requirement,
            ]),
        };

        $this->assertSame([ImportJournal::REASON_LINKED], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(self::NOTHING, $run->undo());
        $this->assertTrue((new CustomFramework())->getFromDB($id));
    }

    public function testTheNewVersionOfAFrameworkIsTakenBack(): void
    {
        ['id' => $id] = $this->importFramework(0, "X-1;T;Un;;A.5.1\nX-2;T;Deux;;\n", 'v1');
        $lines = "X-1;T;Un modifié;;A.5.1\nX-3;T;Trois;;\nX-4;T;Quatre;;\n";
        ['run' => $run] = $this->importFramework($id, $lines, 'v2');
        $new = $this->requirements($id);
        (new \Document_Item())->add([
            'documents_id' => (int) (new \Document())->add(['name' => 'Preuve fictive', 'entities_id' => 0]),
            'itemtype' => CustomRequirement::class, 'items_id' => $new['X-4'],
        ]);

        // X-3 part, X-4 porte une preuve ; X-1, X-2 (retirée par le fichier) et le référentiel reviennent.
        $this->assertSame(['deleted' => 1, 'restored' => 3, 'kept' => 1], $run->undo());
        $framework = new CustomFramework();
        $framework->getFromDB($id);
        $this->assertSame('v1', $framework->fields['version']);
        $rows = array_column(CustomFramework::getRequirements($id), null, 'code');
        $this->assertSame('Un', $rows['X-1']['title']);
        $this->assertSame(0, (int) $rows['X-2']['is_removed']);
        $this->assertArrayNotHasKey('X-3', $rows);
        $this->assertArrayHasKey('X-4', $rows);
    }

    // ------------------------------------------------------------------ Alertes EDR / XDR.

    /** @return array{run: ImportJournal, created: list<int>} */
    private function importAlerts(): array
    {
        $parsed = EdrCsvImport::parse("Alert ID,Detection Time,Hostname,Severity,SHA256,Alert Name\n"
            . "U-{$this->suffix}-1,2031-02-01T08:00:00Z,SRV-FICTIF,High," . str_repeat('b', 64) . ",Alerte un\n"
            . "U-{$this->suffix}-2,2031-02-02T09:00:00Z,SRV-FICTIF,Low,,Alerte deux\n");
        $result = SecurityIncidentEdrImport::import(
            $parsed,
            EdrCsvImport::guessMapping($parsed['headers']),
            'detection',
            'UTC',
            0,
            'export.csv',
            hash('sha256', $this->suffix)
        );
        $this->assertCount(2, $result['created']);
        $recorder = new ImportRecorder(PluginGrcmanagerSecurityIncident::class);
        $recorder->collect(PluginGrcmanagerSecurityIncident::class, $result['created']);

        return ['run' => $this->openRun($recorder->save('export.csv')), 'created' => $result['created']];
    }

    public function testUntouchedIncidentsAreDeletedAndTheRightFileCanBeImported(): void
    {
        ['run' => $run, 'created' => $created] = $this->importAlerts();
        $this->assertHiddenFromAnotherEntity((int) $run->getID(), PluginGrcmanagerSecurityIncident::class);
        $this->assertCount(2, $run->review()['removable']);

        $right = $_SESSION['glpiactiveprofile'][PluginGrcmanagerSecurityIncident::RIGHTNAME];
        $this->without(PluginGrcmanagerSecurityIncident::RIGHTNAME, PURGE);
        $this->assertFalse(ImportJournal::latest(PluginGrcmanagerSecurityIncident::class)['can_undo']);
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 2], $run->undo());
        $_SESSION['glpiactiveprofile'][PluginGrcmanagerSecurityIncident::RIGHTNAME] = $right;

        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->update([
            'id' => $created[1], 'name' => 'Qualifié depuis',
        ]));
        $this->assertSame(['deleted' => 1, 'restored' => 0, 'kept' => 1], $run->undo());
        $this->assertFalse((new PluginGrcmanagerSecurityIncident())->getFromDB($created[0]));
        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->getFromDB($created[1]));
    }

    public function testACompletedIncidentIsOnlyExplained(): void
    {
        $recorder = new ImportRecorder(PluginGrcmanagerSecurityIncident::class);
        $run = $this->openRun($recorder->save('export.csv', null, IncidentType::NOTE_COMPLETED, 1));
        $this->assertSame(1, (int) $run->fields['updated_count']);
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 0], $run->undo());
        $latest = ImportJournal::latest(PluginGrcmanagerSecurityIncident::class)['runs'][0];
        $this->assertSame(0, $latest['left']);
        $this->assertNotSame('', $latest['note']);
    }

    // ------------------------------------------------------------------ Hameçonnage.

    private function campaign(): PhishingCampaign
    {
        $campaign = new PhishingCampaign();
        $id = (int) $campaign->add([
            'name' => 'PhpUnitDemo ' . $this->suffix, 'entities_id' => 0, 'campaign_date' => '2026-10-01',
        ]);
        $this->assertTrue($campaign->getFromDB($id));

        return $campaign;
    }

    private function importResults(PhishingCampaign $campaign, string $file = 'gophish.csv'): ImportJournal
    {
        $email = 'hame-' . random_int(100000, 999999) . '@example.org';
        $this->createTestUser('Alix', 'Fictif', ['_useremails' => [-1 => $email]]);
        $parsed = PhishingRules::parse(
            "email,status,reported\n$email,Clicked Link,FALSE\ninconnu@example.org,Email Sent,\n"
        );
        $recorder = new ImportRecorder(PhishingCampaign::class);
        $recorder->watch(PhishingCampaign::class, [(int) $campaign->getID()]);
        PhishingResult::import($campaign, $parsed['rows'], PhishingRules::guessMapping($parsed['headers']), $file);
        $recorder->collect(PhishingCampaign::class, [(int) $campaign->getID()]);

        return $this->openRun($recorder->save($file, $campaign));
    }

    private function resultCount(PhishingCampaign $campaign): int
    {
        return countElementsInTable(PhishingTables::RESULTS, [PhishingCampaign::FK => $campaign->getID()]);
    }

    public function testPhishingResultsAreClearedAndTheCampaignStays(): void
    {
        $campaign = $this->campaign();
        $run = $this->importResults($campaign);
        $before = $this->resultCount($campaign);
        $this->assertGreaterThan(0, $before);
        $this->assertHiddenFromAnotherEntity((int) $run->getID(), PhishingCampaign::class, $campaign);

        $profile = $_SESSION['glpiactiveprofile'];
        $this->without(PhishingCampaign::RIGHTNAME, PURGE);
        $this->assertSame(self::NOTHING, $run->undo(), 'Supprimer des résultats demande le droit de supprimer.');
        $_SESSION['glpiactiveprofile'] = $profile;
        $this->without(Installer::SENSITIVE_RIGHT, UPDATE);
        $this->assertNull(ImportJournal::accessible((int) $run->getID()));
        $this->assertSame([], ImportJournal::latest(PhishingCampaign::class, $campaign)['runs']);
        $this->assertSame(self::NOTHING, $run->undo());
        $_SESSION['glpiactiveprofile'] = $profile;
        $this->assertSame($before, $this->resultCount($campaign));

        $this->assertNotSame('', $run->undoData()['warning'], 'La suppression des résultats est dite avant.');
        $this->assertSame(['deleted' => 0, 'restored' => 1, 'kept' => 0], $run->undo());
        $this->assertSame('', $run->undoData()['warning']);
        $this->assertSame(0, $this->resultCount($campaign));
        $this->assertTrue($campaign->getFromDB($campaign->getID()));
        $this->assertSame(0, (int) $campaign->fields['nb_sent']);
        $this->assertEmpty($campaign->fields['date_import']);
    }

    public function testPhishingResultsReplacedOrErasedSinceAreKept(): void
    {
        global $DB;

        $campaign = $this->campaign();
        $first = $this->importResults($campaign);
        $campaign->getFromDB($campaign->getID());
        $this->importResults($campaign, 'second.csv');
        $this->assertSame(self::NOTHING, $first->undo());
        $this->assertGreaterThan(0, $this->resultCount($campaign));

        $other = $this->campaign();
        $run = $this->importResults($other);
        $DB->update(PhishingCampaign::getTable(), ['date_anonymized' => '2026-10-02 00:00:00'], [
            'id' => $other->getID(),
        ]);
        $this->assertSame([ImportedType::HELD_TOUCHED], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(self::NOTHING, $run->undo());
    }

    // ------------------------------------------------------------------ SBOM et VEX.

    private function sbom(string $state = 'exploitable'): string
    {
        return (string) json_encode([
            'bomFormat' => 'CycloneDX', 'specVersion' => '1.6',
            'metadata' => ['component' => ['name' => 'demo-' . $this->suffix, 'version' => '1.0']],
            'components' => [['bom-ref' => 'lib', 'name' => 'phpunitdemo-json', 'version' => '1.2.0']],
            'vulnerabilities' => [[
                'id' => 'CVE-2099-0001', 'affects' => [['ref' => 'lib']], 'analysis' => ['state' => $state],
            ]],
        ]);
    }

    /** @return array<string, array{0: class-string<CommonDBTM>, 1: string}> */
    public static function sbomOwners(): array
    {
        return [
            'application' => [Appliance::class, ProductSbom::OWNER_APPLIANCE],
            'fournisseur' => [Supplier::class, ProductSbom::OWNER_SUPPLIER],
        ];
    }

    private function importSbom(CommonDBTM $owner, string $field, string $content): ImportJournal
    {
        $id = (int) $owner->getID();
        $result = SbomType::track($field, $id, 'demo.cdx.json', static fn (): array =>
            $field === ProductSbom::OWNER_SUPPLIER
                ? ProductSbom::importSupplierSbom($id, '1.0', $content, 'demo.cdx.json')
                : ProductSbom::importSbom($id, '1.0', $content, 'demo.cdx.json'));
        $this->assertSame('', $result['error']);

        return $this->lastRun(ProductSbom::class, $owner);
    }

    /** @param class-string<CommonDBTM> $itemtype */
    #[\PHPUnit\Framework\Attributes\DataProvider('sbomOwners')]
    public function testAnSbomIsDeletedWithItsStatements(string $itemtype, string $field): void
    {
        $owner = new $itemtype();
        $id = (int) $owner->add(['name' => 'PhpUnitDemo ' . $this->suffix, 'entities_id' => 0]);
        $this->assertTrue($owner->getFromDB($id));
        $run = $this->importSbom($owner, $field, $this->sbom());
        $this->assertSame(
            [ProductSbom::class, VexType::KEY],
            array_column($run->review()['removable'], 'type')
        );
        $this->assertHiddenFromAnotherEntity((int) $run->getID(), ProductSbom::class, $owner);

        $profile = $_SESSION['glpiactiveprofile'];
        foreach (
            [[SectionRights::ASSET, PURGE], [SectionRights::ASSET, UPDATE], [Installer::RIGHT_NAME, UPDATE]] as $right
        ) {
            $this->without(...$right);
            $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 2], $run->undo(), implode(':', $right));
            $_SESSION['glpiactiveprofile'] = $profile;
        }
        $this->without($itemtype::$rightname, READ);
        $this->assertNull(ImportJournal::accessible((int) $run->getID()));
        $_SESSION['glpiactiveprofile'] = $profile;

        $this->assertSame(['deleted' => 2, 'restored' => 0, 'kept' => 0], $run->undo());
        $this->assertSame(0, countElementsInTable(SbomTables::SBOMS, [$field => $id]));
        $this->assertSame(0, countElementsInTable(SbomTables::VEX, [$field => $id]));
    }

    public function testAReplacedStatementComesBackUnlessItWasReviewed(): void
    {
        global $DB;

        $owner = new Appliance();
        $id = (int) $owner->add(['name' => 'PhpUnitDemo ' . $this->suffix, 'entities_id' => 0]);
        $owner->getFromDB($id);
        $this->importSbom($owner, ProductSbom::OWNER_APPLIANCE, $this->sbom());
        $where = [ProductSbom::OWNER_APPLIANCE => $id];
        $status = static fn (): array => array_column(ProductSbom::statements($id), 'status');
        $first = $status();

        $run = $this->importSbom($owner, ProductSbom::OWNER_APPLIANCE, $this->sbom('resolved'));
        $changed = $status();
        $this->assertNotSame($first, $changed);
        $this->assertCount(1, $run->review()['restorable']);
        $DB->update(SbomTables::VEX, ['detail' => 'Relu depuis', 'status' => 'under_investigation'], $where);
        $this->assertContains(ImportedType::HELD_TOUCHED, array_column($run->review()['kept'], 'reason'));
        $DB->update(SbomTables::VEX, ['detail' => '', 'status' => $changed[0]], $where);
        $this->assertSame(1, $run->undo()['restored']);
        $this->assertSame($first, $status());
    }

    // ------------------------------------------------------------------ Schéma et cohérence.

    /** Tables de la première version du journal (registre des risques seul) : colonnes ajoutées, lignes gardées. */
    public function testTheTablesOfTheFirstVersionAreCompleted(): void
    {
        global $DB;

        $columns = static fn (string $table): array => array_map(
            static fn (array $field): array => array_diff_key($field, ['Privileges' => true]),
            $DB->listFields($table, false)
        );
        $expected = [$columns(Tables::RUNS), $columns(Tables::ITEMS)];
        $migration = new Migration(PLUGIN_GRCMANAGER_VERSION);
        ob_start();
        try {
            Tables::migrate($migration);
            Tables::migrate($migration);
        } finally {
            ob_end_clean();
        }
        $this->assertSame($expected, [$columns(Tables::RUNS), $columns(Tables::ITEMS)], 'Rejouable.');
        $this->assertArrayHasKey('old_values', $expected[1]);
        $this->assertArrayHasKey('owner_itemtype', $expected[0]);
    }

    public function testEachTypeHasAPageLabelsAndAnUnknownOneNothing(): void
    {
        $this->assertNull(ImportedType::get('Inconnu'));
        $this->assertSame(['runs' => [], 'can_undo' => false], ImportJournal::latest('Inconnu'));
        foreach (
            [
                Risk::class => 'title', Control::class => 'justification', CustomFramework::class => 'version',
                CustomRequirement::class => 'is_removed', PhishingCampaign::class => 'import_file',
                PluginGrcmanagerSecurityIncident::class => '', ProductSbom::class => '', VexType::KEY => 'status',
            ] as $key => $field
        ) {
            $type = ImportedType::get($key);
            $this->assertNotNull($type);
            $this->assertSame($key, $type->key());
            $this->assertNotSame('', $type->pageUrl(null), $key);
            $this->assertNotSame('', $type->linkedLabel(), $key);
            $this->assertNotSame('', $type->menuPage(), $key);
            $this->assertSame('', $type->noteLabel('inconnue'), $key);
            $this->assertSame('', $type->fieldLabel('inconnu'), $key);
            if ($field !== '') {
                $this->assertNotSame('', $type->fieldLabel($field), $key);
            }
        }
        $this->assertNotSame('', ImportedType::get(PhishingCampaign::class)->noteLabel(PhishingType::NOTE_REPLACED));
        $this->assertNotSame('', ImportedType::get(ProductSbom::class)->noteLabel(SbomType::NOTE_REPLACED));
    }
}
