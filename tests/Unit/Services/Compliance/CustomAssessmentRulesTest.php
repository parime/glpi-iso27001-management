<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Compliance;

use GlpiPlugin\Grcmanager\Services\Compliance\CustomAssessmentRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1500 : auto-évaluation d'un référentiel personnalisé par entité.
 */
final class CustomAssessmentRulesTest extends TestCase
{
    private const ALLOWED = ['', 'compliant_plus', 'compliant', 'partial', 'non_compliant', 'not_applicable'];

    /**
     * @return list<array<string, mixed>>
     */
    private function requirements(): array
    {
        return [
            ['id' => 1, 'code' => 'R1', 'status' => 'compliant', 'comment' => 'Fait au siège'],
            ['id' => 2, 'code' => 'R2', 'status' => 'not_applicable', 'comment' => 'Pas de sous-traitance'],
            ['id' => 3, 'code' => 'R3', 'status' => 'partial', 'comment' => null],
        ];
    }

    public function testOverlayTakesTheEntityAssessmentAndLeavesTheRestNotAssessed(): void
    {
        $rows = Rules::overlay($this->requirements(), [
            1 => ['status' => 'non_compliant', 'comment' => 'À faire sur ce site'],
        ]);

        $this->assertSame(['non_compliant', '', ''], array_column($rows, 'status'));
        $this->assertSame(['À faire sur ce site', '', ''], array_column($rows, 'comment'));
        $this->assertSame(['R1', 'R2', 'R3'], array_column($rows, 'code'), 'Le contenu du référentiel reste.');
    }

    public function testStartingPointKeepsOnlyNotApplicableAndItsJustification(): void
    {
        $this->assertSame([
            1 => ['status' => '', 'comment' => ''],
            2 => ['status' => 'not_applicable', 'comment' => 'Pas de sous-traitance'],
            3 => ['status' => '', 'comment' => ''],
        ], Rules::startingPoint($this->requirements()));
        $this->assertSame([], Rules::startingPoint([]));
    }

    public function testChangesKeepOnlyWhatChanges(): void
    {
        $changes = Rules::changes(
            $this->requirements(),
            [1 => 'compliant', 2 => 'compliant_plus', 3 => 'partial', 99 => 'compliant'],
            [1 => 'Fait au siège', 3 => 'Plan en cours'],
            self::ALLOWED
        );

        $this->assertSame([
            2 => ['status' => 'compliant_plus', 'comment' => 'Pas de sous-traitance'],
            3 => ['status' => 'partial', 'comment' => 'Plan en cours'],
        ], $changes, 'R1 inchangée, exigence 99 étrangère au référentiel ignorée.');
    }

    public function testUnknownOrMalformedValuesAreNotSaved(): void
    {
        $changes = Rules::changes(
            $this->requirements(),
            [1 => 'excellent', 2 => ['not_applicable']],
            [3 => ['texte']],
            self::ALLOWED
        );

        $this->assertSame([
            1 => ['status' => '', 'comment' => 'Fait au siège'],
            2 => ['status' => '', 'comment' => 'Pas de sous-traitance'],
        ], $changes, 'Statut inconnu : non évaluée ; commentaire non textuel ignoré.');
    }
}
