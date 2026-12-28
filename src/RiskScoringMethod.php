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

use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Install\RiskScoringMethodTables;
use GlpiPlugin\Grcmanager\Install\ThreatModelTables;
use GlpiPlugin\Grcmanager\RiskScoringLabels as Labels;
use GlpiPlugin\Grcmanager\Services\Risk\CvssVector;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringMethodSettings as Settings;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection;
use Html;
use Session;

/**
 * Issue #1904 : cotation d'un risque par une méthode spécialisée (CVSS 3.1 et 4.0, OWASP Risk Rating,
 * DREAD), projetée sur la matrice de l'organisation (ScoringProjection).
 *
 * Une proposition, jamais un changement automatique : le calcul est enregistré avec sa saisie, la
 * page explique les niveaux proposés, et une personne qui peut modifier le risque les applique, tels
 * quels ou modifiés avec un motif. L'application passe par Risk::update(), donc par la validation des
 * modifications de cotation (#885) quand elle est active, l'appétence et l'historique de GLPI. Les
 * calculs successifs et les décisions restent dans l'historique de la page.
 *
 * Page front/riskscoringmethod.form.php, ouverte depuis la fiche du risque (pas un onglet de plus).
 * Droits : lecture du risque (rubrique et entité) pour consulter, modification pour calculer et
 * appliquer.
 */
final class RiskScoringMethod
{
    public const STATUS_PROPOSED = 'proposed';
    public const STATUS_APPLIED = 'applied';
    public const STATUS_REQUESTED = 'requested';

    /** Calculs affichés au plus dans l'historique. */
    public const MAX_HISTORY = 20;

    private const TEXT_MAX_LENGTH = 5000;

