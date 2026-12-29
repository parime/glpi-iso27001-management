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

use Appliance;
use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ProjectSecurityTables as Tables;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as Rules;
use Log;
use Project;
use ProjectTask;
use Session;
use Supplier;

/**
 * Issue #1868 : sécurité dans les projets GLPI (mesure A.5.8), en onglet « Sécurité » de la fiche
 * Projet : questionnaire de qualification, niveau de sécurité, exigences (tâches de projet), éléments
 * liés (application, fournisseur, AIPD), risques du projet et visas du RSSI à chaque jalon.
 *
 * Droits (vérifiés dans l'onglet et dans front/projectsecurity.form.php) :
 * - toujours : projet lisible par la personne (droit natif et entité) et lecture de la rubrique
 *   « Sécurité du parc » (SectionRights::ASSET), comme la validation des mises en production (#777) ;
 * - qualification et éléments liés : créer ou modifier de cette rubrique ;
 * - tâches, risques et AIPD : en plus, le droit natif de créer l'objet, seulement sur demande ;
 * - visa : membre du groupe RSSI (IsmsRoles), ou suppléant en cours d'un membre absent (#618) quand ce
 *   type de décision est délégable. Auteur et date viennent de la session, jamais du formulaire.
 *
 * Aucune table n'est exposée par une classe CommonDBTM : ni l'API de GLPI ni une action massive ne
 * peuvent écrire un visa. Le lien entre risque et projet est celui du plan de traitement (#1200).
 */
