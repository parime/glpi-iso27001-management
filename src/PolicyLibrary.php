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
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Html;
use Preference;
use Session;

/**
 * Issue #1783 (lot 1) : « Mes politiques », bibliothèque en lecture des politiques qui s'adressent à
 * la personne connectée, sans aucun droit sur le plugin.
 *
 * Public : une politique y figure seulement si la personne fait partie de la campagne de prise de
 * connaissance EN VIGUEUR de cette politique (la plus récente, comme pour les documents, issue
 * #1584). Une politique retirée (archivée) n'y figure plus ; ses accusés restent en base pour
 * l'audit. Le texte montré est celui de la version approuvée en vigueur (texte figé à
 * l'approbation, jamais un brouillon en préparation).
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

    /**
     * Politiques de la personne : une ligne par politique, campagne en vigueur seulement, hors
     * politiques retirées.
     *
     * @return list<array{policies_id: int, code: string, title: string, version: string, text: string,
     *     approval_date: string, ack_state: string, acknowledged: string, due_date: string, late: bool,
     *     history: list<array{version: string, acknowledged: string}>}>
     */
    public static function getEntries(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $readerEntity = isset($_SESSION['glpiactive_entity']) ? (int) Session::getActiveEntity() : null;
        $byPolicy = [];
        $history = [];
        $currentIds = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'l.date_acknowledged', 'c.id AS campaign_id', 'c.version AS campaign_version',
                    'c.status AS campaign_status', 'c.due_date', 'c.plugin_grcmanager_policies_id',
                    'p.title', 'p.code', 'p.description', 'p.status AS policy_status', 'p.approved_text',
                    'p.approval_date', 'p.entities_id AS policy_entities_id',
                ],
                'FROM'       => PolicyAcknowledgement::LINES_TABLE . ' AS l',
                'INNER JOIN' => [
                    PolicyAcknowledgement::CAMPAIGNS_TABLE . ' AS c' => [
                        'FKEY' => ['l' => 'plugin_grcmanager_policycampaigns_id', 'c' => 'id'],
                    ],
                    Policy::getTable() . ' AS p' => [
                        'FKEY' => ['c' => 'plugin_grcmanager_policies_id', 'p' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'l.users_id' => $usersId,
                    // Politique retirée : hors de la bibliothèque (ses accusés restent en base).
                    ['NOT' => ['p.status' => PolicyLifecycle::STATUS_ARCHIVED]],
                ],
                'ORDER'      => ['c.id DESC'],
            ]) as $row
        ) {
            $policyId = (int) $row['plugin_grcmanager_policies_id'];
            $acknowledged = (string) ($row['date_acknowledged'] ?? '');
            $currentIds[$policyId] ??= (int) (PolicyAcknowledgement::getCurrentCampaign($policyId)['id'] ?? 0);
            if ($currentIds[$policyId] !== (int) $row['campaign_id']) {
                // Campagne remplacée : seule une confirmation passée reste, en historique.
                if ($acknowledged !== '') {
                    $history[$policyId][] = [
                        'version'      => (string) $row['campaign_version'],
                        'acknowledged' => $acknowledged,
                    ];
                }
                continue;
            }
            // Seule une version approuvée en vigueur : jamais un premier brouillon (aucun texte approuvé).
            $approvedText = $row['approved_text'] === null ? null : (string) $row['approved_text'];
            if (!PolicyLifecycle::hasApprovedVersion((string) $row['policy_status'], $approvedText)) {
                continue;
            }
            $state = PolicyLibraryRules::ackState($acknowledged, (string) $row['campaign_status']);
            $byPolicy[$policyId] = [
                'policies_id'   => $policyId,
                'code'          => (string) ($row['code'] ?? ''),
                'title'         => (string) $row['title'],
                'version'       => (string) $row['campaign_version'],
                'text'          => PolicyAcknowledgement::approvedTextOf([
                    'description'   => $row['description'],
                    'status'        => $row['policy_status'],
                    'approved_text' => $row['approved_text'],
                    'entities_id'   => $row['policy_entities_id'],
                ], $readerEntity),
                'approval_date' => (string) ($row['approval_date'] ?? ''),
                'ack_state'     => $state,
                'acknowledged'  => $acknowledged,
                'due_date'      => (string) $row['due_date'],
                'late'          => $state === PolicyLibraryRules::ACK_TO_CONFIRM
                    && date('Y-m-d') > (string) $row['due_date'],
                'history'       => [],
            ];
        }
        // L'historique n'est montré que pour une politique de la bibliothèque (public en vigueur).
        foreach ($byPolicy as $policyId => $entry) {
            $byPolicy[$policyId]['history'] = $history[$policyId] ?? [];
        }

        return PolicyLibraryRules::sort(array_values($byPolicy));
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

    /** Bibliothèque de la personne, filtrée par la recherche (vide : toute la bibliothèque). */
    public static function show(int $usersId, string $query): void
    {
        $entries = self::getEntries($usersId);
        $query = PolicyLibraryRules::normalizeQuery($query);
        $results = [];
        foreach (PolicyLibraryRules::search($entries, $query) as $entry) {
            $results[] = $entry + [
                'acknowledged_text'  => $entry['acknowledged'] !== '' ? Html::convDateTime($entry['acknowledged']) : '',
                'due_text'           => Html::convDate($entry['due_date']),
                'approval_text'      => $entry['approval_date'] !== '' ? Html::convDate($entry['approval_date']) : '',
                'documents'          => self::availableDocuments($entry['policies_id']),
                'history_text'       => array_map(static fn (array $h): array => $h + [
                    'acknowledged_text' => Html::convDateTime($h['acknowledged']),
                ], $entry['history']),
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/policy_library.html.twig', [
            'query'       => $query,
            'total'       => count($entries),
            'results'     => $results,
            'suggestions' => PolicyLibraryRules::suggestions($entries),
            'action'      => self::getSearchURL(),
            'to_read_url' => PolicyAcknowledgement::getMineURL(),
            'max_length'  => PolicyLibraryRules::QUERY_MAX_LENGTH,
            'states'      => [
                'confirmed'     => PolicyLibraryRules::ACK_CONFIRMED,
                'to_confirm'    => PolicyLibraryRules::ACK_TO_CONFIRM,
                'not_confirmed' => PolicyLibraryRules::ACK_NOT_CONFIRMED,
            ],
        ]);
    }
}
