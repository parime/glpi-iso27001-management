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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ChoiceSearch;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\StandardRights;
use Html;
use Location;
use Session;

/**
 * Issue #1507 : socle commun des registres de la rubrique « Qualité (ISO 9001) » (éléments de sortie
 * non conformes, retours clients) : saisie vérifiée par checkInput() de la classe, champs figés après
 * la création, refus avec message, lien vérifié vers un objet lisible, non-conformité créée une seule
 * fois et rattachée à ISO 9001 (exigence CLAUSE de la classe), badges et listes des options de
 * recherche, traitement des envois de la fiche.
 *
 * Issue #1508 : sert aussi aux registres d'une autre norme (santé et sécurité au travail, ISO 45001) :
 * la non-conformité est rattachée à la norme de la classe (activeStandard(), Iso9001ScopedTrait ou
 * Iso45001ScopedTrait).
 */
trait QualityRegisterTrait
{
    /**
     * Normalise et vérifie la saisie ; false (avec un message) si elle est refusée.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    abstract private function checkInput(array $input, bool $isAdd): array|false;

    /**
     * Champs fixés à la création (saisi par, origine...), ignorés à la modification.
     *
     * @return list<string>
     */
    abstract protected static function fixedFields(): array;

    /**
     * Choix des options de recherche « specific », par champ.
     *
     * @return array<string, array<int|string, string>>
     */
    abstract protected static function selectChoices(): array;

    /** Clé de la norme du registre (StandardRules), donnée par Iso9001ScopedTrait ou Iso45001ScopedTrait. */
    abstract public static function activeStandard(): string;

