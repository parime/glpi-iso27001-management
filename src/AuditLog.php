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

use CommonGLPI;
use DBmysql;
use Entity;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Services\Audit\AuditEntity;
use GlpiPlugin\Grcmanager\Services\Incident\AuditChain;
use Session;

/**
 * Issue #371 : journal d'audit infalsifiable des incidents de sécurité. Écriture seule : aucune
 * entrée n'est modifiée ni supprimée par le plugin (pas même à la désinstallation), chaque entrée
 * est chaînée à la précédente par SHA-256 (voir AuditChain).
 *
 * Lecture réservée au droit des registres sensibles, et aux entités de la session : une entrée sans
 * entité (réglage global, entrée antérieure à cette information) demande l'accès récursif à l'entité
 * racine. La vérification de la chaîne porte toujours sur tout le journal.
 */
class AuditLog extends CommonGLPI
{
    public const RIGHTNAME = 'plugin_grcmanager_sensitive';

    private const LOCK = 'grcmanager_auditlog';

    /** Attente maximale du verrou du journal, en secondes. */
    private const LOCK_WAIT = 30;

    /** @var list<list<array<string, mixed>>> entrées en attente, une liste par transaction en cours */
    private static array $held = [];

    public static function getTable(): string
    {
        return 'glpi_plugin_grcmanager_auditlogs';
    }