    public static function getURL(int $riskId, string $method = '', string $cve = ''): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/riskscoringmethod.form.php?' . http_build_query(
            array_filter(['risks_id' => $riskId, 'method' => $method, 'cve' => $cve])
        );
    }

    public static function canEdit(Risk $risk): bool
    {
        return !$risk->isNewItem() && (bool) $risk->can($risk->getID(), UPDATE);
    }

    // ------------------------------------------------------------------------------------------
    // Données.
    // ------------------------------------------------------------------------------------------

    /**
     * Calculs d'un risque, le plus récent d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function assessments(int $riskId, int $limit = self::MAX_HISTORY): array
    {
        global $DB;

        if ($riskId <= 0 || !$DB->tableExists(RiskScoringMethodTables::ASSESSMENTS)) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => RiskScoringMethodTables::ASSESSMENTS,
                'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
                'ORDER' => 'id DESC',
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<mixed> */
    private static function decode(mixed $json): array
    {
        $value = json_decode((string) $json, true);

        return is_array($value) ? $value : [];
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, self::TEXT_MAX_LENGTH) : '';
    }

    /**
     * Niveaux proposés aujourd'hui pour un résultat, avec la matrice et les correspondances actuelles.
     *
     * @param array{likelihood: float|null, impact: float, threat: string} $result
     * @return array{probability: string, impact: string}
     */
    public static function project(string $method, array $result): array
    {
        return ScoringProjection::project($method, $result, RiskMatrixConfig::size(), Settings::mapping(...));
    }

    /**
     * Enregistre un calcul ; la cotation du risque ne change pas.
     *
     * @param array<mixed> $input vecteur (« vector ») ou notes, « justification » et « cve » facultatifs
     * @return string '' si enregistré, sinon la raison du refus ('denied', 'disabled' ou celle de
     *                ScoringProjection::evaluate())
     */
    public static function calculate(Risk $risk, string $method, array $input): string
    {
        global $DB;

        if (!self::canEdit($risk)) {
            return 'denied';
        }
        if (!Settings::isEnabled($method)) {
            return 'disabled';
        }
        $result = ScoringProjection::evaluate($method, $input);
        if (is_string($result)) {
            return $result;
        }
        $proposed = self::project($method, $result);
        // La CVE n'est gardée comme source que si le vecteur est bien celui qui est connu pour elle.
        $cve = strtoupper(self::text($input['cve'] ?? ''));
        $isSource = $method === ScoringProjection::CVSS && $cve !== ''
            && self::vectorOfCve($cve) === $result['inputs']['vector'];
        $DB->insert(RiskScoringMethodTables::ASSESSMENTS, [
            'plugin_grcmanager_risks_id' => $risk->getID(),
            'method'               => $method,
            'inputs'               => (string) json_encode($result['inputs']),
            'result'               => (string) json_encode(array_diff_key($result, ['inputs' => true])),
            'justification'        => self::text($input['justification'] ?? ''),
            'source'               => $isSource ? $cve : '',
            'status'               => self::STATUS_PROPOSED,
            'proposed_probability' => $proposed['probability'],
            'proposed_impact'      => $proposed['impact'],
            'users_id'             => (int) Session::getLoginUserID(),
            'date_creation'        => self::now(),
        ]);

        return '';
    }

    /**
     * Applique au risque les niveaux choisis à partir du dernier calcul.
     *
     * @return string 'applied', 'requested' (envoyé en validation), 'reason' (niveau différent de la
     *                proposition sans motif), 'changed' (ce calcul n'est plus le dernier, ou il est déjà
     *                appliqué), 'pending' (une modification attend déjà sa validation), 'invalid',
     *                'denied' ou 'failed'
     */
    public static function apply(
        Risk $risk,
        int $assessmentId,
        string $probability,
        string $impact,
        string $reason
    ): string {
        global $DB;

        if (!self::canEdit($risk)) {
            return 'denied';
        }
        $latest = self::assessments($risk->getID(), 1)[0] ?? null;
        if (
            $latest === null || (int) $latest['id'] !== $assessmentId
            || (string) $latest['status'] !== self::STATUS_PROPOSED
        ) {
            return 'changed';
        }
        $method = (string) $latest['method'];
        $result = ScoringProjection::evaluate($method, self::decode($latest['inputs']));
        $size = RiskMatrixConfig::size();
        if (
            is_string($result) || !Settings::isEnabled($method)
            || !in_array($probability, RiskScale::probabilityKeys($size), true)
            || !in_array($impact, RiskScale::impactKeys($size), true)
        ) {
            return 'invalid';
        }
        $proposed = self::project($method, $result);
        $reason = self::text($reason);
        $differs = $impact !== $proposed['impact']
            || ($proposed['probability'] !== '' && $probability !== $proposed['probability']);
        if ($differs && $reason === '') {
            return 'reason';
        }
        $unchanged = (string) $risk->fields['probability'] === $probability
            && (string) $risk->fields['impact'] === $impact;
        if (
            !$unchanged && RatingApprovalSettings::isEnabled()
            && RiskRatingRequest::pendingForRisk($risk->getID()) !== null
        ) {
            return 'pending';
        }
        if (!$unchanged && !self::updateRisk($risk, $method, $probability, $impact, $reason)) {
            return 'failed';
        }
        $isApplied = (string) $risk->fields['probability'] === $probability
            && (string) $risk->fields['impact'] === $impact;
        if (!$isApplied && RiskRatingRequest::pendingForRisk($risk->getID()) === null) {
            return 'failed';
        }
        $status = $isApplied ? self::STATUS_APPLIED : self::STATUS_REQUESTED;
        $DB->update(RiskScoringMethodTables::ASSESSMENTS, [
            'status'               => $status,
            'proposed_probability' => $proposed['probability'],
            'proposed_impact'      => $proposed['impact'],
            'retained_probability' => $probability,
            'retained_impact'      => $impact,
            'reason'               => $reason,
            'users_id_decision'    => (int) Session::getLoginUserID(),
            'date_decision'        => self::now(),
        ], ['id' => $assessmentId]);

        return $status;
    }

    /** Met à jour la cotation du risque, puis le relit. */
    private static function updateRisk(
        Risk $risk,
        string $method,
        string $probability,
        string $impact,
        string $reason
    ): bool {
        $comment = sprintf(__('Rating method: %s.', 'grcmanager'), Labels::methods()[$method]);
        $updated = $risk->update([
            'id'                    => $risk->getID(),
            'probability'           => $probability,
            'impact'                => $impact,
            '_rating_change_reason' => trim($comment . ' ' . $reason),
        ]);

        return $updated && $risk->getFromDB($risk->getID());
    }

    /** Le risque est effacé définitivement : ses calculs aussi (Risk::post_purgeItem()). */
    public static function forgetRisk(int $riskId): void
    {
        global $DB;

        if ($DB->tableExists(RiskScoringMethodTables::ASSESSMENTS)) {
            $DB->delete(RiskScoringMethodTables::ASSESSMENTS, ['plugin_grcmanager_risks_id' => $riskId]);
        }
    }

    // ------------------------------------------------------------------------------------------
    // Préremplissage.
    // ------------------------------------------------------------------------------------------

    /**
     * Vecteur CVSS déjà connu d'une CVE (enrichissement NVD de la veille), vide sans le droit de lire
     * les vulnérabilités du parc, si la CVE est inconnue ou si sa version n'est pas prise en charge.
     */
    public static function vectorOfCve(string $cve): string
    {
        global $DB;

        if (!ParkVulnerability::canView() || preg_match('/^CVE-\d{4}-\d{4,}$/D', $cve) !== 1) {
            return '';
        }
        $row = $DB->request([
            'SELECT' => ['cvss_vector'],
            'FROM'   => 'glpi_plugin_grcmanager_cveenrichments',
            'WHERE'  => ['cve_id' => $cve],
            'LIMIT'  => 1,
        ])->current();
        $vector = is_array($row) ? (string) $row['cvss_vector'] : '';

        return is_array(CvssVector::parse($vector)) ? $vector : '';
    }

    /**
     * Menaces STRIDE liées au risque, dans les applications que la personne peut lire.
     *
     * @return list<string> « composant : catégorie - description »
     */
    public static function linkedThreats(int $riskId): array
    {
        global $DB;

        if (!ThreatModel::canView() || !$DB->tableExists(ThreatModelTables::THREATS)) {
            return [];
        }
        $categories = ThreatModel::categoryLabels();
        $threats = [];
        foreach (
            $DB->request([
                'FROM'  => ThreatModelTables::THREATS,
                'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
                'ORDER' => 'id',
            ]) as $row
        ) {
            if (ThreatModel::canUseApplication((int) $row['appliances_id'])) {
                $threats[] = $row['component'] . ' - ' . ($categories[$row['category']] ?? $row['category'])
                    . ' - ' . $row['description'];
            }
        }

        return $threats;
    }

    // ------------------------------------------------------------------------------------------
    // Affichage.
    // ------------------------------------------------------------------------------------------

    /**
     * Variables de la fiche du risque (_risk_scoring_method_fields.html.twig), null si aucune méthode
     * n'est activée et qu'aucun calcul n'existe.
     *
     * @return array{scoring_method: array<string, mixed>|null}
     */
    public static function formData(Risk $risk, bool $isNew): array
    {
        $latest = $isNew ? null : self::assessments($risk->getID(), 1)[0] ?? null;
        if ($isNew || (Settings::methods() === [] && $latest === null)) {
            return ['scoring_method' => null];
        }

        return ['scoring_method' => [
            'url'    => self::getURL($risk->getID()),
            'latest' => $latest === null ? null : self::presentRow($latest),
        ]];
    }

    /**
     * Ligne de l'historique, telle qu'enregistrée.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function presentRow(array $row): array
    {
        $result = self::decode($row['result']);
        $levels = static function (string $prefix) use ($row): string {
            $size = RiskMatrixConfig::size();
            $probability = (string) $row[$prefix . '_probability'];
            $impact = (string) $row[$prefix . '_impact'];
            if ($impact === '') {
                return '';
            }

            return sprintf(
                __('Probability: %1$s, impact: %2$s', 'grcmanager'),
                $probability === '' ? __('not proposed', 'grcmanager')
                    : Risk::getProbabilities()[RiskScale::fold('probability', $probability, $size)] ?? $probability,
                Risk::getImpacts()[RiskScale::fold('impact', $impact, $size)] ?? $impact
            );
        };
        $status = (string) $row['status'];

        return [
            'method'        => Labels::methods()[$row['method']] ?? (string) $row['method'],
            'result'        => self::resultLabel((string) $row['method'], $result),
            'proposed'      => $levels('proposed'),
            'retained'      => $levels('retained'),
            'status'        => $status,
            'status_label'  => Labels::statuses()[$status] ?? $status,
            'justification' => (string) $row['justification'],
            'reason'        => (string) $row['reason'],
            'source'        => (string) $row['source'],
            'vector'        => (string) (self::decode($row['inputs'])['vector'] ?? ''),
            'user'          => getUserName((int) $row['users_id']),
            'date'          => Html::convDateTime($row['date_creation']),
            'decided_by'    => (int) $row['users_id_decision'] > 0 ? getUserName((int) $row['users_id_decision']) : '',
            'decided_on'    => $row['date_decision'] === null ? '' : Html::convDateTime($row['date_decision']),
        ];
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * Résultat de la méthode, dans ses propres termes.
     *
     * @param array<mixed> $result
     */
    private static function resultLabel(string $method, array $result): string
    {
        $severity = Labels::severities()[(string) ($result['severity'] ?? '')] ?? '';

        return match ($method) {
            ScoringProjection::CVSS => sprintf(
                __('CVSS %1$s (%2$s): %3$s, severity: %4$s', 'grcmanager'),
                (string) ($result['details']['version'] ?? ''),
                (string) ($result['details']['groups'] ?? ''),
                number_format((float) ($result['score'] ?? 0), 1, '.', ''),
                $severity
            ),
            ScoringProjection::OWASP => sprintf(
                __('Likelihood %1$s, impact %2$s, severity: %3$s', 'grcmanager'),
                self::number((float) ($result['likelihood'] ?? 0)),
                self::number((float) ($result['impact'] ?? 0)),
                $severity
            ),
            default => sprintf(
                __('Total %1$d out of 15, severity: %2$s', 'grcmanager'),
                (int) ($result['score'] ?? 0),
                $severity
            ),
        };
    }

    /**
     * Explication de la projection, une phrase par axe.
     *
     * @param array{likelihood: float|null, impact: float, threat: string, details: array<string, string>} $result
     * @param array{probability: string, impact: string} $proposed
     * @return list<string>
     */
    private static function explanation(string $method, array $result, array $proposed): array
    {
        $size = RiskMatrixConfig::size();
        $axis = static function (string $key, float $value, int $levels, string $sentence, string $level): string {
            $scale = ScoringProjection::SCALES[$key];

            return sprintf(
                $sentence,
                self::number($value),
                self::number($scale['min']),
                self::number($scale['max']),
                $level,
                implode(' ; ', array_map(
                    static fn (float|int $threshold): string => self::number((float) $threshold),
                    Settings::mapping($key, $levels)
                ))
            );
        };
        $probability = Risk::getProbabilities()[$proposed['probability']] ?? '';
        $lines = [];
        if ($result['likelihood'] !== null) {
            $lines[] = $axis(
                $method . '_likelihood',
                $result['likelihood'],
                RiskScale::probabilityLevels($size),
                // Moyenne, bornes de l'échelle, niveau, seuils.
                __(
                    'Likelihood: average %1$s on a scale from %2$s to %3$s, level "%4$s" (next level from: %5$s).',
                    'grcmanager'
                ),
                $probability
            );
        } elseif ($proposed['probability'] !== '') {
            $lines[] = sprintf(
                __('Likelihood: exploit maturity "%1$s", level "%2$s".', 'grcmanager'),
                Labels::threats()[$result['threat']] ?? '',
                $probability
            );
        } else {
            $lines[] = __(
                'Likelihood: the vector does not give the exploit maturity (metric E), so nothing is proposed. The '
                    . 'current level of the risk is kept: judge it yourself.',
                'grcmanager'
            );
        }
        $lines[] = $axis(
            $method . '_impact',
            $result['impact'],
            RiskScale::impactLevels($size),
            __(
                'Impact: value %1$s on a scale from %2$s to %3$s, level "%4$s" (next level from: %5$s).',
                'grcmanager'
            ),
            Risk::getImpacts()[$proposed['impact']] ?? ''
        );
        if ($method === ScoringProjection::CVSS) {
            $lines[] = __(
                'The impact uses the severity without the threat metrics, so that the exploit maturity does not '
                    . 'count twice.',
                'grcmanager'
            );
        } elseif ($method === ScoringProjection::OWASP) {
            $lines[] = ($result['details']['impact_group'] ?? '') === 'business'
                ? __('The impact is the average of the business factors.', 'grcmanager')
                : __(
                    'The impact is the average of the technical factors: the business impact is not rated.',
                    'grcmanager'
                );
        }

        return $lines;
    }

    /**
     * Proposition du dernier calcul, recalculée avec les réglages actuels ; null si rien n'est à décider.
     *
     * @param array<string, mixed>|null $latest
     * @return array<string, mixed>|null
     */
    private static function proposal(Risk $risk, ?array $latest): ?array
    {
        if ($latest === null || (string) $latest['status'] !== self::STATUS_PROPOSED) {
            return null;
        }
        $method = (string) $latest['method'];
        $result = ScoringProjection::evaluate($method, self::decode($latest['inputs']));
        if (is_string($result) || !Settings::isEnabled($method)) {
            return null;
        }
        $proposed = self::project($method, $result);
        $probability = $proposed['probability'] !== ''
            ? $proposed['probability'] : (string) $risk->fields['probability'];

        return [
            'id'          => (int) $latest['id'],
            'method'      => Labels::methods()[$method],
            'result'      => self::resultLabel($method, $result),
            'vector'      => (string) ($result['inputs']['vector'] ?? ''),
            'explanation' => self::explanation($method, $result, $proposed),
            'probability' => $probability,
            'impact'      => $proposed['impact'],
            'badge'       => Risk::riskLevelBadgeData(
                RiskMatrixConfig::scoring()->level($probability, $proposed['impact'])
            ),
        ];
    }

    /**
     * Variables de la page (risk_scoring_method.html.twig).
     *
     * @param array<mixed> $posted saisie refusée, à garder dans la grille avec l'erreur affichée
     * @return array<string, mixed>
     */
    public static function pageData(
        Risk $risk,
        string $method,
        string $cve = '',
        string $error = '',
        array $posted = []
    ): array {
        $riskId = $risk->getID();
        $methods = array_intersect_key(Labels::methods(), array_flip(Settings::methods()));
        $rows = self::assessments($riskId);
        $latest = $rows[0] ?? null;
        if (!isset($methods[$method])) {
            $method = isset($methods[$latest['method'] ?? '']) ? $latest['method'] : (string) array_key_first($methods);
        }
        // Grille préremplie avec le dernier calcul de la même méthode.
        $values = [];
        foreach ($rows as $row) {
            if ($row['method'] === $method) {
                $values = self::decode($row['inputs']);
                break;
            }
        }
        $cve = strtoupper(trim($cve));
        $vector = $cve !== '' ? self::vectorOfCve($cve) : '';
        if ($vector !== '') {
            $values = ['vector' => $vector];
        }
        if ($error !== '') {
            $values = array_filter($posted, is_string(...));
        }
        $threats = $method === ScoringProjection::CVSS ? [] : self::linkedThreats($riskId);

        return [
            'risk_id'       => $riskId,
            'title'         => (string) $risk->fields['title'],
            'risk_url'      => Risk::getFormURLWithID($riskId),
            'action'        => self::getURL($riskId),
            'csrf_token'    => Csrf::token(),
            'can_edit'      => self::canEdit($risk),
            'current'       => [
                'badge'       => Risk::riskLevelBadgeData((string) $risk->fields['risk_level']),
                'probability' => Risk::getProbabilities()[$risk->fields['probability']] ?? '',
                'impact'      => Risk::getImpacts()[$risk->fields['impact']] ?? '',
            ],
            'methods'       => array_map(
                static fn (string $key, string $label): array => [
                    'key' => $key, 'label' => $label, 'url' => self::getURL($riskId, $key),
                ],
                array_keys($methods),
                $methods
            ),
            'method'        => $method,
            'limits'        => $method === '' ? '' : Labels::limits($method),
            'reference'     => $method === '' ? '' : Labels::reference($method),
            'grid'          => Labels::grid($method),
            'values'        => $values,
            'error'         => $error,
            'justification' => $error !== '' ? (string) ($values['justification'] ?? '') : implode("\n", $threats),
            'cve'           => $cve,
            'cve_allowed'   => ParkVulnerability::canView(),
            'cve_unknown'   => $cve !== '' && $vector === '' && $error === '',
            'threats'       => $threats,
            'proposal'      => self::proposal($risk, $latest),
            'probabilities' => Risk::getProbabilities(),
            'impacts'       => Risk::getImpacts(),
            'approval'      => RatingApprovalSettings::isEnabled(),
            'history'       => array_map(self::presentRow(...), $rows),
        ];
    }

    /** Message affiché après l'application (apply()). */
    public static function outcomeMessage(string $outcome): string
    {
        return match ($outcome) {
            'applied' => __('The rating of the risk is up to date.', 'grcmanager'),
            'reason'  => __(
                'The levels chosen differ from the proposal: give the reason, it is kept in the history.',
                'grcmanager'
            ),
            'changed' => __('This calculation is no longer the latest one: check the page again.', 'grcmanager'),
            'pending' => __(
                'A rating change is already awaiting validation: the proposal can be applied once it is closed.',
                'grcmanager'
            ),
            default   => __('The rating of the risk was not changed.', 'grcmanager'),
        };
    }
}
