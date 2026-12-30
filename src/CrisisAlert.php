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

use CommonDBTM;
use CommonGLPI;
use Config;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\CrisisAlertTables as Tables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Continuity\CrisisAlertRules as Rules;
use GlpiPlugin\Grcmanager\Services\Crisis\CrisisCommunicationRules;
use Group_User;
use Html;
use ITILFollowup;
use NotificationEvent;
use PluginGrcmanagerSecurityIncident;
use Session;
use User;
use UserEmail;

/**
 * Issue #1897 : alerte de crise (ISO 22301, 8.4.3). Lancée depuis une cellule de crise, un exercice ou
 * un plan de continuité, elle appelle des personnes par les notifications de GLPI, reçoit leur accusé de
 * réception dans GLPI et passe aux suppléants quand personne ne confirme.
 *
 * - Lancer, relancer un suppléant ou arrêter : droit de modifier la continuité, dans l'entité, et droit
 *   de modifier la source (incident de la cellule de crise, ou plan). Suivre : lecture des mêmes.
 * - Répondre : la personne alertée elle-même, connectée, sans aucun droit sur le plugin. Le courriel ne
 *   contient que l'adresse de la page, jamais de jeton.
 * - Rien ne part sans une action humaine, sauf la suite d'une cascade lancée avec « suite automatique ».
 *   Chaque personne n'est appelée qu'une fois par alerte et une seule alerte est ouverte par source.
 * - Les numéros de téléphone sont lus sur la fiche GLPI au moment de l'affichage, pour qui gère l'alerte :
 *   jamais copiés dans la table, un courriel ou un journal.
 */
