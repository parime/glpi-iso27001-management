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
use DBmysql;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Config\Block\SupplierReportBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SupplierReportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Risk\ReportedRiskRules;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierPortalRules as Portal;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use Html;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;
use Session;
use Supplier;

/**
 * Issue #1445 : signalement de risques et d'incidents par les fournisseurs et les partenaires.
 *
 * Fonction désactivée par défaut (onglet Général de la configuration, à côté du lien des
 * questionnaires). Sur la fiche Fournisseur de GLPI, onglet « Signalements du fournisseur » : lien
 * propre à ce fournisseur (jeton de 32 octets dont seule l'empreinte est gardée, expiration, nombre
 * d'envois limité, révocation). La page publique (front/supplierreport.public.php) ne demande qu'un
 * titre, une description, une gravité ressentie et un contact facultatif ; aucune pièce jointe. Le
 * fournisseur et l'entité viennent du lien, jamais du formulaire.
 *
 * Ce qui est reçu est une déclaration à trier, jamais une donnée qui compte d'elle-même : ni preuve,
 * ni risque ou incident créé automatiquement, ni modification d'un objet existant. Le RSSI la trie
 * dans « Gestion > Sécurité des fournisseurs > Signalements des fournisseurs » : risque fournisseur
 * créé, incident de sécurité créé, rattachement à un risque fournisseur existant (non modifié) ou
 * rejet motivé, sur clic. Création, révocation, accès, envoi et décision vont au journal d'audit.
 */
class SupplierReport extends CommonGLPI
{
    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    /** Limites de la page publique, les mêmes que le lien des questionnaires (issue #865). */
    public const LIMIT_IP = SupplierEvaluationLink::LIMIT_IP;
    public const LIMIT_TOKEN = SupplierEvaluationLink::LIMIT_TOKEN;
    public const LIMIT_BAD_TOKEN = SupplierEvaluationLink::LIMIT_BAD_TOKEN;

    private const SESSION_KEY = 'grcmanager_supplier_report_link_once';

