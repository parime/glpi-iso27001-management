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

use GlpiPlugin\Grcmanager\Services\Standard\Sapin2Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1881 : page « Mesures Sapin II » de la rubrique « Anticorruption » : les huit mesures de
 * l'article 17, II de la loi n° 2016-1691, évaluées par entité, et les critères de l'article 17, I. Le
 * plugin rappelle ces critères mais ne dit jamais si l'organisation est concernée ni si elle respecte la
 * loi : une personne conclut, et l'écrit dans le registre des obligations. Sources : Sapin2Catalog.
 */
final class Sapin2Measures extends AntiBriberyRequirements
{
    public static function activeStandard(): string
    {
        return StandardRules::SAPIN2;
    }

    public static function catalog(): string
    {
        return Sapin2Catalog::class;
    }

    protected static function pagePath(): string
    {
        return '/plugins/grcmanager/front/sapin2measure.php';
    }

    protected static function formPath(): string
    {
        return '/plugins/grcmanager/front/sapin2measure.form.php';
    }

    public static function getTypeName($nb = 0)
    {
        return __('Sapin II measures', 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-gavel';
    }

    /** @return array<int, string> */
    public static function clauseTitles(): array
    {
        return [17 => __('Prevention and detection measures (article 17, II)', 'grcmanager')];
    }

    public static function data(mixed $selected = null): array
    {
        $data = parent::data($selected);
        foreach ($data['clauses'] as $index => $clause) {
            $data['clauses'][$index]['rows'] = array_map(self::withLaw(...), $clause['rows']);
        }
        if ($data['selected'] !== null) {
            $data['selected'] = self::withLaw($data['selected']);
        }

        return $data + [
            'notice'          => __(
                'Short summaries written by GRC Manager: only the text of the law counts. The rate sums up '
                    . 'the answers entered here. It does not say that the law applies to you, nor that you '
                    . 'comply with it. The related references are indicative.',
                'grcmanager'
            ),
            'status_hint'     => __(
                'Status chosen by the person who assesses, not by GRC Manager. "Not applicable" must be '
                    . 'justified below.',
                'grcmanager'
            ),
            'min_employees'   => Sapin2Catalog::MIN_EMPLOYEES,
            'turnover'        => Sapin2Catalog::TURNOVER_MILLIONS,
            'scope_url'       => Sapin2Catalog::SCOPE_URL,
            'guidelines_url'  => Sapin2Catalog::GUIDELINES_URL,
            'obligations_url' => ComplianceObligation::canView() ? ComplianceObligation::getSearchURL() : '',
        ];
    }

    /**
     * Numéro écrit comme dans la loi et, avec l'accès à ISO 37001, articles proches de la norme.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function withLaw(array $row): array
    {
        $code = (string) $row['code'];

        return $row + [
            'label'    => Sapin2Catalog::label($code),
            'iso37001' => StandardRights::has(StandardRules::ISO37001) ? Sapin2Catalog::iso37001($code) : [],
        ];
    }

    public static function titles(): array
    {
        return [
            '17.1' => __(
                'Have a code of conduct, in the internal rules, that defines and illustrates the behaviours to ban',
                'grcmanager'
            ),
            '17.2' => __(
                'Have an internal channel that collects reports of conduct contrary to the code',
                'grcmanager'
            ),
            '17.3' => __(
                'Map the corruption risks, rank them by activity and region, and keep the map up to date',
                'grcmanager'
            ),
            '17.4' => __(
                'Assess customers, first-tier suppliers and intermediaries in the light of the risk map',
                'grcmanager'
            ),
            '17.5' => __(
                'Have accounting controls, internal or external, that keep the books from hiding corruption',
                'grcmanager'
            ),
            '17.6' => __('Train managers and the staff most exposed to corruption risks', 'grcmanager'),
            '17.7' => __(
                'Have disciplinary rules that allow a breach of the code of conduct to be sanctioned',
                'grcmanager'
            ),
            '17.8' => __('Check and assess internally the measures put in place', 'grcmanager'),
        ];
    }
}
