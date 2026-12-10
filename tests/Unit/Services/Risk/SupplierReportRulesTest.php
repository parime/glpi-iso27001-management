<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1445 : signalement par les fournisseurs (déclaration reçue, décisions, bornes du lien).
 * Seuls des codes sont comparés, jamais un libellé traduit.
 */
final class SupplierReportRulesTest extends TestCase
{
    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private static function post(array $post = []): array
    {
        return $post + [
            'kind' => 'risk', 'name' => 'Faille fictive', 'description' => 'Description fictive',
            'severity' => 'high', 'contact' => 'Contact fictif',
        ];
    }

    public function testAValidReportKeepsOnlyItsOwnFields(): void
    {
        $result = Rules::collect(self::post([
            // Champs étrangers : le fournisseur et l'entité viennent du lien, jamais du formulaire.
            'suppliers_id' => 99, 'entities_id' => 7, 'status' => 'risk_created',
            'name' => "  Faille   fictive \n ",
        ]));
        $this->assertSame([], $result['errors']);
        $this->assertSame(['kind', 'name', 'description', 'severity', 'contact'], array_keys($result['values']));
        $this->assertSame('Faille fictive', $result['values']['name']);
        $this->assertSame('high', $result['values']['severity']);
    }

    public function testRequiredFieldsAndBoundedSizes(): void
    {
        $this->assertSame([Rules::ERROR_KIND], Rules::collect(self::post(['kind' => 'evidence']))['errors']);
        $this->assertSame([Rules::ERROR_NAME_REQUIRED], Rules::collect(self::post(['name' => ' ']))['errors']);
        $this->assertSame(
            [Rules::ERROR_NAME_TOO_LONG],
            Rules::collect(self::post(['name' => str_repeat('a', Rules::NAME_MAX + 1)]))['errors']
        );
        $this->assertSame(
            [Rules::ERROR_DESCRIPTION_REQUIRED],
            Rules::collect(self::post(['description' => '']))['errors']
        );
        // Trop long : refusé, pas tronqué.
        $this->assertSame(
            [Rules::ERROR_DESCRIPTION_TOO_LONG],
            Rules::collect(self::post(['description' => str_repeat('é', Rules::DESCRIPTION_MAX + 1)]))['errors']
        );
        $longest = str_repeat('é', Rules::DESCRIPTION_MAX);
        $this->assertSame([], Rules::collect(self::post(['description' => $longest]))['errors']);
        $this->assertSame(
            [Rules::ERROR_CONTACT_TOO_LONG],
            Rules::collect(self::post(['contact' => str_repeat('c', Rules::CONTACT_MAX + 1)]))['errors']
        );
    }

    public function testArraysAndUnknownSeverityAreNeutralised(): void
    {
        $result = Rules::collect(self::post(['name' => ['x'], 'severity' => 'apocalyptic', 'contact' => ['y']]));
        $this->assertSame([Rules::ERROR_NAME_REQUIRED], $result['errors']);
        $this->assertSame('', $result['values']['severity']);
        $this->assertSame('', $result['values']['contact']);
        $this->assertSame(
            [Rules::ERROR_KIND, Rules::ERROR_NAME_REQUIRED, Rules::ERROR_DESCRIPTION_REQUIRED],
            Rules::collect([])['errors']
        );
    }

    public function testDecisions(): void
    {
        $this->assertNull(Rules::decisionError(Rules::STATUS_NEW, Rules::STATUS_RISK_CREATED, '', 0));
        $this->assertNull(Rules::decisionError(Rules::STATUS_NEW, Rules::STATUS_INCIDENT_CREATED, '', 0));
        $this->assertSame(
            Rules::ERROR_UNKNOWN_DECISION,
            Rules::decisionError(Rules::STATUS_NEW, 'new', '', 0)
        );
        $this->assertSame(
            Rules::ERROR_ALREADY_DECIDED,
            Rules::decisionError(Rules::STATUS_REJECTED, Rules::STATUS_RISK_CREATED, '', 0)
        );
        $this->assertSame(
            Rules::ERROR_REASON_REQUIRED,
            Rules::decisionError(Rules::STATUS_NEW, Rules::STATUS_REJECTED, '  ', 0)
        );
        $this->assertSame(
            Rules::ERROR_RISK_REQUIRED,
            Rules::decisionError(Rules::STATUS_NEW, Rules::STATUS_MERGED, '', 0)
        );
        $this->assertSame(
            Rules::ERROR_REASON_TOO_LONG,
            Rules::decisionError(Rules::STATUS_NEW, Rules::STATUS_REJECTED, str_repeat('r', Rules::REASON_MAX + 1), 0)
        );
    }

    public function testLinkBoundsAndSummary(): void
    {
        $this->assertSame(Rules::DEFAULT_DAYS, Rules::normalizeDays('abc'));
        $this->assertSame(Rules::MAX_DAYS, Rules::normalizeDays(5000));
        $this->assertSame(1, Rules::normalizeDays(-3));
        $this->assertSame(Rules::DEFAULT_USES, Rules::normalizeUses(null));
        $this->assertSame(Rules::MAX_USES, Rules::normalizeUses(1000));
        $summary = Rules::summary([
            ['status' => 'new'], ['status' => 'new'], ['status' => 'rejected'], ['status' => 'x'],
        ]);
        $this->assertSame(2, $summary[Rules::STATUS_NEW]);
        $this->assertSame(1, $summary[Rules::STATUS_REJECTED]);
        $this->assertSame(0, $summary[Rules::STATUS_INCIDENT_CREATED]);
    }
}
