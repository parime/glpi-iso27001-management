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
use GlpiPlugin\Grcmanager\Compat\Base\EnsRequirementBase;
use GlpiPlugin\Grcmanager\Install\EnsTables;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Ens\EnsCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Ens\EnsRules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1874 : registre ENS (Espagne, Real Decreto 311/2022), une fiche par mesure de l'Annexe II
 * pour chaque entité GLPI dont les dimensions de sécurité sont évaluées, sur le modèle du registre
 * NIS2 Portugal (Dl125Requirement, #1255).
 *
 * - La catégorisation de l'entité (EnsRules) choisit les mesures exigées et leurs renforts.
 * - Suivi propre : applicabilité justifiée, état, renforts en place, mesure compensatoire (article
 *   28.3), responsable, échéance, notes et documents.
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités (récursives) ; droits
 *   d'entité standards du cœur (check()).
 * - Catalogue fixe : ni création ni suppression depuis l'interface ; changer de catégorisation ne perd
 *   rien.
 */
class EnsRequirement extends EnsRequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait {
        prepareInputForUpdate as private prepareRegisterUpdate;
    }

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = EnsTables::ENTITIES;

    /** Noms officiels des catégories du système (non traduits). */
    private const CATEGORY_NAMES = ['B' => 'BÁSICA', 'M' => 'MEDIA', 'A' => 'ALTA'];

    public static function getTable($classname = null)
    {
        return EnsTables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('ENS measure', 'ENS measures', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-flag';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ensrequirement.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ensrequirement.form.php';
    }

    /** Sous-page de « Réglementations » (EnsFeature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::isFrameworkEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => __('ENS (Spain)', 'grcmanager'),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ENS_ES);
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
    public static function dimensionLabels(): array
    {
        return [
            'C' => __('Confidentiality', 'grcmanager'),
            'I' => __('Integrity', 'grcmanager'),
            'T' => __('Traceability', 'grcmanager'),
            'A' => __('Authenticity', 'grcmanager'),
            'D' => __('Availability', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function levelLabels(): array
    {
        return [
            'B' => __('Low', 'grcmanager'),
            'M' => __('Medium', 'grcmanager'),
            'A' => __('High', 'grcmanager'),
        ];
    }

    /** Nom officiel de la catégorie du système (« MEDIA ») ; '' sans catégorisation. */
    public static function categoryName(string $categorisation): string
    {
        return self::CATEGORY_NAMES[Rules::systemCategory($categorisation)] ?? '';
    }

    /**
     * Catégorisation prête à afficher : catégorie du système et niveau de chaque dimension.
     *
     * @return array{key: string, name: string, dimensions: list<array{key: string, label: string,
     *     level: string, level_label: string}>}
     */
    public static function profile(string $categorisation): array
    {
        $dimensions = [];
        $levels = self::levelLabels();
        foreach (Rules::levelsOf($categorisation) as $dimension => $level) {
            $dimensions[] = [
                'key'         => $dimension,
                'label'       => self::dimensionLabels()[$dimension],
                'level'       => $level,
                'level_label' => $levels[$level] ?? __('Not affected', 'grcmanager'),
            ];
        }

        return [
            'key'        => Rules::systemCategory($categorisation),
            'name'       => self::categoryName($categorisation),
            'dimensions' => $dimensions,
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
        return __('A justification is required whenever a measure is not fully applicable.', 'grcmanager');
    }

    /** Renforts cochés (liste du formulaire) : seuls ceux que le texte décrit sont gardés. */
    public function prepareInputForUpdate($input)
    {
        if (array_key_exists('reinforcements', $input)) {
            $input['reinforcements'] = implode(',', Rules::reinforcements(
                (string) ($this->fields['code'] ?? ''),
                $input['reinforcements']
            ));
        }

        return $this->prepareRegisterUpdate($input);
    }

    /**
     * États et renforts choisis dans le tableau du registre. Chaque fiche est contrôlée (droit de
     * modifier et entité). `$before` porte ce que la page affichait : une ligne non touchée n'écrase
     * pas la saisie faite entre-temps par une autre personne. Les renforts cochés sur la fiche mais non
     * exigés, absents du tableau, sont gardés.
     *
     * @param array<mixed> $statuses id de la fiche => état
     * @param array<mixed> $reinforcements id de la fiche => renforts cochés
     * @param array<mixed> $before id de la fiche => [status, reinforcements]
     * @return int nombre de fiches modifiées
     */
    public static function saveTable(array $statuses, array $reinforcements, array $before): int
    {
        $updated = 0;
        foreach ($statuses as $id => $status) {
            $item = new self();
            $shown = $before[$id] ?? null;
            if (!is_array($shown) || !$item->can((int) $id, UPDATE)) {
                continue;
            }
            $input = [];
            if (
                in_array($status, AcnRules::STATUSES, true)
                && $status !== ($shown['status'] ?? null)
                && $status !== $item->fields['implementation_status']
            ) {
                $input['implementation_status'] = $status;
            }
            $code = (string) $item->fields['code'];
            $options = array_merge(...(Rules::required(
                $code,
                self::categoryOf((int) $item->fields['entities_id'])
            ) ?? []));
            $ticked = array_intersect(Rules::reinforcements($code, $reinforcements[$id] ?? []), $options);
            $displayed = array_intersect(Rules::reinforcements($code, $shown['reinforcements'] ?? ''), $options);
            $stored = Rules::reinforcements($code, $item->fields['reinforcements']);
            $kept = Rules::reinforcements($code, array_merge(array_diff($stored, $options), $ticked));
            if (array_values($ticked) !== array_values($displayed) && $kept !== $stored) {
                $input['reinforcements'] = $kept;
            }
            if ($input !== []) {
                $updated += $item->update(['id' => (int) $id] + $input) ? 1 : 0;
            }
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Synthèse, cartes et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse générale, par groupe et par famille de l'Annexe II, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = self::registerRows($entityId);
        $documents = self::documentCounts();
        $byGroup = [];
        $byFamily = [];
        foreach ($rows as $row) {
            $byGroup[Catalog::groupOf((string) $row['code'])][] = $row;
            $byFamily[Catalog::familyOf((string) $row['code'])][] = $row;
        }
        $groups = [];
        foreach ($byGroup as $group => $groupRows) {
            $groups[] = [
                'key'     => $group,
                'name'    => Catalog::groupTitle($group),
                'summary' => Rules::summary($groupRows, $today),
                'missing' => self::countMissing($groupRows),
            ];
        }
        $families = [];
        foreach ($byFamily as $family => $familyRows) {
            $families[] = [
                'key'     => $family,
                'name'    => Catalog::familyTitle($family),
                'summary' => Rules::summary($familyRows, $today),
                'lines'   => array_map(
                    static fn (array $row): array => self::lineFor($row, $today, $documents),
                    $familyRows
                ),
            ];
        }
        $categorisation = self::categoryOf($entityId);

        return [
            'entity'       => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'profile'      => self::profile($categorisation),
            'summary'      => Rules::summary($rows, $today),
            'missing'      => self::countMissing($rows),
            'groups'       => $groups,
            'families'     => $families,
            'not_required' => array_map(
                static fn (string $code): array => ['code' => $code, 'title' => Catalog::title($code)],
                Rules::notRequired($categorisation)
            ),
            'can_edit'     => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * Mesures applicables auxquelles il manque un renfort exigé.
     *
     * @param list<array<string, mixed>> $rows voir EnsRules::inCatalog()
     */
    private static function countMissing(array $rows): int
    {
        return count(array_filter(
            $rows,
            static fn (array $row): bool => $row['missing'] !== [] && AcnRules::isApplicable($row)
        ));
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
     * @param array<string, mixed> $row voir EnsRules::inCatalog()
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    private static function lineFor(array $row, string $today, array $documents = []): array
    {
        $code = (string) $row['code'];
        $usersId = (int) $row['users_id'];
        $applicability = AcnRules::normalizeApplicability($row['applicability']);
        $status = (string) $row['recorded_status'];

        return [
            'id'                  => (int) $row['id'],
            'url'                 => self::getFormURLWithID((int) $row['id']),
            'code'                => $code,
            'title'               => Catalog::title($code),
            'required'            => Rules::notation($row['required']),
            'options'             => array_merge(...$row['required']),
            'in_place'            => Rules::reinforcements($code, $row['reinforcements']),
            'missing'             => Rules::notation($row['missing']),
            'compensation'        => (string) ($row['compensation'] ?? ''),
            'applicability'       => $applicability,
            'applicability_label' => Control::getApplicabilities()[$applicability],
            'applicable'          => AcnRules::isApplicable($row),
            'justification'       => (string) ($row['justification'] ?? ''),
            'status'              => $status,
            'status_label'        => Control::getImplementationStatuses()[$status],
            'counted_status'      => (string) $row['implementation_status'],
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
     * Cadre de la fiche d'une mesure de l'Annexe A : mesures ENS reliées et leur état. Null sans droit,
     * sans registre ou sans mesure reliée.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $entityId = self::currentRegister();
        $codes = $entityId === null ? [] : Catalog::measuresForControl($annexACode);
        if ($entityId === null || $codes === []) {
            return null;
        }
        $lines = [];
        foreach (self::registerRows($entityId) as $row) {
            if (in_array($row['code'], $codes, true)) {
                $lines[] = self::lineFor($row, date('Y-m-d'));
            }
        }

        return $lines === [] ? null : ['lines' => $lines, 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : celles du registre accessible, avec leur état de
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
        $statuses = Control::getImplementationStatuses();
        $measures = [];
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, date('Y-m-d'));
            $measures[] = [
                'code'                  => $line['code'],
                'id'                    => $line['id'],
                'title'                 => $line['title'],
                'url'                   => $line['url'],
                'status_label'          => $statuses[$line['counted_status']],
                'applicable'            => $line['applicable'],
                'implementation_status' => $line['counted_status'],
                'evidence'              => $evidenceOf($line['id']),
            ];
        }

        return $measures;
    }

    /**
     * Carte de la page Référentiels : mesures par famille et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $families = [];
        foreach (Catalog::codes() as $code) {
            $family = Catalog::familyOf($code);
            $families[$family] ??= ['key' => $family, 'name' => Catalog::familyTitle($family), 'measures' => []];
            $levels = [];
            foreach (Rules::LEVELS as $level) {
                $required = Rules::required($code, str_repeat($level, count(Rules::DIMENSIONS)));
                $levels[] = $required === null ? null : Rules::notation($required);
            }
            $families[$family]['measures'][] = [
                'code'       => $code,
                'title'      => Catalog::title($code),
                'dimensions' => Catalog::dimensionsOf($code),
                'levels'     => $levels,
                'annex_a'    => Catalog::annexAFor($code),
            ];
        }

        return [
            'families'      => array_values($families),
            'categories'    => array_values(self::CATEGORY_NAMES),
            'register_url'  => self::getSearchURL(),
            'has_register'  => self::availableRegisters() !== [],
            'config_url'    => self::configUrl(),
            'can_configure' => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
        ] + self::sources();
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** @return array{law: string, source_url: string} */
    public static function sources(): array
    {
        return [
            'law'         => Catalog::LAW,
            'source_url'  => Catalog::ANNEX_URL,
            'attribution' => Catalog::ATTRIBUTION,
            'last_update' => Catalog::LAST_UPDATE,
        ];
    }

    /**
     * Lignes de l'export CSV, en-tête compris : déclaration d'applicabilité et état de chaque mesure
     * exigée.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Measure', 'grcmanager'),
            __('Theme', 'grcmanager'),
            __('Title', 'grcmanager'),
            __('Required reinforcements', 'grcmanager'),
            __('Reinforcements in place', 'grcmanager'),
            __('Missing reinforcements', 'grcmanager'),
            __('Applicability', 'grcmanager'),
            __('Justification', 'grcmanager'),
            __('Compensatory measure', 'grcmanager'),
            __('Implementation status', 'grcmanager'),
            __('Owner', 'grcmanager'),
            __('Due date', 'grcmanager'),
            __('Notes', 'grcmanager'),
            __('Documents', 'grcmanager'),
            'ISO 27001',
            'NIS2',
        ]];
        $today = date('Y-m-d');
        $documents = self::documentCounts();
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, $today, $documents);
            $family = Catalog::familyOf($line['code']);
            $lines[] = [
                $line['code'],
                $family . '. ' . Catalog::familyTitle($family),
                $line['title'],
                $line['required'],
                implode(', ', $line['in_place']),
                $line['missing'],
                $line['applicability_label'],
                $line['justification'],
                $line['compensation'],
                $line['status_label'],
                $line['owner'],
                $line['due_date'],
                (string) ($row['comment'] ?? ''),
                (string) $line['documents'],
                implode(', ', Catalog::annexAFor($line['code'])),
                implode(', ', array_keys(Catalog::nis2For($line['code']))),
            ];
        }

        return $lines;
    }

    /** Déclaration d'applicabilité (article 28) en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        $dashboard = self::dashboard($entityId);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/ens_report.html.twig', $dashboard + [
            'report_title'       => sprintf(__('ENS statement of applicability (%s)', 'grcmanager'), Catalog::LAW),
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
            'id' => 1, 'table' => $table, 'field' => 'code', 'name' => __('Measure', 'grcmanager'),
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
            'id' => 8, 'table' => $table, 'field' => 'reinforcements', 'massiveaction' => false,
            'name' => __('Reinforcements in place', 'grcmanager'), 'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'compensation', 'massiveaction' => false,
            'name' => __('Compensatory measure', 'grcmanager'), 'datatype' => 'text',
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
        $categorisation = self::categoryOf($entityId);
        $family = Catalog::familyOf($code);
        $required = Rules::required($code, $categorisation);
        $inPlace = Rules::reinforcements($code, $this->fields['reinforcements'] ?? '');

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
        // NIS2 et ses déclinaisons nationales, seulement si le référentiel est actif.
        $national = [];
        foreach (Catalog::nationalFor($code) as $key => $references) {
            if ($references !== [] && FrameworkConfig::isEnabled($key)) {
                $national[] = ['name' => FrameworkSelection::FRAMEWORKS[$key], 'references' => $references];
            }
        }
        $labels = self::dimensionLabels();

        TemplateRenderer::getInstance()->display('@grcmanager/ens_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::title($code),
            'family'          => $family . '. ' . Catalog::familyTitle($family),
            'section'         => Catalog::section($code),
            'dimensions'      => array_map(
                static fn (string $key): string => $labels[$key] ?? $key,
                Catalog::dimensionsOf($code)
            ),
            'profile'         => self::profile($categorisation),
            'in_scope'        => $required !== null,
            'required'        => Rules::notation($required ?? []),
            'missing'         => Rules::notation(Rules::missing($required ?? [], $inPlace)),
            'reinforcements'  => Catalog::reinforcementsOf($code),
            'options'         => array_merge(...($required ?? [])),
            'in_place'        => $inPlace,
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => $annexA,
            'nis2'            => FrameworkConfig::isEnabled(FrameworkSelection::NIS2) ? Catalog::nis2For($code) : [],
            'national'        => $national,
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
