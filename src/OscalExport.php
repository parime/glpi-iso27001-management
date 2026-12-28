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

use Dropdown;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SoaSelectionRules;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #884 : export OSCAL (NIST) du catalogue des mesures, de la déclaration d'applicabilité et des
 * résultats des tests d'efficacité, pour échanger avec d'autres outils de GRC.
 *
 * - Catalogue : les mesures de l'Annexe A (SoA de l'entité active) et celles des référentiels activés
 *   (catalogues intégrés et référentiels personnalisés), codes et intitulés tels que le plugin les
 *   affiche ; jamais le texte des normes.
 * - SoA : plan de sécurité du système (system-security-plan, control-implementation) qui importe un
 *   profil (les mesures retenues). Le SSP porte ce qu'exige la clause 6.1.3 d : applicabilité,
 *   justification, état de mise en œuvre de chaque mesure, y compris les exclues (not-applicable),
 *   ce qu'un profil seul ne sait pas dire.
 * - Résultats : assessment-results, une observation par test d'efficacité, un constat par mesure testée.
 *
 * Droits : lecture de la SoA ; mesures et tests de la SoA suivie par l'entité active seulement. Le
 * document est calculé à la demande, jamais conservé ; chaque export est journalisé (front/).
 */
final class OscalExport
{
    public const RIGHTNAME = Control::RIGHTNAME;

    /**
     * Issue #1567 : export bâti sur la SoA (mesures de l'Annexe A), proposé seulement quand ISO 27001
     * est active et accessible à la personne.
     */
    public static function canExport(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function url(string $model): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/oscal.export.php?model=' . rawurlencode($model);
    }

    /**
     * Entrées du bouton « Exporter en OSCAL » (gabarit _oscal_export.html.twig) ; liste vide sans droit.
     *
     * @param list<string> $models
     * @return list<array{url: string, label: string, hint: string, icon: string}>
     */
    public static function menu(array $models): array
    {
        if (!self::canExport()) {
            return [];
        }
        $entries = [
            OscalBuilder::MODEL_CATALOG            => [
                __('Control catalogue', 'grcmanager'),
                __('Annex A and enabled frameworks (OSCAL catalog)', 'grcmanager'),
                'ti-books',
            ],
            OscalBuilder::MODEL_PROFILE            => [
                __('Selected controls', 'grcmanager'),
                __('Applicable controls of the SoA (OSCAL profile)', 'grcmanager'),
                'ti-filter',
            ],
            OscalBuilder::MODEL_SSP                => [
                __('Statement of Applicability', 'grcmanager'),
                __('Applicability, justification and implementation status (OSCAL system security plan)', 'grcmanager'),
                'ti-list-check',
            ],
            OscalBuilder::MODEL_ASSESSMENT_RESULTS => [
                __('Effectiveness test results', 'grcmanager'),
                __('One observation per test, one finding per tested control (OSCAL assessment results)', 'grcmanager'),
                'ti-test-pipe',
            ],
        ];
        $menu = [];
        foreach ($models as $model) {
            if (isset($entries[$model])) {
                [$label, $hint, $icon] = $entries[$model];
                $menu[] = ['url' => self::url($model), 'label' => $label, 'hint' => $hint, 'icon' => $icon];
            }
        }

        return $menu;
    }

