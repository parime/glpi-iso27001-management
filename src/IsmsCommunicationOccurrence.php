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

use CommonGLPI;
use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\IsmsCommunicationOccurrenceBase;
use GlpiPlugin\Grcmanager\Install\IsmsCommunicationTables;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules as Rules;
use Log;
use Session;

/**
 * Issue #1866 : communication à réaliser à une échéance du plan (exigence 7.4), puis sa trace : date
 * réelle, compte rendu, pièce jointe, auteur.
 *
 * - Lire : le droit de la rubrique dans l'entité, ou être l'émetteur de la communication (page
 *   ouverte depuis « Mon espace GRC », sans autre droit sur le plugin).
 * - Clore : l'émetteur, ou qui peut modifier la communication. Rouvrir : qui peut la modifier.
 * - Ni suppression ni changement d'échéance : une communication qui n'aura pas lieu est annulée avec
 *   sa justification. Le statut et la date réelle ne s'écrivent que par complete(), cancel() et
 *   reopen(), jamais par une mise à jour directe (formulaire forgé, API).
 */
class IsmsCommunicationOccurrence extends IsmsCommunicationOccurrenceBase
{
    public const RIGHTNAME = SectionRights::ORGANISATION;

    public const FK = 'plugin_grcmanager_ismscommunications_id';

    /** Vrai seulement pendant complete(), cancel() et reopen() : jamais une valeur reçue. */
    private bool $closing = false;

    private const CLOSING_FIELDS = ['status', 'date_done', 'comment', 'users_id_done', 'date_closed'];

    public static function getTable($classname = null)
    {
        return IsmsCommunicationTables::OCCURRENCES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Communication to make', 'Communications to make', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-calendar-event';
    }

    public static function getNameField()
    {
        return 'date_due';
    }

    /** Jamais supprimée seule : une communication sans objet s'annule, avec sa justification. */
    public static function canPurge(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    /** Ajout par un formulaire ou l'API : droit de modifier la communication, dans son entité. */
    public function canCreateItem(): bool
    {
        return $this->isManageable();
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_TODO         => __('To make', 'grcmanager'),
            Rules::STATE_LATE         => __('Overdue', 'grcmanager'),
            Rules::STATE_DONE_ON_TIME => __('Made on time', 'grcmanager'),
            Rules::STATE_DONE_LATE    => __('Made late', 'grcmanager'),
            Rules::STATE_CANCELLED    => __('Will not take place', 'grcmanager'),
        ];
    }

    /**
     * État affiché : libellé, couleur et icône (badge rendu par le gabarit).
     *
     * @param array<string, mixed> $row
     * @return array{label: string, color: string, icon: string}
     */
    private static function stateInfo(array $row, string $today): array
    {
        $state = Rules::state($row, $today);

        return ['label' => self::stateLabels()[$state]] + Rules::stateStyle($state);
    }

    // ------------------------------------------------------------------
    // Création et entretien
    // ------------------------------------------------------------------

