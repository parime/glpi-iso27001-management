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
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Install\AiLiteracyTables as Tables;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiLiteracyRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use Group;
use Html;
use Log;
use Session;

/**
 * Issue #1891 : maîtrise de l'IA (règlement (UE) 2024/1689, article 4, remplacé par l'article 1er,
 * point 5, du règlement (UE) 2026/1744 : https://eur-lex.europa.eu/eli/reg/2026/1744/oj). Onglet
 * « Formation des utilisateurs » de la fiche d'un système d'IA : groupes de GLPI des utilisateurs et des
 * exploitants, formations attendues choisies dans le registre des formations, puis qui est formé.
 *
 * Rien n'est copié : les membres des groupes et leurs participations (formation principale et toutes
 * ses sessions) sont relus à chaque affichage. Aucune conclusion juridique, aucune action automatique :
 * l'inscription des personnes manquantes est un bouton, et les relances sont celles du programme de
 * formation (TrainingCycle).
 *
 * Droits : ceux de la fiche du système d'IA. Les titres des formations demandent la lecture des
 * formations ; les noms demandent en plus le droit « Lire les résultats nominatifs » (issue #1426) et
 * se limitent aux personnes des entités de la session. Sans eux, l'onglet, la preuve et la carte ne
 * montrent que des nombres, masqués sous le seuil minimal de répondants.
 */
class AiSystemLiteracy extends CommonGLPI
{
    public const RIGHTNAME = AiSystem::RIGHTNAME;

    /** Mesure de l'Annexe A (sensibilisation et formation) reliée à l'article 4 et à l'A.4 d'ISO/IEC 42001. */
    public const CONTROL = 'A.6.3';

    /** Personnes montrées au plus dans l'onglet ; l'export les contient toutes. */
    public const PEOPLE_LIMIT = 200;

    private const SYSTEM = 'plugin_grcmanager_aisystems_id';
    private const TRAINING = 'plugin_grcmanager_trainings_id';

