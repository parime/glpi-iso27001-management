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

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567 : textes des modules communs à toutes les normes. Ils parlent du SMSI quand ISO 27001
 * est une norme active, comme avant, et du « système de management » sinon (ISO 9001 seule, par
 * exemple). Même règle que le nom de la rubrique « Organisation du SMSI » (#1531) et que les
 * chapitres de la préparation à la certification (#1566).
 *
 * Les deux textes sont écrits en entier à l'appel (__() de chaque côté) pour rester extraits dans le
 * .pot. Dans un gabarit Twig : {% set isms = call('GlpiPlugin\\Grcmanager\\IsmsWording::isms') %}.
 */
final class IsmsWording
{
    /** Les textes communs parlent-ils du SMSI (ISO 27001 active) ? */
    public static function isms(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO27001);
    }

    /** Texte du SMSI si ISO 27001 est active, texte neutre sinon. */
    public static function pick(string $isms, string $neutral): string
    {
        return self::isms() ? $isms : $neutral;
    }

    /** Nom d'un type d'objet commun ('function', 'activity'), au singulier ou au pluriel. */
    public static function typeName(string $key, int $nb): string
    {
        [$isms, $neutral] = match ($key) {
            'function' => [
                _n('ISMS function', 'ISMS functions', $nb, 'grcmanager'),
                _n('Management system function', 'Management system functions', $nb, 'grcmanager'),
            ],
            default => [
                _n('ISMS activity', 'ISMS activities', $nb, 'grcmanager'),
                _n('Management system activity', 'Management system activities', $nb, 'grcmanager'),
            ],
        };

        return self::pick($isms, $neutral);
    }

    /** Activité par défaut « audit interne » de la matrice des responsabilités. */
    public static function activityInternalAudit(): string
    {
        return self::pick(
            __('Internal audit of the ISMS', 'grcmanager'),
            __('Internal audit of the management system', 'grcmanager')
        );
    }

    /** Activité par défaut « définition du périmètre ». */
    public static function activityScope(): string
    {
        return self::pick(
            __('Definition of the ISMS scope', 'grcmanager'),
            __('Definition of the management system scope', 'grcmanager')
        );
    }

    /** Activité par défaut « documents et enregistrements ». */
    public static function activityDocuments(): string
    {
        return self::pick(
            __('Management of ISMS documents and records', 'grcmanager'),
            __('Management of documents and records of the management system', 'grcmanager')
        );
    }

    /** Activité par défaut « communication de crise et externe ». */
    public static function activityCommunication(): string
    {
        return self::pick(
            __('Crisis communication and external communication of the ISMS', 'grcmanager'),
            __('Crisis communication and external communication of the management system', 'grcmanager')
        );
    }

    /** Compétence par défaut « audit interne ». */
    public static function competenceInternalAudit(): string
    {
        return self::pick(
            __('ISMS internal audit', 'grcmanager'),
            __('Internal audit of the management system', 'grcmanager')
        );
    }

    /** Titre du PDF de la matrice des responsabilités. */
    public static function matrixTitle(): string
    {
        return self::pick(
            __('ISMS responsibility matrix', 'grcmanager'),
            __('Responsibility matrix of the management system', 'grcmanager')
        );
    }

    /** Nom du document archivé de la matrice (%s : date). */
    public static function matrixDocument(): string
    {
        return self::pick(
            __('ISMS responsibility matrix - %s', 'grcmanager'),
            __('Responsibility matrix of the management system - %s', 'grcmanager')
        );
    }

    /** Titre d'une version figée de la matrice (%d : numéro). */
    public static function matrixVersion(): string
    {
        return self::pick(
            __('ISMS responsibility matrix - version %d', 'grcmanager'),
            __('Responsibility matrix of the management system - version %d', 'grcmanager')
        );
    }

    /** Nom du document archivé des compétences (%s : date). */
    public static function competenceDocument(): string
    {
        return self::pick(
            __('ISMS competences - %s', 'grcmanager'),
            __('Management system competences - %s', 'grcmanager')
        );
    }
}
