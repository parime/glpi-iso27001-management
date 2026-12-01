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
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\MantraTables;
use GlpiPlugin\Grcmanager\Install\PhishingTables;
use GlpiPlugin\Grcmanager\Services\Phishing\PhishingRules;
use GlpiPlugin\Grcmanager\Services\Training\MantraClient;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraRules as Rules;
use Html;
use Log;
use Session;
use User;

/**
 * Issue #1225 : sensibilisation suivie dans Mantra (LibraCyber), lue en LECTURE SEULE par son API
 * publique (https://api.mantra.ms/docs/, voir MantraClient) et versée dans les modules existants du
 * plugin plutôt que dans un module parallèle :
 *
 * - chaque leçon Mantra devient une formation en ligne du plugin (Training, note sur 100, seuil de
 *   réussite = meta.min_score_to_pass) et la progression de chaque personne une participation
 *   (réalisée et réussie, réalisée et à repasser, en attente), avec la note : les cartes « taux de
 *   réalisation » et « taux de réussite » des formations les comptent donc ;
 * - les simulations d'hameçonnage sont regroupées par mois d'envoi en campagnes du plugin
 *   (PhishingCampaign, outil « Mantra ») avec leurs résultats par personne (ouvert, lien cliqué,
 *   informations communiquées, signalé) : tendance, taux par service, conservation, formation de
 *   rattrapage et indicateur de risque (KRI) s'appliquent comme pour un import CSV ;
 * - l'avancement global de chaque personne (statut, leçons suivies et terminées) est gardé dans
 *   MantraTables::USERS pour l'onglet de la fiche utilisateur et la page de suivi.
 *
 * Personnes rapprochées par adresse électronique parmi les utilisateurs actifs de l'entité du
 * connecteur (PhishingResult::matchUser()). Données gardées : seulement ce qui sert au suivi (pas de
 * nom, langue ni service venant de Mantra ; l'adresse seulement pour une personne non rapprochée).
 *
 * Droits : lecture du plugin pour la page et les taux ; modification du plugin pour lancer une
 * synchronisation ; résultats d'hameçonnage par personne et personnes non rapprochées seulement avec
 * le droit des registres sensibles (comme PhishingResult). Rien n'est jamais envoyé à Mantra.
 */
class MantraAwareness extends CommonGLPI
{
    public const RIGHTNAME = 'plugin_grcmanager';

    public const CRON_NAME = 'mantrasync';

    public const KIND_LESSON = 'lesson';
    public const KIND_MONTH = 'month';

    /** Lignes listées au plus sur la page. */
    public const MAX_ROWS = 200;

    /** @var array<string, int> adresse => utilisateur, le temps d'une synchronisation */
    private static array $matches = [];

    /** @var array<int, int> leçon => formation, le temps d'une synchronisation */
    private static array $trainings = [];

