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

use CommonGLPI;
use CronTask;
use Document;
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Install\PolicyAudienceTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules;
use GlpiPlugin\Grcmanager\Services\Policy\AcknowledgementRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Group;
use Group_User;
use Html;
use NotificationEvent;
use Preference;
use Profile;
use Profile_User;
use Session;
use User;

/**
 * Issue #535 : prise de connaissance des politiques de sécurité par leur public (A.5.1, A.6.3).
 *
 * Sur une politique approuvée, le responsable définit un public cible (groupes, profils, entités)
 * et un délai de réponse, puis lance une campagne : chaque personne du public (comptes actifs) est
 * prévenue et confirme depuis ses préférences (onglet « Politiques à lire ») ou « Mon espace GRC ».
 * L'accès au texte et aux documents suit le public du moment, jamais celui du lancement ; les lignes
 * de campagne sont la preuve des confirmations et ne sont pas effacées. Une personne arrivée depuis
 * est prévenue et attendue ; une personne sortie sans avoir confirmé ne l'est plus (syncAudience()).
 * Une nouvelle version d'une politique déjà diffusée relance une campagne ; la précédente reste en
 * historique, remplacée. Les retardataires sont relancés chaque semaine par une notification, sans
 * autre conséquence. À la clôture, le rapport (taux par entité, retardataires) est archivé comme
 * preuve sur la mesure A.5.1 et sur la politique.
 *
 * Le moteur de campagne de la charte d'assetsign (signature électronique) n'est pas repris : il est
 * propre à la charte et à son plugin ; la prise de connaissance reste autonome dans ce plugin.
 *
 * Les personnes du public n'ont en général aucun droit sur le plugin : elles ne voient que leurs
 * propres lignes, et lisent les documents de la politique par front/policyacknowledgement.send.php.
 * Les gestionnaires (droit de lecture des politiques) ne voient que les lignes des entités de leur
 * session.
 */
class PolicyAcknowledgement extends CommonGLPI
{
    public const AUDIENCE_TABLE = 'glpi_plugin_grcmanager_policyaudiences';
    public const CAMPAIGNS_TABLE = 'glpi_plugin_grcmanager_policycampaigns';
    public const LINES_TABLE = 'glpi_plugin_grcmanager_policycampaigns_users';

    public const REQUEST_EVENT = 'policy_acknowledgement_request';
    public const REMINDER_EVENT = 'policy_acknowledgement_reminder';

    /** Campagnes dont le public et les lignes sont lus ensemble par sendReminders(). */
    private const CAMPAIGNS_PER_READ = 50;

    /** Mesure de l'Annexe A où le rapport de clôture est archivé. */
    public const CONTROL_CODE = 'A.5.1';

    public static function getTypeName($nb = 0)
    {
        return __('Policy acknowledgement', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-check';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/policyacknowledgement.form.php';
    }

    /** Onglet « Politiques à lire » des préférences de l'utilisateur connecté. */
    public static function getMineURL(): string
    {
        global $CFG_GLPI;

        return TabLink::url($CFG_GLPI['root_doc'] . '/front/preference.php', self::class);
    }

    /** Même lien, absolu (notifications). */
    public static function getMineAbsoluteURL(): string
    {
        global $CFG_GLPI;

        return TabLink::url(rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . '/front/preference.php', self::class);
    }

    public static function getExportURL(int $campaignId, string $format): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/policyacknowledgement.export.php?id='
            . $campaignId . '&format=' . $format;
    }

