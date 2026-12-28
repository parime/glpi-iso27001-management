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

namespace GlpiPlugin\Grcmanager\Services\Dashboard;

use GlpiPlugin\Grcmanager\ParkRemediation;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic;
use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CisControlsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ControlAttributeCatalog;
use GlpiPlugin\Grcmanager\Services\Control\ControlCrosswalkDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\DoraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso20000CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso22301CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27017CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27018CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27701CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso42001CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\PciDssCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\HdsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Etsi319401CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\MonServiceSecuriseCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ScfCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2ImplementingCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\Soc2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Maturity\MaturityScore;

/**
 * Issue #143 : cartes de pilotage du tableau de bord GRC (conformité par référentiel, échéances,
 * revue des accès, délais réglementaires, fournisseurs, revues périodiques). Les droits sont
 * vérifiés par SecuredDashboardCards, comme pour les autres cartes.
 */
final class PilotageCards
{
    /**
     * Issue #379 : référentiels mesurables à partir de l'Annexe A, avec leur clé d'activation et la
     * règle qui dit si une mesure en relève (correspondance indicative de chaque catalogue). Partagé
     * par la carte « conformité par référentiel » et l'évaluation par référentiel.
     *
     * @return array<string, array{0: string, 1: callable(string): bool}>
     */
    public static function frameworkFilters(): array
    {
        $filters = self::builtinFrameworkFilters();
        foreach (self::customFrameworkFilters() as $label => $filter) {
            // Nom identique à un référentiel intégré : le personnalisé reste distinct.
            $filters[isset($filters[$label]) ? $label . ' (#' . substr($filter[0], 7) . ')' : $label] = $filter;
        }

        return $filters;
    }

    /**
     * Issue #537 : référentiels personnalisés importés, mesurés comme les intégrés par les mesures de
     * l'Annexe A que leurs exigences (non retirées) citent.
     *
     * @return array<string, array{0: string, 1: callable(string): bool}>
     */
    public static function customFrameworkFilters(): array
    {
        $filters = [];
        foreach (CustomFrameworkCatalog::all() as $key => $framework) {
            $covered = [];
            foreach ($framework['requirements'] as $requirement) {
                foreach ($requirement['annex_a'] as $annexACode) {
                    $covered[$annexACode] = true;
                }
            }
            $filters[$framework['label']] = [
                $key,
                static fn (string $code): bool => isset($covered[$code]),
            ];
        }

        return $filters;
    }

