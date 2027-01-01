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

namespace GlpiPlugin\Grcmanager\Traits;

use CommonDBTM;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemResource;
use GlpiPlugin\Grcmanager\ChoiceSearch;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Menu;
use Html;
use Log;

/**
 * Issue #1892 : ce que partagent les modèles et les jeux de données d'IA. Droits, entités et activation du
 * registre des systèmes d'IA ; objets liés jamais nommés à qui n'a pas le droit de les lire (champ absent
 * de la fiche, aucune colonne de recherche, historique sans nom) ; envois de la fiche.
 */
trait AiResourceRegisterTrait
{
    use FrameworkGatedRegisterTrait;

    /**
     * Objets liés : champ => classe. Le responsable doit seulement exister.
     *
     * @return array<string, class-string<CommonDBTM>>
     */
    abstract private static function linkFields(): array;

    /** @return array<string, string> libellé de chaque lien dans l'historique */
    abstract private static function linkLabels(): array;

    /**
     * Contrôle et nettoyage des champs propres à la classe.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    abstract private function cleanInput(array $input): array;

    public static function isModuleEnabled(): bool
    {
        return AiSystem::isModuleEnabled();
    }

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);

        return $input === false ? false : $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkInput(EntityPerimeter::guardUpdate($input), false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                return self::refuse(__('The name is required.', 'grcmanager'));
            }
        }
        foreach (self::linkFields() as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $current = $isAdd ? 0 : (int) ($this->fields[$field] ?? 0);
            if ($input[$field] === $current) {
                continue;
            }
            // Ni le nouveau lien ni celui qu'il remplace ne peuvent être illisibles pour la personne.
            $replacesHidden = $current > 0 && self::isHidden($itemtype, $current);
            if ($replacesHidden || ($input[$field] > 0 && !self::canSeeLinkedItem($itemtype, $input[$field]))) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $this->cleanInput($input);
    }

    /**
     * L'objet existe mais la personne ne peut pas le lire (un objet supprimé n'est pas « caché »).
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    private static function isHidden(string $itemtype, int $id): bool
    {
        if ($id <= 0 || !(new $itemtype())->getFromDB($id)) {
            return false;
        }

        return !(bool) $itemtype::canView() || !self::canSeeLinkedItem($itemtype, $id);
    }

    /**
     * Liens montrés sur la fiche : type lisible, et objet déjà lié lisible.
     *
     * @return array<string, bool>
     */
    private function shownLinks(): array
    {
        $shown = [];
        foreach (self::linkFields() as $field => $itemtype) {
            $shown[$field] = (bool) $itemtype::canView()
                && !self::isHidden($itemtype, (int) ($this->fields[$field] ?? 0));
        }

        return $shown;
    }

    /** Lien modifié : noté dans l'historique sans nommer l'objet, que ses lecteurs ne peuvent pas tous lire. */
    private function noteChangedLinks(bool $history): void
    {
        foreach (self::linkLabels() as $field => $label) {
            if ($history && in_array($field, $this->updates, true)) {
                $this->note(sprintf(__('Link changed: %s', 'grcmanager'), $label));
            }
        }
    }

    /** Ligne de l'historique de la fiche. */
    public function note(string $message): void
    {
        Log::history((int) $this->getID(), self::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /** Un élément supprimé définitivement quitte les systèmes d'IA. */
    public function cleanDBonPurge()
    {
        AiSystemResource::forgetResource(self::class, (int) $this->getID());
    }

    /**
     * Éléments des entités de la session, par nom (vide sans le droit de lire le registre).
     *
     * @param array<string, mixed> $where
     * @return array<int, array<string, mixed>> id => ligne
     */
    public static function rowsOf(array $where = []): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge($where, EntityPerimeter::criteria(self::getTable())),
                'ORDER' => ['name', 'id'],
            ]) as $row
        ) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /** Cadre « Systèmes d'IA qui l'utilisent », sous la fiche : seulement ceux que la personne peut lire. */
    private function showUsedBy(): void
    {
        if (!$this->isNewItem()) {
            TemplateRenderer::getInstance()->display('@grcmanager/_ai_resource_used_by.html.twig', [
                'rows' => AiSystemResource::usedBy(self::class, (int) $this->getID()),
            ]);
        }
    }

    /**
     * Colonne de recherche de la table de l'élément.
     *
     * @return array<string, mixed>
     */
    private static function column(int $id, string $field, string $name, string $datatype): array
    {
        return ['id' => $id, 'table' => self::getTable(), 'field' => $field, 'name' => $name, 'datatype' => $datatype]
            + ($datatype === 'specific' ? ['searchtype' => ['equals', 'notequals']] : [])
            + ['massiveaction' => false];
    }

    /**
     * Colonnes communes : nom, numéro, responsable, commentaires, dernière modification, entité.
     *
     * @return list<array<string, mixed>>
     */
    private static function commonColumns(): array
    {
        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::column(1, 'name', __('Name'), 'itemlink'),
            self::column(2, 'id', __('ID'), 'number'),
            [
                'id' => 3, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
                'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            self::column(4, 'comment', __('Comments'), 'text'),
            self::column(5, 'date_mod', __('Last update'), 'datetime'),
            ...EntityPerimeter::searchOptions(self::getTable()),
        ];
    }

    /** @return array<string, array<int|string, string>> choix des colonnes à valeurs fermées */
    abstract private static function choicesByField(): array;

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $choices = self::choicesByField()[$field] ?? null;
        if ($choices === null) {
            return parent::getSpecificValueToDisplay($field, $values, $options);
        }
        $value = (string) (is_array($values) ? ($values[$field] ?? '') : $values);

        return htmlescape($choices[$value] ?? $value);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = self::choicesByField()[$field] ?? null;
        if ($choices === null) {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return ChoiceSearch::select($name, $choices, ['display' => false, 'value' => $value] + $options);
    }

    /**
     * Envois de la fiche, sinon affichage. Droit ET entité de l'élément visé (check) pour chaque écriture ;
     * jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     */
    public static function handleRequest(array $post, int $id): void
    {
        $item = new self();
        if (isset($post['add'])) {
            $item->check(-1, CREATE, $post);
            if ($item->add($post) && $_SESSION['glpibackcreated']) {
                Html::redirect($item->getLinkURL());
            }
            Html::back();
        } elseif (isset($post['purge'])) {
            $item->check((int) ($post['id'] ?? 0), PURGE);
            Html::redirect($item->delete($post, true) ? self::getSearchURL() : $item->getLinkURL());
        } elseif (isset($post['update'])) {
            $item->check((int) ($post['id'] ?? 0), UPDATE);
            $item->update($post);
            Html::back();
        } else {
            Menu::header(self::class, self::getTypeName(1));
            $item->display(['id' => $id]);
            Html::footer();
        }
    }
}
