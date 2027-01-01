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
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\LegitimateInterestBase;
use GlpiPlugin\Grcmanager\Install\LegitimateInterestTables as Tables;
use GlpiPlugin\Grcmanager\Services\Privacy\LegitimateInterestRules as Rules;
use GlpiPlugin\Grcmanager\Traits\FrozenApprovalTrait;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use GlpiPlugin\Grcmanager\Traits\ProcessingActivityChildTrait;
use Html;

/**
 * Issue #1898 : analyse d'intérêt légitime (RGPD, article 6.1.f), une par fiche du registre des
 * traitements, dont elle reprend les droits et l'entité. Onglet de la fiche, affiché seulement si la base
 * légale est l'intérêt légitime ou si une analyse existe déjà. L'approbation fige l'analyse : un PDF est
 * gardé avec son empreinte SHA-256 ; la rouvrir retire l'approbation, les versions approuvées restent.
 * La conclusion est toujours choisie par la personne, et la fiche du traitement n'est jamais modifiée.
 */
class LegitimateInterest extends LegitimateInterestBase
{
    // Issue #1889 : approbation figée, partagée avec l'évaluation d'impact d'un système d'IA.
    use FrozenApprovalTrait;
    use GdprScopedTrait;
    use ProcessingActivityChildTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    public const ACTIVITY_FK = 'plugin_grcmanager_processingactivities_id';

    public const VERSION_FK = 'plugin_grcmanager_legitimateinterests_id';

    public const CONTROL_CODE = 'A.5.34';

    public const VERSIONS_TABLE = Tables::VERSIONS;

    /** Empreintes des champs du traitement à l'approbation. */
    public const STATE_FIELD = 'activity_state';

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
     * @param array<int, array<string, mixed>>|null $rows analyses déjà lues (rowsFor())
     * @return list<string>
     */
    public static function gapsOf(array $activity, ?array $rows = null): array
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

        return Rules::gaps($activity, ($rows ?? self::rowsFor([$id]))[$id] ?? null);
    }

    /**
     * Texte de l'export du registre : analyse approuvée seulement. Une analyse absente est un écart de la
     * colonne « Contrôles », qui n'est pas remise à l'autorité dans le PDF.
     *
     * @param array<string, mixed> $activity
     * @param array<int, array<string, mixed>>|null $rows analyses déjà lues (rowsFor())
     */
    public static function registerText(array $activity, ?array $rows = null): string
    {
        $id = (int) ($activity['id'] ?? 0);
        $row = Rules::isConcerned($activity) ? (($rows ?? self::rowsFor([$id]))[$id] ?? null) : null;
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
        if (
            $assessment === null || $usersId <= 0 || $assessment['status'] !== Rules::STATUS_DRAFT
            || trim((string) $assessment['dpo_opinion']) !== ''
        ) {
            return false;
        }
        $namedId = (int) $assessment['users_id_dpo'];

        // Issue #2026 : sans personne nommée, le groupe DPO, une fois le reste de l'analyse rempli.
        return $namedId > 0
            ? $namedId === $usersId
            : IsmsRoles::isMember(IsmsRoles::ROLE_DPO, $usersId) && Rules::missingForApproval($assessment) === [];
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
        if (!$this->isEditable()) {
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
        $input = self::withoutWorkflowFields($input);
        unset($input['date_dpo_opinion']);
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

    public function post_purgeItem()
    {
        parent::post_purgeItem();
        $this->purgeVersions();
    }

    /** Refus s'il manque un élément, ou si le traitement ne demande plus d'analyse. */
    private function approvalBlocker(CommonDBTM $parent): string
    {
        if (!Rules::isConcerned($parent->fields)) {
            return __('This processing activity does not need this assessment any more.', 'grcmanager');
        }
        $missing = Rules::missingForApproval($this->fields);

        return $missing === [] ? '' : sprintf(
            __('This assessment cannot be approved yet, missing: %s', 'grcmanager'),
            implode(', ', array_intersect_key(self::getMissingLabels(), array_flip($missing)))
        );
    }

    /** @return array<string, string> */
    private function parentState(CommonDBTM $parent): array
    {
        return Rules::activityState($parent->fields);
    }

    /** @return array{file: string, name: string} */
    private function frozenDocument(CommonDBTM $parent, int $version): array
    {
        return [
            'file' => sprintf('interet-legitime-%d-v%d', $parent->getID(), $version),
            'name' => sprintf(
                __('Legitimate interest assessment of processing activity %1$d, version %2$d', 'grcmanager'),
                $parent->getID(),
                $version
            ),
        ];
    }

    /** @return array{approved: string, reopened: string} */
    private static function workflowMessages(): array
    {
        return [
            'approved' => __('Legitimate interest assessment approved', 'grcmanager'),
            'reopened' => __('Legitimate interest assessment reopened, approval withdrawn', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Versions et rapport.

    /** PDF figé d'une version de l'analyse de cette fiche, null s'il est absent ou modifié. */
    public static function frozenPdf(int $activityId, int $version): ?string
    {
        return self::forActivity($activityId)?->frozenVersion($version);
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
        $dpo = (int) ($fields['users_id_dpo'] ?? 0);
        $approved = ($fields['status'] ?? '') === Rules::STATUS_APPROVED;

        return [
            'activity'          => $activity,
            'assessment'        => $fields,
            'is_concerned'      => Rules::isConcerned($activity->fields),
            'is_processor'      => ($activity->fields['role'] ?? '') === 'processor',
            'can_edit'          => ProcessingActivity::canUpdate() && $activity->can($activity->getID(), UPDATE),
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
            'dpo_name'          => $dpo > 0 ? (string) getUserName($dpo) : '',
            'opinion_date'      => (string) Html::convDateTime($fields['date_dpo_opinion'] ?? null),
            'last_review'       => (string) Html::convDate($activity->fields['last_review_date'] ?? null),
            'edpb_url'          => Rules::EDPB_SOURCE,
            'cnil_url'          => Rules::CNIL_SOURCE,
        ] + self::approvalView($fields, self::getReportURL($activityId));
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

    /** @param array<string, mixed> $fields */
    private static function reportHtml(CommonDBTM $parent, array $fields, int $version): string
    {
        return $parent instanceof ProcessingActivity ? self::renderReport($parent, $fields, $version) : '';
    }

    public static function getReportURL(int $activityId): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/legitimateinterest.report.php?id=' . $activityId;
    }
}
