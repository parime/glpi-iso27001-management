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

use Appliance;
use Change;
use CommonDBTM;
use CommonGLPI;
use DateTimeZone;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables as Tables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAssuranceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Availability;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCapacityRules as Capacity;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceHours;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use Html;
use Session;
use SoftwareLicense;
use Ticket;

/**
 * Issue #1900 : disponibilité et capacité d'un service (ISO/IEC 20000-1), en onglet de la fiche
 * Application de GLPI, qui est le service.
 *
 * Droits, vérifiés dans l'onglet et dans front/serviceassurance.form.php :
 * - référentiel ISO/IEC 20000-1 activé, lecture de la rubrique « Réglementations » ET application lisible
 *   (droit natif et entité) ;
 * - écrire : en plus, modifier cette rubrique et avoir accès à l'entité de l'application (une application
 *   héritée d'une entité parente se lit seulement) ; supprimer une ligne : droit de suppression.
 *
 * Aucune table n'est exposée par une classe CommonDBTM : ni l'API de GLPI ni une action massive n'écrit un
 * mois confirmé. Un ticket, un changement ou une licence liés ne sont nommés que s'ils sont lisibles.
 * Les écritures sont dans ServiceAssuranceActions, les synthèses dans ServiceAssuranceReport.
 *
 * @phpstan-import-type Interval from Availability
 * @phpstan-import-type Outage from Availability
 * @phpstan-import-type Figures from Availability
 */
