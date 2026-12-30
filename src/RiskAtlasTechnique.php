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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RiskAtlasTechniqueBase;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\AtlasAnnexA;
use GlpiPlugin\Grcmanager\Services\Risk\MitreAtlas;
use Session;

/**
 * Issue #880 : technique MITRE ATLAS (menace sur un système d'IA) rattachée à un risque du
 * registre, onglet « MITRE ATLAS » de la fiche du risque. Mêmes droits que le risque : lecture du
 * registre pour voir, modification du risque pour rattacher ou retirer.
 *
 * Rien n'apparaît tant que le catalogue MITRE ATLAS n'est pas activé (Configuration > onglet
 * Référentiels) ; le désactiver ne supprime aucun rattachement.
 *
 * L'onglet montre, pour chaque technique, les mesures d'atténuation que MITRE lui relie et, à titre
 * indicatif, les mesures de l'Annexe A proposées par GRC Manager (AtlasAnnexA), avec un lien vers leur
 * fiche dans Mesures et SoA et l'indication de celles déjà reliées au risque.
 */
class RiskAtlasTechnique extends RiskAtlasTechniqueBase
{
    public const RIGHTNAME = SectionRights::RISK;

    private const CONTROLS_RISKS_TABLE = 'glpi_plugin_grcmanager_controls_risks';

