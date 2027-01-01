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
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\GrundschutzObjectBase;
use GlpiPlugin\Grcmanager\Install\GrundschutzTables;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties as Properties;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzRules as Rules;
use GlpiPlugin\Grcmanager\Traits\FrameworkGatedRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\LinkedRisksTrait;
use Log;
use User;

/**
 * Issue #1873 : objet cible (« Zielobjekt ») d'IT-Grundschutz, auquel s'appliquent les exigences d'un
 * catalogue du BSI importé comme référentiel personnalisé. L'objet porte les catégories du catalogue qui le
 * décrivent, au besoin les modules retenus, et son niveau de sécurité ; ses exigences s'en déduisent
 * (GrundschutzRules) et suivent donc une nouvelle version du catalogue.
 *
 * Règles de modélisation : exigences STM.2.1.3 à STM.2.1.5 et GC.7.2 du catalogue Grundschutz++ du BSI
 * (https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek). La hiérarchie des catégories n'est pas dans le
 * catalogue : la personne coche aussi les catégories plus générales.
 *
 * - onglet « Vérification » : GrundschutzCheck ; « Éléments de GLPI » : GrundschutzObjectItem ;
 * - onglet « Analyse de risques » : écarts et risques liés, par la table de liaison du registre des risques.
 *
 * Droit de la rubrique « Réglementations », dans les entités de la session ; rien n'existe tant qu'aucun
 * catalogue du BSI n'est importé et activé.
 */
class GrundschutzObject extends GrundschutzObjectBase
{
    use FrameworkGatedRegisterTrait;
    use LinkedRisksTrait;

    public const RIGHTNAME = SectionRights::REGULATION;
    public const FRAMEWORK_FK = 'plugin_grcmanager_customframeworks_id';

    /** Fiches montrées au plus sur la page. */
    public const MAX_ROWS = 500;

    /** Écarts repris dans la description d'un risque. */
    private const MAX_RISK_LINES = 50;

    /** @var list<int>|null référentiels qui portent les propriétés du BSI, activés ou non */
    private static ?array $catalogIds = null;

    /** @var array<int, array<int, array<string, mixed>>> référentiel => exigences */
    private static array $requirements = [];

    public static function getTable($classname = null)
    {
        return GrundschutzTables::OBJECTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('IT-Grundschutz target object', 'IT-Grundschutz target objects', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-target';
    }

    // ------------------------------------------------------------------ Catalogues.

    /** À la prochaine demande, relit les catalogues importés. */
    public static function resetFrameworks(): void
    {
        self::$catalogIds = null;
        self::$requirements = [];
    }

    /**
     * Référentiels activés qui portent les propriétés du BSI.
     *
     * @return array<int, array{id: int, name: string, version: string, source: string, copyright: string}>
     */
    public static function frameworks(): array
    {
        global $DB;

        if (self::$catalogIds === null) {
            self::$catalogIds = [];
            $table = CustomRequirement::getTable();
            if ($DB->fieldExists($table, 'obligation')) {
                foreach (
                    $DB->request([
                        'SELECT'   => [self::FRAMEWORK_FK],
                        'DISTINCT' => true,
                        'FROM'     => $table,
                        'WHERE'    => ['OR' => [
                            ['obligation' => ['<>', '']], ['security_level' => ['<>', '']],
                        ]],
                    ]) as $row
                ) {
                    self::$catalogIds[] = (int) $row[self::FRAMEWORK_FK];
                }
            }
        }
        $ids = array_filter(
            self::$catalogIds,
            static fn (int $id): bool => FrameworkConfig::isEnabled(CustomFrameworkCatalog::key($id))
        );
        $frameworks = [];
        $where = ['id' => array_values($ids)];
        foreach ($ids === [] ? [] : $DB->request(['FROM' => CustomFramework::getTable(), 'WHERE' => $where]) as $row) {
            $frameworks[(int) $row['id']] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'version'   => (string) $row['version'],
                'source'    => (string) $row['source'],
                'copyright' => (string) ($row['copyright'] ?? ''),
            ];
        }

        return $frameworks;
    }

    public static function isModuleEnabled(): bool
    {
        return self::frameworks() !== [];
    }

    /** Des objets cibles sont-ils vérifiés avec ce référentiel, dans quelque entité que ce soit ? */
    public static function isFrameworkUsed(int $frameworkId): bool
    {
        return countElementsInTable(self::getTable(), [self::FRAMEWORK_FK => $frameworkId]) > 0;
    }

