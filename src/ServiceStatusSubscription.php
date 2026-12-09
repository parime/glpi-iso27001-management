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

use CommonGLPI;
use Config;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ServiceStatusSubscriptionTables as Tables;
use GlpiPlugin\Grcmanager\Install\ServiceStatusTables;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use NotificationEvent;
use Preference;
use Profile_User;
use Session;
use User;

/**
 * Issue #1398 : abonnements à l'état des services (suite de #862), désactivés par défaut.
 *
 * - Toute personne connectée, interface simplifiée comprise et sans droit sur le plugin, s'abonne
 *   aux services affichés de ses entités (ceux qu'elle voit dans le bandeau) : depuis le bandeau,
 *   l'onglet « Mes abonnements aux services » de ses préférences ou la page
 *   front/servicestatus.subscriptions.php. S'abonner n'écrit que sa propre préférence, comme
 *   signaler un risque (#872) : c'est permis à un profil en lecture seule.
 * - À chaque changement d'état fait par une personne (panne, perturbation, maintenance, retour à
 *   l'état opérationnel), l'événement de notification GLPI « Changement d'état d'un service »
 *   (NotificationTargetServiceStatus) est levé : modèle modifiable dans Configuration >
 *   Notifications, envoi par la file d'attente des courriels de GLPI. Aucun autre canal.
 * - Un abonné qui ne voit plus le service (entité retirée) n'est plus notifié.
 */
class ServiceStatusSubscription extends CommonGLPI
{
    public const ENABLED_KEY = 'service_status_subscriptions';

    /** Événement de notification levé à chaque changement d'état. */
    public const EVENT = 'service_status_changed';

    public static function getTypeName($nb = 0)
    {
        return _n('Service subscription', 'Service subscriptions', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-bell-ringing';
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/servicestatus.subscriptions.php';
    }

    /** Adresse absolue de « Mes abonnements aux services », pour les notifications. */
    public static function getPageAbsoluteURL(): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . self::getPageURL(false);
    }

    // ------------------------------------------------------------------
    // Réglage
    // ------------------------------------------------------------------

    /** Réglage seul (bloc « État des services »), sans tenir compte de l'état des services. */
    public static function isSettingEnabled(): bool
    {
        $values = Config::getConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [self::ENABLED_KEY]);

