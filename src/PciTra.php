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

use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\PciTraBase;
use GlpiPlugin\Grcmanager\Install\PciTraTables;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Pci\PciTraCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Pci\PciTraRules as Rules;
use GlpiPlugin\Grcmanager\Traits\FrameworkGatedRegisterTrait;
use Html;
use Log;
use Session;
use User;

/**
 * Issue #1903 : analyses de risque ciblées de PCI DSS v4.0.1 : pourquoi telle fréquence ou telle méthode
 * (exigence 12.3.1), et analyse de chaque exigence satisfaite par l'approche personnalisée (12.3.2).
 * Sous-page de la rubrique « Réglementations » ; existe tant que le référentiel PCI DSS est activé.
 *
 * Droit de la rubrique, dans les entités de la session. Le risque lié n'est nommé qu'aux personnes qui
 * peuvent le lire. L'approbation est donnée par l'approbateur désigné, et par lui seul ; elle porte sur
 * le contenu de la fiche : une modification ultérieure est signalée, rien n'est effacé.
 */
class PciTra extends PciTraBase
{
    use FrameworkGatedRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    private const RISK_FK = 'plugin_grcmanager_risks_id';

    private const TEXT_FIELDS = [
        'assets', 'threats', 'likelihood_factors', 'impact_factors', 'justification', 'customized_control',
    ];

    /** Champs écrits par approve() seulement, jamais repris d'une saisie. */
    private const APPROVAL_FIELDS = ['users_id_approval', 'date_approval', 'approval_hash'];

    /** Vrai pendant l'enregistrement d'une approbation : jamais lu dans la saisie. */
    private bool $recordingApproval = false;

    public static function getTable($classname = null)
    {
        return PciTraTables::ANALYSES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Targeted risk analysis (PCI DSS)', 'Targeted risk analyses (PCI DSS)', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-credit-card';
    }

