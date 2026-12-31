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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\ServiceStatusBase;
use GlpiPlugin\Grcmanager\Config\Block\ServiceStatusBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ServiceStatusTables as Tables;
use GlpiPlugin\Grcmanager\Install\UptimeKumaTables;
use GlpiPlugin\Grcmanager\Install\ZabbixTables;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use Html;
use PluginGrcmanagerSecurityIncident;
use Problem;
use Session;

/**
 * Issue #862 : état des services (« météo des services ») pendant une panne, désactivé par défaut.
 *
 * - Exploitation : Assistance > Crise et continuité, onglet « État des services »
 *   (front/servicestatus.php) : état de chaque service affiché (Opérationnel, Perturbé, Panne,
 *   Maintenance), message court, Problème GLPI et incident de sécurité liés, historique. Quand le
 *   Problème lié est résolu, la page propose de repasser le service en Opérationnel ; la
 *   disponibilité mesurée (Uptime Kuma #842, Zabbix #836) suggère un état.
 * - Lot 3 : si le réglage « retour automatique » est activé (désactivé par défaut), la résolution
 *   du Problème lié repasse seule le service en Opérationnel (hook item_update de Problem), avec
 *   une ligne d'historique marquée automatique, et les abonnés (#1398) sont prévenus par la même
 *   notification GLPI. Lier un Problème déjà résolu à un service en panne a le même effet. Rien n'est
 *   envoyé hors de GLPI.
 * - Le message de retour au vert est réglable ; chaque changement d'état est au journal d'audit chaîné.
 * - Réglages : configuration du plugin, onglet Risques et incidents (ServiceStatusBlock) :
 *   activation et services affichés (processus métier de la BIA).
 * - Interface simplifiée : bandeau sur l'accueil (hook display_central) quand un service de
 *   l'entité de l'utilisateur n'est pas opérationnel, pour éviter des tickets identiques.
 *
 * Un service sans ligne est opérationnel : une page ouverte en lecture n'écrit rien.
 */
