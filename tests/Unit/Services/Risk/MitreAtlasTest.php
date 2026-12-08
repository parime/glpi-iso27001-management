<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\AtlasAnnexA;
use GlpiPlugin\Grcmanager\Services\Risk\MitreAtlas;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #880 : catalogue MITRE ATLAS embarqué (resources/mitre-atlas.json) et correspondance
 * indicative avec l'Annexe A.
 */
final class MitreAtlasTest extends TestCase
{
    public function testEmbeddedFileCarriesItsVersionDateAndLicence(): void
    {
        self::assertMatchesRegularExpression('/^\d{4}\.\d{2}(\.\d+)?$/', MitreAtlas::version());
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', MitreAtlas::date());
        self::assertSame('MITRE ATLAS ' . MitreAtlas::version(), MitreAtlas::source());
        self::assertSame('https://github.com/mitre-atlas/atlas-data', MitreAtlas::sourceUrl());
        self::assertStringContainsString('Apache License, Version 2.0', MitreAtlas::notice());
        self::assertStringContainsString('MITRE', MitreAtlas::notice());
        self::assertFileExists(dirname(__DIR__, 4) . '/resources/mitre-atlas-LICENSE.txt');
    }

    public function testEveryLinkPointsToAnObjectOfTheFile(): void
    {
        $tactics = MitreAtlas::tactics();
        $techniques = MitreAtlas::techniques();
        self::assertGreaterThanOrEqual(14, count($tactics));
        self::assertGreaterThan(150, count($techniques));
        self::assertGreaterThan(30, count(MitreAtlas::mitigations()));
        foreach ($techniques as $id => $technique) {
            self::assertMatchesRegularExpression('/^AML\.T\d{4}(\.\d{3})?$/', $id);
            self::assertNotSame([], $technique['tactics'], $id);
            foreach ($technique['tactics'] as $tacticId) {
                self::assertArrayHasKey($tacticId, $tactics, $id);
            }
            if ($technique['parent'] !== '') {
                self::assertArrayHasKey($technique['parent'], $techniques, $id);
                self::assertStringStartsWith($technique['parent'] . '.', $id);
            }
        }
        foreach (MitreAtlas::mitigations() as $id => $mitigation) {
            self::assertMatchesRegularExpression('/^AML\.M\d{4}$/', $id);
            foreach ($mitigation['techniques'] as $link) {
                self::assertArrayHasKey($link['id'], $techniques, $id);
            }
        }
    }

    #[DataProvider('normalizeProvider')]
    public function testNormalize(string $input, ?string $expected): void
    {
        self::assertSame($expected, MitreAtlas::normalize($input));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function normalizeProvider(): array
    {
        return [
            'identifiant exact'          => ['AML.T0051', 'AML.T0051'],
            'sous-technique'             => ['AML.T0051.000', 'AML.T0051.000'],
            'minuscules'                 => ['aml.t0051.000', 'AML.T0051.000'],
            'sans prefixe'               => ['T0051', 'AML.T0051'],
            'valeur de la liste'         => ['AML.T0051|AML.TA0005', 'AML.T0051'],
            'nom exact'                  => ['LLM Prompt Injection', 'AML.T0051'],
            'nom complet'                => ['LLM Prompt Injection: Direct', 'AML.T0051.000'],
            'identifiant inconnu'        => ['AML.T9999', null],
            'technique ATT&CK refusee'   => ['T1566.001', null],
            'texte quelconque'           => ['un pirate', null],
            'vide'                       => ['', null],
        ];
    }

    public function testFullNameUrlAndChildren(): void
    {
        self::assertSame('LLM Prompt Injection: Direct', MitreAtlas::fullName('AML.T0051.000'));
        self::assertSame('https://atlas.mitre.org/techniques/AML.T0051.000', MitreAtlas::url('AML.T0051.000'));
        self::assertSame('https://atlas.mitre.org/tactics/AML.TA0005', MitreAtlas::url('AML.TA0005'));
        self::assertSame('https://atlas.mitre.org/mitigations/AML.M0020', MitreAtlas::url('AML.M0020'));
        self::assertContains('AML.T0051.000', MitreAtlas::children('AML.T0051'));
        self::assertSame('AML.T9999', MitreAtlas::fullName('AML.T9999'));
    }

    public function testMitigationsComeFromTheOfficialRelations(): void
    {
        $ids = array_column(MitreAtlas::mitigationsFor('AML.T0051'), 'id');
        self::assertContains('AML.M0020', $ids);
        foreach ($ids as $id) {
            self::assertContains('AML.T0051', array_column(MitreAtlas::mitigations()[$id]['techniques'], 'id'));
        }
        self::assertSame([], MitreAtlas::mitigationsFor('AML.T9999'));
    }

    public function testDropdownGroupsTechniquesByTactic(): void
    {
        $options = MitreAtlas::dropdownOptions();
        self::assertCount(count(MitreAtlas::tactics()), $options);
        $all = array_merge(...array_values($options));
        self::assertArrayHasKey('AML.T0051|AML.TA0005', $all);
        self::assertSame('AML.T0051 - LLM Prompt Injection', $all['AML.T0051|AML.TA0005']);
    }

    public function testAnnexAMappingIsJustifiedAndPointsToExistingObjects(): void
    {
        $mitigations = MitreAtlas::mitigations();
        foreach (AtlasAnnexA::MAPPING as $id => $mapping) {
            self::assertArrayHasKey($id, $mitigations, "mesure ATLAS $id absente du fichier officiel");
            self::assertNotSame([], $mapping['controls'], $id);
            foreach ($mapping['controls'] as $code) {
                self::assertArrayHasKey($code, ControlCatalogDefaults::CONTROLS, "$id : $code");
            }
            self::assertNotSame('', $mapping['fr'], $id);
            self::assertNotSame('', $mapping['en'], $id);
        }
        self::assertSame(['A.5.7'], AtlasAnnexA::controls('AML.M0042'));
        self::assertSame([], AtlasAnnexA::controls('AML.M9999'));
        self::assertSame(
            ['A.5.7', 'A.8.8', 'A.8.16', 'A.8.29'],
            AtlasAnnexA::controlsFor(['AML.M0042', 'AML.M0035', 'AML.M0039'])
        );
    }

    public function testCatalogIsAnOptionalFrameworkDisabledByDefault(): void
    {
        self::assertContains(FrameworkSelection::MITRE_ATLAS, FrameworkSelection::OPTIONAL);
        self::assertSame('MITRE ATLAS', FrameworkSelection::FRAMEWORKS[FrameworkSelection::MITRE_ATLAS]);
    }

    public function testUnreadableFileGivesAnEmptyCatalog(): void
    {
        MitreAtlas::useFile('/nonexistent/atlas.json');
        try {
            self::assertSame([], MitreAtlas::techniques());
            self::assertSame('', MitreAtlas::notice());
            self::assertNull(MitreAtlas::normalize('AML.T0051'));
        } finally {
            MitreAtlas::useFile(null);
        }
    }
}
