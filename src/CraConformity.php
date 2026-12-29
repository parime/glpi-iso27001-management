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
use GlpiPlugin\Grcmanager\Install\CraConformityTables as Tables;
use GlpiPlugin\Grcmanager\Services\Cra\CraCategoryCatalog as Categories;
use GlpiPlugin\Grcmanager\Services\Cra\CraConformityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Traits\CraProductTabTrait;
use Html;
use Log;
use Session;
use Supplier;

/**
 * Issue #1895 : onglet « Classe et procédure » d'un produit du Cyber Resilience Act : fonctionnalité
 * principale, classe (annexes III et IV) et procédure d'évaluation de la conformité (article 32), avec
 * l'avis du plugin et l'article qui le fonde. La personne décide : un choix contraire à l'avis est enregistré
 * et signalé, et chaque décision motivée est gardée avec son auteur et sa date.
 *
 * Droits et entité du produit. Rien n'est envoyé à une autorité.
 */
final class CraConformity extends CommonGLPI
{
    use CraProductTabTrait;

    /** Champs de texte du formulaire, avec leur longueur. */
    private const TEXTS = [
        'core_functionality' => 5000, 'class_reason' => 5000, 'standards_references' => 5000,
        'procedure_reason' => 5000, 'notified_body_number' => 16, 'certificate_number' => 100,
    ];

    public static function getTypeName($nb = 0)
    {
        return __('Class and procedure', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-route';
    }

    /** Adresse d'envoi des trois onglets de la mise en conformité. */
    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/craconformity.form.php';
    }

    private static function showHelp(): void
    {
        PageHelp::show('craconformity');
    }

    private static function template(): string
    {
        return '@grcmanager/cra_conformity_tab.html.twig';
    }