    public static function getTypeName($nb = 0)
    {
        return _n('Supplier report', 'Supplier reports', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-speakerphone';
    }

    public static function getTable($classname = null)
    {
        return Tables::REPORTS;
    }

    /** File de tri et onglet du fournisseur : lecture du registre des risques fournisseurs. */
    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /** Créer un lien et trier : créer et modifier les risques fournisseurs, en plus de les lire. */
    public static function canTriage(): bool
    {
        return self::canView()
            && (bool) Session::haveRight(self::RIGHTNAME, CREATE)
            && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/supplierreport.php';
    }

    public static function getMenuContent()
    {
        if (!self::isEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues('plugin:grcmanager', [Tables::CONFIG_KEY]);

        return !empty($values[Tables::CONFIG_KEY]);
    }

    public static function setEnabled(bool $enabled): void
    {
        Config::setConfigurationValues('plugin:grcmanager', [Tables::CONFIG_KEY => $enabled ? 1 : 0]);
        AuditLog::record('config_change', self::class, 0, 0, 'success', [Tables::CONFIG_KEY => $enabled ? 1 : 0]);
    }

    public static function publicURL(string $token): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . '/plugins/grcmanager/front/supplierreport.public.php?t=' . $token;
    }

    /**
     * Libellé, couleur et icône de chaque statut.
     *
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function statusStyles(): array
    {
        return [
            Rules::STATUS_NEW              => [
                'label' => __('To triage', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-hourglass',
            ],
            Rules::STATUS_RISK_CREATED     => [
                'label' => __('Supplier risk created', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-truck',
            ],
            Rules::STATUS_INCIDENT_CREATED => [
                'label' => __('Security incident created', 'grcmanager'),
                'class' => 'bg-orange-subtle text-orange-emphasis',
                'icon'  => 'ti-flame',
            ],
            Rules::STATUS_MERGED           => [
                'label' => __('Linked to an existing supplier risk', 'grcmanager'),
                'class' => 'bg-info-subtle text-info-emphasis',
                'icon'  => 'ti-git-merge',
            ],
            Rules::STATUS_REJECTED         => [
                'label' => __('Rejected with a reason', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function kindStyles(): array
    {
        return [
            Rules::KIND_RISK     => [
                'label' => __('Risk', 'grcmanager'),
                'class' => 'bg-yellow-subtle text-yellow-emphasis',
                'icon'  => 'ti-alert-triangle',
            ],
            Rules::KIND_INCIDENT => [
                'label' => __('Incident', 'grcmanager'),
                'class' => 'bg-red-subtle text-red-emphasis',
                'icon'  => 'ti-flame',
            ],
        ];
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            Rules::ERROR_KIND                 => __('Choose whether you report a risk or an incident.', 'grcmanager'),
            Rules::ERROR_NAME_REQUIRED        => __('Give your report a short title.', 'grcmanager'),
            Rules::ERROR_NAME_TOO_LONG        => __('The title is too long (255 characters at most).', 'grcmanager'),
            Rules::ERROR_DESCRIPTION_REQUIRED => __('Describe what you noticed.', 'grcmanager'),
            Rules::ERROR_DESCRIPTION_TOO_LONG => sprintf(
                __('The description is too long (%d characters at most).', 'grcmanager'),
                Rules::DESCRIPTION_MAX
            ),
            Rules::ERROR_CONTACT_TOO_LONG     => __('The contact is too long (255 characters at most).', 'grcmanager'),
            Rules::ERROR_UNKNOWN_DECISION     => __('Unknown decision.', 'grcmanager'),
            Rules::ERROR_ALREADY_DECIDED      => __('This report has already been triaged.', 'grcmanager'),
            Rules::ERROR_REASON_REQUIRED      => __('Give the reason for the rejection.', 'grcmanager'),
            Rules::ERROR_REASON_TOO_LONG      => __('The message is too long.', 'grcmanager'),
            Rules::ERROR_RISK_REQUIRED        => __(
                'Choose the existing supplier risk to link this report to.',
                'grcmanager'
            ),
            default                           => __('You cannot do this on this report.', 'grcmanager'),
        };
    }

    /* ------------------------------------------------------------------ */
    /* Liens                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Fournisseur que la session peut lire, ou null.
     */
    private static function visibleSupplier(int $suppliersId): ?Supplier
    {
        $supplier = new Supplier();
        if ($suppliersId <= 0 || !$supplier->can($suppliersId, READ)) {
            return null;
        }
        if (!empty($supplier->fields['is_deleted'])) {
            return null;
        }

        return $supplier;
    }

    /**
     * Crée un lien pour le fournisseur, dans l'entité active, et renvoie le jeton en clair (seule
     * fois où il existe), ou null si la fonction est désactivée ou le droit manque.
     */
    public static function createLink(int $suppliersId, mixed $days, mixed $uses): ?string
    {
        global $DB;

        $entityId = (int) Session::getActiveEntity();
        if (
            !self::isEnabled() || !self::canTriage() || self::visibleSupplier($suppliersId) === null
            || !Session::haveAccessToEntity($entityId)
        ) {
            return null;
        }
        $token = Portal::generateToken();
        $days = Rules::normalizeDays($days);
        $uses = Rules::normalizeUses($uses);
        $DB->insert(Tables::LINKS, [
            'entities_id'     => $entityId,
            'suppliers_id'    => $suppliersId,
            'token_hash'      => Portal::hashToken($token),
            'max_uses'        => $uses,
            'date_expiration' => date('Y-m-d H:i:s', (int) strtotime('+' . $days . ' days')),
            'users_id'        => (int) Session::getLoginUserID(),
            'date_creation'   => date('Y-m-d H:i:s'),
        ]);
        $linkId = (int) $DB->insertId();
        AuditLog::record('create', self::class, $linkId, 0, 'success', [
            'event' => 'link', 'supplier' => $suppliersId, 'days' => $days, 'max_uses' => $uses,
        ]);
        $_SESSION[self::SESSION_KEY] = ['supplier' => $suppliersId, 'token' => $token];

        return $token;
    }

    /**
     * Lien $linkId du fournisseur, s'il est dans les entités de la session.
     *
     * @return array<string, mixed>|null
     */
    public static function link(int $linkId): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => Tables::LINKS, 'WHERE' => ['id' => $linkId], 'LIMIT' => 1])->current();

        return is_array($row) && Session::haveAccessToEntity((int) $row['entities_id']) ? $row : null;
    }

    public static function revokeLink(int $linkId): bool
    {
        global $DB;

        $link = self::link($linkId);
        if (!self::canTriage() || $link === null) {
            return false;
        }
        $DB->update(Tables::LINKS, [
            'is_revoked'      => 1,
            'date_revoked'    => date('Y-m-d H:i:s'),
            'users_id_revoke' => (int) Session::getLoginUserID(),
        ], ['id' => $linkId, 'is_revoked' => 0]);
        if ($DB->affectedRows() < 1) {
            return false;
        }
        AuditLog::record('update', self::class, $linkId, 0, 'success', [
            'event' => 'revoked', 'supplier' => (int) $link['suppliers_id'],
        ]);

        return true;
    }

    /**
     * Liens du fournisseur dans les entités de la session, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function links(int $suppliersId): array
    {
        global $DB;

        $where = ['suppliers_id' => $suppliersId] + getEntitiesRestrictCriteria(Tables::LINKS, '', '', false);
        $rows = [];
        foreach ($DB->request(['FROM' => Tables::LINKS, 'WHERE' => $where, 'ORDER' => 'id DESC']) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    private static function pullForDisplay(int $suppliersId): ?string
    {
        $once = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($once) || (int) ($once['supplier'] ?? 0) !== $suppliersId) {
            return null;
        }
        unset($_SESSION[self::SESSION_KEY]);

        return Portal::isWellFormed($once['token'] ?? null) ? (string) $once['token'] : null;
    }

    /**
     * Lien d'un jeton bien formé, ou null (recherche par l'empreinte : le jeton en clair n'est
     * jamais gardé).
     *
     * @return array<string, mixed>|null
     */
    public static function findByToken(mixed $token): ?array
    {
        global $DB;

        if (!Portal::isWellFormed($token)) {
            return null;
        }
        $hash = Portal::hashToken((string) $token);
        $row = $DB->request(['FROM' => Tables::LINKS, 'WHERE' => ['token_hash' => $hash], 'LIMIT' => 1])->current();

        return is_array($row) && hash_equals((string) $row['token_hash'], $hash) ? $row : null;
    }

    /**
     * État d'un lien (actif, expiré, révoqué, épuisé), fermé si le fournisseur a été supprimé.
     *
     * @param array<string, mixed> $link
     */
    public static function linkStatus(array $link): string
    {
        $supplier = new Supplier();
        $gone = !$supplier->getFromDB((int) $link['suppliers_id']) || !empty($supplier->fields['is_deleted']);

        return Portal::status($link, date('Y-m-d H:i:s'), $gone);
    }

    /* ------------------------------------------------------------------ */
    /* Page publique                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * Traitement de la page publique, sans session GLPI : code HTTP et données du gabarit. Le jeton
     * CSRF d'un envoi est contrôlé par GLPI avant ce code.
     *
     * @param array<mixed> $post
     * @return array{status: int, data: array<string, mixed>}
     */
    public static function portalResponse(string $method, mixed $token, array $post, string $ip): array
    {
        if (!self::isEnabled()) {
            return ['status' => 404, 'data' => []];
        }
        if (!SupplierEvaluationLink::hit('report-ip|' . $ip, self::LIMIT_IP)) {
            return ['status' => 429, 'data' => ['state' => 'limit']];
        }
        $link = self::findByToken($token);
        if ($link === null) {
            if (!SupplierEvaluationLink::hit('report-bad|' . $ip, self::LIMIT_BAD_TOKEN)) {
                return ['status' => 429, 'data' => ['state' => 'limit']];
            }
            AuditLog::record('access_denied', self::class, 0, 0, 'denied', [
                'reason' => 'unknown_token', 'public' => 1,
            ]);

            return ['status' => 404, 'data' => []];
        }
        if (!SupplierEvaluationLink::hit('report-token|' . (string) $link['token_hash'], self::LIMIT_TOKEN)) {
            return ['status' => 429, 'data' => ['state' => 'limit']];
        }
        $status = self::linkStatus($link);
        if ($status !== Portal::STATUS_ACTIVE) {
            AuditLog::record('access_denied', self::class, (int) $link['id'], 0, 'denied', [
                'reason' => $status, 'public' => 1,
            ]);

            return ['status' => 410, 'data' => ['state' => 'closed']];
        }
        $token = (string) $token;
        if ($method !== 'POST') {
            self::recordAccess($link);

            return ['status' => 200, 'data' => self::portalData($link, $token, [], [])];
        }
        $collected = Rules::collect($post);
        if ($collected['errors'] !== []) {
            $errors = array_map([self::class, 'errorMessage'], $collected['errors']);
            // Issue #663 : chaque message relié à son champ (champ => message).
            $fields = array_combine(array_map([Rules::class, 'errorField'], $collected['errors']), $errors);

            return ['status' => 422, 'data' => self::portalData($link, $token, $collected['values'], $errors)
                + ['field_errors' => $fields]];
        }
        if (self::submit($link, $collected['values']) <= 0) {
            return ['status' => 410, 'data' => ['state' => 'closed']];
        }

        return ['status' => 200, 'data' => ['state' => 'sent']];
    }

    /**
     * @param array<string, mixed> $link
     */
    private static function recordAccess(array $link): void
    {
        global $DB;

        $DB->update(Tables::LINKS, [
            'access_count'     => new QueryExpression(DBmysql::quoteName('access_count') . ' + 1'),
            'date_last_access' => date('Y-m-d H:i:s'),
        ], ['id' => (int) $link['id']]);
        AuditLog::record('view', self::class, (int) $link['id'], 0, 'success', ['public' => 1]);
    }

    /**
     * Données de la page publique : ni entité, ni utilisateur, ni nom du fournisseur.
     *
     * @param array<string, mixed>  $link
     * @param array<string, string> $values
     * @param list<string>          $errors
     * @return array<string, mixed>
     */
    private static function portalData(array $link, string $token, array $values, array $errors): array
    {
        $severities = [];
        foreach (ReportedRisk::severityStyles() as $key => $style) {
            $severities[$key] = $style['label'];
        }

        return [
            'state'           => 'form',
            'token'           => $token,
            'values'          => $values + [
                'kind' => '', 'name' => '', 'description' => '', 'severity' => '', 'contact' => '',
            ],
            'errors'          => $errors,
            'severities'      => $severities,
            'date_expiration' => Html::convDateTime((string) $link['date_expiration']),
            'remaining'       => max(0, (int) $link['max_uses'] - (int) $link['uses']),
            'name_max'        => Rules::NAME_MAX,
            'description_max' => Rules::DESCRIPTION_MAX,
            'contact_max'     => Rules::CONTACT_MAX,
        ];
    }

    /**
     * Enregistre la déclaration, à trier, et compte un envoi du lien. Le fournisseur et l'entité
     * viennent du lien. Renvoie l'id de la déclaration, 0 si le lien a été épuisé ou révoqué
     * entre-temps (deux envois simultanés).
     *
     * @param array<string, mixed>                                                     $link
     * @param array{kind: string, name: string, description: string, severity: string, contact: string} $values
     */
    public static function submit(array $link, array $values): int
    {
        global $DB;

        $DB->update(Tables::LINKS, ['uses' => (int) $link['uses'] + 1], [
            'id' => (int) $link['id'], 'uses' => (int) $link['uses'], 'is_revoked' => 0,
        ]);
        if ($DB->affectedRows() < 1) {
            return 0;
        }
        $DB->insert(Tables::REPORTS, [
            'entities_id'   => (int) $link['entities_id'],
            'suppliers_id'  => (int) $link['suppliers_id'],
            Tables::LINK_FK => (int) $link['id'],
            'kind'          => $values['kind'],
            'name'          => $values['name'],
            'description'   => $values['description'],
            'severity'      => $values['severity'],
            'contact'       => $values['contact'],
            'status'        => Rules::STATUS_NEW,
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $reportId = (int) $DB->insertId();
        AuditLog::record('import', self::class, (int) $link['id'], 0, 'success', [
            'event' => 'report', 'report' => $reportId, 'supplier' => (int) $link['suppliers_id'],
            'kind' => $values['kind'], 'public' => 1,
        ]);

        return $reportId;
    }

    /* ------------------------------------------------------------------ */
    /* Tri                                                                 */
    /* ------------------------------------------------------------------ */

    /**
     * Déclarations des entités de la session ($suppliersId : d'un seul fournisseur), nouvelles
     * d'abord, puis de la plus récente à la plus ancienne.
     *
     * @return list<array<string, mixed>>
     */
    public static function queue(int $suppliersId = 0): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $where = getEntitiesRestrictCriteria(Tables::REPORTS, '', '', false);
        if ($suppliersId > 0) {
            $where[Tables::REPORTS . '.suppliers_id'] = $suppliersId;
        }
        $rows = [];
        foreach ($DB->request(['FROM' => Tables::REPORTS, 'WHERE' => $where, 'LIMIT' => 2000]) as $row) {
            $rows[] = $row;
        }
        usort($rows, static function (array $x, array $y): int {
            $xNew = $x['status'] === Rules::STATUS_NEW;
            $yNew = $y['status'] === Rules::STATUS_NEW;
            if ($xNew !== $yNew) {
                return $xNew ? -1 : 1;
            }

            return [(string) $y['date_creation'], (int) $y['id']] <=> [(string) $x['date_creation'], (int) $x['id']];
        });

        return $rows;
    }

    /**
     * Risques fournisseurs ouverts du même fournisseur, visibles dans la session et dans l'entité de
     * la déclaration (ou ses parentes récursives).
     *
     * @return array<int, string>
     */
    public static function mergeTargets(int $suppliersId, int $entityId): array
    {
        global $DB;

        $table = SupplierRisk::getTable();
        $targets = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => $table,
                'WHERE'  => [
                    "$table.suppliers_id" => $suppliersId,
                    'NOT'                 => ["$table.status" => 'closed'],
                    'AND'                 => [
                        getEntitiesRestrictCriteria($table, '', $entityId, true),
                        getEntitiesRestrictCriteria($table, '', '', true),
                    ],
                ],
                'ORDER'  => 'title',
                'LIMIT'  => 500,
            ]) as $row
        ) {
            $targets[(int) $row['id']] = (string) $row['title'] !== '' ? (string) $row['title'] : '#' . $row['id'];
        }

        return $targets;
    }

    /**
     * Texte repris dans l'objet créé : la déclaration, sa provenance et l'avertissement qu'elle
     * reste à vérifier.
     *
     * @param array<string, mixed> $report
     */
    private static function originText(array $report): string
    {
        $lines = [(string) $report['description'], ''];
        if ((string) $report['contact'] !== '') {
            $lines[] = sprintf(__('Contact given by the supplier: %s', 'grcmanager'), (string) $report['contact']);
        }
        $lines[] = sprintf(
            __(
                'Declared by the supplier through its secure link on %1$s (supplier report #%2$d): a statement '
                    . 'to be checked, not evidence.',
                'grcmanager'
            ),
            Html::convDateTime((string) $report['date_creation']),
            (int) $report['id']
        );

        return implode("\n", $lines);
    }

    /**
     * Décision du RSSI sur la déclaration $id, seule façon d'en tirer un objet. Créer un risque
     * fournisseur ou un incident de sécurité reprend le titre et la description, rattachés au
     * fournisseur du lien ; rattacher ne modifie pas le risque choisi ; rejeter exige un motif. Une
     * décision est définitive et ne se prend qu'une fois : la déclaration est réservée avant toute
     * création, et redevient « nouvelle » si la création échoue.
     *
     * @return array{error: ?string, items_id: int}
     */
    public static function decide(int $id, string $decision, string $reason, int $riskId = 0): array
    {
        return SourceLock::run(
            Tables::REPORTS,
            $id,
            static fn (array $report): ?array => self::decideLocked($report, $decision, $reason, $riskId)
        ) ?? ['error' => 'denied', 'items_id' => 0];
    }

    /**
     * Corps de decide(), sous le verrou de la déclaration ; null annule tout (réservation comprise).
     *
     * @param array<string, mixed> $report
     * @return array{error: ?string, items_id: int}|null
     */
    private static function decideLocked(array $report, string $decision, string $reason, int $riskId): ?array
    {
        global $DB;

        $id = (int) $report['id'];
        if (!self::canTriage() || !Session::haveAccessToEntity((int) $report['entities_id'])) {
            return null;
        }
        $error = Rules::decisionError((string) $report['status'], $decision, $reason, $riskId);
        if ($error !== null) {
            return ['error' => $error, 'items_id' => 0];
        }
        $DB->update(Tables::REPORTS, [
            'status'            => $decision,
            'decision_comment'  => trim($reason),
            'users_id_decision' => (int) Session::getLoginUserID(),
            'date_decision'     => date('Y-m-d H:i:s'),
        ], ['id' => $id, 'status' => Rules::STATUS_NEW]);
        if ($DB->affectedRows() !== 1) {
            return null;
        }
        $entityId = (int) $report['entities_id'];
        $suppliersId = (int) $report['suppliers_id'];
        $fields = ['plugin_grcmanager_supplierrisks_id' => 0, 'plugin_grcmanager_securityincidents_id' => 0];
        $itemsId = 0;
        if ($decision === Rules::STATUS_RISK_CREATED) {
            $risk = new SupplierRisk();
            $input = [
                'title'        => RequiredField::orPlaceholder((string) $report['name'], SupplierRisk::class),
                'description'  => self::originText($report),
                'suppliers_id' => $suppliersId,
                'category'     => 'third_party',
                'entities_id'  => $entityId,
                'status'       => 'identified',
            ];
            if (!$risk->can(-1, CREATE, $input)) {
                return null;
            }
            $itemsId = (int) $risk->add($input);
            $fields['plugin_grcmanager_supplierrisks_id'] = $itemsId;
        } elseif ($decision === Rules::STATUS_INCIDENT_CREATED) {
            $incident = new PluginGrcmanagerSecurityIncident();
            $input = [
                'name'        => RequiredField::orPlaceholder(
                    mb_substr((string) $report['name'], 0, 250),
                    PluginGrcmanagerSecurityIncident::class
                ),
                // Contenu riche de GLPI : le texte du fournisseur est échappé, jamais du HTML.
                'content'     => nl2br(htmlescape(self::originText($report))),
                'date'        => (string) $report['date_creation'],
                'source'      => 'partner',
                'entities_id' => $entityId,
            ];
            if (!PluginGrcmanagerSecurityIncident::canCreate() || !$incident->can(-1, CREATE, $input)) {
                return null;
            }
            $itemsId = (int) $incident->add($input);
            if ($itemsId > 0) {
                (new PluginGrcmanagerSecurityIncident_Item())->add([
                    'plugin_grcmanager_securityincidents_id' => $itemsId,
                    'itemtype'                               => Supplier::class,
                    'items_id'                               => $suppliersId,
                ]);
            }
            $fields['plugin_grcmanager_securityincidents_id'] = $itemsId;
        } elseif ($decision === Rules::STATUS_MERGED) {
            $risk = new SupplierRisk();
            if (
                !$risk->can($riskId, READ) || (int) $risk->fields['suppliers_id'] !== $suppliersId
                || !array_key_exists($riskId, self::mergeTargets($suppliersId, $entityId))
            ) {
                return null;
            }
            $itemsId = $riskId;
            $fields['plugin_grcmanager_supplierrisks_id'] = $riskId;
        }
        if ($decision !== Rules::STATUS_REJECTED && $itemsId <= 0) {
            return null;
        }
        $DB->update(Tables::REPORTS, $fields, ['id' => $id]);
        AuditLog::record('update', self::class, $id, $fields['plugin_grcmanager_securityincidents_id'], 'success', [
            'event' => 'decision', 'decision' => $decision, 'supplier' => $suppliersId, 'items_id' => $itemsId,
        ], $entityId);

        return ['error' => null, 'items_id' => $itemsId];
    }

    /**
     * Lignes prêtes pour l'affichage (file de tri et onglet du fournisseur).
     *
     * @param list<array<string, mixed>> $reports
     * @return list<array<string, mixed>>
     */
    private static function displayRows(array $reports, bool $withTargets): array
    {
        $styles = self::statusStyles();
        $kinds = self::kindStyles();
        $severities = ReportedRisk::severityStyles();
        $rows = [];
        foreach ($reports as $row) {
            $isNew = $row['status'] === Rules::STATUS_NEW;
            $style = $styles[(string) $row['status']] ?? $styles[Rules::STATUS_NEW];
            $kind = $kinds[(string) $row['kind']] ?? $kinds[Rules::KIND_RISK];
            $severity = $severities[(string) $row['severity']] ?? $severities[ReportedRiskRules::SEVERITY_UNKNOWN];
            $suppliersId = (int) $row['suppliers_id'];
            $result = null;
            $riskId = (int) $row['plugin_grcmanager_supplierrisks_id'];
            $incidentId = (int) $row['plugin_grcmanager_securityincidents_id'];
            if ($riskId > 0 && SupplierRisk::canView()) {
                $risk = new SupplierRisk();
                if ($risk->can($riskId, READ)) {
                    $result = [
                        'url'  => SupplierRisk::getFormURLWithID($riskId),
                        'name' => (string) $risk->fields['title'],
                    ];
                }
            } elseif ($incidentId > 0) {
                $incident = new PluginGrcmanagerSecurityIncident();
                if ($incident->can($incidentId, READ)) {
                    $result = [
                        'url'  => PluginGrcmanagerSecurityIncident::getFormURLWithID($incidentId),
                        'name' => (string) $incident->fields['name'],
                    ];
                }
            }
            $rows[] = [
                'id'             => (int) $row['id'],
                'name'           => (string) $row['name'],
                'description'    => (string) $row['description'],
                'contact'        => (string) $row['contact'],
                'supplier'       => FormPreset::linkName(Supplier::class, $suppliersId),
                'supplier_url'   => FormPreset::readableId(Supplier::class, $suppliersId) > 0
                    ? Supplier::getFormURLWithID($suppliersId) : '',
                'entity'         => (string) \Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
                'date_text'      => (string) Html::convDateTime((string) $row['date_creation']),
                'is_new'         => $isNew,
                'status_label'   => $style['label'],
                'status_class'   => $style['class'],
                'status_icon'    => $style['icon'],
                'kind'           => (string) $row['kind'],
                'kind_label'     => $kind['label'],
                'kind_class'     => $kind['class'],
                'kind_icon'      => $kind['icon'],
                'severity_label' => $severity['label'],
                'severity_class' => $severity['class'],
                'comment'        => (string) ($row['decision_comment'] ?? ''),
                'decider'        => (int) $row['users_id_decision'] > 0
                    ? (string) getUserName((int) $row['users_id_decision']) : '',
                'decision_text'  => $row['date_decision'] !== null
                    ? (string) Html::convDateTime((string) $row['date_decision']) : '',
                'result'         => $result,
                'targets'        => $withTargets && $isNew
                    ? self::mergeTargets($suppliersId, (int) $row['entities_id']) : [],
            ];
        }

        return $rows;
    }

    /**
     * File de tri : synthèse, filtre par statut et un cadre par déclaration.
     */
    public static function showQueue(string $filter, int $suppliersId = 0): void
    {
        $all = self::queue($suppliersId);
        $summary = Rules::summary($all);
        if ($filter === '') {
            $filter = $summary[Rules::STATUS_NEW] > 0 ? Rules::STATUS_NEW : 'all';
        }
        $canTriage = self::canTriage();
        $shown = array_values(array_filter(
            $all,
            static fn (array $row): bool => $filter === 'all' || $row['status'] === $filter
        ));
        $filters = [];
        foreach (self::statusStyles() as $status => $style) {
            $filters[] = [
                'key' => $status, 'label' => $style['label'], 'icon' => $style['icon'],
                'class' => $style['class'], 'count' => $summary[$status],
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/supplier_report_queue.html.twig', [
            'rows'                => self::displayRows($shown, $canTriage),
            'filters'             => $filters,
            'filter'              => $filter,
            'total'               => count($all),
            'action'              => self::getSearchURL(),
            'suppliers_id'        => $suppliersId,
            'supplier_name'       => FormPreset::linkName(Supplier::class, $suppliersId),
            'can_triage'          => $canTriage,
            'can_create_incident' => PluginGrcmanagerSecurityIncident::canCreate(),
            'suppliers_url'       => Supplier::getSearchURL(),
            'reason_max'          => Rules::REASON_MAX,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Onglet de la fiche Fournisseur                                      */
    /* ------------------------------------------------------------------ */

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        // Fonction désactivée : pas d'onglet (rien d'inactif affiché).
        if (!$item instanceof Supplier || $item->isNewItem() || !self::isEnabled() || !self::canView()) {
            return '';
        }
        $count = !empty($_SESSION['glpishow_count_on_tabs'])
            ? Rules::summary(self::queue($item->getID()))[Rules::STATUS_NEW] : 0;

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof Supplier || $item->isNewItem() || !self::isEnabled() || !self::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $suppliersId = $item->getID();
        $links = [];
        foreach (self::links($suppliersId) as $row) {
            $links[] = [
                'id'               => (int) $row['id'],
                'status'           => self::linkStatus($row),
                'date_creation'    => (string) $row['date_creation'],
                'date_expiration'  => (string) $row['date_expiration'],
                'date_last_access' => (string) ($row['date_last_access'] ?? ''),
                'access_count'     => (int) $row['access_count'],
                'uses'             => (int) $row['uses'],
                'max_uses'         => (int) $row['max_uses'],
                'author'           => (string) getUserName((int) $row['users_id']),
            ];
        }
        $reports = self::queue($suppliersId);
        $token = self::pullForDisplay($suppliersId);
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/supplier_report.html.twig', [
            'suppliers_id' => $suppliersId,
            'can_manage'   => self::canTriage() && empty($item->fields['is_deleted']),
            'links'        => $links,
            'summary'      => Rules::summary($reports),
            'reports'      => self::displayRows(array_slice($reports, 0, 10), false),
            'new_url'      => $token !== null ? self::publicURL($token) : null,
            'action'       => self::getSearchURL(),
            'queue_url'    => self::getSearchURL() . '?suppliers_id=' . $suppliersId . '&status=all',
            'default_days' => Rules::DEFAULT_DAYS,
            'max_days'     => Rules::MAX_DAYS,
            'default_uses' => Rules::DEFAULT_USES,
            'max_uses'     => Rules::MAX_USES,
            'config_url'   => Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                ? ConfigTabs::anchorUrl(SupplierReportBlock::ANCHOR) : '',
        ]);

        return true;
    }
}
