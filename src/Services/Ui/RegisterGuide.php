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

namespace GlpiPlugin\Grcmanager\Services\Ui;

use Glpi\Application\View\TemplateRenderer;
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCatalog;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria;
use Session;

/**
 * Au-dessus de la liste d'un registre : des vues toutes prêtes (ce qui demande une action d'abord),
 * ou, tant que le registre est vide, ce qu'il faut faire pour commencer. Rien n'est appliqué sans un
 * clic : la liste s'ouvre comme avant.
 */
final class RegisterGuide
{
    /**
     * @param class-string         $itemtype
     * @param array<string, mixed> $params   recherche affichée (QueryBuilder::manageParams()) ; vide :
     *                                       lue ici, pour une page qui appelle Search::show()
     */
    public static function show(string $itemtype, array $params = []): void
    {
        $empty = self::isEmpty($itemtype);
        $views = [];
        if (!$empty) {
            $params = $params !== [] ? $params : QueryBuilder::manageParams($itemtype, $_GET);
            $views = self::withActive(
                self::views($itemtype, (int) Session::getLoginUserID(), date('Y-m-d')),
                is_array($params['criteria'] ?? null) ? $params['criteria'] : []
            );
        }
        TemplateRenderer::getInstance()->display('@grcmanager/_register_guide.html.twig', [
            'views' => $views,
            'guide' => $empty ? self::guide($itemtype) : [],
        ]);
    }

    /**
     * Aucune fiche dans les entités de la session. Une fiche que la personne ne peut pas lire compte :
     * la page ne dit pas « commencez » à tort.
     *
     * @param class-string $itemtype
     */
    public static function isEmpty(string $itemtype): bool
    {
        global $DB;

        $table = $itemtype::getTable();
        // Tests d'efficacité : la fiche suit l'entité de sa mesure et n'en porte pas elle-même.
        return $DB->fieldExists($table, 'entities_id')
            ? EntityPerimeter::count($table) === 0
            : countElementsInTable($table) === 0;
    }

