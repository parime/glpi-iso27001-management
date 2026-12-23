<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\RequirementLevels;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1509 : niveaux auxquels s'applique une exigence d'un référentiel personnalisé (colonne
 * facultative « levels »), par exemple les niveaux A, B et C de TAPA FSR. Exigences fictives.
 */
final class RequirementLevelsTest extends TestCase
{
    public function testNormalize(): void
    {
        self::assertSame('A B', RequirementLevels::normalize(' a, b '));
        self::assertSame('A B C', RequirementLevels::normalize('A;B;C;A'));
        self::assertSame('A C', RequirementLevels::normalize("A/C"));
        self::assertSame('', RequirementLevels::normalize('  '));
        self::assertSame('L1 L2', RequirementLevels::normalize('l1 | l2'));
        self::assertNull(RequirementLevels::normalize('A, B-C'));
        self::assertNull(RequirementLevels::normalize('NIVEAUXLONG'));
        self::assertNull(RequirementLevels::normalize(implode(' ', range('A', 'R'))));
    }

    public function testAppliesTo(): void
    {
        self::assertTrue(RequirementLevels::appliesTo('A B', 'A'));
        self::assertFalse(RequirementLevels::appliesTo('A B', 'C'));
        self::assertTrue(RequirementLevels::appliesTo('', 'C'));
        self::assertTrue(RequirementLevels::appliesTo('A', ''));
        self::assertSame(['A', 'B'], RequirementLevels::decode('A B'));
        self::assertSame([], RequirementLevels::decode(''));
    }

    public function testCsvLevelsColumnIsOptional(): void
    {
        $without = CustomFrameworkCsv::parse("code;title\nFIC-1;Exigence fictive\n", []);
        self::assertSame([], $without['errors']);
        self::assertArrayNotHasKey('levels', $without['rows'][0]);

        $with = CustomFrameworkCsv::parse(
            "code;title;niveaux\nFIC-1;Exigence fictive 1;a b\nFIC-2;Exigence fictive 2;\n"
                . "FIC-3;Exigence fictive 3;A-B\n",
            []
        );
        self::assertSame(['A B', ''], array_column($with['rows'], 'levels'));
        self::assertCount(1, $with['errors']);
        self::assertSame(CustomFrameworkCsv::ERROR_INVALID_LEVELS, $with['errors'][0]['reason']);
        self::assertSame('FIC-3', $with['errors'][0]['code']);
    }

    public function testSyncKeepsLevelsWhenTheColumnIsAbsent(): void
    {
        $existing = [7 => [
            'code' => 'FIC-1', 'theme' => '', 'title' => 'Exigence fictive', 'description' => '', 'annex_a' => '',
            'rank' => 1, 'is_removed' => 0, 'levels' => 'A',
        ]];
        $row = ['line' => 2, 'code' => 'FIC-1', 'theme' => '', 'title' => 'Exigence fictive', 'description' => '',
            'annex_a' => []];

        $same = CustomFrameworkSync::plan($existing, [$row]);
        self::assertSame(CustomFrameworkSync::UNCHANGED, $same[0]['action']);
        self::assertArrayNotHasKey('levels', $same[0]['fields']);

        $changed = CustomFrameworkSync::plan($existing, [$row + ['levels' => 'A B']]);
        self::assertSame(CustomFrameworkSync::UPDATE, $changed[0]['action']);
        self::assertSame(['levels'], $changed[0]['changed']);
        self::assertSame('A B', $changed[0]['fields']['levels']);
    }
}