    /**
     * @return array<string, array{0: string, 1: callable(string): bool}>
     */
    private static function builtinFrameworkFilters(): array
    {
        return [
            'ISO 27001'    => [FrameworkSelection::ISO27001, static fn (string $code): bool => true],
            'NIS2'         => [FrameworkSelection::NIS2, static fn (string $code): bool
                => Nis2CatalogDefaults::requirementsForControl($code) !== []],
            'ANSSI'        => [FrameworkSelection::ANSSI, static fn (string $code): bool
                => AnssiHygieneCatalogDefaults::measuresForControl($code) !== []],
            'NIST CSF 2.0' => [FrameworkSelection::NIST_CSF, static fn (string $code): bool
                => (ControlCrosswalkDefaults::CROSSWALK[preg_replace('/^A\./', '', $code)]['nist_csf'] ?? []) !== []],
            'CIS Controls v8' => [FrameworkSelection::CIS_CONTROLS, static fn (string $code): bool
                => CisControlsCatalogDefaults::controlsForAnnexA($code) !== []],
            // Issue #379 : DORA, correspondance indicative du plugin (DoraCatalogDefaults).
            'DORA'         => [FrameworkSelection::DORA, static fn (string $code): bool
                => DoraCatalogDefaults::requirementsForControl($code) !== []],
            'ISO 27701'    => [FrameworkSelection::ISO27701, static fn (string $code): bool
                => Iso27701CatalogDefaults::objectivesForControl($code) !== []],
            'ISO 22301'    => [FrameworkSelection::ISO22301, static fn (string $code): bool
                => Iso22301CatalogDefaults::requirementsForControl($code) !== []],
            'ISO 42001'    => [FrameworkSelection::ISO42001, static fn (string $code): bool
                => Iso42001CatalogDefaults::objectivesForControl($code) !== []],
            'PCI DSS'      => [FrameworkSelection::PCI_DSS, static fn (string $code): bool
                => PciDssCatalogDefaults::requirementsForControl($code) !== []],
            'SOC 2'        => [FrameworkSelection::SOC2, static fn (string $code): bool
                => Soc2CatalogDefaults::criteriaForControl($code) !== []],
            'AI Act'       => [FrameworkSelection::AI_ACT, static fn (string $code): bool
                => AiActCatalogDefaults::articlesForControl($code) !== []],
            'HDS'          => [FrameworkSelection::HDS, static fn (string $code): bool
                => HdsCatalogDefaults::requirementsForControl($code) !== []],
            // Issue #878 : correspondances indicatives établies par ce projet.
            'MonServiceSécurisé' => [FrameworkSelection::MSS, static fn (string $code): bool
                => MonServiceSecuriseCatalogDefaults::themesForControl($code) !== []],
            'ETSI EN 319 401' => [FrameworkSelection::ETSI_319401, static fn (string $code): bool
                => Etsi319401CatalogDefaults::requirementsForControl($code) !== []],
            'SCF'          => [FrameworkSelection::SCF, static fn (string $code): bool
                => ScfCatalogDefaults::domainsForControl($code) !== []],
            // Issue #617 : règlement d'exécution (UE) 2024/2690, correspondance indicative de ce projet.
            'NIS2 2024/2690' => [FrameworkSelection::NIS2_2690, static fn (string $code): bool
                => Nis2ImplementingCatalogDefaults::requirementsForControl($code) !== []],
            // Issue #1689 : compléments cloud d'ISO 27001, correspondance indicative de ce projet.
            'ISO 27017'    => [FrameworkSelection::ISO27017, static fn (string $code): bool
                => Iso27017CatalogDefaults::objectivesForControl($code) !== []],
            'ISO 27018'    => [FrameworkSelection::ISO27018, static fn (string $code): bool
                => Iso27018CatalogDefaults::objectivesForControl($code) !== []],
            // Issue #1810 : services IT, correspondance indicative de ce projet.
            'ISO 20000-1'  => [FrameworkSelection::ISO20000, static fn (string $code): bool
                => Iso20000CatalogDefaults::requirementsForControl($code) !== []],
            // Issue #1813 : mesures de l'Annexe A reliées aux exigences du prestataire (toutes les sections).
            'SecNumCloud'  => [FrameworkSelection::SECNUMCLOUD, static fn (string $code): bool
                => SecNumCloudCatalogDefaults::requirementsForControl(
                    $code,
                    SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER
                ) !== []],
            // Issue #1878 : gestion des risques liés à l'IA, correspondance indicative de ce projet.
            'ISO 23894'    => [FrameworkSelection::ISO23894, static fn (string $code): bool
                => Iso23894CatalogDefaults::objectivesForControl($code) !== []],
        ];
    }

    /**
     * Taux de mise en œuvre des mesures applicables de l'Annexe A liées à chaque référentiel :
     * toutes pour ISO 27001, celles qui répondent à une exigence NIS2 ou à une mesure du guide
     * d'hygiène de l'ANSSI (correspondances indicatives du plugin), et celles que le NIST relie
     * lui-même au CSF 2.0 (correspondance officielle, ControlCrosswalkDefaults). CIS Controls v8 :
     * celles que relie un contrôle CIS (correspondance indicative du plugin,
     * CisControlsCatalogDefaults::ANNEX_A, la correspondance du CIS ne pouvant pas être embarquée).
     *
     * Issue #403 : seuls les référentiels de $enabled (tous si null) sont calculés.
     *
     * @param array<string, array{applicability: string, implementation_status: string}> $controls code => ligne
     * @param list<string>|null $enabled référentiels actifs (FrameworkSelection)
     * @return array<string, ?float> référentiel => taux (null si aucune mesure concernée)
     */
    public static function frameworkRates(array $controls, ?array $enabled = null): array
    {
        $filters = self::frameworkFilters();
        $rates = [];
        foreach ($filters as $framework => [$key, $covers]) {
            if ($enabled !== null && !in_array($key, $enabled, true)) {
                continue;
            }
            $byStatus = [];
            foreach ($controls as $code => $row) {
                if ($row['applicability'] === 'no' || !$covers((string) $code)) {
                    continue;
                }
                $byStatus[$row['implementation_status']] = ($byStatus[$row['implementation_status']] ?? 0) + 1;
            }
            $rates[$framework] = MaturityScore::implementationRate($byStatus);
        }

        return $rates;
    }

