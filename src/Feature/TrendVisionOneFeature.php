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
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneParser;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;
use Html;
use Session;

/**
 * Issue #1918 : preuves tirées du connecteur Trend Vision One (voir FeatureRegistry) :
 * - cadre de preuve des mesures A.8.7 et A.8.16 : couverture du parc, postes que la console ne voit
 *   plus et capteurs arrêtés ;
 * - source « Protection du poste (Trend Vision One) » de l'onglet Sécurité 360° de l'ordinateur.
 * Lecture seule des données déjà lues par la tâche automatique : aucun appel à Trend à l'affichage.
 */
final class TrendVisionOneFeature implements ControlEvidenceProvider, AssetSecuritySourcesProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Trend Vision One coverage', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_trend_vision_one_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        try {
            return WazuhEvidence::isRelevantControl($code) ? TrendVisionOneAlert::coverage() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function assetSecuritySources(): array
    {
        return [
            'edr_trendv1' => [
                'label'     => __('Endpoint protection (Trend Vision One)', 'grcmanager'),
                'icon'      => 'ti ti-virus-search',
                'itemtypes' => [Computer::class],
                'weight'    => 2,
                'compute'   => [self::class, 'edr'],
                'after'     => 'edr_falcon',
            ],
        ];
    }

    /**
     * Poste Trend rapproché de l'ordinateur et alertes en attente de vérification ; absente si le
     * connecteur n'a encore rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function edr(CommonDBTM $item): ?array
    {
        global $DB;

        if (!(bool) Session::haveRight(TrendVisionOneAlert::RIGHTNAME, READ) || !TrendVisionOneAlert::hasData()) {
            return null;
        }
        $computer = ['computers_id' => (int) $item->getID()];
        $endpoint = $DB->request([
            'FROM'  => TrendVisionOneAlert::AGENTS_TABLE,
            'WHERE' => $computer,
            'ORDER' => ['is_active DESC', 'last_seen DESC'],
            'LIMIT' => 1,
        ])->current();
        $pending = countElementsInTable(
            TrendVisionOneAlert::getTable(),
            $computer + ['status' => TrendVisionOneAlert::STATUS_PENDING]
        );
        [$status, $summary] = match (true) {
            $pending > 0 => [Rules::STATUS_CRITICAL, sprintf(
                __('%d Trend Vision One alerts waiting to be reviewed for this computer.', 'grcmanager'),
                $pending
            )],
            $endpoint === null => [
                Rules::STATUS_WARNING,
                __('No Trend Vision One endpoint matched this computer.', 'grcmanager'),
            ],
            (int) $endpoint['is_active'] !== 1 => [Rules::STATUS_WARNING, __(
                'Trend Vision One has not seen an active protection on this computer recently.',
                'grcmanager'
            )],
            $endpoint['sensor_status'] === TrendVisionOneParser::SENSOR_DISABLED => [Rules::STATUS_WARNING, __(
                'Trend Vision One: detection and response is turned off on this computer.',
                'grcmanager'
            )],
            default => [
                Rules::STATUS_OK,
                __('Seen recently by Trend Vision One, no alert waiting.', 'grcmanager'),
            ],
        };

        return [
            'status'  => $status,
            'summary' => $summary,
            'facts'   => $endpoint === null ? [] : self::facts($endpoint),
            'url'     => SecurityIncidentEdrImport::canImport() ? SecurityIncidentEdrImport::getImportURL() : '',
        ];
    }

    /**
     * @param array<string, mixed> $endpoint
     * @return list<string>
     */
    private static function facts(array $endpoint): array
    {
        $facts = [];
        if ($endpoint['last_seen'] !== null) {
            $facts[] = sprintf(
                __('Last seen by the console: %s', 'grcmanager'),
                (string) Html::convDateTime((string) $endpoint['last_seen'])
            );
        }
        if ((string) $endpoint['agent_version'] !== '') {
            $facts[] = sprintf(__('Agent version: %s', 'grcmanager'), (string) $endpoint['agent_version']);
        }
        if ($endpoint['isolation'] === 'on') {
            $facts[] = __('Isolated from the network by Trend Vision One', 'grcmanager');
        }

        return $facts;
    }
}
