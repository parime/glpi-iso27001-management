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

namespace GlpiPlugin\Grcmanager\Services\AttackSurface;

use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #856 : recherche dans crt.sh (https://crt.sh/), service public et gratuit de recherche dans
 * les journaux de transparence des certificats, exploité par Sectigo ; code public :
 * https://github.com/crtsh. L'interface JSON n'a pas de documentation formelle (voir
 * AttackSurfaceRules) : la réponse est lue de façon défensive.
 *
 * - Point de passage HTTP du plugin (Compat\Http) : proxy de GLPI, adresses internes refusées,
 *   redirections refusées, délai d'attente total.
 * - User-Agent générique, sans nom de personne, d'organisation ni de projet ; aucun autre en-tête
 *   que l'acceptation du JSON. Seul le domaine figure dans l'adresse.
 * - crt.sh est souvent lent ou indisponible (réponses 502, 503, délais) : le délai est large et
 *   l'échec est rapporté tel quel, sans nouvel essai immédiat.
 */
final class CrtShSearch implements CertificateLogSearch
{
    /** Délai total d'une recherche (secondes) : crt.sh répond parfois en plusieurs dizaines de secondes. */
    public const TIMEOUT = 45;

    public const USER_AGENT = 'Mozilla/5.0 (compatible; certificate-transparency-lookup)';

    public function search(string $domain): array
    {
        $error = null;
        $response = Http::send('GET', AttackSurfaceRules::crtShUrl($domain), [
            'User-Agent' => self::USER_AGENT,
            'Accept'     => 'application/json',
        ], $error, self::TIMEOUT);

        return ['status' => $response['status'], 'body' => $response['body'], 'error' => $error];
    }
}
