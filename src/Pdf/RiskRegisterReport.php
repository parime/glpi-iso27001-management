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

namespace GlpiPlugin\Grcmanager\Pdf;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\LinkedItems;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskCategory;
use GlpiPlugin\Grcmanager\RiskEffectiveness;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\RiskTreatmentItem;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use Html;
use User;

/**
 * Issue #1234 : lignes du PDF « Registre des risques » (front/risk.report.php). En plus du risque
 * initial : risque résiduel, niveau cible, appétence et tolérance applicables (taxonomie #1181),
 * position enregistrée par rapport à l'appétence (colonne appetite_position, calculée par
 * Risk::applyAppetite()) et acceptations formelles (#378, #1182). Aucun recalcul : les libellés et
 * les états viennent des classes qui les définissent déjà. Une valeur absente reste une chaîne vide.
 */
final class RiskRegisterReport
{
    /** Lignes d'une partie du PDF (parts()). */
    public const PART_LINES = 100;

    /**
     * Risques des entités de la session, triés par titre.
     *
     * @return array{risks: list<array<string, string>>, accepted: list<array<string, string>>}
     */
    public static function build(): array
    {
        global $DB;

        $risks    = [];
        $accepted = [];
        $rows = iterator_to_array($DB->request([
            'FROM'  => Risk::getTable(),
            // Issue #536 : risques des entités de la session.
            'WHERE' => EntityPerimeter::criteria(Risk::getTable()),
            'ORDER' => 'title ASC',
        ]), false);
        $linked = (new LinkedItems())->load(User::class, array_column($rows, 'users_id'));
        $plans = RiskTreatmentAction::getActionsForRisks(array_map('intval', array_column($rows, 'id')));
        foreach ($rows as $row) {
            $line    = self::row($row, $linked, $plans[(int) $row['id']] ?? []);
            $risks[] = $line;
            if ((string) $row['treatment'] === 'accept') {
                $accepted[] = self::acceptance($row, $line);
            }
        }

        return ['risks' => $risks, 'accepted' => $accepted];
    }

    /**
     * Rapport en parties successives d'un même PDF (PdfRenderer::renderPartsToPdf()) : un registre de
     * plusieurs milliers de risques en une seule partie dépassait la mémoire de PHP. Jusqu'à PART_LINES
     * risques, deux parties : le tableau, puis les acceptations (qui commençaient déjà une page).
     *
     * @param array<string, mixed> $context variables du gabarit, risks et accepted compris
     * @return non-empty-list<string>
     */
    public static function parts(array $context): array
    {
        $risks = array_chunk($context['risks'], self::PART_LINES) ?: [[]];
        $accepted = array_chunk($context['accepted'], self::PART_LINES) ?: [[]];
        $pages = array_merge(
            array_map(static fn (array $rows): array => ['risks' => $rows, 'accepted' => null], $risks),
            array_map(static fn (array $rows): array => ['risks' => null, 'accepted' => $rows], $accepted)
        );
        $parts = [];
        foreach ($pages as $index => $page) {
            $parts[] = TemplateRenderer::getInstance()->render(
                '@grcmanager/pdf/risk_register_report.html.twig',
                $page + ['first_part' => $index === 0, 'last_part' => $index === count($pages) - 1] + $context
            );
        }

        return $parts;
    }

