<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1826 : durée de conservation du journal de consultation des politiques. Aucun libellé
 * traduit n'est comparé.
 */
final class PolicyConsultationRetentionTest extends TestCase
{
    public function testRetentionIsBoundedWithDefault(): void
    {
        $this->assertSame(365, PolicyLibraryRules::normalizeConsultationRetention(null));
        $this->assertSame(365, PolicyLibraryRules::normalizeConsultationRetention(''));
        $this->assertSame(365, PolicyLibraryRules::normalizeConsultationRetention('abc'));
        $this->assertSame(365, PolicyLibraryRules::normalizeConsultationRetention(['30']));
        $this->assertSame(0, PolicyLibraryRules::normalizeConsultationRetention('0'));
        $this->assertSame(0, PolicyLibraryRules::normalizeConsultationRetention(-5));
        $this->assertSame(30, PolicyLibraryRules::normalizeConsultationRetention(' 30 '));
        $this->assertSame(
            PolicyLibraryRules::CONSULTATION_RETENTION_MAX_DAYS,
            PolicyLibraryRules::normalizeConsultationRetention(999999)
        );
    }

    public function testLimitIsNowMinusTheRetention(): void
    {
        $this->assertSame(
            '2026-11-24 10:00:00',
            PolicyLibraryRules::consultationRetentionLimit(30, '2026-12-24 10:00:00')
        );
        $this->assertSame(
            '2025-12-24 10:00:00',
            PolicyLibraryRules::consultationRetentionLimit(365, '2026-12-24 10:00:00')
        );
        // 0 : sans limite ; instant illisible : rien n'est supprimé.
        $this->assertNull(PolicyLibraryRules::consultationRetentionLimit(0, '2026-12-24 10:00:00'));
        $this->assertNull(PolicyLibraryRules::consultationRetentionLimit(30, 'pas une date'));
    }
}
