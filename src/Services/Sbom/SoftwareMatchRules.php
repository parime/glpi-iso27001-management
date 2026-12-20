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

namespace GlpiPlugin\Grcmanager\Services\Sbom;

/**
 * Issue #1443 : rapprochement du produit décrit par un SBOM fournisseur avec les logiciels du parc
 * GLPI, sans base de données.
 *
 * Ordre des clés, la première qui trouve au moins un logiciel l'emporte :
 * 1. CPE (fabricant et produit, https://nvd.nist.gov/products/cpe) : produits canoniques de la
 *    veille du parc et leurs alias, c'est-à-dire les noms de logiciels GLPI déclarés à la main ;
 * 2. purl (https://github.com/package-url/purl-spec) : nom du paquet, comparé au nom du logiciel
 *    ou à l'un de ses alias, en ignorant la casse, les espaces et la ponctuation ;
 * 3. nom du produit, comparé de la même façon.
 * Plusieurs logiciels : on garde ceux dont l'éditeur correspond au fournisseur (fabricant de la CPE,
 * espace de noms du purl ou fournisseur déclaré), puis ceux qui ont la version du document. Un seul
 * reste : rapproché ; plusieurs : ambigu ; aucun : non trouvé. Rien n'est choisi au hasard.
 */
final class SoftwareMatchRules
{
    public const STATUS_MATCHED = 'matched';

    public const STATUS_AMBIGUOUS = 'ambiguous';

    public const STATUS_NOT_FOUND = 'not_found';

    /** Logiciel choisi à la main dans l'onglet. */
    public const STATUS_MANUAL = 'manual';

    public const METHOD_CPE = 'cpe';

    public const METHOD_PURL = 'purl';

    public const METHOD_NAME = 'name';

