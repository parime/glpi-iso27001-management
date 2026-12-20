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
use GlpiPlugin\Grcmanager\BusinessProcessCategory;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use Html;
use Session;

/**
 * Issue #1644 : catégories des processus métier (liste déroulante GLPI). Le bloc liste les
 * catégories avec leur nombre de processus, et permet de les ajouter, renommer et supprimer sans
 * quitter la page (la charte interdit les liens de la configuration vers d'autres écrans). Visible
 * avec la lecture de la configuration et de la rubrique continuité ; ajout, modification et
 * suppression avec les droits correspondants de la rubrique.
 */
final class BusinessProcessCategoryBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-business-process-categories';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 60;
    }

    public static function after(): string
    {
        return 'ContinuityPlan';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_business_process_categories.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && BusinessProcessCategory::canView();
    }

    public static function data(): array
    {
        return [
            'process_categories' => [
                'rows'       => BusinessProcessCategory::configRows(),
                'can_create' => BusinessProcessCategory::canCreate(),
                'can_update' => BusinessProcessCategory::canUpdate(),
                'can_purge'  => BusinessProcessCategory::canPurge(),
            ],
        ];
    }

    /** Bouton envoyé => droit de la rubrique continuité qu'il demande. */
    private const ACTIONS = [
        'add_business_process_category'    => CREATE,
        'update_business_process_category' => UPDATE,
        'purge_business_process_category'  => PURGE,
    ];

    public static function handle(): bool
    {
        $action = self::action($_POST);
        if ($action === '') {
            return false;
        }
        Session::checkRight(BusinessProcessCategory::RIGHTNAME, self::ACTIONS[$action]);
        self::apply($action, $_POST);
        Html::back(); // never : revient sur l'onglet
    }

    /**
     * Action demandée par un envoi du formulaire, vide si l'envoi ne concerne pas ce bloc.
     *
     * @param array<string, mixed> $post
     */
    public static function action(array $post): string
    {
        foreach (array_keys(self::ACTIONS) as $action) {
            if (isset($post[$action])) {
                return $action;
            }
        }

        return '';
    }

    /**
     * Ajoute, modifie ou supprime une catégorie (droit déjà contrôlé par handle()). Vrai si la
     * catégorie a été enregistrée ou supprimée ; un message dit le résultat.
     *
     * @param array<string, mixed> $post
     */
    public static function apply(string $action, array $post): bool
    {
        return match ($action) {
            'add_business_process_category'    => self::add($post),
            'update_business_process_category' => self::update($post),
            'purge_business_process_category'  => self::purge($post),
            default                            => false,
        };
    }

    /** Nom saisi, ou null (message d'erreur) s'il est vide. */
    /** @param array<string, mixed> $post */
    private static function postedName(array $post): ?string
    {
        $name = trim((string) ($post['category_name'] ?? ''));
        if ($name === '') {
            Session::addMessageAfterRedirect(
                htmlescape(__('The category name is required.', 'grcmanager')),
                false,
                ERROR
            );

            return null;
        }

        return mb_substr($name, 0, 255);
    }

    /** @param array<string, mixed> $post */
    private static function add(array $post): bool
    {
        $name = self::postedName($post);
        if ($name === null) {
            return false;
        }
        $id = (int) (new BusinessProcessCategory())->add([
            'name'    => $name,
            'comment' => trim((string) ($post['category_comment'] ?? '')),
        ]);
        if ($id > 0) {
            AuditLog::record('create', BusinessProcessCategory::class, $id);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" added.', 'grcmanager'),
                $name
            )));
        }

        return $id > 0;
    }

    /**
     * Catégorie existante désignée par le formulaire, ou null.
     *
     * @param array<string, mixed> $post
     */
    private static function postedCategory(array $post): ?BusinessProcessCategory
    {
        $category = new BusinessProcessCategory();

        return $category->getFromDB((int) ($post['category_id'] ?? 0)) ? $category : null;
    }

    /** @param array<string, mixed> $post */
    private static function update(array $post): bool
    {
        $category = self::postedCategory($post);
        $name = self::postedName($post);
        if ($category === null || $name === null) {
            return false;
        }
        $saved = $category->update([
            'id'      => $category->getID(),
            'name'    => $name,
            'comment' => trim((string) ($post['category_comment'] ?? '')),
        ]);
        if ($saved) {
            AuditLog::record('update', BusinessProcessCategory::class, (int) $category->getID());
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" saved.', 'grcmanager'),
                $name
            )));
        }

        return $saved;
    }

    /** @param array<string, mixed> $post */
    private static function purge(array $post): bool
    {
        $category = self::postedCategory($post);
        if ($category === null) {
            return false;
        }
        $name = (string) $category->fields['name'];
        $id = (int) $category->getID();
        // Ses processus redeviennent « sans catégorie » (BusinessProcessCategory::cleanDBonPurge()).
        $purged = $category->delete(['id' => $id], true);
        if ($purged) {
            AuditLog::record('purge', BusinessProcessCategory::class, $id);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" deleted.', 'grcmanager'),
                $name
            )));
        }

        return $purged;
    }
}
