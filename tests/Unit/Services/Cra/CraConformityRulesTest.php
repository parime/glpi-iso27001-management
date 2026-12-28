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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cra;

use GlpiPlugin\Grcmanager\Services\Cra\CraCategoryCatalog;
use GlpiPlugin\Grcmanager\Services\Cra\CraConformityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Services\Cra\CraTechnicalFileRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1895 : classe, procédures de l'article 32, points à signaler, déclaration (annexe V) et
 * documentation technique (annexe VII) du règlement (UE) 2024/2847.
 */
final class CraConformityRulesTest extends TestCase
{
    private const PRODUCT = ['id' => 1, 'name' => 'Produit fictif', 'product_version' => '1.0'];

    public function testCategoriesFollowAnnexesIIIAndIV(): void
    {
        $classes = array_count_values(array_map(CraCategoryCatalog::classOf(...), CraCategoryCatalog::codes()));
        self::assertSame([
            Rules::CLASS_IMPORTANT_1 => 19, Rules::CLASS_IMPORTANT_2 => 4, Rules::CLASS_CRITICAL => 3,
        ], $classes);
        self::assertSame(Rules::CLASS_DEFAULT, CraCategoryCatalog::classOf(Rules::CATEGORY_NONE));
        self::assertSame(Rules::CLASS_UNDECIDED, CraCategoryCatalog::classOf(''));
        self::assertSame(Rules::CLASS_UNDECIDED, CraCategoryCatalog::classOf('III.I.20'));
        self::assertSame('6', CraCategoryCatalog::point('III.I.6'));
    }

