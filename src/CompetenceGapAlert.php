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
use GlpiPlugin\Grcmanager\Compat\Base\CompetenceGapAlertBase;
use GlpiPlugin\Grcmanager\Services\Competence\CompetenceRules as Rules;
use NotificationEvent;
use Profile_User;
use Session;
use User;

/**
 * Issue #774, lot 3 : prévient le responsable des écarts de compétence (article 7.2) qui n'ont
 * aucune formation planifiée (notification modifiable « GRC Manager - Competence gaps without
 * planned training »). Aucune modification automatique : ni inscription, ni session, ni droit.
 *
 * Chaque envoi est enregistré ici avec les écarts signalés (personne, compétence, niveau exigé) :
 * un écart n'est signalé qu'une fois (tant qu'il reste dans l'historique des dernières alertes). Un
 * écart comblé est marqué « filled » dans l'alerte qui l'a signalé : s'il réapparaît (formation
 * périmée, preuve expirée), il est signalé de nouveau.
 *
 * Droits : la tâche automatique calcule les écarts de toutes les entités (comme GLPI le fait pour
 * toute tâche) ; chaque destinataire ne reçoit que les écarts qu'il peut lire (visibleGaps()) :
 * rubrique « Personnes et sensibilisation » et utilisateurs dans chacune des entités des fonctions
 * qui exigent la compétence (issue #1557), et personne visible depuis ses entités. Un responsable
 * d'une seule entité reçoit donc la part de son entité ; sans rien à lire, il ne reçoit rien.
 */
class CompetenceGapAlert extends CompetenceGapAlertBase
{
    /** Même droit que les fonctions du SMSI ; lu par la classe parente et le test de compatibilité. */
    public const RIGHTNAME = IsmsFunction::RIGHTNAME;

    public const EVENT = 'competence_gaps_unplanned';
    public const CRON_NAME = 'competencegaps';

    /** Part limitée d'un destinataire : ses collaborateurs, ou les compétences dont il est responsable. */
    public const SHARE_REPORTS = 'reports';
    public const SHARE_COMPETENCES = 'competences';

    /** Écarts cités dans un envoi : au-delà, le nombre seul est donné. */
    public const MAX_LISTED = 50;

    /** Alertes conservées : au-delà, les plus anciennes sont supprimées. */
    private const KEPT = 100;

    /** Droits exigés pour lire un écart (rubrique et utilisateurs). */
    private const RIGHTS = [self::RIGHTNAME => READ, 'user' => READ];

    /**
     * Tous les écarts sans formation planifiée au moment de l'envoi, pour donner à chaque
     * destinataire un total limité à ce qu'il lit. Non enregistré.
     *
     * @var list<array{person: int, competence_id: int, level: int, trainings: list<int>, entities?: list<int>}>
     */
    private array $unplanned = [];

    /** @var array<int, array<int, bool>> destinataire => entité => droits de lecture */
    private array $granted = [];

