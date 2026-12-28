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
use Document;
use Document_Item;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\LegitimateInterestBase;
use GlpiPlugin\Grcmanager\Install\LegitimateInterestTables as Tables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Privacy\LegitimateInterestRules as Rules;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use GlpiPlugin\Grcmanager\Traits\ProcessingActivityChildTrait;
use Html;
use Session;

/**
 * Issue #1898 : analyse d'intérêt légitime (RGPD, article 6.1.f), une par fiche du registre des
 * traitements, dont elle reprend les droits et l'entité. Onglet de la fiche, affiché seulement si la base
 * légale est l'intérêt légitime ou si une analyse existe déjà. L'approbation fige l'analyse : un PDF est
 * gardé avec son empreinte SHA-256 ; la rouvrir retire l'approbation, les versions approuvées restent.
 * La conclusion est toujours choisie par la personne, et la fiche du traitement n'est jamais modifiée.
 */
class LegitimateInterest extends LegitimateInterestBase
{
    use GdprScopedTrait;
    use ProcessingActivityChildTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    public const ACTIVITY_FK = 'plugin_grcmanager_processingactivities_id';

    public const VERSION_FK = 'plugin_grcmanager_legitimateinterests_id';

    public const CONTROL_CODE = 'A.5.34';

    /** Champs changés seulement par l'approbation et la réouverture. */
    private const WORKFLOW_FIELDS = [
        'status', 'users_id_approval', 'date_approval', 'activity_state', 'date_dpo_opinion',
    ];

    /** Mise à jour faite par approve() ou reopen() : porté par l'objet, jamais lu dans la saisie. */
    private bool $workflowUpdate = false;