    public function testCategoriesHaveTheirOfficialTextInEveryLanguage(): void
    {
        foreach (CraCategoryCatalog::codes() as $code) {
            foreach (['en', 'fr', 'de', 'es', 'it', 'pl', 'pt'] as $language) {
                $texts = [CraCategoryCatalog::name($code, $language)];
                array_push($texts, ...CraCategoryCatalog::description($code, $language));
                self::assertGreaterThan(1, count($texts), "$code $language");
                foreach ($texts as $text) {
                    self::assertNotSame('', trim($text), "$code $language");
                    self::assertStringNotContainsString("\u{2014}", $text, "$code $language");
                }
            }
            self::assertSame(CraCategoryCatalog::name($code, 'en'), CraCategoryCatalog::name($code, 'xx'));
        }
        // Rectificatif 32024R2847R(06) : réseau, et non qualité.
        self::assertStringContainsString('réseau', CraCategoryCatalog::name('III.I.6', 'fr'));
        self::assertSame([], CraCategoryCatalog::description('inconnu'));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, array<string, string>}>
     */
    public static function procedureProvider(): array
    {
        $open = ['is_open_source' => 1, 'is_doc_public' => 1];

        return [
            'par défaut, choix libre (32.1)'         => [
                Rules::CLASS_DEFAULT, [], ['a' => 'allowed', 'bc' => 'allowed', 'h' => 'allowed'],
            ],
            'certification : schéma à désigner'      => [
                Rules::CLASS_DEFAULT, [], ['certification' => 'conditional', 'other' => 'refused'],
            ],
            'classe I, normes appliquées (32.2)'     => [
                Rules::CLASS_IMPORTANT_1, ['standards' => 'full'], ['a' => 'allowed', 'bc' => 'allowed'],
            ],
            'classe I, normes en partie'             => [
                Rules::CLASS_IMPORTANT_1, ['standards' => 'partial'], ['a' => 'refused', 'h' => 'allowed'],
            ],
            'classe I, aucune norme'                 => [
                Rules::CLASS_IMPORTANT_1, ['standards' => 'none'], ['a' => 'refused'],
            ],
            'classe I, normes non renseignées'       => [Rules::CLASS_IMPORTANT_1, [], ['a' => 'conditional']],
            'classe II (32.3)'                       => [
                Rules::CLASS_IMPORTANT_2, ['standards' => 'full'],
                ['a' => 'refused', 'bc' => 'allowed', 'h' => 'allowed', 'certification' => 'conditional'],
            ],
            'classe II, libre et public (32.5)'      => [Rules::CLASS_IMPORTANT_2, $open, ['a' => 'allowed']],
            'classe II, libre sans documentation'    => [
                Rules::CLASS_IMPORTANT_2, ['is_open_source' => '1', 'is_doc_public' => '0'], ['a' => 'refused'],
            ],
            'critique (32.4)'                        => [
                Rules::CLASS_CRITICAL, [], ['a' => 'refused', 'bc' => 'allowed', 'certification' => 'conditional'],
            ],
            'critique et libre : 32.5 vise l annexe III' => [Rules::CLASS_CRITICAL, $open, ['a' => 'refused']],
            'dossier médical (32.5 bis)'             => [
                Rules::CLASS_DEFAULT, ['regime' => 'ehr'], ['a' => 'conditional', 'other' => 'allowed'],
            ],
            'IA à haut risque, classe II (12.3)'     => [
                Rules::CLASS_IMPORTANT_2, ['regime' => 'ai'],
                ['a' => 'refused', 'bc' => 'conditional', 'other' => 'conditional'],
            ],
            'IA à haut risque, par défaut (12.2)'    => [
                Rules::CLASS_DEFAULT, ['regime' => 'ai'], ['a' => 'conditional', 'other' => 'allowed'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $facts
     * @param array<string, string> $expected
     */
    #[DataProvider('procedureProvider')]
    public function testProceduresFollowArticle32(string $class, array $facts, array $expected): void
    {
        $verdicts = array_map(
            static fn (array $row): string => $row['verdict'],
            Rules::procedures($class, $facts)
        );
        self::assertSame(Rules::PROCEDURES, array_keys($verdicts));
        foreach ($expected as $procedure => $verdict) {
            self::assertSame($verdict, $verdicts[$procedure], $procedure);
        }
    }

    public function testNoAdviceWithoutAClass(): void
    {
        self::assertSame([], Rules::procedures(Rules::CLASS_UNDECIDED, []));
        self::assertSame('', Rules::category('III.I.99'));
        self::assertSame('IV.3', Rules::category('IV.3'));
        self::assertSame('', Rules::procedure(['a']));
        self::assertSame('', Rules::choice('autre', Rules::REGIMES));
    }

    /** @return array<string, mixed> mise en conformité complète, en module B et C */
    private static function complete(): array
    {
        return [
            'core_functionality' => 'Pare-feu', 'category' => 'III.II.2', 'class_reason' => 'Motif',
            'conformity_procedure' => 'bc', 'procedure_reason' => 'Motif', 'suppliers_id' => 3,
            'notified_body_number' => '0000', 'certificate_number' => 'C-1', 'manufacturer_name' => 'Fabricant',
            'manufacturer_address' => 'Adresse', 'issue_place' => 'Paris', 'signatory_name' => 'Nom',
            'signatory_function' => 'Direction', 'status' => Rules::STATUS_APPROVED,
            'declared_state' => Rules::declaredState(self::PRODUCT),
        ];
    }

    public function testMissingElementsOfTheDeclaration(): void
    {
        $fields = self::complete();
        self::assertSame([], Rules::missingForDeclaration($fields, self::PRODUCT));
        self::assertSame(
            ['suppliers_id', 'notified_body_number', 'certificate_number'],
            Rules::missingForDeclaration(
                ['suppliers_id' => 0, 'notified_body_number' => ' ', 'certificate_number' => ''] + $fields,
                self::PRODUCT
            )
        );
        self::assertSame([], Rules::missingForDeclaration(
            ['conformity_procedure' => 'a', 'suppliers_id' => 0, 'certificate_number' => ''] + $fields,
            self::PRODUCT
        ));
        self::assertSame(['class'], Rules::missingForDeclaration(['class_reason' => ''] + $fields, self::PRODUCT));
        self::assertSame([
            'identification', 'class', 'procedure', 'manufacturer_name', 'manufacturer_address', 'issue_place',
            'signatory_name', 'signatory_function',
        ], Rules::missingForDeclaration([], ['name' => 'Produit fictif']));
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, string>
     */
    private static function alerts(array $fields, string $today = '2026-12-28', array $product = self::PRODUCT): array
    {
        return array_column(Rules::alerts($fields, $product, $today), 'level', 'key');
    }

    public function testAlerts(): void
    {
        self::assertSame(['class_undecided' => 'warning'], self::alerts([]));
        self::assertSame([], self::alerts(self::complete()));
        self::assertSame(
            ['procedure_refused' => 'danger'],
            self::alerts(['conformity_procedure' => 'a'] + self::complete())
        );
        self::assertSame(
            ['procedure_conditional' => 'info'],
            self::alerts(['conformity_procedure' => 'certification'] + self::complete())
        );
        self::assertSame(
            ['declaration_outdated' => 'danger'],
            self::alerts(self::complete(), '2026-12-28', ['product_version' => '2.0'] + self::PRODUCT)
        );
        self::assertSame(
            ['certificate_expired' => 'danger'],
            self::alerts(['certificate_end_date' => '2026-12-27'] + self::complete())
        );
        self::assertSame([], self::alerts(['certificate_end_date' => '2026-12-28'] + self::complete()));
        self::assertSame(
            ['class_unexplained' => 'warning', 'procedure_unexplained' => 'warning'],
            self::alerts(['class_reason' => '', 'procedure_reason' => ''] + self::complete())
        );
    }

    public function testDeclarationIsDueBeforeTheMarket(): void
    {
        $draft = ['status' => Rules::STATUS_DRAFT] + self::complete();
        self::assertSame([], self::alerts($draft), 'Application encore à plus de 180 jours.');
        self::assertSame(['no_declaration' => 'warning'], self::alerts($draft, '2027-06-14'));
        self::assertSame(
            ['no_declaration' => 'danger'],
            self::alerts(['market_date' => '2027-12-11'] + $draft, '2027-12-11')
        );
        // Article 69, paragraphe 2 : mis sur le marché la veille de l'application.
        self::assertSame(['legacy' => 'info'], self::alerts(['market_date' => '2027-12-10'] + $draft, '2028-01-01'));
        self::assertSame(
            ['marking_without_declaration' => 'danger', 'marking_after_market' => 'warning'],
            array_diff_key(
                self::alerts(['market_date' => '2027-12-20', 'ce_marking_date' => '2027-12-21'] + $draft),
                ['no_declaration' => 1]
            )
        );
    }

    public function testRetentionIsTenYearsOrTheSupportPeriod(): void
    {
        self::assertNull(Rules::keepUntil(null, '2040-01-01'));
        self::assertSame('2038-01-15', Rules::keepUntil('2028-01-15', null));
        self::assertSame('2038-01-15', Rules::keepUntil('2028-01-15', '2033-01-01'));
        self::assertSame('2040-01-01', Rules::keepUntil('2028-01-15', '2040-01-01'));
    }

    public function testFingerprintFollowsTheContent(): void
    {
        $fields = self::complete();
        $print = Rules::fingerprint($fields, self::PRODUCT);
        self::assertSame($print, Rules::fingerprint(array_reverse($fields) + ['date_mod' => 'x'], self::PRODUCT));
        self::assertNotSame($print, Rules::fingerprint(['issue_place' => 'Lyon'] + $fields, self::PRODUCT));
        self::assertNotSame($print, Rules::fingerprint($fields, ['name' => 'Autre'] + self::PRODUCT));
    }

    public function testTechnicalFileFollowsAnnexVII(): void
    {
        self::assertSame([
            'VII.1.a', 'VII.1.b', 'VII.1.c', 'VII.1.d', 'VII.2.a', 'VII.2.b', 'VII.2.c', 'VII.3', 'VII.4', 'VII.5',
            'VII.6', 'VII.7', 'VII.8',
        ], CraTechnicalFileRules::codes());
        self::assertSame(CraRules::ERROR_STATUS, CraTechnicalFileRules::check('VII.6', 'bogus', ''));
        self::assertSame(CraRules::ERROR_STATUS, CraTechnicalFileRules::check('VII.6', ['ready'], ''));
        self::assertNull(CraTechnicalFileRules::check('VII.6', 'ready', ''));
        self::assertSame(
            CraRules::ERROR_NOT_APPLICABLE,
            CraTechnicalFileRules::check('VII.3', 'not_applicable', 'Motif')
        );
        self::assertSame(
            CraRules::ERROR_JUSTIFICATION,
            CraTechnicalFileRules::check('VII.1.c', 'not_applicable', ' ')
        );
        self::assertNull(CraTechnicalFileRules::check('VII.1.c', 'not_applicable', 'Logiciel seul'));
        self::assertSame(
            ['ready' => 1, 'applicable' => 12, 'rate' => 8],
            CraTechnicalFileRules::summary([
                'VII.1.a' => ['status' => 'ready'], 'VII.1.c' => ['status' => 'not_applicable'],
                'VII.2.a' => ['status' => 'in_progress'],
            ])
        );
    }
}
