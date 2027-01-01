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

use Appliance;
use CommonDBTM;
use CommonGLPI;
use Config;
use CronTask;
use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\AccreditationBase;
use GlpiPlugin\Grcmanager\Install\AccreditationTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Accreditation\AccreditationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use Item_Ticket;
use Log;
use Session;
use Ticket;
use User;

/**
 * Issue #547 : dossier d'homologation de sécurité d'un système d'information (RGS, PSSIE).
 *
 * Le dossier suit le système homologué : il est rattaché à une application de GLPI (Gestion >
 * Applications, onglet « Homologation ») et au besoin au processus métier qu'elle soutient. Il
 * assemble ce qui existe déjà dans le plugin, sans rien recopier : l'étude EBIOS RM du système, les
 * risques du registre (retenus à la main, issus de l'étude ou liés au processus), les mesures de
 * l'Annexe A qui les traitent, les risques résiduels acceptés et les dérogations en cours.
 *
 * Cycle : en préparation, puis soumis à la décision (le dossier PDF est figé dans un document de
 * GLPI avec son empreinte SHA-256), puis décision de l'autorité d'homologation : homologation,
 * autorisation provisoire d'emploi ou refus, avec sa date, sa durée et ses réserves. L'autorité
 * signe dans sa session GLPI authentifiée ; une décision signée sur papier est enregistrée par le
 * responsable, le document signé joint. Signature native, sans dépendance à assetsign, comme
 * l'approbation de la SoA (SoaVersion) : assetsign ne propose pas de signer un document d'un autre
 * plugin.
 *
 * Liste des systèmes homologués, en cours et expirés dans GRC > Réglementations ; réglages (rappel,
 * durée et autorité par défaut) dans l'onglet « Mesures, audits et preuves » de la configuration.
 * Droit général du plugin, dans les entités de la session ; les objets liés ne sont montrés qu'avec
 * leurs propres droits. Aucun statut n'est changé automatiquement : l'échéance est calculée, et la
 * tâche automatique ouvre seulement un ticket de renouvellement avant l'échéance.
 */
