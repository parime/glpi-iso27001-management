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

use CommonDBTM;
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\DocumentState;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Approval\AssessmentRules;
use Html;
use Session;

/**
 * Évaluation approuvée puis figée (analyse d'intérêt légitime, issue #1898 ; évaluation d'impact d'un
 * système d'IA, issue #1889). L'approbation garde un PDF dans un document réservé aux lecteurs de la
 * fiche, avec son empreinte SHA-256 et un numéro de version ; la rouvrir retire l'approbation, les
 * versions approuvées restent consultables.
 *
 * À employer avec ParentItemTrait. La classe déclare les constantes STATE_FIELD (champ des empreintes de
 * la fiche à l'approbation), VERSIONS_TABLE et VERSION_FK.
 */
trait FrozenApprovalTrait
{
    /** Mise à jour faite par approve() ou reopen() : porté par l'objet, jamais lu dans la saisie. */
    private bool $workflowUpdate = false;

    /** Raison de refuser l'approbation, chaîne vide si rien ne s'y oppose. */
    abstract private function approvalBlocker(CommonDBTM $parent): string;

    /**
     * Empreintes des champs suivis de la fiche.
     *
     * @return array<string, string>
     */
    abstract private function parentState(CommonDBTM $parent): array;

    /** @param array<string, mixed> $fields */
    abstract private static function reportHtml(CommonDBTM $parent, array $fields, int $version): string;

    /** @return array{file: string, name: string} début du nom de fichier et nom du document */
    abstract private function frozenDocument(CommonDBTM $parent, int $version): array;

    /** @return array{approved: string, reopened: string} */
    abstract private static function workflowMessages(): array;

    private function isApproved(): bool
    {
        return ($this->fields['status'] ?? '') === AssessmentRules::STATUS_APPROVED;
    }

    /** Refuse de modifier une évaluation approuvée, avec un message ; vrai si la saisie peut continuer. */
    private function isEditable(): bool
    {
        return !$this->isApproved()
            || self::refuseApproval(__('This assessment is approved: reopen it to change it.', 'grcmanager'));
    }

    /**
     * Champs changés seulement par l'approbation et la réouverture, retirés de toute saisie.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function withoutWorkflowFields(array $input): array
    {
        return array_diff_key(
            $input,
            array_flip(['status', 'users_id_approval', 'date_approval', self::STATE_FIELD])
        );
    }

    /**
     * Approuve et fige la version : PDF gardé dans un document de GLPI, avec son empreinte SHA-256.
     */
    public function approve(): bool
    {
        global $DB;

        $parent = self::newParent();
        if ($this->isApproved() || !$parent->getFromDB((int) $this->fields[self::parentKey()])) {
            return false;
        }
        $blocker = $this->approvalBlocker($parent);
        if ($blocker !== '') {
            return self::refuseApproval($blocker);
        }
        $state = [
            'status'            => AssessmentRules::STATUS_APPROVED,
            'users_id_approval' => (int) Session::getLoginUserID(),
            'date_approval'     => date('Y-m-d H:i:s'),
            self::STATE_FIELD   => (string) json_encode($this->parentState($parent)),
        ];
        $version = 1 + (int) (self::versionRows((int) $this->getID())[0]['version'] ?? 0);
        // Le PDF figé porte déjà l'approbation et son numéro de version.
        $pdf = PdfRenderer::renderHtmlToPdf(self::reportHtml($parent, $state + $this->fields, $version));
        $documentsId = $this->storePdf($parent, $pdf, $version);
        if ($documentsId <= 0) {
            return self::refuseApproval(__('The approved version could not be saved as a document.', 'grcmanager'));
        }
        if (!$this->changeWorkflow($state, self::workflowMessages()['approved'])) {
            (new Document())->delete(['id' => $documentsId], true);

            return false;
        }

        return (bool) $DB->insert(self::VERSIONS_TABLE, [
            self::VERSION_FK => (int) $this->getID(),
            'version'        => $version,
            'conclusion'     => (string) $this->fields['conclusion'],
            'documents_id'   => $documentsId,
            'sha256'         => hash('sha256', $pdf),
            'users_id'       => $state['users_id_approval'],
            'date_creation'  => $state['date_approval'],
        ]);
    }

