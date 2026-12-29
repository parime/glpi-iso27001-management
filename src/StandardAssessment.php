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

use Document;
use GlpiPlugin\Grcmanager\Install\StandardAssessmentTables;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use Session;

/**
 * Issue #1880 : évaluation des exigences d'une norme suivie, par entité, commune à toutes les normes
 * qui ont un catalogue (lecture et écriture en base ; les droits sont ceux de StandardRequirements).
 *
 * Même modèle que la SoA et que les référentiels personnalisés : l'entité racine tient toujours son
 * évaluation ; une autre entité suit celle de l'entité parente la plus proche tant qu'elle n'a pas
 * créé la sienne. Une évaluation n'est modifiable que par qui a accès à son entité.
 */
final class StandardAssessment
{
    public const ERROR_DOCUMENT = 'document';

    /** Entité dont l'évaluation de la norme s'applique à l'entité $entityId. */
    public static function followedEntity(string $standard, int $entityId): int
    {
        global $DB;

        $own = [0];
        foreach (
            $DB->request([
                'SELECT'   => ['entities_id'],
                'DISTINCT' => true,
                'FROM'     => StandardAssessmentTables::TABLE,
                'WHERE'    => ['standard' => $standard],
            ]) as $row
        ) {
            $own[] = (int) $row['entities_id'];
        }

        return PerimeterRules::soaEntity(PerimeterRules::chain($entityId, EntityPerimeter::parents()), $own);
    }

    /**
     * Évaluation enregistrée de l'entité, par numéro d'exigence.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rows(string $standard, int $entityId): array
    {
        global $DB;

        $rows = [];
        $where = ['standard' => $standard, 'entities_id' => $entityId];
        foreach ($DB->request(['FROM' => StandardAssessmentTables::TABLE, 'WHERE' => $where]) as $row) {
            $rows[(string) $row['code']] = $row;
        }

        return $rows;
    }

    /** La session a-t-elle accès à l'entité qui tient l'évaluation ? */
    public static function canReachEntity(int $entityId): bool
    {
        return !EntityPerimeter::hasSession() || (bool) Session::haveAccessToEntity($entityId);
    }

    /**
     * Enregistre l'évaluation d'une exigence. La preuve n'est changée que pour un document que la
     * session peut lire.
     *
     * @param list<string> $codes exigences du catalogue
     * @param array<string, mixed> $input code, status, comment, documents_id
     * @return string|null code du refus (Rules::ERROR_*, ERROR_DOCUMENT), null si c'est enregistré
     */
    public static function save(string $standard, int $entityId, array $codes, array $input): ?string
    {
        global $DB;

        $code = $input['code'] ?? '';
        $status = $input['status'] ?? null;
        $comment = Rules::comment($input['comment'] ?? '');
        $error = Rules::check($codes, $code, $status, $comment);
        if ($error !== null) {
            return $error;
        }
        $key = ['entities_id' => $entityId, 'standard' => $standard, 'code' => (string) $code];
        $previous = $DB->request(['FROM' => StandardAssessmentTables::TABLE, 'WHERE' => $key])->current();
        $before = (int) ($previous['documents_id'] ?? 0);
        $documentId = max(0, (int) ($input['documents_id'] ?? $before));
        if (FormPreset::isHidden(Document::class, $before)) {
            // Preuve enregistrée que la personne ne peut pas lire : gardée.
            $documentId = $before;
        }
        if ($documentId > 0 && $documentId !== $before && !(new Document())->can($documentId, READ)) {
            return self::ERROR_DOCUMENT;
        }
        $DB->updateOrInsert(StandardAssessmentTables::TABLE, $key + [
            'status'        => (string) $status,
            'comment'       => $comment,
            'documents_id'  => $documentId,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $previous['date_creation'] ?? self::now(),
            'date_mod'      => self::now(),
        ], $key);

        return null;
    }

    /**
     * Crée l'évaluation propre de l'entité à partir de celle qu'elle suivait. Sans effet si elle en
     * tient déjà une.
     *
     * @param list<string> $codes exigences du catalogue
     */
    public static function createOwn(string $standard, int $entityId, array $codes): bool
    {
        global $DB;

        $followed = self::followedEntity($standard, $entityId);
        if ($followed === $entityId) {
            return false;
        }
        $source = self::rows($standard, $followed);
        foreach ($codes as $code) {
            $DB->insert(StandardAssessmentTables::TABLE, [
                'entities_id'   => $entityId,
                'standard'      => $standard,
                'code'          => $code,
                'status'        => Rules::status($source[$code]['status'] ?? ''),
                'comment'       => (string) ($source[$code]['comment'] ?? ''),
                'documents_id'  => (int) ($source[$code]['documents_id'] ?? 0),
                'users_id'      => (int) Session::getLoginUserID(),
                'date_creation' => self::now(),
                'date_mod'      => self::now(),
            ]);
        }

        return true;
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }
}