    public static function complianceByFramework(array $params = []): array
    {
        global $DB;

        $controls = [];
        foreach (
            $DB->request([
                'SELECT' => ['code', 'applicability', 'implementation_status'],
                'FROM'   => \GlpiPlugin\Grcmanager\Control::getTable(),
                // Issue #536 : mesures de la SoA suivie par l'entité active.
                'WHERE'  => \GlpiPlugin\Grcmanager\EntityPerimeter::controlCriteria(),
            ]) as $row
        ) {
            $controls[(string) $row['code']] = [
                'applicability'         => (string) $row['applicability'],
                'implementation_status' => (string) $row['implementation_status'],
            ];
        }
        $data = [];
        foreach (self::frameworkRates($controls, FrameworkConfig::enabled()) as $framework => $rate) {
            $data[] = ['label' => $framework, 'number' => (int) round($rate ?? 0)];
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? __('Implemented controls by framework (%)', 'grcmanager'),
            'icon'  => 'ti ti-shield-check',
        ];
    }

    /**
     * Issue #610 : « Mise en œuvre par fonction », taux de mise en œuvre des mesures applicables par
     * concept de cybersécurité (identifier, protéger, détecter, répondre, rétablir).
     */
    public static function soaImplementationByConcept(array $params = []): array
    {
        return self::soaImplementationByAttribute(
            ControlAttributeCatalog::CYBERSECURITY_CONCEPTS,
            $params['label'] ?? __('Implementation by function (%)', 'grcmanager'),
            'ti ti-target-arrow',
            $params
        );
    }

    /**
     * Issue #610 : taux de mise en œuvre par type de mesure (préventive, détective, corrective).
     */
    public static function soaImplementationByType(array $params = []): array
    {
        return self::soaImplementationByAttribute(
            ControlAttributeCatalog::CONTROL_TYPES,
            $params['label'] ?? __('Implementation by control type (%)', 'grcmanager'),
            'ti ti-shield-half',
            $params
        );
    }

    /**
     * Issue #610 : taux de mise en œuvre par propriété (confidentialité, intégrité, disponibilité).
     */
    public static function soaImplementationByProperty(array $params = []): array
    {
        return self::soaImplementationByAttribute(
            ControlAttributeCatalog::SECURITY_PROPERTIES,
            $params['label'] ?? __('Implementation by security property (%)', 'grcmanager'),
            'ti ti-lock',
            $params
        );
    }

