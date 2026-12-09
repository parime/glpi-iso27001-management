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
use GlpiPlugin\Grcmanager\EsetProtectAlert;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;
use Html;
use Session;

/**
 * Issue #850 : preuves tirées du connecteur ESET PROTECT, déclarées ici (voir FeatureRegistry) :
 * - cadre de preuve des mesures A.8.7 (protection contre les logiciels malveillants) et A.8.16
 *   (activités de surveillance) : couverture du parc, postes signalés par ESET PROTECT, postes
 *   connus mais non gérés ;
 * - source « Protection du poste (ESET PROTECT) » de l'onglet Sécurité 360° de l'ordinateur.
 * Lecture seule des données déjà lues par la tâche automatique : aucun appel à ESET à l'affichage.
 */
final class EsetProtectFeature implements ControlEvidenceProvider, AssetSecuritySourcesProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('ESET PROTECT coverage', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_eset_protect_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        if (!WazuhEvidence::isRelevantControl($code)) {
            return null;
        }
        try {
            return EsetProtectAlert::coverage();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function assetSecuritySources(): array
    {
        return [
            'edr_eset' => [
                'label'     => __('Endpoint protection (ESET PROTECT)', 'grcmanager'),
                'icon'      => 'ti ti-virus-search',
                'itemtypes' => [Computer::class],
                'weight'    => 2,
                'compute'   => [self::class, 'edr'],
                'after'     => 'edr_sophos',
            ],
        ];
    }

    /**
     * Poste ESET rapproché de l'ordinateur, son état de fonctionnement et les détections en
     * attente de vérification ; absente si le connecteur n'a encore rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function edr(CommonDBTM $item): ?array
    {
        global $DB;

        if (!(bool) Session::haveRight(EsetProtectAlert::RIGHTNAME, READ) || !EsetProtectAlert::hasData()) {
            return null;
        }
        $id = (int) $item->getID();
        $device = $DB->request([
            'SELECT' => ['is_active', 'last_seen', 'functionality', 'problems', 'enrollment', 'components'],
            'FROM'   => EsetProtectAlert::AGENTS_TABLE,
            'WHERE'  => ['computers_id' => $id],
            'ORDER'  => ['is_active DESC', 'last_seen DESC'],
            'LIMIT'  => 1,
        ])->current();
        $pending = countElementsInTable(
            EsetProtectAlert::getTable(),
            ['computers_id' => $id, 'status' => EsetProtectAlert::STATUS_PENDING]
        );
        $url = SecurityIncidentEdrImport::canImport() ? SecurityIncidentEdrImport::getImportURL() : '';
        $facts = [];
        if ($device !== null && $device['last_seen'] !== null) {
            $facts[] = sprintf(
                __('Last seen by the console: %s', 'grcmanager'),
                (string) Html::convDateTime((string) $device['last_seen'])
            );
        }
        if ($device !== null && (string) $device['components'] !== '') {
            $facts[] = sprintf(__('ESET components: %s', 'grcmanager'), (string) $device['components']);
        }
        if ($pending > 0) {
            return [
                'status'  => Rules::STATUS_CRITICAL,
                'summary' => sprintf(
                    __('%d ESET PROTECT detections waiting to be reviewed for this computer.', 'grcmanager'),
                    $pending
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }
        if ($device === null) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => __('No ESET PROTECT computer matched this computer.', 'grcmanager'),
                'url'     => $url,
            ];
        }
        if ((int) $device['is_active'] !== 1) {
            return [
                'status'  => Rules::STATUS_WARNING,
                'summary' => in_array((string) $device['enrollment'], ['pending', 'failed'], true)
                    ? __(
                        'ESET PROTECT knows this computer but does not manage it (enrollment not finished).',
                        'grcmanager'
                    )
                    : __(
                        'This computer has not synchronized with ESET PROTECT recently: it may no longer be protected.',
                        'grcmanager'
                    ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }
        $functionality = (string) $device['functionality'];
        if ($functionality === 'required' || $functionality === 'recommended') {
            return [
                'status'  => $functionality === 'required' ? Rules::STATUS_CRITICAL : Rules::STATUS_WARNING,
                'summary' => sprintf(
                    __('ESET PROTECT reports %d problem(s) on this computer.', 'grcmanager'),
                    max(1, (int) $device['problems'])
                ),
                'facts'   => $facts,
                'url'     => $url,
            ];
        }

        return [
            'status'  => Rules::STATUS_OK,
            'summary' => __('Managed by ESET PROTECT, no problem reported, no detection waiting.', 'grcmanager'),
            'facts'   => $facts,
            'url'     => $url,
        ];
    }
}
