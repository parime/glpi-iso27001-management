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

namespace GlpiPlugin\Grcmanager\Services\Settings;

use Config;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use Session;

/**
 * Issue #1450 : export et import des réglages du plugin en YAML, sur les réglages réels de
 * l'instance (format et contrôles : SettingsFile).
 *
 * Droits : l'export et l'aperçu exigent le droit de modifier la configuration du plugin.
 * L'application change des réglages de tous les modules, dont certains sont réservés, dans leur
 * écran, au droit de modifier la configuration générale de GLPI (adresses internes, analyses de
 * configuration) ou les registres sensibles (fuites de données, contenu des notifications) : elle
 * exige aussi ces deux droits, pour que le fichier ne permette jamais plus que les écrans.
 */
final class SettingsFileStore
{
    /** Contexte de configuration du plugin : le seul que l'import peut écrire. */
    public const CONTEXT = 'plugin:grcmanager';

    /** Aperçu en attente d'application (document lu, jamais le fichier lui-même). */
    public const SESSION_KEY = 'grcmanager_settings_file';

    public static function canUse(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE);
    }

    public static function canApply(): bool
    {
        return self::canUse()
            && (bool) Session::haveRight('config', UPDATE)
            && (bool) Session::haveRight(Installer::SENSITIVE_RIGHT, UPDATE);
    }

    /** @return list<string> clés chiffrées par GLPI (Hooks::SECURED_CONFIGS du plugin) */
    public static function securedKeys(): array
    {
        global $PLUGIN_HOOKS;

        $keys = $PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['grcmanager'] ?? [];

        return is_array($keys) ? array_values(array_map('strval', $keys)) : [];
    }

    /** @return array<string, mixed> réglages en place, état technique exclu */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT);
        $out = [];
        foreach ($values as $key => $value) {
            if (!SettingsFile::isState((string) $key)) {
                $out[(string) $key] = $value;
            }
        }

        return $out;
    }

    /** @return array{size: int, matrix: array<mixed>, labels: array<mixed>} */
    public static function risk(): array
    {
        RiskMatrixConfig::reset();

        return [
            'size'   => RiskMatrixConfig::size(),
            'matrix' => RiskMatrixConfig::load(),
            'labels' => RiskMatrixConfig::labels(),
        ];
    }

    /** Nom du fichier exporté. */
    public static function fileName(): string
    {
        return 'grcmanager-settings-' . date('Y-m-d') . '.yaml';
    }

    /**
     * Fichier YAML des réglages, sans aucun secret. L'export est journalisé. Sans le droit de
     * modifier la configuration du plugin : rien.
     */
    public static function export(): string
    {
        if (!self::canUse()) {
            return '';
        }
        $document = SettingsFile::document(self::settings(), self::securedKeys(), self::risk());
        $header = 'GRC Manager settings (format ' . SettingsFile::FORMAT_VERSION . '), plugin version '
            . (defined('PLUGIN_GRCMANAGER_VERSION') ? PLUGIN_GRCMANAGER_VERSION : '') . "\n"
            . 'Secrets are replaced by "' . SettingsFile::SECRET_PLACEHOLDER
            . '": the value in place is kept on import.' . "\n"
            . 'Identifiers (groups, entities, processes...) refer to objects of the instance that exported the file.';
        AuditLog::record('export', 'Config', 0, 0, 'success', [
            'source'   => 'settings_file',
            'settings' => count($document[SettingsFile::SECTION_SETTINGS]),
        ]);

        return SettingsFile::dump($document, $header);
    }

    /**
     * Lecture d'un fichier reçu et différences avec les réglages en place.
     *
     * @return array{error: string, document: array<string, mixed>, diff: array{lines: list<array<string, mixed>>,
     *     unchanged: int, secrets_kept: int}}
     */
    public static function preview(string $content): array
    {
        if (!self::canUse()) {
            return ['error' => 'upload', 'document' => [], 'diff' => self::emptyDiff()];
        }
        $parsed = SettingsFile::parse($content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error'], 'document' => [], 'diff' => self::emptyDiff()];
        }

        return ['error' => '', 'document' => $parsed['document'], 'diff' => self::diff($parsed['document'])];
    }

    /**
     * @param array<string, mixed> $document
     * @return array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int}
     */
    public static function diff(array $document): array
    {
        $settings = self::settings();

        return SettingsFile::compare(
            $document,
            $settings,
            self::securedKeys(),
            self::risk(),
            static function (string $itemtype, int $id): bool {
                $item = getItemForItemtype($itemtype);

                return $item !== false && $item->getFromDB($id);
            },
            static fn (string $key, string $value): bool => self::movesSecret($settings, $key, $value)
        );
    }

    /**
     * Ce réglage changerait-il la destination d'un secret en place (SecretBinding) ? Le fichier ne
     * contient aucun secret : il ne peut ni le saisir de nouveau, ni l'effacer.
     *
     * @param array<string, mixed> $settings
     */
    private static function movesSecret(array $settings, string $key, string $value): bool
    {
        $values = [$key => $value];

        return SecretBinding::guard($settings, $values) !== [];
    }

    /**
     * Applique les lignes cochées. Les différences sont recalculées sur les réglages du moment :
     * une ligne devenue identique ou refusée depuis l'aperçu n'est pas écrite. Chaque changement est
     * journalisé (avant, après).
     *
     * @param array<string, mixed> $document
     * @param list<string> $keys clés cochées (« settings.<clé> », « risk_matrix.matrix »...)
     * @return int nombre de réglages changés
     */
    public static function apply(array $document, array $keys): int
    {
        if (!self::canApply()) {
            return 0;
        }
        $changed = 0;
        foreach (self::diff($document)['lines'] as $line) {
            if ($line['status'] !== SettingsFile::STATUS_CHANGE || !in_array($line['key'], $keys, true)) {
                continue;
            }
            if ($line['section'] === SettingsFile::SECTION_SETTINGS) {
                $value = SettingsFile::storeValue($line['value']);
                // Vérifié de nouveau : une ligne déjà appliquée a pu changer l'effet de celle-ci.
                if (self::movesSecret(self::settings(), (string) $line['name'], $value)) {
                    continue;
                }
                Config::setConfigurationValues(self::CONTEXT, [(string) $line['name'] => $value]);
            } elseif ($line['name'] === 'matrix' && is_array($line['value'])) {
                RiskMatrixConfig::save($line['value']);
            } elseif ($line['name'] === 'labels' && is_array($line['value'])) {
                RiskMatrixConfig::saveLabels($line['value']);
            } else {
                continue;
            }
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'source' => 'settings_file',
                'key'    => $line['key'],
                'before' => $line['old'],
                'after'  => $line['new'],
            ]);
            $changed++;
        }

        return $changed;
    }

    /** @return array<string, string> raison d'un refus => libellé */
    public static function reasonLabels(): array
    {
        return [
            SettingsFile::REASON_UNKNOWN      => __('Unknown key: it is not a setting of this instance', 'grcmanager'),
            SettingsFile::REASON_STATE        => __('Technical state kept by the plugin, not a setting', 'grcmanager'),
            SettingsFile::REASON_INVALID      => __('Invalid value for this setting', 'grcmanager'),
            SettingsFile::REASON_SECRET       => __(
                'Secret: enter it in its own screen, never in a file',
                'grcmanager'
            ),
            SettingsFile::REASON_SCALE_SIZE   => __(
                'Other matrix size: change it with the dedicated screen first',
                'grcmanager'
            ),
            SettingsFile::REASON_SECRET_BOUND => __(
                'A saved secret is tied to this address: change it in the connector screen, entering the secret again',
                'grcmanager'
            ),
            SettingsFile::REASON_MISSING_ITEM => __(
                'The group or entity does not exist on this instance',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> erreur du fichier => libellé */
    public static function errorLabels(): array
    {
        return [
            SettingsFile::ERROR_SIZE     => sprintf(
                __('The file is larger than %d KB.', 'grcmanager'),
                intdiv(SettingsFile::MAX_BYTES, 1024)
            ),
            SettingsFile::ERROR_EMPTY    => __('The file is empty.', 'grcmanager'),
            SettingsFile::ERROR_YAML     => __('The file is not valid YAML.', 'grcmanager'),
            SettingsFile::ERROR_TOO_DEEP => __('The file is too large or too deeply nested.', 'grcmanager'),
            SettingsFile::ERROR_FORMAT   => __('This is not a GRC Manager settings file (format 1).', 'grcmanager'),
            'upload'                     => __('Choose a settings file (.yaml) exported by GRC Manager.', 'grcmanager'),
        ];
    }

    /** @return array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int} */
    private static function emptyDiff(): array
    {
        return ['lines' => [], 'unchanged' => 0, 'secrets_kept' => 0];
    }
}