class ServiceAssurance extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Tickets et changements proposés au plus, les plus récents d'abord. */
    private const MAX_CHOICES = 100;

    /** Mesures montrées au plus par ressource. */
    private const MAX_MEASURES = 12;

    public static function getTypeName($nb = 0)
    {
        return __('Availability and capacity', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-activity-heartbeat';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/serviceassurance.form.php';
    }

    public static function tabURL(int $appliancesId): string
    {
        return TabLink::forItem(Appliance::class, $appliancesId, self::class);
    }

    // ------------------------------------------------------------------ Droits.

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ISO20000);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled()
            && (bool) Session::haveRight(self::RIGHTNAME, READ)
            && (bool) Appliance::canView();
    }

    /** L'application chargée peut-elle être modifiée par cet écran, avec le droit $right ? */
    public static function canWrite(Appliance $service, int $right = UPDATE): bool
    {
        return self::canView()
            && (bool) Session::haveRight(self::RIGHTNAME, $right)
            && empty($service->fields['is_deleted'])
            && Session::haveAccessToEntity((int) $service->fields['entities_id']);
    }

    /** @param class-string<CommonDBTM> $itemtype */
    public static function readable(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if ($itemsId <= 0 || !(bool) $itemtype::canView()) {
            return null;
        }
        $item = new $itemtype();

        return $item->can($itemsId, READ) ? $item : null;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function monthInfos(): array
    {
        return [
            Availability::STATE_ON_TARGET => [
                'label' => __('Target met', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Availability::STATE_OFF_TARGET => [
                'label' => __('Target missed', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
            Availability::STATE_NO_TARGET => [
                'label' => __('Measured, no target', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
                'icon'  => 'ti-target-off',
            ],
            Availability::STATE_NO_SERVICE => [
                'label' => __('No service hours', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-calendar-off',
            ],
            Availability::STATE_RECONFIRM => [
                'label' => __('To confirm again', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-refresh-alert',
            ],
            Availability::STATE_UNKNOWN => [
                'label' => __('Unknown', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-help-circle',
            ],
            Availability::STATE_IN_PROGRESS => [
                'label' => __('Month in progress', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-loader',
            ],
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function capacityInfos(): array
    {
        return [
            Capacity::STATE_FULL => [
                'label' => __('Capacity reached', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-alert-octagon',
            ],
            Capacity::STATE_THRESHOLD => [
                'label' => __('Alert threshold reached', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-alert-triangle',
            ],
            Capacity::STATE_OUTDATED => [
                'label' => __('Last measure too old', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-clock-exclamation',
            ],
            Capacity::STATE_UNKNOWN => [
                'label' => __('Not measured', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-help-circle',
            ],
            Capacity::STATE_OK => [
                'label' => __('Sufficient', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            'people'   => __('People (support team, skills)', 'grcmanager'),
            'compute'  => __('Computing power and memory', 'grcmanager'),
            'storage'  => __('Storage', 'grcmanager'),
            'network'  => __('Network bandwidth', 'grcmanager'),
            'licenses' => __('Licenses', 'grcmanager'),
            'budget'   => __('Budget', 'grcmanager'),
            'other'    => __('Other resource', 'grcmanager'),
        ];
    }

    /** Taux en millièmes de %, affiché avec trois décimales. */
    public static function rateLabel(int $milli): string
    {
        return Html::formatNumber($milli / 1000, false, 3) . ' %';
    }

    public static function amountLabel(float $amount): string
    {
        $decimals = strlen(rtrim(substr(sprintf('%.3F', $amount), -3), '0'));

        return Html::formatNumber($amount, false, $decimals);
    }

    /** Durée en heures et minutes ; un arrêt est arrondi à la minute supérieure, jamais à zéro. */
    private static function duration(int $seconds, bool $roundUp = false): string
    {
        return BusinessProcessRecovery::formatMinutes(
            $roundUp ? (int) ceil($seconds / 60) : intdiv($seconds, 60)
        );
    }

    // ------------------------------------------------------------------ Lecture.

    public static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }

    /** @return array<string, mixed>|null */
    public static function getService(int $appliancesId): ?array
    {
        return self::rows(Tables::SERVICES, ['appliances_id' => $appliancesId])[0] ?? null;
    }

    /**
     * @param array<int|string, mixed> $where
     * @param list<string> $order
     * @return list<array<string, mixed>>
     */
    public static function rows(string $table, array $where, array $order = ['id ASC']): array
    {
        global $DB;

        return array_values(iterator_to_array(
            $DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => $order]),
            false
        ));
    }

    /**
     * Arrêt au format de calcul.
     *
     * @param array<string, mixed> $row
     * @return Outage
     */
    public static function outage(array $row): array
    {
        return [
            'start'   => (int) strtotime((string) $row['date_begin']),
            'end'     => empty($row['date_end']) ? null : (int) strtotime((string) $row['date_end']),
            'planned' => (bool) $row['is_planned'],
        ];
    }

    /**
     * Mois confirmé au format de calcul.
     *
     * @param array<string, mixed>|null $row
     * @return array{rate: int|null, target: int|null, stale: bool}|null
     */
    public static function measure(?array $row): ?array
    {
        return $row === null ? null : [
            'rate'   => Availability::parseRate($row['rate']),
            'target' => Availability::parseRate($row['target']),
            'stale'  => (bool) $row['is_stale'],
        ];
    }

    /**
     * Plages de service d'une période : en continu sans calendrier ; aucune si le calendrier a été supprimé
     * ou n'a pas de plage (le taux reste alors inconnu).
     *
     * @return list<Interval>
     */
    public static function windows(int $calendarsId, int $from, int $to): array
    {
        global $DB;

        if ($calendarsId === 0) {
            return ServiceHours::windows(null, [], $from, $to, self::zone());
        }
        $segments = array_map(static fn (array $row): array => [
            'day'   => (int) $row['day'],
            'begin' => (string) $row['begin'],
            'end'   => (string) $row['end'],
        ], self::rows('glpi_calendarsegments', ['calendars_id' => $calendarsId]));
        $closures = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_holidays.begin_date', 'glpi_holidays.end_date', 'glpi_holidays.is_perpetual',
                ],
                'FROM'       => 'glpi_calendars_holidays',
                'INNER JOIN' => [
                    'glpi_holidays' => [
                        'ON' => ['glpi_calendars_holidays' => 'holidays_id', 'glpi_holidays' => 'id'],
                    ],
                ],
                'WHERE'      => ['glpi_calendars_holidays.calendars_id' => $calendarsId],
            ]) as $row
        ) {
            if (!empty($row['begin_date']) && !empty($row['end_date'])) {
                $closures[] = [
                    'begin'     => (string) $row['begin_date'],
                    'end'       => (string) $row['end_date'],
                    'perpetual' => (bool) $row['is_perpetual'],
                ];
            }
        }

        return ServiceHours::windows($segments, $closures, $from, $to, self::zone());
    }

    /**
     * Calendriers utilisables pour l'application : ceux de son entité et des entités parentes.
     *
     * @return array<int, string>
     */
    public static function calendarChoices(Appliance $service): array
    {
        $choices = [];
        $where = getEntitiesRestrictCriteria('glpi_calendars', '', (int) $service->fields['entities_id'], true);
        foreach (self::rows('glpi_calendars', $where, ['name']) as $row) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    /**
     * Tickets d'incident ou changements liés à l'application que la personne peut lire.
     *
     * @param class-string<Ticket>|class-string<Change> $itemtype
     * @return array<int, string>
     */
    public static function linkedChoices(Appliance $service, string $itemtype): array
    {
        global $DB;

        $links = $itemtype === Ticket::class ? 'glpi_items_tickets' : 'glpi_changes_items';
        $table = $itemtype::getTable();
        $where = [
            $links . '.itemtype'   => Appliance::class,
            $links . '.items_id'   => (int) $service->getID(),
            $table . '.is_deleted' => 0,
        ];
        if ($itemtype === Ticket::class) {
            $where[$table . '.type'] = Ticket::INCIDENT_TYPE;
        }
        $choices = [];
        foreach (
            $DB->request([
                'SELECT'     => [$table . '.id'],
                'DISTINCT'   => true,
                'FROM'       => $table,
                'INNER JOIN' => [$links => ['ON' => [$links => $itemtype::getForeignKeyField(), $table => 'id']]],
                'WHERE'      => $where,
                'ORDER'      => $table . '.id DESC',
                'LIMIT'      => self::MAX_CHOICES,
            ]) as $row
        ) {
            $item = self::readable($itemtype, (int) $row['id']);
            if ($item !== null) {
                $choices[(int) $row['id']] = sprintf('#%d %s', (int) $row['id'], (string) $item->fields['name']);
            }
        }

        return $choices;
    }

    /** @return array<int, string> licences lisibles de l'entité de l'application, au nombre de postes limité */
    public static function licenseChoices(Appliance $service): array
    {
        $choices = [];
        $where = ['number' => ['>', 0], 'is_deleted' => 0, 'is_template' => 0]
            + getEntitiesRestrictCriteria('glpi_softwarelicenses', '', (int) $service->fields['entities_id'], true);
        $rows = (bool) SoftwareLicense::canView() ? self::rows('glpi_softwarelicenses', $where, ['name']) : [];
        foreach ($rows as $row) {
            if (self::readable(SoftwareLicense::class, (int) $row['id']) !== null) {
                $choices[(int) $row['id']] = sprintf('%s (%d)', (string) $row['name'], (int) $row['number']);
            }
        }

        return $choices;
    }

    /**
     * Objet lié pour l'affichage : nommé seulement s'il est lisible.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @return array{id: int, hidden: bool, name: string, url: string}
     */
    private static function link(string $itemtype, int $itemsId): array
    {
        $item = self::readable($itemtype, $itemsId);

        return [
            'id'     => $itemsId,
            'hidden' => $itemsId > 0 && $item === null,
            'name'   => $item !== null ? sprintf('#%d %s', $itemsId, (string) $item->fields['name']) : '',
            'url'    => $item !== null ? $itemtype::getFormURLWithID($itemsId) : '',
        ];
    }

    // ------------------------------------------------------------------ Onglet de l'application.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !self::isFrameworkEnabled() || !$item instanceof Appliance || $item->isNewItem()
            || $item->isTemplate() || !self::canView()
        ) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof Appliance || $item->isNewItem() || $item->isTemplate() || !self::canView()
            || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        PageHelp::show('serviceassurance');
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/service_assurance.html.twig', self::viewData($item));

        return true;
    }

    /** @return array<string, mixed> */
    public static function viewData(Appliance $service): array
    {
        $id = (int) $service->getID();
        $row = self::getService($id);
        $settings = Settings::load();
        $calendars = self::calendarChoices($service);
        $calendarsId = (int) ($row['calendars_id'] ?? 0);
        $canEdit = self::canWrite($service);
        $target = $row === null ? $settings['target'] : Availability::parseRate($row['target']);

        return [
            'appliances_id'   => $id,
            'action'          => self::getFormURL(),
            'followed'        => $row !== null,
            'service'         => $row,
            'target'          => $target === null ? '' : Availability::toDecimal($target),
            'target_label'    => $target === null ? '' : self::rateLabel($target),
            'calendars'       => $calendars,
            'calendars_id'    => $calendarsId,
            'calendar_hidden' => $calendarsId > 0 && !isset($calendars[$calendarsId]),
            'owner'           => (int) ($row['users_id'] ?? 0) > 0 ? (string) getUserName((int) $row['users_id']) : '',
            'review_months'   => (int) ($row['review_months'] ?? $settings['review_months']),
            'review'          => self::reviewView($row),
            'can_edit'        => $canEdit,
            'can_purge'       => self::canWrite($service, PURGE),
            'settings'        => $settings,
            'today'           => substr(self::now(), 0, 10),
            'months'          => $row === null ? [] : self::monthsView($id, $calendarsId, $settings['months']),
            'month_infos'     => self::monthInfos(),
            'outages'         => $row === null ? [] : self::outagesView($id),
            'tickets'         => $canEdit && $row !== null ? self::linkedChoices($service, Ticket::class) : [],
            'changes'         => $canEdit && $row !== null ? self::linkedChoices($service, Change::class) : [],
            'monitoring'      => self::monitoringView($service),
            'resources'       => $row === null ? [] : self::resourcesView($id, $settings),
            'capacity_infos'  => self::capacityInfos(),
            'kinds'           => self::kindLabels(),
            'licenses'        => $canEdit && $row !== null ? self::licenseChoices($service) : [],
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array{last: string, next: string, overdue: bool, author: string, comment: string}
     */
    private static function reviewView(?array $row): array
    {
        $last = (string) ($row['date_review'] ?? '');
        $next = $row === null ? null : Capacity::nextReview($last, (int) $row['review_months']);

        return [
            'last'    => $last,
            'next'    => (string) $next,
            'overdue' => $next !== null && $next < substr(self::now(), 0, 10),
            'author'  => (int) ($row['users_id_review'] ?? 0) > 0
                ? (string) getUserName((int) $row['users_id_review']) : '',
            'comment' => (string) ($row['review_comment'] ?? ''),
        ];
    }

    /**
     * Chiffres d'un mois recalculés sur le journal des arrêts, jusqu'à maintenant s'il est en cours.
     *
     * @param list<array<string, mixed>> $outages lignes du journal
     * @return Figures
     */
    public static function figures(int $calendarsId, array $outages, string $month): array
    {
        [$from, $to] = Availability::bounds($month, self::zone());
        $to = max($from, min($to, (int) strtotime(self::now())));

        return Availability::compute(
            self::windows($calendarsId, $from, $to),
            array_map(self::outage(...), $outages),
            $from,
            $to
        );
    }

    /**
     * Les derniers mois, du plus récent au plus ancien. Un mois confirmé montre ses chiffres figés ; les
     * autres, ce que donne le journal des arrêts, sans taux affirmé.
     *
     * @return list<array<string, mixed>>
     */
    private static function monthsView(int $id, int $calendarsId, int $count): array
    {
        $now = (int) strtotime(self::now());
        $confirmed = array_column(self::rows(Tables::MONTHS, ['appliances_id' => $id]), null, 'month');
        $outages = self::rows(Tables::OUTAGES, ['appliances_id' => $id]);
        $view = [];
        $values = [];
        foreach (Availability::lastMonths($count, $now, self::zone()) as $month) {
            $row = $confirmed[$month] ?? null;
            $measure = self::measure($row);
            $complete = Availability::isComplete($month, $now, self::zone());
            $common = [
                'month'    => $month,
                'label'    => substr($month, 5) . '/' . substr($month, 0, 4),
                'state'    => Availability::state($measure, $complete),
                'complete' => $complete,
                'author'   => $row === null ? '' : (string) getUserName((int) $row['users_id']),
                'date'     => (string) ($row['date_mod'] ?? ''),
            ];
            $frozen = $row !== null && $measure !== null && !$measure['stale'] && $complete;
            $values[] = $frozen ? $measure['rate'] : null;
            $view[] = $common + ($frozen
                ? self::frozenMonth($row, $measure)
                : self::liveMonth(self::figures($calendarsId, $outages, $month)));
        }
        foreach (Availability::trends($values) as $i => $trend) {
            $view[$i]['trend'] = $trend;
        }

        return $view;
    }

    /**
     * @param array<string, mixed> $row
     * @param array{rate: int|null, target: int|null, stale: bool} $measure
     * @return array<string, mixed>
     */
    private static function frozenMonth(array $row, array $measure): array
    {
        $entered = $row['source'] === Availability::SOURCE_ENTERED;
        $planned = (int) $row['planned_seconds'];
        $rate = $measure['rate'];
        $target = $measure['target'];

        return [
            'live'    => false,
            'entered' => $entered,
            'source'  => $entered ? (string) $row['comment'] : '',
            'at_most' => '',
            'rate'    => $rate === null ? '' : self::rateLabel($rate),
            'target'  => $target === null ? '' : self::rateLabel($target),
            'gap'     => $target === null || $rate === null || $rate >= $target ? '' : self::rateLabel($target - $rate),
        ] + self::durations((int) $row['service_seconds'] - $planned, $planned, (int) $row['down_seconds'], !$entered);
    }

    /**
     * Mois non confirmé : la panne connue borne le taux, elle ne le mesure pas.
     *
     * @param Figures $figures
     * @return array<string, mixed>
     */
    private static function liveMonth(array $figures): array
    {
        return [
            'live'    => true,
            'entered' => false,
            'source'  => '',
            'at_most' => $figures['down'] > 0 && $figures['rate'] !== null ? self::rateLabel($figures['rate']) : '',
            'rate'    => '',
            'target'  => '',
            'gap'     => '',
        ] + self::durations($figures['agreed'], $figures['planned'], $figures['down'], true);
    }

    /** @return array{agreed: string, planned: string, down: string} vides pour un taux relevé dans un outil */
    private static function durations(int $agreed, int $planned, int $down, bool $known): array
    {
        return [
            'agreed'  => $known ? self::duration($agreed) : '',
            'planned' => $known && $planned > 0 ? self::duration($planned, true) : '',
            'down'    => $known && $down > 0 ? self::duration($down, true) : '',
        ];
    }

    /** @return list<array<string, mixed>> arrêts, du plus récent au plus ancien */
    private static function outagesView(int $id): array
    {
        $now = (int) strtotime(self::now());
        $view = [];
        foreach (self::rows(Tables::OUTAGES, ['appliances_id' => $id], ['date_begin DESC', 'id DESC']) as $row) {
            $outage = self::outage($row);
            $view[] = [
                'id'       => (int) $row['id'],
                'begin'    => (string) $row['date_begin'],
                'end'      => (string) ($row['date_end'] ?? ''),
                'planned'  => $outage['planned'],
                'duration' => self::duration(max(0, ($outage['end'] ?? $now) - $outage['start']), true),
                'comment'  => (string) ($row['comment'] ?? ''),
                'ticket'   => self::link(Ticket::class, (int) $row['tickets_id']),
                'change'   => self::link(Change::class, (int) $row['changes_id']),
                'author'   => (string) getUserName((int) $row['users_id']),
            ];
        }

        return $view;
    }

    /**
     * Dernières lectures d'Uptime Kuma déjà enregistrées pour l'application : une aide à la saisie, jamais
     * reprise seule dans un taux mensuel (la période lue n'est pas un mois civil).
     *
     * @return list<array{name: string, rate: string, days: int, url: string}>
     */
    private static function monitoringView(Appliance $service): array
    {
        if (!UptimeKumaMonitoring::canView()) {
            return [];
        }
        $days = UptimeKumaConfig::settings()['period_days'];

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'rate' => $row['availability'] === null
                ? '' : Html::formatNumber((float) $row['availability'], false, 2) . ' %',
            'days' => $days,
            'url'  => UptimeKumaMonitoring::getSearchURL(),
        ], UptimeKumaMonitoring::monitorsOf($service));
    }

    /**
     * État d'une ressource du plan de capacité.
     *
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $measures de la plus récente à la plus ancienne
     * @param array<string, int|null> $settings
     * @return array{state: string, used: float|null, usage: float|null, forecast: array{status: string,
     *     date: string|null}, needs_action: bool}
     */
    public static function evaluate(array $row, array $measures, array $settings): array
    {
        $today = substr(self::now(), 0, 10);
        $capacity = (float) $row['capacity'];
        $used = $measures === [] ? null : (float) $measures[0]['used'];
        $state = Capacity::state(
            $used,
            $capacity,
            (int) $row['threshold'],
            $measures === [] ? null : (string) $measures[0]['date_measure'],
            $today,
            (int) $settings['measure_months']
        );
        $horizon = (int) $settings['horizon_months'];
        $forecast = Capacity::forecast(array_map(static fn (array $m): array => [
            'date' => (string) $m['date_measure'],
            'used' => (float) $m['used'],
        ], $measures), $capacity, $today);

        return [
            'state'        => $state,
            'used'         => $used,
            'usage'        => $used === null ? null : Capacity::usage($used, $capacity),
            'forecast'     => $forecast,
            'needs_action' => Capacity::needsAction($state, $forecast['date'], $today, $horizon),
        ];
    }

    /**
     * Mesures de ressources, de la plus récente à la plus ancienne.
     *
     * @param list<int> $capacityIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function measuresOf(array $capacityIds): array
    {
        $measures = [];
        if ($capacityIds !== []) {
            $rows = self::rows(Tables::MEASURES, [Tables::CAPACITY_FK => $capacityIds], ['date_measure DESC']);
            foreach ($rows as $row) {
                $measures[(int) $row[Tables::CAPACITY_FK]][] = $row;
            }
        }

        return $measures;
    }

    /**
     * @param array<string, int|null> $settings
     * @return list<array<string, mixed>>
     */
    private static function resourcesView(int $id, array $settings): array
    {
        $rows = self::rows(Tables::CAPACITIES, ['appliances_id' => $id], ['name', 'id']);
        $measures = self::measuresOf(array_map('intval', array_column($rows, 'id')));
        $view = [];
        foreach ($rows as $row) {
            $own = $measures[(int) $row['id']] ?? [];
            $evaluation = self::evaluate($row, $own, $settings);
            $view[] = $evaluation + [
                'id'             => (int) $row['id'],
                'name'           => (string) $row['name'],
                'kind'           => Capacity::kind($row['kind']),
                'unit'           => (string) $row['unit'],
                'capacity'       => (float) $row['capacity'],
                'capacity_label' => self::amountLabel((float) $row['capacity']),
                'used_label'     => $evaluation['used'] === null ? '' : self::amountLabel($evaluation['used']),
                'usage_label'    => $evaluation['usage'] === null
                    ? '' : Html::formatNumber($evaluation['usage'], false, 1) . ' %',
                'threshold'      => (int) $row['threshold'],
                'measured_on'    => (string) ($own[0]['date_measure'] ?? ''),
                'users_id'       => (int) $row['users_id'],
                'owner'          => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                'action_text'    => (string) ($row['action'] ?? ''),
                'action_date'    => (string) ($row['action_date'] ?? ''),
                'change'         => self::link(Change::class, (int) $row['changes_id']),
                'license'        => self::link(SoftwareLicense::class, (int) $row['softwarelicenses_id']),
                'measures'       => array_map(static fn (array $m): array => [
                    'id'        => (int) $m['id'],
                    'date'      => (string) $m['date_measure'],
                    'used'      => self::amountLabel((float) $m['used']),
                    'capacity'  => self::amountLabel((float) $m['capacity']),
                    'automatic' => (bool) $m['is_automatic'],
                ], array_slice($own, 0, self::MAX_MEASURES)),
            ];
        }

        return $view;
    }

    // ------------------------------------------------------------------ Purge.

    /**
     * Hooks::ITEM_PURGE (hook.php) : une application supprimée définitivement emporte son objectif, ses
     * arrêts, ses mois confirmés et son plan de capacité.
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Appliance || !$DB->tableExists(Tables::MEASURES)) {
            return;
        }
        $where = ['appliances_id' => (int) $item->getID()];
        $capacities = array_map('intval', array_column(self::rows(Tables::CAPACITIES, $where), 'id'));
        if ($capacities !== []) {
            $DB->delete(Tables::MEASURES, [Tables::CAPACITY_FK => $capacities]);
        }
        foreach ([Tables::CAPACITIES, Tables::MONTHS, Tables::OUTAGES, Tables::SERVICES] as $table) {
            $DB->delete($table, $where);
        }
    }
}
