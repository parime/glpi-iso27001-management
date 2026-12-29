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
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Install\AiSystemObligationTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiActObligationRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use Html;
use Log;
use PluginGrcmanagerSecurityIncident;
use Session;
use Supplier;
use User;

/**
 * Issue #1890 : onglet « Obligations AI Act » d'un système d'IA à haut risque (AiSystem). Obligations du
 * fournisseur et du déployeur (AiActObligationRules, reliées au catalogue AI Act du plugin), chacune avec un
 * état choisi et justifié par une personne, un responsable, une échéance et une preuve prise parmi les
 * documents joints au système. Une obligation suivie sur un autre écran y renvoie et ne se ressaisit pas.
 *
 * L'onglet donne des faits et ne conclut pas sur la conformité. Il n'existe que pour un système à haut risque
 * et tant que le référentiel AI Act est activé (isConcerned(), vérifié aussi à l'enregistrement).
 *
 * Droits : ceux de la fiche du système (lecture pour voir, mise à jour pour enregistrer, entité comprise).
 */
class AiSystemObligation extends CommonGLPI
{
    public const RIGHTNAME = AiSystem::RIGHTNAME;

    /** Mesure de l'Annexe A : exigences légales et réglementaires. */
    public const CONTROL = 'A.5.31';

    private const SYSTEM = 'plugin_grcmanager_aisystems_id';

    /** Onglets d'autres fonctionnalités de la fiche, ouverts seulement s'ils existent dans cette version. */
    private const LITERACY_TAB = __NAMESPACE__ . '\\AiSystemLiteracy';
    private const IMPACT_TAB = __NAMESPACE__ . '\\AiSystemImpact';