    /**
     * Une barre par valeur de l'attribut, cliquable vers la liste des mesures applicables filtrée.
     * SoA suivie par l'entité active (issue #536).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function soaImplementationByAttribute(
        string $attribute,
        string $label,
        string $icon,
        array $params
    ): array {
        $entityId = isset($params['grcmanager_soa_entity']) ? (int) $params['grcmanager_soa_entity'] : null;
        $data = [];
        foreach (\GlpiPlugin\Grcmanager\Control::attributeSummary($entityId, [$attribute]) as $summary) {
            foreach ($summary['lines'] as $line) {
                $data[] = [
                    'label'  => $line['label'],
                    'number' => (int) round($line['rate'] ?? 0),
                    'url'    => $line['url'],
                ];
            }
        }

        return [
            'data'  => $data,
            'label' => $label,
            'icon'  => $icon,
        ];
    }

    public static function upcomingComplianceDeadlines(array $params = []): array
    {
        $events = \GlpiPlugin\Grcmanager\ComplianceEvent::collect(
            date('Y-m-d 00:00:00'),
            date('Y-m-d 23:59:59', (int) strtotime('+90 days'))
        );
        $pending = array_filter($events, static fn (array $event): bool => !$event['done']);

        return [
            'number' => count($pending),
            'url'    => \GlpiPlugin\Grcmanager\ComplianceEvent::getCalendarURL(),
            'label'  => $params['label'] ?? __('Deadlines within 90 days', 'grcmanager'),
            'icon'   => 'ti ti-calendar-event',
        ];
    }

    /**
     * Issue #546 : part des collaborateurs sans écart de conformité sécurité (fiche de conformité).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function personnelComplianceRate(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\PersonnelCompliance::dashboardCard($params);
    }

    /**
     * Issue #774 (lot 2) : compétences exigées acquises au niveau attendu (%), page « Compétences ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function competenceCoverageRate(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\CompetenceMatrix::dashboardCard($params);
    }

    /**
     * Issue #847 : ordinateurs qui doivent être chiffrés et le sont (%), page « Chiffrement des
     * disques ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function diskEncryptionRate(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\DiskEncryption::dashboardCard($params);
    }

    /**
     * Issue #852 : administrateurs protégés par MFA (%), page « Couverture MFA ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function mfaAdminRate(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\MfaCoverage::dashboardCard($params);
    }

    /**
     * Issue #604, lot 2 : taux de clic, de saisie et de signalement des simulations d'hameçonnage,
     * d'une campagne à l'autre (taux agrégés, campagnes trop petites exclues).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function phishingTrend(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\PhishingCampaign::dashboardTrendCard($params);
    }

    /**
     * Issue #835 : pire score de sécurité de l'Active Directory (PingCastle, 0 le meilleur), page
     * « Audit de sécurité de l'Active Directory ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function adSecurityScore(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\AdSecurityAudit::dashboardCard($params);
    }

    /**
     * Issue #854 : ordinateurs dont les correctifs de sécurité sont dans les délais (%), page
     * « Correctifs de sécurité ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function patchComplianceRate(array $params = []): array
    {
        return \GlpiPlugin\Grcmanager\PatchCompliance::dashboardCard($params);
    }

    public static function accessReviewProgress(array $params = []): array
    {
        global $DB;

        $campaigns = \GlpiPlugin\Grcmanager\AccessReview::getTable();
        $decisions = [];
        foreach (
            $DB->request([
                'SELECT'     => [\GlpiPlugin\Grcmanager\AccessReview::LINES_TABLE . '.decision'],
                'FROM'       => \GlpiPlugin\Grcmanager\AccessReview::LINES_TABLE,
                'INNER JOIN' => [
                    $campaigns => [
                        'FKEY' => [
                            \GlpiPlugin\Grcmanager\AccessReview::LINES_TABLE => 'plugin_grcmanager_accessreviews_id',
                            $campaigns                                 => 'id',
                        ],
                    ],
                ],
                'WHERE'      => [$campaigns . '.status' => AccessReviewLogic::STATUS_OPEN]
                    + getEntitiesRestrictCriteria($campaigns, '', '', true),
            ]) as $row
        ) {
            $decisions[] = (string) $row['decision'];
        }

        return [
            'number' => AccessReviewLogic::progress($decisions)['percent'],
            'url'    => \GlpiPlugin\Grcmanager\AccessReview::getSearchURL(),
            'label'  => $params['label'] ?? __('Access review: % reviewed', 'grcmanager'),
            'icon'   => 'ti ti-user-check',
        ];
    }

    /**
     * Issue #601 : part des vulnérabilités du parc dans les délais de correction (ouvertes non en
     * retard et corrigées à temps sur la période), dans les entités de l'utilisateur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function vulnerabilityRemediationCompliance(array $params = []): array
    {
        $indicators = ParkRemediation::indicators();

        return [
            'number' => $indicators['compliance'] ?? 0,
            'url'    => ParkVulnerability::getSearchURL(),
            'label'  => $params['label'] ?? self::remediationLabel(
                __('Vulnerabilities within the remediation deadline (%)', 'grcmanager'),
                $indicators
            ),
            'icon'   => 'ti ti-calendar-check',
        ];
    }

    /**
     * Issue #601 : vulnérabilités du parc en retard sur leur délai de correction.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function vulnerabilityRemediationOverdue(array $params = []): array
    {
        $indicators = ParkRemediation::indicators();

        return [
            'number' => $indicators['overdue'] ?? 0,
            'url'    => ParkVulnerability::getSearchURL() . '?overdue=1',
            'label'  => $params['label'] ?? self::remediationLabel(
                __('Vulnerabilities past their remediation deadline', 'grcmanager'),
                $indicators
            ),
            'icon'   => 'ti ti-alarm',
        ];
    }

    /**
     * Issue #601 : délai moyen de correction, en jours, sur la période.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function vulnerabilityRemediationMeanTime(array $params = []): array
    {
        $indicators = ParkRemediation::indicators();

        return [
            'number' => (int) round((float) ($indicators['mttr'] ?? 0)),
            'url'    => ParkVulnerability::getSearchURL(),
            'label'  => $params['label'] ?? self::remediationLabel(
                __('Mean time to remediate a vulnerability (days)', 'grcmanager'),
                $indicators
            ),
            'icon'   => 'ti ti-clock-check',
        ];
    }

    /**
     * Issue #601 : vulnérabilités en retard par niveau.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function vulnerabilityRemediationOverdueByLevel(array $params = []): array
    {
        $indicators = ParkRemediation::indicators();
        $data = [];
        foreach (ParkRemediation::getLevelLabels() as $level => $label) {
            $data[] = ['label' => $label, 'number' => (int) ($indicators['by_level'][$level]['overdue'] ?? 0)];
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? self::remediationLabel(
                __('Overdue vulnerabilities by level', 'grcmanager'),
                $indicators
            ),
            'icon'  => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #601 : corrections dans les délais et en retard, par mois (six derniers mois).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function vulnerabilityRemediationTrend(array $params = []): array
    {
        $indicators = ParkRemediation::indicators();
        $trend = $indicators['trend'] ?? [];

        return [
            'data'  => [
                'labels' => array_column($trend, 'month'),
                'series' => [
                    ['name' => __('Fixed on time', 'grcmanager'), 'data' => array_column($trend, 'on_time')],
                    ['name' => __('Fixed late', 'grcmanager'), 'data' => array_column($trend, 'late')],
                ],
            ],
            'label' => $params['label'] ?? self::remediationLabel(
                __('Vulnerabilities fixed on time and late, by month', 'grcmanager'),
                $indicators
            ),
            'icon'  => 'ti ti-chart-bar',
        ];
    }

    /**
     * Libellé d'une carte des délais : signale une politique désactivée (la carte reste à zéro).
     *
     * @param array<string, mixed>|null $indicators
     */
    private static function remediationLabel(string $label, ?array $indicators): string
    {
        return $indicators === null
            ? sprintf(__('%s (remediation deadlines not enabled)', 'grcmanager'), $label)
            : $label;
    }

