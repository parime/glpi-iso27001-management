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

use Config;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\ThrottleCounter;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use Html;

/**
 * Issue #1441 : canal de signalement anonyme, côté public (front/whistleblowing.php, sans session
 * GLPI) et réglages (configuration du plugin, onglet Général, WhistleblowingBlock).
 *
 * Anonymat : rien de ce qui est écrit en base ne désigne l'auteur. Pas d'adresse IP, pas d'agent
 * utilisateur, pas d'identifiant de session ni de compte ; pas d'écriture dans le journal d'audit
 * du plugin (qui garde l'adresse IP) ni dans l'historique de GLPI (insertions directes, sans
 * CommonDBTM::add() ni ses crochets). Le code de suivi n'est gardé qu'en empreinte et ne passe
 * jamais dans une adresse (envoyé par formulaire POST, absent des journaux du serveur web).
 */
final class WhistleblowChannel
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'whistleblowing_enabled';
    public const ENTITY_KEY = 'whistleblowing_entity';
    public const INTRO_KEY = 'whistleblowing_intro';
    public const MAX_INTRO = 2000;

    /** Événements des avis groupés adressés aux gestionnaires du canal (nombre et lien, sans contenu). */
    public const RECEIVED_EVENT = 'whistleblow_received';
    public const MESSAGE_EVENT = 'whistleblow_message';

    /** Nom affiché dans le journal d'audit. */
    public static function getTypeName(int $nb = 0): string
    {
        return __('Anonymous alert channel', 'grcmanager');
    }

    /**
     * @return array{enabled: bool, entities_id: int, intro: string}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [
            self::ENABLED_KEY, self::ENTITY_KEY, self::INTRO_KEY,
        ]);

        return [
            'enabled'     => !empty($values[self::ENABLED_KEY]),
            'entities_id' => max(0, (int) ($values[self::ENTITY_KEY] ?? 0)),
            'intro'       => mb_substr(Rules::cleanText($values[self::INTRO_KEY] ?? ''), 0, self::MAX_INTRO),
        ];
    }

    public static function isEnabled(): bool
    {
        return self::settings()['enabled'];
    }

    /**
     * Enregistre les réglages (droit de configuration de GLPI contrôlé par l'appelant) ; message
     * d'erreur ou null.
     *
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): ?string
    {
        $entityId = max(0, (int) ($input[self::ENTITY_KEY] ?? 0));
        if (!array_key_exists($entityId, self::entityChoices())) {
            return __('Choose an entity you have access to.', 'grcmanager');
        }
        $intro = Rules::cleanText($input[self::INTRO_KEY] ?? '');
        if (mb_strlen($intro) > self::MAX_INTRO) {
            return sprintf(__('The text is too long (%d characters at most).', 'grcmanager'), self::MAX_INTRO);
        }
        $values = [
            self::ENABLED_KEY => empty($input[self::ENABLED_KEY]) ? 0 : 1,
            self::ENTITY_KEY  => $entityId,
            self::INTRO_KEY   => $intro,
        ];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
        AuditLog::record('config_change', self::class, 0, 0, 'success', [
            self::ENABLED_KEY => $values[self::ENABLED_KEY], self::ENTITY_KEY => $entityId,
        ]);

        return null;
    }

    /**
     * Entités de la session qui peuvent recevoir les signalements.
     *
     * @return array<int, string>
     */
    public static function entityChoices(): array
    {
        global $DB;

        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'completename'],
                'FROM'   => 'glpi_entities',
                'WHERE'  => getEntitiesRestrictCriteria('glpi_entities', 'id', '', false),
                'ORDER'  => 'completename',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['completename'];
        }

        return $choices;
    }

    /** Adresse de la page publique, à communiquer aux personnes qui peuvent signaler. */
    public static function publicURL(): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . '/plugins/grcmanager/front/whistleblowing.php';
    }

    /**
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            Rules::CATEGORY_SECURITY   => __(
                'Information security (data leak, intrusion, misuse of access)',
                'grcmanager'
            ),
            Rules::CATEGORY_FRAUD      => __('Fraud, corruption or conflict of interest', 'grcmanager'),
            Rules::CATEGORY_HARASSMENT => __('Harassment or discrimination', 'grcmanager'),
            Rules::CATEGORY_PRIVACY    => __('Personal data protection', 'grcmanager'),
            Rules::CATEGORY_SAFETY     => __('Health, safety or environment', 'grcmanager'),
            Rules::CATEGORY_OTHER      => __('Other breach of a law or of an internal rule', 'grcmanager'),
        ];
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            Rules::ERROR_CATEGORY         => __('Choose what your report is about.', 'grcmanager'),
            Rules::ERROR_SUBJECT_REQUIRED => __('Give your report a short subject.', 'grcmanager'),
            Rules::ERROR_SUBJECT_TOO_LONG => __('The subject is too long (255 characters at most).', 'grcmanager'),
            Rules::ERROR_TEXT_REQUIRED    => __('Write your message.', 'grcmanager'),
            Rules::ERROR_TEXT_TOO_LONG    => sprintf(
                __('The text is too long (%d characters at most).', 'grcmanager'),
                Rules::MAX_TEXT
            ),
            default                       => __('This action is not possible on this report.', 'grcmanager'),
        };
    }

    /**
     * Compteur de la limitation de débit. $key est une clé globale (« global-submit ») ou une clé
     * d'adresse IP déjà passée par Rules::ipBucket(). Avec $increment faux, lit sans compter.
     */
    public static function hit(string $key, int $limit, bool $increment = true): bool
    {
        // Fenêtres calées sur l'heure ronde : un compteur ne garde jamais la minute d'une visite.
        $now = date('Y-m-d H:00:00');
        $bucket = Rules::bucketHash($key);
        if (!$increment) {
            return ThrottleCounter::count(Tables::THROTTLES, $bucket, $now, Rules::WINDOW_SECONDS) < $limit;
        }

        return ThrottleCounter::hit(Tables::THROTTLES, $bucket, $now, $limit, Rules::WINDOW_SECONDS)['allowed'];
    }

    /**
     * Compteur par adresse IP : l'adresse n'est utilisée qu'en mémoire, pour un HMAC avec le sel de
     * l'heure en cours. Quand l'heure est passée, sel et compteurs sont effacés ensemble.
     */
    public static function hitIp(string $kind, int $limit, bool $increment = true): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        return self::hit(Rules::ipBucket($kind, $ip, self::currentSalt()), $limit, $increment);
    }

    /** Sel de la fenêtre en cours, renouvelé (avec effacement des compteurs) quand elle est passée. */
    public static function currentSalt(): string
    {
        global $DB;

        $now = date('Y-m-d H:00:00');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $row = $DB->request(['FROM' => Tables::SALTS, 'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
            if (
                is_array($row) && strlen((string) $row['salt']) === 64
                && !Rules::saltExpired((string) $row['window_start'], $now)
            ) {
                return (string) $row['salt'];
            }
            self::renewSalt(is_array($row) ? $row : null, $now);
        }

        throw new \RuntimeException('Whistleblowing salt could not be renewed.');
    }

    /**
     * Remplace le sel périmé et efface les compteurs, ensemble et une seule fois : si plusieurs requêtes
     * arrivent au changement d'heure, une seule modifie la ligne, les autres attendent puis relisent le
     * nouveau sel. Aucun compteur de la nouvelle fenêtre n'est donc effacé.
     *
     * @param array<string, mixed>|null $row
     */
    private static function renewSalt(?array $row, string $now): void
    {
        global $DB;

        $fields = ['salt' => bin2hex(random_bytes(32)), 'window_start' => $now];
        $DB->beginTransaction();
        try {
            if ($row === null) {
                // Identifiant fixe : la clé primaire refuse une seconde création simultanée.
                $DB->insert(Tables::SALTS, ['id' => 1] + $fields);
            } else {
                $DB->update(Tables::SALTS, $fields, ['id' => (int) $row['id'], 'salt' => (string) $row['salt']]);
            }
            if ($DB->affectedRows() === 1) {
                $DB->delete(Tables::SALTS, ['id' => ['<>', $row === null ? 1 : (int) $row['id']]]);
                $DB->delete(Tables::THROTTLES, ['id' => ['>', 0]]);
            }
            $DB->commit();
        } catch (\Throwable) {
            $DB->rollBack();
            usleep(random_int(1000, 15000));
        }
    }

    /**
     * Envoi reçu par la page publique, avec ses limites. Une affluence générale ne ferme jamais le canal :
     * au-dessus de la limite commune, le signalement est gardé et marqué « à modérer ». Seuls la limite par
     * adresse et un plafond bien plus haut refusent un envoi.
     *
     * @param array<string, mixed> $input
     * @return array{status: int, code: string, error: string|null}
     */
    public static function receive(array $input): array
    {
        $error = Rules::reportError(
            $input['category'] ?? '',
            Rules::cleanText($input['name'] ?? ''),
            Rules::cleanText($input['content'] ?? '')
        );
        if ($error !== null) {
            return ['status' => 422, 'code' => '', 'error' => $error];
        }
        if (
            !self::hitIp('submit', Rules::LIMIT_IP_SUBMIT)
            || !self::hit('global-ceiling', Rules::LIMIT_GLOBAL_CEILING)
        ) {
            return ['status' => 429, 'code' => '', 'error' => 'limit'];
        }
        $result = self::submit($input, !self::hit('global-submit', Rules::LIMIT_GLOBAL_SUBMIT));

        return ['status' => $result['error'] === null ? 200 : 422] + $result;
    }

    /**
     * Nouveau signalement, dans l'entité réglée. Renvoie le code de suivi en clair (à montrer une
     * seule fois) ou l'erreur.
     *
     * @param array<string, mixed> $input
     * @return array{code: string, error: ?string}
     */
    public static function submit(array $input, bool $toModerate = false): array
    {
        global $DB;

        $category = $input['category'] ?? '';
        $subject = Rules::cleanText($input['name'] ?? '');
        $content = Rules::cleanText($input['content'] ?? '');
        $error = Rules::reportError($category, $subject, $content);
        if ($error !== null) {
            return ['code' => '', 'error' => $error];
        }
        // Jour seul, sans heure : rien à rapprocher des journaux du serveur web (date_mod reste vide
        // jusqu'à la première action d'un gestionnaire).
        $today = Rules::publicDate();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $code = Rules::generateCode();
            $hash = Rules::hashCode($code);
            if ($DB->request(['FROM' => Tables::REPORTS, 'WHERE' => ['code_hash' => $hash]])->count() > 0) {
                continue;
            }
            $DB->insert(Tables::REPORTS, [
                'entities_id'   => self::settings()['entities_id'],
                'category'      => (string) Rules::normalizeCategory($category),
                'name'          => $subject,
                'content'       => $content,
                'code_hash'     => $hash,
                'status'        => Rules::STATUS_RECEIVED,
                'date_creation' => $today,
                // Annoncé aux gestionnaires par l'avis groupé du lendemain (WhistleblowDigest).
                'notify_pending' => 1,
                'is_to_moderate' => $toModerate ? 1 : 0,
            ]);
            if ((int) $DB->insertId() > 0) {
                return ['code' => $code, 'error' => null];
            }
        }

        return ['code' => '', 'error' => 'denied'];
    }

    /**
     * Signalement d'un code de suivi : recherche par empreinte, puis comparaison en temps constant.
     *
     * @return array<string, mixed>|null
     */
    public static function findByCode(mixed $code): ?array
    {
        global $DB;

        $normalized = Rules::normalizeCode($code);
        if ($normalized === null) {
            return null;
        }
        $hash = Rules::hashCode($normalized);
        $row = $DB->request(['FROM' => Tables::REPORTS, 'WHERE' => ['code_hash' => $hash], 'LIMIT' => 1])->current();

        return is_array($row) && Rules::sameHash((string) $row['code_hash'], $hash) ? $row : null;
    }

    /**
     * Message de l'auteur (aucun identifiant) ; code d'erreur ou null.
     *
     * @param array<string, mixed> $report
     */
    public static function addReporterMessage(array $report, mixed $text): ?string
    {
        global $DB;

        $content = Rules::cleanText($text);
        if ((string) $report['status'] === Rules::STATUS_CLOSED) {
            return 'closed';
        }
        $error = Rules::messageError($content);
        if ($error !== null) {
            return $error;
        }
        $reportId = (int) $report['id'];
        if (countElementsInTable(Tables::MESSAGES, [Tables::REPORT_FK => $reportId]) >= Rules::MAX_MESSAGES) {
            return 'denied';
        }
        $DB->insert(Tables::MESSAGES, [
            Tables::REPORT_FK => $reportId,
            'direction'       => Rules::DIRECTION_REPORTER,
            'content'         => $content,
            'is_feedback'     => 0,
            'users_id'        => 0,
            'date_creation'   => Rules::publicDate(),
            'notify_pending'  => 1,
        ]);

        return null;
    }

    /**
     * Messages d'un signalement, du plus ancien au plus récent.
     *
     * @return list<array<string, mixed>>
     */
    public static function messages(int $reportId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::MESSAGES,
                'WHERE' => [Tables::REPORT_FK => $reportId],
                'ORDER' => ['date_creation', 'id'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Données de suivi montrées à l'auteur : statut, dates de réception et d'accusé, échanges. Jamais
     * le nom d'un gestionnaire, l'entité ni l'incident ou le risque créé.
     *
     * @param array<string, mixed> $report
     * @return array<string, mixed>
     */
    public static function followUpData(array $report, string $code): array
    {
        $statuses = WhistleblowReport::statusStyles();
        $style = $statuses[(string) $report['status']] ?? $statuses[Rules::STATUS_RECEIVED];
        $messages = [];
        foreach (self::messages((int) $report['id']) as $message) {
            $fromReporter = $message['direction'] === Rules::DIRECTION_REPORTER;
            $messages[] = [
                'from_reporter' => $fromReporter,
                'author'        => $fromReporter
                    ? __('You', 'grcmanager')
                    : __('Team in charge of reports', 'grcmanager'),
                'date'          => Html::convDate($message['date_creation']),
                'content'       => (string) $message['content'],
                'is_feedback'   => (bool) $message['is_feedback'],
            ];
        }

        return [
            'state'        => 'follow',
            'code'         => $code,
            'name'         => (string) $report['name'],
            'content'      => (string) $report['content'],
            'category'     => self::categoryLabels()[(string) $report['category']] ?? '',
            'received'     => Html::convDate($report['date_creation']),
            'acknowledged' => $report['date_acknowledged'] !== null ? Html::convDate($report['date_acknowledged']) : '',
            'status_label' => $style['public'],
            'status_class' => $style['class'],
            'status_icon'  => $style['icon'],
            'closed'       => (string) $report['status'] === Rules::STATUS_CLOSED,
            'messages'     => $messages,
            'max_text'     => Rules::MAX_TEXT,
        ];
    }

    /** Le canal a-t-il déjà reçu des signalements (le registre reste alors joignable, même fermé) ? */
    public static function hasReports(): bool
    {
        return countElementsInTable(Tables::REPORTS) > 0;
    }
}
