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

use Glpi\ContentTemplates\Parameters\CommonITILObjectParameters;
use GlpiPlugin\Grcmanager\AiActIncident;
use GlpiPlugin\Grcmanager\Compat\Base\SecurityIncidentBase;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentCopy;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases;
use GlpiPlugin\Grcmanager\Services\Incident\AiActReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CraReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentParameters;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use GlpiPlugin\Grcmanager\TaskQuota;

/**
 * A security incident (unauthorized access, data leak, malware, phishing...), as its own native
 * GLPI ITIL object alongside Ticket/Problem/Change: not a Ticket sub-type, since a security
 * incident has its own actors/workflow/notifications and belongs in a dedicated register rather
 * than mixed into the general helpdesk queue. Absorbed from the sibling plugin
 * glpi-security-incidents (ROADMAP.md "Version 2.0", now archived) into this plugin as one merged
 * object: the operational ITIL workflow (actors, tasks, notifications, CVE tracking) AND the
 * ISO/IEC 27001:2022 Annexe A A.5.24-27 compliance fields (`category`/`severity`/`cia_impact`/
 * `root_cause`/`lessons_learned`/link to a \GlpiPlugin\Grcmanager\Risk) that used to live on a separate,
 * lightweight `PluginGrcmanagerSecurityIncident` CommonDBTM register (issue #29): ONE record per
 * real-world incident now, not two that could drift apart or be double-entered. The ISO
 * classification fields render in their own accordion via `Hooks::POST_ITIL_INFO_SECTION` (see
 * `plugin_grcmanager_post_itil_info_section()` in hook.php), alongside the pre-existing "Analyse"
 * accordion (`impact_content`/`control_list_content`/`rollback_plan_content`) also absorbed from
 * the same plugin.
 *
 * Legacy global-namespace `PluginXxxYyy` convention (not this plugin's own PSR-4
 * `GlpiPlugin\Grcmanager\*`, used everywhere else in this plugin): deliberate, not an oversight:
 * several GLPI core mechanisms that a `CommonITILObject` subclass must hook into derive internal
 * identifiers straight from `strtolower(static::class)` with no namespace-awareness (confirmed the
 * hard way on the original plugin - `CommonITILObject::getITILTemplateToUse()` tried to `SELECT` a
 * column literally named after the PSR-4 namespace when this class was namespaced). Issue #293
 * confirmed a second one: NotificationTargetCommonITILObject builds the template tags from
 * `strtolower($this->obj::class)` (`##plugingrcmanagersecurityincident.title##`), and the
 * `##IF…##`/`##FOREACH…##` parser only accepts `[a-z-0-9._]` - a namespaced name would break
 * every incident e-mail, customised templates included. Its ITIL satellites (actors, tasks, costs,
 * templates and their fields, notification target, rules) stay in inc/ for the same reason.
 *
 * Which parts of this object are exposed is controlled by `SecurityIncidentModuleConfig` (see
 * front/config.php): the ISO classification fields and the base ITIL object itself are never
 * gated (they're the reason this class exists at all), but the CVE tab, incident templates, and
 * dashboard cards can each be turned off independently.
 *
 * Modeled directly on GLPI core's own `Change` class (the closest native analogue).
 */
class PluginGrcmanagerSecurityIncident extends SecurityIncidentBase
{
    /** Issue #1906 : objet créé depuis un signalement, jamais envoyé au canal d'équipe à sa création. */
    public bool $channelRestricted = false;

    /** Issue #1947 : incident en cours de copie, posé par clone() et lu par prepareInputForClone(). */
    private static ?self $copySource = null;

    /** Issue #1947 : numéro de l'original quand cet objet est la copie que GLPI est en train de créer. */
    private int $copiedFrom = 0;

    public const USERLINKCLASS = PluginGrcmanagerSecurityIncident_User::class;
    public const GROUPLINKCLASS = PluginGrcmanagerSecurityIncident_Group::class;
    public const SUPPLIERLINKCLASS = PluginGrcmanagerSecurityIncident_Supplier::class;
    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    /**
     * Issue #951 : le cœur de GLPI lit la matrice de priorité, les masques d'urgence et
     * d'impact (`$CFG_GLPI[static::…]`) et le cycle de vie des statuts du profil
     * (`$_SESSION['glpiactiveprofile'][static::STATUS_MATRIX_FIELD]`) au travers de ces
     * constantes, vides dans `CommonITILObject`. Sans elles, les listes Urgence et Impact sont
     * vides, le statut reste bloqué sur « Nouveau » (aucun autre statut n'est « autorisé ») et
     * la priorité ne suit pas la matrice, dans le formulaire comme dans les champs prédéfinis
     * des gabarits, même en super-admin. Mêmes réglages que les tickets : les statuts d'un
     * incident de sécurité sont un sous-ensemble de ceux d'un ticket (voir getAllStatusArray()).
     */
    public const MATRIX_FIELD        = 'priority_matrix';
    public const URGENCY_MASK_FIELD  = 'urgency_mask';
    public const IMPACT_MASK_FIELD   = 'impact_mask';
    public const STATUS_MATRIX_FIELD = 'ticket_status';

