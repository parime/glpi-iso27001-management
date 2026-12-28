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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use Session;

/**
 * Issue #1901 : rapport ou revue d'un accord de service. L'élément prend l'entité de son accord et n'en
 * change plus ; une fois figé (rapport émis, revue close), il n'est plus ni modifié ni supprimé, quel que
 * soit le chemin (fiche, actions en masse, API).
 */
trait ServiceAgreementRecordTrait
{
    use FrameworkGatedRegisterTrait;
    use ServiceAgreementFormTrait;

    /** Mise à jour décidée par le plugin en cours : voir updateInternally(). */
    private bool $internalUpdate = false;

    /** Statut d'un élément figé. */
    abstract public static function frozenStatus(): string;

    /** Champs que seul le plugin écrit (émission, clôture). @return list<string> */
    abstract protected static function internalFields(): array;

    /**
     * Saisie vérifiée et remise en forme ; false (avec un message) si elle est refusée.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    abstract private function checkInput(array $input, bool $isAdd, ServiceAgreement $agreement): array|false;

    public static function isModuleEnabled(): bool
    {
        return ServiceAgreement::isModuleEnabled();
    }

    public function isFrozen(): bool
    {
        return (string) ($this->fields['status'] ?? '') === static::frozenStatus();
    }

    public function canUpdateItem(): bool
    {
        return !$this->isFrozen() && (bool) parent::canUpdateItem();
    }

    public function canDeleteItem(): bool
    {
        return !$this->isFrozen() && (bool) parent::canDeleteItem();
    }

    public function canPurgeItem(): bool
    {
        return !$this->isFrozen() && (bool) parent::canPurgeItem();
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- crochet de CommonDBTM
    public function pre_deleteItem()
    {
        return $this->isFrozen() ? self::refuse(self::frozenMessage()) : true;
    }

    private static function frozenMessage(): string
    {
        return __('This document is final: it can no longer be changed or deleted.', 'grcmanager');
    }

    public function agreement(): ?ServiceAgreement
    {
        $agreement = new ServiceAgreement();

        return $agreement->getFromDB((int) ($this->fields[ServiceAgreement::FK] ?? 0)) ? $agreement : null;
    }

    public function prepareInputForAdd($input)
    {
        $agreement = new ServiceAgreement();
        $agreementId = (int) ($input[ServiceAgreement::FK] ?? 0);
        // Le droit de modifier l'accord, donc son client, est exigé.
        $allowed = EntityPerimeter::hasSession()
            ? $agreementId > 0 && (bool) $agreement->can($agreementId, UPDATE)
            : $agreement->getFromDB($agreementId);
        if (!$allowed) {
            return self::refuse(__('Choose a service agreement you can change.', 'grcmanager'));
        }
        $input = array_diff_key($input, array_flip(static::internalFields()));
        $input[ServiceAgreement::FK] = $agreementId;
        $input['entities_id'] = (int) $agreement->fields['entities_id'];
        $input['is_recursive'] = 0;
        $input['users_id'] = (int) Session::getLoginUserID();

        return $this->checkInput($input, true, $agreement);
    }

    public function prepareInputForUpdate($input)
    {
        if ($this->internalUpdate) {
            return $input;
        }
        if ($this->isFrozen()) {
            return self::refuse(self::frozenMessage());
        }
        $agreement = $this->agreement();
        if ($agreement === null) {
            return self::refuse(__('Service agreement not found.', 'grcmanager'));
        }
        $fixed = [ServiceAgreement::FK, 'entities_id', 'is_recursive', 'users_id', ...static::internalFields()];

        return $this->checkInput(array_diff_key($input, array_flip($fixed)), false, $agreement);
    }

    /**
     * Écrit les champs réservés au plugin (statut, données figées). L'indicateur est porté par l'objet :
     * rien dans une saisie ne peut l'imiter.
     *
     * @param array<string, mixed> $values
     */
    private function updateInternally(array $values): bool
    {
        $this->internalUpdate = true;
        try {
            return (bool) $this->update(['id' => (int) $this->getID()] + $values);
        } finally {
            $this->internalUpdate = false;
        }
    }

    /** Accord reçu dans l'adresse, repris seulement si la personne peut le modifier ; sinon 0. */
    private static function presetAgreement(int $agreementId): int
    {
        return isset(ServiceAgreement::editableChoices()[$agreementId]) ? $agreementId : 0;
    }

    /** Date la plus récente des éléments figés d'un accord, null s'il n'y en a pas. */
    public static function lastFrozenDate(int $agreementId, string $dateField): ?string
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => [$dateField],
            'FROM'   => static::getTable(),
            'WHERE'  => [ServiceAgreement::FK => $agreementId, 'status' => static::frozenStatus()],
            'ORDER'  => $dateField . ' DESC',
            'LIMIT'  => 1,
        ])->current();

        return Rules::date($row[$dateField] ?? null);
    }

    /**
     * Éléments d'un accord, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(int $agreementId, string $dateField): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => static::getTable(),
            'WHERE' => [ServiceAgreement::FK => $agreementId],
            'ORDER' => [$dateField . ' DESC', 'id DESC'],
        ]), false));
    }

    /** Onglet de la fiche de l'accord : nombre d'éléments. */
    private static function agreementTab(ServiceAgreement $agreement): string
    {
        if ($agreement->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            static::getTypeName(Session::getPluralNumber()),
            countElementsInTable(static::getTable(), [ServiceAgreement::FK => (int) $agreement->getID()]),
            ServiceAgreement::class,
            static::getIcon()
        );
    }

    /** Liste des éléments de l'accord, dans l'onglet de sa fiche ; droits vérifiés ici. */
    private static function showAgreementTab(ServiceAgreement $agreement, string $template, string $dateField): bool
    {
        $id = (int) $agreement->getID();
        if (!self::canView() || $agreement->isNewItem() || !$agreement->can($id, READ)) {
            return false;
        }
        $rows = [];
        foreach (self::rowsOf($id, $dateField) as $row) {
            $rows[] = $row + [
                'url'          => static::getFormURLWithID((int) $row['id']),
                'status_label' => static::statusLabels()[$row['status']] ?? '',
                'status_style' => Rules::statusStyle((string) $row['status']),
            ];
        }
        TemplateRenderer::getInstance()->display($template, [
            'agreement' => $agreement,
            'rows'      => $rows,
            'add_url'   => (bool) $agreement->can($id, UPDATE) && self::canCreate()
                ? static::getFormURL() . '?' . ServiceAgreement::FK . '=' . $id : '',
        ]);

        return true;
    }

    /** Données figées, ou null. @return array<string, mixed>|null */
    private function frozenData(): ?array
    {
        $data = $this->isFrozen() ? json_decode((string) ($this->fields['data'] ?? ''), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Contexte commun aux fiches et aux PDF : l'accord et son client, sans nommer un client illisible.
     *
     * @return array<string, mixed>
     */
    private function agreementContext(?ServiceAgreement $agreement): array
    {
        if ($agreement === null) {
            return ['agreement_name' => '', 'agreement_url' => '', 'customer' => ''];
        }

        return [
            'agreement_name' => (string) $agreement->fields['name'],
            'agreement_url'  => ServiceAgreement::getFormURLWithID((int) $agreement->getID()),
            'customer'       => ServiceAgreement::customerLink($agreement->customerSnapshot())['name'],
        ];
    }
}
