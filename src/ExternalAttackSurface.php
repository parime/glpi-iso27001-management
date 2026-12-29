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
use CommonGLPI;
use Computer;
use Config;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\AttackSurfaceBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;
use GlpiPlugin\Grcmanager\Install\UptimeKumaTables;
use GlpiPlugin\Grcmanager\Services\AttackSurface\AttackSurfaceRules as Rules;
use GlpiPlugin\Grcmanager\Services\AttackSurface\CertificateLogSearch;
use GlpiPlugin\Grcmanager\Services\AttackSurface\CrtShSearch;
use Html;
use NetworkEquipment;
use Plugin;
use Session;

/**
 * Issue #856 : surface d'attaque externe en mode passif (mesures A.5.9, A.8.20 et A.8.22).
 *
 * - Domaines surveillés, saisis dans l'onglet Connecteurs de la configuration et activés un par
 *   un ; la recherche est désactivée par défaut (interrupteur du même bloc). Sans activation,
 *   aucune connexion n'est ouverte, ni sur clic ni par la tâche automatique.
 * - Recherche des noms du domaine dans les journaux publics de transparence des certificats, par le
 *   service public crt.sh : seul le domaine est envoyé. Sur clic (« Rechercher maintenant ») ou par
 *   la tâche automatique, avec un budget de domaines par exécution.
 * - Import facultatif d'un export Shodan ou Censys déjà réalisé par l'équipe : aucune requête vers
 *   ces services. Le fichier est lu puis oublié (rien n'est conservé, aucun chemin n'en est repris).
 * - Rapprochement en lecture seule avec l'inventaire : ordinateurs, matériels réseau et applications
 *   (nom, ou nom DNS des cartes réseau), enregistrements des domaines et certificats de GLPI, flux
 *   « publié sur Internet » de la matrice des flux, routes Traefik de l'Inventaire Docker et sondes
 *   Uptime Kuma. Un nom inconnu de l'inventaire est signalé.
 * - Rien n'est modifié dans GLPI : la personne marque un nom comme revu, ou suit les liens proposés
 *   (déclarer l'application, déclarer la publication).
 *
 * Droits : droit du plugin en lecture pour voir, en modification pour rechercher, importer et
 * marquer comme revu ; noms des entités de la session.
 */