    private static function tabCount(int $productId): int
    {
        return count(self::decisions($productId));
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, array{label: string, class: string}> */
    public static function classLabels(): array
    {
        return [
            Rules::CLASS_UNDECIDED   => [
                'label' => __('Class not decided', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
            ],
            Rules::CLASS_DEFAULT     => [
                'label' => __('Default category', 'grcmanager'),
                'class' => 'bg-green-subtle text-green-emphasis',
            ],
            Rules::CLASS_IMPORTANT_1 => [
                'label' => __('Important, class I', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
            ],
            Rules::CLASS_IMPORTANT_2 => [
                'label' => __('Important, class II', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
            ],
            Rules::CLASS_CRITICAL    => [
                'label' => __('Critical', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function procedureLabels(): array
    {
        return [
            Rules::PROCEDURE_A             => __('Internal control (module A)', 'grcmanager'),
            Rules::PROCEDURE_BC            => __(
                'EU-type examination, then conformity to type (modules B and C)',
                'grcmanager'
            ),
            Rules::PROCEDURE_H             => __('Full quality assurance (module H)', 'grcmanager'),
            Rules::PROCEDURE_CERTIFICATION => __('European cybersecurity certification scheme', 'grcmanager'),
            Rules::PROCEDURE_OTHER         => __('Procedure of another EU act', 'grcmanager'),
        ];
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    private static function verdictLabels(): array
    {
        return [
            Rules::VERDICT_ALLOWED     => [
                'label' => __('Possible', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::VERDICT_CONDITIONAL => [
                'label' => __('Under conditions', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-help-circle',
            ],
            Rules::VERDICT_REFUSED     => [
                'label' => __('Not possible', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-circle-x',
            ],
        ];
    }

    /** @return array<string, string> motif de chaque avis, avec l'article qui le fonde */
    private static function reasonLabels(): array
    {
        return [
            Rules::REASON_ANY                  => __(
                'The product is in no category of Annexes III and IV: the manufacturer chooses freely (Article 32(1)).',
                'grcmanager'
            ),
            Rules::REASON_OPEN_SOURCE          => __(
                'Free and open-source software of Annex III whose technical documentation is public: every '
                    . 'procedure of Article 32(1) is open (Article 32(5)).',
                'grcmanager'
            ),
            Rules::REASON_STANDARDS            => __(
                'Harmonised standards, common specifications or certification schemes fully applied: internal '
                    . 'control stays possible (Article 32(2)). They must cover at least the risks of the core '
                    . 'functionality.',
                'grcmanager'
            ),
            Rules::REASON_STANDARDS_UNKNOWN    => __(
                'Possible only if harmonised standards, common specifications or certification schemes are fully '
                    . 'applied (Article 32(2)): say it above.',
                'grcmanager'
            ),
            Rules::REASON_NO_STANDARDS         => __(
                'Class I without harmonised standards, common specifications or certification schemes fully '
                    . 'applied: a notified body is needed (Article 32(2)).',
                'grcmanager'
            ),
            Rules::REASON_THIRD_PARTY          => __(
                'Assessment by a notified body, open to important products (Article 32(2) and (3)).',
                'grcmanager'
            ),
            Rules::REASON_THIRD_PARTY_REQUIRED => __(
                'A third party must take part in the assessment of this class (Article 32(3) and (4)).',
                'grcmanager'
            ),
            Rules::REASON_SCHEME               => __(
                'Only with a scheme specified by the Commission in a delegated act, at assurance level at least '
                    . '"substantial" for important products (Articles 27(9) and 32).',
                'grcmanager'
            ),
            Rules::REASON_CRITICAL_SCHEME      => __(
                'Required if a delegated act imposes a European certificate on this category; otherwise possible '
                    . 'with a scheme specified by the Commission (Articles 8(1), 27(9) and 32(4)).',
                'grcmanager'
            ),
            Rules::REASON_CRITICAL             => __(
                'Possible as long as no delegated act imposes a European certificate on this category '
                    . '(Articles 8(1) and 32(4)).',
                'grcmanager'
            ),
            Rules::REASON_REGIME_AI            => __(
                'High-risk AI system: the procedure of the AI Act applies, but important and critical products '
                    . 'assessed there by internal control stay under this regulation (Article 12(2) and (3)).',
                'grcmanager'
            ),
            Rules::REASON_REGIME_EHR           => __(
                'Electronic health record system: the procedure of Regulation (EU) 2025/327 applies, from the '
                    . 'dates set in its Article 105 (Article 32(5a)).',
                'grcmanager'
            ),
            Rules::REASON_NO_REGIME            => __(
                'Only for a high-risk AI system or an electronic health record system: say it above.',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> */
    private static function alertLabels(): array
    {
        return [
            'procedure_refused'           => __(
                'The chosen procedure is not possible for this class according to Article 32.',
                'grcmanager'
            ),
            'procedure_conditional'       => __(
                'The chosen procedure is possible under conditions: check them.',
                'grcmanager'
            ),
            'no_declaration'              => __(
                'No approved EU declaration of conformity: it is due before the product is placed on the market, '
                    . 'from 11 December 2027 (Articles 13(12) and 71).',
                'grcmanager'
            ),
            'declaration_outdated'        => __(
                'The name or version of the product changed since the declaration was approved: reopen it and '
                    . 'approve it again.',
                'grcmanager'
            ),
            'certificate_expired'         => __('The certificate has expired.', 'grcmanager'),
            'marking_without_declaration' => __(
                'CE marking dated without an approved declaration of conformity (Article 13(12)).',
                'grcmanager'
            ),
            'marking_after_market'        => __(
                'The CE marking is affixed before the product is placed on the market (Article 30(3)): check the '
                    . 'dates.',
                'grcmanager'
            ),
            'class_undecided'             => __('The class of the product is not decided.', 'grcmanager'),
            'class_unexplained'           => __(
                'Give the core functionality and the reasons for the class.',
                'grcmanager'
            ),
            'procedure_missing'           => __('No conformity assessment procedure chosen.', 'grcmanager'),
            'procedure_unexplained'       => __('Give the reasons for the procedure.', 'grcmanager'),
            'legacy'                      => __(
                'Placed on the market before 11 December 2027: these obligations apply only after a substantial '
                    . 'modification (Article 69(2)); the reporting duties of Article 14 apply in any case.',
                'grcmanager'
            ),
        ];
    }

    /** Libellé d'une catégorie : annexe, point et nom officiel. */
    private static function categoryLabel(string $code): string
    {
        return $code === Rules::CATEGORY_NONE
            ? __('None of the categories of Annexes III and IV', 'grcmanager')
            : sprintf('%s. %s', Categories::point($code), Categories::name($code));
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Mises en conformité de plusieurs produits, en une requête ; l'appelant ne passe que des produits
     * lisibles.
     *
     * @param list<int> $productIds
     * @return array<int, array<string, mixed>> identifiant du produit => ligne
     */
    public static function rowsFor(array $productIds): array
    {
        global $DB;

        $rows = [];
        if ($productIds === []) {
            return $rows;
        }
        foreach (
            $DB->request(['FROM' => Tables::CONFORMITIES, 'WHERE' => [Tables::PRODUCT_FK => $productIds]]) as $row
        ) {
            $rows[(int) $row[Tables::PRODUCT_FK]] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed> vide si rien n'est encore enregistré */
    public static function rowOf(int $productId): array
    {
        return self::rowsFor([$productId])[$productId] ?? [];
    }

    /** @return list<array<string, mixed>> décisions motivées, la plus récente d'abord */
    public static function decisions(int $productId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::DECISIONS,
            'WHERE' => [Tables::PRODUCT_FK => $productId],
            'ORDER' => 'id DESC',
        ]), false));
    }

    /**
     * Classe et points à signaler, pour le registre, la fiche et les onglets.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $product
     * @return array{class: string, label: string, badge: string, url: string, approved: bool,
     *     alerts: list<array{key: string, level: string, text: string}>, open: int}
     */
    public static function overviewOf(array $row, array $product, string $today): array
    {
        $class = Categories::classOf(Rules::category($row['category'] ?? ''));
        $label = self::classLabels()[$class];
        $texts = self::alertLabels();
        $alerts = array_map(
            static fn (array $alert): array => $alert + ['text' => $texts[$alert['key']]],
            Rules::alerts($row, $product, $today)
        );

        return [
            'class'    => $class,
            'label'    => $label['label'],
            'badge'    => $label['class'],
            'url'      => self::tabUrl((int) $product['id']),
            'approved' => ($row['status'] ?? '') === Rules::STATUS_APPROVED,
            'alerts'   => $alerts,
            'open'     => count(array_filter(
                $alerts,
                static fn (array $alert): bool => $alert['level'] !== Rules::LEVEL_INFO
            )),
        ];
    }

    // ------------------------------------------------------------------ Onglet.

    /** @return array<string, mixed> */
    public static function tabData(CraProduct $product): array
    {
        $productId = (int) $product->getID();
        $row = self::rowOf($productId);
        $overview = self::overviewOf($row, $product->fields, date('Y-m-d'));

        return [
            'product_id'       => $productId,
            'row'              => $row,
            'overview'         => $overview,
            'can_edit'         => $product->can($productId, UPDATE) && !$overview['approved'],
            'action'           => self::getFormURL(),
            'category'         => Rules::category($row['category'] ?? ''),
            'categories'       => self::categoryGroups(),
            'procedure'        => Rules::procedure($row['conformity_procedure'] ?? ''),
            'procedures'       => self::procedureRows($overview['class'], $row),
            'standards'        => [
                Rules::STANDARDS_UNKNOWN => __('Not known yet', 'grcmanager'),
                Rules::STANDARDS_FULL    => __('Applied in full', 'grcmanager'),
                Rules::STANDARDS_PARTIAL => __('Applied in part', 'grcmanager'),
                Rules::STANDARDS_NONE    => __('Not applied, or none exists', 'grcmanager'),
            ],
            'regimes'          => [
                Rules::REGIME_NONE => __('No', 'grcmanager'),
                Rules::REGIME_AI   => __('High-risk AI system (AI Act)', 'grcmanager'),
                Rules::REGIME_EHR  => __('Electronic health record system (EHDS)', 'grcmanager'),
            ],
            'show_supplier'    => (bool) Supplier::canView(),
            'entity_id'        => (int) $product->fields['entities_id'],
            'decisions'        => self::decisionRows($productId),
            'verified_on'      => (string) Html::convDate(Rules::VERIFIED_ON),
            'source_url'       => CraProduct::eurLexUrl(),
            'descriptions_url' => Categories::DESCRIPTIONS_URL,
            'guidance_url'     => Categories::GUIDANCE_URL,
        ];
    }

    /**
     * Catégories par classe, avec leur description technique.
     *
     * @return list<array{title: string, badge: string, items: list<array<string, mixed>>}>
     */
    private static function categoryGroups(): array
    {
        $groups = [];
        foreach (self::classLabels() as $class => $label) {
            $items = [];
            foreach (Categories::codes() as $code) {
                if (Categories::classOf($code) === $class) {
                    $items[] = [
                        'code'        => $code,
                        'label'       => self::categoryLabel($code),
                        'description' => Categories::description($code),
                    ];
                }
            }
            if ($items !== []) {
                $groups[] = ['title' => $label['label'], 'badge' => $label['class'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private static function procedureRows(string $class, array $row): array
    {
        $verdicts = Rules::procedures($class, $row);
        $labels = self::verdictLabels();
        $reasons = self::reasonLabels();
        $rows = [];
        foreach (self::procedureLabels() as $procedure => $label) {
            $verdict = $verdicts[$procedure] ?? null;
            $rows[] = [
                'code'    => $procedure,
                'label'   => $label,
                'verdict' => $verdict === null ? null : $labels[$verdict['verdict']],
                'reason'  => $verdict === null ? '' : $reasons[$verdict['reason']],
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private static function decisionRows(int $productId): array
    {
        $procedures = self::procedureLabels();
        $verdicts = self::verdictLabels();
        $classes = self::classLabels();
        $rows = [];
        foreach (self::decisions($productId) as $decision) {
            $value = (string) $decision['value'];
            $isClass = $decision['kind'] === 'class';
            $rows[] = [
                'date'    => (string) Html::convDateTime((string) $decision['date_creation']),
                'user'    => (int) $decision['users_id'] > 0 ? getUserName((int) $decision['users_id']) : '',
                'badge'   => $isClass ? $classes[Categories::classOf($value)] : null,
                'label'   => $isClass ? self::categoryLabel($value) : ($procedures[$value] ?? $value),
                'verdict' => $verdicts[$decision['verdict']] ?? null,
                'detail'  => (string) $decision['detail'],
                'reason'  => (string) $decision['reason'],
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Enregistrement.

    /**
     * Enregistre la classe et la procédure. Un choix contraire à l'avis du plugin est accepté et signalé.
     * Refusé quand la déclaration est approuvée : il faut d'abord la rouvrir.
     *
     * @param array<string, mixed> $post
     */
    public static function save(CraProduct $product, array $post): bool
    {
        $productId = (int) $product->getID();
        $before = self::rowOf($productId);
        if (self::isLocked($before)) {
            return false;
        }
        $fields = self::texts($post, self::TEXTS) + [
            'category'             => Rules::category($post['category'] ?? ''),
            'conformity_procedure' => Rules::procedure($post['conformity_procedure'] ?? ''),
            'standards'            => Rules::choice($post['standards'] ?? '', Rules::STANDARDS),
            'regime'               => Rules::choice($post['regime'] ?? '', Rules::REGIMES),
            'is_open_source'       => empty($post['is_open_source']) ? 0 : 1,
            'is_doc_public'        => empty($post['is_doc_public']) ? 0 : 1,
            'certificate_date'     => CraRules::sanitizeDate($post['certificate_date'] ?? ''),
            'certificate_end_date' => CraRules::sanitizeDate($post['certificate_end_date'] ?? ''),
        ];
        // Absent de la page quand la personne ne peut pas lire les fournisseurs : valeur gardée.
        if (isset($post['suppliers_id'])) {
            $supplierId = max(0, (int) $post['suppliers_id']);
            $current = (int) ($before['suppliers_id'] ?? 0);
            $keepHidden = FormPreset::isHidden(Supplier::class, $current);
            $supplier = new Supplier();
            if (
                !$keepHidden && $supplierId > 0 && $supplierId !== $current
                && !$supplier->can($supplierId, READ)
            ) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
            $fields['suppliers_id'] = $keepHidden ? $current : $supplierId;
        }
        self::store($productId, $fields);
        self::keepDecision($productId, 'class', $before, $fields, [
            'value' => 'category', 'detail' => 'core_functionality', 'reason' => 'class_reason',
        ]);
        self::keepDecision($productId, 'procedure', $before, $fields, [
            'value' => 'conformity_procedure', 'reason' => 'procedure_reason',
        ]);

        return true;
    }

    /**
     * Garde une décision quand le choix ou son motif a changé.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, string> $columns colonne de la décision => champ de la mise en conformité
     */
    private static function keepDecision(
        int $productId,
        string $kind,
        array $before,
        array $after,
        array $columns
    ): void {
        global $DB;

        $values = array_map(static fn (string $field): string => (string) $after[$field], $columns);
        $previous = array_map(static fn (string $field): string => (string) ($before[$field] ?? ''), $columns);
        if ($values['value'] === '' || $values === $previous) {
            return;
        }
        $class = Categories::classOf((string) $after['category']);
        $verdict = $kind === 'procedure'
            ? (Rules::procedures($class, $after)[$values['value']]['verdict'] ?? '')
            : '';
        $DB->insert(Tables::DECISIONS, $values + [
            Tables::PRODUCT_FK => $productId,
            'kind'             => $kind,
            'verdict'          => $verdict,
            'users_id'         => (int) Session::getLoginUserID(),
            'date_creation'    => self::now(),
        ]);
        self::log($productId, $kind === 'class'
            ? __('CRA class decision recorded', 'grcmanager')
            : __('CRA conformity procedure recorded', 'grcmanager'));
    }

    /**
     * Crée ou met à jour la ligne du produit.
     *
     * @param array<string, mixed> $fields
     */
    public static function store(int $productId, array $fields): void
    {
        global $DB;

        $fields['date_mod'] = self::now();
        if (self::rowOf($productId) !== []) {
            $DB->update(Tables::CONFORMITIES, $fields, [Tables::PRODUCT_FK => $productId]);

            return;
        }
        $DB->insert(Tables::CONFORMITIES, $fields + [
            Tables::PRODUCT_FK => $productId,
            'status'           => Rules::STATUS_DRAFT,
            'date_creation'    => $fields['date_mod'],
        ]);
    }

    /**
     * Déclaration approuvée : refus avec un message.
     *
     * @param array<string, mixed> $row
     */
    public static function isLocked(array $row): bool
    {
        if (($row['status'] ?? '') !== Rules::STATUS_APPROVED) {
            return false;
        }
        self::refuse(__('The EU declaration of conformity is approved: reopen it first.', 'grcmanager'));

        return true;
    }

    /**
     * Textes du formulaire, nettoyés et limités à leur longueur.
     *
     * @param array<string, mixed> $post
     * @param array<string, int> $lengths
     * @return array<string, string>
     */
    public static function texts(array $post, array $lengths): array
    {
        $texts = [];
        foreach ($lengths as $field => $max) {
            $value = $post[$field] ?? '';
            $texts[$field] = mb_substr(trim(is_scalar($value) ? (string) $value : ''), 0, $max);
        }

        return $texts;
    }

    public static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /** Ligne dans l'historique du produit. */
    public static function log(int $productId, string $message): void
    {
        Log::history($productId, CraProduct::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    public static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    /** Nom de l'organisme notifié, vide s'il n'est pas choisi. */
    public static function notifiedBodyName(int $supplierId): string
    {
        return $supplierId > 0 ? (string) Dropdown::getDropdownName(Supplier::getTable(), $supplierId) : '';
    }

    /** Purge du produit : mise en conformité, décisions, documentation, déclarations et leurs PDF. */
    public static function purgeFor(int $productId): void
    {
        global $DB;

        CraDeclaration::purgeDocuments($productId);
        foreach (Tables::ALL as $table) {
            $DB->delete($table, [Tables::PRODUCT_FK => $productId]);
        }
    }
}
