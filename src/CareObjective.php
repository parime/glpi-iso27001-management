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
use GlpiPlugin\Grcmanager\Compat\Base\CareObjectiveBase;
use GlpiPlugin\Grcmanager\Install\CareTables;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Care\CareCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Care\CareRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Html;
use Session;

/**
 * Issue #1883 : registre du programme CaRE (cybersécurité des établissements de santé), une fiche par
 * prérequis ou objectif pour chaque entité GLPI suivie.
 *
 * - La forme de l'entité (GHT, établissement public, établissement privé) et ses domaines, réglés dans la
 *   configuration, choisissent les objectifs (CareRules).
 * - Suivi : applicabilité justifiée, état, valeur atteinte et sa date, responsable, échéance, notes et
 *   documents. Les preuves déjà tenues dans le plugin sont reliées, pas ressaisies (CareModules).
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités ; droits d'entité du cœur.
 * - Aucune conclusion sur un financement, aucun échange avec les services de l'Agence.
 */
class CareObjective extends CareObjectiveBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait {
        prepareInputForUpdate as private prepareRegisterUpdate;
    }

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = CareTables::ENTITIES;

    public static function getTable($classname = null)
    {
        return CareTables::OBJECTIVES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('CaRE objective', 'CaRE objectives', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-heartbeat';
    }

    public static function getNameField()
    {
        return 'code';
    }

    /** Adresse d'une page du registre : `careobjective`, puis `.form` ou `.export`. */
    public static function pageUrl(string $suffix = '', bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . "/plugins/grcmanager/front/careobjective{$suffix}.php";
    }

    public static function getSearchURL($full = true)
    {
        return self::pageUrl('', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::pageUrl('.form', (bool) $full);
    }

    /** Sous-page de « Réglementations » (CareFeature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        return self::isFrameworkEnabled() && self::canView() ? [
            'title' => __('CaRE (health)', 'grcmanager'),
            'page'  => self::pageUrl('', false),
            'icon'  => self::getIcon(),
        ] : false;
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::CARE);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canView();
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canUpdate();
    }

    /** Catalogue fixe : les fiches sont créées par le réglage de l'entité, jamais à la main. */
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
    public static function typeLabels(): array
    {
        return array_combine(Rules::TYPES, [
            __('Hospital group (GHT)', 'grcmanager'),
            __('Public facility outside a hospital group', 'grcmanager'),
            __('Private facility', 'grcmanager'),
        ]);
    }

    /** Valeur suivie de son unité ; '' sans valeur. */
    public static function formatValue(string $code, float|int|null $value): string
    {
        $unit = Catalog::target($code)[2] ?? '';
        if ($value === null || $unit === '') {
            return '';
        }
        $number = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return match ($unit) {
            'percent' => $number . ' %',
            'level'   => sprintf(__('level %s', 'grcmanager'), $number),
            'trials'  => sprintf(__('%s trial(s)', 'grcmanager'), $number),
            'days'    => sprintf(__('%s day(s)', 'grcmanager'), $number),
            'months'  => sprintf(__('%s month(s)', 'grcmanager'), $number),
            default   => $number,
        };
    }

    /** Valeur demandée, prête à afficher : « >= 66 % » ; '' sans valeur, ou sans seuil. */
    public static function targetLabel(string $code): string
    {
        $target = Catalog::target($code);

        return $target === null || $target[0] === ''
            ? '' : strtr($target[0], ['>=' => '≥', '<=' => '≤']) . ' ' . self::formatValue($code, $target[1]);
    }

    /**
     * Domaines suivis : texte officiel, liens et étapes avec leur état du jour.
     *
     * @param list<string> $domains
     * @return list<array<string, mixed>>
     */
    public static function domainInfos(array $domains): array
    {
        $steps = [
            'application' => __('Application period', 'grcmanager'),
            'work'        => __('Operational phase', 'grcmanager'),
            'declaration' => __('Declaration of the objectives', 'grcmanager'),
            'payment'     => __('Payment requests', 'grcmanager'),
        ];
        $infos = [];
        foreach ($domains as $domain) {
            $calendar = [];
            foreach (Rules::calendar($domain, date('Y-m-d')) as $step) {
                $dates = array_map(Html::convDate(...), array_filter([$step['start'], $step['end']]));
                $calendar[] = ['label' => $steps[$step['key']], 'dates' => implode(' - ', $dates)] + $step;
            }
            $infos[] = [
                'key'      => $domain,
                'name'     => Catalog::domainTitle($domain),
                'calendar' => $calendar,
                'sources'  => array_map(static fn (array $source): array => [
                    'label' => CatalogLanguage::pick($source),
                    'url'   => $source['url'],
                ], Catalog::DOMAINS[$domain]['sources'] ?? []),
            ];
        }

        return $infos;
    }

    // ------------------------------------------------------------------
    // Saisie (NationalRegisterTrait, NationalCodeRegisterTrait)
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
        return __('A justification is required whenever an objective is not fully applicable.', 'grcmanager');
    }

    /** Valeur atteinte : nombre positif, seulement si l'objectif se mesure. Date de mesure : pas à venir. */
    public function prepareInputForUpdate($input)
    {
        if (array_key_exists('achieved', $input)) {
            $raw = is_scalar($input['achieved']) ? trim((string) $input['achieved']) : '';
            $value = Rules::normalizeValue($raw);
            if ($value === null && !in_array($raw, ['', 'NULL'], true)) {
                return self::refuse(__('The value reached must be a positive number.', 'grcmanager'));
            }
            $measured = Catalog::target((string) ($this->fields['code'] ?? '')) !== null;
            $input['achieved'] = $value !== null && $measured ? (string) $value : 'NULL';
            // Le cœur convertit la saisie en nombre, puis juge null et 0.0 égaux : un premier zéro ne
            // serait pas enregistré. L'ancienne valeur vide devient un texte vide, différent de 0.0.
            if ($input['achieved'] !== 'NULL') {
                $this->fields['achieved'] ??= '';
            }
        }
        if (array_key_exists('measured_on', $input)) {
            $date = is_scalar($input['measured_on']) ? (string) $input['measured_on'] : '';
            if ($date > date('Y-m-d') && $date !== 'NULL') {
                return self::refuse(__('The measurement date cannot be in the future.', 'grcmanager'));
            }
            $input['measured_on'] = $date === '' ? 'NULL' : $date;
        }

        return $this->prepareRegisterUpdate($input);
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * États choisis dans le tableau du registre. Droit de modifier et entité contrôlés fiche par fiche ;
     * une ligne que la personne n'a pas touchée (`$before`) n'écrase pas la saisie d'un collègue.
     *
     * @param array<mixed> $statuses id de la fiche => état choisi
     * @param array<mixed> $before id de la fiche => état affiché
     * @return int nombre de fiches modifiées
     */
    public static function saveStatuses(array $statuses, array $before): int
    {
        $updated = 0;
        foreach ($statuses as $id => $status) {
            $objective = new self();
            if (
                in_array($status, AcnRules::STATUSES, true)
                && isset($before[$id]) && $before[$id] !== $status
                && $objective->can((int) $id, UPDATE)
                && $objective->fields['implementation_status'] !== $status
                && $objective->update(['id' => (int) $id, 'implementation_status' => $status])
            ) {
                $updated++;
            }
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Synthèse, cartes et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse par domaine et par groupe d'objectifs, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $rows = self::registerRows($entityId);
        $today = date('Y-m-d');
        $documents = self::documentCounts();
        $category = self::categoryOf($entityId);
        $domains = [];
        foreach (self::domainInfos(Rules::domainsOf($category)) as $domain) {
            $codes = Catalog::codesOf($domain['key']);
            $own = array_values(array_filter(
                $rows,
                static fn (array $row): bool => in_array($row['code'], $codes, true)
            ));
            $groups = [];
            foreach ($own as $row) {
                $group = Catalog::groupOf((string) $row['code']);
                $groups[$group] ??= ['key' => $group, 'name' => Catalog::groupTitle($group), 'lines' => []];
                $groups[$group]['lines'][] = self::lineFor($row, $documents);
            }
            $domains[] = $domain + ['summary' => Rules::summary($own, $today), 'groups' => array_values($groups)];
        }

        return [
            'entity'   => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'type'     => self::typeLabels()[Rules::typeOf($category)] ?? '',
            'summary'  => Rules::summary($rows, $today),
            'domains'  => $domains,
            'can_edit' => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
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

        $links = $DB->request([
            'SELECT' => ['items_id'],
            'FROM'   => Document_Item::getTable(),
            'WHERE'  => ['itemtype' => self::class],
        ]);

        return array_count_values(array_map('intval', array_column(iterator_to_array($links, false), 'items_id')));
    }

    /**
     * @param array<string, mixed> $row voir CareRules::inCatalog()
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    private static function lineFor(array $row, array $documents = []): array
    {
        $id = (int) $row['id'];
        $code = (string) $row['code'];
        $applicability = AcnRules::normalizeApplicability($row['applicability']);
        $owner = (int) $row['users_id'];

        return array_intersect_key($row, ['value_state' => 1, 'implementation_status' => 1]) + [
            'id'                  => $id,
            'code'                => $code,
            'title'               => Catalog::text($code),
            'url'                 => self::getFormURLWithID($id),
            'target'              => self::targetLabel($code),
            'achieved'            => self::formatValue($code, $row['achieved']),
            'measured_on'         => (string) ($row['measured_on'] ?? ''),
            'status'              => $row['recorded_status'],
            'status_label'        => Control::getImplementationStatuses()[$row['recorded_status']],
            'applicable'          => AcnRules::isApplicable($row),
            'applicability'       => $applicability,
            'applicability_label' => Control::getApplicabilities()[$applicability],
            'justification'       => (string) ($row['justification'] ?? ''),
            'owner'               => $owner > 0 ? getUserName($owner) : '',
            'due_date'            => (string) ($row['due_date'] ?? ''),
            'overdue'             => AcnRules::isOverdue($row, date('Y-m-d')),
            'documents'           => $documents[$id] ?? 0,
            'comment'             => (string) ($row['comment'] ?? ''),
        ];
    }

    /**
     * Lignes du registre de l'entité active (ou du premier accessible) ; null sans droit, sans registre ou
     * référentiel désactivé.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function currentRows(): ?array
    {
        $entityId = self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;

        return $entityId === null ? null : self::registerRows($entityId);
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active. Refuse d'elle-même
     * toute donnée sans droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $rows = self::currentRows();
        $rate = $rows === null ? 0 : (Rules::summary($rows, date('Y-m-d'))['rate'] ?? 0);

        return [
            'number' => (int) round((float) $rate),
            'label'  => $params['label'] ?? '',
            'icon'   => self::getIcon(),
        ] + ($rows === null ? [] : ['url' => self::getSearchURL()]);
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : objectifs CaRE reliés et leur état.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $codes = Catalog::objectivesForControl($annexACode);
        $rows = $codes === [] ? [] : self::currentRows() ?? [];
        $lines = array_map(self::lineFor(...), array_values(array_filter(
            $rows,
            static fn (array $row): bool => in_array($row['code'], $codes, true)
        )));

        return $lines === [] ? null : ['lines' => $lines, 'url' => self::getSearchURL()];
    }

    /**
     * Objectifs du registre accessible pour l'évaluation par référentiel, avec leur état de preuve.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $rows = self::currentRows();

        return $rows === null ? null : array_map(static function (array $row) use ($evidenceOf): array {
            $line = self::lineFor($row);
            // État compté, pas l'état saisi : une valeur sous la cible reste un écart.
            $line['status_label'] = Control::getImplementationStatuses()[$line['implementation_status']];

            return $line + ['evidence' => $evidenceOf($line['id'])];
        }, $rows);
    }

    /**
     * Carte de la page Référentiels : objectifs par domaine et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $domains = [];
        foreach (self::domainInfos(array_map('strval', array_keys(Catalog::DOMAINS))) as $domain) {
            $domains[] = $domain + ['objectives' => array_map(static fn (string $code): array => [
                'code'       => $code,
                'title'      => Catalog::text($code),
                'target'     => self::targetLabel($code),
                'group_only' => Catalog::isGroupOnly($code),
                'annex_a'    => Catalog::annexAFor($code),
            ], Catalog::codesOf($domain['key']))];
        }

        return [
            'domains'       => $domains,
            'has_register'  => self::availableRegisters() !== [],
            'register_url'  => self::getSearchURL(),
        ] + self::pageContext();
    }

    /**
     * Variables communes aux écrans : source, date de vérification, accès à la configuration.
     *
     * @return array<string, mixed>
     */
    public static function pageContext(): array
    {
        return [
            'programme_url' => Catalog::PROGRAMME_URL,
            'checked_on'    => Html::convDate(Catalog::CHECKED_ON),
            'config_url'    => Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR),
            'can_configure' => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE),
        ];
    }

    /**
     * Export CSV du registre, en-tête compris.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $columns = [
            'code'                => __('Objective', 'grcmanager'),
            'title'               => __('Title', 'grcmanager'),
            'applicability_label' => __('Applicability', 'grcmanager'),
            'justification'       => __('Justification', 'grcmanager'),
            'status_label'        => __('Implementation status', 'grcmanager'),
            'target'              => __('Target value', 'grcmanager'),
            'achieved'            => __('Value reached', 'grcmanager'),
            'measured_on'         => __('Measured on', 'grcmanager'),
            'owner'               => __('Owner', 'grcmanager'),
            'due_date'            => __('Due date', 'grcmanager'),
            'comment'             => __('Notes', 'grcmanager'),
            'documents'           => __('Documents', 'grcmanager'),
        ];
        $documents = self::documentCounts();
        $lines = [[...array_values($columns), 'ISO 27001', 'NIS2']];
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, $documents);
            $cells = array_map(static fn (string $key): string => (string) $line[$key], array_keys($columns));
            $lines[] = [
                ...$cells,
                implode(', ', Catalog::annexAFor($line['code'])),
                implode(', ', Catalog::relatedFor($line['code'])[FrameworkSelection::NIS2]),
            ];
        }

        return $lines;
    }

    /** Rapport de suivi (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        $dashboard = self::dashboard($entityId);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/care_report.html.twig', [
            'report_title'       => __('CaRE programme: follow-up of the objectives', 'grcmanager'),
            'generated_at_label' => sprintf(__('Generated on %s', 'grcmanager'), Html::convDate(date('Y-m-d'))),
            'perimeter'          => $dashboard['entity'],
            'dashboard'          => $dashboard,
        ] + self::pageContext());
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    protected static function codeSearchLabel(): string
    {
        return __('Objective', 'grcmanager');
    }

    public function rawSearchOptions()
    {
        $options = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $fields = [
            1 => ['code', self::codeSearchLabel(), 'itemlink'],
            2 => ['id', __('ID'), 'number'],
            5 => ['due_date', __('Due date', 'grcmanager'), 'date'],
            6 => ['comment', __('Notes', 'grcmanager'), 'text'],
            7 => ['date_mod', __('Last update', 'grcmanager'), 'datetime'],
            8 => ['achieved', __('Value reached', 'grcmanager'), 'decimal'],
            9 => ['measured_on', __('Measured on', 'grcmanager'), 'date'],
        ];
        foreach ($fields as $id => [$field, $name, $datatype]) {
            $options[] = [
                'id' => $id, 'table' => self::getTable(), 'field' => $field, 'name' => $name,
                'datatype' => $datatype, 'massiveaction' => false,
            ];
        }
        $links = [
            4  => ['glpi_users', 'name', __('Owner', 'grcmanager')],
            80 => ['glpi_entities', 'completename', Entity::getTypeName(1)],
        ];
        foreach ($links as $id => [$table, $field, $name]) {
            $options[] = [
                'id' => $id, 'table' => $table, 'field' => $field, 'name' => $name,
                'datatype' => 'dropdown', 'massiveaction' => false,
            ];
        }

        return $options;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $category = self::categoryOf($entityId);
        $achieved = Rules::normalizeValue($this->fields['achieved'] ?? null);

        TemplateRenderer::getInstance()->display('@grcmanager/care_objective_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::text($code),
            'expected'        => Catalog::text($code, 'evidence_'),
            'measure'         => Catalog::text($code, 'measure_'),
            'target'          => self::targetLabel($code),
            'is_measured'     => Catalog::target($code) !== null,
            'achieved'        => $achieved,
            'value_state'     => Rules::valueState($code, $achieved),
            'domain'          => self::domainInfos([Rules::domainFor($code, $category)])[0],
            'in_scope'        => in_array($code, Rules::codesFor($category), true),
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'modules'         => array_intersect_key(
                CareModules::available(),
                array_flip(Catalog::modulesFor($code))
            ),
            'annex_a'         => self::annexALinks($code, $entityId),
            'related'         => self::relatedReferences($code),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::pageContext());

        return true;
    }

    /**
     * Mesures de l'Annexe A reliées, dans la déclaration d'applicabilité suivie par l'entité.
     *
     * @return list<array{code: string, title: string, url: string}>
     */
    private static function annexALinks(string $code, int $entityId): array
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

    /**
     * Références des autres référentiels, seulement ceux qui sont actifs.
     *
     * @return array<string, list<string>> nom du référentiel => références
     */
    private static function relatedReferences(string $code): array
    {
        $related = [];
        foreach (Catalog::relatedFor($code) as $key => $references) {
            if ($references !== [] && FrameworkConfig::isEnabled($key)) {
                $related[FrameworkSelection::FRAMEWORKS[$key]] = $references;
            }
        }

        return $related;
    }
}
