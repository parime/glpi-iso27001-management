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

namespace GlpiPlugin\Grcmanager\ImportUndo;

use Appliance;
use CommonDBTM;
use GlpiPlugin\Grcmanager\ImportRecorder;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SbomLicenseTables;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\SecureDevelopment;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\TabLink;
use Session;
use Supplier;

/**
 * Nomenclatures (SBOM) importées pour une application ou par un fournisseur, avec leurs composants. Le bouton de
 * suppression d'une nomenclature laisse ses déclarations VEX en place : l'annulation les traite aussi (VexType).
 *
 * Ces lignes n'ont pas de classe GLPI : chacune suit l'application ou le fournisseur auquel elle appartient, contrôlé
 * par can() avec son entité, et les droits de la rubrique.
 */
class SbomType extends ImportedType
{
    public const NOTE_REPLACED = 'replaced';

    public function key(): string
    {
        return ProductSbom::class;
    }

    protected function itemtype(): string
    {
        return Appliance::class;
    }

    public function table(): string
    {
        return SbomTables::SBOMS;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return $owner !== null
            ? TabLink::forItem($owner::class, (int) $owner->getID(), ProductSbom::class) : ProductSbom::getPageURL();
    }

    public function menuPage(): string
    {
        return SecureDevelopment::class;
    }

    public function canOpen(?CommonDBTM $owner): bool
    {
        return $owner !== null && self::ownerAllows($owner, READ);
    }

    public function canUndo(?CommonDBTM $owner): bool
    {
        return $owner !== null && self::ownerAllows($owner, UPDATE);
    }

    public function can(int $id, int $right): bool
    {
        [$field, $ownerId] = ProductSbom::ownerOf($this->table(), $id);
        $owner = $field === ProductSbom::OWNER_SUPPLIER ? new Supplier() : new Appliance();

        return $ownerId > 0 && $owner->getFromDB($ownerId) && self::ownerAllows($owner, $right);
    }

    /** Droits de l'onglet « SBOM et VEX » ; retirer une ligne exige en plus le droit de supprimer de la rubrique. */
    private static function ownerAllows(CommonDBTM $owner, int $right): bool
    {
        $view = $owner instanceof Supplier ? ProductSbom::canViewSupplier() : ProductSbom::canView();
        if (!$view || !$owner->can((int) $owner->getID(), READ)) {
            return false;
        }

        return $right === READ || (
            SectionRights::can(SectionRights::ASSET, UPDATE) && SectionRights::can(SectionRights::ASSET, $right)
            && (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
        );
    }

    /**
     * Import d'une nomenclature ou d'un document VEX, noté dans le journal s'il réussit.
     *
     * @param callable(): array<string, mixed> $import rend le résultat de ProductSbom::import*()
     * @return array<string, mixed> ce même résultat
     */
    public static function track(string $ownerField, int $ownerId, string $file, callable $import): array
    {
        $owner = $ownerField === ProductSbom::OWNER_SUPPLIER ? new Supplier() : new Appliance();
        $statements = static fn (): array => array_map(
            static fn (array $row): int => (int) $row['id'],
            ProductSbom::statements($ownerId, $ownerField)
        );
        $recorder = new ImportRecorder(ProductSbom::class);
        $recorder->watch(VexType::KEY, $statements());
        $result = $import();
        if ($result['error'] === '' && $owner->getFromDB($ownerId)) {
            if ((int) ($result['id'] ?? 0) > 0) {
                $recorder->collect(ProductSbom::class, [(int) $result['id']]);
            }
            $recorder->collect(VexType::KEY, $statements());
            $recorder->save($file, $owner, !empty($result['replaced']) ? self::NOTE_REPLACED : '');
        }

        return $result;
    }

    public function noteLabel(string $note): string
    {
        return $note === self::NOTE_REPLACED ? __(
            'This file replaced the previous SBOM of the same version, which was not kept. If you need it, import it '
                . 'again.',
            'grcmanager'
        ) : '';
    }

    public function describe(array $row): array
    {
        $product = (string) ($row['product_name'] ?? '') !== '' ? $row['product_name'] : $row['document_name'];

        return [
            'name' => sprintf(
                __('SBOM %1$s, version %2$s', 'grcmanager'),
                $product !== '' ? $product : $row['file_name'],
                $row['product_version']
            ),
            'url'  => $this->ownerUrl($row),
        ];
    }

    /** @param array<string, mixed> $row */
    protected function ownerUrl(array $row): string
    {
        return (int) $row['suppliers_id'] > 0
            ? TabLink::forItem(Supplier::class, (int) $row['suppliers_id'], ProductSbom::class)
            : TabLink::forItem(Appliance::class, (int) $row['appliances_id'], ProductSbom::class);
    }

    /** Dérogations de licence rattachées à un composant de la nomenclature. */
    public function extraLinks(array $ids): array
    {
        global $DB;

        $links = [];
        foreach ($this->rows($ids) as $id => $row) {
            foreach (
                $DB->request([
                    'FROM'  => SbomLicenseTables::WAIVERS,
                    'WHERE' => [
                        'appliances_id' => (int) $row['appliances_id'], 'suppliers_id' => (int) $row['suppliers_id'],
                    ],
                    'ORDER' => ['id'],
                ]) as $waiver
            ) {
                $component = ['plugin_grcmanager_sboms_id' => $id, 'name' => (string) $waiver['component']];
                if (countElementsInTable(SbomTables::COMPONENTS, $component) > 0) {
                    $links[$id][] = $waiver;
                }
            }
        }

        return $links;
    }

    public function linkedLabel(): string
    {
        return __('A waiver was attached to one of its components or removed since the import', 'grcmanager');
    }

    public function delete(int $id): bool
    {
        ProductSbom::deleteSbom($id);

        return true;
    }
}
