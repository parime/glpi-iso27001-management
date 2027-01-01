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
use CommonITILActor;
use Config;
use CronTask;
use Document;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Install\ControlAutoTestTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Audit\AuditEntity;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use Group_Ticket;
use Html;
use NotificationEvent;
use Session;
use Ticket;

/**
 * Issue #1440 : test automatique d'une mesure de l'Annexe A.
 *
 * Ce n'est pas un nouveau moteur : le test lit un indicateur de risque (KRI, issue #378) déjà
 * relevé par GRC, dont la source est une recherche enregistrée de GLPI (issue #1184), une donnée
 * d'un connecteur (sources automatiques des KRI) ou une saisie, et le compare à une condition
 * d'échec (indicateur au rouge, à l'orange, ou seuil propre au test). Chaque jour, la tâche
 * automatique « controlautotest » relève l'indicateur s'il ne l'a pas été dans la journée, puis
 * enregistre le résultat (réussi, en échec, non mesuré) : l'historique est la preuve de
 * surveillance de la mesure (clause 9.1, A.5.36). En cas d'échec, le responsable du plan de test
 * est prévenu, puis le groupe RSSI après N jours (réglage). Rien n'est corrigé automatiquement :
 * ticket et non-conformité ne sont créés que sur clic.
 *
 * Droits et entités (aucun contournement des droits de GLPI) :
 *
 * - Le test n'exécute jamais lui-même une recherche enregistrée : il lit la valeur que le KRI a
 *   enregistrée. Le relevé du KRI suit ses propres règles (RiskIndicatorSavedSearch) : la recherche
 *   est exécutée par le moteur de GLPI avec les droits de la personne qui l'a choisie, sur le seul
 *   périmètre du KRI, et seulement en ligne de commande pour une tâche planifiée ; lancée depuis une
 *   page web, la tâche ne relève pas ces KRI. La tâche de ce test passe par le même chemin
 *   (RiskIndicator::measure()).
 * - Créer un test, changer sa condition ou son seuil : droit de modifier la mesure ET droit de voir
 *   le KRI (registres sensibles, droits natifs des données mesurées, toute l'entité du KRI). Sans
 *   cela, changer le seuil et observer le résultat permettrait de deviner la valeur du KRI.
 * - Le KRI doit appartenir à l'entité de la mesure ou à l'une de ses sous-entités.
 * - Voir les résultats : droit de lire la mesure. La valeur, le nom et le lien du KRI ne sont
 *   montrés qu'à qui peut voir le KRI ; les autres ne voient que réussi ou en échec.
 * - Relever maintenant, supprimer : droit de modifier la mesure. Ticket : en plus, droit de créer
 *   un ticket ; non-conformité : droit d'en créer une.
 */
class ControlAutoTest extends CommonDBTM
{
    public const CRON_NAME = 'controlautotest';

    public const EVENT_FAILED = 'controlautotest_failed';
    public const EVENT_ESCALATED = 'controlautotest_escalated';
    /** Issue #2012 : retour au vert après un échec signalé ; notification livrée désactivée. */
    public const EVENT_RECOVERED = 'controlautotest_recovered';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ESCALATION_KEY = 'controlautotest_escalation_days';

    public static function getTable($classname = null)
    {
        return ControlAutoTestTables::TESTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Automated test', 'Automated tests', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-robot';
    }

    /** Lire les tests : droit de lire les mesures (SoA). */
    public static function canView(): bool
    {
        return Control::canView();
    }

    /** Un test se crée depuis l'onglet de la mesure (droit vérifié sur la mesure), jamais seul. */
    public static function canCreate(): bool
    {
        return false;
    }

    /** Modifier ou relever un test : droit de modifier les mesures (puis la mesure elle-même). */
    public static function canUpdate(): bool
    {
        return Control::canUpdate();
    }

    public static function canPurge(): bool
    {
        return Control::canUpdate();
    }

    // ----------------------------------------------------------------------------------------
    // Réglage
    // ----------------------------------------------------------------------------------------

