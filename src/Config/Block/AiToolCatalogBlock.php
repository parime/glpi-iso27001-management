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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiToolUsage;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolCatalogStore;
use Html;
use Session;

/**
 * Issue #1825 : catalogue des outils d'IA connus, rapproché de l'inventaire logiciel (page Usages
 * d'IA repérés de la rubrique Réglementations). Ajout, modification, désactivation et suppression
 * d'un outil, et rétablissement du catalogue livré, sans quitter la page. Visible avec la lecture de
 * la rubrique Réglementations quand le registre des systèmes d'IA existe ; modifiable avec sa
 * modification.
 */
final class AiToolCatalogBlock extends ConfigBlock
{
    /** Identifiant HTML du cadre (lien depuis la page des usages d'IA repérés). */
    public const ANCHOR = 'grc-ai-tool-catalog';

    /** Bouton envoyé => action. */
    private const ACTIONS = ['add_ai_tool', 'update_ai_tool', 'delete_ai_tool', 'restore_ai_tool_catalog'];

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 200;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ai_tool_catalog.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && AiSystem::isModuleEnabled()
            && (bool) Session::haveRight(AiToolUsage::RIGHTNAME, READ);
    }

    public static function data(): array
    {
        return [
            'ai_tool_catalog' => [
                'tools'      => AiToolCatalogStore::all(),
                'kinds'      => AiToolUsage::kindLabels(),
                'badges'     => AiToolUsage::kindBadges(),
                'can_manage' => AiToolUsage::canManageCatalog(),
            ],
        ];
    }

    /**
     * Action demandée par un envoi du formulaire, vide si l'envoi ne concerne pas ce bloc.
     *
     * @param array<string, mixed> $post
     */
    public static function action(array $post): string
    {
        foreach (self::ACTIONS as $action) {
            if (isset($post[$action])) {
                return $action;
            }
        }

        return '';
    }

    public static function handle(): bool
    {
        $action = self::action($_POST);
        if ($action === '') {
            return false;
        }
        Session::checkRight(AiToolUsage::RIGHTNAME, UPDATE);
        if (!AiSystem::isModuleEnabled()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        self::apply($action, $_POST);
        Html::redirect(ConfigTabs::url('assets', self::ANCHOR));
    }

    /**
     * Applique l'action (droit déjà contrôlé) ; un message dit le résultat. Vrai si le catalogue a
     * changé.
     *
     * @param array<string, mixed> $post
     */
    public static function apply(string $action, array $post): bool
    {
        $id = (int) ($post['ai_tool_id'] ?? 0);
        $input = [
            'name'      => $post['ai_tool_name'] ?? '',
            'vendor'    => $post['ai_tool_vendor'] ?? '',
            'kind'      => $post['ai_tool_kind'] ?? '',
            'terms'     => $post['ai_tool_terms'] ?? '',
            'is_active' => $post['ai_tool_active'] ?? 0,
        ];
        switch ($action) {
            case 'add_ai_tool':
                $result = AiToolCatalogStore::add($input);
                $error = is_string($result) ? $result : null;
                break;
            case 'update_ai_tool':
                $error = AiToolCatalogStore::update($id, $input);
                break;
            case 'delete_ai_tool':
                $error = AiToolCatalogStore::delete($id) ? null : AiToolCatalogStore::ERROR_NOT_FOUND;
                break;
            default:
                $added = AiToolCatalogStore::restoreDefaults();
                AuditLog::record('config_change', 'Config', 0, 0, 'success', ['ai_tool_catalog' => 'restore']);
                Session::addMessageAfterRedirect(htmlescape(sprintf(
                    _n(
                        '%d AI tool added from the default catalogue.',
                        '%d AI tools added from the default catalogue.',
                        $added,
                        'grcmanager'
                    ),
                    $added
                )));

                return $added > 0;
        }
        if ($error !== null) {
            Session::addMessageAfterRedirect(htmlescape(self::errorMessage($error)), false, ERROR);

            return false;
        }
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'ai_tool_catalog' => $action,
            'name'            => trim((string) $input['name']),
        ]);
        Session::addMessageAfterRedirect(htmlescape(__('AI tool catalogue saved.', 'grcmanager')));

        return true;
    }

    private static function errorMessage(string $error): string
    {
        return match ($error) {
            AiToolCatalogStore::ERROR_NAME      => __('The name of the AI tool is required.', 'grcmanager'),
            AiToolCatalogStore::ERROR_TERMS     => __(
                'Give at least one software name to look for in the inventory.',
                'grcmanager'
            ),
            AiToolCatalogStore::ERROR_DUPLICATE => __('Another AI tool already has this name.', 'grcmanager'),
            default                             => __('This AI tool no longer exists.', 'grcmanager'),
        };
    }
}
