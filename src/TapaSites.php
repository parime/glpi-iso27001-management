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
use Entity;
use GlpiPlugin\Grcmanager\Services\Physical\TapaRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #2057 : page « Sites certifiés TAPA » du menu GRC. La certification d'un site est tenue sur son
 * évaluation de sécurité physique (Parc > Sécurité du parc), onglet « TAPA FSR » : la page réunit les
 * sites, leur niveau, leur certificat et leur prochaine échéance, avec un lien vers cet onglet.
 *
 * Lecture seule, droits de l'évaluation et accès à la norme TAPA ; rien n'est enregistré ici.
 */
final class TapaSites extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    public static $rightname = self::RIGHTNAME;

    public static function activeStandard(): string
    {
        return StandardRules::TAPA;
    }

    public static function getTypeName($nb = 0)
    {
        return __('TAPA sites', 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-truck-delivery';
    }

    public static function canView(): bool
    {
        return StandardRights::has(StandardRules::TAPA) && PhysicalSecurityAssessment::canView();
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/tapasites.php';
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        return self::canView()
            ? ['title' => self::getMenuName(), 'page' => self::getSearchURL(false), 'icon' => self::getIcon()]
            : false;
    }

    /**
     * Dernière évaluation de chaque site lisible : les sites qui visent un niveau TAPA d'abord.
     *
     * @return array<string, mixed>
     */
    public static function data(string $today): array
    {
        $levels = PhysicalSecurityTapa::levelLabels();
        $schemes = PhysicalSecurityTapa::schemeLabels();
        $rows = $others = [];
        foreach (PhysicalSecurity::visibleLatest() as $line) {
            $assessment = new PhysicalSecurityAssessment();
            if (!$assessment->can((int) $line['id'], READ)) {
                continue;
            }
            $site = PhysicalSecurityAssessment::siteName((int) $assessment->fields['locations_id']);
            $url = PhysicalSecurityAssessment::getFormURLWithID($assessment->getID())
                . '&forcetab=' . rawurlencode(PhysicalSecurityAssessment::class . '$3');
            $tapa = PhysicalSecurityTapa::present($assessment, $today);
            if ($tapa['level'] === '') {
                $others[] = ['site' => $site, 'url' => $url];
                continue;
            }
            $rows[] = [
                'site'        => $site,
                'url'         => $url,
                'entity'      => (string) Dropdown::getDropdownName(
                    Entity::getTable(),
                    (int) $assessment->fields['entities_id']
                ),
                'level'       => $levels[$tapa['level']] ?? '',
                'scheme'      => $schemes[$tapa['scheme']] ?? '',
                'certificate' => $tapa['certificate_number'],
                'expiry'      => $tapa['expiry_date'] === null ? '' : Html::convDate($tapa['expiry_date']),
                'next'        => self::milestone($tapa['next']),
            ];
        }

        return [
            'rows'       => $rows,
            'others'     => $others,
            'multi'      => (bool) Session::isMultiEntitiesMode(),
            'can_create' => PhysicalSecurityAssessment::canCreate(),
            'add_url'    => PhysicalSecurityAssessment::getFormURL(),
            'sites_url'  => PhysicalSecurity::getPageURL(),
        ];
    }

    /**
     * Prochaine échéance du certificat.
     *
     * @param array{type: string, number: int, date: string, deadline: string, state: string}|null $milestone
     * @return array{label: string, date: string, state: string, badge: string}|null
     */
    private static function milestone(?array $milestone): ?array
    {
        if ($milestone === null) {
            return null;
        }
        $label = PhysicalSecurityTapa::milestoneLabels()[$milestone['type']];
        $badge = PhysicalSecurityTapa::stateBadges()[$milestone['state']];

        return [
            'label' => $milestone['type'] === TapaRules::MILESTONE_INTERIM
                ? sprintf($label, $milestone['number'])
                : $label,
            'date'  => (string) Html::convDate($milestone['deadline']),
            'state' => $badge[0],
            'badge' => $badge[1],
        ];
    }
}
