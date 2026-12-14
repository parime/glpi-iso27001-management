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

use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterLayout;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilSheetBuilder;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1494 : registre au format du modèle de la CNIL et acteurs du registre. Libellés passés
 * vides : les clés sont écrites telles quelles (aucune dépendance à la langue). Données fictives.
 */
final class CnilRegisterLayoutTest extends TestCase
{
    /**
     * @return array<string, array<string, string>>
     */
    private static function actors(): array
    {
        $actors = array_fill_keys(RegisterActors::ROLES, RegisterActors::blank());
        $actors['controller'] = ['lastname' => 'Martin', 'firstname' => 'Alice', 'address' => '1 rue Exemple',
            'postcode' => '75000', 'town' => 'Paris', 'country' => 'France', 'phone' => '0100000000',
            'email' => 'direction@example.org'] + RegisterActors::blank();
        $actors['dpo'] = ['lastname' => 'Durand', 'company' => 'Cabinet fictif', 'email' => 'dpo@example.org']
            + RegisterActors::blank();

        return $actors;
    }

    /**
     * @return array<string, mixed>
     */
    private static function record(array $overrides = []): array
    {
        return $overrides + [
            'name'                   => 'Gestion de la paie',
            'reference'              => 'T-001',
            'created'                => '2025-01-02',
            'updated'                => '2025-03-04',
            'role'                   => 'controller',
            'controller_name'        => '',
            'purpose'                => 'Payer les salaries',
            'sub_purposes'           => ['Calcul des remunerations', 'Declarations sociales'],
            'categories'             => ['identity', 'financial'],
            'sensitive'              => ['health'],
            'subjects'               => ['Salaries'],
            'data_details'           => 'Nom, RIB',
            'retention'              => '5 ans',
            'recipients'             => ['Service RH', 'Organismes sociaux'],
            'security'               => ['Sauvegarde', 'Controle d acces'],
            'transfers'              => true,
            'transfer_recipient'     => 'Banque fictive',
            'transfer_countries'     => 'Andorre',
            'safeguard'              => 'scc',
            'transfer_documentation' => 'Contrat du 01/02/2025',
        ];
    }

    public function testModelIsCitedWithDateAndOfficialLinks(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', CnilRegisterLayout::MODEL_DATE);
        $this->assertStringStartsWith('https://www.cnil.fr/', CnilRegisterLayout::MODEL_PAGE_URL);
        $this->assertStringEndsWith('.ods', CnilRegisterLayout::MODEL_FILE_URL);
    }

    public function testListSheetHeadsWithActorsThenOneRowPerActivity(): void
    {
        $rows = CnilRegisterLayout::listSheet(self::actors(), [
            self::record(),
            self::record(['name' => 'Annuaire', 'reference' => 'T-002', 'sensitive' => [], 'categories' => [],
                'sub_purposes' => [], 'purpose' => 'Contacts']),
            self::record(['name' => 'Mutuelle', 'sensitive' => [], 'categories' => ['national_id']]),
        ], []);

        $this->assertSame('list.controller', $rows[0][0]);
        $this->assertSame('Martin', $rows[0][2]);
        $this->assertSame('Alice', $rows[0][4]);
        $this->assertSame('direction@example.org', $rows[0][8]);
        $this->assertSame('75000', $rows[1][2]);
        $this->assertSame('Cabinet fictif', $rows[4][6]);
        $this->assertSame('dpo@example.org', $rows[5][8]);
        $this->assertSame('list.name', $rows[7][0]);
        $this->assertCount(8 + 3, $rows);

        $this->assertSame(['Gestion de la paie', 'T-001', '2025-01-02', '2025-03-04',
            'Payer les salaries, Calcul des remunerations, Declarations sociales', null, null, 'yes'], $rows[8]);
        $this->assertSame('Contacts', $rows[9][4]);
        $this->assertSame('no', $rows[9][7]);
        // Numéro de sécurité sociale : donnée sensible au sens du modèle.
        $this->assertSame('yes', $rows[10][7]);
    }

