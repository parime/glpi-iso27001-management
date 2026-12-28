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

namespace GlpiPlugin\Grcmanager\Install;

/**
 * Tables des versions figées et approuvées par la direction (ApprovedVersionTrait) : une ligne par
 * révision, et « <table>_users » pour les réponses des approbateurs.
 */
final class ApprovedVersionSchema
{
    /**
     * Les commentaires des colonnes d'une table déjà publiée ne changent pas : une mise à jour doit
     * donner le même schéma qu'une installation neuve.
     */
    public static function create(
        string $table,
        string $keySign,
        string $charset,
        string $collation,
        string $fingerprintComment = 'Empreinte du contenu fige',
        string $snapshotComment = 'Copie JSON figee du contenu'
    ): void {
        SimpleTable::createTable($table, [
            'id'               => 'int %u NOT NULL AUTO_INCREMENT',
            'entities_id'      => 'int %u NOT NULL DEFAULT 0',
            'is_recursive'     => 'tinyint NOT NULL DEFAULT 1',
            'version'          => 'int NOT NULL DEFAULT 0',
            'status'           => "varchar(20) NOT NULL DEFAULT 'pending'",
            'fingerprint'      => "varchar(64) NOT NULL DEFAULT '' COMMENT '{$fingerprintComment}'",
            'snapshot'         => "longtext COMMENT '{$snapshotComment}'",
            'changes'          => "longtext COMMENT 'JSON des changements depuis la version approuvee'",
            'reason'           => "text COMMENT 'Motif de la revision'",
            'comment'          => "text COMMENT 'Message aux approbateurs'",
            'users_id'         => "int %u NOT NULL DEFAULT 0 COMMENT 'Auteur de la revision'",
            'date_next_review' => 'date DEFAULT NULL',
            'date_answered'    => 'timestamp NULL DEFAULT NULL',
            'date_creation'    => 'timestamp NULL DEFAULT NULL',
            'date_mod'         => 'timestamp NULL DEFAULT NULL',
        ], ['entities_id', 'status', 'users_id', 'date_next_review'], $keySign, $charset, $collation);

        $versionKey = getForeignKeyFieldForTable($table);
        SimpleTable::createTable($table . '_users', [
            'id'            => 'int %u NOT NULL AUTO_INCREMENT',
            $versionKey     => 'int %u NOT NULL DEFAULT 0',
            'users_id'      => 'int %u NOT NULL DEFAULT 0',
            'status'        => "varchar(20) NOT NULL DEFAULT 'pending'",
            'comment'       => 'text',
            'date_answered' => 'timestamp NULL DEFAULT NULL',
            'date_creation' => 'timestamp NULL DEFAULT NULL',
        ], [$versionKey, 'users_id'], $keySign, $charset, $collation);
    }
}
