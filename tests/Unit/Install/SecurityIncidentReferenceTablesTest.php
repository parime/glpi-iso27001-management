<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Install;

use GlpiPlugin\Grcmanager\Install\SecurityIncidentReferenceTables;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1947 : incidents cités par le compte rendu de mise à jour.
 */
final class SecurityIncidentReferenceTablesTest extends TestCase
{
    /** @return list<array{id: int, reference: string}> */
    private static function incidents(int $count): array
    {
        return array_map(static fn (int $id): array => ['id' => $id, 'reference' => 'SEC-2031-0001'], range(1, $count));
    }

    public function testTenIncidentsAtMostAreListed(): void
    {
        $two = SecurityIncidentReferenceTables::listed(self::incidents(2));
        self::assertSame(['shown' => ['SEC-2031-0001 (#1)', 'SEC-2031-0001 (#2)'], 'others' => 0], $two);
        self::assertSame(0, SecurityIncidentReferenceTables::listed(self::incidents(10))['others']);

        $many = SecurityIncidentReferenceTables::listed(self::incidents(13));
        self::assertCount(10, $many['shown']);
        self::assertSame(3, $many['others']);
    }

    public function testNothingToReportAndUnexpectedCharacters(): void
    {
        self::assertNull(SecurityIncidentReferenceTables::message([]));
        self::assertSame(
            ['?b?X (#3)'],
            SecurityIncidentReferenceTables::listed([['id' => 3, 'reference' => '<b>X']])['shown']
        );
    }
}