    /**
     * Issue #368 : part des ordinateurs couverts par un agent Wazuh actif (carte proposée seulement
     * si le plugin Wazuh est exploitable, voir SecuredDashboardCards::canShow()).
     */
    public static function wazuhCoverage(array $params = []): array
    {
        $coverage = WazuhEvidenceProvider::fetchCoverage();

        return [
            'number' => $coverage['rate'] ?? 0,
            'url'    => WazuhEvidenceProvider::agentsUrl() ?? '',
            'label'  => $params['label'] ?? __('Computers covered by Wazuh (%)', 'grcmanager'),
            'icon'   => 'ti ti-heartbeat',
        ];
    }

    /**
     * Responsables (réviseurs) ayant encore des comptes à revoir dans une campagne ouverte dont
     * l'échéance est dépassée.
     */
    public static function accessReviewLateReviewers(array $params = []): array
    {
        global $DB;

        $lines = \GlpiPlugin\Grcmanager\AccessReview::LINES_TABLE;
        $campaigns = \GlpiPlugin\Grcmanager\AccessReview::getTable();
        $reviewer = $DB->quoteName($lines . '.reviewers_id');
        $count = (int) $DB->request([
            'SELECT'     => [new \Glpi\DBAL\QueryExpression('COUNT(DISTINCT ' . $reviewer . ') AS c')],
            'FROM'       => $lines,
            'INNER JOIN' => [
                $campaigns => ['FKEY' => [$lines => 'plugin_grcmanager_accessreviews_id', $campaigns => 'id']],
            ],
            'WHERE'      => [
                $campaigns . '.status'   => AccessReviewLogic::STATUS_OPEN,
                $lines . '.decision'     => AccessReviewLogic::DECISION_PENDING,
                [$campaigns . '.due_date' => ['<', date('Y-m-d')]],
                [$lines . '.reviewers_id' => ['>', 0]],
            ] + getEntitiesRestrictCriteria($campaigns, '', '', true),
        ])->current()['c'];

        return [
            'number' => $count,
            'url'    => \GlpiPlugin\Grcmanager\AccessReview::getSearchURL(),
            'label'  => $params['label'] ?? __('Late reviewers (access)', 'grcmanager'),
            'icon'   => 'ti ti-user-exclamation',
        ];
    }

