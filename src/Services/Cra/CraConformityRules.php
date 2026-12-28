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

namespace GlpiPlugin\Grcmanager\Services\Cra;

/**
 * Issue #1895 : règles de la mise en conformité d'un produit au règlement (UE) 2024/2847 : procédures
 * d'évaluation possibles selon la classe, points à vérifier, éléments de la déclaration UE de conformité,
 * durée de conservation, taux de la documentation technique.
 *
 * Articles et annexes lus le 28/12/2026 dans la version consolidée 02024R2847-20241120, la seule publiée
 * (dépôt Cellar de l'Office des publications), avec ses huit rectificatifs : aucun ne touche ces règles, en
 * dehors du nom français d'une catégorie (CraCategoryCatalog). Une modification est publiée mais n'est
 * pas encore dans la version consolidée : l'article 104 du règlement (UE) 2025/327 ajoute l'article 32,
 * paragraphe 5 bis, sur les systèmes de dossiers médicaux électroniques. Aucun acte délégué pris sur la base
 * de l'article 8, paragraphe 1, ou de l'article 27, paragraphe 9, n'a été trouvé à cette date.
 *
 * Le plugin indique ce que dit le texte ; la personne décide. Logique pure, sans GLPI.
 */
final class CraConformityRules
{
    /** Jour de la lecture des textes sur EUR-Lex, montré à l'écran. */
    public const VERIFIED_ON = '2026-12-28';

    /** Aucune catégorie des annexes III et IV ne correspond à la fonctionnalité principale. */
    public const CATEGORY_NONE = 'none';

    public const CLASS_UNDECIDED = '';
    public const CLASS_DEFAULT = 'default';
    public const CLASS_IMPORTANT_1 = 'important_1';
    public const CLASS_IMPORTANT_2 = 'important_2';
    public const CLASS_CRITICAL = 'critical';
    private const CLASSES_WITH_PROCEDURES = [
        self::CLASS_DEFAULT, self::CLASS_IMPORTANT_1, self::CLASS_IMPORTANT_2, self::CLASS_CRITICAL,
    ];

    /** Procédures de l'article 32, paragraphe 1, points a) à d), puis celle d'un autre acte de l'Union. */
    public const PROCEDURE_A = 'a';
    public const PROCEDURE_BC = 'bc';
    public const PROCEDURE_H = 'h';
    public const PROCEDURE_CERTIFICATION = 'certification';
    public const PROCEDURE_OTHER = 'other';
    public const PROCEDURES = [
        self::PROCEDURE_A, self::PROCEDURE_BC, self::PROCEDURE_H, self::PROCEDURE_CERTIFICATION,
        self::PROCEDURE_OTHER,
    ];

    /** Normes harmonisées, spécifications communes ou schémas de certification (article 32, paragraphe 2). */
    public const STANDARDS_UNKNOWN = '';
    public const STANDARDS_FULL = 'full';
    public const STANDARDS_PARTIAL = 'partial';
    public const STANDARDS_NONE = 'none';
    public const STANDARDS = [
        self::STANDARDS_UNKNOWN, self::STANDARDS_FULL, self::STANDARDS_PARTIAL, self::STANDARDS_NONE,
    ];

    /** Produit aussi soumis à la procédure d'un autre acte de l'Union. */
    public const REGIME_NONE = '';
    /** Système d'IA à haut risque : article 12, paragraphes 2 et 3. */
    public const REGIME_AI = 'ai';
    /** Système de dossiers médicaux électroniques : article 32, paragraphe 5 bis (règlement (UE) 2025/327). */
    public const REGIME_EHR = 'ehr';
    public const REGIMES = [self::REGIME_NONE, self::REGIME_AI, self::REGIME_EHR];

    public const VERDICT_ALLOWED = 'allowed';
    public const VERDICT_CONDITIONAL = 'conditional';
    public const VERDICT_REFUSED = 'refused';

