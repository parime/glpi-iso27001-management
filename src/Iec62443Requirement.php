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
use GlpiPlugin\Grcmanager\Compat\Base\Iec62443RequirementBase;
use GlpiPlugin\Grcmanager\Install\Iec62443Tables;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443Rules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1871 : registre IEC 62443 (systèmes industriels), une fiche par exigence pour chaque entité
 * GLPI réglée : programme de l'exploitant (62443-2-1), exigences système (62443-3-3) jusqu'au niveau de
 * sécurité visé, ou les deux.
 *
 * - Suivi propre : applicabilité justifiée, état, responsable, échéance, notes et documents.
 * - Niveau atteint calculé pour chaque exigence fondamentale (Iec62443Rules::reachedLevel()).
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités (récursives) ; droits
 *   d'entité standards du cœur (check()).
 * - Catalogue fixe : ni création ni suppression depuis l'interface ; changer de périmètre ne perd rien.
 */
class Iec62443Requirement extends Iec62443RequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = Iec62443Tables::ENTITIES;

    private const PAGE = '/plugins/grcmanager/front/iec62443requirement';

    public static function getTable($classname = null)
    {
        return Iec62443Tables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('IEC 62443 requirement', 'IEC 62443 requirements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-building-factory-2';
    }

    private static function pageUrl(string $suffix, bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::PAGE . $suffix;
    }

    public static function getSearchURL($full = true)
    {
        return self::pageUrl('.php', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::pageUrl('.form.php', (bool) $full);
    }

    public static function exportUrl(): string
    {
        return self::pageUrl('.export.php');
    }

    /** Sous-page de « Réglementations » (Iec62443Feature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::isFrameworkEnabled() || !self::canView()) {
            return false;
        }

        return ['title' => 'IEC 62443', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::IEC62443);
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
    public static function partLabels(): array
    {
        return [
            Catalog::PART_PROGRAM => __('Security programme of the site (62443-2-1)', 'grcmanager'),
            Catalog::PART_SYSTEM  => __('Requirements for the systems (62443-3-3)', 'grcmanager'),
        ];
    }

    /**
     * Niveaux de sécurité, avec nos mots.
     *
     * @return array<int, string>
     */
    public static function levelLabels(): array
    {
        return [
            1 => __('SL 1: mistakes and accidents', 'grcmanager'),
            2 => __('SL 2: attackers with simple means', 'grcmanager'),
            3 => __('SL 3: skilled attackers who know industrial systems', 'grcmanager'),
            4 => __('SL 4: skilled attackers with very large resources', 'grcmanager'),
        ];
    }

    /** Périmètre en clair : volets suivis et niveau visé. */
    public static function scopeLabel(string $scope): string
    {
        $labels = Rules::hasProgram($scope) ? [self::partLabels()[Catalog::PART_PROGRAM]] : [];
        $target = self::levelLabels()[Rules::targetOf($scope)] ?? '';
        if ($target !== '') {
            $labels[] = self::partLabels()[Catalog::PART_SYSTEM] . ', ' . $target;
        }

        return implode(' + ', $labels);
    }

    // ------------------------------------------------------------------
    // Registre et saisie : NationalRegisterTrait, NationalCodeRegisterTrait
    // ------------------------------------------------------------------

    /** Libellé de la colonne du code, dans la recherche. */
    protected static function codeSearchLabel(): string
    {
        return __('Requirement', 'grcmanager');
    }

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
        return __('A justification is required whenever a requirement is not fully applicable.', 'grcmanager');
    }

    /**
     * États choisis dans le tableau du registre. Chaque fiche est contrôlée (droit de modifier et
     * entité). Une ligne non touchée (état choisi égal à l'état affiché) n'écrase pas la saisie faite
     * entre-temps par une autre personne.
     *
     * @param array<mixed> $statuses id de la fiche => état choisi
     * @param array<mixed> $shown id de la fiche => état affiché avant la saisie
     * @return int nombre de fiches modifiées
     */
    public static function saveStatuses(array $statuses, array $shown = []): int
    {
        $touched = array_filter(
            $statuses,
            static fn (mixed $status, int|string $id): bool => in_array($status, AcnRules::STATUSES, true)
                && $status !== ($shown[$id] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        $updated = 0;
        foreach ($touched as $id => $status) {
            $item = new self();
            if ($item->can((int) $id, UPDATE) && $item->fields['implementation_status'] !== $status) {
                $updated += (int) $item->update(['id' => (int) $id, 'implementation_status' => $status]);
            }
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Synthèse, cartes et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse par volet, puis par élément de programme ou exigence fondamentale, avec les lignes et,
     * pour la 3-3, le niveau atteint.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $scope = self::categoryOf($entityId);
        $rows = self::registerRows($entityId);
        $documents = self::documentCounts();
        $tree = [];
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $tree[Catalog::partOf($code)][Catalog::groupOf($code)][] = $row;
        }
        $parts = [];
        foreach ($tree as $part => $groups) {
            $target = $part === Catalog::PART_SYSTEM ? Rules::targetOf($scope) : 0;
            $details = [];
            foreach ($groups as $group => $groupRows) {
                $details[] = [
                    'key'     => $group,
                    'name'    => Catalog::groupTitle($group),
                    'summary' => Rules::summary($groupRows, $today),
                    'reached' => $target > 0 ? Rules::reachedLevel($groupRows, $target) : null,
                    'lines'   => self::lines($groupRows, $documents),
                ];
            }
            $parts[] = [
                'key'     => $part,
                'name'    => self::partLabels()[$part],
                'target'  => $target,
                'summary' => Rules::summary(array_merge(...array_values($groups)), $today),
                'groups'  => $details,
            ];
        }

        return [
            'entity'      => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'scope_label' => self::scopeLabel($scope),
            'parts'       => $parts,
            'can_edit'    => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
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

        $rows = $DB->request([
            'SELECT' => ['items_id'],
            'FROM'   => Document_Item::getTable(),
            'WHERE'  => ['itemtype' => self::class],
        ]);

        return array_count_values(array_map('intval', array_column(iterator_to_array($rows, false), 'items_id')));
    }

    /**
     * Lignes affichées de fiches du registre.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, int> $documents voir documentCounts()
     * @return list<array<string, mixed>>
     */
    private static function lines(array $rows, array $documents = []): array
    {
        $today = date('Y-m-d');
        $applicabilities = Control::getApplicabilities();
        $statuses = Control::getImplementationStatuses();
        $lines = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $code = (string) $row['code'];
            $line = [
                'id'            => $id,
                'code'          => $code,
                'title'         => Catalog::title($code),
                'level'         => Catalog::levelOf($code),
                'confirm'       => Catalog::isLevelToConfirm($code),
                'url'           => self::getFormURLWithID($id),
                'applicability' => AcnRules::normalizeApplicability($row['applicability']),
                'applicable'    => AcnRules::isApplicable($row),
                'status'        => AcnRules::normalizeStatus($row['implementation_status']),
                'overdue'       => AcnRules::isOverdue($row, $today),
                'justification' => (string) $row['justification'],
                'comment'       => (string) $row['comment'],
                'due_date'      => (string) $row['due_date'],
                'owner'         => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'documents'     => $documents[$id] ?? 0,
            ];
            $lines[] = $line + [
                'applicability_label' => $applicabilities[$line['applicability']],
                'status_label'        => $statuses[$line['status']],
            ];
        }

        return $lines;
    }

    /**
     * Fiches du registre de l'entité active (ou du premier accessible) ; null sans droit, sans registre
     * ou référentiel désactivé.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function currentRows(): ?array
    {
        $entityId = self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;

        return $entityId === null ? null : self::registerRows($entityId);
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $rows = self::currentRows();

        return [
            'number' => (int) round(Rules::summary($rows ?? [], date('Y-m-d'))['rate'] ?? 0),
            'label'  => $params['label'] ?? '',
            'icon'   => self::getIcon(),
        ] + ($rows === null ? [] : ['url' => self::getSearchURL()]);
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : exigences suivies qui lui sont reliées et leur
     * état. Null s'il n'y en a pas.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $rows = array_values(array_filter(
            self::currentRows() ?? [],
            static fn (array $row): bool => in_array($annexACode, Catalog::annexAFor((string) $row['code']), true)
        ));

        return $rows === [] ? null : ['lines' => self::lines($rows), 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : les exigences suivies, avec leur état de preuve. Null
     * sans droit, sans registre ou référentiel désactivé.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $rows = self::currentRows();
        if ($rows === null) {
            return null;
        }

        return array_map(static fn (array $line): array => $line + [
            'implementation_status' => $line['status'],
            'evidence'              => $evidenceOf($line['id']),
        ], self::lines($rows));
    }

    /**
     * Carte de la page Référentiels : exigences par thème et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $groups = [];
        foreach (Catalog::codes() as $code) {
            $group = Catalog::groupOf($code);
            $groups[$group] ??= [
                'key'          => $group,
                'name'         => Catalog::groupTitle($group),
                'part'         => self::partLabels()[Catalog::partOf($code)],
                'requirements' => [],
            ];
            $groups[$group]['requirements'][] = [
                'code'    => $code,
                'title'   => Catalog::title($code),
                'level'   => Catalog::levelOf($code),
                'confirm' => Catalog::isLevelToConfirm($code),
                'annex_a' => Catalog::annexAFor($code),
            ];
        }

        return [
            'groups'       => array_values($groups),
            'register_url' => self::getSearchURL(),
            'has_register' => self::availableRegisters() !== [],
        ] + self::context();
    }

    /**
     * Variables communes aux écrans : sources officielles et accès au réglage.
     *
     * @return array{source_program: string, source_system: string, config_url: string, can_configure: bool}
     */
    public static function context(): array
    {
        return [
            'source_program' => Catalog::SOURCE_PROGRAM,
            'source_system'  => Catalog::SOURCE_SYSTEM,
            'config_url'     => Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR),
            'can_configure'  => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
        ];
    }

    /** Niveau de sécurité affiché dans les exports ; vide pour le programme (2-1). */
    private static function levelText(int $level, bool $confirm): string
    {
        return match (true) {
            $level === 0 => '',
            $confirm     => __('To be confirmed', 'grcmanager'),
            default      => 'SL ' . $level,
        };
    }

    /**
     * Lignes de l'export CSV, en-tête compris : déclaration d'applicabilité et état de chaque exigence.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Requirement', 'grcmanager'), __('Theme', 'grcmanager'), __('Title', 'grcmanager'),
            __('From level', 'grcmanager'), __('Applicability', 'grcmanager'), __('Justification', 'grcmanager'),
            __('Implementation status', 'grcmanager'), __('Owner', 'grcmanager'), __('Due date', 'grcmanager'),
            __('Notes', 'grcmanager'), __('Documents', 'grcmanager'), 'ISO 27001',
        ]];
        foreach (self::lines(self::registerRows($entityId), self::documentCounts()) as $line) {
            $group = Catalog::groupOf($line['code']);
            $lines[] = [
                $line['code'], $group . '. ' . Catalog::groupTitle($group), $line['title'],
                self::levelText($line['level'], $line['confirm']), $line['applicability_label'], $line['justification'],
                $line['status_label'], $line['owner'], $line['due_date'],
                $line['comment'], (string) $line['documents'], implode(', ', Catalog::annexAFor($line['code'])),
            ];
        }

        return $lines;
    }

    /** Déclaration d'applicabilité en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        $context = self::dashboard($entityId) + self::context();
        $context['perimeter'] = $context['entity'];
        $context['report_title'] = __('IEC 62443 statement of applicability', 'grcmanager');
        $context['generated_at_label'] = sprintf(
            __('Generated on %s', 'grcmanager'),
            \Html::convDateTime(date('Y-m-d H:i:s'))
        );

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/iec62443_report.html.twig', $context);
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $own = [
            1 => ['code', self::codeSearchLabel(), 'itemlink'],
            2 => ['id', __('ID'), 'number'],
            5 => ['due_date', __('Due date', 'grcmanager'), 'date'],
            6 => ['comment', __('Notes', 'grcmanager'), 'text'],
            7 => ['date_mod', __('Last update', 'grcmanager'), 'datetime'],
        ];
        $options = [['id' => 'common', 'name' => self::getTypeName(1)]];
        foreach ($own as $id => [$field, $name, $datatype]) {
            $options[] = [
                'id' => $id, 'table' => self::getTable(), 'field' => $field, 'name' => $name,
                'datatype' => $datatype, 'massiveaction' => in_array($field, ['due_date', 'comment'], true),
            ];
        }
        $options[] = [
            'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
        ];
        $options[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
            'datatype' => 'dropdown', 'massiveaction' => false,
        ];

        return $options;
    }

    /**
     * Mesures de l'Annexe A liées, dans la SoA suivie par l'entité ; aucune si ISO 27001 est inactif.
     *
     * @return list<array{code: string, title: string, url: string}>
     */
    private static function relatedControls(string $code, int $entityId): array
    {
        if (!FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) || !Control::canView()) {
            return [];
        }
        $ids = EntityPerimeter::controlIdsByCode($entityId);

        return array_map(static fn (string $control): array => [
            'code'  => $control,
            'title' => Control::getControlTitle($control),
            'url'   => isset($ids[$control]) ? Control::getFormURLWithID($ids[$control]) : '',
        ], Catalog::annexAFor($code));
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $group = Catalog::groupOf($code);

        TemplateRenderer::getInstance()->display('@grcmanager/iec62443_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::title($code),
            'level'           => Catalog::levelOf($code),
            'confirm'         => Catalog::isLevelToConfirm($code),
            'group'           => $group . '. ' . Catalog::groupTitle($group),
            'part_label'      => self::partLabels()[Catalog::partOf($code)],
            'in_scope'        => Rules::inScope($code, self::categoryOf($entityId)),
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => self::relatedControls($code, $entityId),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::context());

        return true;
    }
}
