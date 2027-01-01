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

namespace GlpiPlugin\Grcmanager;

use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupEvidenceReportRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules;
use Html;
use Session;

/**
 * Issue #1645 : rapport de preuve des sauvegardes par groupe de processus métier (PDF), généré à la
 * demande depuis la page « Couverture des sauvegardes » et jamais conservé.
 *
 * Contenu : processus visibles regroupés par catégorie (#1644), avec pour chacun les actifs concernés
 * qu'il utilise, l'état de leurs sauvegardes (#838), la conformité au profil attendu (#1646), le
 * dernier test de reprise du processus (RTO, RPO) et la présence d'une preuve jointe (#1647), puis
 * une synthèse chiffrée par catégorie et pour tout le périmètre.
 *
 * Deux versions :
 * - interne : en plus des chiffres, le tableau des actifs (nom, type, dernière sauvegarde, travail,
 *   outil, profil et écarts, restauration), les noms des fichiers de preuve et l'auteur de l'export ;
 * - externe (auditeur, client) : chiffres et processus seulement. Ne figurent PAS : noms d'actifs,
 *   noms d'hôtes et adresses IP, travaux de sauvegarde, outils de sauvegarde, noms des fichiers de
 *   preuve, nom de la personne qui génère le rapport, actifs sans processus (nombre seul).
 *
 * Droits : lecture de la couverture des sauvegardes (rubrique Parc et lecture des ordinateurs) et
 * lecture des processus métier (rubrique Continuité). Seuls les processus lisibles (droit, entité)
 * et les actifs des entités de la session figurent dans le rapport.
 */
final class BackupEvidenceReport
{
    public static function canGenerate(): bool
    {
        return BackupCoverage::canView() && (bool) BusinessProcess::canView();
    }

    /**
     * Adresse du rapport (page de couverture, paramètre « report »).
     *
     * @param list<int> $processIds
     */
    public static function url(string $variant, int $category = Rules::ALL_CATEGORIES, array $processIds = []): string
    {
        $query = ['report' => 'pdf', 'variant' => Rules::normalizeVariant($variant)];
        if ($category !== Rules::ALL_CATEGORIES) {
            $query['category'] = $category;
        }
        if ($processIds !== []) {
            $query['processes'] = $processIds;
        }

        return BackupCoverage::getSearchURL() . '?' . http_build_query($query);
    }

    /**
     * Données du formulaire de la page de couverture : catégories et processus lisibles.
     *
     * @return array<string, mixed>
     */
    public static function formData(): array
    {
        if (!self::canGenerate()) {
            return ['can_generate' => false];
        }
        $processes = [];
        foreach (self::processes() as $process) {
            $processes[] = ['id' => (int) $process->getID(), 'name' => (string) $process->fields['name']];
        }

        return [
            'can_generate' => true,
            'action'       => BackupCoverage::getSearchURL(),
            'categories'   => BusinessProcessCategory::names(),
            'processes'    => $processes,
            'internal'     => Rules::VARIANT_INTERNAL,
            'external'     => Rules::VARIANT_EXTERNAL,
            'all'          => Rules::ALL_CATEGORIES,
        ];
    }

    /**
     * Processus métier lisibles (droit et entités de la session), par nom.
     *
     * @return list<BusinessProcess>
     */
    private static function processes(): array
    {
        $processes = [];
        $criteria = getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true);
        $item = new BusinessProcess();
        $rows = $item->find($criteria, ['name ASC', 'id ASC']);
        foreach (EntityPerimeter::readableRows($item, $rows) as $row) {
            $process = new BusinessProcess();
            $process->getFromResultSet($row);
            $process->post_getFromDB();
            $processes[] = $process;
        }

