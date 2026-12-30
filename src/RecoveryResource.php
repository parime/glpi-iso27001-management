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

use CommonDBTM;
use CommonGLPI;
use Document;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RecoveryResourceBase;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\RecoveryNeedsTables;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessImpactRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules as Rules;
use Group;
use Location;
use Log;
use Profile_User;
use Session;
use User;

/**
 * Issue #1896 : ressource nécessaire à la reprise d'un processus métier, et onglet « Ressources de
 * reprise » de sa fiche (niveau minimal d'activité par palier, ressources, contrôles : RecoveryNeeds).
 *
 * Personnes, équipes, sites de repli et documents vitaux sont des objets de GLPI ; les applications,
 * matériels et fournisseurs se choisissent parmi les dépendances déjà liées au processus
 * (BusinessProcessItem), pour ne rien saisir deux fois.
 *
 * Droit de la continuité et entité du processus : lire avec lui, modifier avec lui, rien de plus.
 */
class RecoveryResource extends RecoveryResourceBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const PROCESS_FIELD = 'plugin_grcmanager_businessprocesses_id';

    /** Types choisis librement => champ du formulaire. Les autres viennent des dépendances. */
    public const FREE_ITEMTYPES = [
        User::class     => 'users_id',
        Group::class    => 'groups_id',
        Location::class => 'locations_id',
        Document::class => 'documents_id',
    ];

    public static function getTable($classname = null)
    {
        return RecoveryNeedsTables::RESOURCES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Recovery resource', 'Recovery resources', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-users-group';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof BusinessProcess || $item->isNewItem() || !BusinessProcess::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            countElementsInTable(self::getTable(), [self::PROCESS_FIELD => $item->getID()]),
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (
            !$item instanceof BusinessProcess || $item->isNewItem() || !BusinessProcess::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $canEdit = BusinessProcess::canUpdate() && $item->can($item->getID(), UPDATE);
        PageHelp::show('recoveryneeds');
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/recovery_needs.html.twig', [
            'item'         => $item,
            'needs'        => RecoveryNeeds::analyze($item),
            'issues'       => RecoveryNeeds::issueLabels(),
            'sections'     => RecoveryNeeds::sections(),
            'durations'    => BusinessProcess::getDurationOptions(),
            'dependencies' => $canEdit ? self::dependencyChoices($item) : [],
            'data'         => BusinessData::canView() ? BusinessDataProcess::dataForProcess($item) : null,
            'can_edit'     => $canEdit,
            'can_document' => (bool) Document::canView(),
            'max_count'    => Rules::MAX_COUNT,
            'form_url'     => self::getFormURL(),
            'strategy_url' => TabLink::forItem(
                BusinessProcess::class,
                (int) $item->getID(),
                BusinessProcessRecovery::class
            ),
            'items_url'    => TabLink::forItem(
                BusinessProcess::class,
                (int) $item->getID(),
                BusinessProcessItem::class
            ),
        ]);

        return true;
    }

    /**
     * Dépendances lisibles du processus qui ne sont pas encore marquées nécessaires à la reprise.
     *
     * @return array<string, string> « Itemtype:id » => libellé
     */
    private static function dependencyChoices(BusinessProcess $process): array
    {
        $choices = BusinessProcessRecovery::assetChoices($process);
        foreach ((new self())->find([self::PROCESS_FIELD => (int) $process->getID()]) as $row) {
            unset($choices[$row['itemtype'] . ':' . $row['items_id']]);
        }

        return $choices;
    }

    /**
     * La personne peut-elle désigner cet élément pour ce processus ? Personne, équipe ou lieu de ses
     * entités ; document qu'elle peut lire ; sinon une dépendance lisible du processus.
     */
    public static function isAllowed(BusinessProcess $process, string $itemtype, int $itemsId): bool
    {
        if ($itemsId <= 0) {
            return false;
        }
        if ($itemtype === User::class) {
            $user = new User();

            return $user->getFromDB($itemsId) && !empty($user->fields['is_active'])
                && empty($user->fields['is_deleted'])
                && Session::haveAccessToOneOfEntities(Profile_User::getUserEntities($itemsId, true));
        }
        if ($itemtype === Group::class || $itemtype === Location::class) {
            return self::inSessionEntities($itemtype === Group::class ? new Group() : new Location(), $itemsId);
        }
        if ($itemtype === Document::class) {
            // can() applique aussi le registre des documents restreints.
            return (new Document())->can($itemsId, READ);
        }

        return array_key_exists($itemtype . ':' . $itemsId, BusinessProcessRecovery::assetChoices($process));
    }

    /** L'élément existe et il est visible depuis les entités de la session. */
    public static function inSessionEntities(CommonDBTM $item, int $itemsId): bool
    {
        return $item->getFromDB($itemsId) && Session::haveAccessToEntity(
            (int) ($item->fields['entities_id'] ?? 0),
            !empty($item->fields['is_recursive'])
        );
    }

    public function prepareInputForAdd($input)
    {
        $process = new BusinessProcess();
        $itemtype = is_string($input['itemtype'] ?? null) ? $input['itemtype'] : '';
        $itemsId = (int) ($input['items_id'] ?? 0);
        if (
            !$process->getFromDB((int) ($input[self::PROCESS_FIELD] ?? 0))
            || !BusinessProcess::canUpdate() || !$process->can($process->getID(), UPDATE)
        ) {
            return false;
        }
        if (!self::isAllowed($process, $itemtype, $itemsId)) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose a resource you can see.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        $existing = [
            self::PROCESS_FIELD => (int) $process->getID(), 'itemtype' => $itemtype, 'items_id' => $itemsId,
        ];
        if (countElementsInTable(self::getTable(), $existing) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This resource is already listed for the process.', 'grcmanager')),
                false,
                WARNING
            );

            return false;
        }

        return $existing + self::cleanDetails($input);
    }

    public function prepareInputForUpdate($input)
    {
        // Seuls le palier et le commentaire changent : le processus et l'élément restent ceux du lien.
        return ['id' => (int) ($input['id'] ?? 0)] + array_intersect_key(self::cleanDetails($input), $input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{from_hours: int, comment: string}
     */
    private static function cleanDetails(array $input): array
    {
        return [
            'from_hours' => BusinessImpactRules::sanitizeDuration($input['from_hours'] ?? 0),
            'comment'    => mb_substr(trim((string) ($input['comment'] ?? '')), 0, 255),
        ];
    }

    public function getProcess(): ?BusinessProcess
    {
        $process = new BusinessProcess();

        return $process->getFromDB((int) ($this->fields[self::PROCESS_FIELD] ?? 0)) ? $process : null;
    }

    private function followsProcess(bool $write): bool
    {
        $process = $this->getProcess();
        if ($process === null) {
            return false;
        }

        return $write
            ? BusinessProcess::canUpdate() && $process->can($process->getID(), UPDATE)
            : BusinessProcess::canView() && $process->can($process->getID(), READ);
    }

    public function canViewItem(): bool
    {
        return $this->followsProcess(false);
    }

    public function canCreateItem(): bool
    {
        return $this->followsProcess(true);
    }

    public function canUpdateItem(): bool
    {
        return $this->followsProcess(true);
    }

    public function canDeleteItem(): bool
    {
        return $this->followsProcess(true);
    }

    public function canPurgeItem(): bool
    {
        return $this->followsProcess(true);
    }

    public function post_addItem()
    {
        $this->history(Log::HISTORY_ADD_SUBITEM);
    }

    public function post_purgeItem()
    {
        $this->history(Log::HISTORY_DELETE_SUBITEM);
    }

    private function history(int $action): void
    {
        $label = sprintf('%s : %s #%d', self::getTypeName(1), $this->fields['itemtype'], $this->fields['items_id']);
        Log::history(
            (int) $this->fields[self::PROCESS_FIELD],
            BusinessProcess::class,
            $action === Log::HISTORY_ADD_SUBITEM ? [0, '', $label] : [0, $label, ''],
            self::class,
            $action
        );
    }

    /** Un élément supprimé définitivement n'est plus une ressource ; un lieu perd aussi sa capacité. */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return;
        }
        $DB->delete(self::getTable(), ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
        if ($item instanceof Location) {
            $DB->delete(RecoveryNeedsTables::SITES, ['locations_id' => (int) $item->getID()]);
        }
    }

    /** Une dépendance retirée du processus n'est plus nécessaire à sa reprise. */
    public static function forgetDependency(int $processId, string $itemtype, int $itemsId): void
    {
        (new self())->deleteByCriteria([
            self::PROCESS_FIELD => $processId, 'itemtype' => $itemtype, 'items_id' => $itemsId,
        ]);
    }

    /** Un processus supprimé définitivement emporte ses paliers et ses ressources. */
    public static function forgetProcess(int $processId): void
    {
        global $DB;

        foreach ([RecoveryNeedsTables::LEVELS, RecoveryNeedsTables::RESOURCES] as $table) {
            $DB->delete($table, [self::PROCESS_FIELD => $processId]);
        }
    }
}
