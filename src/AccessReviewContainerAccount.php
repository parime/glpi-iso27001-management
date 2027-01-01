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
use GlpiPlugin\Grcmanager\Install\AccessReviewContainerTables;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic;
use GlpiPlugin\Grcmanager\Services\Access\AccessReviewSuggestionRules;
use GlpiPlugin\Grcmanager\Services\Access\ContainerAccountReviewRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\DockerInventoryEvidenceProvider;
use Html;
use Plugin;
use User;

/**
 * Issue #1269 : comptes Portainer et sujets Kubernetes lus par le plugin Inventaire Docker, repris
 * dans la revue des accès (A.5.18, A.8.2). Au lancement d'une campagne, les comptes des entités de
 * la campagne sont figés avec une suggestion ; le gestionnaire de la campagne garde ou retire chaque
 * accès. Rien n'est changé sur les plateformes : le retrait se fait dans Portainer ou Kubernetes
 * (lien vers la page du plugin), la revue en garde la trace.
 *
 * Source : GlpiPlugin\Dockerinventory\Api\Evidence::accessReview() (parime/glpi-docker-inventory,
 * src/Api/Evidence.php), lue par DockerInventoryEvidenceProvider.
 *
 * Onglet de la campagne, affiché si le plugin fournit cette API ou si des comptes sont déjà figés ;
 * droits : revue des accès pour voir, mise à jour de CETTE campagne pour décider.
 */
