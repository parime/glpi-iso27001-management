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
use CommonITILObject;
use Computer;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\AiToolUsageTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogStore;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolUsageRules as Rules;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use Session;
use Software;
use Ticket;

/**
 * Issue #1825 : usages d'IA repérés sur le parc. Les logiciels inventoriés par GLPI sont rapprochés
 * du catalogue des outils d'IA connus (assistants, agents, serveurs MCP, modèles locaux ; modifiable
 * dans la configuration, onglet Parc), puis du registre des systèmes d'IA et des applications
 * approuvées : déclaré, refusé ou non déclaré. Pour chaque outil : postes et utilisateurs, plus
 * ancienne installation connue et dernier inventaire.
 *
 * Sous-page de la rubrique « Réglementations », après le registre des systèmes d'IA. Lecture seule et
 * aucune action automatique : la personne choisit de créer la fiche du système d'IA pré-remplie,
 * d'inscrire l'outil aux applications approuvées ou refusées, ou d'ouvrir un ticket (un par outil et
 * par entité tant qu'il reste ouvert). Rien n'est envoyé à l'extérieur.
 *
 * Droits : ceux du registre des systèmes d'IA (référentiel AI Act ou ISO/IEC 42001 activé) et la
 * lecture native des logiciels ; postes et utilisateurs avec la lecture native des ordinateurs ;
 * ticket avec la création native des tickets. Entités de la session, parc actif (#1818).
 */
