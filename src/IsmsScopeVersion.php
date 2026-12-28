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

use CommonDBTM;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\IsmsScopeTables as Tables;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules as Rules;
use GlpiPlugin\Grcmanager\Traits\ApprovedVersionTrait;
use Html;

/**
 * Issue #1863 : versions du périmètre du SMSI approuvées par la direction (exigences 4.3 et 7.5),
 * sur le modèle des versions de la matrice des responsabilités (#1415) et de la SoA (#112).
 *
 * Mécanique commune : ApprovedVersionTrait.
 *
 * Une révision fige le périmètre de l'entité active (déclaration et éléments, avec les noms) :
 * auteur, motif, changements depuis la dernière version approuvée, empreinte SHA-256 et prochaine
 * revue. Elle est soumise aux approbateurs choisis ; l'auteur ne peut pas s'approuver lui-même. Un
 * refus suffit à refuser la version, l'accord de tous l'approuve. Une nouvelle révision rend
 * obsolète celle qui attendait encore. Les approbateurs (souvent sans droit sur le plugin)
 * répondent depuis la page du périmètre, annoncée dans « Mon espace GRC ».
 */
class IsmsScopeVersion extends CommonDBTM
{
    use ApprovedVersionTrait;

    public static function getTable($classname = null)
    {
        return Tables::VERSIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Approved version of the ISMS scope', 'Approved versions of the ISMS scope', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-signature';
    }

    public static function canView(): bool
    {
        return IsmsScope::canView();
    }

    public static function getPageURL(bool $full = true): string
    {
        return IsmsScope::getPageURL($full);
    }

    public static function currentSnapshot(): array
    {
        return IsmsScope::currentSnapshot();
    }

    protected static function versionRules(): string
    {
        return Rules::class;
    }

    protected static function reviewMonths(): int
    {
        return IsmsScope::reviewMonths();
    }

    protected static function missingReasonMessage(): string
    {
        return __('Give the reason for this revision of the scope.', 'grcmanager');
    }

    protected static function snapshotError(array $snapshot): ?string
    {
        return Rules::missing($snapshot) === [] ? null : __(
            'Write the scope statement and add at least one included element before asking for approval.',
            'grcmanager'
        );
    }

    /**
     * État du périmètre de l'entité active, avec ce qui manque et le nombre d'éléments.
     *
     * @return array<string, mixed>
     */
    public static function status(?string $today = null): array
    {
        $snapshot = self::currentSnapshot();
        $status = self::versionStatus($snapshot, $today ?? date('Y-m-d'));

        return array_merge($status, [
            // Aucune version approuvée : rien à comparer.
            'change_count' => $status['approved'] !== null ? $status['change_count'] : 0,
            'missing'      => Rules::missing($snapshot),
            'counts'       => [
                'included'  => Rules::count($snapshot, Rules::KIND_INCLUDED),
                'excluded'  => Rules::count($snapshot, Rules::KIND_EXCLUDED),
                'interface' => Rules::count($snapshot, Rules::KIND_INTERFACE),
            ],
        ]);
    }

    /**
     * Changements à afficher : une ligne par texte modifié ou élément ajouté ou retiré.
     *
     * @param array<string, mixed> $changes
     * @return list<array{change: string, kind: string, label: string}>
     */
    public static function changeRows(array $changes): array
    {
        $texts = IsmsScope::getTextLabels();
        $kinds = IsmsScope::getKinds();
        $rows = [];
        foreach ((array) ($changes['texts'] ?? []) as $field) {
            $rows[] = ['change' => 'text', 'kind' => '', 'label' => $texts[(string) $field] ?? (string) $field];
        }
        foreach (['added' => 'added', 'removed' => 'removed'] as $key => $change) {
            foreach ((array) ($changes[$key] ?? []) as $item) {
                $item = (array) $item;
                $rows[] = [
                    'change' => $change,
                    'kind'   => $kinds[(string) ($item['kind'] ?? '')] ?? (string) ($item['kind'] ?? ''),
                    'label'  => self::itemLabel($item),
                ];
            }
        }

        return $rows;
    }

    /**
     * Nom lisible d'un élément figé : objet GLPI et précision, ou texte libre.
     *
     * @param array<string, mixed> $item
     */
    public static function itemLabel(array $item): string
    {
        $name = trim((string) ($item['name'] ?? ''));
        $label = trim((string) ($item['label'] ?? ''));
        if ($name !== '' && $label !== '') {
            return $name . ' (' . $label . ')';
        }

        return $name !== '' ? $name : $label;
    }

    /**
     * PDF d'une version figée, rendu à partir de sa copie : il ne change pas quand le périmètre
     * évolue.
     *
     * @param array<string, mixed> $row
     */
    public static function renderPdf(array $row): string
    {
        return self::renderDocument(
            self::decode($row, 'snapshot'),
            (int) $row['entities_id'],
            sprintf(__('ISMS scope, version %d', 'grcmanager'), (int) $row['version']),
            sprintf(__('Frozen on %s', 'grcmanager'), Html::convDateTime((string) $row['date_creation'])),
            self::pdfVersion($row)
        );
    }

    /**
     * PDF du brouillon actuel (non approuvé), pour relecture avant la demande d'approbation.
     */
    public static function renderDraftPdf(): string
    {
        return self::renderDocument(
            IsmsScope::currentSnapshot(),
            IsmsScope::activeEntity(),
            __('ISMS scope (draft, not approved)', 'grcmanager'),
            sprintf(__('Generated on %s', 'grcmanager'), Html::convDateTime(date('Y-m-d H:i:s'))),
            null
        );
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $version
     */
    private static function renderDocument(
        array $snapshot,
        int $entityId,
        string $title,
        string $generated,
        ?array $version
    ): string {
        $texts = [];
        foreach (IsmsScope::getTextLabels() as $field => $label) {
            $texts[] = ['label' => $label, 'text' => (string) ($snapshot[$field] ?? '')];
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/isms_scope.html.twig', [
            'report_title'       => $title,
            'generated_at_label' => $generated,
            'perimeter'          => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'texts'              => $texts,
            'groups'             => IsmsScope::groupedItems($snapshot),
            'kinds'              => IsmsScope::getKinds(),
            'version'            => $version,
        ]);
    }
}