    /**
     * Exigences d'un catalogue, sans leur texte, retirées comprises.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function requirements(int $frameworkId): array
    {
        global $DB;

        if (!isset(self::$requirements[$frameworkId])) {
            self::$requirements[$frameworkId] = [];
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'code', 'theme', 'title', 'is_removed', ...Properties::FIELDS],
                    'FROM'   => CustomRequirement::getTable(),
                    'WHERE'  => [self::FRAMEWORK_FK => $frameworkId],
                    'ORDER'  => ['rank', 'id'],
                ]) as $row
            ) {
                self::$requirements[$frameworkId][(int) $row['id']] = $row;
            }
        }

        return self::$requirements[$frameworkId];
    }

    /**
     * Ce que propose un catalogue : catégories d'objets cibles et modules, avec leur nombre d'exigences, et
     * exigences sans catégorie.
     *
     * @return array{categories: array<string, int>, modules: array<string, int>, general: int}
     */
    public static function catalog(int $frameworkId): array
    {
        $catalog = ['categories' => [], 'modules' => [], 'general' => 0];
        foreach (self::requirements($frameworkId) as $row) {
            if ((int) $row['is_removed'] === 1) {
                continue;
            }
            $categories = Properties::decode($row['target_categories']);
            $catalog['general'] += (int) ($categories === []);
            foreach ($categories as $name) {
                $catalog['categories'][$name] = ($catalog['categories'][$name] ?? 0) + 1;
            }
            if ($row['module'] !== '') {
                $catalog['modules'][$row['module']] = ($catalog['modules'][$row['module']] ?? 0) + 1;
            }
        }
        ksort($catalog['categories'], SORT_NATURAL | SORT_FLAG_CASE);

        return $catalog;
    }

