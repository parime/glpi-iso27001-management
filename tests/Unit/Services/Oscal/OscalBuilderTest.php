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

namespace GlpiPlugin\Grcmanager\Tests\Services\Oscal;

use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Issue #884 : documents OSCAL construits par OscalBuilder, validés contre les schémas JSON officiels
 * du NIST (OSCAL 1.2.3).
 */
final class OscalBuilderTest extends TestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /**
     * @return array<string, mixed>
     */
    private static function metadata(string $title = 'Fictitious export'): array
    {
        return OscalBuilder::metadata($title, '2026-12-08', '2026-12-08T09:30:00Z', "Line one\nline two");
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function assertValid(string $model, array $document): void
    {
        $errors = OscalSchema::errors($model, OscalBuilder::encode($document));
        self::assertSame([], $errors, (string) json_encode($errors, JSON_PRETTY_PRINT));
    }

    /**
     * Annexe A (codes et thèmes du plugin, le code tenant lieu d'intitulé) et chaque référentiel
     * intégré tel que le plugin le stocke.
     *
     * @return list<array<string, mixed>>
     */
    private static function frameworks(): array
    {
        $themes = [];
        foreach (ControlCatalogDefaults::CONTROLS as $code => $theme) {
            $themes[$theme][] = ['code' => $code, 'title' => 'Title ' . $code, 'objective' => true];
        }
        $groups = [];
        foreach ($themes as $theme => $controls) {
            $groups[] = ['key' => $theme, 'title' => ucfirst($theme), 'controls' => $controls];
        }
        $frameworks = [['key' => OscalBuilder::ANNEX_A, 'title' => 'ISO/IEC 27001:2022', 'groups' => $groups]];
        foreach (FrameworkSelection::FRAMEWORKS as $key => $name) {
            $measures = FrameworkCatalogMeasures::measures($key, 'en');
            if ($key !== OscalBuilder::ANNEX_A && $measures !== []) {
                $frameworks[] = ['key' => $key, 'title' => $name, 'controls' => $measures];
            }
        }

        return $frameworks;
    }

    public function testUuidIsVersion4(): void
    {
        $seen = [];
        for ($i = 0; $i < 50; $i++) {
            $uuid = OscalBuilder::uuid();
            self::assertMatchesRegularExpression(self::UUID_V4, $uuid);
            $seen[$uuid] = true;
        }
        self::assertCount(50, $seen);
    }

    public function testTokensAreNcNames(): void
    {
        self::assertSame('a.5.1', OscalBuilder::token('A.5.1'));
        self::assertSame('cis-1', OscalBuilder::token('CIS 1'));
        self::assertSame('_1.2', OscalBuilder::token('1.2'));
        self::assertSame('art.-21', OscalBuilder::token(' Art. 21 '));
        self::assertSame('a.5.1', OscalBuilder::controlId(OscalBuilder::ANNEX_A, 'A.5.1'));
        self::assertSame('nis2-art.-21', OscalBuilder::controlId('nis2', 'Art. 21'));
        self::assertSame('a.5.1_obj', OscalBuilder::objectiveId('a.5.1'));
    }

    public function testDatesAreUtcWithTimezone(): void
    {
        self::assertSame('2026-12-07T23:00:00Z', OscalBuilder::fromDate('2026-12-08', 'Europe/Paris'));
        self::assertSame('2026-12-08T00:00:00Z', OscalBuilder::fromDate('2026-12-08'));
        self::assertNull(OscalBuilder::fromDate(''));
        self::assertNull(OscalBuilder::fromDate('08/12/2026'));
        self::assertSame('one two', OscalBuilder::line(" one\n two "));
        self::assertSame('-', OscalBuilder::line("\n"));
    }

    public function testCatalogOfEveryBuiltInFrameworkIsValid(): void
    {
        $document = OscalBuilder::catalog(self::metadata(), self::frameworks());
        self::assertValid('catalog', $document);

        $catalog = $document['catalog'];
        self::assertMatchesRegularExpression(self::UUID_V4, $catalog['uuid']);
        self::assertSame('1.2.3', $catalog['metadata']['oscal-version']);
        $annexA = $catalog['groups'][0];
        self::assertSame('iso27001', $annexA['id']);
        self::assertCount(4, $annexA['groups']);
        $first = $annexA['groups'][0]['controls'][0];
        self::assertSame('a.5.1', $first['id']);
        self::assertSame([['name' => 'label', 'value' => 'A.5.1']], $first['props']);
        self::assertSame('a.5.1_obj', $first['parts'][0]['id']);

        // Identifiants uniques dans tout le document.
        preg_match_all('/"id": "([^"]+)"/', OscalBuilder::encode($document), $ids);
        self::assertSame(count($ids[1]), count(array_unique($ids[1])));
    }

    public function testMappedMeasuresLinkToAnnexAControls(): void
    {
        $document = OscalBuilder::catalog(self::metadata(), [
            ['key' => OscalBuilder::ANNEX_A, 'title' => 'ISO', 'controls' => [
                ['code' => 'A.5.1', 'title' => 'One'],
            ]],
            ['key' => 'custom_3', 'title' => 'Fictitious framework', 'controls' => [
                ['code' => 'R 1', 'title' => '', 'annex_a' => ['A.5.1', 'A.9.9']],
                ['code' => 'R 1', 'title' => 'Duplicate code'],
                ['code' => '', 'title' => 'Ignored'],
            ]],
            ['key' => 'empty', 'title' => 'Nothing', 'controls' => []],
        ]);
        self::assertValid('catalog', $document);
        $custom = $document['catalog']['groups'][1];
        self::assertSame('custom_3', $custom['id']);
        self::assertCount(2, $custom['controls']);
        self::assertSame('custom_3-r-1', $custom['controls'][0]['id']);
        self::assertSame('R 1', $custom['controls'][0]['title'], 'Intitulé vide : le code.');
        // Seule la mesure de l'Annexe A présente dans le catalogue est reliée.
        self::assertSame([['href' => '#a.5.1', 'rel' => 'related']], $custom['controls'][0]['links']);
        self::assertSame('custom_3-r-1-2', $custom['controls'][1]['id']);
        self::assertCount(2, $document['catalog']['groups'], 'Un référentiel sans mesure est omis.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function resource(string $title, string $href = ''): array
    {
        return OscalBuilder::resource(OscalBuilder::uuid(), $title, 'Fictitious description.', $href);
    }

    public function testProfileSelectsApplicableControls(): void
    {
        $catalog = self::resource('Catalog', 'oscal-catalog-2026-12-08.json');
        $document = OscalBuilder::profile(self::metadata(), ['A.5.1', 'A.8.2', 'A.5.1'], $catalog);
        self::assertNotNull($document);
        self::assertValid('profile', $document);
        $import = $document['profile']['imports'][0];
        self::assertSame('#' . $catalog['uuid'], $import['href']);
        self::assertSame([['with-ids' => ['a.5.1', 'a.8.2']]], $import['include-controls']);

        self::assertNull(OscalBuilder::profile(self::metadata(), [], $catalog), 'Aucune mesure retenue.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function control(string $code, string $applicability, string $status): array
    {
        return [
            'code'                  => $code,
            'applicability'         => $applicability,
            'implementation_status' => $status,
            'description'           => "Fictitious justification\nover two lines.",
            'status_remarks'        => $applicability === 'no' ? 'Out of scope.' : '',
            'remarks'               => '',
            'selection_reasons'     => $applicability === 'no' ? [] : ['risk_assessment', 'legal'],
            'exclusion_category'    => $applicability === 'no' ? 'out_of_scope' : '',
            'residual_risk'         => $applicability === 'no' ? 'low' : '',
            'compensating'          => $applicability === 'no' ? ['A.5.2'] : [],
        ];
    }

    public function testSystemSecurityPlanCarriesTheSoa(): void
    {
        $profile = self::resource('Profile', 'oscal-profile-2026-12-08.json');
        $document = OscalBuilder::systemSecurityPlan(self::metadata(), [
            'id'                         => 'glpi-entity-0',
            'name'                       => "Fictitious\nentity",
            'description'                => 'ISMS scope.',
            'boundary'                   => 'Boundary.',
            'information_title'          => 'Information',
            'information_description'    => 'Not categorized.',
            'user_title'                 => 'Users',
            'component_description'      => 'ISMS.',
            'implementation_description' => 'SoA.',
        ], [
            self::control('A.5.1', 'yes', 'verified'),
            self::control('A.5.2', 'partial', 'in_progress'),
            self::control('A.7.4', 'no', 'not_started'),
            self::control('A.8.1', 'yes', 'not_started'),
        ], $profile, [self::resource('Catalog', 'oscal-catalog-2026-12-08.json')]);
        self::assertValid('system-security-plan', $document);

        $ssp = $document['system-security-plan'];
        self::assertSame('#' . $profile['uuid'], $ssp['import-profile']['href']);
        self::assertSame('Fictitious entity', $ssp['system-characteristics']['system-name']);
        $requirements = $ssp['control-implementation']['implemented-requirements'];
        $states = array_map(
            static fn (array $r): string => $r['by-components'][0]['implementation-status']['state'],
            $requirements
        );
        self::assertSame(['implemented', 'partial', 'not-applicable', 'planned'], $states);
        self::assertSame('a.7.4', $requirements[2]['control-id']);
        self::assertSame('Out of scope.', $requirements[2]['by-components'][0]['implementation-status']['remarks']);
        $props = array_column($requirements[2]['props'], 'value', 'name');
        self::assertSame('no', $props['applicability']);
        self::assertSame('a.5.2', $props['compensating-control']);
        self::assertSame(OscalBuilder::NS, $requirements[2]['props'][0]['ns']);
        self::assertSame(
            $ssp['system-implementation']['components'][0]['uuid'],
            $requirements[0]['by-components'][0]['component-uuid']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function test(string $code, string $date, string $result, string $method = 'technical'): array
    {
        return [
            'code'                => $code,
            'title'               => 'Title ' . $code,
            'date'                => (string) OscalBuilder::fromDate($date),
            'method'              => $method,
            'result'              => $result,
            'review_status'       => '',
            'description'         => '',
            'observation_title'   => $code . ' ' . $date,
            'finding_title'       => $code,
            'finding_description' => 'Result: ' . $result,
            'expires'             => OscalBuilder::fromDate('2027-01-01'),
        ];
    }

    public function testAssessmentResultsFromEffectivenessTests(): void
    {
        $plan = self::resource('Test plan');
        $result = ['title' => 'Tests', 'description' => 'Effectiveness tests.', 'start' => '2026-12-08T09:30:00Z',
            'empty' => 'No test.'];
        $document = OscalBuilder::assessmentResults(self::metadata(), $result, [
            self::test('A.8.13', '2026-01-10', 'ineffective', 'sampling'),
            self::test('A.5.15', '2026-03-02', 'partial', 'interview'),
            self::test('A.8.13', '2026-06-20', 'effective'),
        ], $plan);
        self::assertValid('assessment-results', $document);

        $node = $document['assessment-results']['results'][0];
        self::assertSame('2026-01-10T00:00:00Z', $node['start']);
        self::assertSame('2026-06-20T00:00:00Z', $node['end']);
        self::assertSame(['EXAMINE'], $node['observations'][0]['methods']);
        self::assertSame(['INTERVIEW'], $node['observations'][1]['methods']);
        self::assertSame(
            [['control-id' => 'a.8.13'], ['control-id' => 'a.5.15']],
            $node['reviewed-controls']['control-selections'][0]['include-controls']
        );
        // Le constat de A.8.13 suit son dernier test (efficace) et cite ses deux observations.
        self::assertSame('a.8.13_obj', $node['findings'][0]['target']['target-id']);
        self::assertSame(['state' => 'satisfied', 'reason' => 'pass'], $node['findings'][0]['target']['status']);
        self::assertCount(2, $node['findings'][0]['related-observations']);
        self::assertSame('not-satisfied', $node['findings'][1]['target']['status']['state']);
        self::assertSame('#' . $plan['uuid'], $document['assessment-results']['import-ap']['href']);

        $empty = OscalBuilder::assessmentResults(self::metadata(), $result, [], $plan);
        self::assertValid('assessment-results', $empty);
        self::assertArrayNotHasKey('findings', $empty['assessment-results']['results'][0]);
        self::assertArrayHasKey(
            'include-all',
            $empty['assessment-results']['results'][0]['reviewed-controls']['control-selections'][0]
        );
    }

    public function testInvalidDocumentsAreRejectedBySchema(): void
    {
        // Le validateur refuse vraiment : jeton, UUID et date invalides.
        $document = OscalBuilder::catalog(self::metadata(), [
            ['key' => OscalBuilder::ANNEX_A, 'title' => 'ISO', 'controls' => [['code' => 'A.5.1', 'title' => 'One']]],
        ]);
        $document['catalog']['groups'][0]['controls'][0]['id'] = 'not a token';
        $document['catalog']['uuid'] = '00000000-0000-1000-8000-000000000000';
        $document['catalog']['metadata']['last-modified'] = '2026-12-08';
        self::assertNotSame([], OscalSchema::errors('catalog', OscalBuilder::encode($document)));
    }

    public function testEncodingEscapesMarkup(): void
    {
        $json = OscalBuilder::encode(['a' => '<script>é</script>']);
        self::assertStringNotContainsString('<', $json);
        self::assertStringContainsString('é', $json);
        self::assertSame('oscal-catalog-2026-12-08.json', OscalBuilder::filename('catalog', '2026-12-08'));
    }
}
