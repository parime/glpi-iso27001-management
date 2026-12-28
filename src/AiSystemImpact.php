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
use GlpiPlugin\Grcmanager\Compat\Base\AiSystemImpactBase;
use GlpiPlugin\Grcmanager\Install\AiSystemImpactTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiImpactRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Approval\AssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Privacy\DpiaRules;
use GlpiPlugin\Grcmanager\Traits\FrozenApprovalTrait;
use GlpiPlugin\Grcmanager\Traits\ParentItemTrait;
use Html;

/**
 * Issue #1889 : évaluation d'impact d'un système d'IA, une par système et par type (analyse d'impact sur les
 * droits fondamentaux de l'article 27 de l'AI Act, évaluation d'impact d'ISO/IEC 42001, voir AiImpactRules).
 * Onglets de la fiche du registre, dont elle reprend les droits et l'entité ; un onglet par référentiel
 * activé. L'approbation fige l'évaluation (FrozenApprovalTrait).
 *
 * L'AIPD du traitement lié peut répondre à certaines questions : son contenu n'est montré qu'avec le droit
 * du registre des traitements, et n'est jamais recopié dans l'évaluation ni dans le PDF, lus sans ce droit.
 * La notification à l'autorité est une date notée à la main : le plugin n'envoie rien.
 */
class AiSystemImpact extends AiSystemImpactBase
{
    use FrozenApprovalTrait;
    use ParentItemTrait;

    public const RIGHTNAME = AiSystem::RIGHTNAME;

    public const SYSTEM_FK = 'plugin_grcmanager_aisystems_id';

    public const VERSION_FK = 'plugin_grcmanager_aisystemimpacts_id';

    public const VERSIONS_TABLE = Tables::VERSIONS;

    /** Empreintes des champs de la fiche à l'approbation. */
    public const STATE_FIELD = 'system_state';

    public const CONTROL_CODE = 'A.5.34';

