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
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Services\Policy\AcknowledgementRules;
use GlpiPlugin\Grcmanager\Services\Policy\OperatingProcedureRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Html;
use Preference;
use Session;

/**
 * Issue #1783 (lot 1) : « Mes politiques », bibliothèque en lecture des politiques qui s'adressent à
 * la personne connectée, sans aucun droit sur le plugin.
 *
 * Public : une politique déjà diffusée y figure seulement si la personne fait partie, en ce moment,
 * de son public (PolicyAcknowledgement::policiesOfMember(), comme pour les documents). Une politique
 * retirée (archivée) n'y figure plus ; ses accusés restent en base pour l'audit. Le texte montré est
 * celui de la version approuvée en vigueur (texte figé à l'approbation, jamais un brouillon).
 *
 * Recherche par code et par nom : elle porte sur cette liste déjà réduite au public, de même que
 * les compteurs et les suggestions (PolicyLibraryRules). Aucune écriture : la confirmation de
 * lecture reste dans « Politiques à lire ».
 *
 * Emplacement : onglet « Mes politiques » des préférences, juste après « Politiques à lire »
 * (aussi dans l'interface simplifiée), et la page front/policylibrary.php qui porte la recherche.
 */
class PolicyLibrary extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('My policies', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-books';
    }

    /** Page de la bibliothèque, avec la recherche. */
    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/policylibrary.php';
    }

    /** Colonnes de la politique lues pour une ligne de la bibliothèque. */
    private const POLICY_COLUMNS = [
        'p.title', 'p.code', 'p.description', 'p.status AS policy_status', 'p.approved_text',
        'p.approval_date', 'p.entities_id AS policy_entities_id', 'p.category', 'p.procedure_domain',
        'p.policy_type', 'p.confidentiality', 'p.log_consultations', 'p.users_id AS policy_owner',
        'p.version AS policy_version',
    ];

    /**
     * Politiques de la personne : une ligne par politique, hors politiques retirées et premiers
     * brouillons.
     *
     * - Destinataire (public du moment d'une politique déjà diffusée) : la politique figure, quelle
     *   que soit sa classification (lot 1).
     * - Sinon (lot 3) : une politique publique figure pour toute personne connectée de l'entité, une
     *   politique restreinte pour ses gestionnaires (responsable, droit de modifier les politiques) ;
     *   une politique interne jamais.
     *
     * @return list<array<string, mixed>>
     */
    public static function getEntries(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $readerEntity = isset($_SESSION['glpiactive_entity']) ? (int) Session::getActiveEntity() : null;
        // Destinataires : le public du moment des politiques déjà diffusées.
        $memberOf = array_keys(PolicyAcknowledgement::policiesOfMember($usersId));
        $currents = PolicyAcknowledgement::getCurrentCampaigns($memberOf);
        $lines = $currents === [] ? [] : self::linesOf($usersId, array_keys($currents));
        $byPolicy = [];
        if ($currents !== []) {
            foreach (
                $DB->request([
                    'SELECT' => array_merge(['p.id'], self::POLICY_COLUMNS),
                    'FROM'   => Policy::getTable() . ' AS p',
                    'WHERE'  => [
                        'p.id' => array_keys($currents),
                        // Politique retirée : hors de la bibliothèque (ses accusés restent en base).
                        ['NOT' => ['p.status' => PolicyLifecycle::STATUS_ARCHIVED]],
                    ],
                ]) as $row
            ) {
                $policyId = (int) $row['id'];
                $entry = self::entryOf($policyId, $row, $readerEntity);
                if ($entry === null) {
                    continue;
                }
                $campaign = $currents[$policyId];
                $line = $lines[$policyId][(int) $campaign['id']] ?? null;
                $acknowledged = (string) ($line['date_acknowledged'] ?? '');
                $state = PolicyLibraryRules::ackState($acknowledged, (string) $campaign['status']);
                $dueDate = AcknowledgementRules::lineDueDate(
                    $campaign['date_launch'],
                    (string) $campaign['due_date'],
                    $line === null ? date('Y-m-d') : $line['date_creation']
                );
                // Campagnes remplacées : seule une confirmation passée reste, en historique.
                $history = [];
                foreach ($lines[$policyId] ?? [] as $campaignId => $past) {
                    if ($campaignId !== (int) $campaign['id'] && !empty($past['date_acknowledged'])) {
                        $history[] = [
                            'version'      => (string) $past['version'],
                            'acknowledged' => (string) $past['date_acknowledged'],
                        ];
                    }
                }
                $byPolicy[$policyId] = [
                    'version'      => (string) $campaign['version'],
                    'ack_state'    => $state,
                    'acknowledged' => $acknowledged,
                    'due_date'     => $dueDate,
                    'late'         => $state === PolicyLibraryRules::ACK_TO_CONFIRM && date('Y-m-d') > $dueDate,
                    'history'      => $history,
                ] + $entry;
            }
        }

        foreach (self::visibleWithoutDistribution($usersId, array_keys($byPolicy)) as $row) {
            $policyId = (int) $row['id'];
            $entry = self::entryOf($policyId, $row, $readerEntity);
            if ($entry === null) {
                continue;
            }
            $campaign = PolicyAcknowledgement::getCurrentCampaign($policyId);
            $byPolicy[$policyId] = [
                'version'      => $campaign !== null ? (string) $campaign['version']
                    : ((string) $row['policy_status'] === PolicyLifecycle::STATUS_APPROVED
                        ? (string) $row['policy_version'] : ''),
                'ack_state'    => PolicyLibraryRules::ACK_NOT_SENT,
                'acknowledged' => '',
                'due_date'     => '',
                'late'         => false,
            ] + $entry;
        }

        return PolicyLibraryRules::sort(array_values($byPolicy));
    }

    /**
     * Lignes de campagne de la personne, par politique puis par campagne, la plus récente d'abord.
     *
     * @param list<int> $policyIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private static function linesOf(int $usersId, array $policyIds): array
    {
        global $DB;

        $lines = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'l.date_acknowledged', 'l.date_creation', 'c.id AS campaign_id', 'c.version',
                    'c.plugin_grcmanager_policies_id',
                ],
                'FROM'       => PolicyAcknowledgement::LINES_TABLE . ' AS l',
                'INNER JOIN' => [
                    PolicyAcknowledgement::CAMPAIGNS_TABLE . ' AS c' => [
                        'FKEY' => ['l' => 'plugin_grcmanager_policycampaigns_id', 'c' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'l.users_id'                      => $usersId,
                    'c.plugin_grcmanager_policies_id' => $policyIds,
                ],
                'ORDER'      => ['c.id DESC'],
            ]) as $row
        ) {
            $lines[(int) $row['plugin_grcmanager_policies_id']][(int) $row['campaign_id']] = $row;
        }

        return $lines;
    }

    /**
     * Le titre d'une politique peut-il être montré à cette personne hors de la fiche (élément lié à un
     * article de la base de connaissances) ? Même règle que la bibliothèque, sans charger la liste.
     */
    public static function canSeeTitle(Policy $policy, int $usersId): bool
    {
        $status = (string) ($policy->fields['status'] ?? '');
        $approvedText = $policy->fields['approved_text'] ?? null;
        if (
            $usersId <= 0
            || PolicyLifecycle::isWithdrawn($status)
            || !PolicyLifecycle::hasApprovedVersion($status, $approvedText === null ? null : (string) $approvedText)
        ) {
            return false;
        }

        return PolicyLibraryRules::isVisible(
            (string) ($policy->fields['confidentiality'] ?? ''),
            PolicyAcknowledgement::isInAudience($policy->getID(), $usersId),
            isset($_SESSION['glpiactiveentities']),
            (int) ($policy->fields['users_id'] ?? 0) === $usersId
        );
    }

    /**
     * Issue #1783 (lot 3) : politiques visibles sans diffusion à la personne : publiques (entités de
     * la session) et restreintes dont elle est gestionnaire. Jamais une politique interne.
     *
     * @param list<int> $exclude politiques déjà dans la bibliothèque (diffusion)
     * @return list<array<string, mixed>>
     */
    private static function visibleWithoutDistribution(int $usersId, array $exclude): array
    {
        global $DB;

        // Personne connectée de l'entité : entités de la session.
        $inEntity = isset($_SESSION['glpiactiveentities']);
        $editor = self::isPolicyEditor($usersId);
        $where = [
            'p.confidentiality' => [
                PolicyLibraryRules::CONFIDENTIALITY_PUBLIC, PolicyLibraryRules::CONFIDENTIALITY_RESTRICTED,
            ],
            ['NOT' => ['p.status' => PolicyLifecycle::STATUS_ARCHIVED]],
        ];
        if ($inEntity) {
            $where[] = getEntitiesRestrictCriteria('p', '', '', true);
        }
        if ($exclude !== []) {
            $where[] = ['NOT' => ['p.id' => $exclude]];
        }

        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => array_merge(['p.id'], self::POLICY_COLUMNS),
                'FROM'   => Policy::getTable() . ' AS p',
                'WHERE'  => $where,
            ]) as $row
        ) {
            $manager = $editor || (int) $row['policy_owner'] === $usersId;
            if (PolicyLibraryRules::isVisible((string) $row['confidentiality'], false, $inEntity, $manager)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Gestionnaire des politiques : la personne connectée elle-même, avec le droit de modifier les
     * politiques. Le droit d'une autre personne n'est jamais déduit de la session en cours.
     */
    private static function isPolicyEditor(int $usersId): bool
    {
        return $usersId === (int) Session::getLoginUserID()
            && (bool) Session::haveRight(Policy::RIGHTNAME, UPDATE);
    }

    /**
     * Partie commune d'une ligne : texte approuvé en vigueur, catalogue, classification. Null pour
     * un premier brouillon (aucune version approuvée).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private static function entryOf(int $policyId, array $row, ?int $readerEntity): ?array
    {
        // Seule une version approuvée en vigueur : jamais un premier brouillon (aucun texte approuvé).
        $approvedText = $row['approved_text'] === null ? null : (string) $row['approved_text'];
        if (!PolicyLifecycle::hasApprovedVersion((string) $row['policy_status'], $approvedText)) {
            return null;
        }
        $category = (string) ($row['category'] ?? '');
        $type = (string) ($row['policy_type'] ?? '');

        return [
            'policies_id'     => $policyId,
            'code'            => (string) ($row['code'] ?? ''),
            'title'           => (string) $row['title'],
            'text'            => PolicyAcknowledgement::approvedTextOf([
                'description'   => $row['description'],
                'status'        => $row['policy_status'],
                'approved_text' => $row['approved_text'],
                'entities_id'   => $row['policy_entities_id'],
            ], $readerEntity),
            'approval_date'   => (string) ($row['approval_date'] ?? ''),
            'group'           => PolicyCatalogRules::groupOf($category, $type),
            'domain'          => $category === OperatingProcedureRules::CATEGORY_PROCEDURE
                ? (string) ($row['procedure_domain'] ?? '') : '',
            'confidentiality' => PolicyLibraryRules::sanitizeConfidentiality($row['confidentiality'] ?? null),
            'logged'          => !empty($row['log_consultations']),
            'history'         => [],
        ];
    }

    /**
     * Issue #1783 (lot 3) : la personne peut-elle lire cette politique dans sa bibliothèque ? Même
     * règle que la liste (une seule source) : page de lecture et documents.
     */
    public static function isReadable(int $policyId, int $usersId): bool
    {
        return $policyId > 0 && self::findEntry($policyId, $usersId) !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findEntry(int $policyId, int $usersId): ?array
    {
        foreach (self::getEntries($usersId) as $entry) {
            if ($entry['policies_id'] === $policyId) {
                return $entry;
            }
        }

        return null;
    }

    /** Nombre de politiques de la bibliothèque de la personne (compteur de l'onglet). */
    public static function countFor(int $usersId): int
    {
        return count(self::getEntries($usersId));
    }

    // ---------------------------------------------------------------------------------------------
    // Onglet des préférences et page
    // ---------------------------------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Preference) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(),
            self::countFor((int) Session::getLoginUserID()),
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Preference) {
            return false;
        }
        self::show((int) Session::getLoginUserID(), '');

        return true;
    }

    /**
     * Documents de la politique remis au lecteur (PolicyAcknowledgement::getPolicyDocuments()), dont
     * le fichier existe : jamais un lien qui mènerait à une page introuvable.
     *
     * @return list<array{id: int, name: string, url: string}>
     */
    private static function availableDocuments(int $policyId): array
    {
        $available = [];
        foreach (PolicyAcknowledgement::getPolicyDocuments($policyId) as $document) {
            $item = new Document();
            if (
                $item->getFromDB($document['id'])
                && (string) $item->fields['filepath'] !== ''
                && is_file(GLPI_DOC_DIR . '/' . $item->fields['filepath'])
            ) {
                $available[] = $document;
            }
        }

        return $available;
    }

    /**
     * Bibliothèque de la personne, filtrée par la recherche (vide : toute la bibliothèque) puis par
     * type (vide : tous les types). Le public est appliqué d'abord (getEntries()) : résultats,
     * compteurs par type, extraits et suggestions ne portent que sur ce qui est destiné à la personne.
     */
    public static function show(int $usersId, string $query, string $group = ''): void
    {
        $entries = self::getEntries($usersId);
        $query = PolicyLibraryRules::normalizeQuery($query);
        $group = PolicyCatalogRules::sanitizeGroup($group);
        $found = PolicyLibraryRules::search($entries, $query);
        $configured = PolicyCatalog::types();
        $groupCounts = PolicyCatalogRules::groupCounts($found, $configured);
        $results = PolicyCatalogRules::filterByGroup($found, $group);

        self::render([
            'query'        => $query,
            'group'        => $group,
            'total'        => count($entries),
            'found'        => count($found),
            'results'      => count($results),
            'groups'       => self::renderGroups($results, $query, $configured, $group === ''),
            'group_counts' => self::groupFilter($groupCounts),
            'suggestions'  => PolicyLibraryRules::suggestions($entries),
            'single'       => false,
        ]);
    }

    /**
     * Issue #1783 (lot 4) : page de lecture d'une politique de la bibliothèque. Refusée (403) pour
     * toute politique qui n'est pas destinée à la personne, qu'elle existe ou non. Ouverture notée
     * dans le journal de consultation si la case de la politique est cochée.
     */
    public static function showOne(int $usersId, int $policyId): void
    {
        $entry = self::findEntry($policyId, $usersId);
        if ($entry === null) {
            throw new AccessDeniedHttpException();
        }
        PolicyConsultation::recordIfEnabled($policyId, $usersId);
        $configured = PolicyCatalog::types();

        self::render([
            'query'        => '',
            'group'        => '',
            'total'        => 1,
            'found'        => 1,
            'results'      => 1,
            'groups'       => self::renderGroups([$entry], '', $configured, false, true),
            'group_counts' => [],
            'suggestions'  => [],
            'single'       => true,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function render(array $data): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/policy_library.html.twig', $data + [
            'action'      => self::getSearchURL(),
            'to_read_url' => PolicyAcknowledgement::getMineURL(),
            'max_length'  => PolicyLibraryRules::QUERY_MAX_LENGTH,
            'states'      => [
                'confirmed'     => PolicyLibraryRules::ACK_CONFIRMED,
                'to_confirm'    => PolicyLibraryRules::ACK_TO_CONFIRM,
                'not_confirmed' => PolicyLibraryRules::ACK_NOT_CONFIRMED,
                'not_sent'      => PolicyLibraryRules::ACK_NOT_SENT,
            ],
            'confidentiality' => [
                'public'     => PolicyLibraryRules::CONFIDENTIALITY_PUBLIC,
                'restricted' => PolicyLibraryRules::CONFIDENTIALITY_RESTRICTED,
            ],
        ]);
    }

    /**
     * Choix du filtre par type : groupes présents dans les résultats de la recherche, avec leur
     * nombre.
     *
     * @param array<string, int> $counts
     * @return list<array{key: string, label: string, count: int}>
     */
    private static function groupFilter(array $counts): array
    {
        $list = [];
        foreach ($counts as $key => $count) {
            $list[] = ['key' => (string) $key, 'label' => PolicyCatalog::typeLabel((string) $key), 'count' => $count];
        }

        return $list;
    }

    /**
     * Lignes prêtes pour le gabarit, regroupées par type dans l'ordre du catalogue.
     *
     * @param list<array<string, mixed>> $results
     * @param list<string> $configured
     * @return list<array{key: string, label: string, rows: list<array<string, mixed>>}>
     */
    private static function renderGroups(
        array $results,
        string $query,
        array $configured,
        bool $withHeadings,
        bool $opened = false
    ): array {
        $groups = [];
        foreach (PolicyCatalogRules::groupEntries($results, $configured) as $key => $entries) {
            $rows = [];
            foreach ($entries as $entry) {
                $rows[] = self::renderRow($entry, $query, $opened);
            }
            $groups[] = [
                'key'     => (string) $key,
                'label'   => PolicyCatalog::typeLabel((string) $key),
                'heading' => $withHeadings,
                'rows'    => $rows,
            ];
        }

        return $groups;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private static function renderRow(array $entry, string $query, bool $opened): array
    {
        // Politique au journal de consultation : le texte et les documents ne s'ouvrent que par sa
        // page de lecture, qui note l'ouverture. Aucun extrait n'est montré dans la liste.
        $inline = $opened || !$entry['logged'];
        $inText = $query !== '' && PolicyLibraryRules::textMatches((string) $entry['text'], $query);

        return [
            'policies_id'        => $entry['policies_id'],
            'code'               => $entry['code'],
            'title'              => $entry['title'],
            'version'            => $entry['version'],
            'text'               => $inline ? $entry['text'] : '',
            'inline'             => $inline,
            'opened'             => $opened,
            'logged'             => $entry['logged'],
            'read_url'           => self::getReadURL((int) $entry['policies_id']),
            'type_label'         => PolicyCatalog::typeLabel((string) $entry['group']),
            'domain_label'       => $entry['domain'] !== ''
                ? OperatingProcedure::domainLabel((string) $entry['domain']) : '',
            'confidentiality'    => $entry['confidentiality'],
            'confidentiality_label' => PolicyLibraryFields::confidentialityLabel((string) $entry['confidentiality']),
            'excerpt'            => $inText && $inline
                ? PolicyLibraryRules::excerpt((string) $entry['text'], $query) : null,
            'in_text'            => $inText,
            'ack_state'          => $entry['ack_state'],
            'late'               => $entry['late'],
            'acknowledged_text'  => $entry['acknowledged'] !== '' ? Html::convDateTime($entry['acknowledged']) : '',
            'due_text'           => $entry['due_date'] !== '' ? Html::convDate($entry['due_date']) : '',
            'approval_text'      => $entry['approval_date'] !== '' ? Html::convDate($entry['approval_date']) : '',
            'documents'          => $inline ? self::availableDocuments((int) $entry['policies_id']) : [],
            'history_text'       => array_map(static fn (array $h): array => $h + [
                'acknowledged_text' => Html::convDateTime($h['acknowledged']),
            ], $entry['history']),
        ];
    }

    /** Page de lecture d'une politique de la bibliothèque. */
    public static function getReadURL(int $policyId): string
    {
        return self::getSearchURL() . '?id=' . $policyId;
    }
}
