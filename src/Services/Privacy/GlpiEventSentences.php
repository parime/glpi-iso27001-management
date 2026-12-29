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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1907 : phrases du journal des événements de GLPI (glpi_events) qui nomment un compte, relevées dans
 * GLPI 11.0.4 et 12.0.2. Seules ces phrases sont réécrites quand un compte est anonymisé : un identifiant
 * court ou courant (« admin », « paul ») ne modifie donc jamais un autre texte.
 */
final class GlpiEventSentences
{
    /** Phrases dont l'auteur est le premier argument. */
    private const BY_AUTHOR = [
        '%1$s adds %2$s field',
        '%1$s adds an item',
        '%1$s adds several sockets',
        '%1$s adds the item %2$s',
        '%1$s adds the item %2$s (%3$d)',
        '%1$s adds the license %2$s',
        '%1$s adds the version %2$s',
        '%1$s deletes the license %2$s',
        '%1$s edited the browsers notifications configuration',
        '%1$s edited the emails notifications configuration',
        '%1$s executes the "%2$s" action on the item %3$s',
        '%1$s log in from IP %2$s',
        '%1$s purges reservation %2$s for %3$s %4$s',
        '%1$s purges the license %2$s',
        '%1$s purges the reservation for item %2$s',
        '%1$s purges the version %2$s',
        '%1$s reverts item to revision %2$s',
        '%1$s reverts item translation to revision %2$s',
        '%1$s trying to add an item that already exists: %2$s',
        '%1$s updates reservation %2$s for %3$s %4$s',
        '%1$s updates the item %2$s',
        '%1$s updates the license %2$s',
        '%1$s updates the version %2$s',
        '%s adds a comment on knowledge base',
        '%s adds a cost',
        '%s adds a database instance',
        '%s adds a followup',
        '%s adds a link with a category',
        '%s adds a link with a supplier',
        '%s adds a link with an item',
        '%s adds a link with an knowledge base',
        '%s adds a remote management',
        '%s adds a socket',
        '%s adds a target',
        '%s adds a task',
        '%s adds a team member',
        '%s adds a user to a group',
        '%s adds a user to an entity',
        '%s adds a virtual machine',
        '%s adds a volume',
        '%s adds an actor',
        '%s adds an alert',
        '%s adds an antivirus',
        '%s adds an approval',
        '%s adds an item',
        '%s adds cartridges',
        '%s adds consumables',
        '%s adds several network ports',
        '%s adds the item',
        '%s approves or refuses a solution',
        '%s associates a VLAN to a network port',
        '%s associates a network name to an item',
        '%s associates a type',
        '%s associates an item and a license',
        '%s connects an item',
        '%s delete a task',
        '%s deletes a database instance',
        '%s deletes an actor',
        '%s deletes an item',
        '%s deletes users from a group',
        '%s edit a comment on knowledge base',
        '%s gives a consumable',
        '%s installs a cartridge',
        '%s installs software',
        '%s links a database instance',
        '%s makes a bad usage.',
        '%s merges ticket %s into %s',
        '%s promotes a followup from ticket %s',
        '%s promotes a task from ticket %s',
        '%s purges a cartridge',
        '%s purges a cost',
        '%s purges a database instance',
        '%s purges a followup',
        '%s purges a remote management',
        '%s purges a sla level',
        '%s purges a socket',
        '%s purges a task',
        '%s purges a virtual machine',
        '%s purges a volume',
        '%s purges an OLA level',
        '%s purges an alert',
        '%s purges an antivirus',
        '%s purges an approval',
        '%s purges an item',
        '%s purges an ola level',
        '%s purges link between ITIL Objects',
        '%s purges link between tickets',
        '%s replaces an item',
        '%s restores a database instance',
        '%s restores a task',
        '%s restores a virtual machine',
        '%s restores an item',
        '%s tries to use a non standard path.',
        '%s unplans a task',
        '%s updates a cartridge',
        '%s updates a cost',
        '%s updates a database instance',
        '%s updates a followup',
        '%s updates a remote management',
        '%s updates a sla level',
        '%s updates a socket',
        '%s updates a task',
        '%s updates a virtual machine',
        '%s updates a volume',
        '%s updates an OLA level',
        '%s updates an alert',
        '%s updates an antivirus',
        '%s updates an approval',
        '%s updates an item',
        '%s updates an ola level',
    ];

    /** Autres phrases : numéros des arguments qui nomment un compte. */
    private const OTHERS = [
        '%1$s starts impersonating user %2$s'                         => [1, 2],
        '%1$s stops impersonating user %2$s'                          => [1, 2],
        'Failed login for %1$s from IP %2$s'                          => [1],
        'Login for %1$s denied by authorization rules from IP %2$s'   => [1],
        'Plugin %1$s has been activated by %2$s.'                     => [2],
        'Plugin %1$s has been deactivated by %2$s.'                   => [2],
        'Plugin %1$s has been installed by %2$s.'                     => [2],
        'Plugin %1$s has been uninstalled by %2$s.'                   => [2],
    ];

    /** Phrase dont le deuxième argument est l'identifiant du compte créé, quand l'événement est sur sa fiche. */
    private const CREATION = '%1$s adds the item %2$s';

    /**
     * Expressions régulières des phrases, en anglais et dans la langue de $translate.
     *
     * @param callable(string): string $translate
     * @param bool $ownRecord événement enregistré sur la fiche du compte
     * @return array<string, list<int>> expression => groupes qui nomment un compte
     */
    public static function patterns(callable $translate, bool $ownRecord): array
    {
        $sentences = array_fill_keys(self::BY_AUTHOR, [1]) + self::OTHERS;
        if ($ownRecord) {
            $sentences[self::CREATION] = [1, 2];
        }
        $patterns = [];
        foreach ($sentences as $sentence => $arguments) {
            foreach (array_unique([$sentence, $translate($sentence)]) as $text) {
                [$pattern, $positions] = self::pattern($text);
                $groups = array_keys(array_intersect($positions, $arguments));
                if ($groups !== []) {
                    $patterns[$pattern] = $groups;
                }
            }
        }

        return $patterns;
    }

    /**
     * @return array{string, array<int, int>} expression, puis numéro de groupe => numéro d'argument
     */
    private static function pattern(string $sentence): array
    {
        $positions = [];
        $regex = '';
        $parts = preg_split('/(%(?:\d+\$)?[sd])/', $sentence, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $regex .= preg_quote($part, '/');
                continue;
            }
            $group = count($positions) + 1;
            $positions[$group] = preg_match('/^%(\d+)\$/', $part, $number) === 1 ? (int) $number[1] : $group;
            // Argument parfois vide : pas d'adresse IP pour une connexion en ligne de commande.
            $regex .= '(.*?)';
        }

        return ['/^' . $regex . '$/us', $positions];
    }

    /**
     * Message réécrit : l'identifiant ou le nom du compte est remplacé seulement à la place où GLPI l'écrit.
     *
     * @param array<string, list<int>> $patterns patterns()
     * @param callable(string): string $replace rend la valeur inchangée si elle ne désigne pas le compte
     */
    public static function rewrite(string $message, array $patterns, callable $replace): string
    {
        foreach ($patterns as $pattern => $groups) {
            if (preg_match($pattern, $message, $matches, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $rewritten = $message;
            // De la fin vers le début : les positions restent justes.
            foreach (array_reverse($groups) as $group) {
                [$value, $offset] = $matches[$group];
                $rewritten = substr_replace($rewritten, $replace($value), $offset, strlen($value));
            }
            if ($rewritten !== $message) {
                return $rewritten;
            }
        }

        return $message;
    }
}