    /** Retire l'approbation pour reprendre l'évaluation ; les versions approuvées restent consultables. */
    public function reopen(): bool
    {
        if (!$this->isApproved()) {
            return false;
        }

        return $this->changeWorkflow([
            'status'            => AssessmentRules::STATUS_DRAFT,
            'users_id_approval' => 0,
            'date_approval'     => null,
            self::STATE_FIELD   => '',
        ], self::workflowMessages()['reopened']);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function changeWorkflow(array $state, string $message): bool
    {
        $this->workflowUpdate = true;
        try {
            return $this->changeState($state, $message);
        } finally {
            $this->workflowUpdate = false;
        }
    }

    private static function refuseApproval(string $message): bool
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /** Document lié à la fiche et lisible par ses seuls lecteurs (RestrictedDocument). */
    private function storePdf(CommonDBTM $parent, string $pdf, int $version): int
    {
        $document = $this->frozenDocument($parent, $version);
        $fileName = $document['file'] . '-' . date('Ymd-His') . '.pdf';
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => $document['name'],
            'entities_id'   => (int) $parent->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        if ($documentsId > 0) {
            // Réservé avant tout lien : jamais lisible avec le seul droit Documents de GLPI.
            RestrictedDocument::register($documentsId, $this);
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => $parent::class,
                'items_id'     => (int) $parent->getID(),
            ]);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;

        return $documentsId;
    }

    /** À appeler dans post_purgeItem() : les versions et leurs PDF partent avec l'évaluation. */
    private function purgeVersions(): void
    {
        global $DB;

        foreach (self::versionRows((int) $this->fields['id']) as $row) {
            (new Document())->delete(['id' => (int) $row['documents_id']], true);
        }
        $DB->delete(self::VERSIONS_TABLE, [self::VERSION_FK => (int) $this->fields['id']]);
    }

    /**
     * Versions approuvées, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function versionRows(int $assessmentId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::VERSIONS_TABLE,
            'WHERE' => [self::VERSION_FK => $assessmentId],
            'ORDER' => 'version DESC',
        ])));
    }

    /**
     * Contenu du PDF figé d'une version, null s'il est absent ou s'il ne correspond plus à son empreinte.
     * L'appelant a vérifié la lecture de la fiche.
     */
    public function frozenVersion(int $version): ?string
    {
        foreach (self::versionRows((int) $this->getID()) as $row) {
            $document = new Document();
            if ((int) $row['version'] !== $version || !$document->getFromDB((int) $row['documents_id'])) {
                continue;
            }
            $path = DocumentState::path($document->fields);
            $pdf = $path !== '' ? (string) file_get_contents($path) : '';

            return hash_equals((string) $row['sha256'], hash('sha256', $pdf)) ? $pdf : null;
        }

        return null;
    }

    /** Cette version a été approuvée, que son PDF soit encore sur le disque ou non (issue #2056). */
    public function hasVersion(int $version): bool
    {
        $numbers = array_map('intval', array_column(self::versionRows((int) $this->getID()), 'version'));

        return in_array($version, $numbers, true);
    }

    /**
     * État de l'approbation et versions, pour l'onglet et le rapport.
     *
     * @param array<string, mixed> $fields    ligne de l'évaluation, vide si elle n'existe pas encore
     * @param string               $reportUrl adresse du rapport, complétée par le numéro de version
     * @return array<string, mixed>
     */
    private static function approvalView(array $fields, string $reportUrl): array
    {
        $versions = [];
        $rows = self::versionRows((int) ($fields['id'] ?? 0));
        $documents = (new DocumentState())->load(array_column($rows, 'documents_id'));
        foreach ($rows as $row) {
            $versions[] = [
                'version'    => (int) $row['version'],
                'date'       => (string) Html::convDateTime((string) $row['date_creation']),
                'user'       => (string) getUserName((int) $row['users_id']),
                'conclusion' => self::conclusionLabel($row['conclusion']),
                'sha256'     => (string) $row['sha256'],
                'document'   => $documents->frozen(
                    (int) $row['documents_id'],
                    $reportUrl . '&version=' . (int) $row['version']
                ),
            ];
        }
        $approver = (int) ($fields['users_id_approval'] ?? 0);

        return [
            'exists'        => $fields !== [],
            'is_approved'   => ($fields['status'] ?? '') === AssessmentRules::STATUS_APPROVED,
            'form_url'      => self::getFormURL(),
            'report_url'    => $reportUrl,
            'approval_name' => $approver > 0 ? (string) getUserName($approver) : '',
            'approval_date' => (string) Html::convDateTime($fields['date_approval'] ?? null),
            'versions'      => $versions,
        ];
    }
}
