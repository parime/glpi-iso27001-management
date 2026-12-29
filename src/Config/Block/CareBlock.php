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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\CareObjective;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Care\CareCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Care\CareRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Html;
use Session;

/**
 * Issue #1883 : forme de l'établissement et domaines CaRE suivis par chaque entité GLPI, qui créent son
 * registre. Affiché quand le référentiel est coché.
 */
final class CareBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 84;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_care.html.twig';
    }

    public static function anchors(): array
    {
        return [CareRules::CONFIG_ANCHOR];
    }

    /** Entités suivies, une ligne chacune ; les autres dans la liste « Ajouter une entité ». */
    public static function data(): array
    {
        $enabled = CareObjective::isFrameworkEnabled();
        $followed = [];
        $others = [];
        foreach ($enabled ? CareObjective::configRows() : [] as $row) {
            if ($row['category'] === '') {
                $others[] = $row;
                continue;
            }
            $followed[] = $row + [
                'type'    => CareRules::typeOf($row['category']),
                'domains' => CareRules::domainsOf($row['category']),
            ];
        }

        return [
            'care_enabled'        => $enabled,
            'care_entities'       => $followed,
            'care_other_entities' => $others,
            'care_types'          => CareObjective::typeLabels(),
            // Domaines 1 et 1 bis : un seul des deux, dans la même liste.
            'care_domain1'        => [
                '1'  => CareCatalogDefaults::domainTitle('1'),
                '1b' => CareCatalogDefaults::domainTitle('1b'),
            ],
            'care_domain2'        => CareCatalogDefaults::domainTitle('2'),
        ];
    }

    /**
     * Forme et domaines de chaque entité, qui créent son registre. Seules les entités de la session sont
     * modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_care_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        FrameworkConfig::checkEnabled(FrameworkSelection::CARE);

        $submitted = (array) ($_POST['care'] ?? []);
        $newEntity = $_POST['care_new_entity'] ?? '';
        if (is_numeric($newEntity) && !isset($submitted[(int) $newEntity])) {
            $submitted[(int) $newEntity] = $submitted['new'] ?? [];
        }
        unset($submitted['new']);

        $changes = [];
        $created = 0;
        foreach ($submitted as $id => $choice) {
            $entityId = (int) $id;
            if (!is_numeric($id) || !is_array($choice) || !Session::haveAccessToEntity($entityId)) {
                continue;
            }
            $type = $choice['type'] ?? '';
            $category = CareRules::category($type, [$choice['domain1'] ?? '', $choice['domain2'] ?? '']);
            if ($category === '' && in_array($type, CareRules::TYPES, true)) {
                Session::addMessageAfterRedirect(htmlescape(
                    __('Choose at least one domain for each CaRE entity.', 'grcmanager')
                ), false, ERROR);
                continue;
            }
            if ($category === CareObjective::categoryOf($entityId)) {
                continue;
            }
            $created += CareObjective::setCategory($entityId, $category);
            $changes['care_entity_' . $entityId] = $category;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('CaRE domains saved; %d objective record(s) created.', 'grcmanager'),
                $created
            )));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
