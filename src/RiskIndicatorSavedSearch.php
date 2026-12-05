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

use Auth;
use CommonDBTM;
use CommonDBVisible;
use CommonITILTask;
use CommonITILValidation;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Grcmanager\Services\Risk\SavedSearchQuery;
use Plugin;
use SavedSearch;
use Search;
use Session;
use User;

/**
 * Issue #1184 : KRI alimenté par une recherche enregistrée de GLPI (nombre de résultats).
 *
 * Règles de sécurité (aucun compteur ne doit révéler un résultat que la personne ne verrait pas) :
 *
 * - La recherche est toujours exécutée par le moteur de recherche de GLPI (Search::getDatas()),
 *   jamais par une requête construite ici. Seuls ses critères et la corbeille sont repris
 *   (SavedSearchQuery) : ni moteur, ni sortie, ni export choisis par la requête enregistrée.
 * - Elle est exécutée avec les droits d'une personne identifiée : celle qui a choisi la recherche
 *   sur le KRI (« personne qui mesure », enregistrée avec le lien). « Relever maintenant » n'est
 *   permis qu'à elle, dans sa propre session ; la tâche planifiée (en ligne de commande) ouvre sa
 *   session le temps du relevé (profil par défaut, comme les alertes de recherches enregistrées de
 *   GLPI), puis restaure la sienne. Lancée depuis une page web (mode « GLPI » des actions
 *   planifiées), elle ne relève pas ces KRI : la session de la personne qui navigue n'est jamais
 *   utilisée pour quelqu'un d'autre.
 * - Pendant le relevé, les entités actives sont celles du KRI (son entité et ses sous-entités) : le
 *   compteur ne porte que sur ce périmètre, et la personne qui mesure doit y avoir accès en entier.
 * - La recherche doit être la sienne, ou publique et visible d'elle (droit « recherches
 *   publiques », entité de la recherche) : une recherche privée d'un autre utilisateur est refusée,
 *   même pour un administrateur.
 * - Le type d'objet (et chaque type cité par un critère « méta ») doit être un type du cœur de GLPI
 *   dont la lecture ne dépend pas de la personne : pas de type de plugin, ni de type à visibilité
 *   par destinataire (notes, flux RSS, base de connaissances, suivis, tâches...). Il faut le droit
 *   de lecture complet du type : READALL quand le type le distingue (tickets, problèmes,
 *   changements, projets), READ sinon. Deux personnes qui ont ce droit sur tout le périmètre voient
 *   donc les mêmes résultats.
 * - Voir le KRI (fiche, liste, tableau de bord, risque lié, alertes) exige les mêmes conditions de la
 *   personne qui regarde (canUse()), recalculées à chaque affichage.
 */
final class RiskIndicatorSavedSearch
{
    public const TABLE = 'glpi_plugin_grcmanager_riskindicators_savedsearches';

    public const SOURCE = 'saved_search';

    /** Pour les tests : force (ou non) le contexte « ligne de commande » du relevé. */
    public static ?bool $forceCommandLine = null;

    /**
     * Types du cœur dont la recherche dépend de la personne connectée au-delà de ses droits et
     * entités (restrictions propres du moteur de recherche) : refusés.
     *
     * @var list<string>
     */
    private const DENIED_ITEMTYPES = [
        'Config', 'SavedSearch', 'SavedSearch_Alert', 'Notification', 'Reminder', 'RSSFeed', 'KnowbaseItem',
        'ProjectTask', 'Reservation', 'TicketTask', 'ITILFollowup', 'PlanningExternalEvent',
        'ValidatorSubstitute', 'Glpi\\Form\\Form', 'Profile', 'Profile_User', 'Log', 'Notepad',
        'APIClient', 'AuthLDAP', 'AuthMail', 'MailCollector', 'Glpi\\OAuth\\Client', 'CronTask',
    ];

