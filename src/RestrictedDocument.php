<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use Document;
use Document_Item;
use Glpi\DBAL\QuerySubQuery;

/**
 * Documents générés par le plugin (rapports PDF d'audit, de revue des accès, post-incident, de
 * cellule de crise) dont l'audience est celle de l'objet qui les a produits, jamais plus large.
 *
 * Revue de sécurité de la marketplace (2.11.0) : GLPI sert un document à quiconque a le droit
 * Documents dans son entité (récursivité comprise) ou peut lire un élément auquel il est lié.
 * Un rapport d'incident ou d'audit devenait ainsi lisible par un technicien sans aucun droit sur
 * l'incident ou l'audit. Ici :
 * - Hooks::ITEM_CAN refuse tout droit sur le document à qui ne peut pas lire l'objet source
 *   (Document::canViewFile() passe par Document::can()) ;
 * - Hooks::ADD_DEFAULT_WHERE retire ces documents de la liste Gestion > Documents : ils restent
 *   accessibles depuis l'onglet Documents de leur objet, avec les droits de cet objet.
 *
 * Issue #140 : les documents joints à un audit interne, ou à l'un de ses constats, rejoignent le
 * registre avec l'audit pour source. Ils ne se lisent que par l'équipe de l'audit et le groupe
 * RSSI (AuditTeam), et chaque téléchargement est historisé
 * (DocumentAccess).
 *
 * Issue #620 : les pièces d'une violation de données personnelles ont pour source sa fiche du registre.
 *
 * Issue #139 : les copies de quiz des participants ont pour source leur ligne de participation
 * (TrainingQuiz) : le participant, le formateur de la session et le groupe RSSI.
 */
class RestrictedDocument
{
    public const TABLE = 'glpi_plugin_grcmanager_restricteddocuments';

    /** @var array<int, array{itemtype: string, items_id: int}|null> */
    private static array $cache = [];

    public static function register(int $documentsId, CommonDBTM $source): void
    {
        global $DB;

        if ($source->isNewItem()) {
            return;
        }
        self::registerFor($documentsId, $source->getType(), $source->getID());
    }

    /**
     * Comme register(), pour une source qui n'est pas un objet GLPI (ligne de participation à
     * une formation, pour une copie de quiz).
     */
    public static function registerFor(int $documentsId, string $itemtype, int $itemsId): void
    {
        global $DB;

        if ($documentsId <= 0 || $itemsId <= 0) {
            return;
        }
        $DB->updateOrInsert(
            self::TABLE,
            ['itemtype' => $itemtype, 'items_id' => $itemsId],
            ['documents_id' => $documentsId]
        );
        unset(self::$cache[$documentsId]);
    }

    /**
     * Comme register(), sans changer la source d'un document déjà au registre (un rapport
     * d'incident joint ensuite à un audit garde l'audience de l'incident).
     */
    public static function registerIfAbsent(int $documentsId, CommonDBTM $source): void
    {
        if (self::sourceOf($documentsId) === null) {
            self::register($documentsId, $source);
        }
    }

