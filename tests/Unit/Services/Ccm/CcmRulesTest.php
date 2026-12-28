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

namespace GlpiPlugin\Grcmanager\Tests\Services\Ccm;

use GlpiPlugin\Grcmanager\Services\Ccm\CcmRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1875 : règles des réponses CCM / CAIQ. Catalogue fictif : même structure que le fichier officiel,
 * numéros et textes inventés (la licence de la CSA interdit de reprendre les siens).
 */
final class CcmRulesTest extends TestCase
{
    private const TODAY = '2026-03-01';

    /** @return array<string, mixed> */
    private static function control(string $id, string $label, string $prose, array $extra = []): array
    {
        return [
            'id'    => $id,
            'title' => 'Titre fictif ' . $label,
            'props' => [['name' => 'label', 'value' => $label]],
            'parts' => [
                ['id' => $id . '_stm', 'name' => 'statement', 'prose' => $prose],
                ['id' => $id . '_gdn', 'name' => 'guidance', 'prose' => 'Conseil fictif, non lu.'],
            ],
        ] + $extra;
    }

    /** @return list<array<string, mixed>> exigences telles que l'import OSCAL les donne */
    private static function requirements(): array
    {
        $catalog = OscalBuilder::encode(['catalog' => [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('Catalogue fictif', '9.9', '2026-01-08T09:30:00Z'),
            'groups'   => [
                ['id' => 'Z_Z', 'title' => 'Domaine fictif Z', 'controls' => [
                    self::control('Z_Z-01', 'Z&Z-01', 'Exigence fictive 1', ['controls' => [
                        self::control('Z_Z-01.1', 'Z&Z-01.1', 'Question fictive 1.1 ?'),
                        self::control('Z_Z-01.2', 'Z&Z-01.2', 'Question fictive 1.2 ?'),
                    ]]),
                    self::control('Z_Z-02', 'Z&Z-02', 'Exigence fictive 2'),
                ]],
                ['id' => 'YYY', 'title' => 'Domaine fictif Y', 'controls' => [
                    self::control('YYY-01', 'YYY-01', 'Exigence fictive 3', ['controls' => [
                        self::control('YYY-01.1', 'YYY-01.1', 'Question fictive 3.1 ?'),
                    ]]),
                ]],
            ],
        ]]);
        $parsed = OscalCatalogImport::parse($catalog, []);
        self::assertSame([], $parsed['errors']);

        return $parsed['rows'];
    }

    public function testQuestionsAreReadFromTheImportedCatalog(): void
    {
        $requirements = self::requirements();
        $items = CcmRules::items($requirements);

        $this->assertSame(['Z&Z-01.1', 'Z&Z-01.2', 'Z&Z-02', 'YYY-01.1'], array_keys($items));
        $this->assertSame([
            'code' => 'Z&Z-01.2', 'question' => 'Question fictive 1.2 ?', 'control' => 'Z&Z-01',
            'title' => 'Titre fictif Z&Z-01', 'domain' => 'Z&Z', 'domain_title' => 'Domaine fictif Z',
            'specification' => 'Exigence fictive 1',
        ], $items['Z&Z-01.2']);
        $this->assertSame('', $items['Z&Z-02']['question'], 'Contrôle sans question : lui-même.');
        $this->assertTrue(CcmRules::isCcm($requirements));

        // Une question retirée par une nouvelle version du fichier n'est plus posée.
        $requirements[1]['is_removed'] = 1;
        $this->assertArrayNotHasKey('Z&Z-01.1', CcmRules::items($requirements));
    }

    public function testAnotherFrameworkIsNotTakenForTheCcm(): void
    {
        $this->assertFalse(CcmRules::isCcm([]));
        $flat = [['code' => 'SEC-01', 'theme' => 'Thème', 'title' => 'Titre']];
        $this->assertFalse(CcmRules::isCcm($flat), 'Aucune question.');
        $enhanced = [
            ['code' => 'AC-02', 'theme' => 'Thème', 'title' => 'Titre', 'oscal_id' => 'ac-2', 'oscal_parent' => ''],
            ['code' => 'AC-02(01)', 'theme' => 'Thème', 'title' => 'Titre', 'oscal_id' => 'ac-2.1',
                'oscal_parent' => 'ac-2'],
        ];
        $this->assertFalse(CcmRules::isCcm($enhanced), 'Mesure renforcée, pas une question.');
        $unnumbered = self::requirements();
        $unnumbered[0]['code'] = 'Politique';
        $this->assertFalse(CcmRules::isCcm($unnumbered));
    }

