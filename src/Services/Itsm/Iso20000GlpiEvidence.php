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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use AllAssets;
use Appliance;
use Change;
use CommonITILObject;
use CommonITILValidation;
use Computer;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use Glpi\Form\Form;
use GlpiPlugin\Grcmanager\ServiceAssurance;
use GlpiPlugin\Grcmanager\ServiceAssuranceReport;
use GlpiPlugin\Grcmanager\Services\Control\Iso20000CatalogDefaults;
use ITILCategory;
use Monitor;
use NetworkEquipment;
use Peripheral;
use Phone;
use Printer;
use Problem;
use Session;
use SLM;
use Ticket;

/**
 * Issue #1810 : preuves ISO/IEC 20000-1 (article 8) calculées sur les objets ITIL de GLPI, dans les
 * entités de la session : tickets et délais de résolution, problèmes, changements et leur
 * validation, niveaux de service, catalogue (catégories et formulaires), parc et applications.
 *
 * Lecture seule : rien n'est écrit dans GLPI. Un indicateur dont l'utilisateur ne peut pas lire les
 * objets n'est pas calculé (« accès non autorisé ») : pas de chiffre sur des données qu'il ne voit pas.
 * Chaque indicateur donne sa valeur, sa période et le lien vers la recherche GLPI correspondante,
 * qui applique elle-même les droits et les entités.
 *
 * Numéros des options de recherche : ceux de GLPI 11 et 12 (CommonITILObject::rawSearchOptions,
 * Ticket, Change, Problem, ITILCategory, Glpi\Form\Form, CommonITILValidation::rawSearchOptionsToAdd).
 */
final class Iso20000GlpiEvidence
{
    /** Indicateurs, dans l'ordre d'affichage (clés citées par Iso20000CatalogDefaults::requirements()). */
    public const INDICATORS = [
        'incidents', 'requests', 'problems', 'changes', 'releases', 'service_levels', 'catalogue', 'assets',
        'configuration', 'capacity', 'availability',
        'service_agreements', 'service_reviews', 'service_reports',
    ];

    private const OPT_STATUS = 12;
    private const OPT_TYPE = 14;
    private const OPT_DATE = 15;
    private const OPT_TTR_EXCEEDED = 82;
    private const OPT_GLOBAL_VALIDATION = 52;
    private const OPT_CATEGORY_HELPDESK = 3;
    private const OPT_FORM_ACTIVE = 3;

    /** Types d'actifs comptés pour la gestion des actifs (8.2.5). */
    private const ASSET_TYPES = [Computer::class, NetworkEquipment::class, Printer::class, Monitor::class,
        Peripheral::class, Phone::class];

    /**
     * Indicateurs de la période (en mois, voir Iso20000EvidenceRules::PERIODS).
     *
     * @return list<array{key: string, title: string, clauses: list<string>, allowed: bool,
     *     lines: list<array{label: string, value: string, level: string}>, links: list<array{label: string,
     *     url: string}>, note: string}>
     */
    public static function compute(int $months): array
    {
        $now = time();
        $since = Iso20000EvidenceRules::periodStart($months, $now);
        $relative = Iso20000EvidenceRules::relativeDate($months);
        $rows = [];
        foreach (self::INDICATORS as $key) {
            $row = match ($key) {
                'incidents'      => self::tickets(Ticket::INCIDENT_TYPE, $since, $relative, $now),
                'requests'       => self::tickets(Ticket::DEMAND_TYPE, $since, $relative, $now),
                'problems'       => self::problems($since, $relative),
                'changes'        => self::changes($since, $relative),
                'releases'       => self::releases($since, $relative),
                'service_levels' => self::serviceLevels($since),
                'catalogue'      => self::catalogue(),
                'assets'         => self::assets(),
                'capacity'       => self::capacity(),
                'availability'   => self::availability(),
                'service_agreements' => ServiceAgreementEvidence::agreements(),
                'service_reviews'    => ServiceAgreementEvidence::reviews($since),
                'service_reports'    => ServiceAgreementEvidence::reports($since),
                default          => self::configuration(),
            };
            $rows[] = $row + [
                'key'     => $key,
                'clauses' => Iso20000CatalogDefaults::requirementsForIndicator($key),
                'allowed' => true,
                'lines'   => [],
                'links'   => [],
                'note'    => '',
            ];
        }

        return $rows;
    }

