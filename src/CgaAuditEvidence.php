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

use Config;
use GlpiPlugin\Grcmanager\Install\CgaAuditGapTables;
use GlpiPlugin\Grcmanager\Services\Control\CgaAuditRules as Rules;
use Html;
use Plugin;
use Session;

/**
 * Issue #1908 : le dernier audit de configuration du plugin Configuration GLPI Auto (CGA) sert de
 * preuve sur les mesures de l'Annexe A qui portent sur GLPI lui-même.
 *
 * GRC lit les tables de CGA en lecture seule ; CGA n'est ni appelé pour lancer un audit, ni modifié,
 * et n'écrit rien dans GRC. Plugin absent, inactif ou trop ancien (table absente) : rien n'est
 * affiché. L'audit porte sur toute l'instance et révèle ses faiblesses : il n'est montré qu'aux
 * personnes qui peuvent ouvrir la page d'audit de CGA (ses deux droits, voir CgaAuditRules).
 *
 * Un contrôle critique en échec à deux audits de suite propose un écart : une non-conformité
 * pré-remplie, relue et enregistrée par la personne, jamais créée automatiquement.
 */
final class CgaAuditEvidence
{
    public const CONTEXT = 'plugin:grcmanager';
    public const SETTINGS_KEY = 'cga_audit_settings';

    /** Paramètre de la fiche d'une nouvelle non-conformité, et champ caché de son formulaire. */
    public const DRAFT_PARAM = 'cgacheck';
    public const DRAFT_INPUT = '_grcmanager_cgacheck';

    /** Catalogue des contrôles de CGA (libellés). */
    private const CATALOG = 'GlpiPlugin\\Configurationglpiauto\\Audit\\AuditControlCatalog';

    public static function title(): string
    {
        return __('GLPI configuration audit (Configuration GLPI Auto)', 'grcmanager');
    }

    /** CGA est actif et garde ses audits (1.30.0 et suivantes). */
    public static function isAvailable(): bool
    {
        global $DB;

        return Plugin::isPluginActive(Rules::PLUGIN_KEY)
            && $DB->tableExists(Rules::RUNS_TABLE)
            && $DB->fieldExists(Rules::RUNS_TABLE, 'date_creation')
            && $DB->fieldExists(Rules::RUNS_TABLE, 'score')
            && $DB->fieldExists(Rules::RUNS_TABLE, 'statuses');
    }

    /** Mêmes droits que la page d'audit de CGA : la preuve n'en montre jamais plus. */
    public static function canRead(): bool
    {
        return self::isAvailable()
            && (bool) Session::haveRight(Rules::CGA_RIGHT, READ)
            && (bool) Session::haveRight(Rules::CORE_RIGHT, READ);
    }

    /**
     * @return array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::SETTINGS_KEY]);

        return Rules::settings(json_decode((string) ($values[self::SETTINGS_KEY] ?? ''), true));
    }

    /**
     * @param array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>} $settings
     * @return array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>}
     */
    public static function saveSettings(array $settings): array
    {
        $clean = Rules::settings($settings);
        $clean['mapping'] = Rules::customMapping($clean['mapping']);
        Config::setConfigurationValues(self::CONTEXT, [self::SETTINGS_KEY => json_encode($clean)]);

        return $clean;
    }

