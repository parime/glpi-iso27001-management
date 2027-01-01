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
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\EvidencePackScheduleTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackRules as Rules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as ScheduleRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules as RecurrenceRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #868 : dossier de preuves exportable pour l'auditeur (clauses 7.5.3 et 9.2). Une archive
 * ZIP par périmètre (entité) avec un index PDF qui liste, mesure par mesure et sous-article par
 * sous-article, les preuves rattachées et les rapports déjà archivés, avec leur date, leur état et
 * leur empreinte SHA-256.
 *
 * - Lecture seule : rien n'est modifié dans les registres, seule l'archive est enregistrée.
 * - Seules les pièces que la personne qui génère peut lire entrent dans l'archive (droits de GLPI
 *   et registre des documents restreints) ; les autres n'apparaissent nulle part, pas même dans
 *   l'index. Une preuve dont la date de validité est dépassée est signalée dans l'index, sans être
 *   incluse.
 * - L'archive est écrite en une fois (ZipArchive sur un fichier temporaire, chaque pièce lue depuis
 *   le disque à la fermeture) et l'index mis en page par parties, dans une limite de taille réglable :
 *   les pièces qui la feraient dépasser sont signalées dans l'index.
 * - L'archive est archivée comme document restreint (RestrictedDocument) : lisible par son auteur,
 *   et par qui peut lire chacune des pièces qu'elle cite, dans l'entité du périmètre.
 *
 * Issue #2005 : s'y ajoutent les documents joints directement aux politiques et aux risques
 * fournisseurs, et les rapports post-incident archivés (A.5.27).
 */
