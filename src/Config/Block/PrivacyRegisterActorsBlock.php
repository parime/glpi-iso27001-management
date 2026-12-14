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

use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterLayout;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterActorsStore;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #1494 : fiche du responsable de traitement, du représentant et du DPO, par entité, reprise en
 * tête du registre des traitements (exports PDF et au format de la CNIL). Lecture et modification
 * suivent le droit du registre RGPD, sur les seules entités de la session.
 */
final class PrivacyRegisterActorsBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-privacy-register-actors-config';

    /** Paramètre de l'adresse qui choisit l'entité affichée. */
    public const ENTITY_PARAM = 'privacy_entity';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 12;
    }

    public static function after(): string
    {
        return 'IsmsRoles';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_privacy_register_actors.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        // Issue #1531 : réglage du RGPD, proposé seulement quand la norme est active.
        return parent::canView() && (bool) Session::haveRight(Installer::GDPR_RIGHT, READ)
            && ActiveStandards::isActive(StandardRules::GDPR);
    }

    /** Entité demandée si la personne y a accès, sinon l'entité active. */
    public static function selectedEntity(mixed $requested): int
    {
        $entityId = is_numeric($requested) ? (int) $requested : -1;

        return $entityId >= 0 && Session::haveAccessToEntity($entityId) ? $entityId : Session::getActiveEntity();
    }

    public static function data(): array
    {
        $entityId = self::selectedEntity($_GET[self::ENTITY_PARAM] ?? null);
        $own = RegisterActorsStore::forEntity($entityId);
        $effective = RegisterActorsStore::effective($entityId);
        $roles = [];
        foreach (RegisterActorsStore::roleLabels() as $role => $label) {
            $roles[] = [
                'key'       => $role,
                'label'     => $label,
                'values'    => $own[$role],
                // Rôle vide ici : la fiche d'une entité parente s'applique (placeholder du champ).
                'inherited' => RegisterActors::isEmpty($own[$role]) ? $effective[$role] : RegisterActors::blank(),
                'is_set'    => !RegisterActors::isEmpty($effective[$role]),
            ];
        }

        return [
            'privacy_actors' => [
                'anchor'       => self::ANCHOR,
                'entity_param' => self::ENTITY_PARAM,
                'entity_id'    => $entityId,
                'entity_name'  => Dropdown::getDropdownName(Entity::getTable(), $entityId),
                'roles'        => $roles,
                'fields'       => RegisterActorsStore::fieldLabels(),
                'form_key'     => RegisterActors::FORM_KEY,
                'can_edit'     => (bool) Session::haveRight(Installer::GDPR_RIGHT, UPDATE),
                'model_url'    => CnilRegisterLayout::MODEL_PAGE_URL,
                'model_date'   => Html::convDate(CnilRegisterLayout::MODEL_DATE),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_privacy_register_actors'])) {
            return false;
        }
        Session::checkRight(Installer::GDPR_RIGHT, UPDATE);
        $entityId = (int) ($_POST['entities_id'] ?? -1);
        if ($entityId < 0 || !Session::haveAccessToEntity($entityId)) {
            Session::addMessageAfterRedirect(
                htmlescape(__('You do not have access to this entity.', 'grcmanager')),
                false,
                ERROR
            );
            self::redirect(Session::getActiveEntity());

            return true;
        }
        $result = RegisterActors::sanitize($_POST[RegisterActors::FORM_KEY] ?? []);
        $changes = RegisterActorsStore::save($entityId, $result['values']);
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'register_actors' => $changes,
                'entities_id'     => $entityId,
            ]);
        }
        $roles = RegisterActorsStore::roleLabels();
        foreach ($result['invalid'] as $role) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('%s: the e-mail address is not valid, it was not saved.', 'grcmanager'),
                $roles[$role] ?? $role
            )), false, ERROR);
        }
        if ($result['invalid'] === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        }
        self::redirect($entityId);

        return true;
    }

    /** Retour sur le bloc, entité choisie affichée (comme MovedSettings::redirect()). */
    public static function redirect(int $entityId): void
    {
        Html::redirect(self::url($entityId));
    }

    /** Onglet de la configuration, entité choisie, puis le bloc. */
    public static function url(int $entityId): string
    {
        return ConfigTabs::url(self::tab()) . '&' . self::ENTITY_PARAM . '=' . $entityId . '#' . self::ANCHOR;
    }
}
