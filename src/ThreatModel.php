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

use Appliance;
use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ThreatModelTables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\SecureDevelopment\ThreatModelRules as Rules;
use Html;
use Session;

/**
 * Issue #1688 : onglet « Analyse des menaces » d'une application de GLPI (Appliance) développée en
 * interne. Une ligne par menace, classée selon la grille STRIDE, avec le composant ou le flux
 * concerné, la mesure retenue, son statut et un lien facultatif vers un risque du registre ; revues
 * datées de l'analyse. Preuve des mesures A.8.25 à A.8.27 sur la fiche de la mesure.
 *
 * Pas une classe CommonDBTM : les menaces n'ont aucun écran ni recherche propre, elles ne se lisent
 * que dans l'onglet d'une application visible (droit natif et entité).
 *
 * Droits : rubrique « Sécurité du parc » (comme le développement sécurisé) et lecture des
 * applications ; création pour ajouter une menace, modification pour la changer ou enregistrer une
 * revue, suppression définitive pour l'effacer.
 */
class ThreatModel extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    /** Mesures qui reçoivent la preuve de l'analyse des menaces. */
    public const CONTROL_CODES = ['A.8.25', 'A.8.26', 'A.8.27'];

    /** Revues listées au plus dans l'onglet. */
    public const MAX_REVIEWS = 20;

    public static function getTypeName($nb = 0)
    {
        return __('Threat analysis', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-spy';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/threatmodel.form.php';
    }

    /** Issue #1701 : rapport PDF de l'analyse d'une application. */
    public static function getPdfURL(int $appliancesId): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/threatmodel.pdf.php?appliances_id='
            . $appliancesId;
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Appliance::canView();
    }

    /** Droit de la rubrique pour une action (CREATE, UPDATE, PURGE), en plus de la lecture. */
    public static function canDo(int $right): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, $right);
    }

    /** Application non supprimée, lisible dans les entités de la session. */
    public static function canUseApplication(int $appliancesId): bool
    {
        if ($appliancesId <= 0) {
            return false;
        }
        $appliance = new Appliance();

        return $appliance->can($appliancesId, READ) && !$appliance->isDeleted();
    }

    /** @return array<string, string> noms des catégories STRIDE */
    public static function categoryLabels(): array
    {
        return [
            Rules::SPOOFING               => __('Spoofing', 'grcmanager'),
            Rules::TAMPERING              => __('Tampering', 'grcmanager'),
            Rules::REPUDIATION            => __('Repudiation', 'grcmanager'),
            Rules::INFORMATION_DISCLOSURE => __('Information disclosure', 'grcmanager'),
            Rules::DENIAL_OF_SERVICE      => __('Denial of service', 'grcmanager'),
            Rules::ELEVATION_OF_PRIVILEGE => __('Elevation of privilege', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_OPEN      => __('To be treated', 'grcmanager'),
            Rules::STATUS_PLANNED   => __('Measure planned', 'grcmanager'),
            Rules::STATUS_MITIGATED => __('Measure in place', 'grcmanager'),
            Rules::STATUS_ACCEPTED  => __('Risk accepted', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Données.

    /**
     * Menaces d'une application, dans l'ordre de la grille STRIDE.
     *
     * @return list<array<string, mixed>>
     */
    public static function threatsFor(int $appliancesId): array
    {
        global $DB;

        if ($appliancesId <= 0 || !$DB->tableExists(ThreatModelTables::THREATS)) {
            return [];
        }
        $order = array_flip(Rules::CATEGORIES);
        $threats = [];
        foreach (
            $DB->request([
                'FROM'  => ThreatModelTables::THREATS,
                'WHERE' => ['appliances_id' => $appliancesId],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $threats[] = $row;
        }
        usort($threats, static fn (array $a, array $b): int => [$order[$a['category']] ?? 99, (int) $a['id']]
            <=> [$order[$b['category']] ?? 99, (int) $b['id']]);

        return $threats;
    }

    /**
     * Revues de l'analyse d'une application, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function reviewsFor(int $appliancesId, int $limit = self::MAX_REVIEWS): array
    {
        global $DB;

        if ($appliancesId <= 0 || !$DB->tableExists(ThreatModelTables::REVIEWS)) {
            return [];
        }
        $reviews = [];
        foreach (
            $DB->request([
                'FROM'  => ThreatModelTables::REVIEWS,
                'WHERE' => ['appliances_id' => $appliancesId],
                'ORDER' => ['date_review DESC', 'id DESC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $reviews[] = $row;
        }

        return $reviews;
    }

    /**
     * Risques du registre proposés pour le lien (entités de la session), vide sans le droit de lire
     * les risques.
     *
     * @return array<int, string>
     */
    public static function riskChoices(): array
    {
        global $DB;

        if (!Risk::canView()) {
            return [];
        }
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => EntityPerimeter::criteria(Risk::getTable()),
                'ORDER'  => 'title',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['title'];
        }

        return $choices;
    }

    /** Risque lisible par la personne (0 : aucun lien, toujours permis). */
    public static function riskAllowed(int $riskId): bool
    {
        if ($riskId <= 0) {
            return true;
        }
        $risk = new Risk();

        return Risk::canView() && $risk->getFromDB($riskId) && $risk->can($risk->getID(), READ);
    }

    /**
     * Valeurs reçues du formulaire, toutes filtrées : listes fermées, textes nettoyés, risque lisible
     * ou aucun.
     *
     * @param array<string, mixed> $input
     * @return array{component: string, category: string, description: string, mitigation: string,
     *     status: string, plugin_grcmanager_risks_id: int}
     */
    public static function sanitize(array $input): array
    {
        $risk = max(0, (int) ($input['plugin_grcmanager_risks_id'] ?? 0));

        return [
            'component'                  => Rules::sanitizeComponent($input['component'] ?? ''),
            'category'                   => Rules::sanitizeCategory($input['category'] ?? ''),
            'description'                => Rules::sanitizeText($input['description'] ?? ''),
            'mitigation'                 => Rules::sanitizeText($input['mitigation'] ?? ''),
            'status'                     => Rules::sanitizeStatus($input['status'] ?? ''),
            'plugin_grcmanager_risks_id' => self::riskAllowed($risk) ? $risk : 0,
        ];
    }

    /** Message d'une saisie refusée (ThreatModelRules::invalidField()). */
    private static function invalidMessage(string $field): string
    {
        return match ($field) {
            'component'   => __('Give the component or data flow concerned by the threat.', 'grcmanager'),
            'category'    => __('Choose the STRIDE category of the threat.', 'grcmanager'),
            'description' => __('Describe the threat.', 'grcmanager'),
            default       => __('Describe the measure in place for this threat.', 'grcmanager'),
        };
    }

    /**
     * Ajoute une menace à l'application ($threatId = 0) ou modifie une menace de cette application.
     * L'appelant a vérifié les droits et la visibilité de l'application.
     *
     * @param array<string, mixed> $input
     * @return string|null message d'erreur, null si enregistré
     */
    public static function saveThreat(int $appliancesId, array $input, int $threatId = 0): ?string
    {
        global $DB;

        $values = self::sanitize($input);
        $invalid = Rules::invalidField($values);
        if ($invalid !== null) {
            return self::invalidMessage($invalid);
        }
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        if ($threatId > 0) {
            if (!self::belongsTo($threatId, $appliancesId)) {
                return __('This threat does not belong to the application.', 'grcmanager');
            }
            $DB->update(ThreatModelTables::THREATS, $values + ['date_mod' => $now], ['id' => $threatId]);

            return null;
        }
        $DB->insert(ThreatModelTables::THREATS, $values + [
            'appliances_id' => $appliancesId,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);

        return null;
    }

    /** La menace existe et appartient à cette application. */
    public static function belongsTo(int $threatId, int $appliancesId): bool
    {
        return $threatId > 0 && $appliancesId > 0 && countElementsInTable(
            ThreatModelTables::THREATS,
            ['id' => $threatId, 'appliances_id' => $appliancesId]
        ) === 1;
    }

    /** Efface une menace de l'application. L'appelant a vérifié les droits. */
    public static function deleteThreat(int $appliancesId, int $threatId): bool
    {
        global $DB;

        if (!self::belongsTo($threatId, $appliancesId)) {
            return false;
        }

        return (bool) $DB->delete(ThreatModelTables::THREATS, ['id' => $threatId]);
    }

    /**
     * Issue #1701 : la personne peut créer un risque du registre depuis une menace (droit de création
     * des risques, menace pas encore liée à un risque).
     */
    public static function canCreateRisk(): bool
    {
        return self::canView() && (bool) Risk::canCreate();
    }

    /**
     * Issue #1701 : crée un risque du registre prérempli depuis une menace de l'application (titre,
     * description, mesure retenue, application) et le lie à la menace. L'appelant a vérifié la
     * lecture de la rubrique et la visibilité de l'application ; le droit de créer un risque dans
     * l'entité est vérifié ici.
     *
     * @return int|string identifiant du risque créé, ou message d'erreur
     */
    public static function createRisk(int $appliancesId, int $threatId): int|string
    {
        return SourceLock::run(
            ThreatModelTables::THREATS,
            $threatId,
            static fn (): int|string => self::createRiskLocked($appliancesId, $threatId)
        ) ?? __('This threat does not belong to the application.', 'grcmanager');
    }

    /**
     * Corps de createRisk(), exécuté sous le verrou de l'élément source.
     *
     * @return int|string identifiant du risque créé, ou message d'erreur
     */
    private static function createRiskLocked(int $appliancesId, int $threatId): int|string
    {
        global $DB;

        if (!self::belongsTo($threatId, $appliancesId)) {
            return __('This threat does not belong to the application.', 'grcmanager');
        }
        $threat = $DB->request(['FROM' => ThreatModelTables::THREATS, 'WHERE' => ['id' => $threatId]])->current();
        if ((int) $threat['plugin_grcmanager_risks_id'] > 0) {
            return __('This threat is already linked to a risk of the register.', 'grcmanager');
        }
        $risk = new Risk();
        $input = self::riskInput($appliancesId, $threat);
        if (!Risk::canCreate() || !$risk->can(-1, CREATE, $input)) {
            return __('You are not allowed to create a risk in the entity of this application.', 'grcmanager');
        }
        $riskId = (int) $risk->add($input);
        if ($riskId <= 0) {
            return __('The risk could not be created.', 'grcmanager');
        }
        $DB->update(ThreatModelTables::THREATS, [
            'plugin_grcmanager_risks_id' => $riskId,
            'date_mod'                   => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
        ], ['id' => $threatId]);

        return $riskId;
    }

    /**
     * Champs du risque créé depuis une menace : catégorie « technique », statut « identifié »,
     * entité de l'application (ou entité active si celle de l'application n'est visible que par
     * récursivité).
     *
     * @param array<string, mixed> $threat
     * @return array<string, mixed>
     */
    private static function riskInput(int $appliancesId, array $threat): array
    {
        $appliance = new Appliance();
        $appliance->getFromDB($appliancesId);
        $entity = (int) $appliance->fields['entities_id'];
        if (!Session::haveAccessToEntity($entity)) {
            $entity = (int) Session::getActiveEntity();
        }
        $category = self::categoryLabels()[(string) $threat['category']] ?? (string) $threat['category'];
        $title = sprintf(
            __('%1$s: %2$s on %3$s', 'grcmanager'),
            (string) $appliance->fields['name'],
            $category,
            (string) $threat['component']
        );
        $parts = [(string) $threat['description']];
        if (trim((string) ($threat['mitigation'] ?? '')) !== '') {
            $parts[] = sprintf(__('Measure chosen: %s', 'grcmanager'), (string) $threat['mitigation']);
        }
        $parts[] = sprintf(
            __('Created from the threat analysis (STRIDE) of the application "%s".', 'grcmanager'),
            (string) $appliance->fields['name']
        );

        return [
            'title'        => mb_substr($title, 0, 255),
            'description'  => implode("\n\n", $parts),
            'category'     => 'technical',
            'entities_id'  => $entity,
            'is_recursive' => 0,
            'status'       => 'identified',
        ];
    }

    /**
     * Enregistre une revue datée de l'analyse, avec le nombre de menaces et de menaces ouvertes à
     * cette date. L'appelant a vérifié les droits.
     */
    public static function recordReview(int $appliancesId, string $comment): bool
    {
        global $DB;

        $summary = Rules::summary(array_map(static fn (array $t): array => [
            'category' => (string) $t['category'],
            'status'   => (string) $t['status'],
        ], self::threatsFor($appliancesId)));

        return (bool) $DB->insert(ThreatModelTables::REVIEWS, [
            'appliances_id' => $appliancesId,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_review'   => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
            'comment'       => Rules::sanitizeText($comment),
            'threat_count'  => $summary['total'],
            'open_count'    => $summary['open'],
        ]);
    }

    /**
     * Rappel de purge des applications (hook.php) : l'analyse d'une application supprimée
     * définitivement disparaît avec elle.
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Appliance) {
            return;
        }
        foreach ([ThreatModelTables::THREATS, ThreatModelTables::REVIEWS] as $table) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, ['appliances_id' => (int) $item->getID()]);
            }
        }
    }

    // ------------------------------------------------------------------ Onglet de l'application.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Appliance || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = 0;
        if ($_SESSION['glpishow_count_on_tabs'] ?? false) {
            $count = count(self::threatsFor((int) $item->getID()));
        }

        return self::createTabEntry(self::getTypeName(), $count);
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : les droits sont
     * vérifiés ici aussi (droit de la rubrique, application lisible avec son entité).
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof Appliance || $item->isNewItem() || !self::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/threat_model_tab.html.twig',
            self::tabData((int) $item->getID())
        );

        return true;
    }

    /**
     * Données de l'onglet d'une application visible.
     *
     * @return array<string, mixed>
     */
    public static function tabData(int $appliancesId): array
    {
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $threats = self::threatsFor($appliancesId);
        $reviews = self::reviewsFor($appliancesId);
        $lastReview = $reviews[0]['date_review'] ?? null;
        $risks = self::riskChoices();
        $rows = array_map(static function (array $threat) use ($risks): array {
            $riskId = (int) $threat['plugin_grcmanager_risks_id'];
            $readable = $riskId > 0 && isset($risks[$riskId]);

            return [
                'id'          => (int) $threat['id'],
                'component'   => (string) $threat['component'],
                'category'    => (string) $threat['category'],
                'description' => (string) $threat['description'],
                'mitigation'  => (string) ($threat['mitigation'] ?? ''),
                'status'      => (string) $threat['status'],
                'open'        => Rules::isOpen((string) $threat['status']),
                'risk_id'     => $readable ? $riskId : 0,
                'risk_name'   => $readable ? $risks[$riskId] : '',
                'risk_url'    => $readable ? Risk::getFormURLWithID($riskId) : '',
                // Lien vers un risque que la personne ne peut pas lire : signalé sans son titre.
                'risk_hidden' => $riskId > 0 && !$readable,
            ];
        }, $threats);
        $summary = Rules::summary(array_map(static fn (array $t): array => [
            'category' => $t['category'],
            'status'   => $t['status'],
        ], $rows));

        return [
            'appliances_id' => $appliancesId,
            'threats'       => $rows,
            'summary'       => $summary,
            'reviews'       => array_map(static fn (array $review): array => [
                'date'     => (string) Html::convDateTime((string) $review['date_review']),
                'user'     => (int) $review['users_id'] > 0 ? getUserName((int) $review['users_id']) : '',
                'comment'  => (string) ($review['comment'] ?? ''),
                'threats'  => (int) $review['threat_count'],
                'open'     => (int) $review['open_count'],
            ], $reviews),
            'review_state'  => Rules::reviewState($lastReview, $now),
            'next_review'   => $lastReview !== null ? Html::convDate(Rules::nextReview((string) $lastReview)) : '',
            'review_months' => Rules::REVIEW_MONTHS,
            'categories'    => self::categoryLabels(),
            'statuses'      => self::statusLabels(),
            'risks'         => $risks,
            'can_create'    => self::canDo(CREATE),
            'can_update'    => self::canDo(UPDATE),
            'can_purge'     => self::canDo(PURGE),
            'action'        => self::getFormURL(),
            'can_add_risk'  => self::canCreateRisk(),
            'pdf_url'       => self::getPdfURL($appliancesId),
            'source_url'    => Rules::SOURCE_URL,
            'sheet_url'     => TabLink::forItem(Appliance::class, $appliancesId, ApplicationSecurity::class),
            'has_sheet'     => ApplicationSecurity::getForAppliance($appliancesId) !== null,
        ];
    }

    /**
     * Issue #1701 : rapport PDF (HTML pour Dompdf) de l'analyse d'une application visible : menaces
     * par catégorie STRIDE, mesures, statuts, risques liés et revues, preuve pour A.8.25 à A.8.27.
     */
    public static function renderPdf(int $appliancesId): string
    {
        $appliance = new Appliance();
        $appliance->getFromDB($appliancesId);
        $data = self::tabData($appliancesId);
        $byCategory = array_fill_keys(array_keys($data['categories']), []);
        foreach ($data['threats'] as $threat) {
            $byCategory[$threat['category']][] = $threat;
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/threat_model_report.html.twig', [
            'report_title'       => sprintf(
                __('Threat analysis (STRIDE): %s', 'grcmanager'),
                (string) $appliance->fields['name']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')))
            ),
            'perimeter'          => EntityPerimeter::isMultiEntity()
                ? (string) Dropdown::getDropdownName('glpi_entities', (int) $appliance->fields['entities_id'])
                : '',
            'generated_by'       => getUserName((int) Session::getLoginUserID()),
            'by_category'        => $byCategory,
            'controls'           => implode(', ', self::CONTROL_CODES),
        ] + $data);
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Applications du registre du développement sécurisé visibles, avec leur nombre de menaces,
     * de menaces ouvertes et la date de leur dernière revue.
     *
     * @return list<array{appliances_id: int, threats: int, open: int, last_review: ?string}>
     */
    public static function registerCoverage(): array
    {
        global $DB;

        $ids = array_map(
            static fn (array $app): int => (int) $app['appliances_id'],
            SecureDevelopment::applications()
        );
        if ($ids === [] || !$DB->tableExists(ThreatModelTables::THREATS)) {
            return [];
        }
        $coverage = array_fill_keys($ids, ['threats' => 0, 'open' => 0, 'last_review' => null]);
        foreach ($DB->request(['FROM' => ThreatModelTables::THREATS, 'WHERE' => ['appliances_id' => $ids]]) as $row) {
            $id = (int) $row['appliances_id'];
            $coverage[$id]['threats']++;
            if (Rules::isOpen((string) $row['status'])) {
                $coverage[$id]['open']++;
            }
        }
        foreach (
            $DB->request([
                'SELECT'  => ['appliances_id', 'MAX' => 'date_review AS last_review'],
                'FROM'    => ThreatModelTables::REVIEWS,
                'WHERE'   => ['appliances_id' => $ids],
                'GROUPBY' => 'appliances_id',
            ]) as $row
        ) {
            $coverage[(int) $row['appliances_id']]['last_review'] = $row['last_review'] !== null
                ? (string) $row['last_review']
                : null;
        }
        $list = [];
        foreach ($coverage as $id => $values) {
            $list[] = ['appliances_id' => $id] + $values;
        }

        return $list;
    }

    /**
     * Cadre de preuve des mesures A.8.25 à A.8.27 (null pour une autre mesure, sans le droit, ou
     * sans application dans le registre).
     *
     * @return array<string, mixed>|null
     */
    public static function controlEvidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROL_CODES, true) || !self::canView()) {
            return null;
        }
        $coverage = self::registerCoverage();
        if ($coverage === []) {
            return null;
        }
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));

        return Rules::indicators($coverage, $now) + [
            'review_months' => Rules::REVIEW_MONTHS,
            'url'           => SecureDevelopment::getPageURL(),
        ];
    }
}