class ServiceStatus extends ServiceStatusBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'service_status_enabled';
    public const PROCESSES_KEY = 'service_status_processes';
    public const AUTO_KEY = 'service_status_auto_operational';
    public const BACK_MESSAGE_KEY = 'service_status_back_message';

    /** Action du journal d'audit chaîné : changement d'état, manuel ou automatique. */
    public const AUDIT_ACTION = 'service_status';

    /** Changements montrés dans l'historique de chaque service. */
    public const HISTORY_ROWS = 10;

    public static function getTypeName($nb = 0)
    {
        return __('Service status', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-traffic-lights';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/servicestatus.php';
    }

    /** Pas de fiche : tout se fait depuis la page de la rubrique. */
    public static function getFormURL($full = true)
    {
        return self::getSearchURL($full);
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canManage(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /**
     * Onglet de « Assistance > Crise et continuité », seulement quand la fonction est activée.
     *
     * @return array<string, string>|false
     */
    public static function getMenuContent()
    {
        if (!self::isEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------
    // Réglages
    // ------------------------------------------------------------------

    public static function isEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    /**
     * @return array{enabled: bool, processes: list<int>, auto: bool, back_message: string}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(
            self::CONFIG_CONTEXT,
            [self::ENABLED_KEY, self::PROCESSES_KEY, self::AUTO_KEY, self::BACK_MESSAGE_KEY]
        );

        return [
            'enabled'   => ($values[self::ENABLED_KEY] ?? '0') === '1',
            'processes' => Rules::parseIds($values[self::PROCESSES_KEY] ?? '[]'),
            'auto'      => ($values[self::AUTO_KEY] ?? '0') === '1',
            // Jamais enregistré : message livré. Enregistré vide : aucun message.
            'back_message' => Rules::normalizeMessage(
                $values[self::BACK_MESSAGE_KEY] ?? __('Service restored', 'grcmanager')
            ),
        ];
    }

    /**
     * Enregistre les réglages. Les services choisis hors des entités de la session (invisibles dans
     * la liste) sont gardés : un administrateur d'une entité n'efface pas le choix d'une autre.
     *
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): void
    {
        $previous = self::settings()['processes'];
        $visible = array_column(self::visibleProcesses($previous), 'id');
        $kept = array_values(array_diff($previous, $visible));
        $chosen = array_column(self::visibleProcesses(Rules::parseIds($input['processes'] ?? [])), 'id');
        $settings = [
            self::ENABLED_KEY   => empty($input['enabled']) ? '0' : '1',
            self::PROCESSES_KEY => Rules::encodeIds(array_merge($kept, $chosen)),
            // Issue #1398 : abonnements aux services (désactivés par défaut).
            ServiceStatusSubscription::ENABLED_KEY => empty($input['subscriptions']) ? '0' : '1',
            // Lot 3 : retour automatique en Opérationnel à la résolution du Problème (désactivé par défaut).
            self::AUTO_KEY                         => empty($input['auto_operational']) ? '0' : '1',
        ];
        if (isset($input['back_message'])) {
            $settings[self::BACK_MESSAGE_KEY] = Rules::normalizeMessage($input['back_message']);
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, $settings);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $settings]);
    }

    /**
     * Données du bloc de réglages : liste des processus métier (choix multiple, entités de la session).
     *
     * @return array<string, mixed>
     */
    public static function settingsData(): array
    {
        $settings = self::settings();

        return [
            'enabled'            => $settings['enabled'],
            'subscriptions'      => ServiceStatusSubscription::isSettingEnabled(),
            'auto'               => $settings['auto'],
            'back_message'       => $settings['back_message'],
            'message_max'        => Rules::MESSAGE_MAX,
            'count'              => count($settings['processes']),
            'processes_dropdown' => BusinessProcess::dropdown([
                'name'     => 'processes[]',
                'multiple' => true,
                // GLPI 11 lit la sélection multiple dans « value », pas dans « values ».
                'value'    => $settings['processes'],
                'values'   => $settings['processes'],
                'entity'   => $_SESSION['glpiactiveentities'] ?? [],
                'display'  => false,
                'width'    => '100%',
                'rand'     => 862,
            ]),
        ];
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Processus métier parmi $ids, visibles dans les entités de la session, triés par nom.
     *
     * @param list<int> $ids
     * @return list<array{id: int, name: string, entities_id: int, is_recursive: int}>
     */
    public static function visibleProcesses(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $table = BusinessProcess::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'entities_id', 'is_recursive'],
                'FROM'   => $table,
                'WHERE'  => ['id' => $ids] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $rows[] = [
                'id'           => (int) $row['id'],
                'name'         => (string) $row['name'],
                'entities_id'  => (int) $row['entities_id'],
                'is_recursive' => (int) $row['is_recursive'],
            ];
        }

        return $rows;
    }

    /**
     * Lignes d'état des processus $ids, indexées par processus.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    private static function statusRows(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $rows = [];
        foreach ($DB->request(['FROM' => Tables::STATUSES, 'WHERE' => [Tables::PROCESS_FK => $ids]]) as $row) {
            $rows[(int) $row[Tables::PROCESS_FK]] = $row;
        }

        return $rows;
    }

    /**
     * État courant (normalisé) et message des processus $ids qui ont une ligne ; les autres sont
     * opérationnels. Lecture seule.
     *
     * @param list<int> $ids
     * @return array<int, array{status: string, message: string}>
     */
    public static function currentStates(array $ids): array
    {
        $out = [];
        foreach (self::statusRows($ids) as $processId => $row) {
            $out[$processId] = [
                'status'  => Rules::normalizeStatus((string) $row['status']),
                'message' => (string) $row['message'],
            ];
        }

        return $out;
    }

    /**
     * Libellé, couleur de badge et icône de chaque état.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function statusInfos(): array
    {
        return [
            Rules::OPERATIONAL => [
                'label' => __('Operational', 'grcmanager'),
                'color' => 'success',
                'icon'  => 'ti ti-circle-check',
            ],
            Rules::DEGRADED    => [
                'label' => __('Degraded', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-alert-triangle',
            ],
            Rules::OUTAGE      => [
                'label' => __('Outage', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-circle-x',
            ],
            Rules::MAINTENANCE => [
                'label' => __('Maintenance', 'grcmanager'),
                'color' => 'info',
                'icon'  => 'ti ti-tool',
            ],
        ];
    }

    /**
     * Données de la page d'exploitation : services affichés visibles dans les entités de la session,
     * avec leur état, le Problème et l'incident liés, la suggestion de la disponibilité mesurée et
     * l'historique. Lecture seule : aucune ligne n'est créée.
     *
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $settings = self::settings();
        $processes = self::visibleProcesses($settings['processes']);
        $ids = array_column($processes, 'id');
        $rows = self::statusRows($ids);
        $monitors = self::monitorStatuses($ids);
        $zabbix = self::zabbixAvailability($ids);
        $canManage = self::canManage();
        $infos = self::statusInfos();
        // Issue #1398 : abonnés de chaque service, abonnement de la personne connectée.
        $subscriptions = ServiceStatusSubscription::isEnabled();
        $subscribers = $subscriptions ? ServiceStatusSubscription::subscribersOf($ids) : [];
        $mine = $subscriptions
            ? ServiceStatusSubscription::subscribedAmong((int) Session::getLoginUserID(), $ids) : [];

        $services = [];
        foreach ($processes as $process) {
            $row = $rows[$process['id']] ?? null;
            $status = Rules::normalizeStatus($row['status'] ?? Rules::OPERATIONAL);
            $problemsId = (int) ($row['problems_id'] ?? 0);
            $problem = self::problemInfo($problemsId);
            $incident = self::incidentInfo((int) ($row['plugin_grcmanager_securityincidents_id'] ?? 0));
            $suggested = Rules::suggestFromMonitors($monitors[$process['id']] ?? []);
            $history = $row !== null ? self::history((int) $row['id']) : [];
            $service = [
                'id'               => $process['id'],
                'name'             => $process['name'],
                'process_url'      => BusinessProcess::getFormURLWithID($process['id']),
                'entity'           => self::entityName($process['entities_id']),
                'status'           => $status,
                'info'             => $infos[$status],
                'message'          => (string) ($row['message'] ?? ''),
                'date_status'      => $row !== null && !empty($row['date_status'])
                    ? Html::convDateTime((string) $row['date_status']) : '',
                'author'           => $row !== null && (int) $row['users_id'] > 0
                    ? getUserName((int) $row['users_id']) : '',
                'problem'          => $problem,
                'incident'         => $incident,
                'propose_back'     => Rules::proposeBackToOperational(
                    $status,
                    $problemsId,
                    $problem === null ? null : $problem['status']
                ),
                'suggested'        => Rules::suggestionDiffers($suggested, $status) ? $suggested : null,
                'suggested_info'   => $suggested !== null ? $infos[$suggested] : null,
                'monitor_count'    => count($monitors[$process['id']] ?? []),
                'zabbix'           => $zabbix[$process['id']] ?? null,
                'history'          => $history,
                'automatic'        => $history !== [] && $history[0]['automatic'],
                'rank'             => Rules::rank($status),
                'subscriber_count' => count($subscribers[$process['id']] ?? []),
                'subscribed'       => in_array($process['id'], $mine, true),
            ];
            if ($canManage && $subscriptions) {
                $service['subscribers'] = array_map(
                    static fn (int $usersId): string => (string) getUserName($usersId),
                    $subscribers[$process['id']] ?? []
                );
            }
            if ($canManage) {
                $service['problem_dropdown'] = Problem::dropdown([
                    'name'    => 'problems_id',
                    'value'   => $problemsId,
                    'entity'  => $process['entities_id'],
                    'entity_sons' => (bool) $process['is_recursive'],
                    'display' => false,
                    'width'   => '100%',
                    'rand'    => 'p' . $process['id'],
                ]);
                $service['incident_dropdown'] = PluginGrcmanagerSecurityIncident::canView()
                    ? PluginGrcmanagerSecurityIncident::dropdown([
                        'name'        => 'plugin_grcmanager_securityincidents_id',
                        'value'       => (int) ($row['plugin_grcmanager_securityincidents_id'] ?? 0),
                        'entity'      => $process['entities_id'],
                        'entity_sons' => (bool) $process['is_recursive'],
                        'display'     => false,
                        'width'       => '100%',
                        'rand'        => 'i' . $process['id'],
                    ])
                    : '';
            }
            $services[] = $service;
        }
        usort($services, static fn (array $a, array $b): int => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);

        $disrupted = count(array_filter($services, static fn (array $s): bool => Rules::isDisrupted($s['status'])));

        return [
            'enabled'       => $settings['enabled'],
            'services'      => $services,
            'disrupted'     => $disrupted,
            'statuses'      => $infos,
            'can_manage'    => $canManage,
            'settings_url'  => ConfigTabs::anchorUrl(ServiceStatusBlock::ANCHOR),
            'can_config'    => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
            'page_url'      => self::getSearchURL(),
            'subscriptions' => $subscriptions,
            'subscribe_url' => ServiceStatusSubscription::getPageURL(),
            'auto'          => $settings['auto'],
            'back_message'  => $settings['back_message'],
        ];
    }

    /**
     * @return array{id: int, name: string, url: string, status: int, status_label: string, resolved: bool}|null
     */
    private static function problemInfo(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $problem = new Problem();
        if (!$problem->getFromDB($id) || !$problem->can($problem->getID(), READ)) {
            return null;
        }
        $status = (int) $problem->fields['status'];

        return [
            'id'           => $id,
            'name'         => (string) $problem->fields['name'],
            'url'          => Problem::getFormURLWithID($id),
            'status'       => $status,
            'status_label' => (string) Problem::getStatus($status),
            'resolved'     => Rules::isProblemResolved($status),
        ];
    }

    /**
     * @return array{id: int, name: string, url: string}|null
     */
    private static function incidentInfo(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $incident = new PluginGrcmanagerSecurityIncident();
        if (!$incident->getFromDB($id) || !$incident->can($incident->getID(), READ)) {
            return null;
        }

        return [
            'id'   => $id,
            'name' => (string) $incident->fields['name'],
            'url'  => PluginGrcmanagerSecurityIncident::getFormURLWithID($id),
        ];
    }

    private static function entityName(int $id): string
    {
        return (string) \Dropdown::getDropdownName('glpi_entities', $id);
    }

    /**
     * États des sondes Uptime Kuma liées à chaque processus (#842), par processus.
     *
     * @param list<int> $ids
     * @return array<int, list<int>>
     */
    private static function monitorStatuses(array $ids): array
    {
        global $DB;

        if (
            $ids === []
            || !$DB->tableExists(UptimeKumaTables::LINKS)
            || !$DB->tableExists(UptimeKumaTables::MONITORS)
        ) {
            return [];
        }
        $links = [];
        foreach (
            $DB->request([
                'SELECT' => ['entities_id', 'monitor_key', Tables::PROCESS_FK],
                'FROM'   => UptimeKumaTables::LINKS,
                'WHERE'  => [Tables::PROCESS_FK => $ids],
            ]) as $link
        ) {
            $links[(int) $link['entities_id'] . '|' . $link['monitor_key']] = (int) $link[Tables::PROCESS_FK];
        }
        if ($links === []) {
            return [];
        }
        $keys = array_values(array_unique(array_map(
            static fn (string $key): string => substr($key, (int) strpos($key, '|') + 1),
            array_keys($links)
        )));
        $statuses = [];
        foreach (
            $DB->request([
                'SELECT' => ['entities_id', 'monitor_key', 'status'],
                'FROM'   => UptimeKumaTables::MONITORS,
                'WHERE'  => ['monitor_key' => $keys],
            ]) as $monitor
        ) {
            $process = $links[(int) $monitor['entities_id'] . '|' . $monitor['monitor_key']] ?? 0;
            if ($process > 0) {
                $statuses[$process][] = (int) $monitor['status'];
            }
        }

        return $statuses;
    }

    /**
     * Disponibilité mesurée par Zabbix (#836) des services liés à chaque processus : la plus basse.
     *
     * @param list<int> $ids
     * @return array<int, array{sli: string, slo: string, below: bool}>
     */
    private static function zabbixAvailability(array $ids): array
    {
        global $DB;

        if ($ids === [] || !$DB->tableExists(ZabbixTables::SERVICES)) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'SELECT' => [Tables::PROCESS_FK, 'sli', 'slo'],
                'FROM'   => ZabbixTables::SERVICES,
                'WHERE'  => [Tables::PROCESS_FK => $ids, 'NOT' => ['sli' => null]],
            ]) as $service
        ) {
            $process = (int) $service[Tables::PROCESS_FK];
            $sli = (float) $service['sli'];
            if (isset($out[$process]) && (float) $out[$process]['sli'] <= $sli) {
                continue;
            }
            $slo = $service['slo'] === null ? null : (float) $service['slo'];
            $out[$process] = [
                'sli'   => number_format($sli, 2),
                'slo'   => $slo === null ? '' : number_format($slo, 2),
                'below' => $slo !== null && $sli < $slo,
            ];
        }

        return $out;
    }

    /**
     * Derniers changements d'état d'un service.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $statusId): array
    {
        global $DB;

        $infos = self::statusInfos();
        $out = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::HISTORY,
                'WHERE' => [Tables::STATUS_FK => $statusId],
                'ORDER' => ['date_change DESC', 'id DESC'],
                'LIMIT' => self::HISTORY_ROWS,
            ]) as $row
        ) {
            $before = $row['status_before'] === '' ? null : Rules::normalizeStatus($row['status_before']);
            $after = Rules::normalizeStatus($row['status']);
            $out[] = [
                'date'        => Html::convDateTime((string) $row['date_change']),
                'before_info' => $before === null ? null : $infos[$before],
                'info'        => $infos[$after],
                'message'     => (string) $row['message'],
                'problems_id' => (int) $row['problems_id'],
                'author'      => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                // Lot 3 : retour automatique à la résolution du Problème lié.
                'automatic'   => (int) ($row['is_automatic'] ?? 0) === 1,
            ];
        }

        return $out;
    }

    /**
     * Carte de la page d'accueil « Crise et continuité » (groupe « Communiquer ») : nombre de services
     * affichés et services non opérationnels. Absente quand la fonction est désactivée.
     *
     * @return array<string, mixed>|null
     */
    public static function hubCard(): ?array
    {
        if (!self::isEnabled() || !self::canView()) {
            return null;
        }
        $ids = array_column(self::visibleProcesses(self::settings()['processes']), 'id');
        $disrupted = count(array_filter(
            self::statusRows($ids),
            static fn (array $row): bool => Rules::isDisrupted((string) $row['status'])
        ));
        $todo = [];
        if ($disrupted > 0) {
            $todo[] = [
                'class' => 'bg-red-subtle text-red-emphasis',
                'icon'  => 'ti ti-alert-octagon',
                'label' => sprintf(
                    _n('%d service not operational', '%d services not operational', $disrupted, 'grcmanager'),
                    $disrupted
                ),
            ];
        }

        return [
            'title'       => self::getTypeName(),
            'description' => __(
                'The state of the services shown to the users during an outage, with the linked problem.',
                'grcmanager'
            ),
            'icon'        => self::getIcon(),
            'url'         => self::getSearchURL(),
            'count'       => count($ids),
            'todo'        => $todo,
        ];
    }

    // ------------------------------------------------------------------
    // Changement d'état
    // ------------------------------------------------------------------

    /**
     * Change l'état d'un service affiché (droit de modifier la continuité, entité du processus).
     * Seuls un Problème et un incident lisibles sont liés. L'historique garde chaque changement
     * d'état ou de message. Lier un Problème déjà résolu à un service en panne le repasse en
     * Opérationnel si le retour automatique est activé.
     *
     * @param array<string, mixed> $input
     */
    public static function changeStatus(int $processId, array $input): bool
    {
        if (!self::isEnabled() || !self::canManage() || !in_array($processId, self::settings()['processes'], true)) {
            return false;
        }
        $process = new BusinessProcess();
        if (!$process->getFromDB($processId) || !$process->can($process->getID(), READ)) {
            return false;
        }

        $status = Rules::normalizeStatus($input['status'] ?? '');
        $message = Rules::normalizeMessage($input['message'] ?? '');
        $problemsId = (int) ($input['problems_id'] ?? 0);
        if ($problemsId > 0 && self::problemInfo($problemsId) === null) {
            $problemsId = 0;
        }
        $incidentId = (int) ($input['plugin_grcmanager_securityincidents_id'] ?? 0);
        if ($incidentId > 0 && self::incidentInfo($incidentId) === null) {
            $incidentId = 0;
        }

        $values = [
            'entities_id'                            => (int) $process->fields['entities_id'],
            'is_recursive'                           => (int) $process->fields['is_recursive'],
            'status'                                 => $status,
            'message'                                => $message,
            'problems_id'                            => $problemsId,
            'plugin_grcmanager_securityincidents_id' => $incidentId,
        ];
        $item = new self();
        $before = '';
        $linkedBefore = 0;
        if ($item->getFromDBByCrit([Tables::PROCESS_FK => $processId])) {
            if (!$item->can($item->getID(), UPDATE)) {
                return false;
            }
            $before = (string) $item->fields['status'];
            $linkedBefore = (int) $item->fields['problems_id'];
            $message = self::messageFor($item, $status, $message);
            $values['message'] = $message;
            $changed = $before !== $status || (string) $item->fields['message'] !== $message;
            if ($changed) {
                $values['users_id'] = Session::getLoginUserID();
                $values['date_status'] = $_SESSION['glpi_currenttime'];
            }
            if (!$item->update(['id' => $item->getID()] + $values)) {
                return false;
            }
        } else {
            $changed = true;
            $values += [
                Tables::PROCESS_FK => $processId,
                'users_id'         => Session::getLoginUserID(),
                'date_status'      => $_SESSION['glpi_currenttime'],
            ];
            if (!$item->can(-1, CREATE, $values) || !$item->add($values)) {
                return false;
            }
        }

        if ($changed) {
            self::recordChange($item, $before, false);
        }
        $problem = $problemsId > 0 ? self::problemInfo($problemsId) : null;
        if (
            $problem !== null && Rules::autoBackOnLink(
                self::settings()['auto'],
                $before,
                $status,
                $linkedBefore,
                $problemsId,
                $problem['status']
            )
        ) {
            self::returnToOperational($item->getID());
        }

        return true;
    }

    /**
     * Message à enregistrer quand l'état change alors que le champ a été laissé tel quel : au retour au
     * vert, le message réglé remplace celui de la panne ; à la panne suivante, il ne reste pas affiché.
     */
    private static function messageFor(self $item, string $status, string $message): string
    {
        $wasDisrupted = Rules::isDisrupted((string) $item->fields['status']);
        if ($message !== (string) $item->fields['message'] || $wasDisrupted === Rules::isDisrupted($status)) {
            return $message;
        }
        if ($wasDisrupted) {
            return self::settings()['back_message'];
        }

        return self::isBackMessage($item) ? '' : $message;
    }

    /** Le message affiché vient du dernier retour au vert. */
    private static function isBackMessage(self $item): bool
    {
        global $DB;

        $last = $DB->request([
            'FROM'  => Tables::HISTORY,
            'WHERE' => [Tables::STATUS_FK => $item->getID()],
            'ORDER' => ['date_change DESC', 'id DESC'],
            'LIMIT' => 1,
        ])->current();

        return is_array($last) && $last['message'] === $item->fields['message']
            && Rules::isDisrupted((string) $last['status_before']);
    }

    /**
     * Ajoute la ligne d'historique du changement que $item vient d'enregistrer, puis, si l'état a
     * changé, l'entrée du journal d'audit chaîné et la notification des abonnés (#1398).
     */
    private static function recordChange(self $item, string $before, bool $automatic): void
    {
        global $DB;

        $DB->insert(Tables::HISTORY, [
            Tables::STATUS_FK => $item->getID(),
            'entities_id'     => (int) $item->fields['entities_id'],
            'status_before'   => $before,
            'status'          => (string) $item->fields['status'],
            'message'         => (string) $item->fields['message'],
            'problems_id'     => (int) $item->fields['problems_id'],
            'users_id'        => (int) Session::getLoginUserID(),
            'is_automatic'    => $automatic ? 1 : 0,
            'date_change'     => $_SESSION['glpi_currenttime'],
        ]);
        $previous = Rules::normalizeStatus($before);
        $status = Rules::normalizeStatus($item->fields['status']);
        if ($previous !== $status) {
            AuditLog::record(self::AUDIT_ACTION, self::class, $item->getID(), 0, 'success', [
                'before'      => $previous,
                'after'       => $status,
                'automatic'   => $automatic,
                'service_id'  => (int) $item->fields[Tables::PROCESS_FK],
                'problems_id' => (int) $item->fields['problems_id'],
            ], (int) $item->fields['entities_id']);
        }
        ServiceStatusSubscription::notifyChange($item, $before);
    }

    /**
     * Objet d'une entrée du journal d'audit : service (nommé si la personne peut le lire), état avant et
     * après, retour automatique ou non.
     */
    public static function auditLabel(string $details): string
    {
        $data = json_decode($details, true);
        $data = is_array($data) ? $data : [];
        $process = new BusinessProcess();
        $processId = (int) ($data['service_id'] ?? 0);
        $name = $processId > 0 && $process->getFromDB($processId) && $process->can($processId, READ)
            ? (string) $process->fields['name'] : self::getTypeName() . ' #' . $processId;
        $infos = self::statusInfos();

        return $name . ' : ' . $infos[Rules::normalizeStatus($data['before'] ?? '')]['label']
            . ' > ' . $infos[Rules::normalizeStatus($data['after'] ?? '')]['label']
            . (empty($data['automatic']) ? '' : ' (' . __('Automatic', 'grcmanager') . ')');
    }

    /**
     * Lot 3 (hook item_update de Problem) : le Problème vient de passer à Résolu ou Clos. Les services
     * affichés qui lui sont liés et encore perturbés repassent en Opérationnel, si la fonction et le
     * réglage « retour automatique » sont activés. Le message court devient le message de retour au vert
     * (comme le retour proposé) et le Problème reste lié pour l'historique ; l'historique note la personne qui a résolu le
     * Problème et le caractère automatique ; les abonnés reçoivent la notification habituelle.
     *
     * Aucun droit du plugin n'est demandé à la personne qui résout le Problème : c'est la conséquence
     * d'une résolution que GLPI a déjà autorisée, décidée à l'avance par l'administrateur.
     *
     * @return int nombre de services repassés en Opérationnel
     */
    public static function onProblemUpdate(Problem $problem): int
    {
        global $DB;

        if (!in_array('status', $problem->updates, true)) {
            return 0;
        }
        $settings = self::settings();
        if (!$settings['enabled'] || $settings['processes'] === []) {
            return 0;
        }
        $after = (int) ($problem->fields['status'] ?? 0);
        $before = (int) ($problem->oldvalues['status'] ?? 0);
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'status'],
                'FROM'   => Tables::STATUSES,
                'WHERE'  => [
                    'problems_id'      => $problem->getID(),
                    Tables::PROCESS_FK => $settings['processes'],
                ],
            ]) as $row
        ) {
            if (Rules::autoBackToOperational($settings['auto'], (string) $row['status'], $before, $after)) {
                $ids[] = (int) $row['id'];
            }
        }
        $done = 0;
        foreach ($ids as $id) {
            $done += self::returnToOperational($id) ? 1 : 0;
        }

        return $done;
    }

    /** Retour automatique d'un service en Opérationnel, avec son historique et ses abonnés prévenus. */
    private static function returnToOperational(int $id): bool
    {
        $item = new self();
        if (!$item->getFromDB($id)) {
            return false;
        }
        $previous = (string) $item->fields['status'];
        $updated = $item->update([
            'id'          => $id,
            'status'      => Rules::OPERATIONAL,
            'message'     => self::settings()['back_message'],
            'users_id'    => (int) Session::getLoginUserID(),
            'date_status' => $_SESSION['glpi_currenttime'],
        ]);
        if ($updated) {
            self::recordChange($item, $previous, true);
        }

        return (bool) $updated;
    }

    /**
     * Repasse en Opérationnel un service dont le Problème lié est résolu (proposé, puis confirmé
     * par un clic). Le Problème reste lié, pour l'historique.
     */
    public static function backToOperational(int $processId): bool
    {
        $item = new self();
        if (!$item->getFromDBByCrit([Tables::PROCESS_FK => $processId])) {
            return false;
        }

        return self::changeStatus($processId, [
            'status'                                 => Rules::OPERATIONAL,
            'message'                                => self::settings()['back_message'],
            'problems_id'                            => (int) $item->fields['problems_id'],
            'plugin_grcmanager_securityincidents_id' => (int) $item->fields['plugin_grcmanager_securityincidents_id'],
        ]);
    }

    // ------------------------------------------------------------------
    // Bandeau de l'interface simplifiée
    // ------------------------------------------------------------------

    /**
     * Services perturbés montrés à l'utilisateur : fonction activée, service affiché, entité de la
     * session de l'utilisateur. Aucun droit du plugin n'est exigé : c'est une information publique
     * de son entité. Les pannes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function bannerData(): array
    {
        global $DB;

        $settings = self::settings();
        if (!$settings['enabled'] || $settings['processes'] === []) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::STATUSES,
                'WHERE' => [
                    Tables::PROCESS_FK => $settings['processes'],
                    'NOT'              => ['status' => Rules::OPERATIONAL],
                ] + getEntitiesRestrictCriteria(Tables::STATUSES, '', '', true),
            ]) as $row
        ) {
            $rows[(int) $row[Tables::PROCESS_FK]] = $row;
        }
        if ($rows === []) {
            return [];
        }
        $names = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => BusinessProcess::getTable(),
                'WHERE'  => ['id' => array_keys($rows)],
            ]) as $process
        ) {
            $names[(int) $process['id']] = (string) $process['name'];
        }
        $infos = self::statusInfos();
        $out = [];
        foreach ($rows as $processId => $row) {
            if (!isset($names[$processId])) {
                continue;
            }
            $status = Rules::normalizeStatus($row['status']);
            $out[] = [
                'name'        => $names[$processId],
                'status'      => $status,
                'info'        => $infos[$status],
                'message'     => (string) $row['message'],
                'date_status' => empty($row['date_status']) ? '' : Html::convDateTime((string) $row['date_status']),
                'rank'        => Rules::rank($status),
                'id'          => $processId,
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);

        return $out;
    }

    /**
     * Hook display_central : bandeau d'état sur l'accueil de l'interface simplifiée seulement.
     */
    public static function displayHelpdeskBanner(): void
    {
        if (Session::getCurrentInterface() !== 'helpdesk') {
            return;
        }
        $services = self::bannerData();
        if ($services === []) {
            return;
        }
        // Issue #1398 : s'abonner depuis le bandeau (services que la personne voit seulement).
        $subscriptions = ServiceStatusSubscription::isEnabled();
        $available = $subscriptions ? array_column(ServiceStatusSubscription::availableServices(), 'id') : [];
        $mine = ServiceStatusSubscription::subscribedAmong((int) Session::getLoginUserID(), $available);
        foreach ($services as &$service) {
            $service['can_subscribe'] = in_array($service['id'], $available, true);
            $service['subscribed'] = in_array($service['id'], $mine, true);
        }
        unset($service);
        TemplateRenderer::getInstance()->display('@grcmanager/_service_status_banner.html.twig', [
            'services'      => $services,
            'subscriptions' => $subscriptions,
            'subscribe_url' => ServiceStatusSubscription::getPageURL(),
        ]);
    }
}
