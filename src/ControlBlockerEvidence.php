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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Services\Control\AssetsignEvidence;
use GlpiPlugin\Grcmanager\Services\Control\AssetsignEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules;
use GlpiPlugin\Grcmanager\Services\Control\DockerInventoryEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceBlockerRules as Rules;
use Html;

/**
 * Issue #2007 : blocages tirés des preuves des plugins Docker Inventory et AssetSign, pour la vue
 * « Mesures bloquées » et l'onglet de la mesure (ControlBlocker). Lecture seule.
 *
 * Droits : ceux de chaque plugin (Docker Inventory : son API publique, qui les vérifie ; AssetSign :
 * lecture de ses fiches) et entités de la session. Sans le plugin ou sans le droit : aucun blocage.
 *
 * @phpstan-type Blocker array{category: string, severity: string, name: string, detail: string, url: string,
 *     fix: string}
 */
final class ControlBlockerEvidence
{
    /**
     * Blocages d'une mesure. L'adresse vide veut dire « la fiche de la mesure ».
     *
     * @return list<Blocker>
     */
    public static function forControl(string $code, string $today): array
    {
        return array_merge(self::docker($code), self::assetsign($code, $today));
    }

    /** @return list<Blocker> */
    private static function docker(string $code): array
    {
        $found = match ($code) {
            'A.5.9' => Rules::staleImports(DockerInventoryEvidenceProvider::fetchForControl($code)),
            'A.8.8' => array_filter([Rules::vulnerableImages(DockerInventoryEvidenceProvider::fetchForControl($code))]),
            'A.8.9' => Rules::hardening(DockerInventoryEvidenceProvider::fetchHardening()),
            default => [],
        };

        return array_values(array_map(self::dockerBlocker(...), $found));
    }

    /**
     * @param array<string, mixed> $found
     * @return Blocker
     */
    private static function dockerBlocker(array $found): array
    {
        $count = (int) ($found['count'] ?? 0);
        [$name, $detail, $fix] = match ($found['kind']) {
            Rules::KIND_STALE_IMPORT => [
                sprintf(__('Docker inventory out of date: %s', 'grcmanager'), $found['name']),
                $found['date'] !== ''
                    ? sprintf(__('Last successful import on %s', 'grcmanager'), Html::convDateTime($found['date']))
                    : __('Never imported successfully', 'grcmanager'),
                __('Check the connection in Docker Inventory, then run the import again.', 'grcmanager'),
            ],
            Rules::KIND_VULNERABLE_IMAGES => [
                __('Vulnerable container images', 'grcmanager'),
                sprintf(__('Services with critical or high vulnerabilities: %d', 'grcmanager'), $count),
                __('Update the images of these services, then scan them again.', 'grcmanager'),
            ],
            Rules::KIND_RISKY_CONFIGURATION => [
                __('Risky container configuration', 'grcmanager'),
                sprintf(__('Open critical or high findings: %d', 'grcmanager'), $count),
                __('Fix the configuration of the services, or record a justified exception.', 'grcmanager'),
            ],
            default => [
                __('Expired container configuration exceptions', 'grcmanager'),
                sprintf(__('Expired exceptions: %d', 'grcmanager'), $count),
                __('Fix the finding, or renew the exception with a new end date.', 'grcmanager'),
            ],
        };
        $category = $found['kind'] === Rules::KIND_STALE_IMPORT
            ? ControlBlockerRules::CATEGORY_EVIDENCE
            : ControlBlockerRules::CATEGORY_TECHNICAL;

        return self::blocker($category, $found, $name, $detail, (string) $found['url'], $fix);
    }

    /** @return list<Blocker> */
    private static function assetsign(string $code, string $today): array
    {
        $isForm = AssetsignEvidence::isRelevantControl($code);
        $isCharter = AssetsignEvidence::isCharterControl($code);
        // campaignsUrl() est vide sans le droit de lire les fiches AssetSign : aucun chiffre n'est cité.
        $campaignsUrl = $isForm || $isCharter ? AssetsignEvidenceProvider::campaignsUrl() : null;
        if ($campaignsUrl === null) {
            return [];
        }
        $blockers = [];
        foreach ($isForm ? Rules::expiredForms($code, AssetsignEvidenceProvider::fetchSummary()) : [] as $found) {
            $blockers[] = self::blocker(
                ControlBlockerRules::CATEGORY_EVIDENCE,
                $found,
                $found['type'] === AssetsignEvidence::TYPE_RETURN
                    ? __('Return forms expired without signature', 'grcmanager')
                    : __('Handover forms expired without signature', 'grcmanager'),
                sprintf(__('Expired forms: %d', 'grcmanager'), $found['count']),
                (string) AssetsignEvidenceProvider::listUrl($found['type']),
                __('Send a new form to sign, then move the expired one to the trash.', 'grcmanager')
            );
        }
        $charters = $isCharter ? AssetsignEvidenceProvider::fetchCharterSummary() : null;
        foreach (Rules::charters($charters, $today) as $found) {
            $blockers[] = self::blocker(
                ControlBlockerRules::CATEGORY_EVIDENCE,
                $found,
                sprintf(__('IT charter not signed by everyone: %s', 'grcmanager'), $found['name']),
                sprintf(__('Signed by %1$d people out of %2$d', 'grcmanager'), $found['signed'], $found['total']),
                $campaignsUrl,
                __('Remind the people who have not signed yet, from the AssetSign campaign.', 'grcmanager')
            );
        }

        return $blockers;
    }

    /**
     * @param array<string, mixed> $found
     * @return Blocker
     */
    private static function blocker(
        string $category,
        array $found,
        string $name,
        string $detail,
        string $url,
        string $fix
    ): array {
        return [
            'category' => $category,
            'severity' => (string) $found['severity'],
            'name'     => $name,
            'detail'   => $detail,
            'url'      => $url,
            'fix'      => $fix,
        ];
    }
}
