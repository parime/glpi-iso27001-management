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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\LegacyRegisterMapper;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1494 : traitement de dporegister ou de gdprropa traduit en fiche GRC. Libellés fictifs
 * fixés par le test (aucune dépendance à la langue). Données fictives.
 */
final class LegacyRegisterMapperTest extends TestCase
{
    /**
     * @return array<string, array<string, string>>
     */
    private static function labels(): array
    {
        return [
            'subjects'   => ['employees' => 'Employees', 'customers' => 'Customers', 'other' => 'Other'],
            'categories' => ['identity' => 'Identity and contact details', 'financial' => 'Financial data',
                'other' => 'Other'],
            'sensitive'  => ['health' => 'Health data', 'biometric' => 'Biometric data'],
        ];
    }

    public function testFullRecordIsMapped(): void
    {
        $record = LegacyRegisterMapper::record([
            'name'       => '  Paie  ',
            'purpose'    => 'Payer les salaries',
            'legal'      => ['Article 6-1-b', '', 'Norme simplifiee 46', 'Article 6-1-b'],
            'categories' => [
                ['name' => 'Identity', 'comment' => 'Nom, prenom', 'retention' => '5 ans', 'recipient' => 'Service RH'],
                ['name' => 'Health data', 'sensitive' => true, 'transfer' => true, 'countries' => 'Suisse'],
                ['name' => 'Habitudes', 'sensitive' => true, 'recipient' => 'Service RH'],
                ['name' => ''],
            ],
            'subjects'   => ['Employees', 'Visiteurs', '', ['x']],
            'security'   => ['Sauvegarde', 'Sauvegarde', 'Chiffrement'],
            'joint'      => ['Partenaire fictif', 'Autre partenaire'],
            'retention'  => 'Duree du contrat',
            'items'      => [
                ['itemtype' => 'Software', 'items_id' => 3],
                ['itemtype' => 'Software', 'items_id' => 3],
                ['itemtype' => 'Supplier', 'items_id' => 0],
                'invalide',
            ],
        ], self::labels());

        $this->assertSame([
            'name'                   => 'Paie',
            'purpose'                => 'Payer les salaries',
            'legal_basis_detail'     => 'Article 6-1-b; Norme simplifiee 46',
            'data_subjects'          => ['employees', 'other'],
            'data_categories'        => ['identity', 'other'],
            'sensitive_data'         => ['health'],
            'data_details'           => "Identity : Nom, prenom\nHealth data\nHabitudes",
            'retention_period'       => "Duree du contrat\nIdentity : 5 ans",
            'recipients'             => 'Service RH',
            'security_measures'      => "Sauvegarde\nChiffrement",
            'controller_name'        => 'Partenaire fictif, Autre partenaire',
            'transfers_outside_eu'   => 1,
            'transfer_countries'     => 'Suisse',
            'role'                   => 'joint_controller',
            '_items'                 => [['itemtype' => 'Software', 'items_id' => 3]],
        ], $record);
    }

    public function testEmptyRecordKeepsOnlyItsName(): void
    {
        $this->assertSame(['name' => 'Seul'], LegacyRegisterMapper::record(['name' => 'Seul'], []));
        $this->assertSame([], LegacyRegisterMapper::record(['categories' => 'pas une liste'], []));
    }

    public function testRetentionAndMatching(): void
    {
        $units = ['y' => 'Y%d', 'm' => 'M%d'];
        $this->assertSame('Y5', LegacyRegisterMapper::retention(5, 'y', $units));
        $this->assertSame('', LegacyRegisterMapper::retention(0, 'y', $units));
        $this->assertSame('', LegacyRegisterMapper::retention(3, 'd', $units));

        $labels = self::labels()['categories'];
        $this->assertSame('identity', LegacyRegisterMapper::match('identity', $labels, 'other'));
        $this->assertSame('financial', LegacyRegisterMapper::match('Financial data (bank)', $labels, 'other'));
        $this->assertSame('identity', LegacyRegisterMapper::match('IDENTITÉ', ['identity' => 'Identité'], ''));
        $this->assertSame('other', LegacyRegisterMapper::match('Fin', $labels, 'other'));
        $this->assertSame('', LegacyRegisterMapper::match('  ', $labels, ''));
        $this->assertSame('', LegacyRegisterMapper::match('x', ['k' => ''], ''));
        $this->assertSame("a\nb", LegacyRegisterMapper::lines([' a ', 'b', 'a', null, ['x']]));
    }
}