    /**
     * Lien d'un KRI : recherche et personne qui mesure, null sans lien.
     *
     * @return array{savedsearches_id: int, users_id: int}|null
     */
    public static function linkOf(int $kriId): ?array
    {
        global $DB;

        if ($kriId <= 0 || !$DB->tableExists(self::TABLE)) {
            return null;
        }
        $row = $DB->request([
            'SELECT' => ['savedsearches_id', 'users_id'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['plugin_grcmanager_riskindicators_id' => $kriId],
            'LIMIT'  => 1,
        ])->current();

        return $row === null ? null : [
            'savedsearches_id' => (int) $row['savedsearches_id'],
            'users_id'         => (int) $row['users_id'],
        ];
    }

    public static function savedSearchOf(int $kriId): int
    {
        return (int) (self::linkOf($kriId)['savedsearches_id'] ?? 0);
    }

    /**
     * Enregistre la recherche du KRI et la personne qui mesure (une ligne par KRI).
     */
    public static function save(int $kriId, int $savedSearchId, int $usersId): void
    {
        global $DB;

        $row = [
            'savedsearches_id' => $savedSearchId,
            'users_id'         => $usersId,
            'date_mod'         => date('Y-m-d H:i:s'),
        ];
        if (self::linkOf($kriId) === null) {
            $DB->insert(self::TABLE, $row + ['plugin_grcmanager_riskindicators_id' => $kriId]);
        } else {
            $DB->update(self::TABLE, $row, ['plugin_grcmanager_riskindicators_id' => $kriId]);
        }
    }

    public static function purge(int $kriId): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            $DB->delete(self::TABLE, ['plugin_grcmanager_riskindicators_id' => $kriId]);
        }
    }

    /**
     * Type d'objet admis pour un KRI : type du cœur de GLPI, objet de base de données avec son
     * droit, sans visibilité par destinataire ni restriction de recherche propre à la personne.
     */
    public static function isAllowedItemtype(string $itemtype): bool
    {
        if (
            $itemtype === ''
            || !class_exists($itemtype)
            || !is_subclass_of($itemtype, CommonDBTM::class)
            || isPluginItemType($itemtype) !== false
            || in_array(ltrim($itemtype, '\\'), self::DENIED_ITEMTYPES, true)
        ) {
            return false;
        }
        foreach ([CommonDBVisible::class, CommonITILTask::class, CommonITILValidation::class] as $parent) {
            if (is_a($itemtype, $parent, true)) {
                return false;
            }
        }

        return is_string($itemtype::$rightname ?? null) && $itemtype::$rightname !== '';
    }

    /**
     * Droit de lecture complet du type : READALL quand le type distingue « tout » de « les miens ».
     */
    public static function fullReadRight(string $itemtype): int
    {
        $constant = $itemtype . '::READALL';

        return defined($constant) ? (int) constant($constant) : READ;
    }

    /**
     * La personne connectée lit-elle tout ce type d'objet (droit complet du profil actif) ?
     */
    public static function canReadItemtype(string $itemtype): bool
    {
        return self::isAllowedItemtype($itemtype)
            && Session::haveRight($itemtype::$rightname, self::fullReadRight($itemtype));
    }

    /**
     * Types d'objets lus par la recherche (le sien et ceux des critères « méta »), null si la
     * recherche est illisible.
     *
     * @return list<string>|null
     */
    public static function itemtypesOf(SavedSearch $search): ?array
    {
        $params = SavedSearchQuery::params((string) ($search->fields['query'] ?? ''));
        if ($params === null) {
            return null;
        }

        return array_values(array_unique(array_merge(
            [(string) ($search->fields['itemtype'] ?? '')],
            SavedSearchQuery::metaItemtypes($params)
        )));
    }

    /**
     * La personne connectée peut-elle utiliser cette recherche pour un KRI ? Recherche de type
     * « recherche », la sienne ou publique et visible, sur des types qu'elle lit en entier.
     */
    public static function canUseSavedSearch(SavedSearch $search): bool
    {
        $userId = (int) Session::getLoginUserID();
        if ($userId <= 0 || $search->isNewItem() || (int) $search->fields['type'] !== SavedSearch::SEARCH) {
            return false;
        }
        $isOwn = (int) $search->fields['users_id'] === $userId;
        if (!$isOwn) {
            // Recherche privée d'un autre utilisateur : refusée, quel que soit le profil.
            if ((int) $search->fields['is_private'] !== 0) {
                return false;
            }
            if (
                !Session::haveRight(SavedSearch::$rightname, READ)
                || !Session::haveAccessToEntity(
                    (int) $search->fields['entities_id'],
                    (bool) $search->fields['is_recursive']
                )
            ) {
                return false;
            }
        }
        $itemtypes = self::itemtypesOf($search);
        if ($itemtypes === null) {
            return false;
        }
        foreach ($itemtypes as $itemtype) {
            if (!self::canReadItemtype($itemtype)) {
                return false;
            }
        }

        return true;
    }

    /**
     * La personne connectée peut-elle utiliser (ou voir) un KRI de cette recherche dans cette
     * entité ? Recherche utilisable et accès à toute l'entité et ses sous-entités.
     */
    public static function canUse(int $savedSearchId, int $entitiesId): bool
    {
        if ($savedSearchId <= 0) {
            return false;
        }
        $search = new SavedSearch();
        if (!$search->getFromDB($savedSearchId) || !self::canUseSavedSearch($search)) {
            return false;
        }

        return Session::haveAccessToAllOfEntities(RiskIndicator::perimeter($entitiesId));
    }

    /**
     * Recherches proposées dans la fiche d'un KRI : celles que la personne connectée peut utiliser.
     *
     * @return array<int, string> id => « nom (type d'objet) »
     */
    public static function choices(): array
    {
        global $DB;

        $userId = (int) Session::getLoginUserID();
        if ($userId <= 0) {
            return [];
        }
        $choices = [];
        foreach (
            $DB->request([
                'FROM'  => SavedSearch::getTable(),
                'WHERE' => [
                    'type' => SavedSearch::SEARCH,
                    'OR'   => [['users_id' => $userId], ['is_private' => 0]],
                ],
                'ORDER' => 'name',
            ]) as $row
        ) {
            $search = new SavedSearch();
            $search->getFromResultSet($row);
            if (!self::canUseSavedSearch($search)) {
                continue;
            }
            $itemtype = (string) $row['itemtype'];
            $choices[(int) $row['id']] = sprintf(
                __('%1$s (%2$s)', 'grcmanager'),
                (string) $row['name'],
                $itemtype::getTypeName(Session::getPluralNumber())
            );
        }

        return $choices;
    }

    /**
     * Libellé de la recherche d'un KRI, pour sa fiche (vide si elle a disparu).
     */
    public static function label(int $savedSearchId): string
    {
        $search = new SavedSearch();
        if ($savedSearchId <= 0 || !$search->getFromDB($savedSearchId)) {
            return '';
        }
        $itemtype = (string) $search->fields['itemtype'];

        return sprintf(
            __('%1$s (%2$s)', 'grcmanager'),
            (string) $search->fields['name'],
            class_exists($itemtype) ? $itemtype::getTypeName(Session::getPluralNumber()) : $itemtype
        );
    }

    /**
     * Identifiants des KRI de recherche que la personne connectée peut voir (entités de la
     * session et canUse()), pour RiskIndicator::getSystemSQLCriteria().
     *
     * @return list<int>
     */
    public static function visibleKriIds(): array
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE) || Session::getLoginUserID() === false) {
            return [];
        }
        $active = array_values(array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? [])));
        if ($active === []) {
            return [];
        }
        $rows = iterator_to_array($DB->request([
            'SELECT'     => ['k.id', 'k.entities_id', 'l.savedsearches_id'],
            'FROM'       => RiskIndicator::getTable() . ' AS k',
            'INNER JOIN' => [
                self::TABLE . ' AS l' => ['FKEY' => ['l' => 'plugin_grcmanager_riskindicators_id', 'k' => 'id']],
            ],
            'WHERE'      => ['k.source' => self::SOURCE, 'k.entities_id' => $active],
        ]), false);
        if ($rows === []) {
            return [];
        }
        // Issue #1263 : même règle que canUse(), sans requête par KRI : les recherches citées sont
        // lues en une fois, chacune jugée une fois, et le périmètre une fois par entité.
        $searchIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) $row['savedsearches_id'],
            $rows
        ), static fn (int $id): bool => $id > 0)));
        $usable = [];
        if ($searchIds !== []) {
            foreach ($DB->request(['FROM' => SavedSearch::getTable(), 'WHERE' => ['id' => $searchIds]]) as $data) {
                $search = new SavedSearch();
                $search->getFromResultSet($data);
                $usable[(int) $data['id']] = self::canUseSavedSearch($search);
            }
        }
        $ids = [];
        $perimeterOk = [];
        foreach ($rows as $row) {
            if (!($usable[(int) $row['savedsearches_id']] ?? false)) {
                continue;
            }
            $entity = (int) $row['entities_id'];
            $perimeterOk[$entity] ??= Session::haveAccessToAllOfEntities(RiskIndicator::perimeter($entity));
            if ($perimeterOk[$entity]) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }

    /**
     * Nombre de résultats de la recherche du KRI sur son périmètre, avec les droits de la
     * personne qui mesure ; null si le relevé est impossible ou refusé (voir la classe).
     */
    public static function measure(RiskIndicator $kri): ?float
    {
        global $CFG_GLPI;

        $link = self::linkOf($kri->getID());
        if ($link === null || $link['savedsearches_id'] <= 0 || $link['users_id'] <= 0) {
            return null;
        }
        $measurer = $link['users_id'];
        $impersonate = (int) Session::getLoginUserID() !== $measurer;
        if ($impersonate && !(self::$forceCommandLine ?? isCommandLine())) {
            return null;
        }
        $savedSession = $_SESSION ?? [];
        $savedConfig = $CFG_GLPI;
        try {
            if ($impersonate && !self::openSessionOf($measurer)) {
                return null;
            }

            return self::countInPerimeter($link['savedsearches_id'], (int) $kri->fields['entities_id']);
        } catch (\Throwable $e) {
            return null;
        } finally {
            $_SESSION = $savedSession;
            $CFG_GLPI = $savedConfig;
            if ($impersonate) {
                Session::loadLanguage();
                Plugin::doHook(Hooks::INIT_SESSION);
            }
        }
    }

    /**
     * Ouvre la session de la personne qui mesure (compte actif, non supprimé), comme la tâche des
     * alertes de recherches enregistrées de GLPI.
     */
    private static function openSessionOf(int $usersId): bool
    {
        $user = new User();
        if (!$user->getFromDB($usersId) || !empty($user->fields['is_deleted']) || empty($user->fields['is_active'])) {
            return false;
        }
        $auth = new Auth();
        $auth->user = $user;
        $auth->auth_succeded = true;
        Session::init($auth);

        return (int) Session::getLoginUserID() === $usersId;
    }

    /**
     * Compte les résultats dans la session courante, entités actives limitées au périmètre du KRI.
     */
    private static function countInPerimeter(int $savedSearchId, int $entitiesId): ?float
    {
        if (!Session::changeActiveEntities($entitiesId, true) || !self::canUse($savedSearchId, $entitiesId)) {
            return null;
        }
        $search = new SavedSearch();
        $search->getFromDB($savedSearchId);
        $params = SavedSearchQuery::params((string) $search->fields['query']);
        if ($params === null) {
            return null;
        }
        $data = Search::getDatas((string) $search->fields['itemtype'], $params + [
            'start'        => 0,
            'list_limit'   => 1,
            'display_type' => Search::HTML_OUTPUT,
        ]);
        $count = $data['data']['totalcount'] ?? null;

        return is_numeric($count) ? (float) $count : null;
    }

    /**
     * Destinataires d'une alerte : droits de lecture complets des types de la recherche (et droit
     * des recherches publiques pour une recherche publique), sur le périmètre du KRI. Null si la
     * recherche a disparu : personne ne reçoit l'alerte.
     *
     * @return array{rights: array<string, int>, owner: int, entity: int, recursive: bool}|null owner :
     *     seul destinataire possible d'une recherche privée (0 pour une recherche publique)
     */
    public static function alertRequirements(RiskIndicator $kri): ?array
    {
        $search = new SavedSearch();
        if (!$search->getFromDB(self::savedSearchOf($kri->getID()))) {
            return null;
        }
        $itemtypes = self::itemtypesOf($search);
        if ($itemtypes === null) {
            return null;
        }
        $rights = [];
        foreach ($itemtypes as $itemtype) {
            if (!self::isAllowedItemtype($itemtype)) {
                return null;
            }
            $rights[$itemtype::$rightname] = ($rights[$itemtype::$rightname] ?? 0) | self::fullReadRight($itemtype);
        }
        $private = (int) $search->fields['is_private'] !== 0;

        return [
            'rights'    => $rights,
            'owner'     => $private ? (int) $search->fields['users_id'] : 0,
            'entity'    => (int) $search->fields['entities_id'],
            'recursive' => (bool) $search->fields['is_recursive'],
        ];
    }

    /**
     * Ce compte peut-il recevoir l'alerte d'un KRI de recherche ? Lecture complète des types sur le
     * périmètre du KRI (avec les droits du KRI) ; recherche privée : son propriétaire seulement ;
     * recherche publique : droit des recherches publiques dans l'entité de la recherche.
     *
     * @param array<string, int> $kriRights droits déjà exigés pour le KRI
     */
    public static function canReceiveAlert(int $usersId, RiskIndicator $kri, array $kriRights): bool
    {
        $search = self::alertRequirements($kri);
        if ($search === null || ($search['owner'] > 0 && $search['owner'] !== $usersId)) {
            return false;
        }
        $entity = (int) $kri->fields['entities_id'];
        if (
            !NotificationSupport::canReceive(
                $usersId,
                $entity,
                false,
                $kriRights + $search['rights'],
                RiskIndicator::perimeter($entity)
            )
        ) {
            return false;
        }

        return $search['owner'] > 0 || NotificationSupport::canReceive(
            $usersId,
            $search['entity'],
            $search['recursive'],
            [SavedSearch::$rightname => READ]
        );
    }
}
