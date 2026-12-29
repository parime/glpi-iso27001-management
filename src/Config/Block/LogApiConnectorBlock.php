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

use Computer;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules;
use Html;
use Session;

/**
 * Issue #924 : connexion en lecture seule aux plateformes de journaux (Graylog, Elastic ou
 * OpenSearch, Splunk) pour la couverture de la journalisation : adresse en champs séparés (#1288),
 * secret chiffré jamais réaffiché, options de lecture, « Tester la connexion ». La lecture sur clic
 * et ses résultats sont sur la page Couverture de la journalisation (Parc > Sécurité du parc), dont
 * le chemin est seulement nommé ici. Droits d'origine de la page : lecture du plugin et des
 * ordinateurs pour voir, modification du plugin pour enregistrer.
 */
final class LogApiConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-logapi-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 65;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_log_api_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return LogCoverage::canView();
    }

    public static function data(): array
    {
        $labels = LogCoverage::platformLabels();
        $platforms = [];
        foreach (LogApiRules::PLATFORMS as $platform) {
            $lastRead = LogApiConfig::lastRead($platform);
            $platforms[$platform] = ConnectorDraft::apply(self::ANCHOR . '-' . $platform, [
                'platform'   => $platform,
                'label'      => $labels[$platform],
                // Issue #1288 : adresse découpée pour le formulaire, jamais une adresse complète.
                'url_parts'  => ConnectorAddress::parts(LogApiConfig::rawUrl($platform)),
                // Le secret n'est jamais renvoyé, seulement sa présence.
                'has_secret' => LogApiConfig::hasSecret($platform),
                'configured' => LogApiConfig::isConfigured($platform),
                'options'    => LogApiConfig::options($platform),
                'last_read'  => $lastRead['date'] !== '' ? (string) Html::convDateTime($lastRead['date']) : '',
                'last_error' => $lastRead['error'] !== ''
                    ? LogCoverage::apiErrorMessage($lastRead['error'], $platform) : '',
            ]);
        }

        return [
            'logapi' => [
                'platforms'     => $platforms,
                'lookback'      => LogApiConfig::lookbackDays(),
                'max_lookback'  => LogApiRules::MAX_LOOKBACK_DAYS,
                'allow_private' => Http::allowsPrivateNetworks(),
                'page_path'     => AssetSecurity::menuPath(LogCoverage::getTypeName()),
                'defaults'      => [
                    'index'        => LogApiRules::DEFAULT_INDEX,
                    'host_field'   => LogApiRules::DEFAULT_HOST_FIELD,
                    'time_field'   => LogApiRules::DEFAULT_TIME_FIELD,
                    'splunk_index' => LogApiRules::DEFAULT_SPLUNK_INDEX,
                    'field'        => LogApiRules::DEFAULT_GRAYLOG_FIELD,
                ],
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_logapi']) && !isset($_POST['test_logapi']) && !isset($_POST['save_logapi_lookback'])) {
            return false;
        }
        Session::checkRight(LogCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        $platform = (string) ($_POST['logapi_platform'] ?? '');
        if (isset($_POST['save_logapi_lookback'])) {
            $saved = LogApiConfig::saveLookback($_POST['logapi_lookback_days'] ?? '');
            if ($saved['changes'] !== []) {
                AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
            }
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        } elseif (!in_array($platform, LogApiRules::PLATFORMS, true)) {
            Session::addMessageAfterRedirect(htmlescape(__('Unknown log platform.', 'grcmanager')), false, ERROR);
        } elseif (isset($_POST['save_logapi'])) {
            self::save($platform);
        } else {
            self::test($platform);
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(string $platform): void
    {
        $field = 'logapi_' . $platform;
        $options = [
            'auth'       => $_POST[$field . '_auth'] ?? '',
            'username'   => $_POST[$field . '_username'] ?? '',
            'index'      => $_POST[$field . '_index'] ?? '',
            'host_field' => $_POST[$field . '_host_field'] ?? '',
            'time_field' => $_POST[$field . '_time_field'] ?? '',
            'field'      => $_POST[$field . '_field'] ?? '',
        ];
        $saved = LogApiConfig::save(
            $platform,
            ConnectorAddress::fromPost($_POST, $field . '_url'),
            (string) ($_POST[$field . '_secret'] ?? ''),
            !empty($_POST[$field . '_clear_secret']),
            $options
        );
        $typed = [
            'url_parts' => ConnectorAddress::partsFromPost($_POST, $field . '_url'),
            'options'   => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $options),
        ];
        if (ConnectorDraft::refused($saved['error'] ?? '', self::ANCHOR . '-' . $platform, $typed)) {
            return;
        }
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: check the address (https://, or http:// when internal addresses are allowed, without user '
                    . 'name, password or parameters), the index and the field names.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%s settings saved.', 'grcmanager'),
            LogCoverage::platformLabels()[$platform]
        )));
    }

    /** Essai de la connexion enregistrée : lecture complète, rien n'est enregistré. */
    private static function test(string $platform): void
    {
        $result = LogCoverage::testApi($platform);
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(LogCoverage::apiErrorMessage($result['error'], $platform)),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Connection to %1$s succeeded: %2$d host(s) sent logs during the period read.', 'grcmanager'),
            LogCoverage::platformLabels()[$platform],
            $result['hosts']
        )));
    }
}
