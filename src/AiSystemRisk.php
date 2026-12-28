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
use GlpiPlugin\Grcmanager\Install\AiSystemRiskTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiRiskRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults as Catalog;
use Html;
use Log;
use Session;

/**
 * Issue #1878 : grille des risques d'un système d'IA (ISO/IEC 23894). Chaque point de la grille reçoit des
 * risques du registre, ou la raison pour laquelle il ne concerne pas le système. Pas de second registre : la
 * cotation, le traitement et la revue sont lus dans le registre des risques et ne se modifient que là.
 *
 * Page de la rubrique « Réglementations », et résumé sous la fiche du système (sans onglet de plus).
 *
 * Droits du registre des systèmes d'IA et entité du système. Un risque que la personne ne peut pas lire n'est
 * ni nommé ni compté : une phrase dit seulement qu'aucune conclusion n'est possible.
 */
class AiSystemRisk extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::REGULATION;

    private const SYSTEM_FK = 'plugin_grcmanager_aisystems_id';
    private const RISK_FK = 'plugin_grcmanager_risks_id';

    public static function getTypeName($nb = 0)
    {
        return _n('AI risk grid', 'AI risk grids', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-checklist';
    }

    public static function isEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ISO23894);
    }

    public static function canView(): bool
    {
        return self::isEnabled() && AiSystem::canView();
    }

    private static function page(string $file, bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/' . $file;
    }

    public static function getSearchURL($full = true)
    {
        return self::page('aisystemrisk.php', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::page('aisystemrisk.form.php', (bool) $full);
    }

    /** Grille d'un système. */
    public static function gridUrl(int $systemId): string
    {
        return self::getSearchURL() . '?id=' . $systemId;
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        return self::isEnabled() && self::canView()
            ? [
                'title' => self::getTypeName(Session::getPluralNumber()),
                'page'  => self::getSearchURL(false),
                'icon'  => self::getIcon(),
            ]
            : false;
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private static function rows(array $where): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM' => AiSystemRiskTables::TABLE, 'WHERE' => $where, 'ORDER' => 'id',
        ])));
    }

    /**
     * Risques du registre que la personne peut lire.
     *
     * @param array<string, mixed> $where
     * @return array<int, array<string, mixed>> identifiant => ligne
     */
    private static function readableRisks(array $where): array
    {
        global $DB;

        $risks = [];
        if (Risk::canView()) {
            $table = Risk::getTable();
            foreach (
                $DB->request([
                    'FROM'  => $table,
                    'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
                    'ORDER' => 'title',
                ]) as $row
            ) {
                $risks[(int) $row['id']] = $row;
            }
        }

        return $risks;
    }

    /**
     * Contenu de la grille de chaque système : état de chaque point, risques lisibles, raison d'un point écarté.
     *
     * @param list<int> $systemIds
     * @return array<int, array<string, array{state: string, links: array<int, array<string, mixed>>,
     *     has_hidden: bool, aside: array<string, mixed>|null}>> système => point => contenu
     */
    public static function grids(array $systemIds): array
    {
        $rows = $systemIds === [] ? [] : self::rows([self::SYSTEM_FK => $systemIds]);
        $riskIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) $row[self::RISK_FK],
            $rows
        ))));
        $risks = $riskIds === [] ? [] : self::readableRisks(['id' => $riskIds]);

        $empty = ['state' => Rules::STATE_OPEN, 'links' => [], 'has_hidden' => false, 'aside' => null];
        $grids = array_fill_keys($systemIds, array_fill_keys(array_keys(Catalog::TOPICS), $empty));
        foreach ($rows as $row) {
            $topic = Rules::topic($row['topic']);
            if ($topic === '') {
                continue;
            }
            $cell = &$grids[(int) $row[self::SYSTEM_FK]][$topic];
            $riskId = (int) $row[self::RISK_FK];
            if ($riskId === 0) {
                $cell['aside'] = $row;
            } elseif (isset($risks[$riskId])) {
                $cell['links'][(int) $row['id']] = $risks[$riskId];
            } else {
                $cell['has_hidden'] = true;
            }
            $cell['state'] = Rules::state($cell['links'] !== [], $cell['has_hidden'], $cell['aside'] !== null);
            unset($cell);
        }

        return $grids;
    }

    /**
     * @param array<string, array{state: string, ...}> $grid
     * @return array{linked: int, aside: int, open: int, has_hidden: bool}
     */
    private static function summary(array $grid): array
    {
        return ['has_hidden' => in_array(true, array_column($grid, 'has_hidden'), true)]
            + Rules::summary(array_map(static fn (array $cell): string => $cell['state'], $grid));
    }

    /**
     * Risque lié, tel que le registre le connaît.
     *
     * @param array<string, mixed> $risk
     * @return array<string, mixed>
     */
    private static function describe(array $risk, string $today): array
    {
        $residual = (string) ($risk['residual_level'] ?? '');
        $review = $risk['review_date'] === null ? null : (string) $risk['review_date'];
        $status = (string) $risk['status'];

        return [
            'name'      => (string) $risk['title'],
            'url'       => Risk::getFormURLWithID((int) $risk['id']),
            'level'     => Risk::riskLevelBadgeData((string) ($risk['risk_level'] ?? '')),
            'residual'  => $residual === '' ? null : Risk::riskLevelBadgeData($residual),
            'treatment' => Risk::getTreatments()[(string) $risk['treatment']] ?? (string) $risk['treatment'],
            'decided'   => (string) $risk['treatment'] !== '',
            'status'    => Risk::getStatuses()[$status] ?? $status,
            'review'    => $review === null ? '' : (string) Html::convDate($review),
            'overdue'   => Rules::isReviewOverdue($review, $status, $today),
        ];
    }

    /**
     * Points affichés, rangés par groupe (d'où vient le risque, ce qu'il peut toucher).
     *
     * @param array<string, array{state: string, links: array<int, array<string, mixed>>, has_hidden: bool,
     *     aside: array<string, mixed>|null}> $grid
     * @return array<string, list<array<string, mixed>>>
     */
    private static function displayGroups(array $grid): array
    {
        $today = date('Y-m-d');
        $scenarios = RiskCatalog::canView() ? RiskCatalog::getEntries() : [];
        $groups = [Catalog::GROUP_SOURCE => [], Catalog::GROUP_STAKE => []];
        foreach (Catalog::TOPICS as $code => $topic) {
            $cell = $grid[$code];
            $related = [];
            foreach ($topic['related'] as $framework => $codes) {
                if (FrameworkConfig::isEnabled($framework)) {
                    $related[] = FrameworkSelection::FRAMEWORKS[$framework] . ' : ' . implode(', ', $codes);
                }
            }
            $risks = [];
            foreach ($cell['links'] as $linkId => $risk) {
                $risks[] = ['link_id' => $linkId] + self::describe($risk, $today);
            }
            $aside = $cell['aside'];
            $groups[$topic['group']][] = [
                'code'       => $code,
                'title'      => CatalogLanguage::pick($topic, 'title_'),
                'text'       => CatalogLanguage::pick($topic),
                'people'     => $topic['people'],
                'state'      => $cell['state'],
                'has_hidden' => $cell['has_hidden'],
                'risks'      => $risks,
                'aside'      => $aside === null ? null : [
                    'link_id' => (int) $aside['id'],
                    'reason'  => (string) $aside['comment'],
                    'author'  => (int) $aside['users_id'] > 0 ? (string) getUserName((int) $aside['users_id']) : '',
                    'date'    => (string) Html::convDate((string) $aside['date_mod']),
                ],
                'scenarios'  => array_values(array_column(
                    array_intersect_key($scenarios, array_flip($topic['scenarios'])),
                    'title'
                )),
                'related'    => $related,
            ];
        }

        return $groups;
    }

    // ------------------------------------------------------------------ Écrans.

    /** Résumé sous la fiche d'un système (AiSystem::showForm()). */
    public static function showForSystem(AiSystem $system): void
    {
        $systemId = (int) $system->getID();
        if ($system->isNewItem() || !self::canView() || !$system->can($systemId, READ)) {
            return;
        }
        $grid = self::grids([$systemId])[$systemId];
        $open = array_filter($grid, static fn (array $cell): bool => $cell['state'] === Rules::STATE_OPEN);
        TemplateRenderer::getInstance()->display('@grcmanager/_ai_system_risks.html.twig', [
            'summary'  => self::summary($grid),
            'open'     => array_map(
                static fn (string $code): string => CatalogLanguage::pick(Catalog::TOPICS[$code], 'title_'),
                array_keys($open)
            ),
            'grid_url' => self::gridUrl($systemId),
        ]);
    }

    /** Liste des systèmes et avancement de leur grille. */
    public static function showOverview(): void
    {
        $systems = AiSystem::systems();
        $grids = self::grids(array_map(static fn (array $row): int => (int) $row['id'], $systems));
        TemplateRenderer::getInstance()->display('@grcmanager/ai_risk_overview.html.twig', [
            'systems'      => array_map(static fn (array $row): array => [
                'name'     => (string) $row['name'],
                'url'      => self::gridUrl((int) $row['id']),
                'category' => AiSystem::categoryBadge((string) $row['risk_category']),
                'status'   => AiSystem::statusBadge((string) $row['status']),
                'summary'  => self::summary($grids[(int) $row['id']]),
            ], $systems),
            'register_url' => AiSystem::getSearchURL(),
        ]);
    }

    /**
     * Grille d'un système, déjà contrôlé en lecture.
     *
     * @param array<string, mixed> $query point ou risque proposé dans le formulaire
     */
    public static function showGrid(AiSystem $system, array $query): void
    {
        $systemId = (int) $system->getID();
        $grid = self::grids([$systemId])[$systemId];
        $canEdit = (bool) $system->can($systemId, UPDATE);
        $choices = $canEdit ? array_map(
            static fn (array $risk): string => (string) $risk['title'],
            self::readableRisks(['NOT' => ['status' => 'closed']])
        ) : [];
        // Risque noté sur la fiche du système : proposé tant qu'il n'est relié à aucun point.
        $mainRisk = (int) $system->fields[self::RISK_FK];
        $linked = [];
        foreach ($grid as $cell) {
            $linked = array_merge($linked, array_map('intval', array_column($cell['links'], 'id')));
        }
        $topics = [];
        foreach (Catalog::TOPICS as $code => $topic) {
            $topics[$code] = $code . ' ' . CatalogLanguage::pick($topic, 'title_');
        }
        TemplateRenderer::getInstance()->display('@grcmanager/ai_risk_grid.html.twig', [
            'systems_id'    => $systemId,
            'name'          => (string) $system->fields['name'],
            'system_url'    => AiSystem::getFormURLWithID($systemId),
            'grid_url'      => self::gridUrl($systemId),
            'list_url'      => self::getSearchURL(),
            'summary'       => self::summary($grid),
            'groups'        => self::displayGroups($grid),
            'can_edit'      => $canEdit,
            'can_risks'     => Risk::canView(),
            'topics'        => $topics,
            'risks'         => $choices,
            'chosen_topic'  => Rules::topic($query['topic'] ?? ''),
            'chosen_risk'   => is_scalar($query['risk'] ?? null) ? (int) $query['risk'] : 0,
            'main_risk'     => isset($choices[$mainRisk]) && !in_array($mainRisk, $linked, true)
                ? ['id' => $mainRisk, 'name' => $choices[$mainRisk]] : null,
            'max_reason'    => Rules::MAX_REASON,
            'action'        => self::getFormURL(),
            'new_risk_url'  => Risk::canCreate() ? Risk::getFormURL() : '',
            'catalog_url'   => RiskCatalog::getSearchURL(),
            'source_url'    => Catalog::SOURCE_URL,
        ]);
    }

    /**
     * Carte « Grilles de risques d'IA à compléter » : systèmes non refusés avec au moins un point sans réponse.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function toCompleteCard(array $params = []): array
    {
        $number = 0;
        if (self::canView()) {
            $ids = array_map(
                static fn (array $row): int => (int) $row['id'],
                AiSystem::systems(['NOT' => ['status' => AiSystemRules::STATUS_REFUSED]])
            );
            foreach (self::grids($ids) as $grid) {
                $number += self::summary($grid)['open'] > 0 ? 1 : 0;
            }
        }

        return [
            'number' => $number,
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('AI risk grids to complete', 'grcmanager'),
            'icon'   => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------ Écriture.

    /**
     * Envoi de la grille : droit de modifier le système, entité comprise, vérifié ici avant toute écriture.
     *
     * @param array<string, mixed> $post
     * @return string adresse de retour
     */
    public static function handle(array $post): string
    {
        $system = new AiSystem();
        $systemId = (int) ($post['systems_id'] ?? 0);
        $system->check($systemId, UPDATE);
        $topic = Rules::topic($post['topic'] ?? '');
        $done = match (true) {
            isset($post['link'])      => self::link($system, $topic, (int) ($post['risks_id'] ?? 0)),
            isset($post['set_aside']) => self::setAside($system, $topic, $post['reason'] ?? ''),
            isset($post['remove'])    => self::remove($system, (int) ($post['links_id'] ?? 0)),
            default                   => false,
        };
        Session::addMessageAfterRedirect(
            htmlescape($done ? __('Saved.', 'grcmanager') : self::refusal($post)),
            false,
            $done ? INFO : ERROR
        );

        return self::gridUrl($systemId) . ($topic === '' ? '' : '#grc-ai-risk-' . $topic);
    }

    /** @param array<string, mixed> $post */
    private static function refusal(array $post): string
    {
        return isset($post['set_aside'])
            ? __('Nothing was changed: write why the point does not concern this system. A point that already has a '
                . 'risk cannot be set aside.', 'grcmanager')
            : __('Nothing was changed: choose a point and a risk you can read that is not linked to it yet. If the '
                . 'point was set aside, reopen it first.', 'grcmanager');
    }

    /** Relie un risque lisible à un point ; refusé si le point est écarté ou le lien déjà là. */
    public static function link(AiSystem $system, string $topic, int $riskId): bool
    {
        if ($topic === '' || $riskId <= 0 || !Risk::canView() || !(new Risk())->can($riskId, READ)) {
            return false;
        }
        foreach (self::rows([self::SYSTEM_FK => (int) $system->getID(), 'topic' => $topic]) as $row) {
            if (in_array((int) $row[self::RISK_FK], [0, $riskId], true)) {
                return false;
            }
        }
        self::insert($system, $topic, $riskId, '');
        self::note($system, sprintf(__('AI risk grid, point %s: risk linked', 'grcmanager'), $topic));

        return true;
    }

    /** Écarte un point sans risque, avec sa raison (modifiable). */
    public static function setAside(AiSystem $system, string $topic, mixed $reason): bool
    {
        global $DB;

        $reason = Rules::reason($reason);
        if ($topic === '' || $reason === '') {
            return false;
        }
        $rows = self::rows([self::SYSTEM_FK => (int) $system->getID(), 'topic' => $topic]);
        $asideId = 0;
        foreach ($rows as $row) {
            if ((int) $row[self::RISK_FK] > 0) {
                return false;
            }
            $asideId = (int) $row['id'];
        }
        if ($asideId > 0) {
            $DB->update(AiSystemRiskTables::TABLE, [
                'comment' => $reason, 'users_id' => (int) Session::getLoginUserID(), 'date_mod' => self::now(),
            ], ['id' => $asideId]);
        } else {
            self::insert($system, $topic, 0, $reason);
        }
        self::note($system, sprintf(__('AI risk grid, point %s: set aside', 'grcmanager'), $topic));

        return true;
    }

    /** Retire le lien avec un risque lisible, ou rouvre un point écarté. Le risque reste au registre. */
    public static function remove(AiSystem $system, int $linkId): bool
    {
        global $DB;

        $row = self::rows(['id' => $linkId, self::SYSTEM_FK => (int) $system->getID()])[0] ?? null;
        if ($row === null) {
            return false;
        }
        $riskId = (int) $row[self::RISK_FK];
        if ($riskId > 0 && (!Risk::canView() || !(new Risk())->can($riskId, READ))) {
            return false;
        }
        $DB->delete(AiSystemRiskTables::TABLE, ['id' => $linkId]);
        self::note($system, sprintf(
            $riskId > 0
                ? __('AI risk grid, point %s: risk unlinked', 'grcmanager')
                : __('AI risk grid, point %s: reopened', 'grcmanager'),
            (string) $row['topic']
        ));

        return true;
    }

    private static function insert(AiSystem $system, string $topic, int $riskId, string $reason): void
    {
        global $DB;

        $DB->insert(AiSystemRiskTables::TABLE, [
            self::SYSTEM_FK => (int) $system->getID(),
            'topic'         => $topic,
            self::RISK_FK   => $riskId,
            'comment'       => $reason,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => self::now(),
            'date_mod'      => self::now(),
        ]);
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    /** Historique du système, sans nommer le risque : ses lecteurs ne peuvent pas tous le lire. */
    private static function note(AiSystem $system, string $message): void
    {
        Log::history((int) $system->getID(), AiSystem::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /** Système supprimé définitivement : les risques restent au registre. */
    public static function forgetSystem(int $systemId): void
    {
        global $DB;

        $DB->delete(AiSystemRiskTables::TABLE, [self::SYSTEM_FK => $systemId]);
    }

    /** Risque supprimé définitivement : ses points redeviennent à examiner. */
    public static function forgetRisk(int $riskId): void
    {
        global $DB;

        if ($riskId > 0) {
            $DB->delete(AiSystemRiskTables::TABLE, [self::RISK_FK => $riskId]);
        }
    }
}