    public static function getTypeName($nb = 0)
    {
        return __('AI Act obligations', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-scale';
    }

    public static function canView(): bool
    {
        return AiSystem::isAiActEnabled() && AiSystem::canView();
    }

    /** Système à haut risque, et référentiel AI Act activé. */
    public static function isConcerned(AiSystem $system): bool
    {
        return AiSystem::isAiActEnabled() && !$system->isNewItem()
            && ($system->fields['risk_category'] ?? '') === AiSystemRules::CATEGORY_HIGH;
    }

    public static function tabURL(int $systemId): string
    {
        return TabLink::forItem(AiSystem::class, $systemId, self::class);
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function statusBadges(): array
    {
        return [
            Rules::STATUS_TODO           => [
                'label' => __('To do', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-circle-dashed',
            ],
            Rules::STATUS_IN_PROGRESS    => [
                'label' => __('In progress', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-hourglass',
            ],
            Rules::STATUS_DONE           => [
                'label' => __('Done', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::STATUS_NOT_APPLICABLE => [
                'label' => __('Not applicable', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
                'icon'  => 'ti-circle-minus',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function annexLabels(): array
    {
        return [
            ''               => __('Not specified yet', 'grcmanager'),
            Rules::ANNEX_III => __('Annex III: listed use (recruitment, credit, education...)', 'grcmanager'),
            Rules::ANNEX_I   => __('Annex I: product or safety component (medical device, machinery...)', 'grcmanager'),
        ];
    }

    /**
     * Obligations absentes du catalogue AI Act : intitulé et explication rédigés pour le plugin.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function ownTexts(): array
    {
        return [
            'identification'        => [
                __('Provider named on the system', 'grcmanager'),
                __('Name or trade mark and contact address, on the system or in its documentation.', 'grcmanager'),
            ],
            'accessibility'         => [
                __('Accessibility', 'grcmanager'),
                __('The system meets the accessibility requirements of the Union directives.', 'grcmanager'),
            ],
            'document_retention'    => [
                __('Documents kept for ten years', 'grcmanager'),
                __(
                    'Technical documentation, quality management documents, declaration of conformity and decisions of '
                        . 'the notified body, kept at the disposal of the authorities.',
                    'grcmanager'
                ),
            ],
            'provider_logs'         => [
                __('Logs kept by the provider', 'grcmanager'),
                __(
                    'Logs under your control kept for a period suited to the use, six months at least unless the law '
                        . 'says otherwise.',
                    'grcmanager'
                ),
            ],
            'conformity_assessment' => [
                __('Conformity assessment', 'grcmanager'),
                __(
                    'Procedure carried out before the system is placed on the market, and again after a substantial '
                        . 'modification: internal control or notified body, depending on the system.',
                    'grcmanager'
                ),
            ],
            'eu_declaration'        => [
                __('EU declaration of conformity', 'grcmanager'),
                __('Written, signed, kept up to date and kept for ten years. Attach it as evidence.', 'grcmanager'),
            ],
            'ce_marking'            => [
                __('CE marking', 'grcmanager'),
                __('Visible on the system, or on its packaging or documentation; digital if needed.', 'grcmanager'),
            ],
            'provider_registration' => [
                __('Registration by the provider in the EU database', 'grcmanager'),
                __(
                    'The provider and the system are registered before it is placed on the market. Critical '
                        . 'infrastructure systems are registered at national level.',
                    'grcmanager'
                ),
            ],
            'corrective_actions'    => [
                __('Corrective actions and information', 'grcmanager'),
                __(
                    'You can correct, withdraw, disable or recall a system that does not comply, and inform the '
                        . 'distributors, the deployers and the authorities.',
                    'grcmanager'
                ),
            ],
            'use_instructions'      => [
                __('Use according to the instructions', 'grcmanager'),
                __(
                    'Technical and organisational measures so that the instructions for use are followed.',
                    'grcmanager'
                ),
            ],
            'human_oversight'       => [
                __('Human oversight given to designated people', 'grcmanager'),
                __('They have the competence, the training, the authority and the support they need.', 'grcmanager'),
            ],
            'input_data'            => [
                __('Suitable input data', 'grcmanager'),
                __('If you control the input data: relevant and representative enough for the use.', 'grcmanager'),
            ],
            'use_monitoring'        => [
                __('Monitoring of the use', 'grcmanager'),
                __(
                    'Operation monitored with the instructions; in case of risk, the use is suspended and the provider '
                        . 'or distributor and the authority are informed.',
                    'grcmanager'
                ),
            ],
            'deployer_logs'         => [
                __('Logs kept by the deployer', 'grcmanager'),
                __(
                    'Logs under your control kept for a period suited to the use, six months at least unless the law '
                        . 'says otherwise.',
                    'grcmanager'
                ),
            ],
            'workers_information'   => [
                __('Workers informed', 'grcmanager'),
                __(
                    'Use at the workplace: the workers concerned and their representatives are informed beforehand.',
                    'grcmanager'
                ),
            ],
            'deployer_registration' => [
                __('Registration of the use in the EU database', 'grcmanager'),
                __(
                    'Public authorities and Union bodies only: the use is registered, and a system missing from the '
                        . 'database is not used.',
                    'grcmanager'
                ),
            ],
            'people_information'    => [
                __('People concerned informed', 'grcmanager'),
                __(
                    'The system makes decisions about people or helps to make them: they are told that it is used.',
                    'grcmanager'
                ),
            ],
            'explanation'           => [
                __('Explanation of individual decisions', 'grcmanager'),
                __(
                    'You can explain the role of the system in a decision to a person affected by it who asks.',
                    'grcmanager'
                ),
            ],
            'component_suppliers'   => [
                __('Written agreement with the suppliers of components', 'grcmanager'),
                __('Information, technical access and assistance that they give you.', 'grcmanager'),
            ],
            'data_protection'       => [
                __('DPIA done with the information of the provider', 'grcmanager'),
                __('When the processing of personal data requires a DPIA.', 'grcmanager'),
            ],
        ];
    }

    /**
     * Intitulé, explication et articles d'une obligation, dans la langue de la personne.
     *
     * @return array{code: string, title: string, summary: string, refs: list<array{label: string, url: string}>}
     */
    private static function describe(string $code): array
    {
        $article = Rules::catalogArticle($code);
        [$title, $summary] = $article === null
            ? self::ownTexts()[$code]
            : [CatalogLanguage::pick($article, 'title_'), CatalogLanguage::pick($article)];
        $refs = [];
        foreach (Rules::OBLIGATIONS[$code]['refs'] as $number => $label) {
            $refs[] = [
                'label' => sprintf(__('Art. %s', 'grcmanager'), $label),
                'url'   => AiSystem::eurLexUrl() . '#art_' . $number,
            ];
        }

        return ['code' => $code, 'title' => $title, 'summary' => $summary, 'refs' => $refs];
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Renseignements et obligations enregistrés de plusieurs systèmes. L'appelant ne passe que des fiches
     * lisibles.
     *
     * @param list<int> $systemIds
     * @return array<int, array{profile: array<string, mixed>, rows: array<string, array<string, mixed>>}>
     */
    private static function recordsFor(array $systemIds): array
    {
        global $DB;

        $records = array_fill_keys($systemIds, ['profile' => [], 'rows' => []]);
        if ($systemIds === []) {
            return [];
        }
        foreach ($DB->request(['FROM' => Tables::PROFILES, 'WHERE' => [self::SYSTEM => $systemIds]]) as $row) {
            $records[(int) $row[self::SYSTEM]]['profile'] = $row;
        }
        foreach ($DB->request(['FROM' => Tables::OBLIGATIONS, 'WHERE' => [self::SYSTEM => $systemIds]]) as $row) {
            $records[(int) $row[self::SYSTEM]]['rows'][(string) $row['code']] = $row;
        }

        return $records;
    }

    /**
     * Systèmes à haut risque lisibles, hors refusés, avec leurs obligations à suivre et leur avancement. Vide
     * sans le droit du registre ou référentiel AI Act désactivé.
     *
     * @return list<array{system: array<string, mixed>, codes: list<string>, rows: array<string, array<string, mixed>>,
     *     summary: array{applicable: int, done: int, open: int, overdue: int, not_applicable: int, rate: ?int}}>
     */
    public static function followUp(string $today): array
    {
        if (!self::canView()) {
            return [];
        }
        $systems = AiSystem::systems([
            'risk_category' => AiSystemRules::CATEGORY_HIGH,
            'NOT'           => ['status' => AiSystemRules::STATUS_REFUSED],
        ]);
        $records = self::recordsFor(array_map(static fn (array $row): int => (int) $row['id'], $systems));
        $list = [];
        foreach ($systems as $system) {
            $record = $records[(int) $system['id']];
            $codes = Rules::codes(Rules::roles((string) $system['org_role'], $record['profile']));
            $list[] = [
                'system'  => $system,
                'codes'   => $codes,
                'rows'    => $record['rows'],
                'summary' => Rules::summary($codes, $record['rows'], $today),
            ];
        }

        return $list;
    }

    /**
     * Personnes désignées pour le contrôle humain, triées par nom affiché.
     *
     * @return array<int, string>
     */
    private static function overseers(int $systemId): array
    {
        global $DB;

        $people = [];
        foreach (
            $DB->request([
                'SELECT'     => ['glpi_users.id'],
                'FROM'       => Tables::OVERSEERS,
                'INNER JOIN' => ['glpi_users' => ['ON' => [Tables::OVERSEERS => 'users_id', 'glpi_users' => 'id']]],
                'WHERE'      => [Tables::OVERSEERS . '.' . self::SYSTEM => $systemId],
            ]) as $row
        ) {
            $people[(int) $row['id']] = getUserName((int) $row['id']);
        }
        natcasesort($people);

        return $people;
    }

    /**
     * Documents joints aux systèmes (onglet Documents), proposés comme preuves.
     *
     * @param list<int> $systemIds
     * @return array<int, array<int, string>> système => document => nom
     */
    private static function documentsFor(array $systemIds): array
    {
        global $DB;

        $documents = array_fill_keys($systemIds, []);
        if ($systemIds === []) {
            return [];
        }
        $links = Document_Item::getTable();
        foreach (
            $DB->request([
                'SELECT'     => ["$links.items_id", 'glpi_documents.id', 'glpi_documents.name'],
                'FROM'       => $links,
                'INNER JOIN' => ['glpi_documents' => ['ON' => [$links => 'documents_id', 'glpi_documents' => 'id']]],
                'WHERE'      => [
                    "$links.itemtype"           => AiSystem::class,
                    "$links.items_id"           => $systemIds,
                    'glpi_documents.is_deleted' => 0,
                ],
                'ORDER'      => ['glpi_documents.name'],
            ]) as $row
        ) {
            $documents[(int) $row['items_id']][(int) $row['id']] = (string) $row['name'];
        }

        return $documents;
    }

    // ------------------------------------------------------------------ Onglet.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof AiSystem || !self::isConcerned($item) || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof AiSystem || !self::isConcerned($item) || !self::canView()
            || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        PageHelp::show('aisystemobligation');
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/ai_system_obligations.html.twig',
            self::view($item, date('Y-m-d'))
        );

        return true;
    }

    /** @return array<string, mixed> */
    public static function view(AiSystem $system, string $today): array
    {
        global $CFG_GLPI;

        $id = (int) $system->getID();
        $record = self::recordsFor([$id])[$id];
        $profile = $record['profile'];
        $orgRole = AiSystemRules::sanitizeRole($system->fields['org_role'] ?? '');
        $roles = Rules::roles($orgRole, $profile);
        $codes = Rules::codes($roles);
        $annex = Rules::sanitizeAnnex($profile['annex'] ?? '');
        $documents = self::documentsFor([$id])[$id];
        $overseers = self::overseers($id);

        return [
            'system_id'      => $id,
            'entity'         => (int) $system->fields['entities_id'],
            'can_edit'       => (bool) $system->can($id, UPDATE),
            'action'         => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/aisystemobligation.form.php',
            'csrf'           => Csrf::token(),
            'source_url'     => AiSystem::eurLexUrl(),
            'org_role'       => $orgRole,
            'org_role_label' => AiSystem::roleLabels()[$orgRole],
            'roles'          => $roles,
            'profile'        => $profile + [
                'also_provider' => 0, 'also_deployer' => 0, 'eu_database_reference' => '', 'declaration_date' => null,
                'log_months' => 0, 'log_location' => '',
            ],
            'annex'          => $annex,
            'annexes'        => self::annexLabels(),
            'applies'        => array_map(
                static fn (string $date): string => (string) Html::convDate($date),
                Rules::APPLIES
            ),
            'short_logs'     => Rules::isShortRetention((int) ($profile['log_months'] ?? 0)),
            'min_months'     => Rules::MIN_LOG_MONTHS,
            'max_months'     => Rules::MAX_LOG_MONTHS,
            'declared_on'    => (string) Html::convDate($profile['declaration_date'] ?? null),
            'overseers'      => $overseers,
            'summary'        => Rules::summary($codes, $record['rows'], $today),
            'badges'         => self::statusBadges(),
            'groups'         => self::groups($roles, $codes, $record['rows'], $annex, $documents, $today),
            'elsewhere'      => array_map(static fn (string $code): array => self::describe($code) + [
                'outside_annex' => Rules::isOutsideAnnex($code, $annex),
                'screen'        => self::screen((string) (Rules::OBLIGATIONS[$code]['screen'] ?? ''), $system),
            ], Rules::codes($roles, true)),
            'documents'      => [0 => Dropdown::EMPTY_VALUE] + $documents,
            'documents_url'  => TabLink::forItem(AiSystem::class, $id, Document_Item::class),
        ];
    }

    /**
     * Obligations suivies ici, par rôle ; une obligation des deux rôles n'apparaît qu'une fois.
     *
     * @param list<string> $roles
     * @param list<string> $codes
     * @param array<string, array<string, mixed>> $rows
     * @param array<int, string> $documents
     * @return list<array{title: string, icon: string, items: list<array<string, mixed>>}>
     */
    private static function groups(
        array $roles,
        array $codes,
        array $rows,
        string $annex,
        array $documents,
        string $today
    ): array {
        $titles = [
            AiSystemRules::ROLE_PROVIDER => [__('As a provider', 'grcmanager'), 'ti-building-factory-2'],
            AiSystemRules::ROLE_DEPLOYER => [__('As a deployer', 'grcmanager'), 'ti-user-cog'],
        ];
        $groups = [];
        foreach ($codes as $code) {
            $role = array_values(array_intersect(Rules::OBLIGATIONS[$code]['roles'], $roles))[0];
            $groups[$role] ??= ['title' => $titles[$role][0], 'icon' => $titles[$role][1], 'items' => []];
            $row = $rows[$code] ?? [];
            $status = Rules::sanitizeStatus($row['status'] ?? '');
            $documentId = (int) ($row['documents_id'] ?? 0);
            $userId = (int) ($row['users_id'] ?? 0);
            $editorId = (int) ($row['users_id_editor'] ?? 0);
            $groups[$role]['items'][] = self::describe($code) + [
                'status'        => $status,
                'overdue'       => Rules::isOverdue($row, $today),
                'outside_annex' => Rules::isOutsideAnnex($code, $annex),
                'users_id'      => $userId,
                'user'          => $userId > 0 ? getUserName($userId) : '',
                'date_due'      => (string) ($row['date_due'] ?? ''),
                'due_label'     => (string) Html::convDate($row['date_due'] ?? null),
                'documents_id'  => isset($documents[$documentId]) ? $documentId : 0,
                'document_url'  => isset($documents[$documentId]) ? Document::getFormURLWithID($documentId) : '',
                'document_name' => $documents[$documentId] ?? '',
                'justification' => (string) ($row['justification'] ?? ''),
                'saved_on'      => (string) Html::convDateTime($row['date_mod'] ?? null),
                'saved_by'      => $editorId > 0 ? getUserName($editorId) : '',
            ];
        }

        return array_values($groups);
    }

    /**
     * Écran où une obligation est suivie : adresse vide si la personne ne peut pas l'ouvrir.
     *
     * @return array{label: string, url: string}
     */
    private static function screen(string $screen, AiSystem $system): array
    {
        $id = (int) $system->getID();

        return match ($screen) {
            Rules::SCREEN_LITERACY  => class_exists(self::LITERACY_TAB)
                ? [
                    'label' => __('Training of the users of this system', 'grcmanager'),
                    'url'   => TabLink::forItem(AiSystem::class, $id, self::LITERACY_TAB),
                ]
                : [
                    'label' => Training::getTypeName(Session::getPluralNumber()),
                    'url'   => Training::canView() ? Training::getSearchURL() : '',
                ],
            Rules::SCREEN_INCIDENTS => [
                'label' => PluginGrcmanagerSecurityIncident::getTypeName(Session::getPluralNumber()),
                'url'   => PluginGrcmanagerSecurityIncident::canView()
                    ? PluginGrcmanagerSecurityIncident::getSearchURL() : '',
            ],
            Rules::SCREEN_IMPACT    => class_exists(self::IMPACT_TAB)
                ? [
                    'label' => __('Impact assessment of this system', 'grcmanager'),
                    'url'   => TabLink::forItem(AiSystem::class, $id, self::IMPACT_TAB),
                ]
                : self::dpiaScreen($system),
            Rules::SCREEN_DPIA      => self::dpiaScreen($system),
            default                 => self::linkedScreen(
                new Supplier(),
                (int) ($system->fields['suppliers_id'] ?? 0),
                __('Supplier of this system (contracts and documents)', 'grcmanager'),
                Supplier::class . '$main',
                Supplier::canView() ? Supplier::getSearchURL() : ''
            ),
        };
    }

    /** @return array{label: string, url: string} */
    private static function dpiaScreen(AiSystem $system): array
    {
        return self::linkedScreen(
            new ProcessingActivity(),
            (int) ($system->fields['plugin_grcmanager_processingactivities_id'] ?? 0),
            __('DPIA of the linked processing activity', 'grcmanager'),
            Dpia::class . '$1',
            ProcessingActivity::canView() ? ProcessingActivity::getSearchURL() : ''
        );
    }

    /**
     * Fiche liée au système si la personne peut la lire, sinon le registre.
     *
     * @return array{label: string, url: string}
     */
    private static function linkedScreen(
        CommonDBTM $item,
        int $itemId,
        string $label,
        string $tab,
        string $registerUrl
    ): array {
        if ($itemId > 0 && $registerUrl !== '' && $item->can($itemId, READ)) {
            return [
                'label' => $label,
                'url'   => $item::getFormURLWithID($itemId) . '&forcetab=' . rawurlencode($tab),
            ];
        }

        return ['label' => $item::getTypeName(Session::getPluralNumber()), 'url' => $registerUrl];
    }

    // ------------------------------------------------------------------ Enregistrement.

    /**
     * Enregistre l'onglet. Droit de modifier la fiche et isConcerned() contrôlés par l'appelant. Une obligation
     * refusée (état inconnu, décision sans justification, responsable ou document inconnu) garde sa valeur
     * précédente ; les autres sont enregistrées. Un champ absent du formulaire n'est pas modifié.
     *
     * @param array<string, mixed> $post
     * @return list<string> messages de refus
     */
    public static function save(AiSystem $system, array $post): array
    {
        $id = (int) $system->getID();
        $record = self::recordsFor([$id])[$id];
        // Les deux enregistrements sont toujours faits : pas de « || » entre les appels.
        $saved = [self::saveProfile($id, $record['profile'], $post), self::saveOverseers($id, $post)];
        $changes = in_array(true, $saved, true) ? [__('AI Act information changed', 'grcmanager')] : [];
        $refused = [];
        $posted = is_array($post['obligations'] ?? null) ? $post['obligations'] : [];
        $documents = self::documentsFor([$id])[$id];
        foreach (Rules::codes(AiSystemRules::ROLES) as $code) {
            if (!is_array($posted[$code] ?? null)) {
                continue;
            }
            $before = $record['rows'][$code] ?? [];
            $fields = self::obligationFields($posted[$code]);
            $error = self::obligationError($fields, $before, $documents);
            $title = self::describe($code)['title'];
            if ($error !== null) {
                $refused[] = sprintf(__('%1$s: %2$s'), $title, $error);
            } elseif (self::store($id, $code, $fields, $before)) {
                $changes[] = sprintf(__('%1$s: %2$s'), $title, self::statusBadges()[$fields['status']]['label']);
            }
        }
        foreach ($changes as $change) {
            Log::history($id, AiSystem::class, [0, '', $change], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        }
        if ($changes !== []) {
            AuditLog::record('update', AiSystem::class, $id);
        }

        return $refused;
    }

    /**
     * @param array<string, mixed> $posted
     * @return array{status: mixed, users_id: int, date_due: ?string, documents_id: int, justification: string}
     */
    private static function obligationFields(array $posted): array
    {
        return [
            'status'        => $posted['status'] ?? '',
            'users_id'      => self::id($posted['users_id'] ?? 0),
            'date_due'      => AiSystemRules::sanitizeDate($posted['date_due'] ?? null),
            'documents_id'  => self::id($posted['documents_id'] ?? 0),
            'justification' => self::text($posted['justification'] ?? '', 5000),
        ];
    }

    /**
     * @param array{status: mixed, users_id: int, date_due: ?string, documents_id: int, justification: string} $fields
     * @param array<string, mixed> $before
     * @param array<int, string> $documents
     */
    private static function obligationError(array $fields, array $before, array $documents): ?string
    {
        $error = Rules::check($fields['status'], $fields['justification']);
        $isNewUser = $fields['users_id'] !== (int) ($before['users_id'] ?? 0);

        return match (true) {
            $error === Rules::ERROR_JUSTIFICATION
                => __('give your reasons before marking it done or not applicable.', 'grcmanager'),
            $error !== null
                => __('unknown status.', 'grcmanager'),
            $fields['documents_id'] > 0 && !isset($documents[$fields['documents_id']])
                => __('choose a document attached to the AI system.', 'grcmanager'),
            $isNewUser && $fields['users_id'] > 0 && !(new User())->getFromDB($fields['users_id'])
                => __('this person cannot be found.', 'grcmanager'),
            default
                => null,
        };
    }

    /**
     * Écrit une obligation si elle a changé.
     *
     * @param array{status: mixed, users_id: int, date_due: ?string, documents_id: int, justification: string} $fields
     * @param array<string, mixed> $before ligne enregistrée, vide si elle n'existe pas
     */
    private static function store(int $systemId, string $code, array $fields, array $before): bool
    {
        global $DB;

        $current = [
            'status'        => Rules::sanitizeStatus($before['status'] ?? ''),
            'users_id'      => (int) ($before['users_id'] ?? 0),
            'date_due'      => $before['date_due'] ?? null,
            'documents_id'  => (int) ($before['documents_id'] ?? 0),
            'justification' => (string) ($before['justification'] ?? ''),
        ];
        if ($fields === $current) {
            return false;
        }

        return (bool) $DB->updateOrInsert(Tables::OBLIGATIONS, $fields + [
            'users_id_editor' => (int) Session::getLoginUserID(),
            'date_mod'        => date('Y-m-d H:i:s'),
        ], [self::SYSTEM => $systemId, 'code' => $code]);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $post
     */
    private static function saveProfile(int $systemId, array $before, array $post): bool
    {
        global $DB;

        $clean = [
            'also_provider'         => static fn (mixed $v): int => empty($v) ? 0 : 1,
            'also_deployer'         => static fn (mixed $v): int => empty($v) ? 0 : 1,
            'annex'                 => Rules::sanitizeAnnex(...),
            'eu_database_reference' => static fn (mixed $v): string => self::text($v, 255),
            'declaration_date'      => AiSystemRules::sanitizeDate(...),
            'log_months'            => Rules::sanitizeLogMonths(...),
            'log_location'          => static fn (mixed $v): string => self::text($v, 255),
        ];
        $fields = [];
        foreach ($clean as $field => $sanitize) {
            if (!array_key_exists($field, $post)) {
                continue;
            }
            $value = $sanitize($post[$field]);
            if ((string) $value !== (string) ($before[$field] ?? '') && !(empty($value) && empty($before[$field]))) {
                $fields[$field] = $value;
            }
        }
        if ($fields === []) {
            return false;
        }

        return (bool) $DB->updateOrInsert(
            Tables::PROFILES,
            $fields + ['date_mod' => date('Y-m-d H:i:s')],
            [self::SYSTEM => $systemId]
        );
    }

    /**
     * Personnes désignées : la liste n'est lue que si le formulaire la montrait (une liste vide n'envoie rien).
     *
     * @param array<string, mixed> $post
     */
    private static function saveOverseers(int $systemId, array $post): bool
    {
        global $DB;

        if (empty($post['overseers_shown'])) {
            return false;
        }
        $current = array_keys(self::overseers($systemId));
        $wanted = array_unique(array_filter(array_map(self::id(...), (array) ($post['overseers'] ?? []))));
        $added = array_filter(
            array_diff($wanted, $current),
            static fn (int $userId): bool => (new User())->getFromDB($userId)
        );
        $removed = array_values(array_diff($current, $wanted));
        if ($removed !== []) {
            $DB->delete(Tables::OVERSEERS, [self::SYSTEM => $systemId, 'users_id' => $removed]);
        }
        foreach ($added as $userId) {
            $DB->insert(Tables::OVERSEERS, [self::SYSTEM => $systemId, 'users_id' => $userId]);
        }

        return $removed !== [] || $added !== [];
    }

    private static function id(mixed $value): int
    {
        return is_scalar($value) ? max(0, (int) $value) : 0;
    }

    private static function text(mixed $value, int $length): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $length) : '';
    }

    /** Système d'IA supprimé définitivement. */
    public static function forgetSystem(int $systemId): void
    {
        global $DB;

        foreach (Tables::TABLES as $table) {
            $DB->delete($table, [self::SYSTEM => $systemId]);
        }
    }

    // ------------------------------------------------------------------ Autres écrans.

    /**
     * Obligations ouvertes confiées à une personne, pour « Mon espace GRC ».
     *
     * @return list<array{id: int, name: string, due: ?string, url: string, detail: string}>
     */
    public static function assignedTo(int $usersId, string $today): array
    {
        $list = [];
        foreach (self::followUp($today) as $entry) {
            foreach (array_intersect_key($entry['rows'], array_flip($entry['codes'])) as $code => $row) {
                if ((int) $row['users_id'] !== $usersId || !Rules::isOpen(Rules::sanitizeStatus($row['status']))) {
                    continue;
                }
                $list[] = [
                    'id'     => (int) $row['id'],
                    'name'   => (string) $entry['system']['name'],
                    'due'    => $row['date_due'] ?? null,
                    'url'    => self::tabURL((int) $entry['system']['id']),
                    'detail' => self::describe($code)['title'],
                ];
            }
        }

        return $list;
    }

    /**
     * Écart d'un système pour les contrôles de cohérence : nombre d'obligations ouvertes, null s'il n'en a pas.
     *
     * @param array{open: int, overdue: int} $summary
     */
    public static function openDetail(array $summary): ?string
    {
        return $summary['open'] === 0 ? null : sprintf(
            __('AI Act obligations open: %1$d, of which overdue: %2$d', 'grcmanager'),
            $summary['open'],
            $summary['overdue']
        );
    }

    /**
     * Obligations de chaque système à haut risque, au format des mesures de l'évaluation du référentiel AI Act
     * (FrameworkAssessmentRules::assessMeasures()). Prouvée : un document du système est choisi comme preuve.
     *
     * @return list<array<string, mixed>>
     */
    public static function measures(string $today): array
    {
        $badges = self::statusBadges();
        $measures = [];
        $entries = self::followUp($today);
        $documents = self::documentsFor(array_map(static fn (array $e): int => (int) $e['system']['id'], $entries));
        foreach ($entries as $entry) {
            $id = (int) $entry['system']['id'];
            foreach ($entry['codes'] as $code) {
                $row = $entry['rows'][$code] ?? [];
                $status = Rules::sanitizeStatus($row['status'] ?? '');
                $measures[] = [
                    'code'                  => implode(', ', Rules::OBLIGATIONS[$code]['refs']),
                    'id'                    => $id,
                    'title'                 => $entry['system']['name'] . ' - ' . self::describe($code)['title'],
                    'url'                   => self::tabURL($id),
                    'controls'              => [],
                    'status_label'          => $badges[$status]['label'],
                    'applicable'            => $status !== Rules::STATUS_NOT_APPLICABLE,
                    'implementation_status' => match ($status) {
                        Rules::STATUS_DONE        => 'implemented',
                        Rules::STATUS_IN_PROGRESS => 'in_progress',
                        default                   => 'not_started',
                    },
                    'evidence'              => isset($documents[$id][(int) ($row['documents_id'] ?? 0)])
                        ? FrameworkAssessmentRules::EVIDENCE_PROVEN : FrameworkAssessmentRules::EVIDENCE_NONE,
                ];
            }
        }

        return $measures;
    }

    /**
     * Preuve de la mesure A.5.31 (null : autre mesure, sans droit ou aucun système à haut risque).
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL) {
            return null;
        }
        $rows = array_map(static fn (array $entry): array => [
            'name' => (string) $entry['system']['name'],
            'url'  => self::tabURL((int) $entry['system']['id']),
        ] + $entry['summary'], self::followUp(date('Y-m-d')));

        return $rows === [] ? null : ['rows' => $rows, 'date' => (string) Html::convDate(date('Y-m-d'))];
    }
}