class ProjectSecurity extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    private const LOCK = 'grcmanager_project_security_';

    /** Éléments liés : champ => [type, question qui le rend utile]. */
    public const LINKS = [
        'appliances_id' => [Appliance::class, Rules::QUESTION_ONLINE_SERVICE],
        'suppliers_id'  => [Supplier::class, Rules::QUESTION_NEW_SUPPLIER],
        self::ACTIVITY  => [ProcessingActivity::class, Rules::QUESTION_PERSONAL_DATA],
    ];

    public const ACTIVITY = 'plugin_grcmanager_processingactivities_id';

    public const TASK_TODO = 'todo';
    public const TASK_OPEN = 'open';
    public const TASK_DONE = 'done';

    public static function getTypeName($nb = 0)
    {
        return __('Security', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-lock';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/projectsecurity.form.php';
    }

    public static function tabURL(int $projectsId): string
    {
        return TabLink::forItem(Project::class, $projectsId, self::class);
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Project::canView();
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, array{label: string, help: string, class: string, icon: string}> */
    public static function levelInfos(): array
    {
        return [
            Rules::LEVEL_NONE  => [
                'label' => __('No specific security', 'grcmanager'),
                'help'  => __('No requirement and no sign-off: the usual rules are enough.', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-circle-dashed',
            ],
            Rules::LEVEL_LIGHT => [
                'label' => __('Light security', 'grcmanager'),
                'help'  => __('A few requirements, with a sign-off at framing and before go-live.', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
                'icon'  => 'ti-shield',
            ],
            Rules::LEVEL_FULL  => [
                'label' => __('Full security', 'grcmanager'),
                'help'  => __(
                    'All requirements, with a sign-off at framing, at design and before go-live.',
                    'grcmanager'
                ),
                'class' => 'bg-orange-subtle text-orange-emphasis',
                'icon'  => 'ti-shield-check',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function gateLabels(): array
    {
        return [
            Rules::GATE_FRAMING => __('Framing', 'grcmanager'),
            Rules::GATE_DESIGN  => __('Design', 'grcmanager'),
            Rules::GATE_GO_LIVE => __('Before go-live', 'grcmanager'),
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function decisionInfos(): array
    {
        return [
            Rules::DECISION_APPROVED => [
                'label' => __('Signed off', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::DECISION_RESERVED => [
                'label' => __('Signed off with reservations', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-alert-triangle',
            ],
            Rules::DECISION_REJECTED => [
                'label' => __('Sign-off refused', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
            Rules::DECISION_REOPENED => [
                'label' => __('Sign-off reopened', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-arrow-back-up',
            ],
        ];
    }

    /** @return array<string, string> décision => libellé (journal des décisions déléguées) */
    public static function decisionLabels(): array
    {
        return array_map(static fn (array $info): string => $info['label'], self::decisionInfos());
    }

    // ------------------------------------------------------------------ Lecture.

    /** @return array<string, mixed>|null qualification du projet, null s'il n'en a pas */
    public static function getForProject(int $projectsId): ?array
    {
        global $DB;

        if ($projectsId <= 0 || !$DB->tableExists(Tables::QUALIFICATIONS)) {
            return null;
        }
        $row = $DB->request([
            'FROM'  => Tables::QUALIFICATIONS,
            'WHERE' => ['projects_id' => $projectsId],
            'LIMIT' => 1,
        ])->current();

        return is_array($row) && $row['level'] !== null ? $row : null;
    }

    /**
     * Décisions des projets, de la plus ancienne à la plus récente.
     *
     * @param list<int> $projectsIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function decisionRows(array $projectsIds): array
    {
        global $DB;

        $rows = [];
        if ($projectsIds === []) {
            return $rows;
        }
        foreach (
            $DB->request([
                'FROM'  => Tables::DECISIONS,
                'WHERE' => ['projects_id' => $projectsIds],
                'ORDER' => 'id ASC',
            ]) as $row
        ) {
            $rows[(int) $row['projects_id']][] = $row;
        }

        return $rows;
    }

    /**
     * Dernière décision de chaque jalon.
     *
     * @param list<array<string, mixed>> $rows décisions d'un projet, dans l'ordre
     * @return array<string, array<string, mixed>>
     */
    public static function latest(array $rows): array
    {
        $latest = [];
        foreach ($rows as $row) {
            $latest[(string) $row['gate']] = $row;
        }

        return $latest;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, string> jalon => dernière décision
     */
    public static function currentDecisions(array $rows): array
    {
        return array_map(static fn (array $row): string => (string) $row['decision'], self::latest($rows));
    }

    /**
     * Tâches créées pour les exigences des projets. Une tâche supprimée, à la corbeille ou déplacée vers
     * un autre projet ne compte plus : l'exigence est de nouveau à planifier.
     *
     * @param list<int> $projectsIds
     * @return array<int, array<string, array{id: int, name: string, percent: int, state: string}>>
     */
    public static function tasks(array $projectsIds): array
    {
        global $DB;

        $tasks = [];
        if ($projectsIds === []) {
            return $tasks;
        }
        foreach (
            $DB->request([
                'SELECT'     => [
                    'link.projects_id AS linked_project', 'link.requirement', 'task.*',
                    'state.is_finished AS state_is_finished',
                ],
                'FROM'       => Tables::TASKS . ' AS link',
                'INNER JOIN' => [
                    'glpi_projecttasks AS task' => ['ON' => ['link' => 'projecttasks_id', 'task' => 'id']],
                ],
                'LEFT JOIN'  => [
                    'glpi_projectstates AS state' => ['ON' => ['task' => 'projectstates_id', 'state' => 'id']],
                ],
                'WHERE'      => ['link.projects_id' => $projectsIds],
            ]) as $row
        ) {
            if ((int) $row['projects_id'] !== (int) $row['linked_project'] || !empty($row['is_deleted'])) {
                continue;
            }
            $done = (int) $row['percent_done'] >= 100 || (int) $row['state_is_finished'] === 1;
            $tasks[(int) $row['linked_project']][(string) $row['requirement']] = [
                'id'      => (int) $row['id'],
                'name'    => (string) $row['name'],
                'percent' => (int) $row['percent_done'],
                'state'   => $done ? self::TASK_DONE : self::TASK_OPEN,
            ];
        }

        return $tasks;
    }

    /**
     * Exigences du projet : clé => jalon.
     *
     * @param array<string, mixed> $qualification
     * @return array<string, string>
     */
    public static function requirementsOf(array $qualification): array
    {
        return Rules::applicable(
            Rules::level($qualification['level']),
            Rules::answers($qualification['answers'] ?? '', Settings::questions()),
            Settings::requirements()
        );
    }

    /**
     * Exigences d'un jalon qui ne sont pas satisfaites (sans tâche, ou tâche non terminée).
     *
     * @param array<string, string> $requirements clé => jalon
     * @param array<string, array{id: int, name: string, percent: int, state: string}> $tasks
     */
    public static function openCount(array $requirements, array $tasks, string $gate): int
    {
        return count(array_filter(
            $requirements,
            static fn (string $due, string $key): bool => $due === $gate
                && ($tasks[$key]['state'] ?? self::TASK_TODO) !== self::TASK_DONE,
            ARRAY_FILTER_USE_BOTH
        ));
    }

    // ------------------------------------------------------------------ Qualification.

    /**
     * Enregistre les réponses et calcule le niveau (l'appelant a vérifié les droits).
     *
     * @param array<string, mixed> $input
     * @return string|null message d'erreur, null si enregistré
     */
    public static function qualify(Project $project, array $input): ?string
    {
        $questions = Settings::questions();
        $answers = Rules::answers($input['answers'] ?? [], $questions);
        if (Rules::unanswered($answers, $questions) !== []) {
            return __('Answer every question to qualify the project.', 'grcmanager');
        }
        $level = Rules::computeLevel($answers, $questions);
        $values = [
            'answers'                => (string) json_encode($answers),
            'level'                  => $level,
            'comment'                => trim((string) ($input['comment'] ?? '')),
            'users_id_qualification' => (int) Session::getLoginUserID(),
            'date_qualification'     => self::now(),
            'date_mod'               => self::now(),
        ];
        // Même verrou que les visas : les réponses ne changent pas pendant qu'un jalon est visé.
        $result = self::locked((int) $project->getID(), static function () use ($project, $values, $level): string {
            $id = (int) $project->getID();
            if (Rules::isFrozen(self::currentDecisions(self::decisionRows([$id])[$id] ?? []))) {
                return __(
                    'A gate is signed off: the CISO must reopen it before the answers can change.',
                    'grcmanager'
                );
            }
            if (!self::store($id, $values)) {
                return __('The qualification could not be saved.', 'grcmanager');
            }
            self::trace($id, sprintf(
                __('Security of the project: qualified, level "%s"', 'grcmanager'),
                self::levelInfos()[$level]['label']
            ));

            return '';
        });

        return $result === '' ? null : $result;
    }

    /** @param array<string, mixed> $values */
    private static function store(int $projectsId, array $values): bool
    {
        global $DB;

        if (countElementsInTable(Tables::QUALIFICATIONS, ['projects_id' => $projectsId]) > 0) {
            return (bool) $DB->update(Tables::QUALIFICATIONS, $values, ['projects_id' => $projectsId]);
        }

        return (bool) $DB->insert(
            Tables::QUALIFICATIONS,
            $values + ['projects_id' => $projectsId, 'date_creation' => self::now()]
        );
    }

    /**
     * Rattache l'application, le fournisseur et la fiche de traitement. Un élément que la personne ne
     * peut pas lire n'est ni ajouté ni remplacé.
     *
     * @param array<string, mixed> $input
     */
    public static function saveLinks(Project $project, array $input): ?string
    {
        $id = (int) $project->getID();
        $row = self::getForProject($id);
        if ($row === null) {
            return self::refusalMessage(Rules::REFUSED_NOT_QUALIFIED);
        }
        $values = [];
        foreach (self::LINKS as $field => [$itemtype]) {
            if (!array_key_exists($field, $input) || !self::linkEditable($itemtype, (int) $row[$field])) {
                continue;
            }
            $new = max(0, (int) $input[$field]);
            if ($new > 0 && !self::readable($itemtype, $new)) {
                return __('Choose an item you can view.', 'grcmanager');
            }
            $values[$field] = $new;
        }
        if ($values !== [] && !self::store($id, $values + ['date_mod' => self::now()])) {
            return __('The linked items could not be saved.', 'grcmanager');
        }

        return null;
    }

    /** @param class-string<CommonDBTM> $itemtype */
    private static function readable(string $itemtype, int $itemsId): bool
    {
        return $itemsId > 0 && (bool) $itemtype::canView() && (bool) (new $itemtype())->can($itemsId, READ);
    }

    /** @param class-string<CommonDBTM> $itemtype */
    private static function exists(string $itemtype, int $itemsId): bool
    {
        return $itemsId > 0 && (bool) (new $itemtype())->getFromDB($itemsId);
    }

    /**
     * Le lien peut-il être choisi par la personne ? Oui si elle lit ce type d'objet, sauf quand l'élément
     * déjà lié lui est caché (elle le remplacerait sans le savoir).
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    private static function linkEditable(string $itemtype, int $current): bool
    {
        return (bool) $itemtype::canView()
            && (!self::exists($itemtype, $current) || self::readable($itemtype, $current));
    }

    // ------------------------------------------------------------------ Actions sur demande.

    /**
     * Crée une tâche de projet pour chaque exigence qui n'en a pas. Relancée, l'action ne crée que ce qui
     * manque.
     *
     * @return int|string nombre de tâches créées, ou message d'erreur
     */
    public static function createTasks(Project $project): int|string
    {
        $qualification = self::getForProject((int) $project->getID());
        if ($qualification === null) {
            return self::refusalMessage(Rules::REFUSED_NOT_QUALIFIED);
        }

        return self::locked((int) $project->getID(), static function () use ($project, $qualification): int|string {
            global $DB;

            $id = (int) $project->getID();
            $existing = self::tasks([$id])[$id] ?? [];
            $labels = Settings::requirementLabels();
            $gates = self::gateLabels();
            $created = 0;
            foreach (self::requirementsOf($qualification) as $key => $gate) {
                if (isset($existing[$key])) {
                    continue;
                }
                $task = new ProjectTask();
                $input = [
                    'projects_id'     => $id,
                    'projecttasks_id' => 0,
                    'entities_id'     => (int) $project->fields['entities_id'],
                    'is_recursive'    => (int) $project->fields['is_recursive'],
                    'name'            => $labels[$key],
                    'content'         => sprintf(
                        __('Security requirement of the project, to satisfy for the gate: %s.', 'grcmanager'),
                        $gates[$gate]
                    ),
                    'percent_done'    => 0,
                ];
                if (!$task->can(-1, CREATE, $input)) {
                    return __('You cannot add tasks to this project.', 'grcmanager');
                }
                $taskId = (int) $task->add($input);
                if ($taskId <= 0) {
                    return __('A task could not be created.', 'grcmanager');
                }
                // L'ancienne ligne peut citer une tâche supprimée depuis.
                $DB->delete(Tables::TASKS, ['projects_id' => $id, 'requirement' => $key]);
                $DB->insert(Tables::TASKS, [
                    'projects_id' => $id, 'requirement' => $key, 'projecttasks_id' => $taskId,
                ]);
                $created++;
            }
            if ($created > 0) {
                self::trace($id, sprintf(
                    __('Security of the project: %d requirement tasks created', 'grcmanager'),
                    $created
                ));
            }

            return $created;
        });
    }

    /**
     * Crée un risque dans le registre, à l'entité du projet, et le relie au projet comme élément de son
     * plan de traitement (#1200). Un risque du même titre déjà relié au projet n'est pas recréé.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, created: bool}|string
     */
    public static function createRisk(Project $project, array $input): array|string
    {
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 255);
        if ($title === '') {
            return __('Describe the risk in a few words.', 'grcmanager');
        }
        if (!isset(Risk::getProbabilities()[(string) ($input['probability'] ?? '')])) {
            return __('Choose the probability of the risk.', 'grcmanager');
        }
        if (!isset(Risk::getImpacts()[(string) ($input['impact'] ?? '')])) {
            return __('Choose the impact of the risk.', 'grcmanager');
        }
        $values = [
            'title'       => $title,
            'description' => trim((string) ($input['description'] ?? '')),
            'category'    => 'process',
            'probability' => (string) $input['probability'],
            'impact'      => (string) $input['impact'],
            // « Réduire » : le plan de traitement, qui porte le lien avec le projet, s'affiche alors.
            'treatment'   => 'mitigate',
            'entities_id' => (int) $project->fields['entities_id'],
            'users_id'    => (int) $project->fields['users_id'],
        ];
        if (!Risk::canUpdate() || !(new Risk())->can(-1, CREATE, $values)) {
            return __('You cannot add a risk to the register for this project.', 'grcmanager');
        }

        return self::locked((int) $project->getID(), static function () use ($project, $values): array|string {
            $id = (int) $project->getID();
            foreach (RiskTreatmentItem::risksFor(Project::class, $id) as $risk) {
                if (mb_strtolower(trim((string) $risk['risk_title'])) === mb_strtolower($values['title'])) {
                    return ['id' => (int) $risk['risk_id'], 'created' => false];
                }
            }
            $risk = new Risk();
            $riskId = (int) $risk->add($values);
            if ($riskId <= 0) {
                return __('The risk could not be created.', 'grcmanager');
            }
            $actionId = (int) (new RiskTreatmentAction())->add([
                'plugin_grcmanager_risks_id' => $riskId,
                'itemtype'                   => Project::class,
                'items_id'                   => $id,
                'users_id'                   => (int) $project->fields['users_id'],
            ]);
            if ($actionId <= 0) {
                // Jamais un risque sans son lien : il échapperait au contrôle des doublons.
                $risk->delete(['id' => $riskId], true);

                return __('The risk could not be linked to the project.', 'grcmanager');
            }
            self::trace($id, sprintf(
                __('Security of the project: risk created in the register (%s)', 'grcmanager'),
                $values['title']
            ));

            return ['id' => $riskId, 'created' => true];
        });
    }

    /**
     * Ouvre l'AIPD du projet : crée au besoin la fiche du registre des traitements, puis son AIPD. Un
     * élément déjà présent est réutilisé.
     *
     * @return array{id: int, created: bool}|string identifiant de la fiche de traitement
     */
    public static function createDpia(Project $project): array|string
    {
        $id = (int) $project->getID();
        $qualification = self::getForProject($id);
        if ($qualification === null) {
            return self::refusalMessage(Rules::REFUSED_NOT_QUALIFIED);
        }
        if ((self::answersOf($qualification)[Rules::QUESTION_PERSONAL_DATA] ?? '') !== Rules::YES) {
            return __('The project does not process personal data, according to its qualification.', 'grcmanager');
        }

        return self::locked($id, static function () use ($project, $qualification, $id): array|string {
            $refusal = __('You cannot create a DPIA for this project.', 'grcmanager');
            $activityId = (int) $qualification[self::ACTIVITY];
            $created = false;
            if (!self::exists(ProcessingActivity::class, $activityId)) {
                $values = [
                    'name'        => (string) $project->fields['name'],
                    'entities_id' => (int) $project->fields['entities_id'],
                    'dpia_status' => 'required',
                ];
                $activity = new ProcessingActivity();
                if (!ProcessingActivity::canUpdate() || !$activity->can(-1, CREATE, $values)) {
                    return $refusal;
                }
                $activityId = (int) $activity->add($values);
                if ($activityId <= 0) {
                    return __('The processing activity could not be created.', 'grcmanager');
                }
                self::store($id, [self::ACTIVITY => $activityId, 'date_mod' => self::now()]);
                $created = true;
            }
            if (!(new ProcessingActivity())->can($activityId, UPDATE)) {
                return $refusal;
            }
            if (Dpia::forActivity($activityId) === null) {
                if (!Dpia::canCreate() || !Dpia::saveForm($activityId, [])) {
                    return $refusal;
                }
                $created = true;
            }
            if ($created) {
                self::trace($id, __('Security of the project: DPIA opened', 'grcmanager'));
            }

            return ['id' => $activityId, 'created' => $created];
        });
    }

    // ------------------------------------------------------------------ Visas.

    /**
     * La personne peut-elle viser les jalons de ce projet, et pour le compte de qui ? 0 : en son nom,
     * membre du groupe RSSI ; sinon identifiant du RSSI absent qu'elle supplée ; null : non.
     */
    public static function signerFor(Project $project, int $usersId): ?int
    {
        if ($usersId <= 0) {
            return null;
        }
        if (AuditTeam::isCiso($usersId)) {
            return 0;
        }
        foreach (self::absentCisos($usersId) as $holderId) {
            // Le suppléant ne décide pas là où le titulaire lui-même n'a aucun accès.
            if (
                EntityPerimeter::userReachesEntity(
                    $holderId,
                    (int) $project->fields['entities_id'],
                    (bool) $project->fields['is_recursive']
                )
            ) {
                return $holderId;
            }
        }

        return null;
    }

    /** La personne supplée-t-elle en ce moment un RSSI absent (type de décision délégable, #618) ? */
    public static function mayStandInForCiso(int $usersId): bool
    {
        return self::absentCisos($usersId) !== [];
    }

    /** @return list<int> membres absents du groupe RSSI que la personne supplée en ce moment */
    private static function absentCisos(int $usersId): array
    {
        return array_values(array_filter(
            array_keys(Delegation::holdersFor($usersId, DelegationRules::TYPE_PROJECT_SIGNOFF)),
            AuditTeam::isCiso(...)
        ));
    }

    /**
     * Décision sur un jalon par la personne connectée (droit vérifié ici).
     *
     * @return string|null message d'erreur, null si la décision est enregistrée
     */
    public static function sign(Project $project, string $gate, string $decision, string $reason): ?string
    {
        $holder = self::signerFor($project, (int) Session::getLoginUserID());
        if ($holder === null) {
            return self::notSignerMessage();
        }
        $result = self::locked(
            (int) $project->getID(),
            static function () use ($project, $gate, $decision, $reason, $holder): string {
                $id = (int) $project->getID();
                $qualification = self::getForProject($id);
                $refusal = Rules::signRefusal(
                    $qualification === null ? null : Rules::level($qualification['level']),
                    self::currentDecisions(self::decisionRows([$id])[$id] ?? []),
                    $gate,
                    $decision,
                    $reason,
                    $qualification === null ? 0 : self::openCount(
                        self::requirementsOf($qualification),
                        self::tasks([$id])[$id] ?? [],
                        $gate
                    )
                );

                return $refusal !== null
                    ? self::refusalMessage($refusal)
                    : self::recordDecision($project, $gate, $decision, $reason, $holder);
            }
        );

        return $result === '' ? null : $result;
    }

    /** Rouvre le dernier visa donné, avec les mêmes droits ; la décision d'origine reste dans la liste. */
    public static function reopen(Project $project, string $gate): ?string
    {
        $holder = self::signerFor($project, (int) Session::getLoginUserID());
        if ($holder === null) {
            return self::notSignerMessage();
        }
        $result = self::locked((int) $project->getID(), static function () use ($project, $gate, $holder): string {
            $id = (int) $project->getID();
            $qualification = self::getForProject($id);
            $decisions = self::currentDecisions(self::decisionRows([$id])[$id] ?? []);
            if (
                $qualification === null
                || !Rules::canReopen(Rules::level($qualification['level']), $decisions, $gate)
            ) {
                return __('Only the last sign-off given can be reopened.', 'grcmanager');
            }

            return self::recordDecision($project, $gate, Rules::DECISION_REOPENED, '', $holder);
        });

        return $result === '' ? null : $result;
    }

    /** @return string message d'erreur, vide si la décision est enregistrée */
    private static function recordDecision(
        Project $project,
        string $gate,
        string $decision,
        string $reason,
        int $holderId
    ): string {
        global $DB;

        $id = (int) $project->getID();
        $userId = (int) Session::getLoginUserID();
        $saved = $DB->insert(Tables::DECISIONS, [
            'projects_id'     => $id,
            'gate'            => $gate,
            'decision'        => $decision,
            'comment'         => trim($reason),
            'users_id'        => $userId,
            'users_id_holder' => $holderId,
            'date_creation'   => self::now(),
        ]);
        if (!$saved) {
            return __('The decision could not be saved.', 'grcmanager');
        }
        $gateLabel = self::gateLabels()[$gate];
        self::trace($id, sprintf(
            __('Security of the project, gate "%1$s": %2$s, by %3$s', 'grcmanager'),
            $gateLabel,
            self::decisionInfos()[$decision]['label'],
            self::authorName($userId, $holderId)
        ));
        if ($holderId > 0) {
            Delegation::record(
                DelegationRules::TYPE_PROJECT_SIGNOFF,
                Project::class,
                $id,
                (int) $project->fields['entities_id'],
                sprintf(__('%1$s: %2$s'), (string) $project->fields['name'], $gateLabel),
                $decision,
                $holderId,
                $userId
            );
        } else {
            AuditLog::record('project_signoff', Project::class, $id, 0, 'success', [
                'gate' => $gate, 'decision' => $decision,
            ]);
        }

        return '';
    }

    private static function authorName(int $userId, int $holderId): string
    {
        return $holderId > 0 ? Delegation::onBehalfLabel($userId, $holderId) : (string) getUserName($userId);
    }

    private static function notSignerMessage(): string
    {
        return __('Only the CISO, or the substitute of an absent CISO, can sign off a gate.', 'grcmanager');
    }

    private static function refusalMessage(string $refusal): string
    {
        return match ($refusal) {
            Rules::REFUSED_NOT_QUALIFIED => __('Qualify the project first.', 'grcmanager'),
            Rules::REFUSED_GATE          => __('This gate is not needed for this project.', 'grcmanager'),
            Rules::REFUSED_ORDER         => __('Sign off the previous gate first.', 'grcmanager'),
            Rules::REFUSED_ALREADY       => __('This gate is already signed off: reopen it first.', 'grcmanager'),
            Rules::REFUSED_REQUIREMENTS  => __(
                'Requirements of this gate are not completed: sign off with reservations and give the reason, or '
                    . 'refuse.',
                'grcmanager'
            ),
            Rules::REFUSED_REASON        => __('Give the reason for the reservations or the refusal.', 'grcmanager'),
            default                      => __('Unknown decision.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Outils.

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    private static function trace(int $projectsId, string $message): void
    {
        Log::history(
            $projectsId,
            Project::class,
            [0, '', mb_substr($message, 0, 255)],
            self::class,
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    /**
     * Exécute une action seule sur le projet : deux envois simultanés ne créent pas deux fois le même
     * objet et ne donnent pas deux visas.
     *
     * @template T
     * @param callable(): T $action
     * @return T|string
     */
    private static function locked(int $projectsId, callable $action): mixed
    {
        global $DB;

        $name = self::LOCK . $projectsId;
        if (!$DB->getLock($name)) {
            return __('Someone else is changing the security of this project: try again.', 'grcmanager');
        }
        try {
            return $action();
        } finally {
            $DB->releaseLock($name);
        }
    }

    /**
     * @param array<string, mixed> $qualification
     * @return array<string, string>
     */
    private static function answersOf(array $qualification): array
    {
        return Rules::answers($qualification['answers'] ?? '', Settings::questions());
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un projet supprimé définitivement emporte sa qualification, ses
     * visas et les liens vers ses tâches. Les risques et l'AIPD restent dans leurs registres.
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Project) {
            return;
        }
        foreach ([Tables::QUALIFICATIONS, Tables::DECISIONS, Tables::TASKS] as $table) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, ['projects_id' => (int) $item->getID()]);
            }
        }
    }

    // ------------------------------------------------------------------ Onglet du projet.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Project || $item->isNewItem() || $item->isTemplate() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof Project || $item->isNewItem() || $item->isTemplate() || !self::canView()
            || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/project_security.html.twig', self::viewData($item));

        return true;
    }

    /** @return array<string, mixed> */
    public static function viewData(Project $project): array
    {
        $id = (int) $project->getID();
        $qualification = self::getForProject($id);
        $rows = self::decisionRows([$id])[$id] ?? [];
        $decisions = self::currentDecisions($rows);
        $questions = array_filter(Settings::questions(), static fn (array $question): bool => $question['active']);
        $answers = $qualification === null ? [] : self::answersOf($qualification);
        $level = $qualification === null ? null : Rules::level($qualification['level']);
        $signer = self::signerFor($project, (int) Session::getLoginUserID());
        $gates = $qualification === null ? [] : self::gatesView($id, $qualification, $rows, $signer !== null);
        $canEdit = (bool) Session::haveRight(self::RIGHTNAME, $qualification === null ? CREATE : UPDATE);
        $riskInput = ['entities_id' => (int) $project->fields['entities_id']];
        $taskInput = ['projects_id' => $id, 'entities_id' => (int) $project->fields['entities_id']];
        $canTask = $canEdit && (bool) (new ProjectTask())->can(-1, CREATE, $taskInput);

        return [
            'project'         => $project,
            'projects_id'     => $id,
            'action'          => self::getFormURL(),
            'in_scope'        => Rules::inScope((int) $project->fields['projecttypes_id'], Settings::types()),
            'qualification'   => $qualification,
            'author'          => $qualification === null
                ? '' : (string) getUserName((int) $qualification['users_id_qualification']),
            'level'           => $level === null ? null : self::levelInfos()[$level],
            'questions'       => array_intersect_key(Settings::questionLabels(), $questions),
            'choice_question' => Rules::QUESTION_CLASSIFICATION,
            'classification'  => AssetClassification::getLevels(),
            'answers'         => $answers,
            'can_edit'        => $canEdit,
            'frozen'          => Rules::isFrozen($decisions),
            'gates'           => $gates,
            'missing_tasks'   => array_sum(array_map(
                static fn (array $gate): int => count(array_filter(
                    $gate['requirements'],
                    static fn (array $requirement): bool => $requirement['state'] === self::TASK_TODO
                )),
                $gates
            )),
            'can_task'        => $canTask,
            'signer'          => $signer !== null,
            'on_behalf_of'    => $signer !== null && $signer > 0 ? (string) getUserName($signer) : '',
            'ciso_group_set'  => AuditTeam::getCisoGroupId() > 0,
            'decisions'       => self::decisionInfos(),
            'journal'         => array_map(self::describeDecision(...), array_reverse($rows)),
            'links'           => $qualification === null ? [] : self::linksView($qualification, $answers),
            'can_dpia'        => $canEdit && $qualification !== null && self::canOfferDpia($qualification, $answers),
            'risks'           => RiskTreatmentItem::canView()
                ? RiskTreatmentItem::risksFor(Project::class, $id) : null,
            'can_risk'        => $canEdit && Risk::canUpdate()
                && (new Risk())->can(-1, CREATE, $riskInput),
            'probabilities'   => Risk::getProbabilities(),
            'impacts'         => Risk::getImpacts(),
        ];
    }

    /**
     * @param array<string, mixed> $qualification
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function gatesView(int $projectsId, array $qualification, array $rows, bool $signer): array
    {
        $level = Rules::level($qualification['level']);
        $latest = self::latest($rows);
        $decisions = self::currentDecisions($rows);
        $requirements = self::requirementsOf($qualification);
        $tasks = self::tasks([$projectsId])[$projectsId] ?? [];
        $labels = Settings::requirementLabels();
        $next = Rules::nextGate($level, $decisions);
        $gates = [];
        foreach (Rules::gatesFor($level) as $gate) {
            $lines = [];
            foreach ($requirements as $key => $due) {
                if ($due !== $gate) {
                    continue;
                }
                $task = $tasks[$key] ?? null;
                $lines[] = [
                    'label'   => $labels[$key],
                    'state'   => $task['state'] ?? self::TASK_TODO,
                    'percent' => $task['percent'] ?? 0,
                    'url'     => $task === null ? '' : ProjectTask::getFormURLWithID($task['id']),
                ];
            }
            $gates[] = [
                'key'          => $gate,
                'label'        => self::gateLabels()[$gate],
                'decision'     => isset($latest[$gate]) && $latest[$gate]['decision'] !== Rules::DECISION_REOPENED
                    ? self::describeDecision($latest[$gate]) : null,
                'requirements' => $lines,
                'open'         => self::openCount($requirements, $tasks, $gate),
                'is_next'      => $gate === $next,
                'can_sign'     => $signer && $gate === $next,
                'can_reopen'   => $signer && Rules::canReopen($level, $decisions, $gate),
            ];
        }

        return $gates;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function describeDecision(array $row): array
    {
        $decision = (string) $row['decision'];

        return [
            'gate'    => self::gateLabels()[(string) $row['gate']] ?? (string) $row['gate'],
            'info'    => self::decisionInfos()[$decision] ?? self::decisionInfos()[Rules::DECISION_REOPENED],
            'author'  => self::authorName((int) $row['users_id'], (int) $row['users_id_holder']),
            'date'    => (string) $row['date_creation'],
            'comment' => (string) ($row['comment'] ?? ''),
        ];
    }

    /**
     * Éléments liés utiles d'après les réponses, avec l'état que GRC connaît déjà.
     *
     * @param array<string, mixed> $qualification
     * @param array<string, string> $answers
     * @return list<array<string, mixed>>
     */
    private static function linksView(array $qualification, array $answers): array
    {
        $labels = [
            'appliances_id' => __('Application or online service', 'grcmanager'),
            'suppliers_id'  => __('Supplier', 'grcmanager'),
            self::ACTIVITY  => __('Processing activity and DPIA', 'grcmanager'),
        ];
        $links = [];
        foreach (self::LINKS as $field => [$itemtype, $question]) {
            $itemsId = (int) $qualification[$field];
            if (($answers[$question] ?? '') !== Rules::YES) {
                continue;
            }
            $exists = self::exists($itemtype, $itemsId);
            $visible = $exists && self::readable($itemtype, $itemsId);
            $links[] = [
                'field'    => $field,
                'itemtype' => $itemtype,
                'label'    => $labels[$field],
                'items_id' => $exists ? $itemsId : 0,
                'hidden'   => $exists && !$visible,
                'editable' => self::linkEditable($itemtype, $itemsId),
                'name'     => $visible ? (string) $itemtype::getFriendlyNameById($itemsId) : '',
                'state'    => $visible ? self::linkState($field, $itemsId) : null,
            ];
        }

        return $links;
    }

    /**
     * État de l'élément lié et onglet où le consulter ; null sans droit sur cette information.
     *
     * @return array{label: string, class: string, icon: string, url: string}|null
     */
    private static function linkState(string $field, int $itemsId): ?array
    {
        $todo = ['class' => 'bg-warning-subtle text-warning-emphasis', 'icon' => 'ti-alert-triangle'];
        $done = ['class' => 'bg-success-subtle text-success-emphasis', 'icon' => 'ti-circle-check'];
        if ($field === 'appliances_id') {
            if (!ApprovedApplication::canView()) {
                return null;
            }
            $sheet = ApprovedApplication::getForAppliance($itemsId);
            $badge = $sheet === null ? null : (ApprovedApplication::statusBadges()[(string) $sheet['status']] ?? null);

            return ($badge ?? $todo + ['label' => __('Not in the register of approved applications', 'grcmanager')])
                + ['url' => TabLink::forItem(Appliance::class, $itemsId, ApprovedApplication::class)];
        }
        if ($field === 'suppliers_id') {
            if (!SupplierRisk::canView()) {
                return null;
            }

            return (SupplierSecurityTab::risks($itemsId) === []
                ? $todo + ['label' => __('Security of the supplier not assessed yet', 'grcmanager')]
                : $done + ['label' => __('Security of the supplier assessed', 'grcmanager')])
                + ['url' => TabLink::forItem(Supplier::class, $itemsId, SupplierSecurityTab::class)];
        }
        $dpia = Dpia::forActivity($itemsId);

        return match (true) {
            $dpia === null                             => $todo + ['label' => __('No DPIA', 'grcmanager')],
            $dpia->fields['status'] === 'approved'     => $done + ['label' => __('DPIA approved', 'grcmanager')],
            default                                    => $todo + ['label' => __('DPIA in progress', 'grcmanager')],
        } + ['url' => TabLink::forItem(ProcessingActivity::class, $itemsId, Dpia::class)];
    }

    /**
     * @param array<string, mixed> $qualification
     * @param array<string, string> $answers
     */
    private static function canOfferDpia(array $qualification, array $answers): bool
    {
        if (($answers[Rules::QUESTION_PERSONAL_DATA] ?? '') !== Rules::YES || !ProcessingActivity::canUpdate()) {
            return false;
        }
        $activityId = (int) $qualification[self::ACTIVITY];
        if (!self::exists(ProcessingActivity::class, $activityId)) {
            return (bool) ProcessingActivity::canCreate();
        }

        return (new ProcessingActivity())->can($activityId, UPDATE) && Dpia::forActivity($activityId) === null;
    }
}
