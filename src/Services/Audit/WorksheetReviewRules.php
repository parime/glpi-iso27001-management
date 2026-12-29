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

namespace GlpiPlugin\Grcmanager\Services\Audit;

/**
 * Issue #1905 : relecture des feuilles de travail d'un audit (PHP pur, testé seul). Une feuille de
 * travail est une ligne renseignée de la grille d'audit.
 *
 * Séparation des rôles : qui a contribué au contenu d'une feuille (le préparateur, premier à la
 * renseigner, ou toute personne qui l'a complétée ensuite) ne peut jamais la valider, même si
 * quelqu'un d'autre l'a modifiée après lui. Une feuille validée est figée jusqu'à sa réouverture.
 */
final class WorksheetReviewRules
{
    public const EVENT_PREPARED = 'prepared';
    public const EVENT_REVIEWED = 'reviewed';
    public const EVENT_REOPENED = 'reopened';

    public const STATE_TODO = 'todo';
    public const STATE_TO_REVIEW = 'to_review';
    public const STATE_REVIEWED = 'reviewed';

    public const REFUSED_ALREADY = 'already';
    public const REFUSED_EMPTY = 'empty';
    public const REFUSED_NO_PREPARER = 'no_preparer';
    public const REFUSED_IMPERSONATION = 'impersonation';
    public const REFUSED_PREPARER = 'preparer';
    public const REFUSED_AUDITEE = 'auditee';
    public const REFUSED_TEAM = 'team';
    public const REFUSED_CHANGED = 'changed';

    /** Travail de l'auditeur : le renseigner fait de la personne une contributrice de la feuille. */
    private const WORK_FIELDS = ['evidence', 'result', 'comment', 'plugin_grcmanager_nonconformities_id'];

    /** Préparation de la grille : libre tant que la feuille n'est pas renseignée. */
    private const PLAN_FIELDS = ['question', 'users_id_auditee', 'code', 'label'];

    /**
     * Dans le doute (date ou relecteur seul renseigné), la feuille est tenue pour validée, donc figée.
     *
     * @param array<string, mixed> $line
     */
    public static function isReviewed(array $line): bool
    {
        return (string) ($line['date_review'] ?? '') !== '' || (int) ($line['users_id_reviewer'] ?? 0) > 0;
    }

    /**
     * La feuille a un contenu à relire : un résultat, ou un commentaire qui dit pourquoi le point n'a
     * pas été audité.
     *
     * @param array<string, mixed> $line
     */
    public static function isFilled(array $line): bool
    {
        return ChecklistRules::isAudited((string) ($line['result'] ?? ''))
            || trim((string) ($line['comment'] ?? '')) !== '';
    }

    /**
     * @param array<string, mixed> $line
     */
    public static function state(array $line): string
    {
        if (self::isReviewed($line)) {
            return self::STATE_REVIEWED;
        }

        return self::isFilled($line) ? self::STATE_TO_REVIEW : self::STATE_TODO;
    }

    /**
     * L'enregistrement fait-il de son auteur un contributeur ? Oui s'il change le travail de
     * l'auditeur (résultat, preuves, commentaire, constat, documents), ou quoi que ce soit sur une
     * feuille déjà renseignée. Écrire la question ou choisir l'audité avant l'audit ne compte pas :
     * la personne qui prépare la grille peut ensuite relire les feuilles.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after  champs enregistrés (ceux absents n'ont pas changé)
     * @param list<int>            $documentsBefore
     * @param list<int>            $documentsAfter
     */
    public static function isContribution(
        array $before,
        array $after,
        array $documentsBefore,
        array $documentsAfter
    ): bool {
        $changed = static function (array $fields) use ($before, $after): bool {
            foreach ($fields as $field) {
                if (
                    array_key_exists($field, $after)
                    && (string) ($before[$field] ?? '') !== (string) ($after[$field] ?? '')
                ) {
                    return true;
                }
            }

            return false;
        };
        if ($changed(self::WORK_FIELDS) || self::ids($documentsBefore) !== self::ids($documentsAfter)) {
            return true;
        }

        return self::isFilled($before) && $changed(self::PLAN_FIELDS);
    }

    /**
     * Empreinte du contenu montré au relecteur : la validation est refusée si la feuille a changé
     * depuis l'affichage de la page.
     *
     * @param array<string, mixed> $line
     * @param list<int>            $documents
     */
    public static function fingerprint(array $line, array $documents): string
    {
        $content = [(string) ($line['id'] ?? '')];
        foreach ([...self::WORK_FIELDS, ...self::PLAN_FIELDS] as $field) {
            $content[] = (string) ($line[$field] ?? '');
        }
        $content[] = implode(',', self::ids($documents));

        return hash('sha256', (string) json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Pourquoi cette personne ne peut pas valider la feuille ; null si elle le peut.
     *
     * @param array<string, mixed> $line
     * @param list<int>            $contributors   personnes qui ont renseigné la feuille
     * @param bool                 $inTeam         auditeur ou responsable de l'audit, pas un audité
     * @param bool                 $impersonating  session ouverte sous l'identité d'un autre
     */
    public static function refusal(
        array $line,
        array $contributors,
        int $usersId,
        bool $inTeam,
        bool $impersonating
    ): ?string {
        return match (true) {
            self::isReviewed($line)                     => self::REFUSED_ALREADY,
            !self::isFilled($line)                      => self::REFUSED_EMPTY,
            $contributors === []                        => self::REFUSED_NO_PREPARER,
            $usersId <= 0, !$inTeam                     => self::REFUSED_TEAM,
            $impersonating                              => self::REFUSED_IMPERSONATION,
            in_array($usersId, $contributors, true)     => self::REFUSED_PREPARER,
            (int) ($line['users_id_auditee'] ?? 0) === $usersId => self::REFUSED_AUDITEE,
            default                                     => null,
        };
    }

    /** Clôture d'un audit : passage à « Terminé », quel que soit le statut de départ. */
    public static function isClosure(string $oldStatus, string $newStatus): bool
    {
        return $newStatus === 'completed' && $oldStatus !== 'completed';
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }
}
