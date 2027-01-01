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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\CraConformityTables as Tables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Cra\CraConformityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Traits\CraProductTabTrait;
use Html;
use Session;

/**
 * Issue #1895 : onglet « Déclaration UE de conformité » d'un produit du Cyber Resilience Act : éléments de
 * l'annexe V, PDF, puis approbation qui fige la version (PDF gardé avec son empreinte SHA-256). La rouvrir
 * retire l'approbation, les versions approuvées restent. L'approbation dans GLPI n'est pas une signature
 * électronique : le PDF garde l'emplacement de la signature. Rien n'est envoyé à une autorité.
 *
 * Droits et entité du produit.
 */
final class CraDeclaration extends CommonGLPI
{
    use CraProductTabTrait;

    /** Champs de texte de la déclaration, avec leur longueur. */
    private const TEXTS = [
        'product_type' => 255, 'declaration_object' => 5000, 'manufacturer_name' => 255,
        'manufacturer_address' => 1000, 'other_acts' => 5000, 'additional_information' => 5000,
        'issue_place' => 255, 'signatory_name' => 255, 'signatory_function' => 255,
    ];

    public static function getTypeName($nb = 0)
    {
        return __('EU declaration of conformity', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-certificate';
    }

    private static function showHelp(): void
    {
        PageHelp::show('cradeclaration');
    }

    private static function template(): string
    {
        return '@grcmanager/cra_declaration_tab.html.twig';
    }

    private static function tabCount(int $productId): int
    {
        return count(self::versions($productId));
    }

    /** Déclaration en PDF : brouillon, ou version figée si $version est donné. */
    public static function pdfUrl(int $productId, int $version = 0): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/cradeclaration.pdf.php?id=' . $productId
            . ($version > 0 ? '&version=' . $version : '');
    }