final class AccessReviewContainerAccount extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Container platform accounts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-brand-docker';
    }

    /** Adresse de la plateforme ; aucune si elle mène à l'Inventaire Docker et que ce plugin est désactivé. */
    public static function platformUrl(string $url): string
    {
        $url = Rules::safeUrl($url);

        return str_contains($url, '/plugins/dockerinventory/') && !Plugin::isPluginActive('dockerinventory')
            ? ''
            : $url;
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/accessreviewcontaineraccount.php';
    }

    public static function canView(): bool
    {
        return (bool) AccessReview::canView();
    }

    private static function countLines(int $campaignId): int
    {
        return countElementsInTable(AccessReviewContainerTables::LINES, [
            'plugin_grcmanager_accessreviews_id' => $campaignId,
        ]);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof AccessReview || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = self::countLines($item->getID());
        // Sans le plugin (ou avec une version sans accessReview()), rien n'apparaît, sauf une revue
        // déjà figée : elle reste consultable.
        if ($count === 0 && !DockerInventoryEvidenceProvider::hasAccessReview()) {
            return '';
        }

        return [1 => self::createTabEntry(self::getTypeName(2), $count, null, self::getIcon())];
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof AccessReview || !self::canView()) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/access_review_container_accounts.html.twig',
            self::tabData($item)
        );

        return true;
    }

    // ------------------------------------------------------------------ Lancement.

    /**
     * Fige les comptes des plateformes des entités de la campagne (une seule fois).
     *
     * @param array<string, mixed>|null $review résultat de accessReview() ; null : lu dans le plugin
     * @return int comptes figés (0 si déjà fait, campagne non ouverte, plugin absent ou aucun compte)
     */
    public static function snapshot(AccessReview $campaign, ?array $review = null): int
    {
        global $DB;

        $campaignId = $campaign->getID();
        if (
            (string) ($campaign->fields['status'] ?? '') !== AccessReviewLogic::STATUS_OPEN
            || self::countLines($campaignId) > 0
        ) {
            return 0;
        }
        $review ??= DockerInventoryEvidenceProvider::fetchAccessReview(Rules::FETCH_LIMIT);
        $now = date('Y-m-d H:i:s');
        $count = 0;
        foreach (Rules::accountsFor($review, $campaign->getEntities()) as $row) {
            $DB->insert(AccessReviewContainerTables::LINES, $row + [
                'plugin_grcmanager_accessreviews_id' => $campaignId,
                'decision'                           => AccessReviewLogic::DECISION_PENDING,
                'date_creation'                      => $now,
            ]);
            $count++;
        }

        return $count;
    }

    /** Campagne d'une ligne (0 si inconnue), pour vérifier le droit avant toute décision. */
    public static function campaignOf(int $lineId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['plugin_grcmanager_accessreviews_id'],
            'FROM'   => AccessReviewContainerTables::LINES,
            'WHERE'  => ['id' => $lineId],
        ])->current();

        return (int) ($row['plugin_grcmanager_accessreviews_id'] ?? 0);
    }

    public static function purgeCampaign(int $campaignId): void
    {
        global $DB;

        $DB->delete(AccessReviewContainerTables::LINES, ['plugin_grcmanager_accessreviews_id' => $campaignId]);
    }

    // ------------------------------------------------------------------ Décision.

    /**
     * Décision du gestionnaire de la campagne sur un accès (garder ou retirer).
     *
     * @return string message d'erreur, chaîne vide si la décision est enregistrée
     */
    public static function decide(int $lineId, string $decision, string $comment, int $actorId): string
    {
        global $DB;

        $line = $DB->request([
            'FROM'  => AccessReviewContainerTables::LINES,
            'WHERE' => ['id' => $lineId],
        ])->current();
        $campaign = new AccessReview();
        if (
            $line === null
            || !$campaign->getFromDB((int) $line['plugin_grcmanager_accessreviews_id'])
            || $campaign->fields['status'] !== AccessReviewLogic::STATUS_OPEN
        ) {
            return __('This line does not belong to an ongoing campaign.', 'grcmanager');
        }
        if (!(bool) $campaign->can($campaign->getID(), UPDATE)) {
            return __('You are not allowed to do this.', 'grcmanager');
        }
        if (!Rules::isDecision($decision)) {
            return __('Unknown decision.', 'grcmanager');
        }
        if (AccessReviewSuggestionRules::mustJustify((string) $line['suggestion'], $decision, $comment)) {
            return __(
                'The rules suggest removing this account: explain in the comment why it is kept.',
                'grcmanager'
            );
        }
        $DB->update(AccessReviewContainerTables::LINES, [
            'decision'      => $decision,
            'comment'       => mb_substr(trim($comment), 0, 2000),
            'decided_by'    => $actorId,
            'date_decision' => date('Y-m-d H:i:s'),
        ], ['id' => $lineId]);

        return '';
    }

    // ------------------------------------------------------------------ Affichage.

    public static function reasonLabel(string $code): string
    {
        return match ($code) {
            Rules::R_GLPI_DISABLED    => __('The matching GLPI user is disabled', 'grcmanager'),
            Rules::R_ADMIN            => __('Administrator or privileged role on the platform', 'grcmanager'),
            Rules::R_NO_GLPI_USER     => __('No matching GLPI user: whose account is it?', 'grcmanager'),
            Rules::R_ALL_ENVIRONMENTS => __('Access to all the environments', 'grcmanager'),
            Rules::R_HIGH_FINDING     => __('Serious gap reported by the platform', 'grcmanager'),
            Rules::R_NO_SIGNAL        => __('No warning sign', 'grcmanager'),
            default                   => $code,
        };
    }

    /**
     * @return array<string, array{label: string, icon: string}>
     */
    public static function platformInfos(): array
    {
        return [
            Rules::PLATFORM_PORTAINER  => ['label' => 'Portainer', 'icon' => 'ti ti-brand-docker'],
            Rules::PLATFORM_KUBERNETES => ['label' => 'Kubernetes', 'icon' => 'ti ti-hexagons'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function kindLabels(): array
    {
        return [
            'user'            => __('Person', 'grcmanager'),
            'group'           => __('Group'),
            'service_account' => __('Service account', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, color: string}>
     */
    public static function severityInfos(): array
    {
        return [
            'critical' => ['label' => __('Critical', 'grcmanager'), 'color' => 'danger'],
            'high'     => ['label' => __('High', 'grcmanager'), 'color' => 'warning'],
            'medium'   => ['label' => __('Medium', 'grcmanager'), 'color' => 'info'],
            'low'      => ['label' => __('Low', 'grcmanager'), 'color' => 'secondary'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tabData(AccessReview $campaign): array
    {
        global $DB;

        $status = (string) $campaign->fields['status'];
        $canUpdate = (bool) $campaign->can($campaign->getID(), UPDATE);
        $decisions = AccessReview::getDecisionLabels();
        $infos = AccessReviewSuggestion::suggestionInfos();
        $platforms = self::platformInfos();
        $kinds = self::kindLabels();
        $severities = self::severityInfos();
        $lines = [];
        $sources = [];
        foreach (
            $DB->request([
                'FROM'  => AccessReviewContainerTables::LINES,
                'WHERE' => ['plugin_grcmanager_accessreviews_id' => $campaign->getID()],
                'ORDER' => ['platform', 'source', 'account'],
            ]) as $row
        ) {
            $reasons = json_decode((string) ($row['reasons'] ?? '[]'), true);
            $findings = [];
            foreach (Rules::findings(json_decode((string) ($row['findings'] ?? '[]'), true)) as $finding) {
                $findings[] = [
                    'label' => $finding['label'],
                    'color' => $severities[$finding['severity']]['color'] ?? 'secondary',
                ];
            }
            $decision = (string) $row['decision'];
            $platform = (string) $row['platform'];
            $sourceDate = (string) ($row['source_date'] ?? '');
            $reference = (string) ($row['date_creation'] ?? '') !== ''
                ? (string) $row['date_creation'] : date('Y-m-d H:i:s');
            $key = $platform . ':' . (int) $row['connections_id'];
            if (!isset($sources[$key])) {
                $sources[$key] = [
                    'platform' => $platforms[$platform] ?? ['label' => $platform, 'icon' => 'ti ti-box'],
                    'name'     => (string) $row['source'],
                    'date'     => $sourceDate !== '' ? (string) Html::convDateTime($sourceDate) : '',
                    'stale'    => Rules::isStale($sourceDate, $reference),
                ];
            }
            $userId = (int) $row['users_id'];
            $lines[] = [
                'id'              => (int) $row['id'],
                'platform'        => $platforms[$platform] ?? ['label' => $platform, 'icon' => 'ti ti-box'],
                'source'          => (string) $row['source'],
                'account'         => (string) $row['account'],
                'kind'            => $kinds[(string) $row['kind']] ?? (string) $row['kind'],
                'privileged'      => (int) $row['is_privileged'] === 1,
                'role'            => (string) $row['role'],
                'scope'           => (string) ($row['scope'] ?? ''),
                'findings'        => $findings,
                'severity'        => $severities[(string) $row['severity']] ?? null,
                'user'            => $userId > 0 ? [
                    'name' => (string) getUserName($userId),
                    'url'  => User::getFormURLWithID($userId),
                ] : null,
                'user_inactive'   => (string) $row['user_state'] === Rules::USER_INACTIVE,
                'url'             => self::platformUrl((string) $row['url']),
                'suggestion'      => $infos[(string) $row['suggestion']] ?? null,
                'suggestion_code' => (string) $row['suggestion'],
                'reasons'         => array_map(
                    static fn (mixed $code): string => self::reasonLabel((string) $code),
                    is_array($reasons) ? $reasons : []
                ),
                'decision'        => $decision,
                'decision_label'  => $decisions[$decision] ?? $decision,
                'pending'         => $decision === AccessReviewLogic::DECISION_PENDING,
                'comment'         => (string) ($row['comment'] ?? ''),
                'decided_by'      => (int) $row['decided_by'] > 0 ? getUserName((int) $row['decided_by']) : '',
                'date_decision'   => (string) ($row['date_decision'] ?? '') !== ''
                    ? (string) Html::convDateTime((string) $row['date_decision']) : '',
            ];
        }
        $pending = count(array_filter($lines, static fn (array $l): bool => $l['pending']));
        $available = DockerInventoryEvidenceProvider::hasAccessReview();

        return [
            'campaign_id'  => $campaign->getID(),
            'status'       => $status,
            'lines'        => $lines,
            'sources'      => array_values($sources),
            'stale_days'   => Rules::STALE_DAYS,
            'has_stale'    => array_filter($sources, static fn (array $s): bool => $s['stale']) !== [],
            'pending'      => $pending,
            'decided'      => count($lines) - $pending,
            'can_decide'   => $status === AccessReviewLogic::STATUS_OPEN && $canUpdate,
            // Campagne lancée avant ce lot, ou plateformes lues après le lancement.
            'can_snapshot' => $status === AccessReviewLogic::STATUS_OPEN && $canUpdate && $lines === [] && $available,
            'decisions'    => array_intersect_key($decisions, array_flip(Rules::DECISIONS)),
            'action'       => self::getFormURL(),
            'is_draft'     => $status === AccessReviewLogic::STATUS_DRAFT,
        ];
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve des mesures A.5.18 et A.8.2 : dernière campagne visible qui a revu des comptes des
     * plateformes de conteneurs (accès revus, retirés, en attente, lectures anciennes).
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        global $DB;

        if (!in_array($code, ['A.5.18', 'A.8.2'], true) || !self::canView()) {
            return null;
        }
        $campaigns = AccessReview::getTable();
        $row = $DB->request([
            'SELECT'     => ["$campaigns.id"],
            'FROM'       => $campaigns,
            'INNER JOIN' => [
                AccessReviewContainerTables::LINES => ['ON' => [
                    AccessReviewContainerTables::LINES => 'plugin_grcmanager_accessreviews_id',
                    $campaigns                         => 'id',
                ]],
            ],
            'WHERE'      => getEntitiesRestrictCriteria($campaigns, '', '', true),
            'ORDER'      => ["$campaigns.date_launch DESC", "$campaigns.id DESC"],
            'LIMIT'      => 1,
        ])->current();
        $campaign = new AccessReview();
        if ($row === null || !$campaign->getFromDB((int) $row['id'])) {
            return null;
        }
        $data = self::tabData($campaign);
        $removed = count(array_filter(
            $data['lines'],
            static fn (array $l): bool => $l['decision'] === AccessReviewLogic::DECISION_REMOVE
        ));

        return [
            'campaign'   => (string) $campaign->fields['name'],
            'url'        => AccessReview::getFormURLWithID($campaign->getID()),
            'date'       => (string) ($campaign->fields['date_launch'] ?? '') !== ''
                ? (string) Html::convDateTime((string) $campaign->fields['date_launch']) : '',
            'accounts'   => count($data['lines']),
            'pending'    => $data['pending'],
            'removed'    => $removed,
            'stale'      => count(array_filter($data['sources'], static fn (array $s): bool => $s['stale'])),
        ];
    }
}
