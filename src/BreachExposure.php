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
use CronTask;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\BreachExposureBase;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitor;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorConfig;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorResult;
use GlpiPlugin\Grcmanager\Services\Breach\BreachRules;
use GlpiPlugin\Grcmanager\Services\Breach\DataClassLabels;
use GlpiPlugin\Grcmanager\Services\Breach\PersonNotice;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Log;
use MassiveAction;
use NotificationEvent;
use Session;
use Throwable;
use User;

/**
 * Issue #183 : exposition d'une adresse professionnelle dans une fuite de données connue (Have I Been
 * Pwned), détectée par la tâche planifiée « breachmonitor » (Services\Breach\BreachMonitor).
 *
 * Registre sensible (droit plugin_grcmanager_sensitive, comme les risques) : une ligne par
 * utilisateur et par fuite. Les lignes sont créées par la tâche seulement ; le RSSI en modifie le
 * statut (nouvelle, prise en compte, sans objet) et le commentaire, jamais les données de la fuite.
 *
 * Minimisation : nom, titre, date et catégories de données de la fuite ; l'adresse n'est gardée que
 * si aucun utilisateur GLPI ne la porte. Have I Been Pwned ne fournit jamais de mot de passe.
 */
class BreachExposure extends BreachExposureBase
{
    public const RIGHTNAME = 'plugin_grcmanager_sensitive';

    public const STATUS_NEW = 'new';
    public const STATUS_HANDLED = 'handled';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    public const NEW_EXPOSURES_EVENT = 'new_exposures';

