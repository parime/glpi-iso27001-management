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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Config;
use Document;
use Dropdown;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Policy\OperatingProcedureRules as Rules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use Html;
use KnowbaseItem;
use KnowbaseItem_Item;
use Session;
use User;

/**
 * Issue #775 : procédures d'exploitation documentées (ISO 27001, A.5.37).
 *
 * Pas d'objet ni de table à part : une procédure est une politique de la bibliothèque (Policy) de
 * catégorie « procédure d'exploitation », avec son domaine. Elle garde donc tout ce que la
 * bibliothèque offre déjà : version, responsable, date d'approbation, circuit d'approbation,
 * prochaine revue et son rappel, documents joints, prise de connaissance par un public (groupes ou
 * profils qui exécutent la procédure). Cette classe n'en est que la vue :
 * - le registre et sa couverture par domaine (domaines attendus réglables) ;
 * - le registre en PDF, à la demande ou archivé sur la mesure A.5.37 ;
 * - la preuve affichée sur la mesure A.5.37 de la SoA.
 *
 * Droits : ceux de la bibliothèque des politiques (droit général du plugin), partout. Les
 * politiques sont globales (pas d'entité) ; seule la mesure A.5.37 est celle de la SoA suivie.
 */
class OperatingProcedure extends CommonGLPI
{
    /** Issue #1481 : droit de la rubrique « Politiques et procédures », comme les politiques. */
    public const RIGHTNAME = SectionRights::POLICY;

    public const CONTROL_CODE = 'A.5.37';
    public const CONFIG_KEY = 'operating_procedure_domains';

    public static function getTypeName($nb = 0)
    {
        return _n('Operating procedure', 'Operating procedures', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    public static function canView(): bool
    {
        return Policy::canView();
    }

    public static function getRegisterURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/operatingprocedure.php';
    }

    public static function getExportURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/operatingprocedure.export.php';
    }

    /**
     * Sous-page de la rubrique « Conformité » (Menu::sections()), avec les droits des politiques.
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getRegisterURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    // ------------------------------------------------------------------
    // Domaines attendus (réglables dans la configuration du plugin)
    // ------------------------------------------------------------------

    /**
     * Libellés des domaines proposés par défaut.
     *
     * @return array<string, string>
     */
    public static function defaultDomainLabels(): array
    {
        return [
            'backup'              => __('Backup', 'grcmanager'),
            'restore'             => __('Restore', 'grcmanager'),
            'monitoring'          => __('Monitoring', 'grcmanager'),
            'logging'             => __('Logs', 'grcmanager'),
            'updates'             => __('Updates', 'grcmanager'),
            'deployment'          => __('Deployment', 'grcmanager'),
            'access_management'   => __('Access management', 'grcmanager'),
            'incident_management' => __('Incident management', 'grcmanager'),
            'change_management'   => __('Changes', 'grcmanager'),
            'maintenance'         => __('Maintenance', 'grcmanager'),
        ];
    }

    /** Libellé d'un domaine : traduit pour un domaine par défaut, tel quel sinon. */
    public static function domainLabel(string $domain): string
    {
        return self::defaultDomainLabels()[$domain] ?? $domain;
    }

    /**
     * Domaines attendus, dans l'ordre réglé ; la liste par défaut tant que rien n'est réglé.
     *
     * @return list<string>
     */
    public static function domains(): array
    {
        $values = Config::getConfigurationValues(PolicyApprovalConfig::CONTEXT, [self::CONFIG_KEY]);
        $raw = $values[self::CONFIG_KEY] ?? null;
        if ($raw === null || $raw === '') {
            return Rules::DEFAULT_DOMAINS;
        }
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? Rules::sanitizeDomains($decoded) : Rules::DEFAULT_DOMAINS;
    }