    public static function getTable($classname = null)
    {
        return Tables::ASSESSMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Legitimate interest assessment', 'Legitimate interest assessments', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-scale-outline';
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * Étapes et questions guidées, rédigées pour le plugin.
     *
     * @return array<string, array{title: string, icon: string, help: string,
     *     questions: array<string, array{label: string, hint: string}>}>
     */
    public static function getSteps(): array
    {
        return [
            'purpose'   => [
                'title'     => __('1. Purpose: is the interest legitimate?', 'grcmanager'),
                'icon'      => 'ti-target',
                'help'      => __(
                    'The interest must be lawful, clearly stated, real and present. A public authority cannot '
                        . 'rely on this legal basis for its own public tasks.',
                    'grcmanager'
                ),
                'questions' => [
                    'interest'   => [
                        'label' => __('Which precise interest do you, or a third party, pursue?', 'grcmanager'),
                        'hint'  => __(
                            'Example: detect fraudulent payments on the online shop. Avoid "improve our services".',
                            'grcmanager'
                        ),
                    ],
                    'lawfulness' => [
                        'label' => __('Why is this interest lawful, and why does it exist today?', 'grcmanager'),
                        'hint'  => __(
                            'Example: no law forbids it, and three frauds were found last year.',
                            'grcmanager'
                        ),
                    ],
                    'benefit'    => [
                        'label' => __('What would happen without this processing?', 'grcmanager'),
                        'hint'  => __(
                            'Say who would lose what: the organisation, its customers, a third party.',
                            'grcmanager'
                        ),
                    ],
                ],
            ],
            'necessity' => [
                'title'     => __('2. Necessity: is there a less intrusive way?', 'grcmanager'),
                'icon'      => 'ti-filter',
                'help'      => __(
                    'Useful is not enough: if a less intrusive way reaches the same goal as effectively, the '
                        . 'processing is not necessary.',
                    'grcmanager'
                ),
                'questions' => [
                    'effectiveness' => [
                        'label' => __('How does the processing really serve this interest?', 'grcmanager'),
                        'hint'  => __('Facts, figures or tests that show it works.', 'grcmanager'),
                    ],
                    'alternatives'  => [
                        'label' => __(
                            'Which less intrusive ways did you consider, and why not use them?',
                            'grcmanager'
                        ),
                        'hint'  => __(
                            'Example: anonymous statistics, a check on a sample, a manual check.',
                            'grcmanager'
                        ),
                    ],
                    'minimisation'  => [
                        'label' => __(
                            'Why are the data, the duration and the recipients kept to the minimum?',
                            'grcmanager'
                        ),
                        'hint'  => __('Compare with what the record of this processing says.', 'grcmanager'),
                    ],
                ],
            ],
            'balancing' => [
                'title'     => __('3. Balancing: what about the people concerned?', 'grcmanager'),
                'icon'      => 'ti-scale-outline',
                'help'      => __(
                    'Weigh your interest against the interests, rights and freedoms of the people, from their '
                        . 'point of view.',
                    'grcmanager'
                ),
                'questions' => [
                    'expectations' => [
                        'label' => __('Would these people reasonably expect this processing?', 'grcmanager'),
                        'hint'  => __(
                            'Your relationship with them, how the data were collected. Informing them is not '
                                . 'enough to make it expected.',
                            'grcmanager'
                        ),
                    ],
                    'impact'       => [
                        'label' => __('What effects can it have on them, how serious and how likely?', 'grcmanager'),
                        'hint'  => __(
                            'Think of refusal of a service, surveillance, discrimination, loss of control, '
                                . 'vulnerable people.',
                            'grcmanager'
                        ),
                    ],
                    'objection'    => [
                        'label' => __('How are they informed, and how can they object?', 'grcmanager'),
                        'hint'  => __(
                            'The right to object must be easy to use and brought to their attention at the '
                                . 'latest at the first contact.',
                            'grcmanager'
                        ),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function getConclusions(): array
    {
        return [
            Rules::CONCLUSION_VALID      => [
                'label' => __('Legitimate interest can be relied upon', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::CONCLUSION_SAFEGUARDS => [
                'label' => __('Legitimate interest can be relied upon, with the safeguards below', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-shield-check',
            ],
            Rules::CONCLUSION_NOT_VALID  => [
                'label' => __('Legitimate interest cannot be relied upon', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
        ];
    }

    public static function conclusionLabel(mixed $conclusion): string
    {
        return self::getConclusions()[Rules::normalizeConclusion($conclusion)]['label'] ?? '';
    }

    /**
     * @return array<string, string>
     */
    public static function getGapLabels(): array
    {
        return [
            Rules::GAP_MISSING   => __('Legitimate interest: no approved assessment', 'grcmanager'),
            Rules::GAP_NOT_VALID => __('Legitimate interest: the assessment concludes against it', 'grcmanager'),
            Rules::GAP_OUTDATED  => __('Legitimate interest: processing changed since the assessment', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function getMissingLabels(): array
    {
        return [
            'purpose'           => __('Purpose', 'grcmanager'),
            'necessity'         => __('Necessity', 'grcmanager'),
            'balancing'         => __('Balancing', 'grcmanager'),
            'safeguards'        => __('Safeguards', 'grcmanager'),
            'conclusion'        => __('Conclusion', 'grcmanager'),
            'conclusion_detail' => __('Reasons for the conclusion', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function getWatchPointLabels(): array
    {
        return [
            'minors'    => __(
                'The record mentions minors: their interests weigh more in the balance.',
                'grcmanager'
            ),
            'employees' => __(
                'The record mentions employees: they are in a relationship of dependence with their employer.',
                'grcmanager'
            ),
            'sensitive' => __(
                'The record mentions sensitive data: a legal basis is not enough, a condition of article 9 or '
                    . '10 of the GDPR is needed too.',
                'grcmanager'
            ),
        ];
    }

    /**
     * Libellés, tels que sur la fiche, des champs du traitement suivis depuis l'approbation.
     *
     * @return array<string, string>
     */
    private static function getTrackedLabels(): array
    {
        return array_intersect_key(ProcessingActivity::registerColumns(), array_flip(Rules::TRACKED_FIELDS)) + [
            'legal_basis_detail'   => __('Legal basis details', 'grcmanager'),
            'transfers_outside_eu' => __('Transfers outside the EU', 'grcmanager'),
            'transfer_countries'   => __('Destination countries', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Analyses de plusieurs fiches, lues en une requête. L'appelant ne passe que des fiches lisibles.
     *
     * @param list<int> $activityIds
     * @return array<int, array<string, mixed>> identifiant de la fiche => ligne
     */
    public static function rowsFor(array $activityIds): array
    {
        global $DB;

        $rows = [];
        if ($activityIds === []) {
            return $rows;
        }
        foreach (
            $DB->request(['FROM' => self::getTable(), 'WHERE' => [self::ACTIVITY_FK => $activityIds]]) as $row
        ) {
            $rows[(int) $row[self::ACTIVITY_FK]] = $row;
        }

        return $rows;
    }

    /**
     * Écarts d'une ligne du registre. La liste de GLPI ne donne qu'une partie des colonnes : la fiche est
     * relue quand il en manque.
     *
     * @param array<string, mixed> $activity
     * @return list<string>
     */
    public static function gapsOf(array $activity): array
    {
        $id = (int) ($activity['id'] ?? 0);
        if ($id <= 0 || !Rules::isConcerned($activity)) {
            return [];
        }
        if (array_diff(Rules::TRACKED_FIELDS, array_keys($activity)) !== []) {
            $item = new ProcessingActivity();
            if (!$item->getFromDB($id)) {
                return [];
            }
            $activity = $item->fields;
        }

        return Rules::gaps($activity, self::rowsFor([$id])[$id] ?? null);
    }

    /**
     * Texte de l'export du registre : analyse approuvée seulement. Une analyse absente est un écart de la
     * colonne « Contrôles », qui n'est pas remise à l'autorité dans le PDF.
     *
     * @param array<string, mixed> $activity
     */
    public static function registerText(array $activity): string
    {
        $id = (int) ($activity['id'] ?? 0);
        $row = Rules::isConcerned($activity) ? (self::rowsFor([$id])[$id] ?? null) : null;
        if ($row === null || $row['status'] !== Rules::STATUS_APPROVED) {
            return '';
        }

        return sprintf(
            __('Approved on %1$s: %2$s', 'grcmanager'),
            Html::convDate(substr((string) $row['date_approval'], 0, 10)),
            self::conclusionLabel($row['conclusion'])
        );
    }

    /**
     * L'analyse en brouillon attend-elle l'avis de cette personne, désignée comme DPO ?
     *
     * @param array<string, mixed>|null $assessment
     */
    public static function awaitsOpinionOf(?array $assessment, int $usersId): bool
    {
        return $assessment !== null && $usersId > 0
            && $assessment['status'] === Rules::STATUS_DRAFT
            && (int) $assessment['users_id_dpo'] === $usersId
            && trim((string) $assessment['dpo_opinion']) === '';
    }

    /**
     * Cadre de preuve de la mesure A.5.34 : null pour une autre mesure ou sans le droit du registre.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        global $DB;

        if ($code !== self::CONTROL_CODE || !self::canView()) {
            return null;
        }
        $table = ProcessingActivity::getTable();
        $activities = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => ["$table.is_deleted" => 0, "$table.legal_basis" => Rules::LEGAL_BASIS]
                    + getEntitiesRestrictCriteria($table, '', '', true),
            ]) as $row
        ) {
            if (Rules::isConcerned($row)) {
                $activities[(int) $row['id']] = $row;
            }
        }
        $assessments = self::rowsFor(array_keys($activities));
        $issues = count(array_filter(
            $activities,
            static fn (array $row): bool => Rules::gaps($row, $assessments[(int) $row['id']] ?? null) !== []
        ));

        return [
            'total'  => count($activities),
            'valid'  => count($activities) - $issues,
            'issues' => $issues,
            'date'   => (string) Html::convDateTime(date('Y-m-d H:i:s')),
            'url'    => ProcessingActivity::getSearchURL(),
        ];
    }

    // ------------------------------------------------------------------ Onglet.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof ProcessingActivity) || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $exists = self::forActivity((int) $item->getID()) !== null;
        if (!$exists && !self::hasLegalBasis($item)) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(1), $exists ? 1 : 0, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !($item instanceof ProcessingActivity) || !self::canView() || !$item->can((int) $item->getID(), READ)
            || (!self::hasLegalBasis($item) && self::forActivity((int) $item->getID()) === null)
        ) {
            return false;
        }
        PageHelp::show('legitimateinterest');
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/legitimate_interest.html.twig',
            self::viewData($item, self::forActivity((int) $item->getID())->fields ?? [])
        );

        return true;
    }

    private static function hasLegalBasis(ProcessingActivity $activity): bool
    {
        return ($activity->fields['legal_basis'] ?? '') === Rules::LEGAL_BASIS;
    }

    // ------------------------------------------------------------------ Enregistrement et approbation.

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $activityId = (int) ($input[self::ACTIVITY_FK] ?? 0);
        if ($activityId <= 0 || self::forActivity($activityId) !== null) {
            return false;
        }

        return $this->normalizeInput($input) + ['status' => Rules::STATUS_DRAFT];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        if ($this->workflowUpdate) {
            return $input;
        }
        if (($this->fields['status'] ?? '') === Rules::STATUS_APPROVED) {
            Session::addMessageAfterRedirect(
                __('This assessment is approved: reopen it to change it.', 'grcmanager'),
                false,
                ERROR
            );

            return false;
        }
        unset($input[self::ACTIVITY_FK]);

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeInput(array $input): array
    {
        $input = array_diff_key($input, array_flip(self::WORKFLOW_FIELDS));
        if (array_key_exists('answers', $input)) {
            $input['answers'] = Rules::encodeAnswers($input['answers']);
        }
        if (array_key_exists('conclusion', $input)) {
            $input['conclusion'] = Rules::normalizeConclusion($input['conclusion']);
        }
        if (array_key_exists('dpo_opinion', $input)) {
            $opinion = trim((string) $input['dpo_opinion']);
            if ($opinion !== trim((string) ($this->fields['dpo_opinion'] ?? ''))) {
                $input['date_dpo_opinion'] = $opinion === '' ? null : date('Y-m-d H:i:s');
            }
        }

        return $input;
    }

    /**
     * Enregistre le formulaire ; refusé sur une analyse approuvée, qu'il faut d'abord rouvrir.
     *
     * @param array<string, mixed> $post
     */
    public static function saveForm(int $activityId, array $post): bool
    {
        $input = [
            'answers'      => is_array($post['answers'] ?? null) ? $post['answers'] : [],
            'users_id_dpo' => (int) ($post['users_id_dpo'] ?? 0),
        ];
        foreach (['safeguards', 'conclusion', 'conclusion_detail', 'dpo_opinion'] as $field) {
            $input[$field] = is_string($post[$field] ?? null) ? $post[$field] : '';
        }
        $assessment = self::forActivity($activityId);
        if ($assessment === null) {
            return (bool) (new self())->add($input + [self::ACTIVITY_FK => $activityId]);
        }

        return $assessment->update($input + ['id' => (int) $assessment->getID()]);
    }

    /**
     * Approuve l'analyse et fige sa version : PDF gardé dans un document de GLPI réservé aux lecteurs de la
     * fiche, avec son empreinte SHA-256. Refusée s'il manque un élément.
     */
    public function approve(): bool
    {
        global $DB;

        $activity = new ProcessingActivity();
        if (
            $this->fields['status'] === Rules::STATUS_APPROVED
            || !$activity->getFromDB((int) $this->fields[self::ACTIVITY_FK])
        ) {
            return false;
        }
        if (!Rules::isConcerned($activity->fields)) {
            return self::refuse(__('This processing activity does not need this assessment any more.', 'grcmanager'));
        }
        $missing = Rules::missingForApproval($this->fields);
        if ($missing !== []) {
            return self::refuse(sprintf(
                __('This assessment cannot be approved yet, missing: %s', 'grcmanager'),
                implode(', ', array_intersect_key(self::getMissingLabels(), array_flip($missing)))
            ));
        }
        $state = [
            'status'            => Rules::STATUS_APPROVED,
            'users_id_approval' => (int) Session::getLoginUserID(),
            'date_approval'     => date('Y-m-d H:i:s'),
            'activity_state'    => (string) json_encode(Rules::activityState($activity->fields)),
        ];
        $version = 1 + (int) (self::versionRows((int) $this->getID())[0]['version'] ?? 0);
        // Le PDF figé porte déjà l'approbation et son numéro de version.
        $pdf = PdfRenderer::renderHtmlToPdf(self::renderReport($activity, $state + $this->fields, $version));
        $documentsId = $this->storePdf($activity, $pdf, $version);
        if ($documentsId <= 0) {
            return self::refuse(__('The approved version could not be saved as a document.', 'grcmanager'));
        }
        if (!$this->changeWorkflow($state, __('Legitimate interest assessment approved', 'grcmanager'))) {
            (new Document())->delete(['id' => $documentsId], true);

            return false;
        }

        return (bool) $DB->insert(Tables::VERSIONS, [
            self::VERSION_FK => (int) $this->getID(),
            'version'        => $version,
            'conclusion'     => (string) $this->fields['conclusion'],
            'documents_id'   => $documentsId,
            'sha256'         => hash('sha256', $pdf),
            'users_id'       => $state['users_id_approval'],
            'date_creation'  => $state['date_approval'],
        ]);
    }

    /** Retire l'approbation pour reprendre l'analyse ; les versions approuvées restent consultables. */
    public function reopen(): bool
    {
        if ($this->fields['status'] !== Rules::STATUS_APPROVED) {
            return false;
        }

        return $this->changeWorkflow([
            'status'            => Rules::STATUS_DRAFT,
            'users_id_approval' => 0,
            'date_approval'     => null,
            'activity_state'    => '',
        ], __('Legitimate interest assessment reopened, approval withdrawn', 'grcmanager'));
    }

    /**
     * @param array<string, mixed> $state
     */
    private function changeWorkflow(array $state, string $message): bool
    {
        $this->workflowUpdate = true;
        try {
            return $this->changeState($state, $message);
        } finally {
            $this->workflowUpdate = false;
        }
    }

    private static function refuse(string $message): bool
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /** Document lié à la fiche du traitement et lisible par ses seuls lecteurs (RestrictedDocument). */
    private function storePdf(ProcessingActivity $activity, string $pdf, int $version): int
    {
        $fileName = sprintf('interet-legitime-%d-v%d-%s.pdf', $activity->getID(), $version, date('Ymd-His'));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(
                __('Legitimate interest assessment of processing activity %1$d, version %2$d', 'grcmanager'),
                $activity->getID(),
                $version
            ),
            'entities_id'   => (int) $activity->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        if ($documentsId > 0) {
            // Réservé avant tout lien : jamais lisible avec le seul droit Documents de GLPI.
            RestrictedDocument::register($documentsId, $this);
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => ProcessingActivity::class,
                'items_id'     => (int) $activity->getID(),
            ]);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;

        return $documentsId;
    }

    public function post_purgeItem()
    {
        global $DB;

        parent::post_purgeItem();
        foreach (self::versionRows((int) $this->fields['id']) as $row) {
            (new Document())->delete(['id' => (int) $row['documents_id']], true);
        }
        $DB->delete(Tables::VERSIONS, [self::VERSION_FK => (int) $this->fields['id']]);
    }

    // ------------------------------------------------------------------ Versions et rapport.

    /**
     * Versions approuvées, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function versionRows(int $assessmentId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::VERSIONS,
            'WHERE' => [self::VERSION_FK => $assessmentId],
            'ORDER' => 'version DESC',
        ])));
    }

    /**
     * Contenu du PDF figé d'une version de cette fiche, null s'il est absent ou s'il ne correspond plus à
     * son empreinte. L'appelant a vérifié la lecture de la fiche.
     */
    public static function frozenPdf(int $activityId, int $version): ?string
    {
        $assessment = self::forActivity($activityId);
        foreach ($assessment === null ? [] : self::versionRows((int) $assessment->getID()) as $row) {
            $document = new Document();
            if ((int) $row['version'] !== $version || !$document->getFromDB((int) $row['documents_id'])) {
                continue;
            }
            $path = GLPI_DOC_DIR . '/' . $document->fields['filepath'];
            $pdf = is_file($path) ? (string) file_get_contents($path) : '';

            return hash_equals((string) $row['sha256'], hash('sha256', $pdf)) ? $pdf : null;
        }

        return null;
    }

    /**
     * Données communes à l'onglet et au rapport.
     *
     * @param array<string, mixed> $fields ligne de l'analyse, vide si elle n'existe pas encore
     * @return array<string, mixed>
     */
    public static function viewData(ProcessingActivity $activity, array $fields): array
    {
        $activityId = (int) $activity->getID();
        $user = static fn (string $key): string => (int) ($fields[$key] ?? 0) > 0
            ? (string) getUserName((int) $fields[$key]) : '';
        $approved = ($fields['status'] ?? '') === Rules::STATUS_APPROVED;
        $versions = [];
        foreach (self::versionRows((int) ($fields['id'] ?? 0)) as $row) {
            $versions[] = [
                'version'    => (int) $row['version'],
                'date'       => (string) Html::convDateTime((string) $row['date_creation']),
                'user'       => (string) getUserName((int) $row['users_id']),
                'conclusion' => self::conclusionLabel($row['conclusion']),
                'sha256'     => (string) $row['sha256'],
                'url'        => self::getReportURL($activityId) . '&version=' . (int) $row['version'],
            ];
        }

        return [
            'activity'          => $activity,
            'assessment'        => $fields,
            'exists'            => $fields !== [],
            'is_concerned'      => Rules::isConcerned($activity->fields),
            'is_processor'      => ($activity->fields['role'] ?? '') === 'processor',
            'is_approved'       => $approved,
            'can_edit'          => ProcessingActivity::canUpdate() && $activity->canUpdateItem(),
            'form_url'          => self::getFormURL(),
            'report_url'        => self::getReportURL($activityId),
            'steps'             => self::getSteps(),
            'answers'           => Rules::normalizeAnswers($fields['answers'] ?? ''),
            'conclusions'       => self::getConclusions(),
            'conclusion'        => Rules::normalizeConclusion($fields['conclusion'] ?? ''),
            'missing'           => array_values(array_intersect_key(
                self::getMissingLabels(),
                array_flip(Rules::missingForApproval($fields))
            )),
            'changed'           => $approved ? array_values(array_intersect_key(
                self::getTrackedLabels(),
                array_flip(Rules::changedFields($fields['activity_state'] ?? '', $activity->fields))
            )) : [],
            'watch_points'      => array_values(array_intersect_key(
                self::getWatchPointLabels(),
                array_flip(Rules::watchPoints($activity->fields))
            )),
            'dpo_name'          => $user('users_id_dpo'),
            'opinion_date'      => (string) Html::convDateTime($fields['date_dpo_opinion'] ?? null),
            'approval_name'     => $user('users_id_approval'),
            'approval_date'     => (string) Html::convDateTime($fields['date_approval'] ?? null),
            'last_review'       => (string) Html::convDate($activity->fields['last_review_date'] ?? null),
            'versions'          => $versions,
            'edpb_url'          => Rules::EDPB_SOURCE,
            'cnil_url'          => Rules::CNIL_SOURCE,
        ];
    }

    /**
     * Rapport : version figée à l'approbation ($version > 0), ou aperçu du brouillon.
     *
     * @param array<string, mixed> $fields
     */
    public static function renderReport(ProcessingActivity $activity, array $fields, int $version = 0): string
    {
        $entity = new Entity();
        $labels = self::getTrackedLabels();
        $record = [];
        foreach (Rules::TRACKED_FIELDS as $field) {
            $value = $activity->fields[$field] ?? '';
            $record[$labels[$field]] = match ($field) {
                'data_subjects', 'data_categories', 'sensitive_data'
                    => implode(', ', ProcessingActivity::listLabels($field, $value)),
                'transfers_outside_eu' => (int) $value === 1 ? __('Yes') : __('No'),
                default                => (string) $value,
            };
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/legitimate_interest_report.html.twig', [
            'report_title'       => sprintf(
                __('%1$s: %2$s'),
                self::getTypeName(1),
                (string) $activity->fields['name']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'version'            => $version,
            'entity_name'        => $entity->getFromDB((int) $activity->fields['entities_id'])
                ? (string) $entity->fields['completename'] : '',
            'record'             => $record,
        ] + self::viewData($activity, $fields));
    }

    public static function getReportURL(int $activityId): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/legitimateinterest.report.php?id=' . $activityId;
    }
}
