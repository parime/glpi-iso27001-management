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

use CommonDBTM;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Compat\Base\SupplierCertificationBase;
use GlpiPlugin\Grcmanager\Install\SupplierCriticalityTables;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Supplier\CertificationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use Log;
use Session;
use Supplier;
use Ticket;

/**
 * Issue #1867 : certifications et pièces de sécurité d'un fournisseur (ISO 27001, HDS, rapport SOC 2,
 * plan d'assurance sécurité, attestation d'assurance...) : périmètre, organisme, numéro, dates,
 * document joint, et couverture du service acheté. Listées dans l'onglet « Sécurité » de la fiche
 * Fournisseur ; la fiche d'une pièce porte ses documents et son historique.
 *
 * Rappel : la tâche automatique des validités de preuves (#145, « evidencereminder ») ouvre un ticket
 * de renouvellement 30 jours avant l'échéance, une fois par date. Rien d'autre n'est modifié.
 *
 * SecNumCloud : la qualification garde son propre cadre et sa propre alerte (issue #1813) ; elle est
 * seulement reprise ici en lecture, sans second rappel.
 *
 * Droits : ceux des risques fournisseurs ; le fournisseur doit être visible dans les entités de la
 * session, et son entité accessible pour écrire.
 */
class SupplierCertification extends SupplierCertificationBase
{
    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    /** Mise à jour décidée par le plugin en cours : voir updateInternally(). */
    private bool $internalUpdate = false;

    /** Table de l'issue #1813, lue seulement si elle est installée. */
    private const SECNUMCLOUD_TABLE = 'glpi_plugin_grcmanager_suppliersecnumclouds';

    public static function getTable($classname = null)
    {
        return SupplierCriticalityTables::CERTIFICATIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Supplier certification', 'Supplier certifications', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-certificate';
    }

