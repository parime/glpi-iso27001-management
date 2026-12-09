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

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Issue #1432 : profil qui importe d'autres profils, envoyés ensemble et résolus jusqu'au catalogue
 * (spécification de résolution du NIST, https://pages.nist.gov/OSCAL/learn/concepts/processing/profile-resolution/).
 * Profil importé : exemple officiel basic_select_with_match_profile (usnistgov/oscal-content) ;
 * profils qui l'importent et catalogue : fictifs.
 */
final class OscalNestedProfileTest extends TestCase
{
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/oscal/' . $name);
    }

    /**
     * Exigences du catalogue fictif (mêmes identifiants que l'exemple officiel du NIST).
     *
     * @return list<array<string, mixed>>
     */
    private static function requirements(): array
    {
        $rows = OscalCatalogImport::parse(self::fixture('fictitious_catalog.json'), [])['rows'];
        $requirements = [];
        foreach (CustomFrameworkSync::plan([], $rows) as $index => $step) {
            $requirements[] = [
                'id'                => $index + 1,
                'code'              => (string) $step['code'],
                'title'             => 'Requirement ' . $step['code'],
                'oscal_id'          => (string) $step['fields']['oscal_id'],
                'oscal_parent'      => (string) $step['fields']['oscal_parent'],
                'oscal_params'      => (string) $step['fields']['oscal_params'],
                'status'            => '',
                'comment'           => '',
                'profile_selection' => '',
                'profile_values'    => '',
            ];
        }

        return $requirements;
    }

    /**
     * Profil JSON fictif qui importe $href.
     *
     * @param array<string, mixed>      $import
     * @param array<string, mixed>|null $extra
     */
    private static function profile(string $href, array $import = [], ?array $extra = null): string
    {
        $profile = [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('Fictitious profile importing ' . $href, '1', '2026-12-09T08:00:00Z'),
            'imports'  => [['href' => $href] + ($import !== [] ? $import : ['include-all' => new \stdClass()])],
        ];

        return OscalBuilder::encode(['profile' => $profile + ($extra ?? [])]);
    }

    /**
     * @param array<string, mixed> $resolved
     * @return array<string, string> code => sélection
     */
    private static function selections(array $resolved): array
    {
        return array_column(OscalProfileImport::plan(self::requirements(), $resolved)['steps'], 'selection', 'code');
    }

    /**
     * Profil YAML fictif qui importe l'exemple officiel (envoyé en JSON alors que le profil le cite en
     * XML : même ressource dans un autre format) : il ne choisit que parmi les mesures retenues par
     * le profil importé ; son réglage de paramètre complète celui du profil importé.
     */
    public function testProfileImportingAnOfficialProfile(): void
    {
        $outer = <<<'YAML'
            profile:
              uuid: 4f1b6c2d-8e3a-4b5c-9d6e-7f8091a2b3c4
              metadata:
                title: Fictitious tailored baseline
                last-modified: "2026-12-09T08:00:00Z"
                version: "1"
                oscal-version: 1.2.3
              imports:
                - href: https://example.org/profiles/basic_select_with_match_profile.xml
                  include-controls:
                    - with-ids:
                        - s1.1.1
                        - s1.1.2
              modify:
                set-parameters:
                  - param-id: s1.1.1-prm_2
                    values:
                      - 15 minutes
            YAML;
        $resolved = OscalProfileImport::resolve([
            [
                'name'    => 'basic_select_with_match_profile.json',
                'content' => self::fixture('basic_select_with_match_profile.json'),
            ],
            ['name' => 'tailored.yaml', 'content' => $outer],
        ]);

        self::assertSame([], $resolved['errors']);
        self::assertSame('Fictitious tailored baseline', $resolved['title']);
        self::assertSame(
            [
                ['href' => 'https://example.org/profiles/basic_select_with_match_profile.xml',
                    'file' => 'basic_select_with_match_profile.json', 'kind' => OscalProfileImport::SOURCE_PROFILE,
                    'level' => 0],
                ['href' => '../../catalog/xml/basic_catalog.xml', 'file' => '',
                    'kind' => OscalProfileImport::SOURCE_FRAMEWORK, 'level' => 1],
            ],
            $resolved['sources']
        );
        // Le profil importé retient s* sauf s*.2 : s1.1.2 n'est plus disponible pour le profil qui l'importe.
        self::assertSame(
            ['s1.1.1' => OscalProfileImport::SELECTED, 's1.1.2' => OscalProfileImport::EXCLUDED,
                's2.1.1' => OscalProfileImport::EXCLUDED, 's2.1.2' => OscalProfileImport::EXCLUDED],
            self::selections($resolved)
        );
        $plan = OscalProfileImport::plan(self::requirements(), $resolved);
        // s1.1.2 est dans le référentiel, mais le profil importé ne la retient pas.
        self::assertSame([], $plan['unknown_ids']);
        self::assertSame(['s1.1.2'], $plan['unavailable_ids']);
        // Libellé fixé par le profil importé, valeur par le profil qui l'importe.
        self::assertSame(
            ['label' => 'a duration (maximum 30 minutes)', 'value' => '15 minutes'],
            $resolved['parameters']['s1.1.1-prm_2']
        );
        // La modification de texte du profil importé est comptée.
        self::assertSame(1, $resolved['alters']);
    }

    /**
     * Import « #uuid » : ressource de l'annexe (back-matter), dont un lien désigne le fichier envoyé ;
     * un catalogue envoyé avec les profils reste le référentiel choisi.
     */
    public function testInternalReferenceToABackMatterResource(): void
    {
        $uuid = '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d';
        $outer = self::profile('#' . $uuid, [], ['back-matter' => ['resources' => [[
            'uuid'   => $uuid,
            'rlinks' => [['href' => 'https://example.org/oscal/inner_profile.xml']],
        ]]]]);
        $inner = self::profile('fictitious_catalog.json', ['include-controls' => [['with-ids' => ['s2.1.1']]]]);
        $resolved = OscalProfileImport::resolve([
            ['name' => 'outer.json', 'content' => $outer],
            ['name' => 'inner_profile.yaml', 'content' => self::jsonToYaml($inner)],
            ['name' => 'fictitious_catalog.xml', 'content' => self::fixture('fictitious_catalog.xml')],
        ]);

        self::assertSame([], $resolved['errors']);
        self::assertSame(
            [OscalProfileImport::SOURCE_PROFILE, OscalProfileImport::SOURCE_CATALOG],
            array_column($resolved['sources'], 'kind')
        );
        self::assertSame(['inner_profile.yaml', 'fictitious_catalog.xml'], array_column($resolved['sources'], 'file'));
        $selected = array_keys(array_filter(
            self::selections($resolved),
            static fn (string $selection): bool => $selection === OscalProfileImport::SELECTED
        ));
        self::assertSame(['s2.1.1'], $selected);
    }

    /**
     * Profil qui s'importe, directement ou par un autre : refusé (import circulaire).
     */
    public function testCircularImportsAreRefused(): void
    {
        $self = OscalProfileImport::resolve([['name' => 'self.json', 'content' => self::profile('self.json')]]);
        self::assertSame([OscalProfileImport::ERROR_PROFILE_LOOP], array_column($self['errors'], 'reason'));
        self::assertSame('self.json > self.json', $self['errors'][0]['detail']);

        $loop = OscalProfileImport::resolve([
            ['name' => 'c.json', 'content' => self::profile('a.json')],
            ['name' => 'a.json', 'content' => self::profile('b.json')],
            ['name' => 'b.json', 'content' => self::profile('a.json')],
        ]);
        self::assertSame([OscalProfileImport::ERROR_PROFILE_LOOP], array_column($loop['errors'], 'reason'));
        self::assertSame('c.json > a.json > b.json > a.json', $loop['errors'][0]['detail']);
        self::assertSame([], $loop['imports']);

        // Boucle sans profil de départ.
        $closed = OscalProfileImport::resolve([
            ['name' => 'a.json', 'content' => self::profile('b.json')],
            ['name' => 'b.json', 'content' => self::profile('a.json')],
        ]);
        self::assertSame([OscalProfileImport::ERROR_PROFILE_LOOP], array_column($closed['errors'], 'reason'));
    }

    public function testDepthIsLimited(): void
    {
        $files = [];
        for ($level = 0; $level <= OscalProfileImport::MAX_PROFILE_DEPTH; $level++) {
            $files[] = ['name' => 'p' . $level . '.json', 'content' => self::profile('p' . ($level + 1) . '.json')];
        }
        $resolved = OscalProfileImport::resolve(array_slice($files, 0, OscalProfileImport::MAX_FILES));
        self::assertSame([OscalProfileImport::ERROR_PROFILE_TOO_DEEP], array_column($resolved['errors'], 'reason'));

        // À la limite : accepté.
        $files = array_slice($files, 0, OscalProfileImport::MAX_PROFILE_DEPTH);
        self::assertSame([], OscalProfileImport::resolve($files)['errors']);
    }

    public function testOnlyOneProfileToApply(): void
    {
        $resolved = OscalProfileImport::resolve([
            ['name' => 'one.json', 'content' => self::profile('catalog.json')],
            ['name' => 'two.json', 'content' => self::profile('catalog.json')],
        ]);
        self::assertSame([OscalProfileImport::ERROR_SEVERAL_ROOTS], array_column($resolved['errors'], 'reason'));
        self::assertSame('one.json, two.json', $resolved['errors'][0]['detail']);
    }

    /**
     * Un seul profil : même lecture que parse(), avec ses imports ; un fichier illisible est nommé.
     */
    public function testSingleProfileAndUnreadableFile(): void
    {
        $json = self::fixture('basic_select_with_id_profile.json');
        $resolved = OscalProfileImport::resolve([['name' => 'p.json', 'content' => $json]]);
        $sources = $resolved['sources'];
        unset($resolved['sources']);
        self::assertSame(OscalProfileImport::parse($json), $resolved);
        self::assertSame([OscalProfileImport::SOURCE_FRAMEWORK], array_column($sources, 'kind'));

        $broken = OscalProfileImport::resolve([
            ['name' => 'p.json', 'content' => $json],
            ['name' => 'broken.xml', 'content' => '<profile'],
        ]);
        self::assertSame(['broken.xml'], array_column($broken['errors'], 'code'));
    }

    private static function jsonToYaml(string $json): string
    {
        // Même structure que le JSON (le YAML OSCAL est le JSON écrit autrement) ; objet vide « {} ».
        return Yaml::dump(
            json_decode($json, false, 64, JSON_THROW_ON_ERROR),
            20,
            2,
            Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE
        );
    }
}
