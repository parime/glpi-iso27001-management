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

namespace GlpiPlugin\Grcmanager\Config;

use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use Session;

/**
 * Formulaire d'un connecteur refusé parce que son secret doit être saisi de nouveau
 * (SecretBinding) : message, et champs saisis remis une seule fois dans le formulaire. Un secret
 * n'est jamais gardé ici.
 */
final class ConnectorDraft
{
    public const SESSION_KEY = 'grcmanager_connector_draft';

    /** Durée de vie (secondes) : le temps de la redirection vers le formulaire. */
    private const LIFETIME = 120;

    public static function message(): string
    {
        return __(
            'Not saved: enter the secret (password, token or key) again. A saved secret is only sent to the '
                . 'server it was entered for: a new address, protocol, port or region, or turning off the '
                . 'certificate verification, requires entering it again.',
            'grcmanager'
        );
    }

    /**
     * Vrai si l'enregistrement est refusé faute de secret : le message est posé et les champs sont
     * gardés pour le formulaire.
     *
     * @param array<string, mixed> $fields champs saisis, sous les noms du gabarit, sans aucun secret
     */
    public static function refused(string $error, string $form, array $fields): bool
    {
        if ($error !== SecretBinding::ERROR_SECRET_REQUIRED) {
            return false;
        }
        self::keep($form, $fields);
        Session::addMessageAfterRedirect(htmlescape(self::message()), false, ERROR);

        return true;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function keep(string $form, array $fields): void
    {
        $_SESSION[self::SESSION_KEY] = ['form' => $form, 'time' => time(), 'fields' => $fields];
    }

    /**
     * Données du formulaire, avec les champs gardés s'il vient d'être refusé.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function apply(string $form, array $data): array
    {
        $draft = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($draft) || ($draft['form'] ?? null) !== $form) {
            return $data;
        }
        unset($_SESSION[self::SESSION_KEY]);
        if (time() - (int) ($draft['time'] ?? 0) > self::LIFETIME || !is_array($draft['fields'] ?? null)) {
            return $data;
        }

        return array_replace($data, $draft['fields']);
    }
}