        return $processes;
    }

    private static function hours(int $hours): string
    {
        return $hours > 0 ? BackupCoverage::formatHours($hours) : '';
    }

    /**
     * Données du rapport, sans rendu (testées directement). Vide sans les droits.
     *
     * @param list<int> $processIds
     * @return array<string, mixed>
     */
    public static function data(string $variant, int $category = Rules::ALL_CATEGORIES, array $processIds = []): array
    {
        $variant = Rules::normalizeVariant($variant);
        $internal = $variant === Rules::VARIANT_INTERNAL;
        $data = ['variant' => $variant, 'internal' => $internal, 'groups' => [], 'without_process' => null];
        if (!self::canGenerate()) {
            return $data + ['summary' => self::summarize([], [], [])];
        }

        // Actifs concernés de la session, annotés du profil attendu et de ses écarts (#1646).
        $assets = BackupProfiles::annotate(BackupCoverage::concernedRows());
        $byProcess = [];
        $withoutProcess = [];
        foreach ($assets as $asset) {
            $ids = array_map('intval', $asset['process_ids'] ?? []);
            if ($ids === []) {
                $withoutProcess[] = $asset;
            }
            foreach ($ids as $id) {
                $byProcess[$id][] = $asset;
            }
        }

        $names = BusinessProcessCategory::names();
        $sheets = [];
        $testIds = array_map(static fn (array $row): int => (int) ($row['restore_test_id'] ?? 0), $assets);
        $processes = self::processes();
        // Issue 2042 : tests de tous les processus lus en une requête.
        $allTests = LinkedItems::rowsBy(
            BusinessProcessRecovery::getTable(),
            'plugin_grcmanager_businessprocesses_id',
            array_map(static fn (BusinessProcess $process): int => (int) $process->getID(), $processes),
            [],
            ['test_date DESC', 'id DESC']
        );
        foreach ($processes as $process) {
            $id = (int) $process->getID();
            $processCategory = (int) ($process->fields[BusinessProcessCategory::PROCESS_FIELD] ?? 0);
            if (!isset($names[$processCategory])) {
                $processCategory = 0;
            }
            if (!Rules::inScope($id, $processCategory, $category, $processIds)) {
                continue;
            }
            // Dernier test de reprise du processus (le plus récent) et ses preuves (#1647).
            $last = BusinessProcessRecovery::getForProcess(
                $process,
                array_slice($allTests[$id] ?? [], 0, 1)
            )[0] ?? null;
            if ($last !== null) {
                $testIds[] = (int) $last['id'];
            }
            $sheets[] = [
                'id'       => $id,
                'category' => $processCategory,
                'name'     => (string) $process->fields['name'],
                'rto'      => self::hours((int) ($process->fields['rto_hours'] ?? 0)),
                'rpo'      => self::hours((int) ($process->fields['rpo_hours'] ?? 0)),
                'assets'   => $byProcess[$id] ?? [],
                'last'     => $last,
            ];
        }
        $documented = BusinessProcessRecovery::documentedTests($testIds);

        $labels = [
            'status'  => BackupCoverage::statusInfos(),
            'restore' => BackupCoverage::restoreInfos(),
            'gap'     => BackupProfiles::gapInfos(),
        ];
        $groups = [];
        $allAssets = [];
        foreach (
            BusinessProcessCategory::group(
                $sheets,
                static fn (array $sheet): array => [(int) $sheet['category']],
                $names
            ) as $group
        ) {
            $processes = [];
            foreach ($group['rows'] as $sheet) {
                $processes[] = self::processSheet($sheet, $documented, $internal, $labels);
            }
            $groupAssets = Rules::uniqueAssets(array_column($group['rows'], 'assets'));
            $allAssets[] = $groupAssets;
            $groups[] = [
                'id'        => $group['id'],
                'name'      => $group['name'],
                'processes' => $processes,
                'summary'   => self::summarize($groupAssets, $documented, $processes),
            ];
        }

        $withProcess = Rules::uniqueAssets($allAssets);
        $data['groups'] = $groups;
        $data['summary'] = self::summarize(
            $withProcess,
            $documented,
            array_merge(...array_column($groups, 'processes'))
        );
        if (Rules::includesAssetsWithoutProcess($category, $processIds) && $withoutProcess !== []) {
            $data['without_process'] = [
                'summary' => self::summarize($withoutProcess, $documented, []),
                'assets'  => $internal ? self::assetRows($withoutProcess, $documented, $labels) : [],
            ];
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $sheet
     * @param array<int, bool> $documented
     * @param array<string, array<string, array<string, string>>> $labels libellés des états (status,
     *     restore, gap)
     * @return array<string, mixed>
     */
    private static function processSheet(array $sheet, array $documented, bool $internal, array $labels): array
    {
        $last = $sheet['last'];
        $test = null;
        if (is_array($last)) {
            $evidence = $last['evidence'] ?? [];
            $test = [
                'date'        => (string) $last['date'],
                'duration'    => (string) $last['duration'],
                'rpo_duration' => (string) $last['rpo_duration'],
                'rto_exceeds' => (bool) $last['exceeds'],
                'rpo_exceeds' => (bool) $last['rpo_exceeds'],
                'documented'  => $documented[(int) $last['id']] ?? false,
                // Noms des fichiers de preuve : version interne seulement.
                'evidence'    => $internal ? array_column($evidence, 'name') : [],
            ];
        }

        return [
            'name'    => $sheet['name'],
            'rto'     => $sheet['rto'],
            'rpo'     => $sheet['rpo'],
            'test'    => $test,
            'summary' => self::summarize($sheet['assets'], $documented, []),
            'assets'  => $internal
                ? self::assetRows($sheet['assets'], $documented, $labels)
                : [],
        ];
    }

    /**
     * Synthèse chiffrée d'une liste d'actifs (et des processus du groupe, s'il y en a).
     *
     * @param list<array<string, mixed>> $assets
     * @param array<int, bool> $documented
     * @param list<array<string, mixed>> $processes fiches déjà calculées (processSheet())
     * @return array<string, mixed>
     */
    private static function summarize(array $assets, array $documented, array $processes): array
    {
        $tested = 0;
        $exceeded = 0;
        $withEvidence = 0;
        foreach ($processes as $process) {
            if ($process['test'] === null) {
                continue;
            }
            $tested++;
            $exceeded += $process['test']['rto_exceeds'] || $process['test']['rpo_exceeds'] ? 1 : 0;
            $withEvidence += $process['test']['documented'] ? 1 : 0;
        }
        $backups = BackupCoverageRules::summary($assets);

        return [
            'backups'   => $backups,
            'critical'  => count(array_filter($assets, static fn (array $row): bool => (bool) $row['critical'])),
            'profiles'  => BackupProfileRules::summary($assets),
            'restores'  => Rules::restoreSummary($assets, $documented),
            'processes' => [
                'total'    => count($processes),
                'tested'   => $tested,
                'exceeded' => $exceeded,
                'evidence' => $withEvidence,
            ],
        ];
    }

    /**
     * Tableau des actifs (version interne seulement).
     *
     * @param list<array<string, mixed>> $assets
     * @param array<int, bool> $documented
     * @param array<string, array<string, array<string, string>>> $labels libellés des états (status,
     *     restore, gap)
     * @return list<array<string, mixed>>
     */
    private static function assetRows(array $assets, array $documented, array $labels): array
    {
        usort(
            $assets,
            static fn (array $a, array $b): int => [!$a['critical'], $a['name']] <=> [!$b['critical'], $b['name']]
        );
        $rows = [];
        foreach ($assets as $asset) {
            $rows[] = [
                'name'         => (string) $asset['name'],
                'type'         => (string) $asset['type'],
                'critical'     => (bool) $asset['critical'],
                'status'       => (string) $asset['status'],
                'status_label' => $labels['status'][$asset['status']]['label'] ?? '',
                'last_success' => $asset['last_success'] !== null
                    ? (string) Html::convDateTime((string) $asset['last_success']) : '',
                'age'          => $asset['age_hours'] !== null
                    ? BackupCoverage::formatHours((int) $asset['age_hours']) : '',
                'allowed'      => BackupCoverage::formatHours((int) $asset['allowed_hours']),
                'job'          => (string) $asset['job'],
                'sources'      => implode(', ', array_map('strval', $asset['sources'])),
                'profile'      => (string) $asset['profile_name'],
                'gaps'         => array_map(
                    static fn (string $gap): string => $labels['gap'][$gap]['label'] ?? $gap,
                    $asset['profile_gaps']
                ),
                'restore'       => (string) $asset['restore'],
                'restore_label' => $labels['restore'][$asset['restore']]['label'] ?? '',
                'restore_date'  => $asset['restore_date'] !== ''
                    ? (string) Html::convDate((string) $asset['restore_date']) : '',
                'documented'    => $documented[(int) ($asset['restore_test_id'] ?? 0)] ?? false,
            ];
        }

        return $rows;
    }

    /**
     * HTML du rapport (rendu en PDF par l'appelant).
     *
     * @param list<int> $processIds
     */
    public static function render(
        string $variant,
        int $category = Rules::ALL_CATEGORIES,
        array $processIds = []
    ): string {
        $data = self::data($variant, $category, $processIds);
        $names = BusinessProcessCategory::names();
        $scope = match (true) {
            $category === Rules::ALL_CATEGORIES => '',
            $category === 0                     => __('No category', 'grcmanager'),
            default                             => $names[$category] ?? '',
        };
        $now = (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s'));

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/backup_evidence_report.html.twig', $data + [
            'report_title'       => $data['internal']
                ? __('Backup evidence by business process (internal version)', 'grcmanager')
                : __('Backup evidence by business process (external version)', 'grcmanager'),
            // Version externe : la date seule, sans le nom de la personne qui génère le rapport.
            'generated_at_label' => $data['internal']
                ? sprintf(
                    __('Generated on %1$s by %2$s', 'grcmanager'),
                    $now,
                    getUserName((int) Session::getLoginUserID())
                )
                : sprintf(__('Generated on %s', 'grcmanager'), $now),
            'perimeter'          => EntityPerimeter::isMultiEntity()
                ? (string) Dropdown::getDropdownName('glpi_entities', Session::getActiveEntity())
                : '',
            'scope_label'        => $scope,
            'process_filter'     => $processIds !== [],
            'status_infos'       => BackupCoverage::statusInfos(),
            'restore_infos'      => BackupCoverage::restoreInfos(),
            'controls'           => BackupCoverage::CONTROLS,
        ]);
    }
}