    public static function getTypeName($nb = 0)
    {
        return __('Awareness (Mantra)', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-school';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/mantra.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /** Lancer une synchronisation. */
    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /** Résultats par personne (hameçonnage) et personnes non rapprochées. */
    public static function canSeeDetail(): bool
    {
        return self::canView() && (bool) Session::haveRight(Installer::SENSITIVE_RIGHT, READ);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        // Sous-page de la rubrique « Personnes et sensibilisation » (MantraAwarenessFeature).
        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------ Synchronisation.

    /**
     * Lit Mantra et met à jour les formations, les participations, l'avancement des personnes et
     * les campagnes d'hameçonnage. Chaque liste est indépendante : une liste en échec n'empêche pas
     * les autres, et rien n'est supprimé d'après une lecture incomplète.
     *
     * @return array<string, array<string, mixed>> bilan par liste (items, complete, error, ...)
     */
    public static function synchronize(?MantraClient $client = null): array
    {
        global $CFG_GLPI;

        $client ??= MantraConfig::client();
        self::$matches = [];
        self::$trainings = [];
        $entity = MantraConfig::entityId();
        $language = Rules::language((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $steps = [];

        $auth = $client->authenticate();
        if ($auth !== '') {
            foreach (array_keys(MantraClient::ENDPOINTS) as $key) {
                $steps[$key] = ['items' => 0, 'complete' => false, 'error' => $auth];
            }
            MantraConfig::setLastRun($steps);

            return $steps;
        }

        $lessons = $client->fetchAll('lessons', ['language' => $language]);
        $threshold = (int) round((float) ($lessons['meta']['min_score_to_pass'] ?? 0));
        $created = 0;
        foreach ($lessons['items'] as $item) {
            $lesson = Rules::lesson($item);
            if ($lesson !== null) {
                $created += self::ensureTraining($lesson, $threshold, $entity)['created'] ? 1 : 0;
            }
        }
        $steps['lessons'] = [
            'items' => count($lessons['items']), 'complete' => $lessons['complete'], 'error' => $lessons['error'],
            'created' => $created,
        ];

        $steps['users'] = self::syncUsers($client->fetchAll('users'), $entity);
        $progress = $client->fetchAll('progress', ['language' => $language]);
        if ($threshold === 0) {
            $threshold = (int) round((float) ($progress['meta']['min_score_to_pass'] ?? 0));
        }
        $steps['progress'] = self::syncProgress($progress, $threshold, $entity);
        $steps['simulations'] = self::syncSimulations($client->fetchAll('simulations'), $entity);

        MantraConfig::setLastRun($steps);

        return $steps;
    }

    /** Utilisateur GLPI d'une adresse Mantra (0 si aucun, plusieurs ou hors de l'entité). */
    private static function match(string $email, int $entity): int
    {
        $key = mb_strtolower(trim($email));

        return self::$matches[$key] ??= PhishingResult::matchUser(trim($email), $entity, true);
    }

    /**
     * Correspondance d'une leçon ou d'un mois.
     *
     * @return array<string, mixed>|null
     */
    private static function link(string $kind, string $key): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => MantraTables::LINKS,
            'WHERE' => ['kind' => $kind, 'external_key' => $key],
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    }

    private static function saveLink(string $kind, string $key, int $itemsId, string $fingerprint = ''): void
    {
        global $DB;

        $values = [
            'items_id' => $itemsId, 'fingerprint' => $fingerprint, 'date_sync' => date('Y-m-d H:i:s'),
        ];
        $existing = self::link($kind, $key);
        if ($existing === null) {
            $DB->insert(MantraTables::LINKS, ['kind' => $kind, 'external_key' => $key] + $values);
        } else {
            $DB->update(MantraTables::LINKS, $values, ['id' => (int) $existing['id']]);
        }
    }

    /**
     * Formation du plugin d'une leçon Mantra : créée au premier passage (formation en ligne, notée
     * sur 100), nom et seuil tenus à jour ensuite ; recréée si elle a été supprimée dans GLPI.
     *
     * @param array{lesson_id: int, name: string, mandatory: bool, deprecated: bool} $lesson
     * @return array{id: int, created: bool}
     */
    private static function ensureTraining(array $lesson, int $threshold, int $entity): array
    {
        global $DB;

        if (isset(self::$trainings[$lesson['lesson_id']])) {
            return ['id' => self::$trainings[$lesson['lesson_id']], 'created' => false];
        }
        $key = (string) $lesson['lesson_id'];
        $now = date('Y-m-d H:i:s');
        $link = self::link(self::KIND_LESSON, $key);
        $training = new Training();
        if ($link !== null && $training->getFromDB((int) $link['items_id'])) {
            $changes = [];
            if ((string) $training->fields['title'] !== $lesson['name']) {
                $changes['title'] = $lesson['name'];
            }
            if ($threshold > 0 && (int) ($training->fields['pass_threshold'] ?? 0) !== min(100, $threshold)) {
                $changes['pass_threshold'] = min(100, $threshold);
            }
            if ($changes !== []) {
                $DB->update(Training::getTable(), $changes + ['date_mod' => $now], ['id' => (int) $link['items_id']]);
            }

            self::$trainings[$lesson['lesson_id']] = (int) $link['items_id'];

            return ['id' => (int) $link['items_id'], 'created' => false];
        }
        $DB->insert(Training::getTable(), [
            'entities_id'           => $entity,
            'is_recursive'          => 1,
            'title'                 => $lesson['name'],
            'description'           => sprintf('%s (lesson_id %d)', Rules::TOOL, $lesson['lesson_id']),
            'format'                => 'e_learning',
            'target_audience'       => Rules::TOOL,
            'is_mandatory'          => $lesson['mandatory'] ? 1 : 0,
            'renewal_period_months' => 0,
            'max_score'             => 100,
            'pass_threshold'        => min(100, max(0, $threshold)),
            'date_creation'         => $now,
            'date_mod'              => $now,
        ]);
        $id = (int) $DB->insertId();
        self::saveLink(self::KIND_LESSON, $key, $id);
        self::$trainings[$lesson['lesson_id']] = $id;
        Log::history(
            $id,
            Training::class,
            [0, '', __('Created by the Mantra synchronization', 'grcmanager')],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );

        return ['id' => $id, 'created' => true];
    }

    /**
     * Avancement global des personnes (/awareness/users) : une ligne par personne, rapprochée ou non.
     * Après une lecture complète, les personnes que Mantra ne renvoie plus sont retirées.
     *
     * @param array{items: list<array<string, mixed>>, meta: array<string, mixed>, total: int,
     *     complete: bool, error: string} $fetch
     * @return array<string, mixed>
     */
    private static function syncUsers(array $fetch, int $entity): array
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $matched = 0;
        $unmatched = 0;
        $kept = [];
        foreach ($fetch['items'] as $item) {
            $user = Rules::awarenessUser($item);
            if ($user === null) {
                continue;
            }
            $usersId = self::match($user['email'], $entity);
            $values = [
                'entities_id'                => $entity,
                'is_recursive'               => 1,
                'users_id'                   => $usersId,
                'identifier'                 => $usersId > 0 ? '' : PhishingRules::safeIdentifier($user['email']),
                'mantra_user_id'             => $user['mantra_user_id'],
                'status'                     => $user['status'],
                'subscribed_count'           => $user['subscribed'],
                'completed_subscribed_count' => $user['completed_subscribed'],
                'completed_count'            => $user['completed'],
                'last_activity_date'         => $user['last_activity'],
                'last_completion_date'       => $user['last_completion'],
                'date_sync'                  => $now,
            ];
            $existing = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => MantraTables::USERS,
                'WHERE'  => $user['mantra_user_id'] > 0
                    ? ['mantra_user_id' => $user['mantra_user_id']]
                    : ($usersId > 0 ? ['users_id' => $usersId] : ['identifier' => $values['identifier']]),
                'LIMIT'  => 1,
            ])->current();
            if (is_array($existing)) {
                $DB->update(MantraTables::USERS, $values, ['id' => (int) $existing['id']]);
                $kept[] = (int) $existing['id'];
            } else {
                $DB->insert(MantraTables::USERS, $values);
                $kept[] = (int) $DB->insertId();
            }
            if ($usersId > 0) {
                $matched++;
            } else {
                $unmatched++;
            }
        }
        if ($fetch['complete']) {
            $DB->delete(MantraTables::USERS, $kept === [] ? ['id' => ['>', 0]] : ['NOT' => ['id' => $kept]]);
        }

        return [
            'items' => count($fetch['items']), 'complete' => $fetch['complete'], 'error' => $fetch['error'],
            'matched' => $matched, 'unmatched' => $unmatched,
        ];
    }

    /**
     * Progression par personne et par leçon (/awareness/lesson-progress) vers les participations
     * aux formations. Après une lecture complète, les participations d'une formation Mantra que
     * Mantra ne renvoie plus sont retirées (la formation est tenue par la synchronisation).
     *
     * @param array{items: list<array<string, mixed>>, meta: array<string, mixed>, total: int,
     *     complete: bool, error: string} $fetch
     * @return array<string, mixed>
     */
    private static function syncProgress(array $fetch, int $threshold, int $entity): array
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $byTraining = [];
        $matched = 0;
        $unmatched = 0;
        foreach ($fetch['items'] as $item) {
            $participation = Rules::participation($item);
            $lessonId = (int) ($item['lesson_id'] ?? 0);
            if ($participation === null || $lessonId <= 0) {
                continue;
            }
            $usersId = self::match((string) ($item['email'] ?? ''), $entity);
            if ($usersId === 0) {
                $unmatched++;
                continue;
            }
            $lesson = Rules::lesson([
                'lesson_id'          => $lessonId,
                'name'               => (string) ($item['lesson_name'] ?? ''),
                'subscription_scope' => 'user',
            ]);
            if ($lesson === null) {
                continue;
            }
            $trainingId = self::ensureTraining($lesson, $threshold, $entity)['id'];
            $byTraining[$trainingId][$usersId] = $participation;
            $matched++;
        }

        foreach ($byTraining as $trainingId => $participations) {
            $existing = [];
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'users_id'],
                    'FROM'   => Training::PARTICIPANTS_TABLE,
                    'WHERE'  => ['plugin_grcmanager_trainings_id' => $trainingId],
                ]) as $row
            ) {
                $existing[(int) $row['users_id']] = (int) $row['id'];
            }
            foreach ($participations as $usersId => $participation) {
                if (isset($existing[$usersId])) {
                    $DB->update(Training::PARTICIPANTS_TABLE, $participation, ['id' => $existing[$usersId]]);
                } else {
                    $DB->insert(Training::PARTICIPANTS_TABLE, [
                        'plugin_grcmanager_trainings_id' => $trainingId,
                        'users_id'                       => $usersId,
                        'date_creation'                  => $now,
                    ] + $participation);
                }
            }
        }
        if ($fetch['complete']) {
            foreach (self::linkedIds(self::KIND_LESSON) as $trainingId) {
                $keep = array_keys($byTraining[$trainingId] ?? []);
                $where = ['plugin_grcmanager_trainings_id' => $trainingId];
                if ($keep !== []) {
                    $where['NOT'] = ['users_id' => $keep];
                }
                $DB->delete(Training::PARTICIPANTS_TABLE, $where);
            }
        }

        return [
            'items' => count($fetch['items']), 'complete' => $fetch['complete'], 'error' => $fetch['error'],
            'matched' => $matched, 'unmatched' => $unmatched,
        ];
    }

    /**
     * Simulations d'hameçonnage (/simulations), une campagne du plugin par mois d'envoi, importée
     * comme un fichier CSV (PhishingResult::import()). Un mois inchangé n'est pas réimporté ; une
     * campagne dont les résultats individuels ont été supprimés (conservation) ne l'est plus, et un
     * mois déjà au-delà de la durée de conservation n'est pas créé.
     *
     * @param array{items: list<array<string, mixed>>, meta: array<string, mixed>, total: int,
     *     complete: bool, error: string} $fetch
     * @return array<string, mixed>
     */
    private static function syncSimulations(array $fetch, int $entity): array
    {
        global $DB;

        $limit = PhishingRules::retentionLimit(PhishingCampaign::retentionMonths(), date('Y-m-d'));
        $imported = 0;
        $created = 0;
        $matched = 0;
        $unmatched = 0;
        foreach (Rules::groupByMonth($fetch['items']) as $month => $group) {
            $fingerprint = Rules::fingerprint($group['rows']);
            $link = self::link(self::KIND_MONTH, $month);
            $campaign = new PhishingCampaign();
            $exists = $link !== null && $campaign->getFromDB((int) $link['items_id']);
            if ($exists && !empty($campaign->fields['date_anonymized'])) {
                continue;
            }
            if ($exists && $link !== null && (string) $link['fingerprint'] === $fingerprint) {
                continue;
            }
            if (!$exists) {
                if ($limit !== null && $month . '-31' < $limit) {
                    continue;
                }
                $now = date('Y-m-d H:i:s');
                $DB->insert(PhishingTables::CAMPAIGNS, [
                    'entities_id'   => $entity,
                    'is_recursive'  => 1,
                    'name'          => Rules::CAMPAIGN_PREFIX . $month,
                    'campaign_date' => $group['first'],
                    'tool'          => Rules::TOOL,
                    'date_creation' => $now,
                    'date_mod'      => $now,
                ]);
                $campaign = new PhishingCampaign();
                if (!$campaign->getFromDB((int) $DB->insertId())) {
                    continue;
                }
                $created++;
            }
            $DB->update(PhishingTables::CAMPAIGNS, [
                'scenario' => mb_substr(implode(', ', $group['templates']), 0, 60000),
            ], ['id' => (int) $campaign->fields['id']]);
            $result = PhishingResult::import($campaign, $group['rows'], Rules::mappingFor(), Rules::TOOL . ' API');
            self::saveLink(self::KIND_MONTH, $month, (int) $campaign->fields['id'], $fingerprint);
            $imported++;
            $matched += $result['matched'];
            $unmatched += $result['unmatched'];
        }

        return [
            'items' => count($fetch['items']), 'complete' => $fetch['complete'], 'error' => $fetch['error'],
            'campaigns' => $imported, 'created' => $created, 'matched' => $matched, 'unmatched' => $unmatched,
        ];
    }

    /**
     * Formations (leçons) ou campagnes (mois) tenues par le connecteur.
     *
     * @return list<int>
     */
    public static function linkedIds(string $kind): array
    {
        global $DB;

        if (!$DB->tableExists(MantraTables::LINKS)) {
            return [];
        }
        $ids = [];
        $request = ['SELECT' => ['items_id'], 'FROM' => MantraTables::LINKS, 'WHERE' => ['kind' => $kind]];
        foreach ($DB->request($request) as $row) {
            $ids[] = (int) $row['items_id'];
        }

        return $ids;
    }

    // ------------------------------------------------------------------ Tâche automatique.

    /**
     * @return array<string, string>
     */
    public static function cronInfo(string $name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Mantra: reads the awareness training and the phishing simulations (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronMantrasync(CronTask $task): int
    {
        if (!MantraConfig::isEnabled() || !MantraConfig::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize();
        $volume = 0;
        foreach ($steps as $key => $step) {
            $volume += (int) ($step['items'] ?? 0);
            if ((string) ($step['error'] ?? '') !== '') {
                // Code d'erreur seulement : jamais le secret.
                $task->log('Mantra ' . $key . ': ' . (string) $step['error']);
            }
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /** La tâche automatique suit l'interrupteur du connecteur et sa fréquence. */
    public static function syncCron(bool $enabled, ?int $frequency = null): void
    {
        $task = new CronTask();
        if (!$task->getFromDBbyName(self::class, self::CRON_NAME)) {
            return;
        }
        $values = ['id' => (int) $task->fields['id']];
        $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
        if ((int) $task->fields['state'] !== CronTask::STATE_RUNNING && (int) $task->fields['state'] !== $state) {
            $values['state'] = $state;
        }
        if ($frequency !== null && (int) $task->fields['frequency'] !== Rules::normalizeFrequency($frequency)) {
            $values['frequency'] = Rules::normalizeFrequency($frequency);
        }
        if (count($values) > 1) {
            $task->update($values);
        }
    }

    /**
     * État de la tâche automatique : active, fréquence (secondes) et lien.
     *
     * @return array{active: bool, frequency: int, url: string}
     */
    public static function cronState(): array
    {
        $task = new CronTask();
        if (!$task->getFromDBbyName(self::class, self::CRON_NAME)) {
            return ['active' => false, 'frequency' => Rules::DEFAULT_FREQUENCY, 'url' => ''];
        }

        return [
            'active'    => (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'frequency' => (int) $task->fields['frequency'],
            'url'       => CronTask::getFormURLWithID((int) $task->fields['id']),
        ];
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function statusInfos(): array
    {
        return [
            'on_track'    => [
                'label' => __('On track', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-circle-check',
            ],
            'not_started' => [
                'label' => __('Not started', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-hourglass',
            ],
            'drop_off'    => [
                'label' => __('Dropped off', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-trending-down',
            ],
            'not_set_up'  => [
                'label' => __('Not set up in Mantra', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-user-off',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function stepLabels(): array
    {
        return [
            'lessons'     => __('Lessons', 'grcmanager'),
            'users'       => __('People followed', 'grcmanager'),
            'progress'    => __('Progress by lesson', 'grcmanager'),
            'simulations' => __('Phishing simulations', 'grcmanager'),
        ];
    }

    public static function errorLabel(string $error): string
    {
        return match ($error) {
            MantraClient::ERROR_CONFIG       => __('The connection to Mantra is not configured.', 'grcmanager'),
            MantraClient::ERROR_UNAUTHORIZED => __('Mantra refused the client ID or the client secret.', 'grcmanager'),
            MantraClient::ERROR_FORBIDDEN    => __(
                'Mantra refused access to this company with these credentials.',
                'grcmanager'
            ),
            MantraClient::ERROR_NOT_FOUND    => __('Mantra has no data of this kind for this company.', 'grcmanager'),
            MantraClient::ERROR_COMPANY      => __(
                'Enter the company ID: these credentials give access to several companies, or not to the one '
                    . 'entered.',
                'grcmanager'
            ),
            MantraClient::ERROR_UNAVAILABLE  => __(
                'Mantra is temporarily unavailable; the next synchronization will try again.',
                'grcmanager'
            ),
            MantraClient::ERROR_RATE_LIMITED => __(
                'Mantra asks to slow down; the next synchronization will try again.',
                'grcmanager'
            ),
            MantraClient::ERROR_INTERNAL     => __(
                'The address of Mantra is internal and internal addresses are not allowed.',
                'grcmanager'
            ),
            MantraClient::ERROR_INVALID      => __('Mantra sent an unexpected answer.', 'grcmanager'),
            MantraClient::ERROR_UNREACHABLE  => __(
                'Mantra could not be reached (network, proxy or timeout).',
                'grcmanager'
            ),
            default                          => __('Mantra returned an error.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Personnes suivies dans les entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    private static function visibleUsers(): array
    {
        global $DB;

        if (!$DB->tableExists(MantraTables::USERS)) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => MantraTables::USERS,
                'WHERE' => EntityPerimeter::criteria(MantraTables::USERS),
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Synthèse : personnes par statut, taux moyen de réalisation, non rapprochées.
     *
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        $byStatus = array_fill_keys(Rules::USER_STATUSES, 0);
        $matched = 0;
        $unmatched = 0;
        $subscribed = 0;
        $completed = 0;
        foreach (self::visibleUsers() as $row) {
            if ((int) $row['users_id'] === 0) {
                $unmatched++;
                continue;
            }
            $matched++;
            if (isset($byStatus[(string) $row['status']])) {
                $byStatus[(string) $row['status']]++;
            }
            $subscribed += (int) $row['subscribed_count'];
            $completed += (int) $row['completed_subscribed_count'];
        }
        $statuses = [];
        foreach (self::statusInfos() as $status => $info) {
            $statuses[] = $info + ['key' => $status, 'count' => $byStatus[$status]];
        }

        return [
            'matched'   => $matched,
            'unmatched' => $unmatched,
            'statuses'  => $statuses,
            'rate'      => Rules::completionRate($completed, $subscribed),
        ];
    }

    /**
     * Personnes à accompagner (décrochage ou pas commencé) ou non rapprochées, avec le droit du détail.
     *
     * @return array{follow: list<array<string, mixed>>, unmatched: list<string>}
     */
    public static function detailRows(): array
    {
        if (!self::canSeeDetail()) {
            return ['follow' => [], 'unmatched' => []];
        }
        $follow = [];
        $unmatched = [];
        $infos = self::statusInfos();
        foreach (self::visibleUsers() as $row) {
            if ((int) $row['users_id'] === 0) {
                $unmatched[] = (string) $row['identifier'];
                continue;
            }
            if (!in_array((string) $row['status'], ['drop_off', 'not_started'], true)) {
                continue;
            }
            $follow[] = [
                'name'   => getUserName((int) $row['users_id']),
                'url'    => User::getFormURLWithID((int) $row['users_id'])
                    . '&forcetab=' . rawurlencode(self::class . '$1'),
                'status' => $infos[(string) $row['status']],
                'rate'   => Rules::completionRate(
                    (int) $row['completed_subscribed_count'],
                    (int) $row['subscribed_count']
                ),
                'last'   => $row['last_activity_date'] !== null
                    ? Html::convDate((string) $row['last_activity_date']) : '',
            ];
        }
        usort($follow, static fn (array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
        sort($unmatched);

        return [
            'follow'    => array_slice($follow, 0, self::MAX_ROWS),
            'unmatched' => array_slice($unmatched, 0, self::MAX_ROWS),
        ];
    }

    /**
     * Formations tenues par le connecteur, dans les entités de la session, avec leur taux.
     *
     * @return list<array<string, mixed>>
     */
    public static function trainingRows(): array
    {
        global $DB;

        $ids = self::linkedIds(self::KIND_LESSON);
        if ($ids === []) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Training::getTable(),
                'WHERE' => ['id' => $ids] + EntityPerimeter::criteria(Training::getTable()),
                'ORDER' => 'title',
                'LIMIT' => self::MAX_ROWS,
            ]) as $training
        ) {
            $done = 0;
            $total = 0;
            foreach (Training::getParticipants((int) $training['id']) as $participant) {
                $total++;
                $done += $participant['completion_status'] === 'completed' ? 1 : 0;
            }
            $rows[] = [
                'title' => (string) $training['title'],
                'url'   => Training::getFormURLWithID((int) $training['id']),
                'total' => $total,
                'done'  => $done,
                'rate'  => $total > 0 ? round(100 * $done / $total, 1) : null,
            ];
        }

        return $rows;
    }

    /**
     * Campagnes mensuelles tenues par le connecteur (taux masqués comme sur la tendance).
     *
     * @return list<array<string, mixed>>
     */
    public static function campaignRows(): array
    {
        $ids = self::linkedIds(self::KIND_MONTH);
        if ($ids === [] || !PhishingCampaign::canView()) {
            return [];
        }

        return array_values(array_reverse(array_filter(
            PhishingCampaign::trendRows(),
            static fn (array $row): bool => in_array((int) $row['id'], $ids, true)
        )));
    }

    /**
     * Données de la page de suivi.
     *
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $run = MantraConfig::lastRun();
        $steps = [];
        foreach ($run['steps'] ?? [] as $key => $step) {
            $steps[] = [
                'label' => self::stepLabels()[$key] ?? (string) $key,
                'items' => (int) ($step['items'] ?? 0),
                'error' => (string) ($step['error'] ?? '') !== '' ? self::errorLabel((string) $step['error']) : '',
                'complete' => !empty($step['complete']),
            ];
        }

        return [
            'configured'  => MantraConfig::isConfigured(),
            'enabled'     => MantraConfig::isEnabled(),
            'can_manage'  => self::canManage(),
            'can_detail'  => self::canSeeDetail(),
            'last_run'    => $run !== null ? Html::convDateTime((string) $run['date']) : '',
            'steps'       => $steps,
            'summary'     => self::summary(),
            'detail'      => self::detailRows(),
            'trainings'   => self::trainingRows(),
            'campaigns'   => self::campaignRows(),
            'action_url'  => self::getSearchURL(),
            'config_path' => sprintf(
                '%s > %s > %s > %s',
                __('Setup'),
                __('Plugins'),
                Menu::getMenuName(),
                __('Connectors', 'grcmanager')
            ),
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/mantra_page.html.twig', self::pageData());
    }

    // ------------------------------------------------------------------ Onglet de la fiche utilisateur.

    /**
     * Données de l'onglet d'une personne : avancement, leçons et (droit du détail) simulations.
     *
     * @return array<string, mixed>|null null sans donnée Mantra visible
     */
    public static function userData(int $usersId): ?array
    {
        global $DB;

        if ($usersId <= 0 || !self::canView() || !$DB->tableExists(MantraTables::USERS)) {
            return null;
        }
        $row = $DB->request([
            'FROM'  => MantraTables::USERS,
            'WHERE' => ['users_id' => $usersId] + EntityPerimeter::criteria(MantraTables::USERS),
            'LIMIT' => 1,
        ])->current();
        $lessons = [];
        $trainingIds = self::linkedIds(self::KIND_LESSON);
        if ($trainingIds !== []) {
            $statuses = Training::getCompletionStatuses();
            $participants = Training::PARTICIPANTS_TABLE;
            $trainings = Training::getTable();
            $results = Training::getAssessmentResults();
            foreach (
                $DB->request([
                    'SELECT'     => [
                        $participants . '.completion_status', $participants . '.completion_date',
                        $participants . '.assessment_result', $participants . '.score',
                        $trainings . '.id', $trainings . '.title',
                    ],
                    'FROM'       => $participants,
                    'INNER JOIN' => [
                        $trainings => [
                            'FKEY' => [$participants => 'plugin_grcmanager_trainings_id', $trainings => 'id'],
                        ],
                    ],
                    'WHERE'      => [$participants . '.users_id' => $usersId, $trainings . '.id' => $trainingIds]
                        + EntityPerimeter::criteria($trainings),
                    'ORDER'      => $trainings . '.title',
                ]) as $lesson
            ) {
                $lessons[] = [
                    'title'  => (string) $lesson['title'],
                    'url'    => Training::getFormURLWithID((int) $lesson['id']),
                    'status' => (string) $lesson['completion_status'],
                    'status_label' => $statuses[(string) $lesson['completion_status']] ?? '',
                    'result' => (string) $lesson['assessment_result'],
                    'result_label' => $results[(string) $lesson['assessment_result']] ?? '',
                    'date'   => $lesson['completion_date'] !== null
                        ? Html::convDate((string) $lesson['completion_date']) : '',
                    'score'  => $lesson['score'] !== null ? (float) $lesson['score'] : null,
                ];
            }
        }
        $simulations = [];
        $campaignIds = self::linkedIds(self::KIND_MONTH);
        $results = PhishingTables::RESULTS;
        $campaigns = PhishingTables::CAMPAIGNS;
        if (self::canSeeDetail() && $campaignIds !== []) {
            foreach (
                $DB->request([
                    'SELECT'     => [$results . '.*', $campaigns . '.name', $campaigns . '.campaign_date'],
                    'FROM'       => $results,
                    'INNER JOIN' => [
                        $campaigns => ['FKEY' => [$results => PhishingCampaign::FK, $campaigns => 'id']],
                    ],
                    'WHERE'      => [$results . '.users_id' => $usersId, $campaigns . '.id' => $campaignIds]
                        + EntityPerimeter::criteria($campaigns),
                    'ORDER'      => [$campaigns . '.campaign_date DESC', $campaigns . '.id DESC'],
                ]) as $result
            ) {
                $steps = [];
                foreach (PhishingRules::STEPS as $step) {
                    $steps[$step] = !empty($result['is_' . $step]);
                }
                $simulations[] = [
                    'name' => (string) $result['name'],
                    'url'  => PhishingCampaign::getFormURLWithID((int) $result[PhishingCampaign::FK]),
                    'date' => $result['campaign_date'] !== null
                        ? Html::convDate((string) $result['campaign_date']) : '',
                ] + $steps;
            }
        }
        if (!is_array($row) && $lessons === [] && $simulations === []) {
            return null;
        }
        $status = is_array($row) ? (string) $row['status'] : '';

        return [
            'status'      => self::statusInfos()[$status] ?? null,
            'subscribed'  => is_array($row) ? (int) $row['subscribed_count'] : null,
            'completed_subscribed' => is_array($row) ? (int) $row['completed_subscribed_count'] : null,
            'completed'   => is_array($row) ? (int) $row['completed_count'] : null,
            'rate'        => is_array($row)
                ? Rules::completionRate((int) $row['completed_subscribed_count'], (int) $row['subscribed_count'])
                : null,
            'last_activity'   => is_array($row) && $row['last_activity_date'] !== null
                ? Html::convDate((string) $row['last_activity_date']) : '',
            'last_completion' => is_array($row) && $row['last_completion_date'] !== null
                ? Html::convDate((string) $row['last_completion_date']) : '',
            'date_sync'   => is_array($row) && $row['date_sync'] !== null
                ? Html::convDateTime((string) $row['date_sync']) : '',
            'lessons'     => $lessons,
            'simulations' => $simulations,
            'can_detail'  => self::canSeeDetail(),
            'page_url'    => self::getSearchURL(),
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof User || $item->isNewItem() || !self::canView()) {
            return '';
        }
        if (self::userData((int) $item->getID()) === null) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof User || !self::canView() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/mantra_user_tab.html.twig', [
            'data'     => self::userData((int) $item->getID()),
            'statuses' => self::statusInfos(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Tableau de bord.

    /**
     * Carte : personnes en décrochage dans Mantra (entités de la session), 0 sans droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dropOffCard(array $params = []): array
    {
        $count = 0;
        if (self::canView()) {
            foreach (self::visibleUsers() as $row) {
                $count += (int) $row['users_id'] > 0 && (string) $row['status'] === 'drop_off' ? 1 : 0;
            }
        }

        return [
            'number' => $count,
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('People dropping off their awareness training (Mantra)', 'grcmanager'),
            'icon'   => 'ti ti-trending-down',
        ];
    }

    /**
     * Carte : taux moyen de réalisation des leçons attribuées dans Mantra (%), 0 sans droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function completionCard(array $params = []): array
    {
        $rate = self::canView() ? self::summary()['rate'] : null;

        return [
            'number' => $rate !== null ? (int) round($rate) : 0,
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('Awareness lessons completed (Mantra) (%)', 'grcmanager'),
            'icon'   => 'ti ti-school',
        ];
    }
}
