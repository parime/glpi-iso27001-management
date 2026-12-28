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
use Document;
use Document_Item;
use Dropdown;
use GlpiPlugin\Grcmanager\Install\CraConformityTables as Tables;
use GlpiPlugin\Grcmanager\Services\Cra\CraConformityRules;
use GlpiPlugin\Grcmanager\Services\Cra\CraTechnicalFileRules as Rules;
use GlpiPlugin\Grcmanager\Traits\CraChecklistTrait;
use GlpiPlugin\Grcmanager\Traits\CraProductTabTrait;
use Html;

/**
 * Issue #1895 : onglet « Documentation technique » d'un produit du Cyber Resilience Act : liste de contrôle
 * de l'annexe VII, un document joint au produit par point, taux de complétude et durée de conservation
 * (article 13, paragraphe 13). Droits et entité du produit. Intitulés rédigés par ce projet.
 */
final class CraTechnicalFile extends CommonGLPI
{
    use CraChecklistTrait;
    use CraProductTabTrait;

    public static function getTypeName($nb = 0)
    {
        return __('Technical documentation', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-folder';
    }

    private static function showHelp(): void
    {
        PageHelp::show('cratechnicalfile');
    }

    private static function template(): string
    {
        return '@grcmanager/cra_technical_file_tab.html.twig';
    }

    private static function tabCount(int $productId): int
    {
        return Rules::summary(self::rowsOf($productId))['ready'];
    }

    /** @return array<string, array{title: string, hint: string}> points de l'annexe VII, avec nos mots */
    public static function sectionLabels(): array
    {
        return [
            'VII.1.a' => [
                'title' => __('Intended purpose', 'grcmanager'),
                'hint'  => __('What the product is for, for whom, and its core functionality.', 'grcmanager'),
            ],
            'VII.1.b' => [
                'title' => __('Software versions that affect compliance', 'grcmanager'),
                'hint'  => '',
            ],
            'VII.1.c' => [
                'title' => __('Photographs or illustrations of the hardware', 'grcmanager'),
                'hint'  => __('Outside, marking and internal layout. Not applicable to software alone.', 'grcmanager'),
            ],
            'VII.1.d' => [
                'title' => __('Information and instructions for the user (Annex II)', 'grcmanager'),
                'hint'  => '',
            ],
            'VII.2.a' => [
                'title' => __('Design, development and architecture', 'grcmanager'),
                'hint'  => __('Drawings and diagrams, and how the software components work together.', 'grcmanager'),
            ],
            'VII.2.b' => [
                'title' => __('Vulnerability handling processes', 'grcmanager'),
                'hint'  => __(
                    'SBOM, disclosure policy, proof of the reporting contact, secure distribution of updates.',
                    'grcmanager'
                ),
            ],
            'VII.2.c' => [
                'title' => __('Production and monitoring processes, and their validation', 'grcmanager'),
                'hint'  => '',
            ],
            'VII.3'   => [
                'title' => __('Cybersecurity risk assessment', 'grcmanager'),
                'hint'  => __(
                    'With the way each requirement of Annex I, part I, applies to the product. Always due '
                        . '(Article 13(4)).',
                    'grcmanager'
                ),
            ],
            'VII.4'   => [
                'title' => __('How the support period was set', 'grcmanager'),
                'hint'  => __('Information taken into account (Article 13(8)).', 'grcmanager'),
            ],
            'VII.5'   => [
                'title' => __('Standards applied, or solutions adopted instead', 'grcmanager'),
                'hint'  => __(
                    'Harmonised standards, common specifications and certification schemes, and the parts applied; '
                        . 'otherwise, how the requirements are met.',
                    'grcmanager'
                ),
            ],
            'VII.6'   => [
                'title' => __('Test reports', 'grcmanager'),
                'hint'  => __('Tests of the product and of the vulnerability handling processes.', 'grcmanager'),
            ],
            'VII.7'   => [
                'title' => __('Copy of the EU declaration of conformity', 'grcmanager'),
                'hint'  => __('Always due (Article 13(12)).', 'grcmanager'),
            ],
            'VII.8'   => [
                'title' => __('SBOM for the market surveillance authority', 'grcmanager'),
                'hint'  => __('Only on a reasoned request from the authority.', 'grcmanager'),
            ],
        ];
    }

    /** @return array<string, array{label: string, class: string}> */
    private static function statusLabels(): array
    {
        return [
            Rules::STATUS_TODO           => [
                'label' => __('To do', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
            ],
            Rules::STATUS_IN_PROGRESS    => [
                'label' => __('In progress', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
            ],
            Rules::STATUS_READY          => [
                'label' => __('Ready', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
            ],
            Rules::STATUS_NOT_APPLICABLE => [
                'label' => __('Not applicable', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> lignes enregistrées, par code */
    public static function rowsOf(int $productId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request(['FROM' => Tables::SECTIONS, 'WHERE' => [Tables::PRODUCT_FK => $productId]]) as $row
        ) {
            $rows[(string) $row['code']] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function tabData(CraProduct $product): array
    {
        $productId = (int) $product->getID();
        $rows = self::rowsOf($productId);
        $documents = CraProduct::documentsOf($productId);
        $statuses = self::statusLabels();
        $evidence = CraProduct::evidenceLinks($product->fields, date('Y-m-d'))
            + [Rules::LINK_DECLARATION => CraDeclaration::evidence($productId)];
        $sections = [];
        foreach (self::sectionLabels() as $code => $labels) {
            $row = $rows[$code] ?? [];
            $status = CraConformityRules::choice($row['status'] ?? '', Rules::STATUSES);
            $documentId = (int) ($row['documents_id'] ?? 0);
            $choices = array_map(static fn (array $item): string => $item['label'], $statuses);
            if (!Rules::canBeNotApplicable($code)) {
                unset($choices[Rules::STATUS_NOT_APPLICABLE]);
            }
            $sections[] = $labels + [
                'code'          => $code,
                'status'        => $status,
                'badge'         => $statuses[$status],
                'choices'       => $choices,
                'justification' => (string) ($row['justification'] ?? ''),
                'documents_id'  => $documentId,
                'document_name' => $documents[$documentId] ?? '',
                'document_url'  => isset($documents[$documentId]) ? Document::getFormURLWithID($documentId) : '',
                'evidence'      => array_map(
                    static fn (string $link): array => $evidence[$link],
                    Rules::SECTIONS[$code]
                ),
                'date'          => (string) Html::convDateTime($row['date_mod'] ?? null),
                'user'          => (int) ($row['users_id'] ?? 0) > 0 ? getUserName((int) $row['users_id']) : '',
            ];
        }
        $conformity = CraConformity::rowOf($productId);

        return [
            'product_id'    => $productId,
            'summary'       => Rules::summary($rows),
            'sections'      => $sections,
            'documents'     => [0 => Dropdown::EMPTY_VALUE] + $documents,
            'documents_url' => CraProduct::getFormURLWithID($productId) . '&forcetab='
                . rawurlencode(Document_Item::class . '$1'),
            'can_edit'      => $product->can($productId, UPDATE),
            'action'        => CraConformity::getFormURL(),
            'keep_until'    => (string) Html::convDate(CraConformityRules::keepUntil(
                $conformity['market_date'] ?? null,
                $product->fields['support_end_date'] ?? null
            )),
            'source_url'    => CraProduct::eurLexUrl(),
        ];
    }

    /**
     * Enregistre la liste envoyée ; un point refusé garde sa valeur précédente. Reste modifiable quand la
     * déclaration est approuvée : la documentation est tenue à jour (article 31, paragraphe 2).
     *
     * @param array<mixed> $input code => [status, justification, documents_id]
     * @return list<array{code: string, error: string}> refus
     */
    public static function save(int $productId, array $input): array
    {
        return self::saveChecklist(
            Tables::SECTIONS,
            $productId,
            Rules::codes(),
            $input,
            self::rowsOf($productId),
            Rules::check(...)
        );
    }
}
