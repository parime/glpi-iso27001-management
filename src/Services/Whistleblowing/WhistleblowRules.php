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

namespace GlpiPlugin\Grcmanager\Services\Whistleblowing;

/**
 * Issue #1441 : règles du canal de signalement anonyme, sans base de données (testées unitairement).
 *
 * - Code de suivi : 20 octets de random_bytes() écrits en base 32 (32 caractères, 160 bits), remis
 *   une seule fois à l'auteur ; seule son empreinte SHA-256 est gardée. L'entropie rend une
 *   empreinte lente inutile : aucune recherche exhaustive n'est possible.
 * - Délais de la directive (UE) 2019/1937, article 9 : accusé de réception sous 7 jours ; retour
 *   d'information sous 3 mois à compter de l'accusé de réception, ou, à défaut, de la fin du délai
 *   de 7 jours. Le point de départ retenu est le plus tôt des deux (un accusé tardif ne repousse pas
 *   l'échéance).
 * - Limitation de débit : fenêtre d'une heure ; l'adresse IP n'entre dans un compteur que sous la
 *   forme d'un HMAC avec un sel aléatoire renouvelé à chaque fenêtre et jamais conservé ensuite.
 */
final class WhistleblowRules
{
    public const CODE_BYTES = 20;
    public const CODE_LENGTH = 32;
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const HASH_PREFIX = 'grcmanager-whistleblow|';

    public const STATUS_RECEIVED = 'received';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [self::STATUS_RECEIVED, self::STATUS_ACKNOWLEDGED, self::STATUS_CLOSED];

    public const CATEGORY_SECURITY = 'security';
    public const CATEGORY_FRAUD = 'fraud';
    public const CATEGORY_HARASSMENT = 'harassment';
    public const CATEGORY_PRIVACY = 'privacy';
    public const CATEGORY_SAFETY = 'safety';
    public const CATEGORY_OTHER = 'other';
    public const CATEGORIES = [
        self::CATEGORY_SECURITY, self::CATEGORY_FRAUD, self::CATEGORY_HARASSMENT, self::CATEGORY_PRIVACY,
        self::CATEGORY_SAFETY, self::CATEGORY_OTHER,
    ];

    public const OUTCOME_SUBSTANTIATED = 'substantiated';
    public const OUTCOME_UNSUBSTANTIATED = 'unsubstantiated';
    public const OUTCOME_OUT_OF_SCOPE = 'out_of_scope';
    public const OUTCOMES = [self::OUTCOME_SUBSTANTIATED, self::OUTCOME_UNSUBSTANTIATED, self::OUTCOME_OUT_OF_SCOPE];

    public const DIRECTION_REPORTER = 'reporter';
    public const DIRECTION_HANDLER = 'handler';

    public const MAX_SUBJECT = 255;
    public const MAX_TEXT = 10000;
    public const MAX_MESSAGES = 200;

    public const ACK_DAYS = 7;
    public const FEEDBACK_MONTHS = 3;
    /** Échéance proche : badge orange dans les derniers jours. */
    public const SOON_DAYS = 2;
    public const FEEDBACK_SOON_DAYS = 14;

    public const DEADLINE_DONE = 'done';
    public const DEADLINE_DONE_LATE = 'done_late';
    public const DEADLINE_ON_TIME = 'on_time';
    public const DEADLINE_SOON = 'soon';
    public const DEADLINE_OVERDUE = 'overdue';

    public const ERROR_SUBJECT_REQUIRED = 'subject_required';
    public const ERROR_SUBJECT_TOO_LONG = 'subject_too_long';
    public const ERROR_TEXT_REQUIRED = 'text_required';
    public const ERROR_TEXT_TOO_LONG = 'text_too_long';
    public const ERROR_CATEGORY = 'category';

    /** Fenêtre des compteurs et durée de vie du sel des adresses IP. */
    public const WINDOW_SECONDS = 3600;
    /** Limites par fenêtre d'une heure. */
    public const LIMIT_IP_REQUESTS = 120;
    public const LIMIT_IP_SUBMIT = 10;
    /** Tous auteurs confondus : au-delà, un signalement est accepté mais marqué « à modérer ». */
    public const LIMIT_GLOBAL_SUBMIT = 60;
    /** Refus au-delà, pour protéger l'espace disque (textes de 10 000 caractères au plus). */
    public const LIMIT_GLOBAL_CEILING = 1000;
    public const LIMIT_IP_BAD_CODE = 10;
    public const LIMIT_GLOBAL_BAD_CODE = 200;
    public const LIMIT_CODE_MESSAGES = 20;

