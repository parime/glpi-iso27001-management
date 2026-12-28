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

namespace GlpiPlugin\Grcmanager\Services\Dashboard;

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\IsmsWording;
use Glpi\Dashboard\Dashboard;
use Glpi\Dashboard\Item;

/**
 * Sprint 7 (tableaux de bord, consolidation) : tableau de bord natif GLPI "prêt à l'emploi",
 * seedé à l'installation, pour qu'une installation fraîche affiche d'emblée une vue d'ensemble
 * ISMS au lieu d'un sélecteur « Ajouter une carte » vide (voir DEVELOPMENT_PLAN.md, Sprint 7).
 * Reprend telles quelles les 15 cartes déjà posées aux Sprints 1 à 6 (voir
 * hook.php::plugin_grcmanager_dashboard_cards() / DashboardCardService) : aucune carte
 * « résumé » supplémentaire n'a été ajoutée pour ce sprint, ce tableau de bord EST la vue de
 * synthèse qui les relie entre elles. Une 16e carte (« Objectifs ISMS par statut ») a depuis été
 * ajoutée par l'issue #32, suivant exactement ce même principe de report direct dans la grille.
 *
 * Issue #1114 : couleurs des chiffres clés choisies pour un texte lisible (contraste d'au moins
 * 4,5:1). GLPI calcule la couleur du texte d'une carte en décalant de 40 % la luminosité de son
 * fond (Toolbox::getFgColor()) : les rouges et violets foncés d'avant donnaient 2,2 à 3,8:1, et
 * aucun rouge franc n'atteint 4,5:1 ; les cartes « critiques » passent donc en rouge orangé.
 *
 * Issue #30 (registre des obligations légales/réglementaires/contractuelles) ajoute 4 nouvelles
 * cartes à ce tableau de bord seedé (2 chiffres clés en rangée 2, 2 répartitions en rangées 4/5),
 * la première évolution de ce tableau de bord depuis le Sprint 7 lui-même.
 *
 * Issue #29 (registre des incidents de sécurité de l'information, A.5.24-27) et issue #31 (plan
 * d'action de traitement des risques, clause 8.3/6.1.3), développées en parallèle, ont chacune
 * ajouté 2 cartes à une même rangée 6 neuve (y=16) plutôt que de réutiliser un `y` déjà occupé : la
 * grille native GLPI ne détecte aucune collision automatiquement (deux items avec les mêmes
 * coordonnées se superposent silencieusement). Les deux issues ayant chacune commencé leurs cartes
 * à x=0 sur cette même rangée, la fusion des deux branches les a repositionnées côte à côte plutôt
 * que superposées (issue #29 en x=0..12, issue #31 en x=12..20, voir getItems() ci-dessous) - tout
 * nouvel ajout futur à ce tableau de bord doit choisir un `y` strictement après le maximum déjà
 * utilisé, ou vérifier l'occupation en x d'une rangée existante avant d'y ajouter une carte.
 *
 * Construit avec l'API native `Glpi\Dashboard\Dashboard` (mêmes méthodes que celles appelées par
 * l'écran natif Configuration > Tableaux de bord : save()/saveItems(), voir
 * src/Glpi/Dashboard/Dashboard.php du cœur GLPI 11) plutôt qu'une insertion SQL directe dans
 * glpi_dashboards_dashboards/glpi_dashboards_items, pour ne jamais diverger du schéma interne
 * (card_options JSON-encodé, etc.) que l'écran natif produit lui-même.
 *
 * `users_id` forcé à 0, jamais `Dashboard::saveNew()` (qui l'aurait mis à l'utilisateur de la
 * session en cours, aucun utilisateur particulier lors d'une installation en CLI de toute façon) :
 * c'est ce qui rend ce tableau de bord visible par tout le monde disposant du droit natif
 * "dashboard", exactement comme les tableaux de bord "Central"/"Parc"/"Assistance" fournis par le
 * cœur GLPI (voir `Dashboard::getDefaults()`, même valeur users_id=0, aucune ligne
 * glpi_dashboards_rights). Confirmé en lisant `Dashboard::canViewCurrent()` : un tableau de bord
 * avec users_id=0 passe par `self::canView() && !$this->isPrivate()`, jamais par les droits de
 * partage détaillés (glpi_dashboards_rights) réservés aux tableaux de bord privés partagés à la
 * main, donc aucune ligne de droits à seeder ici.
 *
 * Idempotent comme le reste de `Installer.php` : `key` fixe (pas de slug dérivé du titre traduit,
 * qui changerait avec la langue), `Dashboard::save()` fait un vrai upsert sur cette colonne
 * (`$DB->updateOrInsert(..., ['key' => $this->key])`), et `saveItems()` supprime puis réinsère
 * les items à chaque appel : ré-exécuter `seed()` (upgrade, `plugin:install --force`) ne duplique
 * jamais rien. Issue #1241 : les cartes personnalisées depuis l'écran natif Tableaux de bord
 * (type de graphique, couleur, taille, place, cartes retirées) sont conservées à la mise à jour ;
 * seules les nouvelles cartes par défaut sont ajoutées.
 */