    /** Clé de comparaison d'un nom : minuscules, sans espaces ni ponctuation. */
    public static function normalize(string $value): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($value)));
    }

    /** Clé de comparaison d'une version : minuscules, sans « v » initial. */
    public static function versionKey(string $version): string
    {
        $key = mb_strtolower(trim($version));

        return preg_match('/^v\d/', $key) === 1 ? substr($key, 1) : $key;
    }

    /**
     * Espace de noms et nom d'un purl (pkg:type/namespace/name@version?qualifiers#subpath).
     *
     * @return array{namespace: string, name: string}|null
     */
    public static function purlParts(string $purl): ?array
    {
        if (!str_starts_with($purl, 'pkg:')) {
            return null;
        }
        $path = substr($purl, 4, strcspn($purl, '@?#') - 4);
        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn (string $s): bool => $s !== ''
        ));
        if (count($segments) < 2) {
            return null;
        }
        $name = rawurldecode((string) array_pop($segments));
        array_shift($segments);

        return ['namespace' => rawurldecode(implode('/', $segments)), 'name' => $name];
    }

    /**
     * Clé d'identité d'un produit, pour reconnaître une réimportation : purl sans version, sinon nom
     * normalisé.
     */
    public static function productKey(string $name, string $purl): string
    {
        $key = VexRules::purlWithoutVersion($purl);

        return $key !== '' ? mb_substr($key, 0, 255) : mb_substr(self::normalize($name), 0, 255);
    }

    /**
     * @param array<string, string> $product name, version, purl, cpe, supplier
     * @param list<array{id: int, name: string, manufacturer: string}> $softwares logiciels visibles
     * @param array<string, list<string>> $cpeAliases « fabricant:produit » CPE vers noms de logiciels
     * @param array<string, int> $aliasToProduct nom normalisé d'un alias vers produit canonique
     * @param array<int, list<string>> $versionsBySoftware versions connues de chaque logiciel
     * @return array{status: string, method: string, softwares_id: int, candidates: list<int>}
     */
    public static function match(
        array $product,
        array $softwares,
        array $cpeAliases,
        array $aliasToProduct,
        array $versionsBySoftware
    ): array {
        $byName = [];
        foreach ($softwares as $software) {
            $byName[self::normalize($software['name'])][] = $software;
        }
        $vendors = [self::normalize($product['supplier'] ?? '')];
        $method = '';
        $found = [];

        $cpe = VexRules::cpeVendorProduct((string) ($product['cpe'] ?? ''));
        if ($cpe !== null) {
            $vendors[] = self::normalize($cpe[0]);
            foreach ($cpeAliases[$cpe[0] . ':' . $cpe[1]] ?? [] as $alias) {
                array_push($found, ...($byName[self::normalize($alias)] ?? []));
            }
            $method = $found !== [] ? self::METHOD_CPE : '';
        }
        $purl = self::purlParts((string) ($product['purl'] ?? ''));
        if ($purl !== null) {
            $vendors[] = self::normalize($purl['namespace']);
            if ($found === []) {
                $found = self::byName($purl['name'], $byName, $aliasToProduct);
                $method = $found !== [] ? self::METHOD_PURL : '';
            }
        }
        if ($found === []) {
            $found = self::byName((string) ($product['name'] ?? ''), $byName, $aliasToProduct);
            $method = $found !== [] ? self::METHOD_NAME : '';
        }
        $candidates = [];
        foreach ($found as $software) {
            $candidates[$software['id']] = $software;
        }
        if ($candidates === []) {
            return ['status' => self::STATUS_NOT_FOUND, 'method' => '', 'softwares_id' => 0, 'candidates' => []];
        }

        $remaining = $candidates;
        $vendors = array_values(array_filter(array_unique($vendors), static fn (string $v): bool => $v !== ''));
        if (count($remaining) > 1 && $vendors !== []) {
            $sameVendor = array_filter(
                $remaining,
                static fn (array $s): bool => in_array(self::normalize($s['manufacturer']), $vendors, true)
            );
            $remaining = $sameVendor !== [] ? $sameVendor : $remaining;
        }
        $version = self::versionKey((string) ($product['version'] ?? ''));
        if (count($remaining) > 1 && $version !== '') {
            $withVersion = array_filter(
                $remaining,
                static fn (array $s): bool => in_array(
                    $version,
                    array_map([self::class, 'versionKey'], $versionsBySoftware[$s['id']] ?? []),
                    true
                )
            );
            $remaining = $withVersion !== [] ? $withVersion : $remaining;
        }
        $ids = array_map('intval', array_keys($candidates));
        sort($ids);
        if (count($remaining) === 1) {
            return [
                'status'       => self::STATUS_MATCHED,
                'method'       => $method,
                'softwares_id' => (int) array_key_first($remaining),
                'candidates'   => $ids,
            ];
        }

        $left = array_map('intval', array_keys($remaining));
        sort($left);

        return ['status' => self::STATUS_AMBIGUOUS, 'method' => $method, 'softwares_id' => 0, 'candidates' => $left];
    }

    /**
     * Version du parc qui correspond à celle du document (0 si aucune).
     *
     * @param array<int, string> $versions identifiant vers nom de version
     */
    public static function versionId(string $version, array $versions): int
    {
        $key = self::versionKey($version);
        if ($key === '') {
            return 0;
        }
        foreach ($versions as $id => $name) {
            if (self::versionKey($name) === $key) {
                return (int) $id;
            }
        }

        return 0;
    }

    /**
     * Logiciels dont le nom, ou l'un des alias du même produit canonique, correspond.
     *
     * @param array<string, list<array{id: int, name: string, manufacturer: string}>> $byName
     * @param array<string, int> $aliasToProduct
     * @return list<array{id: int, name: string, manufacturer: string}>
     */
    private static function byName(string $name, array $byName, array $aliasToProduct): array
    {
        $key = self::normalize($name);
        if ($key === '') {
            return [];
        }
        $found = $byName[$key] ?? [];
        $canonical = $aliasToProduct[$key] ?? 0;
        if ($canonical > 0) {
            foreach ($aliasToProduct as $alias => $productId) {
                if ($productId === $canonical && $alias !== $key) {
                    array_push($found, ...($byName[$alias] ?? []));
                }
            }
        }

        return $found;
    }
}