    /**
     * @param list<string> $domains
     */
    public static function saveDomains(array $domains): void
    {
        $domains = Rules::sanitizeDomains($domains);
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [
            self::CONFIG_KEY => (string) json_encode($domains),
        ]);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'changes' => [self::CONFIG_KEY => $domains],
        ]);
    }

    /**
     * Choix du domaine sur la fiche d'une procédure : domaines attendus, plus le domaine actuel s'il
     * n'est plus attendu (il n'est jamais perdu en silence).
     *
     * @return array<string, string>
     */
    public static function domainChoices(string $current = ''): array
    {
        $choices = ['' => Dropdown::EMPTY_VALUE];
        foreach (self::domains() as $domain) {
            $choices[$domain] = self::domainLabel($domain);
        }
        if ($current !== '' && !isset($choices[$current])) {
            $choices[$current] = self::domainLabel($current);
        }

        return $choices;
    }

    /**
     * Données du réglage pour le formulaire de configuration.
     *
     * @return array{defaults: list<array{key: string, label: string, checked: bool}>, others: string}
     */
    public static function configForm(): array
    {
        $domains = self::domains();
        $defaults = [];
        foreach (self::defaultDomainLabels() as $key => $label) {
            $defaults[] = ['key' => $key, 'label' => $label, 'checked' => in_array($key, $domains, true)];
        }

        return ['defaults' => $defaults, 'others' => implode("\n", Rules::customDomains($domains))];
    }

    // ------------------------------------------------------------------
    // Registre et couverture
    // ------------------------------------------------------------------

    /**
     * Procédures d'exploitation de la bibliothèque, par domaine puis titre.
     *
     * @return list<array<string, mixed>>
     */
    public static function procedures(): array
    {
        global $DB;

        if (!self::canView() || !$DB->fieldExists(Policy::getTable(), 'category')) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Policy::getTable(),
                'WHERE' => ['category' => Rules::CATEGORY_PROCEDURE],
                'ORDER' => ['procedure_domain', 'title'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Ligne affichable d'une procédure (registre, PDF).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function present(array $row, string $today): array
    {
        return self::presentAll([$row], $today)[0];
    }

    /**
     * @param array<string, mixed> $row
     * @param array{campaign: array<string, mixed>, progress: array<string, mixed>}|null $acknowledgement
     * @param list<array<string, mixed>> $reviews entrées du journal d'audit
     * @param list<int> $articles articles liés
     * @return array<string, mixed>
     */
    private static function presentRow(
        array $row,
        string $today,
        LinkedItems $linked,
        ?array $acknowledgement,
        array $reviews,
        array $articles,
        int $documents
    ): array {
        $policyId = (int) $row['id'];
        $campaign = $acknowledgement['campaign'] ?? null;
        $progress = $acknowledgement['progress'] ?? null;
        $statuses = Policy::getStatuses();

        return [
            'id'            => $policyId,
            'url'           => Policy::getFormURLWithID($policyId),
            'title'         => (string) $row['title'],
            'domain'        => self::domainLabel((string) $row['procedure_domain']),
            'version'       => (string) $row['version'],
            'policy_status' => $statuses[(string) $row['status']] ?? (string) $row['status'],
            'status'        => Rules::procedureStatus(
                (string) $row['status'],
                $row['next_review_date'] ?? null,
                $today
            ),
            'approval_date' => (string) ($row['approval_date'] ?? ''),
            'next_review'   => (string) ($row['next_review_date'] ?? ''),
            'owner'         => $linked->userName((int) $row['users_id']),
            'ack_version'   => $campaign === null ? '' : (string) $campaign['version'],
            'ack_rate'      => $progress === null ? null : $progress['rate'],
            'ack_done'      => $progress === null ? 0 : $progress['done'],
            'ack_total'     => $progress === null ? 0 : $progress['total'],
            // Issue #775, lot 2 : dernière revue tracée et contenu de la procédure.
            'last_review'   => (string) ($row['last_review_date'] ?? ''),
            'last_reviewer' => $linked->userName((int) ($row['users_id_lastreviewer'] ?? 0)),
            // Issue #775, lot 3 : historique complet des revues (PDF du registre).
            'reviews'       => self::historyLines($reviews, $linked),
        ] + self::contentOf($articles, $documents, $linked);
    }

    /**
     * Issue #775, lot 3 : historique de toutes les revues tracées d'une procédure, la plus récente
     * d'abord. Il est lu dans le journal d'audit (action « review »), qui garde chaque revue sans
     * jamais la modifier : pas de table à part. Seules les dates et les noms des personnes qui ont
     * fait la revue sont rendus, jamais le reste de l'entrée du journal.
     *
     * @return list<array{date: string, reviewer: string, next_review: string}>
     */
    public static function reviewHistory(int $policyId): array
    {
        return self::historyLines(self::reviewEntries([$policyId])[$policyId] ?? [], new LinkedItems());
    }

    /**
     * @param list<int> $policyIds
     * @return array<int, list<array<string, mixed>>> entrées du journal par procédure
     */
    private static function reviewEntries(array $policyIds): array
    {
        global $DB;

        if (!$DB->tableExists(AuditLog::getTable())) {
            return [];
        }

        return LinkedItems::rowsBy(AuditLog::getTable(), 'items_id', $policyIds, [
            'action'   => 'review',
            'itemtype' => Policy::class,
            'result'   => 'success',
        ], ['id DESC']);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array{date: string, reviewer: string, next_review: string}>
     */
    private static function historyLines(array $entries, LinkedItems $linked): array
    {
        $history = [];
        foreach ($entries as $entry) {
            $details = json_decode((string) $entry['details'], true);
            $details = is_array($details) ? $details : [];
            $history[] = [
                'date'        => (string) ($details['last_review_date'] ?? substr((string) $entry['date'], 0, 10)),
                'reviewer'    => $linked->userName((int) $entry['users_id']),
                'next_review' => (string) ($details['next_review_date'] ?? ''),
            ];
        }

        return $history;
    }

    /**
     * Issue #775, lot 2 : contenu d'une procédure. Son texte peut être un article de la base de
     * connaissances de GLPI (onglet natif « Base de connaissances ») ou un document joint (hors
     * procès-verbaux et rapports archivés par le plugin). Seuls les articles que la personne peut lire
     * sont nommés ; les autres sont seulement comptés.
     *
     * @return array{
     *     articles: list<array{name: string, url: string}>,
     *     hidden_articles: int,
     *     documents: int,
     *     has_content: bool
     * }
     */
    public static function content(int $policyId): array
    {
        return self::contentOf(
            self::articleIds([$policyId])[$policyId] ?? [],
            count(PolicyVersion::policyDocuments($policyId)),
            new LinkedItems()
        );
    }

    /**
     * @param list<int> $policyIds
     * @return array<int, list<int>> articles liés, par procédure
     */
    private static function articleIds(array $policyIds): array
    {
        return array_map(
            static fn (array $links): array => array_map('intval', array_column($links, 'knowbaseitems_id')),
            LinkedItems::rowsBy(
                KnowbaseItem_Item::getTable(),
                'items_id',
                $policyIds,
                ['itemtype' => Policy::class],
                ['knowbaseitems_id']
            )
        );
    }

    /**
     * @param list<int> $articleIds
     * @return array{articles: list<array{name: string, url: string}>, hidden_articles: int, documents: int,
     *     has_content: bool}
     */
    private static function contentOf(array $articleIds, int $documents, LinkedItems $linked): array
    {
        $articles = [];
        $hidden = 0;
        foreach ($articleIds as $articleId) {
            $article = $linked->get(KnowbaseItem::class, $articleId);
            if ($article === null) {
                continue;
            }
            if (!$article->can($article->getID(), READ)) {
                $hidden++;
                continue;
            }
            $articles[] = ['name' => (string) $article->getName(), 'url' => (string) $article->getLinkURL()];
        }
        return [
            'articles'        => $articles,
            'hidden_articles' => $hidden,
            'documents'       => $documents,
            'has_content'     => $articles !== [] || $hidden > 0 || $documents > 0,
        ];
    }

    /**
     * Procédures en vigueur (non archivées) sans article ni document : elles existent dans le
     * registre, mais l'auditeur ne peut pas les lire.
     *
     * @param list<array<string, mixed>> $presented lignes de present()
     */
    public static function countWithoutContent(array $presented): int
    {
        return count(array_filter(
            $presented,
            static fn (array $row): bool => $row['status'] !== null && !$row['has_content']
        ));
    }

    /**
     * Couverture des domaines attendus, avec les libellés et le lien d'ajout d'une procédure.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{domains: list<array<string, mixed>>, summary: array<string, int>}
     */
    public static function coverage(array $rows, string $today): array
    {
        $coverage = Rules::coverage(self::domains(), array_map(static fn (array $row): array => [
            'procedure_domain' => (string) $row['procedure_domain'],
            'status'           => (string) $row['status'],
            'next_review_date' => $row['next_review_date'] ?? null,
        ], $rows), $today);
        foreach ($coverage['domains'] as &$domain) {
            $domain['label'] = self::domainLabel($domain['domain']);
            $domain['add_url'] = self::addURL($domain['domain']);
        }
        unset($domain);

        return $coverage;
    }

    /** Fiche d'une nouvelle procédure, catégorie et domaine déjà choisis. */
    public static function addURL(string $domain = ''): string
    {
        return Policy::getFormURL() . '?' . http_build_query([
            'category'         => Rules::CATEGORY_PROCEDURE,
            'procedure_domain' => $domain,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function presentAll(array $rows, string $today): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $acknowledgements = PolicyAcknowledgement::currentProgress($ids);
        $reviews = self::reviewEntries($ids);
        $articles = self::articleIds($ids);
        $documents = PolicyVersion::countPolicyDocuments($ids);
        $linked = (new LinkedItems())
            ->load(User::class, array_merge(
                array_column($rows, 'users_id'),
                array_column($rows, 'users_id_lastreviewer'),
                array_column(array_merge([], ...array_values($reviews)), 'users_id')
            ))
            ->load(KnowbaseItem::class, array_merge([], ...array_values($articles)));

        return array_map(static fn (array $row): array => self::presentRow(
            $row,
            $today,
            $linked,
            $acknowledgements[(int) $row['id']] ?? null,
            $reviews[(int) $row['id']] ?? [],
            $articles[(int) $row['id']] ?? [],
            $documents[(int) $row['id']] ?? 0
        ), $rows);
    }

    /** Page du registre : couverture par domaine, boutons, liste des procédures. */
    public static function showRegister(): void
    {
        global $CFG_GLPI;

        $today = date('Y-m-d');
        $rows = self::procedures();
        $procedures = self::presentAll($rows, $today);
        TemplateRenderer::getInstance()->display('@grcmanager/operating_procedure_register.html.twig', [
            'coverage'    => self::coverage($rows, $today),
            'procedures'  => $procedures,
            'without_content' => self::countWithoutContent($procedures),
            'can_create'  => Policy::canCreate(),
            'can_archive' => Policy::canUpdate(),
            'add_url'     => self::addURL(),
            'export_url'  => self::getExportURL(),
            'register_url' => self::getRegisterURL(),
            'config_url'  => $CFG_GLPI['root_doc']
                . '/plugins/grcmanager/front/config.php#grc-operating-procedures-config',
            'can_config'  => Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
            'control'     => self::CONTROL_CODE . ' ' . Control::getControlTitle(self::CONTROL_CODE),
        ]);
    }

    /** Registre en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(): string
    {
        $today = date('Y-m-d');
        $rows = self::procedures();
        $procedures = self::presentAll($rows, $today);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/operating_procedures_report.html.twig', [
            'report_title'       => __('Register of operating procedures', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'control'            => self::CONTROL_CODE . ' ' . Control::getControlTitle(self::CONTROL_CODE),
            'coverage'           => self::coverage($rows, $today),
            'procedures'         => $procedures,
            'without_content'    => self::countWithoutContent($procedures),
        ]);
    }

    /**
     * Archive le registre en PDF comme preuve sur la mesure A.5.37 de la SoA suivie par l'entité
     * active.
     *
     * @return int id du document, 0 en cas d'échec
     */
    public static function archive(): int
    {
        $fileName = sprintf('procedures-exploitation-%s.pdf', date('Ymd-His'));
        $pdf = PdfRenderer::renderHtmlToPdf(self::reportHtml());
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(__('Register of operating procedures - %s', 'grcmanager'), date('Y-m-d')),
            'entities_id'   => EntityPerimeter::soaEntity(),
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId <= 0) {
            return 0;
        }
        foreach (self::controlIds() as $controlId) {
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => Control::class,
                'items_id'     => $controlId,
            ]);
        }

        return $documentsId;
    }

    /**
     * Mesure A.5.37 de la SoA suivie par l'entité active.
     *
     * @return list<int>
     */
    public static function controlIds(): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => Control::getTable(),
                'WHERE'  => ['code' => self::CONTROL_CODE] + EntityPerimeter::controlCriteria(),
            ]) as $control
        ) {
            $ids[] = (int) $control['id'];
        }

        return $ids;
    }

    // ------------------------------------------------------------------
    // Preuve de la mesure A.5.37
    // ------------------------------------------------------------------

    /**
     * Preuve affichée sur la fiche de la mesure A.5.37 : couverture des domaines attendus. Null pour
     * les autres mesures ou sans droit de lire les politiques.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL_CODE || !self::canView()) {
            return null;
        }
        $today = date('Y-m-d');
        $rows = self::procedures();
        $coverage = self::coverage($rows, $today);

        return $coverage['summary'] + [
            'without_content' => self::countWithoutContent(self::presentAll($rows, $today)),
            'url'        => self::getRegisterURL(),
            'export_url' => self::getExportURL(),
        ];
    }

    /**
     * Issue #775, lot 2 : écarts du contrôle de cohérence (règle operating_procedure_uncovered) :
     * domaines attendus sans procédure approuvée. Null sans droit de lire les politiques.
     *
     * @return array{total: int, gaps: list<array<string, mixed>>}|null
     */
    public static function consistencyGaps(string $today): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $coverage = self::coverage(self::procedures(), $today);
        $gaps = [];
        foreach (Rules::uncoveredDomains($coverage) as $domain) {
            $gaps[] = [
                'itemtype'   => '',
                'type_label' => self::getTypeName(1),
                'id'         => 0,
                'name'       => self::domainLabel($domain['domain']),
                'url'        => self::getRegisterURL(),
                'detail'     => $domain['status'] === Rules::STATUS_MISSING
                    ? __('No operating procedure for this domain', 'grcmanager')
                    : __('Procedure not approved yet', 'grcmanager'),
            ];
        }

        return ['total' => count($coverage['domains']), 'gaps' => $gaps];
    }

    /** Code de la mesure qui reçoit les preuves (approbation, prise de connaissance) d'une politique. */
    public static function controlCodeFor(Policy $policy): string
    {
        return ($policy->fields['category'] ?? '') === Rules::CATEGORY_PROCEDURE
            ? self::CONTROL_CODE
            : PolicyVersion::CONTROL_CODE;
    }

    /** Code et intitulé de cette mesure, pour les PDF de preuve. */
    public static function controlLabelFor(Policy $policy): string
    {
        $code = self::controlCodeFor($policy);

        return $code . ' ' . Control::getControlTitle($code);
    }
}
