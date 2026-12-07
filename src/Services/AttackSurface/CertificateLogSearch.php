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

/**
 * Issue #856 : recherche des noms d'un domaine dans les journaux publics de transparence des
 * certificats. Seul le domaine est envoyé. Les tests remplacent ce service par un faux serveur
 * (aucun appel réseau en CI).
 */
interface CertificateLogSearch
{
    /**
     * Réponse brute du service public : code HTTP (0 sans réponse), corps, erreur du point de passage
     * HTTP du plugin (null si la réponse est un succès).
     *
     * @return array{status: int, body: string, error: ?string}
     */
    public function search(string $domain): array;
}