    public static function auditUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/' . Rules::PLUGIN_KEY . '/front/audit.php';
    }

    /**
     * Libellé d'un contrôle tel que CGA l'affiche ; sa clé si cette version de CGA ne le connaît pas.
     */
    public static function checkLabel(string $key): string
    {
        $callable = [self::CATALOG, 'label'];
        try {
            $label = class_exists($callable[0]) && is_callable($callable) ? call_user_func($callable, $key) : null;
        } catch (\Throwable $e) {
            $label = null;
        }

        return is_string($label) && $label !== '' ? $label : $key;
    }

    /**
     * Derniers audits exploitables, du plus récent au plus ancien.
     *
     * @return list<array{date: string, score: ?int, statuses: array<string, string>}>
     */
    public static function runs(): array
    {
        global $DB;

        $runs = [];
        foreach (
            $DB->request([
                'SELECT' => ['date_creation', 'score', 'statuses'],
                'FROM'   => Rules::RUNS_TABLE,
                'ORDER'  => ['date_creation DESC', 'id DESC'],
                'LIMIT'  => Rules::HISTORY_RUNS,
            ]) as $row
        ) {
            $run = Rules::run($row);
            if ($run !== null) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    /**
     * Un Blueprint a déjà été appliqué : CGA garde alors une sauvegarde automatique dans son
     * historique (même règle que sa détection de dérive).
     */
    private static function blueprintApplied(): bool
    {
        global $DB;

        return $DB->tableExists(Rules::HISTORY_TABLE)
            && $DB->fieldExists(Rules::HISTORY_TABLE, 'is_manual')
            && countElementsInTable(Rules::HISTORY_TABLE, ['is_manual' => 0]) > 0;
    }

    private static function today(): string
    {
        return substr((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')), 0, 10);
    }

    /**
     * Preuve affichée sur la fiche d'une mesure ; null si elle n'est pas concernée, si CGA n'est pas
     * exploitable, si le réglage est désactivé ou sans les droits de l'audit de CGA.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!isset(Services\Control\ControlCatalogDefaults::CONTROLS[$code]) || !self::canRead()) {
            return null;
        }
        $settings = self::settings();
        $mapping = Rules::mapping($settings['mapping']);
        if (!$settings['enabled'] || Rules::checksFor($code, $mapping) === []) {
            return null;
        }
        $runs = self::runs();
        if ($runs === []) {
            return ['empty' => true, 'url' => self::auditUrl()];
        }
        $evidence = Rules::evidence(
            $code,
            $runs,
            $mapping,
            $settings['max_age_days'],
            self::today(),
            self::blueprintApplied()
        );

        return $evidence === null ? null : self::present($evidence, $settings['max_age_days']);
    }

    /**
     * Libellés, dates et liens d'une preuve, pour le gabarit.
     *
     * @param array<string, mixed> $evidence Voir CgaAuditRules::evidence().
     * @return array<string, mixed>
     */
    public static function present(array $evidence, int $maxAgeDays): array
    {
        $statuses = self::statusInfos();
        foreach ($evidence['checks'] as $i => $check) {
            $gap = $check['status'] === Rules::STATUS_CRITICAL ? self::openGap($check['key']) : null;
            $evidence['checks'][$i] = array_merge($check, [
                'label'       => self::checkLabel($check['key']),
                'since'       => (string) Html::convDate(substr($check['since'], 0, 10)),
                'show_since'  => $check['runs'] > 1
                    && in_array($check['status'], [Rules::STATUS_WARNING, Rules::STATUS_CRITICAL], true),
                'badge'       => $statuses[$check['status']],
                'gap'         => $gap,
                'propose_url' => $check['gap_due'] && $gap === null && Nonconformity::canCreate()
                    ? Nonconformity::getFormURL() . '?' . self::DRAFT_PARAM . '=' . rawurlencode($check['key'])
                    : '',
            ]);
        }

        return array_merge($evidence, [
            'empty'        => false,
            'url'          => self::auditUrl(),
            'date'         => (string) Html::convDateTime($evidence['date']),
            'valid_until'  => (string) Html::convDate($evidence['valid_until']),
            'expired_note' => $evidence['expired'] ? sprintf(
                _n(
                    'This audit is more than %d day old: it no longer counts as evidence. Open the configuration '
                        . 'audit to run it again, or enable its periodic report.',
                    'This audit is more than %d days old: it no longer counts as evidence. Open the configuration '
                        . 'audit to run it again, or enable its periodic report.',
                    $maxAgeDays,
                    'grcmanager'
                ),
                $maxAgeDays
            ) : '',
        ]);
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    private static function statusInfos(): array
    {
        return [
            Rules::STATUS_OK             => [
                'label' => __('Check passed', 'grcmanager'), 'color' => 'success', 'icon' => 'ti-circle-check',
            ],
            Rules::STATUS_WARNING        => [
                'label' => __('To watch', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti-alert-triangle',
            ],
            Rules::STATUS_CRITICAL       => [
                'label' => __('Check failed', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti-alert-octagon',
            ],
            Rules::STATUS_NOT_APPLICABLE => [
                'label' => __('Check not assessed', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti-circle-dashed',
            ],
        ];
    }

    /**
     * Écart encore ouvert pour ce contrôle, dans les entités de la session. L'adresse est vide sans
     * le droit de lire les non-conformités.
     *
     * @return array{title: string, url: string}|null
     */
    private static function openGap(string $key): ?array
    {
        global $DB;

        $table = Nonconformity::getTable();
        $row = $DB->request([
            'SELECT'     => ["$table.id", "$table.title"],
            'FROM'       => CgaAuditGapTables::GAPS,
            'INNER JOIN' => [
                $table => ['FKEY' => [
                    CgaAuditGapTables::GAPS => 'plugin_grcmanager_nonconformities_id',
                    $table                  => 'id',
                ]],
            ],
            'WHERE'      => array_merge([
                CgaAuditGapTables::GAPS . '.check_key' => $key,
                'NOT'                                  => ["$table.status" => Nonconformity::CLOSED_STATUSES],
            ], EntityPerimeter::criteria($table)),
            'ORDER'      => ["$table.id DESC"],
            'LIMIT'      => 1,
        ])->current();
        if ($row === null) {
            return null;
        }
        $canView = (bool) Nonconformity::canView();

        return [
            'title' => $canView ? (string) $row['title'] : '',
            'url'   => $canView ? Nonconformity::getFormURLWithID((int) $row['id']) : '',
        ];
    }

    /**
     * Non-conformité pré-remplie pour un contrôle qui reste en échec critique ; null si l'écart n'a
     * pas lieu d'être proposé (droits, réglage, audit périmé, contrôle corrigé, écart déjà ouvert).
     *
     * @return array<string, mixed>|null
     */
    public static function findingDraft(string $key): ?array
    {
        if (!Rules::isCheckKey($key) || !self::canRead() || !Nonconformity::canCreate()) {
            return null;
        }
        $settings = self::settings();
        $runs = $settings['enabled'] ? self::runs() : [];
        $codes = Rules::mapping($settings['mapping'])[$key] ?? [];
        if (
            $codes === []
            || !Rules::gapDue($key, $runs, $settings['max_age_days'], self::today())
            || self::openGap($key) !== null
        ) {
            return null;
        }
        $label = self::checkLabel($key);
        // Entité de la SoA suivie, si la personne y a accès ; sinon son entité active.
        $entity = EntityPerimeter::soaEntity();
        $entity = Session::haveAccessToEntity($entity) ? $entity : (int) Session::getActiveEntity();

        return [
            'check_key'             => $key,
            'check_label'           => $label,
            'entities_id'           => $entity,
            'is_recursive'          => 0,
            'requirement_reference' => implode(', ', $codes),
            'finding_type'          => 'nonconformity',
            'severity'              => 'major',
            'title'                 => mb_substr(sprintf(__('GLPI configuration: %s', 'grcmanager'), $label), 0, 255),
            'description'           => implode("\n", [
                sprintf(__('Check of the GLPI configuration audit: %s', 'grcmanager'), $label),
                sprintf(
                    __('Critical failure since the audit of %1$s, still present at the audit of %2$s.', 'grcmanager'),
                    Html::convDate(substr(Rules::streak($key, $runs)['since'], 0, 10)),
                    Html::convDate(substr($runs[0]['date'], 0, 10))
                ),
                sprintf(__('ISO/IEC 27001 controls: %s', 'grcmanager'), implode(', ', $codes)),
                __('Details and recommendation: audit page of the Configuration GLPI Auto plugin.', 'grcmanager'),
            ]),
        ];
    }

    /**
     * Après l'enregistrement de la non-conformité proposée : elle est notée comme écart de ce contrôle.
     */
    public static function attachFinding(string $key, Nonconformity $finding): bool
    {
        global $DB;

        // Même contrôle que la proposition : un champ caché modifié ne rattache rien d'autre.
        if (self::findingDraft($key) === null) {
            return false;
        }

        return (bool) $DB->insert(CgaAuditGapTables::GAPS, [
            'check_key'                            => $key,
            'plugin_grcmanager_nonconformities_id' => (int) $finding->getID(),
            'date_creation'                        => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    public static function unlinkFinding(int $findingId): void
    {
        global $DB;

        $DB->delete(CgaAuditGapTables::GAPS, ['plugin_grcmanager_nonconformities_id' => $findingId]);
    }

    /**
     * Données du cadre de réglage (onglet Connecteurs). L'état du dernier audit n'est donné qu'à qui
     * peut le lire.
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $settings = self::settings();
        $canRead = self::canRead();
        $last = $canRead ? (self::runs()[0] ?? null) : null;
        $mapping = Rules::mapping($settings['mapping']);
        // Contrôles d'une version plus récente de CGA : proposés sans mesure, à rattacher au besoin.
        foreach (array_keys($last['statuses'] ?? []) as $key) {
            $mapping += [(string) $key => []];
        }
        $checks = [];
        foreach ($mapping as $key => $codes) {
            $key = (string) $key;
            $label = self::checkLabel($key);
            // Contrôle inconnu de cette version de CGA et absent de son dernier audit : pas de clé brute.
            if ($label === $key && class_exists(self::CATALOG) && !isset($last['statuses'][$key])) {
                continue;
            }
            $checks[] = ['key' => $key, 'label' => $label, 'codes' => $codes];
        }
        usort($checks, static fn (array $a, array $b): int => [$a['codes'] === [], $a['label']]
            <=> [$b['codes'] === [], $b['label']]);

        $options = [];
        foreach (Control::getControlTitles() as $code => $title) {
            $options[$code] = $code . ' ' . $title;
        }

        return [
            'settings'  => $settings,
            'max_limit' => Rules::MAX_AGE_LIMIT,
            'checks'    => $checks,
            'linked'    => count(array_filter($checks, static fn (array $check): bool => $check['codes'] !== [])),
            'controls'  => $options,
            'can_read'  => $canRead,
            'last_date' => $last === null ? '' : (string) Html::convDateTime($last['date']),
            'expired'   => $last !== null
                && Rules::isExpired($last['date'], $settings['max_age_days'], self::today()),
            'score'     => $last['score'] ?? null,
            'color'     => Rules::scoreColor($last['score'] ?? null),
            'url'       => self::auditUrl(),
        ];
    }
}
