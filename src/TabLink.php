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
use Session;

/**
 * Issue #1317 : liens directs vers un onglet d'une fiche (paramètre `forcetab`).
 *
 * Forme attendue par le cœur : le nom de l'onglet est la clé que `CommonGLPI::addStandardTab()`
 * donne à l'onglet, soit la classe qui le déclare (nom complet, sans antislash initial), « $ » et
 * le numéro renvoyé par son `getTabNameForItem()`, par exemple
 * `GlpiPlugin\Grcmanager\RiskTrajectory$1`. `Ajax::createTabs()` compare cette clé, telle
 * quelle, à `Session::getActiveTab()` de la classe affichée.
 *
 * Défaut du cœur (GLPI 11 et 12) : `Glpi\Kernel\Listener\RequestListener\SessionVariables`
 * enregistre l'onglet demandé sous le type déduit de l'adresse par
 * `Glpi\Toolbox\URL::extractItemtypeFromUrlPath()`. Pour `plugins/grcmanager/front/risk.form.php`,
 * ce type est l'ancien nom `plugingrcmanagerrisk`, alors que la fiche lit l'onglet actif sous
 * `GlpiPlugin\Grcmanager\Risk` : l'onglet demandé n'est jamais retrouvé et la fiche s'ouvre sur
 * son onglet principal. `restoreForcedTab()` enregistre aussi l'onglet sous le nom de la classe
 * à espace de noms ; les fiches du cœur (ordinateur, fournisseur, application...) ne sont pas
 * touchées par ce défaut.
 */
final class TabLink
{
    /** Pages du plugin : même motif que `URL::extractPluginItemtypeFromUrlPath()` du cœur. */
    private const PLUGIN_FORM_PATH = '#/(?:plugins|marketplace)/grcmanager/front/([a-z0-9_]+)(?:\.form)?\.php$#i';

    /**
     * Nom d'un onglet tel que le cœur l'attend dans `forcetab`.
     *
     * @param class-string<CommonGLPI>|string $tabItemtype classe qui déclare l'onglet
     *                                                     (`getTabNameForItem()`)
     */
    public static function name(string $tabItemtype, int $tabNum = 1): string
    {
        return ltrim($tabItemtype, '\\') . '$' . $tabNum;
    }

    /**
     * Ajoute à une adresse de fiche le paramètre `forcetab` vers l'onglet donné, encodé (l'antislash
     * des espaces de noms devient %5C, le « $ » %24).
     */
    public static function url(string $url, string $tabItemtype, int $tabNum = 1): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?')
            . 'forcetab=' . rawurlencode(self::name($tabItemtype, $tabNum));
    }

    /**
     * Adresse de la fiche d'un élément, ouverte sur l'onglet donné.
     *
     * @param class-string<CommonGLPI> $itemtype classe de la fiche
     */
    public static function forItem(string $itemtype, int $id, string $tabItemtype, int $tabNum = 1): string
    {
        return self::url($itemtype::getFormURLWithID($id), $tabItemtype, $tabNum);
    }

    /**
     * Contournement du défaut du cœur décrit plus haut, appelé par `plugin_init_grcmanager()` (après
     * l'ouverture de la session, avant l'affichage de la fiche) : enregistre l'onglet demandé sous
     * le type que la fiche lit, `GlpiPlugin\Grcmanager\<page>` (la session range les onglets par
     * type en minuscules, comme le fait le cœur pour les classes de sous-espaces de noms).
     *
     * @param mixed $forcetab valeur du paramètre `forcetab` de la requête
     */
    public static function restoreForcedTab(string $path, mixed $forcetab): void
    {
        if (!is_string($forcetab) || $forcetab === '' || !preg_match(self::PLUGIN_FORM_PATH, $path, $m)) {
            return;
        }
        Session::setActiveTab(__NAMESPACE__ . '\\' . $m[1], $forcetab);
    }
}
