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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Navigation\Section\PeopleSection;
use GlpiPlugin\Grcmanager\Services\Training\MantraClient;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraRules;
use Session;

/**
 * Issue #1225 : connexion à l'API publique de Mantra (LibraCyber) : adresse, identifiant et secret
 * du client (secret chiffré, jamais réaffiché), société, entité, délai d'attente, synchronisation
 * automatique et sa fréquence, essai de la connexion. La synchronisation à la demande et les
 * résultats sont sur la page d'exploitation (Personnes et sensibilisation > Sensibilisation
 * (Mantra)). Droits : lecture du plugin pour voir, modification du plugin pour enregistrer.
 */
final class MantraConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-mantra-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 84;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_mantra_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return MantraAwareness::canView();
    }

    public static function data(): array
    {
        $cron = MantraAwareness::cronState();
        $frequencies = [
            3600   => __('Every hour', 'grcmanager'),
            21600  => __('Every 6 hours', 'grcmanager'),
            43200  => __('Every 12 hours', 'grcmanager'),
            86400  => __('Every day', 'grcmanager'),
            604800 => __('Every week', 'grcmanager'),
        ];

        return [
            'mantra' => ConnectorDraft::apply(self::ANCHOR, [
                // Le secret n'est jamais renvoyé, seulement sa présence.
                'enabled'         => MantraConfig::isEnabled(),
                'url'             => MantraConfig::rawUrl(),
                'default_url'     => MantraRules::DEFAULT_BASE_URL,
                // Issue #1288 : adresses découpées pour le formulaire, jamais une adresse complète.
                'url_parts'         => ConnectorAddress::parts(MantraConfig::rawUrl()),
                'default_url_parts' => ConnectorAddress::parts(MantraRules::DEFAULT_BASE_URL),
                'client_id'       => MantraConfig::clientId(),
                'has_secret'      => MantraConfig::hasSecret(),
                'company_id'      => MantraConfig::companyId() > 0 ? MantraConfig::companyId() : '',
                'entities_id'     => MantraConfig::entityId(),
                'timeout'         => MantraConfig::timeout(),
                'timeout_default' => MantraClient::TIMEOUT,
                'timeout_min'     => MantraClient::MIN_TIMEOUT,
                'timeout_max'     => MantraClient::MAX_TIMEOUT,
                'configured'      => MantraConfig::isConfigured(),
                'frequency'       => MantraRules::normalizeFrequency($cron['frequency']),
                'frequencies'     => $frequencies,
                'cron_url'        => $cron['url'],
                'cron_active'     => $cron['active'],
                'allow_private'   => Http::allowsPrivateNetworks(),
                // Chemin cité en texte : la configuration ne mène pas à l'exploitation.
                'page_path'       => sprintf(
                    '%s > %s > %s',
                    Menu::getMenuName(),
                    PeopleSection::title(),
                    MantraAwareness::getTypeName()
                ),
            ]),
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_mantra']) && !isset($_POST['test_mantra'])) {
            return false;
        }
        Session::checkRight(MantraAwareness::RIGHTNAME, UPDATE);
        if (isset($_POST['save_mantra'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $entity = (int) ($_POST['mantra_entities_id'] ?? MantraConfig::entityId());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = MantraConfig::entityId();
        }
        $saved = MantraConfig::save(
            !empty($_POST['mantra_enabled']),
            ConnectorAddress::fromPost($_POST, 'mantra_url'),
            (string) ($_POST['mantra_client_id'] ?? ''),
            (string) ($_POST['mantra_client_secret'] ?? ''),
            !empty($_POST['mantra_clear_secret']),
            (string) ($_POST['mantra_company_id'] ?? ''),
            $entity,
            (string) ($_POST['mantra_timeout'] ?? '')
        );
        $frequency = MantraRules::normalizeFrequency($_POST['mantra_frequency'] ?? MantraRules::DEFAULT_FREQUENCY);
        $typed = [
            'enabled'     => !empty($_POST['mantra_enabled']),
            'url_parts'   => ConnectorAddress::partsFromPost($_POST, 'mantra_url'),
            'client_id'   => (string) ($_POST['mantra_client_id'] ?? ''),
            'company_id'  => (string) ($_POST['mantra_company_id'] ?? ''),
            'entities_id' => $entity,
            'timeout'     => (string) ($_POST['mantra_timeout'] ?? ''),
            'frequency'   => $frequency,
        ];
        if (ConnectorDraft::refused($saved['error'] ?? '', self::ANCHOR, $typed)) {
            return;
        }
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: the address of the API must start with https:// (or http:// when internal addresses '
                    . 'are allowed), without user name, password or parameters.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        MantraAwareness::syncCron(MantraConfig::isEnabled(), $frequency);
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Mantra settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : jeton et nombres totaux, rien n'est enregistré. */
    private static function test(): void
    {
        $test = MantraConfig::client()->testConnection();
        if (!$test['ok']) {
            $message = MantraAwareness::errorLabel($test['error']);
            if ($test['error'] === MantraClient::ERROR_COMPANY && $test['companies'] !== []) {
                $message .= ' ' . sprintf(
                    __('Companies available: %s', 'grcmanager'),
                    implode(', ', array_map('strval', $test['companies']))
                );
            }
            Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

            return;
        }
        $message = sprintf(
            __(
                'Connection to Mantra succeeded (company %1$d): %2$s person(s) and %3$s phishing simulation(s) '
                    . 'visible.',
                'grcmanager'
            ),
            $test['company'],
            $test['users'] !== null ? (string) $test['users'] : '?',
            $test['simulations'] !== null ? (string) $test['simulations'] : '?'
        );
        if ($test['warning'] !== '') {
            $message .= ' ' . MantraAwareness::errorLabel($test['warning']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $test['warning'] === '' ? INFO : WARNING);
    }
}