    public static function getTypeName($nb = 0)
    {
        return _n('Security incident', 'Security incidents', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-exclamation';
    }

    /**
     * Translated labels for the ISO classification fields absorbed from the plugin's former
     * lightweight register (issue #29): kept as static methods here (not constants, and not on
     * the GLPI-independent SecurityIncidentRules) since `__()` calls aren't compile-time constant
     * expressions.
     *
     * @return array<string, string>
     */
    public static function getCategories(): array
    {
        return [
            'data_breach'         => __('Data breach', 'grcmanager'),
            'malware'             => __('Malware', 'grcmanager'),
            'unauthorized_access' => __('Unauthorized access', 'grcmanager'),
            'availability'        => __('Unavailability / denial of service', 'grcmanager'),
            'other'               => __('Other', 'grcmanager'),
        ];
    }

    /**
     * Issue #1041 : les outils de l'incident (playbooks, import des alertes EDR, journal d'audit) ne
     * sont plus des liens d'en-tête mais les onglets de la rubrique « Assistance > Incidents de
     * sécurité » (Navigation\Section\SecurityIncidentSection).
     */
    public static function getMenuContent()
    {
        return \GlpiPlugin\Grcmanager\Menu::withSubPages(self::class, parent::getMenuContent());
    }

    /** Sans le bouton « Kanban » de GLPI : le plugin n'a pas cette vue, il ouvrait un formulaire d'ajout vide. */
    public static function getAdditionalMenuLinks()
    {
        $links = parent::getAdditionalMenuLinks();
        unset($links['summary_kanban']);

        return $links;
    }

    /**
     * Issue #370 : libellés des phases de réponse (NIST SP 800-61).
     *
     * @return array<string, string>
     */
    public static function getPhaseLabels(): array
    {
        return [
            'detection'       => __('Detection', 'grcmanager'),
            'acknowledgement' => __('Acknowledgement', 'grcmanager'),
            'containment'     => __('Containment', 'grcmanager'),
            'eradication'     => __('Eradication', 'grcmanager'),
            'recovery'        => __('Recovery', 'grcmanager'),
            'closure'         => __('Closure', 'grcmanager'),
        ];
    }

    /**
     * Issue #372 : origine du signalement.
     *
     * @return array<string, string>
     */
    public static function getSources(): array
    {
        return [
            ''          => \Dropdown::EMPTY_VALUE,
            'user'      => __('User report', 'grcmanager'),
            'ticket'    => __('Ticket', 'grcmanager'),
            'edr'       => __('EDR / XDR', 'grcmanager'),
            'siem'      => __('SIEM / log monitoring', 'grcmanager'),
            // Issue #836 : problème de supervision (Zabbix) proposé comme incident, sur clic.
            'monitoring' => __('Infrastructure monitoring', 'grcmanager'),
            'partner'   => __('Supplier or partner', 'grcmanager'),
            'authority' => __('Authority (CERT, regulator...)', 'grcmanager'),
            'other'     => __('Other', 'grcmanager'),
        ];
    }

    /**
     * Issue #372 : référence SEC-AAAA-NNNN, numérotée par année d'ouverture de l'incident.
     */
    public static function assignReference(int $id): void
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['date', 'reference'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['id' => $id],
        ])->current();
        if ($row === null || (string) $row['reference'] !== '') {
            return;
        }
        $year = substr((string) ($row['date'] ?: date('Y-m-d')), 0, 4);
        $prefix = 'SEC-' . $year . '-';
        $last = $DB->request([
            'SELECT' => ['reference'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['reference' => ['LIKE', $prefix . '%']],
            'ORDER'  => 'reference DESC',
            'LIMIT'  => 1,
        ])->current();
        $next = $last === null ? 1 : ((int) substr((string) $last['reference'], strlen($prefix)) + 1);
        $DB->update(self::getTable(), ['reference' => $prefix . sprintf('%04d', $next)], ['id' => $id]);
    }

