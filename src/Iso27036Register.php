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

use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Rules as Rules;
use Html;
use Session;

/**
 * Issue #1876 : lecture du registre ISO/IEC 27036 d'une entité (Iso27036Requirement) : synthèse par
 * thème, exports, carte du tableau de bord, cadre des mesures de l'Annexe A, évaluation par référentiel.
 */
final class Iso27036Register
{
    /** Registre de l'entité active, ou premier accessible ; null sans droit ni registre. */
    private static function current(): ?int
    {
        return Iso27036Requirement::canView()
            ? Iso27036Requirement::selectedRegister(Iso27036Requirement::availableRegisters(), null)
            : null;
    }

    /**
     * Fiches affichables d'un registre, dans l'ordre du catalogue.
     *
     * @return array<string, array<string, mixed>> code => fiche
     */
    public static function points(int $entityId): array
    {
        $labels = [Control::getApplicabilities(), Control::getImplementationStatuses()];
        $points = [];
        foreach (Iso27036Requirement::registerRows($entityId) as $row) {
            $code = (string) $row['code'];
            $applicability = AcnRules::normalizeApplicability($row['applicability']);
            $status = AcnRules::normalizeStatus($row['implementation_status']);
            $owner = (int) $row['users_id'];
            $points[$code] = [
                'id'                  => (int) $row['id'],
                'reference'           => Catalog::reference($code),
                'title'               => Catalog::title($code),
                'url'                 => Iso27036Requirement::getFormURLWithID((int) $row['id']),
                'applicability'       => $applicability,
                'applicability_label' => $labels[0][$applicability],
                'applicable'          => AcnRules::isApplicable($row),
                'justification'       => (string) $row['justification'],
                'status'              => $status,
                'status_label'        => $labels[1][$status],
                'owner'               => $owner > 0 ? (string) getUserName($owner) : '',
                'due_date'            => (string) $row['due_date'],
                'overdue'             => AcnRules::isOverdue($row, date('Y-m-d')),
                'comment'             => (string) $row['comment'],
            ];
        }

        return $points;
    }

    /**
     * Synthèse du registre et points rangés par thème.
     *
     * @return array{entity: string, summary: array<string, mixed>, themes: list<array<string, mixed>>}
     */
    public static function overview(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = Iso27036Requirement::registerRows($entityId);
        $points = self::points($entityId);
        $themes = [];
        foreach (Iso27036Requirement::themeLabels() as $theme => $name) {
            $inTheme = static fn (string $code): bool => Catalog::themeOf($code) === $theme;
            $themes[] = [
                'key'     => $theme,
                'name'    => $name,
                'summary' => Rules::summary(array_values(array_filter(
                    $rows,
                    static fn (array $row): bool => $inTheme((string) $row['code'])
                )), $today),
                'points'  => array_values(array_filter($points, $inTheme, ARRAY_FILTER_USE_KEY)),
            ];
        }

        return [
            'entity'  => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'summary' => Rules::summary($rows, $today),
            'themes'  => $themes,
        ];
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active. Aucune donnée
     * sans droit ou référentiel désactivé.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $card = ['number' => 0, 'label' => $params['label'] ?? '', 'icon' => Iso27036Requirement::getIcon()];
        $entityId = self::current();
        if ($entityId === null) {
            return $card;
        }
        $summary = Rules::summary(Iso27036Requirement::registerRows($entityId), date('Y-m-d'));

        return ['number' => (int) round($summary['rate'] ?? 0), 'url' => Iso27036Requirement::getSearchURL()] + $card;
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : points reliés et leur état. Null sans droit, sans
     * registre ou sans point relié.
     *
     * @return array{url: string, points: list<array<string, mixed>>}|null
     */
    public static function evidence(string $control): ?array
    {
        $codes = array_flip(Catalog::codesForControl($control));
        $entityId = $codes === [] ? null : self::current();

        return $entityId === null ? null : [
            'url'    => Iso27036Requirement::getSearchURL(),
            'points' => array_values(array_intersect_key(self::points($entityId), $codes)),
        ];
    }

    /**
     * Mesures de l'évaluation par référentiel. Null sans droit ni registre.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $entityId = self::current();
        if ($entityId === null) {
            return null;
        }
        $measures = [];
        foreach (self::points($entityId) as $point) {
            $measures[] = $point + [
                'code'                  => $point['reference'],
                'implementation_status' => $point['status'],
                'evidence'              => $evidenceOf($point['id']),
            ];
        }

        return $measures;
    }

    /**
     * Carte de la page Référentiels : points par thème et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $themes = array_map(
            static fn (string $name): array => ['name' => $name, 'points' => []],
            Iso27036Requirement::themeLabels()
        );
        foreach (Catalog::codes() as $code) {
            $themes[Catalog::themeOf($code)]['points'][] = [
                'reference' => Catalog::reference($code),
                'title'     => Catalog::title($code),
                'annex_a'   => Catalog::listOf($code, 'annex_a'),
            ];
        }

        return [
            'themes'        => $themes,
            'register_url'  => Iso27036Requirement::canView() && Iso27036Requirement::availableRegisters() !== []
                ? Iso27036Requirement::getSearchURL() : '',
            'config_url'    => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                ? Iso27036Requirement::configUrl() : '',
            'sources'       => Catalog::SOURCE_URLS,
        ];
    }

    /**
     * Export CSV, en-tête compris : déclaration d'applicabilité et état de chaque point.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $themes = Iso27036Requirement::themeLabels();
        $csv = [[
            __('Reference', 'grcmanager'), __('Theme', 'grcmanager'), __('Summary', 'grcmanager'),
            __('Applicability', 'grcmanager'), __('Justification', 'grcmanager'),
            __('Implementation status', 'grcmanager'), __('Owner', 'grcmanager'),
            __('Due date', 'grcmanager'), __('Notes', 'grcmanager'),
            'ISO/IEC 27001', 'NIS2', 'DORA', 'NIST CSF 2.0',
        ]];
        foreach (self::points($entityId) as $code => $point) {
            $line = [
                $point['reference'], $themes[Catalog::themeOf($code)], $point['title'],
                $point['applicability_label'], $point['justification'], $point['status_label'],
                $point['owner'], $point['due_date'], $point['comment'],
            ];
            foreach (['annex_a', ...Catalog::RELATED] as $list) {
                $line[] = implode(', ', Catalog::listOf($code, $list));
            }
            $csv[] = $line;
        }

        return $csv;
    }

    /** Rapport PDF (HTML pour PdfRenderer) : déclaration d'applicabilité et étapes par fournisseur. */
    public static function reportHtml(int $entityId): string
    {
        $overview = self::overview($entityId);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/iso27036_report.html.twig', [
            'report_title'       => __('ISO/IEC 27036: statement of applicability', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => $overview['entity'],
            'relationships'      => Iso27036Relationship::overview(date('Y-m-d')),
            'sources'            => Catalog::SOURCE_URLS,
        ] + $overview);
    }
}
