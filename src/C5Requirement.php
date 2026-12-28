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

use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\C5RequirementBase;
use GlpiPlugin\Grcmanager\Install\C5Tables;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\C5\C5CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\C5\C5Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1872 : registre BSI C5:2026, une fiche par critère pour chaque entité GLPI réglée comme
 * prestataire cloud (critères de base, avec ou sans les complémentaires) ou comme client, sur le
 * modèle du registre NIS2 Portugal (Dl125Requirement, #1255).
 *
 * - Suivi propre : applicabilité justifiée, état, responsable, échéance, notes et documents.
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités (récursives) ; droits
 *   d'entité standards du cœur (check()).
 * - Catalogue fixe : ni création ni suppression depuis l'interface ; changer de rôle ne perd rien.
 */
class C5Requirement extends C5RequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = C5Tables::ENTITIES;

    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-c5';

    public static function getTable($classname = null)
    {
        return C5Tables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('BSI C5 criterion', 'BSI C5 criteria', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-cloud-check';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/c5requirement.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/c5requirement.form.php';
    }

    /** Sous-page de « Réglementations » (C5Feature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return ['title' => 'BSI C5', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::BSI_C5);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canView();
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canUpdate();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function roleLabels(): array
    {
        return [
            Catalog::ROLE_PROVIDER      => __('Cloud provider: basic criteria', 'grcmanager'),
            Catalog::ROLE_PROVIDER_PLUS => __('Cloud provider: basic and additional criteria', 'grcmanager'),
            Catalog::ROLE_CUSTOMER      => __('Customer of a cloud service', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function partLabels(): array
    {
        return [
            Catalog::PART_BASIC      => __('Basic criterion', 'grcmanager'),
            Catalog::PART_ADDITIONAL => __('Additional criterion', 'grcmanager'),
            Catalog::PART_CUSTOMER   => __('Customer side', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Registre et saisie : NationalRegisterTrait, NationalCodeRegisterTrait
    // ------------------------------------------------------------------

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return Rules::missingCodes($existing);
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('A justification is required whenever a criterion is not fully applicable.', 'grcmanager');
    }

    /**
     * États choisis dans le tableau du registre. Chaque fiche est contrôlée (droit de modifier et
     * entité) ; les états inconnus ou inchangés sont ignorés.
     *
     * @param array<mixed> $statuses id de la fiche => état
     * @param array<mixed> $before id de la fiche => état affiché : une ligne non touchée n'écrase pas la
     *                             saisie faite entre-temps par une autre personne
     * @return int nombre de fiches modifiées
     */
    public static function saveStatuses(array $statuses, array $before = []): int
    {
        $updated = 0;
        foreach ($statuses as $id => $status) {
            $item = new self();
            if (
                !in_array($status, AcnRules::STATUSES, true)
                || ($before[$id] ?? null) === $status
                || !$item->can((int) $id, UPDATE)
                || $item->fields['implementation_status'] === $status
            ) {
                continue;
            }
            $updated += $item->update(['id' => (int) $id, 'implementation_status' => $status]) ? 1 : 0;
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Synthèse, cartes et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse générale, par type de critère et par domaine, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = self::registerRows($entityId);
        $documents = self::documentCounts();
        $byDomain = [];
        $byPart = [];
        foreach ($rows as $row) {
            $byDomain[Catalog::domainOf((string) $row['code'])][] = $row;
            $byPart[Catalog::partOf((string) $row['code'])][] = $row;
        }
        $parts = [];
        foreach (array_intersect_key(self::partLabels(), $byPart) as $part => $label) {
            $parts[] = ['key' => $part, 'name' => $label, 'summary' => Rules::summary($byPart[$part], $today)];
        }
        $domains = [];
        foreach ($byDomain as $domain => $domainRows) {
            $domains[] = [
                'key'     => $domain,
                'name'    => Catalog::domainTitle($domain),
                'summary' => Rules::summary($domainRows, $today),
                'lines'   => array_map(
                    static fn (array $row): array => self::lineFor($row, $today, $documents),
                    $domainRows
                ),
            ];
        }
        $role = self::categoryOf($entityId);

        return [
            'entity'     => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'role'       => $role,
            'role_label' => self::roleLabels()[$role] ?? '',
            'summary'    => Rules::summary($rows, $today),
            'parts'      => $parts,
            'domains'    => $domains,
            'can_edit'   => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * Nombre de documents joints à chaque fiche.
     *
     * @return array<int, int>
     */
    private static function documentCounts(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => Document_Item::getTable(),
                'WHERE'  => ['itemtype' => self::class],
            ]) as $row
        ) {
            $counts[(int) $row['items_id']] = ($counts[(int) $row['items_id']] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    private static function lineFor(array $row, string $today, array $documents = []): array
    {
        $code = (string) $row['code'];
        $part = Catalog::partOf($code);
        $usersId = (int) $row['users_id'];
        $applicability = AcnRules::normalizeApplicability($row['applicability']);
        $status = AcnRules::normalizeStatus($row['implementation_status']);

        return [
            'id'                  => (int) $row['id'],
            'url'                 => self::getFormURLWithID((int) $row['id']),
            'code'                => $code,
            'number'              => Catalog::numberOf($code),
            'part'                => $part,
            'part_label'          => self::partLabels()[$part],
            'title'               => Catalog::title($code),
            'applicability'       => $applicability,
            'applicability_label' => Control::getApplicabilities()[$applicability],
            'applicable'          => AcnRules::isApplicable($row),
            'justification'       => (string) ($row['justification'] ?? ''),
            'status'              => $status,
            'status_label'        => Control::getImplementationStatuses()[$status],
            'owner'               => $usersId > 0 ? getUserName($usersId) : '',
            'due_date'            => (string) ($row['due_date'] ?? ''),
            'overdue'             => AcnRules::isOverdue($row, $today),
            'documents'           => $documents[(int) $row['id']] ?? 0,
        ];
    }

    /** Registre de l'entité active (ou premier accessible) ; null sans droit ni registre. */
    private static function currentRegister(): ?int
    {
        return self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active. Refuse
     * d'elle-même toute donnée sans droit ou référentiel désactivé.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $card = ['number' => 0, 'label' => $params['label'] ?? '', 'icon' => self::getIcon()];
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return $card;
        }

        return [
            'number' => (int) round(Rules::summary(self::registerRows($entityId), date('Y-m-d'))['rate'] ?? 0),
            'url'    => self::getSearchURL(),
        ] + $card;
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : critères reliés et leur état. Null sans droit,
     * sans registre ou sans critère relié.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $entityId = self::currentRegister();
        $numbers = $entityId === null ? [] : Catalog::criteriaForControl($annexACode);
        if ($entityId === null || $numbers === []) {
            return null;
        }
        $lines = [];
        foreach (self::registerRows($entityId) as $row) {
            if (in_array(Catalog::numberOf((string) $row['code']), $numbers, true)) {
                $lines[] = self::lineFor($row, date('Y-m-d'));
            }
        }

        return $lines === [] ? null : ['lines' => $lines, 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : les critères du registre accessible, avec leur état de
     * preuve. Null sans droit, sans registre ou référentiel désactivé.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return null;
        }
        $measures = [];
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, date('Y-m-d'));
            $measures[] = [
                'code'                  => $line['code'],
                'id'                    => $line['id'],
                'title'                 => $line['title'],
                'url'                   => $line['url'],
                'status_label'          => $line['status_label'],
                'applicable'            => $line['applicable'],
                'implementation_status' => $line['status'],
                'evidence'              => $evidenceOf($line['id']),
            ];
        }

        return $measures;
    }

    /**
     * Carte de la page Référentiels : critères par domaine et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $domains = [];
        foreach (Catalog::codes() as $code) {
            $domain = Catalog::domainOf($code);
            $domains[$domain] ??= ['key' => $domain, 'name' => Catalog::domainTitle($domain), 'items' => []];
            $domains[$domain]['items'][] = [
                'number'     => Catalog::numberOf($code),
                'part'       => Catalog::partOf($code),
                'part_label' => self::partLabels()[Catalog::partOf($code)],
                'title'      => Catalog::title($code),
                'annex_a'    => Catalog::annexAFor($code),
            ];
        }
        $counts = [];
        foreach (self::roleLabels() as $role => $label) {
            $counts[] = ['label' => $label, 'count' => count(Catalog::codesFor($role))];
        }

        return [
            'domains'       => array_values($domains),
            'counts'        => $counts,
            'register_url'  => self::getSearchURL(),
            'has_register'  => self::availableRegisters() !== [],
            'config_url'    => self::configUrl(),
            'can_configure' => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
        ] + self::sources();
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl(self::CONFIG_ANCHOR);
    }

    /** @return array{version: string, source_url: string, license: string, license_url: string} */
    public static function sources(): array
    {
        return [
            'version'     => Catalog::VERSION,
            'source_url'  => Catalog::SOURCE_URL,
            'license'     => Catalog::LICENSE,
            'license_url' => Catalog::LICENSE_URL,
        ];
    }

    /**
     * Lignes de l'export CSV, en-tête compris : déclaration d'applicabilité et état de chaque critère.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Criterion', 'grcmanager'),
            __('Type', 'grcmanager'),
            __('Sub-criteria', 'grcmanager'),
            __('Theme', 'grcmanager'),
            __('Title', 'grcmanager'),
            __('Applicability', 'grcmanager'),
            __('Justification', 'grcmanager'),
            __('Implementation status', 'grcmanager'),
            __('Owner', 'grcmanager'),
            __('Due date', 'grcmanager'),
            __('Notes', 'grcmanager'),
            __('Documents', 'grcmanager'),
            'ISO 27001',
            'ISO 27017',
            'ISO 27018',
        ]];
        $today = date('Y-m-d');
        $documents = self::documentCounts();
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, $today, $documents);
            $domain = Catalog::domainOf($line['code']);
            $cloud = Catalog::cloudStandardsFor($line['code']);
            $lines[] = [
                $line['number'],
                $line['part_label'],
                implode(', ', Catalog::subcriteria($line['code'])),
                $domain . '. ' . Catalog::domainTitle($domain),
                $line['title'],
                $line['applicability_label'],
                $line['justification'],
                $line['status_label'],
                $line['owner'],
                $line['due_date'],
                (string) ($row['comment'] ?? ''),
                (string) $line['documents'],
                implode(', ', Catalog::annexAFor($line['code'])),
                implode(', ', $cloud['iso27017']),
                implode(', ', $cloud['iso27018']),
            ];
        }

        return $lines;
    }

    /** Déclaration d'applicabilité en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        $dashboard = self::dashboard($entityId);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/c5_report.html.twig', $dashboard + [
            'report_title'       => __('BSI C5:2026 statement of applicability', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                \Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => $dashboard['entity'],
        ] + self::sources());
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'code', 'name' => __('Criterion', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'due_date', 'name' => __('Due date', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'comment', 'name' => __('Notes', 'grcmanager'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update', 'grcmanager'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
            'datatype' => 'dropdown', 'massiveaction' => false,
        ];

        return $tab;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $role = self::categoryOf($entityId);
        $domain = Catalog::domainOf($code);
        $part = Catalog::partOf($code);

        // Mesures de l'Annexe A liées (indicatif), dans la SoA suivie par l'entité.
        $annexA = [];
        if (FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) && Control::canView()) {
            $controlIds = EntityPerimeter::controlIdsByCode($entityId);
            foreach (Catalog::annexAFor($code) as $annexCode) {
                $annexA[] = [
                    'code'  => $annexCode,
                    'title' => Control::getControlTitle($annexCode),
                    'url'   => isset($controlIds[$annexCode])
                        ? Control::getFormURLWithID($controlIds[$annexCode]) : '',
                ];
            }
        }
        // ISO 27017 et 27018, seulement si le référentiel est actif.
        $cloud = [];
        $names = [FrameworkSelection::ISO27017 => 'ISO 27017', FrameworkSelection::ISO27018 => 'ISO 27018'];
        foreach (Catalog::cloudStandardsFor($code) as $key => $references) {
            foreach (FrameworkConfig::isEnabled($key) ? $references : [] as $reference) {
                $cloud[] = $names[$key] . ' ' . $reference;
            }
        }

        TemplateRenderer::getInstance()->display('@grcmanager/c5_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'number'          => Catalog::numberOf($code),
            'title'           => Catalog::title($code),
            'domain'          => $domain . '. ' . Catalog::domainTitle($domain),
            'part'            => $part,
            'part_label'      => self::partLabels()[$part],
            'subcriteria'     => Catalog::subcriteria($code),
            'in_scope'        => Catalog::inScope($code, $role),
            'role_label'      => self::roleLabels()[$role] ?? '',
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => $annexA,
            'cloud'           => $cloud,
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
