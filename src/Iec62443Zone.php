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
use GlpiPlugin\Grcmanager\Compat\Base\Iec62443ZoneBase;
use GlpiPlugin\Grcmanager\Install\Iec62443ZoneTables;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443Rules;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443ZoneRules as Rules;
use GlpiPlugin\Grcmanager\Traits\FrameworkGatedRegisterTrait;
use Log;
use Session;
use User;

/**
 * Issue #1871 : zones et conduits d'un site industriel (IEC 62443). Une zone regroupe des équipements qui
 * ont les mêmes besoins de sécurité ; un conduit est la liaison entre deux zones et les protections qui
 * la filtrent. Chacun porte un niveau visé et un niveau atteint par exigence fondamentale (FR 1 à FR 7).
 *
 * Aucun module existant ne convient : les zones de la sécurité physique appartiennent à une visite d'un
 * site, et les flux réseau relient deux éléments du parc, sans niveau de sécurité.
 *
 * - page « Zones et conduits », ouverte depuis le registre IEC 62443 (pas d'entrée de menu) ;
 * - onglet « Écarts » : exigences du registre et mesures de l'Annexe A à regarder, risques liés ;
 * - risques : table de liaison du registre des risques, comme les actifs et les données métier.
 *
 * Droit de la rubrique « Réglementations », dans les entités de la session ; rien n'existe tant que le
 * référentiel est désactivé. Aucun niveau n'est modifié automatiquement.
 */
class Iec62443Zone extends Iec62443ZoneBase
{
    use FrameworkGatedRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    /** Zones reliées par un conduit. */
    public const ENDS = [
        'plugin_grcmanager_iec62443zones_id_first',
        'plugin_grcmanager_iec62443zones_id_second',
    ];

    /** Fiches montrées au plus sur la page. */
    public const MAX_ROWS = 500;

