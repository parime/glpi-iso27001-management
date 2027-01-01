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

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\WhistleblowReportBase;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowDigest;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use GlpiPlugin\Grcmanager\Traits\ConfidentialFieldsTrait;
use Html;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1441 : registre des signalements reçus par le canal d'alerte anonyme
 * (GRC > Organisation du SMSI, onglet « Signalements d'alerte »).
 *
 * Accès restreint : droit dédié « plugin_grcmanager_whistleblowing », accordé à aucun profil par
 * défaut, et entités de la session. Lecture : READ ; accuser réception, répondre, clore, créer un
 * incident ou un risque : UPDATE ; supprimer un signalement clos : PURGE. Chaque consultation et
 * chaque action est tracée dans le journal d'audit du plugin, au nom du gestionnaire.
 *
 * Délais de la directive (UE) 2019/1937 suivis par des badges : accusé de réception sous 7 jours,
 * retour d'information sous 3 mois. Le passage en incident de sécurité ou en risque ne se fait que
 * sur clic, avec un texte que le gestionnaire relit et peut expurger ; rien n'y désigne l'auteur.
 */
class WhistleblowReport extends WhistleblowReportBase
{
    use ConfidentialFieldsTrait;

    public const RIGHTNAME = Tables::RIGHT;

    public static function getTable($classname = null)
    {
        return Tables::REPORTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Alert report', 'Alert reports', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-speakerphone';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/whistleblowreport.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/whistleblowreport.form.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canHandle(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Libellé (gestionnaire et auteur), couleur et icône de chaque statut.
     *
     * @return array<string, array{label: string, public: string, class: string, icon: string}>
     */
    public static function statusStyles(): array
    {
        return [
            Rules::STATUS_RECEIVED     => [
                'label'  => __('Received, to acknowledge', 'grcmanager'),
                'public' => __('Received, waiting for the acknowledgement of receipt', 'grcmanager'),
                'class'  => 'bg-warning-subtle text-warning-emphasis',
                'icon'   => 'ti-inbox',
            ],
            Rules::STATUS_ACKNOWLEDGED => [
                'label'  => __('Acknowledged, being handled', 'grcmanager'),
                'public' => __('Acknowledged: your report is being handled', 'grcmanager'),
                'class'  => 'bg-info-subtle text-info-emphasis',
                'icon'   => 'ti-progress-check',
            ],
            Rules::STATUS_CLOSED       => [
                'label'  => __('Closed', 'grcmanager'),
                'public' => __('Closed: the handling of your report is over', 'grcmanager'),
                'class'  => 'bg-success-subtle text-success-emphasis',
                'icon'   => 'ti-circle-check',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function outcomeLabels(): array
    {
        return [
            Rules::OUTCOME_SUBSTANTIATED   => __('Substantiated: action taken', 'grcmanager'),
            Rules::OUTCOME_UNSUBSTANTIATED => __('Not substantiated', 'grcmanager'),
            Rules::OUTCOME_OUT_OF_SCOPE    => __('Outside the scope of the channel', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function deadlineStyles(): array
    {
        return [
            Rules::DEADLINE_DONE      => [
                'label' => __('Done on time', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis', 'icon' => 'ti-circle-check',
            ],
            Rules::DEADLINE_DONE_LATE => [
                'label' => __('Done late', 'grcmanager'),
                'class' => 'bg-orange-subtle text-orange-emphasis', 'icon' => 'ti-clock-exclamation',
            ],
            Rules::DEADLINE_ON_TIME   => [
                'label' => __('On time', 'grcmanager'),
                'class' => 'bg-info-subtle text-info-emphasis', 'icon' => 'ti-clock',
            ],
            Rules::DEADLINE_SOON      => [
                'label' => __('Due soon', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis', 'icon' => 'ti-hourglass-high',
            ],
            Rules::DEADLINE_OVERDUE   => [
                'label' => __('Overdue', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis', 'icon' => 'ti-alert-triangle',
            ],
        ];
    }

    /**
     * Signalements des entités de la session, ouverts d'abord, en retard en tête.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::REPORTS,
                'WHERE' => getEntitiesRestrictCriteria(Tables::REPORTS, '', '', false),
                'LIMIT' => 5000,
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return Rules::sortForHandlers($rows, date('Y-m-d H:i:s'));
    }

    /**
     * Données de la liste : synthèse et une ligne par signalement ($filter : open, closed, all, moderate).
     *
     * @return array<string, mixed>
     */
    public static function listData(string $filter): array
    {
        $now = date('Y-m-d H:i:s');
        $all = self::rows();
        $summary = ['open' => 0, 'closed' => 0, 'overdue' => 0, 'moderate' => 0];
        $lines = [];
        foreach ($all as $row) {
            $closed = $row['status'] === Rules::STATUS_CLOSED;
            $line = self::line($row, $now);
            $summary[$closed ? 'closed' : 'open']++;
            if (!$closed && $line['overdue']) {
                $summary['overdue']++;
            }
            $summary['moderate'] += $line['to_moderate'] ? 1 : 0;
            if (
                $filter === 'moderate'
                    ? $line['to_moderate']
                    : ($filter === 'all' || ($filter === 'closed') === $closed)
            ) {
                $lines[] = $line;
            }
        }

        return [
            'rows'       => $lines,
            'summary'    => $summary,
            'filter'     => $filter,
            'list_url'   => self::getSearchURL(),
            'enabled'    => WhistleblowChannel::isEnabled(),
            'task'       => WhistleblowDigest::taskState(),
            'public_url' => WhistleblowChannel::publicURL(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function line(array $row, string $now): array
    {
        $statuses = self::statusStyles();
        $deadlineStyles = self::deadlineStyles();
        $status = $statuses[(string) $row['status']] ?? $statuses[Rules::STATUS_RECEIVED];
        $deadlines = Rules::deadlines($row, $now);
        $closed = $row['status'] === Rules::STATUS_CLOSED;

        return [
            'id'             => (int) $row['id'],
            'url'            => self::getFormURLWithID((int) $row['id']),
            'name'           => (string) $row['name'],
            'category'       => WhistleblowChannel::categoryLabels()[(string) $row['category']] ?? '',
            'entity'         => (string) \Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
            'received'       => (string) Html::convDate($row['date_creation']),
            'status_label'   => $status['label'],
            'status_class'   => $status['class'],
            'status_icon'    => $status['icon'],
            'outcome'        => self::outcomeLabels()[(string) $row['outcome']] ?? '',
            'ack_due'        => (string) Html::convDate($deadlines['ack_due']),
            'ack'            => $deadlineStyles[$deadlines['ack_state']],
            'ack_state'      => $deadlines['ack_state'],
            'feedback_due'   => (string) Html::convDate($deadlines['feedback_due']),
            'feedback'       => $deadlineStyles[$deadlines['feedback_state']],
            'feedback_state' => $deadlines['feedback_state'],
            'overdue'        => !$closed && in_array(
                Rules::DEADLINE_OVERDUE,
                [$deadlines['ack_state'], $deadlines['feedback_state']],
                true
            ),
            'closed'         => $closed,
            'to_moderate'    => !$closed && (int) $row['is_to_moderate'] === 1,
        ];
    }

    /**
     * Fiche d'un signalement : texte de l'auteur, échanges, échéances, actions permises.
     *
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->fields;
        $messages = [];
        foreach (WhistleblowChannel::messages($this->getID()) as $message) {
            $fromReporter = $message['direction'] === Rules::DIRECTION_REPORTER;
            $messages[] = [
                'from_reporter' => $fromReporter,
                'author'        => $fromReporter
                    ? __('Anonymous reporter', 'grcmanager')
                    : (string) getUserName((int) $message['users_id']),
                'date'          => (string) Html::convDate($message['date_creation']),
                'content'       => (string) $message['content'],
                'is_feedback'   => (bool) $message['is_feedback'],
            ];
        }
        $incidentId = (int) $row['plugin_grcmanager_securityincidents_id'];
        $riskId = (int) $row['plugin_grcmanager_risks_id'];
        $incident = new PluginGrcmanagerSecurityIncident();
        $risk = new Risk();
        $canHandle = self::canHandle() && $this->can($this->getID(), UPDATE);
        $open = $row['status'] !== Rules::STATUS_CLOSED;

        return [
            'report'          => self::line($row, $now) + [
                'content'      => (string) $row['content'],
                'acknowledged' => self::dateText($row['date_acknowledged']),
                'feedback_at'  => self::dateText($row['date_feedback']),
                'closed_at'    => self::dateText($row['date_closed']),
                'handler'      => (int) $row['users_id_handler'] > 0
                    ? (string) getUserName((int) $row['users_id_handler'])
                    : '',
                'is_received'  => $row['status'] === Rules::STATUS_RECEIVED,
            ],
            'messages'        => $messages,
            'action'          => self::getFormURL(),
            'list_url'        => self::getSearchURL(),
            'can_handle'      => $canHandle && $open,
            'can_purge'       => !$open && (bool) Session::haveRight(self::RIGHTNAME, PURGE)
                && $this->can($this->getID(), PURGE),
            'outcomes'        => self::outcomeLabels(),
            'max_text'        => Rules::MAX_TEXT,
            'incident'        => $incidentId > 0 && $incident->can($incidentId, READ)
                ? ['url' => PluginGrcmanagerSecurityIncident::getFormURLWithID($incidentId), 'id' => $incidentId]
                : ($incidentId > 0 ? ['url' => '', 'id' => $incidentId] : null),
            'risk'            => $riskId > 0 && $risk->can($riskId, READ)
                ? ['url' => Risk::getFormURLWithID($riskId), 'id' => $riskId]
                : ($riskId > 0 ? ['url' => '', 'id' => $riskId] : null),
            'can_incident'    => $canHandle && $incidentId === 0 && self::incidentAvailable(),
            'can_risk'        => $canHandle && $riskId === 0 && (bool) Session::haveRight(Risk::RIGHTNAME, CREATE),
            'risk_categories' => Risk::getCategories(),
            'prefill_name'    => (string) $row['name'],
            'prefill_content' => (string) $row['content'],
        ];
    }

    private static function incidentAvailable(): bool
    {
        return (bool) SecurityIncidentModuleConfig::load()['securityincident_enabled']
            && (bool) PluginGrcmanagerSecurityIncident::canCreate();
    }

    /**
     * Charge le signalement $id pour une action du gestionnaire, avec le droit $right sur son entité.
     */
    public static function loadFor(int $id, int $right): ?self
    {
        $report = new self();
        if (!Session::haveRight(self::RIGHTNAME, $right) || !$report->getFromDB($id) || !$report->can($id, $right)) {
            return null;
        }

        return $report;
    }

    /**
     * @param string $name
     * @return array{description?: string}
     */
    public static function cronInfo($name)
    {
        return $name === WhistleblowDigest::CRON_NAME
            ? ['description' => __(
                'Tells the people in charge of the alert channel, once a day, about the new reports and messages',
                'grcmanager'
            )]
            : [];
    }

    public static function cronWhistleblowdigest(CronTask $task): int
    {
        $count = WhistleblowDigest::run();
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }

    /** Consultation tracée au nom du gestionnaire (obligation de confidentialité). */
    public function recordView(): void
    {
        AuditLog::record('view', self::class, $this->getID());
    }

    /** Signalement reçu au-dessus de la limite commune, vérifié : il se traite comme les autres. */
    public function markModerated(): ?string
    {
        if ((int) $this->fields['is_to_moderate'] !== 1 || $this->fields['status'] === Rules::STATUS_CLOSED) {
            return 'denied';
        }
        $this->update(['id' => $this->getID(), 'is_to_moderate' => 0]);
        AuditLog::record('update', self::class, $this->getID(), 0, 'success', ['action' => 'moderated']);

        return null;
    }

    /** Accusé de réception, avec un message facultatif à l'auteur. */
    public function acknowledge(mixed $message): ?string
    {
        if ($this->fields['status'] !== Rules::STATUS_RECEIVED) {
            return 'denied';
        }
        $text = Rules::cleanText($message);
        if ($text !== '' && ($error = Rules::messageError($text)) !== null) {
            return $error;
        }
        $now = date('Y-m-d H:i:s');
        $this->update([
            'id'                => $this->getID(),
            'status'            => Rules::STATUS_ACKNOWLEDGED,
            'date_acknowledged' => $now,
            'is_to_moderate'    => 0,
            'users_id_handler'  => (int) Session::getLoginUserID(),
        ]);
        if ($text !== '') {
            $this->insertHandlerMessage($text, false);
        }
        AuditLog::record('update', self::class, $this->getID(), 0, 'success', ['action' => 'acknowledge']);

        return null;
    }

    /** Réponse à l'auteur ; $isFeedback : retour d'information au sens de la directive. */
    public function reply(mixed $message, bool $isFeedback): ?string
    {
        if ($this->fields['status'] === Rules::STATUS_CLOSED) {
            return 'denied';
        }
        $text = Rules::cleanText($message);
        if (($error = Rules::messageError($text)) !== null) {
            return $error;
        }
        $this->insertHandlerMessage($text, $isFeedback);
        if ($isFeedback && $this->fields['date_feedback'] === null) {
            $this->update(['id' => $this->getID(), 'date_feedback' => date('Y-m-d H:i:s')]);
        }
        AuditLog::record('update', self::class, $this->getID(), 0, 'success', [
            'action' => $isFeedback ? 'feedback' : 'reply',
        ]);

        return null;
    }

    /** Clôture avec son issue et un dernier message à l'auteur, qui vaut retour d'information. */
    public function close(mixed $outcome, mixed $message): ?string
    {
        $normalized = Rules::normalizeOutcome($outcome);
        if ($this->fields['status'] === Rules::STATUS_CLOSED || $normalized === null) {
            return 'denied';
        }
        $text = Rules::cleanText($message);
        if (($error = Rules::messageError($text)) !== null) {
            return $error;
        }
        $now = date('Y-m-d H:i:s');
        $this->insertHandlerMessage($text, true);
        $this->update([
            'id'                => $this->getID(),
            'status'            => Rules::STATUS_CLOSED,
            'outcome'           => $normalized,
            'date_closed'       => $now,
            'date_acknowledged' => $this->fields['date_acknowledged'] ?? $now,
            'date_feedback'     => $this->fields['date_feedback'] ?? $now,
        ]);
        AuditLog::record('update', self::class, $this->getID(), 0, 'success', [
            'action' => 'close', 'outcome' => $normalized,
        ]);

        return null;
    }

    /**
     * Incident de sécurité créé sur clic, dans l'entité du signalement, avec le texte relu par le
     * gestionnaire. Identifiant de l'incident, 0 en cas d'échec.
     */
    public function createIncident(mixed $name, mixed $content): int
    {
        return SourceLock::run(Tables::REPORTS, $this->getID(), function () use ($name, $content): int {
            $this->getFromDB((int) $this->getID());

            return $this->createIncidentLocked($name, $content);
        }) ?? 0;
    }

    /** Corps de createIncident(), exécuté sous le verrou de l'élément source. */
    private function createIncidentLocked(mixed $name, mixed $content): int
    {
        if ((int) $this->fields['plugin_grcmanager_securityincidents_id'] > 0 || !self::incidentAvailable()) {
            return 0;
        }
        $title = Rules::cleanText($name);
        $text = Rules::cleanText($content);
        if ($title === '' || mb_strlen($title) > Rules::MAX_SUBJECT || Rules::messageError($text) !== null) {
            return 0;
        }
        $input = [
            'name'        => $title,
            'content'     => Fragment::ticketContent([
                $text,
                sprintf(
                    __('Created from alert report no. %d. The identity of the reporter is not known.', 'grcmanager'),
                    $this->getID()
                ),
            ]),
            'entities_id' => (int) $this->fields['entities_id'],
            'date'        => date('Y-m-d H:i:s'),
        ];
        $incident = new PluginGrcmanagerSecurityIncident();
        $incident->channelRestricted = true;
        if (!$incident->can(-1, CREATE, $input)) {
            return 0;
        }
        $incidentId = (int) $incident->add($input);
        if ($incidentId > 0) {
            $this->update(['id' => $this->getID(), 'plugin_grcmanager_securityincidents_id' => $incidentId]);
            AuditLog::record('update', self::class, $this->getID(), $incidentId, 'success', [
                'action' => 'create_incident',
            ]);
        }

        return $incidentId;
    }

    /** Risque « identifié » créé sur clic, à compléter ensuite. Identifiant du risque, 0 en cas d'échec. */
    public function createRisk(mixed $name, mixed $content, mixed $category): int
    {
        return SourceLock::run(Tables::REPORTS, $this->getID(), function () use ($name, $content, $category): int {
            $this->getFromDB((int) $this->getID());

            return $this->createRiskLocked($name, $content, $category);
        }) ?? 0;
    }

    /** Corps de createRisk(), exécuté sous le verrou de l'élément source. */
    private function createRiskLocked(mixed $name, mixed $content, mixed $category): int
    {
        if ((int) $this->fields['plugin_grcmanager_risks_id'] > 0) {
            return 0;
        }
        $title = Rules::cleanText($name);
        $text = Rules::cleanText($content);
        if ($title === '' || mb_strlen($title) > Rules::MAX_SUBJECT || Rules::messageError($text) !== null) {
            return 0;
        }
        $categories = Risk::getCategories();
        $input = [
            'title'        => $title,
            'description'  => $text . "\n\n" . sprintf(
                __('Created from alert report no. %d. The identity of the reporter is not known.', 'grcmanager'),
                $this->getID()
            ),
            'category'     => is_string($category) && array_key_exists($category, $categories) ? $category : 'process',
            'entities_id'  => (int) $this->fields['entities_id'],
            'is_recursive' => 0,
            'status'       => 'identified',
        ];
        $risk = new Risk();
        $risk->channelRestricted = true;
        if (!$risk->can(-1, CREATE, $input)) {
            return 0;
        }
        $riskId = (int) $risk->add($input);
        if ($riskId > 0) {
            $this->update(['id' => $this->getID(), 'plugin_grcmanager_risks_id' => $riskId]);
            AuditLog::record('update', self::class, $this->getID(), 0, 'success', [
                'action' => 'create_risk', 'risk' => $riskId,
            ]);
        }

        return $riskId;
    }

    /** Supprime un signalement clos et ses échanges (durée de conservation). */
    public function purgeClosed(): bool
    {
        global $DB;

        if ($this->fields['status'] !== Rules::STATUS_CLOSED) {
            return false;
        }
        $id = $this->getID();
        $DB->delete(Tables::MESSAGES, [Tables::REPORT_FK => $id]);
        $deleted = (bool) $this->delete(['id' => $id], true);
        AuditLog::record('purge', self::class, $id, entitiesId: (int) $this->fields['entities_id']);

        return $deleted;
    }

    private static function dateText(mixed $date): string
    {
        return is_string($date) && $date !== '' ? (string) Html::convDateTime($date) : '';
    }

    private function insertHandlerMessage(string $text, bool $isFeedback): void
    {
        global $DB;

        $DB->insert(Tables::MESSAGES, [
            Tables::REPORT_FK => $this->getID(),
            'direction'       => Rules::DIRECTION_HANDLER,
            'content'         => $text,
            'is_feedback'     => $isFeedback ? 1 : 0,
            'users_id'        => (int) Session::getLoginUserID(),
            // Colonne au jour, comme les messages de l'auteur : l'heure exacte est au journal d'audit.
            'date_creation'   => Rules::publicDate(),
        ]);
    }

    public static function showList(string $filter): void
    {
        TemplateRenderer::getInstance()->display(
            '@grcmanager/whistleblow_report_list.html.twig',
            self::listData($filter)
        );
    }

    public function showDetail(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/whistleblow_report_form.html.twig', $this->formData());
    }
}