    public function testRecordSheetFollowsTheTemplateSections(): void
    {
        $sheet = CnilRegisterLayout::recordSheet(self::record(), self::actors(), ['sheet.sub_purpose' => 'Sub %d']);
        $rows = $sheet['rows'];
        $labels = array_map(static fn (array $row): string => (string) ($row[0] ?? ''), $rows);

        $this->assertSame('T-001', $rows[0][7]);
        $this->assertContains(0, $sheet['titles']);
        $controller = $rows[array_search('sheet.controller', $labels, true)];
        $this->assertSame(['sheet.controller', 'Alice Martin', '1 rue Exemple', '75000', 'Paris', 'France',
            '0100000000', 'direction@example.org'], $controller);
        $this->assertSame('Cabinet fictif', $rows[array_search('sheet.dpo_company', $labels, true)][1]);
        $this->assertSame('', $rows[array_search('sheet.joint_controllers', $labels, true)][1]);

        // Sous-finalités : toujours au moins cinq lignes, comme dans le modèle.
        $this->assertSame('Calcul des remunerations', $rows[array_search('Sub 1', $labels, true)][1]);
        $this->assertNull($rows[array_search('Sub 5', $labels, true)][1]);

        $identity = $rows[array_search('data.identity', $labels, true)];
        $this->assertSame(['data.identity', 'Nom, RIB', null, null, '5 ans'], $identity);
        $this->assertSame('', $rows[array_search('data.financial', $labels, true)][1]);
        $this->assertContains('data.health', $labels);

        $this->assertSame([null, null, null, 'Organismes sociaux'], array_slice(
            $rows[array_search('sheet.recipient_n', $labels, true) + 1],
            1
        ));
        $transfer = $rows[array_search('sheet.transfer_n', $labels, true)];
        $this->assertSame(['sheet.transfer_n', 'Banque fictive', 'Andorre', 'safeguard.scc', null,
            'Contrat du 01/02/2025'], $transfer);
    }

    public function testProcessorAndJointControllerNameTheOtherController(): void
    {
        $processor = CnilRegisterLayout::recordSheet(
            self::record(['role' => 'processor', 'controller_name' => 'Client fictif', 'transfers' => false,
                'security' => [], 'subjects' => []]),
            self::actors(),
            []
        )['rows'];
        $labels = array_map(static fn (array $row): string => (string) ($row[0] ?? ''), $processor);
        $this->assertSame('Client fictif', $processor[array_search('sheet.controller', $labels, true)][1]);
        // Sections vides : une ligne numérotée vide reste, comme dans le modèle.
        $this->assertSame(['sheet.transfer_n'], $processor[array_search('sheet.transfer_n', $labels, true)]);
        $this->assertSame(['sheet.security_n'], $processor[array_search('sheet.security_n', $labels, true)]);

        $joint = CnilRegisterLayout::recordSheet(
            self::record(['role' => 'joint_controller', 'controller_name' => 'Partenaire fictif']),
            self::actors(),
            []
        )['rows'];
        $labels = array_map(static fn (array $row): string => (string) ($row[0] ?? ''), $joint);
        $this->assertSame('Partenaire fictif', $joint[array_search('sheet.joint_controllers', $labels, true)][1]);
        $this->assertSame('Alice Martin', $joint[array_search('sheet.controller', $labels, true)][1]);
    }

    public function testLinesDropBlankLines(): void
    {
        $this->assertSame(['Un', 'Deux'], CnilRegisterLayout::lines("  Un \r\n\n Deux\r"));
        $this->assertSame([], CnilRegisterLayout::lines(''));
    }

    public function testSheetBuilderTracksTitles(): void
    {
        $builder = new CnilSheetBuilder();
        $builder->row(['a']);
        $builder->blank();
        $builder->title(['b']);
        $this->assertSame([['a'], [], ['b']], $builder->rows());
        $this->assertSame([2], $builder->titles());
    }

    public function testActorsAreSanitisedAndInvalidEmailsReported(): void
    {
        $result = RegisterActors::sanitize([
            'controller' => ['lastname' => '  Martin ', 'email' => 'pas-une-adresse', 'unknown' => 'x'],
            'dpo'        => ['email' => 'dpo@example.org', 'postcode' => str_repeat('9', 50), 'town' => ['x']],
            'pirate'     => ['lastname' => 'x'],
        ]);
        $this->assertSame(['controller'], $result['invalid']);
        $this->assertSame('Martin', $result['values']['controller']['lastname']);
        $this->assertSame('', $result['values']['controller']['email']);
        $this->assertArrayNotHasKey('unknown', $result['values']['controller']);
        $this->assertArrayNotHasKey('pirate', $result['values']);
        $this->assertSame(32, mb_strlen($result['values']['dpo']['postcode']));
        $this->assertSame('', $result['values']['dpo']['town']);
        $this->assertTrue(RegisterActors::isEmpty($result['values']['representative']));

        $this->assertSame(RegisterActors::ROLES, array_keys(RegisterActors::sanitize('nimporte')['values']));
    }

    public function testNearestFilledActorWinsAndNamesFallBackToTheCompany(): void
    {
        $blank = array_fill_keys(RegisterActors::ROLES, RegisterActors::blank());
        $child = $blank;
        $child['dpo'] = ['lastname' => 'Enfant'] + RegisterActors::blank();
        $parent = self::actors();

        $actors = RegisterActors::pickNearest([$child, $parent]);
        $this->assertSame('Enfant', $actors['dpo']['lastname']);
        $this->assertSame('Martin', $actors['controller']['lastname']);
        $this->assertTrue(RegisterActors::isEmpty($actors['representative']));

        $this->assertSame('Alice Martin', RegisterActors::displayName($parent['controller']));
        $this->assertSame('Cabinet fictif', RegisterActors::displayName(['company' => 'Cabinet fictif']));
    }
}