    public function prepareInputForAdd($input)
    {
        $input = $this->checkInput(is_array($input) ? $input : [], true);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = is_array($input) ? $input : [];
        foreach (static::fixedFields() as $field) {
            unset($input[$field]);
        }

        return $this->checkInput($input, false);
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * Lien $field changé vers un objet $itemtype que la session ne peut pas lire ? Un lien déjà
     * enregistré et inchangé est accepté.
     *
     * @param array<string, mixed> $input
     * @param class-string $itemtype
     */
    private function linksUnreadable(array $input, string $field, string $itemtype): bool
    {
        $id = (int) ($input[$field] ?? 0);

        return $id > 0 && $id !== (int) ($this->fields[$field] ?? 0) && FormPreset::readableId($itemtype, $id) === 0;
    }

    /**
     * Message du premier lien changé vers un objet illisible, '' si tous sont lisibles.
     *
     * @param array<string, mixed> $input
     * @param array<string, array{0: class-string, 1: string}> $links champ => [classe, message]
     */
    private function unreadableLinkMessage(array $input, array $links): string
    {
        foreach ($links as $field => [$itemtype, $message]) {
            if ($this->linksUnreadable($input, $field, $itemtype)) {
                return $message;
            }
        }

        return '';
    }

    /** La session peut-elle créer la non-conformité de cet élément (une seule fois) ? */
    public function canCreateNonconformity(): bool
    {
        return !$this->isNewItem()
            && (int) ($this->fields['nonconformities_id'] ?? 0) === 0
            && (bool) $this->can((int) $this->getID(), UPDATE)
            && (bool) Nonconformity::canCreate()
            && StandardRights::has(static::activeStandard());
    }

    /**
     * Crée la non-conformité (titre, lignes de description, responsable), rattachée à la norme de la
     * classe (ISO 9001, ISO 45001) avec l'exigence CLAUSE de la classe, et l'y lie.
     *
     * @param list<string> $lines
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    private function addLinkedNonconformity(string $title, array $lines, int $owner): int
    {
        return SourceLock::run(static::getTable(), (int) $this->getID(), function () use ($title, $lines, $owner): int {
            $this->getFromDB((int) $this->getID());

            return $this->addLinkedNonconformityLocked($title, $lines, $owner);
        }) ?? 0;
    }

    /**
     * Corps de addLinkedNonconformity(), exécuté sous le verrou de l'élément : une seule non-conformité.
     *
     * @param list<string> $lines
     */
    private function addLinkedNonconformityLocked(string $title, array $lines, int $owner): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $nc = new Nonconformity();
        $nc->channelRestricted = true;
        $ncId = (int) $nc->add([
            'title'                 => mb_substr($title, 0, 255),
            'description'           => implode("\n", $lines),
            'entities_id'           => (int) $this->fields['entities_id'],
            'requirement_reference' => self::CLAUSE,
            'severity'              => 'minor',
            'users_id'              => $owner,
        ]);
        if ($ncId <= 0) {
            return 0;
        }
        ItemStandard::set(Nonconformity::class, $ncId, [static::activeStandard()]);
        $this->update(['id' => (int) $this->getID(), 'nonconformities_id' => $ncId]);

        return $ncId;
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = static::selectChoices()[$field] ?? null;
        if ($choices === null) {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return ChoiceSearch::select($name, $choices, ['display' => false, 'value' => $value] + $options);
    }

    /**
     * Badge d'une colonne à valeurs fermées, null si $field n'en fait pas partie.
     *
     * @param array<string, array{0: callable(mixed): string, 1: array<int|string, string>, 2: callable(string): array{
     *     color: string, icon: string}}> $badges colonne => [normalisation, libellés, style]
     */
    private static function badgeValue(string $field, mixed $values, array $badges): ?string
    {
        if (!isset($badges[$field])) {
            return null;
        }
        [$normalize, $labels, $style] = $badges[$field];
        $key = $normalize(is_array($values) ? ($values[$field] ?? '') : $values);

        return self::badge($labels[$key], $style($key));
    }

    /**
     * Option de recherche sur une colonne de la table de l'élément ; les listes fermées et les textes
     * longs ne sont pas modifiables en masse.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function columnOption(
        int $id,
        string $field,
        string $name,
        string $datatype,
        array $extra = []
    ): array {
        $option = [
            'id' => $id, 'table' => static::getTable(), 'field' => $field, 'name' => $name, 'datatype' => $datatype,
        ];
        if ($datatype === 'specific') {
            $option['searchtype'] = ['equals', 'notequals'];
        }
        if (in_array($datatype, ['itemlink', 'specific', 'text', 'number'], true)) {
            $option['massiveaction'] = false;
        }

        return $extra + $option;
    }

    /**
     * Options de recherche de fin de registre à partir de $firstId : responsable du suivi, lieu,
     * non-conformité liée, puis périmètre d'entités.
     *
     * @return list<array<string, mixed>>
     */
    private static function followUpOptions(int $firstId, string $ownerLabel): array
    {
        global $DB;

        $links = [
            ['glpi_users', 'name', 'users_id_owner', $ownerLabel, 'dropdown'],
            ['glpi_locations', 'completename', 'locations_id', Location::getTypeName(1), 'dropdown'],
            [Nonconformity::getTable(), 'title', 'nonconformities_id', Nonconformity::getTypeName(1), 'itemlink'],
        ];
        $tab = [];
        foreach ($links as $i => [$table, $field, $linkfield, $name, $datatype]) {
            // Une action n'a pas de lieu : proposer ce critère donnait une page d'erreur.
            if (!$DB->fieldExists(static::getTable(), $linkfield)) {
                continue;
            }
            $tab[] = [
                'id' => $firstId + $i, 'table' => $table, 'field' => $field, 'linkfield' => $linkfield,
                'name' => $name, 'datatype' => $datatype, 'massiveaction' => false,
            ] + ($table === 'glpi_users' ? ['right' => 'all'] : []);
        }

        return [...$tab, ...EntityPerimeter::searchOptions(static::getTable())];
    }

    /** @param array{color: string, icon: string} $style */
    private static function badge(string $label, array $style): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/_badge.html.twig', [
            'label' => $label,
            'class' => sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            'icon'  => $style['icon'],
        ]);
    }

    /**
     * Envois de la fiche (front/<page>.form.php) : ajout, purge, modification, création de la
     * non-conformité, sinon affichage avec $displayOptions. Droit ET entité de l'élément visé (check)
     * pour chaque écriture ; jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $displayOptions
     */
    public static function handleFormRequest(array $post, array $displayOptions): void
    {
        $item = new static();
        if (isset($post['add'])) {
            $item->check(-1, CREATE, $post);
            if ($item->add($post) && $_SESSION['glpibackcreated']) {
                Html::redirect($item->getLinkURL());
            }
            Html::back();
        } elseif (isset($post['purge'])) {
            $item->check((int) ($post['id'] ?? 0), PURGE);
            $item->delete($post, true);
            Html::redirect(static::getSearchURL());
        } elseif (isset($post['update'])) {
            $item->check((int) ($post['id'] ?? 0), UPDATE);
            $item->update($post);
            Html::back();
        } elseif (isset($post['create_nonconformity'])) {
            $item->check((int) ($post['id'] ?? 0), UPDATE);
            $ncId = $item->createNonconformity();
            if ($ncId > 0) {
                Session::addMessageAfterRedirect(htmlescape(__('Nonconformity created.', 'grcmanager')));
                Html::redirect(Nonconformity::getFormURLWithID($ncId));
            }
            Html::back();
        } else {
            Menu::header(static::class, static::getTypeName(1));
            $item->display($displayOptions);
            Html::footer();
        }
    }
}