    public function testNoCatalogIsShippedWithThePlugin(): void
    {
        $this->assertContains(FrameworkSelection::CSA_CCM, FrameworkSelection::OPTIONAL);
        $this->assertNull(FrameworkCodes::codes(FrameworkSelection::CSA_CCM));
        $this->assertSame([], glob(dirname(__DIR__, 4) . '/resources/*{ccm,caiq,CCM,CAIQ}*', GLOB_BRACE));
    }

    public function testInputIsCleaned(): void
    {
        $this->assertSame(
            ['answer' => '', 'ownership' => '', 'comment' => ''],
            CcmRules::clean(['answer' => 'verified', 'ownership' => ['customer'], 'comment' => ['x']], [])
        );
        $this->assertSame(
            ['answer' => 'yes', 'ownership' => 'shared_customer', 'implementation' => 'Texte'],
            CcmRules::clean(
                ['answer' => 'yes', 'ownership' => 'shared_customer', 'implementation' => " Texte\x00 "],
                []
            )
        );
        // Sans objet : pas de responsable, même si l'un des deux champs seulement est envoyé.
        $this->assertSame('', CcmRules::clean(['ownership' => 'provider'], ['answer' => 'na'])['ownership']);
        $this->assertSame('', CcmRules::clean(['answer' => 'na'], ['ownership' => 'provider'])['ownership']);

        $this->assertTrue(CcmRules::needsReason(['answer' => 'na', 'implementation' => ' ']));
        $this->assertFalse(CcmRules::needsReason(['answer' => 'na', 'implementation' => 'Raison']));
        $this->assertFalse(CcmRules::needsReason(['answer' => 'no']));
    }

    public function testTableOnlyWritesWhatThePersonChanged(): void
    {
        $shown = ['answer' => '', 'ownership' => ''];
        $stored = ['answer' => 'yes', 'ownership' => ''];
        $this->assertSame([], CcmRules::changes($shown, $shown, $stored), 'Saisie concurrente gardée.');
        $this->assertSame(
            ['ownership' => 'provider'],
            CcmRules::changes(['answer' => '', 'ownership' => 'provider'], $shown, $stored)
        );
        $this->assertSame([], CcmRules::changes(['answer' => 'maybe', 'ownership' => []], $shown, $stored));
        $this->assertSame([], CcmRules::changes(['answer' => 'yes'], $shown, $stored), 'Déjà enregistré.');
    }

    public function testSummary(): void
    {
        $this->assertNull(CcmRules::summary([], self::TODAY)['rate']);
        $this->assertSame([
            'total' => 4, 'answered' => 3, 'yes' => 1, 'no' => 1, 'na' => 1, 'rate' => 75.0,
            'without_ownership' => 1, 'overdue' => 1,
        ], CcmRules::summary([
            ['answer' => 'yes', 'ownership' => 'provider', 'due_date' => '2026-02-01'],
            ['answer' => 'no', 'ownership' => '', 'due_date' => '2026-02-01'],
            ['answer' => 'na', 'ownership' => ''],
            ['answer' => '', 'due_date' => self::TODAY],
        ], self::TODAY));
    }

    public function testRegisterFollowsTheClosestEntityWithAService(): void
    {
        $this->assertSame('saas', CcmRules::normalizeCategory('saas'));
        $this->assertSame('', CcmRules::normalizeCategory('SaaS'));
        $this->assertSame('', CcmRules::normalizeCategory(['saas']));
        $this->assertSame([], CcmRules::inCatalog([['code' => 'x']], ''));
        $this->assertSame(0, CcmRules::registerEntity([5, 2, 0], [0 => 'iaas', 2 => 'autre']));
        $this->assertSame(2, CcmRules::registerEntity([5, 2, 0], [0 => 'iaas', 2 => 'paas']));
        $this->assertNull(CcmRules::registerEntity([5, 2, 0], []));
    }

    public function testSupplierQuestionsFollowTheChosenDomains(): void
    {
        $items = CcmRules::items(self::requirements());
        $this->assertSame(['YYY-01.1' => 'YYY'], CcmRules::questionsOf($items, ['YYY', 'inconnu', ['Z&Z']]));
        $this->assertSame([], CcmRules::questionsOf($items, []));
    }
}