    public static function escalationDays(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::ESCALATION_KEY]);
        if (!isset($values[self::ESCALATION_KEY]) || $values[self::ESCALATION_KEY] === '') {
            return Rules::DEFAULT_ESCALATION_DAYS;
        }

        return Rules::normalizeEscalationDays($values[self::ESCALATION_KEY]);
    }

    /**
     * @return bool vrai si le réglage a changé
     */
    public static function saveEscalationDays(mixed $days): bool
    {
        $before = self::escalationDays();
        $after = Rules::normalizeEscalationDays($days);
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::ESCALATION_KEY => (string) $after]);

        return $before !== $after;
    }

    // ----------------------------------------------------------------------------------------
    // Libellés
    // ----------------------------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    public static function getFailLevels(): array
    {
        return [
            Rules::FAIL_RED       => __('The indicator is in the red', 'grcmanager'),
            Rules::FAIL_ORANGE    => __('The indicator is orange or red', 'grcmanager'),
            Rules::FAIL_THRESHOLD => __('The value reaches a threshold of its own', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function getResults(): array
    {
        return [
            Rules::PASSED       => [
                'label' => __('Passed', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::FAILED       => [
                'label' => __('Failed', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
            Rules::NOT_MEASURED => [
                'label' => __('Not measured', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-help',
            ],
        ];
    }

    public static function getControlTabURL(int $controlsId): string
    {
        return TabLink::forItem(Control::class, $controlsId, self::class);
    }

    public static function getFormActionURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/controlautotest.form.php';
    }

    // ----------------------------------------------------------------------------------------
    // Droits
    // ----------------------------------------------------------------------------------------

    /**
     * Mesure du test (chargée), null si elle a disparu.
     */
    public function getControl(): ?Control
    {
        $control = new Control();

        return $control->getFromDB((int) ($this->fields['plugin_grcmanager_controls_id'] ?? 0)) ? $control : null;
    }

    public function canViewItem(): bool
    {
        $control = $this->getControl();

        return $control !== null && $control->can($control->getID(), READ);
    }

    public function canUpdateItem(): bool
    {
        $control = $this->getControl();

        return $control !== null && $control->can($control->getID(), UPDATE);
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    /**
     * La personne connectée peut-elle voir cet indicateur (droits du KRI, recherche enregistrée,
     * périmètre) ?
     */
    public static function canViewKri(int $kriId): bool
    {
        $kri = new RiskIndicator();

        return $kriId > 0 && RiskIndicator::canView() && $kri->getFromDB($kriId) && $kri->can($kri->getID(), READ);
    }

    /**
     * L'indicateur peut-il servir à un test de cette mesure, pour la personne connectée ? Il doit
     * être visible d'elle et appartenir à l'entité de la mesure ou à l'une de ses sous-entités.
     */
    public static function canUseKri(int $kriId, Control $control): bool
    {
        $kri = new RiskIndicator();
        if ($kriId <= 0 || !RiskIndicator::canView() || !$kri->getFromDB($kriId) || !$kri->can($kri->getID(), READ)) {
            return false;
        }

        return in_array(
            (int) $kri->fields['entities_id'],
            RiskIndicator::perimeter((int) ($control->fields['entities_id'] ?? 0)),
            true
        );
    }

    /**
     * Indicateurs proposés pour un test de cette mesure : ceux que la personne connectée peut voir,
     * dans l'entité de la mesure et ses sous-entités.
     *
     * @return array<int, string> id => nom
     */
    public static function kriChoices(Control $control): array
    {
        global $DB;

        if (!RiskIndicator::canView()) {
            return [];
        }
        $table = RiskIndicator::getTable();
        $choices = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => array_merge(
                    [$table . '.entities_id' => RiskIndicator::perimeter((int) ($control->fields['entities_id'] ?? 0))],
                    RiskIndicator::getSystemSQLCriteria($table)
                ),
                'ORDER' => 'name',
            ]) as $row
        ) {
            $kri = new RiskIndicator();
            $kri->getFromResultSet($row);
            if ($kri->can($kri->getID(), READ)) {
                $choices[(int) $row['id']] = (string) $row['name'];
            }
        }

        return $choices;
    }

    // ----------------------------------------------------------------------------------------
    // Enregistrement
    // ----------------------------------------------------------------------------------------

    /**
     * Contrôle et normalise la saisie d'un test (création ou modification), message en session
     * sinon. L'indicateur ne change pas après la création.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private static function validateInput(array $input, Control $control, int $kriId)
    {
        if (!self::canUseKri($kriId, $control)) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose an indicator you can see, in the entity of the control.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        $failLevel = Rules::normalizeFailLevel($input['fail_level'] ?? '');
        $threshold = Rules::normalizeThreshold($input['threshold'] ?? null);
        if ($failLevel === Rules::FAIL_THRESHOLD && $threshold === null) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Enter the threshold of the test.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }

        return [
            'name'       => mb_substr(trim((string) ($input['name'] ?? '')), 0, 255),
            'fail_level' => $failLevel,
            'threshold'  => $failLevel === Rules::FAIL_THRESHOLD ? $threshold : null,
            'is_active'  => empty($input['is_active']) ? 0 : 1,
        ];
    }

    /**
     * Crée un test sur une mesure (droits : voir la classe).
     *
     * @param array<string, mixed> $input
     * @return int test créé, 0 sinon (message en session)
     */
    public static function createFor(Control $control, array $input): int
    {
        if (!$control->can($control->getID(), UPDATE)) {
            return 0;
        }
        $kriId = (int) ($input['plugin_grcmanager_riskindicators_id'] ?? 0);
        $clean = self::validateInput($input + ['is_active' => 1], $control, $kriId);
        if ($clean === false) {
            return 0;
        }
        $test = new self();
        $id = (int) $test->add($clean + [
            'plugin_grcmanager_controls_id'       => $control->getID(),
            'plugin_grcmanager_riskindicators_id' => $kriId,
            'users_id'                            => (int) Session::getLoginUserID(),
        ]);
        if ($id <= 0) {
            return 0;
        }
        AuditLog::record('create', self::class, $id, 0, 'success', [
            'control' => (string) $control->fields['code'],
            'kri'     => $kriId,
            'rule'    => $clean['fail_level'],
        ]);
        // Premier résultat tout de suite, avec la dernière valeur de l'indicateur.
        $test->getFromDB($id);
        $test->evaluate(false);

        return $id;
    }

    /**
     * Modifie la condition, le seuil, le libellé ou l'activation d'un test (droits : voir la classe).
     *
     * @param array<string, mixed> $input
     */
    public function updateRule(array $input): bool
    {
        $control = $this->getControl();
        if ($control === null || !$this->canUpdateItem()) {
            return false;
        }
        $clean = self::validateInput($input, $control, (int) $this->fields['plugin_grcmanager_riskindicators_id']);
        if ($clean === false) {
            return false;
        }
        if (!$this->update(['id' => $this->getID()] + $clean)) {
            return false;
        }
        AuditLog::record('update', self::class, (int) $this->getID(), 0, 'success', [
            'control'   => (string) $control->fields['code'],
            'rule'      => $clean['fail_level'],
            'threshold' => $clean['threshold'],
            'active'    => $clean['is_active'],
        ]);
        $this->getFromDB($this->getID());

        return true;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(ControlAutoTestTables::RESULTS, ['plugin_grcmanager_controlautotests_id' => $this->getID()]);
    }

    public function post_purgeItem()
    {
        AuditLog::record('purge', self::class, (int) $this->getID(), 0, 'success', [
            'control' => (int) $this->fields['plugin_grcmanager_controls_id'],
            'kri'     => (int) $this->fields['plugin_grcmanager_riskindicators_id'],
        ], AuditEntity::of(Control::class, (int) $this->fields['plugin_grcmanager_controls_id']));
    }

    // ----------------------------------------------------------------------------------------
    // Relevé
    // ----------------------------------------------------------------------------------------

    /**
     * Relève le test : lit la dernière valeur de l'indicateur (la tâche automatique relève d'abord
     * un indicateur à source automatique qui ne l'a pas été aujourd'hui), enregistre le résultat
     * du jour (un seul par jour : un second relevé remplace le premier), met à jour le test et
     * prévient si besoin. Les droits sont vérifiés par l'appelant (voir la classe).
     *
     * @return string résultat (ControlAutoTestRules::PASSED...)
     */
    public function evaluate(bool $automatic, ?string $today = null): string
    {
        global $DB;

        $today ??= date('Y-m-d');
        $kri = new RiskIndicator();
        $value = null;
        $valueDate = null;
        $kriStatus = KriRules::NONE;
        $direction = KriRules::HIGHER_IS_WORSE;
        if ($kri->getFromDB((int) $this->fields['plugin_grcmanager_riskindicators_id'])) {
            if (
                $automatic
                && !empty($kri->fields['is_active'])
                && ($kri->fields['source'] ?? RiskIndicator::SOURCE_MANUAL) !== RiskIndicator::SOURCE_MANUAL
                && (string) ($kri->fields['last_value_date'] ?? '') !== $today
            ) {
                // Même chemin que la tâche des KRI : droits de la personne qui mesure (recherche).
                $kri->measure();
                $kri->getFromDB($kri->getID());
            }
            $value = RiskIndicator::toNumber($kri->fields['last_value'] ?? null);
            $valueDate = $value === null ? null : ($kri->fields['last_value_date'] ?? null);
            $kriStatus = (string) ($kri->fields['status'] ?? KriRules::NONE);
            $direction = (string) ($kri->fields['direction'] ?? KriRules::HIGHER_IS_WORSE);
        }
        $failLevel = Rules::normalizeFailLevel($this->fields['fail_level'] ?? '');
        $threshold = RiskIndicator::toNumber($this->fields['threshold'] ?? null);
        $result = Rules::result($value, $kriStatus, $failLevel, $threshold, $direction);

        $DB->delete(ControlAutoTestTables::RESULTS, [
            'plugin_grcmanager_controlautotests_id' => $this->getID(),
            'check_date'                            => $today,
        ]);
        $DB->insert(ControlAutoTestTables::RESULTS, [
            'plugin_grcmanager_controlautotests_id' => $this->getID(),
            'plugin_grcmanager_controls_id'         => (int) $this->fields['plugin_grcmanager_controls_id'],
            'check_date'                            => $today,
            'result'                                => $result,
            'value'                                 => $value,
            'value_date'                            => $valueDate,
            'kri_status'                            => $kriStatus,
            'fail_level'                            => $failLevel,
            'threshold'                             => $failLevel === Rules::FAIL_THRESHOLD ? $threshold : null,
            'is_automatic'                          => $automatic ? 1 : 0,
            'users_id'                              => $automatic ? 0 : (int) Session::getLoginUserID(),
            'date_creation'                         => date('Y-m-d H:i:s'),
        ]);

        $failingSince = Rules::failingSince(
            isset($this->fields['failing_since']) ? (string) $this->fields['failing_since'] : null,
            $result,
            $today
        );
        $previous = [
            'failing_since'  => $this->fields['failing_since'] ?? null,
            'notified_level' => (int) ($this->fields['notified_level'] ?? 0),
        ];
        $step = Rules::notificationStep(
            $result,
            $previous['notified_level'],
            $failingSince,
            self::escalationDays(),
            $today
        );
        // Écriture directe : un relevé n'est pas une modification du test.
        $fields = [
            'last_result'     => $result,
            'last_value'      => $value,
            'last_check_date' => $today,
            'failing_since'   => $failingSince,
            'notified_level'  => $step['notified'],
        ];
        $DB->update(self::getTable(), $fields, ['id' => $this->getID()]);
        $this->fields = $fields + $this->fields;

        if ($step['event'] === 'recovered') {
            // Début et niveau de l'échec qui vient de finir : déjà effacés du test.
            $this->notify(self::EVENT_RECOVERED, $previous);
        } elseif ($step['event'] !== null) {
            $this->notify($step['event'] === 'escalated' ? self::EVENT_ESCALATED : self::EVENT_FAILED);
        }

        return $result;
    }

    /**
     * Notification « test automatique en échec », « ... escaladé » ou « ... revenu au vert », sur la mesure
     * (NotificationTargetControl : responsable du plan de test, groupe RSSI pour l'escalade).
     *
     * @param array<string, mixed> $overrides champs du test tels qu'à la fin de l'échec
     */
    private function notify(string $event, array $overrides = []): void
    {
        $control = $this->getControl();
        if ($control === null) {
            return;
        }
        NotificationEvent::raiseEvent($event, $control, [
            'autotest' => $overrides + $this->fields + ['id' => $this->getID()],
        ]);
    }

    /**
     * Historique d'un test, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $testsId, int $limit = Rules::HISTORY_LIMIT): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => ControlAutoTestTables::RESULTS,
            'WHERE' => ['plugin_grcmanager_controlautotests_id' => $testsId],
            'ORDER' => ['check_date DESC', 'id DESC'],
            'LIMIT' => max(1, $limit),
        ]), false));
    }

    /**
     * Issue #2012 : relevés de la période qui sert de preuve (douze mois), du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function evidenceHistory(int $testsId): array
    {
        global $DB;

        $since = date('Y-m-d', (int) strtotime('-' . Rules::EVIDENCE_MONTHS . ' months'));

        return array_values(iterator_to_array($DB->request([
            'FROM'  => ControlAutoTestTables::RESULTS,
            'WHERE' => ['plugin_grcmanager_controlautotests_id' => $testsId, 'check_date' => ['>=', $since]],
            'ORDER' => ['check_date DESC', 'id DESC'],
        ]), false));
    }

    /**
     * Tests d'une mesure, dans l'ordre de création.
     *
     * @return list<array<string, mixed>>
     */
    public static function forControl(int $controlsId): array
    {
        return array_values((new self())->find(['plugin_grcmanager_controls_id' => $controlsId], ['id']));
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Checks the automated tests of the controls and warns when one fails', 'grcmanager')]
            : [];
    }

    /**
     * Tâche automatique quotidienne : relève chaque test actif dont la mesure existe encore.
     */
    public static function cronControlautotest(CronTask $task): int
    {
        global $DB;

        $done = 0;
        $failed = 0;
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                // Issue #2042 : lignes lues en entier, mesures supprimées écartées par la requête.
                'WHERE' => [
                    'is_active'                     => 1,
                    'plugin_grcmanager_controls_id' => new QuerySubQuery([
                        'SELECT' => ['id'], 'FROM' => Control::getTable(),
                    ]),
                ],
            ]) as $row
        ) {
            if (LinkedItems::fromRow(self::class, $row)->evaluate(true) === Rules::FAILED) {
                $failed++;
            }
            $done++;
        }
        $task->addVolume($done);
        $task->log(sprintf(__('%1$d automated test(s) checked, %2$d failed.', 'grcmanager'), $done, $failed));

        return $done > 0 ? 1 : 0;
    }

    // ----------------------------------------------------------------------------------------
    // Preuve et test d'efficacité (issue #2012)
    // ----------------------------------------------------------------------------------------

    /** Droit de joindre une preuve à la mesure : la modifier, lui joindre un document, en créer un. */
    public static function canArchive(Control $control): bool
    {
        return $control->can($control->getID(), UPDATE)
            && $control->canAddItem('Document')
            && (bool) Document::canCreate();
    }

    /** Dernier historique archivé, encore joint à la mesure et lisible par la personne ; 0 sinon. */
    public function archivedDocument(): int
    {
        $documentsId = (int) ($this->fields['documents_id_evidence'] ?? 0);
        $controlsId = (int) ($this->fields['plugin_grcmanager_controls_id'] ?? 0);

        return $documentsId > 0
            && Evidence::isDocumentLinked(Control::class, $controlsId, $documentsId)
            && Evidence::canReadDocument($documentsId) ? $documentsId : 0;
    }

    /**
     * Archive l'historique des douze derniers mois en PDF, joint aux documents de la mesure : il entre
     * ainsi dans le dossier de preuves. Un historique inchangé depuis le dernier archivage n'est pas
     * archivé deux fois. Ni le nom ni la valeur de l'indicateur n'y figurent : tout lecteur de la mesure
     * peut lire ce document, pas forcément l'indicateur.
     *
     * @return array{id: int, created: bool} document joint (0 : refusé ou aucun relevé)
     */
    public function archiveHistory(): array
    {
        return SourceLock::run(self::getTable(), (int) $this->getID(), function (): ?array {
            $this->getFromDB((int) $this->getID());

            return $this->archiveHistoryLocked();
        }) ?? ['id' => 0, 'created' => false];
    }

    /**
     * @return array{id: int, created: bool}|null
     */
    private function archiveHistoryLocked(): ?array
    {
        global $DB;

        $control = $this->getControl();
        $history = self::evidenceHistory((int) $this->getID());
        if ($control === null || $history === [] || !self::canArchive($control)) {
            return null;
        }
        $hash = hash('sha256', (string) json_encode([$this->label(), array_map(static fn (array $row): array => [
            $row['check_date'], $row['result'], $row['fail_level'], $row['threshold'],
        ], $history)]));
        $existing = $this->archivedDocument();
        if ($existing > 0 && hash_equals((string) $this->fields['evidence_hash'], $hash)) {
            return ['id' => $existing, 'created' => false];
        }
        $code = (string) $control->fields['code'];
        $path = (string) tempnam(GLPI_TMP_DIR, 'grcautotest');
        file_put_contents($path, PdfRenderer::renderHtmlToPdf($this->renderHistory($control, $history)));
        $documentsId = ControlTest::createEvidenceDocument(
            $path,
            sprintf('test-automatique-%s-%d-%s.pdf', str_replace('.', '-', $code), $this->getID(), date('Ymd-His')),
            [
                'name'         => mb_substr(sprintf(
                    __('Automated test history %1$s: %2$s (%3$s)', 'grcmanager'),
                    $code,
                    $this->label(),
                    Html::convDate(date('Y-m-d'))
                ), 0, 255),
                'entities_id'  => (int) $control->fields['entities_id'],
                'is_recursive' => (int) ($control->fields['is_recursive'] ?? 0),
                'itemtype'     => Control::class,
                'items_id'     => $control->getID(),
            ]
        );
        // Fichier temporaire créé ci-dessus dans GLPI_TMP_DIR, jamais un chemin reçu.
        unlink($path); // nosemgrep: php.lang.security.unlink-use.unlink-use
        if ($documentsId <= 0) {
            return null;
        }
        RestrictedDocument::register($documentsId, $control);
        $fields = ['documents_id_evidence' => $documentsId, 'evidence_hash' => $hash];
        $DB->update(self::getTable(), $fields, ['id' => $this->getID()]);
        $this->fields = $fields + $this->fields;
        AuditLog::record('export', self::class, (int) $this->getID(), 0, 'success', [
            'control' => $code, 'document' => $documentsId, 'results' => count($history),
        ]);

        return ['id' => $documentsId, 'created' => true];
    }

    /**
     * @param list<array<string, mixed>> $history
     */
    public function renderHistory(Control $control, array $history): string
    {
        $results = self::getResults();
        $code = (string) $control->fields['code'];

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/control_auto_test_history.html.twig', [
            'report_title'       => __('Automated test history', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'author'             => getUserName((int) Session::getLoginUserID()),
            'code'               => $code,
            'control_title'      => Control::getControlTitle($code),
            'label'              => $this->label(),
            'condition'          => $this->conditionLabel(),
            'summary'            => Rules::summarize($history),
            'from'               => $history[count($history) - 1]['check_date'],
            'to'                 => $history[0]['check_date'],
            'rows'               => array_map(static fn (array $row): array => [
                'date'      => (string) $row['check_date'],
                'result'    => ($results[(string) $row['result']] ?? $results[Rules::NOT_MEASURED])['label'],
                'condition' => self::conditionText((string) $row['fail_level'], $row['threshold']),
                'author'    => (int) $row['is_automatic'] === 1
                    ? __('Automatic action', 'grcmanager')
                    : ((int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : ''),
            ], $history),
        ]);
    }

    /**
     * Test d'efficacité proposé d'après l'historique : formulaire prérempli, enregistré seulement quand
     * la personne le valide (front/controltest.form.php, mêmes contrôles qu'une saisie ordinaire).
     *
     * @return array{result: string, date: string, comment: string, documents_id: int}|null
     */
    public function effectivenessProposal(): ?array
    {
        $history = self::evidenceHistory((int) $this->getID());
        $result = Rules::proposedTestResult($history);
        if ($result === null) {
            return null;
        }
        $summary = Rules::summarize($history);

        return [
            'result'       => $result,
            'date'         => (string) $history[0]['check_date'],
            'comment'      => sprintf(
                __(
                    'Automated test "%1$s", checked from %2$s to %3$s: %4$d passed, %5$d failed, %6$d not measured. '
                        . 'Condition of failure: %7$s.',
                    'grcmanager'
                ),
                $this->label(),
                Html::convDate((string) $history[count($history) - 1]['check_date']),
                Html::convDate((string) $history[0]['check_date']),
                $summary['passed'],
                $summary['failed'],
                $summary['not_measured'],
                $this->conditionLabel()
            ),
            'documents_id' => $this->archivedDocument(),
        ];
    }

    // ----------------------------------------------------------------------------------------
    // Actions proposées sur clic
    // ----------------------------------------------------------------------------------------

    /**
     * Ticket encore ouvert créé depuis ce test, s'il existe.
     */
    public function openTicket(): ?Ticket
    {
        $ticket = new Ticket();
        $ticketsId = (int) ($this->fields['tickets_id'] ?? 0);
        if (
            $ticketsId > 0
            && $ticket->getFromDB($ticketsId)
            && empty($ticket->fields['is_deleted'])
            && !in_array(
                (int) $ticket->fields['status'],
                array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray()),
                true
            )
        ) {
            return $ticket;
        }

        return null;
    }

    /**
     * Ticket proposé pour un test en échec : entité de la mesure, groupe RSSI, catégorie « Sécurité
     * SI » de Configuration GLPI Auto si elle existe. Un ticket encore ouvert est réutilisé.
     *
     * @return int id du ticket, 0 si rien à faire ou refusé
     */
    public function createTicket(): int
    {
        return SourceLock::run(self::getTable(), (int) $this->getID(), function (): int {
            $this->getFromDB((int) $this->getID());

            return $this->createTicketLocked();
        }) ?? 0;
    }

    /**
     * Corps de createTicket(), exécuté sous le verrou de l'élément source.
     *
     * @return int id du ticket, 0 si rien à faire ou refusé
     */
    private function createTicketLocked(): int
    {
        global $DB;

        $control = $this->getControl();
        if (
            $control === null
            || !$this->canUpdateItem()
            || !Session::haveRight(Ticket::$rightname, CREATE)
            || ($this->fields['last_result'] ?? '') !== Rules::FAILED
        ) {
            return 0;
        }
        $existing = $this->openTicket();
        if ($existing !== null) {
            return $existing->getID();
        }
        $code = (string) $control->fields['code'];
        $entitiesId = (int) $control->fields['entities_id'];
        $input = [
            'name'        => sprintf(
                __('Automated test failed on control %1$s: %2$s', 'grcmanager'),
                $code,
                $this->label()
            ),
            'content'     => TemplateRenderer::getInstance()->render('@grcmanager/ticket/control_auto_test.html.twig', [
                'code'          => $code,
                'control_title' => Control::getControlTitle($code),
                'test'          => $this->label(),
                'condition'     => $this->conditionLabel(),
                'failing_since' => (string) ($this->fields['failing_since'] ?? ''),
                // La valeur de l'indicateur seulement si la personne peut le voir.
                'value'         => self::canViewKri((int) $this->fields['plugin_grcmanager_riskindicators_id'])
                    ? self::formatValue($this->fields['last_value'])
                    : '',
                'url'           => self::getControlTabURL($control->getID()),
            ]),
            'type'        => Ticket::DEMAND_TYPE,
            'entities_id' => $entitiesId,
        ];
        $category = SecurityCategoryLink::forRequest($entitiesId);
        if ($category > 0) {
            $input['itilcategories_id'] = $category;
        }
        $group = AuditTeam::getCisoGroupId();
        if ($group > 0) {
            $input['_groups_id_assign'] = $group;
        }
        $ticketsId = (int) (new Ticket())->add($input);
        if ($ticketsId <= 0) {
            return 0;
        }
        if ($group > 0) {
            $assignment = ['tickets_id' => $ticketsId, 'groups_id' => $group, 'type' => CommonITILActor::ASSIGN];
            if (countElementsInTable('glpi_groups_tickets', $assignment) === 0) {
                (new Group_Ticket())->add($assignment);
            }
        }
        $DB->update(self::getTable(), ['tickets_id' => $ticketsId], ['id' => $this->getID()]);
        $this->fields['tickets_id'] = $ticketsId;
        AuditLog::record('ticket_create', Ticket::class, $ticketsId, 0, 'success', [
            'itemtype' => self::class, 'items_id' => $this->getID(),
        ]);

        return $ticketsId;
    }

    /**
     * Non-conformité (action corrective) proposée pour un test en échec, rattachée à la mesure par
     * sa référence. Une seule par test tant qu'elle existe.
     *
     * @return int id de la non-conformité, 0 si rien à faire ou refusé
     */
    public function openNonconformity(): int
    {
        global $DB;

        $control = $this->getControl();
        if (
            $control === null
            || !$this->canUpdateItem()
            || !Nonconformity::canCreate()
            || ($this->fields['last_result'] ?? '') !== Rules::FAILED
        ) {
            return 0;
        }
        $existingId = (int) ($this->fields['plugin_grcmanager_nonconformities_id'] ?? 0);
        $existing = new Nonconformity();
        if ($existingId > 0 && $existing->getFromDB($existingId)) {
            return $existingId;
        }
        $code = (string) $control->fields['code'];
        $ncId = (int) (new Nonconformity())->add([
            'title'                 => sprintf(
                __('Automated test failed on control %1$s: %2$s', 'grcmanager'),
                $code,
                $this->label()
            ),
            'description'           => sprintf(
                __(
                    'The automated test "%1$s" of control %2$s has been failing since %3$s (condition: %4$s).',
                    'grcmanager'
                ),
                $this->label(),
                $code,
                Html::convDate((string) ($this->fields['failing_since'] ?? $this->fields['last_check_date'] ?? '')),
                $this->conditionLabel()
            ),
            'requirement_reference' => $code,
            'finding_type'          => 'nonconformity',
            'severity'              => 'minor',
            'status'                => 'open',
            'entities_id'           => (int) $control->fields['entities_id'],
            'users_id'              => (int) ($control->fields['users_id_tester'] ?? 0)
                ?: (int) Session::getLoginUserID(),
        ]);
        if ($ncId <= 0) {
            return 0;
        }
        $DB->update(self::getTable(), ['plugin_grcmanager_nonconformities_id' => $ncId], ['id' => $this->getID()]);
        $this->fields['plugin_grcmanager_nonconformities_id'] = $ncId;

        return $ncId;
    }

    /**
     * Libellé du test : ce qu'il vérifie, sinon « Test n° ».
     */
    public function label(): string
    {
        $name = trim((string) ($this->fields['name'] ?? ''));

        return $name !== '' ? $name : sprintf(__('Automated test %d', 'grcmanager'), (int) $this->getID());
    }

    /**
     * Condition d'échec en clair (avec le seuil propre).
     */
    public function conditionLabel(): string
    {
        return self::conditionText((string) ($this->fields['fail_level'] ?? ''), $this->fields['threshold'] ?? null);
    }

    // ----------------------------------------------------------------------------------------
    // Onglet de la mesure
    // ----------------------------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Control || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = countElementsInTable(self::getTable(), ['plugin_grcmanager_controls_id' => $item->getID()]);

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!$item instanceof Control || $item->isNewItem() || !$item->can($item->getID(), READ)) {
            return false;
        }
        self::showForControl($item);

        return true;
    }

    private static function showForControl(Control $control): void
    {
        global $CFG_GLPI;

        $controlsId = (int) $control->getID();
        $canEdit = (bool) $control->can($controlsId, UPDATE);
        $results = self::getResults();
        $canTicket = $canEdit && (bool) Session::haveRight(Ticket::$rightname, CREATE);
        $canNc = $canEdit && Nonconformity::canCreate();
        $canViewNc = Nonconformity::canView();
        $tests = [];
        foreach (self::forControl($controlsId) as $row) {
            $test = new self();
            $test->getFromResultSet($row);
            $kriId = (int) $row['plugin_grcmanager_riskindicators_id'];
            $kriVisible = self::canViewKri($kriId);
            $kri = new RiskIndicator();
            $kriExists = $kri->getFromDB($kriId);
            $history = [];
            foreach (self::history((int) $row['id']) as $entry) {
                $history[] = $entry + [
                    'badge'      => $results[(string) $entry['result']] ?? $results[Rules::NOT_MEASURED],
                    'show_value' => $kriVisible,
                    'value_text' => $kriVisible ? self::formatValue($entry['value']) : '',
                    'condition'  => self::conditionText((string) $entry['fail_level'], $entry['threshold']),
                    'user_name'  => (int) $entry['users_id'] > 0 ? getUserName((int) $entry['users_id']) : '',
                ];
            }
            $ticket = $test->openTicket();
            $ncId = (int) $row['plugin_grcmanager_nonconformities_id'];
            $nonconformity = new Nonconformity();
            $ncReadable = $ncId > 0 && $canViewNc && $nonconformity->can($ncId, READ);
            $documentsId = $test->archivedDocument();
            $tests[] = [
                'id'            => (int) $row['id'],
                'label'         => $test->label(),
                'name'          => (string) $row['name'],
                'fail_level'    => (string) $row['fail_level'],
                'threshold'     => $row['threshold'] === null ? '' : (string) (float) $row['threshold'],
                'condition'     => $test->conditionLabel(),
                'is_active'     => (bool) $row['is_active'],
                'last_result'   => $results[(string) $row['last_result']] ?? null,
                'is_failed'     => (string) $row['last_result'] === Rules::FAILED,
                'not_measured'  => (string) $row['last_result'] === Rules::NOT_MEASURED,
                'last_value'    => $kriVisible ? self::formatValue($row['last_value']) : '',
                'last_check'    => (string) ($row['last_check_date'] ?? ''),
                'failing_since' => (string) ($row['failing_since'] ?? ''),
                'failing_days'  => Rules::failingDays(
                    isset($row['failing_since']) ? (string) $row['failing_since'] : null,
                    date('Y-m-d')
                ),
                'escalated'     => (int) $row['notified_level'] >= Rules::NOTIFIED_ESCALATED,
                'kri_visible'   => $kriVisible,
                'kri_missing'   => !$kriExists,
                'kri_name'      => $kriVisible ? (string) $kri->fields['name'] : '',
                'kri_unit'      => $kriVisible ? (string) $kri->fields['unit'] : '',
                'kri_url'       => $kriVisible ? RiskIndicator::getFormURLWithID($kriId) : '',
                'kri_editable'  => $kriVisible && $kri->can($kriId, UPDATE),
                'history'       => $history,
                'summary'       => Rules::summarize($history),
                'ticket_id'     => $ticket !== null ? $ticket->getID() : 0,
                'ticket_url'    => $ticket !== null ? Ticket::getFormURLWithID($ticket->getID()) : '',
                'nc_url'        => $ncReadable ? Nonconformity::getFormURLWithID($ncId) : '',
                // Issue #2012 : historique archivé en preuve, test d'efficacité proposé.
                'evidence_url'  => $documentsId > 0
                    ? $CFG_GLPI['root_doc'] . '/front/document.send.php?docid=' . $documentsId
                    : '',
                'proposal'      => $canEdit ? $test->effectivenessProposal() : null,
                'has_nc'        => $ncId > 0,
                'can_edit_rule' => $canEdit && $kriVisible,
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/control_auto_test_tab.html.twig', [
            'controls_id'     => $controlsId,
            'can_edit'        => $canEdit,
            'can_ticket'      => $canTicket,
            'can_nc'          => $canNc,
            'can_archive'     => self::canArchive($control),
            'test_results'    => ControlTest::getResults(),
            'test_form_url'   => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/controltest.form.php',
            'tests'           => $tests,
            'kri_choices'     => $canEdit ? self::kriChoices($control) : [],
            'can_create_kri'  => RiskIndicator::canCreate(),
            'kri_new_url'     => RiskIndicator::getFormURL(),
            'kri_list_url'    => RiskIndicator::getSearchURL(),
            'fail_levels'     => self::getFailLevels(),
            'escalation_days' => self::escalationDays(),
            'tester_name'     => (int) ($control->fields['users_id_tester'] ?? 0) > 0
                ? getUserName((int) $control->fields['users_id_tester'])
                : '',
            'plan_url'        => ControlTest::getControlTabURL($controlsId),
            'form_url'        => self::getFormActionURL(),
        ]);
    }

    /**
     * Condition enregistrée avec un relevé (historique), en clair.
     */
    public static function conditionText(string $failLevel, mixed $threshold): string
    {
        $level = Rules::normalizeFailLevel($failLevel);
        if ($level === Rules::FAIL_THRESHOLD) {
            return sprintf(
                __('The value reaches %s', 'grcmanager'),
                self::formatValue($threshold)
            );
        }

        return self::getFailLevels()[$level];
    }

    /**
     * Valeur affichée : nombre au format de la personne, sans décimales inutiles ; vide sans valeur.
     */
    public static function formatValue(mixed $value): string
    {
        $number = RiskIndicator::toNumber($value);
        if ($number === null) {
            return '';
        }
        $decimals = abs($number - round($number)) < 0.00005 ? 0 : 2;

        return Html::formatNumber($number, false, $decimals);
    }
}
