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

use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\TisaxRequirementBase;
use GlpiPlugin\Grcmanager\Install\TisaxTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxRules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1870 : registre TISAX / VDA ISA, une fiche par question du questionnaire pour chaque entité
 * GLPI concernée, sur le modèle du registre NIS2 Portugal (Dl125Requirement, #1255).
 *
 * - Réponse comme dans le questionnaire (TisaxRules) : maturité de 0 à 5, niveau visé 3 ; conforme ou
 *   non conforme pour les données personnelles ; non applicable avec justification obligatoire.
 * - Modules et niveau d'évaluation réglés par entité ; retirer un module masque ses questions sans
 *   rien supprimer.
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités (récursives) ; droits
 *   d'entité standards du cœur (check()).
 * - Catalogue fixe : ni création ni suppression depuis l'interface.
 */
class TisaxRequirement extends TisaxRequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = TisaxTables::ENTITIES;

    public static function getTable($classname = null)
    {
        return TisaxTables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('TISAX question', 'TISAX questions', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-car';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/tisaxrequirement.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/tisaxrequirement.form.php';
    }

    /** Sous-page de « Réglementations » (TisaxFeature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::isFrameworkEnabled() || !self::canView()) {
            return false;
        }

        return ['title' => 'TISAX', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::TISAX);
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
    public static function levelLabels(): array
    {
        return [
            'al1' => __('AL 1: self-assessment only', 'grcmanager'),
            'al2' => __('AL 2: high protection needs', 'grcmanager'),
            'al3' => __('AL 3: very high protection needs', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function moduleLabels(): array
    {
        return [
            Catalog::MODULE_INFO      => __('Information security', 'grcmanager'),
            Catalog::MODULE_PROTOTYPE => __('Prototype protection', 'grcmanager'),
            Catalog::MODULE_DATA      => __('Personal data protection', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function maturityLabels(): array
    {
        return [
            Rules::NOT_ASSESSED => __('Not assessed', 'grcmanager'),
            0 => __('0: nothing in place, or it does not work', 'grcmanager'),
            1 => __('1: done, but informally', 'grcmanager'),
            2 => __('2: documented and followed', 'grcmanager'),
            3 => __('3: standard practice, proven over time (target)', 'grcmanager'),
            4 => __('4: measured with indicators', 'grcmanager'),
            5 => __('5: continuously improved', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function answerLabels(): array
    {
        return [
            ''                   => __('Not assessed', 'grcmanager'),
            Rules::ANSWER_OK     => __('Compliant', 'grcmanager'),
            Rules::ANSWER_NOT_OK => __('Not compliant', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function needLabels(): array
    {
        return [
            Catalog::NEED_HIGH      => __('Extra requirements: high needs', 'grcmanager'),
            Catalog::NEED_VERY_HIGH => __('Extra requirements: very high needs', 'grcmanager'),
        ];
    }

    /** Périmètre en clair : « AL 2... : Sécurité de l'information, ... ». */
    public static function perimeterLabel(string $category): string
    {
        $level = self::levelLabels()[Rules::levelOf($category)] ?? '';
        $modules = array_intersect_key(self::moduleLabels(), array_flip(Rules::modulesOf($category)));

        return $level === '' ? '' : $level . ' (' . implode(', ', $modules) . ')';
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
        return __('A justification is required when a question is not applicable.', 'grcmanager');
    }

    /**
     * Remplace la saisie du trait : le questionnaire a une réponse par question (maturité, ou conforme)
     * et pas d'applicabilité partielle.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current)
    {
        $code = (string) ($current['code'] ?? $input['code'] ?? '');
        if (array_key_exists('applicability', $input)) {
            $input['applicability'] = Rules::normalizeApplicability($input['applicability']);
        }
        if (array_key_exists('maturity', $input)) {
            $input['maturity'] = Rules::usesMaturity($code)
                ? Rules::normalizeMaturity($input['maturity']) : Rules::NOT_ASSESSED;
        }
        if (array_key_exists('answer', $input)) {
            $input['answer'] = Rules::usesMaturity($code) ? '' : Rules::normalizeAnswer($input['answer']);
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('due_date', $input) && in_array($input['due_date'], ['', null, 'NULL'], true)) {
            $input['due_date'] = 'NULL';
        }
        if (Rules::isJustificationMissing(array_merge($current, $input))) {
            Session::addMessageAfterRedirect(htmlescape(self::justificationRequiredMessage()), false, ERROR);

            return false;
        }

        return $input;
    }

    /**
     * Réponses saisies dans le tableau du registre (une liste par question). Chaque fiche est
     * contrôlée : droit de modifier et entité ; les réponses inchangées sont ignorées.
     *
     * @param array<mixed> $answers id de la fiche => niveau ou réponse
     * @return int nombre de fiches modifiées
     */
    public static function saveAnswers(array $answers): int
    {
        $updated = 0;
        foreach ($answers as $id => $value) {
            $item = new self();
            if (!$item->can((int) $id, UPDATE)) {
                continue;
            }
            $field = Rules::usesMaturity((string) $item->fields['code']) ? 'maturity' : 'answer';
            $value = $field === 'maturity' ? Rules::normalizeMaturity($value) : Rules::normalizeAnswer($value);
            if ((string) $item->fields[$field] === (string) $value) {
                continue;
            }
            $updated += $item->update(['id' => (int) $id, $field => $value]) ? 1 : 0;
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Synthèse, carte et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse générale, par module et par chapitre, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $category = self::categoryOf($entityId);
        $rows = self::registerRows($entityId);
        $byChapter = [];
        $byModule = [];
        foreach ($rows as $row) {
            $byChapter[Catalog::chapterOf((string) $row['code'])][] = $row;
            $byModule[Catalog::moduleOf((string) $row['code'])][] = $row;
        }
        $chapters = [];
        foreach ($byChapter as $chapter => $chapterRows) {
            $chapters[] = [
                'number'   => (string) $chapter,
                'name'     => Catalog::chapterTitle((string) $chapter),
                'maturity' => Rules::usesMaturity((string) $chapterRows[0]['code']),
                'summary'  => Rules::summary($chapterRows, $today),
                'lines'    => array_map(
                    static fn (array $row): array => self::lineFor($row, Rules::levelOf($category), $today),
                    $chapterRows
                ),
            ];
        }
        $modules = [];
        foreach ($byModule as $module => $moduleRows) {
            $modules[] = [
                'key'      => $module,
                'name'     => self::moduleLabels()[$module],
                'maturity' => $module !== Catalog::MODULE_DATA,
                'summary'  => Rules::summary($moduleRows, $today),
            ];
        }

        return [
            'entity'    => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'perimeter' => self::perimeterLabel($category),
            'summary'   => Rules::summary($rows, $today),
            'modules'   => $modules,
            'chapters'  => $chapters,
            'can_edit'  => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function lineFor(array $row, string $level, string $today): array
    {
        $code = (string) $row['code'];
        $usersId = (int) $row['users_id'];
        $usesMaturity = Rules::usesMaturity($code);
        $value = $usesMaturity ? Rules::normalizeMaturity($row['maturity']) : Rules::normalizeAnswer($row['answer']);

        return [
            'id'            => (int) $row['id'],
            'url'           => self::getFormURLWithID((int) $row['id']),
            'code'          => $code,
            'title'         => Catalog::title($code),
            'needs'         => array_values(array_intersect_key(
                self::needLabels(),
                array_flip(Rules::extraNeeds($code, $level))
            )),
            'applicable'    => Rules::isApplicable($row),
            'justification' => (string) ($row['justification'] ?? ''),
            'maturity'      => $usesMaturity,
            'value'         => $value,
            'value_label'   => $usesMaturity ? self::maturityLabels()[$value] : self::answerLabels()[$value],
            'assessed'      => Rules::isAssessed($row),
            'reached'       => Rules::isReached($row),
            'owner'         => $usersId > 0 ? getUserName($usersId) : '',
            'due_date'      => (string) ($row['due_date'] ?? ''),
            'overdue'       => Rules::isOverdue($row, $today),
        ];
    }

    /** Registre de l'entité active (ou premier accessible) ; null sans droit ni registre. */
    private static function currentRegister(): ?int
    {
        return self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;
    }

    /**
     * Carte du tableau de bord : part des questions au niveau visé dans le registre de l'entité active.
     * Refuse d'elle-même toute donnée sans droit ou référentiel désactivé.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return ['number' => 0, 'label' => $params['label'] ?? '', 'icon' => self::getIcon()];
        }

        return [
            'number' => (int) round(Rules::summary(self::registerRows($entityId), date('Y-m-d'))['rate'] ?? 0),
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('TISAX: questions at the target level (%)', 'grcmanager'),
            'icon'   => self::getIcon(),
        ];
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : questions reliées et leur réponse. Null sans droit,
     * sans registre ou sans question reliée.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $entityId = self::currentRegister();
        $codes = $entityId === null ? [] : Catalog::questionsForControl($annexACode);
        if ($entityId === null || $codes === []) {
            return null;
        }
        $level = Rules::levelOf(self::categoryOf($entityId));
        $lines = [];
        foreach (self::registerRows($entityId) as $row) {
            if (in_array((string) $row['code'], $codes, true)) {
                $lines[] = self::lineFor($row, $level, date('Y-m-d'));
            }
        }

        return $lines === [] ? null : ['lines' => $lines, 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : les questions du registre accessible, avec leur état de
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
            $line = self::lineFor($row, '', date('Y-m-d'));
            $measures[] = [
                'code'                  => $line['code'],
                'id'                    => $line['id'],
                'title'                 => $line['title'],
                'url'                   => $line['url'],
                'status_label'          => $line['value_label'],
                'applicable'            => $line['applicable'],
                'implementation_status' => Rules::implementationStatus($row),
                'evidence'              => $evidenceOf($line['id']),
            ];
        }

        return $measures;
    }

    /**
     * Carte de la page Référentiels : questions par chapitre et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $chapters = [];
        foreach (array_keys(Catalog::CHAPTERS) as $chapter) {
            $chapter = (string) $chapter;
            $questions = [];
            foreach (Catalog::questions() as $code => $question) {
                if (Catalog::chapterOf((string) $code) === $chapter) {
                    $questions[] = [
                        'code'     => (string) $code,
                        'title'    => Catalog::title((string) $code),
                        'annex_a'  => $question['annex_a'],
                        'iso27701' => $question['iso27701'],
                        'gdpr'     => $question['gdpr'],
                    ];
                }
            }
            $chapters[] = [
                'number' => $chapter, 'name' => Catalog::chapterTitle($chapter), 'questions' => $questions,
            ];
        }

        return [
            'chapters'      => $chapters,
            'register_url'  => self::getSearchURL(),
            'has_register'  => self::availableRegisters() !== [],
            'config_url'    => self::configUrl(),
            'can_configure' => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
        ] + self::sources();
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl('grcmanager-tisax');
    }

    /** @return array{version: string, source_url: string, handbook_url: string} */
    public static function sources(): array
    {
        return [
            'version'      => Catalog::VERSION,
            'source_url'   => Catalog::SOURCE_URL,
            'handbook_url' => Catalog::HANDBOOK_URL,
        ];
    }

    /**
     * Lignes de l'export CSV (en-tête compris).
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Question', 'grcmanager'),
            __('Chapter', 'grcmanager'),
            __('Title', 'grcmanager'),
            __('Applicability', 'grcmanager'),
            __('Justification', 'grcmanager'),
            __('Your answer', 'grcmanager'),
            __('Target level', 'grcmanager'),
            __('Extra requirements', 'grcmanager'),
            __('Implementation and reference documents', 'grcmanager'),
            __('Owner', 'grcmanager'),
            __('Due date', 'grcmanager'),
            'ISO 27001',
            'ISO 27701',
            __('GDPR', 'grcmanager'),
        ]];
        $level = Rules::levelOf(self::categoryOf($entityId));
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, $level, date('Y-m-d'));
            $chapter = Catalog::chapterOf($line['code']);
            $question = Catalog::questions()[$line['code']];
            $lines[] = [
                $line['code'],
                $chapter . '. ' . Catalog::chapterTitle($chapter),
                $line['title'],
                $line['applicable'] ? __('Applicable', 'grcmanager') : __('Not applicable', 'grcmanager'),
                $line['justification'],
                $line['value_label'],
                $line['maturity'] ? (string) Rules::TARGET : self::answerLabels()[Rules::ANSWER_OK],
                implode(', ', $line['needs']),
                (string) ($row['comment'] ?? ''),
                $line['owner'],
                $line['due_date'],
                implode(', ', array_merge($question['clauses'], $question['annex_a'])),
                implode(', ', $question['iso27701']),
                implode(', ', $question['gdpr']),
            ];
        }

        return $lines;
    }

    /** Rapport PDF : applicabilité, réponses et justifications (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        return TemplateRenderer::getInstance()->render(
            '@grcmanager/pdf/tisax_report.html.twig',
            self::dashboard($entityId) + self::sources() + [
                'report_title'       => sprintf(
                    __('TISAX self-assessment (VDA ISA %s)', 'grcmanager'),
                    Catalog::VERSION
                ),
                'generated_at_label' => sprintf(
                    __('Generated on %s', 'grcmanager'),
                    \Html::convDateTime(date('Y-m-d H:i:s'))
                ),
                'target'             => Rules::TARGET,
            ]
        );
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    protected static function codeSearchLabel(): string
    {
        return __('Question', 'grcmanager');
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'code', 'name' => self::codeSearchLabel(),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'],
            [
                'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            ],
            [
                'id' => 5, 'table' => $table, 'field' => 'due_date', 'name' => __('Due date', 'grcmanager'),
                'datatype' => 'date',
            ],
            [
                'id' => 6, 'table' => $table, 'field' => 'comment',
                'name' => __('Implementation and reference documents', 'grcmanager'), 'datatype' => 'text',
            ],
            [
                'id' => 7, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update', 'grcmanager'),
                'datatype' => 'datetime', 'massiveaction' => false,
            ],
            [
                'id' => 8, 'table' => $table, 'field' => 'maturity', 'name' => __('Maturity level', 'grcmanager'),
                'datatype' => 'integer', 'massiveaction' => false,
            ],
            [
                'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
                'datatype' => 'dropdown', 'massiveaction' => false,
            ],
        ];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $category = self::categoryOf($entityId);
        $chapter = Catalog::chapterOf($code);
        $question = Catalog::questions()[$code] ?? ['annex_a' => [], 'clauses' => [], 'iso27701' => [], 'gdpr' => []];

        // Mesures de l'Annexe A liées, dans la SoA suivie par l'entité quand ISO 27001 est actif.
        $annexA = [];
        if (FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) && Control::canView()) {
            $controlIds = EntityPerimeter::controlIdsByCode($entityId);
            foreach ($question['annex_a'] as $annexCode) {
                $annexA[] = [
                    'code'  => $annexCode,
                    'title' => Control::getControlTitle($annexCode),
                    'url'   => isset($controlIds[$annexCode]) ? Control::getFormURLWithID($controlIds[$annexCode]) : '',
                ];
            }
        }

        TemplateRenderer::getInstance()->display('@grcmanager/tisax_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::title($code),
            'chapter'         => $chapter . '. ' . Catalog::chapterTitle($chapter),
            'module_label'    => self::moduleLabels()[Catalog::moduleOf($code)] ?? '',
            'in_scope'        => in_array(Catalog::moduleOf($code), Rules::modulesOf($category), true),
            'needs'           => array_intersect_key(
                self::needLabels(),
                array_flip(Rules::extraNeeds($code, Rules::levelOf($category)))
            ),
            'uses_maturity'   => Rules::usesMaturity($code),
            'maturities'      => self::maturityLabels(),
            'answers'         => self::answerLabels(),
            'applicabilities' => [
                'yes' => __('Applicable', 'grcmanager'),
                'no'  => __('Not applicable', 'grcmanager'),
            ],
            'annex_a'         => $annexA,
            'clauses'         => $annexA === [] ? [] : $question['clauses'],
            'iso27701'        => FrameworkConfig::isEnabled(FrameworkSelection::ISO27701) ? $question['iso27701'] : [],
            'gdpr'            => $question['gdpr'],
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