    /** Issue #1960 : message à la personne concernée (Services\Breach\PersonNotice). */
    public const PERSON_EVENT = 'person_exposed';
    public const MASSIVE_ACTION = 'notify_person';
    /** Option de recherche de la date d'envoi, reprise dans l'historique. */
    public const OPTION_NOTIFIED = 14;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_breachexposures';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Data breach exposure', 'Data breach exposures', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-spy';
    }

    /** Nom de la fuite : sans champ de nom, l'en-tête et les messages affichaient « N/A ». */
    protected function computeFriendlyName()
    {
        return (string) (($this->fields['breach_title'] ?? '') ?: ($this->fields['breach_name'] ?? ''));
    }

    /** Créées par la tâche planifiée uniquement. */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_NEW            => _x('breach', 'New', 'grcmanager'),
            self::STATUS_HANDLED        => _x('breach', 'Handled (password changed…)', 'grcmanager'),
            self::STATUS_NOT_APPLICABLE => _x('breach', 'Not applicable', 'grcmanager'),
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * Seuls le statut et le commentaire se modifient : les données de la fuite viennent de l'API.
     */
    public function prepareInputForUpdate($input)
    {
        $input = array_intersect_key((array) $input, array_flip(['id', 'status', 'comment']));
        if (isset($input['status']) && !isset(self::getStatuses()[(string) $input['status']])) {
            unset($input['status']);
        }
        if ($input !== []) {
            $input['date_mod'] = date('Y-m-d H:i:s');
        }

        return $input;
    }

    public function rawSearchOptions()
    {
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $table = $this->getTable();
        $tab[] = ['id' => 1, 'table' => $table, 'field' => 'breach_title', 'name' => __('Breach', 'grcmanager'),
            'datatype' => 'itemlink', 'itemtype' => self::class, 'massiveaction' => false];
        $tab[] = ['id' => 2, 'table' => 'glpi_users', 'field' => 'name', 'name' => User::getTypeName(1),
            'datatype' => 'dropdown', 'right' => 'all', 'massiveaction' => false];
        $tab[] = ['id' => 3, 'table' => $table, 'field' => 'email', 'name' => __('Email (no GLPI user)', 'grcmanager'),
            'datatype' => 'string', 'massiveaction' => false];
        $tab[] = ['id' => 4, 'table' => $table, 'field' => 'breach_date', 'name' => __('Breach date', 'grcmanager'),
            'datatype' => 'date', 'massiveaction' => false];
        $tab[] = ['id' => 5, 'table' => $table, 'field' => 'added_date',
            'name' => __('Published by the breach database', 'grcmanager'), 'datatype' => 'datetime',
            'massiveaction' => false];
        $tab[] = ['id' => 6, 'table' => $table, 'field' => 'data_classes', 'name' => __('Exposed data', 'grcmanager'),
            'datatype' => 'specific', 'nosearch' => true, 'massiveaction' => false];
        $tab[] = ['id' => 7, 'table' => $table, 'field' => 'status', 'name' => __('Status', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals']];
        $tab[] = ['id' => 8, 'table' => $table, 'field' => 'date_creation', 'name' => __('Detected on', 'grcmanager'),
            'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 9, 'table' => $table, 'field' => 'breach_domain', 'name' => __('Breached site', 'grcmanager'),
            'datatype' => 'string', 'massiveaction' => false];
        $tab[] = ['id' => 10, 'table' => $table, 'field' => 'is_verified',
            'name' => __('Verified breach', 'grcmanager'),
            'datatype' => 'bool', 'massiveaction' => false];
        $tab[] = ['id' => 11, 'table' => $table, 'field' => 'is_spam_list', 'name' => __('Spam list', 'grcmanager'),
            'datatype' => 'bool', 'massiveaction' => false];
        $tab[] = ['id' => 12, 'table' => $table, 'field' => 'comment', 'name' => __('Comments', 'grcmanager'),
            'datatype' => 'text'];
        $tab[] = ['id' => 13, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'itemlink',
            'itemtype' => self::class, 'massiveaction' => false];
        $tab[] = ['id' => self::OPTION_NOTIFIED, 'table' => $table, 'field' => 'date_user_notified',
            'name' => __('User notified on', 'grcmanager'), 'datatype' => 'datetime', 'massiveaction' => false];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        return match ($field) {
            'status'       => htmlescape(self::getStatuses()[(string) ($values[$field] ?? '')] ?? ''),
            'data_classes' => htmlescape(implode(', ', DataClassLabels::translate(
                self::dataClasses((string) ($values[$field] ?? ''))
            ))),
            default        => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $options['display'] = false;
        $options['value'] = $values[$field] ?? '';

        return $field === 'status'
            ? Dropdown::showFromArray($name, self::getStatuses(), $options)
            : parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * @return list<string>
     */
    public static function dataClasses(string $json): array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $classes = self::dataClasses((string) ($this->fields['data_classes'] ?? ''));

        TemplateRenderer::getInstance()->display('@grcmanager/breach_exposure_form.html.twig', [
            'item'              => $this,
            'params'            => $options + ['candel' => false],
            'statuses'          => self::getStatuses(),
            'data_classes'      => DataClassLabels::translate($classes),
            'exposes_passwords' => BreachRules::exposesPasswords($classes),
            'user_link'         => (int) $this->fields['users_id'] > 0
                ? getUserLink((int) $this->fields['users_id']) : '',
            'notice_obstacle'   => empty($this->fields['date_user_notified'])
                ? PersonNotice::explain(PersonNotice::obstacle((int) $this->fields['users_id'])) : '',
        ]);

        return true;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof User || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs']
            ? countElementsInTable(self::getTable(), ['users_id' => $item->getID()]) : 0;

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!$item instanceof User || $item->isNewItem() || !self::canView()) {
            return false;
        }
        $rows = [];
        foreach ((new self())->find(['users_id' => $item->getID()], ['added_date DESC']) as $row) {
            $row['data_classes'] = DataClassLabels::translate(self::dataClasses((string) $row['data_classes']));
            $row['status_label'] = self::getStatuses()[(string) $row['status']] ?? '';
            $row['url'] = self::getFormURLWithID((int) $row['id']);
            $rows[] = $row;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/breach_exposures.html.twig', [
            'rows'      => $rows,
            'enabled'   => BreachMonitorConfig::isEnabled(),
        ]);

        return true;
    }

    /**
     * Issue #1960 : « Prévenir l'utilisateur », y compris pour les expositions déjà enregistrées.
     */
    public function getSpecificMassiveActions($checkitem = null)
    {
        $actions = parent::getSpecificMassiveActions($checkitem);
        if ((bool) self::canUpdate()) {
            $actions[self::class . MassiveAction::CLASS_ACTION_SEPARATOR . self::MASSIVE_ACTION]
                = Fragment::text(__('Notify the user', 'grcmanager'), 'ti-mail-forward');
        }

        return $actions;
    }

    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        if ($ma->getAction() !== self::MASSIVE_ACTION) {
            return parent::showMassiveActionsSubForm($ma);
        }
        TemplateRenderer::getInstance()->display('@grcmanager/massive_breach_notice.html.twig', [
            'enabled'  => PersonNotice::isEnabled(),
            'disabled' => PersonNotice::explain(PersonNotice::DISABLED),
        ]);

        return true;
    }

    public static function processMassiveActionsForOneItemtype(MassiveAction $ma, CommonDBTM $item, array $ids)
    {
        if ($ma->getAction() !== self::MASSIVE_ACTION || !$item instanceof self) {
            parent::processMassiveActionsForOneItemtype($ma, $item, $ids);

            return;
        }
        [$byUser, $denied] = self::groupByPerson(array_values(array_map('intval', $ids)));
        if ($denied !== []) {
            $ma->itemDone(self::class, $denied, MassiveAction::ACTION_NORIGHT);
            $ma->addMessage($item->getErrorMessage(ERROR_RIGHT));
        }
        $messages = [];
        foreach ($byUser as $usersId => $exposureIds) {
            $results = PersonNotice::send($usersId, $exposureIds);
            // Envois réussis déclarés en premier : GLPI peut recharger la page après chaque appel et
            // reprendre avec les lignes restantes, qui donneront alors le même résultat.
            $sent = array_keys($results, PersonNotice::SENT, true);
            if ($sent !== []) {
                $ma->itemDone(self::class, $sent, MassiveAction::ACTION_OK);
            }
            $refused = array_values(array_diff($exposureIds, $sent));
            if ($refused === []) {
                continue;
            }
            foreach ($refused as $id) {
                $message = PersonNotice::explain($results[$id]);
                if (!isset($messages[$message])) {
                    $messages[$message] = true;
                    $ma->addMessage($message);
                }
            }
            $ma->itemDone(self::class, $refused, MassiveAction::ACTION_KO);
        }
    }

    /**
     * Expositions que la session peut traiter, par personne : un message par personne. Il faut le droit de
     * modifier chaque exposition et l'accès à une entité de la personne.
     *
     * @param list<int> $ids
     * @return array{0: array<int, list<int>>, 1: list<int>} par utilisateur (0 : aucun), puis refusées
     */
    public static function groupByPerson(array $ids): array
    {
        $byUser = [];
        $denied = [];
        foreach ($ids as $id) {
            $exposure = new self();
            if ($exposure->can($id, UPDATE) && PersonNotice::canReach((int) $exposure->fields['users_id'])) {
                $byUser[(int) $exposure->fields['users_id']][] = $id;
            } else {
                $denied[] = $id;
            }
        }

        return [$byUser, $denied];
    }

    /**
     * Notifications d'un passage de la surveillance. Issue #1960 : la personne d'abord, si l'événement
     * qui lui est destiné est actif, pour les seules expositions que ce passage vient de créer ; puis,
     * comme avant, le RSSI et le DPO.
     *
     * @return int expositions dont la personne n'a pas pu être prévenue (0 si l'événement est inactif)
     */
    public static function announce(BreachMonitorResult $result): int
    {
        if ($result->created <= 0) {
            return 0;
        }
        $unreached = 0;
        $enabled = PersonNotice::isEnabled();
        foreach ($enabled ? $result->createdByUser : [] as $usersId => $ids) {
            try {
                $sent = array_keys(PersonNotice::send($usersId, $ids), PersonNotice::SENT, true);
            } catch (Throwable $e) {
                // L'échec pour une personne n'empêche ni les autres messages, ni celui du RSSI.
                trigger_error($e->getMessage(), E_USER_WARNING);
                $sent = [];
            }
            $unreached += count($ids) - count($sent);
        }
        NotificationEvent::raiseEvent(self::NEW_EXPOSURES_EVENT, new self(), [
            'new_count'       => $result->created,
            'unreached_count' => $enabled ? $unreached : null,
        ]);

        return $unreached;
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === 'breachmonitor'
            ? ['description' => __(
                'Data breach monitoring: checks work email addresses with the chosen provider '
                    . '(XposedOrNot or Have I Been Pwned)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronBreachmonitor(CronTask $task): int
    {
        if (!BreachMonitorConfig::isReady()) {
            return 0;
        }
        $client = BreachMonitorConfig::client();
        $monitor = new BreachMonitor($client);
        $result = $monitor->run(BreachMonitorConfig::domains(), BreachMonitorConfig::cursor());
        BreachMonitorConfig::setCursor($result->cursor);
        if ($result->error !== '') {
            $task->log(sprintf(__('%1$s: error %2$s', 'grcmanager'), $client->name(), $result->error));
        }
        if ($result->rateLimited) {
            $task->log(sprintf(__(
                '%s: rate limit reached, the next run resumes where this one stopped',
                'grcmanager'
            ), $client->name()));
        }
        $unreached = self::announce($result);
        if ($unreached > 0) {
            $task->log(sprintf(
                __('Exposures whose user could not be notified: %d', 'grcmanager'),
                $unreached
            ));
        }
        $task->addVolume($result->checked);

        return $result->checked > 0 ? 1 : 0;
    }
}
