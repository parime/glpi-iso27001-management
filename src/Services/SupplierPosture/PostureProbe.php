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

namespace GlpiPlugin\Grcmanager\Services\SupplierPosture;

/**
 * Issue #875 : lectures passives de la posture externe d'un fournisseur, en plus des questions DNS
 * de la sécurité de la messagerie (DnsReader, #855). Rien d'autre n'est demandé : aucun balayage de
 * ports, aucune page web lue, aucune authentification. Les tests remplacent cette sonde par des
 * réponses fictives (aucun appel réseau en CI).
 */
interface PostureProbe
{
    /**
     * Enregistrements CAA du domaine (RFC 8659), sous la forme « tag valeur », [] si aucun.
     *
     * @return list<string>
     */
    public function caa(string $domain): array;

    /**
     * Certificat présenté par le port 443 du nom (poignée de main TLS seulement, aucune requête HTTP).
     *
     * @return array{status: string, host: string, trusted: bool, issuer: string, expires: ?string,
     *     protocol: string}
     *     status : ok, unreachable (pas de réponse TLS), internal (adresse interne refusée par la
     *     politique des connexions sortantes), unavailable (extension OpenSSL absente)
     */
    public function tls(string $host): array;

    /**
     * Date d'expiration de l'enregistrement du domaine lue dans le RDAP public (RFC 9083), par le
     * serveur que désigne l'annuaire de l'IANA (RFC 9224).
     *
     * @return array{status: string, expires: ?string}
     *     status : ok, not_found (le registre ne connaît pas le nom), unavailable (pas de serveur
     *     RDAP pour l'extension, réponse illisible, connexion refusée ou en échec)
     */
    public function rdap(string $domain): array;
}
