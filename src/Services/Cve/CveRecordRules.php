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
 * Issue #1339 : versions touchées lues dans l'enregistrement CVE (CNA, puis CISA ADP), pour les CVE
 * que NVD n'a pas encore décrites par des plages de versions. PHP pur.
 *
 * Sources (publiques, gratuites) :
 * - recherche des CVE d'un logiciel : API NVD 2.0, paramètre `keywordSearch`
 *   (https://nvd.nist.gov/developers/vulnerabilities) ; seul le nom du logiciel de la liste fixe
 *   ci-dessous est envoyé, la même requête pour toutes les installations, jamais une version ni
 *   une machine du parc ;
 * - enregistrement CVE : dépôt public cvelistV5 (https://github.com/CVEProject/cvelistV5), un
 *   fichier par CVE dans `cves/<année>/<milliers>xxx/<CVE>.json`, lu en HTTPS sur
 *   raw.githubusercontent.com.
 *
 * Format : schéma CVE JSON 5 (https://github.com/CVEProject/cve-schema, fichier
 * schema/CVE_Record_Format.json) :
 * - `containers.cna.affected[]` (conteneur du CNA) et `containers.adp[].affected[]` (conteneurs
 *   ADP ; seul celui de CISA, `providerMetadata.shortName` « CISA-ADP », est retenu) ;
 * - chaque produit : `vendor`, `product`, `cpes` facultatifs, `versions[]` (`version`, `status`,
 *   `versionType`, `lessThan` ou `lessThanOrEqual`, `changes[]`), `defaultStatus` (« unknown » par
 *   défaut) ;
 * - l'algorithme de décision du statut d'une version est celui de la description de `versions`
 *   dans le schéma, repris tel quel dans status().
 * Les versions sont comparées seulement quand elles sont des numéros simples (« 24.07 »,
 * « 8.11.0 », « * » en fin de borne comme le permet le schéma) ; un texte libre (« 2.6.9 and
 * earlier », « < 8.8.2 », « n/a ») rend le statut inconnu : rien n'est deviné, la CVE n'est pas
 * signalée sur cette base.
 */
final class CveRecordRules
{
    public const AFFECTED = 'affected';

    public const UNAFFECTED = 'unaffected';

    public const UNKNOWN = 'unknown';

    public const CVELIST_RAW_URL = 'https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/';

    /** Conteneur ADP retenu en second (les autres ADP ne décrivent pas ces logiciels). */
    public const CISA_ADP = 'CISA-ADP';

    /**
     * Issue #1492 : enregistrements jamais lus (découverts par la recherche du jour) lus dans la
     * même passe, au plus ce nombre ; garde-fou contre une première recherche très large.
     */
    public const MAX_NEW_RECORDS = 100;

    /**
     * Liste fixe de l'issue #1292. Pour chacun : mots de la recherche NVD, produits CPE (dictionnaire
     * NVD, https://nvd.nist.gov/products/cpe, vérifiés par l'API `cpes/2.0`), et noms d'éditeur et de
     * produit employés par les CNA dans cvelistV5, réduits par normalizeName() (relevés sur des
     * enregistrements réels : « 7-Zip » / « 7-Zip » chez ZDI, « Wireshark Foundation » /
     * « Wireshark », « TeamViewer » / « Remote Full Client », « curl » / « curl »...).
     *
     * @var array<string, array{label: string, keyword: string, cpes: list<string>, vendors: list<string>,
     *     products: list<string>}>
     */
    public const PRODUCTS = [
        '7zip'       => ['label' => '7-Zip', 'keyword' => '7-Zip', 'cpes' => ['7-zip:7-zip', '7-zip:7zip'],
            'vendors' => ['7zip', 'igorpavlov'], 'products' => ['7zip']],
        'notepadpp'  => ['label' => 'Notepad++', 'keyword' => 'Notepad++', 'cpes' => ['notepad-plus-plus:notepad++'],
            'vendors' => ['notepadplusplus', 'notepad++', 'donho'], 'products' => ['notepadplusplus', 'notepad++']],
        'vlc'        => ['label' => 'VLC media player', 'keyword' => 'VLC', 'cpes' => ['videolan:vlc_media_player'],
            'vendors' => ['videolan'], 'products' => ['vlcmediaplayer', 'vlc']],
        'putty'      => ['label' => 'PuTTY', 'keyword' => 'PuTTY', 'cpes' => ['putty:putty'],
            'vendors' => ['putty', 'simontatham'], 'products' => ['putty']],
        'winscp'     => ['label' => 'WinSCP', 'keyword' => 'WinSCP', 'cpes' => ['winscp:winscp'],
            'vendors' => ['winscp', 'martinprikryl'], 'products' => ['winscp']],
        'filezilla'  => ['label' => 'FileZilla', 'keyword' => 'FileZilla',
            'cpes' => ['filezilla-project:filezilla_client'],
            'vendors' => ['filezilla'], 'products' => ['filezilla', 'filezillaclient']],
        'wireshark'  => ['label' => 'Wireshark', 'keyword' => 'Wireshark', 'cpes' => ['wireshark:wireshark'],
            'vendors' => ['wireshark'], 'products' => ['wireshark']],
        'openvpn'    => ['label' => 'OpenVPN', 'keyword' => 'OpenVPN', 'cpes' => ['openvpn:openvpn'],
            'vendors' => ['openvpn'], 'products' => ['openvpn']],
        // Issue #1492 : TeamViewer publie un produit par édition (« Full Client », « Host », « Quick
        // Support », « Portable », « Full Client v15.64 (Windows 7 & 8) »...) sous l'éditeur
        // « TeamViewer » : noms d'édition reconnus seulement avec cet éditeur (editionName()).
        'teamviewer' => ['label' => 'TeamViewer', 'keyword' => 'TeamViewer', 'cpes' => ['teamviewer:teamviewer'],
            'vendors' => ['teamviewer'], 'products' => ['teamviewer', 'remotefullclient', 'fullclient', 'remote',
                'remotehost', 'host', 'quicksupport', 'portable']],
        'anydesk'    => ['label' => 'AnyDesk', 'keyword' => 'AnyDesk', 'cpes' => ['anydesk:anydesk'],
            'vendors' => ['anydesk'], 'products' => ['anydesk']],
        'curl'       => ['label' => 'curl', 'keyword' => 'curl', 'cpes' => ['haxx:curl'],
            'vendors' => ['curl', 'haxx'], 'products' => ['curl']],
    ];

    private const CVE_PATTERN = '/^CVE-(\d{4})-(\d{4,})$/';

    /** Numéro simple : chiffres séparés par des points (« 24.07 », « 0.81.0.0 »). */
    private const PLAIN_VERSION = '/^\d+(\.\d+)*$/';

    /** Borne qui finit par « * » (« 1.* », « * ») : nombre arbitrairement grand (schéma CVE 5). */
    private const WILDCARD_VERSION = '/^(\d+\.)*\*$/';

    /**
     * Adresse du fichier de la CVE dans cvelistV5, null pour un identifiant qui n'est pas une CVE.
     */
    public static function recordUrl(string $cveId): ?string
    {
        if (preg_match(self::CVE_PATTERN, $cveId, $m) !== 1) {
            return null;
        }

        return self::CVELIST_RAW_URL . $m[1] . '/' . intdiv((int) $m[2], 1000) . 'xxx/' . $cveId . '.json';
    }

    /**
     * Logiciel de la liste fixe qui correspond au produit CPE du catalogue
     * (`cpe:2.3:a:<éditeur>:<produit>`), chaîne vide sinon.
     */
    public static function productKeyForPrefix(string $prefix): string
    {
        $vendorProduct = self::vendorProduct($prefix);
        foreach (self::PRODUCTS as $key => $product) {
            if (in_array($vendorProduct, $product['cpes'], true)) {
                return $key;
            }
        }

        return '';
    }

    /**
     * CVE d'une réponse de recherche NVD que NVD ne décrit par AUCUNE plage de versions de ce
     * logiciel (aucun critère CPE de ses produits dans `configurations`) ; les CVE rejetées sont
     * écartées.
     *
     * @param array<mixed> $response Réponse décodée de l'API NVD `cves/2.0`.
     * @return array<string, array<mixed>> Identifiant => objet `cve` de NVD.
     */
    public static function cvesWithoutNvdRanges(array $response, string $productKey): array
    {
        $product = self::PRODUCTS[$productKey] ?? null;
        if ($product === null || !is_array($response['vulnerabilities'] ?? null)) {
            return [];
        }
        $found = [];
        foreach ($response['vulnerabilities'] as $vulnerability) {
            $cve = is_array($vulnerability) && is_array($vulnerability['cve'] ?? null) ? $vulnerability['cve'] : null;
            $id = $cve === null ? '' : (string) ($cve['id'] ?? '');
            if (preg_match(self::CVE_PATTERN, $id) !== 1 || ($cve['vulnStatus'] ?? '') === 'Rejected') {
                continue;
            }
            if (!self::nvdDescribesProduct($cve, $product['cpes'])) {
                $found[$id] = $cve;
            }
        }

        return $found;
    }

    /**
     * Issue #1492 : ordre de lecture des enregistrements cvelistV5 d'une passe. Les nouveaux (jamais
     * lus, statut vide) passent tous, jusqu'à $maxNew, les plus récents d'abord (année puis
     * numéro de la CVE, décroissants) : une CVE publiée la veille n'attend pas la passe suivante.
     * Les relectures (en erreur, ou lues avant $cutoff) restent plafonnées à $budget, la plus
     * ancienne lecture d'abord.
     *
     * @param list<array{cve: string, key: string, status: string, fetched_at: string}> $rows
     * @return list<array{cve: string, key: string}>
     */
    public static function fetchPlan(
        array $rows,
        string $cutoff,
        int $budget,
        int $maxNew = self::MAX_NEW_RECORDS
    ): array
    {
        $new = [];
        $rereads = [];
        foreach ($rows as $row) {
            if (preg_match(self::CVE_PATTERN, $row['cve'], $m) !== 1) {
                continue;
            }
            $item = ['cve' => $row['cve'], 'key' => $row['key']];
            if ($row['status'] === '') {
                $new[] = $item + ['year' => (int) $m[1], 'number' => (int) $m[2]];
            } elseif ($row['status'] === 'error' || $row['fetched_at'] === '' || $row['fetched_at'] < $cutoff) {
                $rereads[] = $item + ['last' => $row['status'] === 'error' ? '' : $row['fetched_at']];
            }
        }
        usort($new, static fn (array $a, array $b): int => [$b['year'], $b['number'], $a['key']]
            <=> [$a['year'], $a['number'], $b['key']]);
        usort($rereads, static fn (array $a, array $b): int => [$a['last'], $a['cve']] <=> [$b['last'], $b['cve']]);
        $plan = [];
        foreach (array_slice($new, 0, max(0, $maxNew)) as $item) {
            $plan[] = ['cve' => $item['cve'], 'key' => $item['key']];
        }
        foreach (array_slice($rereads, 0, max(0, $budget)) as $item) {
            $plan[] = ['cve' => $item['cve'], 'key' => $item['key']];
        }

        return $plan;
    }

    /**
     * Produits d'un enregistrement CVE qui désignent ce logiciel : ceux du CNA, puis ceux de
     * CISA-ADP, chacun avec sa provenance (`provider` : nom court du CNA, ou CISA-ADP).
     *
     * @param array<mixed> $record Enregistrement CVE JSON 5 décodé.
     * @return list<array{provider: string, container: string, product: array<mixed>}>
     */
    public static function matchingProducts(array $record, string $productKey, string $cveId): array
    {
        $product = self::PRODUCTS[$productKey] ?? null;
        $meta = is_array($record['cveMetadata'] ?? null) ? $record['cveMetadata'] : [];
        if (
            $product === null
            || ($meta['cveId'] ?? '') !== $cveId
            || ($meta['state'] ?? '') !== 'PUBLISHED'
            || !is_array($record['containers'] ?? null)
        ) {
            return [];
        }
        $containers = [];
        if (is_array($record['containers']['cna'] ?? null)) {
            $containers[] = ['cna', $record['containers']['cna']];
        }
        foreach (is_array($record['containers']['adp'] ?? null) ? $record['containers']['adp'] : [] as $adp) {
            if (is_array($adp) && (($adp['providerMetadata']['shortName'] ?? '') === self::CISA_ADP)) {
                $containers[] = ['adp', $adp];
            }
        }
        $matches = [];
        foreach ($containers as [$kind, $container]) {
            $provider = (string) ($container['providerMetadata']['shortName'] ?? $kind);
            foreach (is_array($container['affected'] ?? null) ? $container['affected'] : [] as $affected) {
                if (is_array($affected) && self::designates($affected, $product)) {
                    $matches[] = ['provider' => $provider, 'container' => $kind, 'product' => $affected];
                }
            }
        }

        return $matches;
    }

    /**
     * Statut d'une version installée d'après les produits retenus (matchingProducts()) : le CNA
     * d'abord ; s'il ne permet pas de conclure, CISA-ADP. Renvoie le statut et la provenance.
     *
     * @param list<array{provider: string, container: string, product: array<mixed>}> $matches
     * @return array{status: string, provider: string}
     */
    public static function evaluate(array $matches, string $installedVersion): array
    {
        foreach (['cna', 'adp'] as $container) {
            $statuses = [];
            $provider = '';
            $products = [];
            foreach ($matches as $match) {
                if ($match['container'] === $container) {
                    $products[] = $match['product'];
                    $provider = $match['provider'];
                }
            }
            foreach (self::windowsLines($products) as $product) {
                $statuses[] = self::status($product, $installedVersion);
            }
            if (in_array(self::AFFECTED, $statuses, true)) {
                if (self::fixedOnItsOwnLine(self::windowsLines($products), $installedVersion)) {
                    return ['status' => self::UNAFFECTED, 'provider' => $provider];
                }

                return ['status' => self::AFFECTED, 'provider' => $provider];
            }
            if ($statuses !== [] && !in_array(self::UNKNOWN, $statuses, true)) {
                return ['status' => self::UNAFFECTED, 'provider' => $provider];
            }
        }

        return ['status' => self::UNKNOWN, 'provider' => ''];
    }

    /**
     * Issue #1492 : lignes d'un enregistrement à retenir pour le parc. Quand au moins un produit
     * cite Windows dans `platforms` (champ facultatif du schéma CVE JSON 5, liste libre de
     * plateformes), les produits réservés à d'autres plateformes (macOS, Linux, Android, iOS...)
     * sont écartés : leurs numéros de version suivent une autre série (TeamViewer 13.2.154025 sous
     * Linux contre 13.2.36233 sous Windows). Un produit sans `platforms` est toujours gardé.
     *
     * @param list<array<mixed>> $products
     * @return list<array<mixed>>
     */
    public static function windowsLines(array $products): array
    {
        $hasWindows = false;
        foreach ($products as $product) {
            $hasWindows = $hasWindows || self::platformState($product) === 'windows';
        }
        if (!$hasWindows) {
            return $products;
        }

        return array_values(array_filter(
            $products,
            static fn (array $product): bool => self::platformState($product) !== 'other'
        ));
    }

    /**
     * Issue #1492 : correctifs de chaque ligne de versions (deux premières composantes : « 15.64 »,
     * « 15.84 »), le plus bas gardé quand plusieurs éditions ou plateformes en donnent un
     * (« 15.84.7 » plutôt que « 15.84.325 »). Un correctif est la borne `lessThan` d'une plage
     * touchée, ou un changement vers « unaffected ».
     *
     * @param list<array<mixed>> $products
     * @return array<string, string> Ligne => correctif le plus bas.
     */
    public static function lineFixes(array $products): array
    {
        $fixes = [];
        foreach (self::ranges($products) as $range) {
            foreach ($range['fixes'] as $fix) {
                $line = self::line($fix);
                if ($line !== null && (!isset($fixes[$line]) || self::compare($fix, $fixes[$line]) < 0)) {
                    $fixes[$line] = $fix;
                }
            }
        }
        ksort($fixes, SORT_NATURAL);

        return $fixes;
    }

    /**
     * Issue #1492 : une version dite touchée par une plage large (« 0 » à « 15.84.7 ») mais dont
     * la ligne de maintenance a son propre correctif, déjà installé (« 15.64.12 » pour la ligne
     * Windows 7 et 8), n'est pas touchée. Seulement si chaque plage touchée qui contient la version
     * commence avant ce correctif et se termine sur une autre ligne : une plage qui recommence
     * après le correctif (régression déclarée par le CNA) garde la version touchée.
     *
     * @param list<array<mixed>> $products
     */
    public static function fixedOnItsOwnLine(array $products, string $installedVersion): bool
    {
        $line = self::line($installedVersion);
        $fix = $line === null ? null : (self::lineFixes($products)[$line] ?? null);
        if ($fix === null || self::compare($installedVersion, $fix) < 0) {
            return false;
        }
        $covering = 0;
        foreach (self::ranges($products) as $range) {
            $fromStart = self::compare($range['start'], $installedVersion);
            $toEnd = self::compare($installedVersion, $range['end']);
            if ($fromStart === null || $toEnd === null) {
                continue;
            }
            if ($fromStart > 0 || ($range['inclusive'] ? $toEnd > 0 : $toEnd >= 0)) {
                continue;
            }
            $covering++;
            if (self::compare($range['start'], $fix) >= 0 || self::line($range['end']) === $line) {
                return false;
            }
        }

        return $covering > 0;
    }

    /**
     * Algorithme du schéma CVE JSON 5 (description de `versions`) pour un produit. Une entrée qu'on
     * ne sait pas comparer, rencontrée avant toute entrée qui décide, rend le statut inconnu.
     *
     * @param array<mixed> $product
     */
    public static function status(array $product, string $installedVersion): string
    {
        $installedVersion = trim($installedVersion);
        if (preg_match(self::PLAIN_VERSION, $installedVersion) !== 1) {
            return self::UNKNOWN;
        }
        foreach (is_array($product['versions'] ?? null) ? $product['versions'] : [] as $entry) {
            if (
                !is_array($entry)
                || !is_string($entry['version'] ?? null)
                || !self::isStatus($entry['status'] ?? null)
            ) {
                return self::UNKNOWN;
            }
            $start = trim($entry['version']);
            $lessThan = isset($entry['lessThan']) && is_string($entry['lessThan']) ? trim($entry['lessThan']) : null;
            $lessOrEqual = isset($entry['lessThanOrEqual']) && is_string($entry['lessThanOrEqual'])
                ? trim($entry['lessThanOrEqual']) : null;
            if (($entry['versionType'] ?? '') === 'git') {
                return self::UNKNOWN;
            }
            if ($lessThan === null && $lessOrEqual === null) {
                $cmp = self::compare($installedVersion, $start);
                if ($cmp === null) {
                    return self::UNKNOWN;
                }
                if ($cmp === 0) {
                    return (string) $entry['status'];
                }
                continue;
            }
            $fromStart = self::compare($start, $installedVersion);
            $toEnd = $lessThan !== null
                ? self::compare($installedVersion, $lessThan)
                : self::compare($installedVersion, (string) $lessOrEqual);
            if ($fromStart === null || $toEnd === null) {
                return self::UNKNOWN;
            }
            $inRange = $fromStart <= 0 && ($lessThan !== null ? $toEnd < 0 : $toEnd <= 0);
            if (!$inRange) {
                continue;
            }
            $status = (string) $entry['status'];
            $changes = [];
            foreach (is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
                if (
                    !is_array($change)
                    || !is_string($change['at'] ?? null)
                    || !self::isStatus($change['status'] ?? null)
                ) {
                    return self::UNKNOWN;
                }
                $changes[] = $change;
            }
            // Le schéma demande de trier les changements soi-même.
            $sortable = true;
            usort($changes, static function (array $a, array $b) use (&$sortable): int {
                $cmp = self::compare((string) $a['at'], (string) $b['at']);
                $sortable = $sortable && $cmp !== null;

                return (int) $cmp;
            });
            if (!$sortable) {
                return self::UNKNOWN;
            }
            foreach ($changes as $change) {
                $cmp = self::compare((string) $change['at'], $installedVersion);
                if ($cmp === null) {
                    return self::UNKNOWN;
                }
                if ($cmp <= 0) {
                    $status = (string) $change['status'];
                }
            }

            return $status;
        }
        $default = $product['defaultStatus'] ?? self::UNKNOWN;

        return self::isStatus($default) ? (string) $default : self::UNKNOWN;
    }

    /**
     * Comparaison de deux numéros simples, composante par composante, les composantes absentes
     * valant 0 (« 0.81 » = « 0.81.0.0 ») ; « * » en dernière composante est plus grand que tout.
     * null si l'un n'est pas un numéro simple.
     */
    public static function compare(string $a, string $b): ?int
    {
        $partsA = self::parts($a);
        $partsB = self::parts($b);
        if ($partsA === null || $partsB === null) {
            return null;
        }
        $length = max(count($partsA), count($partsB));
        for ($i = 0; $i < $length; $i++) {
            $left = $partsA[$i] ?? 0;
            $right = $partsB[$i] ?? 0;
            if ($left === PHP_INT_MAX || $right === PHP_INT_MAX) {
                return $left === $right ? 0 : ($left <=> $right);
            }
            if ($left !== $right) {
                return $left <=> $right;
            }
        }

        return 0;
    }

    /**
     * Nom d'éditeur ou de produit réduit pour la comparaison : minuscules, lettres, chiffres et
     * « + » seulement (« 7-Zip » => « 7zip », « Notepad++ » => « notepad++ »).
     */
    public static function normalizeName(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9+]/', '', strtolower($name));
    }

    /**
     * @return list<int>|null
     */
    private static function parts(string $version): ?array
    {
        $version = trim($version);
        if (preg_match(self::PLAIN_VERSION, $version) !== 1 && preg_match(self::WILDCARD_VERSION, $version) !== 1) {
            return null;
        }
        $parts = [];
        foreach (explode('.', $version) as $part) {
            if ($part === '*') {
                $parts[] = PHP_INT_MAX;
            } elseif (strlen($part) > 15) {
                return null;
            } else {
                $parts[] = (int) $part;
            }
        }

        return $parts;
    }

    /**
     * Nom d'édition d'un produit (issue #1492) : sans la parenthèse (« (Windows 7 & 8) »), sans le
     * numéro de ligne final (« v15.64 », « 13.2 ») et sans le nom de l'éditeur en tête
     * (« TeamViewer Host » => « host »), réduit par normalizeName().
     *
     * @param list<string> $vendorStems
     */
    public static function editionName(string $product, array $vendorStems = []): string
    {
        $name = (string) preg_replace('/\([^)]*\)/', ' ', $product);
        $name = (string) preg_replace('/\s+v?\d+(\.\d+)*\s*$/i', '', trim($name));
        $name = self::normalizeName($name);
        foreach ($vendorStems as $stem) {
            if ($stem !== '' && str_starts_with($name, $stem) && strlen($name) > strlen($stem)) {
                return substr($name, strlen($stem));
            }
        }

        return $name;
    }

    /**
     * « windows » si `platforms` cite Windows, « other » s'il ne cite que d'autres plateformes,
     * « none » sans liste.
     *
     * @param array<mixed> $product
     */
    private static function platformState(array $product): string
    {
        $platforms = is_array($product['platforms'] ?? null) ? $product['platforms'] : [];
        $named = false;
        foreach ($platforms as $platform) {
            if (!is_string($platform) || trim($platform) === '') {
                continue;
            }
            if (stripos($platform, 'windows') !== false) {
                return 'windows';
            }
            $named = true;
        }

        return $named ? 'other' : 'none';
    }

    /**
     * Plages touchées comparables des produits : début, fin, fin incluse, correctifs connus.
     *
     * @param list<array<mixed>> $products
     * @return list<array{start: string, end: string, inclusive: bool, fixes: list<string>}>
     */
    private static function ranges(array $products): array
    {
        $ranges = [];
        foreach ($products as $product) {
            foreach (is_array($product['versions'] ?? null) ? $product['versions'] : [] as $entry) {
                if (
                    !is_array($entry)
                    || ($entry['status'] ?? '') !== self::AFFECTED
                    || ($entry['versionType'] ?? '') === 'git'
                    || !is_string($entry['version'] ?? null)
                ) {
                    continue;
                }
                $lessThan = is_string($entry['lessThan'] ?? null) ? trim($entry['lessThan']) : null;
                $lessOrEqual = is_string($entry['lessThanOrEqual'] ?? null) ? trim($entry['lessThanOrEqual']) : null;
                $end = $lessThan ?? $lessOrEqual;
                if ($end === null || self::parts($end) === null || self::parts($entry['version']) === null) {
                    continue;
                }
                $fixes = $lessThan !== null && preg_match(self::PLAIN_VERSION, $lessThan) === 1 ? [$lessThan] : [];
                foreach (is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
                    if (
                        is_array($change)
                        && ($change['status'] ?? '') === self::UNAFFECTED
                        && is_string($change['at'] ?? null)
                        && preg_match(self::PLAIN_VERSION, trim($change['at'])) === 1
                    ) {
                        $fixes[] = trim($change['at']);
                    }
                }
                $ranges[] = [
                    'start'     => trim($entry['version']),
                    'end'       => $end,
                    'inclusive' => $lessThan === null,
                    'fixes'     => $fixes,
                ];
            }
        }

        return $ranges;
    }

    /**
     * Ligne de versions : deux premières composantes d'un numéro simple (« 15.64.12 » => « 15.64 »),
     * null pour un numéro d'une seule composante ou qui n'est pas simple.
     */
    private static function line(string $version): ?string
    {
        $version = trim($version);
        if (preg_match(self::PLAIN_VERSION, $version) !== 1) {
            return null;
        }
        $parts = explode('.', $version);
        if (count($parts) < 2) {
            return null;
        }

        return (int) $parts[0] . '.' . (int) $parts[1];
    }

    private static function isStatus(mixed $status): bool
    {
        return in_array($status, [self::AFFECTED, self::UNAFFECTED, self::UNKNOWN], true);
    }

    /**
     * `<éditeur>:<produit>` d'un CPE 2.3 (préfixe ou nom complet), sans les échappements de la
     * norme CPE (« notepad\+\+ » => « notepad++ »).
     */
    private static function vendorProduct(string $cpe): string
    {
        $fields = explode(':', $cpe);
        if (count($fields) < 5 || $fields[0] !== 'cpe' || $fields[1] !== '2.3') {
            return '';
        }

        return strtolower(str_replace('\\', '', $fields[3] . ':' . $fields[4]));
    }

    /**
     * @param array<mixed> $cve Objet `cve` de NVD.
     * @param list<string> $cpes
     */
    private static function nvdDescribesProduct(array $cve, array $cpes): bool
    {
        foreach (is_array($cve['configurations'] ?? null) ? $cve['configurations'] : [] as $configuration) {
            foreach (is_array($configuration['nodes'] ?? null) ? $configuration['nodes'] : [] as $node) {
                foreach (is_array($node['cpeMatch'] ?? null) ? $node['cpeMatch'] : [] as $match) {
                    $criteria = is_array($match) ? (string) ($match['criteria'] ?? '') : '';
                    if (in_array(self::vendorProduct($criteria), $cpes, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Le produit d'un enregistrement désigne-t-il ce logiciel ? Par un CPE de ses `cpes`, sinon par
     * ses noms d'éditeur et de produit.
     *
     * @param array<mixed> $affected
     * @param array{label: string, keyword: string, cpes: list<string>, vendors: list<string>,
     *     products: list<string>} $product
     */
    private static function designates(array $affected, array $product): bool
    {
        foreach (is_array($affected['cpes'] ?? null) ? $affected['cpes'] : [] as $cpe) {
            if (is_string($cpe) && in_array(self::vendorProduct($cpe), $product['cpes'], true)) {
                return true;
            }
        }
        $vendor = self::normalizeName((string) ($affected['vendor'] ?? ''));
        $vendorMatches = false;
        foreach ($product['vendors'] as $stem) {
            $vendorMatches = $vendorMatches || str_starts_with($vendor, $stem);
        }
        if (!$vendorMatches) {
            return false;
        }
        // Éditeur et produit ensemble (issue #1492) : « Host » n'est retenu qu'avec l'éditeur.
        $raw = (string) ($affected['product'] ?? '');

        return in_array(self::normalizeName($raw), $product['products'], true)
            || in_array(self::editionName($raw, $product['vendors']), $product['products'], true);
    }
}