    public static function getTable($classname = null)
    {
        return Iec62443ZoneTables::ZONES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('IEC 62443 zone or conduit', 'IEC 62443 zones and conduits', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-topology-star-3';
    }

    public static function isModuleEnabled(): bool
    {
        return Iec62443Requirement::isFrameworkEnabled();
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_ZONE    => __('Zone', 'grcmanager'),
            Rules::KIND_CONDUIT => __('Conduit', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function levelChoices(): array
    {
        return [0 => __('SL 0: nothing required', 'grcmanager')] + Iec62443Requirement::levelLabels();
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Iec62443ZoneItem::class, $tabs, $options)
            ->addStandardTab(Risk::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);

        return $input === false ? false : $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        // Une zone ne devient pas un conduit : ses liaisons et ses équipements n'auraient plus de sens.
        unset($input['kind']);

        return $this->checkInput(EntityPerimeter::guardUpdate($input), false);
    }

    /**
     * Nom obligatoire, niveaux de 0 à 4, responsable et zones reliées lisibles. Refus avec un message,
     * sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) ($input['name'] ?? '')), 0, 255);
            if ($input['name'] === '') {
                return self::refuse(__('Give a name to the zone or conduit.', 'grcmanager'));
            }
        }
        foreach (['target_levels', 'achieved_levels'] as $field) {
            if (is_array($input[$field] ?? null)) {
                $input[$field] = Rules::store($input[$field], $this->fields[$field] ?? '');
            } else {
                unset($input[$field]);
            }
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
            if (
                $input['users_id'] !== (int) ($this->fields['users_id'] ?? 0) && $input['users_id'] > 0
                && FormPreset::readableId(User::class, $input['users_id']) === 0
            ) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }
        if ($isAdd) {
            $input['kind'] = Rules::kind($input['kind'] ?? '');
        }

        return $this->checkEnds($input, $isAdd ? $input['kind'] : Rules::kind($this->fields['kind']));
    }

    /**
     * Zones reliées : deux zones différentes et lisibles pour un conduit, aucune pour une zone. Un lien
     * déjà enregistré et inchangé est gardé.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkEnds(array $input, string $kind): array|false
    {
        $ends = [];
        foreach (self::ENDS as $field) {
            $current = (int) ($this->fields[$field] ?? 0);
            $ends[$field] = $kind === Rules::KIND_CONDUIT ? (int) ($input[$field] ?? $current) : 0;
            if ($ends[$field] > 0 && $ends[$field] !== $current && self::readableZone($ends[$field]) === null) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }
        if ($kind === Rules::KIND_CONDUIT && !Rules::areEndsValid(...array_values($ends))) {
            return self::refuse(__('A conduit links two different zones: choose both.', 'grcmanager'));
        }

        return $ends + $input;
    }

    /** Zone (pas un conduit) lisible par la personne. */
    private static function readableZone(int $id): ?self
    {
        $zone = new self();

        return $id > 0 && $zone->can($id, READ) && $zone->fields['kind'] === Rules::KIND_ZONE ? $zone : null;
    }

    /** Une zone reliée par un conduit ne se supprime pas : le conduit n'aurait plus de sens. */
    public function pre_deleteItem()
    {
        if (self::conduitRows((int) $this->getID()) !== []) {
            return self::refuse(__(
                'This zone is linked by a conduit: delete the conduit or change its zones first.',
                'grcmanager'
            ));
        }

        return true;
    }

    public function cleanDBonPurge()
    {
        Iec62443ZoneItem::forgetZone((int) $this->getID());
        Risk::forgetLinkedItem($this);
    }

    // ------------------------------------------------------------------ Lecture.

    /** @return list<array<string, mixed>> conduits reliés à une zone */
    private static function conduitRows(int $zoneId): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['OR' => array_fill_keys(self::ENDS, $zoneId)],
            'ORDER' => 'name',
        ]), false);
    }

    /**
     * Nom et adresse d'une zone reliée ; « non visible » si la personne ne peut pas la lire.
     *
     * @return array{name: string, url: string}
     */
    private static function endOf(int $id): array
    {
        $zone = self::readableZone($id);

        return $zone === null
            ? ['name' => __('Item not visible', 'grcmanager'), 'url' => '']
            : ['name' => $zone->getName(), 'url' => $zone->getLinkURL()];
    }

    /**
     * Nom du responsable : droit de lire les comptes, puis entité. Pas de can() ici : sous GLPI 12, il
     * refuse aussi un compte tant que le mot de passe n'a pas été ressaisi.
     */
    private static function ownerName(int $userId): string
    {
        return match (true) {
            $userId <= 0                                            => '',
            FormPreset::readableId(User::class, $userId) === 0      => __('Item not visible', 'grcmanager'),
            default                                                 => (string) getUserName($userId),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'name'        => (string) $row['name'],
            'url'         => self::getFormURLWithID((int) $row['id']),
            'entity'      => (string) Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
            'owner'       => self::ownerName((int) $row['users_id']),
            'protections' => (string) $row['protections'],
            'levels'      => Rules::compare($row['target_levels'], $row['achieved_levels']),
            'state'       => Rules::state($row['target_levels'], $row['achieved_levels']),
        ];
    }

    /**
     * Zones et conduits des entités de la session, ou de celles qui suivent un registre.
     *
     * @return array{zones: list<array<string, mixed>>, conduits: list<array<string, mixed>>, gaps: int,
     *     truncated: bool}
     */
    public static function overview(?int $registerEntity = null): array
    {
        global $DB;

        $overview = ['zones' => [], 'conduits' => [], 'gaps' => 0, 'truncated' => false];
        if (!self::canView()) {
            return $overview;
        }
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => EntityPerimeter::criteria(self::getTable()),
            'ORDER' => ['name', 'id'],
            'LIMIT' => self::MAX_ROWS + 1,
        ]), false);
        $overview['truncated'] = count($rows) > self::MAX_ROWS;
        $equipped = Iec62443ZoneItem::zonesWithItems();
        foreach (array_slice($rows, 0, self::MAX_ROWS) as $row) {
            if (
                $registerEntity !== null
                && Iec62443Requirement::registerEntity((int) $row['entities_id']) !== $registerEntity
            ) {
                continue;
            }
            $line = self::present($row);
            $overview['gaps'] += (int) ($line['state'] === Rules::STATE_GAP);
            if (Rules::kind($row['kind']) === Rules::KIND_CONDUIT) {
                $overview['conduits'][] = $line + ['ends' => array_map(
                    static fn (string $field): array => self::endOf((int) $row[$field]),
                    self::ENDS
                )];
            } else {
                $overview['zones'][] = $line + ['has_items' => in_array($line['id'], $equipped, true)];
            }
        }

        return $overview;
    }

    /**
     * Écarts de la zone : pour chaque exigence fondamentale sous le niveau visé, les exigences du registre
     * de l'entité pas encore mises en œuvre et les mesures de l'Annexe A reliées.
     *
     * @return array{has_register: bool, lines: list<array<string, mixed>>}
     */
    public function gaps(): array
    {
        $entityId = (int) $this->fields['entities_id'];
        $register = Iec62443Requirement::registerEntity($entityId);
        $rows = $register === null ? [] : Iec62443Requirement::catalogRows($register);
        $lines = [];
        foreach (Rules::compare($this->fields['target_levels'], $this->fields['achieved_levels']) as $line) {
            if (!$line['gap']) {
                continue;
            }
            $missing = Rules::missingRequirements($rows, $line['group'], $line['achieved'], $line['target']);
            $controls = [];
            foreach ($missing as $row) {
                foreach (Iec62443Requirement::relatedControls((string) $row['code'], $entityId) as $control) {
                    $controls[$control['code']] = $control;
                }
            }
            ksort($controls, SORT_NATURAL);
            $lines[] = $line + [
                'name'         => Catalog::groupTitle($line['group']),
                'requirements' => Iec62443Requirement::lines($missing),
                'controls'     => array_values($controls),
            ];
        }

        return ['has_register' => $register !== null, 'lines' => $lines];
    }

    /**
     * Risques liés que la personne peut lire.
     *
     * @return list<array{name: string, url: string, level: array<string, mixed>}>
     */
    private function linkedRisks(): array
    {
        $risks = [];
        foreach (Risk::canView() ? Risk::getRisksLinkedToItem(self::class, (int) $this->getID()) : [] as $row) {
            if ((new Risk())->can((int) $row['id'], READ)) {
                $risks[] = [
                    'name'  => (string) $row['title'],
                    'url'   => Risk::getFormURLWithID((int) $row['id']),
                    'level' => Risk::riskLevelBadgeData($row['risk_level']),
                ];
            }
        }

        return $risks;
    }

    /**
     * Crée dans le registre un risque « niveau visé non atteint », lié à la zone, à apprécier par une
     * personne. Le risque déjà créé pour la zone est repris.
     *
     * @return int identifiant du risque, 0 si refusé ou sans écart
     */
    public function proposeRisk(): int
    {
        $gaps = $this->gaps()['lines'];
        if ($gaps === [] || !$this->can((int) $this->getID(), UPDATE)) {
            return 0;
        }
        $title = mb_substr(sprintf(
            __('Security level not reached: %s (IEC 62443)', 'grcmanager'),
            (string) $this->fields['name']
        ), 0, 255);
        foreach (Risk::canView() ? Risk::getRisksLinkedToItem(self::class, (int) $this->getID()) : [] as $risk) {
            if ($risk['title'] === $title) {
                return (int) $risk['id'];
            }
        }
        $input = [
            'entities_id' => (int) $this->fields['entities_id'],
            'title'       => $title,
            'description' => implode("\n", array_map(static fn (array $gap): string => sprintf(
                __('%1$s %2$s: level reached %3$d, level aimed for %4$d', 'grcmanager'),
                $gap['group'],
                $gap['name'],
                $gap['achieved'],
                $gap['target']
            ), $gaps)),
            'category'    => 'technical',
            'probability' => 'possible',
            'impact'      => 'high',
            'status'      => 'identified',
            'users_id'    => (int) Session::getLoginUserID(),
            'linked_items_' . str_replace('\\', '_', self::class) => [(int) $this->getID()],
        ];
        $risk = new Risk();

        return $risk->can(-1, CREATE, $input) ? (int) $risk->add($input) : 0;
    }

    // ------------------------------------------------------------------ Fiche.

    /**
     * Zones proposées aux deux bouts d'un conduit ; la valeur actuelle reste choisie, même illisible.
     *
     * @return array<int, string>
     */
    private static function zoneChoices(int $current): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => self::getTable(),
                'WHERE'  => array_merge(['kind' => Rules::KIND_ZONE], EntityPerimeter::criteria(self::getTable())),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }
        if ($current > 0) {
            $choices[$current] ??= __('Item not visible', 'grcmanager');
        }

        return $choices;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        if ($isNew) {
            FormPreset::forget($this, ['users_id', 'target_levels', 'achieved_levels', ...self::ENDS]);
            $this->fields['kind'] = Rules::kind($options['kind'] ?? '');
            // Niveau visé proposé : celui du registre de l'entité, le même partout.
            $scope = Iec62443Requirement::categoryOf((int) Iec62443Requirement::registerEntity());
            $this->fields['target_levels'] = str_repeat((string) Iec62443Rules::targetOf($scope), Rules::COUNT);
        }
        $kind = Rules::kind($this->fields['kind']);
        $owner = (int) $this->fields['users_id'];
        $ends = [];
        foreach ($kind === Rules::KIND_CONDUIT ? self::ENDS : [] as $field) {
            $ends[$field] = [
                'value' => (int) $this->fields[$field], 'choices' => self::zoneChoices((int) $this->fields[$field]),
            ];
        }
        $conduits = [];
        foreach ($isNew ? [] : self::conduitRows((int) $this->getID()) as $row) {
            if ((new self())->can((int) $row['id'], READ)) {
                $conduits[] = self::present($row);
            }
        }
        $levels = [];
        foreach (Rules::compare($this->fields['target_levels'], $this->fields['achieved_levels']) as $number => $line) {
            $levels[$number] = $line + ['name' => Catalog::groupTitle($line['group'])];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/iec62443_zone_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'kind'          => $kind,
            'kind_label'    => self::kindLabels()[$kind],
            'ends'          => $ends,
            'conduits'      => $conduits,
            'levels'        => $levels,
            'level_choices' => self::levelChoices(),
            'state'         => $isNew ? '' : Rules::state(
                $this->fields['target_levels'],
                $this->fields['achieved_levels']
            ),
            // La liste native affiche le nom du compte choisi sans contrôler les droits.
            'owner_hidden'  => $owner > 0 && FormPreset::readableId(User::class, $owner) === 0,
            'zones_url'     => self::getSearchURL(),
        ]);

        return true;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof self || $item->isNewItem() || !self::isModuleEnabled() || !self::canView()) {
            return '';
        }
        $gaps = array_filter(array_column(
            Rules::compare($item->fields['target_levels'], $item->fields['achieved_levels']),
            'gap'
        ));

        return self::createTabEntry(__('Gaps', 'grcmanager'), count($gaps), $item::class, 'ti ti-target-arrow');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (!$item instanceof self || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/iec62443_zone_gaps.html.twig', $item->gaps() + [
            'zone_id'        => (int) $item->getID(),
            'state'          => Rules::state($item->fields['target_levels'], $item->fields['achieved_levels']),
            'can_view_risks' => (bool) Risk::canView(),
            'risks'          => $item->linkedRisks(),
            'can_propose'    => $item->can((int) $item->getID(), UPDATE) && Risk::canView() && Risk::canCreate(),
            'form_url'       => self::getFormURL(),
            'register_url'   => Iec62443Requirement::getSearchURL(),
        ]);

        return true;
    }
}
