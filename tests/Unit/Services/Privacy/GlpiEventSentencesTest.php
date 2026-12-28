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

use GlpiPlugin\Grcmanager\Services\Privacy\GlpiEventSentences;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataErasureRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1907 : journal des événements, seules les phrases de GLPI sont réécrites.
 */
final class GlpiEventSentencesTest extends TestCase
{
    private static function rewrite(string $message, bool $ownRecord = false): string
    {
        // Langue fictive, avec les arguments dans un autre ordre.
        $translate = static fn (string $sentence): string => [
            '%1$s log in from IP %2$s' => 'Depuis %2$s, connexion de %1$s',
            '%s updates an item'       => '%s met à jour un élément',
        ][$sentence] ?? $sentence;

        return GlpiEventSentences::rewrite(
            $message,
            GlpiEventSentences::patterns($translate, $ownRecord),
            static fn (string $value): string => Rules::replaceEventArgument(
                $value,
                ['paul', 'jdurand'],
                ['Durand Jeanne', 'jdurand', 'paul'],
                'anonymized-7',
                'X (7)',
                7
            )
        );
    }

    public function testSentencesOfGlpiAreRewritten(): void
    {
        $expected = [
            'jdurand log in from IP 192.0.2.1'            => 'anonymized-7 log in from IP 192.0.2.1',
            'JDurand log in from IP 192.0.2.1'            => 'anonymized-7 log in from IP 192.0.2.1',
            'Failed login for paul from IP 192.0.2.1'     => 'Failed login for anonymized-7 from IP 192.0.2.1',
            'paul log in from IP '                        => 'anonymized-7 log in from IP ',
            'Depuis 192.0.2.1, connexion de paul'         => 'Depuis 192.0.2.1, connexion de anonymized-7',
            'paul met à jour un élément'                  => 'anonymized-7 met à jour un élément',
            'admin starts impersonating user paul'        => 'admin starts impersonating user anonymized-7',
            'jdurand stops impersonating user paul'       => 'anonymized-7 stops impersonating user anonymized-7',
            'Plugin paul has been activated by Durand Jeanne (7).' => 'Plugin paul has been activated by X (7).',
        ];
        foreach ($expected as $message => $rewritten) {
            self::assertSame($rewritten, self::rewrite($message));
        }
        self::assertSame(
            'admin adds the item anonymized-7',
            self::rewrite('admin adds the item paul', true),
            'Création de ce compte.'
        );
    }

    public function testAnyOtherTextIsLeftAsItIs(): void
    {
        foreach (
            [
                'admin adds the item paul', 'paulette log in from IP 192.0.2.1', 'jean paul updates an item',
                'paul: sauvegarde terminée', 'Sauvegarde de paul', 'admin updates an item', 'paul', '',
                'Plugin paul has been activated by admin (2).',
            ] as $message
        ) {
            self::assertSame($message, self::rewrite($message));
        }
    }
}
