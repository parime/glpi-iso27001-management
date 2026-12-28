<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\Services\Mcp\McpProtocol;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use Session;

/**
 * Issue #876 : bloc « Assistant IA (MCP) » de l'onglet Connecteurs.
 * - réglages (activation, désactivée par défaut ; domaines exposés ; noms de personnes ; appels par minute ; durée
 *   maximale des jetons) : droit de modifier la configuration du plugin ET celle de GLPI, comme la
 *   page de confiance (#874), car ils ouvrent un point d'entrée ;
 * - jetons : chacun crée et révoque les siens (l'assistant aura ses droits, jamais plus) ; un
 *   administrateur (configuration de GLPI) voit et révoque tous les jetons ;
 * - « Tester » : le protocole réel avec les droits de l'utilisateur connecté ;
 * - aide en langage simple et exemple de configuration générique d'un client MCP.
 */
final class McpServerBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-mcp-server-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 88;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_mcp_server.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    private static function isAdministrator(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE) && (bool) Session::haveRight('config', UPDATE);
    }

    public static function data(): array
    {
        $settings = McpSettings::all();
        $administrator = self::isAdministrator();
        $userId = (int) Session::getLoginUserID();
        $created = McpToken::pullForDisplay();
        $scopeLabels = [
            McpRules::SCOPE_RISKS      => __('Risks (register and risk records)', 'grcmanager'),
            McpRules::SCOPE_SOA        => __('Statement of applicability and compliance by framework', 'grcmanager'),
            McpRules::SCOPE_EVIDENCE   => __(
                'Evidence (document names and validity dates, never the files)',
                'grcmanager'
            ),
            McpRules::SCOPE_INCIDENTS  => __(
                'Security incidents, including those marked as a personal data breach',
                'grcmanager'
            ),
            // Issue #1433.
            McpRules::SCOPE_AUDITS     => __(
                'Audits (programme, audits, findings and their corrective actions)',
                'grcmanager'
            ),
            McpRules::SCOPE_SUPPLIERS  => __(
                'Suppliers (criticality, assessments, review dates, external posture)',
                'grcmanager'
            ),
            McpRules::SCOPE_CONTINUITY => __(
                'Business continuity (impact analysis, plans, recovery tests)',
                'grcmanager'
            ),
        ];
        $endpoint = McpSettings::endpointURL();

        return [
            'mcp' => [
                'enabled'        => $settings['enabled'],
                'scopes'         => $settings['scopes'],
                'names'          => $settings['names'],
                'scope_labels'   => $scopeLabels,
                'rate_limit'     => $settings['rate_limit'],
                'max_rate_limit' => McpRules::MAX_RATE_LIMIT,
                'token_days'     => $settings['token_days'],
                'max_token_days' => McpRules::MAX_TOKEN_DAYS,
                'endpoint'       => $endpoint,
                'versions'       => implode(', ', McpProtocol::supportedVersions()),
                'can_configure'  => $administrator,
                'my_tokens'      => McpToken::listFor($userId),
                'all_tokens'     => $administrator ? McpToken::listFor(null) : [],
                'created_token'  => $created,
                // Exemple générique de configuration d'un client MCP (adresse et en-tête), sans
                // recommander de produit : la forme exacte dépend de l'assistant choisi.
                'client_example' => (string) json_encode([
                    'mcpServers' => [
                        'glpi-grc' => [
                            'type'    => 'http',
                            'url'     => $endpoint,
                            'headers' => ['Authorization' => 'Bearer ' . ($created ?? '<token>')],
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'logs_url'       => (bool) Session::haveRight('logs', READ) ? \Glpi\Event::getSearchURL() : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (isset($_POST['update_mcp_settings'])) {
            // Réglage qui ouvre un point d'entrée : droit de configuration de GLPI exigé en plus.
            Session::checkRight(Installer::RIGHT_NAME, UPDATE);
            Session::checkRight('config', UPDATE);
            $changes = McpSettings::save($_POST);
            if ($changes !== []) {
                AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            }
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')), false, INFO);
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }
        if (isset($_POST['create_mcp_token'])) {
            Session::checkRight(Installer::RIGHT_NAME, READ);
            if (!McpSettings::isEnabled()) {
                Session::addMessageAfterRedirect(
                    htmlescape(__('The MCP server is disabled: no token can be created.', 'grcmanager')),
                    false,
                    ERROR
                );
            } else {
                $userId = (int) Session::getLoginUserID();
                McpToken::rememberForDisplay(McpToken::generate(
                    $userId,
                    (string) ($_POST['mcp_token_name'] ?? ''),
                    $_POST['mcp_token_days'] ?? null
                ));
                AuditLog::record('config_change', McpToken::class, 0, 0, 'success', ['mcp_token' => 'created']);
                Session::addMessageAfterRedirect(
                    htmlescape(__('Token created. Copy it now: it will not be shown again.', 'grcmanager')),
                    false,
                    INFO
                );
            }
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }
        if (isset($_POST['revoke_mcp_token'])) {
            Session::checkRight(Installer::RIGHT_NAME, READ);
            $tokenId = (int) ($_POST['mcp_token_id'] ?? 0);
            $revoked = McpToken::revoke($tokenId, (int) Session::getLoginUserID(), self::isAdministrator());
            if ($revoked) {
                AuditLog::record('config_change', McpToken::class, $tokenId, 0, 'success', ['mcp_token' => 'revoked']);
            }
            Session::addMessageAfterRedirect(
                htmlescape($revoked
                    ? __('Token revoked.', 'grcmanager')
                    : __('This token cannot be revoked.', 'grcmanager')),
                false,
                $revoked ? INFO : ERROR
            );
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }
        if (isset($_POST['test_mcp_server'])) {
            Session::checkRight(Installer::RIGHT_NAME, READ);
            self::reportTest();
            MovedSettings::redirect(self::ANCHOR);

            return true;
        }

        return false;
    }

    private static function reportTest(): void
    {
        if (!McpSettings::isEnabled()) {
            Session::addMessageAfterRedirect(
                htmlescape(__('The MCP server is disabled: enable it, save, then test again.', 'grcmanager')),
                false,
                WARNING
            );

            return;
        }
        $result = McpEndpoint::selfTest();
        if (!$result['ok']) {
            Session::addMessageAfterRedirect(
                htmlescape(__('The MCP server did not answer as expected.', 'grcmanager')),
                false,
                ERROR
            );

            return;
        }
        $message = $result['tools'] === []
            ? __(
                'The MCP server answers, but no data is exposed to you: check the data exposed and your rights.',
                'grcmanager'
            )
            : sprintf(
                __(
                    'The MCP server answers (protocol versions %1$s). Tools available with your rights: %2$s.',
                    'grcmanager'
                ),
                implode(', ', $result['versions']),
                implode(', ', $result['tools'])
            );
        Session::addMessageAfterRedirect(htmlescape($message), false, $result['tools'] === [] ? WARNING : INFO);
    }
}
