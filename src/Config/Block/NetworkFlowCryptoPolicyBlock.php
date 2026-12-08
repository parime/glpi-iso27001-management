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
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\NetworkFlowVpn;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowVpnRules as Rules;
use Html;
use Session;

/**
 * Issue #832 : politique de cryptographie des VPN de la matrice des flux (algorithmes autorisés,
 * versions d'IKE et de TLS, durées de vie maximales), réglée une fois par l'administrateur dans
 * l'onglet « Parc ». Valeurs par défaut : recommandations ANSSI (voir NetworkFlowVpnRules). Les
 * paramètres de chaque VPN restent sur la fiche du flux.
 */
final class NetworkFlowCryptoPolicyBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-network-crypto-policy';

    /** Guides de l'ANSSI cités comme source des valeurs par défaut (voir NetworkFlowVpnRules). */
    private const ANSSI_GUIDES = 'https://messervices.cyber.gouv.fr/guides/';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 70;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_network_flow_crypto_policy.html.twig';
    }

    /** Lecture de la configuration du plugin et de la matrice des flux. */
    public static function canView(): bool
    {
        return parent::canView() && (bool) Session::haveRight(NetworkFlow::RIGHTNAME, READ);
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $policy = NetworkFlowVpn::getPolicy();
        $defaults = Rules::normalizePolicy(Rules::DEFAULT_POLICY);

        return [
            'crypto_policy' => [
                'policy'        => $policy,
                'is_default'    => $policy === $defaults,
                'can_manage'    => NetworkFlowVpn::canManagePolicy(),
                'encryption'    => NetworkFlowVpn::encryptionChoices(),
                'integrity'     => NetworkFlowVpn::integrityChoices(),
                'dh_groups'     => NetworkFlowVpn::dhChoices(),
                'ike_versions'  => NetworkFlowVpn::ikeVersions(),
                'tls_versions'  => NetworkFlowVpn::tlsChoices(),
                'max_lifetime'  => Rules::MAX_LIFETIME,
                'ipsec_url'     => self::ANSSI_GUIDES . 'recommandations-de-securite-relatives-ipsec',
                'tls_url'       => self::ANSSI_GUIDES . 'recommandations-de-securite-relatives-tls',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_network_crypto_policy']) && !isset($_POST['reset_network_crypto_policy'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(NetworkFlow::RIGHTNAME, UPDATE);

        $before = NetworkFlowVpn::getPolicy();
        if (isset($_POST['reset_network_crypto_policy'])) {
            $after = NetworkFlowVpn::setPolicy(null);
        } else {
            $submitted = $_POST['crypto_policy'] ?? [];
            $submitted = is_array($submitted) ? $submitted : [];
            // Une liste vidée n'est pas envoyée par le navigateur : elle devient vide, pas la valeur par défaut.
            foreach (['encryption', 'integrity', 'dh_groups', 'ike_versions', 'tls_versions'] as $list) {
                $submitted[$list] = is_array($submitted[$list] ?? null) ? $submitted[$list] : [];
            }
            $after = NetworkFlowVpn::setPolicy($submitted);
        }
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [NetworkFlowVpn::POLICY_KEY => $after],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Cryptography policy saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('assets', self::ANCHOR));
    }
}
