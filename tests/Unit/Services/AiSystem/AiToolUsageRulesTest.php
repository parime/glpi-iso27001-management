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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolUsageRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1825 : rapprochement des logiciels inventoriés avec le catalogue des outils d'IA connus,
 * statut au regard des registres et synthèse des postes, sur des noms fictifs ou publics.
 */
final class AiToolUsageRulesTest extends TestCase
{
    public function testParseTermsCleansAndDeduplicates(): void
    {
        $this->assertSame(
            ['Ollama', '=Cursor', 'LM Studio'],
            Rules::parseTerms(" Ollama \n\n=Cursor, ollama\r\nLM Studio\n ,;- ")
        );
        $this->assertSame([], Rules::parseTerms("  \n , "));
        $this->assertCount(Rules::MAX_TERMS, Rules::parseTerms(implode("\n", array_map(
            static fn (int $i): string => 'Outil ' . $i,
            range(1, 40)
        ))));
        $this->assertSame([], Rules::decodeTerms('pas du json'));
        $this->assertSame(['Ollama'], Rules::decodeTerms('["Ollama", 3, "ollama"]'));
    }

    public function testTermsMatchWholeWordsOrWholeName(): void
    {
        $this->assertGreaterThan(0, Rules::termScore('Ollama version 0.5', 'Ollama'));
        $this->assertGreaterThan(0, Rules::termScore('LM-Studio', 'LM Studio'), 'Ponctuation ignorée.');
        $this->assertSame(0, Rules::termScore('Ollamatic Pro', 'Ollama'), 'Mot entier seulement.');
        $this->assertGreaterThan(0, Rules::termScore('Cursor', '=Cursor'));
        $this->assertSame(0, Rules::termScore('Cursor Pack Windows', '=Cursor'), 'Nom entier exigé.');
        $this->assertGreaterThan(0, Rules::termScore('@anthropic-ai/claude-code', 'Claude Code'));
        $this->assertSame(0, Rules::termScore('', 'Ollama'));
        $this->assertSame(0, Rules::termScore('Ollama', '= '));
    }

    public function testMostSpecificToolWins(): void
    {
        $terms = [10 => ['=Copilot', 'Microsoft Copilot'], 20 => ['GitHub Copilot'], 30 => ['=Claude']];
        $this->assertSame(20, Rules::matchTool('GitHub Copilot for Visual Studio', $terms));
        $this->assertSame(10, Rules::matchTool('Copilot', $terms));
        $this->assertSame(30, Rules::matchTool('Claude', $terms));
        $this->assertNull(Rules::matchTool('Claude Monet viewer', $terms));
        $this->assertSame(
            [20 => [5 => 'GitHub Copilot'], 10 => [7 => 'Microsoft Copilot']],
            Rules::matchSoftwares([5 => 'GitHub Copilot', 6 => 'Tableur fictif', 7 => 'Microsoft Copilot'], $terms)
        );
    }

    public function testShippedCatalogIsValid(): void
    {
        $names = [];
        foreach (AiToolCatalogDefaults::TOOLS as $tool) {
            $this->assertSame($tool['kind'], Rules::sanitizeKind($tool['kind']), $tool['name']);
            $this->assertSame($tool['terms'], Rules::parseTerms(implode("\n", $tool['terms'])), $tool['name']);
            $this->assertNotContains($tool['name'], $names, 'Nom unique.');
            $names[] = $tool['name'];
        }
        $kinds = array_unique(array_column(AiToolCatalogDefaults::TOOLS, 'kind'));
        sort($kinds);
        $expected = Rules::KINDS;
        sort($expected);
        $this->assertSame($expected, $kinds, 'Chaque type a au moins un outil livré.');
        $this->assertSame(Rules::KIND_ASSISTANT, Rules::sanitizeKind('autre'));
    }

    public function testSheetConcernsByLinkedSoftwareOrName(): void
    {
        $softwares = [5 => 'Ollama'];
        $this->assertTrue(Rules::sheetConcerns('Ollama', $softwares, 5, 'Nom sans rapport'));
        $this->assertTrue(Rules::sheetConcerns('Ollama', $softwares, 0, 'Ollama'));
        $this->assertTrue(Rules::sheetConcerns('LM Studio', [8 => 'LM Studio 0.3'], 0, 'LM Studio'));
        $this->assertFalse(Rules::sheetConcerns('Ollama', $softwares, 9, 'Messagerie fictive'));
    }

    public function testRegisterStatus(): void
    {
        $this->assertSame(Rules::REGISTER_UNDECLARED, Rules::registerStatus([]));
        $this->assertSame(Rules::REGISTER_DECLARED, Rules::registerStatus(['evaluation']));
        $this->assertSame(Rules::REGISTER_DECLARED, Rules::registerStatus(['approved', 'restricted']));
        $this->assertSame(Rules::REGISTER_REFUSED, Rules::registerStatus(['approved', 'refused']));
    }

    /** @return array{computers_id: int, users_id: int, date_install: ?string, last_inventory: ?string} */
    private static function install(int $computer, int $user, ?string $installed, ?string $seen): array
    {
        return [
            'computers_id'   => $computer,
            'users_id'       => $user,
            'date_install'   => $installed,
            'last_inventory' => $seen,
        ];
    }

    public function testSummarizeAndIndicators(): void
    {
        $summary = Rules::summarize([
            self::install(1, 4, '2026-03-01', '2026-06-01 10:00:00'),
            self::install(1, 4, null, null),
            self::install(2, 0, '2026-01-15', '2026-06-03 08:00:00'),
            self::install(3, 5, '0000-00-00', ''),
        ]);
        $this->assertSame([1, 2, 3], $summary['computers']);
        $this->assertSame([4, 5], $summary['users']);
        $this->assertSame('2026-01-15', $summary['first_seen']);
        $this->assertSame('2026-06-03 08:00:00', $summary['last_seen']);
        $this->assertSame(
            ['computers' => [], 'users' => [], 'first_seen' => null, 'last_seen' => null],
            Rules::summarize([])
        );

        $this->assertSame(
            ['total' => 3, 'undeclared' => 2, 'refused' => 1, 'declared' => 0, 'undeclared_computers' => 5],
            Rules::indicators([
                ['register' => Rules::REGISTER_UNDECLARED, 'computers' => 2],
                ['register' => Rules::REGISTER_UNDECLARED, 'computers' => 3],
                ['register' => Rules::REGISTER_REFUSED, 'computers' => 4],
            ])
        );
    }
}
