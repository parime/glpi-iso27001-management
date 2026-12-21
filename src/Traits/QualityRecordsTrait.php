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

namespace GlpiPlugin\Grcmanager\Traits;

use Html;
use Log;
use Session;

/**
 * Issue #1691 : enregistrements datés rattachés à une fiche d'un registre qualité (revues et
 * modifications d'un dossier de conception, pertes et dommages d'un bien confié) : lecture, ajout
 * journalisé dans l'historique de la fiche, suppression limitée à la fiche, purge avec la fiche et
 * traitement des envois add_record / delete_record de la fiche.
 *
 * La classe fournit FK (colonne de la fiche dans la table des enregistrements), recordsTable(),
 * recordsDateField() (tri, du plus récent au plus ancien), addRecord() et recordAddedMessage() ;
 * refuse() et handleFormRequest() viennent de QualityRegisterTrait.
 */
trait QualityRecordsTrait
{
    abstract protected static function recordsTable(): string;

    abstract protected static function recordsDateField(): string;

    /** Message affiché après l'ajout d'un enregistrement. */
    abstract protected static function recordAddedMessage(): string;

    /**
     * Ajoute un enregistrement (droit de modification vérifié par l'appelant).
     *
     * @param array<string, mixed> $input
     * @return int identifiant, 0 si refusé (message affiché)
     */
    abstract public static function addRecord(self $parent, array $input): int;

    /**
     * Enregistrements de la fiche, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function records(int $parentId): array
    {
        global $DB;

        if ($parentId <= 0) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => static::recordsTable(),
                'WHERE' => [self::FK => $parentId],
                'ORDER' => [static::recordsDateField() . ' DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Enregistre une ligne vérifiée, avec la fiche, l'auteur et la date, et la note dans l'historique de
     * la fiche ($summary).
     *
     * @param array<string, mixed> $row
     */
    private static function insertRecord(self $parent, array $row, string $summary): int
    {
        global $DB;

        $DB->insert(static::recordsTable(), $row + [
            self::FK        => (int) $parent->getID(),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
        $recordId = (int) $DB->insertId();
        Log::history((int) $parent->getID(), self::class, [0, '', $summary], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);

        return $recordId;
    }

    /**
     * Refuse un enregistrement : messages des erreurs $errors, lus dans $labels.
     *
     * @param list<string> $errors
     * @param array<string, string> $labels
     */
    private static function refuseRecord(array $errors, array $labels): int
    {
        self::refuse(implode(' ', array_map(static fn (string $error): string => $labels[$error], $errors)));

        return 0;
    }

    /** Supprime un enregistrement de la fiche (droit de modification vérifié par l'appelant). */
    public static function deleteRecord(self $parent, int $recordId): bool
    {
        global $DB;

        if ($recordId <= 0) {
            return false;
        }

        return (bool) $DB->delete(static::recordsTable(), ['id' => $recordId, self::FK => (int) $parent->getID()]);
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(static::recordsTable(), [self::FK => (int) $this->getID()]);
    }

    /**
     * Envois de la fiche : enregistrements (ajout, suppression), sinon ceux du registre
     * (QualityRegisterTrait). Droit ET entité de la fiche visée (check) pour chaque écriture ; jeton
     * CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $displayOptions
     */
    public static function handleRequest(array $post, array $displayOptions): void
    {
        if (isset($post['add_record']) || isset($post['delete_record'])) {
            $parent = new self();
            $parent->check((int) ($post['id'] ?? 0), UPDATE);
            if (isset($post['add_record'])) {
                if (static::addRecord($parent, $post) > 0) {
                    Session::addMessageAfterRedirect(htmlescape(static::recordAddedMessage()));
                }
            } else {
                self::deleteRecord($parent, (int) ($post['records_id'] ?? 0));
            }
            Html::back();
        }
        self::handleFormRequest($post, $displayOptions);
    }
}