    /** Pas de liste propre : les pièces se consultent par fournisseur. */
    public static function getSearchURL($full = true)
    {
        return SupplierCriticality::getSearchURL($full);
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------
    // Droits : ceux du fournisseur
    // ------------------------------------------------------------------

    private function getSupplier(): ?Supplier
    {
        $supplier = new Supplier();
        $id = (int) ($this->fields['suppliers_id'] ?? 0);

        return $id > 0 && $supplier->getFromDB($id) ? $supplier : null;
    }

    public function canViewItem(): bool
    {
        $supplier = $this->getSupplier();

        return $supplier !== null && (bool) $supplier->can($supplier->getID(), READ);
    }

    public function canCreateItem(): bool
    {
        return $this->canWriteSupplier();
    }

    public function canUpdateItem(): bool
    {
        return $this->canWriteSupplier();
    }

    public function canPurgeItem(): bool
    {
        return $this->canWriteSupplier();
    }

    private function canWriteSupplier(): bool
    {
        $supplier = $this->getSupplier();

        return $supplier !== null && SupplierCriticality::canWriteIn($supplier);
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $supplier = new Supplier();
        if (!$supplier->getFromDB((int) ($input['suppliers_id'] ?? 0))) {
            Session::addMessageAfterRedirect(htmlescape(__('Supplier not found.', 'grcmanager')), false, ERROR);

            return false;
        }
        unset($input['tickets_id']);

        return $this->checkInput($input, $supplier);
    }

    /**
     * Mise à jour décidée par le plugin. L'indicateur est porté par l'objet et jamais lu dans les valeurs
     * reçues : un formulaire ou l'API ne peut pas se faire passer pour elle.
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

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $supplier = $this->getSupplier();
        if ($supplier === null) {
            return false;
        }
        // Le fournisseur d'une pièce ne change pas ; le ticket n'est jamais pris d'un formulaire.
        unset($input['suppliers_id']);
        if (!$this->internalUpdate) {
            unset($input['tickets_id']);
        }
        $input = $this->checkInput($input, $supplier);
        if (
            $input !== false && array_key_exists('valid_until', $input)
            && $input['valid_until'] !== CriticalityRules::date($this->fields['valid_until'] ?? null)
        ) {
            // Pièce renouvelée : un nouveau rappel pourra être ouvert le moment venu.
            $input['tickets_id'] = 0;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, Supplier $supplier): array|false
    {
        $merged = $input + ($this->isNewItem() ? [] : $this->fields);
        $errors = Rules::errors($merged);
        if ($errors !== []) {
            $messages = self::errorMessages();
            foreach ($errors as $error) {
                Session::addMessageAfterRedirect(htmlescape($messages[$error]), false, ERROR);
            }

            return false;
        }
        foreach (['name', 'issuer', 'number', 'service'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = WeightedQuestionnaire::cleanText($input[$field], 255);
            }
        }
        foreach (['scope', 'comment'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = WeightedQuestionnaire::cleanText($input[$field]);
            }
        }
        foreach (['issue_date', 'valid_until'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = CriticalityRules::date($input[$field]);
            }
        }
        if (array_key_exists('scope_coverage', $input)) {
            $input['scope_coverage'] = Rules::coverage($input['scope_coverage']);
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        // Entité : toujours celle du fournisseur, jamais celle du formulaire.
        $input['entities_id'] = (int) $supplier->fields['entities_id'];
        $input['is_recursive'] = (int) ($supplier->fields['is_recursive'] ?? 0);

        return $input;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            FormPreset::forget($this, ['suppliers_id', 'type']);
            $this->fields['suppliers_id'] = FormPreset::readableId(
                Supplier::class,
                (int) ($options['suppliers_id'] ?? 0)
            );
            $this->fields['type'] = Rules::type($options['type'] ?? '') ?: 'iso27001';
            $this->fields['scope_coverage'] = Rules::COVERAGE_UNKNOWN;
            $this->fields['users_id'] = (int) Session::getLoginUserID();
        }
        $supplier = $this->getSupplier();
        $ticket = (int) ($this->fields['tickets_id'] ?? 0);
        TemplateRenderer::getInstance()->display('@grcmanager/supplier_certification_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'types'         => self::typeLabels(),
            'coverages'     => self::coverageLabels(),
            'warning_days'  => EvidenceValidity::WARNING_DAYS,
            'supplier_name' => $supplier !== null ? (string) $supplier->getName() : '',
            'supplier_url'  => $supplier !== null ? self::supplierTabUrl($supplier->getID()) : '',
            'ticket_id'     => $ticket,
            'ticket_url'    => $ticket > 0 ? Ticket::getFormURLWithID($ticket) : '',
        ]);

        return true;
    }

    public static function supplierTabUrl(int $suppliersId): string
    {
        return TabLink::forItem(Supplier::class, $suppliersId, SupplierSecurityTab::class);
    }

    public function getName($options = [])
    {
        $type = self::typeLabels()[(string) ($this->fields['type'] ?? '')] ?? '';
        $name = (string) ($this->fields['name'] ?? '');

        return $name !== '' ? $name : $type;
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Pièces de plusieurs fournisseurs, par fournisseur, avec la qualification SecNumCloud (#1813) si
     * elle existe. L'appelant a vérifié que ces fournisseurs sont visibles.
     *
     * @param list<int> $supplierIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function rowsFor(array $supplierIds): array
    {
        global $DB;

        $rows = array_fill_keys($supplierIds, []);
        if ($supplierIds === []) {
            return $rows;
        }
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['suppliers_id' => $supplierIds],
                'ORDER' => ['type', 'valid_until DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[(int) $row['suppliers_id']][] = $row;
        }
        if ($DB->tableExists(self::SECNUMCLOUD_TABLE)) {
            foreach (
                $DB->request([
                    'FROM'  => self::SECNUMCLOUD_TABLE,
                    'WHERE' => ['suppliers_id' => $supplierIds, 'is_qualified' => 1],
                ]) as $row
            ) {
                $qualification = Rules::fromSecNumCloud($row);
                if ($qualification !== null) {
                    $rows[$qualification['suppliers_id']][] = $qualification;
                }
            }
        }

        return $rows;
    }

    /**
     * Cadre « Certifications et pièces de sécurité » de l'onglet Sécurité ; null sans droit ou si le
     * fournisseur n'est pas visible.
     *
     * @return array<string, mixed>|null
     */
    public static function view(int $suppliersId, string $today): ?array
    {
        $supplier = new Supplier();
        if (
            !(bool) SupplierRisk::canView() || $suppliersId <= 0
            || !$supplier->can($suppliersId, READ)
        ) {
            return null;
        }
        $types = self::typeLabels() + [Rules::TYPE_SECNUMCLOUD => 'SecNumCloud'];
        $rows = [];
        foreach (self::rowsFor([$suppliersId])[$suppliersId] as $row) {
            $id = (int) ($row['id'] ?? 0);
            $ticket = (int) ($row['tickets_id'] ?? 0);
            $name = (string) ($row['name'] ?? '');
            $rows[] = [
                'id'          => $id,
                'url'         => $id > 0 ? self::getFormURLWithID($id) : '',
                'type_label'  => $types[(string) $row['type']] ?? (string) $row['type'],
                'name'        => $name,
                'issuer'      => (string) ($row['issuer'] ?? ''),
                'number'      => (string) ($row['number'] ?? ''),
                'scope'       => (string) ($row['scope'] ?? ''),
                'service'     => (string) ($row['service'] ?? ''),
                'valid_until' => (string) ($row['valid_until'] ?? ''),
                'state'       => Rules::rowState($row, $today),
                'coverage'    => Rules::coverage($row['scope_coverage'] ?? null),
                'documents'   => $id > 0 ? countElementsInTable(
                    Document_Item::getTable(),
                    ['itemtype' => self::class, 'items_id' => $id]
                ) : null,
                'ticket_url'  => $ticket > 0 ? Ticket::getFormURLWithID($ticket) : '',
            ];
        }
        $canAdd = SupplierCriticality::canWriteIn($supplier) && (bool) self::canCreate();

        return [
            'rows'         => $rows,
            'states'       => self::stateInfos(),
            'coverages'    => self::coverageLabels(),
            'warning_days' => EvidenceValidity::WARNING_DAYS,
            'add_url'      => $canAdd ? self::getFormURL() . '?suppliers_id=' . $suppliersId : '',
        ];
    }

    // ------------------------------------------------------------------
    // Rappels (tâche automatique des validités de preuves, #145)
    // ------------------------------------------------------------------

    /**
     * Ouvre un ticket de renouvellement dans l'entité du fournisseur, une fois par échéance, dès que
     * la pièce entre dans le délai d'alerte des preuves. Une pièce déjà remplacée par une plus récente
     * du même type ne rappelle rien.
     *
     * @return int nombre de tickets ouverts
     */
    public static function runReminders(string $today, ?TaskQuota $quota = null): int
    {
        global $DB;

        $quota ??= new TaskQuota();
        $limit = date('Y-m-d', (int) strtotime($today . ' +' . EvidenceValidity::WARNING_DAYS . ' days'));
        $count = 0;
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['tickets_id' => 0, ['NOT' => ['valid_until' => null]], 'valid_until' => ['<=', $limit]],
            'ORDER' => 'id',
        ]), false);
        // Issue #2042 : pièces remplacées et fournisseurs lus ensemble, au lieu de deux requêtes par pièce.
        $replaced = self::replacedIds(array_column($rows, 'id'));
        $rows = array_filter($rows, static fn (array $row): bool => !isset($replaced[(int) $row['id']])
            && Rules::reminderDue((string) $row['valid_until'], 0, $today));
        $suppliers = (new LinkedItems())->load(Supplier::class, array_column($rows, 'suppliers_id'));
        foreach ($rows as $row) {
            $supplier = $suppliers->get(Supplier::class, (int) $row['suppliers_id']);
            if (
                $supplier === null
                || (int) ($supplier->fields['is_deleted'] ?? 0) === 1
                || !$quota->take()
            ) {
                continue;
            }
            $certification = LinkedItems::fromRow(self::class, $row);
            $ticketId = $certification->openRenewalTicket($supplier);
            if ($ticketId > 0) {
                $certification->updateInternally(['tickets_id' => $ticketId]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Parmi des pièces qui ont une fin, celles qu'une autre remplace : même fournisseur, même type (et même
     * nom pour « autre »), et une fin plus tardive ou pas de fin.
     *
     * @param list<int|string> $ids
     * @return array<int, true>
     */
    private static function replacedIds(array $ids): array
    {
        global $DB;

        $column = static fn (string $field): QueryExpression => new QueryExpression($DB->quoteName("c.$field"));
        $replaced = [];
        foreach (
            $ids === [] ? [] : $DB->request([
                'SELECT'     => ['c.id'],
                'DISTINCT'   => true,
                'FROM'       => self::getTable() . ' AS c',
                'INNER JOIN' => [
                    self::getTable() . ' AS n' => ['ON' => ['n' => 'suppliers_id', 'c' => 'suppliers_id']],
                ],
                'WHERE'      => [
                    'c.id'   => $ids,
                    'n.type' => $column('type'),
                    'n.id'   => ['<>', $column('id')],
                    ['OR' => [['n.valid_until' => null], ['n.valid_until' => ['>', $column('valid_until')]]]],
                    ['OR' => [['c.type' => ['<>', Rules::TYPE_OTHER]], ['n.name' => $column('name')]]],
                ],
            ]) as $row
        ) {
            $replaced[(int) $row['id']] = true;
        }

        return $replaced;
    }

    private function openRenewalTicket(Supplier $supplier): int
    {
        $label = $this->getName();
        $date = (string) Html::convDate((string) $this->fields['valid_until']);
        $input = [
            'name'        => sprintf(
                __('Renew "%1$s" of supplier %2$s', 'grcmanager'),
                $label,
                (string) $supplier->getName()
            ),
            'content'     => Fragment::ticketContent(
                [
                    sprintf(
                        __('"%1$s" of supplier %2$s is valid until %3$s.', 'grcmanager'),
                        $label,
                        (string) $supplier->getName(),
                        $date
                    ),
                    __(
                        'Ask the supplier for the new document, check that its scope still covers the service you '
                            . 'buy, then record it with its new validity date.',
                        'grcmanager'
                    ),
                ],
                self::getFormURLWithID($this->getID()),
                __('Open the document record', 'grcmanager')
            ),
            'type'        => Ticket::DEMAND_TYPE,
            'entities_id' => (int) $supplier->fields['entities_id'],
        ];
        if ((int) $this->fields['users_id'] > 0) {
            $input['_users_id_requester'] = (int) $this->fields['users_id'];
            $input['_users_id_assign'] = (int) $this->fields['users_id'];
        }

        return (int) (new Ticket())->add($input);
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un fournisseur supprimé définitivement emporte ses pièces, par
     * CommonDBTM::delete() qui trace la suppression et retire les liens de documents.
     */
    public static function forgetSupplier(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Supplier || !$DB->tableExists(self::getTable())) {
            return;
        }
        $certification = new self();
        foreach ($certification->find(['suppliers_id' => (int) $item->getID()]) as $row) {
            $certification->delete(['id' => (int) $row['id']], true);
        }
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function documentLabels(): array
    {
        return [
            Rules::DOCUMENT_CERTIFICATE   => __('Security certificate', 'grcmanager'),
            Rules::DOCUMENT_SOC2          => __('SOC 2 report', 'grcmanager'),
            Rules::DOCUMENT_SECURITY_PLAN => __('Security assurance plan', 'grcmanager'),
            Rules::DOCUMENT_INSURANCE     => __('Insurance certificate', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        // Noms de référentiels : identiques dans toutes les langues.
        return [
            'iso27001'        => 'ISO/IEC 27001',
            'iso27701'        => 'ISO/IEC 27701',
            'iso22301'        => 'ISO 22301',
            'hds'             => __('HDS (French health data hosting)', 'grcmanager'),
            'pci_dss'         => 'PCI DSS',
            Rules::TYPE_OTHER => __('Other certification', 'grcmanager'),
        ] + array_diff_key(self::documentLabels(), [Rules::DOCUMENT_CERTIFICATE => true]);
    }

    /** @return array<string, string> */
    public static function coverageLabels(): array
    {
        return [
            Rules::COVERAGE_UNKNOWN => __('Scope to be checked', 'grcmanager'),
            Rules::COVERAGE_FULL    => __('The scope covers the purchased service', 'grcmanager'),
            Rules::COVERAGE_PARTIAL => __('The scope covers only part of the service', 'grcmanager'),
            Rules::COVERAGE_NONE    => __('The scope does not cover the service', 'grcmanager'),
        ];
    }

    /**
     * Libellé, couleur et icône de l'état d'une pièce.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function stateInfos(): array
    {
        return [
            Rules::PIECE_OK        => [
                'label' => __('Valid', 'grcmanager'), 'color' => 'green', 'icon' => 'ti-circle-check',
            ],
            Rules::PIECE_EXPIRING  => [
                'label' => __('To renew', 'grcmanager'), 'color' => 'orange', 'icon' => 'ti-alarm',
            ],
            Rules::PIECE_SCOPE_GAP => [
                'label' => __('Scope gap', 'grcmanager'), 'color' => 'orange', 'icon' => 'ti-alert-triangle',
            ],
            Rules::PIECE_EXPIRED   => [
                'label' => _x('feminine', 'Expired', 'grcmanager'), 'color' => 'red', 'icon' => 'ti-alert-octagon',
            ],
            Rules::PIECE_MISSING   => [
                'label' => _x('supplier document', 'Missing', 'grcmanager'), 'color' => 'red', 'icon' => 'ti-file-off',
            ],
        ];
    }

    /** @return array<string, string> */
    private static function errorMessages(): array
    {
        return [
            'type'   => __('Choose the type of document.', 'grcmanager'),
            'name'   => __('Give the name of the certification.', 'grcmanager'),
            'date'   => __('One of the dates is not valid.', 'grcmanager'),
            'period' => __('The end of validity must come after the issue date.', 'grcmanager'),
        ];
    }
}
