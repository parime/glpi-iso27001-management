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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use Session;

/**
 * Registres nationaux de NIS2 dont la fiche est identifiée par son seul code (ReCyF #599, NIS2
 * Portugal #1255) : création des fiches du catalogue et saisie (applicabilité, état,
 * justification). La classe donne son catalogue (isCatalogCode(), missingRegisterCodes()) et son
 * message de justification. Complète NationalRegisterTrait.
 */
trait NationalCodeRegisterTrait
{
    /** Code présent dans le catalogue du registre. */
    abstract protected static function isCatalogCode(string $code): bool;

    /**
     * Codes du catalogue absents du registre.
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    abstract protected static function missingRegisterCodes(array $existing): array;

    /** Message affiché quand une fiche non applicable n'est pas justifiée. */
    abstract protected static function justificationRequiredMessage(): string;

    /**
     * Crée les fiches absentes du registre de l'entité (tout le catalogue). Rejouable.
     *
     * @return int nombre de fiches créées
     */
    public static function seed(int $entityId): int
    {
        global $DB;

        $existing = [];
        foreach (
            $DB->request([
                'SELECT' => ['code'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['entities_id' => $entityId],
            ]) as $row
        ) {
            $existing[] = (string) $row['code'];
        }
        $created = 0;
        foreach (self::missingRegisterCodes($existing) as $code) {
            $requirement = new self();
            if (
                $requirement->add([
                    'entities_id'           => $entityId,
                    'code'                  => $code,
                    'applicability'         => 'yes',
                    'implementation_status' => 'not_started',
                    '_no_history'           => true,
                ])
            ) {
                $created++;
            }
        }

        return $created;
    }

    public function prepareInputForAdd($input)
    {
        $input['entities_id']  = (int) ($input['entities_id'] ?? EntityPerimeter::activeEntity());
        $input['is_recursive'] = 1;
        if (!self::isCatalogCode((string) ($input['code'] ?? ''))) {
            return false;
        }

        return $this->normalizeInput($input, []);
    }

    public function prepareInputForUpdate($input)
    {
        // Le code (ou numéro) identifie la fiche dans le catalogue et dans le registre de son entité.
        unset($input['code'], $input['entities_id'], $input['is_recursive']);

        return $this->normalizeInput($input, $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current)
    {
        if (array_key_exists('applicability', $input)) {
            $input['applicability'] = AcnRules::normalizeApplicability($input['applicability']);
        }
        if (array_key_exists('implementation_status', $input)) {
            $input['implementation_status'] = AcnRules::normalizeStatus($input['implementation_status']);
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('due_date', $input) && in_array($input['due_date'], ['', null, 'NULL'], true)) {
            $input['due_date'] = 'NULL';
        }
        if (AcnRules::errors(array_merge($current, $input)) !== []) {
            Session::addMessageAfterRedirect(
                htmlescape(self::justificationRequiredMessage()),
                false,
                ERROR
            );

            return false;
        }

        return $input;
    }
}
