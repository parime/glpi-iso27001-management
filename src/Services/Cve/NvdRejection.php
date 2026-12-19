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
 * Issue #1619 : CVE rejetées par NVD (« Rejected », « DO NOT USE THIS CANDIDATE NUMBER »).
 *
 * Une CVE rejetée n'est pas une vulnérabilité : son identifiant a été retiré par son autorité de
 * numérotation (doublon, erreur, signalement non fondé). NVD la garde pourtant dans ses réponses
 * par défaut. Documentation de l'API CVE 2.0 (https://nvd.nist.gov/developers/vulnerabilities) :
 * - paramètre `noRejected` : « By default, the CVE API includes CVE records with the REJECT or
 *   Rejected status. This parameter excludes CVE records with the REJECT or Rejected status from
 *   API response. Please note, this parameter is provided without a parameter value. » ;
 * - champ `vulnStatus` de chaque `vulnerabilities[].cve` : statut de la CVE dans NVD, « Rejected »
 *   pour une CVE rejetée (https://nvd.nist.gov/vuln/vulnerability-status).
 *
 * Le statut n'était pas enregistré dans le cache avant ce correctif : pour les lignes déjà en
 * base, la description anglaise que NVD donne aux CVE rejetées sert de repère (« ** REJECT ** »
 * pour les anciennes, « Rejected reason: » pour les récentes).
 *
 * Règles pures, sans base ni réseau, testées seules.
 */
final class NvdRejection
{
    /** Paramètre à ajouter à la requête NVD, sans valeur (voir la documentation citée). */
    public const QUERY_FLAG = 'noRejected';

    public const STATUS_REJECTED = 'Rejected';

    /** Débuts de la description d'une CVE rejetée, pour les motifs LIKE de la purge. */
    public const DESCRIPTION_PREFIXES = ['** REJECT **', 'Rejected reason:'];

    /**
     * Ajoute `noRejected` (sans valeur) à une adresse de l'API CVE 2.0.
     */
    public static function withoutRejected(string $url): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . self::QUERY_FLAG;
    }

    /**
     * @param array<string, mixed> $cve Élément `vulnerabilities[].cve` d'une réponse NVD.
     */
    public static function isRejected(array $cve): bool
    {
        $status = is_string($cve['vulnStatus'] ?? null) ? trim($cve['vulnStatus']) : '';
        if (strcasecmp($status, self::STATUS_REJECTED) === 0 || strcasecmp($status, 'REJECT') === 0) {
            return true;
        }
        // Entrée sans statut : la description anglaise suffit.
        if ($status === '') {
            foreach (is_array($cve['descriptions'] ?? null) ? $cve['descriptions'] : [] as $description) {
                if (
                    is_array($description) && ($description['lang'] ?? '') === 'en'
                    && self::isRejectedDescription((string) ($description['value'] ?? ''))
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function isRejectedDescription(?string $description): bool
    {
        $description = ltrim((string) $description);
        foreach (self::DESCRIPTION_PREFIXES as $prefix) {
            if (strncasecmp($description, $prefix, strlen($prefix)) === 0) {
                return true;
            }
        }

        return false;
    }
}
