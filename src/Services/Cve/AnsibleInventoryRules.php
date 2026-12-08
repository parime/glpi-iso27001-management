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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Issue #1359 (partie de #1292, point 6) : inventaire Ansible des postes à mettre à jour, un groupe
 * par logiciel. Règles pures ; la lecture des postes est dans VersionCurrency::ansibleGroups().
 *
 * Format INI de la documentation officielle d'Ansible
 * (https://docs.ansible.com/ansible/latest/inventory_guide/intro_inventory.html et
 * https://docs.ansible.com/ansible/latest/collections/ansible/builtin/ini_inventory.html) :
 * - un groupe par section `[nom]`, un hôte par ligne ;
 * - un groupe parent par section `[parent:children]` listant ses groupes enfants ;
 * - noms de groupes selon les règles des noms de variables
 *   (https://docs.ansible.com/ansible/latest/playbook_guide/playbooks_variables.html#creating-valid-variable-names) :
 *   lettres, chiffres et soulignés, sans chiffre en tête ; le préfixe `grc_update_` exclut aussi
 *   les mots-clés de Python et des playbooks.
 * La documentation ne définit pas de syntaxe de commentaire : le fichier n'en contient aucun, le
 * nom du groupe porte le nom du logiciel.
 *
 * Hôtes : le nom de l'ordinateur dans GLPI, gardé seulement s'il a la forme d'un nom d'hôte
 * (RFC 1123, section 2.1 : étiquettes de lettres, chiffres et tirets séparées par des points). Un
 * autre nom est écarté et compté, jamais transformé. Aucune autre donnée n'est écrite (ni adresse,
 * ni identifiant, ni variable d'hôte).
 */
final class AnsibleInventoryRules
{
    /** Groupe parent de tous les groupes de l'export. */
    public const PARENT_GROUP = 'grc_updates';

    public const GROUP_PREFIX = 'grc_update_';

    /** Longueur gardée du nom du logiciel dans le nom du groupe. */
    private const SLUG_LENGTH = 40;

    private const GROUP_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    private const LABEL_PATTERN = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?';

    /**
     * Nom de groupe valide pour un logiciel du catalogue : préfixe, nom réduit aux lettres et
     * chiffres ASCII, puis l'identifiant du produit (deux logiciels de même nom restent distincts).
     */
    public static function groupName(string $label, int $productId): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '_', strtolower($label)) ?? '';
        $slug = trim(substr(trim($slug, '_'), 0, self::SLUG_LENGTH), '_');

        return self::GROUP_PREFIX . ($slug === '' ? '' : $slug . '_') . max(0, $productId);
    }

    public static function isValidGroupName(string $name): bool
    {
        return preg_match(self::GROUP_PATTERN, $name) === 1;
    }

    /**
     * Le nom a la forme d'un nom d'hôte (RFC 1123) : utilisable tel quel dans l'inventaire.
     */
    public static function isValidHost(string $name): bool
    {
        return strlen($name) <= 253
            && preg_match('/^' . self::LABEL_PATTERN . '(?:\.' . self::LABEL_PATTERN . ')*$/', $name) === 1;
    }

    /**
     * Inventaire au format INI ; chaîne vide sans aucun poste.
     *
     * @param list<array{name: string, hosts: list<string>}> $groups
     */
    public static function render(array $groups): string
    {
        $lines = [];
        $children = [];
        usort($groups, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        foreach ($groups as $group) {
            $hosts = array_values(array_unique(array_filter(
                $group['hosts'],
                static fn (string $host): bool => self::isValidHost($host)
            )));
            if ($hosts === [] || !self::isValidGroupName($group['name']) || isset($children[$group['name']])) {
                continue;
            }
            sort($hosts, SORT_STRING);
            if ($lines !== []) {
                $lines[] = '';
            }
            $lines[] = '[' . $group['name'] . ']';
            array_push($lines, ...$hosts);
            $children[$group['name']] = true;
        }
        if ($children === []) {
            return '';
        }
        $lines[] = '';
        $lines[] = '[' . self::PARENT_GROUP . ':children]';
        array_push($lines, ...array_keys($children));

        return implode("\n", $lines) . "\n";
    }
}