    /**
     * Hooks::ITEM_ADD sur Document_Item : un document joint à un audit, ou à un constat d'audit,
     * est réservé à l'équipe de l'audit.
     */
    public static function onDocumentItemAdd(Document_Item $link): void
    {
        $audit = self::auditOf((string) ($link->fields['itemtype'] ?? ''), (int) ($link->fields['items_id'] ?? 0));
        if ($audit !== null) {
            self::registerIfAbsent((int) $link->fields['documents_id'], $audit);
        }
        // Issue #620 : une pièce d'une violation de données se lit avec le droit du registre et l'entité
        // de la fiche, pas avec le seul droit Documents de GLPI.
        if (($link->fields['itemtype'] ?? '') === DataBreach::class) {
            $breach = new DataBreach();
            if ($breach->getFromDB((int) ($link->fields['items_id'] ?? 0))) {
                self::registerIfAbsent((int) $link->fields['documents_id'], $breach);
            }
        }
        // Issue #615 : preuves d'une évaluation de transfert ou d'un sous-traitant ultérieur (clauses
        // signées, avis juridique) : droit « Protection des données personnelles » et entité de la fiche.
        $privacyType = (string) ($link->fields['itemtype'] ?? '');
        // Issue #1899 : pièces d'une communication de données (demande d'une autorité), même règle.
        $privacy = match ($privacyType) {
            TransferAssessment::class => new TransferAssessment(),
            SubProcessor::class       => new SubProcessor(),
            DataDisclosure::class     => new DataDisclosure(),
            default                   => null,
        };
        if ($privacy !== null) {
            if ($privacy->getFromDB((int) ($link->fields['items_id'] ?? 0))) {
                self::registerIfAbsent((int) $link->fields['documents_id'], $privacy);
            }
        }
        // Issue #778 : photos d'un local technique, plan d'un site : lus avec l'évaluation de la sécurité
        // physique (droit du plugin, entité de l'évaluation), pas avec le seul droit Documents de GLPI.
        if (($link->fields['itemtype'] ?? '') === PhysicalSecurityAssessment::class) {
            $assessment = new PhysicalSecurityAssessment();
            if ($assessment->getFromDB((int) ($link->fields['items_id'] ?? 0))) {
                self::registerIfAbsent((int) $link->fields['documents_id'], $assessment);
            }
        }
        // Issue #774 : la preuve d'une compétence déclarée (certificat, diplôme) se lit comme la
        // déclaration : droit du plugin, lecture des utilisateurs, personne des entités de la session.
        if (($link->fields['itemtype'] ?? '') === CompetenceDeclaration::class) {
            $declaration = new CompetenceDeclaration();
            if ($declaration->getFromDB((int) ($link->fields['items_id'] ?? 0))) {
                self::registerIfAbsent((int) $link->fields['documents_id'], $declaration);
            }
        }
        // Issue #1893 : rapport d'un test de résilience, attestation ou plan de correction d'un TLPT : lus
        // avec la fiche (droit, entité, module activé), pas avec le seul droit Documents de GLPI.
        $doraType = (string) ($link->fields['itemtype'] ?? '');
        if ($doraType === DoraTest::class || $doraType === DoraTlpt::class) {
            $test = $doraType === DoraTest::class ? new DoraTest() : new DoraTlpt();
            if ($test->getFromDB((int) ($link->fields['items_id'] ?? 0))) {
                self::registerIfAbsent((int) $link->fields['documents_id'], $test);
            }
        }
    }

    private static function auditOf(string $itemtype, int $itemsId): ?Audit
    {
        if ($itemtype === Nonconformity::class) {
            $finding = new Nonconformity();
            if (!$finding->getFromDB($itemsId)) {
                return null;
            }
            $itemtype = Audit::class;
            $itemsId = (int) ($finding->fields['plugin_grcmanager_audits_id'] ?? 0);
        }
        $audit = new Audit();

        $found = $itemtype === Audit::class && $itemsId > 0 && $audit->getFromDB($itemsId);

        return $found ? $audit : null;
    }

