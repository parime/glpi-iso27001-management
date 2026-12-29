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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;

/**
 * Issue #1890 : obligations du fournisseur et du déployeur d'un système d'IA à haut risque (règlement (UE)
 * 2024/1689, version consolidée du 27/07/2026 qui intègre le règlement (UE) 2026/1744 :
 * https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02024R1689-20260727).
 *
 * - Une obligation qui est un article du catalogue du plugin (AiActCatalogDefaults) y renvoie (`catalog`) :
 *   son intitulé et son résumé viennent de là. Les autres détaillent les articles 16 (fournisseur) et 26
 *   (déployeur), que le catalogue résume ou n'a pas : points b, e, f, g, h, i, j et l de l'article 16 avec les
 *   articles 18, 19, 20, 43, 47, 48 et 49.1 ; paragraphes 1, 2, 4 à 9 et 11 de l'article 26, article 49.3 ;
 *   articles 25.4 et 86.
 * - `screen` : obligation suivie sur un autre écran de GRC, jamais ressaisie ici.
 * - `annex3` : l'article ne vise que les systèmes de l'annexe III (articles 26.11, 27, 49 et 86).
 *
 * Date d'application : article 113, troisième alinéa, point c. Les sections 1, 2 et 3 du chapitre III
 * (articles 6 à 27) s'appliquent au 2/12/2027 pour l'annexe III et au 2/8/2028 pour l'annexe I. Les articles
 * 43 à 49, 72, 73 et 86 sont hors de ces sections, mais ne visent que des systèmes « à haut risque », dont la
 * qualification est à l'article 6 : la même date est donc affichée pour tout le système.
 *
 * Aucune conclusion automatique : l'état est choisi et justifié par une personne. PHP pur, testé unitairement.
 */
final class AiActObligationRules
{
    public const STATUS_TODO = 'todo';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_DONE = 'done';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';
    public const STATUSES = [
        self::STATUS_TODO, self::STATUS_IN_PROGRESS, self::STATUS_DONE, self::STATUS_NOT_APPLICABLE,
    ];

    /** Fondement du haut risque : annexe III (article 6.2) ou produit de l'annexe I (article 6.1). */
    public const ANNEX_III = 'annex3';
    public const ANNEX_I = 'annex1';

    /** Article 113, troisième alinéa, point c. */
    public const APPLIES = [self::ANNEX_III => '2027-12-02', self::ANNEX_I => '2028-08-02'];

    /** Conservation minimale des journaux, sauf disposition contraire du droit (articles 19.1 et 26.6). */
    public const MIN_LOG_MONTHS = 6;
    public const MAX_LOG_MONTHS = 600;

    public const SCREEN_LITERACY = 'literacy';
    public const SCREEN_INCIDENTS = 'incidents';
    public const SCREEN_IMPACT = 'impact';
    public const SCREEN_DPIA = 'dpia';
    public const SCREEN_SUPPLIER = 'supplier';

    public const ERROR_STATUS = 'status';
    public const ERROR_JUSTIFICATION = 'justification';

    private const PROVIDER = [AiSystemRules::ROLE_PROVIDER];
    private const DEPLOYER = [AiSystemRules::ROLE_DEPLOYER];
    private const BOTH = [AiSystemRules::ROLE_PROVIDER, AiSystemRules::ROLE_DEPLOYER];