    /**
     * Document OSCAL du modèle demandé, pour la SoA suivie par l'entité active ; null pour un modèle
     * inconnu, une SoA sans mesure, ou un profil sans aucune mesure retenue.
     *
     * @return array<string, mixed>|null
     */
    public static function build(string $model, ?int $now = null): ?array
    {
        $now ??= time();
        $entityId = EntityPerimeter::soaEntity();
        $entity = (string) Dropdown::getDropdownName('glpi_entities', $entityId);
        $controls = self::annexAControls($entityId);
        if ($controls === [] || !in_array($model, OscalBuilder::MODELS, true)) {
            return null;
        }
        $date = date('Y-m-d', $now);
        $lastModified = OscalBuilder::dateTime($now);
        $remarks = __(
            'Exported from GRC Manager for GLPI. Only the identifiers and titles shown by the plugin are included, '
                . 'never the text of the standards.',
            'grcmanager'
        );
        $catalogResource = OscalBuilder::resource(
            OscalBuilder::uuid(),
            __('Control catalogue', 'grcmanager'),
            __('OSCAL catalogue exported from the same page on the same day.', 'grcmanager'),
            OscalBuilder::filename(OscalBuilder::MODEL_CATALOG, $date)
        );

        switch ($model) {
            case OscalBuilder::MODEL_CATALOG:
                return OscalBuilder::catalog(
                    OscalBuilder::metadata(__('Control catalogue', 'grcmanager'), $date, $lastModified, $remarks),
                    self::frameworks($controls)
                );
            case OscalBuilder::MODEL_PROFILE:
                return OscalBuilder::profile(
                    OscalBuilder::metadata(
                        sprintf(
                            __('Controls selected in the Statement of Applicability of: %s', 'grcmanager'),
                            $entity
                        ),
                        $date,
                        $lastModified,
                        $remarks
                    ),
                    self::selectedCodes($controls),
                    $catalogResource
                );
            case OscalBuilder::MODEL_SSP:
                return OscalBuilder::systemSecurityPlan(
                    OscalBuilder::metadata(
                        sprintf(__('Statement of Applicability of: %s', 'grcmanager'), $entity),
                        $date,
                        $lastModified,
                        $remarks
                    ),
                    self::system($entityId, $entity),
                    self::soaControls($controls),
                    OscalBuilder::resource(
                        OscalBuilder::uuid(),
                        __('Selected controls', 'grcmanager'),
                        __('OSCAL profile exported from the same page on the same day.', 'grcmanager'),
                        OscalBuilder::filename(OscalBuilder::MODEL_PROFILE, $date)
                    ),
                    [$catalogResource]
                );
            default:
                return OscalBuilder::assessmentResults(
                    OscalBuilder::metadata(
                        sprintf(__('Effectiveness test results of: %s', 'grcmanager'), $entity),
                        $date,
                        $lastModified,
                        $remarks
                    ),
                    [
                        'title'       => __('Effectiveness tests of the controls', 'grcmanager'),
                        'description' => __(
                            'Effectiveness tests recorded for the Annex A controls of the Statement of Applicability.',
                            'grcmanager'
                        ),
                        'start'       => $lastModified,
                        'empty'       => __('No effectiveness test recorded yet', 'grcmanager'),
                    ],
                    self::tests($controls),
                    OscalBuilder::resource(
                        OscalBuilder::uuid(),
                        __('Test plan', 'grcmanager'),
                        __(
                            'The frequency, method and owner of the tests are planned on each control in GRC Manager; '
                                . 'this plan is not exported as an OSCAL assessment plan.',
                            'grcmanager'
                        )
                    )
                );
        }
    }

