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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\DoraClassificationBase;
use GlpiPlugin\Grcmanager\Services\Dora\ClassificationAnswers;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterTemplates;
use GlpiPlugin\Grcmanager\Services\Incident\PostMortem;
use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules;
use Log;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1894 : classement DORA d'un incident de sécurité (règlement délégué (UE) 2024/1772). Une ligne
 * par évaluation ou décision, jamais modifiée : la dernière est l'état courant, les autres l'historique.
 *
 * Le plugin propose et explique ; la personne décide et motive. Seule sa décision change la case
 * « Incident TIC majeur (DORA) » et la date de classement de l'incident, dont partent les délais déjà
 * suivis par RegulatoryDeadlines. Mêmes droits que l'incident ; rien sans le référentiel DORA.
 */
class DoraClassification extends DoraClassificationBase
{
    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    private const INCIDENT_KEY = 'plugin_grcmanager_securityincidents_id';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_doraclassifications';
    }

    public static function getTypeName($nb = 0)
    {
        return __('DORA classification', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-building-bank';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/doraclassification.form.php';
    }

    public static function getExportURL(int $incidentsId, string $report, string $format): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/doraclassification.export.php?'
            . http_build_query(['id' => $incidentsId, 'report' => $report, 'format' => $format]);
    }

    // ------------------------------------------------------------------ Droits : ceux de l'incident

    /** Incident que la personne peut lire (ou modifier), DORA activé ; null sinon. */
    public static function incident(int $id, int $right = READ): ?PluginGrcmanagerSecurityIncident
    {
        $incident = new PluginGrcmanagerSecurityIncident();

        return DoraClassificationConfig::isEnabled() && $id > 0 && $incident->can($id, $right) ? $incident : null;
    }

    public function canViewItem(): bool
    {
        return self::incident((int) ($this->fields[self::INCIDENT_KEY] ?? 0)) !== null;
    }

    public function canCreateItem(): bool
    {
        return self::incident((int) ($this->input[self::INCIDENT_KEY] ?? 0), UPDATE) !== null;
    }

    /** Historique : une ligne enregistrée ne change plus. */
    public function canUpdateItem(): bool
    {
        return false;
    }

    public function canPurgeItem(): bool
    {
        return false;
    }

    public function prepareInputForUpdate($input)
    {
        return false;
    }

    /** La conclusion, l'auteur et la date sont toujours recalculés ici, jamais lus dans la saisie. */
    public function prepareInputForAdd($input)
    {
        $kind = (string) ($input['kind'] ?? '');
        $decision = (string) ($input['decision'] ?? '');
        $justification = trim((string) ($input['justification'] ?? ''));
        $answers = json_decode((string) ($input['answers'] ?? ''), true);
        if (
            self::incident((int) ($input[self::INCIDENT_KEY] ?? 0), UPDATE) === null
            || !in_array($kind, ClassificationAnswers::KINDS, true)
            || !is_array($answers)
            || ($decision !== '' && (!isset(DoraClassificationForm::decisions($kind)[$decision])
                || $justification === ''))
        ) {
            return false;
        }

        return [
            self::INCIDENT_KEY => (int) $input[self::INCIDENT_KEY],
            'kind'             => $kind,
            'answers'          => (string) json_encode($answers),
            'thresholds'       => (string) json_encode(DoraClassificationConfig::thresholds()),
            'proposal'         => self::evaluate($kind, $answers)['verdict'],
            'decision'         => $decision,
            'justification'    => $decision === '' ? '' : $justification,
            'users_id'         => (int) Session::getLoginUserID(),
            'date_creation'    => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------ Lecture

    /**
     * @param array<string, mixed> $answers
     * @param array<string, int> $thresholds
     * @return array<string, mixed>
     */
    public static function evaluate(string $kind, array $answers, array $thresholds = []): array
    {
        return $kind === ClassificationAnswers::THREAT
            ? Rules::evaluateThreat($answers) : Rules::evaluate($answers, $thresholds);
    }

    /**
     * Évaluations et décisions d'un incident, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $incidentsId, string $kind = ClassificationAnswers::INCIDENT): array
    {
        $rows = [];
        $where = [self::INCIDENT_KEY => $incidentsId, 'kind' => $kind];
        foreach ((new self())->find($where, ['id DESC']) as $row) {
            foreach (['answers', 'thresholds'] as $field) {
                $decoded = json_decode((string) ($row[$field] ?? ''), true);
                $row[$field] = is_array($decoded) ? $decoded : [];
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Dernière décision de l'historique donné.
     *
     * @param list<array<string, mixed>> $history
     * @return array<string, mixed>|null
     */
    public static function decisionOf(array $history): ?array
    {
        foreach ($history as $row) {
            if ((string) $row['decision'] !== '') {
                return $row;
            }
        }

        return null;
    }

    /**
     * Reclassement à notifier : la dernière décision est « non majeur », et une décision « majeur » l'a
     * précédée ou une notification DORA a déjà été envoyée à l'autorité (date saisie sur l'incident).
     *
     * @param list<array<string, mixed>> $history
     * @param array<string, mixed> $fields champs de l'incident
     */
    public static function isReclassified(array $history, array $fields): bool
    {
        return (self::decisionOf($history)['decision'] ?? '') === Rules::NOT_MAJOR
            && (in_array(Rules::MAJOR, array_column($history, 'decision'), true)
                || !empty($fields['dora_initial_at']) || !empty($fields['dora_intermediate_at'])
                || !empty($fields['dora_final_at']));
    }

    /** Rapport proposé pour cet incident : le reclassement seulement s'il a eu lieu (écran et export direct). */
    public static function isReportAvailable(PluginGrcmanagerSecurityIncident $incident, string $report): bool
    {
        return DoraIncidentReport::exists($report) && ($report !== 'reclassification'
            || self::isReclassified(self::history((int) $incident->getID()), $incident->fields));
    }

    /**
     * Lignes du rapport post-incident : décision motivée (ou évaluation sans décision) par type.
     *
     * @return list<array{label: string, decision: string, proposal: string, justification: string,
     *     date: string, user: string}>
     */
    public static function postMortemRows(int $incidentsId): array
    {
        if (!DoraClassificationConfig::isEnabled()) {
            return [];
        }
        $labels = DoraClassificationForm::verdictLabels();
        $rows = [];
        foreach (ClassificationAnswers::KINDS as $kind) {
            $history = self::history($incidentsId, $kind);
            $row = self::decisionOf($history) ?? $history[0] ?? null;
            if ($row !== null) {
                $rows[] = [
                    'label'         => $kind === ClassificationAnswers::THREAT
                        ? __('Significant cyber threat (DORA)', 'grcmanager') : self::getTypeName(),
                    'decision'      => $labels[$row['decision']] ?? '',
                    'proposal'      => $labels[$row['proposal']] ?? '',
                    'justification' => (string) $row['justification'],
                    'date'          => (string) $row['date_creation'],
                    'user'          => (string) getUserName((int) $row['users_id']),
                ];
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Enregistrement

    /**
     * Enregistre les réponses ; ne change rien sur l'incident.
     *
     * @param array<string, mixed> $input
     */
    public static function saveAssessment(PluginGrcmanagerSecurityIncident $incident, array $input): bool
    {
        $kind = self::kind($input);
        ['answers' => $answers, 'invalid' => $invalid] = ClassificationAnswers::normalize(
            $kind,
            $input,
            TransferRules::EEA
        );
        if ($invalid !== []) {
            $labels = DoraClassificationForm::conditionLabels();
            self::error(sprintf(
                __('Assessment not saved, check these answers: %s', 'grcmanager'),
                implode(', ', array_map(static fn (string $key): string => $labels[$key] ?? $key, $invalid))
            ));

            return false;
        }
        $previous = self::history((int) $incident->getID(), $kind)[0]['answers'] ?? [];
        if ($kind === ClassificationAnswers::INCIDENT) {
            $answers = self::keepAllowedFunctions($answers, (array) ($previous['functions'] ?? []));
        }

        return self::insert($incident, $kind, $answers) !== false;
    }

    /**
     * Décision motivée, prise au vu de la dernière évaluation enregistrée. « Majeur » coche la case de
     * l'incident et date le classement (départ du délai de 4 heures) ; « non majeur » la décoche. Une
     * cybermenace importante ne change rien : sa notification est volontaire, sans délai.
     *
     * @param array<string, mixed> $input
     */
    public static function recordDecision(PluginGrcmanagerSecurityIncident $incident, array $input): bool
    {
        $kind = self::kind($input);
        $latest = self::history((int) $incident->getID(), $kind)[0] ?? null;
        if ($latest === null || (int) $latest['id'] !== (int) ($input['assessment_id'] ?? 0)) {
            self::error(__(
                'Decision not saved: the assessment changed in the meantime. Read the new result, then decide.',
                'grcmanager'
            ));

            return false;
        }
        $decision = is_scalar($input['decision'] ?? null) ? (string) $input['decision'] : '';
        $justification = is_scalar($input['justification'] ?? null) ? trim((string) $input['justification']) : '';
        if (!isset(DoraClassificationForm::decisions($kind)[$decision]) || $justification === '') {
            self::error(__('Decision not saved: choose a decision and give its reasons.', 'grcmanager'));

            return false;
        }
        $changes = $kind === ClassificationAnswers::INCIDENT
            ? self::incidentChanges($incident, $decision, $input['classified_at'] ?? '') : [];
        if ($changes === null) {
            self::error(__(
                'Decision not saved: the classification date must be a valid date, not in the future.',
                'grcmanager'
            ));

            return false;
        }
        $id = self::insert($incident, $kind, (array) $latest['answers'], $decision, $justification);
        if (!$id) {
            return false;
        }
        if ($changes !== [] && !$incident->update(['id' => (int) $incident->getID()] + $changes)) {
            // L'incident n'a pas pu suivre : la décision n'est pas gardée seule.
            (new self())->delete(['id' => $id], true);
            self::error(__('Decision not saved: the incident could not be updated.', 'grcmanager'));

            return false;
        }

        return true;
    }

    /**
     * Champs de l'incident à changer ; null si la date est refusée.
     *
     * @return array<string, mixed>|null
     */
    private static function incidentChanges(
        PluginGrcmanagerSecurityIncident $incident,
        string $decision,
        mixed $classifiedAt
    ): ?array {
        $wasMajor = !empty($incident->fields['dora_major']);
        if ($decision !== Rules::MAJOR) {
            // Les dates de notification déjà saisies restent en base.
            return $wasMajor ? ['dora_major' => 0] : [];
        }
        $text = is_scalar($classifiedAt) ? trim((string) $classifiedAt) : '';
        if ($text === '' && $wasMajor && !empty($incident->fields['dora_classified_at'])) {
            return [];
        }
        $time = $text === '' ? time() : strtotime(str_replace('T', ' ', $text));
        // Une minute de marge : le navigateur envoie l'heure sans les secondes.
        if ($time === false || $time > time() + 60) {
            return null;
        }

        return ['dora_major' => 1, 'dora_classified_at' => date('Y-m-d H:i:s', $time)];
    }

    /** @param array<string, mixed> $answers */
    private static function insert(
        PluginGrcmanagerSecurityIncident $incident,
        string $kind,
        array $answers,
        string $decision = '',
        string $justification = ''
    ): int|false {
        $id = (int) (new self())->add([
            self::INCIDENT_KEY => (int) $incident->getID(),
            'kind'             => $kind,
            'answers'          => (string) json_encode($answers),
            'decision'         => $decision,
            'justification'    => mb_substr($justification, 0, 5000),
        ]);
        if ($id <= 0) {
            self::error(__('The assessment could not be saved.', 'grcmanager'));

            return false;
        }

        return $id;
    }

    public function post_addItem()
    {
        $decision = (string) $this->fields['decision'];
        $labels = DoraClassificationForm::verdictLabels();
        Log::history(
            (int) $this->fields[self::INCIDENT_KEY],
            PluginGrcmanagerSecurityIncident::class,
            [0, '', $decision === ''
                ? sprintf(__('DORA assessment saved, proposal: %s', 'grcmanager'), $labels[$this->fields['proposal']])
                : sprintf(__('DORA decision: %s', 'grcmanager'), $labels[$decision])],
            0,
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    /** @param array<string, mixed> $input */
    private static function kind(array $input): string
    {
        return ($input['kind'] ?? '') === ClassificationAnswers::THREAT
            ? ClassificationAnswers::THREAT : ClassificationAnswers::INCIDENT;
    }

    private static function error(string $message): void
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    }

    // ------------------------------------------------------------------ Fonctions du registre DORA

    /**
     * Fonctions du registre que la personne peut lire (droits et entités du processus métier).
     *
     * @return array<int, array{name: string, critical: bool}>
     */
    public static function readableFunctions(): array
    {
        $functions = [];
        if (!BusinessProcess::canView()) {
            return $functions;
        }
        foreach ((new DoraFunction())->find([], ['id ASC']) as $row) {
            $process = new BusinessProcess();
            if ($process->can((int) $row['plugin_grcmanager_businessprocesses_id'], READ)) {
                $functions[(int) $row['id']] = [
                    'name'     => (string) $process->getName(),
                    'critical' => (int) $row['criticality'] === RegisterTemplates::CRITICAL,
                ];
            }
        }

        return $functions;
    }

    /**
     * Garde les fonctions lisibles choisies et, sans les montrer, celles déjà liées par une personne qui
     * a plus de droits.
     *
     * @param array<string, mixed> $answers
     * @param array<array-key, mixed> $previous
     * @return array<string, mixed>
     */
    private static function keepAllowedFunctions(array $answers, array $previous): array
    {
        $readable = array_keys(self::readableFunctions());
        $functions = array_merge(
            array_intersect((array) ($answers['functions'] ?? []), $readable),
            array_diff(array_map('intval', $previous), $readable)
        );
        unset($answers['functions']);

        return $functions === [] ? $answers : $answers + ['functions' => array_values(array_unique($functions))];
    }

    // ------------------------------------------------------------------ Onglet

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !$item instanceof PluginGrcmanagerSecurityIncident || $item->isNewItem()
            || !DoraClassificationConfig::isEnabled() || !$item->can($item->getID(), READ)
        ) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // L'onglet peut être demandé par son adresse : mêmes contrôles que son nom.
        if (
            !$item instanceof PluginGrcmanagerSecurityIncident || $item->isNewItem()
            || self::incident((int) $item->getID()) === null
        ) {
            return false;
        }
        $id = (int) $item->getID();
        $functions = self::readableFunctions();
        $kinds = [];
        foreach (ClassificationAnswers::KINDS as $kind) {
            $kinds[$kind] = self::view($item, $kind, $functions);
        }
        PageHelp::show('doraclassification');
        TemplateRenderer::getInstance()->display('@grcmanager/dora/classification_tab.html.twig', [
            'incidents_id' => $id,
            'kinds'        => $kinds,
            'incident'     => $item->fields,
            'elapsed'      => PostMortem::hoursBetween(
                (string) $item->fields['date'],
                (string) ($item->fields['solvedate'] ?: date('Y-m-d H:i:s'))
            ),
            'functions'    => $functions,
            'countries'    => self::countries(),
            'states'       => DoraClassificationForm::stateLabels(),
            'scopes'       => DoraClassificationForm::scopeLabels(),
            'verdicts'     => DoraClassificationForm::verdictLabels(),
            'reasons'      => DoraClassificationForm::reasonLabels(),
            'criteria'     => DoraClassificationForm::criteriaLabels(),
            'conditions'   => DoraClassificationForm::conditionLabels(),
            'can_edit'     => $item->can($item->getID(), UPDATE),
            'form_url'     => self::getFormURL(),
            'source'       => DoraClassificationForm::SOURCE_URL,
            'now'          => date('Y-m-d\TH:i'),
        ]);

        return true;
    }

    /**
     * @param array<int, array{name: string, critical: bool}> $functions
     * @return array<string, mixed>
     */
    private static function view(PluginGrcmanagerSecurityIncident $incident, string $kind, array $functions): array
    {
        $id = (int) $incident->getID();
        $history = self::history($id, $kind);
        $answers = (array) ($history[0]['answers'] ?? []);
        $evaluation = self::evaluate($kind, $answers);
        $decision = self::decisionOf($history);
        $internal = $kind === ClassificationAnswers::INCIDENT
            ? self::evaluate($kind, $answers, DoraClassificationConfig::thresholds())['verdict']
            : $evaluation['verdict'];
        $critical = array_filter(
            array_intersect_key($functions, array_flip((array) ($answers['functions'] ?? []))),
            static fn (array $function): bool => $function['critical']
        );
        $exports = [];
        foreach (DoraClassificationForm::reportLabels($kind) as $report => $label) {
            // Même condition que l'export direct (isReportAvailable()), sur l'historique déjà lu.
            if ($report !== 'reclassification' || self::isReclassified($history, $incident->fields)) {
                $exports[] = [
                    'label' => $label,
                    'csv'   => self::getExportURL($id, $report, 'csv'),
                    'pdf'   => self::getExportURL($id, $report, 'pdf'),
                ];
            }
        }

        return [
            'sections'       => DoraClassificationForm::sections($kind),
            'answers'        => $answers,
            'evaluation'     => $evaluation,
            'internal'       => $internal,
            'latest_id'      => (int) ($history[0]['id'] ?? 0),
            'decision'       => $decision === null ? null : $decision + [
                'user' => (string) getUserName((int) $decision['users_id']),
            ],
            'decisions'      => DoraClassificationForm::decisions($kind),
            'history'        => array_map(static fn (array $row): array => $row + [
                'user' => (string) getUserName((int) $row['users_id']),
            ], $history),
            'exports'        => $exports,
            // Points à relire : jamais corrigés d'office.
            'critical_hint'  => $critical !== [] && ($answers['critical_functions'] ?? '') !== Rules::YES,
            'access_hint'    => ($answers['data_access'] ?? '') === Rules::YES
                && ($answers['critical_access'] ?? '') !== Rules::YES,
            'box_differs'    => $kind === ClassificationAnswers::INCIDENT && $decision !== null
                && !empty($incident->fields['dora_major']) !== ($decision['decision'] === Rules::MAJOR),
            'reclass_notice' => $kind === ClassificationAnswers::INCIDENT
                && ($decision['decision'] ?? '') === Rules::NOT_MAJOR
                && !empty($incident->fields['dora_initial_at']),
        ];
    }

    /** @return array<string, string> pays de l'EEE (champ 2.6 des modèles : « EEA Member States ») */
    private static function countries(): array
    {
        $countries = [];
        foreach (TransferRules::EEA as $code) {
            $countries[$code] = TransferAssessment::countryName($code);
        }
        asort($countries, SORT_LOCALE_STRING);

        return $countries;
    }
}
