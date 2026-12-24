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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\CraTables;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules as Rules;
use Html;
use Session;

/**
 * Issue #1809 : onglet « Évaluation de l'Annexe I » d'un produit du Cyber Resilience Act
 * (CraProduct). Chaque exigence de l'Annexe I reçoit un statut (conforme, partiel, non conforme,
 * non applicable avec justification), une note et une preuve, choisie parmi les documents joints au
 * produit. Les exigences qui citent une preuve déjà tenue par le plugin (SBOM, VEX, adresse de
 * signalement, période de support) l'affichent à côté de leur statut.
 *
 * Droits : ceux du produit (lecture pour voir, mise à jour pour enregistrer, entité comprise).
 */
final class CraAssessment extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Annex I assessment', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/craassessment.form.php';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CraProduct || $item->isNewItem() || !CraProduct::canView()) {
            return '';
        }
        $count = 0;
        if ($_SESSION['glpishow_count_on_tabs']) {
            $count = Rules::summary(CraProduct::assessmentsOf((int) $item->getID()))['assessed'];
        }

        return [1 => self::createTabEntry(self::getTypeName(1), $count, null, self::getIcon())];
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof CraProduct || $item->isNewItem() || !CraProduct::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/cra_assessment_tab.html.twig', self::tabData($item));

        return true;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_NOT_ASSESSED   => __('Not assessed', 'grcmanager'),
            Rules::STATUS_COMPLIANT      => __('Compliant', 'grcmanager'),
            Rules::STATUS_PARTIAL        => __('Partially compliant', 'grcmanager'),
            Rules::STATUS_NON_COMPLIANT  => __('Non-compliant', 'grcmanager'),
            Rules::STATUS_NOT_APPLICABLE => __('Not applicable', 'grcmanager'),
        ];
    }

    /** @return array<string, string> classes du badge de chaque statut */
    public static function statusClasses(): array
    {
        return [
            Rules::STATUS_NOT_ASSESSED   => 'bg-secondary-subtle text-secondary-emphasis',
            Rules::STATUS_COMPLIANT      => 'bg-success-subtle text-success-emphasis',
            Rules::STATUS_PARTIAL        => 'bg-warning-subtle text-warning-emphasis',
            Rules::STATUS_NON_COMPLIANT  => 'bg-danger-subtle text-danger-emphasis',
            Rules::STATUS_NOT_APPLICABLE => 'bg-blue-subtle text-blue-emphasis',
        ];
    }

    /**
     * Données de l'onglet : synthèse, exigences par partie avec leur évaluation et leurs preuves.
     *
     * @return array<string, mixed>
     */
    public static function tabData(CraProduct $product): array
    {
        $today = date('Y-m-d');
        $productId = (int) $product->getID();
        $assessments = CraProduct::assessmentsOf($productId);
        $evidence = CraProduct::evidenceLinks($product->fields, $today);
        $documents = CraProduct::documentsOf($productId);
        $labels = self::statusLabels();
        $classes = self::statusClasses();
        $parts = [];
        foreach (array_keys(Catalog::PARTS) as $part) {
            $requirements = [];
            foreach (Catalog::codesOf($part) as $code) {
                $row = $assessments[$code] ?? [];
                $status = Rules::sanitizeStatus($row['status'] ?? '');
                $documentId = (int) ($row['documents_id'] ?? 0);
                $choices = $labels;
                if (!Catalog::canBeNotApplicable($code)) {
                    unset($choices[Rules::STATUS_NOT_APPLICABLE]);
                }
                $links = [];
                foreach (Catalog::linksOf($code) as $link) {
                    $links[] = $evidence[$link];
                }
                $requirements[] = [
                    'code'          => $code,
                    'point'         => Catalog::point($code),
                    'title'         => Catalog::title($code),
                    'summary'       => Catalog::summary($code),
                    'annex_a'       => Catalog::annexAFor($code),
                    'status'        => $status,
                    'status_label'  => $labels[$status],
                    'status_class'  => $classes[$status],
                    'choices'       => $choices,
                    'optional'      => Catalog::canBeNotApplicable($code),
                    'justification' => (string) ($row['justification'] ?? ''),
                    'documents_id'  => $documentId,
                    'document_url'  => $documentId > 0 && isset($documents[$documentId])
                        ? Document::getFormURLWithID($documentId) : '',
                    'document_name' => $documents[$documentId] ?? '',
                    'evidence'      => $links,
                    'date'          => isset($row['date_mod'])
                        ? (string) Html::convDateTime((string) $row['date_mod']) : '',
                    'user'          => (int) ($row['users_id'] ?? 0) > 0 ? getUserName((int) $row['users_id']) : '',
                ];
            }
            $parts[] = ['part' => $part, 'title' => Catalog::partTitle($part), 'requirements' => $requirements];
        }

        return [
            'product_id'     => $productId,
            'summary'        => CraProduct::summaryOf($product->fields, $today),
            'parts'          => $parts,
            'documents'      => [0 => \Dropdown::EMPTY_VALUE] + $documents,
            'documents_url'  => CraProduct::getFormURLWithID($productId) . '&forcetab='
                . rawurlencode(\Document_Item::class . '$1'),
            'can_edit'       => $product->can($productId, UPDATE),
            'action'         => self::getFormURL(),
            'source_url'     => CraProduct::eurLexUrl(),
            'labels'         => $labels,
            'classes'        => $classes,
        ];
    }

    /**
     * Enregistre l'évaluation envoyée par l'onglet : une ligne par exigence du catalogue, créée ou
     * mise à jour. Une exigence refusée (statut inconnu, non applicable sans justification ou pour
     * une exigence toujours applicable, document qui n'est pas joint au produit) garde sa valeur
     * précédente ; les autres sont enregistrées.
     *
     * @param array<mixed> $input code => [status, justification, documents_id]
     * @return list<array{code: string, error: string}> refus
     */
    public static function save(int $productId, array $input): array
    {
        global $DB;

        $existing = CraProduct::assessmentsOf($productId);
        $documents = CraProduct::documentsOf($productId);
        $userId = (int) Session::getLoginUserID();
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $refused = [];
        foreach (Catalog::codes() as $code) {
            $values = $input[$code] ?? null;
            if (!is_array($values)) {
                continue;
            }
            $status = $values['status'] ?? '';
            $justification = is_scalar($values['justification'] ?? null) ? (string) $values['justification'] : '';
            $justification = mb_substr(trim($justification), 0, 5000);
            $documentId = max(0, (int) ($values['documents_id'] ?? 0));
            $error = Rules::check($code, $status, $justification);
            if ($error === null && $documentId > 0 && !isset($documents[$documentId])) {
                $error = 'document';
            }
            if ($error !== null) {
                $refused[] = ['code' => $code, 'error' => $error];
                continue;
            }
            $fields = [
                'status'        => (string) $status,
                'justification' => $justification,
                'documents_id'  => $documentId,
            ];
            $before = $existing[$code] ?? null;
            if ($before !== null) {
                $unchanged = (string) $before['status'] === $fields['status']
                    && (string) ($before['justification'] ?? '') === $fields['justification']
                    && (int) $before['documents_id'] === $fields['documents_id'];
                if (!$unchanged) {
                    $DB->update(
                        CraTables::ASSESSMENTS,
                        $fields + ['users_id' => $userId, 'date_mod' => $now],
                        ['id' => (int) $before['id']]
                    );
                }
                continue;
            }
            $empty = $fields['status'] === Rules::STATUS_NOT_ASSESSED && $fields['justification'] === '';
            if ($empty && $documentId === 0) {
                continue;
            }
            $DB->insert(CraTables::ASSESSMENTS, $fields + [
                'plugin_grcmanager_craproducts_id' => $productId,
                'code'                             => $code,
                'users_id'                         => $userId,
                'date_mod'                         => $now,
            ]);
        }

        return $refused;
    }

    /** Message d'un refus de save(). */
    public static function errorMessage(string $code, string $error): string
    {
        return match ($error) {
            Rules::ERROR_JUSTIFICATION => sprintf(
                __(
                    '%s: give the justification from the risk assessment of the product before marking it not '
                        . 'applicable.',
                    'grcmanager'
                ),
                $code
            ),
            Rules::ERROR_NOT_APPLICABLE => sprintf(
                __('%s: this requirement always applies and cannot be marked not applicable.', 'grcmanager'),
                $code
            ),
            'document' => sprintf(__('%s: choose a document attached to the product.', 'grcmanager'), $code),
            default    => sprintf(__('%s: unknown status.', 'grcmanager'), $code),
        };
    }
}
