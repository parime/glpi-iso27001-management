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
 * Issue #1446 : liste officielle des licences et des exceptions SPDX, embarquée dans le plugin
 * (resources/spdx/license-list.json, extraite par tools/spdx_compact.py des fichiers
 * json/licenses.json et json/exceptions.json d'une version publiée de
 * https://github.com/spdx/license-list-data ; la même liste est affichée sur
 * https://spdx.org/licenses/). Aucun appel extérieur : la liste est mise à jour avec le plugin.
 *
 * Les identifiants se comparent sans tenir compte de la casse (spécification SPDX 2.3, annexe D.2
 * « Case sensitivity », https://spdx.github.io/spdx-spec/v2.3/SPDX-license-expressions/#d2-case-sensitivity) ;
 * la forme canonique de la liste est gardée pour l'affichage et le lien vers spdx.org.
 *
 * Familles de copyleft proposées : liste « Copyleft » du Blue Oak Council, version 11
 * (https://blueoakcouncil.org/copyleft, données https://blueoakcouncil.org/copyleft.json), reprise
 * telle quelle. SPDX ne classe pas les licences par famille.
 */
final class SpdxLicenseList
{
    public const FAMILY_WEAK = 'weak';
    public const FAMILY_STRONG = 'strong';
    public const FAMILY_NETWORK = 'network';
    public const FAMILY_MAXIMAL = 'maximal';

    /** Source des familles de copyleft (Blue Oak Council, version 11 de copyleft.json). */
    public const FAMILIES_SOURCE = 'https://blueoakcouncil.org/copyleft';

    public const LIST_URL = 'https://spdx.org/licenses/';

    /**
     * Familles de copyleft, identifiants SPDX repris de https://blueoakcouncil.org/copyleft.json
     * (version 11), dans l'ordre de ce fichier.
     */
    public const FAMILIES = [
        self::FAMILY_WEAK    => [
            'CECILL-1.0', 'CECILL-1.1', 'CECILL-2.0', 'CECILL-2.1', 'CECILL-C', 'CDDL-1.0', 'CDDL-1.1', 'CPL-1.0',
            'EPL-1.0', 'EPL-2.0', 'ErlPL-1.1', 'LGPL-2.0-only', 'LGPL-2.0-or-later', 'LGPL-2.1-only',
            'LGPL-2.1-or-later', 'LGPL-3.0-only', 'LGPL-3.0-or-later', 'IPL-1.0', 'MS-RL', 'MPL-1.0', 'MPL-1.1',
            'MPL-2.0', 'MPL-2.0-no-copyleft-exception', 'SPL-1.0',
        ],
        self::FAMILY_STRONG  => [
            'BSD-Protection', 'copyleft-next-0.3.0', 'copyleft-next-0.3.1', 'GPL-1.0-only', 'GPL-1.0-or-later',
            'GPL-2.0-only', 'GPL-2.0-or-later', 'GPL-3.0-only', 'GPL-3.0-or-later', 'QPL-1.0', 'Sleepycat',
        ],
        self::FAMILY_NETWORK => [
            'AGPL-1.0-only', 'AGPL-1.0-or-later', 'AGPL-3.0-only', 'AGPL-3.0-or-later', 'APSL-1.0', 'APSL-1.1',
            'APSL-1.2', 'APSL-2.0', 'CPAL-1.0', 'EUPL-1.0', 'EUPL-1.1', 'EUPL-1.2', 'NPOSL-3.0', 'OSL-1.0',
            'OSL-1.1', 'OSL-2.0', 'OSL-2.1', 'OSL-3.0', 'RPSL-1.0', 'SSPL-1.0',
        ],
        self::FAMILY_MAXIMAL => [
            'CAL-1.0', 'CAL-1.0-Combined-Work-Exception', 'Parity-6.0.0', 'Parity-7.0.0', 'RPL-1.1', 'RPL-1.5',
        ],
    ];

    /**
     * @var array{version: string, date: string, licenses: array<string, array{0: string, 1: int}>,
     *     exceptions: array<string, array{0: string, 1: int}>}|null
     */
    private static ?array $data = null;

    /** @var array<string, string>|null identifiant en minuscules => forme canonique */
    private static ?array $licenseIndex = null;

    /** @var array<string, string>|null */
    private static ?array $exceptionIndex = null;

    /** Fichier lu à la place de la liste embarquée (tests). */
    public static ?string $path = null;

    /**
     * @return array{version: string, date: string, licenses: array<string, array{0: string, 1: int}>,
     *     exceptions: array<string, array{0: string, 1: int}>}
     */
    private static function data(): array
    {
        if (self::$data === null) {
            $file = self::$path ?? dirname(__DIR__, 3) . '/resources/spdx/license-list.json';
            $decoded = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
            $decoded = is_array($decoded) ? $decoded : [];
            $read = static function (mixed $list): array {
                $out = [];
                foreach (is_array($list) ? $list : [] as $id => $entry) {
                    if (is_string($id) && is_array($entry)) {
                        $out[$id] = [(string) ($entry[0] ?? $id), (int) ($entry[1] ?? 0)];
                    }
                }

                return $out;
            };
            self::$data = [
                'version'    => (string) ($decoded['licenseListVersion'] ?? ''),
                'date'       => (string) ($decoded['releaseDate'] ?? ''),
                'licenses'   => $read($decoded['licenses'] ?? null),
                'exceptions' => $read($decoded['exceptions'] ?? null),
            ];
            self::$licenseIndex = null;
            self::$exceptionIndex = null;
        }

        return self::$data;
    }

    public static function reset(): void
    {
        self::$data = null;
        self::$licenseIndex = null;
        self::$exceptionIndex = null;
    }

    /** Version de la liste embarquée (par exemple « 3.29.0 »). */
    public static function version(): string
    {
        return self::data()['version'];
    }

    public static function releaseDate(): string
    {
        return self::data()['date'];
    }

    /** Forme canonique d'un identifiant de licence de la liste, null s'il n'y est pas. */
    public static function canonicalLicense(string $id): ?string
    {
        if (self::$licenseIndex === null) {
            self::$licenseIndex = [];
            foreach (array_keys(self::data()['licenses']) as $canonical) {
                self::$licenseIndex[strtolower($canonical)] = $canonical;
            }
        }

        return self::$licenseIndex[strtolower($id)] ?? null;
    }

    /** Forme canonique d'un identifiant d'exception de la liste, null s'il n'y est pas. */
    public static function canonicalException(string $id): ?string
    {
        if (self::$exceptionIndex === null) {
            self::$exceptionIndex = [];
            foreach (array_keys(self::data()['exceptions']) as $canonical) {
                self::$exceptionIndex[strtolower($canonical)] = $canonical;
            }
        }

        return self::$exceptionIndex[strtolower($id)] ?? null;
    }

    public static function licenseName(string $canonical): string
    {
        return self::data()['licenses'][$canonical][0] ?? ($canonical);
    }

    public static function isDeprecated(string $canonical): bool
    {
        return (self::data()['licenses'][$canonical][1] ?? 0) === 1
            || (self::data()['exceptions'][$canonical][1] ?? 0) === 1;
    }

    /** Page officielle d'une licence ou d'une exception de la liste. */
    public static function url(string $canonical): string
    {
        return self::LIST_URL . rawurlencode($canonical) . '.html';
    }

    /**
     * Licences de la liste encore en vigueur (identifiant => nom), pour la saisie des règles.
     *
     * @return array<string, string>
     */
    public static function currentLicenses(): array
    {
        $out = [];
        foreach (self::data()['licenses'] as $id => [$name, $deprecated]) {
            if ($deprecated === 0) {
                $out[$id] = $name;
            }
        }

        return $out;
    }

    /**
     * Exceptions de la liste encore en vigueur (identifiant => nom).
     *
     * @return array<string, string>
     */
    public static function currentExceptions(): array
    {
        $out = [];
        foreach (self::data()['exceptions'] as $id => [$name, $deprecated]) {
            if ($deprecated === 0) {
                $out[$id] = $name;
            }
        }

        return $out;
    }
}
