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

namespace GlpiPlugin\Grcmanager\Feature;

use CommonDBTM;
use Computer;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use Html;
use Session;

/**
 * Issue #850 : preuves tirées du connecteur Sophos Central, déclarées ici (voir FeatureRegistry) :
 * - cadre de preuve des mesures A.8.7 (protection contre les logiciels malveillants) et A.8.16
 *   (activités de surveillance) : couverture du parc, postes en mauvaise santé, protection contre
 *   la falsification désactivée ;
 * - source « Protection du poste (Sophos Central) » de l'onglet Sécurité 360° de l'ordinateur.
 * Lecture seule des données déjà lues par la tâche automatique : aucun appel à Sophos à l'affichage.
 */
final class SophosCentralFeature implements ControlEvidenceProvider, AssetSecuritySourcesProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Sophos Central coverage', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_sophos_central_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        if (!WazuhEvidence::isRelevantControl($code)) {
            return null;
        }
        try {
            return SophosCentralAlert::coverage();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function assetSecuritySources(): array
    {
        return [
            'edr_sophos' => [
                'label'     => __('Endpoint protection (Sophos Central)', 'grcmanager'),
                'icon'      => 'ti ti-virus-search',
                'itemtypes' => [Computer::class],
                'weight'    => 2,
                'compute'   => [self::class, 'edr'],
                'after'     => 'edr',
            ],
        ];
    }

    /**
     * Poste Sophos rapproché de l'ordinateur, sa santé, sa protection contre la falsification et
     * les alertes en attente de vérification ; absente si le connecteur n'a encore rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function edr(CommonDBTM $item): ?array
    {
        global $DB;

        if (!(bool) Session::haveRight(SophosCentralAlert::RIGHTNAME, READ) || !SophosCentralAlert::hasData()) {
            return null;
        }
        $id = (int) $item->getID();
        $endpoint = $DB->request([
            'SELECT' => ['is_active', 'last_seen', 'health', 'tamper_protection', 'agent_version'],
            'FROM'   => SophosCentralAlert::AGENTS_TABLE,
            'WHERE'  => ['computers_id' => $id],
            'ORDER'  => ['is_active DESC', 'last_seen DESC'],
            'LIMIT'  => 1,
        ])->current();
        $pending = countElementsInTable(
            SophosCentralAlert::getTable(),
            ['computers_id' => $id, 'status' => SophosCentralAlert::STATUS_PENDING]
        );
        $url = SecurityIncidentEdrImport::canImport() ? SecurityIncidentEdrImport::getImportURL() : '';
        $facts = [];
        if ($endpoint !== null && $endpoint['last_seen'] !== null) {
            $facts[] = sprintf(
                __('Last seen by the console: %s', 'grcmanager'),
                (string) Html::convDateTime((string) $endpoint['last_seen'])
            );
        }
        if ($endpoint !== null && (string) $endpoint['agent_version'] !== '') {
            $facts[] = sprintf(__('Agent version: %s', 'grcmanager'), (string) $endpoint['agent_version']);
        }
        if ($pending > 0) {
            return [
                'status'  => Rules::STATUS_CRITICAL,
                'summary' => sprintf(
                    __('%d Sophos Central alerts waiting to be reviewed for this computer.', 'grcmanager'),
                    $pending
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }
        if ($endpoint === null) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => __('No Sophos Central computer matched this computer.', 'grcmanager'),
                'url'     => $url,
            ];
        }
        if ((int) $endpoint['is_active'] !== 1) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => __(
                    'Sophos Central has not heard from this computer recently: it may no longer be protected.',
                    'grcmanager'
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }
        $health = (string) $endpoint['health'];
        $tamperOff = $endpoint['tamper_protection'] !== null && (int) $endpoint['tamper_protection'] === 0;
        if ($health === 'bad' || $health === 'suspicious' || $tamperOff) {
            return [
                'status'  => $health === 'bad' ? Rules::STATUS_CRITICAL : Rules::STATUS_WARNING,
                'summary' => $tamperOff && $health !== 'bad' && $health !== 'suspicious'
                    ? __('Sophos Central: tamper protection is turned off on this computer.', 'grcmanager')
                    : __('Sophos Central reports a health problem on this computer.', 'grcmanager'),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }

        return [
            'status'  => Rules::STATUS_OK,
            'summary' => __('Protected by Sophos Central, in good health, no alert waiting.', 'grcmanager'),
            'facts'   => $facts,
            'url'     => $url,
        ];
    }
}