    public static function getTable($classname = null)
    {
        return Tables::ASSESSMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('AI system impact assessment', 'AI system impact assessments', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-users-group';
    }

    public static function canView(): bool
    {
        return AiSystem::canView();
    }

    /** Les évaluations se lisent depuis le registre des systèmes d'IA (liens de la page des référentiels). */
    public static function getSearchURL($full = true)
    {
        return AiSystem::getSearchURL($full);
    }

    private static function newParent(): CommonDBTM
    {
        return new AiSystem();
    }

    private static function parentKey(): string
    {
        return self::SYSTEM_FK;
    }

    // ------------------------------------------------------------------ Libellés.

    public static function kindLabel(string $kind): string
    {
        return $kind === Rules::KIND_ISO
            ? __('AI impact (ISO 42001)', 'grcmanager')
            : __('Fundamental rights (AI Act)', 'grcmanager');
    }

    /** @return array<string, string> */
    public static function getGrounds(): array
    {
        return [
            'public_body'               => __('We are a body governed by public law', 'grcmanager'),
            'public_service'            => __('We are a private entity providing public services', 'grcmanager'),
            'credit'                    => __('Creditworthiness or credit score of people', 'grcmanager'),
            'insurance'                 => __('Life or health insurance: risk assessment and pricing', 'grcmanager'),
            'voluntary'                 => __('Not required, done voluntarily', 'grcmanager'),
            Rules::GROUND_NOT_CONCERNED => __('Not concerned by article 27', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function getFundamentalRights(): array
    {
        return [
            'dignity'            => __('Human dignity', 'grcmanager'),
            'privacy'            => __('Private life and personal data', 'grcmanager'),
            'expression'         => __('Freedom of expression and information', 'grcmanager'),
            'non_discrimination' => __('Equality and non-discrimination', 'grcmanager'),
            'children'           => __('Rights of the child', 'grcmanager'),
            'disability'         => __('Inclusion of people with disabilities', 'grcmanager'),
            'work'               => __('Fair working conditions', 'grcmanager'),
            'social'             => __('Health and social protection', 'grcmanager'),
            'administration'     => __('Good administration', 'grcmanager'),
            'remedy'             => __('Effective remedy and rights of defence', 'grcmanager'),
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function getConclusions(): array
    {
        return [
            'acceptable'                     => [
                'label' => __('The system can be used', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            'conditions'                     => [
                'label' => __('The system can be used under conditions', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-shield-check',
            ],
            Rules::CONCLUSION_NOT_ACCEPTABLE => [
                'label' => __('The system must not be used as it is', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
        ];
    }

    /** Conclusion d'une version approuvée : sans conclusion, c'est un « pas concerné par l'article 27 ». */
    public static function conclusionLabel(mixed $conclusion): string
    {
        return self::getConclusions()[Rules::choice($conclusion, Rules::CONCLUSIONS)]['label']
            ?? self::getGrounds()[Rules::GROUND_NOT_CONCERNED];
    }

    /** @return array<string, string> */
    public static function getGapLabels(): array
    {
        return [
            Rules::GAP_FRIA_MISSING   => __('No approved fundamental rights impact assessment', 'grcmanager'),
            Rules::GAP_ISO_MISSING    => __('No approved ISO/IEC 42001 impact assessment', 'grcmanager'),
            Rules::GAP_NOT_ACCEPTABLE => __('The impact assessment concludes against the use', 'grcmanager'),
            Rules::GAP_OUTDATED       => __('AI system changed since its impact assessment', 'grcmanager'),
        ];
    }

    /**
     * Étapes et questions guidées du type, rédigées pour le plugin.
     *
     * @return array<string, array{title: string, icon: string, help: string,
     *     questions: array<string, array{label: string, hint: string}>}>
     */
    public static function getSteps(string $kind): array
    {
        $steps = [
            'use'      => [
                'title'     => __('Use', 'grcmanager'),
                'icon'      => 'ti-target-arrow',
                'help'      => __('Describe your own use, not the brochure of the provider.', 'grcmanager'),
                'questions' => [
                    'process' => [
                        'label' => __('In which process is the system used, and what does it produce?', 'grcmanager'),
                        'hint'  => __(
                            'Example: housing applications; the system suggests an order, an officer decides.',
                            'grcmanager'
                        ),
                    ],
                    'period'  => [
                        'label' => __('Over what period and how often is it used?', 'grcmanager'),
                        'hint'  => __(
                            'Example: from March, every working day, about 200 files a month.',
                            'grcmanager'
                        ),
                    ],
                ],
            ],
            'people'   => [
                'title'     => __('People affected', 'grcmanager'),
                'icon'      => 'ti-users',
                'help'      => __(
                    'Think of the people the results are about, even if they never use the system.',
                    'grcmanager'
                ),
                'questions' => [
                    'groups' => [
                        'label' => __('Which categories of people or groups can be affected?', 'grcmanager'),
                        'hint'  => __(
                            'Include vulnerable people: minors, older people, people with disabilities, employees...',
                            'grcmanager'
                        ),
                    ],
                    'harms'  => [
                        'label' => __('For each category, what harm could the system cause?', 'grcmanager'),
                        'hint'  => __(
                            'One line per category. Example: applicants with a foreign diploma, ranked lower '
                                . 'without reason. Use the information given by the provider.',
                            'grcmanager'
                        ),
                    ],
                ],
            ],
            'society'  => [
                'title'     => __('Society and misuse', 'grcmanager'),
                'icon'      => 'ti-world',
                'help'      => __('Look beyond each person, and beyond the intended use.', 'grcmanager'),
                'questions' => [
                    'society' => [
                        'label' => __('What effects, good or bad, could it have on society?', 'grcmanager'),
                        'hint'  => __(
                            'Employment, access to services, quality of information, environment...',
                            'grcmanager'
                        ),
                    ],
                    'misuse'  => [
                        'label' => __('What could an error or a misuse lead to?', 'grcmanager'),
                        'hint'  => __(
                            'Wrong results, use for another purpose, results followed without checking them.',
                            'grcmanager'
                        ),
                    ],
                ],
            ],
            'measures' => [
                'title'     => __('Measures', 'grcmanager'),
                'icon'      => 'ti-shield-check',
                'help'      => __('What is in place, or will be before the first use.', 'grcmanager'),
                'questions' => [
                    'oversight'  => [
                        'label' => __('Who oversees the system, and how can they stop or overrule it?', 'grcmanager'),
                        'hint'  => __(
                            'Follow the instructions for use of the provider, and say how these people are trained.',
                            'grcmanager'
                        ),
                    ],
                    'response'   => [
                        'label' => __('What do you do if one of these harms happens?', 'grcmanager'),
                        'hint'  => __(
                            'Example: stop the system, review the decisions, inform the people and the provider.',
                            'grcmanager'
                        ),
                    ],
                    'governance' => [
                        'label' => __('Who is responsible internally, and how can people complain?', 'grcmanager'),
                        'hint'  => __('Give a role, a contact and a response time.', 'grcmanager'),
                    ],
                ],
            ],
        ];

        return array_intersect_key($steps, Rules::steps($kind));
    }

    /** @return array<string, string> */
    private static function getMissingLabels(): array
    {
        return [
            'ground'            => __('Situation under article 27', 'grcmanager'),
            'ground_detail'     => __('Reasons for this choice', 'grcmanager'),
            'use'               => __('Use', 'grcmanager'),
            'people'            => __('People affected', 'grcmanager'),
            'society'           => __('Society and misuse', 'grcmanager'),
            'measures'          => __('Measures', 'grcmanager'),
            // Même texte sans AIPD approuvée et sans droit de la lire : rien n'est dit de son état.
            'dpia'              => __('an approved DPIA that you can read', 'grcmanager'),
            'conclusion'        => __('Conclusion', 'grcmanager'),
            'conclusion_detail' => __('Reasons for the conclusion', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function getTrackedLabels(): array
    {
        return [
            'org_role'         => __('Role of the organisation', 'grcmanager'),
            'risk_category'    => __('Risk category', 'grcmanager'),
            'purpose'          => __('Purpose', 'grcmanager'),
            'user_services'    => __('User services', 'grcmanager'),
            'data_description' => __('Data used', 'grcmanager'),
            'human_oversight'  => __('Human oversight', 'grcmanager'),
        ];
    }

    private static function articleHintText(string $hint): string
    {
        return match ($hint) {
            Rules::HINT_LIKELY       => __(
                'This sheet says deployer and high risk: article 27 may apply to you. Check your situation below.',
                'grcmanager'
            ),
            Rules::HINT_UNCLASSIFIED => __(
                'Set the risk category on the sheet first: article 27 only concerns high-risk systems.',
                'grcmanager'
            ),
            default                  => __(
                'With the role and the category of this sheet, article 27 does not seem to apply. You can still do '
                    . 'this assessment voluntarily.',
                'grcmanager'
            ),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /** @return list<string> types dont le référentiel est activé */
    public static function enabledKinds(): array
    {
        return array_keys(array_filter([
            Rules::KIND_FRIA => FrameworkConfig::isEnabled(FrameworkSelection::AI_ACT),
            Rules::KIND_ISO  => FrameworkConfig::isEnabled(FrameworkSelection::ISO42001),
        ]));
    }

    public static function forSystem(int $systemId, string $kind): ?self
    {
        $item = new self();

        return $item->getFromDBByCrit([self::SYSTEM_FK => $systemId, 'kind' => $kind]) ? $item : null;
    }

    /**
     * Évaluations de plusieurs systèmes, lues en une requête. L'appelant ne passe que des fiches lisibles.
     *
     * @param list<int> $systemIds
     * @return array<int, array<string, array<string, mixed>>> système => type => ligne
     */
    public static function rowsFor(array $systemIds): array
    {
        global $DB;

        $rows = [];
        if ($systemIds !== []) {
            $criteria = ['FROM' => self::getTable(), 'WHERE' => [self::SYSTEM_FK => $systemIds]];
            foreach ($DB->request($criteria) as $row) {
                $rows[(int) $row[self::SYSTEM_FK]][(string) $row['kind']] = $row;
            }
        }

        return $rows;
    }

    /**
     * Écarts d'un système, en texte, pour l'encadré de sa fiche.
     *
     * @param array<string, mixed> $system
     * @return list<string>
     */
    public static function gapTexts(array $system): array
    {
        $id = (int) ($system['id'] ?? 0);
        $gaps = Rules::gaps($system, self::rowsFor([$id])[$id] ?? [], self::enabledKinds());

        return array_values(array_intersect_key(self::getGapLabels(), array_flip($gaps)));
    }

    /**
     * Systèmes lisibles, hors refusés, avec leurs écarts.
     *
     * @return list<array{system: array<string, mixed>, gaps: list<string>, expected: bool}>
     */
    public static function followUp(): array
    {
        $systems = AiSystem::systems(['NOT' => ['status' => AiSystemRules::STATUS_REFUSED]]);
        $assessments = self::rowsFor(array_map(static fn (array $row): int => (int) $row['id'], $systems));
        $kinds = self::enabledKinds();

        return array_map(static function (array $system) use ($assessments, $kinds): array {
            $rows = $assessments[(int) $system['id']] ?? [];

            return [
                'system'   => $system,
                'gaps'     => Rules::gaps($system, $rows, $kinds),
                'expected' => Rules::expectedKinds($system, $kinds) !== []
                    || in_array(AssessmentRules::STATUS_APPROVED, array_column($rows, 'status'), true),
            ];
        }, $systems);
    }

    /**
     * Cadre de preuve de la mesure A.5.34 : null pour une autre mesure ou sans le droit du registre.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL_CODE || !self::canView()) {
            return null;
        }
        $rows = array_filter(self::followUp(), static fn (array $row): bool => $row['expected']);
        $issues = count(array_filter($rows, static fn (array $row): bool => $row['gaps'] !== []));

        return [
            'total'  => count($rows),
            'valid'  => count($rows) - $issues,
            'issues' => $issues,
            'date'   => (string) Html::convDateTime(date('Y-m-d H:i:s')),
            'url'    => self::getSearchURL(),
        ];
    }

    /**
     * Rappel ajouté au ticket de revue périodique d'un système dont une évaluation existe.
     *
     * @return list<string>
     */
    public static function reviewReminder(int $systemId): array
    {
        return self::rowsFor([$systemId]) === [] ? [] : [
            __('Check too that its impact assessment is still right, and approve it again if needed.', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Onglets.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof AiSystem || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $tabs = [];
        $rows = self::rowsFor([(int) $item->getID()])[(int) $item->getID()] ?? [];
        foreach (self::enabledKinds() as $kind) {
            $tabs[Rules::TABS[$kind]] = self::createTabEntry(
                self::kindLabel($kind),
                isset($rows[$kind]) ? 1 : 0,
                $item::class,
                self::getIcon()
            );
        }

        return $tabs === [] ? '' : $tabs;
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $kind = array_search((int) $tabnum, Rules::TABS, true);
        if (
            !$item instanceof AiSystem || !self::canView()
            || $kind === false || !in_array($kind, self::enabledKinds(), true)
            || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        if ($kind === Rules::KIND_ISO) {
            PageHelp::show('aisystemimpactiso');
        } else {
            PageHelp::show('aisystemimpactfria');
        }
        $fields = self::forSystem((int) $item->getID(), $kind)->fields ?? [];
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/ai_system_impact.html.twig',
            ['dpia' => self::dpiaView($item, $fields)] + self::viewData($item, $kind, $fields)
        );

        return true;
    }

    /**
     * AIPD du traitement lié à la fiche, null sans traitement lié ou sans le droit de le lire.
     *
     * @return array{activity: ProcessingActivity, dpia: ?Dpia}|null
     */
    private static function linkedDpia(AiSystem $system): ?array
    {
        $activityId = (int) ($system->fields[Dpia::ACTIVITY_FK] ?? 0);
        $activity = new ProcessingActivity();
        if ($activityId <= 0 || !ProcessingActivity::canView() || !$activity->can($activityId, READ)) {
            return null;
        }

        return ['activity' => $activity, 'dpia' => Dpia::forActivity($activityId)];
    }

    private static function isDpiaUsable(AiSystem $system): bool
    {
        return (self::linkedDpia($system)['dpia']->fields['status'] ?? '') === DpiaRules::STATUS_APPROVED;
    }

    /**
     * Ce que dit l'AIPD, pour la personne qui a le droit de la lire : jamais enregistré dans l'évaluation.
     *
     * @param array<string, mixed> $fields évaluation
     * @return array<string, mixed>|null
     */
    private static function dpiaView(AiSystem $system, array $fields): ?array
    {
        $linked = self::linkedDpia($system);
        if ($linked === null) {
            return null;
        }
        $activity = $linked['activity'];
        $dpia = $linked['dpia']->fields ?? [];
        $levels = Dpia::getLevelLabels();
        $risks = [];
        foreach ($dpia === [] ? [] : DpiaRules::normalizeRisks($dpia['risk_assessment']) as $key => $risk) {
            $risks[] = [
                'label' => Dpia::getRiskLabels()[$key],
                'level' => $levels[DpiaRules::level($risk['residual_severity'], $risk['residual_likelihood'])],
            ];
        }
        $approvedOn = (string) ($dpia['date_approval'] ?? '');

        return [
            'name'        => (string) $activity->fields['name'],
            'url'         => TabLink::forItem(ProcessingActivity::class, (int) $activity->getID(), Dpia::class),
            'exists'      => $dpia !== [],
            'is_approved' => ($dpia['status'] ?? '') === DpiaRules::STATUS_APPROVED,
            // AIPD rouverte, ou approuvée de nouveau, après l'approbation de l'évaluation qui y renvoie.
            'is_newer'    => ($fields['status'] ?? '') === AssessmentRules::STATUS_APPROVED
                && Rules::choices($fields['dpia_answers'] ?? '', Rules::DPIA_QUESTIONS) !== []
                && ($approvedOn === '' || $approvedOn > (string) $fields['date_approval']),
            'description' => (string) ($dpia['description'] ?? ''),
            'subjects'    => implode(', ', ProcessingActivity::listLabels(
                'data_subjects',
                $activity->fields['data_subjects'] ?? ''
            )),
            'risks'       => $risks,
            'measures'    => (string) ($dpia['measures'] ?? ''),
        ];
    }

    // ------------------------------------------------------------------ Enregistrement et approbation.

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $systemId = (int) ($input[self::SYSTEM_FK] ?? 0);
        $input['kind'] = Rules::sanitizeKind($input['kind'] ?? '');
        if ($systemId <= 0 || self::forSystem($systemId, $input['kind']) !== null) {
            return false;
        }

        return self::normalizeInput($input) + ['status' => AssessmentRules::STATUS_DRAFT];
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
        unset($input[self::SYSTEM_FK], $input['kind']);

        return $this->isEditable() ? self::normalizeInput($input) : false;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalizeInput(array $input): array
    {
        $input = self::withoutWorkflowFields($input);
        $clean = [
            'answers'      => static fn (mixed $v): string => self::json(Rules::answers($v)),
            'dpia_answers' => static fn (mixed $v): string => self::json(Rules::choices($v, Rules::DPIA_QUESTIONS)),
            'rights'       => static fn (mixed $v): string => self::json(Rules::choices(
                $v,
                array_keys(Rules::RIGHTS)
            )),
            'ground'       => static fn (mixed $v): string => Rules::choice($v, Rules::GROUNDS),
            'conclusion'   => static fn (mixed $v): string => Rules::choice($v, Rules::CONCLUSIONS),
        ];
        foreach ($clean as $field => $normalize) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $normalize($input[$field]);
            }
        }
        if (($input['ground'] ?? '') === Rules::GROUND_NOT_CONCERNED) {
            $input['conclusion'] = '';
        }

        return $input;
    }

    /** @param array<int|string, string> $value */
    private static function json(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Enregistre le formulaire ; refusé sur une évaluation approuvée, qu'il faut d'abord rouvrir. Droit de
     * modifier la fiche contrôlé par l'appelant.
     *
     * @param array<string, mixed> $post
     */
    public static function saveForm(AiSystem $system, string $kind, array $post): bool
    {
        $input = [];
        foreach (['answers', 'rights'] as $field) {
            $input[$field] = is_array($post[$field] ?? null) ? $post[$field] : [];
        }
        foreach (['ground', 'ground_detail', 'consulted', 'conclusion', 'conclusion_detail'] as $field) {
            $input[$field] = is_string($post[$field] ?? null) ? $post[$field] : '';
        }
        $assessment = self::forSystem((int) $system->getID(), $kind);
        // Renvois à l'AIPD : ajoutés seulement par une personne qui la lit ; les autres peuvent les retirer.
        $dpiaAnswers = Rules::choices($post['dpia_answers'] ?? [], Rules::DPIA_QUESTIONS);
        $input['dpia_answers'] = (self::linkedDpia($system)['dpia'] ?? null) !== null
            ? $dpiaAnswers
            : array_intersect($dpiaAnswers, Rules::choices(
                $assessment->fields['dpia_answers'] ?? '',
                Rules::DPIA_QUESTIONS
            ));
        if ($assessment === null) {
            return (bool) (new self())->add(
                $input + [self::SYSTEM_FK => (int) $system->getID(), 'kind' => $kind]
            );
        }

        return $assessment->update($input + ['id' => (int) $assessment->getID()]);
    }

    public function post_purgeItem()
    {
        parent::post_purgeItem();
        $this->purgeVersions();
    }

    /** Refus s'il manque un élément. */
    private function approvalBlocker(CommonDBTM $parent): string
    {
        $missing = Rules::missingForApproval(
            $this->fields,
            $parent instanceof AiSystem && self::isDpiaUsable($parent)
        );

        return $missing === [] ? '' : sprintf(
            __('This assessment cannot be approved yet, missing: %s', 'grcmanager'),
            implode(', ', array_intersect_key(self::getMissingLabels(), array_flip($missing)))
        );
    }

    /** @return array<string, string> */
    private function parentState(CommonDBTM $parent): array
    {
        return Rules::systemState($parent->fields);
    }

    /** @return array{file: string, name: string} */
    private function frozenDocument(CommonDBTM $parent, int $version): array
    {
        $kind = (string) $this->fields['kind'];

        return [
            'file' => sprintf('impact-ia-%s-%d-v%d', $kind, $parent->getID(), $version),
            'name' => sprintf(
                __('Impact assessment of AI system %1$d, version %2$d: %3$s', 'grcmanager'),
                $parent->getID(),
                $version,
                self::kindLabel($kind)
            ),
        ];
    }

    /** @return array{approved: string, reopened: string} */
    private static function workflowMessages(): array
    {
        return [
            'approved' => __('AI system impact assessment approved', 'grcmanager'),
            'reopened' => __('AI system impact assessment reopened, approval withdrawn', 'grcmanager'),
        ];
    }

    /**
     * Note la date à laquelle la dernière version approuvée a été notifiée à l'autorité de surveillance du
     * marché ; une date vide l'efface. Rien n'est envoyé.
     */
    public function recordNotification(mixed $date, mixed $note): bool
    {
        global $DB;

        $version = self::versionRows((int) $this->getID())[0] ?? null;
        if ($version === null || !Rules::isNotifiable($this->fields)) {
            return false;
        }
        $value = Rules::notificationDate($date, date('Y-m-d'));
        if ($value === null && AssessmentRules::text($date) !== '') {
            return self::refuseApproval(__('Give a valid date, not in the future.', 'grcmanager'));
        }
        $done = $DB->update(Tables::VERSIONS, [
            'date_notification' => $value,
            'notification_note' => $value === null ? '' : mb_substr(AssessmentRules::text($note), 0, 255),
        ], ['id' => (int) $version['id']]);
        if (!$done) {
            return false;
        }
        $this->logOnParent($value === null
            ? __('Notification date of the impact assessment removed', 'grcmanager')
            : sprintf(
                __('Impact assessment, version %1$d: notification recorded on %2$s', 'grcmanager'),
                (int) $version['version'],
                (string) Html::convDate($value)
            ));

        return true;
    }

    /** Système d'IA supprimé définitivement (Hooks::ITEM_PURGE) : évaluations, versions et PDF. */
    public static function forgetSystem(int $systemId): void
    {
        (new self())->deleteByCriteria([self::SYSTEM_FK => $systemId]);
    }

    // ------------------------------------------------------------------ Affichage et rapport.

    /**
     * Données communes à l'onglet et au rapport.
     *
     * @param array<string, mixed> $fields ligne de l'évaluation, vide si elle n'existe pas encore
     * @return array<string, mixed>
     */
    public static function viewData(AiSystem $system, string $kind, array $fields): array
    {
        $systemId = (int) $system->getID();
        $approved = ($fields['status'] ?? '') === AssessmentRules::STATUS_APPROVED;
        $notConcerned = Rules::isNotConcerned($fields);
        $answers = Rules::answers($fields['answers'] ?? '');
        $proposed = false;
        if ($fields === []) {
            $other = array_diff_key(self::rowsFor([$systemId])[$systemId] ?? [], [$kind => true]);
            $answers = Rules::proposedAnswers($system->fields, reset($other) ?: null);
            $proposed = array_filter($answers) !== [];
        }
        $latest = self::versionRows((int) ($fields['id'] ?? 0))[0] ?? [];

        return [
            'system'          => $system,
            'kind'            => $kind,
            'is_fria'         => $kind === Rules::KIND_FRIA,
            'assessment'      => $fields,
            'can_edit'        => (bool) $system->can($systemId, UPDATE),
            'article_hint'    => self::articleHintText(Rules::articleHint($system->fields)),
            'applies_on'      => (string) Html::convDate(AiActCatalogDefaults::ARTICLES['27']['applies']),
            'source_url'      => AiSystem::eurLexUrl() . '#art_27',
            'grounds'         => self::getGrounds(),
            'ground'          => Rules::choice($fields['ground'] ?? '', Rules::GROUNDS),
            'not_concerned'   => $notConcerned,
            'steps'           => self::getSteps($kind),
            'points'          => $kind === Rules::KIND_FRIA ? Rules::POINTS : [],
            'answers'         => $answers,
            'is_proposed'     => $proposed,
            'rights'          => self::getFundamentalRights(),
            'rights_articles' => Rules::RIGHTS,
            'selected_rights' => Rules::choices($fields['rights'] ?? '', array_keys(Rules::RIGHTS)),
            'dpia_questions'  => Rules::DPIA_QUESTIONS,
            'dpia_answers'    => Rules::choices($fields['dpia_answers'] ?? '', Rules::DPIA_QUESTIONS),
            'conclusions'     => self::getConclusions(),
            'conclusion'      => $notConcerned ? '' : Rules::choice($fields['conclusion'] ?? '', Rules::CONCLUSIONS),
            'missing'         => $approved || $fields === [] ? [] : array_values(array_intersect_key(
                self::getMissingLabels(),
                array_flip(Rules::missingForApproval($fields, self::isDpiaUsable($system)))
            )),
            'changed'         => $approved ? array_values(array_intersect_key(
                self::getTrackedLabels(),
                array_flip(Rules::changedFields($fields['system_state'] ?? '', $system->fields))
            )) : [],
            'last_review'     => (string) Html::convDate($system->fields['last_review_date'] ?? null),
            'is_notifiable'   => Rules::isNotifiable($fields),
            'notified_on'     => (string) ($latest['date_notification'] ?? ''),
            'notified_label'  => (string) Html::convDate($latest['date_notification'] ?? null),
            'notified_note'   => (string) ($latest['notification_note'] ?? ''),
            'today'           => date('Y-m-d'),
        ] + self::approvalView($fields, self::getReportURL($systemId, $kind));
    }

    /**
     * Rapport : version figée à l'approbation ($version > 0), ou aperçu du brouillon. Sans rien de l'AIPD,
     * que ses lecteurs n'ont pas tous le droit de lire.
     *
     * @param array<string, mixed> $fields
     */
    public static function renderReport(AiSystem $system, array $fields, int $version = 0): string
    {
        $entity = new Entity();
        $kind = Rules::sanitizeKind($fields['kind'] ?? '');
        $record = [];
        foreach (self::getTrackedLabels() as $field => $label) {
            $value = (string) ($system->fields[$field] ?? '');
            $record[$label] = match ($field) {
                'org_role'      => AiSystem::roleLabels()[AiSystemRules::sanitizeRole($value)],
                'risk_category' => AiSystem::categoryLabels()[AiSystemRules::sanitizeCategory($value)],
                default         => $value,
            };
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/ai_system_impact_report.html.twig', [
            'report_title'       => sprintf(
                __('%1$s: %2$s'),
                self::kindLabel($kind),
                (string) $system->fields['name']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'version'            => $version,
            'entity_name'        => $entity->getFromDB((int) $system->fields['entities_id'])
                ? (string) $entity->fields['completename'] : '',
            'record'             => $record,
        ] + self::viewData($system, $kind, $fields));
    }

    /** @param array<string, mixed> $fields */
    private static function reportHtml(CommonDBTM $parent, array $fields, int $version): string
    {
        return $parent instanceof AiSystem ? self::renderReport($parent, $fields, $version) : '';
    }

    public static function getReportURL(int $systemId, string $kind): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/aisystemimpact.report.php?'
            . http_build_query(['id' => $systemId, 'kind' => $kind]);
    }
}
