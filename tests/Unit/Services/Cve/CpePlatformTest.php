<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\CpePlatform;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1620 : système cible (`target_sw`) des critères CPE. Critères fictifs bâtis sur la
 * structure `configurations[].nodes[].cpeMatch[]` de l'API CVE 2.0 de NVD
 * (https://nvd.nist.gov/developers/vulnerabilities), sur le modèle de CVE-2024-50570.
 */
final class CpePlatformTest extends TestCase
{
    private const PREFIX = 'cpe:2.3:a:demovendor:demo_client';

    /**
     * @return array{cpe23_uri: string, version_start_including: ?string, version_start_excluding: ?string,
     *     version_end_including: ?string, version_end_excluding: ?string}
     */
    private static function criterion(
        string $targetSw,
        ?string $from,
        ?string $toExcluding,
        string $prefix = self::PREFIX
    ): array {
        return [
            'cpe23_uri'               => $prefix . ':*:*:*:*:*:' . $targetSw . ':*:*',
            'version_start_including' => $from,
            'version_start_excluding' => null,
            'version_end_including'   => null,
            'version_end_excluding'   => $toExcluding,
        ];
    }

    public function testTargetSwValues(): void
    {
        $this->assertSame(CpePlatform::WINDOWS, CpePlatform::fromTargetSw('windows'));
        $this->assertSame(CpePlatform::WINDOWS, CpePlatform::fromTargetSw('Windows_10'));
        $this->assertSame(CpePlatform::LINUX, CpePlatform::fromTargetSw('linux'));
        $this->assertSame(CpePlatform::LINUX, CpePlatform::fromTargetSw('linux_kernel'));
        $this->assertSame(CpePlatform::MACOS, CpePlatform::fromTargetSw('mac_os_x'));
        $this->assertSame(CpePlatform::MACOS, CpePlatform::fromTargetSw('macos'));
        $this->assertSame(CpePlatform::IOS, CpePlatform::fromTargetSw('iphone_os'));
        $this->assertSame(CpePlatform::ANDROID, CpePlatform::fromTargetSw('android'));
        foreach (['*', '-', '', 'wordpress', 'node.js', 'java'] as $notASystem) {
            $this->assertNull(CpePlatform::fromTargetSw($notASystem), $notASystem);
        }
        $this->assertSame(
            CpePlatform::LINUX,
            CpePlatform::ofCriteria('cpe:2.3:a:demovendor:demo_client:7.2.1:*:*:*:*:linux:*:*')
        );
        $this->assertNull(CpePlatform::ofCriteria('cpe:2.3:a:demovendor:demo_client:7.2.1:*:*:*:*:*:*:*'));
        $this->assertNull(CpePlatform::ofCriteria('cpe:2.3:a:demovendor:demo_client'), 'CPE tronqué.');
    }

    public function testPlatformsDependOnTheInstalledVersion(): void
    {
        // Windows touché de 7.2.0 à 7.2.7 exclue, Linux de 7.0.0 à 7.2.8 exclue.
        $criteria = [self::criterion('windows', '7.2.0', '7.2.7'), self::criterion('linux', '7.0.0', '7.2.8')];
        $this->assertSame(['linux'], CpePlatform::platformsFor($criteria, self::PREFIX, '7.2.7'));
        $this->assertSame(['linux', 'windows'], CpePlatform::platformsFor($criteria, self::PREFIX, '7.2.1'));
        $this->assertSame([], CpePlatform::platformsFor($criteria, self::PREFIX, '7.4.12'), 'Aucun critère : tous.');
        $this->assertSame(
            ['linux'],
            CpePlatform::platformsFor($criteria, strtoupper(self::PREFIX), '7.2.7'),
            'Préfixe sans tenir compte de la casse.'
        );
    }

    public function testAnyCriterionWithoutSystemAppliesEverywhere(): void
    {
        $this->assertSame([], CpePlatform::platformsFor([
            self::criterion('linux', '7.0.0', '7.2.8'),
            self::criterion('*', '7.0.0', '7.2.8'),
        ], self::PREFIX, '7.2.7'));
        $this->assertSame([], CpePlatform::platformsFor([
            self::criterion('wordpress', '1.0', '2.0'),
        ], self::PREFIX, '1.5'), 'Environnement qui n\'est pas un système.');
        $this->assertSame([], CpePlatform::platformsFor([
            self::criterion('linux', '7.0.0', '7.2.8', 'cpe:2.3:a:othervendor:other_product'),
        ], self::PREFIX, '7.2.7'), 'Critère d\'un autre produit ignoré.');
        $this->assertSame(['macos'], CpePlatform::platformsFor([
            self::criterion('macos', null, null),
        ], self::PREFIX, 'build inconnu'), 'Version illisible : le critère compte, par prudence.');
    }

    public function testMachineSystems(): void
    {
        $this->assertSame(CpePlatform::WINDOWS, CpePlatform::ofOperatingSystem('Microsoft Windows 11 Professionnel'));
        $this->assertSame(
            CpePlatform::WINDOWS,
            CpePlatform::ofOperatingSystem('Microsoft Windows Server 2022 Standard')
        );
        $this->assertSame(CpePlatform::LINUX, CpePlatform::ofOperatingSystem('Ubuntu 22.04.4 LTS'));
        $this->assertSame(CpePlatform::LINUX, CpePlatform::ofOperatingSystem('Debian GNU/Linux 12 (bookworm)'));
        $this->assertSame(CpePlatform::LINUX, CpePlatform::ofOperatingSystem('Arch Linux'));
        $this->assertSame(CpePlatform::MACOS, CpePlatform::ofOperatingSystem('macOS 14'));
        $this->assertSame(CpePlatform::MACOS, CpePlatform::ofOperatingSystem('Mac OS X'));
        $this->assertSame(CpePlatform::ANDROID, CpePlatform::ofOperatingSystem('Android 14'));
        $this->assertNull(CpePlatform::ofOperatingSystem(''));
        $this->assertNull(CpePlatform::ofOperatingSystem('FreeBSD'));
        $this->assertNull(CpePlatform::ofOperatingSystem('Système maison'));
    }

    public function testAppliesIsPrudent(): void
    {
        $this->assertTrue(CpePlatform::applies([], CpePlatform::WINDOWS));
        $this->assertTrue(CpePlatform::applies(['linux'], null), 'Système inconnu : rattachée.');
        $this->assertTrue(CpePlatform::applies(['linux'], CpePlatform::LINUX));
        $this->assertFalse(CpePlatform::applies(['linux', 'macos'], CpePlatform::WINDOWS));

        $this->assertTrue(CpePlatform::noneApplies(['linux'], ['windows', 'windows']));
        $this->assertFalse(CpePlatform::noneApplies(['linux'], ['windows', 'linux']));
        $this->assertFalse(CpePlatform::noneApplies(['linux'], ['windows', null]), 'Un système inconnu suffit.');
        $this->assertFalse(CpePlatform::noneApplies(['linux'], []), 'Sans machine : rien à conclure.');
        $this->assertFalse(CpePlatform::noneApplies([], ['windows']));
    }

    public function testEncodingAndUnion(): void
    {
        $this->assertSame('linux,macos', CpePlatform::encode(['macos', 'linux', 'linux', '']));
        $this->assertSame(['linux', 'macos'], CpePlatform::decode('macos, linux'));
        $this->assertSame([], CpePlatform::decode(''));
        $this->assertSame([], CpePlatform::decode(null));
        $this->assertSame(['linux', 'macos'], CpePlatform::union([['linux'], ['macos', 'linux']]));
        $this->assertSame([], CpePlatform::union([['linux'], []]), 'Une version visant tous les systèmes.');
        $this->assertSame('macOS', CpePlatform::label('macos'));
    }
}