final class AiToolUsage extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Logiciels inventoriés lus au plus pour le rapprochement. */
    private const INVENTORY_LIMIT = 10000;

    /** Installations lues au plus pour les outils repérés. */
    private const INSTALL_LIMIT = 20000;

    /** Postes et utilisateurs cités au plus par outil (le nombre total est toujours donné). */
    public const NAMES_LIMIT = 10;

    public static function getTypeName($nb = 0)
    {
        return _n('Detected AI usage', 'Detected AI usages', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-radar-2';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/aitoolusage.php';
    }

    /** Registre des systèmes d'IA lisible et lecture native des logiciels. */
    public static function canView(): bool
    {
        return AiSystem::canView() && (bool) Software::canView();
    }

    /** Postes et utilisateurs : données des ordinateurs. */
    public static function canSeeComputers(): bool
    {
        return (bool) Computer::canView();
    }

    public static function canOpenTicket(): bool
    {
        return self::canView() && (bool) Ticket::canCreate();
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_ASSISTANT   => __('AI assistant', 'grcmanager'),
            Rules::KIND_AGENT       => __('AI agent (acts on files or tools)', 'grcmanager'),
            Rules::KIND_MCP_SERVER  => __('MCP server (gives an assistant access to files or tools)', 'grcmanager'),
            Rules::KIND_LOCAL_MODEL => __('Local model (runs on the computer)', 'grcmanager'),
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function kindBadges(): array
    {
        $labels = [
            Rules::KIND_ASSISTANT   => __('Assistant', 'grcmanager'),
            Rules::KIND_AGENT       => __('Agent', 'grcmanager'),
            Rules::KIND_MCP_SERVER  => __('MCP server', 'grcmanager'),
            Rules::KIND_LOCAL_MODEL => __('Local model', 'grcmanager'),
        ];
        $style = [
            Rules::KIND_ASSISTANT   => ['bg-blue-subtle text-blue-emphasis', 'ti-message-chatbot'],
            Rules::KIND_AGENT       => ['bg-purple-subtle text-purple-emphasis', 'ti-robot'],
            Rules::KIND_MCP_SERVER  => ['bg-orange-subtle text-orange-emphasis', 'ti-plug-connected'],
            Rules::KIND_LOCAL_MODEL => ['bg-teal-subtle text-teal-emphasis', 'ti-cpu'],
        ];
        $badges = [];
        foreach ($labels as $kind => $label) {
            $badges[$kind] = ['label' => $label, 'class' => $style[$kind][0], 'icon' => $style[$kind][1]];
        }

        return $badges;
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function registerBadges(): array
    {
        return [
            Rules::REGISTER_UNDECLARED => [
                'label' => __('Not declared', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-alert-triangle',
            ],
            Rules::REGISTER_REFUSED    => [
                'label' => __('Refused but installed', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-ban',
            ],
            Rules::REGISTER_DECLARED   => [
                'label' => __('Declared', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
        ];
    }

    // ------------------------------------------------------------------ Inventaire.

    /**
     * Logiciels installés sur un élément visible (entités de la session), hors corbeille.
     *
     * @return array<int, string> Identifiant du logiciel => nom.
     */
    public static function inventorySoftwares(): array
    {
        global $DB;

        $where = [
            'glpi_items_softwareversions.is_deleted'       => 0,
            'glpi_items_softwareversions.is_deleted_item'  => 0,
            'glpi_items_softwareversions.is_template_item' => 0,
            'glpi_softwares.is_deleted'                    => 0,
            'glpi_softwares.is_template'                   => 0,
        // Issue #1057 : pas de colonne is_recursive sur glpi_items_softwareversions.
        ] + getEntitiesRestrictCriteria('glpi_items_softwareversions', '', '', false);
        $softwares = [];
        foreach (
            $DB->request([
                'SELECT'     => ['glpi_softwares.id', 'glpi_softwares.name'],
                'DISTINCT'   => true,
                'FROM'       => 'glpi_items_softwareversions',
                'INNER JOIN' => [
                    'glpi_softwareversions' => ['FKEY' => [
                        'glpi_softwareversions'       => 'id',
                        'glpi_items_softwareversions' => 'softwareversions_id',
                    ]],
                    'glpi_softwares'        => ['FKEY' => [
                        'glpi_softwares'        => 'id',
                        'glpi_softwareversions' => 'softwares_id',
                    ]],
                ],
                'WHERE'      => $where,
                'LIMIT'      => self::INVENTORY_LIMIT,
            ]) as $row
        ) {
            $softwares[(int) $row['id']] = (string) $row['name'];
        }

        return $softwares;
    }

    /**
     * Installations des logiciels repérés sur les ordinateurs visibles du parc actif.
     *
     * @param list<int> $softwareIds
     * @return list<array{softwares_id: int, computers_id: int, computer: string, users_id: int,
     *     date_install: ?string, last_inventory: ?string}>
     */
    public static function installs(array $softwareIds): array
    {
        global $DB;

        if ($softwareIds === []) {
            return [];
        }
        $where = [
            'glpi_softwareversions.softwares_id'           => $softwareIds,
            'glpi_items_softwareversions.is_deleted'       => 0,
            'glpi_items_softwareversions.is_deleted_item'  => 0,
            'glpi_items_softwareversions.is_template_item' => 0,
            'glpi_computers.is_deleted'                    => 0,
            'glpi_computers.is_template'                   => 0,
        ];
        $where = ActiveFleet::restrict($where, 'glpi_computers');
        $entityWhere = array_values(array_filter(
            [
                getEntitiesRestrictCriteria('glpi_items_softwareversions', '', '', false),
                getEntitiesRestrictCriteria('glpi_computers', '', '', false),
            ],
            static fn (array $criteria): bool => $criteria !== []
        ));
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_softwareversions.softwares_id',
                    'glpi_computers.id AS computers_id',
                    'glpi_computers.name AS computer',
                    'glpi_computers.users_id',
                    'glpi_computers.last_inventory_update',
                    'glpi_items_softwareversions.date_install',
                ],
                'FROM'       => 'glpi_items_softwareversions',
                'INNER JOIN' => [
                    'glpi_softwareversions' => ['FKEY' => [
                        'glpi_items_softwareversions' => 'softwareversions_id',
                        'glpi_softwareversions'       => 'id',
                    ]],
                    'glpi_computers'        => ['FKEY' => [
                        'glpi_items_softwareversions' => 'items_id',
                        'glpi_computers'              => 'id',
                        ['AND' => ['glpi_items_softwareversions.itemtype' => Computer::class]],
                    ]],
                ],
                'WHERE'      => array_merge($where, $entityWhere),
                'ORDER'      => ['glpi_computers.name'],
                'LIMIT'      => self::INSTALL_LIMIT,
            ]) as $row
        ) {
            $rows[] = [
                'softwares_id'   => (int) $row['softwares_id'],
                'computers_id'   => (int) $row['computers_id'],
                'computer'       => (string) $row['computer'],
                'users_id'       => (int) $row['users_id'],
                'date_install'   => isset($row['date_install']) ? (string) $row['date_install'] : null,
                'last_inventory' => isset($row['last_inventory_update'])
                    ? (string) $row['last_inventory_update']
                    : null,
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Registres.

    /**
     * Fiches des registres qui concernent l'outil : systèmes d'IA puis applications approuvées.
     *
     * @param array<int, string>          $softwares
     * @param list<array<string, mixed>>  $systems
     * @param list<array<string, mixed>>  $applications
     * @return list<array{status: string, name: string, url: string, owner: int}>
     */
    public static function sheetsFor(string $toolName, array $softwares, array $systems, array $applications): array
    {
        $sheets = [];
        foreach ($systems as $system) {
            if (Rules::sheetConcerns($toolName, $softwares, (int) $system['softwares_id'], (string) $system['name'])) {
                $sheets[] = [
                    'status' => (string) $system['status'],
                    'name'   => (string) $system['name'],
                    'url'    => AiSystem::getFormURLWithID((int) $system['id']),
                    'owner'  => (int) $system['users_id_owner'],
                ];
            }
        }
        foreach ($applications as $application) {
            if (
                Rules::sheetConcerns(
                    $toolName,
                    $softwares,
                    (int) $application['softwares_id'],
                    (string) $application['appliance_name']
                )
            ) {
                $sheets[] = [
                    'status' => ApprovedApplicationRules::sanitizeStatus($application['status']),
                    'name'   => (string) $application['appliance_name'],
                    'url'    => \Appliance::getFormURLWithID((int) $application['appliances_id']),
                    'owner'  => (int) $application['users_id_owner'],
                ];
            }
        }

        return $sheets;
    }

    // ------------------------------------------------------------------ Liste.

    /**
     * Outils d'IA repérés dans les entités de la session : non déclarés d'abord, puis refusés, puis
     * déclarés ; les plus répandus d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function detections(): array
    {
        if (!self::canView()) {
            return [];
        }
        $tools = [];
        $toolTerms = [];
        foreach (AiToolCatalogStore::all(true) as $tool) {
            $tools[$tool['id']] = $tool;
            $toolTerms[$tool['id']] = $tool['terms'];
        }
        $matches = Rules::matchSoftwares(self::inventorySoftwares(), $toolTerms);
        if ($matches === []) {
            return [];
        }
        $softwareTool = [];
        foreach ($matches as $toolId => $softwares) {
            foreach (array_keys($softwares) as $softwareId) {
                $softwareTool[$softwareId] = $toolId;
            }
        }
        $installsByTool = [];
        foreach (self::installs(array_keys($softwareTool)) as $install) {
            $installsByTool[$softwareTool[$install['softwares_id']]][] = $install;
        }
        $systems = AiSystem::systems();
        $applications = ApprovedApplication::canViewRegister() ? ApprovedApplication::sheets() : [];
        $tickets = self::openTickets();
        $seeComputers = self::canSeeComputers();
        $rows = [];
        foreach ($matches as $toolId => $softwares) {
            $installs = $installsByTool[$toolId] ?? [];
            if ($installs === []) {
                continue;
            }
            $tool = $tools[$toolId];
            $summary = Rules::summarize($installs);
            $sheets = self::sheetsFor($tool['name'], $softwares, $systems, $applications);
            $register = Rules::registerStatus(array_column($sheets, 'status'));
            $softwareLinks = [];
            foreach ($softwares as $softwareId => $name) {
                $softwareLinks[] = ['name' => $name, 'url' => Software::getFormURLWithID($softwareId)];
            }
            $rows[] = [
                'id'           => $toolId,
                'name'         => $tool['name'],
                'vendor'       => $tool['vendor'],
                'kind'         => $tool['kind'],
                'register'     => $register,
                'sheets'       => $sheets,
                'softwares'    => $softwareLinks,
                'software_id'  => (int) array_key_first($softwares),
                'computers'    => count($summary['computers']),
                'users'        => count($summary['users']),
                'computer_list' => $seeComputers ? self::computerLinks($installs) : [],
                'user_list'    => $seeComputers ? self::userNames($summary['users']) : [],
                'first_seen'   => self::dateLabel($summary['first_seen'], false),
                'last_seen'    => self::dateLabel($summary['last_seen'], true),
                'ticket'       => $tickets[$toolId] ?? null,
            ];
        }
        $order = [Rules::REGISTER_UNDECLARED => 0, Rules::REGISTER_REFUSED => 1, Rules::REGISTER_DECLARED => 2];
        usort(
            $rows,
            static fn (array $a, array $b): int => [$order[$a['register']], -$a['computers'], $a['name']]
                <=> [$order[$b['register']], -$b['computers'], $b['name']]
        );

        return $rows;
    }

    private static function dateLabel(?string $value, bool $withTime): string
    {
        if ($value === null) {
            return '';
        }

        return (string) ($withTime ? Html::convDateTime($value) : Html::convDate($value));
    }

    /**
     * Postes cités pour un outil (les premiers par nom).
     *
     * @param list<array{computers_id: int, computer: string}> $installs
     * @return list<array{name: string, url: string}>
     */
    private static function computerLinks(array $installs): array
    {
        $links = [];
        foreach ($installs as $install) {
            $id = $install['computers_id'];
            if (!isset($links[$id])) {
                $links[$id] = [
                    'name' => $install['computer'] !== '' ? $install['computer'] : sprintf('#%d', $id),
                    'url'  => Computer::getFormURLWithID($id),
                ];
            }
            if (count($links) >= self::NAMES_LIMIT) {
                break;
            }
        }

        return array_values($links);
    }

    /**
     * @param list<int> $userIds
     * @return list<string>
     */
    private static function userNames(array $userIds): array
    {
        $names = [];
        foreach (array_slice($userIds, 0, self::NAMES_LIMIT) as $userId) {
            $names[] = (string) getUserName($userId);
        }
        sort($names);

        return $names;
    }

    // ------------------------------------------------------------------ Tickets.

    /**
     * Tickets encore ouverts pour un outil dans l'entité active.
     *
     * @return array<int, array{id: int, url: string}> Identifiant de l'outil => ticket.
     */
    public static function openTickets(): array
    {
        global $DB;

        $open = [];
        foreach (
            $DB->request([
                'SELECT'     => [AiToolUsageTables::TICKETS . '.plugin_grcmanager_aitools_id', 'glpi_tickets.id'],
                'FROM'       => AiToolUsageTables::TICKETS,
                'INNER JOIN' => [
                    'glpi_tickets' => ['FKEY' => [
                        'glpi_tickets'               => 'id',
                        AiToolUsageTables::TICKETS => 'tickets_id',
                    ]],
                ],
                'WHERE'      => [
                    AiToolUsageTables::TICKETS . '.entities_id' => Session::getActiveEntity(),
                    'glpi_tickets.is_deleted'                   => 0,
                    'NOT'                                       => [
                        'glpi_tickets.status' => [CommonITILObject::SOLVED, CommonITILObject::CLOSED],
                    ],
                ],
            ]) as $row
        ) {
            $open[(int) $row['plugin_grcmanager_aitools_id']] = [
                'id'  => (int) $row['id'],
                'url' => Ticket::getFormURLWithID((int) $row['id']),
            ];
        }

        return $open;
    }

    /**
     * Ouvre, à la demande de la personne, un ticket pour un outil repéré, dans l'entité active :
     * demandeur, la personne ; attribué au responsable de la fiche du registre qui concerne l'outil
     * s'il y en a un. Un seul ticket tant qu'il reste ouvert. Identifiant du ticket, 0 sinon.
     */
    public static function openTicket(int $toolId): int
    {
        global $DB;

        if (!self::canOpenTicket()) {
            return 0;
        }
        $tickets = self::openTickets();
        if (isset($tickets[$toolId])) {
            return 0;
        }
        $row = null;
        foreach (self::detections() as $detection) {
            if ($detection['id'] === $toolId) {
                $row = $detection;
                break;
            }
        }
        if ($row === null) {
            return 0;
        }
        $paragraphs = [
            sprintf(
                __('The AI tool "%1$s" (%2$s) was found by the software inventory on %3$d computer(s).', 'grcmanager'),
                $row['name'],
                self::kindLabels()[$row['kind']],
                $row['computers']
            ),
            sprintf(
                __('Status in the AI systems and approved applications registers: %s.', 'grcmanager'),
                self::registerBadges()[$row['register']]['label']
            ),
        ];
        if ($row['computer_list'] !== []) {
            $paragraphs[] = sprintf(
                __('Computers: %s', 'grcmanager'),
                implode(', ', array_column($row['computer_list'], 'name'))
            );
        }
        $paragraphs[] = __(
            'Check with the users what the tool is used for and which data it reaches, then record it in the AI '
                . 'systems register (approved or refused) or have it removed. Nothing was changed automatically.',
            'grcmanager'
        );
        $input = [
            'name'               => sprintf(__('AI tool found on the computers: %s', 'grcmanager'), $row['name']),
            'content'            => Fragment::ticketContent(
                $paragraphs,
                self::getSearchURL(),
                __('Open the detected AI usages', 'grcmanager')
            ),
            'type'               => Ticket::DEMAND_TYPE,
            'entities_id'        => Session::getActiveEntity(),
            '_users_id_requester' => (int) Session::getLoginUserID(),
        ];
        foreach ($row['sheets'] as $sheet) {
            if ($sheet['owner'] > 0) {
                $input['_users_id_assign'] = $sheet['owner'];
                break;
            }
        }
        $ticketId = (int) (new Ticket())->add($input);
        if ($ticketId > 0) {
            $DB->insert(AiToolUsageTables::TICKETS, [
                'plugin_grcmanager_aitools_id' => $toolId,
                'entities_id'                  => Session::getActiveEntity(),
                'tickets_id'                   => $ticketId,
                'users_id'                     => (int) Session::getLoginUserID(),
                'date_creation'                => date('Y-m-d H:i:s'),
            ]);
        }

        return $ticketId;
    }

    // ------------------------------------------------------------------ Écrans.

    public static function showPage(): void
    {
        $rows = self::detections();
        TemplateRenderer::getInstance()->display('@grcmanager/ai_tool_usage_page.html.twig', [
            'rows'             => $rows,
            'indicators'       => Rules::indicators($rows),
            'kind_badges'      => self::kindBadges(),
            'register_badges'  => self::registerBadges(),
            'see_computers'    => self::canSeeComputers(),
            'can_ticket'       => self::canOpenTicket(),
            'can_create'       => AiSystem::canCreate(),
            'show_apps'        => ApprovedApplication::canViewRegister(),
            'apps_url'         => ApprovedApplication::getSearchURL(),
            'add_system_url'   => AiSystem::getFormURL(),
            'register_url'     => AiSystem::getSearchURL(),
            'page_url'         => self::getSearchURL(),
            'catalog_count'    => count(AiToolCatalogStore::all(true)),
            'catalog_url'      => self::canManageCatalog()
                ? \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(self::CATALOG_ANCHOR)
                : '',
            'names_limit'      => self::NAMES_LIMIT,
        ]);
    }

    /** Ancre du catalogue dans la configuration du plugin. */
    public const CATALOG_ANCHOR = 'grc-ai-tool-catalog';

    /** Modifier le catalogue : modification de la rubrique Réglementations. */
    public static function canManageCatalog(): bool
    {
        return AiSystem::isModuleEnabled() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /**
     * Encadré du registre des systèmes d'IA : outils repérés non déclarés ou refusés.
     *
     * @return array{undeclared: int, refused: int, url: string}|null
     */
    public static function overview(): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $indicators = Rules::indicators(self::detections());

        return [
            'undeclared' => $indicators['undeclared'],
            'refused'    => $indicators['refused'],
            'url'        => self::getSearchURL(),
        ];
    }

    // ------------------------------------------------------------------ Tableau de bord.

    /**
     * Carte « Usages d'IA non déclarés » : outils repérés absents des registres (zéro sans droit).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function undeclaredCard(array $params = []): array
    {
        return [
            'number' => self::canView() ? Rules::indicators(self::detections())['undeclared'] : 0,
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('Undeclared AI usages', 'grcmanager'),
            'icon'   => 'ti ti-radar-2',
        ];
    }
}
