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

use Document;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\Install\RedTables as Tables;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Services\Red\RedCatalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Red\RedRules as Rules;
use Html;
use Log;
use Session;

/**
 * Issue #1879 : évaluation d'un équipement radio au regard de la directive RED (article 3,
 * paragraphe 3, points d, e et f) et des normes EN 18031. Le produit est celui du registre du CRA
 * (CraProduct) : aucun second registre. Un cadre sous la fiche du produit mène à la page
 * front/redassessment.php ; pas d'onglet de plus.
 *
 * La personne répond et conclut : la page montre la règle, les restrictions officielles et leur
 * source, sans rien déduire (ni présomption de conformité, ni besoin d'un organisme notifié).
 * L'approbation fige le contenu avec son empreinte ; il faut la rouvrir pour modifier.
 *
 * Droits : ceux du produit (CraProduct), entité comprise ; rien si le référentiel est désactivé (il
 * dépend du référentiel CRA, qui porte le registre des produits).
 */
final class RedAssessment
{
    public static function getTypeName(): string
    {
        return __('Radio equipment (RED, EN 18031)', 'grcmanager');
    }

    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::EN18031);
    }

    public static function canView(): bool
    {
        return self::isModuleEnabled() && CraProduct::canView();
    }

    /** Page de l'évaluation d'un produit, liste des produits sans identifiant. */
    public static function url(int $productId = 0, int $version = 0): string
    {
        global $CFG_GLPI;

        $query = array_filter(['id' => $productId, 'version' => $version]);

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/redassessment.php'
            . ($query === [] ? '' : '?' . http_build_query($query));
    }

    // ------------------------------------------------------------------ Lecture.

    /** @return array{parts: array<array-key, array<string, string>>, approved: bool} */
    public static function profileOf(int $productId): array
    {
        $row = self::rows(Tables::PROFILES, $productId)[0] ?? [];
        $stored = json_decode((string) ($row['parts'] ?? ''), true);

        return [
            'parts'    => Rules::parts(is_array($stored) ? $stored : []),
            'approved' => ($row['status'] ?? '') === Rules::STATUS_APPROVED,
        ];
    }

    /** @return array<string, array<string, mixed>> réponses par code d'exigence ou de restriction */
    public static function answersOf(int $productId): array
    {
        return array_column(self::rows(Tables::ANSWERS, $productId), null, 'code');
    }

    /** @return list<array<string, mixed>> versions figées, la plus récente d'abord */
    public static function versionsOf(int $productId): array
    {
        return self::rows(Tables::VERSIONS, $productId);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(string $table, int $productId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => $table,
            'WHERE' => [Tables::PRODUCT_FK => $productId],
            'ORDER' => 'id DESC',
        ]), false));
    }

    /** Contenu actuel de l'évaluation, sous la forme figée à l'approbation. */
    private static function currentSnapshot(CraProduct $product): string
    {
        $productId = (int) $product->getID();
        $answers = self::answersOf($productId);
        $documents = [];
        foreach (array_keys(CraProduct::documentsOf($productId)) as $documentId) {
            $document = new Document();
            if ($document->getFromDB($documentId)) {
                $documents[$documentId] = [
                    'name' => (string) $document->fields['name'],
                    'sha1' => (string) $document->fields['sha1sum'],
                ];
            }
        }

        return Rules::snapshot($product->fields, self::profileOf($productId)['parts'], $answers, $documents);
    }

    // ------------------------------------------------------------------ Enregistrement.

    /**
     * Réponses par partie : applicabilité (étape 1) ou conclusion (étape 4), selon les champs envoyés.
     *
     * @param array<mixed> $input partie => champs
     */
    public static function saveParts(CraProduct $product, array $input): bool
    {
        $productId = (int) $product->getID();
        $profile = self::profileOf($productId);
        if ($profile['approved']) {
            return self::refuse(self::lockedMessage());
        }
        $parts = $profile['parts'];
        foreach ($parts as $part => $row) {
            $parts[$part] = array_merge($row, is_array($input[$part] ?? null) ? $input[$part] : []);
        }
        self::store($productId, ['parts' => (string) json_encode(Rules::parts($parts), JSON_UNESCAPED_UNICODE)]);

        return true;
    }

    /**
     * Réponses aux exigences et aux restrictions des parties applicables. Une réponse refusée garde sa
     * valeur précédente, avec un message ; les autres sont enregistrées.
     *
     * @param array<mixed> $input code => status, justification, documents_id
     */
    public static function saveAnswers(CraProduct $product, array $input): bool
    {
        global $DB;

        $productId = (int) $product->getID();
        $profile = self::profileOf($productId);
        if ($profile['approved']) {
            return self::refuse(self::lockedMessage());
        }
        $applicable = Rules::applicable($profile['parts']);
        $documents = CraProduct::documentsOf($productId);
        $stored = self::answersOf($productId);
        $saved = true;
        $codes = array_merge(Catalog::restrictions($applicable), Catalog::codes($applicable));
        foreach (array_intersect($codes, array_keys($input)) as $code) {
            $values = (array) $input[$code];
            $answer = [
                'status'        => $values['status'] ?? '',
                'justification' => Rules::text($values['justification'] ?? ''),
                'documents_id'  => max(0, (int) ($values['documents_id'] ?? 0)),
            ];
            $error = Rules::check($code, $answer['status'], $answer['justification']);
            if ($error === null && $answer['documents_id'] > 0 && !isset($documents[$answer['documents_id']])) {
                $error = 'document';
            }
            if ($error !== null) {
                $saved = self::refuse($code . ' - ' . self::errorMessage($error));
                continue;
            }
            $before = $stored[$code] ?? ['status' => '', 'justification' => '', 'documents_id' => 0];
            if (array_map('strval', $answer) === array_map('strval', array_intersect_key($before, $answer))) {
                continue;
            }
            $DB->updateOrInsert(
                Tables::ANSWERS,
                $answer + ['users_id' => (int) Session::getLoginUserID(), 'date_mod' => self::now()],
                [Tables::PRODUCT_FK => $productId, 'code' => $code]
            );
        }

        return $saved;
    }

    /** Fige l'évaluation telle qu'elle a été lue ($fingerprint) dans une nouvelle version. */
    public static function approve(CraProduct $product, string $fingerprint): bool
    {
        global $DB;

        $productId = (int) $product->getID();
        $profile = self::profileOf($productId);
        if ($profile['approved']) {
            return self::refuse(self::lockedMessage());
        }
        if (Rules::missing($profile['parts'], self::answersOf($productId)) !== []) {
            return self::refuse(__(
                'The assessment cannot be approved yet: complete the points listed on the page.',
                'grcmanager'
            ));
        }
        $snapshot = self::currentSnapshot($product);
        if (!hash_equals(Rules::fingerprint($snapshot), $fingerprint)) {
            return self::refuse(__(
                'The assessment changed since you opened it: read it again before approving it.',
                'grcmanager'
            ));
        }
        $version = 1 + (int) (self::versionsOf($productId)[0]['version'] ?? 0);
        $DB->insert(Tables::VERSIONS, [
            Tables::PRODUCT_FK => $productId,
            'version'          => $version,
            'snapshot'         => $snapshot,
            'sha256'           => $fingerprint,
            'users_id'         => (int) Session::getLoginUserID(),
            'date_creation'    => self::now(),
        ]);
        self::store($productId, ['status' => Rules::STATUS_APPROVED]);
        self::log($productId, sprintf(__('RED assessment approved, version %d', 'grcmanager'), $version));

        return true;
    }

    /** Rouvre l'évaluation pour la modifier ; les versions approuvées restent. */
    public static function reopen(CraProduct $product): bool
    {
        $productId = (int) $product->getID();
        if (!self::profileOf($productId)['approved']) {
            return false;
        }
        self::store($productId, ['status' => Rules::STATUS_DRAFT]);
        self::log($productId, __('RED assessment reopened', 'grcmanager'));

        return true;
    }

    /** Tout part avec le produit. */
    public static function purgeFor(int $productId): void
    {
        global $DB;

        foreach (Tables::ALL as $table) {
            $DB->delete($table, [Tables::PRODUCT_FK => $productId]);
        }
    }

    /** @param array<string, mixed> $fields */
    private static function store(int $productId, array $fields): void
    {
        global $DB;

        $DB->updateOrInsert(
            Tables::PROFILES,
            $fields + ['users_id' => (int) Session::getLoginUserID(), 'date_mod' => self::now()],
            [Tables::PRODUCT_FK => $productId]
        );
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    private static function log(int $productId, string $message): void
    {
        Log::history($productId, CraProduct::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    private static function lockedMessage(): string
    {
        return __('This assessment is approved: reopen it before changing it.', 'grcmanager');
    }

    private static function errorMessage(string $error): string
    {
        return match ($error) {
            CraRules::ERROR_JUSTIFICATION, Rules::ERROR_REASON => __('say why in the justification.', 'grcmanager'),
            'document'                                         => __(
                'choose a document attached to the product.',
                'grcmanager'
            ),
            default                                            => __('unknown answer.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function answerLabels(): array
    {
        return CraAssessment::statusLabels() + [
            Rules::CONCERNED     => __('The product is in this case', 'grcmanager'),
            Rules::NOT_CONCERNED => __('The product is not in this case', 'grcmanager'),
        ];
    }

    /**
     * Partie de la norme : point de la directive, objet et équipements concernés ou exclus (règlement
     * délégué (UE) 2022/30, articles 1 et 2), résumés par ce projet.
     *
     * @return array<array-key, array{title: string, scope: string, excluded: string}>
     */
    public static function partTexts(): array
    {
        $aviation = __(
            'Not for medical devices (Regulations (EU) 2017/745 and 2017/746), nor for equipment covered by the EU '
                . 'rules on civil aviation (2018/1139), vehicles (2019/2144) or road tolls (2019/520).',
            'grcmanager'
        );

        return [
            '1' => [
                'title'    => __('Protect the network', 'grcmanager'),
                'scope'    => __(
                    'Radio equipment that can communicate over the internet, directly or through another device.',
                    'grcmanager'
                ),
                'excluded' => __(
                    'Not for medical devices (Regulations (EU) 2017/745 and 2017/746).',
                    'grcmanager'
                ),
            ],
            '2' => [
                'title'    => __('Protect personal data and privacy', 'grcmanager'),
                'scope'    => __(
                    'Radio equipment able to process personal, traffic or location data, if it is connected to the '
                        . 'internet, made for childcare, a toy, or worn on the body or clothing.',
                    'grcmanager'
                ),
                'excluded' => $aviation,
            ],
            '3' => [
                'title'    => __('Protect from fraud', 'grcmanager'),
                'scope'    => __(
                    'Internet-connected radio equipment that lets its user transfer money, monetary value or virtual '
                        . 'currency.',
                    'grcmanager'
                ),
                'excluded' => $aviation,
            ],
        ];
    }

    /** @return array<string, string> restrictions de la décision (UE) 2025/138, résumées par ce projet */
    public static function restrictionTexts(): array
    {
        return [
            'guidance' => __(
                'The "rationale" and "guidance" sections of the standard give no presumption of conformity. Do you '
                    . 'rely on one of them to show conformity?',
                'grcmanager'
            ),
            'password' => __(
                'No presumption of conformity if the user may choose not to set and use any password. Is it the case?',
                'grcmanager'
            ),
            'parental' => __(
                'Toys and childcare equipment: no presumption of conformity if access control by a parent or '
                    . 'guardian is not ensured. Is it the case?',
                'grcmanager'
            ),
            'update'   => __(
                'The assessment criteria of the standard for secure updates give no presumption of conformity. Do '
                    . 'you rely on them to show conformity?',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> */
    public static function basisLabels(): array
    {
        return [
            Rules::BASIS_FULL    => __('Harmonised standard applied in full', 'grcmanager'),
            Rules::BASIS_PARTIAL => __('Harmonised standard applied only in part', 'grcmanager'),
            Rules::BASIS_NONE    => __('Harmonised standard not applied', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function procedureLabels(): array
    {
        return [
            Rules::PROCEDURE_II  => __('Internal production control (Annex II)', 'grcmanager'),
            Rules::PROCEDURE_III => __('EU-type examination, then conformity to type (Annex III)', 'grcmanager'),
            Rules::PROCEDURE_IV  => __('Full quality assurance (Annex IV)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function missingLabels(): array
    {
        return [
            'applies'    => __('say whether it applies', 'grcmanager'),
            'reason'     => __('say why it does not apply', 'grcmanager'),
            'basis'      => __('say how the standard is applied', 'grcmanager'),
            'procedure'  => __('choose the assessment procedure', 'grcmanager'),
            'conclusion' => __('write your conclusion', 'grcmanager'),
            'answers'    => __(
                'answer every requirement and restriction, since the standard is applied in full',
                'grcmanager'
            ),
        ];
    }

    /**
     * Période d'application, calculée avec les dates des règlements.
     *
     * @return array{class: string, icon: string, state: string, from: string, until: string, days: int}
     */
    public static function period(string $today): array
    {
        $period = Rules::period($today);
        [$color, $icon, $state] = match ($period['state']) {
            'before' => ['blue', 'ti-calendar-event', __('Not in force yet', 'grcmanager')],
            'active' => ['green', 'ti-calendar-check', __('In force', 'grcmanager')],
            default  => ['secondary', 'ti-calendar-off', __('Replaced by the CRA', 'grcmanager')],
        };

        return [
            'class' => "bg-{$color}-subtle text-{$color}-emphasis",
            'icon'  => $icon,
            'state' => $state,
            'from'  => (string) Html::convDate(Catalog::APPLIES_FROM),
            'until' => (string) Html::convDate(Catalog::REPEALED_FROM),
            'days'  => $period['days'],
        ];
    }

    // ------------------------------------------------------------------ Écrans.

    /** Cadre sous la fiche d'un produit du registre CRA. */
    public static function showFrame(CraProduct $product): void
    {
        if ($product->isNewItem() || !self::canView()) {
            return;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/red_product_frame.html.twig', [
            'row'    => self::overviewOf($product->fields),
            'period' => self::period(date('Y-m-d')),
        ]);
    }

    /** Liste des produits visibles avec l'état de leur évaluation. */
    public static function showList(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/red_product_list.html.twig', [
            'rows'         => array_map(self::overviewOf(...), CraProduct::products()),
            'period'       => self::period(date('Y-m-d')),
            'register_url' => CraProduct::getSearchURL(),
            'sources'      => Catalog::SOURCES,
        ]);
    }

    /**
     * État d'un produit : parties applicables, taux, approbation.
     *
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    public static function overviewOf(array $product): array
    {
        $productId = (int) $product['id'];
        $profile = self::profileOf($productId);
        $applicable = Rules::applicable($profile['parts']);
        $summary = Rules::summary($applicable, self::answersOf($productId));
        $decided = array_filter($profile['parts'], static fn (array $row): bool => $row['applies'] !== '');

        return [
            'name'       => (string) $product['name'],
            'version'    => (string) $product['product_version'],
            'url'        => self::url($productId),
            'parts'      => $applicable,
            'decided'    => count($decided) === count(Catalog::PARTS),
            'summary'    => $summary,
            'rate_class' => CraProduct::rateClass($summary['rate'], $summary['assessed']),
            'approved'   => $profile['approved'],
        ];
    }

    /** Page d'un produit : évaluation en cours, ou version figée si $version est donné. */
    public static function show(CraProduct $product, int $version = 0): void
    {
        $known = array_map(intval(...), array_column(self::versionsOf((int) $product->getID()), 'version'));
        if ($version > 0 && !in_array($version, $known, true)) {
            throw new NotFoundHttpException();
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/red_assessment.html.twig',
            self::pageData($product, $version)
        );
    }

    /**
     * Données de la page. Une version figée se lit dans son seul contenu enregistré : la page dit si
     * son empreinte ne correspond plus.
     *
     * @return array<string, mixed>
     */
    public static function pageData(CraProduct $product, int $version = 0): array
    {
        $productId = (int) $product->getID();
        $profile = self::profileOf($productId);
        $versions = self::versionsOf($productId);
        $current = self::currentSnapshot($product);
        $frozen = null;
        foreach ($versions as $row) {
            if ((int) $row['version'] === $version) {
                $frozen = $row;
            }
        }
        $content = json_decode($frozen === null ? $current : (string) $frozen['snapshot'], true);
        $content = is_array($content) ? $content : [];
        $parts = Rules::parts((array) ($content['parts'] ?? []));
        $answers = $frozen === null ? self::answersOf($productId) : (array) ($content['answers'] ?? []);
        $applicable = Rules::applicable($parts);
        $canUpdate = $frozen === null && $product->can($productId, UPDATE);

        return [
            'product_id'    => $productId,
            'product'       => $frozen === null
                ? ['name' => $product->fields['name'], 'version' => $product->fields['product_version']]
                : (array) ($content['product'] ?? []),
            'product_url'   => CraProduct::getFormURLWithID($productId),
            'documents_url' => CraProduct::getFormURLWithID($productId) . '&forcetab='
                . rawurlencode(\Document_Item::class . '$1'),
            'page_url'      => self::url($productId),
            'action'        => self::formUrl(),
            'version'       => $frozen === null ? 0 : $version,
            'intact'        => $frozen === null
                || hash_equals((string) $frozen['sha256'], Rules::fingerprint((string) $frozen['snapshot'])),
            'approved'      => $profile['approved'],
            // Produit renommé, nouvelle version ou document remplacé depuis l'approbation.
            'outdated'      => $profile['approved'] && $versions !== []
                && $versions[0]['sha256'] !== Rules::fingerprint($current),
            'can_update'    => $canUpdate,
            'can_edit'      => $canUpdate && !$profile['approved'],
            'period'        => self::period(date('Y-m-d')),
            'parts'         => self::partRows($parts, $answers),
            'applicable'    => $applicable,
            'summary'       => Rules::summary($applicable, $answers),
            'restrictions'  => self::restrictionRows($applicable, $answers),
            'families'      => self::requirementRows($applicable, $answers, $frozen === null ? $productId : 0),
            'documents'     => $frozen === null ? CraProduct::documentsOf($productId) : [],
            'labels'        => self::answerLabels(),
            'classes'       => CraAssessment::statusClasses() + [
                Rules::CONCERNED     => 'bg-warning-subtle text-warning-emphasis',
                Rules::NOT_CONCERNED => 'bg-success-subtle text-success-emphasis',
            ],
            'bases'         => self::basisLabels(),
            'procedures'    => self::procedureLabels(),
            'missing'       => $frozen === null ? self::missingRows($parts, $answers) : [],
            'fingerprint'   => Rules::fingerprint($current),
            'versions'      => array_map(static fn (array $row): array => [
                'number' => (int) $row['version'],
                'date'   => (string) Html::convDateTime((string) $row['date_creation']),
                'user'   => getUserName((int) $row['users_id']),
                'sha256' => (string) $row['sha256'],
                'url'    => self::url($productId, (int) $row['version']),
            ], $versions),
            'sources'       => Catalog::SOURCES,
        ];
    }

    public static function formUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/redassessment.form.php';
    }

    /**
     * @param array<array-key, array<string, string>> $parts
     * @param array<string, array<string, mixed>> $answers
     * @return list<array<string, mixed>>
     */
    private static function partRows(array $parts, array $answers): array
    {
        $rows = [];
        foreach (self::partTexts() as $part => $texts) {
            $part = (string) $part;
            // Restrictions que la personne a reconnues : rappelées à côté de sa conclusion.
            $concerned = array_filter(
                Catalog::restrictions([$part]),
                static fn (string $code): bool => ($answers[$code]['status'] ?? '') === Rules::CONCERNED
            );
            $rows[] = $texts + $parts[$part] + [
                'part'      => $part,
                'point'     => Catalog::PARTS[$part],
                'concerned' => array_values($concerned),
            ];
        }

        return $rows;
    }

    /**
     * @param list<string> $applicable
     * @param array<string, array<string, mixed>> $answers
     * @return list<array<string, mixed>>
     */
    private static function restrictionRows(array $applicable, array $answers): array
    {
        $texts = self::restrictionTexts();
        $rows = [];
        foreach (Catalog::restrictions($applicable) as $code) {
            $restriction = Catalog::RESTRICTIONS[$code];
            $rows[] = [
                'code'     => $code,
                'parts'    => [Catalog::partOfRestriction($code)],
                'clauses'  => $restriction['clauses'],
                'title'    => '',
                'question' => $texts[$restriction['subject']],
                'links'    => $restriction['codes'],
                'annex_a'  => [],
                'cra'      => [],
                'statuses' => Rules::statuses($code),
            ] + self::answerRow($answers[$code] ?? []);
        }

        return $rows;
    }

    /**
     * Exigences par famille (ACM, AUM...), avec l'état des points du CRA qui s'en rapprochent dans
     * l'évaluation de l'Annexe I du produit ($productId à 0 : version figée, état non montré).
     *
     * @param list<string> $applicable
     * @param array<string, array<string, mixed>> $answers
     * @return array<string, list<array<string, mixed>>>
     */
    private static function requirementRows(array $applicable, array $answers, int $productId): array
    {
        $cra = $productId > 0 ? CraProduct::assessmentsOf($productId) : [];
        $families = [];
        foreach (Catalog::codes($applicable) as $code) {
            $entry = Catalog::requirements()[$code];
            $parts = array_values(array_intersect($entry['parts'], $applicable));
            $links = [];
            foreach ($entry['cra'] as $point) {
                $links[$point] = CraRules::sanitizeStatus($cra[$point]['status'] ?? '');
            }
            $families[explode('-', $code)[0]][] = [
                'code'     => $code,
                'parts'    => $parts,
                'clauses'  => array_values(array_unique(array_map(
                    static fn (string $part): string => Catalog::clause($code, $part),
                    $parts
                ))),
                'title'    => Catalog::title($code),
                'question' => Catalog::question($code),
                'links'    => [],
                'annex_a'  => $entry['annex_a'],
                'cra'      => $links,
                'statuses' => Rules::statuses($code),
            ] + self::answerRow($answers[$code] ?? []);
        }

        return $families;
    }

    /**
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private static function answerRow(array $answer): array
    {
        return [
            'status'        => (string) ($answer['status'] ?? ''),
            'justification' => (string) ($answer['justification'] ?? ''),
            'documents_id'  => (int) ($answer['documents_id'] ?? 0),
            'document_name' => (string) ($answer['document_name'] ?? ''),
        ];
    }

    /**
     * @param array<array-key, array<string, string>> $parts
     * @param array<string, array<string, mixed>> $answers
     * @return list<string>
     */
    private static function missingRows(array $parts, array $answers): array
    {
        $labels = self::missingLabels();

        return array_map(static fn (array $row): string => sprintf(
            __('EN 18031-%1$s: %2$s', 'grcmanager'),
            $row['part'],
            $labels[$row['what']]
        ), Rules::missing($parts, $answers));
    }

    // ------------------------------------------------------------------ Référentiels et tableau de bord.

    /**
     * Carte de la page Référentiels : période, parties et exigences du catalogue.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $parts = array_map('strval', array_keys(Catalog::PARTS));

        return [
            'period'   => self::period(date('Y-m-d')),
            'parts'    => self::partRows(Rules::parts([]), []),
            'families' => self::requirementRows($parts, [], 0),
            'count'    => count(Catalog::codes($parts)),
            'can_view' => self::canView(),
            'list_url' => self::url(),
            'sources'  => Catalog::SOURCES,
        ];
    }

    /**
     * Une mesure par couple (produit, exigence applicable) pour l'évaluation par référentiel ; null
     * quand le référentiel est désactivé ou qu'aucun produit n'est concerné.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function measures(): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $labels = self::answerLabels();
        $measures = [];
        foreach (CraProduct::products() as $product) {
            $productId = (int) $product['id'];
            $answers = self::answersOf($productId);
            foreach (Catalog::codes(Rules::applicable(self::profileOf($productId)['parts'])) as $code) {
                $answer = self::answerRow($answers[$code] ?? []);
                $status = CraRules::sanitizeStatus($answer['status']);
                $measures[] = [
                    'code'                  => $code,
                    'id'                    => $productId,
                    'title'                 => $product['name'] . ' - ' . Catalog::title($code),
                    'url'                   => self::url($productId),
                    'status_label'          => $labels[$status],
                    'applicable'            => $status !== CraRules::STATUS_NOT_APPLICABLE,
                    'implementation_status' => CraRules::implementationStatus($status),
                    'evidence'              => $answer['documents_id'] > 0
                        ? FrameworkAssessmentRules::EVIDENCE_PROVEN : FrameworkAssessmentRules::EVIDENCE_NONE,
                ];
            }
        }

        return $measures === [] ? null : $measures;
    }

    /**
     * Carte « équipements radio dont l'évaluation reste à approuver » : produits visibles soumis à au
     * moins une exigence essentielle, ou dont l'applicabilité n'est pas décidée (zéro sans droit).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function toApproveCard(array $params = []): array
    {
        $open = self::canView() ? array_filter(
            array_map(self::overviewOf(...), CraProduct::products()),
            static fn (array $row): bool => !$row['approved'] && ($row['parts'] !== [] || !$row['decided'])
        ) : [];

        return [
            'number' => count($open),
            'url'    => self::url(),
            'label'  => $params['label'] ?? __('Radio equipment assessments to approve', 'grcmanager'),
            'icon'   => 'ti ti-access-point',
        ];
    }
}
