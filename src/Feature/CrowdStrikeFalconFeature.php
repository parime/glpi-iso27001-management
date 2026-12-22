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
use GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;
use Html;
use Session;

/**
 * Issue #850 : preuves tirées du connecteur CrowdStrike Falcon, déclarées ici (voir
 * FeatureRegistry) :
 * - cadre de preuve des mesures A.8.7 (protection contre les logiciels malveillants) et A.8.16
 *   (activités de surveillance) : couverture du parc et postes que la console ne voit plus ;
 * - source « Protection du poste (CrowdStrike Falcon) » de l'onglet Sécurité 360° de l'ordinateur.
 * Lecture seule des données déjà lues par la tâche automatique : aucun appel à CrowdStrike à
 * l'affichage.
 */
final class CrowdStrikeFalconFeature implements ControlEvidenceProvider, AssetSecuritySourcesProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('CrowdStrike Falcon coverage', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_crowdstrike_falcon_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        if (!WazuhEvidence::isRelevantControl($code)) {
            return null;
        }
        try {
            return CrowdStrikeFalconAlert::coverage();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function assetSecuritySources(): array
    {
        return [
            'edr_falcon' => [
                'label'     => __('Endpoint protection (CrowdStrike Falcon)', 'grcmanager'),
                'icon'      => 'ti ti-virus-search',
                'itemtypes' => [Computer::class],
                'weight'    => 2,
                'compute'   => [self::class, 'edr'],
                'after'     => 'edr_eset',
            ],
        ];
    }

    /**
     * Poste CrowdStrike rapproché de l'ordinateur et alertes en attente de vérification ; absente
     * si le connecteur n'a encore rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function edr(CommonDBTM $item): ?array
    {
        global $DB;

        if (
            !(bool) Session::haveRight(CrowdStrikeFalconAlert::RIGHTNAME, READ)
            || !CrowdStrikeFalconAlert::hasData()
        ) {
            return null;
        }
        $id = (int) $item->getID();
        $device = $DB->request([
            'SELECT' => ['is_active', 'last_seen', 'agent_version'],
            'FROM'   => CrowdStrikeFalconAlert::AGENTS_TABLE,
            'WHERE'  => ['computers_id' => $id],
            'ORDER'  => ['is_active DESC', 'last_seen DESC'],
            'LIMIT'  => 1,
        ])->current();
        $pending = countElementsInTable(
            CrowdStrikeFalconAlert::getTable(),
            ['computers_id' => $id, 'status' => CrowdStrikeFalconAlert::STATUS_PENDING]
        );
        $url = SecurityIncidentEdrImport::canImport() ? SecurityIncidentEdrImport::getImportURL() : '';
        $facts = [];
        if ($device !== null && $device['last_seen'] !== null) {
            $facts[] = sprintf(
                __('Last seen by the console: %s', 'grcmanager'),
                (string) Html::convDateTime((string) $device['last_seen'])
            );
        }
        if ($device !== null && (string) $device['agent_version'] !== '') {
            $facts[] = sprintf(__('Falcon sensor version: %s', 'grcmanager'), (string) $device['agent_version']);
        }
        if ($pending > 0) {
            return [
                'status'  => Rules::STATUS_CRITICAL,
                'summary' => sprintf(
                    __('%d CrowdStrike Falcon alerts waiting to be reviewed for this computer.', 'grcmanager'),
                    $pending
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }
        if ($device === null) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => __('No CrowdStrike Falcon host matched this computer.', 'grcmanager'),
                'url'     => $url,
            ];
        }
        if ((int) $device['is_active'] !== 1) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => __(
                    'CrowdStrike Falcon has not seen this computer recently: it may no longer be protected.',
                    'grcmanager'
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }

        return [
            'status'  => Rules::STATUS_OK,
            'summary' => __('Seen recently by CrowdStrike Falcon, no alert waiting.', 'grcmanager'),
            'facts'   => $facts,
            'url'     => $url,
        ];
    }
}
