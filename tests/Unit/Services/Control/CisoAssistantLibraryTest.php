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

namespace GlpiPlugin\Grcmanager\Tests\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\CisoAssistantLibrary;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1811 : import d'une bibliothèque CISO Assistant (YAML) en référentiel personnalisé et de ses
 * tables de correspondance. Bibliothèques fictives écrites au format publié (tests/fixtures).
 */
final class CisoAssistantLibraryTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../fixtures/ciso-assistant/';

    /** @return list<string> */
    private static function annexA(): array
    {
        return array_keys(ControlCatalogDefaults::CONTROLS);
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . $name);
    }

    /** Bibliothèque minimale : en-tête puis nœuds donnés en YAML (indentés de 6 espaces). */
    private static function library(string $nodes, string $header = ''): string
    {
        return "urn: urn:example:risk:library:test\nlocale: en\nref_id: TEST\nname: Test\n"
            . "copyright: Test data\nversion: 1\n" . $header
            . "objects:\n  framework:\n    urn: urn:example:risk:framework:test\n    ref_id: TEST\n"
            . "    name: Test\n    requirement_nodes:\n" . $nodes;
    }

    public function testRecognisesALibraryFromItsContent(): void
    {
        $this->assertTrue(CisoAssistantLibrary::looksLikeLibrary(self::fixture('fictive-framework.yaml')));
        $this->assertTrue(CisoAssistantLibrary::looksLikeLibrary(self::fixture('fictive-mapping-iso27001.yaml')));
        // Un catalogue OSCAL en YAML ou un CSV ne sont pas des bibliothèques.
        $this->assertFalse(CisoAssistantLibrary::looksLikeLibrary("catalog:\n  uuid: x\n  metadata:\n    title: T\n"));
        $this->assertFalse(CisoAssistantLibrary::looksLikeLibrary("code;title\nA-1;Test\n"));
    }

    public function testImportsAssessableNodesWithThemeAndSourceIdentifier(): void
    {
        $parsed = CisoAssistantLibrary::parseFramework(self::fixture('fictive-framework.yaml'), self::annexA());

        $this->assertSame([], $parsed['errors']);
        $this->assertSame('Fictive framework', $parsed['title']);
        // Version : date de publication de la bibliothèque, pas son numéro de révision.
        $this->assertSame('2026-11-30', $parsed['version']);
        $this->assertSame('urn:example:risk:framework:fictive', $parsed['framework_urn']);
        $this->assertSame(2, $parsed['sections']);
        $this->assertSame(['GOV.1', 'GOV.1.a', 'ops-1'], array_column($parsed['rows'], 'code'));

        $policy = $parsed['rows'][0];
        $this->assertSame('GOV Governance', $policy['theme']);
        $this->assertSame('Zeta fictive alpha', $policy['title']);
        $this->assertSame("A security policy is approved.\n\nReview it every year.", $policy['description']);
        $this->assertSame('urn:example:risk:req_node:fictive:gov-1', $policy['oscal_id']);
        $this->assertSame([], $policy['annex_a']);
        // Nœud évaluable sous un autre nœud évaluable : thème de la section la plus proche.
        $this->assertSame('GOV Governance', $parsed['rows'][1]['theme']);
        // Sans ref_id, le code est la fin de l'urn.
        $this->assertSame('OPS Operations', $parsed['rows'][2]['theme']);

        // Les lignes passent telles quelles dans la synchronisation de l'import CSV.
        $plan = CustomFrameworkSync::plan([], $parsed['rows']);
        $this->assertSame(3, CustomFrameworkSync::summary($plan)[CustomFrameworkSync::CREATE]);
    }

    public function testReportsLicenceAndSkippedObjects(): void
    {
        $parsed = CisoAssistantLibrary::parseFramework(self::fixture('fictive-framework.yaml'), self::annexA());

        $this->assertSame('Fictive Org, licence CC BY 4.0 (test data)', $parsed['library']['copyright']);
        $this->assertSame('Fictive Org', $parsed['library']['provider']);
        $this->assertSame('example', $parsed['library']['packager']);
        $this->assertSame('2026-11-30', $parsed['library']['publication_date']);
        $this->assertSame([
            CisoAssistantLibrary::SKIPPED_REFERENCE_CONTROLS    => 1,
            CisoAssistantLibrary::SKIPPED_THREATS               => 2,
            CisoAssistantLibrary::SKIPPED_IMPLEMENTATION_GROUPS => 1,
            CisoAssistantLibrary::SKIPPED_QUESTIONS             => 1,
        ], $parsed['skipped']);
    }

    public function testUsesTheTranslationOfTheUserLanguage(): void
    {
        $parsed = CisoAssistantLibrary::parseFramework(self::fixture('fictive-framework.yaml'), self::annexA(), 'fr');

        $this->assertSame('Référentiel de sécurité fictif', $parsed['library']['name']);
        $this->assertSame('Politique fictive approuvée', $parsed['rows'][0]['title']);
        $this->assertSame('GOV Gouvernance', $parsed['rows'][0]['theme']);
        // Le copyright d'origine fait foi : jamais remplacé par une traduction.
        $this->assertSame('Fictive Org, licence CC BY 4.0 (test data)', $parsed['library']['copyright']);
        // Sans traduction : texte d'origine.
        $this->assertSame('Backups are tested', $parsed['rows'][2]['title']);
    }

    public function testAnnexALinksFromAMappingToIso27001(): void
    {
        $links = CisoAssistantLibrary::annexALinks(
            self::fixture('fictive-mapping-iso27001.yaml'),
            'urn:example:risk:framework:fictive',
            self::annexA()
        );

        $this->assertSame('', $links['error']);
        // Les clauses (5.2) et « not_related » ne donnent aucun lien ; l'aller et le retour se confondent.
        $this->assertSame([
            'urn:example:risk:req_node:fictive:gov-1' => ['A.5.1'],
            'urn:example:risk:req_node:fictive:ops-1' => ['A.8.13'],
        ], $links['links']);
        $this->assertSame(2, $links['pairs']);
        $this->assertSame('Fictive Org (test data)', $links['copyright']);

        $parsed = CisoAssistantLibrary::parseFramework(
            self::fixture('fictive-framework.yaml'),
            self::annexA(),
            '',
            $links['links']
        );
        $this->assertSame(['A.5.1'], $parsed['rows'][0]['annex_a']);
        $this->assertSame(['A.8.13'], $parsed['rows'][2]['annex_a']);

        $other = CisoAssistantLibrary::annexALinks(
            self::fixture('fictive-mapping-iso27001.yaml'),
            'urn:example:risk:framework:another',
            self::annexA()
        );
        $this->assertSame(CisoAssistantLibrary::ERROR_MAPPING_OTHER_FRAMEWORK, $other['error']);
    }

    public function testMappingBetweenTwoFrameworksOfThePlugin(): void
    {
        $aliases = [
            'urn:example:risk:req_node:fictive:gov-1' => 'GOV.1',
            'urn:example:risk:req_node:fictive:ops-1' => 'ops-1',
        ];
        $parsed = CisoAssistantLibrary::parseMapping(
            self::fixture('fictive-mapping-iso27001.yaml'),
            ['GOV.1', 'GOV.1.a', 'ops-1'],
            self::annexA(),
            $aliases
        );

        $this->assertSame('Fictive -> ISO/IEC 27001:2022', $parsed['set']);
        $this->assertFalse($parsed['reversed']);
        $this->assertSame([
            ['GOV.1', 'A.5.1', MappingRelationship::EQUIVALENT],
            ['ops-1', 'A.8.13', MappingRelationship::SOURCE_IN_TARGET],
        ], array_map(static fn (array $row): array => [
            $row['source_code'], $row['target_code'], $row['relationship'],
        ], $parsed['rows']));
        // La clause 5.2 n'est pas la mesure A.5.2 : inconnue de l'Annexe A, refusée.
        $this->assertSame([
            [2, FrameworkMappingCsv::ERROR_UNKNOWN_TARGET, '5.2'],
            [4, CisoAssistantLibrary::ERROR_NOT_RELATED, ''],
        ], array_map(static fn (array $error): array => [
            $error['line'], $error['reason'], $error['detail'],
        ], $parsed['errors']));

        // Référentiels choisis dans l'autre sens : la table retour est retenue, relations lues de
        // la source choisie vers la cible.
        $reverse = CisoAssistantLibrary::parseMapping(
            self::fixture('fictive-mapping-iso27001.yaml'),
            self::annexA(),
            ['GOV.1', 'GOV.1.a', 'ops-1'],
            [],
            $aliases
        );
        $this->assertSame('ISO/IEC 27001:2022 -> Fictive', $reverse['set']);
        $this->assertSame(['A.8.13', 'ops-1', MappingRelationship::TARGET_IN_SOURCE], [
            $reverse['rows'][1]['source_code'], $reverse['rows'][1]['target_code'], $reverse['rows'][1]['relationship'],
        ]);
    }

    public function testMappingFileIsRefusedAsAFramework(): void
    {
        $parsed = CisoAssistantLibrary::parseFramework(self::fixture('fictive-mapping-iso27001.yaml'), self::annexA());

        $this->assertSame([], $parsed['rows']);
        $this->assertSame(CisoAssistantLibrary::ERROR_IS_MAPPING, $parsed['errors'][0]['reason']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function maliciousYaml(): iterable
    {
        yield 'objet PHP' => [self::library('')
            . "      - !php/object 'O:8:\"stdClass\":1:{s:1:\"a\";s:1:\"b\";}'\n"];
        yield 'constante PHP' => [self::library("      - urn: !php/const PHP_VERSION\n        assessable: true\n")];
        yield 'balise personnalisée' => [self::library("      - !custom\n        urn: urn:x\n")];
        yield 'énumération PHP' => [self::library("      - urn: !php/enum Foo::Bar\n")];
        yield 'YAML invalide' => ["urn: urn:example\nobjects:\n  framework: [unclosed\n"];
    }

    #[DataProvider('maliciousYaml')]
    public function testMaliciousYamlIsRefused(string $content): void
    {
        $parsed = CisoAssistantLibrary::parseFramework($content, self::annexA());

        $this->assertSame([], $parsed['rows']);
        $this->assertSame(CisoAssistantLibrary::ERROR_INVALID_YAML, $parsed['errors'][0]['reason']);
    }

    public function testAliasBombIsRefused(): void
    {
        // Alias imbriqués (« billion laughs ») : 10^7 valeurs une fois développés.
        $yaml = "urn: urn:example:risk:library:bomb\nobjects:\n  a0: &a0 [x, x, x, x, x, x, x, x, x, x]\n";
        for ($level = 1; $level <= 7; $level++) {
            $yaml .= "  a{$level}: &a{$level} [" . implode(', ', array_fill(0, 10, '*a' . ($level - 1))) . "]\n";
        }

        $parsed = CisoAssistantLibrary::parseFramework($yaml, self::annexA());

        // Refusé par la borne de symfony/yaml sur les alias, ou à défaut par celle du plugin.
        $this->assertSame([], $parsed['rows']);
        $this->assertContains(
            $parsed['errors'][0]['reason'],
            [CisoAssistantLibrary::ERROR_INVALID_YAML, CisoAssistantLibrary::ERROR_TOO_DEEP]
        );
    }

    public function testTooDeepDocumentIsRefused(): void
    {
        $yaml = "urn: urn:example:risk:library:deep\nobjects:\n  deep: " . str_repeat('[', 40)
            . str_repeat(']', 40) . "\n";

        $read = CisoAssistantLibrary::read($yaml);

        $this->assertSame(CisoAssistantLibrary::ERROR_TOO_DEEP, $read['error']);
    }

    public function testTooLargeFileIsRefusedBeforeParsing(): void
    {
        $yaml = self::library('') . '# ' . str_repeat('x', CisoAssistantLibrary::MAX_SIZE) . "\n";

        $parsed = CisoAssistantLibrary::parseFramework($yaml, self::annexA());

        $this->assertSame(CisoAssistantLibrary::ERROR_TOO_LARGE, $parsed['errors'][0]['reason']);
    }

    public function testTooManyNodesAndRequirementsAreBounded(): void
    {
        $node = static fn (int $i): string => "      - urn: urn:example:risk:req_node:test:n{$i}\n"
            . "        assessable: true\n        ref_id: R-{$i}\n        name: Requirement {$i}\n";

        $nodes = '';
        for ($i = 1; $i <= CustomFrameworkCsv::MAX_ROWS + 1; $i++) {
            $nodes .= $node($i);
        }
        $parsed = CisoAssistantLibrary::parseFramework(self::library($nodes), self::annexA());
        $this->assertCount(CustomFrameworkCsv::MAX_ROWS, $parsed['rows']);
        $this->assertSame(CustomFrameworkCsv::ERROR_TOO_MANY_ROWS, $parsed['errors'][0]['reason']);

        $nodes = str_repeat(
            "      - urn: urn:x\n        assessable: false\n",
            CisoAssistantLibrary::MAX_REQUIREMENT_NODES + 1
        );
        $parsed = CisoAssistantLibrary::parseFramework(self::library($nodes), self::annexA());
        $this->assertSame([], $parsed['rows']);
        $this->assertSame(CisoAssistantLibrary::ERROR_TOO_MANY_NODES, $parsed['errors'][0]['reason']);
    }

    public function testInvalidNodesAndDuplicateCodesAreRejected(): void
    {
        $nodes = "      - assessable: true\n        ref_id: NO-URN\n"
            . "      - urn: urn:example:risk:req_node:test:a\n        assessable: true\n        ref_id: A-1\n"
            . "      - urn: urn:example:risk:req_node:test:b\n        assessable: true\n        ref_id: a-1\n"
            . "      - urn: urn:example:risk:req_node:test:c\n        assessable: x\n        ref_id: "
            . str_repeat('L', CustomFrameworkCsv::MAX_CODE_LENGTH + 1) . "\n";

        $parsed = CisoAssistantLibrary::parseFramework(self::library($nodes), self::annexA());

        $this->assertSame(['A-1'], array_column($parsed['rows'], 'code'));
        $this->assertSame([
            CisoAssistantLibrary::ERROR_INVALID_NODE,
            CustomFrameworkCsv::ERROR_DUPLICATE_CODE,
            CustomFrameworkCsv::ERROR_CODE_TOO_LONG,
        ], array_column($parsed['errors'], 'reason'));
    }

    public function testDescriptionIdenticalToTheNameIsNotRepeated(): void
    {
        $nodes = "      - urn: urn:example:risk:req_node:test:d\n        assessable: true\n        ref_id: D-1\n"
            . "        name: Zeta fictive outcome\n        description: Zeta fictive outcome\n"
            . "        annotation: Zeta fictive example\n";

        $parsed = CisoAssistantLibrary::parseFramework(self::library($nodes), self::annexA());

        $this->assertSame('Zeta fictive example', $parsed['rows'][0]['description']);
    }

    public function testMarkupIsKeptAsTextNeverInterpreted(): void
    {
        // Le texte est gardé tel quel : l'échappement est fait par Twig à l'affichage.
        $nodes = "      - urn: urn:example:risk:req_node:test:x\n        assessable: true\n        ref_id: X-1\n"
            . "        name: \"<script>alert('xss')</script>\"\n";

        $parsed = CisoAssistantLibrary::parseFramework(
            self::library($nodes, "provider: \"<img src=x onerror=alert(1)>\"\n"),
            self::annexA()
        );

        $this->assertSame("<script>alert('xss')</script>", $parsed['rows'][0]['title']);
        $this->assertSame('<img src=x onerror=alert(1)>', $parsed['library']['provider']);
    }

    public function testNotALibrary(): void
    {
        $parsed = CisoAssistantLibrary::parseFramework("urn: not-an-urn\nobjects: {}\n", self::annexA());
        $this->assertSame(CisoAssistantLibrary::ERROR_NOT_LIBRARY, $parsed['errors'][0]['reason']);

        $parsed = CisoAssistantLibrary::parseFramework(
            "urn: urn:example:risk:library:x\nobjects:\n  threats:\n    - urn: urn:t\n",
            self::annexA()
        );
        $this->assertSame(CisoAssistantLibrary::ERROR_NO_FRAMEWORK, $parsed['errors'][0]['reason']);
    }
}