    /** Motifs d'un avis sur une procédure (texte et article : CraConformity::reasonLabels()). */
    public const REASON_ANY = 'any';
    public const REASON_OPEN_SOURCE = 'open_source';
    public const REASON_STANDARDS = 'standards';
    public const REASON_STANDARDS_UNKNOWN = 'standards_unknown';
    public const REASON_NO_STANDARDS = 'no_standards';
    public const REASON_THIRD_PARTY = 'third_party';
    public const REASON_THIRD_PARTY_REQUIRED = 'third_party_required';
    public const REASON_SCHEME = 'scheme';
    public const REASON_CRITICAL_SCHEME = 'critical_scheme';
    public const REASON_CRITICAL = 'critical';
    public const REASON_REGIME_AI = 'regime_ai';
    public const REASON_REGIME_EHR = 'regime_ehr';
    public const REASON_NO_REGIME = 'no_regime';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    public const LEVEL_DANGER = 'danger';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_INFO = 'info';

    /** Une valeur parmi une liste, sinon la première (« pas encore choisi »). */
    public static function choice(mixed $value, array $choices): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return in_array($value, $choices, true) ? $value : (string) ($choices[0] ?? '');
    }

    /** Catégorie connue, « aucune », ou vide. */
    public static function category(mixed $value): string
    {
        return self::choice($value, array_merge(['', self::CATEGORY_NONE], CraCategoryCatalog::codes()));
    }

    public static function procedure(mixed $value): string
    {
        return self::choice($value, array_merge([''], self::PROCEDURES));
    }

    /**
     * Avis sur chaque procédure pour un produit classé (article 32) ; vide tant que la classe manque.
     *
     * @param array<string, mixed> $facts is_open_source, is_doc_public, standards, regime
     * @return array<string, array{verdict: string, reason: string}>
     */
    public static function procedures(string $class, array $facts): array
    {
        if (!in_array($class, self::CLASSES_WITH_PROCEDURES, true)) {
            return [];
        }
        $thirdParty = match ($class) {
            self::CLASS_DEFAULT  => [self::VERDICT_ALLOWED, self::REASON_ANY],
            // Article 32, paragraphe 4, point b) : tant que l'article 8, paragraphe 1, n'impose rien.
            self::CLASS_CRITICAL => [self::VERDICT_ALLOWED, self::REASON_CRITICAL],
            default              => [self::VERDICT_ALLOWED, self::REASON_THIRD_PARTY],
        };
        $rows = [
            self::PROCEDURE_A             => self::internalControl($class, $facts),
            self::PROCEDURE_BC            => $thirdParty,
            self::PROCEDURE_H             => $thirdParty,
            self::PROCEDURE_CERTIFICATION => [
                self::VERDICT_CONDITIONAL,
                $class === self::CLASS_CRITICAL ? self::REASON_CRITICAL_SCHEME : self::REASON_SCHEME,
            ],
        ];
        $regime = self::choice($facts['regime'] ?? '', self::REGIMES);
        if ($regime === self::REGIME_NONE) {
            $rows[self::PROCEDURE_OTHER] = [self::VERDICT_REFUSED, self::REASON_NO_REGIME];
        } else {
            $reason = $regime === self::REGIME_AI ? self::REASON_REGIME_AI : self::REASON_REGIME_EHR;
            foreach ($rows as $procedure => [$verdict]) {
                if ($verdict !== self::VERDICT_REFUSED) {
                    $rows[$procedure] = [self::VERDICT_CONDITIONAL, $reason];
                }
            }
            // Article 12, paragraphe 3 : un produit important ou critique peut rester soumis au CRA.
            $derogation = $regime === self::REGIME_AI && $class !== self::CLASS_DEFAULT;
            $rows[self::PROCEDURE_OTHER] = [
                $derogation ? self::VERDICT_CONDITIONAL : self::VERDICT_ALLOWED,
                $reason,
            ];
        }

        return array_map(static fn (array $row): array => ['verdict' => $row[0], 'reason' => $row[1]], $rows);
    }

    /**
     * Contrôle interne (module A) : toujours possible par défaut (article 32, paragraphe 1), sous condition
     * pour la classe I (paragraphe 2), exclu pour la classe II et les produits critiques (paragraphes 3 et
     * 4), sauf logiciel libre de l'annexe III dont la documentation technique est publique (paragraphe 5).
     *
     * @param array<string, mixed> $facts
     * @return array{0: string, 1: string}
     */
    private static function internalControl(string $class, array $facts): array
    {
        if ($class === self::CLASS_DEFAULT) {
            return [self::VERDICT_ALLOWED, self::REASON_ANY];
        }
        if (
            $class !== self::CLASS_CRITICAL
            && !empty($facts['is_open_source']) && !empty($facts['is_doc_public'])
        ) {
            return [self::VERDICT_ALLOWED, self::REASON_OPEN_SOURCE];
        }
        if ($class !== self::CLASS_IMPORTANT_1) {
            return [self::VERDICT_REFUSED, self::REASON_THIRD_PARTY_REQUIRED];
        }

        return match (self::choice($facts['standards'] ?? '', self::STANDARDS)) {
            self::STANDARDS_FULL    => [self::VERDICT_ALLOWED, self::REASON_STANDARDS],
            self::STANDARDS_UNKNOWN => [self::VERDICT_CONDITIONAL, self::REASON_STANDARDS_UNKNOWN],
            default                 => [self::VERDICT_REFUSED, self::REASON_NO_STANDARDS],
        };
    }

    /** Un organisme notifié intervient (annexe VIII, parties II et IV). */
    public static function needsNotifiedBody(string $procedure): bool
    {
        return in_array($procedure, [self::PROCEDURE_BC, self::PROCEDURE_H], true);
    }

    /** Un certificat ou une décision d'approbation est délivré. */
    public static function needsCertificate(string $procedure): bool
    {
        return self::needsNotifiedBody($procedure) || $procedure === self::PROCEDURE_CERTIFICATION;
    }

    private static function filled(array $fields, string $key): bool
    {
        return trim((string) ($fields[$key] ?? '')) !== '';
    }

    /**
     * La classe est-elle décidée, avec la fonctionnalité principale et le motif ?
     *
     * @param array<string, mixed> $fields
     */
    public static function isClassDecided(array $fields): bool
    {
        return self::category($fields['category'] ?? '') !== ''
            && self::filled($fields, 'core_functionality') && self::filled($fields, 'class_reason');
    }

    /**
     * Points à signaler, du plus grave au moins grave.
     *
     * @param array<string, mixed> $fields ligne de la mise en conformité, vide si elle n'existe pas
     * @param array<string, mixed> $product fiche du produit
     * @return list<array{key: string, level: string}>
     */
    public static function alerts(array $fields, array $product, string $today): array
    {
        $category = self::category($fields['category'] ?? '');
        $class = CraCategoryCatalog::classOf($category);
        $procedure = self::procedure($fields['conformity_procedure'] ?? '');
        $market = self::day($fields['market_date'] ?? null);
        $marking = self::day($fields['ce_marking_date'] ?? null);
        $expiry = self::day($fields['certificate_end_date'] ?? null);
        $approved = ($fields['status'] ?? '') === self::STATUS_APPROVED;
        $applies = CraCatalogDefaults::APPLIES_FROM;
        // Mis sur le marché avant l'application : article 69, paragraphe 2.
        $legacy = $market !== null && $market < $applies;

        $found = [];
        $verdict = self::procedures($class, $fields)[$procedure]['verdict'] ?? '';
        $found['procedure_refused'] = $verdict === self::VERDICT_REFUSED ? self::LEVEL_DANGER : null;
        // Article 13, paragraphe 12 : déclaration établie avant la mise sur le marché.
        $soon = self::daysBetween($today, $applies) <= CraRules::SOON_DAYS;
        $found['no_declaration'] = $approved || $legacy ? null : match (true) {
            $market !== null && $market <= $today => self::LEVEL_DANGER,
            $soon                                 => self::LEVEL_WARNING,
            default                               => null,
        };
        $found['declaration_outdated'] = $approved
            && self::declaredState($product) !== (string) ($fields['declared_state'] ?? '')
            ? self::LEVEL_DANGER : null;
        $found['certificate_expired'] = $expiry !== null && $expiry < $today ? self::LEVEL_DANGER : null;
        $found['marking_without_declaration'] = $marking !== null && !$approved ? self::LEVEL_DANGER : null;
        // Article 30, paragraphe 3 : marquage apposé avant la mise sur le marché.
        $found['marking_after_market'] = $marking !== null && $market !== null && $marking > $market
            ? self::LEVEL_WARNING : null;
        $found['class_undecided'] = $category === '' ? self::LEVEL_WARNING : null;
        $found['class_unexplained'] = $category !== '' && !self::isClassDecided($fields)
            ? self::LEVEL_WARNING : null;
        $found['procedure_missing'] = $category !== '' && $procedure === '' ? self::LEVEL_WARNING : null;
        $found['procedure_unexplained'] = $procedure !== '' && !self::filled($fields, 'procedure_reason')
            ? self::LEVEL_WARNING : null;
        $found['procedure_conditional'] = $verdict === self::VERDICT_CONDITIONAL ? self::LEVEL_INFO : null;
        $found['legacy'] = $legacy ? self::LEVEL_INFO : null;

        $list = [];
        foreach ([self::LEVEL_DANGER, self::LEVEL_WARNING, self::LEVEL_INFO] as $level) {
            foreach (array_keys($found, $level, true) as $key) {
                $list[] = ['key' => $key, 'level' => $level];
            }
        }

        return $list;
    }

    /**
     * Éléments de la déclaration UE de conformité encore absents (annexe V, points 1, 2, 4 et 7, et bloc
     * de signature) ; les mentions des points 3 et 5 sont écrites par le modèle.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $product
     * @return list<string>
     */
    public static function missingForDeclaration(array $fields, array $product): array
    {
        $procedure = self::procedure($fields['conformity_procedure'] ?? '');
        $missing = [];
        if (!self::filled($product, 'product_version') && !self::filled($fields, 'product_type')) {
            $missing[] = 'identification';
        }
        if (!self::isClassDecided($fields)) {
            $missing[] = 'class';
        }
        if ($procedure === '' || !self::filled($fields, 'procedure_reason')) {
            $missing[] = 'procedure';
        }
        foreach (['manufacturer_name', 'manufacturer_address'] as $field) {
            if (!self::filled($fields, $field)) {
                $missing[] = $field;
            }
        }
        if (self::needsNotifiedBody($procedure)) {
            if ((int) ($fields['suppliers_id'] ?? 0) <= 0) {
                $missing[] = 'suppliers_id';
            }
            if (!self::filled($fields, 'notified_body_number')) {
                $missing[] = 'notified_body_number';
            }
        }
        if (self::needsCertificate($procedure) && !self::filled($fields, 'certificate_number')) {
            $missing[] = 'certificate_number';
        }
        foreach (['issue_place', 'signatory_name', 'signatory_function'] as $field) {
            if (!self::filled($fields, $field)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * Identité du produit gardée à l'approbation : un changement périme la déclaration.
     *
     * @param array<string, mixed> $product
     */
    public static function declaredState(array $product): string
    {
        return (string) json_encode([
            'name'    => (string) ($product['name'] ?? ''),
            'version' => (string) ($product['product_version'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Empreinte de ce qui est affiché avant l'approbation : approuver un contenu changé entre-temps est
     * refusé.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $product
     */
    public static function fingerprint(array $fields, array $product): string
    {
        unset($fields['date_mod']);
        ksort($fields);
        $values = array_map(static fn (mixed $value): string => (string) $value, $fields);

        return hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE) . self::declaredState($product));
    }

    /**
     * Fin de la conservation de la documentation technique et de la déclaration (article 13, paragraphe
     * 13) : dix ans après la mise sur le marché ou la fin de la période de support, au plus tard des deux.
     */
    public static function keepUntil(?string $marketDate, ?string $supportEnd): ?string
    {
        $market = self::day($marketDate);
        if ($market === null) {
            return null;
        }
        $tenYears = (new \DateTimeImmutable($market))->modify('+10 years')->format('Y-m-d');

        return max($tenYears, self::day($supportEnd) ?? $tenYears);
    }

    private static function day(mixed $value): ?string
    {
        return CraRules::sanitizeDate(is_scalar($value) ? substr((string) $value, 0, 10) : '');
    }

    private static function daysBetween(string $from, string $to): int
    {
        return (int) round((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400);
    }
}