    /**
     * @return array{itemtype: string, items_id: int}|null
     */
    public static function sourceOf(int $documentsId): ?array
    {
        global $DB;

        if (!array_key_exists($documentsId, self::$cache)) {
            $row = $DB->request([
                'SELECT' => ['itemtype', 'items_id'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['documents_id' => $documentsId],
            ])->current();
            self::$cache[$documentsId] = $row === null
                ? null
                : ['itemtype' => (string) $row['itemtype'], 'items_id' => (int) $row['items_id']];
        }

        return self::$cache[$documentsId];
    }

    /**
     * Lit en une requête la source de plusieurs documents, avant de vérifier leurs droits un par un.
     *
     * @param list<int> $documentsIds
     */
    public static function preload(array $documentsIds): void
    {
        global $DB;

        $missing = array_values(array_unique(array_filter(
            $documentsIds,
            static fn (int $id): bool => $id > 0 && !array_key_exists($id, self::$cache)
        )));
        if ($missing === []) {
            return;
        }
        $found = array_fill_keys($missing, null);
        foreach (
            $DB->request([
                'SELECT' => ['documents_id', 'itemtype', 'items_id'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['documents_id' => $missing],
            ]) as $row
        ) {
            $found[(int) $row['documents_id']] ??= [
                'itemtype' => (string) $row['itemtype'], 'items_id' => (int) $row['items_id'],
            ];
        }
        self::$cache = $found + self::$cache;
    }

    /**
     * L'utilisateur courant peut-il lire l'objet dont provient ce document ? Vrai pour un
     * document qui n'est pas dans le registre.
     */
    public static function canReadSource(int $documentsId): bool
    {
        $source = self::sourceOf($documentsId);
        if ($source === null) {
            return true;
        }
        $itemtype = $source['itemtype'];
        // Issue #140 : l'équipe de l'audit (audités compris) et le groupe RSSI, et personne d'autre.
        if ($itemtype === Audit::class) {
            return AuditTeam::canAccessDocuments($source['items_id']);
        }
        // Issue #139 : copie de quiz, au participant, au formateur et au groupe RSSI.
        if ($itemtype === TrainingQuiz::class) {
            return TrainingQuiz::canRead($source['items_id']);
        }
        // Issue #535 : rapport de prise de connaissance d'une politique (noms des retardataires).
        if ($itemtype === PolicyAcknowledgement::class) {
            return PolicyAcknowledgement::canReadReport($source['items_id']);
        }
        // Issue #868 : dossier de preuves, à son auteur et à qui peut lire chacune de ses pièces.
        if ($itemtype === EvidencePack::class) {
            return EvidencePack::canRead($source['items_id']);
        }
        // Issue #1554 : rapport du stock d'écarts archivé, avec le droit de la rubrique « Non-conformités
        // et amélioration » ; dossier de revue de direction, avec le droit de chacune de ses parties.
        if ($itemtype === GapStockReport::class) {
            return GapStockReport::canReadArchive($source['items_id']);
        }
        if ($itemtype === ManagementReview::class) {
            return ManagementReviewDossier::canReadArchive($documentsId, $source['items_id']);
        }
        // Issue #835 : rapport d'audit de l'AD archivé, avec le droit du registre sensible dans
        // l'entité de l'import.
        if ($itemtype === AdSecurityAudit::class) {
            return AdSecurityAudit::canReadAudit($source['items_id']);
        }
        // Issue #1552 : dossier d'homologation figé (risques, étude EBIOS RM), avec le droit de la
        // rubrique Risques, ou à l'autorité d'homologation et à la personne qui l'a soumis.
        if ($itemtype === Accreditation::class) {
            return Accreditation::canReadFrozenDossier($source['items_id']);
        }
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            return false;
        }
        // Type lu dans la table du plugin, écrit par register() avec une classe du plugin.
        // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
        $item = new $itemtype();

        return $item->can($source['items_id'], READ);
    }

    /**
     * Hooks::ITEM_CAN sur Document : aucun droit sur le document sans lecture de sa source.
     */
    public static function itemCan(CommonDBTM $document): void
    {
        if (!$document instanceof Document || $document->isNewItem()) {
            return;
        }
        if (!self::canReadSource($document->getID())) {
            $document->right = 0;

            return;
        }
        // Issue #140 : téléchargement autorisé par le plugin, historisé s'il aboutit.
        $source = self::sourceOf($document->getID());
        if ($source !== null && DocumentAccess::isDownloadOf($document->getID())) {
            DocumentAccess::logWhenSent($document->getID(), $source['itemtype'], $source['items_id']);
        } elseif ($source === null) {
            // Issue #1823 : journal facultatif des téléchargements des autres documents (désactivé
            // par défaut, voir DocumentDownload).
            DocumentDownload::logWhenSent($document->getID());
        }
    }

    /**
     * Hooks::ADD_DEFAULT_WHERE : retire les documents du registre de la recherche des documents.
     *
     * @param array{0: string, 1: array<mixed>} $params
     * @return array{0: string, 1: array<mixed>}
     */
    public static function addDefaultWhere(array $params): array
    {
        [$itemtype, $criteria] = $params;
        if ($itemtype === Document::class) {
            $criteria[] = ['NOT' => ['glpi_documents.id' => new QuerySubQuery([
                'SELECT' => 'documents_id',
                'FROM'   => self::TABLE,
            ])]];
        }

        return [$itemtype, $criteria];
    }

    public static function forget(CommonDBTM $document): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['documents_id' => $document->getID()]);
        unset(self::$cache[$document->getID()]);
    }
}