    /**
     * Occurrence d'une communication à une date ; 0 si cette date a déjà la sienne.
     */
    public static function createFor(IsmsCommunication $communication, string $date, bool $manual): int
    {
        $row = [self::FK => (int) $communication->getID(), 'date_due' => $date];
        if (countElementsInTable(self::getTable(), $row) > 0) {
            return 0;
        }

        return (int) (new self())->add($row + ['is_manual' => $manual ? 1 : 0]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $communication = new IsmsCommunication();
        $date = Rules::date($input['date_due'] ?? null);
        if ($date === null || !$communication->getFromDB((int) ($input[self::FK] ?? 0))) {
            return false;
        }
        foreach (self::CLOSING_FIELDS as $field) {
            unset($input[$field]);
        }

        // Entité et visibilité de la communication : l'occurrence suit toujours son plan.
        return [
            'date_due'     => $date,
            'status'       => Rules::STATUS_OPEN,
            'entities_id'  => (int) $communication->fields['entities_id'],
            'is_recursive' => (int) $communication->fields['is_recursive'],
        ] + $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        if ($this->closing) {
            return $input;
        }
        $fixed = [self::FK, 'entities_id', 'is_recursive', 'date_due', 'is_manual'];
        foreach (array_merge(self::CLOSING_FIELDS, $fixed) as $field) {
            unset($input[$field]);
        }

        return $input;
    }

    /** Communication déplacée d'entité : ses occurrences la suivent. */
    public static function moveWith(IsmsCommunication $communication): void
    {
        global $DB;

        $DB->update(self::getTable(), [
            'entities_id'  => (int) $communication->fields['entities_id'],
            'is_recursive' => (int) $communication->fields['is_recursive'],
        ], [self::FK => (int) $communication->getID()]);
    }

    /**
     * Rythme modifié ou plan désactivé : retire les occurrences créées par le rythme, encore ouvertes et
     * à venir ($from null : toutes celles encore ouvertes). Les retards, les ajouts à la main et les
     * occurrences closes restent.
     */
    public static function dropPlanned(int $communicationId, ?string $from): void
    {
        global $DB;

        $where = [self::FK => $communicationId, 'status' => Rules::STATUS_OPEN, 'is_manual' => 0];
        if ($from !== null) {
            $where['date_due'] = ['>=', $from];
        }
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::getTable(), 'WHERE' => $where]) as $row) {
            (new self())->delete(['id' => (int) $row['id']], true, false);
        }
    }

    public static function purgeForCommunication(int $communicationId): void
    {
        global $DB;

        $where = [self::FK => $communicationId];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::getTable(), 'WHERE' => $where]) as $row) {
            (new self())->delete(['id' => (int) $row['id']], true, false);
        }
    }

    // ------------------------------------------------------------------
    // Droits sur une occurrence
    // ------------------------------------------------------------------

    public function communication(): ?IsmsCommunication
    {
        $communication = new IsmsCommunication();

        return $communication->getFromDB((int) ($this->fields[self::FK] ?? 0)) ? $communication : null;
    }

    /** La personne connectée est l'émetteur, dans une entité de sa session. */
    public function isSender(): bool
    {
        $usersId = (int) Session::getLoginUserID();
        $communication = $this->communication();

        return $usersId > 0 && $communication !== null
            && (int) $communication->fields['users_id'] === $usersId
            && Session::haveAccessToEntity(
                (int) $this->fields['entities_id'],
                (bool) $this->fields['is_recursive']
            );
    }

    public function isReadable(): bool
    {
        return $this->isSender() || (IsmsCommunication::canView() && $this->canViewItem());
    }

    /** Qui peut modifier la communication (rouvrir, clore pour l'émetteur). */
    public function isManageable(): bool
    {
        $communication = $this->communication();

        return $communication !== null && $communication->can((int) $communication->getID(), UPDATE);
    }

    // ------------------------------------------------------------------
    // Clôture
    // ------------------------------------------------------------------

    /**
     * Enregistre la communication réalisée : date réelle, compte rendu et pièce jointe éventuels. Un
     * refus laisse l'occurrence ouverte, avec le motif en message.
     *
     * @param array{path: string, name: string}|null $file fichier reçu (is_uploaded_file() déjà vérifié)
     */
    public function complete(mixed $dateDone, string $comment, ?array $file): bool
    {
        if (!$this->canClose()) {
            return false;
        }
        $error = Rules::doneError(
            $dateDone,
            date('Y-m-d'),
            $file !== null || $this->documents() !== [],
            Settings::attachmentRequired()
        );
        if ($error !== '') {
            return $this->refuse($error);
        }
        if ($file !== null) {
            // C'est la communication confiée qui autorise le dépôt : pas de droit « créer un document »
            // exigé. Type réel, taille et extension sont contrôlés ; le motif d'un refus est en session.
            $documentsId = ControlTest::createEvidenceDocument($file['path'], $file['name'], [
                'entities_id' => (int) $this->fields['entities_id'],
                'itemtype'    => self::class,
                'items_id'    => (int) $this->getID(),
            ], false);
            if ($documentsId <= 0) {
                return false;
            }
        }

        return $this->close(Rules::STATUS_DONE, (string) Rules::date($dateDone), $comment);
    }

    /** La communication n'aura pas lieu : justification obligatoire. */
    public function cancel(string $reason): bool
    {
        if (!$this->canClose()) {
            return false;
        }

        return trim($reason) === ''
            ? $this->refuse(Rules::ERROR_JUSTIFICATION)
            : $this->close(Rules::STATUS_CANCELLED, null, $reason);
    }

    public function reopen(): bool
    {
        if ($this->isNewItem() || !$this->isManageable() || $this->fields['status'] === Rules::STATUS_OPEN) {
            return false;
        }

        return $this->write([
            'status' => Rules::STATUS_OPEN, 'date_done' => null, 'users_id_done' => 0, 'date_closed' => null,
        ]);
    }

    public function canClose(): bool
    {
        return !$this->isNewItem() && $this->fields['status'] === Rules::STATUS_OPEN
            && ($this->isSender() || $this->isManageable());
    }

    private function close(string $status, ?string $dateDone, string $comment): bool
    {
        return $this->write([
            'status'        => $status,
            'date_done'     => $dateDone,
            'comment'       => trim($comment),
            'users_id_done' => (int) Session::getLoginUserID(),
            'date_closed'   => date('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string, mixed> $values */
    private function write(array $values): bool
    {
        $this->closing = true;
        try {
            $done = (bool) $this->update(['id' => (int) $this->getID()] + $values);
        } finally {
            $this->closing = false;
        }
        if ($done) {
            MySpace::forgetCount();
            // Tracé aussi dans l'historique de la communication.
            Log::history((int) $this->fields[self::FK], IsmsCommunication::class, [0, '', sprintf(
                '%s (%s)',
                (string) $this->fields['date_due'],
                self::stateLabels()[Rules::state($this->fields, date('Y-m-d'))]
            )], self::class, Log::HISTORY_UPDATE_SUBITEM);
        }

        return $done;
    }

    private function refuse(string $error): false
    {
        Session::addMessageAfterRedirect(htmlescape(IsmsCommunication::errorMessage($error)), false, ERROR);

        return false;
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Statut de l'occurrence de chaque échéance d'une communication.
     *
     * @return array<string, string>
     */
    public static function statusByDate(int $communicationId): array
    {
        return self::statusesByDate([$communicationId])[$communicationId] ?? [];
    }

    /**
     * Même réponse pour plusieurs communications, en une requête.
     *
     * @param array<int|string> $communicationIds
     * @return array<int, array<string, string>> communication => date => état
     */
    public static function statusesByDate(array $communicationIds): array
    {
        $status = [];
        if ($communicationIds !== []) {
            foreach (self::rows([self::getTable() . '.' . self::FK => array_values($communicationIds)]) as $row) {
                $status[(int) $row[self::FK]][(string) $row['date_due']] = (string) $row['status'];
            }
        }

        return $status;
    }

    /**
     * Occurrences, avec le sujet, le canal et l'émetteur de leur communication.
     *
     * @param array<int|string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private static function rows(array $where): array
    {
        global $DB;

        $o = self::getTable();
        $c = IsmsCommunication::getTable();

        return array_values(iterator_to_array($DB->request([
            'SELECT'     => ["$o.*", "$c.name AS topic", "$c.channel", "$c.users_id AS sender"],
            'FROM'       => $o,
            'INNER JOIN' => [$c => ['FKEY' => [$o => self::FK, $c => 'id']]],
            'WHERE'      => $where,
            'ORDER'      => ["$o.date_due ASC", "$o.id ASC"],
        ]), false));
    }

    /**
     * Occurrences des entités de la session avec leur nombre de pièces jointes ; rien sans le droit.
     *
     * @return list<array<string, mixed>>
     */
    public static function visibleRows(): array
    {
        global $DB;

        if (!IsmsCommunication::canView()) {
            return [];
        }
        $documents = [];
        foreach (
            $DB->request([
                'SELECT'  => ['items_id', 'COUNT' => 'id AS total'],
                'FROM'    => Document_Item::getTable(),
                'WHERE'   => ['itemtype' => self::class],
                'GROUPBY' => ['items_id'],
            ]) as $row
        ) {
            $documents[(int) $row['items_id']] = (int) $row['total'];
        }

        return array_map(
            static fn (array $row): array => $row + ['documents' => $documents[(int) $row['id']] ?? 0],
            self::rows(EntityPerimeter::criteria(self::getTable()))
        );
    }

    /**
     * Communications ouvertes confiées à une personne, dans les entités de la session (« Mon espace
     * GRC » et récapitulatif) : aucun droit sur le plugin demandé, comme la page qu'elles ouvrent.
     *
     * @return list<array<string, mixed>>
     */
    public static function openFor(int $usersId): array
    {
        return $usersId <= 0 ? [] : self::rows(array_merge([
            IsmsCommunication::getTable() . '.users_id' => $usersId,
            self::getTable() . '.status'                => Rules::STATUS_OPEN,
        ], EntityPerimeter::criteria(self::getTable())));
    }

    /**
     * Prochaines communications à réaliser, retards d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function todoRows(string $today, int $limit): array
    {
        if (!IsmsCommunication::canView()) {
            return [];
        }
        $rows = self::rows(array_merge(
            [self::getTable() . '.status' => Rules::STATUS_OPEN],
            EntityPerimeter::criteria(self::getTable())
        ));

        return array_map(
            static fn (array $row): array => self::present($row, $today),
            array_slice($rows, 0, $limit)
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row, string $today): array
    {
        return [
            'url'     => self::getFormURLWithID((int) $row['id']),
            'topic'   => (string) $row['topic'],
            'due'     => (string) $row['date_due'],
            'done'    => (string) ($row['date_done'] ?? ''),
            'state'   => self::stateInfo($row, $today),
            'open'    => $row['status'] === Rules::STATUS_OPEN,
            'manual'  => (bool) $row['is_manual'],
            'comment' => (string) ($row['comment'] ?? ''),
            'channel' => IsmsCommunication::channelLabels()[Rules::channel($row['channel'])],
            'sender'  => (int) $row['sender'] > 0 ? getUserName((int) $row['sender']) : '',
            'closer'  => (int) $row['users_id_done'] > 0 ? getUserName((int) $row['users_id_done']) : '',
            'entity'  => (string) Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
        ];
    }

    /**
     * Pièces jointes, avec un lien qui vérifie de nouveau les droits au téléchargement.
     *
     * @return list<array{name: string, state: string, url: string, host: string}>
     */
    public function documents(): array
    {
        return self::documentsOf([(int) $this->getID()])[(int) $this->getID()] ?? [];
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array{name: string, state: string, url: string, host: string}>>
     */
    private static function documentsOf(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $d = Document::getTable();
        $l = Document_Item::getTable();
        $documents = [];
        $rows = array_values(iterator_to_array($DB->request([
            'SELECT'     => ["$d.id", "$d.name", "$d.filename", "$l.items_id"],
            'FROM'       => $l,
            'INNER JOIN' => [$d => ['FKEY' => [$l => 'documents_id', $d => 'id']]],
            'WHERE'      => ["$l.itemtype" => self::class, "$l.items_id" => $ids, "$d.is_deleted" => 0],
            'ORDER'      => "$l.id",
        ]), false));
        $states = (new DocumentState())->load(array_column($rows, 'id'));
        foreach ($rows as $row) {
            $context = ['itemtype' => self::class, 'items_id' => (int) $row['items_id']];
            $documents[(int) $row['items_id']][] = [
                'name' => (string) ($row['name'] ?: $row['filename']),
            ] + (array) $states->download((int) $row['id'], $context);
        }

        return $documents;
    }

    // ------------------------------------------------------------------
    // Écrans
    // ------------------------------------------------------------------

    /** Page d'une communication à réaliser (émetteur ou lecteur du plan). */
    public function showPage(): void
    {
        global $CFG_GLPI;

        $communication = $this->communication();
        if ($communication === null) {
            return;
        }
        $id = (int) $communication->getID();
        $row = $this->fields + [
            'topic'   => $communication->fields['name'],
            'channel' => $communication->fields['channel'],
            'sender'  => $communication->fields['users_id'],
        ];
        TemplateRenderer::getInstance()->display('@grcmanager/isms_communication_occurrence.html.twig', [
            'id'         => (int) $this->getID(),
            'row'        => self::present($row, date('Y-m-d')),
            'content'    => (string) ($communication->fields['content'] ?? ''),
            'audience'   => (string) ($communication->fields['audience'] ?? ''),
            'people'     => IsmsCommunication::audience($id, $this->isSender()),
            'direction'  => IsmsCommunication::directionLabels()[Rules::direction($communication->fields['direction'])],
            'documents'  => $this->documents(),
            'can_close'  => $this->canClose(),
            'can_reopen' => !$this->canClose() && $this->isManageable()
                && $this->fields['status'] !== Rules::STATUS_OPEN,
            'required'   => Settings::attachmentRequired(),
            'max_size'   => (int) $CFG_GLPI['document_max_size'],
            'today'      => date('Y-m-d'),
            'action'     => self::getFormURL(),
            'plan_url'   => $communication->can($id, READ) ? $communication::getFormURLWithID($id) : '',
            'space_url'  => MySpace::getSearchURL(),
        ]);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof IsmsCommunication || $item->isNewItem() || !IsmsCommunication::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(2),
            countElementsInTable(self::getTable(), [
                self::FK => (int) $item->getID(), 'status' => Rules::STATUS_OPEN,
            ]),
            $item::class,
            self::getIcon()
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof IsmsCommunication || $item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $today = date('Y-m-d');
        $rows = array_reverse(self::rows([self::getTable() . '.' . self::FK => (int) $item->getID()]));
        $documents = self::documentsOf(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/isms_communication_occurrences.html.twig', [
            'communication_id' => (int) $item->getID(),
            'fk'               => self::FK,
            'rows'             => array_map(
                static fn (array $row): array => self::present($row, $today)
                    + ['documents' => $documents[(int) $row['id']] ?? []],
                $rows
            ),
            'active'           => (bool) $item->fields['is_active'],
            'can_add'          => $item->can($item->getID(), UPDATE) && IsmsCommunication::canUpdate(),
            'action'           => self::getFormURL(),
            'today'            => $today,
        ]);

        return true;
    }
}
