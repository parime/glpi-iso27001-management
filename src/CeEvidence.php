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

use GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic;
use GlpiPlugin\Grcmanager\Services\Access\AccountHygieneRules;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults as Catalog;
use Session;

/**
 * Issue #1884 : preuves proposées pour une exigence Cyber Essentials, à partir de ce que GLPI et le
 * plugin savent déjà. Chiffres et liens de pages existantes seulement : aucune collecte, aucun
 * enregistrement et aucune conclusion ; la personne juge si le chiffre convient.
 *
 * Chaque source garde ses propres droits et les entités de la session : sans droit, sans lecture ou sans
 * donnée, elle est absente. Format des lignes : gabarit _configuration_evidence.html.twig.
 */
final class CeEvidence
{
    /**
     * @return list<array{key: string, icon: string, label: string,
     *     badges: list<array{color: string, icon: string, text: string}>, note: string, url: string, link: string}>
     */
    public static function forRequirement(string $code): array
    {
        $sources = [];
        foreach (Catalog::evidenceFor($code) as $key) {
            $source = match ($key) {
                'eol'          => self::endOfLife(),
                'licences'     => self::licences(),
                'patches'      => self::patches(),
                'edr'          => self::edr(),
                'antivirus'    => self::antivirus(),
                'mfa'          => self::mfa(),
                'accounts'     => self::accounts(),
                'reviews'      => self::reviews(),
                'applications' => self::applications(),
                'surface'      => ExternalAttackSurface::evidence('A.8.20')['sources'][0] ?? null,
                default        => null,
            };
            if ($source !== null) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /** @return array<string, mixed>|null systèmes et logiciels en fin de support */
    private static function endOfLife(): ?array
    {
        $data = EndOfLife::evidence('A.8.8');

        return $data === null ? null : self::source('eol', EndOfLife::class, $data['url'], [
            self::badge(
                $data['eol_assets'],
                sprintf(__('%d asset(s) with an unsupported system or program', 'grcmanager'), $data['eol_assets'])
            ),
            self::badge(
                $data['soon_assets'],
                sprintf(__('%d asset(s) close to the end of support', 'grcmanager'), $data['soon_assets'])
            ),
        ]);
    }

    /** @return array<string, mixed>|null logiciels commerciaux surveillés et leurs licences */
    private static function licences(): ?array
    {
        $data = SoftwareLicenseCompliance::coverage();
        if ($data === null || $data['watched'] === 0) {
            return null;
        }

        return self::source('licences', SoftwareLicenseCompliance::class, SoftwareLicenseCompliance::getSearchURL(), [
            self::badge($data['watched'] - $data['licensed'], sprintf(
                __('%1$d of %2$d watched commercial programs with a licence', 'grcmanager'),
                $data['licensed'],
                $data['watched']
            )),
        ]);
    }

    /** @return array<string, mixed>|null correctifs en retard, avec les délais réglés dans le plugin */
    private static function patches(): ?array
    {
        $data = PatchCompliance::evidence('A.8.8');
        if ($data === null || $data['total'] === 0) {
            return null;
        }

        return self::source('patches', PatchCompliance::class, $data['url'], [
            self::badge($data['late'], sprintf(
                __('%1$d of %2$d computers late on security patches', 'grcmanager'),
                $data['late'],
                $data['total']
            )),
            self::badge(
                $data['unknown'],
                sprintf(__('%d computer(s) with an unknown patch date', 'grcmanager'), $data['unknown'])
            ),
        ], sprintf(
            __(
                'Lateness uses the time limits set in the plugin (%1$s days); Cyber Essentials asks for %2$d days.',
                'grcmanager'
            ),
            implode(', ', $data['targets']),
            Catalog::UPDATE_DAYS
        ));
    }

    /** @return array<string, mixed>|null agents EDR lus par les connecteurs */
    private static function edr(): ?array
    {
        $data = EdrFleetCoverage::canView() ? EdrFleetCoverage::summary() : null;
        if ($data === null || $data['computers'] === 0) {
            return null;
        }

        return self::source('edr', EdrFleetCoverage::class, EdrFleetCoverage::getSearchURL(), [
            self::badge($data['computers'] - $data['covered'], sprintf(
                __('%1$d of %2$d computers with an active EDR agent', 'grcmanager'),
                $data['covered'],
                $data['computers']
            )),
        ]);
    }

    /** @return array<string, mixed>|null antivirus de l'inventaire natif de GLPI */
    private static function antivirus(): ?array
    {
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $data = ComplianceAudit::canView() ? ComplianceAudit::runCheck('antivirus', 1, $now) : null;
        if ($data === null || !$data['evaluated'] || $data['total'] === 0) {
            return null;
        }
        $gaps = count($data['gaps']);

        return self::source('antivirus', ComplianceAudit::class, ComplianceAudit::getSearchURL(), [
            self::badge($gaps, sprintf(
                __('%1$d of %2$d computers without an active, up to date antivirus in the inventory', 'grcmanager'),
                $gaps,
                $data['total']
            )),
        ]);
    }

    /** @return array<string, mixed>|null comptes protégés par MFA */
    private static function mfa(): ?array
    {
        $data = MfaCoverage::evidence('A.8.5');
        if ($data === null || $data['rate'] === null) {
            return null;
        }

        return self::source('mfa', MfaCoverage::class, $data['url'], [
            self::badge(100 - $data['rate'], sprintf(__('MFA rate: %d%%', 'grcmanager'), $data['rate'])),
            self::badge(
                $data['admins_without_mfa'],
                sprintf(__('Administrators without MFA: %d', 'grcmanager'), $data['admins_without_mfa'])
            ),
        ]);
    }

    /** @return array<string, mixed>|null comptes GLPI qui ne devraient plus servir (départ, inactivité) */
    private static function accounts(): ?array
    {
        if (!AccountHygiene::canView()) {
            return null;
        }
        $days = AccountHygieneRules::DEFAULT_INACTIVITY_DAYS;
        $dormant = [
            AccountHygieneRules::DIRECTORY_DELETED, AccountHygieneRules::EXPIRED,
            AccountHygieneRules::INACTIVE, AccountHygieneRules::NEVER_USED,
        ];
        $count = count(array_filter(
            AccountHygiene::findAccounts($days),
            static fn (array $account): bool => array_intersect($account['checks'], $dormant) !== []
        ));

        return self::source('accounts', AccountHygiene::class, AccountHygiene::getSearchURL(), [
            self::badge($count, sprintf(
                __(
                    '%1$d active GLPI account(s) expired, deleted from the directory or unused for %2$d days',
                    'grcmanager'
                ),
                $count,
                $days
            )),
        ]);
    }

    /** @return array<string, mixed>|null campagnes de revue des accès */
    private static function reviews(): ?array
    {
        if (!AccessReview::canView()) {
            return null;
        }
        $table = AccessReview::getTable();
        $count = static fn (string $status): int => countElementsInTable(
            $table,
            ['status' => $status] + getEntitiesRestrictCriteria($table, '', '', true)
        );
        $closed = $count(AccessReviewLogic::STATUS_CLOSED);
        $open = $count(AccessReviewLogic::STATUS_OPEN);
        if ($closed + $open === 0) {
            return null;
        }

        return self::source('reviews', AccessReview::class, AccessReview::getSearchURL(), [
            self::badge(0, sprintf(
                __('Access review campaigns: %1$d closed, %2$d open', 'grcmanager'),
                $closed,
                $open
            )),
        ]);
    }

    /** @return array<string, mixed>|null registre des applications approuvées */
    private static function applications(): ?array
    {
        $data = ApprovedApplication::evidence('A.5.23');
        if ($data === null || $data['indicators']['total'] === 0) {
            return null;
        }
        $counts = $data['indicators'];

        return self::source('applications', ApprovedApplication::class, $data['url'], [
            self::badge(0, sprintf(
                __('Applications: %1$d approved, %2$d refused', 'grcmanager'),
                $counts['approved'] + $counts['restricted'],
                $counts['refused']
            )),
            self::badge(
                $counts['review_overdue'],
                sprintf(__('%d application review(s) overdue', 'grcmanager'), $counts['review_overdue'])
            ),
        ]);
    }

    /**
     * @param class-string $page page du plugin qui donne le détail
     * @param list<array{color: string, icon: string, text: string}> $badges
     * @return array<string, mixed>
     */
    private static function source(string $key, string $page, string $url, array $badges, string $note = ''): array
    {
        return [
            'key'    => $key,
            'icon'   => $page::getIcon(),
            'label'  => $page::getTypeName(Session::getPluralNumber()),
            'badges' => $badges,
            'note'   => $note,
            'url'    => $url,
            'link'   => __('View the details', 'grcmanager'),
        ];
    }

    /**
     * Repère neutre, ou d'attention s'il reste quelque chose à regarder ; jamais « conforme ».
     *
     * @return array{color: string, icon: string, text: string}
     */
    private static function badge(int $toCheck, string $text): array
    {
        return $toCheck > 0
            ? ['color' => 'warning', 'icon' => 'ti ti-alert-triangle', 'text' => $text]
            : ['color' => 'secondary', 'icon' => 'ti ti-info-circle', 'text' => $text];
    }
}