class EvidencePack extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::CONTROL;

    public const TABLE = 'glpi_plugin_grcmanager_evidencepacks';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const CONFIG_MAX_MB = 'evidencepack_max_mb';

    /** Lignes de l'index mises en page à la fois : borne la mémoire quel que soit le nombre de pièces. */
    private const INDEX_PART_LINES = 100;

    /**
     * Rapports archivés par le plugin (registre des documents restreints) : source => sous-article.
     */
    private const ARCHIVED_REPORTS = [
        SoaVersion::class           => '6.1.3',
        PolicyVersion::class        => '5.2',
        ResponsibilityExport::class => '5.3',
        CompetenceExport::class     => '7.2',
        Audit::class                => '9.2',
        ManagementReview::class     => '9.3',
        AccessReview::class         => 'A.5.18',
    ];

    public static function getTypeName($nb = 0)
    {
        return _n('Evidence pack', 'Evidence packs', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-zip';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/evidencepack.php';
    }

    /**
     * Issue #1567 : dossier propre à ISO 27001 (mesures de l'Annexe A, SoA), proposé seulement quand
     * la norme est active et accessible à la personne.
     */
    public static function canView(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canGenerate(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /**
     * Sous-page de la rubrique « Conformité » (Menu::sections()), jamais une entrée de menu à part.
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(1),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Issue #2005 : fiches dont les documents joints entrent dans le dossier : classe => mesure.
     */
    private const ATTACHED_ITEMS = [
        Policy::class       => 'A.5.1',
        SupplierRisk::class => 'A.5.19',
    ];

    private const POST_INCIDENT_CODE = 'A.5.27';

    // ------------------------------------------------------------------ Réglages.

    public static function getMaxMb(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_MAX_MB]);

        return Rules::normalizeMaxMb($values[self::CONFIG_MAX_MB] ?? null);
    }

    public static function saveMaxMb(mixed $value): int
    {
        $maxMb = Rules::normalizeMaxMb($value);
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_MAX_MB => $maxMb]);

        return $maxMb;
    }

    // ------------------------------------------------------------------ Périmètre.

    /**
     * Entités actives de la session, proposées comme périmètre : id => nom complet.
     *
     * @return array<int, string>
     */
    public static function perimeterOptions(): array
    {
        $options = [];
        foreach ((array) ($_SESSION['glpiactiveentities'] ?? []) as $entityId) {
            $options[(int) $entityId] = EntityPerimeter::entityName((int) $entityId);
        }
        asort($options);

        return $options;
    }

    public static function isPerimeterAllowed(int $entityId): bool
    {
        return in_array($entityId, array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? [])), true);
    }

    /**
     * Entités du périmètre : l'entité et ses sous-entités actives dans la session.
     *
     * @return list<int>
     */
    private static function perimeterEntities(int $entityId): array
    {
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        $sons = array_map('intval', array_values(getSonsOf('glpi_entities', $entityId)));

        return array_values(array_intersect($sons, $active)) ?: [$entityId];
    }

    // ------------------------------------------------------------------ Collecte.

    /**
     * Pièces du périmètre, groupe par groupe (mesures de l'Annexe A, exigences du SMSI, rapports
     * archivés), avec l'état de chaque pièce. Sans calcul d'empreinte (fait à la génération).
     *
     * @return array{groups: list<array<string, mixed>>, documents: array<int, array<string, mixed>>,
     *     summary: array<string, int>, max_mb: int}
     */
    public static function collect(int $entityId, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $entities = self::perimeterEntities($entityId);
        $groups = [];
        $documents = [];

        if (Control::canView()) {
            $groups[] = self::controlGroup($entityId, $entities, $today, $documents);
        }
        if (IsmsRequirement::canView()) {
            $groups[] = self::requirementGroup($entities, $today, $documents);
        }
        foreach (array_keys(self::ATTACHED_ITEMS) as $itemtype) {
            if ($itemtype::canView()) {
                $groups[] = self::itemGroup($itemtype, $entities, $today, $documents);
            }
        }
        $groups[] = self::reportGroup($entities, $documents);

        $maxMb = self::getMaxMb();
        $maxBytes = Rules::maxBytes($maxMb);
        $used = 0;
        // Une pièce entre si au moins un de ses rattachements n'est pas expiré.
        foreach ($documents as $id => $document) {
            $validity = $document['all_expired'] ? EvidenceValidity::STATUS_EXPIRED : EvidenceValidity::STATUS_NONE;
            $state = Rules::state($validity, $document['path'] !== '', $document['size'], $used, $maxBytes);
            if ($state === Rules::STATE_INCLUDED) {
                $used += $document['size'];
            }
            $documents[$id]['state'] = $state;
        }
        foreach ($groups as $g => $group) {
            foreach ($group['rows'] as $r => $row) {
                foreach ($row['links'] as $l => $link) {
                    $state = $link['expired'] ? Rules::STATE_EXPIRED : $documents[$link['documents_id']]['state'];
                    $groups[$g]['rows'][$r]['links'][$l]['state'] = $state;
                    $groups[$g]['rows'][$r]['links'][$l]['entry'] = $documents[$link['documents_id']]['entry'];
                }
            }
        }
        // Décompte par pièce (une pièce rattachée à plusieurs mesures ne compte qu'une fois).
        $summary = Rules::summary(array_map(
            static fn (array $d): array => ['state' => $d['state'], 'size' => $d['size']],
            array_values($documents)
        ));

        return ['groups' => $groups, 'documents' => $documents, 'summary' => $summary, 'max_mb' => $maxMb];
    }

    /**
     * @param list<int> $entities
     * @param array<int, array<string, mixed>> $documents
     * @return array<string, mixed>
     */
    private static function controlGroup(int $entityId, array $entities, string $today, array &$documents): array
    {
        global $DB;

        $controls = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'code', 'applicability', 'implementation_status'],
                'FROM'   => Control::getTable(),
                'WHERE'  => EntityPerimeter::controlCriteria($entityId),
            ]) as $row
        ) {
            $controls[(int) $row['id']] = $row;
        }
        $links = self::linksFor(Control::class, array_keys($controls), $entities, $today, $documents);
        $applicabilities = Control::getApplicabilities();
        $statuses = Control::getImplementationStatuses();
        $byCode = [];
        foreach ($controls as $id => $row) {
            $byCode[(string) $row['code']] = [
                'code'       => (string) $row['code'],
                'title'      => Control::getControlTitle((string) $row['code']),
                'applicable' => (string) $row['applicability'] !== 'no',
                'status'     => (string) $row['applicability'] === 'no'
                    ? (string) ($applicabilities['no'] ?? '')
                    : (string) ($statuses[$row['implementation_status']] ?? $row['implementation_status']),
                'links'      => $links[$id] ?? [],
            ];
        }

        return [
            'key'   => 'controls',
            'title' => __('Annex A controls (Statement of Applicability)', 'grcmanager'),
            'rows'  => self::sortRows($byCode),
        ];
    }

    /**
     * @param list<int> $entities
     * @param array<int, array<string, mixed>> $documents
     * @return array<string, mixed>
     */
    private static function requirementGroup(array $entities, string $today, array &$documents): array
    {
        global $DB;

        $requirements = [];
        foreach ($DB->request(['SELECT' => ['id', 'code', 'status'], 'FROM' => IsmsRequirement::getTable()]) as $row) {
            $requirements[(int) $row['id']] = $row;
        }
        $links = self::linksFor(IsmsRequirement::class, array_keys($requirements), $entities, $today, $documents);
        $statuses = IsmsRequirement::getStatuses();
        $byCode = [];
        foreach ($requirements as $id => $row) {
            $byCode[(string) $row['code']] = [
                'code'       => (string) $row['code'],
                'title'      => IsmsRequirement::getClauseTitle((string) $row['code']),
                'applicable' => true,
                'status'     => (string) ($statuses[$row['status']] ?? $row['status']),
                'links'      => $links[$id] ?? [],
            ];
        }

        return [
            'key'   => 'requirements',
            'title' => __('ISMS requirements (clauses 4 to 10)', 'grcmanager'),
            'rows'  => self::sortRows($byCode),
        ];
    }

    /**
     * Issue #2005 : documents joints directement aux politiques ou aux risques fournisseurs. Seules
     * les fiches lisibles qui ont au moins un document lisible y figurent.
     *
     * @param class-string<Policy|SupplierRisk> $itemtype
     * @param list<int> $entities
     * @param array<int, array<string, mixed>> $documents
     * @return array<string, mixed>
     */
    private static function itemGroup(string $itemtype, array $entities, string $today, array &$documents): array
    {
        global $DB;

        $table = $itemtype::getTable();
        // Une politique est commune à toutes les entités ; un risque fournisseur a la sienne.
        $where = $itemtype === Policy::class ? [] : getEntitiesRestrictCriteria($table, '', $entities, true);
        $items = [];
        $attached = iterator_to_array($DB->request([
            'SELECT'     => ["$table.id", "$table.title"],
            'DISTINCT'   => true,
            'FROM'       => $table,
            'INNER JOIN' => [
                Document_Item::getTable() => [
                    'FKEY' => [$table => 'id', Document_Item::getTable() => 'items_id'],
                ],
            ],
            'WHERE'      => [Document_Item::getTable() . '.itemtype' => $itemtype] + $where,
            'ORDER'      => ["$table.title", "$table.id"],
        ]), false);
        $linked = (new LinkedItems())->load($itemtype, array_column($attached, 'id'));
        foreach ($attached as $row) {
            if ($linked->can($itemtype, (int) $row['id'])) {
                $items[(int) $row['id']] = (string) $row['title'];
            }
        }
        $links = self::linksFor($itemtype, array_keys($items), $entities, $today, $documents);
        $rows = [];
        foreach (array_intersect_key($items, $links) as $id => $title) {
            $rows[] = [
                'code'       => self::ATTACHED_ITEMS[$itemtype],
                'title'      => $title,
                'applicable' => true,
                'status'     => '',
                'links'      => $links[$id],
                'itemtype'   => $itemtype,
                'items_id'   => $id,
            ];
        }

        return [
            'key'      => $itemtype === Policy::class ? 'policies' : 'supplier_risks',
            'title'    => $itemtype === Policy::class
                ? __('Documents attached to the policies', 'grcmanager')
                : __('Documents attached to the supplier risks', 'grcmanager'),
            'rows'     => $rows,
            'attached' => true,
        ];
    }

    /**
     * Issue #2005 : rapport post-incident archivé (et non une autre pièce de l'incident), d'un incident
     * lisible, hors corbeille. Un incident lié à une alerte interne ou à une violation de données n'est
     * jamais repris : le dossier est destiné à une personne extérieure.
     *
     * @param array<string, mixed> $row
     */
    private static function isPostIncidentReport(array $row): bool
    {
        $id = (int) $row['source_id'];
        $incident = new PluginGrcmanagerSecurityIncident();

        return SecurityIncidentPostMortem::isReportFile((string) ($row['filename'] ?? ''))
            && $incident->can($id, READ)
            && !$incident->isDeleted()
            && !RestrictedOrigin::hasSensitiveIncident(RestrictedOrigin::lineage($id));
    }

    /**
     * Rapports PDF déjà archivés par le plugin (SoA approuvées, revues de direction, audits...),
     * regroupés par sous-article.
     *
     * @param list<int> $entities
     * @param array<int, array<string, mixed>> $documents
     * @return array<string, mixed>
     */
    private static function reportGroup(array $entities, array &$documents): array
    {
        global $DB;

        $labels = [
            SoaVersion::class           => __('Approved versions of the Statement of Applicability', 'grcmanager'),
            PolicyVersion::class        => __('Approved policy versions', 'grcmanager'),
            ResponsibilityExport::class => __('ISMS responsibility matrix', 'grcmanager'),
            CompetenceExport::class     => __('Competence records', 'grcmanager'),
            Audit::class                => __('Audit reports and audit evidence', 'grcmanager'),
            ManagementReview::class     => __('Management review files', 'grcmanager'),
            AccessReview::class         => __('Access review reports', 'grcmanager'),
        ];
        $rows = [];
        foreach (self::ARCHIVED_REPORTS as $itemtype => $code) {
            $rows[$itemtype] = ['code' => $code, 'title' => $labels[$itemtype], 'applicable' => true,
                'status' => '', 'links' => []];
        }
        if (PluginGrcmanagerSecurityIncident::canView()) {
            $rows[PluginGrcmanagerSecurityIncident::class] = [
                'code' => self::POST_INCIDENT_CODE, 'title' => __('Post-incident reports', 'grcmanager'),
                'applicable' => true, 'status' => '', 'links' => [],
            ];
        }
        $table = RestrictedDocument::TABLE;
        $found = iterator_to_array($DB->request([
            'SELECT'     => array_merge(
                self::documentColumns(),
                ["$table.itemtype", "$table.items_id AS source_id"]
            ),
            'FROM'       => $table,
            'INNER JOIN' => [
                'glpi_documents' => ['FKEY' => [$table => 'documents_id', 'glpi_documents' => 'id']],
            ],
            'WHERE'      => [
                "$table.itemtype"           => array_keys($rows),
                'glpi_documents.is_deleted' => 0,
            ] + getEntitiesRestrictCriteria('glpi_documents', '', $entities, true),
            'ORDER'      => 'glpi_documents.date_creation DESC',
        ]), false);
        $linked = self::linkedDocuments($found, $documents);
        foreach ($found as $row) {
            if ($row['itemtype'] === PluginGrcmanagerSecurityIncident::class && !self::isPostIncidentReport($row)) {
                continue;
            }
            if (!self::registerDocument($row, false, $documents, $linked)) {
                continue;
            }
            $rows[(string) $row['itemtype']]['links'][] = self::link($row, false);
        }

        return [
            'key'   => 'reports',
            'title' => __('Reports archived by the plugin', 'grcmanager'),
            'rows'  => array_values($rows),
        ];
    }

    /**
     * Documents rattachés (onglet Documents) aux éléments, avec leur validité éventuelle : seuls
     * ceux des entités du périmètre que la personne peut lire.
     *
     * @param list<int> $itemIds
     * @param list<int> $entities
     * @param array<int, array<string, mixed>> $documents
     * @return array<int, list<array<string, mixed>>> id de l'élément => rattachements
     */
    private static function linksFor(
        string $itemtype,
        array $itemIds,
        array $entities,
        string $today,
        array &$documents
    ): array {
        global $DB;

        if ($itemIds === []) {
            return [];
        }
        $links = Document_Item::getTable();
        $validity = [];
        $evidenceIds = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'items_id', 'documents_id', 'valid_until'],
                'FROM'   => Evidence::getTable(),
                'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $itemIds],
            ]) as $row
        ) {
            $validity[$row['items_id'] . ':' . $row['documents_id']] = $row['valid_until'];
            $evidenceIds[$row['items_id'] . ':' . $row['documents_id']] = (int) $row['id'];
        }
        // Issue #886 : rythme de renouvellement, pour signaler une preuve récurrente périmée.
        $rhythms = EvidenceRecurrence::forEvidences(array_values($evidenceIds));
        $result = [];
        $rows = iterator_to_array($DB->request([
            'SELECT'     => array_merge(self::documentColumns(), ["$links.items_id"]),
            'FROM'       => $links,
            'INNER JOIN' => [
                'glpi_documents' => ['FKEY' => [$links => 'documents_id', 'glpi_documents' => 'id']],
            ],
            'WHERE'      => [
                "$links.itemtype"           => $itemtype,
                "$links.items_id"           => $itemIds,
                'glpi_documents.is_deleted' => 0,
            ] + getEntitiesRestrictCriteria('glpi_documents', '', $entities, true),
            'ORDER'      => 'glpi_documents.name',
        ]), false);
        $linked = self::linkedDocuments($rows, $documents);
        foreach ($rows as $row) {
            $validUntil = $validity[$row['items_id'] . ':' . $row['documents_id']] ?? null;
            $expired = EvidenceValidity::status($validUntil, $today) === EvidenceValidity::STATUS_EXPIRED;
            if (!self::registerDocument($row, $expired, $documents, $linked)) {
                continue;
            }
            $rhythm = $rhythms[$evidenceIds[$row['items_id'] . ':' . $row['documents_id']] ?? 0] ?? null;
            $recurrence = $rhythm !== null
                ? EvidenceRecurrence::describe($rhythm, $row['date_mod'] ?? null, $today)
                : null;
            $result[(int) $row['items_id']][] = array_merge(self::link($row, $expired, $validUntil), [
                'stale'    => $recurrence !== null && $recurrence['status'] === RecurrenceRules::STATUS_STALE,
                'next_due' => $recurrence['next_due'] ?? null,
            ]);
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function documentColumns(): array
    {
        return [
            'glpi_documents.id AS documents_id',
            'glpi_documents.name',
            'glpi_documents.filename',
            'glpi_documents.filepath',
            'glpi_documents.date_creation',
            'glpi_documents.date_mod',
        ];
    }

    /**
     * Issue 2042 : documents de ces lignes qui restent à contrôler, lus ensemble.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $documents documents déjà retenus
     */
    private static function linkedDocuments(array $rows, array $documents): LinkedItems
    {
        return (new LinkedItems())->load(
            Document::class,
            array_diff(array_map('intval', array_column($rows, 'documents_id')), array_keys($documents))
        );
    }

    /**
     * Retient le document s'il est lisible (droits GLPI, documents restreints compris). Renvoie
     * faux pour un document que la personne ne peut pas lire : il n'apparaît nulle part.
     *
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $documents
     */
    private static function registerDocument(
        array $row,
        bool $expired,
        array &$documents,
        LinkedItems $linked
    ): bool {
        $id = (int) $row['documents_id'];
        if (!isset($documents[$id])) {
            if (!$linked->can(Document::class, $id)) {
                return false;
            }
            $filepath = (string) ($row['filepath'] ?? '');
            $path = $filepath !== '' ? GLPI_DOC_DIR . '/' . $filepath : '';
            $exists = $path !== '' && is_file($path);
            $documents[$id] = [
                'id'          => $id,
                'name'        => (string) $row['name'],
                'filename'    => (string) ($row['filename'] ?? ''),
                'path'        => $exists ? $path : '',
                'size'        => $exists ? (int) filesize($path) : 0,
                'entry'       => Rules::entryName($id, (string) ($row['filename'] ?? '') ?: (string) $row['name']),
                'all_expired' => true,
                'state'       => '',
                'sha256'      => '',
            ];
        }
        if (!$expired) {
            $documents[$id]['all_expired'] = false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function link(array $row, bool $expired, ?string $validUntil = null): array
    {
        return [
            'documents_id' => (int) $row['documents_id'],
            'name'         => (string) $row['name'],
            'date'         => (string) ($row['date_mod'] ?? $row['date_creation'] ?? ''),
            'valid_until'  => $validUntil,
            'expired'      => $expired,
            'stale'        => false,
            'next_due'     => null,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $byCode
     * @return list<array<string, mixed>>
     */
    private static function sortRows(array $byCode): array
    {
        $rows = [];
        foreach (Rules::sortCodes(array_map('strval', array_keys($byCode))) as $code) {
            $rows[] = $byCode[$code];
        }

        return $rows;
    }

    /**
     * Libellés et classes des badges par état.
     *
     * @return array<string, array{label: string, tone: string, icon: string}>
     */
    public static function getStates(): array
    {
        return [
            Rules::STATE_INCLUDED  => [
                'label' => __('Included', 'grcmanager'), 'tone' => 'success', 'icon' => 'ti-circle-check',
            ],
            Rules::STATE_EXPIRED   => [
                'label' => __('Expired, not included', 'grcmanager'), 'tone' => 'danger', 'icon' => 'ti-clock-x',
            ],
            Rules::STATE_NO_FILE   => [
                'label' => __('No file', 'grcmanager'), 'tone' => 'secondary', 'icon' => 'ti-file-off',
            ],
            Rules::STATE_TOO_LARGE => [
                'label' => __('Size limit reached, not included', 'grcmanager'),
                'tone'  => 'warning',
                'icon'  => 'ti-file-alert',
            ],
        ];
    }

    // ------------------------------------------------------------------ Génération.

    /**
     * Génère l'archive du périmètre et l'archive comme document restreint. Renvoie l'identifiant du
     * dossier, ou un message d'erreur et son code (EvidencePackScheduleRules::ERROR_*).
     *
     * @param int $runId passage de la génération planifiée (#2013), 0 pour une génération à la main
     * @return array{id: int, error: string, code: string}
     */
    public static function generate(int $entityId, int $runId = 0): array
    {
        if (!self::isPerimeterAllowed($entityId)) {
            return self::failure(
                __('This perimeter is not among your active entities.', 'grcmanager'),
                ScheduleRules::ERROR_RIGHTS
            );
        }
        if (!class_exists(\ZipArchive::class)) {
            return self::failure(
                __('The PHP zip extension is missing on the server.', 'grcmanager'),
                ScheduleRules::ERROR_ZIP
            );
        }
        if (function_exists('set_time_limit')) {
            set_time_limit(600);
        }
        $now = date('Y-m-d H:i:s');
        $fileName = Rules::fileName($entityId, $now);
        try {
            return self::archive($entityId, $runId, $now, $fileName);
        } finally {
            // Document::add() copie l'archive ; après un échec, rien ne reste non plus.
            self::removeTemporary(GLPI_TMP_DIR . '/' . $fileName);
        }
    }

    /**
     * Empreintes, index, puis archive écrite en une fois et enregistrée comme document.
     *
     * @return array{id: int, error: string, code: string}
     */
    private static function archive(int $entityId, int $runId, string $now, string $fileName): array
    {
        global $DB;

        $data = self::collect($entityId);
        $path = GLPI_TMP_DIR . '/' . $fileName;
        $files = [];
        $hashes = [];
        foreach ($data['documents'] as $id => $document) {
            if ($document['state'] !== Rules::STATE_INCLUDED) {
                continue;
            }
            $hash = hash_file('sha256', $document['path']);
            if ($hash === false) {
                $data['documents'][$id]['state'] = Rules::STATE_NO_FILE;
                continue;
            }
            $data['documents'][$id]['sha256'] = $hash;
            $hashes[$document['entry']] = $hash;
            $files[$document['entry']] = $document['path'];
        }
        $index = PdfRenderer::renderPartsToPdf(self::renderIndex($entityId, $data, $now, $runId > 0));
        $hashes = ['index.pdf' => hash('sha256', $index)] + $hashes;
        $texts = ['index.pdf' => $index, 'SHA256SUMS.txt' => Rules::checksums($hashes)];
        if (!self::writeZip($path, $files, $texts)) {
            return self::failure(
                __('The archive could not be created.', 'grcmanager'),
                ScheduleRules::ERROR_ARCHIVE
            );
        }
        $sha256 = (string) hash_file('sha256', $path);
        $size = (int) filesize($path);
        $included = array_keys(array_filter(
            $data['documents'],
            static fn (array $d): bool => $d['state'] === Rules::STATE_INCLUDED
        ));

        // Ligne d'abord : le document est réservé (RestrictedDocument) dès sa création.
        $DB->insert(self::TABLE, [
            'entities_id'    => $entityId,
            'documents_id'   => 0,
            'sha256'         => $sha256,
            'size'           => $size,
            'files_count'    => count($included),
            'expired_count'  => (int) $data['summary'][Rules::STATE_EXPIRED],
            'skipped_count'  => (int) $data['summary'][Rules::STATE_TOO_LARGE],
            // Issue #2005 : l'index nomme aussi les pièces non incluses et des fiches ; le dossier ne
            // se lit que par qui peut lire tout ce qu'il cite.
            'documents'      => (string) json_encode(array_keys($data['documents'])),
            'items'          => (string) json_encode(self::citedItems($data['groups'])),
            'users_id'       => (int) Session::getLoginUserID(),
            'date_creation'  => $now,
            EvidencePackScheduleTables::RUN_FK => $runId,
        ]);
        $packId = (int) $DB->insertId();

        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(
                __('Evidence pack - %1$s (%2$s)', 'grcmanager'),
                EntityPerimeter::entityName($entityId),
                Html::convDateTime($now)
            ),
            'entities_id'   => $entityId,
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if (!self::isStored($documentsId, $size)) {
            if ($documentsId > 0) {
                (new Document())->delete(['id' => $documentsId], true);
            }
            $DB->delete(self::TABLE, ['id' => $packId]);

            return self::failure(
                __('The archive could not be stored as a document.', 'grcmanager'),
                ScheduleRules::ERROR_STORAGE
            );
        }
        RestrictedDocument::registerFor($documentsId, self::class, $packId);
        $DB->update(self::TABLE, ['documents_id' => $documentsId], ['id' => $packId]);
        AuditLog::record('export', self::class, $packId, 0, 'success', [
            'entities_id' => $entityId,
            'files'       => count($included),
        ] + ($runId > 0 ? ['scheduled' => true] : []));

        return ['id' => $packId, 'error' => '', 'code' => ''];
    }

    /** @return array{id: int, error: string, code: string} */
    private static function failure(string $error, string $code): array
    {
        return ['id' => 0, 'error' => $error, 'code' => $code];
    }

    /**
     * Écrit l'archive en une seule fois. ZipArchive n'ouvre chaque fichier qu'à la fermeture, l'un après
     * l'autre : le nombre de pièces n'est pas limité par celui des fichiers ouverts, alors que fermer et
     * rouvrir l'archive la recopierait en entier à chaque fois (issue #2030).
     *
     * @param array<string, string> $files nom dans l'archive => chemin du document GLPI
     * @param array<string, string> $texts nom dans l'archive => contenu
     */
    private static function writeZip(string $path, array $files, array $texts): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $complete = true;
        foreach ($files as $entry => $file) {
            $complete = $complete && $zip->addFile($file, $entry);
            if (Rules::isCompressed($entry)) {
                $zip->setCompressionName($entry, \ZipArchive::CM_STORE);
            }
        }
        foreach ($texts as $entry => $content) {
            $complete = $complete && $zip->addFromString($entry, $content);
        }
        if (!$complete) {
            $zip->unchangeAll();
        }

        return $zip->close() && $complete;
    }

    /**
     * GLPI crée le document même s'il n'a pas pu ranger son fichier (type ZIP refusé, disque plein) : le
     * dossier ne compte que si l'archive entière est enregistrée.
     */
    private static function isStored(int $documentsId, int $size): bool
    {
        $document = new Document();
        if ($documentsId <= 0 || !$document->getFromDB($documentsId)) {
            return false;
        }
        $filepath = (string) ($document->fields['filepath'] ?? '');

        return $filepath !== '' && is_file(GLPI_DOC_DIR . '/' . $filepath)
            && filesize(GLPI_DOC_DIR . '/' . $filepath) === $size;
    }

    /** Archive temporaire construite par generate() dans GLPI_TMP_DIR, jamais un chemin reçu. */
    private static function removeTemporary(string $path): void
    {
        if (is_file($path)) {
            unlink($path); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }
    }

    /**
     * Fiches nommées dans l'index : [classe, identifiant].
     *
     * @param list<array<string, mixed>> $groups
     * @return list<array{0: string, 1: int}>
     */
    private static function citedItems(array $groups): array
    {
        $items = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                if (isset($row['itemtype'], $row['items_id'])) {
                    $items[] = [(string) $row['itemtype'], (int) $row['items_id']];
                }
            }
        }

        return $items;
    }

    /**
     * Index, en parties successives d'un même PDF (PdfRenderer::renderPartsToPdf()).
     *
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function renderIndex(int $entityId, array $data, string $now, bool $scheduled = false): array
    {
        $documents = $data['documents'];
        foreach ($data['groups'] as $g => $group) {
            foreach ($group['rows'] as $r => $row) {
                foreach ($row['links'] as $l => $link) {
                    $doc = $documents[$link['documents_id']];
                    $state = $link['expired'] ? Rules::STATE_EXPIRED : $doc['state'];
                    $data['groups'][$g]['rows'][$r]['links'][$l]['state'] = $state;
                    $data['groups'][$g]['rows'][$r]['links'][$l]['sha256'] = $state === Rules::STATE_INCLUDED
                        ? $doc['sha256'] : '';
                    $data['groups'][$g]['rows'][$r]['links'][$l]['date'] = $link['date'] !== ''
                        ? Html::convDateTime($link['date']) : '';
                    $data['groups'][$g]['rows'][$r]['links'][$l]['valid_until'] = $link['valid_until'] !== null
                        ? Html::convDate($link['valid_until']) : '';
                    $data['groups'][$g]['rows'][$r]['links'][$l]['next_due'] = ($link['next_due'] ?? null) !== null
                        ? Html::convDate($link['next_due']) : '';
                }
            }
        }
        $summary = Rules::summary(array_map(
            static fn (array $d): array => ['state' => $d['state'], 'size' => $d['size']],
            array_values($documents)
        ));

        $context = [
            'report_title'       => self::getTypeName(1),
            'generated_at_label' => sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime($now)),
            'perimeter'          => EntityPerimeter::entityName($entityId),
            'author'             => getUserName((int) Session::getLoginUserID()),
            'scheduled'          => $scheduled,
            'summary'            => $summary,
            'size_mb'            => round($summary['bytes'] / 1048576, 1),
            'max_mb'             => $data['max_mb'],
            'states'             => self::getStates(),
        ];
        $parts = [];
        foreach (Rules::indexParts($data['groups'], self::INDEX_PART_LINES) as $groups) {
            $parts[] = TemplateRenderer::getInstance()->render(
                '@grcmanager/pdf/evidence_pack_index.html.twig',
                $context + ['groups' => $groups, 'first_part' => $parts === []]
            );
        }

        return $parts;
    }

    // ------------------------------------------------------------------ Lecture des dossiers.

    /**
     * Le dossier se lit par son auteur, ou par qui peut lire chacune des pièces et des fiches qu'il cite,
     * avec le droit du plugin dans l'entité du périmètre (RestrictedDocument::canReadSource()).
     *
     * @param LinkedItems|null $linked pièces et fiches déjà contrôlées, le temps d'une liste : des dossiers
     *     successifs citent presque les mêmes
     */
    public static function canRead(int $packId, ?LinkedItems $linked = null): bool
    {
        global $DB;

        if (!self::canView()) {
            return false;
        }
        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $packId]])->current();
        if ($row === null || !Session::haveAccessToEntity((int) $row['entities_id'])) {
            return false;
        }
        if ((int) $row['users_id'] > 0 && (int) $row['users_id'] === (int) Session::getLoginUserID()) {
            return true;
        }
        $linked ??= new LinkedItems();
        $ids = json_decode((string) ($row['documents'] ?? '[]'), true);
        $ids = is_array($ids) ? $ids : [];
        $linked->load(Document::class, $ids);
        foreach ($ids as $documentsId) {
            if (!$linked->can(Document::class, (int) $documentsId)) {
                return false;
            }
        }
        $items = json_decode((string) ($row['items'] ?? '[]'), true);
        $byType = [Policy::class => [], SupplierRisk::class => []];
        foreach (is_array($items) ? $items : [] as $item) {
            $itemtype = $item[0] ?? '';
            if (!isset($byType[$itemtype])) {
                return false;
            }
            $byType[$itemtype][] = (int) ($item[1] ?? 0);
        }
        foreach ($byType as $itemtype => $itemIds) {
            $linked->load($itemtype, $itemIds);
            foreach ($itemIds as $itemId) {
                if (!$linked->can($itemtype, $itemId)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Issue #2005 : liens de l'espace auditeur vers le dossier de preuves de l'entité de l'audit : la page,
     * et le dernier dossier que la personne peut télécharger. Vide sans le droit de consulter les
     * dossiers : l'accès à l'espace auditeur n'en donne aucun.
     *
     * @return array{page: string, download: string, date: string}|array{}
     */
    public static function auditorLinks(int $entityId): array
    {
        if (!self::canView() || !self::isPerimeterAllowed($entityId)) {
            return [];
        }
        $links = ['page' => self::getSearchURL() . '?entities_id=' . $entityId, 'download' => '', 'date' => ''];
        foreach (self::history(50, $entityId) as $pack) {
            if ($pack['url'] !== '') {
                $links['download'] = $pack['url'];
                $links['date'] = (string) Html::convDateTime($pack['date']);
                break;
            }
        }

        return $links;
    }

    /**
     * Dossiers des entités de la session (ou d'une seule), le plus récent d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $limit = 50, ?int $entityId = null): array
    {
        global $DB, $CFG_GLPI;

        $entities = $entityId !== null
            ? [$entityId]
            : array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        $rows = [];
        $linked = new LinkedItems();
        foreach (
            $DB->request([
                'FROM'  => self::TABLE,
                'WHERE' => ['entities_id' => $entities],
                'ORDER' => 'id DESC',
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $documentsId = (int) $row['documents_id'];
            $document = new Document();
            $exists = $documentsId > 0 && $document->getFromDB($documentsId);
            $readable = $exists && self::canRead((int) $row['id'], $linked);
            $rows[] = [
                'id'        => (int) $row['id'],
                'date'      => (string) $row['date_creation'],
                'perimeter' => EntityPerimeter::entityName((int) $row['entities_id']),
                'author'    => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'sha256'    => (string) $row['sha256'],
                'size_mb'   => round((int) $row['size'] / 1048576, 1),
                'files'     => (int) $row['files_count'],
                'expired'   => (int) $row['expired_count'],
                'skipped'   => (int) $row['skipped_count'],
                'exists'    => $exists,
                'scheduled' => (int) $row[EvidencePackScheduleTables::RUN_FK] > 0,
                'url'       => $readable
                    ? $CFG_GLPI['root_doc'] . '/front/document.send.php?docid=' . $documentsId
                    : '',
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Page.

    public static function showPage(int $entityId): void
    {
        $options = self::perimeterOptions();
        if (!isset($options[$entityId])) {
            $entityId = (int) Session::getActiveEntity();
        }
        $data = self::collect($entityId);
        $expired = [];
        $stale = [];
        $missing = 0;
        foreach ($data['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ($group['key'] === 'controls' && $row['applicable'] && $row['links'] === []) {
                    $missing++;
                }
                foreach ($row['links'] as $link) {
                    if ($link['state'] === Rules::STATE_EXPIRED) {
                        $expired[] = ['code' => $row['code'], 'name' => $link['name'],
                            'valid_until' => $link['valid_until']];
                    } elseif ($link['stale']) {
                        $stale[] = ['code' => $row['code'], 'name' => $link['name'], 'next_due' => $link['next_due']];
                    }
                }
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/evidence_pack.html.twig', [
            'action'       => self::getSearchURL(),
            'options'      => $options,
            'entity_id'    => $entityId,
            'summary'      => $data['summary'],
            'size_mb'      => round($data['summary']['bytes'] / 1048576, 1),
            'max_mb'       => $data['max_mb'],
            'min_mb'       => Rules::MIN_MAX_MB,
            'limit_mb'     => Rules::MAX_MAX_MB,
            'groups'       => array_map(static fn (array $g): array => [
                'title' => $g['title'],
                'rows'  => count($g['rows']),
                'attached' => $g['attached'] ?? false,
                'with'  => count(array_filter($g['rows'], static fn (array $r): bool => $r['links'] !== [])),
            ], $data['groups']),
            'missing'      => $missing,
            'expired'      => $expired,
            'stale'        => $stale,
            'states'       => self::getStates(),
            'can_generate' => self::canGenerate(),
            'settings_link' => \GlpiPlugin\Grcmanager\Config\SettingsLink::data(
                \GlpiPlugin\Grcmanager\Config\Block\EvidencePackBlock::ANCHOR
            ),
            'packs'        => self::history(),
            // Issues #2013 et #2021 : générations planifiées des périmètres accessibles.
            'schedules'    => EvidencePackRun::statuses(),
            'schedule_link' => \GlpiPlugin\Grcmanager\Config\SettingsLink::data(
                \GlpiPlugin\Grcmanager\Config\Block\EvidencePackScheduleBlock::ANCHOR
            ),
        ]);
    }
}