    /**
     * Issue #372 : compteurs de l'en-tête de pastilles (journal des actions, IOC, éléments et
     * tickets liés), chacun avec le lien vers son onglet. Mêmes comptes que les onglets.
     *
     * @return list<array{icon: string, label: string, count: int, url: string}>
     */
    public function getHeaderCounters(): array
    {
        $id = (int) $this->getID();
        $where = ['plugin_grcmanager_securityincidents_id' => $id];
        $tab = static fn (string $tabItemtype): string => \GlpiPlugin\Grcmanager\TabLink::forItem(
            self::class,
            $id,
            $tabItemtype
        );

        return [
            [
                'icon'  => \GlpiPlugin\Grcmanager\SecurityIncidentAction::getIcon(),
                'label' => __('Action log', 'grcmanager'),
                'count' => countElementsInTable(\GlpiPlugin\Grcmanager\SecurityIncidentAction::getTable(), $where),
                'url'   => $tab(\GlpiPlugin\Grcmanager\SecurityIncidentAction::class),
            ],
            [
                'icon'  => \GlpiPlugin\Grcmanager\SecurityIncidentIoc::getIcon(),
                'label' => __('IOC', 'grcmanager'),
                'count' => countElementsInTable(\GlpiPlugin\Grcmanager\SecurityIncidentIoc::getTable(), $where),
                'url'   => $tab(\GlpiPlugin\Grcmanager\SecurityIncidentIoc::class),
            ],
            [
                'icon'  => 'ti ti-package',
                'label' => _n('Item', 'Items', Session::getPluralNumber()),
                'count' => countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), $where),
                'url'   => $tab(PluginGrcmanagerSecurityIncident_Item::class),
            ],
            [
                'icon'  => Ticket::getIcon(),
                'label' => __('Linked tickets', 'grcmanager'),
                'count' => count(\GlpiPlugin\Grcmanager\SecurityIncidentTicket::getTicketIdsForIncident($id)),
                'url'   => $tab(\GlpiPlugin\Grcmanager\SecurityIncidentTicket::class),
            ],
        ];
    }

    /**
     * Numérote les incidents qui n'ont pas encore de référence, dans l'ordre de création.
     */
    public static function backfillReferences(): void
    {
        global $DB;

        $pending = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['reference' => ''],
            'ORDER'  => ['date ASC', 'id ASC'],
        ]);
        foreach ($pending as $row) {
            self::assignReference((int) $row['id']);
        }
    }

    public static function getSeverities(): array
    {
        return [
            'minor'    => __('Minor', 'grcmanager'),
            'major'    => __('Major', 'grcmanager'),
            'critical' => __('Critical', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string> label per CIA axis, in SecurityIncidentRules::CIA_AXES order.
     */
    public static function getCiaAxisLabels(): array
    {
        return [
            'confidentiality' => __('Confidentiality', 'grcmanager'),
            'integrity'       => __('Integrity', 'grcmanager'),
            'availability'    => __('Availability', 'grcmanager'),
        ];
    }

    public static function getSectorizedDetails(): array
    {
        return \GlpiPlugin\Grcmanager\Menu::sectorPath(self::class);
    }

    /**
     * `CommonITILObject`'s own status-array methods explicitly say "to be overridden by class" and
     * default to an empty array: confirmed the hard way on the original plugin:
     * `handleNewItemNotifications()` fataled with "Empty IN are not allowed"
     * (`getSolvedStatusArray()`/`getClosedStatusArray()` both `[]`, merged into a `NOT IN ()` SQL
     * clause) the first time a real incident was created after notifications were wired up. Uses
     * only the base, universally-shared lifecycle constants (`INCOMING`/`ASSIGNED`/`PLANNED`/
     * `WAITING`/`SOLVED`/`CLOSED`, defined on `CommonITILObject` itself) rather than `Change`'s own
     * richer set: a security incident's workflow doesn't need change-specific approval/testing/
     * rollback states.
     */
    public static function getAllStatusArray($withmetaforsearch = false)
    {
        $status = [
            self::INCOMING => _x('status', 'New'),
            self::ASSIGNED => __('Processing (assigned)'),
            self::PLANNED  => __('Processing (planned)'),
            self::WAITING  => __('Pending'),
            self::SOLVED   => __('Solved'),
            self::CLOSED   => _x('status', 'Closed'),
        ];

        if ($withmetaforsearch) {
            $status['notold']    = _x('status', 'Not solved');
            $status['notclosed'] = _x('status', 'Not closed');
            $status['process']   = __('Processing');
            $status['old']       = _x('status', 'Solved + Closed');
            $status['all']       = __('All');
        }

        return $status;
    }

    public static function getClosedStatusArray()
    {
        return [self::CLOSED];
    }

    public static function getSolvedStatusArray()
    {
        return [self::SOLVED];
    }

    public static function getNewStatusArray()
    {
        return [self::INCOMING];
    }

    public static function getProcessStatusArray()
    {
        return [self::ASSIGNED, self::PLANNED];
    }

    public static function getDefaultValues($entity = 0)
    {
        $usersId         = is_numeric(Session::getLoginUserID(false)) ? Session::getLoginUserID() : 0;
        $defaultUseNotif = Entity::getUsedConfig('is_notif_enable_default', $_SESSION['glpiactive_entity'] ?? 0, '', 1);

        return [
            '_users_id_requester'        => $usersId,
            '_users_id_requester_notif'  => ['use_notification' => $defaultUseNotif, 'alternative_email' => ''],
            '_groups_id_requester'       => 0,
            '_users_id_assign'           => 0,
            '_users_id_assign_notif'     => ['use_notification' => $defaultUseNotif, 'alternative_email' => ''],
            '_groups_id_assign'          => 0,
            '_users_id_observer'         => 0,
            '_users_id_observer_notif'   => ['use_notification' => $defaultUseNotif, 'alternative_email' => ''],
            '_groups_id_observer'        => 0,
            '_suppliers_id_assign'       => 0,
            '_suppliers_id_assign_notif' => ['use_notification' => $defaultUseNotif, 'alternative_email' => ''],
            'priority'                   => 3,
            'urgency'                    => 3,
            'impact'                     => 3,
            'content'                    => '',
            'entities_id'                => $_SESSION['glpiactive_entity'] ?? 0,
            'name'                       => '',
            'itilcategories_id'          => 0,
            'actiontime'                 => 0,
            'date'                       => 'NULL',
            '_add_validation'            => 0,
            '_validation_targets'        => [],
            '_tasktemplates_id'          => [],
            'impact_content'             => '',
            'control_list_content'       => '',
            'rollback_plan_content'      => '',
            'items_id'                   => 0,
            '_actors'                    => [],
            'status'                     => self::INCOMING,
            'time_to_resolve'            => 'NULL',
            'itemtype'                   => '',
            'locations_id'               => 0,
            // ISO/IEC 27001:2022 Annexe A A.5.24-27 classification, absorbed from the plugin's own
            // former lightweight register (issue #29): see SecurityIncidentRules.
            'category'                   => SecurityIncidentRules::DEFAULT_CATEGORY,
            'severity'                   => SecurityIncidentRules::DEFAULT_SEVERITY,
            'cia_impact'                 => '',
            'root_cause'                 => '',
            'lessons_learned'            => '',
            'plugin_grcmanager_risks_id' => 0,
        ];
    }

    public static function getItemLinkClass(): string
    {
        return PluginGrcmanagerSecurityIncident_Item::class;
    }

    /**
     * Required, not optional: same class of surprise as `getRuleCollectionClassInstance()` (see
     * `RulePluginGrcmanagerSecurityIncidentCollection`'s own docblock): unlike most
     * `CommonITILObject` extension points, this one is a hardcoded `switch` in core listing only
     * `Ticket`/`Change`/`Problem`, with no generic fallback and no way to register a plugin's own
     * itemtype from outside. Not abstract, so overriding it here is enough: no core patch needed.
     */
    public static function getItemsTable()
    {
        return PluginGrcmanagerSecurityIncident_Item::getTable();
    }

    public static function getContentTemplatesParametersClassInstance(): CommonITILObjectParameters
    {
        return new SecurityIncidentParameters();
    }

    public function getRights($interface = 'central')
    {
        $values = parent::getRights();
        unset($values[READ]);

        $values[self::READALL] = __('See all');
        $values[self::READMY]  = __('See (author)');

        return $values;
    }

    public static function canView(): bool
    {
        // Issue #371 : groupe sécurité optionnel.
        return Session::haveRightsOr(self::$rightname, [self::READALL, self::READMY])
            && \GlpiPlugin\Grcmanager\IncidentSecurityGroup::allows();
    }

    public static function canCreate(): bool
    {
        return parent::canCreate() && \GlpiPlugin\Grcmanager\IncidentSecurityGroup::allows();
    }

    public function canViewItem(): bool
    {
        if (!$this->checkEntity(true) || !\GlpiPlugin\Grcmanager\IncidentSecurityGroup::allows()) {
            return false;
        }

        return Session::haveRight(self::$rightname, self::READALL)
            || (Session::haveRight(self::$rightname, self::READMY)
                && ($this->isUser(CommonITILActor::REQUESTER, Session::getLoginUserID())
                    || $this->isUser(CommonITILActor::OBSERVER, Session::getLoginUserID())
                    || (isset($_SESSION['glpigroups'])
                        && ($this->haveAGroup(CommonITILActor::REQUESTER, $_SESSION['glpigroups'])
                            || $this->haveAGroup(CommonITILActor::OBSERVER, $_SESSION['glpigroups'])))
                    || $this->isUser(CommonITILActor::ASSIGN, Session::getLoginUserID())
                    || (isset($_SESSION['glpigroups'])
                        && $this->haveAGroup(CommonITILActor::ASSIGN, $_SESSION['glpigroups']))
                    // Issue #371 : membre de l'équipe d'intervention.
                    || \GlpiPlugin\Grcmanager\SecurityIncidentTeam::roleOf(
                        (int) $this->getID(),
                        (int) Session::getLoginUserID()
                    ) !== null));
    }

    /**
     * Issue #371 : modifier exige aussi de voir l'incident (cloisonnement), et un membre de
     * l'équipe qui n'y est qu'observateur le lit seulement.
     */
    public function canUpdateItem(): bool
    {
        if (!parent::canUpdateItem() || !$this->canViewItem()) {
            return false;
        }

        return !$this->isObserverOnly();
    }

    /**
     * Issue #371 : corbeille et suppression réservées aux pilotes de l'incident.
     */
    public function canDeleteItem(): bool
    {
        return parent::canDeleteItem() && $this->canViewItem()
            && \GlpiPlugin\Grcmanager\SecurityIncidentTeam::isPilot($this);
    }

    public function canPurgeItem(): bool
    {
        return parent::canPurgeItem() && $this->canViewItem()
            && \GlpiPlugin\Grcmanager\SecurityIncidentTeam::isPilot($this);
    }

    /**
     * Membre de l'équipe en lecture seule, sans autre lien avec l'incident ni droit « Voir tout ».
     */
    private function isObserverOnly(): bool
    {
        $me = (int) Session::getLoginUserID();
        if (
            Session::haveRight(self::$rightname, self::READALL)
            || \GlpiPlugin\Grcmanager\SecurityIncidentTeam::roleOf((int) $this->getID(), $me)
                !== \GlpiPlugin\Grcmanager\SecurityIncidentTeam::OBSERVER
        ) {
            return false;
        }
        $groups = $_SESSION['glpigroups'] ?? [];
        foreach ([CommonITILActor::REQUESTER, CommonITILActor::OBSERVER, CommonITILActor::ASSIGN] as $type) {
            if ($this->isUser($type, $me) || ($groups !== [] && $this->haveAGroup($type, $groups))) {
                return false;
            }
        }

        return (int) ($this->fields['users_id_recipient'] ?? 0) !== $me;
    }

    public function canCreateItem(): bool
    {
        if (!Session::haveAccessToEntity($this->getEntityID())) {
            return false;
        }

        return Session::haveRight(self::$rightname, CREATE);
    }

    public function canSolve()
    {
        return self::isAllowedStatus($this->fields['status'], self::SOLVED)
            && !in_array($this->fields['status'], static::getClosedStatusArray(), true)
            && (Session::haveRight(self::$rightname, UPDATE)
                || (Session::haveRight(self::$rightname, self::READMY)
                    && ($this->isUser(CommonITILActor::ASSIGN, Session::getLoginUserID())
                        || (isset($_SESSION['glpigroups'])
                            && $this->haveAGroup(CommonITILActor::ASSIGN, $_SESSION['glpigroups'])))));
    }

    /**
     * No separate "Analysis"/"Classification" tab for either the impact/controls/rollback fields
     * or the ISO category/severity/CIA/root-cause fields: both render directly in the main field
     * panel via `Hooks::POST_ITIL_INFO_SECTION` (two accordions, see hook.php), exactly where
     * `Change`'s own native "Analysis" accordion lives. Keeping either as a separate tab would show
     * the same fields editable in two different places.
     *
     * The CVE tab is conditioned on `SecurityIncidentModuleConfig` (issue: absorption toggles) so
     * an administrator who doesn't track CVEs can hide it entirely rather than see an always-empty
     * tab.
     */
    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs);

        if (SecurityIncidentModuleConfig::load()['securityincident_cve_enabled']) {
            $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentCve::class, $tabs, $options);
        }

        // Issue #369 : indicateurs de compromission.
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentIoc::class, $tabs, $options);
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentTechnique::class, $tabs, $options);
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentAction::class, $tabs, $options);
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentPlaybookTask::class, $tabs, $options);
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentTeam::class, $tabs, $options);
        $this->addStandardTab(\GlpiPlugin\Grcmanager\SecurityIncidentEvidence::class, $tabs, $options);
        $this->addStandardTab(PluginGrcmanagerSecurityIncident_Item::class, $tabs, $options);
        $this->addStandardTab(PluginGrcmanagerSecurityIncidentCost::class, $tabs, $options);
        $this->addStandardTab(KnowbaseItem_Item::class, $tabs, $options);
        $this->addStandardTab(Notepad::class, $tabs, $options);
        $this->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function cleanDBonPurge()
    {
        $task = new PluginGrcmanagerSecurityIncidentTask();
        $task->deleteByCriteria(['plugin_grcmanager_securityincidents_id' => $this->fields['id']]);

        // Issue #1894 : classe CommonDBTM, que deleteChildrenAndRelationsFromDb() ne nettoie pas.
        (new \GlpiPlugin\Grcmanager\DoraClassification())->deleteByCriteria(
            ['plugin_grcmanager_securityincidents_id' => $this->fields['id']],
            true
        );

        $this->deleteChildrenAndRelationsFromDb([
            PluginGrcmanagerSecurityIncident_Item::class,
            PluginGrcmanagerSecurityIncidentCost::class,
        ]);

        // Issue #1942 : classes CommonDBTM, que deleteChildrenAndRelationsFromDb() refuse (elle n'accepte
        // que des CommonDBConnexity). Purge ligne par ligne, pour que le journal d'audit la trace.
        foreach (
            [
                \GlpiPlugin\Grcmanager\SecurityIncidentCve::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentIoc::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentTechnique::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentAction::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentPlaybookTask::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentEdrImport::class,
                \GlpiPlugin\Grcmanager\SecurityIncidentTeam::class,
            ] as $childClass
        ) {
            (new $childClass())->deleteByCriteria(
                ['plugin_grcmanager_securityincidents_id' => (int) $this->fields['id']],
                true,
                false
            );
        }

        // Issue #771, lot 2 : prises de contact tracées avec les contacts officiels pour cet incident.
        \GlpiPlugin\Grcmanager\OfficialContactNotification::forgetItem($this);

        // Issue #370 : identifiants d'alerte importés, pour qu'un ré-import recrée l'incident.
        global $DB;
        $DB->delete(
            \GlpiPlugin\Grcmanager\SecurityIncidentEdrImport::getAlertsTable(),
            ['plugin_grcmanager_securityincidents_id' => (int) $this->fields['id']]
        );
        // Issue #1906 : incident déjà signalé comme qualifié.
        $DB->delete(
            \GlpiPlugin\Grcmanager\Install\QualifiedIncidentTables::TABLE,
            ['plugin_grcmanager_securityincidents_id' => (int) $this->fields['id']]
        );

        parent::cleanDBonPurge();
    }

    public function post_addItem()
    {
        // Issue #876 : l'original est noté au journal d'audit, pour qu'une copie garde sa provenance
        // (RestrictedOrigin). Issue #1947 : avant toute notification, et avant que GLPI ne copie le
        // technicien attribué, ce qui passe la copie « En cours » ; post_clone() vient trop tard.
        if ($this->copiedFrom > 0) {
            $id = (int) $this->getID();
            \GlpiPlugin\Grcmanager\AuditLog::record('create', self::class, $id, $id, 'success', [
                \GlpiPlugin\Grcmanager\RestrictedOrigin::CLONED_FROM => $this->copiedFrom,
            ]);
            $this->copiedFrom = 0;
        }

        parent::post_addItem();

        // Issue #372 : référence lisible, attribuée une fois pour toutes.
        self::assignReference((int) $this->getID());

        $this->handleNewItemNotifications();
        // Issue #1906 : incident déjà pris en charge à sa création.
        \GlpiPlugin\Grcmanager\ChannelNotification::incidentSaved($this, self::INCOMING);
    }

    /**
     * Issue #1947 : GLPI ne dit pas à la copie de quel incident elle vient avant post_clone(). L'original est
     * porté par la classe le temps de la copie, jamais lu dans les données reçues, qu'un appel peut forger.
     *
     * @param array<string, mixed> $override_input
     * @param bool $history
     * @param bool $clone_as_template
     * @param bool $clean_mapper
     * @return false|int
     */
    public function clone(
        array $override_input = [],
        bool $history = true,
        bool $clone_as_template = false,
        bool $clean_mapper = true
    ) {
        $previous = self::$copySource;
        self::$copySource = $this;
        try {
            return parent::clone($override_input, $history, $clone_as_template, $clean_mapper);
        } finally {
            self::$copySource = $previous;
        }
    }

    /**
     * Issue #1947 : une copie est un nouvel incident ouvert, avec sa propre référence (post_addItem()).
     */
    public function prepareInputForClone($input)
    {
        $this->copiedFrom = self::$copySource !== null ? (int) self::$copySource->getID() : 0;

        return IncidentCopy::prepare(parent::prepareInputForClone($input));
    }

    /**
     * Issue #1947 : CommonITILObject::post_clone() réécrit en base le statut et le dernier intervenant de
     * l'original ; ceux de la copie sont remis (« Nouveau », ou « En cours » si un technicien est attribué).
     */
    public function post_clone($source, $history)
    {
        global $DB;

        $id = (int) $this->getID();
        $own = $DB->request([
            'SELECT' => ['status', 'users_id_lastupdater'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['id' => $id],
        ])->current();
        parent::post_clone($source, $history);
        if (is_array($own)) {
            $DB->update(self::getTable(), $own, ['id' => $id]);
        }
    }

    public function post_updateItem($history = true)
    {
        global $CFG_GLPI;

        // Issue #1906 : lu avant que les notifications ne rechargent l'incident.
        $previousStatus = in_array('status', $this->updates, true) ? (int) ($this->oldvalues['status'] ?? 0) : 0;

        parent::post_updateItem($history);

        $doNotif = count($this->updates) > 0;
        if (isset($this->input['_disablenotif'])) {
            $doNotif = false;
        }

        if ($doNotif && $CFG_GLPI['use_notifications']) {
            $mailType = 'update';
            if (isset($this->input['status']) && in_array('status', $this->updates, true)) {
                if (in_array($this->input['status'], static::getSolvedStatusArray(), true)) {
                    $mailType = 'solved';
                } elseif (in_array($this->input['status'], static::getClosedStatusArray(), true)) {
                    $mailType = 'closed';
                }
            }

            $this->getFromDB($this->fields['id']);
            NotificationEvent::raiseEvent($mailType, $this);
        }
        if ($previousStatus > 0) {
            \GlpiPlugin\Grcmanager\ChannelNotification::incidentSaved($this, $previousStatus);
        }
    }

    /**
     * Normalizes the ISO classification fields absorbed from the plugin's former lightweight
     * register (issue #29) and enforces clause A.5.27 ("tirer des enseignements des incidents") in
     * practice: closing an incident (`status` = CLOSED) without a documented root cause AND
     * documented lessons learned is refused, exactly like the standalone register used to. Neither
     * is required to open an incident or move it through any other status.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = parent::prepareInputForAdd($input);

        return $input === false ? false : $this->normalizeIsoFields($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $input = parent::prepareInputForUpdate($input);

        return $input === false ? false : $this->normalizeIsoFields($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function normalizeIsoFields(array $input)
    {
        if (array_key_exists('category', $input)) {
            $input['category'] = SecurityIncidentRules::normalizeCategory($input['category']);
        }

        if (array_key_exists('severity', $input)) {
            $input['severity'] = SecurityIncidentRules::normalizeSeverity($input['severity']);
        }

        if (array_key_exists('cia_impact', $input)) {
            $input['cia_impact'] = SecurityIncidentRules::normalizeCiaImpact($input['cia_impact']);
        }

        if (array_key_exists('plugin_grcmanager_risks_id', $input)) {
            $input['plugin_grcmanager_risks_id'] = SecurityIncidentRules::normalizeLinkedRiskId(
                $input['plugin_grcmanager_risks_id']
            );
            // Un utilisateur ne lie qu'un risque qu'il peut lire : sinon le titre relu dans la
            // liste des incidents énumérerait le registre (revue de sécurité 2.11.0). La valeur
            // enregistrée reste inchangée.
            $riskId = (int) $input['plugin_grcmanager_risks_id'];
            if (
                $riskId > 0
                && Session::getLoginUserID() !== false
                && !(new \GlpiPlugin\Grcmanager\Risk())->can($riskId, READ)
            ) {
                unset($input['plugin_grcmanager_risks_id']);
            }
        }

        // Issue #128 : cases « Soumis à NIS2 » / « Violation de données personnelles » et dates
        // auxquelles l'équipe a effectivement notifié (vide = pas encore).
        foreach (['nis2_applicable', 'personal_data_breach', 'is_exercise', 'dora_major'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $input[$flag] = empty($input[$flag]) ? 0 : 1;
            }
        }
        // Issue #370 : dates des phases de réponse NIST, même saisie que les dates de notification.
        foreach (IncidentPhases::EDITABLE as $phaseField) {
            if (array_key_exists($phaseField, $input)) {
                $phaseValue = IncidentPhases::normalizeInput($input[$phaseField]);
                if ($phaseValue === null) {
                    unset($input[$phaseField]);
                } else {
                    $input[$phaseField] = $phaseValue;
                }
            }
        }
        // Issue #600 : type de signalement CRA (énumération fermée) et produit concerné.
        if (array_key_exists('cra_report_type', $input)) {
            $craType = (string) $input['cra_report_type'];
            $input['cra_report_type'] = in_array($craType, RegulatoryDeadlines::CRA_TYPES, true) ? $craType : '';
        }
        if (array_key_exists('cra_product', $input)) {
            $input['cra_product'] = mb_substr(trim((string) $input['cra_product']), 0, 255);
        }
        // Issue #1888 : incident grave de l'AI Act (cas, système d'IA, rôle).
        $input = AiActIncident::normalizeInput($input, $this->fields);
        // Issue #600 : points de départ DORA / CRA, même saisie que les dates « notifié le ».
        $dateFields = array_merge(
            array_column(RegulatoryDeadlines::DEADLINES, 2),
            RegulatoryDeadlines::START_FIELDS
        );
        foreach ($dateFields as $doneField) {
            if (!array_key_exists($doneField, $input)) {
                continue;
            }
            $value = trim((string) $input[$doneField]);
            if ($value === '' || $value === 'NULL') {
                $input[$doneField] = 'NULL';
            } elseif (($time = strtotime(str_replace('T', ' ', $value))) !== false) {
                // Champ « datetime-local » du navigateur : « 2026-10-18T20:00 ».
                $input[$doneField] = date('Y-m-d H:i:s', $time);
            } else {
                unset($input[$doneField]);
            }
        }

        $status = (int) ($input['status'] ?? $this->fields['status'] ?? self::INCOMING);

        if ($status === self::CLOSED) {
            $rootCause      = (string) ($input['root_cause'] ?? $this->fields['root_cause'] ?? '');
            $lessonsLearned = (string) ($input['lessons_learned'] ?? $this->fields['lessons_learned'] ?? '');

            if (SecurityIncidentRules::isClosureDocumentationMissing($rootCause, $lessonsLearned)) {
                Session::addMessageAfterRedirect(
                    __('The root cause and lessons learned are required to close a security incident.', 'grcmanager'),
                    false,
                    ERROR
                );

                return false;
            }
            // Issue #370 : pas de clôture tant qu'une étape obligatoire de remédiation est ouverte.
            if (
                isset($this->fields['id'])
                && \GlpiPlugin\Grcmanager\SecurityIncidentPlaybookTask::blocksClosure((int) $this->fields['id'])
            ) {
                Session::addMessageAfterRedirect(
                    __(
                        'Mandatory remediation steps are still open: mark them done or not applicable before closing.',
                        'grcmanager'
                    ),
                    false,
                    ERROR
                );

                return false;
            }
        }

        return $input;
    }

    public function rawSearchOptions()
    {
        $tab = $this->getSearchOptionsMain();

        // ISO/IEC 27001:2022 Annexe A A.5.24-27 classification fields absorbed from the plugin's
        // former lightweight register (issue #29): IDs 220+ deliberately clear of every ID
        // CommonITILObject/Change use for their own fields (checked against a real GLPI 11
        // instance: the highest core-used id below 400 is 154, Change's own highest is 211).
        $tab[] = [
            'id'       => 220,
            'table'    => $this->getTable(),
            'field'    => 'category',
            // « Catégorie » désigne déjà la catégorie GLPI de l'incident (paramétrable, issue #372).
            'name'     => __('Incident type', 'grcmanager'),
            'datatype' => 'specific',
            // Issue #143 : « est » pour les liens du tableau de bord.
            'searchtype' => ['contains', 'notcontains', 'equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 221,
            'table'    => $this->getTable(),
            'field'    => 'severity',
            'name'     => __('Severity', 'grcmanager'),
            'datatype' => 'specific',
            // Issue #143 : « est » pour les liens du tableau de bord.
            'searchtype' => ['contains', 'notcontains', 'equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 222,
            'table'    => $this->getTable(),
            'field'    => 'cia_impact',
            'name'     => __('CIA impact', 'grcmanager'),
            'datatype' => 'specific',
        ];

        $tab[] = [
            'id'       => 223,
            'table'    => $this->getTable(),
            'field'    => 'root_cause',
            'name'     => __('Root cause', 'grcmanager'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'       => 224,
            'table'    => $this->getTable(),
            'field'    => 'lessons_learned',
            'name'     => __('Lessons learned', 'grcmanager'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'       => 225,
            'table'    => $this->getTable(),
            'field'    => 'plugin_grcmanager_risks_id',
            'name'     => \GlpiPlugin\Grcmanager\Risk::getTypeName(1),
            'datatype' => 'specific',
        ];

        // Issue #128 : notifications réglementaires.
        $tab[] = [
            'id'       => 226,
            'table'    => $this->getTable(),
            'field'    => 'nis2_applicable',
            'name'     => __('Subject to NIS2', 'grcmanager'),
            'datatype' => 'bool',
        ];
        $tab[] = [
            'id'       => 227,
            'table'    => $this->getTable(),
            'field'    => 'personal_data_breach',
            'name'     => __('Personal data breach', 'grcmanager'),
            'datatype' => 'bool',
        ];
        $id = 228;
        // Les quatre premières échéances (NIS2, RGPD) gardent leurs numéros 228 à 231.
        foreach (array_slice(self::getRegulatoryLabels(), 0, 4, true) as $key => $label) {
            $tab[] = [
                'id'       => $id++,
                'table'    => $this->getTable(),
                'field'    => RegulatoryDeadlines::DEADLINES[$key][2],
                'name'     => sprintf(__('%s: notified on', 'grcmanager'), $label),
                'datatype' => 'datetime',
            ];
        }
        // Issue #600 : DORA et CRA, numéros 260 et suivants.
        $tab[] = [
            'id'       => 260,
            'table'    => $this->getTable(),
            'field'    => 'dora_major',
            'name'     => __('Major ICT-related incident (DORA)', 'grcmanager'),
            'datatype' => 'bool',
        ];
        $tab[] = [
            'id'       => 261,
            'table'    => $this->getTable(),
            'field'    => 'dora_classified_at',
            'name'     => __('DORA: classified as major on', 'grcmanager'),
            'datatype' => 'datetime',
        ];
        $tab[] = [
            'id'         => 262,
            'table'      => $this->getTable(),
            'field'      => 'cra_report_type',
            'name'       => __('CRA reporting', 'grcmanager'),
            'datatype'   => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id'       => 263,
            'table'    => $this->getTable(),
            'field'    => 'cra_product',
            'name'     => __('CRA: product concerned', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id'       => 264,
            'table'    => $this->getTable(),
            'field'    => 'cra_fix_available_at',
            'name'     => __('CRA: corrective measure available on', 'grcmanager'),
            'datatype' => 'datetime',
        ];
        $id = 265;
        foreach (array_slice(self::getRegulatoryLabels(), 4, 6, true) as $key => $label) {
            $tab[] = [
                'id'       => $id++,
                'table'    => $this->getTable(),
                'field'    => RegulatoryDeadlines::DEADLINES[$key][2],
                'name'     => sprintf(__('%s: notified on', 'grcmanager'), $label),
                'datatype' => 'datetime',
            ];
        }
        // Issue #1888 : AI Act, numéros 280 et suivants.
        array_push($tab, ...AiActIncident::searchOptions($this->getTable()));
        // Issue #168 : incident fictif créé par un exercice de crise.
        $tab[] = [
            'id'       => 232,
            'table'    => $this->getTable(),
            'field'    => 'is_exercise',
            'name'     => __('Crisis exercise', 'grcmanager'),
            'datatype' => 'bool',
        ];
        // Issue #370 : phases de réponse NIST.
        $phaseId = 236;
        foreach (self::getPhaseLabels() as $phase => $label) {
            $field = IncidentPhases::PHASES[$phase];
            if (!in_array($field, IncidentPhases::EDITABLE, true)) {
                continue;
            }
            $tab[] = [
                'id'       => $phaseId++,
                'table'    => $this->getTable(),
                'field'    => $field,
                'name'     => $label,
                'datatype' => 'datetime',
            ];
        }
        // Issue #372 : référence, source et identifiant externe.
        $tab[] = [
            'id'       => 233,
            'table'    => $this->getTable(),
            'field'    => 'reference',
            'name'     => __('Reference', 'grcmanager'),
            'datatype' => 'string',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'       => 234,
            'table'    => $this->getTable(),
            'field'    => 'source',
            'name'     => __('Source', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id'       => 235,
            'table'    => $this->getTable(),
            'field'    => 'external_id',
            'name'     => __('External identifier (EDR, SIEM...)', 'grcmanager'),
            'datatype' => 'string',
        ];

        return $tab;
    }

    /**
     * Issue #128 : libellés des échéances réglementaires (voir RegulatoryDeadlines).
     *
     * @return array<string, string>
     */
    public static function getRegulatoryLabels(): array
    {
        return [
            'nis2_early_warning' => __('NIS2: early warning (24 h)', 'grcmanager'),
            'nis2_notification'  => __('NIS2: incident notification (72 h)', 'grcmanager'),
            'nis2_final_report'  => __('NIS2: final report (1 month)', 'grcmanager'),
            'gdpr_notification'  => __('GDPR: notification to the supervisory authority (72 h)', 'grcmanager'),
            // Issue #600 : règlement délégué (UE) 2025/301, article 5 ; règlement (UE) 2024/2847, article 14.
            'dora_initial'       => __(
                'DORA: initial notification (4 h after classification, 24 h at most)',
                'grcmanager'
            ),
            'dora_intermediate'  => __('DORA: intermediate report (72 h)', 'grcmanager'),
            'dora_final'         => __('DORA: final report (1 month)', 'grcmanager'),
            'cra_early_warning'  => __('CRA: early warning (24 h)', 'grcmanager'),
            'cra_notification'   => __('CRA: notification (72 h)', 'grcmanager'),
            'cra_final_report'   => __('CRA: final report', 'grcmanager'),
        ] + AiActIncident::deadlineLabels();
    }

    /**
     * Issue #600 : types de signalement CRA (règlement (UE) 2024/2847, article 14).
     *
     * @return array<string, string>
     */
    public static function getCraReportTypes(): array
    {
        return [
            RegulatoryDeadlines::CRA_VULNERABILITY => __('Actively exploited vulnerability', 'grcmanager'),
            RegulatoryDeadlines::CRA_INCIDENT      => __('Severe incident affecting the product', 'grcmanager'),
        ];
    }

    /**
     * Issue #600 : champs utilisés pour les échéances réglementaires : régimes désactivés retirés
     * (référentiel DORA, option CRA) et décision RGPD du registre des violations (issue #620).
     *
     * @param list<array<string, mixed>> $incidents
     * @return list<array<string, mixed>>
     */
    public static function regulatoryFieldsList(array $incidents): array
    {
        return array_map(
            // Issue #1888 : AI Act seulement si son référentiel et son option sont activés.
            static fn (array $fields): array => AiActReportingConfig::restrict(
                CraReportingConfig::restrict($fields)
            ),
            array_values(\GlpiPlugin\Grcmanager\DataBreach::withAuthorityDecisions($incidents))
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function regulatoryFields(array $fields): array
    {
        return self::regulatoryFieldsList([$fields])[0];
    }

    /**
     * @param string $name
     * @return array{description?: string}
     */
    public static function cronInfo($name): array
    {
        return $name === 'regulatorydeadlines'
            ? ['description' => __(
                'Reports NIS2 / GDPR / DORA / CRA / AI Act notification deadlines that are near or past '
                    . 'with a follow-up',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Issue #128 : pour chaque incident ouvert soumis à NIS2 ou au RGPD, un suivi privé quand une
     * échéance de notification approche (moins d'un quart du délai restant) puis quand elle est
     * dépassée : une seule fois par niveau. Le suivi déclenche les notifications GLPI habituelles
     * aux acteurs de l'incident. Rien n'est envoyé à une autorité, aucun statut ne change.
     */
    public static function cronRegulatorydeadlines(CronTask $task): int
    {
        $quota = new TaskQuota();
        $count = self::runRegulatoryAlerts($quota);
        $task->addVolume($count);

        return $quota->finish($task, $count);
    }

    /**
     * Issue #2042 : au-delà du plafond, l'alerte attend le passage suivant ; les échéances qui peuvent encore être
     * tenues d'abord, la plus proche en premier.
     *
     * @return int nombre d'alertes ajoutées
     */
    public static function runRegulatoryAlerts(TaskQuota $quota): int
    {
        global $DB;

        $labels = self::getRegulatoryLabels();
        $count = 0;
        $rows = array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [
                'is_deleted' => 0,
                'NOT'        => ['status' => self::getClosedStatusArray()],
                'OR'         => self::regulatedCriteria(),
            ],
        ])));
        $fields = self::regulatoryFieldsList($rows);
        $due = [];
        foreach ($rows as $index => $row) {
            $alerted = json_decode((string) ($row['regulatory_alerts'] ?? ''), true);
            $alerted = is_array($alerted) ? array_values(array_map('strval', $alerted)) : [];
            // Issue #620 : pas d'alerte RGPD quand le registre porte la décision motivée de ne pas notifier.
            // Issue #600 : DORA et CRA seulement si leur référentiel ou leur option est activé.
            $toAlert = RegulatoryDeadlines::toAlert($fields[$index], $alerted);
            if ($toAlert !== []) {
                $due[] = [$row, $alerted, $toAlert];
            }
        }
        $rank = static fn (array $entry): array => min(array_map(
            static fn (array $deadline): array => [
                $deadline['status'] === RegulatoryDeadlines::STATUS_OVERDUE ? 1 : 0,
                (string) $deadline['due'],
            ],
            $entry[2]
        ));
        usort($due, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        $soon = date('Y-m-d H:i:s', time() + HOUR_TIMESTAMP);
        foreach ($due as [$row, $alerted, $toAlert]) {
            $before = $count;
            foreach ($toAlert as $deadline) {
                // Échue avant le passage suivant : l'alerte « bientôt due » n'aurait plus lieu d'être.
                $isLastCall = $deadline['status'] !== RegulatoryDeadlines::STATUS_OVERDUE
                    && (string) $deadline['due'] <= $soon;
                if (!$quota->take($isLastCall)) {
                    continue;
                }
                $message = match ($deadline['status']) {
                    RegulatoryDeadlines::STATUS_OVERDUE   => __(
                        'Deadline passed: “%1$s” was due no later than %2$s.',
                        'grcmanager'
                    ),
                    // Issue #1888 : AI Act, déployeur : « immédiatement », sans délai chiffré.
                    RegulatoryDeadlines::STATUS_IMMEDIATE => __(
                        'To do immediately: “%1$s” (incident detected on %2$s).',
                        'grcmanager'
                    ),
                    default                               => __(
                        'Deadline approaching: “%1$s” is due no later than %2$s.',
                        'grcmanager'
                    ),
                };
                (new ITILFollowup())->add([
                    'itemtype'   => self::class,
                    'items_id'   => (int) $row['id'],
                    'is_private' => 1,
                    'content'    => Fragment::ticketContent([
                        sprintf(
                            $message,
                            $labels[$deadline['key']] ?? $deadline['key'],
                            Html::convDateTime($deadline['due'])
                        ),
                        __(
                            'Nothing is sent to the authority automatically: make the notification, then enter its '
                                . 'date in “Regulatory notifications” on the incident.',
                            'grcmanager'
                        ),
                    ]),
                ]);
                $alerted[] = $deadline['key'] . ':' . $deadline['status'];
                $count++;
            }
            if ($count > $before) {
                $DB->update(
                    self::getTable(),
                    ['regulatory_alerts' => json_encode($alerted)],
                    ['id' => (int) $row['id']]
                );
            }
        }

        return $count;
    }

    /**
     * Issue #600 : incidents soumis à au moins un régime de notification (critère OR).
     *
     * @return array<string, mixed>
     */
    public static function regulatedCriteria(string $table = ''): array
    {
        $prefix = $table !== '' ? $table . '.' : '';

        return [
            $prefix . 'nis2_applicable'      => 1,
            $prefix . 'personal_data_breach' => 1,
            $prefix . 'dora_major'           => 1,
            $prefix . 'cra_report_type'      => RegulatoryDeadlines::CRA_TYPES,
        ] + AiActIncident::caseCriteria($table !== '' ? $table : self::getTable(), $prefix);
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        switch ($field) {
            case 'category':
                return self::categoryBadge($values[$field] ?? null);

            case 'severity':
                return self::severityBadge($values[$field] ?? null);

            case 'cia_impact':
                return self::ciaImpactBadges((string) ($values[$field] ?? ''));

            case 'plugin_grcmanager_risks_id':
                return self::riskLink((int) ($values[$field] ?? 0));

            case 'source':
                $source = (string) ($values[$field] ?? '');
                return $source === '' ? '' : htmlescape(self::getSources()[$source] ?? $source);

            case 'cra_report_type':
                $craType = (string) ($values[$field] ?? '');
                return $craType === '' ? '' : htmlescape(self::getCraReportTypes()[$craType] ?? $craType);

            case 'ai_act_case':
            case 'ai_act_role':
                $aiValue = (string) ($values[$field] ?? '');
                return $aiValue === '' ? '' : htmlescape(AiActIncident::fieldValues($field)[$aiValue] ?? $aiValue);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        $options['display'] = false;
        $options['name']    = $name;
        $options['value']   = $values[$field] ?? '';

        switch ($field) {
            case 'category':
                return Dropdown::showFromArray($name, self::getCategories(), $options);

            case 'severity':
                return Dropdown::showFromArray($name, self::getSeverities(), $options);

            case 'cia_impact':
                return Dropdown::showFromArray($name, self::getCiaAxisLabels(), $options);

            case 'source':
                return Dropdown::showFromArray($name, self::getSources(), $options);

            case 'cra_report_type':
                return Dropdown::showFromArray($name, self::getCraReportTypes(), $options);

            case 'ai_act_case':
            case 'ai_act_role':
                return Dropdown::showFromArray($name, AiActIncident::fieldValues($field) ?? [], $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    private static function categoryBadge(?string $value): string
    {
        $map = [
            'data_breach'         => ['bg-red-lt', 'ti-file-shredder', __('Data breach', 'grcmanager')],
            'malware'             => ['bg-orange-lt', 'ti-virus', __('Malware', 'grcmanager')],
            'unauthorized_access' => ['bg-purple-lt', 'ti-lock-open', __('Unauthorized access', 'grcmanager')],
            'availability'        => [
                'bg-yellow-lt',
                'ti-plug-connected-x',
                __('Unavailability / denial of service', 'grcmanager'),
            ],
            'other'               => ['bg-secondary-lt', 'ti-dots', __('Other', 'grcmanager')],
        ];

        [$class, $icon, $label] = $map[$value] ?? ['bg-secondary-lt', 'ti-help', (string) $value];

        return Badge::html($class, $icon, $label);
    }

    private static function severityBadge(?string $value): string
    {
        $map = [
            'minor'    => ['bg-yellow-lt', 'ti-alert-circle', __('Minor', 'grcmanager')],
            'major'    => ['bg-orange-lt', 'ti-alert-triangle', __('Major', 'grcmanager')],
            'critical' => ['bg-red-lt', 'ti-alert-octagon', __('Critical', 'grcmanager')],
        ];

        [$class, $icon, $label] = $map[$value] ?? ['bg-secondary-lt', 'ti-help', (string) $value];

        return Badge::html($class, $icon, $label);
    }

    private static function ciaImpactBadges(string $csv): string
    {
        $axes = SecurityIncidentRules::splitCiaImpact($csv);

        if ($axes === []) {
            return '';
        }

        $labels = self::getCiaAxisLabels();
        $badges = [];

        foreach ($axes as $axis) {
            $badges[] = Badge::html('bg-azure-lt', null, $labels[$axis] ?? $axis);
        }

        return implode(' ', $badges);
    }

    private static function riskLink(int $riskId): string
    {
        if (!SecurityIncidentRules::isLinkedToRisk($riskId)) {
            return '';
        }

        // Titre du risque seulement pour qui peut lire le registre des risques.
        $risk = new \GlpiPlugin\Grcmanager\Risk();
        if (!$risk->can($riskId, READ)) {
            return '';
        }

        return Fragment::link($risk->getFormURLWithID($riskId), (string) $risk->fields['title']);
    }
}
