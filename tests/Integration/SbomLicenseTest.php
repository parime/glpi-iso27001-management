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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Appliance;
use GlpiPlugin\Grcmanager\Install\SbomLicenseTables;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\SbomLicense;
use GlpiPlugin\Grcmanager\Services\Sbom\LicensePolicyRules as Rules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1446 : règles de licence, constats par composant d'un SBOM importé, dérogation rattachée
 * et encadré de la mesure A.5.32 (données fictives, aucun appel réseau).
 */
final class SbomLicenseTest extends GrcmanagerIntegrationTestCase
{
    public function testRulesFindingsAndWaiver(): void
    {
        global $DB;

        $saved = SbomLicense::getPolicy();
        $policy = SbomLicense::setPolicy([
            'default' => Rules::REVIEW,
            'rules'   => ['mit' => Rules::ALLOWED, 'Apache-2.0' => Rules::ALLOWED, 'AGPL-3.0-only' => Rules::FORBIDDEN],
        ]);
        $this->assertSame(
            ['AGPL-3.0-only' => Rules::FORBIDDEN, 'Apache-2.0' => Rules::ALLOWED, 'MIT' => Rules::ALLOWED],
            $policy['rules']
        );

        $suffix = (string) random_int(1000, 9999);
        $appliance = (int) (new Appliance())->add(['name' => 'PhpUnitDemo licences ' . $suffix, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $appliance);
        $component = static fn (string $ref, string $name, string $version, array $licenses): array => [
            'bom-ref' => $ref, 'name' => $name, 'version' => $version, 'licenses' => $licenses,
        ];
        $sbom = (string) json_encode([
            'bomFormat' => 'CycloneDX', 'specVersion' => '1.6',
            'components' => [
                $component('a', 'demo-allowed', '1.0.0', [['license' => ['id' => 'MIT']]]),
                $component('b', 'demo-choice', '2.0.0', [['expression' => 'AGPL-3.0-only OR Apache-2.0']]),
                $component('c', 'demo-forbidden', '3.1.0', [['license' => ['id' => 'AGPL-3.0-only']]]),
                $component('d', 'demo-review', '0.9.0', [['license' => ['id' => 'BSD-3-Clause']]]),
                ['bom-ref' => 'e', 'name' => 'demo-none', 'version' => '1.2.3'],
            ],
        ]);
        $result = ProductSbom::importSbom($appliance, '5.0.0', $sbom, 'licences.cdx.json');
        $this->assertSame('', $result['error']);
        $row = ProductSbom::sboms($appliance)[0];
        $components = ProductSbom::components((int) $row['id']);

        $found = SbomLicense::forSbom($components, SbomLicense::waiverLinks($appliance));
        $byName = array_column($found['by_component'], 'status', 'name');
        $this->assertSame(Rules::ALLOWED, $byName['demo-allowed']);
        $this->assertSame(Rules::ALLOWED, $byName['demo-choice'], 'OR: the organisation chooses Apache-2.0');
        $this->assertSame(Rules::FORBIDDEN, $byName['demo-forbidden']);
        $this->assertSame(Rules::REVIEW, $byName['demo-review']);
        $this->assertSame(Rules::NONE, $byName['demo-none']);
        $this->assertSame(1, $found['counts'][Rules::FORBIDDEN]);
        $this->assertSame('demo-forbidden', $found['issues'][0]['name'], 'Forbidden licences first');

        // Dérogation validée et en cours : le composant interdit est couvert, pour sa version seulement.
        $waiverId = (int) (new Waiver())->add([
            'name'       => 'PhpUnitDemo licence waiver ' . $suffix,
            'date_begin' => date('Y-m-d', strtotime('-1 day')),
            'date_end'   => date('Y-m-d', strtotime('+90 days')),
            'users_id'   => 2,
        ]);
        $this->assertGreaterThan(0, $waiverId);
        $DB->update(Waiver::getTable(), ['status' => 'approved'], ['id' => $waiverId]);
        $this->assertSame('component', SbomLicense::linkWaiver($appliance, ' ', '', $waiverId));
        $this->assertSame('waiver', SbomLicense::linkWaiver($appliance, 'demo-forbidden', '', 0));
        $this->assertSame('', SbomLicense::linkWaiver($appliance, 'demo-forbidden', '3.1.0', $waiverId));
        $this->assertSame(
            '',
            SbomLicense::linkWaiver($appliance, 'demo-forbidden', '3.1.0', $waiverId),
            'Replaced, not duplicated'
        );
        $this->assertSame(1, countElementsInTable(SbomLicenseTables::WAIVERS, ['appliances_id' => $appliance]));

        $links = SbomLicense::waiverLinks($appliance);
        $this->assertTrue($links[0]['active']);
        $found = SbomLicense::forSbom($components, $links);
        $byName = array_column($found['by_component'], null, 'name');
        $this->assertSame(Rules::WAIVED, $byName['demo-forbidden']['status']);
        $this->assertSame(Rules::FORBIDDEN, $byName['demo-forbidden']['base']);
        $this->assertSame(0, $found['counts'][Rules::FORBIDDEN]);
        $other = SbomLicense::forSbom([['id' => 1, 'name' => 'demo-forbidden', 'version' => '3.2.0',
            'licenses' => 'AGPL-3.0-only']], $links);
        $this->assertSame(
            Rules::FORBIDDEN,
            $other['by_component'][1]['status'],
            'The waiver covers version 3.1.0 only'
        );

        // Encadré de la mesure A.5.32.
        $evidence = SbomLicense::evidence('A.5.32');
        $this->assertNotNull($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['products']);
        $this->assertGreaterThanOrEqual(1, $evidence['counts'][Rules::WAIVED]);
        $this->assertNull(SbomLicense::evidence('A.8.8'));

        $this->assertSame($appliance, SbomLicense::applianceOfLink((int) $links[0]['id']));
        SbomLicense::unlinkWaiver((int) $links[0]['id']);
        $this->assertSame([], SbomLicense::waiverLinks($appliance));

        ProductSbom::deleteSbom((int) $row['id']);
        SbomLicense::setPolicy($saved);
    }
}
