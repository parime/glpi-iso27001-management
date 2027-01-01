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

namespace GlpiPlugin\Grcmanager\Navigation;

/**
 * Valeurs par défaut d'une rubrique : menu du plugin, à la fin du secteur, droit de la classe
 * parente, sans sous-page, toujours affichée. Une rubrique ne redéfinit que ce qui change.
 */
abstract class AbstractSection implements MenuSection
{
    public static function sector(): string
    {
        return Sections::GRC;
    }

    public static function after(): ?string
    {
        return null;
    }

    public static function right(): string
    {
        $parent = static::parent();
        if (defined($parent . '::RIGHTNAME')) {
            return (string) constant($parent . '::RIGHTNAME');
        }

        return (string) $parent::$rightname;
    }

    public static function pages(): array
    {
        return [];
    }

    public static function enabled(): bool
    {
        return true;
    }

    public static function overLimit(): string
    {
        return '';
    }

    public static function title(): string
    {
        return '';
    }

    public static function hub(): bool
    {
        return false;
    }

    public static function description(): string
    {
        return '';
    }

    /**
     * Titre et sous-titre facultatifs de la carte de la page parente sur l'accueil de la rubrique
     * (clés « title » et « description »), quand le nom de l'objet seul n'est pas assez parlant.
     * Les sous-pages passent les leurs par les options « card_title » et « card_description » de
     * pages().
     *
     * @return array{title?: string, description?: string}
     */
    public static function parentCard(): array
    {
        return [];
    }

    /**
     * Issue #1949 : libellés courts des onglets de la rubrique, quand le titre d'une page est trop long
     * pour que la barre tienne sur une ligne à 1280 px de large. Clé : la page parente ou une sous-page
     * (clé de pages()), ou le libellé d'un onglet replié (option « tab_group »). Le titre complet reste
     * sur la page, dans le menu et en infobulle de l'onglet. Chaînes avec le contexte « tab », pour ne
     * pas raccourcir le même texte ailleurs. SectionTabsWidthTest vérifie la largeur dans les 7 langues.
     *
     * @return array<string, string>
     */
    public static function tabLabels(): array
    {
        return [];
    }

    /**
     * Issue #2058 : normes de la rubrique, dont le responsable (groupe, adresse générique) est affiché sur
     * la page d'accueil de la rubrique, ou sur sa page principale si elle n'en a pas. Aucune par défaut.
     *
     * @return list<string> clés de StandardRules
     */
    public static function standards(): array
    {
        return [];
    }

    public static function todoSources(): array
    {
        return [];
    }

    /**
     * Mention facultative affichée sous la barre d'onglets de la rubrique, page par page (issue #1818 :
     * filtre du parc actif dans Sécurité du parc). Rien par défaut.
     */
    public static function showPageNotice(string $page): void
    {
    }
}