    /**
     * Vues d'un registre, « tout » d'abord (liste vide : registre sans vue toute prête).
     *
     * @param class-string $itemtype
     * @return list<array{label: string, icon: string, url: string, criteria: list<array<string, mixed>>}>
     */
    public static function views(string $itemtype, int $userId, string $today): array
    {
        $mine = static fn (int $field): array => [
            ['field' => $field, 'searchtype' => 'equals', 'value' => $userId],
        ];
        $views = match ($itemtype) {
            Risk::class => [
                [__('All risks', 'grcmanager'), 'ti-list', []],
                [__('To treat first', 'grcmanager'), 'ti-flame', RiskSearchCriteria::allOf(
                    RiskSearchCriteria::anyOf(5, ['high', 'critical']),
                    RiskSearchCriteria::anyOf(8, ['identified', 'in_treatment'])
                )],
                // Même définition que la carte « Risques en attente de revue » du tableau de bord.
                [__('Risks pending review', 'grcmanager'), 'ti-calendar-due', RiskSearchCriteria::allOf(
                    [['field' => 8, 'searchtype' => 'notequals', 'value' => 'closed']],
                    [
                        ['field' => 9, 'searchtype' => 'contains', 'value' => 'NULL'],
                        [
                            'link' => 'OR', 'field' => 9, 'searchtype' => 'lessthan',
                            'value' => self::day($today, 1),
                        ],
                    ]
                )],
                [__('My risks', 'grcmanager'), 'ti-user-check', $mine(7)],
            ],
            RiskTreatmentAction::class => [
                [__('All actions', 'grcmanager'), 'ti-list', []],
                [__('Overdue', 'grcmanager'), 'ti-alarm', RiskSearchCriteria::overdueActions(
                    RiskTreatmentAction::SEARCH_STATUS,
                    RiskTreatmentAction::SEARCH_DUE_DATE,
                    $today
                )],
                [__('My actions', 'grcmanager'), 'ti-user-check', $mine(4)],
            ],
            Control::class => [
                [__('All controls', 'grcmanager'), 'ti-list', []],
                [__('To be reviewed', 'grcmanager'), 'ti-pencil', [
                    ['field' => 6, 'searchtype' => 'equals', 'value' => 0],
                ]],
                [__('To be implemented', 'grcmanager'), 'ti-progress', [
                    ['field' => 3, 'searchtype' => 'notequals', 'value' => 'no'],
                    ['link' => 'AND', 'field' => 4, 'searchtype' => 'notequals', 'value' => 'implemented'],
                    ['link' => 'AND', 'field' => 4, 'searchtype' => 'notequals', 'value' => 'verified'],
                ]],
            ],
            Evidence::class => [
                [_x('feminine', 'All', 'grcmanager'), 'ti-list', []],
                [_x('feminine plural', 'Expired', 'grcmanager'), 'ti-alarm', [
                    ['field' => 4, 'searchtype' => 'lessthan', 'value' => $today],
                ]],
                [
                    sprintf(__('To renew within %d days', 'grcmanager'), EvidenceValidity::WARNING_DAYS),
                    'ti-calendar-due',
                    [
                        ['field' => 4, 'searchtype' => 'morethan', 'value' => self::day($today, -1)],
                        [
                            'link' => 'AND', 'field' => 4, 'searchtype' => 'lessthan',
                            'value' => self::day($today, EvidenceValidity::WARNING_DAYS + 1),
                        ],
                    ],
                ],
            ],
            Audit::class => [
                [__('All audits', 'grcmanager'), 'ti-list', []],
                [__('Planned date passed', 'grcmanager'), 'ti-alarm', [
                    ['field' => 2, 'searchtype' => 'equals', 'value' => 'planned'],
                    ['link' => 'AND', 'field' => 4, 'searchtype' => 'lessthan', 'value' => $today],
                ]],
                [__('My audits', 'grcmanager'), 'ti-user-check', $mine(3)],
            ],
            Nonconformity::class => [
                [_x('feminine', 'All', 'grcmanager'), 'ti-list', []],
                [__('Overdue', 'grcmanager'), 'ti-alarm', [
                    ['field' => 3, 'searchtype' => 'notequals', 'value' => 'closed'],
                    ['link' => 'AND', 'field' => 3, 'searchtype' => 'notequals', 'value' => 'verified'],
                    ['link' => 'AND', 'field' => 5, 'searchtype' => 'lessthan', 'value' => $today],
                ]],
                [__('My corrective/preventive actions', 'grcmanager'), 'ti-user-check', $mine(4)],
            ],
            default => [],
        };

        return array_map(static fn (array $view): array => [
            'label'    => $view[0],
            'icon'     => $view[1],
            'url'      => $itemtype::getSearchURL() . '?' . RiskSearchCriteria::query($view[2]),
            'criteria' => $view[2],
        ], $views);
    }

    /**
     * Marque la vue qui correspond à la recherche affichée. Aucune n'est marquée pour une recherche
     * faite à la main.
     *
     * @param list<array{label: string, icon: string, url: string, criteria: list<array<string, mixed>>}> $views
     * @param array<int|string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    public static function withActive(array $views, array $criteria): array
    {
        $current = self::signature($criteria);

        return array_map(
            static fn (array $view): array => $view + ['active' => self::signature($view['criteria']) === $current],
            $views
        );
    }

    /** @param array<int|string, mixed> $criteria */
    private static function signature(array $criteria): string
    {
        // Recherche par défaut de GLPI : un seul critère « contient » vide, qui ne filtre rien.
        $criteria = array_values(array_filter(
            $criteria,
            static fn (mixed $line): bool => is_array($line)
                && (isset($line['criteria']) || (string) ($line['value'] ?? '') !== '')
        ));
        // GLPI ajoute un lien « ET » au premier critère, sans effet.
        if (isset($criteria[0]['link'])) {
            unset($criteria[0]['link']);
        }
        array_walk_recursive($criteria, static function (mixed &$value): void {
            $value = (string) $value;
        });
        $sort = static function (array &$lines) use (&$sort): void {
            ksort($lines);
            foreach ($lines as &$line) {
                if (is_array($line)) {
                    $sort($line);
                }
            }
        };
        $sort($criteria);

        return (string) json_encode($criteria);
    }