final class DefaultDashboardService
{
    public const KEY = 'grcmanager-isms-overview';

    /**
     * Issue #143 : tableau de bord « Direction », simplifié, en plus de la vue RSSI ci-dessus.
     */
    public const DIRECTION_KEY = 'grcmanager-direction';

    /**
     * Issue #143 / #372 : tableau de bord des incidents de sécurité.
     */
    public const INCIDENTS_KEY = 'grcmanager-security-incidents';

    public static function seed(): void
    {
        self::upsert(self::KEY, IsmsWording::dashboardName(), self::getItems());
        self::renameDefault(self::KEY, IsmsWording::dashboardNames(), IsmsWording::dashboardName());
        self::upsert(self::DIRECTION_KEY, __('GRC Manager - Management', 'grcmanager'), self::getDirectionItems());
        self::upsert(
            self::INCIDENTS_KEY,
            __('GRC Manager - Security incidents', 'grcmanager'),
            self::getIncidentItems()
        );
    }

    public static function remove(): void
    {
        foreach ([self::KEY, self::DIRECTION_KEY, self::INCIDENTS_KEY] as $key) {
            (new Dashboard())->delete(['key' => $key], true);
            // Issue #1563 : un tableau de bord retiré n'a plus de carte déjà proposée.
            self::rememberSeededCards($key, []);
        }
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    /**
     * Issue #1567 : nom du tableau de bord $key, ou le nom par défaut de la vue d'ensemble s'il
     * n'existe plus (message « tableau de bord indisponible »).
     */
    public static function nameOf(string $key): string
    {
        $dashboard = new Dashboard();

        return $dashboard->getFromDB($key) ? (string) $dashboard->fields['name'] : IsmsWording::dashboardName();
    }

    /**
     * Issue #1567 : le tableau de bord qui porte encore l'un des noms par défaut ($defaults) prend
     * $name (SMSI avec ISO 27001 active, système de management sinon). Un nom choisi par
     * l'utilisateur n'est pas touché.
     *
     * @param list<string> $defaults
     */
    private static function renameDefault(string $key, array $defaults, string $name): void
    {
        global $DB;

        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB($key)) {
            return;
        }
        $current = (string) $dashboard->fields['name'];
        if ($current !== $name && in_array($current, $defaults, true)) {
            $DB->update(Dashboard::getTable(), ['name' => $name], ['key' => $key]);
        }
    }

    private static function upsert(string $key, string $name, array $items): void
    {
        global $DB;

        // Dashboard::$key is protected, and Dashboard::saveNew() forces users_id to the current
        // session's user (0 for a CLI install, but the installing admin's own ID if triggered from
        // the web UI, which would make the dashboard private to them, see class docblock above).
        // The row is written directly with users_id=0 (same table as Dashboard::save()), then
        // Dashboard::getFromDB()/saveItems() (both public) take over for the items.
        // Issue #1563 : seules les cartes des normes actives sont placées ; celles d'une norme
        // activée plus tard sont ajoutées à ce moment-là (jamais encore proposées).
        $items = StandardCards::offered($items, ActiveStandards::all());
        $exists = (new Dashboard())->getFromDB($key);
        if (!$exists) {
            $DB->insert(Dashboard::getTable(), [
                'key'      => $key,
                'name'     => $name,
                'context'  => 'core',
                'users_id' => 0,
            ]);
        }

        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB($key)) {
            return;
        }

