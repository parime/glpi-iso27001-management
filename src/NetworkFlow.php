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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\NetworkFlowBase;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowCsv;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowDetailRules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowMatrix;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowPfsense;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowRules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowStormshield;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowVpnRules;
use Html;
use IPNetwork;
use Location;
use Log;
use Session;
use User;

/**
 * Issue #144 : matrice des flux réseau autorisés (A.8.20 à A.8.22). Un flux relie une source et
 * une destination (un actif GLPI, ou un réseau, une zone, une adresse décrits en clair), sur un
 * protocole et des ports, avec une justification, un propriétaire et une date de fin éventuelle.
 *
 * Les contrôles automatiques (NetworkFlowRules::checks()) signalent les flux sans justification ou
 * sans propriétaire, expirés ou proches de leur fin, et les services d'administration publiés sur
 * Internet. Ils ne modifient jamais un flux : la revue se fait par le ticket récurrent de la revue
 * périodique « matrice des flux » (#141).
 *
 * Registre global, comme les autres registres du plugin. Un actif lié n'est nommé qu'à qui peut le
 * voir dans GLPI.
 */
class NetworkFlow extends NetworkFlowBase
{
    // Registre sensible : droit dédié, voir Installer::SENSITIVE_RIGHT.
    public const RIGHTNAME = 'plugin_grcmanager_sensitive';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_networkflows';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Network flow', 'Network flow matrix', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-arrows-exchange';
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * @return array<string, string>
     */
    public static function getTypes(): array
    {
        return [
            'internal'             => __('Internal flow', 'grcmanager'),
            'internet_publication' => __('Published on the Internet (inbound)', 'grcmanager'),
            'internet_outbound'    => __('Internet access (outbound)', 'grcmanager'),
            'site_tunnel'          => __('Site-to-site tunnel', 'grcmanager'),
            'partner_tunnel'       => __('Tunnel to a partner', 'grcmanager'),
            'admin_access'         => __('Administration access', 'grcmanager'),
            'backup'               => __('Backup', 'grcmanager'),
            // Issue #832 : nomades et télétravail.
            'remote_access'        => __('Remote access VPN', 'grcmanager'),
            'other'                => __('Other', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getProtocols(): array
    {
        return [
            'tcp'       => 'TCP',
            'udp'       => 'UDP',
            'tcp_udp'   => 'TCP + UDP',
            'icmp'      => 'ICMP',
            'ipsec'     => 'IPsec',
            // Issue #832 : protocoles de VPN.
            'esp'       => 'ESP',
            'gre'       => 'GRE',
            'wireguard' => 'WireGuard',
            'openvpn'   => 'OpenVPN',
            'sslvpn'    => __('SSL VPN', 'grcmanager'),
            'any'       => __('All', 'grcmanager'),
        ];
    }

    public static function getCheckLabel(string $check): string
    {
        return match ($check) {
            NetworkFlowRules::CHECK_NO_JUSTIFICATION  => __('No justification', 'grcmanager'),
            NetworkFlowRules::CHECK_NO_OWNER          => __('No owner', 'grcmanager'),
            NetworkFlowRules::CHECK_EXPIRED           => _x('masculine', 'Expired', 'grcmanager'),
            NetworkFlowRules::CHECK_EXPIRING          => __('Expires soon', 'grcmanager'),
            NetworkFlowRules::CHECK_ADMIN_EXPOSED     => __('Administration exposed on the Internet', 'grcmanager'),
            NetworkFlowRules::CHECK_ANY_PORT_INTERNET => __('All ports open from the Internet', 'grcmanager'),
            NetworkFlowRules::CHECK_PARTNER_OVERLAP   => __(
                'Partner network conflicting with an internal network',
                'grcmanager'
            ),
            NetworkFlowRules::CHECK_ANY_PORT_INTERNAL => __('All ports open between zones', 'grcmanager'),
            NetworkFlowRules::CHECK_ADMIN_ZONE_OPEN   => __('Full access to an administration zone', 'grcmanager'),
            NetworkFlowRules::CHECK_TEMPORARY         => __('Temporary rule still active', 'grcmanager'),
            NetworkFlowRules::CHECK_ANY_PORT_OUTBOUND => __('All ports open towards the Internet', 'grcmanager'),
            // Issue #832 : protocole applicatif non chiffré.
            NetworkFlowDetailRules::CHECK_CLEARTEXT_INTERNET,
            NetworkFlowDetailRules::CHECK_CLEARTEXT_ADMIN => NetworkFlowDetail::getCheckLabel($check),
            // Issue #832 : contrôles des VPN.
            default                                   => NetworkFlowVpn::getCheckLabel($check),
        };
    }

    /**
     * Contrôles d'un flux (ligne de la table) : ceux de la matrice et, issue #832, ceux des VPN
     * (paramètres cryptographiques, VPN d'accès à distance).
     *
     * @param array<string, mixed> $flow
     * @return list<string>
     */
    public static function flowChecks(array $flow, string $today): array
    {
        return array_values(array_merge(
            NetworkFlowRules::checks($flow, $today, self::internalNetworks()),
            NetworkFlowVpn::checks($flow),
            NetworkFlowDetail::checks($flow)
        ));
    }

    private static function isBlockingCheck(string $check): bool
    {
        return NetworkFlowRules::isBlocking($check) || NetworkFlowVpnRules::isBlocking($check)
            || NetworkFlowDetailRules::isBlocking($check);
    }

    /**
     * Types d'actifs proposés comme source ou destination : ceux qui portent des ports réseau,
     * plus les applicatifs.
     *
     * @return list<string>
     */
    public static function getEndpointItemtypes(): array
    {
        global $CFG_GLPI;

        $types = array_values(array_unique(array_merge(
            (array) ($CFG_GLPI['networkport_types'] ?? []),
            ['Appliance']
        )));
        return array_values(array_filter($types, static fn ($type): bool => is_string($type) && class_exists($type)));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        // Issue #536, lot 3 : entité du nouvel élément (par défaut l'entité active), refusée hors
        // des entités de la session.
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Issue #536, lot 3 : changement d'entité vers une entité de la session seulement.
        $input = EntityPerimeter::guardUpdate($input);

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input): array|false
    {
        if (array_key_exists('flow_type', $input)) {
            $input['flow_type'] = NetworkFlowRules::normalizeType($input['flow_type']);
        }
        if (array_key_exists('protocol', $input)) {
            $input['protocol'] = NetworkFlowRules::normalizeProtocol($input['protocol']);
        }
        if (array_key_exists('ports', $input)) {
            $ports = NetworkFlowRules::normalizePorts($input['ports']);
            if ($ports === null) {
                Session::addMessageAfterRedirect(htmlescape(__(
                    'Invalid ports: enter numbers or ranges separated by commas (e.g. 80, 443, 8000-8100), or leave '
                        . 'empty for all ports.',
                    'grcmanager'
                )), false, ERROR);
                return false;
            }
            $input['ports'] = $ports;
        }
        if (array_key_exists('date_end', $input) && trim((string) $input['date_end']) === '') {
            $input['date_end'] = 'NULL';
        }
        foreach (['source', 'destination'] as $side) {
            if (!$this->normalizeEndpoint($input, $side)) {
                return false;
            }
        }
        $source = trim((string) ($input['source_label'] ?? $this->fields['source_label'] ?? ''));
        $sourceItem = (int) ($input['source_items_id'] ?? $this->fields['source_items_id'] ?? 0);
        $destination = trim((string) ($input['destination_label'] ?? $this->fields['destination_label'] ?? ''));
        $destinationItem = (int) ($input['destination_items_id'] ?? $this->fields['destination_items_id'] ?? 0);
        if (($source === '' && $sourceItem === 0) || ($destination === '' && $destinationItem === 0)) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the source and destination of the flow: a GLPI asset, or a network, zone or address.',
                'grcmanager'
            )), false, ERROR);
            return false;
        }
        if (trim((string) ($input['name'] ?? $this->fields['name'] ?? '')) === '') {
            $input['name'] = ($source !== '' ? $source : '#' . $sourceItem) . ' → '
                . ($destination !== '' ? $destination : '#' . $destinationItem);
        }