class Accreditation extends AccreditationBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Tâche automatique quotidienne : ticket de renouvellement avant l'échéance. */
    public const CRON_NAME = 'accreditationreminder';

    /** Le formulaire envoie ce marqueur : seule cette saisie remplace les risques et dérogations retenus. */
    public const LINKS_MARKER = '_accreditation_links_defined';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_REMINDER_DAYS = 'accreditation_reminder_days';
    public const CONFIG_VALIDITY_MONTHS = 'accreditation_validity_months';
    public const CONFIG_AUTHORITY = 'accreditation_users_id_authority';
    public const CONFIG_AUTHORITY_TITLE = 'accreditation_authority_title';

    /** Numéro de la colonne de recherche du statut (liens filtrés de la page de la liste). */
    public const SEARCH_STATUS = 3;

    /** Liens entre les mesures de l'Annexe A et les risques (Control::getLinkedRisks()). */
    private const CONTROLS_RISKS_TABLE = 'glpi_plugin_grcmanager_controls_risks';

    /** Onglets du dossier lui-même. */
    private const TAB_CONTENTS = 1;
    private const TAB_DECISION = 2;

    /** Champs écrits seulement par la soumission et la décision, jamais par le formulaire. */
    private const WORKFLOW_FIELDS = [
        'status', 'date_submitted', 'users_id_submitter', 'documents_id', 'dossier_sha256', 'decision_date',
        'validity_months', 'expiry_date', 'decision_conditions', 'signature_method', 'users_id_decider',
        'date_decided', 'reminder_tickets_id',
    ];

    /** Objets du dossier choisis dans le formulaire : champ => classe. */
    private const LINK_FIELDS = [
        'appliances_id'                          => Appliance::class,
        'plugin_grcmanager_businessprocesses_id' => BusinessProcess::class,
        'plugin_grcmanager_ebiosstudies_id'      => EbiosStudy::class,
        'users_id'                               => User::class,
        'users_id_authority'                     => User::class,
    ];

    public static function getTable($classname = null)
    {
        return AccreditationTables::ACCREDITATIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Security accreditation', 'Security accreditations', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-rosette-discount-check';
    }

    /**
     * Sous-page de la rubrique « Réglementations » (AccreditationFeature), avec le droit général du
     * plugin.
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Réglages.

    /**
     * Réglages (onglet « Mesures, audits et preuves » de la configuration) : délai du rappel avant
     * l'échéance, durée de validité proposée, autorité d'homologation proposée.
     *
     * @return array{reminder_days: int, validity_months: int, users_id_authority: int, authority_title: string}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_REMINDER_DAYS, self::CONFIG_VALIDITY_MONTHS, self::CONFIG_AUTHORITY,
            self::CONFIG_AUTHORITY_TITLE,
        ]);

        return [
            'reminder_days'      => Rules::sanitizeReminderDays($values[self::CONFIG_REMINDER_DAYS] ?? null),
            'validity_months'    => Rules::sanitizeDefaultMonths($values[self::CONFIG_VALIDITY_MONTHS] ?? null),
            'users_id_authority' => max(0, (int) ($values[self::CONFIG_AUTHORITY] ?? 0)),
            'authority_title'    => (string) ($values[self::CONFIG_AUTHORITY_TITLE] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): void
    {
        $authority = max(0, (int) ($input['users_id_authority'] ?? 0));
        if ($authority > 0 && !(new User())->getFromDB($authority)) {
            $authority = 0;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_REMINDER_DAYS    => Rules::sanitizeReminderDays($input['reminder_days'] ?? null),
            self::CONFIG_VALIDITY_MONTHS  => Rules::sanitizeDefaultMonths($input['validity_months'] ?? null),
            self::CONFIG_AUTHORITY        => $authority,
            self::CONFIG_AUTHORITY_TITLE  => mb_substr(trim((string) ($input['authority_title'] ?? '')), 0, 255),
        ]);
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function frameworkLabels(): array
    {
        return [
            Rules::FRAMEWORK_RGS   => __('RGS (general security framework, public bodies)', 'grcmanager'),
            Rules::FRAMEWORK_PSSIE => __('PSSIE (State information systems security policy)', 'grcmanager'),
            Rules::FRAMEWORK_OTHER => __('Other framework or internal policy', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_DRAFT       => __('Being prepared', 'grcmanager'),
            Rules::STATUS_SUBMITTED   => __('Awaiting decision', 'grcmanager'),
            Rules::STATUS_ACCREDITED  => __('Accredited', 'grcmanager'),
            Rules::STATUS_PROVISIONAL => __('Provisional authorisation', 'grcmanager'),
            Rules::STATUS_REFUSED     => __('Accreditation refused', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function decisionLabels(): array
    {
        return [
            Rules::STATUS_ACCREDITED  => __('Accredit the system', 'grcmanager'),
            Rules::STATUS_PROVISIONAL => __('Grant a provisional authorisation', 'grcmanager'),
            Rules::STATUS_REFUSED     => __('Refuse the accreditation', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function gapLabels(): array
    {
        return [
            Rules::GAP_NO_APPLIANCE     => __('No appliance chosen', 'grcmanager'),
            Rules::GAP_NO_AUTHORITY     => __('No accreditation authority', 'grcmanager'),
            Rules::GAP_NO_RISK_ANALYSIS => __('No EBIOS RM study and no risk', 'grcmanager'),
            Rules::GAP_NO_SCOPE         => __('Scope of the system not described', 'grcmanager'),
        ];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function stateBadge(string $state): array
    {
        [$label, $class, $icon] = match ($state) {
            Rules::STATE_VALID     => [
                __('Accredited', 'grcmanager'), 'bg-green-subtle text-green-emphasis', 'ti-circle-check',
            ],
            Rules::STATE_EXPIRING  => [
                __('Expires soon', 'grcmanager'), 'bg-orange-subtle text-orange-emphasis', 'ti-clock-exclamation',
            ],
            Rules::STATE_EXPIRED   => [
                _x('accreditation', 'Expired', 'grcmanager'), 'bg-red-subtle text-red-emphasis', 'ti-alert-octagon',
            ],
            Rules::STATE_SUBMITTED => [
                __('Awaiting decision', 'grcmanager'), 'bg-blue-subtle text-blue-emphasis', 'ti-hourglass',
            ],
            Rules::STATE_REFUSED   => [
                __('Accreditation refused', 'grcmanager'), 'bg-secondary-subtle text-secondary-emphasis', 'ti-ban',
            ],
            default                => [
                __('Being prepared', 'grcmanager'), 'bg-secondary-subtle text-secondary-emphasis', 'ti-pencil',
            ],
        };

        return ['key' => $state, 'label' => $label, 'class' => $class, 'icon' => $icon];
    }

    /**
     * État calculé d'une ligne de la table, avec le délai de rappel des réglages.
     *
     * @param array<string, mixed> $row
     */
    public static function stateOf(array $row, ?string $today = null): string
    {
        return Rules::state(
            (string) ($row['status'] ?? ''),
            isset($row['expiry_date']) ? (string) $row['expiry_date'] : null,
            $today ?? date('Y-m-d'),
            self::settings()['reminder_days']
        );
    }

    /** Date (ou date et heure) affichée dans la langue de la personne, vide si absente. */
    private static function displayDate(mixed $value, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return $withTime ? (string) Html::convDateTime((string) $value) : (string) Html::convDate((string) $value);
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        // Issue #536, lot 3 : entité du nouvel élément (par défaut l'entité active), refusée hors
        // des entités de la session.
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        foreach (self::WORKFLOW_FIELDS as $field) {
            unset($input[$field]);
        }
        $input['status'] = Rules::STATUS_DRAFT;

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        // La soumission et la décision passent par submitDossier() et recordDecision() seulement.
        if (empty($input['_workflow'])) {
            foreach (self::WORKFLOW_FIELDS as $field) {
                unset($input[$field]);
            }
        }
        unset($input['_workflow']);

        return $this->checkInput($input, false);
    }

    /**
     * Nom obligatoire, liste fermée, objets liés visibles par la personne. Refus avec un message,
     * sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                return self::refuse(__('Give the name of the system to accredit.', 'grcmanager'));
            }
        }
        if ($isAdd || array_key_exists('framework', $input)) {
            $input['framework'] = Rules::sanitizeFramework($input['framework'] ?? '');
        }
        if (array_key_exists('authority_title', $input)) {
            $input['authority_title'] = mb_substr(trim((string) $input['authority_title']), 0, 255);
        }
        foreach (self::LINK_FIELDS as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $current = (int) ($this->fields[$field] ?? 0);
            // Un lien inchangé est gardé même si la personne ne voit plus l'objet.
            if ($input[$field] > 0 && $input[$field] !== $current && !self::canSeeItem($itemtype, $input[$field])) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * L'objet existe-t-il et la personne peut-elle le voir ? Une personne doit seulement exister
     * (choisie dans la liste des utilisateurs de GLPI).
     *
     * @param class-string $itemtype
     */
    private static function canSeeItem(string $itemtype, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        if ($itemtype === User::class) {
            return (new User())->getFromDB($id);
        }
        $item = getItemForItemtype($itemtype);

        // Issue #1552 : droit de la rubrique de l'objet, pas seulement son entité.
        return $item instanceof CommonDBTM && $item->getFromDB($id) && self::canRead($item);
    }

    public function post_addItem()
    {
        parent::post_addItem();
        $this->syncLinksFromInput();
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->syncLinksFromInput();
        // Issue #1882 : les fiches II 901 et RGS du système gardent l'entité de son dossier.
        if (array_intersect(['entities_id', 'is_recursive'], (array) $this->updates) !== []) {
            Ii901Requirement::followDossier($this);
            RgsRequirement::followDossier($this);
        }
    }

    public function post_purgeItem()
    {
        global $DB;

        parent::post_purgeItem();
        $DB->delete(AccreditationTables::ITEMS, ['plugin_grcmanager_accreditations_id' => (int) $this->fields['id']]);
        Ii901Requirement::forgetDossier((int) $this->fields['id']);
        RgsRequirement::forgetDossier((int) $this->fields['id']);
    }

    // ------------------------------------------------------------------ Risques et dérogations retenus.

    /**
     * Le formulaire envoie le marqueur : seule cette saisie remplace les liens, et seulement pour les
     * risques et dérogations que la personne peut lire (les autres liens restent en place).
     */
    private function syncLinksFromInput(): void
    {
        global $DB;

        if (!isset($this->input[self::LINKS_MARKER])) {
            return;
        }
        $id = (int) $this->getID();
        foreach (['_risks' => Risk::class, '_waivers' => Waiver::class] as $field => $itemtype) {
            if (!$itemtype::canView()) {
                continue;
            }
            $wanted = array_values(array_unique(array_filter(
                array_map('intval', (array) ($this->input[$field] ?? [])),
                static fn(int $itemsId): bool => $itemsId > 0
            )));
            $existing = self::linkedIds($id, $itemtype);
            foreach (array_diff($existing, $wanted) as $itemsId) {
                if (self::canSeeItem($itemtype, $itemsId)) {
                    $DB->delete(AccreditationTables::ITEMS, [
                        'plugin_grcmanager_accreditations_id' => $id, 'itemtype' => $itemtype, 'items_id' => $itemsId,
                    ]);
                }
            }
            foreach (array_diff($wanted, $existing) as $itemsId) {
                if (self::canSeeItem($itemtype, $itemsId)) {
                    $DB->insert(AccreditationTables::ITEMS, [
                        'plugin_grcmanager_accreditations_id' => $id,
                        'itemtype'                            => $itemtype,
                        'items_id'                            => $itemsId,
                        'date_creation'                       => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
    }

    /**
     * @param class-string $itemtype
     *
     * @return list<int>
     */
    public static function linkedIds(int $accreditationId, string $itemtype): array
    {
        global $DB;

        if ($accreditationId <= 0) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => AccreditationTables::ITEMS,
                'WHERE'  => ['plugin_grcmanager_accreditations_id' => $accreditationId, 'itemtype' => $itemtype],
            ]) as $row
        ) {
            $ids[] = (int) $row['items_id'];
        }

        return $ids;
    }

    /**
     * Choix d'une liste d'éléments du plugin dans les entités de la session.
     *
     * @return array<int, string>
     */
    private static function choices(string $table, string $field): array
    {
        global $DB;

        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', $field],
                'FROM'   => $table,
                'WHERE'  => EntityPerimeter::criteria($table),
                'ORDER'  => $field,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row[$field];
        }

        return $choices;
    }

    /**
     * Choix d'un processus ou d'une étude : liste vide (plus la valeur actuelle) sans le droit de les lire.
     *
     * @param class-string<CommonDBTM> $itemtype
     *
     * @return array<int, string>
     */
    private static function singleChoices(string $itemtype, string $field, int $current): array
    {
        $choices = [0 => Dropdown::EMPTY_VALUE];
        if ($itemtype::canView()) {
            $choices += self::choices($itemtype::getTable(), $field);
        }
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = '#' . $current;
        }

        return $choices;
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $settings = self::settings();
        $preset = 0;
        $appliance = new Appliance();
        if ((int) $ID <= 0) {
            // Nouveau dossier depuis l'onglet d'une application : l'application et son entité.
            // Issue #1534 : application reçue dans l'URL reprise seulement si elle est lisible.
            $preset = FormPreset::readableId(Appliance::class, (int) ($options['appliances_id'] ?? 0));
            if ($preset > 0 && $appliance->getFromDB($preset)) {
                $entity = (int) $appliance->fields['entities_id'];
                if (Session::haveAccessToEntity($entity)) {
                    $options['entities_id'] = $entity;
                }
            } else {
                $preset = 0;
            }
        }
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['framework'] = Rules::FRAMEWORK_RGS;
            $this->fields['status'] = Rules::STATUS_DRAFT;
            $this->fields['users_id'] = (int) Session::getLoginUserID();
            $this->fields['users_id_authority'] = $settings['users_id_authority'];
            $this->fields['authority_title'] = $settings['authority_title'];
            $this->fields['appliances_id'] = $preset;
            if ($preset > 0) {
                $this->fields['name'] = sprintf(
                    __('Accreditation of %s', 'grcmanager'),
                    (string) $appliance->fields['name']
                );
            }
        }
        $id = (int) $this->getID();
        $showRisks = (bool) Risk::canView();
        $showWaivers = (bool) Waiver::canView();
        $risks = $showRisks ? self::choices(Risk::getTable(), 'title') : [];
        $waivers = $showWaivers ? self::choices(Waiver::getTable(), 'name') : [];
        $riskIds = self::linkedIds($id, Risk::class);
        $waiverIds = self::linkedIds($id, Waiver::class);

        TemplateRenderer::getInstance()->display('@grcmanager/accreditation_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'frameworks'      => self::frameworkLabels(),
            'summary'         => $this->isNewItem() ? null : $this->summary(),
            'show_appliances' => FormPreset::canChoose(
                Appliance::class,
                (int) ($this->fields['appliances_id'] ?? 0)
            ),
            'processes'       => self::singleChoices(
                BusinessProcess::class,
                'name',
                (int) ($this->fields['plugin_grcmanager_businessprocesses_id'] ?? 0)
            ),
            'studies'         => self::singleChoices(
                EbiosStudy::class,
                'name',
                (int) ($this->fields['plugin_grcmanager_ebiosstudies_id'] ?? 0)
            ),
            'show_risks'      => $showRisks,
            'risks'           => $risks,
            'risk_values'     => array_values(array_filter($riskIds, static fn(int $r): bool => isset($risks[$r]))),
            'risk_hidden'     => count(array_filter($riskIds, static fn(int $r): bool => !isset($risks[$r]))),
            'show_waivers'    => $showWaivers,
            'waivers'         => $waivers,
            'waiver_values'   => array_values(array_filter($waiverIds, static fn(int $w): bool => isset($waivers[$w]))),
            'waiver_hidden'   => count(array_filter($waiverIds, static fn(int $w): bool => !isset($waivers[$w]))),
            'links_marker'    => self::LINKS_MARKER,
        ]);

        return true;
    }

    /**
     * Encadré en tête de la fiche : état, échéance, écarts à combler avant la soumission.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        $expiry = $this->fields['expiry_date'] ?? null;
        $ticketId = (int) ($this->fields['reminder_tickets_id'] ?? 0);

        return [
            'state'      => self::stateBadge(self::stateOf($this->fields)),
            'expiry'     => $expiry !== null && $expiry !== '' ? (string) Html::convDate((string) $expiry) : '',
            'gaps'       => Rules::canSubmit((string) $this->fields['status']) ? $this->gapTexts() : [],
            'ticket_url' => $ticketId > 0 && Ticket::canView() ? Ticket::getFormURLWithID($ticketId) : '',
        ];
    }

    /** @return list<string> */
    private function gapTexts(): array
    {
        $labels = self::gapLabels();

        return array_values(array_map(
            static fn(string $gap): string => $labels[$gap] ?? $gap,
            Rules::gaps($this->fields, count($this->riskSources()))
        ));
    }

    // ------------------------------------------------------------------ Contenu du dossier.

    /**
     * Risques du dossier et leur origine : retenus à la main, issus de l'étude EBIOS RM (scénarios
     * portés au registre) ou liés au processus métier.
     *
     * @return array<int, list<string>> identifiant du risque => origines
     */
    public function riskSources(): array
    {
        global $DB;

        $sources = [];
        foreach (self::linkedIds((int) $this->getID(), Risk::class) as $riskId) {
            $sources[$riskId][] = 'selected';
        }
        $studyId = (int) ($this->fields['plugin_grcmanager_ebiosstudies_id'] ?? 0);
        if ($studyId > 0) {
            foreach (EbiosOperationalScenario::getForStudy($studyId) as $scenario) {
                $riskId = (int) ($scenario[Risk::getForeignKeyField()] ?? 0);
                if ($riskId > 0) {
                    $sources[$riskId][] = 'ebios';
                }
            }
        }
        $processId = (int) ($this->fields['plugin_grcmanager_businessprocesses_id'] ?? 0);
        if ($processId > 0) {
            foreach (
                $DB->request([
                    'SELECT' => ['plugin_grcmanager_risks_id'],
                    'FROM'   => BusinessProcessRisk::getTable(),
                    'WHERE'  => ['plugin_grcmanager_businessprocesses_id' => $processId],
                ]) as $row
            ) {
                $sources[(int) $row['plugin_grcmanager_risks_id']][] = 'process';
            }
        }

        return array_map(static fn(array $list): array => array_values(array_unique($list)), $sources);
    }

    /**
     * Mesures de l'Annexe A liées à un risque (table de liens des mesures et des risques).
     *
     * @return list<int>
     */
    private static function controlIdsForRisk(int $riskId): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_controls_id'],
                'FROM'   => self::CONTROLS_RISKS_TABLE,
                'WHERE'  => ['plugin_grcmanager_risks_id' => $riskId],
            ]) as $row
        ) {
            $ids[] = (int) $row['plugin_grcmanager_controls_id'];
        }

        return $ids;
    }

    /**
     * Issue #1552 : un élément d'une autre rubrique (risque, mesure, dérogation, étude, application...)
     * n'entre dans le dossier qu'avec le droit de lecture de sa rubrique ET son entité : can().
     */
    private static function canRead(CommonDBTM $item): bool
    {
        return (bool) $item::canView() && $item->can($item->getID(), READ);
    }

    /**
     * Tout le contenu du dossier, tel que la personne a le droit de le voir : système, étude EBIOS RM,
     * risques et leurs mesures, risques résiduels acceptés, dérogations. Utilisé par l'onglet
     * « Contenu du dossier » et par le PDF.
     *
     * @return array<string, mixed>
     */
    public function dossier(): array
    {
        $hidden = 0;
        // Parties du dossier où un élément lié n'est pas montré à la personne.
        $missing = ['appliance' => false, 'process' => false, 'study' => false, 'risks' => false,
            'measures' => false, 'waivers' => false];
        $appliance = null;
        $applianceId = (int) ($this->fields['appliances_id'] ?? 0);
        $applianceItem = new Appliance();
        if ($applianceId > 0 && $applianceItem->getFromDB($applianceId)) {
            if (self::canRead($applianceItem)) {
                $appliance = [
                    'name'   => (string) $applianceItem->fields['name'],
                    'url'    => Appliance::getFormURLWithID($applianceId),
                    'entity' => (string) Dropdown::getDropdownName(
                        'glpi_entities',
                        (int) $applianceItem->fields['entities_id']
                    ),
                    'tech'   => (int) ($applianceItem->fields['users_id_tech'] ?? 0) > 0
                        ? (string) getUserName((int) $applianceItem->fields['users_id_tech']) : '',
                ];
            } else {
                $missing['appliance'] = true;
                $hidden++;
            }
        }

        $process = null;
        $processId = (int) ($this->fields['plugin_grcmanager_businessprocesses_id'] ?? 0);
        $processItem = new BusinessProcess();
        if ($processId > 0 && $processItem->getFromDB($processId)) {
            if (self::canRead($processItem)) {
                $process = [
                    'name' => (string) $processItem->fields['name'],
                    'url'  => BusinessProcess::getFormURLWithID($processId),
                ];
            } else {
                $missing['process'] = true;
                $hidden++;
            }
        }

        $study = null;
        $studyId = (int) ($this->fields['plugin_grcmanager_ebiosstudies_id'] ?? 0);
        $studyItem = new EbiosStudy();
        if ($studyId > 0 && $studyItem->getFromDB($studyId)) {
            if (self::canRead($studyItem)) {
                $study = [
                    'name'       => (string) $studyItem->fields['name'],
                    'status'     => EbiosStudy::getStatuses()[(string) $studyItem->fields['status']]
                        ?? (string) $studyItem->fields['status'],
                    'url'        => EbiosStudy::getFormURLWithID($studyId),
                    'report_url' => EbiosStudy::getReportURL($studyId),
                    'scenarios'  => EbiosStudy::treatmentScenarios($studyId),
                    'levels'     => EbiosStudy::getRiskLevelLabels(),
                    'treatments' => Risk::getTreatments(),
                ];
            } else {
                $missing['study'] = true;
                $hidden++;
            }
        }

        $risks = [];
        $accepted = [];
        $controls = [];
        $sourceLabels = [
            'selected' => __('Chosen in the dossier', 'grcmanager'),
            'ebios'    => __('EBIOS RM study', 'grcmanager'),
            'process'  => __('Business process', 'grcmanager'),
        ];
        $levels = Risk::getRiskLevels();
        $treatments = Risk::getTreatments();
        $statuses = Risk::getStatuses();
        $riskSources = $this->riskSources();
        foreach ($riskSources as $riskId => $origins) {
            $risk = new Risk();
            if (!$risk->getFromDB($riskId)) {
                continue;
            }
            if (!self::canRead($risk)) {
                $missing['risks'] = true;
                $hidden++;
                continue;
            }
            $fields = $risk->fields;
            $row = [
                'id'        => $riskId,
                'title'     => (string) $fields['title'],
                'url'       => Risk::getFormURLWithID($riskId),
                'level'     => $levels[(string) $fields['risk_level']] ?? (string) $fields['risk_level'],
                'residual'  => isset($fields['residual_level']) && (string) $fields['residual_level'] !== ''
                    ? ($levels[(string) $fields['residual_level']] ?? (string) $fields['residual_level']) : '',
                'treatment' => $treatments[(string) $fields['treatment']] ?? (string) $fields['treatment'],
                'status'    => $statuses[(string) $fields['status']] ?? (string) $fields['status'],
                'owner'     => (int) $fields['users_id'] > 0 ? (string) getUserName((int) $fields['users_id']) : '',
                'sources'   => array_map(static fn(string $s): string => $sourceLabels[$s] ?? $s, $origins),
                'justification' => (string) ($fields['justification'] ?? ''),
            ];
            $risks[] = $row;
            if (Rules::isAcceptedRisk($fields)) {
                $accepted[] = $row;
            }
            foreach (self::controlIdsForRisk($riskId) as $controlId) {
                $controls[$controlId][] = (string) $fields['title'];
            }
        }

        $measures = [];
        $implementation = Control::getImplementationStatuses();
        foreach ($controls as $controlId => $riskTitles) {
            $control = new Control();
            if (!$control->getFromDB($controlId)) {
                continue;
            }
            if (!self::canRead($control)) {
                $missing['measures'] = true;
                $hidden++;
                continue;
            }
            $code = (string) $control->fields['code'];
            $measures[] = [
                'code'   => $code,
                'title'  => Control::getControlTitle($code),
                'url'    => Control::getFormURLWithID($controlId),
                'status' => $implementation[(string) $control->fields['implementation_status']]
                    ?? (string) $control->fields['implementation_status'],
                'done'   => in_array(
                    (string) $control->fields['implementation_status'],
                    ['implemented', 'verified'],
                    true
                ),
                'risks'  => array_values(array_unique($riskTitles)),
            ];
        }
        usort($measures, static fn(array $a, array $b): int => strnatcmp($a['code'], $b['code']));

        $waivers = [];
        $waiverStatuses = Waiver::getStatuses();
        foreach (self::linkedIds((int) $this->getID(), Waiver::class) as $waiverId) {
            $waiver = new Waiver();
            if (!$waiver->getFromDB($waiverId)) {
                continue;
            }
            if (!self::canRead($waiver)) {
                $missing['waivers'] = true;
                $hidden++;
                continue;
            }
            $waivers[] = [
                'name'     => (string) $waiver->fields['name'],
                'url'      => Waiver::getFormURLWithID($waiverId),
                'status'   => $waiverStatuses[(string) $waiver->fields['status']] ?? (string) $waiver->fields['status'],
                'state'    => Waiver::stateBadge(
                    (string) $waiver->fields['status'],
                    $waiver->fields['date_end'] ?? null
                ),
                'date_end' => self::displayDate($waiver->fields['date_end'] ?? null),
                'measures' => (string) ($waiver->fields['compensating_measures'] ?? ''),
            ];
        }

        return [
            'appliance' => $appliance,
            'process'   => $process,
            'study'     => $study,
            'risks'     => $risks,
            'accepted'  => $accepted,
            'measures'  => $measures,
            'waivers'   => $waivers,
            'missing'   => $missing,
            'hidden'    => $hidden,
        ];
    }

    /**
     * Noms des personnes du dossier, pour l'onglet de la décision et le PDF.
     *
     * @return array<string, string>
     */
    private function people(): array
    {
        $name = static fn(int $id): string => $id > 0 ? (string) getUserName($id) : '';

        return [
            'owner'     => $name((int) ($this->fields['users_id'] ?? 0)),
            'authority' => $name((int) ($this->fields['users_id_authority'] ?? 0)),
            'submitter' => $name((int) ($this->fields['users_id_submitter'] ?? 0)),
            'decider'   => $name((int) ($this->fields['users_id_decider'] ?? 0)),
        ];
    }

    /** HTML du dossier pour PdfRenderer. */
    public function renderDossier(): string
    {
        $status = (string) $this->fields['status'];

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/accreditation_dossier.html.twig', [
            'report_title'       => sprintf(
                __('%1$s: %2$s'),
                self::getTypeName(1),
                (string) $this->fields['name']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => EntityPerimeter::isMultiEntity()
                ? (string) Dropdown::getDropdownName('glpi_entities', (int) $this->fields['entities_id']) : '',
            'item'               => $this->fields,
            'framework'          => self::frameworkLabels()[Rules::sanitizeFramework($this->fields['framework'] ?? '')],
            'status'             => self::statusLabels()[Rules::sanitizeStatus($status)],
            'people'             => $this->people(),
            'dossier'            => $this->dossier(),
            'decision_date'      => !empty($this->fields['decision_date'])
                ? (string) Html::convDate((string) $this->fields['decision_date']) : '',
            'expiry'             => !empty($this->fields['expiry_date'])
                ? (string) Html::convDate((string) $this->fields['expiry_date']) : '',
            'decided'            => !in_array($status, [Rules::STATUS_DRAFT, Rules::STATUS_SUBMITTED], true),
        ]);
    }

    public static function getPdfURL(int $id): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/accreditation.pdf.php?id=' . $id;
    }

    // ------------------------------------------------------------------ Soumission et décision.

    /**
     * Soumet le dossier à l'autorité : le PDF est figé dans un document de GLPI (lisible avec les
     * droits du dossier seulement), avec son empreinte SHA-256. L'appelant a vérifié le droit de
     * modifier le dossier.
     */
    public function submitDossier(): bool
    {
        if (!Rules::canSubmit((string) $this->fields['status'])) {
            return self::refuse(__('This dossier has already been submitted.', 'grcmanager'));
        }
        $gaps = $this->gapTexts();
        if ($gaps !== []) {
            return self::refuse(sprintf(__('Complete the dossier first: %s', 'grcmanager'), implode(', ', $gaps)));
        }
        // Le dossier figé doit être complet : il faut pouvoir lire les risques qu'il cite.
        if ($this->riskSources() !== [] && !Risk::canView()) {
            return self::refuse(__(
                'You need the right to read the risk register to submit this dossier.',
                'grcmanager'
            ));
        }
        // Le PDF figé porte déjà l'état « en attente de décision » et le nom de qui le soumet.
        $frozen = clone $this;
        $frozen->fields['status'] = Rules::STATUS_SUBMITTED;
        $frozen->fields['users_id_submitter'] = (int) Session::getLoginUserID();
        $pdf = PdfRenderer::renderHtmlToPdf($frozen->renderDossier());
        $documentsId = $this->attachPdf($pdf);
        if ($documentsId <= 0) {
            return self::refuse(__('The dossier could not be saved as a document.', 'grcmanager'));
        }

        return $this->update([
            'id'                  => (int) $this->getID(),
            '_workflow'           => true,
            'status'              => Rules::STATUS_SUBMITTED,
            'date_submitted'      => date('Y-m-d H:i:s'),
            'users_id_submitter'  => (int) Session::getLoginUserID(),
            'documents_id'        => $documentsId,
            'dossier_sha256'      => hash('sha256', $pdf),
            'decision_date'       => 'NULL',
            'validity_months'     => 0,
            'expiry_date'         => 'NULL',
            'decision_conditions' => '',
            'signature_method'    => '',
            'users_id_decider'    => 0,
            'date_decided'        => 'NULL',
            'reminder_tickets_id' => 0,
        ]);
    }

    /** Le dossier figé, joint au dossier et réservé à ceux qui peuvent le lire (RestrictedDocument). */
    private function attachPdf(string $pdf): int
    {
        $fileName = sprintf('homologation-%d-%s.pdf', (int) $this->getID(), date('Ymd-His'));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(
                __('Accreditation dossier submitted on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'entities_id'   => (int) $this->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId > 0) {
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => self::class,
                'items_id'     => (int) $this->getID(),
            ]);
            RestrictedDocument::register($documentsId, $this);
        }

        return $documentsId;
    }

    /**
     * Issue #1552 : le dossier figé à la soumission (document restreint) cite les risques et l'étude
     * EBIOS RM. Il se lit avec la lecture du dossier et le droit de la rubrique Risques ; l'autorité
     * d'homologation et la personne qui l'a soumis le lisent aussi sans ce droit (circuit de décision).
     */
    public static function canReadFrozenDossier(int $id): bool
    {
        $dossier = new self();
        if ($id <= 0 || !$dossier->can($id, READ)) {
            return false;
        }
        if ((bool) Risk::canView() || $dossier->isAuthority()) {
            return true;
        }
        $submitter = (int) ($dossier->fields['users_id_submitter'] ?? 0);

        return $submitter > 0 && $submitter === (int) Session::getLoginUserID();
    }

    /** La personne connectée est-elle l'autorité d'homologation du dossier ? */
    public function isAuthority(): bool
    {
        $authority = (int) ($this->fields['users_id_authority'] ?? 0);

        return $authority > 0 && $authority === (int) Session::getLoginUserID();
    }

    /** Documents joints au dossier, hors du dossier figé (décision signée sur papier, par exemple). */
    private function attachedDocumentCount(): int
    {
        return countElementsInTable(Document_Item::getTable(), [
            'itemtype' => self::class,
            'items_id' => (int) $this->getID(),
            'NOT'      => ['documents_id' => (int) ($this->fields['documents_id'] ?? 0)],
        ]);
    }

    /**
     * Enregistre la décision. L'autorité signe dans sa session GLPI ; toute autre personne qui peut
     * modifier le dossier enregistre une décision signée hors de GLPI, le document signé joint
     * (onglet Documents). Celui qui a soumis le dossier ne le signe pas comme autorité.
     *
     * @param array<string, mixed> $input
     */
    public function recordDecision(array $input): bool
    {
        $decision = (string) ($input['decision'] ?? '');
        $date = Rules::sanitizeDate($input['decision_date'] ?? null);
        $months = Rules::sanitizeMonths($input['validity_months'] ?? 0, $decision);
        if (!Rules::isFavourable($decision)) {
            $months = 0;
        }
        $errors = Rules::validateDecision((string) $this->fields['status'], $decision, $date, $months);
        if ($errors !== []) {
            $messages = [
                'not_submitted'    => __('Submit the dossier before recording the decision.', 'grcmanager'),
                'decision_unknown' => __('Choose the decision.', 'grcmanager'),
                'date_required'    => __('Give the date of the decision.', 'grcmanager'),
                'months_required'  => __('Give how many months the decision is valid.', 'grcmanager'),
            ];

            return self::refuse($messages[$errors[0]]);
        }
        if ($this->isAuthority()) {
            if ((int) ($this->fields['users_id_submitter'] ?? 0) === (int) Session::getLoginUserID()) {
                return self::refuse(__(
                    'You submitted this dossier: another person must sign the decision.',
                    'grcmanager'
                ));
            }
            $method = Rules::SIGNATURE_SESSION;
        } else {
            if (!$this->can((int) $this->getID(), UPDATE)) {
                return self::refuse(__('Only the accreditation authority can sign the decision.', 'grcmanager'));
            }
            if ($this->attachedDocumentCount() === 0) {
                return self::refuse(__(
                    'Attach the decision signed by the authority in the Documents tab first.',
                    'grcmanager'
                ));
            }
            $method = Rules::SIGNATURE_RECORDED;
        }

        $expiry = Rules::isFavourable($decision) ? Rules::expiryDate((string) $date, $months) : null;

        return $this->update([
            'id'                  => (int) $this->getID(),
            '_workflow'           => true,
            'status'              => $decision,
            'decision_date'       => $date,
            'validity_months'     => $months,
            'expiry_date'         => $expiry ?? 'NULL',
            'decision_conditions' => trim((string) ($input['decision_conditions'] ?? '')),
            'signature_method'    => $method,
            'users_id_decider'    => (int) Session::getLoginUserID(),
            'date_decided'        => date('Y-m-d H:i:s'),
            'reminder_tickets_id' => 0,
        ]);
    }

    // ------------------------------------------------------------------ Recherche.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_appliances', 'field' => 'name', 'linkfield' => 'appliances_id',
            'name' => Appliance::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'expiry_date', 'name' => __('Expiry date', 'grcmanager'),
            'datatype' => 'date', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'decision_date', 'name' => __('Decision date', 'grcmanager'),
            'datatype' => 'date', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_authority',
            'name' => __('Accreditation authority', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Dossier owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'framework', 'name' => __('Framework', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = (string) ($values[$field] ?? '');

        return match ($field) {
            'status'    => htmlescape(self::statusLabels()[Rules::sanitizeStatus($value)]),
            'framework' => htmlescape(self::frameworkLabels()[Rules::sanitizeFramework($value)]),
            default     => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $labels = match ($field) {
            'status'    => self::statusLabels(),
            'framework' => self::frameworkLabels(),
            default     => null,
        };
        if ($labels !== null) {
            return Dropdown::showFromArray($name, $labels, ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    // ------------------------------------------------------------------ Liste.

    /**
     * Dossiers des entités de la session (vide sans le droit de lire).
     *
     * @param array<string, mixed> $where
     *
     * @return list<array<string, mixed>>
     */
    public static function dossiers(array $where = []): array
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
                'ORDER' => ['expiry_date DESC', 'name'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Lignes d'un tableau de dossiers.
     *
     * @param list<array<string, mixed>> $dossiers
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $dossiers): array
    {
        $today = date('Y-m-d');
        $list = [];
        foreach ($dossiers as $row) {
            $applianceId = (int) $row['appliances_id'];
            $list[] = [
                'name'      => (string) $row['name'],
                'url'       => self::getFormURLWithID((int) $row['id']),
                'appliance' => FormPreset::linkName(Appliance::class, $applianceId),
                'state'     => self::stateBadge(self::stateOf($row, $today)),
                'framework' => self::frameworkLabels()[Rules::sanitizeFramework($row['framework'] ?? '')],
                'decision'  => self::displayDate($row['decision_date'] ?? null),
                'expiry'    => !empty($row['expiry_date']) ? (string) Html::convDate((string) $row['expiry_date']) : '',
            ];
        }

        return $list;
    }

    /**
     * Encadré de la page de la liste : nombre de systèmes homologués, en cours et expirés, et ceux qui
     * demandent une action (échéance proche ou passée, décision attendue).
     */
    public static function showOverview(): void
    {
        $dossiers = self::dossiers();
        $settings = self::settings();
        $counts = Rules::countByState($dossiers, date('Y-m-d'), $settings['reminder_days']);
        $cards = [];
        $shown = [
            Rules::STATE_VALID, Rules::STATE_EXPIRING, Rules::STATE_EXPIRED, Rules::STATE_SUBMITTED, Rules::STATE_DRAFT,
        ];
        foreach ($shown as $state) {
            $cards[] = ['count' => $counts[$state]] + self::stateBadge($state);
        }
        $attention = array_values(array_filter(
            self::rows($dossiers),
            static fn(array $row): bool => in_array(
                $row['state']['key'],
                [Rules::STATE_EXPIRING, Rules::STATE_EXPIRED, Rules::STATE_SUBMITTED],
                true
            )
        ));
        TemplateRenderer::getInstance()->display('@grcmanager/accreditation_overview.html.twig', [
            'cards'         => $cards,
            'attention'     => $attention,
            'reminder_days' => $settings['reminder_days'],
            'can_create'    => self::canCreate(),
            'add_url'       => self::getFormURL(),
        ]);
    }

    // ------------------------------------------------------------------ Onglets.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem() || !self::canView()) {
            return '';
        }
        if ($item instanceof self) {
            return [
                self::TAB_CONTENTS => self::createTabEntry(
                    __('Contents of the dossier', 'grcmanager'),
                    0,
                    null,
                    'ti ti-files'
                ),
                self::TAB_DECISION => self::createTabEntry(__('Decision', 'grcmanager'), 0, null, 'ti ti-signature'),
            ];
        }
        if ($item instanceof Appliance) {
            $count = $_SESSION['glpishow_count_on_tabs']
                ? count(self::dossiers(['appliances_id' => $item->getID()])) : 0;

            return self::createTabEntry(__('Accreditation', 'grcmanager'), $count, null, self::getIcon());
        }

        return '';
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : les droits sont
     * vérifiés ici aussi (droit du plugin, objet lisible avec son entité). Comme l'onglet Développement
     * sécurisé, l'application se lit avec son entité, sans exiger le droit GLPI des applications.
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof CommonDBTM || $item->isNewItem() || !self::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        if ($item instanceof self) {
            if ((int) $tabnum === self::TAB_DECISION) {
                $item->showDecisionTab();
            } else {
                $item->showContentsTab();
            }

            return true;
        }
        if ($item instanceof Appliance) {
            TemplateRenderer::getInstance()->display('@grcmanager/accreditation_tab.html.twig', [
                'rows'       => self::rows(self::dossiers(['appliances_id' => $item->getID()])),
                'can_create' => self::canCreate(),
                'add_url'    => self::getFormURL() . '?' . http_build_query(['appliances_id' => $item->getID()]),
                'list_url'   => self::getSearchURL(),
            ]);

            return true;
        }

        return false;
    }

    private function showContentsTab(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/accreditation_contents.html.twig', [
            'dossier'       => $this->dossier(),
            'pdf_url'       => self::getPdfURL((int) $this->getID()),
            'risk_readable' => (bool) Risk::canView(),
            'ii901'         => Ii901Requirement::linkFor((int) $this->getID()),
            'rgs'           => RgsRequirement::linkFor((int) $this->getID()),
        ]);
    }

    private function showDecisionTab(): void
    {
        $status = Rules::sanitizeStatus((string) $this->fields['status']);
        $id = (int) $this->getID();
        $canUpdate = (bool) $this->can($id, UPDATE);
        $isAuthority = $this->isAuthority();
        $documentId = (int) ($this->fields['documents_id'] ?? 0);
        $document = new Document();
        $documentUrl = $documentId > 0 && $document->can($documentId, READ)
            && RestrictedDocument::canReadSource($documentId)
            ? Document::getFormURLWithID($documentId) : '';

        TemplateRenderer::getInstance()->display('@grcmanager/accreditation_decision.html.twig', [
            'item'            => $this->fields,
            'action'          => self::getFormURL(),
            'state'           => self::stateBadge(self::stateOf($this->fields)),
            'status_label'    => self::statusLabels()[$status],
            'people'          => $this->people(),
            'can_submit'      => $canUpdate && Rules::canSubmit($status),
            'gaps'            => Rules::canSubmit($status) ? $this->gapTexts() : [],
            'submitted'       => $status === Rules::STATUS_SUBMITTED,
            'can_decide'      => $status === Rules::STATUS_SUBMITTED && ($isAuthority || $canUpdate),
            'is_authority'    => $isAuthority,
            'decisions'       => self::decisionLabels(),
            'default_months'  => self::settings()['validity_months'],
            'max_months'      => Rules::MAX_VALIDITY_MONTHS,
            'max_provisional' => Rules::MAX_PROVISIONAL_MONTHS,
            'decided'         => in_array(
                $status,
                [Rules::STATUS_ACCREDITED, Rules::STATUS_PROVISIONAL, Rules::STATUS_REFUSED],
                true
            ),
            'session_signed'  => ($this->fields['signature_method'] ?? '') === Rules::SIGNATURE_SESSION,
            'date_submitted'  => !empty($this->fields['date_submitted'])
                ? (string) Html::convDateTime((string) $this->fields['date_submitted']) : '',
            'date_decided'    => !empty($this->fields['date_decided'])
                ? (string) Html::convDateTime((string) $this->fields['date_decided']) : '',
            'decision_date'   => !empty($this->fields['decision_date'])
                ? (string) Html::convDate((string) $this->fields['decision_date']) : '',
            'expiry'          => !empty($this->fields['expiry_date'])
                ? (string) Html::convDate((string) $this->fields['expiry_date']) : '',
            'document_url'    => $documentUrl,
            'today'           => date('Y-m-d'),
        ]);
    }

    // ------------------------------------------------------------------ Rappel avant l'échéance.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return [
            'description' => __('Opens a renewal ticket before a security accreditation expires', 'grcmanager'),
        ];
    }

    public static function cronAccreditationreminder(CronTask $task): int
    {
        $quota = new TaskQuota();
        $result = self::openReminderTickets(date('Y-m-d'), $quota);
        $task->addVolume($result['opened']);
        $task->log(sprintf(
            __('%1$d accreditation(s) to renew, %2$d ticket(s) opened.', 'grcmanager'),
            $result['due'],
            $result['opened']
        ));

        return $quota->finish($task, $result['due']);
    }

    /**
     * Avant l'échéance (délai des réglages), un ticket « Renouveler l'homologation » pour le
     * responsable du dossier, dans l'entité du dossier et lié à l'application. Un seul ticket par
     * dossier tant qu'il reste ouvert ; rien d'autre n'est modifié sur le dossier. Toutes les entités
     * (pas de session).
     *
     * @return array{due: int, opened: int}
     */
    public static function openReminderTickets(string $today, ?TaskQuota $quota = null): array
    {
        global $DB;

        $due = 0;
        $opened = 0;
        if (!$DB->tableExists(self::getTable())) {
            return ['due' => 0, 'opened' => 0];
        }
        $days = self::settings()['reminder_days'];
        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [
                'status' => [Rules::STATUS_ACCREDITED, Rules::STATUS_PROVISIONAL],
                'NOT'    => ['expiry_date' => null],
            ],
            // Issue #2042 : les échéances les plus proches, ou dépassées depuis le plus longtemps, d'abord.
            'ORDER' => ['expiry_date', 'id'],
        ]);
        $quota ??= new TaskQuota();
        foreach ($rows as $row) {
            $ticketsId = (int) ($row['reminder_tickets_id'] ?? 0);
            $state = Rules::state((string) $row['status'], (string) $row['expiry_date'], $today, $days);
            if (!in_array($state, [Rules::STATE_EXPIRING, Rules::STATE_EXPIRED], true)) {
                continue;
            }
            $due++;
            // Un ticket par dossier : un ticket déjà ouvert (même résolu depuis) n'est pas recréé ;
            // le renouvellement est un nouveau dossier, qui aura son propre rappel.
            $status = (string) $row['status'];
            if (
                !Rules::reminderDue($status, (string) $row['expiry_date'], $ticketsId > 0, $today, $days)
                || !$quota->take()
            ) {
                continue;
            }
            $name = (string) $row['name'];
            $input = [
                'name'        => sprintf(__('Renew the security accreditation %s', 'grcmanager'), $name),
                'content'     => Fragment::ticketContent(
                    [
                        sprintf(
                            __('The security accreditation "%1$s" expires on %2$s.', 'grcmanager'),
                            $name,
                            Html::convDate((string) $row['expiry_date'])
                        ),
                        __(
                            'Update the risk analysis, the measures and the waivers, then create a new '
                                . 'accreditation dossier from the Accreditation tab of the appliance and submit it to '
                                . 'the authority before this date.',
                            'grcmanager'
                        ),
                    ],
                    self::getFormURLWithID((int) $row['id']),
                    __('Open the accreditation dossier', 'grcmanager')
                ),
                'type'        => Ticket::DEMAND_TYPE,
                'entities_id' => (int) $row['entities_id'],
            ];
            $owner = (int) $row['users_id'];
            if ($owner > 0) {
                $input['_users_id_requester'] = $owner;
                $input['_users_id_assign'] = $owner;
            }
            $newTicket = (int) (new Ticket())->add($input);
            if ($newTicket <= 0) {
                continue;
            }
            $DB->update(self::getTable(), ['reminder_tickets_id' => $newTicket], ['id' => (int) $row['id']]);
            $applianceId = (int) $row['appliances_id'];
            if ($applianceId > 0 && (new Appliance())->getFromDB($applianceId)) {
                (new Item_Ticket())->add([
                    'tickets_id' => $newTicket,
                    'itemtype'   => Appliance::class,
                    'items_id'   => $applianceId,
                ]);
            }
            $opened++;
        }

        return ['due' => $due, 'opened' => $opened];
    }
}
