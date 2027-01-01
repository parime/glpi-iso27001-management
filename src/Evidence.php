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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CommonGLPI;
use CronTask;
use Document;
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\EvidenceBase;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use NotificationEvent;
use Session;
use Ticket;
use User;

/**
 * Issue #145 : date de validité d'un document de preuve rattaché (onglet Documents natif, donc
 * Document_Item) à une mesure de l'Annexe A, un risque fournisseur, un audit ou une politique.
 * Une ligne par (élément, document) : date de fin de validité, responsable du renouvellement,
 * trace de la notification envoyée et du ticket ouvert.
 *
 * Règle commune des issues #139 à #146 : aucun changement automatique de statut. La tâche
 * planifiée `evidencereminder` prévient le responsable avant l'échéance (EvidenceValidity::
 * WARNING_DAYS), puis ouvre un ticket « Renouveler la preuve » une fois la preuve expirée ; la
 * mesure, le fournisseur, l'audit ou la politique ne changent jamais d'état pour autant.
 *
 * Les éléments porteurs sont globaux (sans entité) dans ce plugin ; le document de preuve, lui,
 * appartient à une entité. Une validité suit donc l'entité de son document : la lire exige de
 * pouvoir lire l'élément ET le document, la modifier exige de pouvoir modifier l'élément et lire
 * le document : jamais le seul droit global du plugin.
 */
class Evidence extends EvidenceBase
{
    public const RIGHTNAME = SectionRights::CONTROL;

    public const EXPIRING_EVENT = 'evidence_expiring';

    /** Issue #2021 : renouvellement proposé par la source surveillée (EvidenceSource). */
    public const RENEWAL_EVENT = 'evidence_renewal_proposed';