        return $input;
    }

    /**
     * Un actif lié doit être d'un type proposé et visible de la personne qui l'enregistre.
     *
     * @param array<string, mixed> $input
     */
    private function normalizeEndpoint(array &$input, string $side): bool
    {
        $typeKey = $side . '_itemtype';
        $idKey = $side . '_items_id';
        if (!array_key_exists($typeKey, $input) && !array_key_exists($idKey, $input)) {
            return true;
        }
        $itemtype = (string) ($input[$typeKey] ?? '');
        $itemsId = (int) ($input[$idKey] ?? 0);
        if ($itemtype === '' || $itemtype === '0' || $itemsId <= 0) {
            $input[$typeKey] = '';
            $input[$idKey] = 0;
            return true;
        }
        $item = in_array($itemtype, self::getEndpointItemtypes(), true) ? getItemForItemtype($itemtype) : false;
        if (!$item instanceof CommonDBTM || !$item->getFromDB($itemsId) || !$item->can($itemsId, READ)) {
            $message = __('Asset not found or not allowed.', 'grcmanager');
            Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
            return false;
        }
        $input[$idKey] = $itemsId;

        return true;
    }

    /**
     * Issue #536, lot 3 : critère des entités de la session pour les écrans de synthèse.
     *
     * @return list<array<mixed>>
     */
    private static function entityCriteria(): array
    {
        return EntityPerimeter::criteria(self::getTable());
    }

    public function rawSearchOptions()
    {
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $table = $this->getTable();
        $tab[] = ['id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name', 'grcmanager'),
            'datatype' => 'itemlink', 'itemtype' => self::class];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'flow_type', 'name' => __('Type', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals']];
        $tab[] = ['id' => 3, 'table' => $table, 'field' => 'source_label', 'name' => __('Source', 'grcmanager'),
            'datatype' => 'specific', 'additionalfields' => ['source_itemtype', 'source_items_id']];
        $tab[] = ['id' => 4, 'table' => $table, 'field' => 'destination_label',
            'name' => __('Destination', 'grcmanager'), 'datatype' => 'specific',
            'additionalfields' => ['destination_itemtype', 'destination_items_id']];
        $tab[] = ['id' => 5, 'table' => $table, 'field' => 'protocol', 'name' => __('Protocol', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals']];
        $tab[] = ['id' => 6, 'table' => $table, 'field' => 'ports', 'name' => __('Ports', 'grcmanager'),
            'datatype' => 'specific'];
        $tab[] = ['id' => 7, 'table' => $table, 'field' => 'justification',
            'name' => __('Justification', 'grcmanager'), 'datatype' => 'text'];
        $tab[] = ['id' => 8, 'table' => 'glpi_users', 'field' => 'name', 'name' => _x('owner', 'Owner', 'grcmanager'),
            'datatype' => 'dropdown', 'right' => 'all'];
        $tab[] = ['id' => 9, 'table' => $table, 'field' => 'date_end', 'name' => __('End date', 'grcmanager'),
            'datatype' => 'date'];
        $tab[] = ['id' => 10, 'table' => $table, 'field' => 'is_active', 'name' => __('Active', 'grcmanager'),
            'datatype' => 'bool'];
        // Contrôles calculés à l'affichage à partir des champs de la ligne (non triables).
        $tab[] = ['id' => 11, 'table' => $table, 'field' => 'id', 'name' => __('Checks', 'grcmanager'),
            'datatype' => 'specific', 'nosearch' => true, 'nosort' => true, 'massiveaction' => false,
            'additionalfields' => ['flow_type', 'ports', 'justification', 'users_id', 'date_end', 'is_active',
                'name', 'comment', 'source_label', 'destination_label', 'protocol']];
        $tab[] = ['id' => 12, 'table' => $table, 'field' => 'comment', 'name' => __('Comments', 'grcmanager'),
            'datatype' => 'text'];
        $tab[] = ['id' => 13, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'itemlink',
            'itemtype' => self::class];

        // Issue #536, lot 3 : entité de l'élément et visibilité dans les sous-entités.
        foreach (EntityPerimeter::searchOptions(self::getTable()) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        switch ($field) {
            case 'flow_type':
                return self::typeBadge((string) ($values[$field] ?? ''));
            case 'protocol':
                return htmlescape(self::getProtocols()[(string) ($values[$field] ?? '')] ?? '');
            case 'ports':
                return htmlescape(self::portsLabel((string) ($values[$field] ?? '')));
            case 'source_label':
            case 'destination_label':
                $side = $field === 'source_label' ? 'source' : 'destination';
                return self::endpointHtml(
                    (string) ($values[$side . '_itemtype'] ?? ''),
                    (int) ($values[$side . '_items_id'] ?? 0),
                    (string) ($values[$field] ?? '')
                );
            case 'id':
                if (array_key_exists('flow_type', $values)) {
                    return self::checksHtml(self::flowChecks($values, date('Y-m-d')));
                }
                break;
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $options['display'] = false;
        $options['value'] = $values[$field] ?? '';

        return match ($field) {
            'flow_type' => Dropdown::showFromArray($name, self::getTypes(), $options),
            'protocol'  => Dropdown::showFromArray($name, self::getProtocols(), $options),
            default     => parent::getSpecificValueToSelect($field, $name, $values, $options),
        };
    }

    public static function typeBadge(string $type): string
    {
        $map = [
            'internal'             => ['bg-blue-lt', 'ti-building'],
            'internet_publication' => ['bg-orange-lt', 'ti-world-upload'],
            'internet_outbound'    => ['bg-cyan-lt', 'ti-world-download'],
            'site_tunnel'          => ['bg-indigo-lt', 'ti-route'],
            'partner_tunnel'       => ['bg-purple-lt', 'ti-users-group'],
            'admin_access'         => ['bg-red-lt', 'ti-shield-lock'],
            'backup'               => ['bg-teal-lt', 'ti-database-export'],
            'remote_access'        => ['bg-green-lt', 'ti-device-laptop'],
            'other'                => ['bg-secondary-lt', 'ti-dots'],
        ];
        [$class, $icon] = $map[$type] ?? $map['other'];
        $label = self::getTypes()[$type] ?? $type;

        return self::renderBadges(['kind' => 'type', 'class' => $class, 'icon' => $icon, 'label' => $label]);
    }

    /**
     * Issue #199 : badges rendus par templates/_network_flow_badges.html.twig.
     *
     * @param array<string, mixed> $vars
     */
    private static function renderBadges(array $vars): string
    {
        return trim(TemplateRenderer::getInstance()->render('@grcmanager/_network_flow_badges.html.twig', $vars));
    }

    /**
     * @param list<string> $checks
     */
    public static function checksHtml(array $checks): string
    {
        $items = [];
        foreach ($checks as $check) {
            $items[] = ['label' => self::getCheckLabel($check), 'blocking' => self::isBlockingCheck($check)];
        }

        return self::renderBadges(['kind' => 'checks', 'checks' => $items]);
    }

    /**
     * Source ou destination : le libellé saisi, et l'actif lié s'il est visible de la personne.
     */
    public static function endpointHtml(string $itemtype, int $itemsId, string $label): string
    {
        $linked = null;
        if ($itemtype !== '' && $itemsId > 0) {
            $item = getItemForItemtype($itemtype);
            $visible = $item instanceof CommonDBTM && $item->can($itemsId, READ);
            $linked = $visible
                ? ['visible' => true, 'url' => $item::getFormURLWithID($itemsId), 'icon' => $item::getIcon(),
                    'name' => $item->getName()]
                : ['visible' => false];
        }

        return self::renderBadges(['kind' => 'endpoint', 'item' => $linked, 'label' => $label]);
    }

    /**
     * Issue #832 : paramètres VPN, protocole applicatif et sites soumis avec le flux (blocs de la
     * fiche ou import).
     */
    public function post_addItem()
    {
        parent::post_addItem();
        $this->saveVpn();
        $this->saveDetail();
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->saveVpn();
        $this->saveDetail();
    }

    private function saveDetail(): void
    {
        $detail = $this->input['_detail'] ?? null;
        if (is_array($detail)) {
            NetworkFlowDetail::save((int) $this->getID(), $detail);
        }
    }

    private function saveVpn(): void
    {
        $vpn = $this->input['_vpn'] ?? null;
        if (is_array($vpn)) {
            NetworkFlowVpn::save((int) $this->getID(), $vpn);
        }
    }

    public function cleanDBonPurge()
    {
        NetworkFlowVpn::delete((int) $this->getID());
        NetworkFlowDetail::delete((int) $this->getID());
    }

    public function getChecks(): array
    {
        return self::flowChecks($this->fields, date('Y-m-d'));
    }

    /**
     * Issue #909 : valeurs proposées par une autre page pour un nouveau flux (bouton « Proposer le
     * flux » de l'inventaire Docker), validées comme à l'enregistrement. L'actif de destination
     * n'est gardé que s'il est d'un type proposé et visible de la personne connectée. Rien n'est
     * enregistré : les valeurs ne servent qu'à remplir le formulaire avant « Ajouter ».
     *
     * @param array<mixed> $query
     * @return array<string, string|int>
     */
    public static function prefillFromQuery(array $query): array
    {
        $values = NetworkFlowRules::prefill($query);
        if (isset($values['destination_itemtype'])) {
            $itemtype = (string) $values['destination_itemtype'];
            $itemsId = (int) $values['destination_items_id'];
            $item = in_array($itemtype, self::getEndpointItemtypes(), true) ? getItemForItemtype($itemtype) : false;
            if (!$item instanceof CommonDBTM || !$item->getFromDB($itemsId) || !$item->can($itemsId, READ)) {
                unset($values['destination_itemtype'], $values['destination_items_id']);
            }
        }

        return $values;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        // Issue #909 : pré-remplissage d'un nouveau flux seulement ; les valeurs sont revalidées ici,
        // car l'onglet du formulaire reçoit ses options par l'adresse.
        $prefill = [];
        if ($this->isNewItem() && is_array($options['prefill'] ?? null)) {
            $prefill = self::prefillFromQuery($options['prefill']);
            foreach ($prefill as $field => $value) {
                $this->fields[$field] = $value;
            }
        }

        $sides = [];
        $titles = ['source' => __('Source', 'grcmanager'), 'destination' => __('Destination', 'grcmanager')];
        foreach ($titles as $side => $title) {
            $sides[] = [
                'key'           => $side,
                'title'         => $title,
                // Sélecteur natif de GLPI (type d'actif puis actif).
                'item_selector' => Dropdown::showSelectItemFromItemtypes([
                    'itemtype_name'    => $side . '_itemtype',
                    'items_id_name'    => $side . '_items_id',
                    'itemtypes'        => self::getEndpointItemtypes(),
                    'default_itemtype' => $this->fields[$side . '_itemtype'] ?: 0,
                    'default_items_id' => (int) ($this->fields[$side . '_items_id'] ?? 0),
                    'checkright'       => true,
                    'width'            => '100%',
                    'display'          => false,
                ]),
            ];
        }
        $ports = (string) ($this->fields['ports'] ?? '');

        TemplateRenderer::getInstance()->display('@grcmanager/network_flow_form.html.twig', [
            'item'             => $this,
            'params'           => $options,
            'is_new'           => $this->isNewItem(),
            'types'            => self::getTypes(),
            'protocols'        => self::getProtocols(),
            'default_type'     => NetworkFlowRules::DEFAULT_TYPE,
            'default_protocol' => NetworkFlowRules::DEFAULT_PROTOCOL,
            'is_active'        => $this->isNewItem() ? 1 : (int) $this->fields['is_active'],
            'sides'            => $sides,
            'ports'            => $ports === 'any' ? '' : $ports,
            'checks'           => $this->isNewItem() ? '' : self::checksHtml($this->getChecks()),
            'prefilled'        => $prefill !== [],
            // Issue #832 : paramètres VPN (accès à distance, cryptographie).
            'vpn'              => NetworkFlowVpn::formData($this->fields, $this->isNewItem()),
            // Issue #832 : protocole applicatif, chiffrement et sites.
            'detail'           => NetworkFlowDetail::formData($this->fields, $this->isNewItem()),
        ]);

        return true;
    }

    /**
     * Synthèse affichée en tête de la liste : nombre de flux actifs et de flux à corriger.
     */
    public static function showSummary(): void
    {
        global $DB;

        $active = 0;
        $byCheck = [];
        $today = date('Y-m-d');
        // Issue #536, lot 3 : flux des entités de la session.
        $activeFlows = [
            'FROM'  => self::getTable(),
            'WHERE' => array_merge(['is_active' => 1], self::entityCriteria()),
        ];
        foreach ($DB->request($activeFlows) as $row) {
            $active++;
            foreach (self::flowChecks($row, $today) as $check) {
                $byCheck[$check] ??= [
                    'label'    => self::getCheckLabel($check),
                    'blocking' => self::isBlockingCheck($check),
                    'count'    => 0,
                ];
                $byCheck[$check]['count']++;
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/network_flow_summary.html.twig', [
            'active'       => $active,
            'active_label' => sprintf(_n('%d active flow', '%d active flows', $active, 'grcmanager'), $active),
            'checks'       => array_values($byCheck),
            'can_import'   => Session::haveRight(self::RIGHTNAME, CREATE),
            'import_url'   => self::getImportURL(),
            'report_url'   => self::getReportURL(),
            'matrix_url'   => self::getMatrixURL(),
        ]);
    }

    /** @var list<string>|null réseaux IPv4 déclarés dans GLPI, lus une fois par requête */
    private static ?array $internalNetworks = null;

    /**
     * Issue #144 : réseaux IP déclarés dans GLPI (IPv4), pour repérer un réseau partenaire qui
     * chevaucherait un réseau interne. Lus une seule fois par requête.
     *
     * @return list<string> « 10.0.0.0/16 »
     */
    public static function internalNetworks(): array
    {
        global $DB;

        $networks = self::$internalNetworks;
        if ($networks === null) {
            $networks = [];
            foreach (
                $DB->request([
                    'SELECT' => ['address', 'netmask'],
                    'FROM'   => IPNetwork::getTable(),
                    'WHERE'  => ['version' => 4],
                ]) as $row
            ) {
                $mask = ip2long((string) $row['netmask']);
                if ($mask === false || ip2long((string) $row['address']) === false) {
                    continue;
                }
                $networks[] = $row['address'] . '/' . substr_count(decbin($mask), '1');
            }
            self::$internalNetworks = $networks;
        }

        return $networks;
    }

    /** Oublie les réseaux internes lus (un réseau IP vient d'être ajouté dans GLPI, tests). */
    public static function resetInternalNetworks(): void
    {
        self::$internalNetworks = null;
    }

    public static function getReportURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/networkflow.report.php';
    }

    /**
     * Source ou destination en texte, pour le rapport PDF.
     */
    public static function endpointText(string $itemtype, int $itemsId, string $label): string
    {
        $parts = [];
        if ($itemtype !== '' && $itemsId > 0) {
            $item = getItemForItemtype($itemtype);
            $parts[] = $item instanceof CommonDBTM && $item->can($itemsId, READ)
                ? $item::getTypeName(1) . ' ' . $item->getName()
                : __('Asset not visible', 'grcmanager');
        }
        if ($label !== '') {
            $parts[] = $label;
        }

        return implode(' - ', $parts);
    }

    /**
     * Issue #144, phase 2 : contenu du rapport PDF pour l'auditeur (flux actifs par type, écarts,
     * plan d'adressage à partir des réseaux IP de GLPI).
     *
     * @return array<string, mixed>
     */
    public static function reportData(): array
    {
        global $DB;

        $today = date('Y-m-d');
        $types = self::getTypes();
        $protocols = self::getProtocols();
        $groups = [];
        $byCheck = [];
        $active = 0;
        $inactive = 0;
        // Issue #536, lot 3 : flux des entités de la session.
        $allFlows = ['FROM' => self::getTable(), 'WHERE' => self::entityCriteria(), 'ORDER' => ['flow_type', 'name']];
        foreach ($DB->request($allFlows) as $row) {
            if (!(int) $row['is_active']) {
                $inactive++;
                continue;
            }
            $active++;
            $checks = self::flowChecks($row, $today);
            foreach ($checks as $check) {
                $byCheck[$check] ??= ['label' => self::getCheckLabel($check), 'count' => 0];
                $byCheck[$check]['count']++;
            }
            $type = (string) $row['flow_type'];
            $groups[$type] ??= ['label' => $types[$type] ?? $type, 'flows' => []];
            $groups[$type]['flows'][] = [
                'name'          => (string) $row['name'],
                'source'        => self::endpointText(
                    (string) $row['source_itemtype'],
                    (int) $row['source_items_id'],
                    (string) $row['source_label']
                ),
                'destination'   => self::endpointText(
                    (string) $row['destination_itemtype'],
                    (int) $row['destination_items_id'],
                    (string) $row['destination_label']
                ),
                'service'       => ($protocols[$row['protocol']] ?? $row['protocol']) . ' '
                    . self::portsLabel((string) $row['ports']),
                'justification' => (string) $row['justification'],
                'owner'         => $row['users_id'] ? getUserName((int) $row['users_id']) : '',
                'date_end'      => $row['date_end'] ? Html::convDate($row['date_end']) : '',
                'checks'        => array_map([self::class, 'getCheckLabel'], $checks),
            ];
        }

        $networks = [];
        foreach (
            $DB->request([
                'SELECT' => ['completename', 'address', 'netmask', 'gateway', 'entities_id'],
                'FROM'   => IPNetwork::getTable(),
                'WHERE'  => getEntitiesRestrictCriteria(IPNetwork::getTable(), '', '', true),
                'ORDER'  => 'completename',
            ]) as $row
        ) {
            $networks[] = [
                'name'    => (string) $row['completename'],
                'address' => $row['address'] . '/' . $row['netmask'],
                'gateway' => (string) $row['gateway'],
                'entity'  => EntityPerimeter::entityName((int) $row['entities_id']),
            ];
        }

        return [
            'active'   => $active,
            'inactive' => $inactive,
            'checks'   => array_values($byCheck),
            'groups'   => array_values($groups),
            'networks' => $networks,
        ];
    }

    public static function getMatrixURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/networkflow.matrix.php';
    }

    /**
     * Issue #144, phase 3 : vue zone × zone des flux actifs, et les flux d'une case choisie.
     * Une extrémité qui est un actif non visible de l'utilisateur ne révèle pas son nom.
     * Issue #832 : regroupement par lieu GLPI et filtre sur un site (et ses sous-lieux) : seuls les
     * flux dont une extrémité est dans ce site sont comptés.
     *
     * @return array<string, mixed>
     */
    public static function matrixData(
        string $group,
        ?string $source = null,
        ?string $destination = null,
        int $siteFilter = 0
    ): array {
        global $DB;

        $today = date('Y-m-d');
        $flows = [];
        $rows = [];
        $sites = [];
        $filterSites = NetworkFlowDetail::siteWithChildren($siteFilter);
        $noSite = __('No site', 'grcmanager');
        // Issue #536, lot 3 : flux des entités de la session.
        $activeFlows = [
            'FROM'  => self::getTable(),
            'WHERE' => array_merge(['is_active' => 1], self::entityCriteria()),
        ];
        foreach ($DB->request($activeFlows) as $row) {
            $flowSites = NetworkFlowDetail::sites($row);
            if (
                $filterSites !== []
                && !in_array($flowSites['source'], $filterSites, true)
                && !in_array($flowSites['destination'], $filterSites, true)
            ) {
                continue;
            }
            $sites[(int) $row['id']] = $flowSites;
            $checks = self::flowChecks($row, $today);
            $flows[(int) $row['id']] = [
                'id'          => (int) $row['id'],
                'source'      => self::endpointText(
                    (string) $row['source_itemtype'],
                    (int) $row['source_items_id'],
                    (string) $row['source_label']
                ),
                'destination' => self::endpointText(
                    (string) $row['destination_itemtype'],
                    (int) $row['destination_items_id'],
                    (string) $row['destination_label']
                ),
                'checks'      => $checks,
                'source_site' => NetworkFlowDetail::siteName($flowSites['source']) ?: $noSite,
                'destination_site' => NetworkFlowDetail::siteName($flowSites['destination']) ?: $noSite,
            ];
            $rows[(int) $row['id']] = $row;
        }
        $matrix = NetworkFlowMatrix::build(array_values($flows), $group, self::isBlockingCheck(...));

        $selected = [];
        if ($source !== null && $destination !== null) {
            $protocols = self::getProtocols();
            foreach ($matrix['cells'][$source][$destination]['ids'] ?? [] as $id) {
                $row = $rows[$id];
                $flow = $flows[$id];
                $selected[] = [
                    'name'        => (string) $row['name'],
                    'url'         => self::getFormURLWithID($id),
                    'type_html'   => self::typeBadge((string) $row['flow_type']),
                    'source'      => $flow['source'],
                    'destination' => $flow['destination'],
                    'service'     => ($protocols[$row['protocol']] ?? $row['protocol']) . ' '
                        . self::portsLabel((string) $row['ports']),
                    'checks_html' => self::checksHtml($flow['checks']),
                    // Issue #832 : flux entre deux sites (lieux GLPI connus et différents).
                    'inter_site'  => NetworkFlowDetailRules::isInterSite(
                        $sites[$id]['source'],
                        $sites[$id]['destination']
                    ),
                    'sites'       => $flow['source_site'] . ' → ' . $flow['destination_site'],
                ];
            }
        }

        return $matrix + ['selected' => $selected];
    }

    public static function portsLabel(string $ports): string
    {
        return $ports === 'any' || $ports === '' ? __('All', 'grcmanager') : str_replace(',', ', ', $ports);
    }

    public static function getImportURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/networkflow.import.php';
    }

    /**
     * Import d'une matrice CSV (NetworkFlowCsv). En simulation, rien n'est écrit. Une ligne
     * identique à un flux existant (mêmes source, destination, protocole et ports) est ignorée :
     * réimporter le même fichier ne crée pas de doublon.
     *
     * Sauvegarde pfSense : $outside est l'interface côté Internet (vide : déduite du fichier) ; le
     * résultat donne alors les interfaces, celle retenue, la présence de secrets dans le fichier et
     * le nombre de règles identiques fusionnées. Export Stormshield : $outside est aussi l'interface
     * côté Internet (vide : déduite des publications) ; le résultat donne les interfaces de l'export,
     * celle retenue et les lignes dont un côté n'a pas pu être situé.
     *
     * @return array{created: int, skipped: int, errors: list<array{line: int, message: string}>,
     *     rows: list<array<string, mixed>>, pfsense: ?array{interfaces: array<string, string>,
     *     outside: string, secrets: bool, merged: int, nat: int, tunnels: int, openvpn: int,
     *     overlaps: list<array{tunnel: string, remote: string, interface: string}>}, stormshield: ?array{merged: int,
     *     interfaces: list<string>, outside: string, unclassified: list<int>}}
     */
    public static function importCsv(string $content, bool $simulate, string $outside = ''): array
    {
        // Issue #144, phase 2 : une sauvegarde pfSense (config.xml) est reconnue à son contenu ;
        // phase 3 : un export de politique Stormshield à son en-tête « #type_slot ».
        $isXml = str_starts_with(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content), '<');
        $isStormshield = !$isXml && NetworkFlowStormshield::isStormshieldExport($content);
        $parsed = match (true) {
            $isXml         => NetworkFlowPfsense::parse($content, $outside),
            $isStormshield => NetworkFlowStormshield::parse($content, $outside),
            default        => NetworkFlowCsv::parse($content),
        };
        $result = ['created' => 0, 'skipped' => 0, 'errors' => [], 'rows' => [], 'pfsense' => null,
            'stormshield' => null];
        if ($isStormshield) {
            $result['stormshield'] = [
                'merged'       => $parsed['merged'],
                'interfaces'   => $parsed['interfaces'],
                'outside'      => $parsed['outside'],
                'unclassified' => $parsed['unclassified'],
            ];
        }
        if ($isXml && isset($parsed['interfaces']) && $parsed['interfaces'] !== []) {
            $result['pfsense'] = [
                'interfaces' => $parsed['interfaces'],
                'outside'    => $parsed['outside'],
                'secrets'    => $parsed['secrets'],
                'merged'     => $parsed['merged'],
                'nat'        => $parsed['nat'],
                'tunnels'    => $parsed['tunnels'],
                'openvpn'    => $parsed['openvpn'],
                'overlaps'   => $parsed['overlaps'],
            ];
        }
        foreach ($parsed['errors'] as $error) {
            $result['errors'][] = ['line' => $error['line'], 'message' => self::csvErrorLabel($error['message'])];
        }
        foreach ($parsed['rows'] as $row) {
            $usersId = 0;
            if ($row['owner'] !== '') {
                $user = new User();
                if ($user->getFromDBbyName($row['owner'])) {
                    $usersId = $user->getID();
                } else {
                    $result['errors'][] = ['line' => $row['line'], 'message' => sprintf(
                        __('Owner "%s" not found: flow imported without an owner.', 'grcmanager'),
                        $row['owner']
                    )];
                }
            }
            $detail = self::importedDetail($row, $result['errors']);
            $same = [
                'source_label'      => $row['source_label'],
                'destination_label' => $row['destination_label'],
                'protocol'          => $row['protocol'],
                'ports'             => $row['ports'],
            ];
            $exists = countElementsInTable(self::getTable(), $same) > 0;
            $row['status'] = $exists ? 'skipped' : 'created';
            $result['rows'][] = $row;
            if ($exists) {
                $result['skipped']++;
                // Issue #832 : un tunnel déjà importé reçoit les paramètres VPN de l'export ; la
                // population et la MFA saisies sur la fiche sont gardées.
                if (!$simulate && is_array($row['vpn'] ?? null)) {
                    self::refreshImportedVpn($same, $row['vpn']);
                }
                if (!$simulate && $detail !== null) {
                    self::refreshImportedDetail($same, $detail);
                }
                continue;
            }
            $result['created']++;
            if (!$simulate) {
                (new self())->add([
                    'name'              => $row['name'],
                    'flow_type'         => $row['flow_type'],
                    'source_label'      => $row['source_label'],
                    'destination_label' => $row['destination_label'],
                    'protocol'          => $row['protocol'],
                    'ports'             => $row['ports'],
                    'justification'     => $row['justification'],
                    'users_id'          => $usersId,
                    'date_end'          => $row['date_end'] ?? '',
                    'is_active'         => 1,
                    // Issue #832 : paramètres VPN lus dans l'export (tunnels IPsec de pfSense).
                    '_vpn'              => $row['vpn'] ?? null,
                    // Issue #832 : protocole applicatif, chiffrement et sites des colonnes du CSV.
                    '_detail'           => $detail,
                ]);
            }
        }

        return $result;
    }

    /**
     * Issue #832 : paramètres VPN d'un export appliqués aux flux identiques déjà enregistrés (dans
     * les entités de la session), sans effacer ce que l'export ne contient pas (population, MFA,
     * TLS).
     *
     * @param array<string, string> $same
     * @param array<string, mixed> $vpn
     */
    private static function refreshImportedVpn(array $same, array $vpn): void
    {
        global $DB;

        $flows = ['SELECT' => 'id', 'FROM' => self::getTable(), 'WHERE' => array_merge($same, self::entityCriteria())];
        foreach ($DB->request($flows) as $flow) {
            $flowId = (int) $flow['id'];
            $flowItem = new self();
            if (!$flowItem->can($flowId, UPDATE)) {
                continue;
            }
            $current = NetworkFlowVpn::forFlow($flowId);
            $kept = array_intersect_key($current, array_flip(['groups_id', 'has_mfa', 'tls_versions', 'tls_ciphers']));
            NetworkFlowVpn::save($flowId, array_merge($vpn, $kept));
        }
    }

    /**
     * Issue #832 : protocole applicatif, chiffrement et sites d'une ligne importée, les sites
     * retrouvés par nom ou nom complet parmi les lieux des entités de la session ; un site inconnu
     * est signalé et laissé vide.
     *
     * @param array<string, mixed> $row
     * @param list<array{line: int, message: string}> $errors
     * @return array<string, string|int>|null
     */
    private static function importedDetail(array $row, array &$errors): ?array
    {
        if (!is_array($row['detail'] ?? null)) {
            return null;
        }
        $detail = [
            'app_protocol' => (string) ($row['detail']['app_protocol'] ?? ''),
            'is_encrypted' => (string) ($row['detail']['is_encrypted'] ?? ''),
        ];
        foreach (['source', 'destination'] as $side) {
            $name = (string) ($row['detail'][$side . '_site'] ?? '');
            $detail[$side . '_locations_id'] = self::findLocation($name);
            if ($name !== '' && $detail[$side . '_locations_id'] === 0) {
                $errors[] = ['line' => (int) $row['line'], 'message' => sprintf(
                    __('Site "%s" not found among the GLPI locations: flow imported without this site.', 'grcmanager'),
                    $name
                )];
            }
        }

        return $detail;
    }

    private static function findLocation(string $name): int
    {
        global $DB;

        if ($name === '') {
            return 0;
        }
        $table = Location::getTable();
        $found = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => [
                ['OR' => ['name' => $name, 'completename' => $name]],
                getEntitiesRestrictCriteria($table, '', '', true),
            ],
            'LIMIT'  => 1,
        ]);
        foreach ($found as $location) {
            return (int) $location['id'];
        }

        return 0;
    }

    /**
     * Issue #832 : protocole, chiffrement et sites d'un export appliqués aux flux identiques déjà
     * enregistrés, sans effacer ce que l'export laisse vide.
     *
     * @param array<string, string> $same
     * @param array<string, string|int> $detail
     */
    private static function refreshImportedDetail(array $same, array $detail): void
    {
        global $DB;

        $filled = array_filter($detail, static fn ($value): bool => $value !== '' && $value !== 0);
        if ($filled === []) {
            return;
        }
        $flows = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => array_merge($same, self::entityCriteria()),
        ]);
        foreach ($flows as $flow) {
            $flowId = (int) $flow['id'];
            if (!(new self())->can($flowId, UPDATE)) {
                continue;
            }
            NetworkFlowDetail::save($flowId, array_merge(NetworkFlowDetail::forFlow($flowId), $filled));
        }
    }

    private static function csvErrorLabel(string $code): string
    {
        if (str_starts_with($code, 'unknown_service:')) {
            return sprintf(
                __(
                    'Service object not known from this export (%s): rule skipped, add the flow with its ports '
                        . 'by hand.',
                    'grcmanager'
                ),
                substr($code, strlen('unknown_service:'))
            );
        }

        return match ($code) {
            'missing_columns'  => __('Header without "source" and "destination" columns.', 'grcmanager'),
            'empty'            => __('Empty file.', 'grcmanager'),
            'missing_endpoint' => __('Missing source or destination: line skipped.', 'grcmanager'),
            'invalid_ports'    => __('Invalid ports: line skipped.', 'grcmanager'),
            'invalid_date'     => __('Invalid end date: line skipped.', 'grcmanager'),
            'not_pfsense'      => __('XML file that is not a pfSense backup (config.xml).', 'grcmanager'),
            'no_rule'          => __('No filter rule in the pfSense backup.', 'grcmanager'),
            default            => $code,
        };
    }
}