    public static function getTypeName($nb = 0)
    {
        return __('Security audit log', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-certificate';
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/auditlog.php';
    }

    /**
     * @return array<string, string>
     */
    public static function getActions(): array
    {
        return [
            'view'          => __('Consultation', 'grcmanager'),
            'create'        => __('Creation', 'grcmanager'),
            'update'        => __('Modification', 'grcmanager'),
            'delete'        => __('Moved to the trash', 'grcmanager'),
            'restore'       => __('Restoration', 'grcmanager'),
            'purge'         => __('Permanent deletion', 'grcmanager'),
            'add_link'      => __('Item added', 'grcmanager'),
            'remove_link'   => __('Item removed', 'grcmanager'),
            'export'        => __('Export or print', 'grcmanager'),
            'import'        => __('Import', 'grcmanager'),
            'verify'        => __('Integrity check', 'grcmanager'),
            'seal'          => __('Evidence sealed', 'grcmanager'),
            'config_change' => __('Module settings changed', 'grcmanager'),
            'rights_change' => __('Access rights changed', 'grcmanager'),
            'access_denied' => __('Access denied', 'grcmanager'),
            // Issue #378 : acceptation formelle d'un risque au-dessus de l'appétence.
            'risk_acceptance' => __('Formal risk acceptance', 'grcmanager'),
            // Issue #611 : approbation des politiques de sécurité par la direction.
            'approval_request'  => __('Approval requested', 'grcmanager'),
            'approval_decision' => __('Approval decision', 'grcmanager'),
            // Issue #775, lot 2 : revue périodique tracée d'une procédure d'exploitation.
            'review'            => __('Periodic review recorded', 'grcmanager'),
            // Issue #1449 : renouvellement d'une preuve proposé par sa source surveillée, accepté ou écarté.
            'evidence_renewal'  => __('Evidence renewal from a watched source', 'grcmanager'),
            // Issue #1824 : anonymisation d'un compte GLPI sur une demande d'effacement (RGPD, article 17).
            'gdpr_erasure'      => __('Personal data erased (GDPR)', 'grcmanager'),
            // Issue #1897 : alerte de crise lancée, appel d'un suppléant, réponse, fin.
            'crisis_alert'      => _n('Crisis alert', 'Crisis alerts', 1, 'grcmanager'),
            // Issue #1905 : feuilles de travail d'un audit validées par un relecteur, rouvertes avec un motif.
            AuditWorksheetReview::ACTION_REVIEW => __('Audit worksheet reviewed', 'grcmanager'),
            AuditWorksheetReview::ACTION_REOPEN => __('Audit worksheet reopened', 'grcmanager'),
            // Issue #1907 : documents mis à la corbeille ou comptes anonymisés à leur échéance.
            'retention_disposal' => __('Due data disposed of (GDPR)', 'grcmanager'),
            // État des services : panne, perturbation, maintenance, retour au vert (manuel ou automatique).
            ServiceStatus::AUDIT_ACTION => __('Service state changed', 'grcmanager'),
            // Issue #1873 : toute action écrite au journal a un libellé (AuditLogLabelsTest).
            'add'                             => __('Entry added from a report or a detection', 'grcmanager'),
            'approval_withdraw'               => __('Approval request withdrawn', 'grcmanager'),
            'continuity_plan_test'            => __('Plan test', 'grcmanager'),
            'custom_assessment_create'        => __('Custom framework assessment created', 'grcmanager'),
            'custom_framework_import'         => __('Custom framework imported', 'grcmanager'),
            'custom_framework_profile_import' => __('Framework profile imported', 'grcmanager'),
            'custom_framework_purge'          => __('Custom framework deleted', 'grcmanager'),
            'delegated_decision'              => __('Delegated decision', 'grcmanager'),
            'framework_mapping_delete'        => __('Correspondence table removed', 'grcmanager'),
            'framework_mapping_import'        => __('Correspondence table imported', 'grcmanager'),
            'framework_projection_copy'       => __('Assessment copied to another framework', 'grcmanager'),
            'link'                            => __('Link added', 'grcmanager'),
            'unlink'                          => __('Link removed', 'grcmanager'),
            'project_signoff'                 => __('Security sign-off of a project', 'grcmanager'),
            'risk_profile'                    => __('Risk profile rights applied', 'grcmanager'),
            'ticket_create'                   => __('Ticket created', 'grcmanager'),
        ];
    }

    /**
     * Ajoute une entrée. Ne lève jamais d'exception : un échec du journal ne doit pas bloquer le
     * travail sur l'incident.
     *
     * @param array<string, mixed> $details
     * @param int|null $entitiesId entité concernée ; null : celle de l'élément ou de l'incident
     *     (AuditEntity), à préciser quand l'élément est déjà supprimé
     */
    public static function record(
        string $action,
        string $itemtype = '',
        int $itemsId = 0,
        int $incidentId = 0,
        string $result = 'success',
        array $details = [],
        ?int $entitiesId = null
    ): bool {
        try {
            $entry = [
                'date'          => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                'users_id'      => (int) Session::getLoginUserID(),
                // « Prendre l'identité » : l'utilisateur réel derrière l'identité prise.
                'users_id_real' => Session::isImpersonateActive() ? (int) ($_SESSION['impersonator_id'] ?? 0) : 0,
                'profiles_id'   => (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0),
                'action'        => mb_substr($action, 0, 32),
                'itemtype'      => mb_substr($itemtype, 0, 100),
                'items_id'      => $itemsId,
                'plugin_grcmanager_securityincidents_id' => $incidentId,
                'ip'            => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
                'result'        => $result === 'denied' ? 'denied' : 'success',
                'details'       => $details === [] ? '' : (string) json_encode($details, JSON_UNESCAPED_UNICODE),
                'entities_id'   => $entitiesId ?? self::entityOf($action, $itemtype, $itemsId, $incidentId),
                'chain_version' => AuditChain::VERSION,
            ];
            $depth = count(self::$held);
            if ($depth > 0) {
                self::$held[$depth - 1][] = $entry;

                return true;
            }

            return self::append($entry);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function entityOf(string $action, string $itemtype, int $itemsId, int $incidentId): ?int
    {
        // Export d'une liste : rattaché à l'entité où la personne travaille.
        if ($action === 'export' && $itemsId === 0 && $incidentId === 0 && $itemtype !== 'Config') {
            return isset($_SESSION['glpiactive_entity']) ? (int) $_SESSION['glpiactive_entity'] : null;
        }

        return AuditEntity::of($itemtype, $itemsId, $incidentId);
    }

    /**
     * Début d'une transaction (SourceLock) : les entrées suivantes attendent sa fin. Écrites pendant la
     * transaction, elles suivraient une entrée que les autres requêtes ne voient pas encore.
     */
    public static function hold(): void
    {
        self::$held[] = [];
    }

    /**
     * Fin de la transaction : validée, ses entrées sont enregistrées (ou rejoignent la transaction qui la
     * contient) ; annulée, seuls les refus restent tracés, le reste n'a pas eu lieu.
     */
    public static function release(bool $committed): void
    {
        $entries = array_pop(self::$held) ?? [];
        if (!$committed) {
            $entries = array_values(array_filter(
                $entries,
                static fn (array $entry): bool => $entry['result'] === 'denied'
            ));
        }
        $depth = count(self::$held);
        if ($depth > 0) {
            array_push(self::$held[$depth - 1], ...$entries);

            return;
        }
        foreach ($entries as $entry) {
            try {
                self::append($entry);
            } catch (\Throwable) {
                // Comme record() : un échec du journal ne bloque jamais le travail.
            }
        }
    }

    /**
     * Chaîne l'entrée à la dernière et l'enregistre, un processus à la fois : deux entrées qui suivraient
     * la même empreinte feraient échouer la vérification.
     *
     * @param array<string, mixed> $entry
     */
    private static function append(array $entry): bool
    {
        global $DB;

        $locked = self::waitForLock();
        try {
            $last = $DB->request([
                'SELECT' => ['hash'],
                'FROM'   => self::getTable(),
                'ORDER'  => 'id DESC',
                'LIMIT'  => 1,
            ])->current();
            $entry['prev_hash'] = (string) ($last['hash'] ?? AuditChain::GENESIS);
            $entry['hash'] = AuditChain::hash($entry['prev_hash'], $entry);

            return (bool) $DB->insert(self::getTable(), $entry);
        } finally {
            if ($locked) {
                $DB->releaseLock(self::LOCK);
            }
        }
    }

    /**
     * DBmysql::getLock() n'attend pas ; ici la base fait attendre chaque connexion, dans l'ordre d'arrivée.
     * Au bout de LOCK_WAIT secondes, l'entrée est écrite malgré tout plutôt que perdue.
     */
    private static function waitForLock(): bool
    {
        global $DB;

        $name = DBmysql::quoteValue($DB->dbdefault . '.' . self::LOCK);
        $lock = "GET_LOCK($name, " . self::LOCK_WAIT . ') AS ' . DBmysql::quoteName('ok');
        $row = $DB->request([
            'SELECT' => [new QueryExpression($lock)],
            'FROM'   => new QueryExpression('DUAL'),
        ])->current();

        return (int) ($row['ok'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{from: string, to: string, action: string, result: string, incident: int, ip: string}
     */
    public static function filtersFrom(array $input): array
    {
        $date = static fn ($value): string
            => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) ? (string) $value : '';

        $action = (string) ($input['action'] ?? '');
        $result = (string) ($input['result'] ?? '');

        return [
            'from'     => $date($input['from'] ?? ''),
            'to'       => $date($input['to'] ?? ''),
            'action'   => array_key_exists($action, self::getActions()) ? $action : '',
            'result'   => in_array($result, ['success', 'denied'], true) ? $result : '',
            'incident' => max(0, (int) ($input['incident'] ?? 0)),
            'ip'       => mb_substr(trim((string) ($input['ip'] ?? '')), 0, 45),
        ];
    }

    /**
     * Vrai si la session peut lire tout le journal : une seule entité dans GLPI, ou accès récursif à
     * l'entité racine avec toutes les entités sélectionnées.
     */
    public static function isWholeLogVisible(): bool
    {
        return self::entityCriteria() === [];
    }

    /**
     * Entrées des entités de la session ; celles sans entité, avec l'accès récursif à l'entité racine.
     *
     * @return array<int|string, mixed>
     */
    private static function entityCriteria(): array
    {
        $count = countElementsInTable(Entity::getTable());
        if ($count <= 1) {
            return [];
        }
        $active = array_values(array_map('intval', $_SESSION['glpiactiveentities'] ?? []));
        // Liste vide : aucune entrée (-1 n'existe pas), jamais toutes.
        $where = ['entities_id' => $active === [] ? [-1] : $active];
        if (!self::hasRecursiveRootAccess()) {
            return [$where];
        }

        return count(array_unique($active)) >= $count ? [] : [['OR' => [$where, ['entities_id' => null]]]];
    }

    /** Profil actif donné sur l'entité racine avec ses sous-entités, quelle que soit la sélection en cours. */
    private static function hasRecursiveRootAccess(): bool
    {
        foreach ($_SESSION['glpiactiveprofile']['entities'] ?? [] as $entity) {
            if ((int) ($entity['id'] ?? -1) === 0 && !empty($entity['is_recursive'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{from: string, to: string, action: string, result: string, incident: int, ip: string} $filters
     * @return array<int|string, mixed>
     */
    public static function criteria(array $filters): array
    {
        $where = self::entityCriteria();
        // Issue #1899 : l'existence et le nombre des demandes d'autorités restent réservés au droit du registre.
        // Ces lignes restent dans la chaîne et dans sa vérification.
        if (!Session::haveRight(DataDisclosure::RIGHTNAME, READ)) {
            $where[] = ['NOT' => ['itemtype' => DataDisclosure::class]];
        }
        if ($filters['from'] !== '') {
            $where[] = ['date' => ['>=', $filters['from'] . ' 00:00:00']];
        }
        if ($filters['to'] !== '') {
            $where[] = ['date' => ['<=', $filters['to'] . ' 23:59:59']];
        }
        foreach (['action', 'result', 'ip'] as $field) {
            if ($filters[$field] !== '') {
                $where[$field] = $filters[$field];
            }
        }
        if ($filters['incident'] > 0) {
            $where['plugin_grcmanager_securityincidents_id'] = $filters['incident'];
        }

        return $where;
    }

    /**
     * Libellé de l'objet d'une ligne. Certains types journalisés ne sont pas des objets GLPI
     * (AdAttackPath, services) : sans getTypeName(), on affiche le nom court de la classe au lieu
     * d'une erreur 500 sur la page du journal.
     */
    public static function objectLabel(string $itemtype, int $itemsId): string
    {
        if ($itemtype === '' || !class_exists($itemtype)) {
            return '';
        }
        $label = method_exists($itemtype, 'getTypeName')
            ? (string) $itemtype::getTypeName(1)
            : substr((string) strrchr('\\' . $itemtype, '\\'), 1);

        return $label . ($itemsId > 0 ? ' #' . $itemsId : '');
    }

    /**
     * Lignes prêtes à afficher (noms d'utilisateurs et de profils, objet, lien vers l'incident).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function present(array $rows): array
    {
        $names = [];
        $name = static function (int $id) use (&$names): string {
            if ($id <= 0) {
                return '';
            }

            return $names[$id] ??= getUserName($id);
        };
        foreach ($rows as &$row) {
            $row['user'] = $name((int) $row['users_id']);
            $row['real_user'] = $name((int) $row['users_id_real']);
            $row['profile'] = (int) $row['profiles_id'] > 0
                ? \Dropdown::getDropdownName('glpi_profiles', (int) $row['profiles_id'])
                : '';
            // Sans adresse, l'entrée vient d'une action automatique ou d'une commande du serveur.
            $row['ip_label'] = ($row['ip'] ?? '') === 'cli'
                ? __('Command line', 'grcmanager')
                : (string) ($row['ip'] ?? '');
            $itemtype = (string) $row['itemtype'];
            $row['object'] = $row['action'] === ServiceStatus::AUDIT_ACTION
                ? ServiceStatus::auditLabel((string) $row['details'])
                : self::objectLabel($itemtype, (int) $row['items_id']);
            $incidentId = (int) $row['plugin_grcmanager_securityincidents_id'];
            $row['incident_url'] = $incidentId > 0
                ? \PluginGrcmanagerSecurityIncident::getFormURLWithID($incidentId)
                : '';
        }

        return $rows;
    }

    /**
     * Limite de l'export CSV, affichée à tout le monde sur la page et dans son aide, quels que soient les
     * droits : elle ne dit jamais si des lignes manquent dans l'export de la personne.
     */
    public static function exportNotice(): string
    {
        return __(
            'The CSV export only contains the entries that your filters and your rights let you see, so the chain '
                . 'cannot be checked in this file. The "Check integrity" button checks the whole log.',
            'grcmanager'
        );
    }

    /**
     * Portée de la liste, quand la session ne peut pas lire tout le journal ; vide sinon.
     */
    public static function scopeNotice(): string
    {
        return self::isWholeLogVisible() ? '' : __(
            'This page lists the entries of the entities selected in your session. Entries without a known entity '
                . '(general settings, entries written before the entity was recorded) require recursive access to '
                . 'the root entity.',
            'grcmanager'
        );
    }

    /**
     * Les empreintes ne sortent qu'avec tout le journal : ailleurs, elles ne servent à aucune vérification
     * et dépendent des entrées des autres entités.
     *
     * Les libellés suivent la langue de la personne ; les codes enregistrés, stables, ferment la ligne pour
     * les scripts et les SIEM : action, type d'élément, résultat.
     *
     * @return list<string>
     */
    public static function csvHeaders(): array
    {
        $headers = [
            'id', __('Date', 'grcmanager'), __('User', 'grcmanager'), __('Real user (impersonation)', 'grcmanager'),
            __('Profile', 'grcmanager'), __('Action', 'grcmanager'), __('Item type', 'grcmanager'),
            __('Identifier', 'grcmanager'),
            __('Incident', 'grcmanager'), 'IP', __('Result', 'grcmanager'), __('Details', 'grcmanager'),
        ];

        $hashes = self::isWholeLogVisible()
            ? [__('Fingerprint of the previous entry', 'grcmanager'), __('Fingerprint', 'grcmanager')]
            : [];

        return [
            ...$headers, ...$hashes, __('Action code', 'grcmanager'), __('Item type code', 'grcmanager'),
            __('Result code', 'grcmanager'),
        ];
    }

    /** Libellés gardés par langue : l'export en demande un par ligne. */
    private static function actionLabel(string $action): string
    {
        static $labels = [];
        $language = (string) ($_SESSION['glpilanguage'] ?? '');
        $labels[$language] ??= self::getActions();

        return $labels[$language][$action] ?? $action;
    }

    /**
     * @param array<string, mixed> $row
     * @param bool|null $wholeLog isWholeLogVisible(), calculé une fois par l'appelant pour toutes les lignes
     * @return list<string>
     */
    public static function csvRow(array $row, ?bool $wholeLog = null): array
    {
        $presented = self::present([$row])[0];
        $hashes = $wholeLog ?? self::isWholeLogVisible() ? [$row['prev_hash'], $row['hash']] : [];

        return array_map('strval', [
            $row['id'], $row['date'], $presented['user'], $presented['real_user'], $presented['profile'],
            self::actionLabel((string) $row['action']),
            self::objectLabel((string) $row['itemtype'], 0), $row['items_id'],
            $row['plugin_grcmanager_securityincidents_id'], $presented['ip_label'],
            $row['result'] === 'denied' ? __('Denied', 'grcmanager') : __('Allowed', 'grcmanager'),
            $row['details'], ...$hashes, $row['action'], $row['itemtype'], $row['result'],
        ]);
    }

    /**
     * Vérifie toute la chaîne, par paquets ; la vérification est elle-même tracée.
     *
     * @return array{valid: bool, checked: int, broken_id: ?int, last_hash: string}
     */
    public static function verifyAll(): array
    {
        global $DB;

        $previous = AuditChain::GENESIS;
        $checked = 0;
        $lastId = 0;
        do {
            $rows = iterator_to_array($DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['id' => ['>', $lastId]],
                'ORDER' => 'id ASC',
                'LIMIT' => 5000,
            ]), false);
            $result = AuditChain::verify($rows, $previous);
            $checked += $result['checked'];
            if (!$result['valid']) {
                $result['checked'] = $checked;
                self::record('verify', '', 0, 0, 'success', ['valid' => false, 'broken_id' => $result['broken_id']]);

                return $result;
            }
            $previous = $result['last_hash'];
            $lastId = $rows === [] ? $lastId : (int) end($rows)['id'];
        } while (count($rows) === 5000);

        self::record('verify', '', 0, 0, 'success', ['valid' => true, 'checked' => $checked]);

        return ['valid' => true, 'checked' => $checked, 'broken_id' => null, 'last_hash' => $previous];
    }
}