    /**
     * Une ligne du tableau détaillé.
     *
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>>|null $actions actions du risque déjà lues, null pour les lire
     * @return array<string, string>
     */
    public static function row(array $row, ?LinkedItems $linked = null, ?array $actions = null): array
    {
        $linked ??= new LinkedItems();
        $levels        = Risk::getRiskLevels();
        // Issue #706 : libellés de l'échelle configurée, toutes tailles confondues pour qu'une valeur
        // d'une autre taille reste lisible.
        $probabilities = Risk::getProbabilities(5);
        $impacts       = Risk::getImpacts(5);
        $category      = (string) $row['category'];
        $nodeId        = (int) ($row['plugin_grcmanager_riskcategories_id'] ?? 0);
        $effective     = RiskCategory::effective($category, $nodeId);
        $position      = (string) ($row['appetite_position'] ?? '');

        return [
            'title'                => (string) $row['title'],
            'category'             => Risk::getCategories()[$category] ?? $category,
            'subcategory'          => $nodeId > 0 && RiskCategory::isSubcategory($nodeId)
                ? RiskCategory::pathLabel($nodeId) : '',
            'probability'          => self::label($probabilities, $row['probability'] ?? ''),
            'impact'               => self::label($impacts, $row['impact'] ?? ''),
            'risk_level_key'       => (string) ($row['risk_level'] ?? ''),
            'risk_level'           => self::label($levels, $row['risk_level'] ?? ''),
            'residual_probability' => self::label($probabilities, $row['residual_probability'] ?? ''),
            'residual_impact'      => self::label($impacts, $row['residual_impact'] ?? ''),
            'residual_level_key'   => (string) ($row['residual_level'] ?? ''),
            'residual_level'       => self::label($levels, $row['residual_level'] ?? ''),
            'target_level_key'     => (string) ($row['target_level'] ?? ''),
            'target_level'         => self::label($levels, $row['target_level'] ?? ''),
            'appetite'             => $effective['defined'] ? self::label($levels, $effective['appetite']) : '',
            'tolerance'            => $effective['defined'] ? self::label($levels, $effective['tolerance']) : '',
            // Sans appétence définie, la case reste vide plutôt que d'afficher un repère.
            'position_key'         => $position === RiskAppetiteRules::UNDEFINED ? '' : $position,
            'position'             => $position === '' || $position === RiskAppetiteRules::UNDEFINED
                ? '' : (RiskAppetite::getPositions()[$position] ?? ''),
            'treatment'            => self::label(Risk::getTreatments(), $row['treatment'] ?? ''),
            'status'               => self::label(Risk::getStatuses(), $row['status'] ?? ''),
            'owner'                => $linked->userName((int) ($row['users_id'] ?? 0)),
            'review_date'          => !empty($row['review_date']) ? (string) Html::convDate($row['review_date']) : '',
            // Issue #1200 : avancement du plan et éléments liés (projets, politiques, procédures).
            'plan'                 => RiskTreatmentItem::planSummary((int) $row['id'], $actions),
        ];
    }

    /**
     * Une ligne de la section « acceptations » : qui, quand, justification, expiration, état.
     *
     * @param array<string, mixed>  $row
     * @param array<string, string> $line ligne déjà calculée par row()
     * @return array<string, string>
     */
    public static function acceptance(array $row, array $line): array
    {
        $signedBy = (int) ($row['users_id_acceptance'] ?? 0);
        $style    = RiskEffectiveness::acceptanceStyle(RiskEffectiveness::acceptanceState($row));
        $date     = (string) ($row['date_acceptance'] ?? '');
        $expiry   = (string) ($row['date_acceptance_expiry'] ?? '');
        $residual = $line['residual_level_key'] !== '';

        return [
            'title'          => $line['title'],
            // Niveau retenu pour l'appétence (Risk::appetiteLevel()) : le résiduel, sinon l'initial.
            'level_key'      => $residual ? $line['residual_level_key'] : $line['risk_level_key'],
            'level'          => $residual ? $line['residual_level'] : $line['risk_level'],
            'position_key'   => $line['position_key'],
            'position'       => $line['position'],
            'accepted_by'    => $signedBy > 0 ? getUserName($signedBy) : '',
            'management'     => (int) ($row['is_direction_acceptance'] ?? 0) === 1 ? '1' : '',
            'accepted_on'    => $date !== '' ? (string) Html::convDateTime($date) : '',
            'justification'  => (string) ($row['justification'] ?? ''),
            'expiry'         => $expiry !== '' ? (string) Html::convDate($expiry) : '',
            'state'          => $style['label'] ?? '',
        ];
    }

    /**
     * @param array<int|string, string> $labels
     */
    private static function label(array $labels, mixed $value): string
    {
        $value = (string) ($value ?? '');
        if ($value === '') {
            return '';
        }

        return $labels[$value] ?? $value;
    }
}