    /**
     * Obligations, dans l'ordre d'affichage : rôles visés, références (article => point cité), article du
     * catalogue.
     *
     * @var array<string, array{roles: list<string>, refs: array<int|string, string>, catalog?: string,
     *     annex3?: bool, screen?: string}>
     */
    public const OBLIGATIONS = [
        'risk_management'       => ['roles' => self::PROVIDER, 'refs' => ['9' => '9'], 'catalog' => '9'],
        'data_governance'       => ['roles' => self::PROVIDER, 'refs' => ['10' => '10'], 'catalog' => '10'],
        'technical_file'        => ['roles' => self::PROVIDER, 'refs' => ['11' => '11'], 'catalog' => '11'],
        'logging'               => ['roles' => self::PROVIDER, 'refs' => ['12' => '12'], 'catalog' => '12'],
        'instructions'          => ['roles' => self::PROVIDER, 'refs' => ['13' => '13'], 'catalog' => '13'],
        'oversight_design'      => ['roles' => self::PROVIDER, 'refs' => ['14' => '14'], 'catalog' => '14'],
        'accuracy'              => ['roles' => self::PROVIDER, 'refs' => ['15' => '15'], 'catalog' => '15'],
        'identification'        => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(b)']],
        'accessibility'         => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(l)']],
        'quality_management'    => ['roles' => self::PROVIDER, 'refs' => ['17' => '17'], 'catalog' => '17'],
        'document_retention'    => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(d)', '18' => '18']],
        'provider_logs'         => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(e)', '19' => '19']],
        'conformity_assessment' => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(f)', '43' => '43']],
        'eu_declaration'        => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(g)', '47' => '47']],
        'ce_marking'            => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(h)', '48' => '48']],
        'provider_registration' => [
            'roles' => self::PROVIDER, 'refs' => ['16' => '16(i)', '49' => '49(1)'], 'annex3' => true,
        ],
        'corrective_actions'    => ['roles' => self::PROVIDER, 'refs' => ['16' => '16(j)', '20' => '20']],
        'post_market'           => ['roles' => self::PROVIDER, 'refs' => ['72' => '72'], 'catalog' => '72'],
        'use_instructions'      => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(1)']],
        'human_oversight'       => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(2)']],
        'input_data'            => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(4)']],
        'use_monitoring'        => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(5)']],
        'deployer_logs'         => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(6)']],
        'workers_information'   => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(7)']],
        'deployer_registration' => [
            'roles' => self::DEPLOYER, 'refs' => ['26' => '26(8)', '49' => '49(3)'], 'annex3' => true,
        ],
        'people_information'    => ['roles' => self::DEPLOYER, 'refs' => ['26' => '26(11)'], 'annex3' => true],
        'explanation'           => ['roles' => self::DEPLOYER, 'refs' => ['86' => '86'], 'annex3' => true],
        'transparency'          => ['roles' => self::BOTH, 'refs' => ['50' => '50'], 'catalog' => '50'],
        'literacy'              => [
            'roles' => self::BOTH, 'refs' => ['4' => '4'], 'catalog' => '4', 'screen' => self::SCREEN_LITERACY,
        ],
        'serious_incidents'     => [
            'roles'   => self::BOTH, 'refs' => ['26' => '26(5)', '73' => '73'],
            'catalog' => '73', 'screen' => self::SCREEN_INCIDENTS,
        ],
        'component_suppliers'   => [
            'roles' => self::PROVIDER, 'refs' => ['25' => '25(4)'], 'screen' => self::SCREEN_SUPPLIER,
        ],
        'rights_impact'         => [
            'roles'  => self::DEPLOYER, 'refs' => ['27' => '27'], 'catalog' => '27', 'annex3' => true,
            'screen' => self::SCREEN_IMPACT,
        ],
        'data_protection'       => [
            'roles' => self::DEPLOYER, 'refs' => ['26' => '26(9)'], 'screen' => self::SCREEN_DPIA,
        ],
    ];

    public static function sanitizeStatus(mixed $value): string
    {
        return is_string($value) && in_array($value, self::STATUSES, true) ? $value : self::STATUS_TODO;
    }

    /** Vide : fondement du haut risque pas encore précisé. */
    public static function sanitizeAnnex(mixed $value): string
    {
        return is_string($value) && isset(self::APPLIES[$value]) ? $value : '';
    }

    public static function sanitizeLogMonths(mixed $value): int
    {
        return is_numeric($value) ? max(0, min(self::MAX_LOG_MONTHS, (int) $value)) : 0;
    }

