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

namespace GlpiPlugin\Grcmanager\Services\Access;

/**
 * Issue #1544 : domaines UPN autorisés pour le suivi MFA d'Entra ID. Un locataire Entra ID partagé
 * par plusieurs sociétés ne doit faire entrer dans le suivi que les comptes du périmètre suivi.
 *
 * Règle de correspondance : le domaine de l'UPN (après le dernier @) doit être exactement un des
 * domaines autorisés, sans tenir compte de la casse. Un sous-domaine n'est pas accepté : dans Entra
 * ID, chaque suffixe UPN est un domaine vérifié à part entière (filiale.exemple.com peut appartenir à
 * une autre société du locataire que exemple.com). L'administrateur l'ajoute à la liste s'il est
 * dans le périmètre. Liste vide : tous les comptes, comme avant le réglage.
 */
final class UpnDomainRules
{
    /** Nombre maximal de domaines retenus. */
    public const MAX_DOMAINS = 100;

    private const DOMAIN = '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/';

    /**
     * Lit la saisie de l'administrateur : domaines séparés par des virgules, points-virgules, espaces
     * ou retours à la ligne ; « @ » initial retiré, minuscules, sans doublon, dans l'ordre saisi.
     *
     * @return array{domains: list<string>, invalid: list<string>}
     */
    public static function parse(string $raw): array
    {
        $domains = [];
        $invalid = [];
        foreach (preg_split('/[\s,;]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $domain = mb_strtolower(ltrim(trim($entry), '@'));
            if (preg_match(self::DOMAIN, $domain) !== 1) {
                $invalid[] = $entry;
                continue;
            }
            $domains[$domain] = true;
        }

        return [
            'domains' => array_slice(array_keys($domains), 0, self::MAX_DOMAINS),
            'invalid' => array_values(array_unique($invalid)),
        ];
    }

    /** Domaine d'un UPN (après le dernier @), en minuscules ; '' sans @. */
    public static function domainOf(string $upn): string
    {
        $at = strrpos($upn, '@');

        return $at === false ? '' : mb_strtolower(trim(substr($upn, $at + 1)));
    }

    /**
     * Le compte $upn entre-t-il dans le suivi ? Liste vide : oui. Sinon, son domaine doit être
     * exactement un des domaines autorisés (casse ignorée, sous-domaines refusés).
     *
     * @param list<string> $domains domaines autorisés, déjà lus par parse()
     */
    public static function allows(string $upn, array $domains): bool
    {
        if ($domains === []) {
            return true;
        }
        $domain = self::domainOf($upn);

        return $domain !== '' && in_array($domain, $domains, true);
    }

    /**
     * Garde les lignes dont le compte entre dans le suivi ; compte les autres.
     *
     * @template T of array{account: string}
     * @param list<T> $rows
     * @param list<string> $domains
     * @return array{rows: list<T>, excluded: int}
     */
    public static function filter(array $rows, array $domains): array
    {
        $kept = array_values(array_filter(
            $rows,
            static fn (array $row): bool => self::allows((string) $row['account'], $domains)
        ));

        return ['rows' => $kept, 'excluded' => count($rows) - count($kept)];
    }
}