class CrisisAlert extends CommonDBTM
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const EVENT = 'crisis_alert';
    public const CRON_NAME = 'crisisalert';
    public const AUDIT_ACTION = 'crisis_alert';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'crisis_alert_enabled';
    public const DELAY_KEY = 'crisis_alert_delay';
    public const AUTO_KEY = 'crisis_alert_auto';
    public const CONFIG_KEYS = [self::ENABLED_KEY, self::DELAY_KEY, self::AUTO_KEY];

    /** Éléments depuis lesquels une alerte se lance. */
    public const SOURCES = [CrisisExercise::class, ContinuityPlan::class];

    private const LOCK = 'grcmanager_crisisalert_';

    /** Personne à qui la notification en cours est adressée (posé par notifyPerson(), jamais par une requête). */
    public int $notifiedUserId = 0;

    public static function getTable($classname = null)
    {
        return Tables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Crisis alert', 'Crisis alerts', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-urgent';
    }

    // Aucun accès générique (API, actions en masse, recherche) : les droits dépendent de l'incident ou du
    // plan. Tout passe par canRead(), canManage() et answer().

    public static function canView(): bool
    {
        return false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canUpdate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/crisisalert.form.php';
    }

    public function getPageURLWithID(): string
    {
        return self::getPageURL() . '?id=' . (int) $this->getID();
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    // ------------------------------------------------------------------
    // Réglages (Configuration > GRC Manager > Risques et incidents)
    // ------------------------------------------------------------------

    /**
     * @return array{enabled: bool, delay: int, auto: bool}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, self::CONFIG_KEYS);

        return [
            'enabled' => ($values[self::ENABLED_KEY] ?? '0') === '1',
            'delay'   => Rules::sanitizeDelay($values[self::DELAY_KEY] ?? Rules::DEFAULT_DELAY),
            'auto'    => ($values[self::AUTO_KEY] ?? '0') === '1',
        ];
    }

    public static function isEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    /**
     * Enregistre les réglages et aligne la tâche automatique sur l'interrupteur.
     *
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): void
    {
        $enabled = !empty($input['enabled']);
        $values = [
            self::ENABLED_KEY => $enabled ? '1' : '0',
            self::DELAY_KEY   => (string) Rules::sanitizeDelay($input['delay'] ?? null),
            self::AUTO_KEY    => empty($input['auto']) ? '0' : '1',
        ];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
        $task = new CronTask();
        if ($task->getFromDBByCrit(['itemtype' => self::class, 'name' => self::CRON_NAME])) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $values]);
    }

    // ------------------------------------------------------------------
    // Source de l'alerte et droits
    // ------------------------------------------------------------------

    public static function sourceOf(string $itemtype, int $itemsId): CrisisExercise|ContinuityPlan|null
    {
        if ($itemsId <= 0 || !in_array($itemtype, self::SOURCES, true)) {
            return null;
        }
        $source = $itemtype === ContinuityPlan::class ? new ContinuityPlan() : new CrisisExercise();

        return $source->getFromDB($itemsId) ? $source : null;
    }

    private function source(): CrisisExercise|ContinuityPlan|null
    {
        return self::sourceOf((string) ($this->fields['itemtype'] ?? ''), (int) ($this->fields['items_id'] ?? 0));
    }

    /** Suivre les alertes d'une source : lecture de la continuité, et de l'incident ou du plan. */
    public static function canRead(CrisisExercise|ContinuityPlan|null $source): bool
    {
        if ($source === null || !(bool) Session::haveRight(self::RIGHTNAME, READ)) {
            return false;
        }
        if ($source instanceof ContinuityPlan) {
            return (bool) $source->can($source->getID(), READ);
        }
        $incident = $source->getIncident();

        return $incident !== null && (bool) $incident->can($incident->getID(), READ)
            && (bool) Session::haveAccessToEntity((int) $incident->fields['entities_id']);
    }

    /** Lancer, poursuivre ou arrêter : modification de la continuité, et de l'incident ou du plan. */
    public static function canManage(CrisisExercise|ContinuityPlan|null $source): bool
    {
        if ($source === null || !self::canRead($source) || !(bool) Session::haveRight(self::RIGHTNAME, UPDATE)) {
            return false;
        }

        $item = $source instanceof ContinuityPlan ? $source : $source->getIncident();

        return $item !== null && (bool) $item->can($item->getID(), UPDATE);
    }

    public function isReadable(): bool
    {
        return self::canRead($this->source());
    }

    public function isManageable(): bool
    {
        return self::canManage($this->source());
    }

    /** Une cellule de crise ou un exercice terminé, un plan à la corbeille : plus d'alerte. */
    private static function isClosed(CrisisExercise|ContinuityPlan $source): bool
    {
        return $source instanceof CrisisExercise
            ? !empty($source->fields['ended_at'])
            : !empty($source->fields['is_deleted']);
    }

    /** Ouverte : fonction activée, alerte ni arrêtée ni périmée. */
    public function isOpen(): bool
    {
        return self::isEnabled()
            && (string) ($this->fields['status'] ?? '') === Rules::STATUS_RUNNING
            && !Rules::isExpired((string) $this->fields['started_at'], self::now());
    }

    // ------------------------------------------------------------------
    // Préparation : modèle, message et personnes proposés
    // ------------------------------------------------------------------

    /** Un compte actif qui a un profil dans l'entité de l'alerte. */
    private static function eligible(int $usersId, int $entity): bool
    {
        $user = new User();

        return $usersId > 0
            && $user->getFromDB($usersId)
            && !empty($user->fields['is_active'])
            && empty($user->fields['is_deleted'])
            && NotificationSupport::profilesIn($usersId, $entity, false) !== [];
    }

    /**
     * Membres d'un groupe, par identifiant.
     *
     * @return list<int>
     */
    private static function members(int $groupId): array
    {
        global $DB;

        $members = [];
        foreach (
            $DB->request([
                'SELECT' => ['users_id'],
                'FROM'   => Group_User::getTable(),
                'WHERE'  => ['groups_id' => $groupId],
                'ORDER'  => 'users_id',
            ]) as $row
        ) {
            $members[] = (int) $row['users_id'];
        }

        return $members;
    }

    /**
     * Chaînes d'appel proposées : personnes et groupes du plan, puis liste de diffusion du modèle avec
     * ses suppléants, telle que la personne qui prépare l'alerte peut la voir. Les contacts officiels
     * n'ont pas de compte GLPI : ils sont nommés à part, à prévenir autrement.
     *
     * @return array{chains: list<array{key: string, label: string, levels: list<list<int>>}>,
     *     external: list<string>, excluded: int, hidden: int}
     */
    private static function candidates(CrisisExercise|ContinuityPlan $source, int $templateId): array
    {
        $entity = (int) $source->fields['entities_id'];
        /** @var array<string, array{label: string, levels: list<list<int>>}> $raw */
        $raw = [];
        if ($source instanceof ContinuityPlan) {
            $owner = (int) $source->fields['users_id'];
            $raw['plan:owner'] = ['label' => __('Plan owner', 'grcmanager'), 'levels' => [[$owner]]];
            $groups = [
                'groups_id_crisis' => __('Crisis team of the plan', 'grcmanager'),
                'groups_id_oncall' => __('On-call team of the plan', 'grcmanager'),
            ];
            foreach ($groups as $field => $label) {
                $raw['plan:' . $field] = [
                    'label' => $label, 'levels' => [self::members((int) $source->fields[$field])],
                ];
            }
        }
        $external = [];
        $list = CrisisMessageRecipient::listFor($templateId, $entity);
        foreach ($list['recipients'] as $recipient) {
            if ($recipient['type'] === CrisisCommunicationRules::RECIPIENT_CONTACT) {
                $external[] = (string) $recipient['name'];
                continue;
            }
            $people = $recipient['type'] === CrisisCommunicationRules::RECIPIENT_GROUP
                ? self::members((int) $recipient['items_id']) : [(int) $recipient['items_id']];
            // Un suppléant dont le titulaire est masqué ou externe forme sa propre chaîne.
            $parent = 'list:' . (int) $recipient['deputy_of'];
            if ((int) $recipient['deputy_of'] > 0 && isset($raw[$parent])) {
                $raw[$parent]['levels'][] = $people;
            } else {
                $raw['list:' . (int) $recipient['id']] = [
                    'label' => (string) $recipient['name'], 'levels' => [$people],
                ];
            }
        }

        $chains = [];
        $excluded = [];
        foreach ($raw as $key => $chain) {
            $levels = [];
            foreach ($chain['levels'] as $people) {
                $kept = [];
                foreach ($people as $usersId) {
                    if (self::eligible($usersId, $entity)) {
                        $kept[] = $usersId;
                    } elseif ($usersId > 0) {
                        $excluded[$usersId] = true;
                    }
                }
                $levels[] = $kept;
            }
            $levels = Rules::levels($levels);
            if ($levels !== []) {
                $chains[] = ['key' => (string) $key, 'label' => $chain['label'], 'levels' => $levels];
            }
        }

        return [
            'chains' => $chains, 'external' => $external, 'excluded' => count($excluded),
            'hidden' => (int) $list['hidden'],
        ];
    }

    /** Les courriels de GLPI sont-ils activés ? Sinon, l'alerte n'apparaît que dans « Mon espace GRC ». */
    private static function mailEnabled(): bool
    {
        global $CFG_GLPI;

        return !empty($CFG_GLPI['use_notifications']) && !empty($CFG_GLPI['notifications_mailing']);
    }

    /**
     * Page de préparation : rien n'est envoyé.
     *
     * @return array<string, mixed>
     */
    public static function prepareData(CrisisExercise|ContinuityPlan $source, int $templateId): array
    {
        $item = $source instanceof CrisisExercise ? $source->getIncident() : $source;
        $rows = [];
        $templates = [];
        foreach (CrisisMessageTemplate::activeTemplates() as $row) {
            $rows[(int) $row['id']] = $row;
            $templates[] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'situation' => (string) $row['situation'],
                'stage'     => (string) $row['stage'],
            ];
        }
        $templates = CrisisCommunicationRules::sortTemplates(
            $templates,
            CrisisCommunicationRules::situationFor((string) ($item->fields['category'] ?? ''), false)
        );
        if (!isset($rows[$templateId])) {
            $templateId = $templates[0]['id'] ?? 0;
        }
        $settings = self::settings();
        $candidates = self::candidates($source, $templateId);
        foreach ($candidates['chains'] as &$chain) {
            $chain['levels'] = array_map(
                static fn (array $people): array => array_map(
                    static fn (int $usersId): string => (string) getUserName($usersId),
                    $people
                ),
                $chain['levels']
            );
        }
        unset($chain);
        $values = $item === null ? [] : CrisisCommunication::valuesFor($item);
        $missing = __('[to be completed]', 'grcmanager');
        $fill = static fn (string $field): string => CrisisCommunicationRules::fill(
            (string) ($rows[$templateId][$field] ?? ''),
            $values,
            $missing
        );

        return $candidates + [
            'itemtype'     => $source::class,
            'items_id'     => (int) $source->getID(),
            'source'       => self::sourceSummary($source),
            'running'      => self::running($source)?->getPageURLWithID() ?? '',
            'closed'       => self::isClosed($source),
            'templates'    => $templates,
            'template_id'  => $templateId,
            'subject'      => CrisisCommunicationRules::subject($fill('subject')),
            'message'      => $fill('body'),
            // Fixé par la cellule de crise ; à choisir pour un plan.
            'exercise'     => $source instanceof CrisisExercise ? $source->isDrill() : null,
            'delay'        => $settings['delay'],
            'min_delay'    => Rules::MIN_DELAY,
            'max_delay'    => Rules::MAX_DELAY,
            'auto'         => $settings['auto'],
            'mail_enabled' => self::mailEnabled(),
            'action'       => self::getPageURL(),
        ];
    }

    /**
     * @return array{name: string, url: string, plan: bool}
     */
    private static function sourceSummary(CrisisExercise|ContinuityPlan $source): array
    {
        if ($source instanceof ContinuityPlan) {
            return [
                'name' => (string) $source->fields['name'],
                'url'  => ContinuityPlan::getFormURLWithID((int) $source->getID()),
                'plan' => true,
            ];
        }

        return [
            'name' => (string) ($source->getIncident()?->fields['name'] ?? ''),
            'url'  => CrisisExercise::getFormURLWithID((int) $source->getID()),
            'plan' => false,
        ];
    }

    // ------------------------------------------------------------------
    // Lancement et cascade
    // ------------------------------------------------------------------

    /** Alerte encore ouverte de cette source, ou null. */
    private static function running(CrisisExercise|ContinuityPlan $source): ?self
    {
        $alert = new self();
        $criteria = [
            'itemtype' => $source::class, 'items_id' => (int) $source->getID(), 'status' => Rules::STATUS_RUNNING,
        ];
        foreach ($alert->find($criteria, ['id DESC']) as $row) {
            if (!Rules::isExpired((string) $row['started_at'], self::now())) {
                $alert->getFromDB((int) $row['id']);

                return $alert;
            }
        }

        return null;
    }

    /**
     * Lance une alerte et appelle les titulaires. Renvoie son identifiant, ou un message d'erreur. Les
     * personnes retenues sont relues de la liste proposée : une clé forgée est ignorée.
     *
     * @param array<string, mixed> $input
     */
    public static function launch(CrisisExercise|ContinuityPlan $source, array $input): int|string
    {
        global $DB;

        if (!self::isEnabled() || !self::canManage($source)) {
            return __('You are not allowed to launch an alert here.', 'grcmanager');
        }
        if (self::isClosed($source)) {
            return __('The crisis room is closed: no alert can be launched any more.', 'grcmanager');
        }
        if (empty($input['confirm'])) {
            return __('Tick the confirmation box to launch the alert.', 'grcmanager');
        }
        if ($source instanceof CrisisExercise) {
            $exercise = $source->isDrill();
        } elseif (in_array($input['kind'] ?? '', ['exercise', 'real'], true)) {
            $exercise = $input['kind'] === 'exercise';
        } else {
            return __('Say whether this is an exercise or a real alert.', 'grcmanager');
        }
        $templateId = (int) ($input[CrisisMessageRecipient::TEMPLATE_FK] ?? 0);
        $template = new CrisisMessageTemplate();
        if ($templateId <= 0 || !$template->getFromDB($templateId) || empty($template->fields['is_active'])) {
            return __('Choose an active message template.', 'grcmanager');
        }
        $subject = CrisisCommunicationRules::subject((string) ($input['subject'] ?? ''));
        $message = CrisisCommunicationRules::body((string) ($input['message'] ?? ''));
        if ($subject === '' || $message === '') {
            return __('The subject and the message are required.', 'grcmanager');
        }
        $chains = self::candidates($source, $templateId)['chains'];
        $keys = CrisisCommunicationRules::selectedRecipients($input['chains'] ?? [], array_column($chains, 'key'));
        $chains = array_values(array_filter(
            $chains,
            static fn (array $chain): bool => in_array($chain['key'], $keys, true)
        ));
        if ($chains === []) {
            return __('Tick at least one person or group to alert.', 'grcmanager');
        }
        if (Rules::countPeople(array_column($chains, 'levels')) > Rules::MAX_PEOPLE) {
            return sprintf(__('An alert can call %d people at most.', 'grcmanager'), Rules::MAX_PEOPLE);
        }

        // Deux envois simultanés (double clic, deux personnes) ne lancent pas deux alertes.
        $lock = self::LOCK . 'source_' . ($source instanceof ContinuityPlan ? 'plan_' : 'cell_') . $source->getID();
        $busy = __('An alert is already in progress here: follow it or end it first.', 'grcmanager');
        if (!$DB->getLock($lock)) {
            return $busy;
        }
        try {
            if (self::running($source) !== null) {
                return $busy;
            }
            $alert = new self();
            $id = (int) $alert->add([
                'entities_id'   => (int) $source->fields['entities_id'],
                'itemtype'      => $source::class,
                'items_id'      => (int) $source->getID(),
                'subject'       => $subject,
                'message'       => $message,
                'is_exercise'   => $exercise ? 1 : 0,
                'is_auto'       => empty($input['auto']) ? 0 : 1,
                'delay_minutes' => Rules::sanitizeDelay($input['delay'] ?? null),
                'status'        => Rules::STATUS_RUNNING,
                'users_id'      => (int) Session::getLoginUserID(),
                'started_at'    => self::now(),
            ]);
            if ($id <= 0 || !$alert->getFromDB($id)) {
                return __('The alert could not be launched.', 'grcmanager');
            }
            foreach ($chains as $chain => $data) {
                foreach ($data['levels'] as $level => $people) {
                    foreach ($people as $usersId) {
                        $DB->insert(Tables::RECIPIENTS, [
                            Tables::ALERT_FK => $id,
                            'chain'          => $chain,
                            'chain_label'    => mb_substr($data['label'], 0, 255),
                            'level'          => $level,
                            'users_id'       => $usersId,
                            'state'          => Rules::PENDING,
                        ]);
                    }
                }
            }
        } finally {
            $DB->releaseLock($lock);
        }
        $alert->audit('launch', [
            'exercise' => $exercise, 'auto' => (bool) $alert->fields['is_auto'],
            'delay'    => (int) $alert->fields['delay_minutes'], 'chains' => count($chains),
        ]);
        $people = $alert->advance(null, false);
        $alert->journal([
            sprintf(__('Crisis alert launched: "%s".', 'grcmanager'), $subject),
            sprintf(_n('%d person called.', '%d people called.', $people, 'grcmanager'), $people),
        ]);

        return $id;
    }

    /**
     * Destinataires de l'alerte.
     *
     * @return list<array<string, mixed>>
     */
    private function recipients(): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::RECIPIENTS,
            'WHERE' => [Tables::ALERT_FK => (int) $this->getID()],
            'ORDER' => ['chain', 'level', 'id'],
        ])));
    }

    /**
     * Appelle le niveau suivant : des chaînes qui le demandent (délai passé ou indisponibilité), ou d'une
     * seule chaîne non confirmée quand une personne clique dessus. L'alerte est relue sous verrou : arrêtée
     * entre-temps, rien ne part.
     *
     * @return int personnes appelées
     */
    private function advance(?int $chain, bool $automatic): int
    {
        global $DB;

        $lock = self::LOCK . (int) $this->getID();
        if (!$DB->getLock($lock)) {
            return 0;
        }
        $called = [];
        try {
            if (!$this->getFromDB((int) $this->getID()) || !$this->isOpen()) {
                return 0;
            }
            $rows = $this->recipients();
            foreach (Rules::chains($rows, (int) $this->fields['delay_minutes'], self::now()) as $key => $state) {
                $wanted = $chain === null
                    ? $state['status'] === Rules::CHAIN_DUE
                    : $chain === $key && $state['status'] !== Rules::CHAIN_COVERED;
                if (!$wanted || $state['next_level'] === null) {
                    continue;
                }
                foreach ($rows as $row) {
                    if ((int) $row['chain'] === $key && (int) $row['level'] === $state['next_level']) {
                        $usersId = $this->contact($row);
                        if ($usersId > 0) {
                            $called[] = $usersId;
                        }
                    }
                }
            }
        } finally {
            $DB->releaseLock($lock);
        }
        if ($called !== []) {
            $this->audit('call', ['automatic' => $automatic, 'users_id' => $called]);
        }

        return count($called);
    }

    /**
     * Appelle une personne, une seule fois par alerte : déjà appelée dans une autre chaîne, sa réponse et
     * l'heure de son appel sont reprises sans nouveau message.
     *
     * @param array<string, mixed> $row
     * @return int personne à qui un message vient d'être adressé, 0 sinon
     */
    private function contact(array $row): int
    {
        global $DB;

        $usersId = (int) $row['users_id'];
        $known = $usersId <= 0 ? null : $DB->request([
            'FROM'  => Tables::RECIPIENTS,
            'WHERE' => [
                Tables::ALERT_FK => (int) $this->getID(),
                'users_id'       => $usersId,
                'NOT'            => ['state' => Rules::PENDING],
            ],
            'LIMIT' => 1,
        ])->current();
        $new = false;
        if ($known !== null) {
            $values = array_intersect_key($known, array_flip([
                'state', 'has_email', 'notified_at', 'answered_at', 'confirmed_at',
            ]));
        } elseif (self::eligible($usersId, (int) $this->fields['entities_id'])) {
            $new = true;
            $values = [
                'state'       => Rules::NOTIFIED,
                'has_email'   => self::mailEnabled() && (string) UserEmail::getDefaultForUser($usersId) !== '' ? 1 : 0,
                'notified_at' => self::now(),
            ];
        } else {
            $values = ['state' => Rules::UNREACHABLE];
        }
        $DB->update(Tables::RECIPIENTS, $values, ['id' => (int) $row['id'], 'state' => Rules::PENDING]);
        if ($DB->affectedRows() !== 1 || !$new) {
            return 0;
        }
        $this->notifiedUserId = $usersId;
        NotificationEvent::raiseEvent(self::EVENT, $this, ['entities_id' => (int) $this->fields['entities_id']]);
        $this->notifiedUserId = 0;

        return $usersId;
    }

    /** Appelle le suppléant d'une chaîne sans attendre le délai (clic d'une personne qui gère l'alerte). */
    public function callNext(int $chain): int
    {
        return $this->isManageable() ? $this->advance($chain, false) : 0;
    }

    /**
     * Termine l'alerte : plus aucun appel ni réponse. Sans effet si elle l'est déjà.
     */
    private function end(string $reason): bool
    {
        global $DB;

        $DB->update(self::getTable(), [
            'status'       => Rules::STATUS_ENDED,
            'ended_at'     => self::now(),
            'end_reason'   => $reason,
            'users_id_end' => (int) Session::getLoginUserID(),
        ], ['id' => (int) $this->getID(), 'status' => Rules::STATUS_RUNNING]);
        if ($DB->affectedRows() !== 1) {
            return false;
        }
        $this->getFromDB((int) $this->getID());
        $summary = $this->summary();
        $this->audit('end', ['reason' => $reason] + $summary);
        $this->journal(array_merge(
            [sprintf(__('Crisis alert ended: "%s".', 'grcmanager'), (string) $this->fields['subject'])],
            self::summaryLines($summary)
        ));

        return true;
    }

    /** Arrêt par une personne qui gère l'alerte. */
    public function stop(): bool
    {
        return $this->isManageable() && $this->end(Rules::END_MANUAL);
    }

    /** La cellule de crise ou l'exercice se termine : son alerte aussi (CrisisExercise::finish()). */
    public static function endForSource(CrisisExercise|ContinuityPlan $source): void
    {
        $criteria = [
            'itemtype' => $source::class, 'items_id' => (int) $source->getID(), 'status' => Rules::STATUS_RUNNING,
        ];
        foreach (array_keys((new self())->find($criteria)) as $id) {
            $alert = new self();
            if ($alert->getFromDB((int) $id)) {
                $alert->end(Rules::END_CLOSED);
            }
        }
    }

    // ------------------------------------------------------------------
    // Accusé de réception
    // ------------------------------------------------------------------

    /**
     * Ligne de la personne dans cette alerte, si elle a été appelée.
     *
     * @return array<string, mixed>|null
     */
    private function rowOf(int $usersId): ?array
    {
        if ($usersId <= 0) {
            return null;
        }
        foreach ($this->recipients() as $row) {
            if (
                (int) $row['users_id'] === $usersId
                && !in_array($row['state'], [Rules::PENDING, Rules::UNREACHABLE], true)
            ) {
                return $row;
            }
        }

        return null;
    }

    public function isAddressedTo(int $usersId): bool
    {
        return $this->rowOf($usersId) !== null;
    }

    /**
     * Réponse de la personne connectée, pour elle seule : jamais sous une identité prise par un
     * administrateur. Elle peut changer de réponse tant que l'alerte est ouverte.
     */
    public function answer(string $answer): bool
    {
        global $DB;

        $usersId = (int) Session::getLoginUserID();
        if (
            !in_array($answer, Rules::ANSWERS, true)
            || Session::isImpersonateActive()
            || !$this->isOpen()
        ) {
            return false;
        }
        $row = $this->rowOf($usersId);
        if ($row === null) {
            return false;
        }
        $confirmed = null;
        if (in_array($answer, Rules::CONFIRMED, true)) {
            $confirmed = !empty($row['confirmed_at']) ? (string) $row['confirmed_at'] : self::now();
        }
        $DB->update(Tables::RECIPIENTS, [
            'state' => $answer, 'answered_at' => self::now(), 'confirmed_at' => $confirmed,
        ], [
            Tables::ALERT_FK => (int) $this->getID(),
            'users_id'       => $usersId,
            'NOT'            => ['state' => [Rules::PENDING, Rules::UNREACHABLE]],
        ]);
        $this->audit('answer', ['answer' => $answer]);
        MySpace::forgetCount();

        return true;
    }

    /**
     * Alertes ouvertes adressées à la personne (« Mon espace GRC » : seulement celles sans réponse).
     *
     * @return list<array{id: int, name: string, date: string, url: string}>
     */
    public static function forUser(int $usersId, bool $unanswered): array
    {
        global $DB;

        if ($usersId <= 0 || !self::isEnabled()) {
            return [];
        }
        $states = $unanswered ? [Rules::NOTIFIED] : array_merge([Rules::NOTIFIED], Rules::ANSWERS);
        $ids = [];
        foreach (
            $DB->request([
                'SELECT'     => [Tables::RECIPIENTS . '.' . Tables::ALERT_FK],
                'DISTINCT'   => true,
                'FROM'       => Tables::RECIPIENTS,
                'INNER JOIN' => [
                    Tables::ALERTS => [
                        'ON' => [Tables::RECIPIENTS => Tables::ALERT_FK, Tables::ALERTS => 'id'],
                    ],
                ],
                'WHERE'      => [
                    Tables::RECIPIENTS . '.users_id' => $usersId,
                    Tables::RECIPIENTS . '.state'    => $states,
                    Tables::ALERTS . '.status'       => Rules::STATUS_RUNNING,
                ],
            ]) as $row
        ) {
            $ids[] = (int) $row[Tables::ALERT_FK];
        }
        $list = [];
        foreach ($ids as $id) {
            $alert = new self();
            if ($alert->getFromDB($id) && $alert->isOpen()) {
                $list[] = [
                    'id'   => $id,
                    'name' => $alert->subjectLine(),
                    'date' => (string) $alert->fields['started_at'],
                    'url'  => $alert->getPageURLWithID(),
                ];
            }
        }

        return $list;
    }

    /** Objet, précédé de la mention d'exercice s'il y a lieu (langue courante). */
    public function subjectLine(): string
    {
        $subject = (string) $this->fields['subject'];

        return empty($this->fields['is_exercise']) ? $subject : sprintf(__('[EXERCISE] %s', 'grcmanager'), $subject);
    }

    // ------------------------------------------------------------------
    // Suivi
    // ------------------------------------------------------------------

    /**
     * @return array{people: int, confirmed: int, available: int, unavailable: int, waiting: int, chains: int,
     *     covered: int, mobilisation: ?int, average: ?int}
     */
    private function summary(): array
    {
        return Rules::summary(
            $this->recipients(),
            (string) $this->fields['started_at'],
            (int) $this->fields['delay_minutes'],
            self::now()
        );
    }

    /**
     * Bilan en texte pour le journal de crise : des nombres, aucun nom ni numéro.
     *
     * @param array{people: int, confirmed: int, unavailable: int, mobilisation: ?int, ...} $summary
     * @return list<string>
     */
    private static function summaryLines(array $summary): array
    {
        return [
            sprintf(
                __('People called: %1$d; confirmed: %2$d; unavailable: %3$d.', 'grcmanager'),
                $summary['people'],
                $summary['confirmed'],
                $summary['unavailable']
            ),
            $summary['mobilisation'] === null
                ? __('Mobilisation incomplete: not everyone needed has confirmed.', 'grcmanager')
                : sprintf(__('Mobilisation time: %d min.', 'grcmanager'), $summary['mobilisation']),
        ];
    }

    /**
     * Libellé, couleur et icône de chaque état d'une personne.
     *
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function stateInfos(): array
    {
        $grey = 'bg-secondary-subtle text-secondary-emphasis';

        return [
            Rules::PENDING     => [
                'label' => __('In reserve', 'grcmanager'), 'class' => $grey, 'icon' => 'ti-user-pause',
            ],
            Rules::NOTIFIED    => [
                'label' => __('No answer yet', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis', 'icon' => 'ti-hourglass',
            ],
            Rules::RECEIVED    => [
                'label' => __('Alert received', 'grcmanager'),
                'class' => 'bg-info-subtle text-info-emphasis', 'icon' => 'ti-checks',
            ],
            Rules::AVAILABLE   => [
                'label' => __('Available', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis', 'icon' => 'ti-user-check',
            ],
            Rules::UNAVAILABLE => [
                'label' => __('Unavailable', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis', 'icon' => 'ti-user-x',
            ],
            Rules::UNREACHABLE => [
                'label' => __('Account not usable', 'grcmanager'), 'class' => $grey, 'icon' => 'ti-user-off',
            ],
        ];
    }

    /**
     * Numéros de la fiche GLPI, lus à l'affichage : seulement pour qui gère l'alerte et peut lire les
     * utilisateurs.
     *
     * @return list<string>
     */
    private static function phones(int $usersId): array
    {
        $user = new User();
        if ($usersId <= 0 || !$user->getFromDB($usersId)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (string $field): string => trim((string) ($user->fields[$field] ?? '')),
            ['mobile', 'phone', 'phone2']
        ))));
    }

    /**
     * Page de l'alerte : réponse de la personne connectée si elle est appelée, suivi si elle a le droit.
     *
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $usersId = (int) Session::getLoginUserID();
        $mine = $this->rowOf($usersId);
        $source = $this->source();
        $readable = self::canRead($source);
        $open = $this->isOpen();

        return [
            'alert'        => [
                'id'       => (int) $this->getID(),
                'subject'  => (string) $this->fields['subject'],
                'message'  => (string) $this->fields['message'],
                'exercise' => !empty($this->fields['is_exercise']),
                'started'  => (string) $this->fields['started_at'],
                'author'   => (string) getUserName((int) $this->fields['users_id']),
                'open'     => $open,
            ],
            'mine'         => $mine === null ? null : [
                'state'    => (string) $mine['state'],
                'answered' => (string) ($mine['answered_at'] ?? ''),
            ],
            'impersonated' => (bool) Session::isImpersonateActive(),
            'states'       => self::stateInfos(),
            'action'       => self::getPageURL(),
            'tracking'     => $readable && $source !== null ? $this->trackingData($source, $open) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trackingData(CrisisExercise|ContinuityPlan $source, bool $open): array
    {
        $manage = self::canManage($source);
        $withPhones = $manage && (bool) User::canView();
        $rows = $this->recipients();
        $started = (string) $this->fields['started_at'];
        $states = Rules::chains($rows, (int) $this->fields['delay_minutes'], self::now());
        $chains = [];
        foreach ($rows as $row) {
            $key = (int) $row['chain'];
            $chains[$key] ??= [
                'key' => $key, 'label' => (string) $row['chain_label'], 'people' => [],
            ] + $states[$key];
            $chains[$key]['people'][] = [
                'name'     => (int) $row['users_id'] > 0
                    ? (string) getUserName((int) $row['users_id']) : __('Deleted user', 'grcmanager'),
                'level'    => (int) $row['level'],
                'state'    => (string) $row['state'],
                'called'   => (string) ($row['notified_at'] ?? ''),
                'answered' => (string) ($row['answered_at'] ?? ''),
                'minutes'  => Services\Exercise\CrisisExercise::minutesSince(
                    (string) ($row['notified_at'] ?? $started),
                    $row['answered_at'] ?? null
                ),
                'email'    => !empty($row['has_email']),
                'phones'   => $withPhones ? self::phones((int) $row['users_id']) : [],
            ];
        }

        return [
            'chains'      => array_values($chains),
            'summary'     => $this->summary(),
            'source'      => self::sourceSummary($source),
            'can_manage'  => $manage && $open,
            'with_phones' => $withPhones,
            'auto'        => !empty($this->fields['is_auto']),
            'delay'       => (int) $this->fields['delay_minutes'],
            'ended'       => (string) ($this->fields['ended_at'] ?? ''),
            'end_reason'  => (string) $this->fields['end_reason'],
        ];
    }

    /**
     * Alertes d'une source, les plus récentes d'abord : des nombres, sans nom. Utilisé aussi par le rapport
     * d'exercice archivé, que des lecteurs sans droit sur la continuité peuvent ouvrir.
     *
     * @return list<array<string, mixed>>
     */
    public static function reportFor(CrisisExercise|ContinuityPlan $source): array
    {
        $list = [];
        $criteria = ['itemtype' => $source::class, 'items_id' => (int) $source->getID()];
        foreach (array_keys((new self())->find($criteria, ['id DESC'], 50)) as $id) {
            $alert = new self();
            if (!$alert->getFromDB((int) $id)) {
                continue;
            }
            $list[] = [
                'url'      => $alert->getPageURLWithID(),
                'subject'  => (string) $alert->fields['subject'],
                'started'  => (string) $alert->fields['started_at'],
                'author'   => (string) getUserName((int) $alert->fields['users_id']),
                'exercise' => !empty($alert->fields['is_exercise']),
                'open'     => $alert->isOpen(),
            ] + $alert->summary();
        }

        return $list;
    }

    /**
     * Cadre « Alertes de crise » de la salle de crise et du plan. Null sans le droit, ou si la fonction est
     * désactivée et n'a jamais servi ici.
     *
     * @return array<string, mixed>|null
     */
    public static function panel(CrisisExercise|ContinuityPlan $source): ?array
    {
        if (!self::canRead($source)) {
            return null;
        }
        $enabled = self::isEnabled();
        $alerts = self::reportFor($source);
        if (!$enabled && $alerts === []) {
            return null;
        }

        return [
            'alerts'      => $alerts,
            'prepare_url' => $enabled && self::canManage($source) && !self::isClosed($source)
                && self::running($source) === null
                ? self::getPageURL() . '?' . http_build_query([
                    'itemtype' => $source::class, 'items_id' => (int) $source->getID(),
                ]) : '',
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !self::isEnabled() || !$item instanceof ContinuityPlan || $item->isNewItem()
            || self::panel($item) === null
        ) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            countElementsInTable(self::getTable(), [
                'itemtype' => ContinuityPlan::class, 'items_id' => (int) $item->getID(),
            ]),
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : mêmes contrôles.
        $panel = $item instanceof ContinuityPlan && !$item->isNewItem() ? self::panel($item) : null;
        if ($panel === null) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/_crisis_alert_panel.html.twig', [
            'crisis_alerts' => $panel,
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Traces et nettoyage
    // ------------------------------------------------------------------

    /**
     * Journal d'audit : identifiants et nombres, jamais de numéro, d'adresse ni de texte du message.
     *
     * @param array<string, mixed> $details
     */
    private function audit(string $step, array $details): void
    {
        $source = $this->source();
        AuditLog::record(
            self::AUDIT_ACTION,
            self::class,
            (int) $this->getID(),
            $source instanceof CrisisExercise ? (int) $source->getIncident()?->getID() : 0,
            'success',
            ['step' => $step] + $details
        );
    }

    /**
     * Journal de crise : suivi privé de l'incident, sans notification. Sans effet pour un plan.
     *
     * @param list<string> $paragraphs
     */
    private function journal(array $paragraphs): void
    {
        $source = $this->source();
        $incident = $source instanceof CrisisExercise ? $source->getIncident() : null;
        if ($incident === null) {
            return;
        }
        (new ITILFollowup())->add([
            'itemtype'      => PluginGrcmanagerSecurityIncident::class,
            'items_id'      => $incident->getID(),
            'users_id'      => (int) Session::getLoginUserID(),
            'is_private'    => 1,
            'content'       => TemplateRenderer::getInstance()->render(
                '@grcmanager/crisis_communication_journal.html.twig',
                ['paragraphs' => $paragraphs]
            ),
            '_disablenotif' => true,
        ]);
    }

    /** Source supprimée définitivement : ses alertes aussi. */
    public static function purgeFor(CrisisExercise|ContinuityPlan $source): void
    {
        $criteria = ['itemtype' => $source::class, 'items_id' => (int) $source->getID()];
        foreach (array_keys((new self())->find($criteria)) as $id) {
            (new self())->delete(['id' => (int) $id], true);
        }
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(Tables::RECIPIENTS, [Tables::ALERT_FK => (int) $this->getID()]);
    }

    /** Compte supprimé définitivement : sa réponse reste comptée, sans lien avec lui. */
    public static function forgetUser(int $usersId): void
    {
        global $DB;

        if ($usersId > 0 && $DB->tableExists(Tables::RECIPIENTS)) {
            $DB->update(Tables::RECIPIENTS, ['users_id' => 0], ['users_id' => $usersId]);
        }
    }

    // ------------------------------------------------------------------
    // Tâche automatique
    // ------------------------------------------------------------------

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? [
                'description' => __(
                    'Crisis alerts: calls the deputies of an alert already launched, and closes forgotten alerts',
                    'grcmanager'
                ),
            ]
            : [];
    }

    public static function cronCrisisalert(CronTask $task): int
    {
        $called = self::runCascades();
        $task->addVolume($called);

        return $called > 0 ? 1 : 0;
    }

    /**
     * Poursuit les cascades automatiques et ferme les alertes périmées ou dont la source est terminée.
     *
     * @return int personnes appelées
     */
    public static function runCascades(): int
    {
        if (!self::isEnabled()) {
            return 0;
        }
        $called = 0;
        foreach (array_keys((new self())->find(['status' => Rules::STATUS_RUNNING])) as $id) {
            $alert = new self();
            if (!$alert->getFromDB((int) $id)) {
                continue;
            }
            $source = $alert->source();
            if ($source === null || self::isClosed($source)) {
                $alert->end(Rules::END_CLOSED);
            } elseif (Rules::isExpired((string) $alert->fields['started_at'], self::now())) {
                $alert->end(Rules::END_EXPIRED);
            } elseif (!empty($alert->fields['is_auto'])) {
                $called += $alert->advance(null, true);
            }
        }

        return $called;
    }
}
