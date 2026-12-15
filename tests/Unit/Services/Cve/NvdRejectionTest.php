<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\NvdRejection;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1619 : CVE rejetées par NVD. Entrées fictives bâties sur la documentation de l'API CVE 2.0
 * (https://nvd.nist.gov/developers/vulnerabilities : `vulnStatus`, paramètre `noRejected` sans
 * valeur), sans appel réseau.
 */
final class NvdRejectionTest extends TestCase
{
    public function testNoRejectedIsAddedWithoutValue(): void
    {
        $this->assertSame(
            'https://example.test/cves/2.0?a=1&noRejected',
            NvdRejection::withoutRejected('https://example.test/cves/2.0?a=1')
        );
        $this->assertSame(
            'https://example.test/cves/2.0?noRejected',
            NvdRejection::withoutRejected('https://example.test/cves/2.0')
        );
    }

    public function testVersionQueryKeepsTheMatchStringAndExcludesRejectedCves(): void
    {
        $url = ParkVulnerabilitySync::versionQueryUrl('cpe:2.3:a:phpunitdemo:viewer', '7.4.12');
        $this->assertStringStartsWith('https://services.nvd.nist.gov/rest/json/cves/2.0?', $url);
        $this->assertStringEndsWith('&noRejected', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('cpe:2.3:a:phpunitdemo:viewer:7.4.12', $query['virtualMatchString']);
        $this->assertArrayHasKey('noRejected', $query);
        $this->assertSame('', $query['noRejected']);
    }

    public function testStatusRejectedIsDetected(): void
    {
        $this->assertTrue(NvdRejection::isRejected(['id' => 'CVE-2099-0001', 'vulnStatus' => 'Rejected']));
        $this->assertTrue(NvdRejection::isRejected(['id' => 'CVE-2099-0001', 'vulnStatus' => ' rejected ']));
        $others = ['Analyzed', 'Modified', 'Awaiting Analysis', 'Undergoing Analysis', 'Deferred', 'Received'];
        foreach ($others as $status) {
            $this->assertFalse(NvdRejection::isRejected(['id' => 'CVE-2099-0001', 'vulnStatus' => $status]), $status);
        }
    }

    public function testDescriptionIsOnlyUsedWithoutStatus(): void
    {
        $rejectedText = [['lang' => 'en', 'value' => '** REJECT ** DO NOT USE THIS CANDIDATE NUMBER.']];
        $this->assertTrue(NvdRejection::isRejected(['id' => 'CVE-2099-0002', 'descriptions' => $rejectedText]));
        $this->assertFalse(NvdRejection::isRejected([
            'id'           => 'CVE-2099-0002',
            'vulnStatus'   => 'Analyzed',
            'descriptions' => $rejectedText,
        ]), 'Le statut de NVD prime.');
        $this->assertFalse(NvdRejection::isRejected([
            'id'           => 'CVE-2099-0003',
            'descriptions' => [['lang' => 'en', 'value' => 'Buffer overflow in a demo viewer.']],
        ]));
    }

    public function testRejectedDescriptions(): void
    {
        $this->assertTrue(NvdRejection::isRejectedDescription('** REJECT ** DO NOT USE THIS CANDIDATE NUMBER.'));
        $this->assertTrue(NvdRejection::isRejectedDescription('  Rejected reason: duplicate of another CVE.'));
        $this->assertFalse(NvdRejection::isRejectedDescription('A request was rejected by the demo server.'));
        $this->assertFalse(NvdRejection::isRejectedDescription(null));
        $this->assertFalse(NvdRejection::isRejectedDescription(''));
    }
}
