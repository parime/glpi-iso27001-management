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

use DBmysql;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Compat\Base\TrustCenterTokenBase;
use GlpiPlugin\Grcmanager\Install\TrustCenterTables as Tables;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use GlpiPlugin\Grcmanager\Traits\ConfidentialFieldsTrait;
use Session;

/**
 * Issue #874 : jeton d'accès aux éléments réservés de la page de confiance (accord de
 * confidentialité). Accordé à un destinataire pour une durée limitée, révocable ; il ouvre les
 * éléments réservés de son entité et de ses sous-entités, jamais ceux d'une autre entité. Le jeton
 * (32 octets aléatoires) n'est montré qu'une fois, à sa création ; seule son empreinte SHA-256 est
 * gardée. Chaque consultation faite avec un jeton est enregistrée (table des consultations et
 * journal d'audit sécurité, avec l'adresse IP).
 */
class TrustCenterToken extends TrustCenterTokenBase
{
    use ConfidentialFieldsTrait;

    public const RIGHTNAME = SectionRights::ORGANISATION;

    public const EVENT_VIEW = 'view';
    public const EVENT_DOWNLOAD = 'download';

    private const SESSION_KEY = 'grcmanager_trust_center_token_once';

    /** Jeton en clair de la dernière création, le temps de le montrer une fois. */
    private ?string $clearToken = null;

    public static function getTypeName($nb = 0)
    {
        return _n('Access link', 'Access links', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-key';
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $name = Rules::cleanText($input['name'] ?? '', Rules::MAX_NAME);
        if ($name === '') {
            Session::addMessageAfterRedirect(
                htmlescape(__('Give the name of the person or company that receives the link.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        $this->clearToken = Rules::generateToken();
        $days = Rules::normalizeDays($input['days'] ?? null, TrustCenter::defaultTokenDays());
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return [
            'entities_id'     => (int) ($input['entities_id'] ?? Session::getActiveEntity()),
            'name'            => $name,
            'nda_reference'   => Rules::cleanText($input['nda_reference'] ?? '', Rules::MAX_NAME),
            'token_hash'      => Rules::hashToken($this->clearToken),
            'date_expiration' => date('Y-m-d H:i:s', (int) strtotime($now . ' +' . $days . ' days')),
            'users_id'        => (int) Session::getLoginUserID(),
        ];
    }

    /**
     * Seule la révocation change un jeton après sa création.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        if (empty($input['is_revoked']) || !empty($this->fields['is_revoked'])) {
            return false;
        }

        return [
            'id'              => (int) $input['id'],
            'is_revoked'      => 1,
            'date_revoked'    => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'users_id_revoke' => (int) Session::getLoginUserID(),
        ];
    }

    public function post_addItem()
    {
        AuditLog::record('create', self::class, $this->getID(), 0, 'success', [
            'expires' => $this->fields['date_expiration'], 'entity' => (int) $this->fields['entities_id'],
        ]);
        if ($this->clearToken !== null) {
            $_SESSION[self::SESSION_KEY] = ['id' => $this->getID(), 'token' => $this->clearToken];
        }
    }

    public function post_updateItem($history = true)
    {
        if (in_array('is_revoked', $this->updates, true)) {
            AuditLog::record('update', self::class, $this->getID(), 0, 'success', ['event' => 'revoked']);
        }
    }

    /**
     * Jeton en clair juste créé, rendu une seule fois (puis oublié).
     *
     * @return array{id: int, token: string}|null
     */
    public static function pullCreated(): ?array
    {
        $once = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if (!is_array($once) || !Rules::isWellFormed($once['token'] ?? null)) {
            return null;
        }

        return ['id' => (int) ($once['id'] ?? 0), 'token' => (string) $once['token']];
    }

    /**
     * Jeton d'une chaîne bien formée, cherché par son empreinte (index unique), ou null.
     *
     * @return array<string, mixed>|null
     */
    public static function findByToken(mixed $token): ?array
    {
        global $DB;

        if (!Rules::isWellFormed($token)) {
            return null;
        }
        $hash = Rules::hashToken((string) $token);
        $row = $DB->request(['FROM' => self::getTable(), 'WHERE' => ['token_hash' => $hash], 'LIMIT' => 1])->current();

        return is_array($row) && hash_equals((string) $row['token_hash'], $hash) ? $row : null;
    }

    /**
     * Entités ouvertes par un jeton : la sienne et ses sous-entités.
     *
     * @param array<string, mixed> $token
     * @return list<int>
     */
    public static function entities(array $token): array
    {
        return array_values(array_map('intval', getSonsOf('glpi_entities', (int) $token['entities_id'])));
    }

    /**
     * Enregistre une consultation faite avec un jeton : ouverture de la page (élément 0) ou
     * téléchargement d'un élément réservé.
     *
     * @param array<string, mixed> $token
     */
    public static function recordAccess(array $token, string $event, int $itemId = 0): void
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $DB->insert(Tables::ACCESSES, [
            Tables::TOKEN_FK => (int) $token['id'],
            Tables::ITEM_FK  => $itemId,
            'event'          => $event === self::EVENT_DOWNLOAD ? self::EVENT_DOWNLOAD : self::EVENT_VIEW,
            'date_creation'  => $now,
        ]);
        $DB->update(self::getTable(), [
            'access_count'     => new QueryExpression(DBmysql::quoteName('access_count') . ' + 1'),
            'date_last_access' => $now,
        ], ['id' => (int) $token['id']]);
        AuditLog::record('view', self::class, (int) $token['id'], 0, 'success', [
            'event' => $event, 'item' => $itemId, 'public' => 1,
        ]);
    }
}