    /** Nouveau code de suivi, en clair : il n'est montré qu'une fois, à l'auteur. */
    public static function generateCode(): string
    {
        $bytes = random_bytes(self::CODE_BYTES);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $code = '';
        foreach (str_split($bits, 5) as $chunk) {
            $code .= self::BASE32[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $code;
    }

    /** Code saisi (minuscules, espaces, tirets tolérés) ramené à sa forme canonique, ou null. */
    public static function normalizeCode(mixed $code): ?string
    {
        if (!is_string($code) || strlen($code) > 80) {
            return null;
        }
        $clean = strtoupper((string) preg_replace('/[\s\-]+/', '', $code));

        return preg_match('/^[A-Z2-7]{' . self::CODE_LENGTH . '}$/D', $clean) === 1 ? $clean : null;
    }

    /** Code groupé par 4 pour être recopié sans erreur. */
    public static function formatCode(string $code): string
    {
        return implode('-', str_split($code, 4));
    }

    /** Empreinte gardée en base (jamais le code). */
    public static function hashCode(string $normalizedCode): string
    {
        return hash('sha256', self::HASH_PREFIX . $normalizedCode);
    }

    /** Comparaison en temps constant d'une empreinte lue en base et de celle du code saisi. */
    public static function sameHash(string $stored, string $computed): bool
    {
        return strlen($stored) === 64 && hash_equals($stored, $computed);
    }

    public static function normalizeCategory(mixed $category): ?string
    {
        return is_string($category) && in_array($category, self::CATEGORIES, true) ? $category : null;
    }

    public static function normalizeOutcome(mixed $outcome): ?string
    {
        return is_string($outcome) && in_array($outcome, self::OUTCOMES, true) ? $outcome : null;
    }

    /** Texte reçu : chaîne, espaces de bord retirés, caractères de contrôle ôtés (sauf sauts de ligne). */
    public static function cleanText(mixed $text): string
    {
        if (!is_string($text)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text));
    }

    /** Erreur d'un nouveau signalement, ou null. */
    public static function reportError(mixed $category, string $subject, string $text): ?string
    {
        if (self::normalizeCategory($category) === null) {
            return self::ERROR_CATEGORY;
        }
        if ($subject === '') {
            return self::ERROR_SUBJECT_REQUIRED;
        }
        if (mb_strlen($subject) > self::MAX_SUBJECT) {
            return self::ERROR_SUBJECT_TOO_LONG;
        }

        return self::messageError($text);
    }

    /** Champ du formulaire public concerné par une erreur, ou une chaîne vide (issue #663). */
    public static function errorField(string $error): string
    {
        return match ($error) {
            self::ERROR_CATEGORY                                        => 'category',
            self::ERROR_SUBJECT_REQUIRED, self::ERROR_SUBJECT_TOO_LONG => 'name',
            self::ERROR_TEXT_REQUIRED, self::ERROR_TEXT_TOO_LONG       => 'content',
            default                                                     => '',
        };
    }

    /** Erreur d'un message (auteur ou gestionnaire), ou null. */
    public static function messageError(string $text): ?string
    {
        if ($text === '') {
            return self::ERROR_TEXT_REQUIRED;
        }

        return mb_strlen($text) > self::MAX_TEXT ? self::ERROR_TEXT_TOO_LONG : null;
    }

    /**
     * Date du jour (Y-m-d), sans heure : seule date écrite par la page publique (réception, messages de
     * l'auteur). Une heure à la minute se rapprocherait des journaux du serveur web, du proxy ou du
     * réseau de l'organisation, et désignerait l'auteur ; le jour suffit aux délais de la directive.
     */
    public static function publicDate(?int $time = null): string
    {
        return date('Y-m-d', $time ?? time());
    }

    /**
     * Date limite de l'accusé de réception : fin du 7e jour après le jour de réception (Y-m-d H:i:s).
     * Les délais se comptent en jours : la réception n'a pas d'heure.
     */
    public static function acknowledgementDue(string $received): string
    {
        return self::endOfDay(self::dayOf($received), '+' . self::ACK_DAYS . ' days');
    }

    /**
     * Date limite du retour d'information : fin du jour, 3 mois après l'accusé de réception, ou après la
     * fin du délai de 7 jours si l'accusé est tardif ou absent (Y-m-d H:i:s).
     */
    public static function feedbackDue(string $received, ?string $acknowledged): string
    {
        $start = date('Y-m-d', (int) strtotime(self::dayOf($received) . ' +' . self::ACK_DAYS . ' days'));
        if ($acknowledged !== null && $acknowledged !== '' && self::dayOf($acknowledged) < $start) {
            $start = self::dayOf($acknowledged);
        }

        return self::endOfDay($start, '+' . self::FEEDBACK_MONTHS . ' months');
    }

    private static function dayOf(string $date): string
    {
        return date('Y-m-d', (int) strtotime($date));
    }

    private static function endOfDay(string $day, string $shift): string
    {
        return date('Y-m-d', (int) strtotime($day . ' ' . $shift)) . ' 23:59:59';
    }

    /**
     * État d'une échéance : faite (à temps ou en retard), à l'heure, proche ou dépassée.
     */
    public static function deadlineState(string $due, ?string $done, string $now, int $soonDays): string
    {
        if ($done !== null && $done !== '') {
            return strtotime($done) <= strtotime($due) ? self::DEADLINE_DONE : self::DEADLINE_DONE_LATE;
        }
        if (strtotime($now) > strtotime($due)) {
            return self::DEADLINE_OVERDUE;
        }

        $soon = strtotime($now) > strtotime($due . ' -' . $soonDays . ' days');

        return $soon ? self::DEADLINE_SOON : self::DEADLINE_ON_TIME;
    }

    /**
     * Deux échéances d'un signalement (accusé de réception, retour d'information).
     *
     * @param array<string, mixed> $row
     * @return array{ack_due: string, ack_state: string, feedback_due: string, feedback_state: string}
     */
    public static function deadlines(array $row, string $now): array
    {
        $received = (string) ($row['date_creation'] ?? $now);
        $acknowledged = self::dateOrNull($row['date_acknowledged'] ?? null);
        $feedback = self::dateOrNull($row['date_feedback'] ?? null);
        $ackDue = self::acknowledgementDue($received);
        $feedbackDue = self::feedbackDue($received, $acknowledged);

        return [
            'ack_due'        => $ackDue,
            'ack_state'      => self::deadlineState($ackDue, $acknowledged, $now, self::SOON_DAYS),
            'feedback_due'   => $feedbackDue,
            'feedback_state' => self::deadlineState($feedbackDue, $feedback, $now, self::FEEDBACK_SOON_DAYS),
        ];
    }

    /**
     * Ordre de la liste : ouverts d'abord, échéance dépassée en tête, puis du plus ancien au plus récent.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function sortForHandlers(array $rows, string $now): array
    {
        $rank = static function (array $row) use ($now): int {
            if (($row['status'] ?? '') === self::STATUS_CLOSED) {
                return 3;
            }
            $deadlines = self::deadlines($row, $now);

            $states = [$deadlines['ack_state'], $deadlines['feedback_state']];

            return in_array(self::DEADLINE_OVERDUE, $states, true) ? 0 : 1;
        };
        usort($rows, static function (array $a, array $b) use ($rank): int {
            return [$rank($a), (string) ($a['date_creation'] ?? ''), (int) ($a['id'] ?? 0)]
                <=> [$rank($b), (string) ($b['date_creation'] ?? ''), (int) ($b['id'] ?? 0)];
        });

        return $rows;
    }

    /**
     * Compteur d'une fenêtre : nouvelle fenêtre si la précédente est écoulée.
     *
     * @param array<string, mixed>|null $row
     * @return array{hits: int, window_start: string, allowed: bool}
     */
    public static function throttle(?array $row, string $now, int $limit): array
    {
        $start = (string) ($row['window_start'] ?? '');
        if ($row === null || $start === '' || (int) strtotime($start) + self::WINDOW_SECONDS <= (int) strtotime($now)) {
            return ['hits' => 1, 'window_start' => $now, 'allowed' => $limit >= 1];
        }
        $hits = (int) ($row['hits'] ?? 0) + 1;

        return ['hits' => $hits, 'window_start' => $start, 'allowed' => $hits <= $limit];
    }

    /** Le sel courant est-il périmé (absent, ou plus vieux que la fenêtre) ? */
    public static function saltExpired(?string $saltStart, string $now): bool
    {
        return $saltStart === null || $saltStart === ''
            || (int) strtotime($saltStart) + self::WINDOW_SECONDS <= (int) strtotime($now);
    }

    /**
     * Clé de compteur d'une adresse IP : HMAC avec le sel de la fenêtre. Sans le sel, détruit à la
     * fenêtre suivante, l'adresse ne peut plus être retrouvée, même par essai de toutes les adresses.
     */
    public static function ipBucket(string $kind, string $ip, string $salt): string
    {
        return $kind . '|' . hash_hmac('sha256', $ip, $salt);
    }

    /** Empreinte stockée d'une clé de compteur (colonne de 64 caractères). */
    public static function bucketHash(string $key): string
    {
        return hash('sha256', self::HASH_PREFIX . $key);
    }

    private static function dateOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