    /**
     * Mesures de l'Annexe A de la SoA de l'entité, dans l'ordre naturel des codes (A.5.2 avant A.5.10).
     *
     * @return list<array<string, mixed>>
     */
    private static function annexAControls(int $entityId): array
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'FROM'  => Control::getTable(),
            'WHERE' => EntityPerimeter::controlCriteria($entityId),
        ]), false);
        usort($rows, static fn (array $a, array $b): int => strnatcmp((string) $a['code'], (string) $b['code']));

        return $rows;
    }

    /**
     * Référentiels du catalogue : l'Annexe A par thème, puis les référentiels intégrés activés qui ont un
     * catalogue, puis les référentiels personnalisés activés.
     *
     * @param list<array<string, mixed>> $controls
     * @return list<array<string, mixed>>
     */
    private static function frameworks(array $controls): array
    {
        $byTheme = [];
        foreach ($controls as $row) {
            $code = (string) $row['code'];
            $byTheme[(string) $row['theme']][] = [
                'code'      => $code,
                'title'     => Control::getControlTitle($code),
                'objective' => true,
            ];
        }
        $groups = [];
        foreach (Control::getThemes() as $theme => $label) {
            if (isset($byTheme[$theme])) {
                $groups[] = ['key' => $theme, 'title' => $label, 'controls' => $byTheme[$theme]];
            }
        }
        $frameworks = [[
            'key'    => OscalBuilder::ANNEX_A,
            'title'  => FrameworkSelection::FRAMEWORKS[FrameworkSelection::ISO27001],
            'groups' => $groups,
        ]];

        $enabled = FrameworkConfig::enabled();
        foreach (FrameworkSelection::FRAMEWORKS as $key => $name) {
            if ($key === FrameworkSelection::ISO27001 || !in_array($key, $enabled, true)) {
                continue;
            }
            $measures = FrameworkCatalogMeasures::measures(
                $key,
                null,
                \GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig::perspective()
            );
            if ($measures !== []) {
                $frameworks[] = ['key' => $key, 'title' => $name, 'controls' => $measures];
            }
        }
        foreach (CustomFrameworkCatalog::all() as $key => $framework) {
            if (in_array($key, $enabled, true)) {
                $frameworks[] = [
                    'key'      => $key,
                    'title'    => $framework['label'],
                    'controls' => array_values($framework['requirements']),
                ];
            }
        }

        return $frameworks;
    }

    /**
     * Codes des mesures retenues dans la SoA (applicables, entièrement ou en partie).
     *
     * @param list<array<string, mixed>> $controls
     * @return list<string>
     */
    private static function selectedCodes(array $controls): array
    {
        $codes = [];
        foreach ($controls as $row) {
            // Partiellement applicable : retenue (seule « no » exclut la mesure).
            if ((string) $row['applicability'] !== 'no') {
                $codes[] = (string) $row['code'];
            }
        }

        return $codes;
    }

    /**
     * @return array<string, string>
     */
    private static function system(int $entityId, string $entity): array
    {
        $description = sprintf(
            __('Information security management system (ISMS) of the entity: %s', 'grcmanager'),
            $entity
        );

        return [
            'id'                         => 'glpi-entity-' . $entityId,
            'name'                       => $entity,
            'description'                => $description,
            'boundary'                   => __(
                'Scope of the ISMS (ISO/IEC 27001 clause 4.3) as documented in GRC Manager.',
                'grcmanager'
            ),
            'information_title'          => __('Information within the ISMS scope', 'grcmanager'),
            'information_description'    => __(
                'GRC Manager does not categorize information types: see the inventory of information assets.',
                'grcmanager'
            ),
            'user_title'                 => __('Users of the ISMS', 'grcmanager'),
            'component_description'      => $description,
            'implementation_description' => __(
                'Statement of Applicability: applicability, justification and implementation status of each '
                    . 'Annex A control.',
                'grcmanager'
            ),
        ];
    }

    /**
     * Lignes de la SoA prêtes pour OscalBuilder::systemSecurityPlan().
     *
     * @param list<array<string, mixed>> $controls
     * @return list<array<string, mixed>>
     */
    private static function soaControls(array $controls): array
    {
        $applicabilities = Control::getApplicabilities();
        $statuses = Control::getImplementationStatuses();
        $categories = Control::getExclusionCategories();
        $residual = Control::getResidualRiskLevels();
        $compensating = Control::compensatingCodesByControl(array_map(
            static fn (array $row): int => (int) $row['id'],
            $controls
        ));
        $lines = [];
        foreach ($controls as $row) {
            $applicability = (string) $row['applicability'];
            $status = (string) $row['implementation_status'];
            $isExclusion = SoaSelectionRules::isExclusion($applicability);
            $justification = trim((string) ($row['justification'] ?? ''));
            $statusRemarks = [];
            if ($isExclusion) {
                $category = (string) ($row['exclusion_category'] ?? '');
                if (isset($categories[$category])) {
                    $statusRemarks[] = __('Exclusion category', 'grcmanager') . ': ' . $categories[$category];
                }
                $measures = trim((string) ($row['compensating_measures'] ?? ''));
                if ($measures !== '') {
                    $statusRemarks[] = __('Compensating measures', 'grcmanager') . ': ' . $measures;
                }
            }
            $reasons = SoaSelectionRules::decodeReasons($row['selection_reasons'] ?? null);
            $remarks = [
                ($applicabilities[$applicability] ?? $applicability) . ', ' . ($statuses[$status] ?? $status) . '.',
            ];
            if ($reasons !== []) {
                $remarks[] = __('Reasons for selection', 'grcmanager') . ': '
                    . Control::selectionReasonLabels($row['selection_reasons'] ?? null) . '.';
            }
            $lines[] = [
                'code'                  => (string) $row['code'],
                'applicability'         => $applicability,
                'implementation_status' => $status,
                'description'           => $justification !== ''
                    ? $justification
                    : __('No justification recorded.', 'grcmanager'),
                'status_remarks'        => implode("\n\n", $statusRemarks),
                'remarks'               => implode("\n\n", $remarks),
                'selection_reasons'     => $reasons,
                'exclusion_category'    => $isExclusion ? (string) ($row['exclusion_category'] ?? '') : '',
                'residual_risk'         => $isExclusion && isset($residual[(string) ($row['residual_risk'] ?? '')])
                    ? (string) $row['residual_risk'] : '',
                'compensating'          => $isExclusion ? ($compensating[(int) $row['id']] ?? []) : [],
            ];
        }

        return $lines;
    }

    /**
     * Tests d'efficacité des mesures de la SoA, du plus ancien au plus récent.
     *
     * @param list<array<string, mixed>> $controls
     * @return list<array<string, mixed>>
     */
    private static function tests(array $controls): array
    {
        global $DB;

        $codes = [];
        foreach ($controls as $row) {
            $codes[(int) $row['id']] = (string) $row['code'];
        }
        $results = ControlTest::getResults();
        $timezone = date_default_timezone_get();
        $tests = [];
        foreach (
            $DB->request([
                'FROM'  => ControlTest::getTable(),
                'WHERE' => ['plugin_grcmanager_controls_id' => array_keys($codes)],
                'ORDER' => ['test_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $date = OscalBuilder::fromDate((string) $row['test_date'], $timezone);
            if ($date === null) {
                continue;
            }
            $code = $codes[(int) $row['plugin_grcmanager_controls_id']];
            $result = (string) $row['result'];
            $label = $results[$result]['label'] ?? $result;
            $comment = trim((string) ($row['comment'] ?? ''));
            $tests[] = [
                'code'                => $code,
                'title'               => Control::getControlTitle($code),
                'date'                => $date,
                'method'              => (string) $row['method'],
                'result'              => $result,
                'review_status'       => (string) ($row['review_status'] ?? ''),
                'description'         => $comment !== '' ? $comment : sprintf(
                    __('Effectiveness test of %1$s on %2$s: %3$s.', 'grcmanager'),
                    $code,
                    (string) $row['test_date'],
                    $label
                ),
                'observation_title'   => $code . ' ' . (string) $row['test_date'],
                'finding_title'       => $code . ' ' . Control::getControlTitle($code),
                'finding_description' => sprintf(
                    __('Effectiveness test of %1$s on %2$s: %3$s.', 'grcmanager'),
                    $code,
                    (string) $row['test_date'],
                    $label
                ),
                'expires'             => OscalBuilder::fromDate((string) ($row['next_test_date'] ?? ''), $timezone),
            ];
        }

        return $tests;
    }
}