    /**
     * Incidents (8.6.1) ou demandes (8.6.2) ouverts sur la période, et part dans le délai de
     * résolution parmi ceux qui ont une échéance.
     *
     * @return array<string, mixed>
     */
    private static function tickets(int $type, string $since, string $relative, int $now): array
    {
        $isIncident = $type === Ticket::INCIDENT_TYPE;
        $title = $isIncident
            ? __('Incident management', 'grcmanager')
            : __('Service request management', 'grcmanager');
        if (!(bool) Session::haveRight(Ticket::$rightname, Ticket::READALL)) {
            return ['title' => $title, 'allowed' => false];
        }
        $table = Ticket::getTable();
        $base = ['is_deleted' => 0, 'type' => $type] + getEntitiesRestrictCriteria($table);
        $opened = countElementsInTable($table, $base + ['date' => ['>=', $since]]);
        // Tickets de la période qui ont un délai de résolution ; en retard : résolus après l'échéance, ou
        // pas encore résolus et échéance passée (comme « Temps de résolution dépassé » de GLPI).
        $withDeadline = $base + ['date' => ['>=', $since], 'NOT' => ['time_to_resolve' => null]];
        $measured = countElementsInTable($table, $withDeadline);
        $deadline = new QueryExpression(self::quote($table . '.time_to_resolve'));
        $late = countElementsInTable($table, $withDeadline + [
            'OR' => [
                ['solvedate' => ['>', $deadline]],
                ['solvedate' => null, 'time_to_resolve' => ['<', date('Y-m-d H:i:s', $now)]],
            ],
        ]);
        $onTime = $measured - $late;
        $rate = Iso20000EvidenceRules::rate($onTime, $measured);
        $search = Ticket::getSearchURL();
        $period = [self::OPT_DATE, 'morethan', $relative];

        return [
            'title' => $title,
            'lines' => [
                self::line($isIncident
                    ? __('Incidents opened over the period', 'grcmanager')
                    : __('Requests opened over the period', 'grcmanager'), (string) $opened),
                self::rateLine(__('Within the time to resolve', 'grcmanager'), $onTime, $measured),
            ],
            'links' => [
                self::link(
                    $isIncident
                        ? __('Incidents of the period', 'grcmanager')
                        : __('Requests of the period', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl($search, [[self::OPT_TYPE, 'equals', $type], $period])
                ),
                self::link(
                    __('Time to resolve exceeded'),
                    Iso20000EvidenceRules::searchUrl(
                        $search,
                        [[self::OPT_TYPE, 'equals', $type], $period, [self::OPT_TTR_EXCEEDED, 'equals', 1]]
                    )
                ),
            ],
            'note'  => $rate === null
                ? __('No ticket of the period has a time to resolve: define SLAs to measure it.', 'grcmanager')
                : '',
        ];
    }

    /**
     * Problèmes (8.6.3) : ouverts sur la période, en cours, et part des problèmes en cours dont la
     * cause est décrite.
     *
     * @return array<string, mixed>
     */
    private static function problems(string $since, string $relative): array
    {
        $title = __('Problem management', 'grcmanager');
        if (!(bool) Session::haveRight(Problem::$rightname, Problem::READALL)) {
            return ['title' => $title, 'allowed' => false];
        }
        $table = Problem::getTable();
        $base = ['is_deleted' => 0] + getEntitiesRestrictCriteria($table);
        $opened = countElementsInTable($table, $base + ['date' => ['>=', $since]]);
        $open = $base + ['status' => Problem::getNotSolvedStatusArray()];
        $openCount = countElementsInTable($table, $open);
        $withCause = countElementsInTable($table, $open + ['AND' => self::filled('causecontent')]);
        $search = Problem::getSearchURL();

        return [
            'title' => $title,
            'lines' => [
                self::line(__('Problems opened over the period', 'grcmanager'), (string) $opened),
                self::line(__('Problems in progress', 'grcmanager'), (string) $openCount),
                self::rateLine(
                    __('Problems in progress with a documented cause', 'grcmanager'),
                    $withCause,
                    $openCount
                ),
            ],
            'links' => [
                self::link(
                    __('Problems of the period', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl($search, [[self::OPT_DATE, 'morethan', $relative]])
                ),
                self::link(
                    __('Problems in progress', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl($search, [[self::OPT_STATUS, 'equals', 'notold']])
                ),
            ],
        ];
    }

    /**
     * Changements (8.5.1) ouverts sur la période et part approuvée (validation globale acceptée).
     *
     * @return array<string, mixed>
     */
    private static function changes(string $since, string $relative): array
    {
        $title = __('Change management', 'grcmanager');
        if (!(bool) Session::haveRight(Change::$rightname, Change::READALL)) {
            return ['title' => $title, 'allowed' => false];
        }
        $table = Change::getTable();
        $period = ['is_deleted' => 0, 'date' => ['>=', $since]] + getEntitiesRestrictCriteria($table);
        $opened = countElementsInTable($table, $period);
        $approved = countElementsInTable($table, $period + ['global_validation' => CommonITILValidation::ACCEPTED]);
        $search = Change::getSearchURL();
        $periodCriterion = [self::OPT_DATE, 'morethan', $relative];

        return [
            'title' => $title,
            'lines' => [
                self::line(__('Changes opened over the period', 'grcmanager'), (string) $opened),
                self::rateLine(__('Approved changes', 'grcmanager'), $approved, $opened),
            ],
            'links' => [
                self::link(
                    __('Changes of the period', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl($search, [$periodCriterion])
                ),
                self::link(
                    __('Approved changes', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl(
                        $search,
                        [$periodCriterion, [self::OPT_GLOBAL_VALIDATION, 'equals', CommonITILValidation::ACCEPTED]]
                    )
                ),
            ],
        ];
    }

    /**
     * Mises en production (8.5.3) : GLPI n'a pas d'objet propre ; les changements de la période qui ont
     * un plan de déploiement et un plan de retour arrière en tiennent lieu.
     *
     * @return array<string, mixed>
     */
    private static function releases(string $since, string $relative): array
    {
        $title = __('Release and deployment management', 'grcmanager');
        if (!(bool) Session::haveRight(Change::$rightname, Change::READALL)) {
            return ['title' => $title, 'allowed' => false];
        }
        $table = Change::getTable();
        $period = ['is_deleted' => 0, 'date' => ['>=', $since]] + getEntitiesRestrictCriteria($table);
        $opened = countElementsInTable($table, $period);
        $planned = countElementsInTable($table, $period + [
            'AND' => array_merge(self::filled('rolloutplancontent'), self::filled('backoutplancontent')),
        ]);

        return [
            'title' => $title,
            'lines' => [
                self::rateLine(__('Changes with a deployment plan and a backup plan', 'grcmanager'), $planned, $opened),
            ],
            'links' => [
                self::link(
                    __('Changes of the period', 'grcmanager'),
                    Iso20000EvidenceRules::searchUrl(Change::getSearchURL(), [[self::OPT_DATE, 'morethan', $relative]])
                ),
            ],
            'note'  => __(
                'GLPI has no release object of its own: changes with a deployment plan and a backup plan stand '
                    . 'for releases.',
                'grcmanager'
            ),
        ];
    }

    /**
     * Niveaux de service (8.3.3) : SLA et OLA définis, et part des tickets de la période couverts par
     * un SLA de résolution.
     *
     * @return array<string, mixed>
     */
    private static function serviceLevels(string $since): array
    {
        $title = __('Service level management', 'grcmanager');
        if (!(bool) SLM::canView()) {
            return ['title' => $title, 'allowed' => false];
        }
        $slas = countElementsInTable('glpi_slas', getEntitiesRestrictCriteria('glpi_slas', '', '', true));
        $olas = countElementsInTable('glpi_olas', getEntitiesRestrictCriteria('glpi_olas', '', '', true));
        $lines = [
            self::line(__('SLAs defined', 'grcmanager'), (string) $slas),
            self::line(__('OLAs defined', 'grcmanager'), (string) $olas),
        ];
        if ((bool) Session::haveRight(Ticket::$rightname, Ticket::READALL)) {
            $table = Ticket::getTable();
            $base = ['is_deleted' => 0, 'date' => ['>=', $since]] + getEntitiesRestrictCriteria($table);
            $lines[] = self::rateLine(
                __('Tickets of the period with a resolution SLA', 'grcmanager'),
                countElementsInTable($table, $base + ['slas_id_ttr' => ['>', 0]]),
                countElementsInTable($table, $base)
            );
        }

        return [
            'title' => $title,
            'lines' => $lines,
            'links' => [self::link(SLM::getTypeName(Session::getPluralNumber()), SLM::getSearchURL())],
            'note'  => $slas === 0
                ? __(
                    'No SLA is defined: agree the service levels with the customers, then record them in GLPI.',
                    'grcmanager'
                )
                : '',
        ];
    }

    /**
     * Catalogue de services (8.2.4) : catégories visibles dans l'interface simplifiée et formulaires
     * actifs.
     *
     * @return array<string, mixed>
     */
    private static function catalogue(): array
    {
        $title = __('Service catalogue management', 'grcmanager');
        $lines = [];
        $links = [];
        if ((bool) ITILCategory::canView()) {
            $table = ITILCategory::getTable();
            $lines[] = self::line(
                __('Categories visible in the simplified interface', 'grcmanager'),
                (string) countElementsInTable(
                    $table,
                    ['is_helpdeskvisible' => 1] + getEntitiesRestrictCriteria($table, '', '', true)
                )
            );
            $links[] = self::link(
                ITILCategory::getTypeName(Session::getPluralNumber()),
                Iso20000EvidenceRules::searchUrl(
                    ITILCategory::getSearchURL(),
                    [[self::OPT_CATEGORY_HELPDESK, 'equals', 1]]
                )
            );
        }
        if (class_exists(Form::class) && (bool) Form::canView()) {
            $table = Form::getTable();
            $lines[] = self::line(
                __('Active forms', 'grcmanager'),
                (string) countElementsInTable(
                    $table,
                    ['is_active' => 1, 'is_deleted' => 0] + getEntitiesRestrictCriteria($table, '', '', true)
                )
            );
            $links[] = self::link(
                Form::getTypeName(Session::getPluralNumber()),
                Iso20000EvidenceRules::searchUrl(Form::getSearchURL(), [[self::OPT_FORM_ACTIVE, 'equals', 1]])
            );
        }

        return ['title' => $title, 'allowed' => $lines !== [], 'lines' => $lines, 'links' => $links];
    }

    /**
     * Actifs (8.2.5) : matériels du parc (hors corbeille et gabarits), par type lisible.
     *
     * @return array<string, mixed>
     */
    private static function assets(): array
    {
        $title = __('Asset management', 'grcmanager');
        $lines = [];
        $total = 0;
        foreach (self::ASSET_TYPES as $itemtype) {
            if (!(bool) $itemtype::canView()) {
                continue;
            }
            $table = $itemtype::getTable();
            $count = countElementsInTable(
                $table,
                ['is_deleted' => 0, 'is_template' => 0] + getEntitiesRestrictCriteria($table, '', '', true)
            );
            $total += $count;
            $lines[] = self::line($itemtype::getTypeName(Session::getPluralNumber()), (string) $count);
        }
        if ($lines === []) {
            return ['title' => $title, 'allowed' => false];
        }
        array_unshift($lines, self::line(__('Assets in the inventory', 'grcmanager'), (string) $total));

        return [
            'title' => $title,
            'lines' => $lines,
            'links' => [self::link(AllAssets::getTypeName(Session::getPluralNumber()), AllAssets::getSearchURL())],
        ];
    }

    /**
     * Configuration (8.2.6) : applications et services (objets Application de GLPI) et part de ceux qui
     * sont reliés à au moins un élément du parc.
     *
     * @return array<string, mixed>
     */
    private static function configuration(): array
    {
        $title = __('Configuration management', 'grcmanager');
        if (!(bool) Appliance::canView()) {
            return ['title' => $title, 'allowed' => false];
        }
        $table = Appliance::getTable();
        $base = ['is_deleted' => 0] + getEntitiesRestrictCriteria($table, '', '', true);
        $count = countElementsInTable($table, $base);
        $linked = countElementsInTable($table, $base + [
            'id' => new QuerySubQuery(['SELECT' => 'appliances_id', 'FROM' => 'glpi_appliances_items']),
        ]);

        return [
            'title' => $title,
            'lines' => [
                self::line(Appliance::getTypeName(Session::getPluralNumber()), (string) $count),
                self::rateLine(__('Linked to at least one asset', 'grcmanager'), $linked, $count),
            ],
            'links' => [self::link(Appliance::getTypeName(Session::getPluralNumber()), Appliance::getSearchURL())],
        ];
    }

    /**
     * Conditions « champ texte renseigné » (ni NULL ni vide), à placer sous une clé AND.
     *
     * @return list<array<string, mixed>>
     */
    private static function filled(string $field): array
    {
        return [['NOT' => [$field => null]], [$field => ['<>', '']]];
    }

    /**
     * Disponibilité (8.7.1) des services suivis, au dernier mois terminé (issue #1900). Un mois que personne
     * n'a confirmé est compté à part, jamais comme atteint.
     *
     * @return array<string, mixed>
     */
    private static function availability(): array
    {
        $title = __('Service availability management', 'grcmanager');
        if (!ServiceAssurance::canView()) {
            return ['title' => $title, 'allowed' => false];
        }
        $totals = ServiceAssuranceReport::totals();
        $judged = $totals['on_target'] + $totals['off_target'];

        return [
            'title' => $title,
            'lines' => [
                self::line(__('Services followed', 'grcmanager'), (string) $totals['total']),
                self::rateLine(
                    __('Services that met their target last month', 'grcmanager'),
                    $totals['on_target'],
                    $judged
                ),
                self::alertLine(__('Services with an unknown last month', 'grcmanager'), $totals['unknown'], 'warning'),
            ],
            'links' => [self::link(Appliance::getTypeName(Session::getPluralNumber()), Appliance::getSearchURL())],
            'note'  => $totals['total'] === 0 ? self::noService() : '',
        ];
    }

    /**
     * Capacité (8.4.3) : ressources des plans des services suivis (issue #1900).
     *
     * @return array<string, mixed>
     */
    private static function capacity(): array
    {
        $title = __('Capacity management', 'grcmanager');
        if (!ServiceAssurance::canView()) {
            return ['title' => $title, 'allowed' => false];
        }
        $totals = ServiceAssuranceReport::totals();

        return [
            'title' => $title,
            'lines' => [
                self::line(__('Resources in the capacity plans', 'grcmanager'), (string) $totals['resources']),
                self::alertLine(__('Resources close to saturation', 'grcmanager'), $totals['to_plan'], 'danger'),
                self::alertLine(
                    __('Resources without a recent measure', 'grcmanager'),
                    $totals['unmeasured'],
                    'warning'
                ),
                self::alertLine(__('Capacity plans to review', 'grcmanager'), $totals['reviews_due'], 'warning'),
            ],
            'links' => [self::link(Appliance::getTypeName(Session::getPluralNumber()), Appliance::getSearchURL())],
            'note'  => $totals['total'] === 0 ? self::noService() : '',
        ];
    }

    private static function noService(): string
    {
        return __('No service is followed yet: open an appliance and set its availability target.', 'grcmanager');
    }

    /** @return array{label: string, value: string, level: string} */
    private static function line(string $label, string $value): array
    {
        return ['label' => $label, 'value' => $value, 'level' => ''];
    }

    /**
     * Compte signalé en couleur dès qu'il n'est pas nul.
     *
     * @return array{label: string, value: string, level: string}
     */
    private static function alertLine(string $label, int $count, string $level): array
    {
        return ['level' => $count > 0 ? $level : ''] + self::line($label, (string) $count);
    }

    /** @return array{label: string, value: string, level: string} */
    private static function rateLine(string $label, int $part, int $total): array
    {
        $rate = Iso20000EvidenceRules::rate($part, $total);

        return [
            'label' => $label,
            'value' => $rate === null
                ? __('Not measurable', 'grcmanager')
                : sprintf('%d %% (%d / %d)', $rate, $part, $total),
            'level' => Iso20000EvidenceRules::level($rate),
        ];
    }

    /** @return array{label: string, url: string} */
    private static function link(string $label, string $url): array
    {
        return ['label' => $label, 'url' => $url];
    }

    private static function quote(string $name): string
    {
        global $DB;

        return $DB::quoteName($name);
    }
}