    /** @return array<string, array{label: string, class: string}> */
    public static function obligations(): array
    {
        return [
            Properties::MUST   => ['label' => __('Mandatory (MUSS)', 'grcmanager'),
                'class' => 'bg-red-subtle text-red-emphasis'],
            Properties::SHOULD => ['label' => __('Expected (SOLLTE)', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis'],
            Properties::MAY    => ['label' => __('Optional (KANN)', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis'],
        ];
    }

    /** @return array<string, string> */
    public static function securityLevels(): array
    {
        return [
            Properties::NORMAL => __('Normal (normal-SdT)', 'grcmanager'),
            Properties::HIGH   => __('High (erhöht)', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Droits et saisie.

    /** Un objet suit l'activation de son propre catalogue. */
    public function canViewItem(): bool
    {
        return isset(self::frameworks()[(int) ($this->fields[self::FRAMEWORK_FK] ?? 0)]) && parent::canViewItem();
    }

    public function canUpdateItem(): bool
    {
        return isset(self::frameworks()[(int) ($this->fields[self::FRAMEWORK_FK] ?? 0)]) && parent::canUpdateItem();
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(GrundschutzCheck::class, $tabs, $options)
            ->addStandardTab(GrundschutzObjectItem::class, $tabs, $options)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        $input[self::FRAMEWORK_FK] = (int) ($input[self::FRAMEWORK_FK] ?? 0);
        if (!isset(self::frameworks()[$input[self::FRAMEWORK_FK]])) {
            return self::refuse(__('Choose an enabled BSI catalog.', 'grcmanager'));
        }

        return $this->checkInput($input + ['categories' => [], 'modules' => []], $input[self::FRAMEWORK_FK]);
    }

    public function prepareInputForUpdate($input)
    {
        // Les vérifications portent sur les exigences de ce catalogue : il ne change plus.
        unset($input[self::FRAMEWORK_FK]);

        return $this->checkInput(EntityPerimeter::guardUpdate($input), (int) $this->fields[self::FRAMEWORK_FK]);
    }

    /**
     * Catégories et modules du catalogue seulement (ou déjà enregistrés), niveau connu, responsable lisible.
     * Refus avec un message, sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, int $frameworkId): array|false
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        $catalog = self::catalog($frameworkId);
        foreach (['categories', 'modules'] as $field) {
            if (is_array($input[$field] ?? null)) {
                $known = [
                    ...array_map('strval', array_keys($catalog[$field])),
                    ...Properties::decode($this->fields[$field] ?? ''),
                ];
                $input[$field] = Properties::encode(array_intersect(
                    array_filter($input[$field], 'is_string'),
                    $known
                ));
            } else {
                unset($input[$field]);
            }
        }
        if (array_key_exists('covers_general', $input)) {
            $input['covers_general'] = (int) !empty($input['covers_general']);
        }
        if (
            ($input['categories'] ?? $this->fields['categories'] ?? '') === ''
            && (int) ($input['covers_general'] ?? $this->fields['covers_general'] ?? 0) === 0
        ) {
            return self::refuse(__(
                'Choose at least one category, or the requirements without category: no requirement would apply.',
                'grcmanager'
            ));
        }
        if (array_key_exists('security_level', $input)) {
            $input['security_level'] = $input['security_level'] === Properties::HIGH
                ? Properties::HIGH : Properties::NORMAL;
        }
        if (array_key_exists('users_id', $input)) {
            $posted = max(0, (int) $input['users_id']);
            $input['users_id'] = FormPreset::linkToSave(User::class, $posted, (int) ($this->fields['users_id'] ?? 0));
        }

        return $input;
    }

    public function cleanDBonPurge()
    {
        GrundschutzCheck::forgetObject((int) $this->getID());
        GrundschutzObjectItem::forgetRecord((int) $this->getID());
        Risk::forgetLinkedItem($this);
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Exigences qui s'appliquent à l'objet, dans l'ordre du catalogue.
     *
     * @return array<int, array<string, mixed>>
     */
    public function applicable(): array
    {
        return Rules::applicable(self::requirements((int) $this->fields[self::FRAMEWORK_FK]), $this->fields);
    }

    /**
     * Objets cibles des entités de la session, avec leur avancement.
     *
     * @return array{objects: list<array<string, mixed>>, total: array<string, int|null>, truncated: bool,
     *     frameworks: list<array<string, mixed>>}
     */
    public static function overview(): array
    {
        global $DB;

        $frameworks = self::canView() ? self::frameworks() : [];
        $overview = ['objects' => [], 'total' => Rules::total([]), 'truncated' => false, 'frameworks' => []];
        if ($frameworks === []) {
            return $overview;
        }
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => array_merge(
                [self::FRAMEWORK_FK => array_keys($frameworks)],
                EntityPerimeter::criteria(self::getTable())
            ),
            'ORDER' => ['name', 'id'],
            'LIMIT' => self::MAX_ROWS + 1,
        ]), false);
        $overview['truncated'] = count($rows) > self::MAX_ROWS;
        $rows = array_slice($rows, 0, self::MAX_ROWS);
        $checks = GrundschutzCheck::rowsByObject(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $filled = GrundschutzObjectItem::recordsWithItems();
        $today = date('Y-m-d');
        $summaries = [];
        $covered = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $frameworkId = (int) $row[self::FRAMEWORK_FK];
            $summaries[] = $summary = Rules::summary(
                Rules::applicable(self::requirements($frameworkId), $row),
                $checks[$id] ?? [],
                $today
            );
            if ((int) $row['covers_general'] === 1) {
                $covered[$frameworkId] = true;
            }
            $overview['objects'][] = [
                'name'       => (string) $row['name'],
                'url'        => self::getFormURLWithID($id),
                'check_url'  => GrundschutzCheck::tabUrl($id),
                'entity'     => (string) Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
                'framework'  => $frameworks[$frameworkId]['name'],
                'categories' => Properties::decode($row['categories']),
                'general'    => (int) $row['covers_general'] === 1,
                'is_high'    => $row['security_level'] === Properties::HIGH,
                'has_items'  => in_array($id, $filled, true),
                'owner'      => self::ownerName((int) $row['users_id']),
                'summary'    => $summary,
            ];
        }
        $overview['total'] = Rules::total($summaries);
        foreach ($frameworks as $id => $framework) {
            $overview['frameworks'][] = $framework + [
                // Exigences sans catégorie qu'aucun objet visible ne porte encore.
                'uncovered' => isset($covered[$id]) ? 0 : self::catalog($id)['general'],
            ];
        }

        return $overview;
    }

    /**
     * Carte du tableau de bord : taux de conformité des objets cibles visibles.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        return [
            'number' => self::overview()['total']['rate'] ?? 0,
            'label'  => $params['label'] ?? '',
            'icon'   => self::getIcon(),
        ] + (self::canView() ? ['url' => self::getSearchURL()] : []);
    }

    /**
     * Écarts de l'objet : exigences évaluées non ou partiellement conformes.
     *
     * @return list<array<string, mixed>>
     */
    public function gaps(): array
    {
        $checks = GrundschutzCheck::rowsByObject([(int) $this->getID()])[(int) $this->getID()] ?? [];
        $statuses = CustomRequirement::getStatuses();
        $gaps = [];
        foreach ($this->applicable() as $id => $row) {
            if (in_array(Rules::STATE_GAP, Rules::states($checks[$id] ?? [], ''), true)) {
                $gaps[] = [
                    'code'       => (string) $row['code'],
                    'title'      => (string) $row['title'],
                    'obligation' => self::obligations()[$row['obligation']] ?? null,
                    'status'     => $statuses[$checks[$id]['status']],
                    'url'        => GrundschutzCheck::tabUrl((int) $this->getID(), ['gs_requirement' => $id]),
                ];
            }
        }

        return $gaps;
    }

    /**
     * Crée dans le registre un risque lié à l'objet, à apprécier par une personne : écarts constatés, ou
     * niveau élevé. Le risque déjà créé pour l'objet est repris.
     *
     * @return int identifiant du risque, 0 si refusé ou sans raison
     */
    public function proposeRisk(): int
    {
        $gaps = $this->gaps();
        $isHigh = $this->fields['security_level'] === Properties::HIGH;
        if (($gaps === [] && !$isHigh) || !$this->can((int) $this->getID(), UPDATE)) {
            return 0;
        }
        $lines = $isHigh ? [__('Target object with the high security level.', 'grcmanager')] : [];
        foreach (array_slice($gaps, 0, self::MAX_RISK_LINES) as $gap) {
            $lines[] = sprintf('%1$s %2$s: %3$s', $gap['code'], $gap['title'], $gap['status']['label']);
        }
        $more = count($gaps) - self::MAX_RISK_LINES;
        if ($more > 0) {
            $lines[] = sprintf(_n('And %d other gap.', 'And %d other gaps.', $more, 'grcmanager'), $more);
        }

        return $this->addLinkedRisk(mb_substr(sprintf(
            __('Risk analysis: %s (IT-Grundschutz)', 'grcmanager'),
            (string) $this->fields['name']
        ), 0, 255), implode("\n", $lines));
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        $frameworks = self::frameworks();
        if ($isNew) {
            FormPreset::forget($this, [
                self::FRAMEWORK_FK, 'users_id', 'categories', 'modules', 'covers_general', 'security_level',
            ]);
            $asked = (int) ($options['framework'] ?? 0);
            $this->fields[self::FRAMEWORK_FK] = isset($frameworks[$asked])
                ? $asked : (int) array_key_first($frameworks);
            $this->fields['covers_general'] = (int) !empty($options['general']);
        }
        $frameworkId = (int) $this->fields[self::FRAMEWORK_FK];
        $catalog = self::catalog($frameworkId);
        $choices = [];
        foreach (['categories', 'modules'] as $field) {
            $chosen = Properties::decode($this->fields[$field]);
            // Un choix absent de la nouvelle version du catalogue reste visible, avec zéro exigence.
            foreach ($catalog[$field] + array_fill_keys($chosen, 0) as $name => $count) {
                $choices[$field][] = [
                    'name' => (string) $name, 'count' => $count, 'checked' => in_array((string) $name, $chosen, true),
                ];
            }
        }
        $owner = (int) $this->fields['users_id'];

        TemplateRenderer::getInstance()->display('@grcmanager/grundschutz_object_form.html.twig', [
            'item'         => $this,
            'params'       => $options,
            'frameworks'   => $frameworks,
            'framework'    => $frameworks[$frameworkId] ?? null,
            'choices'      => $choices,
            'general'      => $catalog['general'],
            'levels'       => self::securityLevels(),
            'applicable'   => $isNew ? null : count($this->applicable()),
            'check_url'    => $isNew ? '' : GrundschutzCheck::tabUrl((int) $this->getID()),
            // La liste native affiche le nom du compte choisi sans contrôler les droits.
            'owner_hidden' => FormPreset::isHidden(User::class, $owner),
            'list_url'     => self::getSearchURL(),
            'form_url'     => self::getFormURL(),
            'library_url'  => Properties::LIBRARY_URL,
        ]);

        return true;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof self || $item->isNewItem() || !self::isModuleEnabled() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            __('Risk analysis', 'grcmanager'),
            count($item->linkedRisks()),
            $item::class,
            'ti ti-alert-triangle'
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (!$item instanceof self || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $gaps = $item->gaps();
        $isHigh = $item->fields['security_level'] === Properties::HIGH;
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/grundschutz_risks.html.twig', [
            'object_id'      => (int) $item->getID(),
            'gaps'           => $gaps,
            'is_high'        => $isHigh,
            'can_view_risks' => (bool) Risk::canView(),
            'risks'          => $item->linkedRisks(),
            'can_propose'    => ($gaps !== [] || $isHigh) && $item->can((int) $item->getID(), UPDATE)
                && Risk::canView() && Risk::canCreate(),
            'form_url'       => self::getFormURL(),
        ]);

        return true;
    }
}
