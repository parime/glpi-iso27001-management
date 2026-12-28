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

use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use Session;

/**
 * Issue #1895 : enregistrement d'une liste de contrôle d'un produit du Cyber Resilience Act, une ligne par
 * point (statut, justification, document joint au produit) : exigences de l'Annexe I (CraAssessment) et
 * documentation technique de l'annexe VII (CraTechnicalFile).
 */
trait CraChecklistTrait
{
    /**
     * Crée ou met à jour les points envoyés. Un point refusé garde sa valeur précédente.
     *
     * @param list<string> $codes
     * @param array<mixed> $input code => [status, justification, documents_id]
     * @param array<string, array<string, mixed>> $existing lignes enregistrées, par code
     * @param callable(string, mixed, string): ?string $check code de l'erreur, null si la saisie convient
     * @return list<array{code: string, error: string}> refus
     */
    private static function saveChecklist(
        string $table,
        int $productId,
        array $codes,
        array $input,
        array $existing,
        callable $check
    ): array {
        global $DB;

        $documents = CraProduct::documentsOf($productId);
        $userId = (int) Session::getLoginUserID();
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $refused = [];
        foreach ($codes as $code) {
            $values = $input[$code] ?? null;
            if (!is_array($values)) {
                continue;
            }
            $status = $values['status'] ?? '';
            $justification = is_scalar($values['justification'] ?? null) ? (string) $values['justification'] : '';
            $justification = mb_substr(trim($justification), 0, 5000);
            $documentId = max(0, (int) ($values['documents_id'] ?? 0));
            $error = $check($code, $status, $justification);
            if ($error === null && $documentId > 0 && !isset($documents[$documentId])) {
                $error = 'document';
            }
            if ($error !== null) {
                $refused[] = ['code' => $code, 'error' => $error];
                continue;
            }
            $fields = [
                'status'        => (string) $status,
                'justification' => $justification,
                'documents_id'  => $documentId,
            ];
            $before = $existing[$code] ?? null;
            if ($before !== null) {
                $unchanged = (string) $before['status'] === $fields['status']
                    && (string) ($before['justification'] ?? '') === $fields['justification']
                    && (int) $before['documents_id'] === $fields['documents_id'];
                if (!$unchanged) {
                    $DB->update(
                        $table,
                        $fields + ['users_id' => $userId, 'date_mod' => $now],
                        ['id' => (int) $before['id']]
                    );
                }
                continue;
            }
            $empty = $fields['status'] === CraRules::STATUS_NOT_ASSESSED && $fields['justification'] === '';
            if ($empty && $documentId === 0) {
                continue;
            }
            $DB->insert($table, $fields + [
                'plugin_grcmanager_craproducts_id' => $productId,
                'code'                             => $code,
                'users_id'                         => $userId,
                'date_mod'                         => $now,
            ]);
        }

        return $refused;
    }
}