    /** Le registre suit l'activation du référentiel PCI DSS. */
    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::PCI_DSS);
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            Rules::TYPE_FREQUENCY  => __('Frequency or method to justify (12.3.1)', 'grcmanager'),
            Rules::TYPE_CUSTOMIZED => __('Customized approach (12.3.2)', 'grcmanager'),
            Rules::TYPE_NOT_NEEDED => __('No analysis needed for this requirement', 'grcmanager'),
        ];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function stateBadge(string $state): array
    {
        [$label, $color, $icon] = match ($state) {
            Rules::STATE_CURRENT    => [__('Up to date', 'grcmanager'), 'success', 'ti-circle-check'],
            Rules::STATE_TO_APPROVE => [__('Waiting for approval', 'grcmanager'), 'info', 'ti-signature'],
            Rules::STATE_MODIFIED   => [__('Changed since its approval', 'grcmanager'), 'warning', 'ti-pencil'],
            Rules::STATE_OVERDUE    => [__('Review overdue', 'grcmanager'), 'danger', 'ti-calendar-x'],
            Rules::STATE_INCOMPLETE => [__('Incomplete', 'grcmanager'), 'warning', 'ti-progress'],
            default                 => [__('No analysis', 'grcmanager'), 'danger', 'ti-circle-x'],
        };

        return [
            'key'   => $state,
            'label' => $label,
            'class' => "bg-$color-subtle text-$color-emphasis",
            'icon'  => $icon,
        ];
    }

    /**
     * @param array<string, mixed> $tra
     * @return list<string> éléments attendus et absents
     */
    private static function missingLabels(array $tra): array
    {
        $labels = [
            'assets'             => __('Assets or processes protected', 'grcmanager'),
            'threats'            => __('Threats', 'grcmanager'),
            'factors'            => __('Likelihood or impact factors', 'grcmanager'),
            'decision'           => __('Frequency or method chosen', 'grcmanager'),
            'justification'      => __('Justification', 'grcmanager'),
            'customized_control' => __('Customized control and its tests', 'grcmanager'),
            'approver'           => __('Approver', 'grcmanager'),
        ];

        return array_map(static fn (string $key): string => $labels[$key], Rules::missing($tra));
    }

    /** Sujet d'une exigence de la liste, dans la langue de la personne ; vide pour une autre exigence. */
    private static function topic(string $code): string
    {
        return CatalogLanguage::pick(Catalog::REQUIREMENTS[$code] ?? []);
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);

        return $input === false ? false : $this->checkInput($input + ['name' => '', 'requirement' => ''], true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkInput(EntityPerimeter::guardUpdate($input), false);
    }

    /**
     * Contrôle des champs envoyés. Refus avec un message, sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if (!$this->recordingApproval) {
            $input = array_diff_key($input, array_flip(self::APPROVAL_FIELDS));
        }
        $input = $this->checkType($input, $isAdd);
        $type = (string) ($input['tra_type'] ?? $this->fields['tra_type']);
        if (array_key_exists('requirement', $input)) {
            $input['requirement'] = trim((string) $input['requirement']);
            if (!Rules::isRequirement($type, $input['requirement'])) {
                return self::refuse(Rules::isCustomized($type)
                    ? __('Give the number of the PCI DSS requirement (1 to 12), for example 8.3.6.', 'grcmanager')
                    : __('Choose the PCI DSS requirement in the list.', 'grcmanager'));
            }
        }
        foreach (['name', 'decision'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if (($input['name'] ?? null) === '') {
            return self::refuse(__('Give the analysis a name.', 'grcmanager'));
        }
        foreach (self::TEXT_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = trim((string) $input[$field]);
            }
        }
        $input = $this->checkDates($input, $isAdd);

        return $input === false ? false : $this->checkLinks($input);
    }

    /**
     * Une fiche d'approche personnalisée le reste, et les autres ne le deviennent pas : leurs champs et
     * leurs exigences diffèrent.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkType(array $input, bool $isAdd): array
    {
        if ($isAdd) {
            $input['tra_type'] = Rules::sanitizeType($input['tra_type'] ?? '');
        } elseif (array_key_exists('tra_type', $input)) {
            $type = Rules::sanitizeType($input['tra_type']);
            if (Rules::isCustomized($type) === Rules::isCustomized($this->fields['tra_type'])) {
                $input['tra_type'] = $type;
            } else {
                unset($input['tra_type']);
            }
        }

        return $input;
    }

    /**
     * Date de l'analyse (aujourd'hui par défaut, jamais dans le futur) et revue dans les douze mois.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkDates(array $input, bool $isAdd): array|false
    {
        if (!$isAdd && !array_key_exists('analysis_date', $input) && !array_key_exists('next_review_date', $input)) {
            return $input;
        }
        $today = date('Y-m-d');
        $storedAnalysis = $isAdd ? null : Rules::sanitizeDate($this->fields['analysis_date']);
        $storedReview = $isAdd ? null : Rules::sanitizeDate($this->fields['next_review_date']);
        $analysis = Rules::sanitizeDate($input['analysis_date'] ?? null) ?? $storedAnalysis ?? $today;
        if ($analysis > $today) {
            return self::refuse(__('The date of the analysis cannot be in the future.', 'grcmanager'));
        }
        $requested = array_key_exists('next_review_date', $input)
            ? Rules::sanitizeDate($input['next_review_date'])
            : $storedReview;
        $review = Rules::reviewDate($analysis, $requested, $storedAnalysis, $storedReview);
        if ($review === null) {
            return self::refuse(sprintf(
                __('The next review must take place within twelve months of the analysis, by %s.', 'grcmanager'),
                (string) Html::convDate(Rules::reviewLimit($analysis))
            ));
        }

        return ['analysis_date' => $analysis, 'next_review_date' => $review] + $input;
    }

    /**
     * Personnes et risque liés, contrôlés quand ils changent : une personne qui ne voit pas le risque
     * déjà lié peut modifier le reste de la fiche.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkLinks(array $input): array|false
    {
        $links = [
            'users_id_owner'    => User::class,
            'users_id_approver' => User::class,
            self::RISK_FK       => Risk::class,
        ];
        foreach ($links as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $current = $this->isNewItem() ? 0 : (int) ($this->fields[$field] ?? 0);
            if (self::keepsLink($itemtype, $input[$field], $current)) {
                $input[$field] = $current;
            } elseif ($input[$field] > 0 && !self::canSeeLinkedItem($itemtype, $input[$field])) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    // ------------------------------------------------------------------ Approbation.

    /** La personne connectée peut-elle approuver la fiche telle qu'elle est ? */
    public function canApprove(): bool
    {
        $me = (int) Session::getLoginUserID();

        return $me > 0 && !$this->isNewItem()
            && (int) $this->fields['users_id_approver'] === $me
            && self::canView() && $this->canViewItem()
            && Rules::awaitsApproval($this->fields);
    }

    /**
     * Enregistre l'approbation du contenu lu ($hash : empreinte affichée avec la fiche). Refusée si la
     * fiche a changé entre-temps.
     */
    public function approve(string $hash): bool
    {
        $current = Rules::contentHash($this->fields);
        if (!$this->canApprove() || !hash_equals($current, $hash)) {
            return false;
        }
        $this->recordingApproval = true;
        try {
            return (bool) $this->update([
                'id'                => $this->getID(),
                'users_id_approval' => (int) Session::getLoginUserID(),
                'date_approval'     => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
                'approval_hash'     => $current,
            ]);
        } finally {
            $this->recordingApproval = false;
        }
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->preset($options);
        }
        $customized = Rules::isCustomized($this->fields['tra_type']);
        $code = (string) $this->fields['requirement'];
        $requirements = [];
        foreach (Catalog::codes() as $listed) {
            $requirements[$listed] = $listed . ' - ' . self::topic($listed);
        }
        $riskId = (int) ($this->fields[self::RISK_FK] ?? 0);
        $canRisks = (bool) Risk::canView();

        TemplateRenderer::getInstance()->display('@grcmanager/pci_tra_form.html.twig', [
            'item'         => $this,
            'params'       => $options,
            'customized'   => $customized,
            'types'        => array_diff_key(self::typeLabels(), [Rules::TYPE_CUSTOMIZED => '']),
            'requirements' => $requirements,
            'exemption'    => $customized ? '' : CatalogLanguage::pick(Catalog::REQUIREMENTS[$code] ?? [], 'when_'),
            'show_risks'   => $canRisks,
            'risks'        => $canRisks ? self::choices(Risk::getTable(), 'title', $riskId) : [],
            'risk'         => self::riskView($riskId),
            'summary'      => $this->isNewItem() ? null : self::view($this->fields, date('Y-m-d')),
            'pdf_url'      => $this->isNewItem() ? '' : self::pdfUrl((int) $this->getID()),
        ]);
        if ($this->canApprove()) {
            TemplateRenderer::getInstance()->display('@grcmanager/pci_tra_approval.html.twig', [
                'item_id'      => (int) $this->getID(),
                'content_hash' => Rules::contentHash($this->fields),
                'action'       => self::getFormURL(),
            ]);
        }

        return true;
    }

    /**
     * Valeurs d'une nouvelle fiche, depuis les boutons du registre : sorte et exigence, si elles sont
     * recevables.
     *
     * @param array<string, mixed> $options
     */
    private function preset(array $options): void
    {
        $type = (string) ($options['tra_type'] ?? '') !== '' ? $options['tra_type'] : $this->fields['tra_type'];
        $type = Rules::sanitizeType($type);
        $code = (string) $this->fields['requirement'];
        $isListed = !Rules::isCustomized($type) && Rules::isRequirement($type, $code);
        $this->fields['tra_type'] = $type;
        if (!$isListed && !Rules::isCustomized($type)) {
            $this->fields['requirement'] = '';
        }
        // Une saisie refusée est rendue par GLPI : seuls les champs restés vides sont proposés.
        $proposed = [
            'name'             => $isListed ? mb_substr($code . ' - ' . self::topic($code), 0, 255) : '',
            'analysis_date'    => date('Y-m-d'),
            'next_review_date' => Rules::reviewLimit(date('Y-m-d')),
            'users_id_owner'   => (int) Session::getLoginUserID(),
        ];
        foreach ($proposed as $field => $value) {
            if (empty($this->fields[$field])) {
                $this->fields[$field] = $value;
            }
        }
    }

    /**
     * Risque lié : son titre et son adresse, seulement si la personne peut le lire.
     *
     * @return array{name: string, url: string}|null null sans risque lié
     */
    private static function riskView(int $riskId): ?array
    {
        if ($riskId <= 0) {
            return null;
        }
        if (FormPreset::readableId(Risk::class, $riskId) === 0) {
            return ['name' => __('Not visible', 'grcmanager'), 'url' => ''];
        }
        $risk = new Risk();
        $risk->getFromDB($riskId);

        return ['name' => (string) $risk->fields['title'], 'url' => Risk::getFormURLWithID($riskId)];
    }

    /**
     * Données d'affichage d'une analyse (registre, fiche, PDF).
     *
     * @param array<string, mixed> $tra
     * @return array<string, mixed>
     */
    private static function view(array $tra, string $today): array
    {
        $approval = (int) $tra['users_id_approval'];
        $approver = (int) $tra['users_id_approver'];
        $owner = (int) $tra['users_id_owner'];

        return [
            'name'           => (string) $tra['name'],
            'requirement'    => (string) $tra['requirement'],
            'url'            => self::getFormURLWithID((int) $tra['id']),
            'type'           => self::typeLabels()[Rules::sanitizeType($tra['tra_type'])],
            'decision'       => (string) $tra['decision'],
            'state'          => self::stateBadge(Rules::state($tra, $today)),
            'missing'        => self::missingLabels($tra),
            'owner'          => $owner > 0 ? getUserName($owner) : '',
            'analysis_date'  => (string) Html::convDate((string) $tra['analysis_date']),
            'next_review'    => (string) Html::convDate((string) $tra['next_review_date']),
            'needs_approval' => Rules::needsApproval($tra),
            'approver'       => $approver > 0 ? getUserName($approver) : '',
            'approved_by'    => $approval > 0 ? getUserName($approval) : '',
            'approved_on'    => (string) Html::convDateTime((string) ($tra['date_approval'] ?? '')),
        ];
    }

    // ------------------------------------------------------------------ Recherche.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $own = static fn (int $id, string $field, string $name, string $datatype, array $more = []): array => [
            'id' => $id, 'table' => $table, 'field' => $field, 'name' => $name, 'datatype' => $datatype,
            'massiveaction' => false,
        ] + $more;
        $person = static fn (int $id, string $linkfield, string $name): array => [
            'id' => $id, 'table' => User::getTable(), 'field' => 'name', 'linkfield' => $linkfield, 'name' => $name,
            'datatype' => 'dropdown', 'right' => 'all', 'massiveaction' => false,
        ];

        return array_merge([
            ['id' => 'common', 'name' => self::getTypeName(1)],
            $own(1, 'name', __('Name'), 'itemlink'),
            $own(2, 'id', __('ID'), 'number'),
            $own(3, 'requirement', __('PCI DSS requirement', 'grcmanager'), 'string'),
            $own(4, 'tra_type', __('Type of analysis', 'grcmanager'), 'specific', [
                'searchtype' => ['equals', 'notequals'],
            ]),
            $own(5, 'decision', __('Frequency or method chosen', 'grcmanager'), 'string'),
            $person(6, 'users_id_owner', __('Owner', 'grcmanager')),
            $own(7, 'analysis_date', __('Date of the analysis or of its last review', 'grcmanager'), 'date'),
            $own(8, 'next_review_date', __('Next review', 'grcmanager'), 'date'),
            $person(9, 'users_id_approver', __('Approver', 'grcmanager')),
            $own(10, 'date_approval', __('Approved on', 'grcmanager'), 'datetime'),
            // Titre du risque affiché seulement à qui peut le lire : jamais de jointure ni de recherche.
            $own(11, self::RISK_FK, Risk::getTypeName(1), 'specific', ['nosearch' => true, 'nosort' => true]),
            $own(12, 'date_mod', __('Last update'), 'datetime'),
        ], EntityPerimeter::searchOptions($table));
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return match ($field) {
            'tra_type'    => htmlescape(self::typeLabels()[Rules::sanitizeType($value)]),
            self::RISK_FK => htmlescape(self::riskView((int) $value)['name'] ?? ''),
            default       => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field !== 'tra_type') {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }

        return Dropdown::showFromArray($name, self::typeLabels(), [
            'display' => false,
            'value'   => is_array($values) ? ($values[$field] ?? '') : $values,
        ] + $options);
    }

    // ------------------------------------------------------------------ Registre et couverture.

    /**
     * Analyses des entités de la session (vide sans le droit de lire le registre).
     *
     * @return list<array<string, mixed>>
     */
    public static function analyses(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => EntityPerimeter::criteria(self::getTable()),
            'ORDER' => ['requirement', 'name'],
        ]), false));
    }

    /**
     * Encadré du registre : les exigences de la liste avec leur état et leurs analyses, puis celles de
     * l'approche personnalisée.
     */
    public static function showOverview(): void
    {
        $today = date('Y-m-d');
        $analyses = self::analyses();
        $coverage = Rules::coverage($analyses, $today);
        $listed = [];
        $customized = [];
        foreach ($analyses as $tra) {
            if (Rules::isCustomized($tra['tra_type'])) {
                $customized[] = self::view($tra, $today);
            } else {
                $listed[(string) $tra['requirement']][] = self::view($tra, $today);
            }
        }
        $rows = [];
        foreach ($coverage['states'] as $code => $state) {
            $rows[] = [
                'code'       => $code,
                'topic'      => self::topic((string) $code),
                'exemption'  => CatalogLanguage::pick(Catalog::REQUIREMENTS[$code], 'when_'),
                'state'      => self::stateBadge($state),
                'analyses'   => $listed[$code] ?? [],
                'add_url'    => self::addUrl(Rules::TYPE_FREQUENCY, (string) $code),
                'exempt_url' => self::addUrl(Rules::TYPE_NOT_NEEDED, (string) $code),
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/pci_tra_overview.html.twig', [
            'coverage'       => $coverage,
            'rows'           => $rows,
            'customized'     => $customized,
            'can_create'     => self::canCreate(),
            'customized_url' => self::addUrl(Rules::TYPE_CUSTOMIZED),
            'pdf_url'        => $analyses === [] ? '' : self::pdfUrl(),
            'source_url'     => Catalog::SOURCE_URL,
            'guidance_url'   => Catalog::GUIDANCE_URL,
        ]);
    }

    private static function addUrl(string $type, string $requirement = ''): string
    {
        return self::getFormURL() . '?' . http_build_query(array_filter([
            'tra_type'    => $type,
            'requirement' => $requirement,
        ]));
    }

    /**
     * Encadré de la page Référentiels, sous la carte PCI DSS.
     *
     * @return array{covered: int, total: int, rate: int, url: string}
     */
    public static function referentialCard(): array
    {
        $coverage = Rules::coverage(self::analyses(), date('Y-m-d'));

        return ['url' => self::getSearchURL()] + $coverage;
    }

    /**
     * Contrôle de cohérence (ConsistencyCheck) : exigences sans analyse, analyses incomplètes, à revoir
     * ou à approuver. Null sans le droit de lire le registre.
     *
     * @return array{total: int, gaps: list<array<string, mixed>>}|null
     */
    public static function consistencyGaps(string $today): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $analyses = self::analyses();
        $gaps = [];
        $total = count($analyses);
        foreach (Rules::coverage($analyses, $today)['states'] as $code => $state) {
            if ($state === Rules::STATE_MISSING) {
                $total++;
                $gaps[] = [
                    'itemtype'   => '',
                    'type_label' => self::getTypeName(1),
                    'id'         => 0,
                    'name'       => $code . ' - ' . self::topic((string) $code),
                    'url'        => self::getSearchURL(),
                    'detail'     => self::stateBadge($state)['label'],
                ];
            }
        }
        foreach ($analyses as $tra) {
            $state = Rules::state($tra, $today);
            if ($state !== Rules::STATE_CURRENT) {
                $gaps[] = [
                    'itemtype'   => self::class,
                    'type_label' => self::getTypeName(1),
                    'id'         => (int) $tra['id'],
                    'name'       => (string) $tra['name'],
                    'url'        => self::getFormURLWithID((int) $tra['id']),
                    'detail'     => self::stateBadge($state)['label'],
                ];
            }
        }

        return ['total' => $total, 'gaps' => $gaps];
    }

    // ------------------------------------------------------------------ PDF pour l'évaluateur.

    /** Adresse du PDF d'une analyse, ou de toutes celles que la personne voit. */
    public static function pdfUrl(int $id = 0): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/pcitra.pdf.php' . ($id > 0 ? '?id=' . $id : '');
    }

    /**
     * HTML du PDF, calculé à la demande avec les droits de la personne ; rien n'est conservé.
     *
     * @param list<array<string, mixed>> $analyses
     */
    public static function renderPdf(array $analyses): string
    {
        $today = date('Y-m-d');
        $list = [];
        foreach ($analyses as $tra) {
            $list[] = self::view($tra, $today) + [
                'topic'     => self::topic((string) $tra['requirement']),
                'entity'    => EntityPerimeter::isMultiEntity()
                    ? (string) Dropdown::getDropdownName('glpi_entities', (int) $tra['entities_id']) : '',
                'texts'     => self::pdfTexts($tra),
                'risk'      => self::riskView((int) $tra[self::RISK_FK])['name'] ?? '',
                'documents' => self::documentNames((int) $tra['id']),
            ];
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/pci_tra_report.html.twig', [
            'report_title'       => self::getTypeName(Session::getPluralNumber()),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'generated_by'       => getUserName((int) Session::getLoginUserID()),
            'analyses'           => $list,
        ]);
    }

    /**
     * Textes remplis d'une analyse, par libellé.
     *
     * @param array<string, mixed> $tra
     * @return array<string, string>
     */
    private static function pdfTexts(array $tra): array
    {
        return array_filter([
            __('Assets or processes protected', 'grcmanager')    => (string) $tra['assets'],
            __('Threats', 'grcmanager')                          => (string) $tra['threats'],
            __('What makes the threat more or less likely', 'grcmanager') => (string) $tra['likelihood_factors'],
            __('What makes the impact higher or lower', 'grcmanager')     => (string) $tra['impact_factors'],
            __('Customized control and its tests', 'grcmanager') => (string) $tra['customized_control'],
            __('Frequency or method chosen', 'grcmanager')       => (string) $tra['decision'],
            __('Justification', 'grcmanager')                    => (string) $tra['justification'],
        ], static fn (string $text): bool => $text !== '');
    }

    /**
     * Documents joints que la personne peut lire.
     *
     * @return list<string>
     */
    private static function documentNames(int $id): array
    {
        $names = [];
        foreach ((new Document_Item())->find(['itemtype' => self::class, 'items_id' => $id]) as $link) {
            $document = new Document();
            if ($document->can((int) $link['documents_id'], READ)) {
                $names[] = (string) $document->fields['name'];
            }
        }
        sort($names);

        return $names;
    }
}
