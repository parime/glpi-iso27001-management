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

use GlpiPlugin\Grcmanager\Services\AiSystem\AiActObligationRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use PHPUnit\Framework\TestCase;

/** Issue #1890 : obligations AI Act d'un système à haut risque selon le rôle, états, retard et avancement. */
final class AiActObligationRulesTest extends TestCase
{
    private const TODAY = '2099-06-30';

    public function testEveryObligationIsWellFormed(): void
    {
        foreach (Rules::OBLIGATIONS as $code => $obligation) {
            self::assertLessThanOrEqual(32, strlen($code), $code);
            self::assertNotSame([], $obligation['roles'], $code);
            self::assertSame([], array_diff($obligation['roles'], AiSystemRules::ROLES), $code);
            foreach ($obligation['refs'] as $article => $point) {
                self::assertStringStartsWith((string) $article, $point, $code);
            }
            $article = Rules::catalogArticle($code);
            if ($article !== null) {
                // Le rôle du catalogue et celui de l'obligation se répondent.
                self::assertContains($article['role'], ['all', ...$obligation['roles']], $code);
            }
        }
    }

    public function testEveryHighRiskArticleOfTheCatalogIsCovered(): void
    {
        foreach (AiActCatalogDefaults::ARTICLES as $number => $article) {
            if ($article['role'] === 'all') {
                continue;
            }
            $covered = array_filter(
                Rules::OBLIGATIONS,
                static fn (array $o): bool => isset($o['refs'][$number])
                    && in_array($article['role'], $o['roles'], true)
            );
            self::assertNotSame([], $covered, "article $number");
        }
    }

    public function testDatesMatchTheCatalog(): void
    {
        self::assertSame(AiActCatalogDefaults::ARTICLES['26']['applies'], Rules::APPLIES[Rules::ANNEX_III]);
        self::assertSame('2028-08-02', Rules::APPLIES[Rules::ANNEX_I]);
    }

    public function testObligationsFollowTheRoles(): void
    {
        $deployer = Rules::codes(Rules::roles('deployer', []));
        self::assertContains('human_oversight', $deployer);
        self::assertContains('transparency', $deployer);
        self::assertNotContains('ce_marking', $deployer);
        self::assertNotContains('rights_impact', $deployer);
        self::assertSame(
            ['literacy', 'serious_incidents', 'rights_impact', 'data_protection'],
            Rules::codes(['deployer'], true)
        );

        self::assertSame(['provider', 'deployer'], Rules::roles('provider', ['also_deployer' => 1]));
        $both = Rules::codes(['provider', 'deployer']);
        self::assertSame($both, array_values(array_unique($both)));
        self::assertContains('ce_marking', $both);
        self::assertContains('human_oversight', $both);

        self::assertSame([], Rules::roles('importer', []));
        self::assertSame([], Rules::codes([]));
        self::assertSame(['deployer'], Rules::roles('importer', ['also_deployer' => '1', 'also_provider' => 0]));
    }

    public function testAnnexOnlyObligations(): void
    {
        self::assertTrue(Rules::isOutsideAnnex('deployer_registration', Rules::ANNEX_I));
        self::assertFalse(Rules::isOutsideAnnex('deployer_registration', Rules::ANNEX_III));
        self::assertFalse(Rules::isOutsideAnnex('deployer_registration', ''));
        self::assertFalse(Rules::isOutsideAnnex('human_oversight', Rules::ANNEX_I));
    }

    public function testValuesAreSanitized(): void
    {
        self::assertSame(Rules::STATUS_TODO, Rules::sanitizeStatus('<b>'));
        self::assertSame(Rules::STATUS_DONE, Rules::sanitizeStatus('done'));
        self::assertSame('', Rules::sanitizeAnnex(['annex1']));
        self::assertSame(Rules::ANNEX_I, Rules::sanitizeAnnex('annex1'));
        self::assertSame(0, Rules::sanitizeLogMonths('-3'));
        self::assertSame(0, Rules::sanitizeLogMonths(['6']));
        self::assertSame(Rules::MAX_LOG_MONTHS, Rules::sanitizeLogMonths('99999'));
        self::assertFalse(Rules::isShortRetention(0));
        self::assertTrue(Rules::isShortRetention(5));
        self::assertFalse(Rules::isShortRetention(6));
    }

    public function testADecisionNeedsReasons(): void
    {
        self::assertNull(Rules::check('todo', ''));
        self::assertNull(Rules::check('in_progress', ''));
        self::assertSame(Rules::ERROR_JUSTIFICATION, Rules::check('done', '  '));
        self::assertSame(Rules::ERROR_JUSTIFICATION, Rules::check('not_applicable', ''));
        self::assertNull(Rules::check('done', 'Dossier relu'));
        self::assertSame(Rules::ERROR_STATUS, Rules::check('compliant', 'x'));
        self::assertSame(Rules::ERROR_STATUS, Rules::check(['done'], 'x'));
    }

    public function testSummary(): void
    {
        $codes = ['use_instructions', 'human_oversight', 'input_data', 'use_monitoring'];
        $rows = [
            'use_instructions' => ['status' => 'done', 'date_due' => '2099-01-01'],
            'human_oversight'  => ['status' => 'in_progress', 'date_due' => '2099-06-29'],
            'input_data'       => ['status' => 'not_applicable', 'date_due' => null],
            // Obligation d'un rôle qui n'est plus suivi : jamais comptée.
            'ce_marking'       => ['status' => 'todo', 'date_due' => '2000-01-01'],
        ];
        self::assertSame([
            'applicable' => 3, 'done' => 1, 'open' => 2, 'overdue' => 1, 'not_applicable' => 1, 'rate' => 33,
        ], Rules::summary($codes, $rows, self::TODAY));
        // Due le jour même : pas en retard.
        self::assertFalse(Rules::isOverdue(['status' => 'todo', 'date_due' => self::TODAY], self::TODAY));
        self::assertNull(Rules::summary(['input_data'], $rows, self::TODAY)['rate']);
        self::assertNull(Rules::summary([], [], self::TODAY)['rate']);
    }
}