    /** @return array<string, string> libellé de chaque élément manquant */
    private static function missingLabels(): array
    {
        return [
            'identification'       => __('Version or type of the product', 'grcmanager'),
            'class'                => __('Class of the product, with its reasons', 'grcmanager'),
            'procedure'            => __('Conformity assessment procedure, with its reasons', 'grcmanager'),
            'manufacturer_name'    => __('Name of the manufacturer', 'grcmanager'),
            'manufacturer_address' => __('Address of the manufacturer', 'grcmanager'),
            'suppliers_id'         => __('Notified body', 'grcmanager'),
            'notified_body_number' => __('Number of the notified body', 'grcmanager'),
            'certificate_number'   => __('Certificate number', 'grcmanager'),
            'issue_place'          => __('Place of issue', 'grcmanager'),
            'signatory_name'       => __('Name of the signatory', 'grcmanager'),
            'signatory_function'   => __('Function of the signatory', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Lecture.

    /** @return list<array<string, mixed>> versions approuvées, la plus récente d'abord */
    public static function versions(int $productId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::DECLARATIONS,
            'WHERE' => [Tables::PRODUCT_FK => $productId],
            'ORDER' => 'version DESC',
        ]), false));
    }

    /**
     * Déclaration du produit, citée par le point 7 de l'annexe VII.
     *
     * @return array{state: string, label: string, url: string}
     */
    public static function evidence(int $productId): array
    {
        $version = (int) (self::versions($productId)[0]['version'] ?? 0);

        return $version > 0
            ? ['state' => 'ok', 'url' => self::pdfUrl($productId, $version),
                'label' => sprintf(__('Approved declaration, version %d', 'grcmanager'), $version)]
            : ['state' => 'missing', 'url' => self::tabUrl($productId),
                'label' => __('No approved declaration yet', 'grcmanager')];
    }

    /** @return array<string, mixed> */
    public static function tabData(CraProduct $product): array
    {
        $productId = (int) $product->getID();
        $row = CraConformity::rowOf($productId);
        $overview = CraConformity::overviewOf($row, $product->fields, date('Y-m-d'));
        $canUpdate = $product->can($productId, UPDATE);
        $versions = [];
        $frozen = self::versions($productId);
        $documents = (new DocumentState())->load(array_column($frozen, 'documents_id'));
        foreach ($frozen as $version) {
            $versions[] = [
                'number'          => (int) $version['version'],
                'product_version' => (string) $version['product_version'],
                'date'            => (string) Html::convDateTime((string) $version['date_creation']),
                'user'            => getUserName((int) $version['users_id']),
                'sha256'          => (string) $version['sha256'],
                'document'        => $documents->frozen(
                    (int) $version['documents_id'],
                    self::pdfUrl($productId, (int) $version['version'])
                ),
            ];
        }

        return [
            'product_id'    => $productId,
            'product'       => $product->fields,
            'row'           => $row,
            'overview'      => $overview,
            'can_update'    => $canUpdate,
            'can_edit'      => $canUpdate && !$overview['approved'],
            'action'        => CraConformity::getFormURL(),
            'pdf_url'       => self::pdfUrl($productId),
            'missing'       => array_values(array_intersect_key(
                self::missingLabels(),
                array_flip(Rules::missingForDeclaration($row, $product->fields))
            )),
            'fingerprint'   => Rules::fingerprint($row, $product->fields),
            'versions'      => $versions,
            'approver'      => $overview['approved'] ? getUserName((int) $row['users_id_approval']) : '',
            'approval_date' => (string) Html::convDateTime($row['date_approval'] ?? null),
            'module_h'      => ($row['conformity_procedure'] ?? '') === Rules::PROCEDURE_H,
            'source_url'    => CraProduct::eurLexUrl(),
        ];
    }

    // ------------------------------------------------------------------ Enregistrement et approbation.

    /** @param array<string, mixed> $post */
    public static function save(CraProduct $product, array $post): bool
    {
        $productId = (int) $product->getID();
        if (CraConformity::isLocked(CraConformity::rowOf($productId))) {
            return false;
        }
        CraConformity::store($productId, CraConformity::texts($post, self::TEXTS));

        return true;
    }

    /**
     * Dates de mise sur le marché et de marquage CE, postérieures à la déclaration : toujours modifiables.
     *
     * @param array<string, mixed> $post
     */
    public static function saveDates(CraProduct $product, array $post): bool
    {
        $productId = (int) $product->getID();
        CraConformity::store($productId, [
            'market_date'     => CraRules::sanitizeDate($post['market_date'] ?? ''),
            'ce_marking_date' => CraRules::sanitizeDate($post['ce_marking_date'] ?? ''),
        ]);
        CraConformity::log($productId, __('CRA market and CE marking dates updated', 'grcmanager'));

        return true;
    }

    /** Approuve la déclaration telle qu'elle a été lue ($fingerprint) et fige son PDF. */
    public static function approve(CraProduct $product, string $fingerprint): bool
    {
        global $DB;

        $productId = (int) $product->getID();
        $row = CraConformity::rowOf($productId);
        if (CraConformity::isLocked($row)) {
            return false;
        }
        $missing = Rules::missingForDeclaration($row, $product->fields);
        if ($missing !== []) {
            return CraConformity::refuse(sprintf(
                __('The declaration cannot be approved yet, missing: %s', 'grcmanager'),
                implode(', ', array_intersect_key(self::missingLabels(), array_flip($missing)))
            ));
        }
        if (!hash_equals(Rules::fingerprint($row, $product->fields), $fingerprint)) {
            return CraConformity::refuse(__(
                'The declaration changed since you opened it: read it again before approving it.',
                'grcmanager'
            ));
        }
        $state = [
            'status'            => Rules::STATUS_APPROVED,
            'declared_state'    => Rules::declaredState($product->fields),
            'users_id_approval' => (int) Session::getLoginUserID(),
            'date_approval'     => CraConformity::now(),
        ];
        $version = 1 + (int) (self::versions($productId)[0]['version'] ?? 0);
        $pdf = PdfRenderer::renderHtmlToPdf(self::render($product, $state + $row, $version));
        $documentId = self::storePdf($product, $pdf, $version);
        if ($documentId <= 0) {
            return CraConformity::refuse(__('The approved version could not be saved as a document.', 'grcmanager'));
        }
        $DB->insert(Tables::DECLARATIONS, [
            Tables::PRODUCT_FK => $productId,
            'version'          => $version,
            'product_version'  => (string) $product->fields['product_version'],
            'documents_id'     => $documentId,
            'sha256'           => hash('sha256', $pdf),
            'users_id'         => $state['users_id_approval'],
            'date_creation'    => $state['date_approval'],
        ]);
        CraConformity::store($productId, $state);
        CraConformity::log($productId, sprintf(
            __('EU declaration of conformity approved, version %d', 'grcmanager'),
            $version
        ));

        return true;
    }

    /** Retire l'approbation pour corriger la déclaration ; les versions approuvées restent. */
    public static function reopen(CraProduct $product): bool
    {
        $productId = (int) $product->getID();
        if ((CraConformity::rowOf($productId)['status'] ?? '') !== Rules::STATUS_APPROVED) {
            return false;
        }
        CraConformity::store($productId, [
            'status'            => Rules::STATUS_DRAFT,
            'declared_state'    => '',
            'users_id_approval' => 0,
            'date_approval'     => null,
        ]);
        CraConformity::log($productId, __('EU declaration of conformity reopened', 'grcmanager'));

        return true;
    }

    // ------------------------------------------------------------------ PDF.

    /**
     * Déclaration selon le modèle de l'annexe V ; $version à 0 pour un brouillon.
     *
     * @param array<string, mixed> $row
     */
    public static function render(CraProduct $product, array $row, int $version = 0): string
    {
        $procedure = Rules::procedure($row['conformity_procedure'] ?? '');

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/cra_declaration.html.twig', [
            'report_title'       => sprintf(__('%1$s: %2$s'), self::getTypeName(1), $product->fields['name']),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'product'            => $product->fields,
            'row'                => $row,
            'version'            => $version,
            'procedure'          => CraConformity::procedureLabels()[$procedure] ?? '',
            'notified_body'      => Rules::needsNotifiedBody($procedure)
                ? CraConformity::notifiedBodyName((int) ($row['suppliers_id'] ?? 0)) : '',
            'has_certificate'    => Rules::needsCertificate($procedure),
            'certificate_date'   => (string) Html::convDate($row['certificate_date'] ?? null),
            'issue_date'         => (string) Html::convDate(substr((string) ($row['date_approval'] ?? ''), 0, 10)),
            'approver'           => (int) ($row['users_id_approval'] ?? 0) > 0
                ? getUserName((int) $row['users_id_approval']) : '',
        ]);
    }

    /** Cette version a été approuvée, que son PDF soit encore sur le disque ou non (issue #2056). */
    public static function hasVersion(int $productId, int $version): bool
    {
        return in_array($version, array_map('intval', array_column(self::versions($productId), 'version')), true);
    }

    /** PDF figé d'une version, null s'il est absent ou s'il ne correspond plus à son empreinte. */
    public static function frozenPdf(int $productId, int $version): ?string
    {
        foreach (self::versions($productId) as $row) {
            $document = new Document();
            if ((int) $row['version'] !== $version || !$document->getFromDB((int) $row['documents_id'])) {
                continue;
            }
            $path = DocumentState::path($document->fields);
            $pdf = $path !== '' ? (string) file_get_contents($path) : '';

            return hash_equals((string) $row['sha256'], hash('sha256', $pdf)) ? $pdf : null;
        }

        return null;
    }

    /** Document joint au produit et lisible par ses seuls lecteurs (RestrictedDocument). */
    private static function storePdf(CraProduct $product, string $pdf, int $version): int
    {
        $productId = (int) $product->getID();
        $fileName = sprintf('declaration-ue-%d-v%d-%s.pdf', $productId, $version, date('Ymd-His'));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour la personne.
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentId = (int) (new Document())->add([
            'name'          => sprintf(
                __('EU declaration of conformity of CRA product %1$d, version %2$d', 'grcmanager'),
                $productId,
                $version
            ),
            'entities_id'   => (int) $product->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        if ($documentId > 0) {
            RestrictedDocument::register($documentId, $product);
            (new Document_Item())->add([
                'documents_id' => $documentId,
                'itemtype'     => CraProduct::class,
                'items_id'     => $productId,
            ]);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messages;

        return $documentId;
    }

    public static function purgeDocuments(int $productId): void
    {
        foreach (self::versions($productId) as $row) {
            (new Document())->delete(['id' => (int) $row['documents_id']], true);
        }
    }
}