    public static function getDownloadURL(int $policyId, int $documentsId): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/policyacknowledgement.send.php?policies_id='
            . $policyId . '&documents_id=' . $documentsId;
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function getAudienceTypes(): array
    {
        return [
            AcknowledgementRules::AUDIENCE_GROUP   => [__('Group', 'grcmanager'), 'ti-users-group'],
            AcknowledgementRules::AUDIENCE_PROFILE => [__('Profile', 'grcmanager'), 'ti-id-badge-2'],
            AcknowledgementRules::AUDIENCE_ENTITY  => [__('Entity', 'grcmanager'), 'ti-building'],
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Public cible
    // ---------------------------------------------------------------------------------------------

    /**
     * @return list<array{id: int, itemtype: string, items_id: int, is_recursive: int, name: string,
     *     type_label: string, icon: string}>
     */
    public static function getAudience(int $policyId): array
    {
        global $DB;

        $types = self::getAudienceTypes();
        $list = [];
        foreach (
            $DB->request([
                'FROM'  => self::AUDIENCE_TABLE,
                'WHERE' => ['plugin_grcmanager_policies_id' => $policyId],
                'ORDER' => ['itemtype', 'id'],
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            if (!AcknowledgementRules::isAudienceType($itemtype)) {
                continue;
            }
            $list[] = [
                'id'           => (int) $row['id'],
                'itemtype'     => $itemtype,
                'items_id'     => (int) $row['items_id'],
                'is_recursive' => (int) $row['is_recursive'],
                'name'         => (string) Dropdown::getDropdownName($itemtype::getTable(), (int) $row['items_id']),
                'type_label'   => $types[$itemtype][0],
                'icon'         => $types[$itemtype][1],
            ];
        }

        return $list;
    }

    public static function hasAudience(int $policyId): bool
    {
        return self::getAudience($policyId) !== [];
    }

    public static function addAudience(int $policyId, string $itemtype, int $itemsId, bool $recursive = false): bool
    {
        global $DB;

        if ($policyId <= 0 || $itemsId < 0 || !AcknowledgementRules::isAudienceType($itemtype)) {
            return false;
        }
        // L'entité racine (0) est une entité valide ; un groupe ou un profil doit exister.
        if (!($itemtype === AcknowledgementRules::AUDIENCE_ENTITY && $itemsId === 0)) {
            $item = new $itemtype();
            if (!$item->getFromDB($itemsId)) {
                return false;
            }
        }
        $where = ['plugin_grcmanager_policies_id' => $policyId, 'itemtype' => $itemtype, 'items_id' => $itemsId];
        $recursive = $itemtype === AcknowledgementRules::AUDIENCE_ENTITY && $recursive ? 1 : 0;
        if (countElementsInTable(self::AUDIENCE_TABLE, $where) > 0) {
            $DB->update(self::AUDIENCE_TABLE, ['is_recursive' => $recursive], $where);

            return true;
        }

        return $DB->insert(self::AUDIENCE_TABLE, $where + [
            'is_recursive'  => $recursive,
            'date_creation' => date('Y-m-d H:i:s'),
        ]) !== false;
    }

    public static function removeAudience(int $policyId, int $audienceId): bool
    {
        global $DB;

        return $DB->delete(self::AUDIENCE_TABLE, [
            'id'                            => $audienceId,
            'plugin_grcmanager_policies_id' => $policyId,
        ]) !== false;
    }

    /**
     * Public cible, entités étendues à leurs sous-entités quand elles sont récursives.
     *
     * @return array{groups: list<int>, profiles: list<int>, entities: list<int>}
     */
    public static function audienceDefinition(int $policyId): array
    {
        return self::audienceDefinitions([$policyId])[$policyId];
    }

    /**
     * @param list<int> $policyIds
     * @return array<int, array{groups: list<int>, profiles: list<int>, entities: list<int>}> par politique
     */
    private static function audienceDefinitions(array $policyIds): array
    {
        $definitions = array_fill_keys($policyIds, ['groups' => [], 'profiles' => [], 'entities' => []]);
        $rows = LinkedItems::rowsBy(
            self::AUDIENCE_TABLE,
            'plugin_grcmanager_policies_id',
            $policyIds,
            [],
            ['itemtype', 'id']
        );
        foreach (array_merge([], ...array_values($rows)) as $row) {
            $definition = &$definitions[(int) $row['plugin_grcmanager_policies_id']];
            $itemsId = (int) $row['items_id'];
            if ($row['itemtype'] === AcknowledgementRules::AUDIENCE_GROUP) {
                $definition['groups'][] = $itemsId;
            } elseif ($row['itemtype'] === AcknowledgementRules::AUDIENCE_PROFILE) {
                $definition['profiles'][] = $itemsId;
            } elseif ($row['itemtype'] === AcknowledgementRules::AUDIENCE_ENTITY) {
                $entities = (int) $row['is_recursive'] === 1
                    ? array_values(array_map('intval', getSonsOf(Entity::getTable(), $itemsId)))
                    : [$itemsId];
                $definition['entities'] = array_values(array_unique(array_merge($definition['entities'], $entities)));
            }
            unset($definition);
        }

        return $definitions;
    }

    /**
     * Comptes actifs du public cible, avec l'entité où ils sont comptés.
     *
     * @return array<int, int> users_id => entities_id
     */
    public static function resolveMembers(int $policyId): array
    {
        return self::resolveMembersOf([$policyId])[$policyId];
    }

    /**
     * resolveMembers() pour plusieurs politiques : les personnes de tous les publics sont lues ensemble.
     *
     * @param list<int> $policyIds
     * @return array<int, array<int, int>> par politique
     */
    private static function resolveMembersOf(array $policyIds): array
    {
        $definitions = self::audienceDefinitions($policyIds);
        $users = self::audienceUsers([
            'groups'   => array_values(array_unique(array_merge([], ...array_column($definitions, 'groups')))),
            'profiles' => array_values(array_unique(array_merge([], ...array_column($definitions, 'profiles')))),
            'entities' => array_values(array_unique(array_merge([], ...array_column($definitions, 'entities')))),
        ]);

        return array_map(
            static fn (array $definition): array => AcknowledgementRules::members($definition, $users),
            $definitions
        );
    }

    /**
     * Comptes actifs d'un public, avec leurs groupes et leurs habilitations (AcknowledgementRules::members()).
     *
     * @param array{groups: list<int>, profiles: list<int>, entities: list<int>} $definition
     * @return array<int, array{default_entity: int|null, groups: list<int>,
     *     authorizations: list<array{profiles_id: int, entities_id: int}>}>
     */
    private static function audienceUsers(array $definition): array
    {
        global $DB;

        $candidates = [];
        if ($definition['groups'] !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['users_id'],
                    'FROM'   => Group_User::getTable(),
                    'WHERE'  => ['groups_id' => $definition['groups']],
                ]) as $row
            ) {
                $candidates[(int) $row['users_id']] = true;
            }
        }
        $or = [];
        if ($definition['profiles'] !== []) {
            $or[] = ['profiles_id' => $definition['profiles']];
        }
        if ($definition['entities'] !== []) {
            $or[] = ['entities_id' => $definition['entities']];
        }
        if ($or !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['users_id'],
                    'FROM'   => Profile_User::getTable(),
                    'WHERE'  => ['OR' => $or],
                ]) as $row
            ) {
                $candidates[(int) $row['users_id']] = true;
            }
        }
        if ($candidates === []) {
            return [];
        }

        $users = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'entities_id'],
                'FROM'   => User::getTable(),
                'WHERE'  => ['id' => array_keys($candidates), 'is_active' => 1, 'is_deleted' => 0],
            ]) as $row
        ) {
            $users[(int) $row['id']] = [
                'default_entity' => $row['entities_id'] === null ? null : (int) $row['entities_id'],
                'groups'         => [],
                'authorizations' => [],
            ];
        }
        if ($users === []) {
            return [];
        }
        foreach (
            $DB->request([
                'SELECT' => ['users_id', 'groups_id'],
                'FROM'   => Group_User::getTable(),
                'WHERE'  => ['users_id' => array_keys($users)],
            ]) as $row
        ) {
            $users[(int) $row['users_id']]['groups'][] = (int) $row['groups_id'];
        }
        foreach (
            $DB->request([
                'SELECT' => ['users_id', 'profiles_id', 'entities_id'],
                'FROM'   => Profile_User::getTable(),
                'WHERE'  => ['users_id' => array_keys($users)],
                'ORDER'  => ['id'],
            ]) as $row
        ) {
            $users[(int) $row['users_id']]['authorizations'][] = [
                'profiles_id' => (int) $row['profiles_id'],
                'entities_id' => (int) $row['entities_id'],
            ];
        }

        return $users;
    }

    /**
     * Politiques dont la personne fait partie du public en ce moment, avec l'entité où elle est
     * comptée. Même règle que resolveMembers(), lue du côté de la personne : quelques requêtes, quel
     * que soit le nombre de comptes et de politiques.
     *
     * @param int $policyId une seule politique, 0 pour toutes
     * @return array<int, int> plugin_grcmanager_policies_id => entities_id
     */
    public static function policiesOfMember(int $usersId, int $policyId = 0): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $user = $DB->request([
            'SELECT' => ['entities_id'],
            'FROM'   => User::getTable(),
            'WHERE'  => ['id' => $usersId, 'is_active' => 1, 'is_deleted' => 0],
        ])->current();
        if ($user === null) {
            return [];
        }
        $groups = [];
        foreach (
            $DB->request([
                'SELECT' => ['groups_id'],
                'FROM'   => Group_User::getTable(),
                'WHERE'  => ['users_id' => $usersId],
            ]) as $row
        ) {
            $groups[] = (int) $row['groups_id'];
        }
        $authorizations = [];
        // Entité d'une habilitation => entités du public qui la couvrent avec leurs sous-entités.
        $ancestors = [];
        foreach (
            $DB->request([
                'SELECT' => ['profiles_id', 'entities_id'],
                'FROM'   => Profile_User::getTable(),
                'WHERE'  => ['users_id' => $usersId],
                'ORDER'  => ['id'],
            ]) as $row
        ) {
            $entityId = (int) $row['entities_id'];
            $authorizations[] = ['profiles_id' => (int) $row['profiles_id'], 'entities_id' => $entityId];
            $ancestors[$entityId] ??= array_map(
                'intval',
                array_values(getAncestorsOf(Entity::getTable(), $entityId))
            );
        }

        $or = [];
        if ($groups !== []) {
            $or[] = ['itemtype' => AcknowledgementRules::AUDIENCE_GROUP, 'items_id' => $groups];
        }
        if ($authorizations !== []) {
            $or[] = [
                'itemtype' => AcknowledgementRules::AUDIENCE_PROFILE,
                'items_id' => array_values(array_unique(array_column($authorizations, 'profiles_id'))),
            ];
            $or[] = [
                'itemtype' => AcknowledgementRules::AUDIENCE_ENTITY,
                'items_id' => array_values(array_unique(array_merge(array_keys($ancestors), ...$ancestors))),
            ];
        }
        if ($or === []) {
            return [];
        }
        $definitions = [];
        foreach (
            $DB->request([
                'FROM'  => self::AUDIENCE_TABLE,
                'WHERE' => ['OR' => $or]
                    + ($policyId > 0 ? ['plugin_grcmanager_policies_id' => $policyId] : []),
            ]) as $row
        ) {
            $id = (int) $row['plugin_grcmanager_policies_id'];
            $itemsId = (int) $row['items_id'];
            $definitions[$id] ??= ['groups' => [], 'profiles' => [], 'entities' => []];
            if ($row['itemtype'] === AcknowledgementRules::AUDIENCE_GROUP) {
                $definitions[$id]['groups'][] = $itemsId;
            } elseif ($row['itemtype'] === AcknowledgementRules::AUDIENCE_PROFILE) {
                $definitions[$id]['profiles'][] = $itemsId;
            } else {
                foreach ($ancestors as $entityId => $above) {
                    if ($entityId === $itemsId || (!empty($row['is_recursive']) && in_array($itemsId, $above, true))) {
                        $definitions[$id]['entities'][] = $entityId;
                    }
                }
            }
        }
        $person = [$usersId => [
            'default_entity' => $user['entities_id'] === null ? null : (int) $user['entities_id'],
            'groups'         => $groups,
            'authorizations' => $authorizations,
        ]];
        $policies = [];
        foreach ($definitions as $id => $definition) {
            $members = AcknowledgementRules::members($definition, $person);
            if (isset($members[$usersId])) {
                $policies[$id] = $members[$usersId];
            }
        }

        return $policies;
    }

    // ---------------------------------------------------------------------------------------------
    // Campagnes
    // ---------------------------------------------------------------------------------------------

    /**
     * Campagnes d'une politique, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function getCampaigns(int $policyId): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::CAMPAIGNS_TABLE,
            'WHERE' => ['plugin_grcmanager_policies_id' => $policyId],
            'ORDER' => ['id DESC'],
        ]), false));
    }

    /**
     * Campagne en vigueur : la plus récente. Les précédentes sont remplacées.
     *
     * @return array<string, mixed>|null
     */
    public static function getCurrentCampaign(int $policyId): ?array
    {
        return self::getCampaigns($policyId)[0] ?? null;
    }

    /**
     * Campagne en vigueur de chaque politique, en une seule requête.
     *
     * @param list<int> $policyIds
     * @return array<int, array<string, mixed>> plugin_grcmanager_policies_id => campagne
     */
    public static function getCurrentCampaigns(array $policyIds): array
    {
        global $DB;

        $current = [];
        if ($policyIds === []) {
            return $current;
        }
        foreach (
            $DB->request([
                'FROM'  => self::CAMPAIGNS_TABLE,
                'WHERE' => ['plugin_grcmanager_policies_id' => $policyIds],
                'ORDER' => ['id DESC'],
            ]) as $row
        ) {
            $current[(int) $row['plugin_grcmanager_policies_id']] ??= $row;
        }

        return $current;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getCampaign(int $campaignId): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => self::CAMPAIGNS_TABLE, 'WHERE' => ['id' => $campaignId]])->current();

        return $row === null ? null : $row;
    }

    public static function isCurrent(array $campaign): bool
    {
        $current = self::getCurrentCampaign((int) $campaign['plugin_grcmanager_policies_id']);

        return $current !== null && (int) $current['id'] === (int) $campaign['id'];
    }

    /**
     * Lance une campagne pour la version approuvée de la politique et prévient son public.
     *
     * @return int nombre de personnes du public, -1 si la campagne ne peut pas être lancée
     */
    public static function launch(Policy $policy, int $actorId): int
    {
        global $DB;

        $policyId = $policy->getID();
        $current = self::getCurrentCampaign($policyId);
        $version = (string) ($policy->fields['version'] ?? '');
        if (
            !AcknowledgementRules::canLaunch(
                (string) ($policy->fields['status'] ?? ''),
                self::hasAudience($policyId),
                $current === null ? null : (string) $current['version'],
                $version
            )
        ) {
            return -1;
        }
        $members = self::resolveMembers($policyId);
        if ($members === []) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $DB->insert(self::CAMPAIGNS_TABLE, [
            'plugin_grcmanager_policies_id' => $policyId,
            'version'                       => $version,
            'status'                        => AcknowledgementRules::STATUS_OPEN,
            'users_id'                      => $actorId,
            'date_launch'                   => $now,
            'due_date'                      => AcknowledgementRules::dueDate(
                $now,
                AcknowledgementRules::sanitizeDays($policy->fields['acknowledgement_days'] ?? null)
            ),
            'date_creation'                 => $now,
            'date_mod'                      => $now,
        ]);
        $campaignId = (int) $DB->insertId();
        foreach ($members as $usersId => $entityId) {
            $DB->insert(self::LINES_TABLE, [
                'plugin_grcmanager_policycampaigns_id' => $campaignId,
                'users_id'                             => $usersId,
                'entities_id'                          => $entityId,
                'date_creation'                        => $now,
            ]);
        }
        $campaign = self::getCampaign($campaignId);
        NotificationEvent::raiseEvent(self::REQUEST_EVENT, $policy, [
            'entities_id' => 0,
            'users'       => array_keys($members),
            'due_date'    => (string) ($campaign['due_date'] ?? ''),
        ]);

        return count($members);
    }

    /**
     * Nouvelle version d'une politique déjà diffusée : nouvelle campagne (Policy::post_updateItem()).
     *
     * @return int nombre de personnes du public, 0 si aucune campagne n'a été relancée
     */
    public static function relaunchIfNewVersion(Policy $policy): int
    {
        $current = self::getCurrentCampaign($policy->getID());
        if (
            !AcknowledgementRules::shouldRelaunch(
                (string) ($policy->fields['status'] ?? ''),
                self::hasAudience($policy->getID()),
                $current === null ? null : (string) $current['version'],
                (string) ($policy->fields['version'] ?? '')
            )
        ) {
            return 0;
        }

        return max(0, self::launch($policy, (int) Session::getLoginUserID()));
    }

    /** Le public d'une campagne est suivi tant qu'elle est ouverte, en vigueur et la politique non retirée. */
    private static function followsAudience(array $campaign): bool
    {
        return self::followed([$campaign]) !== [];
    }

    /**
     * Campagnes de la liste dont le public est suivi (followsAudience()), en deux requêtes.
     *
     * @param list<array<string, mixed>> $campaigns
     * @return list<array<string, mixed>>
     */
    private static function followed(array $campaigns): array
    {
        global $DB;

        $open = array_filter(
            $campaigns,
            static fn (array $campaign): bool => $campaign['status'] === AcknowledgementRules::STATUS_OPEN
        );
        if ($open === []) {
            return [];
        }
        $policyIds = array_values(array_unique(
            array_map('intval', array_column($open, 'plugin_grcmanager_policies_id'))
        ));
        $current = self::getCurrentCampaigns($policyIds);
        $live = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'status'],
                'FROM'   => Policy::getTable(),
                'WHERE'  => ['id' => $policyIds],
            ]) as $policy
        ) {
            $live[(int) $policy['id']] = !PolicyLifecycle::isWithdrawn((string) $policy['status']);
        }

        return array_values(array_filter(
            $open,
            static function (array $campaign) use ($current, $live): bool {
                $policyId = (int) $campaign['plugin_grcmanager_policies_id'];

                return ($live[$policyId] ?? false) && (int) ($current[$policyId]['id'] ?? 0) === (int) $campaign['id'];
            }
        ));
    }

    /**
     * Met les lignes d'une campagne en accord avec le public du moment : une ligne pour chaque
     * personne arrivée depuis, `date_left` pour une personne sortie sans avoir confirmé (effacée si
     * elle revient). Aucune ligne n'est supprimée, aucune confirmation n'est modifiée.
     *
     * @param array<string, mixed> $campaign
     * @return list<int> personnes ajoutées
     */
    private static function syncAudience(array $campaign): array
    {
        if (!self::followsAudience($campaign)) {
            return [];
        }
        $campaignId = (int) $campaign['id'];

        return self::syncLines(
            $campaignId,
            self::resolveMembers((int) $campaign['plugin_grcmanager_policies_id']),
            LinkedItems::rowsBy(self::LINES_TABLE, 'plugin_grcmanager_policycampaigns_id', [$campaignId])[$campaignId]
                ?? [],
            false
        );
    }

    /**
     * syncAudience() pour un public et des lignes déjà lus.
     *
     * @param array<int, int> $members public du moment (resolveMembers())
     * @param list<array<string, mixed>> $lines toutes les lignes enregistrées de la campagne
     * @param bool $restrict n'ajouter que les personnes des entités de la session
     * @return list<int> personnes ajoutées
     */
    private static function syncLines(int $campaignId, array $members, array $lines, bool $restrict): array
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $left = $back = $known = [];
        foreach ($lines as $line) {
            $usersId = (int) $line['users_id'];
            $known[$usersId] = true;
            $isMarked = !empty($line[PolicyAudienceTables::DATE_LEFT]);
            if (isset($members[$usersId])) {
                if ($isMarked) {
                    $back[] = (int) $line['id'];
                }
            } elseif (!$isMarked && empty($line['date_acknowledged'])) {
                $left[] = (int) $line['id'];
            }
        }
        if ($left !== []) {
            $DB->update(self::LINES_TABLE, [PolicyAudienceTables::DATE_LEFT => $now], ['id' => $left]);
        }
        if ($back !== []) {
            $DB->update(self::LINES_TABLE, [PolicyAudienceTables::DATE_LEFT => null], ['id' => $back]);
        }
        $added = [];
        foreach (array_diff_key($members, $known) as $usersId => $entityId) {
            if ($restrict && !self::isEntityVisible($entityId)) {
                continue;
            }
            self::addLine($campaignId, $usersId, $entityId, $now);
            $added[] = $usersId;
        }

        return $added;
    }

    private static function addLine(int $campaignId, int $usersId, int $entityId, string $now): int
    {
        global $DB;

        $DB->insert(self::LINES_TABLE, [
            'plugin_grcmanager_policycampaigns_id' => $campaignId,
            'users_id'                             => $usersId,
            'entities_id'                          => $entityId,
            'date_creation'                        => $now,
        ]);

        return (int) $DB->insertId();
    }

    /** Même périmètre que getEntitiesRestrictCriteria(), pour une ligne qui n'est pas encore en base. */
    private static function isEntityVisible(int $entityId): bool
    {
        return !empty($_SESSION['glpishowallentities']) || Session::haveAccessToEntity($entityId);
    }

    /**
     * Lignes d'une campagne, avec le nom de la personne et de son entité. Pour un gestionnaire,
     * seulement les entités de sa session ($restrict).
     *
     * Tant que la campagne suit son public, celui du moment fait foi : une personne arrivée depuis y
     * figure (id 0 tant que sa ligne n'est pas créée), une personne sortie est signalée (`left`).
     *
     * @param array<int, int>|null $members public du moment (resolveMembers()) s'il est déjà connu
     * @return list<array{id: int, users_id: int, entities_id: int, user_name: string, entity: string,
     *     date_acknowledged: ?string, date_reminder: ?string, due_date: string, left: bool, late: bool}>
     */
    public static function getLines(int $campaignId, bool $restrict = true, ?array $members = null): array
    {
        global $DB;

        $campaign = self::getCampaign($campaignId);
        if ($campaign === null) {
            return [];
        }
        $follows = self::followsAudience($campaign);
        if ($follows) {
            $members ??= self::resolveMembers((int) $campaign['plugin_grcmanager_policies_id']);
        }
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::LINES_TABLE,
            'WHERE' => ['plugin_grcmanager_policycampaigns_id' => $campaignId],
            'ORDER' => ['id'],
        ]), false);
        $lines = self::expectedLines($campaign, $rows, $follows ? $members ?? [] : null, $restrict);
        $linked = (new LinkedItems())->load(User::class, array_column($lines, 'users_id'));
        foreach ($lines as $index => $line) {
            $lines[$index]['user_name'] = $linked->userName($line['users_id']);
            $lines[$index]['entity'] = EntityPerimeter::entityName($line['entities_id']);
        }
        usort(
            $lines,
            static fn (array $a, array $b): int => [$a['entity'], $a['user_name']] <=> [$b['entity'], $b['user_name']]
        );

        return $lines;
    }

    /**
     * Lignes d'une campagne, sans les noms : celles qui sont enregistrées, et les personnes du public
     * arrivées depuis.
     *
     * @param array<string, mixed> $campaign
     * @param list<array<string, mixed>> $rows toutes les lignes enregistrées de la campagne
     * @param array<int, int>|null $members public du moment, null si la campagne ne le suit plus
     * @return list<array{id: int, users_id: int, entities_id: int, user_name: string, entity: string,
     *     date_acknowledged: string|null, date_reminder: string|null, due_date: string, left: bool, late: bool}>
     */
    private static function expectedLines(array $campaign, array $rows, ?array $members, bool $restrict): array
    {
        $known = array_fill_keys(array_map('intval', array_column($rows, 'users_id')), true);
        $now = date('Y-m-d H:i:s');
        foreach (array_diff_key($members ?? [], $known) as $usersId => $entityId) {
            $rows[] = [
                'id' => 0, 'users_id' => $usersId, 'entities_id' => $entityId, 'date_creation' => $now,
                'date_acknowledged' => null, 'date_reminder' => null, PolicyAudienceTables::DATE_LEFT => null,
            ];
        }
        $today = date('Y-m-d');
        $lines = [];
        foreach ($rows as $row) {
            // Entités actives de la session, comme getEntitiesRestrictCriteria() sans récursivité.
            if ($restrict && !self::isEntityVisible((int) $row['entities_id'])) {
                continue;
            }
            $acknowledged = $row['date_acknowledged'] ?: null;
            $left = $acknowledged === null && ($members !== null
                ? !isset($members[(int) $row['users_id']])
                : !empty($row[PolicyAudienceTables::DATE_LEFT]));
            $due = AcknowledgementRules::lineDueDate(
                $campaign['date_launch'],
                (string) $campaign['due_date'],
                $row['date_creation']
            );
            $lines[] = [
                'id'                => (int) $row['id'],
                'users_id'          => (int) $row['users_id'],
                'entities_id'       => (int) $row['entities_id'],
                'user_name'         => '',
                'entity'            => '',
                'date_acknowledged' => $acknowledged,
                'date_reminder'     => $row['date_reminder'] ?: null,
                'due_date'          => $due,
                'left'              => $left,
                'late'              => !$left && AcknowledgementRules::isLate($acknowledged, $due, $today),
            ];
        }

        return $lines;
    }

    /**
     * Issue 2042 : campagne en cours et avancement de plusieurs politiques, comme getCurrentCampaign()
     * puis summarize() sur chacune, en un nombre fixe de requêtes.
     *
     * @param list<int> $policyIds
     * @return array<int, array{campaign: array<string, mixed>, progress: array<string, mixed>}> par
     *     politique ; une politique sans campagne est absente
     */
    public static function currentProgress(array $policyIds): array
    {
        global $DB;

        $campaigns = self::getCurrentCampaigns($policyIds);
        if ($campaigns === []) {
            return [];
        }
        $followed = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'status'],
                'FROM'   => Policy::getTable(),
                'WHERE'  => ['id' => array_keys($campaigns)],
            ]) as $policy
        ) {
            $campaign = $campaigns[(int) $policy['id']];
            if (
                $campaign['status'] === AcknowledgementRules::STATUS_OPEN
                && !PolicyLifecycle::isWithdrawn((string) $policy['status'])
            ) {
                $followed[] = (int) $policy['id'];
            }
        }
        $members = self::resolveMembersOf($followed);
        $lines = LinkedItems::rowsBy(
            self::LINES_TABLE,
            'plugin_grcmanager_policycampaigns_id',
            array_column($campaigns, 'id'),
            [],
            ['id']
        );
        $today = date('Y-m-d');
        $progress = [];
        foreach ($campaigns as $policyId => $campaign) {
            $progress[$policyId] = [
                'campaign' => $campaign,
                'progress' => AcknowledgementRules::progress(
                    self::expectedLines(
                        $campaign,
                        $lines[(int) $campaign['id']] ?? [],
                        $members[$policyId] ?? null,
                        true
                    ),
                    (string) $campaign['due_date'],
                    $today
                ),
            ];
        }

        return $progress;
    }

    /**
     * Synthèse d'une campagne (lignes visibles) : avancement, par entité, retardataires.
     *
     * @param array<int, int>|null $members public du moment (resolveMembers()) s'il est déjà connu
     * @return array<string, mixed>
     */
    public static function summarize(array $campaign, bool $restrict = true, ?array $members = null): array
    {
        $lines = self::getLines((int) $campaign['id'], $restrict, $members);
        $today = date('Y-m-d');
        $due = (string) $campaign['due_date'];
        $byEntity = [];
        foreach (AcknowledgementRules::progressByEntity($lines, $due, $today) as $entityId => $progress) {
            $byEntity[] = $progress + [
                'entity' => (string) Dropdown::getDropdownName(Entity::getTable(), $entityId),
            ];
        }
        usort($byEntity, static fn (array $a, array $b): int => strcmp($a['entity'], $b['entity']));

        return [
            'campaign'   => $campaign,
            'lines'      => $lines,
            'progress'   => AcknowledgementRules::progress($lines, $due, $today),
            'by_entity'  => $byEntity,
            'latecomers' => AcknowledgementRules::latecomers($lines, $due, $today),
            'is_current' => self::isCurrent($campaign),
            'is_open'    => ($campaign['status'] ?? '') === AcknowledgementRules::STATUS_OPEN,
            'late'       => $today > $due,
            'dates'      => [
                'launch' => Html::convDateTime($campaign['date_launch']),
                'due'    => Html::convDate($campaign['due_date']),
                'close'  => Html::convDateTime($campaign['date_close']),
            ],
            'launched_by' => (string) getUserName((int) $campaign['users_id']),
        ];
    }

    /**
     * Confirmation de prise de connaissance par la personne elle-même, sur la campagne en vigueur,
     * tant qu'elle fait partie du public.
     *
     * @return string message d'erreur, chaîne vide si la confirmation est enregistrée
     */
    public static function acknowledge(int $lineId, int $usersId): string
    {
        global $DB;

        $line = $DB->request(['FROM' => self::LINES_TABLE, 'WHERE' => ['id' => $lineId]])->current();
        if ($line === null || (int) $line['users_id'] !== $usersId || $usersId <= 0) {
            return __('This policy is not waiting for your acknowledgement.', 'grcmanager');
        }
        $campaign = self::getCampaign((int) $line['plugin_grcmanager_policycampaigns_id']);
        if (
            $campaign === null
            || $campaign['status'] !== AcknowledgementRules::STATUS_OPEN
            || !self::isCurrent($campaign)
        ) {
            return __('This acknowledgement campaign is closed or replaced by a newer version.', 'grcmanager');
        }
        if (!empty($line['date_acknowledged'])) {
            return '';
        }
        if (!self::isInAudience((int) $campaign['plugin_grcmanager_policies_id'], $usersId)) {
            return __('This policy is not waiting for your acknowledgement.', 'grcmanager');
        }
        $DB->update(self::LINES_TABLE, [
            'date_acknowledged'             => date('Y-m-d H:i:s'),
            PolicyAudienceTables::DATE_LEFT => null,
        ], ['id' => $lineId]);

        return '';
    }

    /**
     * Confirmation d'une personne arrivée dans le public après le lancement, dont la ligne n'est pas
     * encore créée : elle l'est ici, puis confirmée.
     *
     * @return string message d'erreur, chaîne vide si la confirmation est enregistrée
     */
    public static function acknowledgeCampaign(int $campaignId, int $usersId): string
    {
        global $DB;

        $campaign = self::getCampaign($campaignId);
        if ($campaign === null || $usersId <= 0) {
            return __('This policy is not waiting for your acknowledgement.', 'grcmanager');
        }
        if (!self::followsAudience($campaign)) {
            return __('This acknowledgement campaign is closed or replaced by a newer version.', 'grcmanager');
        }
        $line = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::LINES_TABLE,
            'WHERE'  => ['plugin_grcmanager_policycampaigns_id' => $campaignId, 'users_id' => $usersId],
        ])->current();
        if ($line !== null) {
            return self::acknowledge((int) $line['id'], $usersId);
        }
        $policyId = (int) $campaign['plugin_grcmanager_policies_id'];
        $entityId = self::policiesOfMember($usersId, $policyId)[$policyId] ?? null;
        if ($entityId === null) {
            return __('This policy is not waiting for your acknowledgement.', 'grcmanager');
        }

        return self::acknowledge(self::addLine($campaignId, $usersId, $entityId, date('Y-m-d H:i:s')), $usersId);
    }

    /**
     * Personnes du public du moment qui n'ont pas encore confirmé, sur la campagne en vigueur et
     * ouverte. Destinataires des notifications : jamais une personne sortie du public.
     *
     * @return list<int>
     */
    public static function getPendingUserIds(int $policyId): array
    {
        global $DB;

        $campaign = self::getCurrentCampaign($policyId);
        if ($campaign === null || $campaign['status'] !== AcknowledgementRules::STATUS_OPEN) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['users_id'],
                'FROM'   => self::LINES_TABLE,
                'WHERE'  => [
                    'plugin_grcmanager_policycampaigns_id' => (int) $campaign['id'],
                    'date_acknowledged'                    => null,
                ],
            ]) as $row
        ) {
            $ids[] = (int) $row['users_id'];
        }
        if ($ids === []) {
            return [];
        }
        $members = self::resolveMembers($policyId);

        return array_values(array_filter($ids, static fn (int $id): bool => isset($members[$id])));
    }

    /**
     * Relances : notification aux personnes qui n'ont pas confirmé. Par la tâche planifiée, seules
     * celles en retard et pas relancées depuis une semaine ; à la demande ($campaignId), toutes
     * celles qui n'ont pas confirmé et des entités de la session.
     *
     * Le public est d'abord mis à jour (syncAudience()) : une personne arrivée depuis le lancement
     * reçoit la demande de lecture, une personne sortie n'est plus relancée.
     *
     * @return int nombre de personnes prévenues ou relancées
     */
    public static function sendReminders(string $today, int $campaignId = 0): int
    {
        global $DB;

        $where = ['status' => AcknowledgementRules::STATUS_OPEN];
        if ($campaignId > 0) {
            $where['id'] = $campaignId;
        }
        $campaigns = iterator_to_array($DB->request(['FROM' => self::CAMPAIGNS_TABLE, 'WHERE' => $where]), false);
        $count = 0;
        // Issue #2042 : publics et lignes lus par lots de campagnes, au lieu d'une campagne à la fois.
        foreach (array_chunk($campaigns, self::CAMPAIGNS_PER_READ) as $chunk) {
            // Remplacée, ou politique retirée : plus rien n'est attendu.
            $followed = self::followed($chunk);
            $policyIds = array_map(
                static fn (array $campaign): int => (int) $campaign['plugin_grcmanager_policies_id'],
                $followed
            );
            $policies = (new LinkedItems())->load(Policy::class, $policyIds);
            $members = self::resolveMembersOf($policyIds);
            $lines = LinkedItems::rowsBy(
                self::LINES_TABLE,
                'plugin_grcmanager_policycampaigns_id',
                array_column($followed, 'id'),
                [],
                ['id']
            );
            foreach ($followed as $campaign) {
                $policy = $policies->get(Policy::class, (int) $campaign['plugin_grcmanager_policies_id']);
                if ($policy !== null) {
                    $count += self::remindCampaign(
                        $campaign,
                        $policy,
                        $members[$policy->getID()] ?? [],
                        $lines[(int) $campaign['id']] ?? [],
                        $campaignId > 0,
                        $today
                    );
                }
            }
        }

        return $count;
    }

    /**
     * sendReminders() pour une campagne dont le public est suivi.
     *
     * @param array<string, mixed> $campaign
     * @param array<int, int> $members public du moment
     * @param list<array<string, mixed>> $lines lignes enregistrées, avant la mise à jour du public
     * @param bool $manual relance à la demande
     */
    private static function remindCampaign(
        array $campaign,
        Policy $policy,
        array $members,
        array $lines,
        bool $manual,
        string $today
    ): int {
        global $DB;

        $added = self::syncLines((int) $campaign['id'], $members, $lines, $manual);
        if ($added !== []) {
            NotificationEvent::raiseEvent(self::REQUEST_EVENT, $policy, [
                'entities_id' => 0,
                'users'       => $added,
                'due_date'    => AcknowledgementRules::lineDueDate(
                    $campaign['date_launch'],
                    (string) $campaign['due_date'],
                    date('Y-m-d')
                ),
            ]);
        }
        // Une échéance propre aux personnes arrivées depuis : une notification par échéance.
        $usersByDue = [];
        $lineIds = [];
        foreach ($lines as $line) {
            // Déjà confirmé, ou sorti du public.
            if (
                !empty($line['date_acknowledged']) || !isset($members[(int) $line['users_id']])
                || ($manual && !self::isEntityVisible((int) $line['entities_id']))
            ) {
                continue;
            }
            $dueDate = AcknowledgementRules::lineDueDate(
                $campaign['date_launch'],
                (string) $campaign['due_date'],
                $line['date_creation']
            );
            if (
                $manual
                || AcknowledgementRules::isReminderDue(null, $dueDate, $line['date_reminder'] ?: null, $today)
            ) {
                $usersByDue[$dueDate][] = (int) $line['users_id'];
                $lineIds[] = (int) $line['id'];
            }
        }
        foreach ($usersByDue as $dueDate => $users) {
            NotificationEvent::raiseEvent(self::REMINDER_EVENT, $policy, [
                'entities_id' => 0,
                'users'       => $users,
                'due_date'    => (string) $dueDate,
            ]);
        }
        if ($lineIds !== []) {
            $DB->update(self::LINES_TABLE, ['date_reminder' => date('Y-m-d H:i:s')], ['id' => $lineIds]);
        }

        return count($added) + count($lineIds);
    }

    /**
     * Clôture : plus de confirmation ni de relance ; le rapport PDF (taux par entité,
     * retardataires) est archivé comme preuve sur la mesure A.5.1 et sur la politique. Le public est
     * figé à cet instant : l'écran reste ensuite identique au rapport.
     *
     * @return int id du document archivé, 0 s'il n'a pas pu l'être, -1 si la campagne est déjà close
     */
    public static function close(int $campaignId): int
    {
        global $DB;

        $campaign = self::getCampaign($campaignId);
        if ($campaign === null || $campaign['status'] !== AcknowledgementRules::STATUS_OPEN) {
            return -1;
        }
        self::syncAudience($campaign);
        $now = date('Y-m-d H:i:s');
        $DB->update(self::CAMPAIGNS_TABLE, [
            'status'     => AcknowledgementRules::STATUS_CLOSED,
            'date_close' => $now,
            'date_mod'   => $now,
        ], ['id' => $campaignId]);
        $campaign = self::getCampaign($campaignId);
        $documentsId = self::archiveReport($campaign);
        $DB->update(self::CAMPAIGNS_TABLE, ['documents_id' => $documentsId], ['id' => $campaignId]);

        return $documentsId;
    }

    public static function renderReport(array $campaign): string
    {
        $policy = new Policy();
        $policy->getFromDB((int) $campaign['plugin_grcmanager_policies_id']);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/policy_acknowledgement_report.html.twig', [
            'report_title'       => sprintf(
                __('Policy acknowledgement: %1$s, version %2$s', 'grcmanager'),
                (string) ($policy->fields['title'] ?? ''),
                (string) $campaign['version']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            // Issue #775 : A.5.37 pour une procédure d'exploitation.
            'control'            => OperatingProcedure::controlLabelFor($policy),
        ] + self::summarize($campaign));
    }

    /**
     * @param array<string, mixed> $campaign
     */
    private static function archiveReport(array $campaign): int
    {
        global $DB;

        $fileName = sprintf('prise-de-connaissance-%d-%s.pdf', (int) $campaign['id'], date('Ymd-His'));
        $pdf = PdfRenderer::renderHtmlToPdf(self::renderReport($campaign));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        $policyId = (int) $campaign['plugin_grcmanager_policies_id'];
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(
                __('Policy acknowledgement report - %1$s %2$s', 'grcmanager'),
                Dropdown::getDropdownName(Policy::getTable(), $policyId),
                (string) $campaign['version']
            ),
            // Les lignes du rapport sont celles des entités de la session de qui clôture.
            'entities_id'   => Session::getActiveEntity(),
            'is_recursive'  => Session::getIsActiveEntityRecursive() ? 1 : 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId <= 0) {
            return 0;
        }
        $targets = [[Policy::class, $policyId]];
        $policy = new Policy();
        $policy->getFromDB($policyId);
        $controlCode = OperatingProcedure::controlCodeFor($policy);
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => Control::getTable(),
                // Issue #536 : mesure de la SoA suivie par l'entité active.
                'WHERE'  => ['code' => $controlCode] + EntityPerimeter::controlCriteria(),
            ]) as $control
        ) {
            $targets[] = [Control::class, (int) $control['id']];
        }
        foreach ($targets as [$itemtype, $itemsId]) {
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => $itemtype,
                'items_id'     => $itemsId,
            ]);
        }
        // Noms des retardataires : lisible par qui lit les politiques, pas par le seul droit Documents.
        RestrictedDocument::registerFor($documentsId, self::class, (int) $campaign['id']);

        return $documentsId;
    }

    /** Source d'un rapport archivé (RestrictedDocument) : lisible par qui lit les politiques. */
    public static function canReadReport(int $campaignId): bool
    {
        return Policy::canView() && self::getCampaign($campaignId) !== null;
    }

    // ---------------------------------------------------------------------------------------------
    // Espace de la personne
    // ---------------------------------------------------------------------------------------------

    /**
     * Politiques que la personne doit lire (campagne en vigueur et ouverte, pas encore confirmée)
     * et celles dont elle a déjà pris connaissance.
     *
     * Le texte n'est remis qu'à une personne du public du moment. Pour une confirmation d'une version
     * remplacée, c'est le texte figé de cette version (circuit d'approbation), jamais celui de la
     * version en vigueur ; sans texte figé, la ligne reste seule, comme preuve.
     *
     * @return list<array<string, mixed>>
     */
    public static function getMine(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $memberOf = self::policiesOfMember($usersId);
        $policyColumns = [
            'p.title', 'p.description',
            // Issue #882 : texte remis au lecteur (blocs conditionnels, texte figé à l'approbation).
            'p.status AS policy_status', 'p.approved_text', 'p.entities_id AS policy_entities_id',
        ];
        $rows = array_values(iterator_to_array($DB->request([
            'SELECT'     => array_merge([
                'l.id AS line_id', 'l.date_acknowledged', 'l.date_creation AS date_joined',
                'c.id AS campaign_id', 'c.version', 'c.status', 'c.date_launch', 'c.due_date',
                'c.plugin_grcmanager_policies_id',
            ], $policyColumns),
            'FROM'       => self::LINES_TABLE . ' AS l',
            'INNER JOIN' => [
                self::CAMPAIGNS_TABLE . ' AS c' => [
                    'FKEY' => ['l' => 'plugin_grcmanager_policycampaigns_id', 'c' => 'id'],
                ],
                Policy::getTable() . ' AS p' => [
                    'FKEY' => ['c' => 'plugin_grcmanager_policies_id', 'p' => 'id'],
                ],
            ],
            'WHERE'      => ['l.users_id' => $usersId],
        ]), false));
        $linePolicies = array_map(static fn (array $r): int => (int) $r['plugin_grcmanager_policies_id'], $rows);
        $currents = self::getCurrentCampaigns(
            array_values(array_unique(array_merge($linePolicies, array_keys($memberOf))))
        );

        // Personne arrivée dans le public après le lancement : pas encore de ligne.
        $withLine = array_fill_keys(array_map(static fn (array $r): int => (int) $r['campaign_id'], $rows), true);
        $joined = [];
        foreach (array_intersect_key($currents, $memberOf) as $policyId => $campaign) {
            if (
                !isset($withLine[(int) $campaign['id']])
                && $campaign['status'] === AcknowledgementRules::STATUS_OPEN
            ) {
                $joined[] = $policyId;
            }
        }
        if ($joined !== []) {
            foreach (
                $DB->request([
                    'SELECT' => array_merge(['p.id AS plugin_grcmanager_policies_id'], $policyColumns),
                    'FROM'   => Policy::getTable() . ' AS p',
                    'WHERE'  => ['p.id' => $joined],
                ]) as $policy
            ) {
                $campaign = $currents[(int) $policy['plugin_grcmanager_policies_id']];
                $rows[] = [
                    'line_id' => 0, 'date_acknowledged' => null, 'date_joined' => date('Y-m-d H:i:s'),
                    'campaign_id' => $campaign['id'], 'version' => $campaign['version'],
                    'status' => $campaign['status'], 'date_launch' => $campaign['date_launch'],
                    'due_date' => $campaign['due_date'],
                ] + $policy;
            }
        }
        usort($rows, static fn (array $a, array $b): int => (int) $b['campaign_id'] <=> (int) $a['campaign_id']);

        $readerEntity = isset($_SESSION['glpiactive_entity']) ? (int) Session::getActiveEntity() : null;
        $replaced = array_filter(
            $rows,
            static fn (array $r): bool => isset($memberOf[(int) $r['plugin_grcmanager_policies_id']])
                && (int) $currents[(int) $r['plugin_grcmanager_policies_id']]['id'] !== (int) $r['campaign_id']
        );
        $frozenTexts = PolicyVersion::approvedTexts(array_values(array_unique(array_map(
            static fn (array $r): int => (int) $r['plugin_grcmanager_policies_id'],
            $replaced
        ))));
        $list = [];
        foreach ($rows as $row) {
            $policyId = (int) $row['plugin_grcmanager_policies_id'];
            $isCurrent = (int) $currents[$policyId]['id'] === (int) $row['campaign_id'];
            $inAudience = isset($memberOf[$policyId]);
            $acknowledged = $row['date_acknowledged'] ?: null;
            // Issue #1783 : une politique retirée (archivée) n'est plus à lire ; la confirmation déjà
            // donnée reste en historique, sans le texte.
            $withdrawn = PolicyLifecycle::isWithdrawn((string) $row['policy_status']);
            // Une campagne remplacée n'attend plus rien : seule sa confirmation reste en historique.
            $pending = $acknowledged === null && $isCurrent && $inAudience && !$withdrawn
                && $row['status'] === AcknowledgementRules::STATUS_OPEN;
            if ($acknowledged === null && !$pending) {
                continue;
            }
            $text = '';
            if ($inAudience && !$withdrawn) {
                // Issue #1429 : paragraphes réservés à une entité résolus selon l'entité active du lecteur.
                // Issue #1555 : texte figé à la dernière approbation, jamais un brouillon en cours.
                $text = self::approvedTextOf($isCurrent ? [
                    'description'   => $row['description'],
                    'status'        => $row['policy_status'],
                    'approved_text' => $row['approved_text'],
                    'entities_id'   => $row['policy_entities_id'],
                ] : [
                    'approved_text' => $frozenTexts[$policyId][trim((string) $row['version'])] ?? '',
                    'entities_id'   => $row['policy_entities_id'],
                ], $readerEntity);
            }
            $dueDate = AcknowledgementRules::lineDueDate(
                $row['date_launch'],
                (string) $row['due_date'],
                $row['date_joined']
            );
            $list[] = [
                'line_id'      => (int) $row['line_id'],
                'campaigns_id' => (int) $row['campaign_id'],
                'policies_id'  => $policyId,
                'title'        => (string) $row['title'],
                'description'  => $text,
                'version'      => (string) $row['version'],
                'due_date'     => $dueDate,
                'in_audience'  => $inAudience,
                'pending'      => $pending,
                'late'         => $pending && date('Y-m-d') > $dueDate,
                'acknowledged' => $acknowledged,
            ];
        }

        return $list;
    }

    /**
     * Issue #1555 : texte remis aux personnes d'une campagne de prise de connaissance (« Politiques à
     * lire », ouvert sans droit sur le plugin). C'est le texte figé à la dernière approbation, même si
     * la politique est repassée en brouillon pour préparer une nouvelle version : le brouillon reste
     * réservé au droit « Politiques et procédures ». Une politique approuvée avant le texte figé
     * (#882) garde son texte publié ; une politique jamais approuvée n'en remet aucun.
     *
     * @param array<string, mixed> $row ligne de la politique (description, status, approved_text, entities_id)
     */
    public static function approvedTextOf(array $row, ?int $entityId = null): string
    {
        if (($row['approved_text'] ?? null) === null) {
            return ($row['status'] ?? '') === PolicyLifecycle::STATUS_APPROVED
                ? Policy::publishedTextOf($row, $entityId) : '';
        }

        return Policy::publishedTextOf(['status' => PolicyLifecycle::STATUS_APPROVED] + $row, $entityId);
    }

    /**
     * Documents joints à la politique, téléchargeables par les membres de son public.
     *
     * Issue #1584 : seuls les documents destinés au lecteur (texte de la politique, annexes de
     * lecture) : jamais un rapport archivé (RestrictedDocument), jamais une preuve déclarée sur la
     * politique (onglet « Validités des preuves », soumise au droit de sa rubrique), et seulement
     * les documents des entités de la session du lecteur.
     *
     * @return list<array{id: int, name: string, state: string, url: string, host: string}>
     */
    public static function getPolicyDocuments(int $policyId): array
    {
        return self::documentsOfPolicies([$policyId])[$policyId] ?? [];
    }

    /**
     * Mêmes documents pour plusieurs politiques, en une requête, avec l'état de chacun (issue #2056).
     *
     * @param list<int> $policyIds
     * @return array<int, list<array{id: int, name: string, state: string, url: string, host: string}>>
     */
    public static function documentsOfPolicies(array $policyIds): array
    {
        global $DB;

        if ($policyIds === []) {
            return [];
        }
        $evidence = Evidence::getTable();
        $list = [];
        foreach (
            $DB->request([
                'SELECT'     => ['di.items_id', 'd.id', 'd.name', 'd.filename', 'd.filepath', 'd.link'],
                'FROM'       => Document_Item::getTable() . ' AS di',
                'INNER JOIN' => [Document::getTable() . ' AS d' => ['FKEY' => ['di' => 'documents_id', 'd' => 'id']]],
                'LEFT JOIN'  => [
                    RestrictedDocument::TABLE . ' AS r' => ['FKEY' => ['r' => 'documents_id', 'd' => 'id']],
                    $evidence . ' AS e' => ['ON' => [
                        'e' => 'documents_id',
                        'd' => 'id',
                        ['AND' => [
                            'e.itemtype' => Policy::class,
                            'e.items_id' => new QueryExpression($DB->quoteName('di.items_id')),
                        ]],
                    ]],
                ],
                'WHERE'      => [
                    'di.itemtype' => Policy::class,
                    'di.items_id' => $policyIds,
                    'd.is_deleted' => 0,
                    // Rapports archivés (noms des retardataires) : jamais remis au public.
                    'r.id'        => null,
                    // Issue #1584 : preuves de la politique, réservées au droit de leur rubrique.
                    'e.id'        => null,
                ] + getEntitiesRestrictCriteria('d', '', '', true),
                'ORDER'      => ['d.name'],
            ]) as $row
        ) {
            $policyId = (int) $row['items_id'];
            $list[$policyId][] = [
                'id'   => (int) $row['id'],
                'name' => (string) ($row['name'] ?: $row['filename']),
            ] + DocumentState::describe($row, self::getDownloadURL($policyId, (int) $row['id']));
        }

        return $list;
    }

    /**
     * Issue #2056 : marche à suivre quand un document d'une politique n'est pas disponible. Le responsable
     * n'est nommé qu'à qui peut lire les comptes de GLPI.
     *
     * @param list<int> $policyIds
     * @return array<int, string>
     */
    public static function missingDocumentHelp(array $policyIds): array
    {
        $linked = (new LinkedItems())->load(Policy::class, $policyIds);
        $owners = [];
        foreach ($policyIds as $policyId) {
            $owners[$policyId] = (int) ($linked->get(Policy::class, $policyId)->fields['users_id'] ?? 0);
        }
        $linked->load(User::class, $owners);
        $help = [];
        foreach ($owners as $policyId => $ownerId) {
            $help[$policyId] = $linked->canRead(User::class, $ownerId)
                ? sprintf(
                    __(
                        'Its file is not on the server. Please tell %s, who is responsible for this policy.',
                        'grcmanager'
                    ),
                    $linked->userName($ownerId)
                )
                : __(
                    'Its file is not on the server. Please tell the person responsible for this policy.',
                    'grcmanager'
                );
        }

        return $help;
    }

    /**
     * La personne fait-elle partie, en ce moment, du public de cette politique, déjà diffusée ?
     * Avoir été du public d'une campagne, en cours ou passée, ne donne aucun accès.
     */
    public static function isInAudience(int $policyId, int $usersId): bool
    {
        return $policyId > 0
            && isset(self::policiesOfMember($usersId, $policyId)[$policyId])
            && self::getCurrentCampaign($policyId) !== null;
    }

    public static function canDownload(int $policyId, int $documentsId, int $usersId): bool
    {
        // Issue #1783 (lot 3) : aussi un lecteur de « Mes politiques » sans diffusion (politique
        // publique de son entité, restreinte dont il est gestionnaire).
        if (!self::isInAudience($policyId, $usersId) && !PolicyLibrary::isReadable($policyId, $usersId)) {
            return false;
        }
        // Issue #1783 : une politique retirée (archivée) n'est plus remise à son public.
        $policy = new Policy();
        if (
            !$policy->getFromDB($policyId)
            || PolicyLifecycle::isWithdrawn((string) ($policy->fields['status'] ?? ''))
        ) {
            return false;
        }

        return in_array($documentsId, array_column(self::getPolicyDocuments($policyId), 'id'), true);
    }

    /** Nombre de politiques que la personne doit encore lire. */
    public static function countPending(int $usersId): int
    {
        return count(array_filter(self::getMine($usersId), static fn (array $row): bool => $row['pending']));
    }

    // ---------------------------------------------------------------------------------------------
    // Onglets
    // ---------------------------------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Preference) {
            return self::createTabEntry(
                __('Policies to read', 'grcmanager'),
                self::countPending((int) Session::getLoginUserID()),
                null,
                'ti ti-file-check'
            );
        }
        if (!$item instanceof Policy || $item->isNewItem() || !Policy::canView()) {
            return '';
        }

        return self::createTabEntry(__('Reading acknowledgement', 'grcmanager'), 0, null, 'ti ti-file-check');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if ($item instanceof Preference) {
            self::showMine();

            return true;
        }
        if (!$item instanceof Policy || !$item->can($item->getID(), READ)) {
            return false;
        }
        self::showForPolicy($item);

        return true;
    }

    private static function showForPolicy(Policy $policy): void
    {
        $policyId = $policy->getID();
        $current = self::getCurrentCampaign($policyId);
        $hasAudience = self::hasAudience($policyId);
        $members = $hasAudience ? self::resolveMembers($policyId) : [];
        $version = (string) ($policy->fields['version'] ?? '');
        $status = (string) ($policy->fields['status'] ?? '');
        $history = [];
        $campaigns = self::getCampaigns($policyId);
        $reports = (new DocumentState())->load(array_column($campaigns, 'documents_id'));
        foreach ($campaigns as $index => $campaign) {
            if ($index === 0) {
                continue;
            }
            $summary = self::summarize($campaign);
            $history[] = [
                'version'    => (string) $campaign['version'],
                'status'     => (string) $campaign['status'],
                'launch'     => $summary['dates']['launch'],
                'close'      => $summary['dates']['close'],
                'progress'   => $summary['progress'],
                'id'         => (int) $campaign['id'],
                'report'     => $reports->download((int) $campaign['documents_id']),
                'csv_url'    => self::getExportURL((int) $campaign['id'], 'csv'),
            ];
        }
        $canUpdate = $policy->can($policyId, UPDATE);

        TemplateRenderer::getInstance()->display('@grcmanager/policy_acknowledgement_tab.html.twig', [
            'policy_id'       => $policyId,
            'version'         => $version,
            'is_approved'     => $status === PolicyLifecycle::STATUS_APPROVED,
            'audience'        => self::getAudience($policyId),
            'members_count'   => count($members),
            'days'            => AcknowledgementRules::sanitizeDays($policy->fields['acknowledgement_days'] ?? null),
            'min_days'        => AcknowledgementRules::MIN_DAYS,
            'max_days'        => AcknowledgementRules::MAX_DAYS,
            'can_update'      => $canUpdate,
            'can_launch'      => $canUpdate && AcknowledgementRules::canLaunch(
                $status,
                $hasAudience,
                $current === null ? null : (string) $current['version'],
                $version
            ),
            'needs_new'       => $current !== null && (string) $current['version'] !== $version,
            'current'         => $current === null ? null : self::summarize($current, true, $members),
            'history'         => $history,
            'csv_url'         => $current === null ? '' : self::getExportURL((int) $current['id'], 'csv'),
            'pdf_url'         => $current === null ? '' : self::getExportURL((int) $current['id'], 'pdf'),
            'report'          => $reports->download((int) ($current['documents_id'] ?? 0)),
            'action'          => self::getFormURL(),
            'control_code'    => OperatingProcedure::controlCodeFor($policy),
            'good_rate'       => AcknowledgementRules::GOOD_RATE,
            'group_dropdown'  => Group::dropdown([
                'name' => 'items_id', 'display' => false, 'entity' => $_SESSION['glpiactiveentities'] ?? 0,
                'rand' => 'grcackgroup',
            ]),
            'profile_dropdown' => Profile::dropdown([
                'name' => 'items_id', 'display' => false, 'rand' => 'grcackprofile',
            ]),
            'entity_dropdown' => Entity::dropdown([
                'name' => 'items_id', 'display' => false, 'entity' => $_SESSION['glpiactiveentities'] ?? 0,
                'rand' => 'grcackentity',
            ]),
        ]);
    }

    /**
     * @param array<int, list<array{state: string}>> $documents par politique
     * @return list<int> politiques dont un document au moins n'est pas disponible
     */
    public static function withMissingDocument(array $documents): array
    {
        return array_keys(array_filter(
            $documents,
            static fn (array $list): bool => in_array(DocumentStateRules::MISSING, array_column($list, 'state'), true)
        ));
    }

    private static function showMine(): void
    {
        $rows = [];
        $mine = self::getMine((int) Session::getLoginUserID());
        $documents = self::documentsOfPolicies(array_values(array_unique(array_column(
            array_filter($mine, static fn (array $row): bool => $row['in_audience']),
            'policies_id'
        ))));
        $help = self::missingDocumentHelp(self::withMissingDocument($documents));
        foreach ($mine as $row) {
            $rows[] = $row + [
                'due_text'          => Html::convDate($row['due_date']),
                'acknowledged_text' => $row['acknowledged'] !== null ? Html::convDateTime($row['acknowledged']) : '',
                'documents'         => $row['in_audience'] ? $documents[$row['policies_id']] ?? [] : [],
                'missing_help'      => $help[$row['policies_id']] ?? '',
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/my_policies_tab.html.twig', [
            'pending' => array_values(array_filter($rows, static fn (array $r): bool => $r['pending'])),
            'done'    => array_values(array_filter($rows, static fn (array $r): bool => !$r['pending'])),
            'action'  => self::getFormURL(),
            // Issue #1783 : lien vers « Mes politiques » (bibliothèque en lecture).
            'library_url' => PolicyLibrary::getSearchURL(),
        ]);
    }

    // ---------------------------------------------------------------------------------------------
    // Tâche planifiée et nettoyage
    // ---------------------------------------------------------------------------------------------

    /**
     * @param string $name
     * @return array<string, mixed>
     */
    public static function cronInfo($name): array
    {
        return [
            'description' => __(
                'Reminds people who have not acknowledged a security policy by its deadline',
                'grcmanager'
            ),
        ];
    }

    public static function cronPolicyacknowledgementreminder(CronTask $task): int
    {
        $count = self::sendReminders(date('Y-m-d'));
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }

    /** Politique purgée : public, campagnes et confirmations disparaissent avec elle. */
    public static function purgePolicy(int $policyId): void
    {
        global $DB;

        $campaignIds = array_map(static fn (array $c): int => (int) $c['id'], self::getCampaigns($policyId));
        if ($campaignIds !== []) {
            $DB->delete(self::LINES_TABLE, ['plugin_grcmanager_policycampaigns_id' => $campaignIds]);
            $DB->delete(self::CAMPAIGNS_TABLE, ['id' => $campaignIds]);
        }
        $DB->delete(self::AUDIENCE_TABLE, ['plugin_grcmanager_policies_id' => $policyId]);
    }
}
