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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\PhysicalSecurityTables;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules;
use GlpiPlugin\Grcmanager\Services\Physical\TapaRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1509 : certification TAPA FSR d'un site, tenue sur l'évaluation de sécurité physique du
 * site (onglet « TAPA FSR ») : niveau visé (A, B, C), mode de certification, version de la norme,
 * date et numéro du certificat, référentiel personnalisé où l'organisation a importé ses exigences
 * FSR. Les échéances (audits intermédiaires, ré-audit, fin de validité) sont calculées par
 * TapaRules ; l'évaluation annuelle terminée du site tient lieu d'audit intermédiaire.
 *
 * Aucun texte TAPA dans le plugin : les exigences restent dans le référentiel importé par
 * l'organisation. Onglet visible avec la norme TAPA active et l'accès à cette norme ; droits de
 * l'évaluation pour lire et modifier. La réévaluation suivante du site reprend ces réglages.
 */
final class PhysicalSecurityTapa
{
    public const TABLE = PhysicalSecurityTables::TAPA;

    /** Champs saisis, repris d'une évaluation à la suivante. */
    private const FIELDS = [
        'level', 'scheme', 'standard_version', 'certificate_date', 'certificate_number',
        'plugin_grcmanager_customframeworks_id',
    ];

    public static function isAvailable(): bool
    {
        return StandardRights::has(StandardRules::TAPA);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $assessmentId): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => [PhysicalSecurityAssessment::FK => $assessmentId],
            'LIMIT' => 1,
        ])->current();

        return $row === null ? null : $row;
    }

    /**
     * Champs à enregistrer d'après la saisie.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function fields(array $input): array
    {
        $frameworkId = max(0, (int) ($input['plugin_grcmanager_customframeworks_id'] ?? 0));
        if ($frameworkId > 0 && !(new CustomFramework())->getFromDB($frameworkId)) {
            $frameworkId = 0;
        }

        return [
            'level'              => TapaRules::normalizeLevel($input['level'] ?? ''),
            'scheme'             => TapaRules::normalizeScheme($input['scheme'] ?? ''),
            'standard_version'   => TapaRules::cleanShortText(
                $input['standard_version'] ?? '',
                TapaRules::MAX_VERSION_LENGTH
            ),
            'certificate_date'   => PhysicalSecurityRules::normalizeDate($input['certificate_date'] ?? null),
            'certificate_number' => TapaRules::cleanShortText(
                $input['certificate_number'] ?? '',
                TapaRules::MAX_NUMBER_LENGTH
            ),
            'plugin_grcmanager_customframeworks_id' => $frameworkId,
        ];
    }

    /**
     * Enregistre la certification TAPA de l'évaluation. Refusé (false) quand l'auto-certification
     * vise un autre niveau que C.
     *
     * @param array<string, mixed> $input
     */
    public static function save(PhysicalSecurityAssessment $assessment, array $input): bool
    {
        global $DB;

        $fields = self::fields($input);
        if (!TapaRules::isAllowed($fields['level'], $fields['scheme'])) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $fields['date_mod'] = $now;
        if (self::get($assessment->getID()) === null) {
            return (bool) $DB->insert(self::TABLE, $fields + [
                PhysicalSecurityAssessment::FK => $assessment->getID(),
                'date_creation'                => $now,
            ]);
        }

        return (bool) $DB->update(self::TABLE, $fields, [PhysicalSecurityAssessment::FK => $assessment->getID()]);
    }

    /** Réévaluation : certification de l'évaluation précédente du site, reprise telle quelle. */
    public static function copy(int $fromId, int $toId): void
    {
        global $DB;

        $row = self::get($fromId);
        if ($row === null || self::get($toId) !== null) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $DB->insert(self::TABLE, array_intersect_key($row, array_flip(self::FIELDS)) + [
            PhysicalSecurityAssessment::FK => $toId,
            'date_creation'                => $now,
            'date_mod'                     => $now,
        ]);
    }

    public static function purgeAssessment(int $assessmentId): void
    {
        global $DB;

        $DB->delete(self::TABLE, [PhysicalSecurityAssessment::FK => $assessmentId]);
    }

    /**
     * Dates des évaluations terminées du même site, dans la même entité.
     *
     * @return list<string>
     */
    public static function completedAssessmentDates(PhysicalSecurityAssessment $assessment): array
    {
        global $DB;

        $dates = [];
        foreach (
            $DB->request([
                'SELECT' => ['assessment_date'],
                'FROM'   => PhysicalSecurityAssessment::getTable(),
                'WHERE'  => [
                    'locations_id' => (int) $assessment->fields['locations_id'],
                    'entities_id'  => (int) $assessment->fields['entities_id'],
                    'status'       => PhysicalSecurityRules::STATUS_COMPLETED,
                    'NOT'          => ['assessment_date' => null],
                ],
            ]) as $row
        ) {
            $dates[] = (string) $row['assessment_date'];
        }

        return $dates;
    }

    /**
     * Données de l'onglet.
     *
     * @return array<string, mixed>
     */
    public static function present(PhysicalSecurityAssessment $assessment, string $today): array
    {
        $row = self::get($assessment->getID()) ?? [];
        $level = TapaRules::normalizeLevel($row['level'] ?? '');
        $scheme = TapaRules::normalizeScheme($row['scheme'] ?? '');
        $certificateDate = PhysicalSecurityRules::normalizeDate($row['certificate_date'] ?? null);
        $milestones = TapaRules::milestones($certificateDate, self::completedAssessmentDates($assessment), $today);
        $frameworkId = (int) ($row['plugin_grcmanager_customframeworks_id'] ?? 0);

        return [
            'level'              => $level,
            'scheme'             => $scheme,
            'standard_version'   => (string) ($row['standard_version'] ?? ''),
            'certificate_date'   => $certificateDate,
            'certificate_number' => (string) ($row['certificate_number'] ?? ''),
            'framework_id'       => $frameworkId,
            'expiry_date'        => TapaRules::expiryDate($certificateDate),
            'milestones'         => $milestones,
            'next'               => TapaRules::nextMilestone($milestones),
            'warnings'           => TapaRules::warnings($level, $scheme),
            'framework'          => self::frameworkSummary(
                $frameworkId,
                (int) $assessment->fields['entities_id'],
                $level
            ),
        ];
    }

    /**
     * Avancement de l'auto-évaluation du référentiel importé, pour l'entité de l'évaluation, ou null
     * (aucun référentiel choisi, ou pas le droit de lire les référentiels). Avec un niveau visé,
     * seulement les exigences qui s'appliquent à ce niveau (colonne « levels » du fichier importé).
     *
     * @return array{name: string, url: string, counts: array<string, int>, total: int, all: int,
     *     level: string}|null
     */
    private static function frameworkSummary(int $frameworkId, int $entityId, string $level): ?array
    {
        $framework = new CustomFramework();
        if ($frameworkId <= 0 || !CustomFramework::canView() || !$framework->getFromDB($frameworkId)) {
            return null;
        }
        $followed = CustomAssessment::followedEntity($frameworkId, $entityId);
        $counts = CustomAssessment::counts($frameworkId, $followed, $level);

        return [
            'name'   => (string) $framework->fields['name'],
            'url'    => CustomFramework::getFormURLWithID($frameworkId),
            'counts' => $counts,
            'total'  => array_sum($counts),
            'all'    => array_sum(CustomAssessment::counts($frameworkId, $followed)),
            'level'  => $level,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function levelLabels(): array
    {
        return [
            TapaRules::LEVEL_A => __('Level A: elevated security protection', 'grcmanager'),
            TapaRules::LEVEL_B => __('Level B: moderate security protection', 'grcmanager'),
            TapaRules::LEVEL_C => __('Level C: standard security protection', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function schemeLabels(): array
    {
        return [
            TapaRules::SCHEME_SINGLE_SITE => __(
                'Single-site certification (audit by a certification body)',
                'grcmanager'
            ),
            TapaRules::SCHEME_MULTI_SITE  => __(
                'Multi-site certification (audit by a certification body)',
                'grcmanager'
            ),
            TapaRules::SCHEME_SELF        => __('Self-certification (level C only)', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function milestoneLabels(): array
    {
        return [
            TapaRules::MILESTONE_INTERIM         => __('Interim audit, anniversary %d', 'grcmanager'),
            TapaRules::MILESTONE_RECERTIFICATION => __('Recertification audit recommended', 'grcmanager'),
            TapaRules::MILESTONE_EXPIRY          => __('End of validity of the certificate', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> libellé, classe du badge
     */
    public static function stateBadges(): array
    {
        return [
            TapaRules::STATE_DONE     => [__('Done', 'grcmanager'), 'bg-green-lt'],
            TapaRules::STATE_UPCOMING => [__('Upcoming', 'grcmanager'), 'bg-secondary-lt'],
            TapaRules::STATE_DUE_SOON => [__('Due soon', 'grcmanager'), 'bg-yellow-lt'],
            TapaRules::STATE_OVERDUE  => [__('Overdue', 'grcmanager'), 'bg-red-lt'],
        ];
    }

    public static function showForAssessment(PhysicalSecurityAssessment $assessment): void
    {
        $frameworks = [0 => \Dropdown::EMPTY_VALUE];
        if (CustomFramework::canView()) {
            foreach (CustomFramework::getList() as $row) {
                $frameworks[(int) $row['id']] = (string) $row['name'];
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/physical_security_tapa_tab.html.twig', [
            'assessment_id' => $assessment->getID(),
            'tapa'          => self::present($assessment, date('Y-m-d')),
            'can_edit'      => $assessment->can($assessment->getID(), UPDATE),
            'action'        => PhysicalSecurityAssessment::getFormURL(),
            'levels'        => ['' => \Dropdown::EMPTY_VALUE] + self::levelLabels(),
            'schemes'       => ['' => \Dropdown::EMPTY_VALUE] + self::schemeLabels(),
            'frameworks'    => $frameworks,
            'milestone_labels' => self::milestoneLabels(),
            'state_badges'  => self::stateBadges(),
            'statuses'      => CustomRequirement::getStatuses(),
            'scar_days'     => TapaRules::SCAR_MAX_DAYS,
            'scar_response_days' => TapaRules::SCAR_RESPONSE_BUSINESS_DAYS,
            'submission_days' => TapaRules::INTERIM_SUBMISSION_DAYS,
        ]);
    }
}