        // Issue #1241 : une mise à jour du plugin ne réinitialise plus le tableau de bord. Les
        // cartes en place gardent leur type de graphique, leur couleur, leur taille et leur place ;
        // seules les cartes par défaut jamais encore proposées sont ajoutées. Une carte retirée par
        // l'utilisateur ne revient pas (liste des cartes déjà proposées gardée en configuration).
        //
        // Issue #1253 : l'écran natif donne un nouvel identifiant (card_id + "_" + uuid) à toute
        // carte modifiée. Une carte passée en barres horizontales n'est donc plus retrouvée par son
        // identifiant d'origine : la carte présente est reconnue par son type (card_id). Sinon la
        // carte par défaut revenait par-dessus la carte modifiée, et GLPI n'affichait plus du tout
        // une grille pleine où deux cartes se chevauchent (récursion sans fin de gridstack).
        $default  = array_column($items, 'gridstack_id');
        $existing = $exists ? Item::getForDashboard((int) $dashboard->fields['id']) : [];
        $repaired = self::withoutOverlappingDuplicates($existing, $default);
        $seeded   = self::seededCards($key);
        $present  = array_column($repaired, 'gridstack_id');
        $cards    = array_column($repaired, 'card_id');
        $merged   = $repaired;
        foreach ($items as $item) {
            $id = (string) $item['gridstack_id'];
            if (
                in_array($id, $present, true)
                || ($repaired !== [] && (in_array($id, $seeded, true) || in_array($item['card_id'], $cards, true)))
            ) {
                continue;
            }
            $merged[] = $repaired === [] ? $item : self::placeFreely($item, $merged);
        }
        if (!$exists || $merged !== $existing) {
            $dashboard->saveItems($merged);
        }
        self::rememberSeededCards($key, array_values(array_unique(array_merge(
            $seeded,
            array_column($items, 'gridstack_id')
        ))));
    }

    /**
     * Issue #1253 : nombre de rangées à donner à la grille pour qu'aucune carte n'en sorte. GLPI
     * borne la grille au nombre de rangées demandé ; une carte placée plus bas y était repoussée
     * sur une autre, et la grille entière ne s'affichait plus.
     */
    public static function rowsNeeded(string $key, int $minimum): int
    {
        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB($key)) {
            return $minimum;
        }

        return max($minimum, self::bottom(Item::getForDashboard((int) $dashboard->fields['id'])));
    }

    /**
     * Issue #1253 : la version 2.93.0 a pu remettre une carte par défaut par-dessus la même carte
     * modifiée depuis l'écran natif (nouvel identifiant). Retire ces doublons : carte par défaut
     * (identifiant d'origine) dont le type est déjà affiché par une autre carte, et qui en chevauche
     * une. Une carte ajoutée volontairement en double, à une place libre, est gardée.
     *
     * @param list<array<string, mixed>> $existing
     * @param list<string> $defaultIds
     * @return list<array<string, mixed>>
     */
    private static function withoutOverlappingDuplicates(array $existing, array $defaultIds): array
    {
        $kept = [];
        foreach ($existing as $index => $item) {
            if (in_array((string) $item['gridstack_id'], $defaultIds, true)) {
                $twin = false;
                $overlap = false;
                foreach ($existing as $other => $candidate) {
                    if ($other === $index) {
                        continue;
                    }
                    $twin    = $twin || $candidate['card_id'] === $item['card_id'];
                    $overlap = $overlap || self::overlaps($item, $candidate);
                }
                if ($twin && $overlap) {
                    continue;
                }
            }
            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * Une nouvelle carte par défaut garde sa place prévue si elle est libre, sinon elle est posée
     * sous la dernière carte du tableau de bord (jamais par-dessus une carte existante).
     *
     * @param array<string, mixed> $item
     * @param list<array<string, mixed>> $placed
     * @return array<string, mixed>
     */
    private static function placeFreely(array $item, array $placed): array
    {
        foreach ($placed as $other) {
            if (self::overlaps($item, $other)) {
                $item['x'] = 0;
                $item['y'] = self::bottom($placed);

                return $item;
            }
        }

        return $item;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function overlaps(array $a, array $b): bool
    {
        return (int) $a['x'] < (int) $b['x'] + (int) $b['width']
            && (int) $b['x'] < (int) $a['x'] + (int) $a['width']
            && (int) $a['y'] < (int) $b['y'] + (int) $b['height']
            && (int) $b['y'] < (int) $a['y'] + (int) $a['height'];
    }

    /**
     * Première rangée libre sous toutes les cartes.
     *
     * @param list<array<string, mixed>> $items
     */
    private static function bottom(array $items): int
    {
        $bottom = 0;
        foreach ($items as $item) {
            $bottom = max($bottom, (int) $item['y'] + (int) $item['height']);
        }

        return $bottom;
    }

    /**
     * Cartes par défaut déjà proposées pour ce tableau de bord (issue #1241).
     *
     * @return list<string>
     */
    private static function seededCards(string $key): array
    {
        $value = Config::getConfigurationValues('plugin:grcmanager', [self::seededConfigName($key)]);
        $list  = json_decode((string) ($value[self::seededConfigName($key)] ?? ''), true);

        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }

    /**
     * @param list<string> $cards
     */
    private static function rememberSeededCards(string $key, array $cards): void
    {
        Config::setConfigurationValues('plugin:grcmanager', [
            self::seededConfigName($key) => json_encode($cards),
        ]);
    }

    private static function seededConfigName(string $key): string
    {
        return 'dashboard_seeded_' . str_replace('-', '_', $key);
    }

    /**
     * Une carte graphique (barres, courbes) : mêmes options que les répartitions ci-dessous.
     *
     * @return array<string, mixed>
     */
    private static function chart(string $cardId, string $widget, int $x, int $y, int $width, int $height): array
    {
        return [
            'gridstack_id' => $cardId . '_default',
            'card_id'      => $cardId,
            'x'            => $x,
            'y'            => $y,
            'width'        => $width,
            'height'       => $height,
            'card_options' => [
                'color'        => '#f9fafb',
                'widgettype'   => $widget,
                'use_gradient' => '1',
            ],
        ];
    }

    /**
     * Vue « Direction » (issue #143) : peu de cartes, les plus parlantes pour un comité de direction
     * (score de maturité, conformité par référentiel, tendance des risques et non-conformités,
     * échéances et retards), sur trois rangées.
     *
     * @return list<array<string, mixed>>
     */
    private static function getDirectionItems(): array
    {
        $isms = [];
        foreach (self::getItems() as $item) {
            $isms[$item['card_id']] = $item;
        }
        $bigNumber = static function (string $cardId, int $x, int $y, int $width = 4) use ($isms): array {
            $color = $isms[$cardId]['card_options']['color'] ?? '#11afd0';

            return [
                'gridstack_id' => $cardId . '_direction',
                'card_id'      => $cardId,
                'x'            => $x,
                'y'            => $y,
                'width'        => $width,
                'height'       => 2,
                'card_options' => ['color' => $color, 'widgettype' => 'bigNumber', 'use_gradient' => '0'],
            ];
        };

        return [
            $bigNumber('grcmanager_maturity_score', 0, 0),
            $bigNumber('grcmanager_open_risks', 4, 0),
            $bigNumber('grcmanager_open_nonconformities', 8, 0, 5),
            $bigNumber('grcmanager_overdue_capa', 13, 0, 5),
            $bigNumber('grcmanager_security_incident_regulatory_deadlines', 18, 0, 6),
            self::chart('grcmanager_compliance_by_framework', 'hbar', 0, 2, 12, 6),
            self::chart('grcmanager_monthly_trend', 'lines', 12, 2, 12, 6),
            $bigNumber('grcmanager_upcoming_compliance_deadlines', 0, 8, 6),
            $bigNumber('grcmanager_evidences_to_renew', 6, 8, 6),
            $bigNumber('grcmanager_critical_suppliers_without_assessment', 12, 8, 6),
            $bigNumber('grcmanager_periodic_reviews_overdue', 18, 8, 6),
            // Issue #378 : appétence, tolérance et indicateurs de risque (KRI).
            $bigNumber('grcmanager_risks_above_tolerance', 0, 10, 6),
            $bigNumber('grcmanager_risks_above_appetite', 6, 10, 6),
            $bigNumber('grcmanager_risk_indicators_red', 12, 10, 6),
            self::chart('grcmanager_risk_indicators_by_status', 'pie', 18, 10, 6, 4),
            self::chart('grcmanager_risk_indicators_trend', 'lines', 0, 12, 18, 5),
            // Issue #610 : mise en œuvre par fonction (concepts de cybersécurité).
            self::chart('grcmanager_soa_implementation_by_concept', 'hbar', 0, 17, 12, 5),
        ];
    }

    /**
     * Vue « Incidents de sécurité » (issues #143 et #372) : chiffres clés (en cours, critiques,
     * délais moyens, échéances réglementaires), tendance sur 12 mois et notifications à suivre,
     * répartitions cliquables, puis tactiques et techniques MITRE ATT&CK. Uniquement des cartes
     * déjà enregistrées par hook.php ; aucune ne figure dans le tableau de bord ITIL de
     * Configuration GLPI Auto (cartes de tickets seulement).
     *
     * @return list<array<string, mixed>>
     */
    private static function getIncidentItems(): array
    {
        $bigNumber = static fn (string $cardId, int $x, string $color, int $width = 5): array => [
            'gridstack_id' => $cardId . '_incidents',
            'card_id'      => $cardId,
            'x'            => $x,
            'y'            => 0,
            'width'        => $width,
            'height'       => 2,
            'card_options' => ['color' => $color, 'widgettype' => 'bigNumber', 'use_gradient' => '0'],
        ];
        $chart = static function (string $cardId, string $widget, int $x, int $y, int $width, int $height): array {
            $item = self::chart($cardId, $widget, $x, $y, $width, $height);
            $item['gridstack_id'] = $cardId . '_incidents';

            return $item;
        };

        return [
            $bigNumber('securityincidents_bn_open', 0, '#f8911f'),
            $bigNumber('grcmanager_securityincident_open_critical', 5, '#fa5f1c'),
            $bigNumber('grcmanager_securityincident_time_to_contain', 10, '#11afd0'),
            $bigNumber('grcmanager_securityincident_time_to_close', 15, '#28bd40'),
            $bigNumber('grcmanager_security_incident_regulatory_deadlines', 20, '#fa5f1c', 6),
            $chart('grcmanager_securityincident_monthly_trend', 'lines', 0, 2, 13, 6),
            $chart('grcmanager_securityincident_regulatory_notifications', 'articleList', 13, 2, 13, 6),
            $chart('grcmanager_security_incidents_by_status', 'hbar', 0, 8, 7, 5),
            $chart('grcmanager_security_incidents_by_severity', 'hbar', 7, 8, 6, 5),
            $chart('grcmanager_securityincident_by_classification', 'hbar', 13, 8, 6, 5),
            $chart('securityincidents_by_category', 'hbar', 19, 8, 7, 5),
            $chart('grcmanager_securityincident_attack_tactics', 'hbar', 0, 13, 13, 6),
            $chart('grcmanager_securityincident_attack_techniques', 'hbar', 13, 13, 13, 6),
        ];
    }

    /**
     * Disposition sur la grille native (26 colonnes de large par défaut) : une première rangée de
     * chiffres clés (bigNumber, ceux qui appellent le plus directement à l'action : risques
     * ouverts/en attente de revue, non-conformités ouvertes, CAPA en retard, fournisseurs à
     * risque, renouvellements de formation en retard), une deuxième rangée de progression
     * (contrôles SoA revus, taux de réalisation des formations), puis les répartitions
     * (pie/donut) qui détaillent chaque registre.
     */
    private static function getItems(): array
    {
        $bigNumber = static function (
            string $cardId,
            int $x,
            int $y,
            string $color,
            int $width = 4
        ): array {
            return [
                'gridstack_id' => $cardId . '_default',
                'card_id'      => $cardId,
                'x'            => $x,
                'y'            => $y,
                'width'        => $width,
                'height'       => 2,
                'card_options' => [
                    'color'        => $color,
                    'widgettype'   => 'bigNumber',
                    'use_gradient' => '0',
                ],
            ];
        };

        $pie = static function (string $cardId, int $x, int $y): array {
            return [
                'gridstack_id' => $cardId . '_default',
                'card_id'      => $cardId,
                'x'            => $x,
                'y'            => $y,
                'width'        => 6,
                'height'       => 4,
                'card_options' => [
                    'color'        => '#f9fafb',
                    'widgettype'   => 'pie',
                    'use_gradient' => '1',
                ],
            ];
        };

        return [
            // Rangée 1 (y=0) : chiffres clés appelant à l'action.
            $bigNumber('grcmanager_open_risks', 0, 0, '#fa5f1c'),
            $bigNumber('grcmanager_risks_pending_review', 4, 0, '#f8911f'),
            $bigNumber('grcmanager_open_nonconformities', 8, 0, '#fa5f1c'),
            $bigNumber('grcmanager_overdue_capa', 12, 0, '#f97316'),
            $bigNumber('grcmanager_suppliers_with_high_risk', 16, 0, '#c4b5fd'),
            $bigNumber('grcmanager_training_overdue_renewal', 20, 0, '#ffd238'),
            // Rangée 2 (y=2) : progression, complétée par les 2 chiffres clés de l'issue #30
            // (obligations légales/réglementaires/contractuelles).
            $bigNumber('grcmanager_soa_reviewed', 0, 2, '#11afd0', 6),
            $bigNumber('grcmanager_training_completion_rate', 6, 2, '#28bd40', 6),
            $bigNumber('grcmanager_obligations_non_compliant', 12, 2, '#fa5f1c', 6),
            $bigNumber('grcmanager_obligations_pending_review', 18, 2, '#f8911f', 6),
            // Rangée 3 (y=4) : répartitions, registre de risques et SoA.
            $pie('grcmanager_risks_by_level', 0, 4),
            $pie('grcmanager_risks_by_category', 6, 4),
            $pie('grcmanager_soa_by_applicability', 12, 4),
            $pie('grcmanager_soa_by_implementation_status', 18, 4),
            // Rangée 4 (y=8) : répartitions, audits/CAPA, fournisseurs, revues de direction,
            // politiques (issue #28).
            $pie('grcmanager_audits_by_status', 0, 8),
            $pie('grcmanager_supplierrisks_by_level', 6, 8),
            $pie('grcmanager_management_reviews_by_status', 12, 8),
            $pie('grcmanager_policies_by_status', 18, 8),
            // Rangée 5 (y=12) : obligations (issue #30), politiques en attente de revue (issue
            // #28), objectifs ISMS (issue #32).
            $pie('grcmanager_obligations_by_type', 0, 12),
            $pie('grcmanager_obligations_by_compliance_status', 6, 12),
            $pie('grcmanager_objectives_by_status', 12, 12),
            $bigNumber('grcmanager_policies_pending_review', 18, 12, '#f8911f'),
            // Issue #1866 : communications du plan en retard (exigence 7.4).
            $bigNumber('grcmanager_isms_communications_overdue', 18, 14, '#fa5f1c'),
            // Rangée 6 (y=16) : incidents de sécurité de l'information (issue #29, x=0..12) suivis
            // du plan d'action de traitement des risques (issue #31, x=12..20) - deux issues
            // développées en parallèle avaient chacune choisi cette même rangée neuve en partant de
            // x=0 ; fusionnées côte à côte plutôt que superposées (voir le docblock de cette classe).
            $pie('grcmanager_security_incidents_by_status', 0, 16),
            $pie('grcmanager_security_incidents_by_severity', 6, 16),
            $bigNumber('grcmanager_overdue_treatment_actions', 12, 16, '#fa5f1c'),
            $bigNumber('grcmanager_risks_missing_treatment_plan', 16, 16, '#f8911f'),
            // Issue #614 : écarts de cohérence du SMSI avant un audit (x=20..24 de la rangée 6).
            $bigNumber('grcmanager_isms_consistency_gaps', 20, 16, '#fa5f1c'),
            // Rangée 7 (y=20) : cartes de pilotage (issue #143), conformité par référentiel puis
            // échéances, revue des accès, délais réglementaires et revues périodiques.
            self::chart('grcmanager_compliance_by_framework', 'hbar', 0, 20, 8, 4),
            $bigNumber('grcmanager_upcoming_compliance_deadlines', 8, 20, '#11afd0'),
            $bigNumber('grcmanager_access_review_progress', 12, 20, '#28bd40'),
            $bigNumber('grcmanager_security_incident_regulatory_deadlines', 16, 20, '#fa5f1c'),
            $bigNumber('grcmanager_periodic_reviews_overdue', 20, 20, '#f8911f'),
            $bigNumber('grcmanager_supplier_questionnaire_average', 8, 22, '#c4b5fd'),
            $bigNumber('grcmanager_critical_suppliers_without_assessment', 12, 22, '#fa5f1c'),
            $bigNumber('grcmanager_access_review_late_reviewers', 16, 22, '#f8911f'),
            $bigNumber('grcmanager_training_retake_participants', 20, 22, '#ffd238'),
            // Rangée 8 (y=24) : tendance mensuelle pour la revue de direction et réussite par
            // session de formation (issue #143).
            self::chart('grcmanager_monthly_trend', 'lines', 0, 24, 12, 6),
            self::chart('grcmanager_training_pass_rate_by_session', 'hbar', 12, 24, 12, 6),
            // Rangée 9 (y=30) : appétence, tolérance et indicateurs de risque (issue #378).
            $bigNumber('grcmanager_risks_above_appetite', 0, 30, '#f8911f'),
            $bigNumber('grcmanager_risks_above_tolerance', 4, 30, '#fa5f1c'),
            $bigNumber('grcmanager_risk_indicators_red', 8, 30, '#fa5f1c'),
            $pie('grcmanager_risk_indicators_by_status', 12, 30),
            // Issue #380 : tests d'efficacité en retard, à côté des indicateurs de risque.
            $bigNumber('grcmanager_overdue_control_tests', 18, 30, '#fa5f1c'),
            self::chart('grcmanager_risk_indicators_trend', 'lines', 0, 34, 12, 6),
            // Issue #610 : mise en œuvre par fonction (concepts de cybersécurité), à côté.
            self::chart('grcmanager_soa_implementation_by_concept', 'hbar', 12, 34, 12, 6),
            // Rangée 10 (y=40) : continuité des processus métier (issue #377).
            $bigNumber('grcmanager_business_processes_bia_due', 0, 40, '#f8911f', 6),
            $bigNumber('grcmanager_business_processes_recovery_above_rto', 6, 40, '#fa5f1c', 6),
            // Issue #601 : délais de correction des vulnérabilités du parc (x=12..24 de la rangée 10,
            // puis rangée 11 à y=42).
            $bigNumber('grcmanager_vulnerability_remediation_compliance', 12, 40, '#28bd40'),
            $bigNumber('grcmanager_vulnerability_remediation_overdue', 16, 40, '#fa5f1c'),
            $bigNumber('grcmanager_vulnerability_remediation_mean_time', 20, 40, '#11afd0'),
            self::chart('grcmanager_vulnerability_remediation_trend', 'stackedbars', 0, 42, 12, 6),
            self::chart('grcmanager_vulnerability_remediation_overdue_by_level', 'hbar', 12, 42, 12, 6),
            // Issue #1563 : une rangée par norme active (ISO 9001, 14001, 45001, TAPA, RGPD), y=48 et après.
            ...StandardCards::defaultItems(ActiveStandards::all()),
        ];
    }
}