        return ($values[self::ENABLED_KEY] ?? '0') === '1';
    }

    /** Abonnements proposés : état des services et abonnements activés. */
    public static function isEnabled(): bool
    {
        return ServiceStatus::isEnabled() && self::isSettingEnabled();
    }

    // ------------------------------------------------------------------
    // Abonnements
    // ------------------------------------------------------------------

    /**
     * Services auxquels la session peut s'abonner : services affichés, visibles dans ses entités.
     *
     * @return list<array{id: int, name: string, entities_id: int, is_recursive: int}>
     */
    public static function availableServices(): array
    {
        if (!self::isEnabled()) {
            return [];
        }

        return ServiceStatus::visibleProcesses(ServiceStatus::settings()['processes']);
    }

    public static function canSubscribe(int $processId): bool
    {
        return in_array($processId, array_column(self::availableServices(), 'id'), true);
    }

    /**
     * Abonne la personne connectée ($usersId) à un service qu'elle voit. Rejouable.
     */
    public static function subscribe(int $usersId, int $processId): bool
    {
        global $DB;

        if ($usersId <= 0 || !self::canSubscribe($processId)) {
            return false;
        }
        if (self::isSubscribed($usersId, $processId)) {
            return true;
        }
        $process = new BusinessProcess();
        if (!$process->getFromDB($processId)) {
            return false;
        }

        return (bool) $DB->insert(Tables::SUBSCRIPTIONS, [
            'users_id'                      => $usersId,
            ServiceStatusTables::PROCESS_FK => $processId,
            'entities_id'                   => (int) $process->fields['entities_id'],
            'date_creation'                 => $_SESSION['glpi_currenttime'],
        ]);
    }

    /** Désabonne : toujours possible, même quand le service n'est plus visible ou plus affiché. */
    public static function unsubscribe(int $usersId, int $processId): bool
    {
        global $DB;

        if ($usersId <= 0) {
            return false;
        }

        return (bool) $DB->delete(Tables::SUBSCRIPTIONS, [
            'users_id'                      => $usersId,
            ServiceStatusTables::PROCESS_FK => $processId,
        ]);
    }

    public static function isSubscribed(int $usersId, int $processId): bool
    {
        return countElementsInTable(Tables::SUBSCRIPTIONS, [
            'users_id'                      => $usersId,
            ServiceStatusTables::PROCESS_FK => $processId,
        ]) > 0;
    }

    /**
     * Services de la personne parmi $ids.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function subscribedAmong(int $usersId, array $ids): array
    {
        global $DB;

        if ($usersId <= 0 || $ids === []) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'SELECT' => [ServiceStatusTables::PROCESS_FK],
                'FROM'   => Tables::SUBSCRIPTIONS,
                'WHERE'  => ['users_id' => $usersId, ServiceStatusTables::PROCESS_FK => $ids],
            ]) as $row
        ) {
            $out[] = (int) $row[ServiceStatusTables::PROCESS_FK];
        }

        return $out;
    }

    /**
     * Personnes abonnées à chaque service parmi $ids (identifiants), par service.
     *
     * @param list<int> $ids
     * @return array<int, list<int>>
     */
    public static function subscribersOf(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'SELECT' => ['users_id', ServiceStatusTables::PROCESS_FK],
                'FROM'   => Tables::SUBSCRIPTIONS,
                'WHERE'  => [ServiceStatusTables::PROCESS_FK => $ids],
                'ORDER'  => 'id',
            ]) as $row
        ) {
            $out[(int) $row[ServiceStatusTables::PROCESS_FK]][] = (int) $row['users_id'];
        }

        return $out;
    }

    /**
     * Abonnés d'un service qui le voient encore (profil dans l'entité du processus, ou dans une
     * entité fille si le processus est récursif) et dont le compte est actif.
     *
     * @return list<int>
     */
    public static function recipients(int $processId): array
    {
        $process = new BusinessProcess();
        if (!$process->getFromDB($processId)) {
            return [];
        }
        $entity = (int) $process->fields['entities_id'];
        $visibleFrom = (int) $process->fields['is_recursive'] === 1
            ? array_map('intval', getSonsOf('glpi_entities', $entity))
            : [$entity];
        $out = [];
        foreach (self::subscribersOf([$processId])[$processId] ?? [] as $usersId) {
            $user = new User();
            if (
                !$user->getFromDB($usersId)
                || (int) $user->fields['is_active'] !== 1
                || (int) $user->fields['is_deleted'] !== 0
            ) {
                continue;
            }
            $entities = array_map('intval', Profile_User::getUserEntities($usersId, true));
            if (array_intersect($visibleFrom, $entities) !== []) {
                $out[] = $usersId;
            }
        }

        return $out;
    }

    /**
     * Lève l'événement « Changement d'état d'un service » quand l'état a vraiment changé (un message
     * modifié seul ne prévient personne). Abonnements désactivés ou aucun abonné : rien n'est fait.
     * Appelé par ServiceStatus::changeStatus(), donc toujours à la suite d'une action d'une personne.
     */
    public static function notifyChange(ServiceStatus $item, string $before): bool
    {
        $after = Rules::normalizeStatus((string) $item->fields['status']);
        $previous = $before === '' ? Rules::OPERATIONAL : Rules::normalizeStatus($before);
        if (!self::isEnabled() || $previous === $after) {
            return false;
        }
        if (self::recipients((int) $item->fields[ServiceStatusTables::PROCESS_FK]) === []) {
            return false;
        }

        return (bool) NotificationEvent::raiseEvent(self::EVENT, $item, [
            'entities_id'   => (int) $item->fields['entities_id'],
            'status_before' => $previous,
        ]);
    }

    // ------------------------------------------------------------------
    // Affichage
    // ------------------------------------------------------------------

    /**
     * Données de « Mes abonnements aux services » : services que la personne voit, leur état et
     * son abonnement.
     *
     * @return array<string, mixed>
     */
    public static function mineData(int $usersId): array
    {
        $services = self::availableServices();
        $ids = array_column($services, 'id');
        $subscribed = self::subscribedAmong($usersId, $ids);
        $states = ServiceStatus::currentStates($ids);
        $infos = ServiceStatus::statusInfos();
        $rows = [];
        foreach ($services as $service) {
            $state = $states[$service['id']] ?? ['status' => Rules::OPERATIONAL, 'message' => ''];
            $rows[] = [
                'id'         => $service['id'],
                'name'       => $service['name'],
                'info'       => $infos[$state['status']],
                'message'    => $state['message'],
                'subscribed' => in_array($service['id'], $subscribed, true),
            ];
        }

        return [
            'enabled'  => self::isEnabled(),
            'services' => $rows,
            'count'    => count($subscribed),
            'action'   => self::getPageURL(),
        ];
    }

    public static function showMine(int $usersId): void
    {
        TemplateRenderer::getInstance()->display(
            '@grcmanager/service_status_subscriptions.html.twig',
            self::mineData($usersId)
        );
    }

    /** Onglet « Mes abonnements aux services » des préférences, quand les abonnements sont activés. */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Preference && self::isEnabled()) {
            return self::createTabEntry(__('My service subscriptions', 'grcmanager'), 0, null, self::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Preference || !self::isEnabled()) {
            return false;
        }
        self::showMine((int) Session::getLoginUserID());

        return true;
    }
}