    /** Éléments et documents déjà lus pour un lot de preuves, null pour les lire en base. */
    private ?EvidenceBatch $batch = null;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_evidences';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Evidence validity', 'Evidence validities', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-calendar-time';
    }

    /**
     * Sous-page « Preuves » de la rubrique « Conformité » (Menu::sections()).
     */
    public static function getMenuContent()
    {
        $menu = parent::getMenuContent();
        if (is_array($menu) && $menu !== []) {
            $menu['title'] = __('Evidence', 'grcmanager');
        }

        return $menu;
    }

    /**
     * Élément porteur chargé, ou null si le type n'est pas pris en charge ou l'élément introuvable.
     */
    public static function loadParent(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!EvidenceValidity::isSupportedItemtype($itemtype) || !is_a($itemtype, CommonDBTM::class, true)) {
            return null;
        }
        // Type validé par la liste blanche EvidenceValidity::ITEMTYPES ci-dessus.
        // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
        $parent = new $itemtype();
        return $itemsId > 0 && $parent->getFromDB($itemsId) ? $parent : null;
    }

    /**
     * Preuve dont les droits se vérifient avec les éléments et documents déjà lus par $batch : mêmes
     * contrôles, sans relire la base pour chaque preuve.
     */
    public static function withBatch(EvidenceBatch $batch): self
    {
        $evidence = new self();
        $evidence->batch = $batch;

        return $evidence;
    }

    public function getParent(): ?CommonDBTM
    {
        if ($this->batch !== null) {
            return $this->batch->parent(
                (string) ($this->fields['itemtype'] ?? ''),
                (int) ($this->fields['items_id'] ?? 0)
            );
        }

        return self::loadParent(
            (string) ($this->fields['itemtype'] ?? ''),
            (int) ($this->fields['items_id'] ?? 0)
        );
    }

    public static function canReadDocument(int $documentsId): bool
    {
        $document = new Document();
        return $documentsId > 0 && $document->getFromDB($documentsId) && $document->can($documentsId, READ);
    }

    public function canViewItem(): bool
    {
        $parent = $this->getParent();
        if ($parent === null || !$parent->can($parent->getID(), READ)) {
            return false;
        }
        $documentsId = (int) $this->fields['documents_id'];

        return $this->batch !== null
            ? $this->batch->canReadDocument($documentsId)
            : self::canReadDocument($documentsId);
    }

    public function canUpdateItem(): bool
    {
        $parent = $this->getParent();
        return $parent !== null && $parent->can($parent->getID(), UPDATE)
            && self::canReadDocument((int) $this->fields['documents_id']);
    }

    /**
     * Une validité se saisit depuis l'onglet « Validités des preuves » de l'élément porteur
     * (front/evidence.form.php, droit vérifié sur cet élément), jamais comme un objet autonome :
     * sans cela, GLPI affichait sur la liste un bouton « Ajouter » menant à une page introuvable.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    public function canCreateItem(): bool
    {
        return $this->canUpdateItem();
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    /**
     * Le document doit être rattaché à l'élément (onglet Documents) : une validité ne s'attache
     * jamais à un document quelconque désigné par son id.
     */
    public static function isDocumentLinked(string $itemtype, int $itemsId, int $documentsId): bool
    {
        return countElementsInTable(Document_Item::getTable(), [
            'itemtype'     => $itemtype,
            'items_id'     => $itemsId,
            'documents_id' => $documentsId,
        ]) > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $itemtype = (string) ($input['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? 0);
        $documentsId = (int) ($input['documents_id'] ?? 0);
        $parent = self::loadParent($itemtype, $itemsId);
        if ($parent === null || !self::isDocumentLinked($itemtype, $itemsId, $documentsId)) {
            Session::addMessageAfterRedirect(__('Document not found on this item.', 'grcmanager'), false, ERROR);
            return false;
        }

        // Entité du document de preuve (les éléments porteurs sont globaux).
        $document = new Document();
        $document->getFromDB($documentsId);
        $input['entities_id'] = (int) ($document->fields['entities_id'] ?? 0);
        $input['is_recursive'] = (int) ($document->fields['is_recursive'] ?? 0);

        return self::normalizeInput($input);
    }

    /**
     * Une nouvelle date de validité (preuve renouvelée) réarme le rappel et le ticket.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareInputForUpdate($input)
    {
        // L'élément et le document d'une ligne ne changent jamais.
        unset($input['itemtype'], $input['items_id'], $input['documents_id'], $input['entities_id']);
        $input = self::normalizeInput($input);
        $previous = $this->fields['valid_until'] ?? null;
        if (array_key_exists('valid_until', $input) && $input['valid_until'] !== $previous) {
            $input['date_notified'] = null;
            $input['tickets_id'] = 0;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalizeInput(array $input): array
    {
        if (array_key_exists('valid_until', $input)) {
            $date = trim((string) $input['valid_until']);
            $input['valid_until'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }

        return $input;
    }

    /**
     * Documents rattachés à l'élément, chacun avec sa validité éventuelle.
     *
     * @return list<array{
     *     documents_id: int, name: string, evidence_id: int, valid_until: ?string, users_id: int,
     *     tickets_id: int, document_date: ?string
     * }>
     */
    public static function getDocumentsFor(CommonDBTM $parent): array
    {
        global $DB;

        $table = self::getTable();
        $links = Document_Item::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'    => [
                    'glpi_documents.id AS documents_id',
                    'glpi_documents.name',
                    "$table.id AS evidence_id",
                    "$table.valid_until",
                    "$table.users_id",
                    "$table.tickets_id",
                    'glpi_documents.date_mod AS document_date',
                ],
                'FROM'      => $links,
                'INNER JOIN' => [
                    'glpi_documents' => ['FKEY' => [$links => 'documents_id', 'glpi_documents' => 'id']],
                ],
                'LEFT JOIN' => [
                    $table => ['ON' => [
                        $table           => 'documents_id',
                        'glpi_documents' => 'id',
                        ['AND' => ["$table.itemtype" => $parent->getType(), "$table.items_id" => $parent->getID()]],
                    ]],
                ],
                // Seulement les documents des entités de l'utilisateur : l'élément porteur est
                // global, ses documents de preuve ne le sont pas.
                'WHERE'     => [
                    "$links.itemtype"           => $parent->getType(),
                    "$links.items_id"           => $parent->getID(),
                    'glpi_documents.is_deleted' => 0,
                ] + getEntitiesRestrictCriteria('glpi_documents', '', '', true),
                'ORDER'     => 'glpi_documents.name',
            ]) as $row
        ) {
            $rows[] = [
                'documents_id' => (int) $row['documents_id'],
                'name'         => (string) $row['name'],
                'evidence_id'  => (int) ($row['evidence_id'] ?? 0),
                'valid_until'  => $row['valid_until'] ?? null,
                'users_id'     => (int) ($row['users_id'] ?? 0),
                'tickets_id'   => (int) ($row['tickets_id'] ?? 0),
                'document_date' => $row['document_date'] ?? null,
            ];
        }

        return $rows;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !$item instanceof CommonDBTM
            || $item->isNewItem()
            || !EvidenceValidity::isSupportedItemtype($item->getType())
        ) {
            return '';
        }
        $today = date('Y-m-d');
        $documents = self::getDocumentsFor($item);
        // Issue #886 : une preuve récurrente à renouveler compte aussi.
        $rhythms = EvidenceRecurrence::forEvidences(array_column($documents, 'evidence_id'));
        $toRenew = count(array_filter(
            $documents,
            static fn (array $doc): bool => in_array(
                EvidenceValidity::status($doc['valid_until'], $today),
                [EvidenceValidity::STATUS_EXPIRING, EvidenceValidity::STATUS_EXPIRED],
                true
            ) || in_array(
                EvidenceRecurrence::describe(
                    $rhythms[$doc['evidence_id']] ?? null,
                    $doc['document_date'],
                    $today
                )['status'],
                [EvidenceRecurrenceRules::STATUS_DUE_SOON, EvidenceRecurrenceRules::STATUS_STALE],
                true
            )
        ));

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $toRenew, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !EvidenceValidity::isSupportedItemtype($item->getType())) {
            return false;
        }
        self::showForParent($item);

        return true;
    }

    /**
     * @return array{0: string, 1: string} classe du badge, libellé
     */
    private static function statusInfo(?string $validUntil): array
    {
        return match (EvidenceValidity::status($validUntil, date('Y-m-d'))) {
            EvidenceValidity::STATUS_EXPIRED  => ['bg-red-lt', _x('feminine', 'Expired', 'grcmanager')],
            EvidenceValidity::STATUS_EXPIRING => ['bg-orange-lt', __('To renew', 'grcmanager')],
            EvidenceValidity::STATUS_VALID    => ['bg-green-lt', __('Valid', 'grcmanager')],
            default                           => ['bg-secondary-lt', __('No validity date', 'grcmanager')],
        };
    }

    public static function statusBadge(?string $validUntil): string
    {
        [$class, $label] = self::statusInfo($validUntil);

        return Badge::html($class, null, $label);
    }

    private static function showForParent(CommonDBTM $parent): void
    {
        global $CFG_GLPI;

        $canEdit = $parent->can($parent->getID(), UPDATE);
        $documents = [];
        $today = date('Y-m-d');
        $all = self::getDocumentsFor($parent);
        $rhythms = EvidenceRecurrence::forEvidences(array_column($all, 'evidence_id'));
        foreach ($all as $doc) {
            [$class, $label] = self::statusInfo($doc['valid_until']);
            // Issue #886 : rythme de renouvellement et prochaine échéance calculée.
            $rhythm = EvidenceRecurrence::describe(
                $rhythms[$doc['evidence_id']] ?? null,
                $doc['document_date'],
                $today
            );
            [$rhythmClass, $rhythmLabel] = EvidenceRecurrence::statusInfo($rhythm['status']);
            $documents[] = $doc + [
                'rhythm'       => $rhythm + ['class' => $rhythmClass, 'label' => $rhythmLabel],
                'url'          => Document::getFormURLWithID($doc['documents_id']),
                'ticket_url'   => ReadableLink::url(Ticket::class, $doc['tickets_id']),
                'status_class' => $class,
                'status_label' => $label,
                'user_name'    => $doc['users_id'] > 0 ? getUserName($doc['users_id']) : '',
                // Liste déroulante native de GLPI, rattachée au formulaire de la ligne.
                'user_dropdown_safe_html' => $canEdit ? User::dropdown([
                    'name'          => 'users_id',
                    'value'         => $doc['users_id'],
                    'right'         => 'all',
                    'entity'        => (int) ($parent->fields['entities_id'] ?? 0),
                    'display'       => false,
                    'rand'          => $doc['documents_id'],
                    'specific_tags' => ['form' => 'grcmanager-evidence-' . $doc['documents_id']],
                ]) : '',
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/evidence_tab.html.twig', [
            'documents'    => $documents,
            'can_edit'     => $canEdit,
            'warning_days' => EvidenceValidity::WARNING_DAYS,
            'units'        => EvidenceRecurrence::unitOptions(),
            'max_count'    => EvidenceRecurrenceRules::MAX_COUNT,
            'action'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/evidence.form.php',
            'itemtype'     => $parent->getType(),
            'items_id'     => $parent->getID(),
            // Issue #1449 : sources surveillées et renouvellements proposés.
            'evidence_sources' => EvidenceSource::tabData($all),
        ]);
    }

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();
        $tab[] = [
            'id'            => '2',
            'table'         => 'glpi_documents',
            'field'         => 'name',
            'name'          => __('Document', 'grcmanager'),
            'datatype'      => ReadableLink::datatype(Document::class),
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'            => '3',
            'table'         => self::getTable(),
            'field'         => 'items_id',
            'name'          => __('Item', 'grcmanager'),
            'datatype'      => 'specific',
            'additionalfields' => ['itemtype'],
            'massiveaction' => false,
            'nosearch'      => true,
        ];
        $tab[] = [
            'id'       => '4',
            'table'    => self::getTable(),
            'field'    => 'valid_until',
            'name'     => __('Valid until', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id'       => '5',
            'table'    => 'glpi_users',
            'field'    => 'name',
            'name'     => __('Renewal owner', 'grcmanager'),
            'datatype' => 'dropdown',
            'right'    => 'all',
        ];
        $tab[] = [
            'id'            => '6',
            'table'         => 'glpi_tickets',
            'field'         => 'name',
            'name'          => __('Renewal ticket', 'grcmanager'),
            'datatype'      => ReadableLink::datatype(Ticket::class),
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'       => '80',
            'table'    => 'glpi_entities',
            'field'    => 'completename',
            'name'     => Entity::getTypeName(1),
            'datatype' => 'dropdown',
        ];

        return $tab;
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $options
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'items_id') {
            $parent = self::loadParent(
                (string) ($values['itemtype'] ?? ''),
                (int) ($values['items_id'] ?? 0)
            );
            if ($parent === null) {
                return '';
            }
            return Fragment::link(
                $parent::getFormURLWithID($parent->getID()),
                $parent::getTypeName(1) . ' - ' . $parent->getName()
            );
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === 'evidencereminder'
            ? ['description' => __(
                'Notifies the owner before evidence expires, then opens a renewal ticket',
                'grcmanager'
            )]
            : [];
    }

    public static function cronEvidencereminder(CronTask $task): int
    {
        // Issue #2042 : un seul plafond pour les trois sortes de rappels.
        $quota = new TaskQuota();
        // Issue #886 : rappels des preuves récurrentes (notification seule, sans ticket).
        $recurring = EvidenceRecurrence::runReminders(date('Y-m-d'), $quota);
        $result = self::runReminders(date('Y-m-d'), $quota);
        $result['notified'] += $recurring;
        // Issue #1867 : certifications et pièces de sécurité des fournisseurs, même délai d'alerte.
        $result['tickets'] += SupplierCertification::runReminders(date('Y-m-d'), $quota);
        $task->addVolume($result['notified'] + $result['tickets']);
        $task->log(sprintf(
            __('%d reminder(s), %d renewal ticket(s).', 'grcmanager'),
            $result['notified'],
            $result['tickets']
        ));

        return $quota->finish($task, $result['notified'] + $result['tickets']);
    }

    /**
     * Les responsables sont prévenus d'abord, puis les tickets sont ouverts, l'échéance la plus proche ou la plus
     * ancienne en premier. Un responsable à prévenir le dernier jour l'est toujours : le lendemain, la preuve
     * est expirée.
     *
     * @return array{notified: int, tickets: int}
     */
    public static function runReminders(string $today, ?TaskQuota $quota = null): array
    {
        $quota ??= new TaskQuota();
        $result = ['notified' => 0, 'tickets' => 0];
        $due = self::dueRows($today);
        foreach ($due['reminders'] as $row) {
            $evidence = new self();
            if (!$quota->take((string) $row['valid_until'] <= $today) || !$evidence->getFromDB((int) $row['id'])) {
                continue;
            }
            NotificationEvent::raiseEvent(self::EXPIRING_EVENT, $evidence);
            $evidence->update(['id' => $evidence->getID(), 'date_notified' => date('Y-m-d H:i:s')]);
            $result['notified']++;
        }
        foreach ($due['tickets'] as $row) {
            $evidence = new self();
            if (!$quota->take() || !$evidence->getFromDB((int) $row['id'])) {
                continue;
            }
            $ticketsId = $evidence->openRenewalTicket();
            if ($ticketsId > 0) {
                $evidence->update(['id' => $evidence->getID(), 'tickets_id' => $ticketsId]);
                $result['tickets']++;
            }
        }

        return $result;
    }

    /**
     * Preuves à rappeler et preuves à renouveler, dont l'élément existe encore (issue #2042 : éléments lus
     * ensemble, et non preuve par preuve).
     *
     * @return array{reminders: list<array<string, mixed>>, tickets: list<array<string, mixed>>}
     */
    private static function dueRows(string $today): array
    {
        global $DB;

        $due = ['reminders' => [], 'tickets' => []];
        $parents = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'itemtype', 'items_id', 'valid_until', 'date_notified', 'tickets_id'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['NOT' => ['valid_until' => null], 'itemtype' => EvidenceValidity::ITEMTYPES],
                'ORDER'  => ['valid_until', 'id'],
            ]) as $row
        ) {
            if (EvidenceValidity::reminderDue($row['valid_until'], $row['date_notified'], $today)) {
                $due['reminders'][] = $row;
            } elseif (EvidenceValidity::ticketDue($row['valid_until'], (int) $row['tickets_id'], $today)) {
                $due['tickets'][] = $row;
            } else {
                continue;
            }
            $parents[(string) $row['itemtype']][(int) $row['items_id']] = (int) $row['items_id'];
        }
        $known = [];
        foreach ($parents as $itemtype => $ids) {
            if (is_a($itemtype, CommonDBTM::class, true)) {
                $known[$itemtype] = LinkedItems::rowsBy($itemtype::getTable(), 'id', $ids);
            }
        }

        return array_map(static fn (array $rows): array => array_values(array_filter(
            $rows,
            static fn (array $row): bool => isset($known[(string) $row['itemtype']][(int) $row['items_id']])
        )), $due);
    }

    /** Issue #886 : le rythme part avec la validité. */
    public function cleanDBonPurge()
    {
        EvidenceRecurrence::purgeFor($this->getID());
        // Issue #1449 : la source surveillée aussi.
        EvidenceSource::purgeFor($this->getID());
    }

    public function getDocumentName(): string
    {
        return (string) Dropdown::getDropdownName('glpi_documents', (int) $this->fields['documents_id']);
    }

    private function openRenewalTicket(): int
    {
        $parent = $this->getParent();
        if ($parent === null) {
            return 0;
        }
        global $CFG_GLPI;
        $parentUrl = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
            . $parent::getFormURLWithID($parent->getID(), false);
        $content = Fragment::ticketContent([sprintf(
            __(
                'The evidence "%1$s" of %2$s "%3$s" has not been valid since %4$s. Renew the document (new '
                    . 'certificate, report or certification) then update its validity date.',
                'grcmanager'
            ),
            $this->getDocumentName(),
            $parent::getTypeName(1),
            $parent->getName(),
            Html::convDate($this->fields['valid_until'])
        )], $parentUrl);
        $input = [
            'name'        => sprintf(__('Renew the evidence "%s"', 'grcmanager'), $this->getDocumentName()),
            'content'     => $content,
            'entities_id' => (int) $this->fields['entities_id'],
            'type'        => Ticket::DEMAND_TYPE,
        ];
        if ((int) $this->fields['users_id'] > 0) {
            $input['_users_id_assign'] = (int) $this->fields['users_id'];
        }

        return (int) (new Ticket())->add($input);
    }
}
