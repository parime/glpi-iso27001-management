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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1529 : droits par norme (système de management), réglés par profil dans l'onglet GRC
 * Manager des profils.
 *
 * Le droit d'une norme est un périmètre, pas un droit d'action : une seule case « Accès » (READ).
 * Les actions (lire, créer, modifier, supprimer) restent portées par le droit de la rubrique
 * (SectionRights) ou par le droit dédié de l'écran. Un écran propre à une norme exige les deux :
 * le droit de son écran et l'accès à sa norme, en plus de la norme active (issue #1531).
 *
 * Le RGPD garde son droit existant (Installer::GDPR_RIGHT), qui sert à la fois de périmètre et de
 * droit d'action pour ses registres.
 *
 * À leur création (Install\StandardRightsTables), l'accès au SMSI est donné à chaque profil qui avait
 * déjà un accès au module ; les autres normes ne sont données à personne, sauf au Super-Admin : toutes
 * les données existantes relèvent du SMSI, personne ne gagne ni ne perd un accès.
 */
final class StandardRights
{
    public const ISO27001 = 'plugin_grcmanager_std_iso27001';
    public const ISO9001 = 'plugin_grcmanager_std_iso9001';
    public const ISO14001 = 'plugin_grcmanager_std_iso14001';
    public const ISO45001 = 'plugin_grcmanager_std_iso45001';
    /** Issue #1812 : management de l'énergie (ISO 50001). */
    public const ISO50001 = 'plugin_grcmanager_std_iso50001';
    /** Issue #1880 : management de la conformité (ISO 37301). */
    public const ISO37301 = 'plugin_grcmanager_std_iso37301';
    /** Issue #1881 : anticorruption (ISO 37001) et loi Sapin II. */
    public const ISO37001 = 'plugin_grcmanager_std_iso37001';
    public const SAPIN2 = 'plugin_grcmanager_std_sapin2';
    public const TAPA = 'plugin_grcmanager_std_tapa';

    /** Droit de périmètre de chaque norme, dans l'ordre de StandardRules::KNOWN. */
    private const RIGHTS = [
        StandardRules::ISO27001 => self::ISO27001,
        StandardRules::ISO9001  => self::ISO9001,
        StandardRules::ISO14001 => self::ISO14001,
        StandardRules::ISO50001 => self::ISO50001,
        StandardRules::ISO45001 => self::ISO45001,
        StandardRules::ISO37301 => self::ISO37301,
        StandardRules::ISO37001 => self::ISO37001,
        StandardRules::TAPA     => self::TAPA,
        StandardRules::GDPR     => Installer::GDPR_RIGHT,
        StandardRules::SAPIN2   => self::SAPIN2,
    ];

    /**
     * Issue #1505 (lot 3) : normes retenues par StandardRights::withinStandards() (null : aucune
     * restriction).
     *
     * @var list<string>|null
     */
    private static ?array $focus = null;

    /** Droit de périmètre de la norme $standard ('' si la norme est inconnue). */
    public static function rightOf(string $standard): string
    {
        return self::RIGHTS[$standard] ?? '';
    }

    /**
     * Droits créés pour les normes (sans celui du RGPD, qui existait déjà) : installation, tests.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return [
            self::ISO27001, self::ISO9001, self::ISO14001, self::ISO45001, self::TAPA, self::ISO50001,
            self::ISO37301, self::ISO37001, self::SAPIN2,
        ];
    }

    /**
     * Vrai si la norme $standard est active et si la session y a accès.
     */
    public static function has(string $standard): bool
    {
        $right = self::rightOf($standard);

        return $right !== ''
            && (self::$focus === null || in_array($standard, self::$focus, true))
            && ActiveStandards::isActive($standard)
            && (bool) Session::haveRight($right, READ);
    }

    /**
     * Issue #1505 (lot 3) : appelle $callback avec les normes de la session limitées à $standards
     * (revue de direction rattachée à des normes, rapport choisi pour une norme). Tout ce qui lit les
     * normes de la session (StandardRights::has(), granted(), ItemStandard::criteria() et donc les
     * cartes, les listes et les calculs agrégés) ne retient plus que ces normes, et les objets sans
     * rattachement. La restriction ne fait que réduire : une norme inactive ou non accessible n'est
     * pas ajoutée, une norme inconnue ne retient rien. Une liste vide ne change rien (revue sans
     * rattachement, rapport sans norme choisie). L'état précédent est toujours rétabli.
     *
     * @template T
     * @param list<string> $standards
     * @param callable(): T $callback
     * @return T
     */
    public static function withinStandards(array $standards, callable $callback): mixed
    {
        if ($standards === []) {
            return $callback();
        }
        $standards = StandardRules::normalize($standards);
        $saved = self::$focus;
        self::$focus = $saved === null ? $standards : array_values(array_intersect($saved, $standards));
        try {
            return $callback();
        } finally {
            self::$focus = $saved;
        }
    }

    /**
     * Normes actives auxquelles la session a accès, dans l'ordre de StandardRules::KNOWN.
     *
     * @return list<string>
     */
    public static function granted(): array
    {
        return array_values(array_filter(
            StandardRules::KNOWN,
            static fn (string $standard): bool => self::has($standard)
        ));
    }

    /**
     * Issue #1592 : normes actives auxquelles le profil $profileId donne accès, hors session
     * (destinataires des notifications), dans l'ordre de StandardRules::KNOWN.
     *
     * @return list<string>
     */
    public static function grantedToProfile(int $profileId): array
    {
        global $DB;

        $names = [];
        foreach (
            $DB->request([
                'SELECT' => ['name'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => [
                    'profiles_id' => $profileId,
                    'name'        => array_values(self::RIGHTS),
                    'rights'      => ['&', READ],
                ],
            ]) as $row
        ) {
            $names[] = (string) $row['name'];
        }

        return array_values(array_filter(
            StandardRules::KNOWN,
            static fn (string $standard): bool => in_array(self::rightOf($standard), $names, true)
                && ActiveStandards::isActive($standard)
        ));
    }

    /**
     * Lignes de l'onglet des profils : une case « Accès » par norme. Les normes inactives sont
     * retirées par ActiveStandards::filterRightsRows(), comme le RGPD (issue #1531).
     *
     * @return list<array<string, mixed>>
     */
    public static function profileRows(): array
    {
        $rows = [];
        foreach (self::names() as $right) {
            $standard = (string) array_search($right, self::RIGHTS, true);
            $rows[] = [
                'rights' => [READ => ['short' => __('Access', 'grcmanager'), 'long' => __(
                    'Access the screens and data of this standard (actions follow the section rights)',
                    'grcmanager'
                )]],
                'label'  => sprintf(__('Standard: %s', 'grcmanager'), ActiveStandards::label($standard)),
                'field'  => $right,
            ];
        }

        return $rows;
    }
}
