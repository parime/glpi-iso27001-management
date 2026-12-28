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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scope;

use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1863 : règles du périmètre du SMSI (contrôle des éléments, empreinte, changements, revue,
 * cohérence).
 */
final class IsmsScopeRulesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function scope(string $statement = 'PHPUnit périmètre Exemple'): array
    {
        return [
            'statement'            => $statement,
            'boundaries_org'       => 'PHPUnit DSI',
            'boundaries_physical'  => '',
            'boundaries_technical' => '',
            'items'                => [
                ['kind' => 'included', 'itemtype' => 'Location', 'items_id' => 4, 'name' => 'Siège Exemple',
                    'label' => ''],
                ['kind' => 'excluded', 'itemtype' => '', 'items_id' => 0, 'name' => '', 'label' => 'Filiale Exemple',
                    'justification' => 'Système de management propre'],
                ['kind' => 'interface', 'itemtype' => 'Supplier', 'items_id' => 9, 'name' => 'Hébergeur Exemple',
                    'label' => '', 'nature' => 'Hébergement'],
            ],
        ];
    }

    public function testValidateItem(): void
    {
        $this->assertSame(Rules::ERROR_NONE, Rules::validateItem('included', 'Location', 3, '', '', ''));
        $this->assertSame(Rules::ERROR_NONE, Rules::validateItem('included', '', 0, 'Texte libre', '', ''));
        $this->assertSame(Rules::ERROR_KIND, Rules::validateItem('other', 'Location', 3, '', '', ''));
        $this->assertSame(Rules::ERROR_TARGET, Rules::validateItem('included', '', 0, '  ', '', ''));
        // Type d'objet inconnu : vaut texte libre, donc refusé sans texte.
        $this->assertSame(Rules::ERROR_TARGET, Rules::validateItem('included', 'User', 3, '', '', ''));
        $this->assertSame(Rules::ERROR_JUSTIFICATION, Rules::validateItem('excluded', 'Location', 3, '', ' ', ''));
        $this->assertSame(Rules::ERROR_NONE, Rules::validateItem('excluded', 'Location', 3, '', 'Motif', ''));
        $this->assertSame(Rules::ERROR_NATURE, Rules::validateItem('interface', 'Supplier', 3, '', '', ''));
        $this->assertSame(Rules::ERROR_NONE, Rules::validateItem('interface', 'Supplier', 3, '', '', 'Échange'));
    }

    public function testMissingAndCount(): void
    {
        $this->assertSame([Rules::MISSING_STATEMENT, Rules::MISSING_INCLUDED], Rules::missing([]));
        $this->assertSame([], Rules::missing(self::scope()));
        $this->assertSame([Rules::MISSING_STATEMENT], Rules::missing(self::scope(' ')));
        $this->assertSame(1, Rules::count(self::scope(), Rules::KIND_EXCLUDED));
    }

    public function testFingerprintIgnoresNamesOrderAndSpaces(): void
    {
        $this->assertSame('', Rules::fingerprint([]));
        $scope = self::scope();
        $fingerprint = Rules::fingerprint($scope);
        $this->assertSame(64, strlen($fingerprint));

        $renamed = $scope;
        $renamed['items'][0]['name'] = 'Siège renommé';
        $renamed['items'] = array_reverse($renamed['items']);
        $renamed['statement'] = "PHPUnit  périmètre\nExemple ";
        $this->assertSame($fingerprint, Rules::fingerprint($renamed));

        $justified = $scope;
        $justified['items'][1]['justification'] = 'Autre motif';
        $this->assertNotSame($fingerprint, Rules::fingerprint($justified));
        $this->assertNotSame($fingerprint, Rules::fingerprint(self::scope('Autre déclaration')));
    }

    public function testChanges(): void
    {
        $before = self::scope();
        $after = self::scope('Nouvelle déclaration');
        array_pop($after['items']);
        $after['items'][] = [
            'kind' => 'included', 'itemtype' => 'Group', 'items_id' => 2, 'name' => 'Équipe', 'label' => '',
        ];
        $changes = Rules::changes($before, $after);
        $this->assertSame(['statement'], $changes['texts']);
        $this->assertCount(1, $changes['added']);
        $this->assertSame('Group', $changes['added'][0]['itemtype']);
        $this->assertCount(1, $changes['removed']);
        $this->assertSame('interface', $changes['removed'][0]['kind']);
        $this->assertSame(3, Rules::changeCount($changes));
        $this->assertSame(0, Rules::changeCount(Rules::changes($before, $before)));
        // Sans version de référence, tout est nouveau.
        $this->assertCount(3, Rules::changes(null, $before)['added']);
    }

    public function testReviewDates(): void
    {
        $this->assertSame(12, Rules::normalizeReviewMonths(null));
        $this->assertSame(1, Rules::normalizeReviewMonths(0));
        $this->assertSame(36, Rules::normalizeReviewMonths('99'));
        $this->assertSame('2031-03-15', Rules::nextReviewDate('2030-03-15'));
        $this->assertSame('2030-09-15', Rules::nextReviewDate('2030-03-15', 6));
        $this->assertSame('2031-01-01', Rules::chosenReviewDate('2031-01-01', '2030-03-15'));
        $this->assertSame('2030-09-15', Rules::chosenReviewDate('2029-01-01', '2030-03-15', 6));
        $this->assertSame('2031-03-15', Rules::chosenReviewDate('pas une date', '2030-03-15'));
    }

    public function testConsistencyHelpers(): void
    {
        $scope = self::scope();
        $this->assertSame([9], Rules::objectIds($scope, Rules::KIND_INTERFACE, 'Supplier'));
        $this->assertSame([], Rules::objectIds($scope, Rules::KIND_INCLUDED, 'Supplier'));
        $this->assertSame([3, 5], Rules::missingSuppliers([5, 9, 3, 5], [9]));
    }
}
