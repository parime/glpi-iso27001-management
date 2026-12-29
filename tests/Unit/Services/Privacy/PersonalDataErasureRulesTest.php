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

use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataErasureRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1824 : règles pures de l'anonymisation d'un compte GLPI. */
final class PersonalDataErasureRulesTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function patterns(): array
    {
        return [
            'défaut si vide'              => ['', Rules::DEFAULT_PATTERN],
            'défaut si non textuel'       => [['x'], Rules::DEFAULT_PATTERN],
            'modèle valide'               => ['ancien-{id}', 'ancien-{id}'],
            'espaces autour retirés'      => ['  ex.salarie {id} ', 'ex.salarie {id}'],
            'sans {id} : non unique'      => ['anonyme', Rules::DEFAULT_PATTERN],
            'deux {id}'                   => ['{id}-{id}', Rules::DEFAULT_PATTERN],
            'caractère interdit'          => ['<b>{id}</b>', Rules::DEFAULT_PATTERN],
            'accolade isolée'             => ['x{y}{id}', Rules::DEFAULT_PATTERN],
            'trop long'                   => [str_repeat('a', 100) . '{id}', Rules::DEFAULT_PATTERN],
        ];
    }

    #[DataProvider('patterns')]
    public function testPatternIsNormalized(mixed $pattern, string $expected): void
    {
        self::assertSame($expected, Rules::normalizePattern($pattern));
    }

    public function testLoginReplacesTheNumber(): void
    {
        self::assertSame('anonymized-42', Rules::login('', 42));
        self::assertSame('ex.42', Rules::login('ex.{id}', 42));
        self::assertTrue(Rules::isValidPattern('ex.{id}'));
        self::assertFalse(Rules::isValidPattern('ex'));
    }

    public function testAccountChangesOnlyWhatIsPersonalAndNotEmpty(): void
    {
        $account = [
            'id' => 7, 'name' => 'jdupont', 'realname' => 'Dupont', 'firstname' => 'Jean', 'phone' => '0102030405',
            'mobile' => '', 'comment' => null, 'is_active' => 1, 'language' => 'fr_FR', 'api_token' => 'secret',
            'entities_id' => 3,
        ];
        $changes = Rules::accountChanges($account, 'anonymized-7', 'X');

        self::assertSame([
            'name' => 'anonymized-7', 'realname' => 'X', 'firstname' => null, 'phone' => null,
            'api_token' => null, 'is_active' => 0,
        ], $changes);
    }

    public function testAccountAlreadyAnonymizedHasNothingLeft(): void
    {
        $account = ['name' => 'anonymized-7', 'realname' => 'X', 'firstname' => null, 'is_active' => 0];

        self::assertSame([], Rules::accountChanges($account, 'anonymized-7', 'X'));
    }

    public function testLogRowNameIsReplacedEverywhere(): void
    {
        $row = [
            'user_name' => 'Dupont Jean (7)',
            'old_value' => 'Martin Paul (8)',
            'new_value' => 'Dupont Jean (7)',
        ];

        self::assertSame(
            ['user_name' => 'X (7)', 'new_value' => 'X (7)'],
            Rules::rewriteLogRow($row, ['Dupont Jean'], 'X (7)', 7)
        );
    }

    public function testLogRowFormerNameOfThePersonIsReplaced(): void
    {
        $row = ['user_name' => 'Durand Jeanne (7)', 'old_value' => '', 'new_value' => ''];

        self::assertSame(['user_name' => 'X (7)'], Rules::rewriteLogRow($row, ['Dupont Jean'], 'X (7)', 7));
    }

    public function testLogRowOfSomeoneElseIsKept(): void
    {
        // Autre personne, autre numéro ; numéro qui commence pareil ; prise d'identité par quelqu'un d'autre.
        $authors = ['Martin Paul (8)', 'Martin Paul (70)', 'Martin Paul (8) impersonated by Durand Jeanne (7)'];
        foreach ($authors as $author) {
            $changes = Rules::rewriteLogRow(['user_name' => $author], ['Dupont Jean'], 'X (7)', 7);
            self::assertArrayNotHasKey('user_name', $changes, $author);
        }
    }

    public function testLogRowIgnoresANameWithoutTheNumber(): void
    {
        $row = ['user_name' => 'Dupont', 'old_value' => 'Dupont', 'new_value' => ''];

        self::assertSame([], Rules::rewriteLogRow($row, ['Dupont'], 'X (7)', 7));
    }

    public function testKnownNamesCoverLoginsAndFormerNames(): void
    {
        $names = Rules::knownNames(
            ['jdurand', 'jdupont'],
            ['Durand', 'Dupont'],
            ['Jeanne'],
            ['Durand J.', '', 'X'],
            ['X', 'anonymized-7']
        );
        self::assertEqualsCanonicalizing([
            'jdurand', 'jdupont', 'Durand', 'Dupont', 'Durand J.', 'Durand Jeanne', 'Jeanne Durand',
            'Dupont Jeanne', 'Jeanne Dupont',
        ], $names);
        self::assertSame(13, strlen($names[0]), 'Les plus longs d\'abord.');
        self::assertSame([], Rules::knownNames(['anonymized-7'], ['X'], [''], [], ['X', 'anonymized-7']));
    }

    public function testLoginAndFormerNamesAreReplacedInTheHistory(): void
    {
        $names = ['Durand Jeanne', 'jdurand', 'paul'];
        $rewrite = static fn (string $value, string $linked = ''): string => Rules::rewriteLogRow(
            ['new_value' => $value, 'itemtype_link' => $linked],
            $names,
            'X (7)',
            7
        )['new_value'] ?? $value;
        self::assertSame('X (7)', $rewrite('jdurand (7)', 'User'));
        self::assertSame('X (7)', $rewrite('Durand Jeanne (7)'));
        self::assertSame('Auteur : X (7)', $rewrite('Auteur : paul (7)'));

        // Rien d'autre ne change : autre numéro, autre mot, autre objet, texte libre.
        foreach (
            [
                'jdurand (8)', 'jdurand (77)', 'jdurand', 'Saint paul (7)', 'Jean-paul (7)', 'apaul (7)', 'Paul (7)',
                'paul est venu (7)',
            ] as $value
        ) {
            self::assertSame($value, $rewrite($value));
        }
        self::assertSame('paul (7)', $rewrite('paul (7)', 'Location'));

        // Prise d'identité sous un ancien nom : l'autre personne reste.
        self::assertSame(
            ['user_name' => 'Martin Paul (8) impersonated by X (7)'],
            Rules::rewriteLogRow(['user_name' => 'Martin Paul (8) impersonated by jdurand (7)'], $names, 'X (7)', 7)
        );
    }

    public function testFingerprintIgnoresOrderAndFollowsCounts(): void
    {
        $a = Rules::fingerprint(7, 'Dupont Jean (7)', ['account' => 3, 'emails' => 1]);

        self::assertSame($a, Rules::fingerprint(7, 'Dupont Jean (7)', ['emails' => 1, 'account' => 3]));
        self::assertNotSame($a, Rules::fingerprint(7, 'Dupont Jean (7)', ['account' => 3, 'emails' => 2]));
        self::assertNotSame($a, Rules::fingerprint(8, 'Dupont Jean (7)', ['account' => 3, 'emails' => 1]));
        self::assertTrue(Rules::sameFingerprint($a, $a));
        self::assertFalse(Rules::sameFingerprint('', $a));
        self::assertFalse(Rules::sameFingerprint(['x'], $a));
    }

    public function testExportNeverContainsSecrets(): void
    {
        $export = Rules::exportedAccount([
            'name' => 'jdupont', 'password' => 'hash', 'api_token' => 't', 'personal_token' => 't',
            '2fa' => 's', 'password_forget_token' => 't', 'phone' => '01',
        ]);

        self::assertSame(['name' => 'jdupont', 'phone' => '01'], $export);
    }

    public function testUserColumns(): void
    {
        self::assertSame(
            ['users_id', 'users_id_owner'],
            Rules::userColumns(['id', 'users_id', 'name', 'users_id_owner', 'groups_id', 'my_users_id'])
        );
    }
}