    /** @var array<int, list<int>> personne => ses entités */
    private array $personEntities = [];

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_competencegapalerts';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Competence gap alert', 'Competence gap alerts', $nb, 'grcmanager');
    }

    /**
     * Écarts signalés dans l'alerte.
     *
     * Issue #1557 : « entities » (entités des fonctions qui exigent la compétence) est absent des
     * alertes enregistrées avant cette version.
     *
     * @return list<array{person: int, competence_id: int, level: int, trainings: list<int>, entities?: list<int>}>
     */
    public function gaps(): array
    {
        $list = [];
        foreach ($this->rawGaps() as $gap) {
            if (is_array($gap) && isset($gap['person'], $gap['competence_id'], $gap['level'])) {
                $list[] = [
                    'person'        => (int) $gap['person'],
                    'competence_id' => (int) $gap['competence_id'],
                    'level'         => Rules::normalizeLevel($gap['level']),
                    'trainings'     => array_values(array_map('intval', (array) ($gap['trainings'] ?? []))),
                ] + (isset($gap['entities']) && is_array($gap['entities'])
                    ? ['entities' => array_values(array_map('intval', $gap['entities']))]
                    : []);
            }
        }

        return $list;
    }

    /**
     * @return array<mixed> écarts tels qu'enregistrés (JSON)
     */
    private function rawGaps(): array
    {
        $gaps = json_decode((string) ($this->fields['gaps'] ?? ''), true);

        return is_array($gaps) ? $gaps : [];
    }

    // ------------------------------------------------------------------ Part d'un destinataire.

    /**
     * Écarts de l'alerte que ce destinataire peut lire.
     *
     * @param list<string> $shares parts qui le concernent (SHARE_*) ; vide : toute l'alerte
     * @return list<array{person: int, competence_id: int, level: int, trainings: list<int>, entities?: list<int>}>
     */
    public function visibleGaps(int $usersId, array $shares = []): array
    {
        return $this->filterVisible($this->gaps(), $usersId, $shares);
    }

    /**
     * Nombre d'écarts sans formation planifiée, déjà signalés compris, que ce destinataire peut lire.
     * Hors envoi (alerte relue), le total enregistré n'est donné qu'à qui lit toute l'alerte.
     *
     * @param list<string> $shares parts qui le concernent (SHARE_*) ; vide : toute l'alerte
     */
    public function visibleTotal(int $usersId, array $shares = []): int
    {
        if ($this->unplanned !== []) {
            return count($this->filterVisible($this->unplanned, $usersId, $shares));
        }
        $visible = count($this->visibleGaps($usersId, $shares));

        return $shares === [] && $visible === count($this->gaps())
            ? max($visible, (int) ($this->fields['total'] ?? 0))
            : $visible;
    }

    /**
     * @template T of array{person: int, competence_id: int, level: int, entities?: list<int>}
     * @param list<T> $gaps
     * @param list<string> $shares
     * @return list<T>
     */
    private function filterVisible(array $gaps, int $usersId, array $shares): array
    {
        if ($usersId <= 0) {
            return [];
        }
        if ($shares !== []) {
            $supervisors = in_array(self::SHARE_REPORTS, $shares, true)
                ? self::supervisors(array_column($gaps, 'person')) : [];
            $owners = in_array(self::SHARE_COMPETENCES, $shares, true)
                ? Competence::ownersFor(array_column($gaps, 'competence_id')) : [];
            $gaps = array_filter(
                $gaps,
                static fn (array $gap): bool => ($supervisors[$gap['person']] ?? 0) === $usersId
                    || ($owners[$gap['competence_id']] ?? 0) === $usersId
            );
        }

        return array_values(array_filter(
            $gaps,
            fn (array $gap): bool => $this->canReadEverywhere($usersId, ($gap['entities'] ?? []) ?: self::allEntities())
                && $this->canReadPerson($usersId, $gap['person'])
        ));
    }

    /**
     * @param list<int> $entities
     */
    private function canReadEverywhere(int $usersId, array $entities): bool
    {
        foreach ($entities as $entity) {
            if (!$this->canReadIn($usersId, $entity)) {
                return false;
            }
        }

        return true;
    }

    private function canReadIn(int $usersId, int $entity): bool
    {
        return $this->granted[$usersId][$entity]
            ??= NotificationSupport::canReceive($usersId, $entity, false, self::RIGHTS);
    }

    /** Personne visible : au moins une de ses entités est lue (même règle que la fiche d'un utilisateur). */
    private function canReadPerson(int $usersId, int $personId): bool
    {
        $this->personEntities[$personId] ??= array_values(array_map(
            'intval',
            Profile_User::getUserEntities($personId, true)
        ));
        foreach ($this->personEntities[$personId] as $entity) {
            if ($this->canReadIn($usersId, $entity)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Titres des formations proposées que ce destinataire peut lire : formation de l'une de ses
     * entités, ou formation récursive d'une entité parente d'une entité de l'écart.
     *
     * @param list<array{trainings: list<int>, entities?: list<int>, ...}> $gaps
     * @return array<int, string>
     */
    public function visibleTrainings(int $usersId, array $gaps): array
    {
        global $DB;

        $ids = [];
        $entities = [];
        foreach ($gaps as $gap) {
            $ids = array_merge($ids, $gap['trainings']);
            $entities = array_merge($entities, $gap['entities'] ?? []);
        }
        if ($ids === []) {
            return [];
        }
        $parents = [];
        foreach (array_unique($entities) as $entity) {
            $parents += array_fill_keys(array_map('intval', getAncestorsOf('glpi_entities', $entity)), true);
        }
        $visible = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'entities_id', 'is_recursive'],
                'FROM'   => Training::getTable(),
                'WHERE'  => ['id' => array_values(array_unique($ids))],
            ]) as $row
        ) {
            $entity = (int) $row['entities_id'];
            if (((int) $row['is_recursive'] === 1 && isset($parents[$entity])) || $this->canReadIn($usersId, $entity)) {
                $visible[] = (int) $row['id'];
            }
        }

        return Competence::trainingTitles($visible);
    }

    /**
     * Responsable hiérarchique (champ « Responsable » de l'utilisateur GLPI) de chaque personne.
     *
     * @param list<int> $personIds
     * @return array<int, int> personne => responsable, sans les personnes qui n'en ont pas
     */
    public static function supervisors(array $personIds): array
    {
        global $DB;

        $supervisors = [];
        if ($personIds === []) {
            return $supervisors;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'users_id_supervisor'],
                'FROM'   => User::getTable(),
                'WHERE'  => ['id' => array_values(array_unique($personIds)), 'users_id_supervisor' => ['>', 0]],
            ]) as $row
        ) {
            $supervisors[(int) $row['id']] = (int) $row['users_id_supervisor'];
        }

        return $supervisors;
    }

    /**
     * Entités à lire pour un écart enregistré sans ses entités (avant l'issue #1557) : toutes.
     *
     * @return non-empty-list<int>
     */
    private static function allEntities(): array
    {
        global $DB;

        // Lecture directe : le cache des sous-entités de GLPI peut ignorer une entité toute neuve.
        $entities = [0];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_entities']) as $row) {
            $entities[] = (int) $row['id'];
        }
        $entities = array_values(array_unique($entities));
        sort($entities);

        return $entities;
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? [
                'description' => __(
                    'Warns the owner of the competence gaps that have no planned training',
                    'grcmanager'
                ),
            ]
            : [];
    }

    public static function cronCompetencegaps(CronTask $task): int
    {
        $alerted = self::runAlerts();
        $task->addVolume($alerted);
        $task->log(sprintf(__('%d competence gap(s) reported.', 'grcmanager'), $alerted));

        return $alerted > 0 ? 1 : 0;
    }

    /**
     * Signale les écarts sans formation planifiée qui ne l'ont pas encore été, ou qui sont revenus
     * après avoir été comblés. Le responsable est
     * celui de la préparation à la certification ; d'autres destinataires (groupe RSSI, profils)
     * se règlent dans la notification.
     *
     * @return int nombre d'écarts signalés
     */
    public static function runAlerts(): int
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return 0;
        }
        $unplanned = [];
        $current = CompetenceMatrix::data(null, false)['gaps'];
        self::markFilled($current);
        foreach ($current as $gap) {
            if ($gap['planned'] !== []) {
                continue;
            }
            $unplanned[] = [
                'person'        => (int) $gap['person'],
                'competence_id' => (int) $gap['competence_id'],
                'level'         => (int) $gap['level'],
                'trainings'     => array_map(static fn (array $t): int => (int) $t['id'], $gap['trainings']),
                'entities'      => array_values(array_map('intval', (array) ($gap['entities'] ?? []))),
            ];
        }
        $new = Rules::newGaps($unplanned, self::alertedKeys());
        if ($new === []) {
            return 0;
        }

        $alert = new self();
        $id = (int) $alert->add([
            'entities_id'   => 0,
            'users_id'      => CertificationReadiness::getSettings()['owner'],
            'gaps'          => json_encode($new),
            'total'         => count($unplanned),
            'is_sent'       => 0,
            'date_creation' => Session::getCurrentTime() ?: date('Y-m-d H:i:s'),
        ]);
        if ($id <= 0 || !$alert->getFromDB($id)) {
            return 0;
        }
        $alert->unplanned = $unplanned;
        $raised = NotificationEvent::raiseEvent(self::EVENT, $alert);
        $DB->update(self::getTable(), ['is_sent' => (int) $raised], ['id' => $id]);
        self::prune();

        return count($new);
    }

    /**
     * Marque, dans les alertes enregistrées, les écarts comblés depuis leur signalement : ils seront
     * signalés de nouveau s'ils reviennent.
     *
     * @param list<array{person: int, competence_id: int, ...}> $current tous les écarts du moment
     */
    private static function markFilled(array $current): void
    {
        global $DB;

        foreach ($DB->request(['FROM' => self::getTable()]) as $row) {
            $alert = new self();
            $alert->fields = $row;
            $filled = Rules::filledGaps($alert->gaps(), $current);
            $raw = $alert->rawGaps();
            $changed = false;
            foreach ($raw as $i => $gap) {
                if (
                    is_array($gap) && empty($gap['filled'])
                    && isset($gap['person'], $gap['competence_id'], $gap['level'], $filled[Rules::gapKey(
                        (int) $gap['person'],
                        (int) $gap['competence_id'],
                        (int) $gap['level']
                    )])
                ) {
                    $raw[$i]['filled'] = date('Y-m-d');
                    $changed = true;
                }
            }
            if ($changed) {
                $DB->update(self::getTable(), ['gaps' => json_encode($raw)], ['id' => (int) $row['id']]);
            }
        }
    }

    /**
     * Écarts déjà signalés et pas comblés depuis.
     *
     * @return array<string, true>
     */
    private static function alertedKeys(): array
    {
        global $DB;

        $keys = [];
        foreach ($DB->request(['FROM' => self::getTable()]) as $row) {
            $alert = new self();
            $alert->fields = $row;
            foreach ($alert->rawGaps() as $gap) {
                if (
                    is_array($gap) && empty($gap['filled'])
                    && isset($gap['person'], $gap['competence_id'], $gap['level'])
                ) {
                    $keys[Rules::gapKey((int) $gap['person'], (int) $gap['competence_id'], (int) $gap['level'])] = true;
                }
            }
        }

        return $keys;
    }

    /** Historique borné : seules les dernières alertes servent à ne pas répéter un signalement. */
    private static function prune(): void
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => self::getTable(),
                'ORDER'  => ['id DESC'],
                'START'  => self::KEPT,
                'LIMIT'  => 1000,
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }
        if ($ids !== []) {
            $DB->delete(self::getTable(), ['id' => $ids]);
        }
    }
}