    public static function getTypeName($nb = 0)
    {
        return __('User training', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-school';
    }

    public static function canView(): bool
    {
        return AiSystem::canView();
    }

    /** Noms et état de formation de chaque personne : deux droits des formations, tous deux exigés. */
    public static function canSeeNominative(): bool
    {
        return self::canView() && (bool) Training::canView() && TrainingResultsPrivacy::canReadNominative();
    }

    /** Le suivi se lit depuis le registre des systèmes d'IA (liens de la page des référentiels). */
    public static function getSearchURL($full = true)
    {
        return AiSystem::getSearchURL($full);
    }

    public static function tabURL(int $systemId): string
    {
        return TabLink::forItem(AiSystem::class, $systemId, self::class);
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function roleLabels(): array
    {
        return [
            Rules::ROLE_USER     => __('User'),
            Rules::ROLE_OPERATOR => __('Operator', 'grcmanager'),
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function stateBadges(): array
    {
        $red = 'bg-danger-subtle text-danger-emphasis';
        $yellow = 'bg-warning-subtle text-warning-emphasis';

        return [
            Rules::STATE_NONE     => [
                'label' => __('Not registered', 'grcmanager'), 'class' => $red, 'icon' => 'ti-user-x',
            ],
            Rules::STATE_FAILED   => ['label' => __('Failed', 'grcmanager'), 'class' => $red, 'icon' => 'ti-x'],
            Rules::STATE_RENEW    => [
                'label' => __('To renew', 'grcmanager'), 'class' => $yellow, 'icon' => 'ti-refresh',
            ],
            Rules::STATE_PENDING  => [
                'label' => __('Registered, not done yet', 'grcmanager'), 'class' => $yellow, 'icon' => 'ti-hourglass',
            ],
            Rules::STATE_TRAINED  => [
                'label' => __('Trained', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::STATE_EXEMPTED => [
                'label' => __('Exempted', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-user-minus',
            ],
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function statusBadges(): array
    {
        $grey = 'bg-secondary-subtle text-secondary-emphasis';

        return [
            Rules::SYSTEM_UNDEFINED  => [
                'label' => __('Groups or trainings to choose', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-help-circle',
            ],
            Rules::SYSTEM_EMPTY      => [
                'label' => __('No active person in the groups', 'grcmanager'),
                'class' => $grey,
                'icon'  => 'ti-users-minus',
            ],
            Rules::SYSTEM_MASKED     => [
                'label' => __('Too few people to show a rate', 'grcmanager'), 'class' => $grey, 'icon' => 'ti-eye-off',
            ],
            Rules::SYSTEM_INCOMPLETE => [
                'label' => __('People still to train', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-hourglass',
            ],
            Rules::SYSTEM_COMPLETE   => [
                'label' => __('Everyone is trained or exempted', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
        ];
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Suivi de plusieurs systèmes, en quatre requêtes quel que soit leur nombre. Données brutes : les
     * droits et le masquage s'appliquent à l'affichage (view(), rows()).
     *
     * @param list<int> $systemIds
     * @return array<int, array{groups: array<string, array<int, string>>, trainings: array<int, string>,
     *     people: array<int, array{name: string, roles: list<string>, states: array<int, string>, state: string}>}>
     */
    public static function followUp(array $systemIds, string $today): array
    {
        global $DB;

        $systems = [];
        foreach ($systemIds as $systemId) {
            $systems[$systemId] = [
                'groups' => array_fill_keys(Rules::ROLES, []), 'trainings' => [], 'people' => [],
            ];
        }
        if ($systems === []) {
            return [];
        }
        $groupIds = [];
        foreach (
            $DB->request([
                'SELECT'     => [Tables::GROUPS . '.*', 'glpi_groups.completename'],
                'FROM'       => Tables::GROUPS,
                'INNER JOIN' => ['glpi_groups' => ['ON' => [Tables::GROUPS => 'groups_id', 'glpi_groups' => 'id']]],
                'WHERE'      => [Tables::GROUPS . '.' . self::SYSTEM => array_keys($systems)],
                'ORDER'      => ['glpi_groups.completename', 'glpi_groups.id'],
            ]) as $row
        ) {
            $groupId = (int) $row['groups_id'];
            $systemId = (int) $row[self::SYSTEM];
            $systems[$systemId]['groups'][(string) $row['role']][$groupId] = (string) $row['completename'];
            $groupIds[$groupId] = $groupId;
        }
        $trainingTable = Training::getTable();
        $trainingIds = [];
        foreach (
            $DB->request([
                'SELECT'     => [Tables::TRAININGS . '.*', $trainingTable . '.title'],
                'FROM'       => Tables::TRAININGS,
                'INNER JOIN' => [
                    $trainingTable => ['ON' => [Tables::TRAININGS => self::TRAINING, $trainingTable => 'id']],
                ],
                'WHERE'      => [Tables::TRAININGS . '.' . self::SYSTEM => array_keys($systems)],
                'ORDER'      => [$trainingTable . '.title', $trainingTable . '.id'],
            ]) as $row
        ) {
            $trainingId = (int) $row[self::TRAINING];
            $systems[(int) $row[self::SYSTEM]]['trainings'][$trainingId] = (string) $row['title'];
            $trainingIds[$trainingId] = $trainingId;
        }
        $members = self::members(array_values($groupIds));
        $participations = self::participations(array_values($trainingIds));

        foreach ($systems as $systemId => $system) {
            $people = [];
            foreach ($system['groups'] as $role => $groups) {
                foreach (array_keys($groups) as $groupId) {
                    foreach ($members[$groupId] ?? [] as $userId => $name) {
                        $people[$userId]['name'] = $name;
                        $people[$userId]['roles'][$role] = $role;
                    }
                }
            }
            foreach ($people as $userId => $person) {
                $states = [];
                foreach (array_keys($system['trainings']) as $trainingId) {
                    $states[$trainingId] = Rules::trainingState($participations[$trainingId][$userId] ?? [], $today);
                }
                $systems[$systemId]['people'][$userId] = [
                    'name'   => $person['name'],
                    'roles'  => array_values($person['roles']),
                    'states' => $states,
                    'state'  => Rules::personState(array_values($states)),
                ];
            }
            uasort(
                $systems[$systemId]['people'],
                static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name'])
            );
        }

        return $systems;
    }

    /**
     * Membres directs et actifs des groupes.
     *
     * @param list<int> $groupIds
     * @return array<int, array<int, string>> groupe => personne => nom affiché
     */
    private static function members(array $groupIds): array
    {
        global $DB;

        if ($groupIds === []) {
            return [];
        }
        $members = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_groups_users.groups_id', 'glpi_users.id', 'glpi_users.name', 'glpi_users.realname',
                    'glpi_users.firstname',
                ],
                'FROM'       => 'glpi_groups_users',
                'INNER JOIN' => ['glpi_users' => ['ON' => ['glpi_groups_users' => 'users_id', 'glpi_users' => 'id']]],
                'WHERE'      => [
                    'glpi_groups_users.groups_id' => $groupIds,
                    'glpi_users.is_active'        => 1,
                    'glpi_users.is_deleted'       => 0,
                ],
            ]) as $row
        ) {
            $members[(int) $row['groups_id']][(int) $row['id']] = formatUserName(
                (int) $row['id'],
                (string) $row['name'],
                (string) $row['realname'],
                (string) $row['firstname']
            );
        }

        return $members;
    }

    /**
     * Participations aux formations attendues et à leurs sessions, avec l'échéance du cycle.
     *
     * @param list<int> $trainingIds formations principales
     * @return array<int, array<int, list<array{status: string, result: string, date: ?string, months: int,
     *     due: ?string}>>> formation principale => personne => participations
     */
    private static function participations(array $trainingIds): array
    {
        global $DB;

        if ($trainingIds === []) {
            return [];
        }
        $list = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'links.users_id', 'links.completion_status', 'links.completion_date', 'links.assessment_result',
                    't.id', 't.' . self::TRAINING . ' AS main_id', 't.renewal_period_months', 'cycles.date_due',
                ],
                'FROM'       => Training::PARTICIPANTS_TABLE . ' AS links',
                'INNER JOIN' => [
                    Training::getTable() . ' AS t' => ['ON' => ['links' => self::TRAINING, 't' => 'id']],
                ],
                'LEFT JOIN'  => [
                    TrainingProgrammeTables::CYCLES . ' AS cycles' => [
                        'ON' => ['cycles' => 'sessions_id', 't' => 'id'],
                    ],
                ],
                'WHERE'      => ['OR' => ['t.id' => $trainingIds, 't.' . self::TRAINING => $trainingIds]],
            ]) as $row
        ) {
            $main = (int) $row['main_id'] ?: (int) $row['id'];
            $list[$main][(int) $row['users_id']][] = [
                'status' => (string) $row['completion_status'],
                'result' => (string) $row['assessment_result'],
                'date'   => $row['completion_date'] !== null ? substr((string) $row['completion_date'], 0, 10) : null,
                'months' => (int) $row['renewal_period_months'],
                'due'    => $row['date_due'] !== null ? substr((string) $row['date_due'], 0, 10) : null,
            ];
        }

        return $list;
    }

    /**
     * Personnes que la session peut nommer : un profil dans une entité de la session (ou au-dessus, en
     * récursif). Tout le monde hors session.
     *
     * @param list<int> $userIds
     * @return array<int, true>
     */
    private static function nameable(array $userIds): array
    {
        global $DB;

        if (!EntityPerimeter::hasSession()) {
            return array_fill_keys($userIds, true);
        }
        if ($userIds === []) {
            return [];
        }
        $found = [];
        foreach (
            $DB->request([
                'SELECT'   => ['users_id'],
                'DISTINCT' => true,
                'FROM'     => 'glpi_profiles_users',
                'WHERE'    => array_merge(['users_id' => $userIds], EntityPerimeter::criteria('glpi_profiles_users')),
            ]) as $row
        ) {
            $found[(int) $row['users_id']] = true;
        }

        return $found;
    }

    /**
     * Nombres d'un ensemble de personnes, masqués sous le seuil sans le droit de lire les noms.
     *
     * @param list<string> $states
     * @return array{total: int, trained: ?int, exempted: ?int, to_train: ?int, rate: ?int, masked: bool}
     */
    private static function counts(array $states): array
    {
        $summary = Rules::summary($states);

        return self::canSeeNominative() ? $summary : Rules::mask($summary, TrainingResultsPrivacy::minRespondents());
    }

    // ------------------------------------------------------------------ Onglet.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof AiSystem || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof AiSystem || $item->isNewItem() || !self::canView()
            || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/ai_literacy_tab.html.twig', self::view($item));

        return true;
    }

    /**
     * Données de l'onglet, déjà limitées à ce que la personne peut lire.
     *
     * @return array<string, mixed>
     */
    public static function view(AiSystem $system): array
    {
        global $CFG_GLPI;

        $id = (int) $system->getID();
        $data = self::followUp([$id], date('Y-m-d'))[$id];
        $seeTrainings = (bool) Training::canView();
        $seeNames = self::canSeeNominative();
        $canEdit = (bool) $system->can($id, UPDATE);
        $summary = self::counts(array_column($data['people'], 'state'));
        $groupCount = count(array_filter($data['groups']));
        $base = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/ailiteracy';

        return [
            'system_id'       => $id,
            'entity'          => (int) $system->fields['entities_id'],
            'groups'          => $data['groups'],
            'role_labels'     => self::roleLabels(),
            'training_count'  => count($data['trainings']),
            'trainings'       => $seeTrainings ? self::trainingRows($data) : [],
            'see_trainings'   => $seeTrainings,
            'training_values' => array_keys($data['trainings']),
            'choices'         => $canEdit && $seeTrainings ? self::trainingChoices() : [],
            'summary'         => $summary,
            'status'          => self::statusBadges()[
                Rules::systemStatus($groupCount, count($data['trainings']), $summary)
            ],
            'see_names'       => $seeNames,
            'people'          => $seeNames ? self::peopleToTrain($data) : null,
            'people_limit'    => self::PEOPLE_LIMIT,
            'can_edit'        => $canEdit,
            'action'          => $base . '.form.php',
            'export_url'      => $base . '.export.php?systems_id=' . $id,
            'source_url'      => AiSystem::eurLexUrl() . '#art_4',
            'csrf'            => Csrf::token(),
        ];
    }

    /**
     * Formations attendues : nombres, lien vers la fiche si elle est lisible, personnes à inscrire si
     * la personne peut modifier la formation et lire les noms.
     *
     * @param array{trainings: array<int, string>, people: array<int, array<string, mixed>>} $data
     * @return list<array<string, mixed>>
     */
    private static function trainingRows(array $data): array
    {
        $rows = [];
        $training = new Training();
        foreach ($data['trainings'] as $trainingId => $title) {
            $readable = (bool) $training->can($trainingId, READ);
            $rows[] = [
                'id'       => $trainingId,
                'title'    => $readable ? $title : '#' . $trainingId,
                'url'      => $readable ? TabLink::forItem(Training::class, $trainingId, TrainingSession::class) : '',
                'summary'  => self::counts(array_values(array_map(
                    static fn (array $person): string => $person['states'][$trainingId],
                    $data['people']
                ))),
                'to_enrol' => self::canEnrol($training, $trainingId)
                    ? count(self::missing($data, $trainingId)) : 0,
            ];
        }

        return $rows;
    }

    private static function canEnrol(Training $training, int $trainingId): bool
    {
        return self::canSeeNominative() && (bool) $training->can($trainingId, UPDATE);
    }

    /**
     * Personnes qui ne sont inscrites ni à la formation ni à une de ses sessions, parmi celles que la
     * session peut nommer.
     *
     * @param array{people: array<int, array<string, mixed>>} $data
     * @return list<int>
     */
    private static function missing(array $data, int $trainingId): array
    {
        $ids = array_keys(array_filter(
            $data['people'],
            static fn (array $person): bool => $person['states'][$trainingId] === Rules::STATE_NONE
        ));
        $nameable = self::nameable($ids);

        return array_values(array_filter($ids, static fn (int $id): bool => isset($nameable[$id])));
    }

    /**
     * Personnes à former, nommées seulement si elles sont dans les entités de la session. À n'appeler
     * qu'avec canSeeNominative().
     *
     * @param array{trainings: array<int, string>, people: array<int, array<string, mixed>>} $data
     * @return array{rows: list<array<string, mixed>>, total: int, hidden: int}
     */
    private static function peopleToTrain(array $data): array
    {
        $toTrain = $data['trainings'] === [] ? [] : array_filter(
            $data['people'],
            static fn (array $person): bool => Rules::isToTrain($person['state'])
        );
        $nameable = self::nameable(array_keys($toTrain));
        $named = array_intersect_key($toTrain, $nameable);
        $training = new Training();
        $titles = [];
        foreach ($data['trainings'] as $trainingId => $title) {
            $titles[$trainingId] = $training->can($trainingId, READ) ? $title : '#' . $trainingId;
        }
        $roles = self::roleLabels();
        $badges = self::stateBadges();
        $rows = [];
        foreach ($named as $person) {
            $states = [];
            foreach ($person['states'] as $trainingId => $state) {
                if (Rules::isToTrain($state)) {
                    $states[] = ['title' => $titles[$trainingId]] + $badges[$state];
                }
            }
            $rows[] = [
                'name'   => $person['name'],
                'roles'  => array_map(static fn (string $role): string => $roles[$role], $person['roles']),
                'states' => $states,
            ];
        }

        return ['rows' => $rows, 'total' => count($toTrain), 'hidden' => count($toTrain) - count($named)];
    }

    /** @return array<int, string> formations principales des entités de la session */
    private static function trainingChoices(): array
    {
        $choices = Training::getMainTrainings();
        unset($choices[0]);

        return $choices;
    }

    // ------------------------------------------------------------------ Actions.

    /**
     * Enregistre les groupes et les formations attendues d'un système. Droit de modifier la fiche
     * contrôlé par l'appelant. Un groupe ou une formation que la personne ne peut pas voir n'est ni
     * ajouté, ni (pour une formation) retiré.
     *
     * @param array<string, mixed> $input
     */
    public static function save(AiSystem $system, array $input): void
    {
        global $DB;

        $id = (int) $system->getID();
        $before = self::followUp([$id], date('Y-m-d'))[$id];
        $changed = false;
        foreach (Rules::ROLES as $role) {
            $current = array_keys($before['groups'][$role]);
            $wanted = array_values(array_filter(
                self::ids($input['groups_' . $role] ?? []),
                static fn (int $groupId): bool => in_array($groupId, $current, true) || self::canUseGroup($groupId)
            ));
            $key = [self::SYSTEM => $id, 'role' => $role];
            $changed = self::sync(Tables::GROUPS, $key, 'groups_id', $current, $wanted) || $changed;
        }
        if (Training::canView()) {
            $current = array_keys($before['trainings']);
            $choices = array_keys(self::trainingChoices());
            $wanted = array_merge(
                array_diff($current, $choices),
                array_intersect(self::ids($input['trainings'] ?? []), $choices)
            );
            $key = [self::SYSTEM => $id];
            $changed = self::sync(Tables::TRAININGS, $key, self::TRAINING, $current, $wanted) || $changed;
        }
        if ($changed) {
            $DB->update(AiSystem::getTable(), ['date_mod' => date('Y-m-d H:i:s')], ['id' => $id]);
            Log::history(
                $id,
                AiSystem::class,
                [0, '', __('User groups or expected trainings changed', 'grcmanager')],
                '',
                Log::HISTORY_LOG_SIMPLE_MESSAGE
            );
        }
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $ids = array_map(static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0, (array) $value);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /** Groupe existant, visible depuis les entités de la session. */
    private static function canUseGroup(int $groupId): bool
    {
        $group = new Group();

        return $group->getFromDB($groupId) && Session::haveAccessToEntity(
            (int) $group->fields['entities_id'],
            (bool) $group->fields['is_recursive']
        );
    }

    /**
     * @param array<string, int|string> $key
     * @param array<int> $current
     * @param array<int> $wanted
     */
    private static function sync(string $table, array $key, string $field, array $current, array $wanted): bool
    {
        global $DB;

        $removed = array_values(array_diff($current, $wanted));
        $added = array_diff($wanted, $current);
        if ($removed !== []) {
            $DB->delete($table, $key + [$field => $removed]);
        }
        foreach ($added as $value) {
            $DB->insert($table, $key + [$field => $value]);
        }

        return $removed !== [] || $added !== [];
    }

    /**
     * Inscrit à une formation attendue les personnes qui n'y sont pas : participants de la formation et,
     * si elle a des cycles, de la session du dernier. Elles la voient alors dans « Mon espace GRC » et
     * reçoivent les relances du programme. Lecture de la fiche contrôlée par l'appelant.
     *
     * @return int|null nombre de personnes inscrites, null si l'inscription n'est pas permise
     */
    public static function enrol(AiSystem $system, int $trainingId): ?int
    {
        $id = (int) $system->getID();
        $data = self::followUp([$id], date('Y-m-d'))[$id];
        $training = new Training();
        if (!isset($data['trainings'][$trainingId]) || !self::canEnrol($training, $trainingId)) {
            return null;
        }
        $missing = self::missing($data, $trainingId);
        if ($missing === []) {
            return 0;
        }
        $targets = [$trainingId];
        $lastSession = (int) (TrainingCycle::cycles($trainingId)[0]['sessions_id'] ?? 0);
        if ($lastSession > 0) {
            $targets[] = $lastSession;
        }
        foreach ($targets as $targetId) {
            $target = new Training();
            if ($target->can($targetId, UPDATE)) {
                $target->update([
                    'id'           => $targetId,
                    'participants' => array_merge(Training::getParticipantIds($targetId), $missing),
                ]);
            }
        }

        return count($missing);
    }

    /** Système d'IA supprimé définitivement. */
    public static function forgetSystem(int $systemId): void
    {
        global $DB;

        foreach ([Tables::GROUPS, Tables::TRAININGS] as $table) {
            $DB->delete($table, [self::SYSTEM => $systemId]);
        }
    }

    /** Formation supprimée définitivement : elle n'est plus attendue. */
    public static function forgetTraining(int $trainingId): void
    {
        global $DB;

        $DB->delete(Tables::TRAININGS, [self::TRAINING => $trainingId]);
    }

    // ------------------------------------------------------------------ Export.

    /**
     * Personnes à former (en-tête compris) d'un système, ou de tous ceux du registre visible. À
     * n'appeler qu'avec canSeeNominative().
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $systemId = 0): array
    {
        $names = array_column(AiSystem::systems($systemId > 0 ? ['id' => $systemId] : []), 'name', 'id');
        $lines = [[
            AiSystem::getTypeName(1), __('Person', 'grcmanager'), __('Role', 'grcmanager'), Training::getTypeName(1),
            __('Status'),
        ]];
        foreach (self::followUp(array_map('intval', array_keys($names)), date('Y-m-d')) as $id => $data) {
            foreach (self::peopleToTrain($data)['rows'] as $row) {
                foreach ($row['states'] as $state) {
                    $lines[] = [
                        (string) $names[$id], $row['name'], implode(', ', $row['roles']), $state['title'],
                        $state['label'],
                    ];
                }
            }
        }

        return $lines;
    }

    // ------------------------------------------------------------------ Preuve et tableau de bord.

    /**
     * Systèmes non refusés du registre visible, avec leurs nombres (aucun nom).
     *
     * @return list<array{name: string, url: string, summary: array<string, mixed>, status: array<string, string>,
     *     key: string}>
     */
    public static function rows(): array
    {
        $systems = AiSystem::systems(['NOT' => ['status' => AiSystemRules::STATUS_REFUSED]]);
        $followUp = self::followUp(
            array_map(static fn (array $system): int => (int) $system['id'], $systems),
            date('Y-m-d')
        );
        $badges = self::statusBadges();
        $rows = [];
        foreach ($systems as $system) {
            $data = $followUp[(int) $system['id']];
            $summary = self::counts(array_column($data['people'], 'state'));
            $key = Rules::systemStatus(count(array_filter($data['groups'])), count($data['trainings']), $summary);
            $rows[] = [
                'name'    => (string) $system['name'],
                'url'     => self::tabURL((int) $system['id']),
                'summary' => $summary,
                'status'  => $badges[$key],
                'key'     => $key,
            ];
        }

        return $rows;
    }

    /**
     * Preuve de la mesure A.6.3 (null : autre mesure, sans droit ou registre vide).
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL || !self::canView()) {
            return null;
        }
        $rows = self::rows();

        return $rows === [] ? null : [
            'rows' => $rows,
            'url'  => AiSystem::getSearchURL(),
            'date' => Html::convDate(date('Y-m-d')),
        ];
    }

    /**
     * Carte « Formation des utilisateurs de systèmes d'IA » : systèmes par état du suivi (vide sans
     * droit ou module désactivé). Des systèmes seulement, jamais de personnes.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function statusCard(array $params = []): array
    {
        $counts = array_count_values(array_column(self::rows(), 'key'));
        $data = [];
        foreach (self::statusBadges() as $key => $badge) {
            if (isset($counts[$key])) {
                $data[] = ['label' => $badge['label'], 'number' => $counts[$key], 'url' => AiSystem::getSearchURL()];
            }
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? __('Training of AI system users', 'grcmanager'),
            'icon'  => 'ti ti-school',
        ];
    }
}
