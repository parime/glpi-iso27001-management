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

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1369 : import d'un catalogue OSCAL 1.2.3 en référentiel personnalisé. Données fictives.
 */
final class OscalCatalogImportTest extends TestCase
{
    /** @return list<string> */
    private static function annexA(): array
    {
        return array_keys(ControlCatalogDefaults::CONTROLS);
    }

    /**
     * Catalogue minimal valide, mesures données telles quelles.
     *
     * @param list<array<string, mixed>> $controls
     * @param list<array<string, mixed>> $groups
     */
    private static function catalog(array $controls = [], array $groups = []): string
    {
        $catalog = [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('Fictitious catalog', '3.1', '2026-12-08T09:30:00Z'),
        ];
        if ($controls !== []) {
            $catalog['controls'] = $controls;
        }
        if ($groups !== []) {
            $catalog['groups'] = $groups;
        }

        return OscalBuilder::encode(['catalog' => $catalog]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function control(string $id, string $title, array $extra = []): array
    {
        return ['id' => $id, 'title' => $title] + $extra;
    }

    /**
     * @param list<array{reason: string}> $errors
     * @return list<string>
     */
    private static function reasons(array $errors): array
    {
        return array_column($errors, 'reason');
    }

    public function testExportedCatalogIsImportedBack(): void
    {
        $document = OscalBuilder::catalog(
            OscalBuilder::metadata('Fictitious Zeta catalogue', '2026', '2026-12-08T09:30:00Z'),
            [
                ['key' => OscalBuilder::ANNEX_A, 'title' => 'ISO/IEC 27001:2022', 'controls' => [
                    ['code' => 'A.5.1', 'title' => 'Policies'],
                    ['code' => 'A.8.5', 'title' => 'Authentication'],
                ]],
                ['key' => 'grp', 'title' => 'Group', 'groups' => [
                    ['key' => 'gov', 'title' => 'Governance', 'controls' => [
                        ['code' => 'GRP-01', 'title' => 'Security policy', 'annex_a' => ['A.5.1']],
                        ['code' => 'GRP-02', 'title' => 'Strong authentication', 'annex_a' => ['A.5.1', 'A.8.5']],
                    ]],
                ]],
            ]
        );
        $parsed = OscalCatalogImport::parse(OscalBuilder::encode($document), self::annexA());

        self::assertSame([], $parsed['errors']);
        self::assertSame('Fictitious Zeta catalogue', $parsed['title']);
        self::assertSame('2026', $parsed['version']);
        $byCode = array_column($parsed['rows'], null, 'code');
        self::assertSame(['A.5.1', 'A.8.5', 'GRP-01', 'GRP-02'], array_keys($byCode));
        self::assertSame('Governance', $byCode['GRP-02']['theme']);
        self::assertSame('Strong authentication', $byCode['GRP-02']['title']);
        self::assertSame(['A.5.1', 'A.8.5'], $byCode['GRP-02']['annex_a']);
        self::assertSame(['A.5.1'], $byCode['GRP-01']['annex_a']);
    }

    public function testGroupsStatementsAndEnhancements(): void
    {
        // Le schéma officiel admet dans un groupe soit des sous-groupes, soit des mesures.
        $json = self::catalog([], [[
            'id'     => 'ac-family',
            'title'  => 'Family',
            'groups' => [
                [
                    'id'       => 'ac',
                    'title'    => 'Zeta family one',
                    'controls' => [self::control('ac-1', 'Policy and procedures', [
                        'parts'    => [
                            ['id' => 'ac-1_smt', 'name' => 'statement', 'prose' => 'Develop a policy:', 'parts' => [
                                ['id' => 'ac-1_smt.a', 'name' => 'item', 'prose' => 'for the organisation.'],
                            ]],
                            ['id' => 'ac-1_gdn', 'name' => 'guidance', 'prose' => 'Not imported.'],
                        ],
                        'controls' => [self::control('ac-1.1', 'Enhancement')],
                    ])],
                ],
                [
                    'id'       => 'ac-sub',
                    'title'    => 'Zeta family two',
                    'controls' => [self::control('ac-17', 'Remote access', [
                        'props' => [['name' => 'label', 'value' => 'AC-17']],
                    ])],
                ],
            ],
        ]]);
        $parsed = OscalCatalogImport::parse($json, self::annexA());

        self::assertSame([], $parsed['errors']);
        $byCode = array_column($parsed['rows'], null, 'code');
        self::assertSame(['ac-1', 'ac-1.1', 'AC-17'], array_keys($byCode));
        self::assertSame("Develop a policy:\n\nfor the organisation.", $byCode['ac-1']['description']);
        self::assertSame('Zeta family one', $byCode['ac-1.1']['theme']);
        self::assertSame('Zeta family two', $byCode['AC-17']['theme']);
        self::assertSame([1, 2, 3], array_column($parsed['rows'], 'line'));
    }

    public function testLabelIsReadOnlyFromTheNistNamespace(): void
    {
        // Issue #1498 : l'espace de noms est un identifiant comparé tel quel, jamais appelé.
        $json = self::catalog([
            self::control('x-1', 'No namespace', ['props' => [['name' => 'label', 'value' => 'X-1']]]),
            self::control('x-2', 'NIST namespace', ['props' => [
                ['name' => 'label', 'ns' => 'http://csrc.nist.gov/ns/oscal', 'value' => 'X-2'],
            ]]),
            self::control('x-3', 'Other namespace', ['props' => [
                ['name' => 'label', 'ns' => 'https://example.org/ns/custom', 'value' => 'CUSTOM-3'],
            ]]),
        ]);
        $parsed = OscalCatalogImport::parse($json, self::annexA());

        self::assertSame([], $parsed['errors']);
        self::assertSame(['X-1', 'X-2', 'x-3'], array_column($parsed['rows'], 'code'));
    }

    public function testContentIsKeptAsPlainText(): void
    {
        $canary = '<script>alert(1)</script>';
        $parsed = OscalCatalogImport::parse(
            self::catalog([self::control('x-1', $canary . ' title')]),
            self::annexA()
        );

        // Texte brut : rien n'est interprété ici, l'échappement se fait à l'affichage.
        self::assertSame($canary . ' title', $parsed['rows'][0]['title']);
    }

    public function testInvalidDocumentGivesNoRow(): void
    {
        $document = json_decode(self::catalog([self::control('x-1', 'One')]), true);
        unset($document['catalog']['uuid']);
        $parsed = OscalCatalogImport::parse((string) json_encode($document), self::annexA());

        self::assertSame([], $parsed['rows']);
        self::assertNotSame([], $parsed['errors']);
        self::assertSame([OscalCatalogImport::ERROR_SCHEMA], array_unique(self::reasons($parsed['errors'])));
    }

    public function testInvalidIdentifierIsRefusedBySchema(): void
    {
        $parsed = OscalCatalogImport::parse(self::catalog([self::control('1 bad id', 'One')]), self::annexA());

        self::assertSame([], $parsed['rows']);
        self::assertContains(OscalCatalogImport::ERROR_SCHEMA, self::reasons($parsed['errors']));
    }

    public function testNotJsonAndNotCatalog(): void
    {
        self::assertSame(
            [OscalCatalogImport::ERROR_INVALID_JSON],
            self::reasons(OscalCatalogImport::parse('{"catalog": ', self::annexA())['errors'])
        );
        // Issue #1382 : un profil est reconnu, pour orienter vers l'application d'un profil.
        self::assertSame(
            [OscalCatalogImport::ERROR_IS_PROFILE],
            self::reasons(OscalCatalogImport::parse('{"profile": {}}', self::annexA())['errors'])
        );
        self::assertSame(
            [OscalCatalogImport::ERROR_NOT_CATALOG],
            self::reasons(OscalCatalogImport::parse('{"mapping-collection": {}}', self::annexA())['errors'])
        );
        self::assertSame(
            [OscalCatalogImport::ERROR_NOT_CATALOG],
            self::reasons(OscalCatalogImport::parse('[1, 2]', self::annexA())['errors'])
        );
    }

    public function testJsonDepthIsBounded(): void
    {
        $deep = '{"catalog": ' . str_repeat('[', 200) . str_repeat(']', 200) . '}';

        self::assertSame(
            [OscalCatalogImport::ERROR_TOO_DEEP],
            self::reasons(OscalCatalogImport::parse($deep, self::annexA())['errors'])
        );
    }

    public function testGroupNestingIsBounded(): void
    {
        $group = ['id' => 'g0', 'title' => 'Level 0', 'controls' => [self::control('c-0', 'Zero')]];
        for ($level = 1; $level <= OscalCatalogImport::MAX_NESTING + 2; $level++) {
            $group = ['id' => 'g' . $level, 'title' => 'Level ' . $level, 'groups' => [$group]];
        }
        $parsed = OscalCatalogImport::parse(self::catalog([], [$group]), self::annexA());

        self::assertSame([], $parsed['rows']);
        self::assertSame([OscalCatalogImport::ERROR_TOO_DEEP], self::reasons($parsed['errors']));
    }

    public function testDuplicateAndTooLongCodesAreRejected(): void
    {
        $label = static fn (string $value): array => ['props' => [['name' => 'label', 'value' => $value]]];
        $parsed = OscalCatalogImport::parse(self::catalog([
            self::control('a-1', 'First', $label('REQ-1')),
            self::control('a-2', 'Second', $label('req-1')),
            self::control('a-3', 'Third', $label(str_repeat('X', CustomFrameworkCsv::MAX_CODE_LENGTH + 1))),
        ]), self::annexA());

        self::assertSame(['REQ-1'], array_column($parsed['rows'], 'code'));
        self::assertSame(
            [CustomFrameworkCsv::ERROR_DUPLICATE_CODE, CustomFrameworkCsv::ERROR_CODE_TOO_LONG],
            self::reasons($parsed['errors'])
        );
        self::assertSame('1', $parsed['errors'][0]['detail']);
    }

    public function testNumberOfControlsIsBounded(): void
    {
        $controls = [];
        for ($i = 1; $i <= CustomFrameworkCsv::MAX_ROWS + 5; $i++) {
            $controls[] = self::control('c-' . $i, 'Control ' . $i);
        }
        $parsed = OscalCatalogImport::parse(self::catalog($controls), self::annexA());

        self::assertCount(CustomFrameworkCsv::MAX_ROWS, $parsed['rows']);
        self::assertSame([CustomFrameworkCsv::ERROR_TOO_MANY_ROWS], self::reasons($parsed['errors']));
    }

    public function testReimportChangesNothing(): void
    {
        $json = self::catalog([
            self::control('a-1', 'First', ['links' => [['href' => '#a.5.1', 'rel' => 'related']]]),
            self::control('a-2', 'Second'),
        ]);
        $rows = OscalCatalogImport::parse($json, self::annexA())['rows'];
        $existing = [];
        foreach (CustomFrameworkSync::plan([], $rows) as $index => $step) {
            $existing[$index + 1] = $step['fields'] + ['is_removed' => 0];
        }
        $plan = CustomFrameworkSync::plan($existing, OscalCatalogImport::parse($json, self::annexA())['rows']);

        self::assertSame(['A.5.1'], $rows[0]['annex_a']);
        self::assertSame(
            [CustomFrameworkSync::UNCHANGED, CustomFrameworkSync::UNCHANGED],
            array_column($plan, 'action')
        );
    }

    public function testInsertedParametersAreReplaced(): void
    {
        $insert = '{{ insert: param, a-1_prm }}';
        $parsed = OscalCatalogImport::parse(self::catalog([], [[
            'id'       => 'grp',
            'title'    => 'Every ' . $insert,
            'controls' => [self::control('a-1', 'Review ' . $insert, [
                'params' => [['id' => 'a-1_prm', 'label' => 'period']],
                'parts'  => [['name' => 'statement', 'prose' => 'Review it ' . $insert . '.']],
            ])],
        ]]), self::annexA());

        self::assertSame([], $parsed['errors']);
        self::assertSame('Every [period]', $parsed['rows'][0]['theme']);
        self::assertSame('Review [period]', $parsed['rows'][0]['title']);
        self::assertSame('Review it [period].', $parsed['rows'][0]['description']);
        // Identifiants gardés pour appliquer ensuite un profil (issue #1382).
        self::assertSame('{"a-1_prm":"period"}', $parsed['rows'][0]['oscal_params']);
    }

    /** Un catalogue sans insertion donne exactement les mêmes lignes qu'avant l'issue #1873. */
    public function testCatalogWithoutInsertionKeepsItsRows(): void
    {
        $content = (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/oscal/fictitious_catalog.json');
        $expected = [];
        foreach (['s1.1.1', 's1.1.2', 's2.1.1', 's2.1.2'] as $index => $id) {
            $expected[] = [
                'line'         => $index + 1,
                'code'         => $id,
                'theme'        => 'Fictitious group ' . substr($id, 0, 4),
                'title'        => 'Fictitious control ' . $id,
                'description'  => 'Fictitious statement of control ' . $id . '.',
                'annex_a'      => [],
                'oscal_id'     => $id,
                'oscal_parent' => '',
                'oscal_params' => $id !== 's1.1.1' ? '' : '{"s1.1.1-prm1":"fictitious parameter s1.1.1-prm1",'
                    . '"s1.1.1-prm_2":"fictitious parameter s1.1.1-prm_2"}',
            ];
        }

        self::assertSame($expected, OscalCatalogImport::parse($content, self::annexA())['rows']);
    }

    public function testCatalogLargerThanTheCsvLimitIsRead(): void
    {
        $controls = [];
        for ($i = 1; $i <= 300; $i++) {
            $controls[] = self::control('c-' . $i, 'Control ' . $i, ['parts' => [
                ['name' => 'guidance', 'prose' => str_repeat('Fictitious text. ', 600)],
            ]]);
        }
        $json = self::catalog($controls);

        self::assertGreaterThan(2 * 1024 * 1024, strlen($json));
        $parsed = OscalCatalogImport::parse($json, self::annexA());
        self::assertSame([], $parsed['errors']);
        self::assertCount(300, $parsed['rows']);
    }

    public function testSizeAndNumberOfElementsAreBounded(): void
    {
        $tooLarge = [OscalDocumentReader::ERROR_TOO_LARGE];
        $json = '{"catalog": "' . str_repeat('x', OscalDocumentReader::MAX_SIZE) . '"}';
        self::assertSame($tooLarge, self::reasons(OscalCatalogImport::parse($json, [])['errors']));
        $yaml = "catalog:\n  x: " . str_repeat('x', OscalDocumentReader::MAX_YAML_SIZE);
        self::assertSame($tooLarge, self::reasons(OscalCatalogImport::parse($yaml, [])['errors']));
        // Peu d'octets, mais trop d'objets à garder en mémoire.
        $many = '{"catalog": [' . str_repeat('[],', OscalDocumentReader::MAX_NODES) . '[]]}';
        self::assertSame($tooLarge, self::reasons(OscalCatalogImport::parse($many, [])['errors']));
    }

    public function testLooksLikeJson(): void
    {
        self::assertTrue(OscalCatalogImport::looksLikeJson("\xEF\xBB\xBF  {\"catalog\": {}}"));
        self::assertFalse(OscalCatalogImport::looksLikeJson("code;title\nA;B"));
    }
}
