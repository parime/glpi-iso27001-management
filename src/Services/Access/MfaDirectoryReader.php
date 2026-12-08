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
 * Issue #917 : lecture directe, en lecture SEULE, des méthodes d'authentification enregistrées chez
 * un fournisseur d'identité (Microsoft Entra ID par Microsoft Graph, Okta, Google Workspace). Les
 * comptes sont rendus au format des lignes de l'import CSV (MfaCoverageRules::parseCsv()), rangés
 * ensuite par MfaCoverage comme un import de ce fournisseur.
 *
 * Codes d'erreur communs (mêmes valeurs que EntraGraphClient::ERROR_*), jamais de texte venant du
 * fournisseur ni de secret.
 *
 * @phpstan-type MfaRow array{account: string, email: string, methods: list<string>, mfa: ?bool,
 *     admin: ?bool, remote: ?bool, excluded: bool, reason: string}
 */
interface MfaDirectoryReader
{
    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_TOO_LARGE = 'too_large';
    /** Google : clé du compte de service illisible ou signature impossible (extension openssl). */
    public const ERROR_KEY = 'invalid_key';
    /**
     * #1086 : Microsoft Graph refuse un rapport faute de licence Microsoft Entra ID P1 ou P2
     * (code « Authentication_RequestFromNonPremiumTenantOrB2CTenant »).
     */
    public const ERROR_LICENSE = 'license_required';

    /** Fournisseur au sens de MfaCoverageRules::PROVIDERS (entra, okta, google). */
    public function provider(): string;

    /**
     * Essai de la connexion : le moins de requêtes possible, rien n'est enregistré. Code d'erreur,
     * vide si la connexion répond.
     */
    public function test(): string;

    /**
     * Lit tous les comptes. complete = false si une limite est atteinte ou en cas d'erreur : rien
     * n'est alors remplacé. notes : nombres utiles au message de fin (par exemple, chez Google, les
     * comptes dont la validation en deux étapes n'est pas imposée).
     *
     * @return array{rows: list<array{account: string, email: string, methods: list<string>, mfa: ?bool,
     *     admin: ?bool, remote: ?bool, excluded: bool, reason: string}>, complete: bool, error: string,
     *     notes: array<string, int>}
     */
    public function readAccounts(bool $scheduled = false): array;
}