class ExternalAttackSurface extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    public const CRON_NAME = 'attacksurface';

    /** Mesures dont la fiche affiche la preuve. */
    public const CONTROLS = ['A.5.9', 'A.8.20', 'A.8.22'];

    public const ENABLED_KEY = 'attack_surface_enabled';
    public const BUDGET_KEY = 'attack_surface_budget';

    /** Domaines recherchés par exécution de la tâche automatique, par défaut et au plus. */
    public const DEFAULT_BUDGET = 5;
    public const MAX_BUDGET = 50;

    /** Une recherche plus ancienne est refaite par la tâche automatique (jours). */
    public const REVIEW_DAYS = 7;

    /** Lignes listées au plus. */
    public const MAX_ROWS = 500;

    /** Domaines surveillés au plus par entité. */
    public const MAX_DOMAINS = 100;

    /** Service public interrogé (affiché dans les réglages). */
    public const SERVICE_NAME = 'crt.sh';
    public const SERVICE_URL = 'https://crt.sh/';

    public static function getTypeName($nb = 0)
    {
        return __('External attack surface', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-world-www';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/attacksurface.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /**
     * Recherche sur clic, import et revue des noms.
     */
    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getMenuContent()
    {
        // Module désactivé par défaut : l'entrée de menu n'apparaît qu'une fois activé (charte, section 9).
        if (!self::isEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------ Réglages.

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::ENABLED_KEY]);

        return !empty($values[self::ENABLED_KEY]);
    }

    public static function budget(): int
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::BUDGET_KEY]);
        $budget = (int) ($values[self::BUDGET_KEY] ?? 0);

        return $budget > 0 ? min($budget, self::MAX_BUDGET) : self::DEFAULT_BUDGET;
    }

    /**
     * Enregistre l'activation et le budget (droits vérifiés par l'appelant), journalisé ; la tâche
     * automatique suit l'interrupteur.
     */
    public static function saveSettings(bool $enabled, int $budget): void
    {
        $budget = max(1, min(self::MAX_BUDGET, $budget));
        $changes = [];
        if ($enabled !== self::isEnabled()) {
            $changes[self::ENABLED_KEY] = $enabled ? 1 : 0;
        }
        if ($budget !== self::budget()) {
            $changes[self::BUDGET_KEY] = $budget;
        }
        if ($changes === []) {
            return;
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, $changes);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    // ------------------------------------------------------------------ Domaines surveillés.

    /**
     * Domaines surveillés des entités de la session, par nom.
     *
     * @return list<array<string, mixed>>
     */
    public static function domains(): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => AttackSurfaceTables::DOMAINS,
                'WHERE' => getEntitiesRestrictCriteria(AttackSurfaceTables::DOMAINS),
                'ORDER' => ['name'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Domaines surveillés pour l'affichage (page d'exploitation et réglages).
     *
     * @return list<array<string, mixed>>
     */
    public static function domainRows(): array
    {
        $domains = [];
        foreach (self::domains() as $row) {
            $domains[] = [
                'id'           => (int) $row['id'],
                'name'         => (string) $row['name'],
                'is_active'    => (bool) $row['is_active'],
                'last_check'   => $row['last_check'] !== null
                    ? (string) Html::convDateTime((string) $row['last_check'])
                    : '',
                'status'       => (string) $row['last_status'],
                'status_label' => self::statusLabel((string) $row['last_status']),
                'hosts_found'  => (int) $row['hosts_found'],
            ];
        }

        return $domains;
    }

    /**
     * Domaine surveillé des entités de la session, ou null.
     *
     * @return array<string, mixed>|null
     */
    private static function domain(int $id): ?array
    {
        global $DB;

        if ($id <= 0) {
            return null;
        }
        $row = $DB->request([
            'FROM'  => AttackSurfaceTables::DOMAINS,
            'WHERE' => ['id' => $id] + getEntitiesRestrictCriteria(AttackSurfaceTables::DOMAINS),
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    }

    /**
     * Ajoute un domaine dans l'entité active, désactivé (droits de configuration vérifiés par
     * l'appelant). Aucune recherche n'est lancée. Code d'erreur, '' si ajouté.
     */
    public static function addDomain(string $value): string
    {
        global $DB;

        $name = Rules::normalizeDomain($value);
        if ($name === null) {
            return 'name';
        }
        $entity = (int) Session::getActiveEntity();
        if (countElementsInTable(AttackSurfaceTables::DOMAINS, ['entities_id' => $entity, 'name' => $name]) > 0) {
            return 'duplicate';
        }
        if (countElementsInTable(AttackSurfaceTables::DOMAINS, ['entities_id' => $entity]) >= self::MAX_DOMAINS) {
            return 'limit';
        }
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $DB->insert(AttackSurfaceTables::DOMAINS, [
            'entities_id'   => $entity,
            'name'          => $name,
            'is_active'     => 0,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);
        AuditLog::record('config_change', self::class, (int) $DB->insertId(), 0, 'success', ['domain' => $name]);

        return '';
    }

    /**
     * Active ou désactive la recherche d'un domaine des entités de la session.
     */
    public static function setDomainActive(int $id, bool $active): bool
    {
        global $DB;

        $row = self::domain($id);
        if ($row === null) {
            return false;
        }
        if ((bool) $row['is_active'] !== $active) {
            $DB->update(AttackSurfaceTables::DOMAINS, [
                'is_active' => $active ? 1 : 0,
                'date_mod'  => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            ], ['id' => $id]);
            AuditLog::record('config_change', self::class, $id, 0, 'success', [
                'domain' => (string) $row['name'], 'is_active' => $active ? 1 : 0,
            ]);
        }

        return true;
    }

    /**
     * Retire un domaine des entités de la session, avec les noms trouvés pour lui.
     */
    public static function deleteDomain(int $id): bool
    {
        global $DB;

        $row = self::domain($id);
        if ($row === null) {
            return false;
        }
        $DB->delete(AttackSurfaceTables::HOSTS, ['plugin_grcmanager_attacksurfacedomains_id' => $id]);
        $DB->delete(AttackSurfaceTables::DOMAINS, ['id' => $id]);
        AuditLog::record('purge', self::class, $id, 0, 'success', [
            'domain' => (string) $row['name'],
        ], (int) $row['entities_id']);

        return true;
    }

    /**
     * Message d'une saisie refusée.
     */
    public static function errorMessage(string $code): string
    {
        return match ($code) {
            'name'      => __(
                'Enter a domain name only, for example example.org (no address, no https://).',
                'grcmanager'
            ),
            'duplicate' => __('This domain is already watched in this entity.', 'grcmanager'),
            'limit'     => sprintf(__('At most %d domains per entity.', 'grcmanager'), self::MAX_DOMAINS),
            'disabled'  => __(
                'The search in the certificate transparency logs is disabled, or this domain is not enabled.',
                'grcmanager'
            ),
            'format'    => __(
                'The file is not an export of the chosen source (Shodan: one JSON banner per line; Censys: JSON '
                    . 'host records).',
                'grcmanager'
            ),
            'size'      => __('The file is too large.', 'grcmanager'),
            'source'    => __('Choose the source of the export.', 'grcmanager'),
            'upload'    => __('The file could not be received.', 'grcmanager'),
            default     => __('Item not found.', 'grcmanager'),
        };
    }

    /**
     * Libellé d'un résultat de recherche.
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            Rules::STATUS_OK           => __('Search done', 'grcmanager'),
            Rules::STATUS_UNAVAILABLE  => __('Service slow or unavailable, try again later', 'grcmanager'),
            Rules::STATUS_RATE_LIMITED => __('Too many requests, try again later', 'grcmanager'),
            Rules::STATUS_INVALID      => __('Unreadable answer from the service', 'grcmanager'),
            Rules::STATUS_TOO_LARGE    => __('Answer too large', 'grcmanager'),
            Rules::STATUS_REFUSED      => __('Address refused by the outgoing connection policy', 'grcmanager'),
            default                    => __('Never searched', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Recherche.

    /**
     * Recherche sur clic d'un domaine des entités de la session. Statut de la recherche, ou
     * « disabled » si la fonction ou le domaine n'est pas activé, '' si le domaine est introuvable.
     */
    public static function search(int $id, ?CertificateLogSearch $service = null): string
    {
        if (!self::canManage()) {
            return '';
        }
        $row = self::domain($id);
        if ($row === null) {
            return '';
        }
        if (!self::isEnabled() || empty($row['is_active'])) {
            return 'disabled';
        }
        $status = self::searchRow($row, $service);
        AuditLog::record('import', self::class, $id, 0, 'success', [
            'domain' => (string) $row['name'], 'service' => self::SERVICE_NAME, 'status' => $status,
        ]);

        return $status;
    }

    /**
     * Recherche d'un domaine et enregistrement des noms trouvés (sans contrôle de droit : appelée
     * par search() et par la tâche automatique).
     *
     * @param array<string, mixed> $row
     */
    private static function searchRow(array $row, ?CertificateLogSearch $service): string
    {
        global $DB;

        $service ??= new CrtShSearch();
        $domain = (string) $row['name'];
        $response = $service->search($domain);
        $status = Rules::httpStatus($response['status'], $response['body'], $response['error']);
        $found = (int) $row['hosts_found'];
        if ($status === Rules::STATUS_OK) {
            $parsed = Rules::parseCrtSh($response['body'], $domain);
            $status = $parsed['status'];
            if ($status === Rules::STATUS_OK) {
                foreach ($parsed['hosts'] as $host) {
                    self::storeHost((int) $row['entities_id'], (int) $row['id'], Rules::SOURCE_CT, $host);
                }
                $found = count($parsed['hosts']);
            }
        }
        $DB->update(AttackSurfaceTables::DOMAINS, [
            'last_check'  => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            'last_status' => $status,
            'hosts_found' => $found,
        ], ['id' => (int) $row['id']]);

        return $status;
    }

    /**
     * Ajoute ou met à jour un nom découvert (clé : entité et nom), sans jamais créer de doublon.
     *
     * @param array{hostname: string, wildcard?: bool, cert_count?: int, first_seen?: ?string,
     *     cert_expiry?: ?string, issuer?: string} $host
     */
    private static function storeHost(int $entity, int $domainId, string $source, array $host): void
    {
        global $DB;

        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $existing = $DB->request([
            'FROM'  => AttackSurfaceTables::HOSTS,
            'WHERE' => ['entities_id' => $entity, 'hostname' => $host['hostname']],
            'LIMIT' => 1,
        ])->current();
        $values = [];
        if ($source === Rules::SOURCE_CT) {
            $values = [
                'is_wildcard' => !empty($host['wildcard']) ? 1 : 0,
                'cert_count'  => (int) ($host['cert_count'] ?? 0),
                'first_seen'  => $host['first_seen'] ?? null,
                'cert_expiry' => $host['cert_expiry'] ?? null,
                'issuer'      => mb_substr((string) ($host['issuer'] ?? ''), 0, 255),
            ];
        }
        if (!is_array($existing)) {
            $DB->insert(AttackSurfaceTables::HOSTS, $values + [
                'entities_id'   => $entity,
                'plugin_grcmanager_attacksurfacedomains_id' => $domainId,
                'hostname'      => $host['hostname'],
                'sources'       => $source,
                'date_creation' => $now,
                'date_mod'      => $now,
            ]);

            return;
        }
        $sources = array_filter(explode(',', (string) $existing['sources']));
        $sources[] = $source;
        $sources = array_values(array_unique($sources));
        sort($sources);
        $DB->update(AttackSurfaceTables::HOSTS, $values + [
            'plugin_grcmanager_attacksurfacedomains_id' => $domainId > 0
                ? $domainId
                : (int) $existing['plugin_grcmanager_attacksurfacedomains_id'],
            'sources'  => implode(',', $sources),
            'date_mod' => $now,
        ], ['id' => (int) $existing['id']]);
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'External attack surface: periodic search of the subdomains in the certificate transparency logs',
                'grcmanager'
            )]
            : [];
    }

    public static function cronAttacksurface(CronTask $task): int
    {
        $count = self::review();
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }

    /**
     * Revue périodique (toutes entités : tâche sans session) : domaines activés jamais recherchés ou
     * recherchés il y a plus de REVIEW_DAYS jours, les plus anciens d'abord, au plus budget() par
     * exécution. Rien si la fonction est désactivée.
     */
    public static function review(?CertificateLogSearch $service = null): int
    {
        global $DB;

        if (!self::isEnabled()) {
            return 0;
        }
        $limit = date('Y-m-d H:i:s', time() - self::REVIEW_DAYS * DAY_TIMESTAMP);
        $count = 0;
        foreach (
            $DB->request([
                'FROM'  => AttackSurfaceTables::DOMAINS,
                'WHERE' => [
                    'is_active' => 1,
                    'OR'        => [['last_check' => null], ['last_check' => ['<', $limit]]],
                ],
                'ORDER' => ['last_check ASC', 'id ASC'],
                'LIMIT' => self::budget(),
            ]) as $row
        ) {
            self::searchRow($row, $service);
            $count++;
        }

        return $count;
    }

    // ------------------------------------------------------------------ Import Shodan et Censys.

    /**
     * Import d'un export Shodan ou Censys dans l'entité active. Le contenu est lu en mémoire puis
     * oublié. Relancer le même import met à jour les mêmes lignes (clé : entité, source, adresse,
     * port et transport).
     *
     * @return array{error: string, created: int, updated: int, skipped: int, hosts: int, truncated: bool}
     */
    public static function import(string $source, string $content): array
    {
        global $DB;

        $result = [
            'error' => '', 'created' => 0, 'updated' => 0, 'skipped' => 0, 'hosts' => 0, 'truncated' => false,
        ];
        if (!self::canManage()) {
            return ['error' => 'rights'] + $result;
        }
        if (!in_array($source, Rules::IMPORT_SOURCES, true)) {
            return ['error' => 'source'] + $result;
        }
        $parsed = Rules::parseExport($source, $content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error'], 'skipped' => $parsed['skipped']] + $result;
        }
        $entity = (int) Session::getActiveEntity();
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $user = (int) Session::getLoginUserID();
        $watched = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => AttackSurfaceTables::DOMAINS,
                'WHERE'  => ['entities_id' => $entity],
            ]) as $row
        ) {
            $watched[(string) $row['name']] = (int) $row['id'];
        }
        $hosts = [];
        foreach ($parsed['services'] as $service) {
            $key = [
                'entities_id' => $entity,
                'source'      => $source,
                'ip'          => $service['ip'],
                'port'        => $service['port'],
                'transport'   => $service['transport'],
            ];
            $values = [
                'service'     => $service['service'],
                'product'     => $service['product'],
                'hostnames'   => implode(',', $service['hostnames']),
                'vulns'       => implode(',', $service['vulns']),
                'observed_at' => $service['observed_at'],
                'users_id'    => $user,
                'date_import' => $now,
            ];
            $existing = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => AttackSurfaceTables::SERVICES,
                'WHERE'  => $key,
                'LIMIT'  => 1,
            ])->current();
            if (is_array($existing)) {
                $DB->update(AttackSurfaceTables::SERVICES, $values, ['id' => (int) $existing['id']]);
                $result['updated']++;
            } else {
                $DB->insert(AttackSurfaceTables::SERVICES, $key + $values);
                $result['created']++;
            }
            // Noms des domaines surveillés de l'entité : ajoutés aux noms découverts.
            foreach ($service['hostnames'] as $hostname) {
                foreach ($watched as $domain => $domainId) {
                    if (Rules::belongsTo($hostname, $domain)) {
                        $hosts[$hostname] = $domainId;
                    }
                }
            }
        }
        foreach ($hosts as $hostname => $domainId) {
            self::storeHost($entity, $domainId, $source, ['hostname' => (string) $hostname]);
        }
        $result['skipped'] = $parsed['skipped'];
        $result['hosts'] = count($hosts);
        $result['truncated'] = $parsed['truncated'];
        AuditLog::record('import', self::class, 0, 0, 'success', [
            'source' => $source, 'created' => $result['created'], 'updated' => $result['updated'],
        ]);

        return $result;
    }

    /**
     * Retire les services importés d'une source, dans l'entité active.
     */
    public static function clearImport(string $source): int
    {
        global $DB;

        if (!self::canManage() || !in_array($source, Rules::IMPORT_SOURCES, true)) {
            return 0;
        }
        $where = ['entities_id' => (int) Session::getActiveEntity(), 'source' => $source];
        $count = countElementsInTable(AttackSurfaceTables::SERVICES, $where);
        if ($count > 0) {
            $DB->delete(AttackSurfaceTables::SERVICES, $where);
            AuditLog::record('purge', self::class, 0, 0, 'success', ['source' => $source, 'services' => $count]);
        }

        return $count;
    }

    // ------------------------------------------------------------------ Revue des noms.

    /**
     * Marque un nom des entités de la session comme revu (hors inventaire assumé), avec un
     * commentaire, ou retire la marque. Rien n'est modifié ailleurs dans GLPI.
     */
    public static function setReviewed(int $id, bool $reviewed, string $comment = ''): bool
    {
        global $DB;

        if (!self::canManage() || $id <= 0) {
            return false;
        }
        $row = $DB->request([
            'FROM'  => AttackSurfaceTables::HOSTS,
            'WHERE' => ['id' => $id] + getEntitiesRestrictCriteria(AttackSurfaceTables::HOSTS),
            'LIMIT' => 1,
        ])->current();
        if (!is_array($row)) {
            return false;
        }
        $DB->update(AttackSurfaceTables::HOSTS, [
            'is_reviewed'     => $reviewed ? 1 : 0,
            'review_comment'  => $reviewed ? mb_substr(trim($comment), 0, 255) : '',
            'users_id_review' => $reviewed ? (int) Session::getLoginUserID() : 0,
            'date_review'     => $reviewed ? (Session::getCurrentTime() ?? date('Y-m-d H:i:s')) : null,
        ], ['id' => $id]);
        AuditLog::record('review', self::class, $id, 0, 'success', [
            'hostname' => (string) $row['hostname'], 'reviewed' => $reviewed ? 1 : 0,
        ], (int) $row['entities_id']);

        return true;
    }

    // ------------------------------------------------------------------ Rapprochement.

    /**
     * Index de l'inventaire visible dans la session, par nom d'hôte en minuscules et par adresse IP.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function inventory(): array
    {
        $index = [
            'assets' => [], 'ips' => [], 'records' => [], 'certificates' => [], 'traefik' => [], 'monitors' => [],
            'published_items' => [], 'published_labels' => [],
        ];
        self::indexAssets($index);
        self::indexDomainRecords($index);
        self::indexCertificates($index);
        self::indexPublications($index);
        self::indexTraefik($index);
        self::indexMonitors($index);

        return $index;
    }

    /**
     * Ordinateurs, matériels réseau et applications : nom, nom DNS des cartes réseau, adresses IP.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexAssets(array &$index): void
    {
        global $DB;

        $visible = [];
        foreach ([Computer::class, NetworkEquipment::class, Appliance::class] as $itemtype) {
            if (!$itemtype::canView()) {
                continue;
            }
            $table = $itemtype::getTable();
            $where = ['is_deleted' => 0]
                + getEntitiesRestrictCriteria($table, '', '', $itemtype === Appliance::class);
            if ($itemtype !== Appliance::class) {
                $where['is_template'] = 0;
            }
            foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => $table, 'WHERE' => $where]) as $row) {
                $asset = [
                    'itemtype' => $itemtype,
                    'id'       => (int) $row['id'],
                    'name'     => (string) $row['name'],
                    'type'     => $itemtype::getTypeName(1),
                    'url'      => $itemtype::getFormURLWithID((int) $row['id']),
                ];
                $visible[$itemtype . ':' . (int) $row['id']] = $asset;
                $name = strtolower(trim((string) $row['name']));
                if ($name !== '') {
                    $index['assets'][$name][] = $asset;
                }
            }
        }
        if ($visible === []) {
            return;
        }
        // Noms DNS des cartes réseau (nom réseau et domaine FQDN de GLPI) et adresses IP.
        foreach (
            $DB->request([
                'SELECT'     => ['nn.name AS host', 'f.fqdn AS fqdn', 'np.itemtype', 'np.items_id'],
                'FROM'       => 'glpi_networknames AS nn',
                'INNER JOIN' => [
                    'glpi_networkports AS np' => ['ON' => ['nn' => 'items_id', 'np' => 'id']],
                ],
                'LEFT JOIN'  => ['glpi_fqdns AS f' => ['ON' => ['nn' => 'fqdns_id', 'f' => 'id']]],
                'WHERE'      => [
                    'nn.itemtype'   => 'NetworkPort',
                    'nn.is_deleted' => 0,
                    'np.itemtype'   => [Computer::class, NetworkEquipment::class],
                ],
            ]) as $row
        ) {
            $asset = $visible[$row['itemtype'] . ':' . (int) $row['items_id']] ?? null;
            $host = strtolower(trim((string) $row['host']));
            $fqdn = strtolower(trim((string) ($row['fqdn'] ?? '')));
            if ($asset === null || $host === '') {
                continue;
            }
            $full = $fqdn !== '' && !Rules::belongsTo($host, $fqdn) ? $host . '.' . $fqdn : $host;
            $index['assets'][$full][] = $asset;
        }
        foreach (
            $DB->request([
                'SELECT' => ['name', 'mainitemtype', 'mainitems_id'],
                'FROM'   => 'glpi_ipaddresses',
                'WHERE'  => ['is_deleted' => 0, 'mainitemtype' => [Computer::class, NetworkEquipment::class]],
            ]) as $row
        ) {
            $asset = $visible[$row['mainitemtype'] . ':' . (int) $row['mainitems_id']] ?? null;
            $ip = strtolower(trim((string) $row['name']));
            if ($asset !== null && $ip !== '') {
                $index['ips'][$ip][] = $asset;
            }
        }
    }

    /**
     * Enregistrements des domaines de GLPI (Gestion > Domaines) : nom complet de chaque enregistrement.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexDomainRecords(array &$index): void
    {
        global $DB;

        if (!\Domain::canView()) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT'     => ['r.name AS record', 'd.name AS domain'],
                'FROM'       => 'glpi_domainrecords AS r',
                'INNER JOIN' => ['glpi_domains AS d' => ['ON' => ['r' => 'domains_id', 'd' => 'id']]],
                'WHERE'      => ['r.is_deleted' => 0, 'd.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('d', '', '', true),
            ]) as $row
        ) {
            $domain = rtrim(strtolower(trim((string) $row['domain'])), '.');
            $record = rtrim(strtolower(trim((string) $row['record'])), '.');
            if ($domain === '') {
                continue;
            }
            $full = match (true) {
                $record === '' || $record === '@' => $domain,
                Rules::belongsTo($record, $domain) => $record,
                default                            => $record . '.' . $domain,
            };
            $index['records'][$full][] = $domain;
        }
    }

    /**
     * Certificats de GLPI (Gestion > Certificats) : nom DNS et suffixe.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexCertificates(array &$index): void
    {
        global $DB;

        if (!\Certificate::canView()) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['name', 'dns_name', 'dns_suffix'],
                'FROM'   => 'glpi_certificates',
                'WHERE'  => ['is_deleted' => 0, 'is_template' => 0]
                    + getEntitiesRestrictCriteria('glpi_certificates', '', '', true),
            ]) as $row
        ) {
            $name = rtrim(strtolower(trim((string) $row['dns_name'])), '.');
            $suffix = trim(strtolower(trim((string) $row['dns_suffix'])), '.');
            if (str_starts_with($name, '*.')) {
                $name = substr($name, 2);
            }
            if ($name === '') {
                continue;
            }
            $full = $suffix !== '' && !Rules::belongsTo($name, $suffix) ? $name . '.' . $suffix : $name;
            $index['certificates'][$full][] = (string) $row['name'];
        }
    }

    /**
     * Flux actifs « publié sur Internet » de la matrice des flux : actif de destination ou libellé.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexPublications(array &$index): void
    {
        global $DB;

        if (!NetworkFlow::canView()) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['destination_itemtype', 'destination_items_id', 'destination_label'],
                'FROM'   => NetworkFlow::getTable(),
                'WHERE'  => ['flow_type' => 'internet_publication', 'is_active' => 1],
            ]) as $row
        ) {
            if ((int) $row['destination_items_id'] > 0) {
                $key = $row['destination_itemtype'] . ':' . (int) $row['destination_items_id'];
                $index['published_items'][$key] = true;
            }
            $label = Rules::hostOf((string) $row['destination_label']);
            if ($label !== '') {
                $index['published_labels'][$label] = true;
            }
        }
    }

    /**
     * Routes Traefik et ingress des services de l'Inventaire Docker (plugin dockerinventory, issue
     * #80 de son dépôt), seulement s'il est actif : colonne « routes » (JSON) des services en service.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexTraefik(array &$index): void
    {
        global $DB;

        $table = 'glpi_plugin_dockerinventory_services';
        if (
            !Plugin::isPluginActive('dockerinventory')
            || !$DB->tableExists($table)
            || !$DB->fieldExists($table, 'routes')
        ) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['name', 'stack_name', 'routes'],
                'FROM'   => $table,
                'WHERE'  => ['is_retired' => 0, ['NOT' => ['routes' => '']], ['NOT' => ['routes' => null]]]
                    + getEntitiesRestrictCriteria($table, '', '', true),
            ]) as $row
        ) {
            $routes = json_decode((string) $row['routes'], true);
            if (!is_array($routes)) {
                continue;
            }
            $label = trim((string) ($row['stack_name'] ?? '') . ' / ' . (string) $row['name'], ' /');
            foreach ($routes as $route) {
                if (!is_array($route) || !in_array($route['source'] ?? null, ['traefik', 'ingress'], true)) {
                    continue;
                }
                $host = Rules::hostOf(is_string($route['host'] ?? null) ? $route['host'] : '');
                if ($host !== '') {
                    $index['traefik'][$host][] = $label;
                }
            }
        }
    }

    /**
     * Sondes Uptime Kuma lues par le plugin (#842) : nom d'hôte surveillé ou hôte de l'adresse.
     *
     * @param array<string, array<string, mixed>> $index
     */
    private static function indexMonitors(array &$index): void
    {
        global $DB;

        if (!UptimeKumaMonitoring::canView() || !$DB->tableExists(UptimeKumaTables::MONITORS)) {
            return;
        }
        foreach (
            $DB->request([
                'SELECT' => ['name', 'url', 'hostname'],
                'FROM'   => UptimeKumaTables::MONITORS,
                'WHERE'  => getEntitiesRestrictCriteria(UptimeKumaTables::MONITORS, '', '', true),
            ]) as $row
        ) {
            foreach ([(string) $row['hostname'], (string) $row['url']] as $value) {
                $host = Rules::hostOf($value);
                if ($host !== '') {
                    $index['monitors'][$host][] = (string) $row['name'];
                }
            }
        }
    }

    /**
     * Correspondances d'un nom dans l'index de l'inventaire.
     *
     * @param array<string, array<string, mixed>> $index
     * @return array{assets: list<array<string, mixed>>, records: list<mixed>, certificates: list<mixed>,
     *     traefik: list<mixed>, monitors: list<mixed>, published: bool}
     */
    public static function matches(string $hostname, array $index): array
    {
        $unique = [];
        $published = isset($index['published_labels'][$hostname]);
        foreach ($index['assets'][$hostname] ?? [] as $asset) {
            $key = $asset['itemtype'] . ':' . $asset['id'];
            $unique[$key] = $asset;
            $published = $published || isset($index['published_items'][$key]);
        }

        return [
            'assets'       => array_values($unique),
            'records'      => array_values(array_unique($index['records'][$hostname] ?? [])),
            'certificates' => array_values(array_unique($index['certificates'][$hostname] ?? [])),
            'traefik'      => array_values(array_unique($index['traefik'][$hostname] ?? [])),
            'monitors'     => array_values(array_unique($index['monitors'][$hostname] ?? [])),
            'published'    => $published,
        ];
    }

    // ------------------------------------------------------------------ Page.

    /**
     * Badge d'un verdict (couleur, icône, texte).
     *
     * @return array<string, array{color: string, icon: string, label: string}>
     */
    public static function verdictInfos(): array
    {
        return [
            Rules::VERDICT_UNKNOWN    => [
                'color' => 'danger',
                'icon'  => 'ti ti-alert-octagon',
                'label' => __('Unknown to the inventory', 'grcmanager'),
            ],
            Rules::VERDICT_UNDECLARED => [
                'color' => 'warning',
                'icon'  => 'ti ti-alert-triangle',
                'label' => __('Publication not declared', 'grcmanager'),
            ],
            Rules::VERDICT_KNOWN      => [
                'color' => 'success',
                'icon'  => 'ti ti-circle-check',
                'label' => __('Known and declared', 'grcmanager'),
            ],
            Rules::VERDICT_REVIEWED   => [
                'color' => 'secondary',
                'icon'  => 'ti ti-circle-dashed',
                'label' => __('Reviewed', 'grcmanager'),
            ],
        ];
    }

    /**
     * Libellés des sources.
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function sourceInfos(): array
    {
        return [
            Rules::SOURCE_CT     => ['label' => __('Certificate logs', 'grcmanager'), 'icon' => 'ti ti-certificate'],
            Rules::SOURCE_SHODAN => ['label' => 'Shodan', 'icon' => 'ti ti-file-import'],
            Rules::SOURCE_CENSYS => ['label' => 'Censys', 'icon' => 'ti ti-file-import'],
        ];
    }

    /**
     * Noms découverts, services importés et synthèse, dans les entités de la session.
     *
     * @return array{hosts: list<array<string, mixed>>, services: list<array<string, mixed>>,
     *     summary: array<string, int>}
     */
    public static function overview(): array
    {
        global $DB;

        $index = self::inventory();
        $summary = [
            'domains' => 0, 'active' => 0, 'hosts' => 0, 'unknown' => 0, 'undeclared' => 0, 'services' => 0,
            'unknown_services' => 0,
        ];
        $domains = [];
        foreach (self::domains() as $row) {
            $domains[(int) $row['id']] = (string) $row['name'];
            $summary['domains']++;
            $summary['active'] += (int) $row['is_active'];
        }
        $rank = [
            Rules::VERDICT_UNKNOWN => 0, Rules::VERDICT_UNDECLARED => 1, Rules::VERDICT_KNOWN => 2,
            Rules::VERDICT_REVIEWED => 3,
        ];
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $hosts = [];
        foreach (
            $DB->request([
                'FROM'  => AttackSurfaceTables::HOSTS,
                'WHERE' => getEntitiesRestrictCriteria(AttackSurfaceTables::HOSTS),
                'ORDER' => ['hostname'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            $hostname = (string) $row['hostname'];
            $matches = self::matches($hostname, $index);
            $verdict = Rules::verdict($matches, (bool) $row['is_reviewed']);
            $summary['hosts']++;
            $summary['unknown'] += $verdict === Rules::VERDICT_UNKNOWN ? 1 : 0;
            $summary['undeclared'] += $verdict === Rules::VERDICT_UNDECLARED ? 1 : 0;
            $expiry = $row['cert_expiry'] !== null ? (string) $row['cert_expiry'] : '';
            $hosts[] = [
                'id'             => (int) $row['id'],
                'hostname'       => $hostname,
                'domain'         => $domains[(int) $row['plugin_grcmanager_attacksurfacedomains_id']] ?? '',
                'sources'        => array_values(array_filter(explode(',', (string) $row['sources']))),
                'wildcard'       => (bool) $row['is_wildcard'],
                'cert_count'     => (int) $row['cert_count'],
                'cert_expiry'    => $expiry !== '' ? (string) Html::convDate($expiry) : '',
                'cert_expired'   => $expiry !== '' && $expiry < $now,
                'issuer'         => (string) $row['issuer'],
                'review_comment' => (string) $row['review_comment'],
                'matches'        => $matches,
                'verdict'        => $verdict,
                'rank'           => $rank[$verdict] ?? 9,
            ];
        }
        usort(
            $hosts,
            static fn (array $a, array $b): int => [$a['rank'], $a['hostname']] <=> [$b['rank'], $b['hostname']]
        );

        $services = [];
        foreach (
            $DB->request([
                'FROM'  => AttackSurfaceTables::SERVICES,
                'WHERE' => getEntitiesRestrictCriteria(AttackSurfaceTables::SERVICES),
                'ORDER' => ['ip', 'port'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            $ip = (string) $row['ip'];
            $names = array_values(array_filter(explode(',', (string) $row['hostnames'])));
            $unique = [];
            foreach ($index['ips'][$ip] ?? [] as $asset) {
                $unique[$asset['itemtype'] . ':' . $asset['id']] = $asset;
            }
            foreach ($names as $name) {
                foreach ($index['assets'][$name] ?? [] as $asset) {
                    $unique[$asset['itemtype'] . ':' . $asset['id']] = $asset;
                }
            }
            $summary['services']++;
            $summary['unknown_services'] += $unique === [] ? 1 : 0;
            $services[] = [
                'id'          => (int) $row['id'],
                'source'      => (string) $row['source'],
                'ip'          => $ip,
                'port'        => (int) $row['port'],
                'transport'   => (string) $row['transport'],
                'service'     => trim((string) $row['service'] . ' ' . (string) $row['product']),
                'hostnames'   => $names,
                'vulns'       => array_values(array_filter(explode(',', (string) $row['vulns']))),
                'observed_at' => $row['observed_at'] !== null
                    ? (string) Html::convDateTime((string) $row['observed_at'])
                    : '',
                'assets'      => array_values($unique),
            ];
        }
        usort(
            $services,
            static fn (array $a, array $b): int => [$a['assets'] !== [], $a['ip'], $a['port']]
                <=> [$b['assets'] !== [], $b['ip'], $b['port']]
        );

        return ['hosts' => $hosts, 'services' => $services, 'summary' => $summary];
    }

    /**
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        return self::overview() + [
            'domains'          => self::domainRows(),
            'enabled'          => self::isEnabled(),
            'action'           => self::getSearchURL(),
            'can_manage'       => self::canManage(),
            'verdicts'         => self::verdictInfos(),
            'sources'          => self::sourceInfos(),
            'service_name'     => self::SERVICE_NAME,
            'service_url'      => self::SERVICE_URL,
            'settings_url'     => (bool) Session::haveRight('config', UPDATE)
                ? ConfigTabs::anchorUrl(AttackSurfaceBlock::ANCHOR)
                : '',
            'max_upload_label' => \Toolbox::getSize(self::maxUploadBytes()),
            'appliance_form'   => Appliance::canCreate() ? Appliance::getFormURL() : '',
            'flow_form'        => NetworkFlow::canCreate() ? NetworkFlow::getFormURL() : '',
            'uptime_kuma_url'  => UptimeKumaMonitoring::canView() ? UptimeKumaMonitoring::getSearchURL() : '',
            'docker_active'    => Plugin::isPluginActive('dockerinventory'),
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/attack_surface.html.twig', self::pageData());
    }

    /**
     * Taille au plus d'un fichier importé : la plus petite des limites de PHP et du plugin.
     */
    public static function maxUploadBytes(): int
    {
        return min(Rules::MAX_IMPORT_BYTES, ConfigurationCompliance::maxUploadBytes());
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve des mesures A.5.9, A.8.20 et A.8.22 : noms publiés et services exposés rapprochés de
     * l'inventaire. Null si la mesure n'est pas concernée, sans droit, ou si rien n'a été découvert
     * ni importé.
     *
     * @return array{sources: list<array<string, mixed>>}|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !self::canView()) {
            return null;
        }
        $summary = self::overview()['summary'];
        if ($summary['hosts'] === 0 && $summary['services'] === 0) {
            return null;
        }
        $source = [
            'key'    => 'attack_surface',
            'icon'   => self::getIcon(),
            'label'  => self::getTypeName(),
            'badges' => [
                [
                    'color' => 'primary',
                    'icon'  => 'ti ti-world-www',
                    'text'  => sprintf(__('%d published name(s) found', 'grcmanager'), $summary['hosts']),
                ],
                [
                    'color' => $summary['unknown'] > 0 ? 'danger' : 'success',
                    'icon'  => 'ti ti-alert-octagon',
                    'text'  => sprintf(__('%d unknown to the inventory', 'grcmanager'), $summary['unknown']),
                ],
            ],
            'note'   => '',
            'url'    => self::getSearchURL(),
            'link'   => __('View the details', 'grcmanager'),
        ];
        if ($summary['services'] > 0) {
            $source['badges'][] = [
                'color' => $summary['unknown_services'] > 0 ? 'warning' : 'success',
                'icon'  => 'ti ti-plug',
                'text'  => sprintf(
                    __('%1$d exposed service(s) imported, %2$d without a known asset', 'grcmanager'),
                    $summary['services'],
                    $summary['unknown_services']
                ),
            ];
        }

        return ['sources' => [$source]];
    }
}
