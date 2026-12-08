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

namespace GlpiPlugin\Grcmanager\Tests\Services\Oscal;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1382 : application d'un profil OSCAL 1.2.3 à un référentiel personnalisé. Les exemples
 * viennent du NIST (tests/fixtures/oscal, usnistgov/oscal-content) ; les autres données sont fictives.
 */
final class OscalProfileImportTest extends TestCase
{
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/oscal/' . $name);
    }

    /**
     * Exigences enregistrées après l'import d'un catalogue (comme CustomFrameworkImportBlock).
     *
     * @return list<array<string, mixed>>
     */
    private static function requirementsFromCatalog(string $json): array
    {
        $rows = OscalCatalogImport::parse($json, array_keys(ControlCatalogDefaults::CONTROLS))['rows'];
        $requirements = [];
        foreach (CustomFrameworkSync::plan([], $rows) as $index => $step) {
            $requirements[] = self::requirement($index + 1, (string) $step['code'], [
                'oscal_id'     => (string) $step['fields']['oscal_id'],
                'oscal_parent' => (string) $step['fields']['oscal_parent'],
                'oscal_params' => (string) $step['fields']['oscal_params'],
            ]);
        }

        return $requirements;
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function requirement(int $id, string $code, array $extra = []): array
    {
        return $extra + [
            'id'                => $id,
            'code'              => $code,
            'title'             => 'Requirement ' . $code,
            'oscal_id'          => '',
            'oscal_parent'      => '',
            'oscal_params'      => '',
            'status'            => '',
            'comment'           => '',
            'profile_selection' => '',
            'profile_values'    => '',
        ];
    }

    /**
     * Profil minimal valide.
     *
     * @param array<string, mixed>      $import
     * @param array<string, mixed>|null $modify
     */
    private static function profile(array $import, ?array $modify = null): string
    {
        $profile = [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('Fictitious baseline', '2', '2026-12-08T09:30:00Z'),
            'imports'  => [['href' => '#0b6c3a51-2d4e-4f5a-8b9c-0d1e2f3a4b5c'] + $import],
        ];
        if ($modify !== null) {
            $profile['modify'] = $modify;
        }

        return OscalBuilder::encode(['profile' => $profile]);
    }

    /**
     * @param array<string, mixed> $plan
     * @return array<string, string> code => sélection
     */
    private static function selections(array $plan): array
    {
        return array_column($plan['steps'], 'selection', 'code');
    }

    public function testOfficialExamplesAreValid(): void
    {
        foreach (
            [
                'basic_select_with_id_profile.json',
                'basic_select_with_match_profile.json',
                'NIST_SP-800-53_rev5_LOW-baseline_profile.json',
            ] as $file
        ) {
            self::assertSame([], OscalProfileImport::parse(self::fixture($file))['errors'], $file);
        }
    }

    public function testCatalogImportKeepsOscalIdentifiers(): void
    {
        $requirements = self::requirementsFromCatalog(self::fixture('fictitious_catalog.json'));
        $byId = array_column($requirements, null, 'oscal_id');

        self::assertArrayHasKey('s1.1.1', $byId);
        self::assertSame('', $byId['s1.1.1']['oscal_parent']);
        self::assertSame(
            ['s1.1.1-prm1', 's1.1.1-prm_2'],
            array_keys(OscalProfileImport::decode($byId['s1.1.1']['oscal_params']))
        );
    }

    /**
     * Exemple officiel : motif « s*.2 » et identifiant s1.1.1 retenus, s2.1.2 exclu (l'exclusion
     * l'emporte), libellé du paramètre s1.1.1-prm_2 redéfini, une modification de texte ignorée.
     */
    public function testOfficialSelectWithIdProfile(): void
    {
        $requirements = self::requirementsFromCatalog(self::fixture('fictitious_catalog.json'));
        $profile = OscalProfileImport::parse(self::fixture('basic_select_with_id_profile.json'));
        $plan = OscalProfileImport::plan($requirements, $profile);
        $byId = array_column($plan['steps'], null, 'code');
        $selection = [];
        foreach ($requirements as $index => $requirement) {
            $selection[$requirement['oscal_id']] = $plan['steps'][$index]['selection'];
        }

        self::assertSame(OscalProfileImport::SELECTED, $selection['s1.1.1']);
        self::assertSame(OscalProfileImport::SELECTED, $selection['s1.1.2']);
        self::assertSame(OscalProfileImport::EXCLUDED, $selection['s2.1.1']);
        self::assertSame(OscalProfileImport::EXCLUDED, $selection['s2.1.2']);
        self::assertSame(1, $profile['alters']);
        self::assertSame([], $plan['unknown_ids']);
        $s111 = $plan['steps'][array_search('s1.1.1', array_column($requirements, 'oscal_id'), true)];
        self::assertSame(
            ['s1.1.1-prm_2' => ['label' => 'a duration (maximum 30 minutes)', 'value' => '']],
            $s111['values']
        );
        self::assertSame(1, $plan['summary']['parameters']);
        self::assertCount(count($requirements), $byId);
    }

    public function testNistLowBaselineWithIdsAndUnknownControls(): void
    {
        // Extrait fictif d'un référentiel importé : codes au format du catalogue SP 800-53.
        $requirements = [
            self::requirement(1, 'AC-1', ['oscal_id' => 'ac-1']),
            self::requirement(2, 'AC-2', ['oscal_id' => 'ac-2']),
            self::requirement(3, 'AC-2(1)', ['oscal_id' => 'ac-2.1', 'oscal_parent' => 'ac-2']),
            self::requirement(4, 'AC-4', ['oscal_id' => 'ac-4']),
            self::requirement(5, 'AT-2(2)', ['oscal_id' => 'at-2.2', 'oscal_parent' => 'at-2']),
        ];
        $profile = OscalProfileImport::parse(self::fixture('NIST_SP-800-53_rev5_LOW-baseline_profile.json'));
        $plan = OscalProfileImport::plan($requirements, $profile);

        self::assertSame(
            ['AC-1' => 'selected', 'AC-2' => 'selected', 'AC-2(1)' => 'excluded', 'AC-4' => 'excluded',
                'AT-2(2)' => 'selected'],
            self::selections($plan)
        );
        // Les autres mesures de la ligne de base sont signalées, pas inventées.
        self::assertContains('ac-3', $plan['unknown_ids']);
        self::assertNotContains('ac-1', $plan['unknown_ids']);
    }

    public function testParentsChildrenAndExclusionWins(): void
    {
        $requirements = [
            self::requirement(1, 'P', ['oscal_id' => 'p']),
            self::requirement(2, 'P.1', ['oscal_id' => 'p.1', 'oscal_parent' => 'p']),
            self::requirement(3, 'P.2', ['oscal_id' => 'p.2', 'oscal_parent' => 'p']),
            self::requirement(4, 'Q', ['oscal_id' => 'q']),
            self::requirement(5, 'Q.1', ['oscal_id' => 'q.1', 'oscal_parent' => 'q']),
        ];
        // Une enfant retenue fait retenir sa parente ; sans with-child-controls, pas les enfants.
        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile([
            'include-controls' => [['with-ids' => ['p.1', 'q']]],
        ])));
        self::assertSame(
            ['P' => 'selected', 'P.1' => 'selected', 'P.2' => 'excluded', 'Q' => 'selected', 'Q.1' => 'excluded'],
            self::selections($plan)
        );

        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile([
            'include-controls' => [['with-ids' => ['p'], 'with-child-controls' => 'yes']],
            'exclude-controls' => [['with-ids' => ['p.2']]],
        ])));
        self::assertSame(
            ['P' => 'selected', 'P.1' => 'selected', 'P.2' => 'excluded', 'Q' => 'excluded', 'Q.1' => 'excluded'],
            self::selections($plan)
        );

        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile([
            'include-all'      => new \stdClass(),
            'exclude-controls' => [['matching' => [['pattern' => '?.1']]]],
        ])));
        self::assertSame(
            ['P' => 'selected', 'P.1' => 'excluded', 'P.2' => 'selected', 'Q' => 'selected', 'Q.1' => 'excluded'],
            self::selections($plan)
        );
    }

    public function testCsvFrameworkIsMatchedByCode(): void
    {
        $requirements = [self::requirement(1, 'GRP-01'), self::requirement(2, 'GRP-02')];
        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile([
            'include-controls' => [['with-ids' => ['grp-01']]],
        ])));

        self::assertSame(['GRP-01' => 'selected', 'GRP-02' => 'excluded'], self::selections($plan));
    }

    public function testStatusesAndJustificationsAreNeverOverwritten(): void
    {
        $requirements = [
            self::requirement(1, 'A', ['oscal_id' => 'a']),
            // Exclue, non évaluée : proposée non applicable, justification à écrire.
            self::requirement(2, 'B', ['oscal_id' => 'b']),
            // Exclue, déjà évaluée : le statut reste.
            self::requirement(3, 'C', ['oscal_id' => 'c', 'status' => 'compliant']),
            // Exclue, non évaluée mais déjà commentée : non applicable, sans justification à écrire.
            self::requirement(4, 'D', ['oscal_id' => 'd', 'comment' => 'Out of scope: no wireless network']),
            // Retenue, exclue par le profil précédent sans justification : de nouveau non évaluée.
            self::requirement(5, 'E', ['oscal_id' => 'e', 'status' => 'not_applicable',
                'profile_selection' => 'excluded']),
            // Retenue mais non applicable justifiée à la main : rien ne change.
            self::requirement(6, 'F', ['oscal_id' => 'f', 'status' => 'not_applicable',
                'comment' => 'Decided by the board', 'profile_selection' => 'excluded']),
        ];
        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile([
            'include-controls' => [['with-ids' => ['a', 'e', 'f']]],
        ])));
        $steps = array_column($plan['steps'], null, 'code');

        self::assertSame('', $steps['A']['status']);
        self::assertSame('not_applicable', $steps['B']['status']);
        self::assertTrue($steps['B']['justify']);
        self::assertSame('compliant', $steps['C']['status']);
        self::assertFalse($steps['C']['justify']);
        self::assertSame('not_applicable', $steps['D']['status']);
        self::assertFalse($steps['D']['justify']);
        self::assertSame('', $steps['E']['status']);
        self::assertSame('not_applicable', $steps['F']['status']);
        self::assertSame(
            ['selected' => 3, 'excluded' => 3, 'not_applicable' => 2, 'back_to_none' => 1, 'kept' => 1,
                'justify' => 1, 'parameters' => 0, 'changed' => 6],
            $plan['summary']
        );
        // Le plan ne transporte jamais de commentaire : la justification reste celle écrite.
        foreach ($plan['steps'] as $step) {
            self::assertArrayNotHasKey('comment', $step);
        }
    }

    public function testParameterValuesAndChoices(): void
    {
        $requirements = [
            self::requirement(1, 'A', [
                'oscal_id'     => 'a',
                'oscal_params' => '{"a_prm_1":"frequency","a_prm_2":"roles"}',
            ]),
        ];
        $plan = OscalProfileImport::plan($requirements, OscalProfileImport::parse(self::profile(
            ['include-all' => new \stdClass()],
            ['set-parameters' => [
                ['param-id' => 'a_prm_1', 'values' => ['every year']],
                ['param-id' => 'a_prm_2', 'select' => ['how-many' => 'one-or-more', 'choice' => ['CISO', 'DPO']]],
                ['param-id' => 'a_prm_1', 'values' => ['every six months']],
                ['param-id' => 'zz_prm', 'values' => ['ignored']],
            ]]
        )));

        self::assertSame(
            ['a_prm_1' => ['label' => 'frequency', 'value' => 'every six months'],
                'a_prm_2' => ['label' => 'roles', 'value' => 'CISO ; DPO']],
            $plan['steps'][0]['values']
        );
        self::assertSame(['zz_prm'], $plan['unknown_params']);
        self::assertSame(
            $plan['steps'][0]['values'],
            OscalProfileImport::decode($plan['steps'][0]['values_json'])
        );
    }

    public function testReapplyingChangesNothing(): void
    {
        $requirements = [
            self::requirement(1, 'A', ['oscal_id' => 'a']),
            self::requirement(2, 'B', ['oscal_id' => 'b']),
        ];
        $profile = OscalProfileImport::parse(self::profile(['include-controls' => [['with-ids' => ['a']]]]));
        $plan = OscalProfileImport::plan($requirements, $profile);
        foreach ($plan['steps'] as $index => $step) {
            $requirements[$index]['status'] = $step['status'];
            $requirements[$index]['profile_selection'] = $step['selection'];
            $requirements[$index]['profile_values'] = $step['values_json'];
        }

        self::assertSame(0, OscalProfileImport::plan($requirements, $profile)['summary']['changed']);
    }

    public function testInvalidDocumentsGiveNoSelection(): void
    {
        self::assertSame(
            [OscalCatalogImport::ERROR_INVALID_JSON],
            array_column(OscalProfileImport::parse('{not json')['errors'], 'reason')
        );
        self::assertSame(
            [OscalProfileImport::ERROR_NOT_PROFILE],
            array_column(OscalProfileImport::parse(self::fixture('fictitious_catalog.json'))['errors'], 'reason')
        );
        // Identifiant hors du type « token » du schéma : refusé, rien n'est lu.
        $parsed = OscalProfileImport::parse(self::profile(['include-controls' => [['with-ids' => ['1 bad id']]]]));
        self::assertNotSame([], $parsed['errors']);
        self::assertSame(
            [OscalProfileImport::ERROR_SCHEMA],
            array_values(array_unique(array_column($parsed['errors'], 'reason')))
        );
        self::assertSame([], $parsed['imports']);
    }

    public function testProfileGivenAsCatalogIsRecognised(): void
    {
        self::assertSame(
            [OscalCatalogImport::ERROR_IS_PROFILE],
            array_column(
                OscalCatalogImport::parse(self::fixture('basic_select_with_id_profile.json'), [])['errors'],
                'reason'
            )
        );
    }
}