    /**
     * Participants dont la dernière évaluation d'une formation (même intitulé) est échouée : une
     * réussite à une session plus récente de la même formation les retire de la liste.
     *
     * @param list<array{users_id: int, title: string, date: string, result: string}> $rows
     * @return list<int> identifiants des participants à repasser
     */
    public static function participantsToRetake(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
        $latest = [];
        foreach ($rows as $row) {
            $latest[$row['users_id'] . '|' . mb_strtolower(trim($row['title']))] = $row;
        }
        $users = [];
        foreach ($latest as $row) {
            if ($row['result'] === 'failed') {
                $users[$row['users_id']] = $row['users_id'];
            }
        }

        return array_values($users);
    }

    /**
     * @return list<array{users_id: int, title: string, date: string, result: string, training: int}>
     */
    private static function assessedParticipations(): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'links.users_id', 'links.assessment_result', 'links.completion_date',
                    't.id AS training', 't.title', 't.date_delivered',
                ],
                'FROM'       => 'glpi_plugin_grcmanager_trainings_users AS links',
                'INNER JOIN' => [
                    'glpi_plugin_grcmanager_trainings AS t' => [
                        'FKEY' => ['links' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                    ],
                ],
                // Issue #536, lot 3 : formations des entités de la session.
                'WHERE'      => array_merge(
                    ['links.assessment_result' => ['passed', 'failed']],
                    \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('t')
                ),
            ]) as $row
        ) {
            $rows[] = [
                'users_id' => (int) $row['users_id'],
                'title'    => (string) $row['title'],
                'date'     => (string) ($row['completion_date'] ?? $row['date_delivered'] ?? ''),
                'result'   => (string) $row['assessment_result'],
                'training' => (int) $row['training'],
            ];
        }

        return $rows;
    }

    public static function trainingRetakeParticipants(array $params = []): array
    {
        return [
            'number' => count(self::participantsToRetake(self::assessedParticipations())),
            'url'    => \GlpiPlugin\Grcmanager\Training::getSearchURL(),
            'label'  => $params['label'] ?? __('Participants to retake', 'grcmanager'),
            'icon'   => 'ti ti-repeat',
        ];
    }

    /**
     * Taux de réussite des 8 dernières sessions évaluées.
     */
    public static function trainingPassRateBySession(array $params = []): array
    {
        global $DB;

        $sessions = [];
        foreach (self::assessedParticipations() as $row) {
            $sessions[$row['training']] ??= ['passed' => 0, 'total' => 0];
            $sessions[$row['training']]['total']++;
            if ($row['result'] === 'passed') {
                $sessions[$row['training']]['passed']++;
            }
        }
        // Issue #1426 : une session sous le seuil minimal de répondants n'est pas dans le graphique.
        $minRespondents = \GlpiPlugin\Grcmanager\TrainingResultsPrivacy::minRespondents();
        $sessions = array_filter(
            $sessions,
            static fn (array $counts): bool => !\GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy::isMasked(
                $counts['total'],
                $minRespondents
            )
        );
        $data = [];
        if ($sessions !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'title', 'date_delivered'],
                    'FROM'   => \GlpiPlugin\Grcmanager\Training::getTable(),
                    'WHERE'  => ['id' => array_keys($sessions)],
                    'ORDER'  => ['date_delivered DESC', 'id DESC'],
                    'LIMIT'  => 8,
                ]) as $training
            ) {
                $counts = $sessions[(int) $training['id']];
                $delivered = (string) $training['date_delivered'];
                $date = $delivered !== '' ? ' (' . \Html::convDate($delivered) . ')' : '';
                $data[] = [
                    'label'  => $training['title'] . $date,
                    'number' => (int) round($counts['passed'] / $counts['total'] * 100),
                ];
            }
        }

        return [
            'data'  => array_reverse($data),
            'label' => $params['label'] ?? __('Pass rate by training session (%)', 'grcmanager'),
            'icon'  => 'ti ti-certificate',
        ];
    }

    /**
     * Le nom contient « securityincident » : SecuredDashboardCards applique le droit des incidents.
     */
    public static function securityIncidentRegulatoryDeadlines(array $params = []): array
    {
        return [
            // Issue #143 : incidents visibles seulement (cloisonnement).
            'number' => SecurityIncidentCardProvider::regulatoryDeadlinesAtRisk(),
            'url'    => \PluginGrcmanagerSecurityIncident::getSearchURL(),
            'label'  => $params['label'] ?? __('Regulatory notification deadlines at risk', 'grcmanager'),
            'icon'   => 'ti ti-alarm',
        ];
    }

    /**
     * Questionnaires remplis seulement : questionnaire_score vaut 0 par défaut, c'est la date du
     * questionnaire qui indique qu'il a été rempli.
     */
    public static function supplierQuestionnaireAverage(array $params = []): array
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => [new \Glpi\DBAL\QueryExpression('AVG(`questionnaire_score`) AS avg_score')],
            'FROM'   => \GlpiPlugin\Grcmanager\SupplierRisk::getTable(),
            // Issue #536, lot 3 : risques fournisseurs des entités de la session.
            'WHERE'  => array_merge(
                [['NOT' => ['questionnaire_date' => null]], ['NOT' => ['questionnaire_score' => null]]],
                \GlpiPlugin\Grcmanager\EntityPerimeter::criteria(\GlpiPlugin\Grcmanager\SupplierRisk::getTable())
            ),
        ])->current();

        return [
            'number' => $row['avg_score'] !== null ? (int) round((float) $row['avg_score']) : 0,
            'url'    => \GlpiPlugin\Grcmanager\SupplierRisk::getSearchURL(),
            'label'  => $params['label'] ?? __('Average supplier score', 'grcmanager'),
            'icon'   => 'ti ti-building-store',
        ];
    }

    /**
     * Fournisseurs ayant un risque ouvert élevé ou critique (même définition que
     * DashboardCardService::suppliersWithHighRiskCount()) dont le questionnaire de sécurité n'a
     * jamais été rempli.
     */
    public static function criticalSuppliersWithoutAssessment(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'SELECT' => [new \Glpi\DBAL\QueryExpression('COUNT(DISTINCT `suppliers_id`) AS c')],
            'FROM'   => \GlpiPlugin\Grcmanager\SupplierRisk::getTable(),
            'WHERE'  => array_merge([
                'risk_level'          => ['high', 'critical'],
                'status'              => ['identified', 'in_treatment'],
                'questionnaire_date'  => null,
                ['suppliers_id' => ['>', 0]],
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria(\GlpiPlugin\Grcmanager\SupplierRisk::getTable())),
        ])->current()['c'];

        return [
            'number' => $count,
            'url'    => \GlpiPlugin\Grcmanager\SupplierRisk::getSearchURL(),
            'label'  => $params['label'] ?? __('Critical suppliers not assessed', 'grcmanager'),
            'icon'   => 'ti ti-building-warehouse',
        ];
    }

    /**
     * Indicateurs suivis mois par mois pour la revue de direction, enregistrés avec le score de
     * maturité (tâche automatique mensuelle « maturitysnapshot »).
     *
     * @return array{open_risks: int, open_nonconformities: int}
     */
    public static function currentIndicators(): array
    {
        return [
            'open_risks'           => (int) DashboardCardService::openRisksCount()['number'],
            'open_nonconformities' => (int) DashboardCardService::openNonconformitiesCount()['number'],
        ];
    }

    /**
     * Séries de la courbe de tendance : les 12 derniers mois enregistrés. Un mois enregistré avant
     * l'issue #143 (sans indicateurs) est ignoré.
     *
     * @param array<string, ?array<string, int>> $byMonth mois (AAAA-MM) => indicateurs
     * @return array{labels: list<string>, series: list<array{name: string, data: list<int>}>}
     */
    public static function trendSeries(array $byMonth): array
    {
        $byMonth = array_filter($byMonth, static fn (?array $indicators): bool => $indicators !== null);
        ksort($byMonth);
        $byMonth = array_slice($byMonth, -12, null, true);
        $names = [
            'open_risks'           => __('Open risks', 'grcmanager'),
            'open_nonconformities' => __('Open non-conformities', 'grcmanager'),
        ];
        $result = ['labels' => array_map('strval', array_keys($byMonth)), 'series' => []];
        foreach ($names as $key => $name) {
            $data = [];
            foreach ($byMonth as $indicators) {
                $data[] = (int) ($indicators[$key] ?? 0);
            }
            $result['series'][] = ['name' => $name, 'data' => $data];
        }

        return $result;
    }

    /**
     * Le mois en cours est toujours recalculé, les mois passés viennent des enregistrements.
     */
    public static function monthlyTrend(array $params = []): array
    {
        global $DB;

        $byMonth = [];
        foreach (
            $DB->request([
                'SELECT' => ['month', 'indicators'],
                'FROM'   => \GlpiPlugin\Grcmanager\Maturity::SNAPSHOTS_TABLE,
                'ORDER'  => 'month DESC',
                'LIMIT'  => 12,
            ]) as $row
        ) {
            $decoded = json_decode((string) $row['indicators'], true);
            $byMonth[(string) $row['month']] = is_array($decoded) ? $decoded : null;
        }
        $byMonth[date('Y-m')] = self::currentIndicators();

        return [
            'data'  => self::trendSeries($byMonth),
            'label' => $params['label'] ?? __('Risks and non-conformities by month', 'grcmanager'),
            'icon'  => 'ti ti-chart-line',
        ];
    }

    /**
     * Issue #380 : mesures dont le test d'efficacité est en retard, comme en tête de la page
     * « Tests d'efficacité » (même calcul, ControlTest::getSchedule()). Droit de lecture des
     * mesures vérifié par SecuredDashboardCards. Les mesures de l'Annexe A sont globales (sans
     * entité, comme la SoA) : le compte est le même dans toutes les entités.
     */
    public static function overdueControlTests(array $params = []): array
    {
        $today = date('Y-m-d');
        $count = 0;
        foreach (\GlpiPlugin\Grcmanager\ControlTest::getSchedule() as $entry) {
            if (ControlTestRules::dueStatus($entry['next'], $today) === ControlTestRules::DUE_OVERDUE) {
                $count++;
            }
        }

        return [
            'number' => $count,
            'url'    => \GlpiPlugin\Grcmanager\ControlTest::getSearchURL(),
            'label'  => $params['label'] ?? __('Overdue effectiveness tests', 'grcmanager'),
            'icon'   => 'ti ti-test-pipe',
        ];
    }

    public static function periodicReviewsOverdue(array $params = []): array
    {
        global $DB;

        $today = date('Y-m-d');
        $count = 0;
        // Issue #143 : seulement les entités actives, comme la liste des revues.
        $table = \GlpiPlugin\Grcmanager\PeriodicReview::getTable();
        $where = getEntitiesRestrictCriteria($table);
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where]) as $row) {
            $review = new \GlpiPlugin\Grcmanager\PeriodicReview();
            $review->getFromResultSet($row);
            if ($review->isOverdue($today)) {
                $count++;
            }
        }

        return [
            'number' => $count,
            'url'    => \GlpiPlugin\Grcmanager\PeriodicReview::getSearchURL(),
            'label'  => $params['label'] ?? __('Overdue periodic reviews', 'grcmanager'),
            'icon'   => 'ti ti-clock-exclamation',
        ];
    }
}