    private static function day(string $today, int $offset): string
    {
        return date('Y-m-d', (int) strtotime($today . ' ' . sprintf('%+d', $offset) . ' days'));
    }

    /**
     * Registre vide : ce qu'il faut faire, avec les seuls boutons que le profil peut utiliser.
     *
     * @param class-string $itemtype
     * @return array{}|array{
     *     title: string, text: string,
     *     actions: list<array{url: string, label: string, icon: string}>
     * }
     */
    public static function guide(string $itemtype): array
    {
        global $CFG_GLPI;

        $front = (string) ($CFG_GLPI['root_doc'] ?? '') . '/plugins/grcmanager/front/';
        $controls = Control::canView()
            ? [[
                'url'   => Control::getSearchURL(),
                'label' => __('Open the controls', 'grcmanager'),
                'icon'  => 'ti-checklist',
            ]]
            : [];
        [$title, $text, $actions] = match ($itemtype) {
            Risk::class => [
                __('No risk recorded yet', 'grcmanager'),
                __(
                    'Start from the typical risks: tick the ones that concern you, then assess them. '
                        . 'You can also write your own risk, or take over a spreadsheet.',
                    'grcmanager'
                ),
                Risk::canCreate() ? [
                    [
                        'url'   => RiskCatalog::getSearchURL(),
                        'label' => __('Choose typical risks', 'grcmanager'),
                        'icon'  => 'ti-books',
                    ],
                    ['url' => Risk::getFormURL(), 'label' => __('Create a risk', 'grcmanager'), 'icon' => 'ti-plus'],
                    [
                        'url'   => $front . 'riskimport.php',
                        'label' => __('Import a CSV file', 'grcmanager'),
                        'icon'  => 'ti-file-spreadsheet',
                    ],
                ] : [],
            ],
            RiskTreatmentAction::class => [
                __('No treatment action yet', 'grcmanager'),
                __(
                    'An action is added at the bottom of a risk, once its treatment is to reduce or to transfer it. '
                        . 'It then appears here with its due date.',
                    'grcmanager'
                ),
                Risk::canView() ? [[
                    'url'   => Risk::getSearchURL(),
                    'label' => __('Open the risk register', 'grcmanager'),
                    'icon'  => 'ti-shield-exclamation',
                ]] : [],
            ],
            Evidence::class => [
                __('No dated evidence yet', 'grcmanager'),
                __(
                    'Open a control, attach the document in its "Documents" tab, then give its end date in the '
                        . '"Evidence validities" tab. A supplier risk, an audit or a policy works the same way.',
                    'grcmanager'
                ),
                $controls,
            ],
            Audit::class => [
                __('No audit planned yet', 'grcmanager'),
                __('Plan the first one: a title, a date and an auditor are enough to start.', 'grcmanager'),
                Audit::canCreate() ? [
                    ['url' => Audit::getFormURL(), 'label' => __('Plan an audit', 'grcmanager'), 'icon' => 'ti-plus'],
                ] : [],
            ],
            Nonconformity::class => [
                __('No nonconformity recorded yet', 'grcmanager'),
                __(
                    'Record a gap found during an audit or in daily work, with a responsible person and a due date.',
                    'grcmanager'
                ),
                Nonconformity::canCreate() ? [[
                    'url'   => Nonconformity::getFormURL(),
                    'label' => __('Record a nonconformity', 'grcmanager'),
                    'icon'  => 'ti-plus',
                ]] : [],
            ],
            ControlTest::class => [
                __('No effectiveness test yet', 'grcmanager'),
                __(
                    'Open a control already in place, then its "Effectiveness tests" tab to record a first test.',
                    'grcmanager'
                ),
                $controls,
            ],
            default => ['', '', []],
        };

        return $title === '' ? [] : ['title' => $title, 'text' => $text, 'actions' => $actions];
    }
}
