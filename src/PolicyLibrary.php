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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules;
use Html;
use Preference;
use Session;

/**
 * Issue #1783 : bibliothèque « Mes politiques ». Liste permanente, en lecture seule, des politiques
 * qu'une personne a reçues par une campagne de prise de connaissance (PolicyAcknowledgement), dans
 * leur version approuvée en vigueur, avec l'état de sa confirmation, et recherche par code et par nom.
 *
 * Aucun droit sur le plugin n'est demandé : comme « Politiques à lire », chacun ne voit que ce qui lui
 * a été diffusé. Le filtre de public passe avant la recherche : la liste de départ ne contient que les
 * politiques dont la personne est dans le public de la campagne en cours (isInAudience()) ; résultats
 * et compteurs en sont tirés. Une politique hors de cette liste (autre public, retirée, jamais
 * approuvée, inexistante) n'est jamais ouverte, avec la même réponse dans tous les cas.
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

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/policylibrary.php';
    }

    public static function getEntryURL(int $policyId): string
    {
        return self::getSearchURL() . '?id=' . $policyId;
    }

    /**
     * Politiques de la bibliothèque de la personne, triées par code puis par titre.
     *
     * @return list<array{policies_id: int, code: string, title: string, version: string, state: string,
     *     acknowledged: ?string, due_date: string, line_id: int, status: string, approved_text: ?string,
     *     description: string, entities_id: int}>
     */
    public static function getLibrary(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $list = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'l.id AS line_id', 'l.date_acknowledged', 'c.id AS campaign_id', 'c.version AS campaign_version',
                    'c.status AS campaign_status', 'c.due_date', 'c.plugin_grcmanager_policies_id', 'p.title', 'p.code',
                    'p.version', 'p.status', 'p.approved_text', 'p.description', 'p.entities_id',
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
                'WHERE'      => ['l.users_id' => $usersId],
                'ORDER'      => ['c.id DESC'],
            ]) as $row
        ) {
            $policyId = (int) $row['plugin_grcmanager_policies_id'];
            if (isset($list[$policyId])) {
                continue;
            }
            // Filtre de public : seule la campagne en cours de la politique ouvre la bibliothèque.
            $current = PolicyAcknowledgement::getCurrentCampaign($policyId);
            if ($current === null || (int) $current['id'] !== (int) $row['campaign_id']) {
                continue;
            }
            $status = (string) $row['status'];
            $approvedText = $row['approved_text'] === null ? null : (string) $row['approved_text'];
            if (!PolicyLibraryRules::hasApprovedVersion($status, $approvedText)) {
                continue;
            }
            $acknowledged = $row['date_acknowledged'] ?: null;
            $list[$policyId] = [
                'policies_id'   => $policyId,
                'code'          => (string) ($row['code'] ?? ''),
                'title'         => (string) $row['title'],
                'version'       => PolicyLibraryRules::displayedVersion(
                    $status,
                    (string) $row['version'],
                    (string) $row['campaign_version']
                ),
                'state'         => PolicyLibraryRules::acknowledgementState(
                    $acknowledged,
                    (string) $row['campaign_status']
                ),
                'acknowledged'  => $acknowledged,
                'due_date'      => (string) $row['due_date'],
                'line_id'       => (int) $row['line_id'],
                'status'        => $status,
                'approved_text' => $approvedText,
                'description'   => (string) $row['description'],
                'entities_id'   => (int) $row['entities_id'],
            ];
        }
        $list = array_values($list);
        usort(
            $list,
            static fn (array $a, array $b): int => [$a['code'] === '', $a['code'], $a['title']]
                <=> [$b['code'] === '', $b['code'], $b['title']]
        );

        return $list;
    }

    /**
     * Recherche par code et par nom dans la bibliothèque de la personne (filtre de public appliqué
     * avant : getLibrary()).
     *
     * @return list<array<string, mixed>>
     */
    public static function search(int $usersId, string $query): array
    {
        $query = PolicyLibraryRules::sanitizeQuery($query);

        return array_values(array_filter(
            self::getLibrary($usersId),
            static fn (array $row): bool => PolicyLibraryRules::matches($row, $query)
        ));
    }

    /**
     * Politique de la bibliothèque de la personne, null si elle n'en fait pas partie.
     *
     * @return array<string, mixed>|null
     */
    public static function getEntry(int $policyId, int $usersId): ?array
    {
        foreach (self::getLibrary($usersId) as $row) {
            if ($row['policies_id'] === $policyId) {
                return $row;
            }
        }

        return null;
    }

    public static function canRead(int $policyId, int $usersId): bool
    {
        return $policyId > 0 && self::getEntry($policyId, $usersId) !== null;
    }

    // ---------------------------------------------------------------------------------------------
    // Affichage
    // ---------------------------------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Preference) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(),
            count(self::getLibrary((int) Session::getLoginUserID())),
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Preference) {
            return false;
        }
        self::showList((int) Session::getLoginUserID(), '');

        return true;
    }

    public static function showList(int $usersId, string $query): void
    {
        $query = PolicyLibraryRules::sanitizeQuery($query);
        $total = count(self::getLibrary($usersId));
        $rows = [];
        foreach (self::search($usersId, $query) as $row) {
            $rows[] = self::present($row);
        }
        TemplateRenderer::getInstance()->display('@grcmanager/policy_library.html.twig', [
            'rows'       => $rows,
            'total'      => $total,
            'query'      => $query,
            'search_url' => self::getSearchURL(),
            'to_read'    => PolicyAcknowledgement::getMineURL(),
        ]);
    }

    /**
     * @param array<string, mixed> $row ligne de getLibrary()
     */
    public static function showEntry(array $row): void
    {
        $readerEntity = isset($_SESSION['glpiactive_entity']) ? (int) Session::getActiveEntity() : null;
        TemplateRenderer::getInstance()->display('@grcmanager/policy_library_entry.html.twig', [
            'row'       => self::present($row),
            // Texte figé à la dernière approbation, jamais le brouillon d'une nouvelle version (#1555).
            'text'      => PolicyAcknowledgement::approvedTextOf($row, $readerEntity),
            'documents' => PolicyAcknowledgement::getPolicyDocuments((int) $row['policies_id']),
            'back_url'  => self::getSearchURL(),
            'to_read'   => PolicyAcknowledgement::getMineURL(),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'policies_id'       => $row['policies_id'],
            'code'              => $row['code'],
            'title'             => $row['title'],
            'version'           => $row['version'],
            'state'             => $row['state'],
            'acknowledged_text' => $row['acknowledged'] !== null ? Html::convDateTime($row['acknowledged']) : '',
            'due_text'          => Html::convDate($row['due_date']),
            'url'               => self::getEntryURL((int) $row['policies_id']),
        ];
    }
}