    /** Durée renseignée et inférieure à six mois : à justifier par un texte, sans conclure. */
    public static function isShortRetention(int $months): bool
    {
        return $months > 0 && $months < self::MIN_LOG_MONTHS;
    }

    /**
     * Rôles suivis : celui de la fiche, complété par ceux que la personne a cochés (un fournisseur qui utilise
     * aussi son système, un déployeur devenu fournisseur au sens de l'article 25). Un importateur ou un
     * distributeur n'en a aucun par défaut : ses obligations (articles 23 et 24) ne sont pas détaillées.
     *
     * @param array<string, mixed> $profile also_provider, also_deployer
     * @return list<string>
     */
    public static function roles(string $orgRole, array $profile): array
    {
        return array_values(array_filter(
            self::BOTH,
            static fn (string $role): bool => $role === $orgRole || !empty($profile['also_' . $role])
        ));
    }

    /**
     * Obligations des rôles : celles à suivre ici, ou celles suivies sur un autre écran.
     *
     * @param list<string> $roles
     * @return list<string>
     */
    public static function codes(array $roles, bool $elsewhere = false): array
    {
        $codes = [];
        foreach (self::OBLIGATIONS as $code => $obligation) {
            if (isset($obligation['screen']) === $elsewhere && array_intersect($obligation['roles'], $roles) !== []) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /** L'article ne vise que l'annexe III, et le système est à haut risque par l'annexe I. */
    public static function isOutsideAnnex(string $code, string $annex): bool
    {
        return $annex === self::ANNEX_I && (self::OBLIGATIONS[$code]['annex3'] ?? false);
    }

    /**
     * Article du catalogue AI Act dont l'intitulé et le résumé sont repris, null pour une obligation détaillée ici.
     *
     * @return array<string, mixed>|null
     */
    public static function catalogArticle(string $code): ?array
    {
        $number = self::OBLIGATIONS[$code]['catalog'] ?? null;

        return $number === null ? null : AiActCatalogDefaults::ARTICLES[$number];
    }

    /** « Fait » et « non applicable » sont des décisions : elles se justifient. */
    public static function check(mixed $status, string $justification): ?string
    {
        if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
            return self::ERROR_STATUS;
        }

        return !self::isOpen($status) && trim($justification) === '' ? self::ERROR_JUSTIFICATION : null;
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, [self::STATUS_TODO, self::STATUS_IN_PROGRESS], true);
    }

    /** @param array<string, mixed> $row */
    public static function isOverdue(array $row, string $today): bool
    {
        $due = AiSystemRules::sanitizeDate($row['date_due'] ?? null);

        return $due !== null && $due < $today && self::isOpen(self::sanitizeStatus($row['status'] ?? ''));
    }

    /**
     * Avancement : obligations faites parmi celles qui s'appliquent, arrondi à l'inférieur (100 % seulement
     * quand tout est fait). Null si aucune ne s'applique.
     *
     * @param list<string> $codes
     * @param array<string, array<string, mixed>> $rows obligation => ligne enregistrée
     * @return array{applicable: int, done: int, open: int, overdue: int, not_applicable: int, rate: ?int}
     */
    public static function summary(array $codes, array $rows, string $today): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $overdue = 0;
        foreach ($codes as $code) {
            $row = $rows[$code] ?? [];
            $counts[self::sanitizeStatus($row['status'] ?? '')]++;
            $overdue += self::isOverdue($row, $today) ? 1 : 0;
        }
        $applicable = count($codes) - $counts[self::STATUS_NOT_APPLICABLE];
        $done = $counts[self::STATUS_DONE];

        return [
            'applicable'     => $applicable,
            'done'           => $done,
            'open'           => $applicable - $done,
            'overdue'        => $overdue,
            'not_applicable' => $counts[self::STATUS_NOT_APPLICABLE],
            'rate'           => $applicable > 0 ? intdiv(100 * $done, $applicable) : null,
        ];
    }
}