    public static function getTypeName($nb = 0)
    {
        return _n('MITRE ATLAS technique', 'MITRE ATLAS techniques', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-robot';
    }

    /** Le catalogue est activé dans l'onglet Référentiels de la configuration. */
    public static function isEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::MITRE_ATLAS);
    }

    public static function canView(): bool
    {
        return self::isEnabled() && (bool) Session::haveRight(Risk::$rightname, READ);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        // Catalogue désactivé : aucun onglet.
        if (!self::isEnabled() || !$item instanceof Risk || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = countElementsInTable(self::getTable(), ['plugin_grcmanager_risks_id' => $item->getID()]);

        return self::createTabEntry('MITRE ATLAS', $count, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !self::canView() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/risk_atlas.html.twig', self::tabData($item));

        return true;
    }

    /**
     * Données de l'onglet : techniques rattachées, mesures ATLAS et mesures de l'Annexe A proposées.
     *
     * @return array<string, mixed>
     */
    public static function tabData(Risk $risk): array
    {
        $riskId = (int) $risk->getID();
        $rows = array_values((new self())->find(['plugin_grcmanager_risks_id' => $riskId], ['technique ASC']));
        $tactics = MitreAtlas::tactics();
        $controlIds = self::controlIdsByCode();
        $linked = self::linkedControlIds($riskId);

        $techniques = [];
        $mitigationIds = [];
        foreach ($rows as $row) {
            $id = (string) $row['technique'];
            $technique = MitreAtlas::technique($id);
            $mitigations = MitreAtlas::mitigationsFor($id);
            foreach ($mitigations as $mitigation) {
                $mitigationIds[$mitigation['id']] = true;
            }
            $techniques[] = [
                'row_id'      => (int) $row['id'],
                'id'          => $id,
                'name'        => MitreAtlas::fullName($id),
                'url'         => MitreAtlas::url($id),
                'known'       => $technique !== null,
                'tactics'     => array_values(array_map(
                    static fn (string $tacticId): string => $tactics[$tacticId]['name'] ?? $tacticId,
                    $technique['tactics'] ?? []
                )),
                'maturity'    => $technique['maturity'] ?? '',
                'comment'     => (string) $row['comment'],
                'mitigations' => array_map(
                    static fn (array $mitigation): array => $mitigation + ['url' => MitreAtlas::url($mitigation['id'])],
                    $mitigations
                ),
            ];
        }

        $suggested = [];
        foreach (array_keys($mitigationIds) as $mitigationId) {
            foreach (AtlasAnnexA::controls($mitigationId) as $code) {
                $suggested[$code]['code'] = $code;
                $suggested[$code]['id'] = $controlIds[$code] ?? 0;
                $suggested[$code]['linked'] = isset($controlIds[$code]) && isset($linked[$controlIds[$code]]);
                $suggested[$code]['mitigations'][] = $mitigationId;
                $suggested[$code]['why'][] = CatalogLanguage::pick(AtlasAnnexA::MAPPING[$mitigationId]);
            }
        }
        uksort($suggested, 'strnatcmp');

        return [
            'risk_id'   => $riskId,
            'rows'      => $techniques,
            'suggested' => array_values($suggested),
            'titles'    => Control::getControlTitles(),
            'options'   => MitreAtlas::dropdownOptions(),
            'source'    => MitreAtlas::source(),
            'date'      => MitreAtlas::date(),
            'notice'    => MitreAtlas::notice(),
            'site'      => MitreAtlas::SITE,
            'can_edit'  => (bool) $risk->can($riskId, UPDATE),
            'form_url'  => self::getFormURL(),
            'catalog'   => RiskCatalog::getSearchURL() . '?view=atlas',
            'control_url' => Control::getFormURL(),
        ];
    }

    /**
     * Vue « MITRE ATLAS » du catalogue de risques : tactiques dans l'ordre de la matrice, techniques
     * et sous-techniques, mesures d'atténuation avec les mesures de l'Annexe A proposées (indicatif).
     *
     * @param array<string, int> $controlIds fiche de chaque mesure de l'Annexe A, par code
     * @return array<string, mixed>
     */
    public static function catalogData(array $controlIds): array
    {
        $counts = self::countsByTechnique();
        $item = static function (string $id, array $technique) use ($counts): array {
            return [
                'id'          => $id,
                'name'        => $technique['name'],
                'url'         => MitreAtlas::url($id),
                'maturity'    => $technique['maturity'],
                'platforms'   => $technique['platforms'],
                'description' => $technique['description'],
                'risks'       => $counts[$id] ?? 0,
                'mitigations' => array_column(MitreAtlas::mitigationsFor($id), 'name', 'id'),
            ];
        };

        $tactics = [];
        foreach (MitreAtlas::tactics() as $tacticId => $tactic) {
            $techniques = [];
            foreach (MitreAtlas::techniques() as $id => $technique) {
                if ($technique['parent'] !== '' || !in_array($tacticId, $technique['tactics'], true)) {
                    continue;
                }
                $children = [];
                foreach (MitreAtlas::children($id) as $childId) {
                    $child = MitreAtlas::technique($childId);
                    if ($child !== null) {
                        $children[] = $item($childId, $child);
                    }
                }
                $techniques[] = $item($id, $technique) + ['children' => $children];
            }
            $tactics[] = [
                'id'          => $tacticId,
                'name'        => $tactic['name'],
                'url'         => MitreAtlas::url($tacticId),
                'description' => $tactic['description'],
                'techniques'  => $techniques,
            ];
        }

        $mitigations = [];
        foreach (MitreAtlas::mitigations() as $id => $mitigation) {
            $controls = [];
            foreach (AtlasAnnexA::controls($id) as $code) {
                $controls[] = ['code' => $code, 'id' => $controlIds[$code] ?? 0];
            }
            $mitigations[] = [
                'id'          => $id,
                'name'        => $mitigation['name'],
                'url'         => MitreAtlas::url($id),
                'categories'  => $mitigation['categories'],
                'description' => $mitigation['description'],
                'techniques'  => count($mitigation['techniques']),
                'controls'    => $controls,
                'why'         => isset(AtlasAnnexA::MAPPING[$id])
                    ? CatalogLanguage::pick(AtlasAnnexA::MAPPING[$id]) : '',
            ];
        }

        return [
            'tactics'     => $tactics,
            'mitigations' => $mitigations,
            'count'       => count(MitreAtlas::techniques()),
            'titles'      => Control::getControlTitles(),
            'control_url' => Control::getFormURL(),
            'source'      => MitreAtlas::source(),
            'date'        => MitreAtlas::date(),
            'source_url'  => MitreAtlas::sourceUrl(),
            'notice'      => MitreAtlas::notice(),
            'site'        => MitreAtlas::SITE,
        ];
    }

    /**
     * Fiches de mesures de l'Annexe A par code (celles de la SoA suivie par l'entité active).
     *
     * @return array<string, int>
     */
    private static function controlIdsByCode(): array
    {
        return EntityPerimeter::controlIdsByCode();
    }

    /**
     * Mesures déjà reliées au risque.
     *
     * @return array<int, true>
     */
    private static function linkedControlIds(int $riskId): array
    {
        global $DB;

        $linked = [];
        $rows = $DB->request([
            'SELECT' => ['plugin_grcmanager_controls_id'],
            'FROM'   => self::CONTROLS_RISKS_TABLE,
            'WHERE'  => ['plugin_grcmanager_risks_id' => $riskId],
        ]);
        foreach ($rows as $row) {
            $linked[(int) $row['plugin_grcmanager_controls_id']] = true;
        }

        return $linked;
    }

    /**
     * Rattache une technique choisie dans la liste (« AML.T0051|AML.TA0005 ») ou saisie
     * (« AML.T0051.000 », « T0051 », nom exact). Une technique déjà rattachée n'est pas doublée.
     *
     * @return bool vrai si une ligne a été ajoutée
     */
    public static function addFromInput(int $riskId, string $choice, string $comment = ''): bool
    {
        $id = MitreAtlas::normalize($choice);
        if ($id === null) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('"%s" is not a known MITRE ATLAS technique (AML.T0051, AML.T0051.000 or its name).', 'grcmanager'),
                $choice
            )), false, ERROR);

            return false;
        }
        $row = new self();
        if ($row->getFromDBByCrit(['plugin_grcmanager_risks_id' => $riskId, 'technique' => $id])) {
            return false;
        }

        return (bool) $row->add([
            'plugin_grcmanager_risks_id' => $riskId,
            'technique'                  => $id,
            'comment'                    => mb_substr($comment, 0, 1000),
        ]);
    }

    /**
     * Nombre de risques visibles rattachés à chaque technique (catalogue), limité aux entités de la
     * session.
     *
     * @return array<string, int>
     */
    public static function countsByTechnique(): array
    {
        global $DB;

        $counts = [];
        $rows = $DB->request([
            'SELECT'     => [self::getTable() . '.technique', self::getTable() . '.plugin_grcmanager_risks_id'],
            'FROM'       => self::getTable(),
            'INNER JOIN' => [
                Risk::getTable() => [
                    'ON' => [self::getTable() => 'plugin_grcmanager_risks_id', Risk::getTable() => 'id'],
                ],
            ],
            'WHERE'      => getEntitiesRestrictCriteria(Risk::getTable(), '', '', true),
        ]);
        foreach ($rows as $row) {
            $technique = (string) $row['technique'];
            $counts[$technique] = ($counts[$technique] ?? 0) + 1;
        }

        return $counts;
    }

    public function prepareInputForAdd($input)
    {
        $riskId = (int) ($input['plugin_grcmanager_risks_id'] ?? 0);
        if (!self::canEditRisk($riskId) || MitreAtlas::technique((string) ($input['technique'] ?? '')) === null) {
            return false;
        }

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        // Seul le commentaire change : une autre technique est une autre ligne.
        $input = array_intersect_key($input, ['id' => true, 'comment' => true]);
        if (isset($input['comment'])) {
            $input['comment'] = mb_substr((string) $input['comment'], 0, 1000);
        }

        return $input;
    }

    public static function canEditRisk(int $riskId): bool
    {
        return self::isEnabled() && $riskId > 0 && (new Risk())->can($riskId, UPDATE);
    }

    public function canViewItem(): bool
    {
        $risk = new Risk();

        return self::isEnabled()
            && $risk->getFromDB((int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0))
            && $risk->can($risk->getID(), READ);
    }

    public function canCreateItem(): bool
    {
        return self::canEditRisk((int) ($this->input['plugin_grcmanager_risks_id'] ?? 0));
    }

    public function canUpdateItem(): bool
    {
        return self::canEditRisk((int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0));
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }
}
