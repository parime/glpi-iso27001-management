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
use CommonGLPI;
use CronTask;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RiskBase;
use Html;
use GlpiPlugin\Grcmanager\Services\Classification\ClassificationLevels;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Risk\LinkableItemtypes;
use GlpiPlugin\Grcmanager\Services\Risk\ReviewReminderService;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskItemLinkNormalizer;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\RiskTaxonomyRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentEffectivenessRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use GlpiPlugin\Grcmanager\Traits\RiskAssessmentTrait;
use Log;
use Session;
use Supplier;
use User;

/**
 * Generic organizational risk register (ISO 27001 clause 6.1.2/8.2), see issue #89 on the sibling
 * repository glpi-vulnerability-manager for the full scope this plugin covers. Deliberately
 * broader than that sibling plugin's own CVE-specific risk model: a row here can describe a
 * people, process, physical, third-party or technical risk, not just a scored vulnerability.
 *
 * The probability x impact scoring, treatment/status enums and their badge rendering are shared
 * with the Sprint 5 supplier/third-party risk register (SupplierRisk) via
 * RiskAssessmentTrait, see its own docblock: one implementation, never two that could drift apart.
 *
 * Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3) adds a genuine, trackable
 * treatment plan for a `mitigate`/`transfer` decision (see TreatmentPlanRules,
 * RiskTreatmentAction, showTreatmentPlan() below) - `treatment` and `justification`
 * alone only ever recorded the DECISION, never whether it was actually carried out.
 */
class Risk extends RiskBase
{
    use RiskAssessmentTrait {
        getCategories as private traitCategories;
    }

    /** Issue #1906 : objet créé depuis un signalement, jamais envoyé au canal d'équipe à sa création. */
    public bool $channelRestricted = false;

    // Issue #1481 : droit de la rubrique « Risques » (repris du droit des registres sensibles).
    public const RIGHTNAME = SectionRights::RISK;

    /**
     * Issue #1198 : option de recherche « Nombre d'actions de traitement » (0 : aucun plan), ouverte
     * par le chiffre « Risques à atténuer/transférer sans plan de traitement » du tableau de bord.
     */
    public const TREATMENT_ACTIONS_SEARCH_OPTION = 29;

    /** Issue #1198 : options de recherche citées par les liens des chiffres (identifiant, création). */
    public const ID_SEARCH_OPTION = 10;
    public const CREATION_SEARCH_OPTION = 121;

    /**
     * Issue #1198 : liste des risques d'une liste d'identifiants calculée en PHP (chiffre dont la
     * règle ne s'exprime pas en critères de recherche), sous les droits et les entités de la liste.
     *
     * @param list<int> $ids
     */
    public static function listUrlForIds(array $ids): string
    {
        return self::getSearchURL() . '?' . \GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria::query(
            \GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria::ids(self::ID_SEARCH_OPTION, $ids)
        );
    }

    /**
     * GLPI notification event name (see inc/notificationtargetrisk.class.php and
     * src/Services/Risk/ReviewReminderService.php), shared here as a single source of truth so
     * the event string never drifts between the NotificationTarget, the reminder service, and the
     * Cron entry point below.
     */
    public const REVIEW_DUE_EVENT = 'review_due';

    /** Issue #378 : champs du risque résiduel => champ du risque initial dont ils reprennent l'affichage. */
    private const RESIDUAL_FIELDS = [
        'residual_probability' => 'probability',
        'residual_impact'      => 'impact',
        'residual_level'       => 'risk_level',
    ];

    /**
     * Issue #25 (lien registre de risques <-> actifs GLPI/CMDB) : table de liaison polymorphe
     * (itemtype/items_id), voir src/Install/Installer.php pour le schéma et son commentaire, et
     * getLinkedAssets()/syncLinkedAssets()/getRisksLinkedToItem() ci-dessous. Gérée en accès direct
     * $DB par de simples méthodes statiques, même simplification assumée depuis le Sprint 3 pour
     * les autres liens de ce plugin (glpi_plugin_grcmanager_controls_risks, etc.), voir
     * TECH_DEBT.md : pas une vraie classe CommonDBRelation, un nombre d'actifs liés par risque
     * toujours faible en pratique.
     */
    private const ITEMS_LINK_TABLE = 'glpi_plugin_grcmanager_risks_items';

    /**
     * Issue #1095 : un risque général peut aussi être lié à un fournisseur GLPI, par la même table
     * de liaison que les actifs. Gardé hors de getLinkableItemtypes() (actifs de la CMDB), que
     * réutilisent les dérogations, la classification, l'analyse d'impact et l'onglet « Risques ».
     */
    public const SUPPLIER_ITEMTYPES = [Supplier::class];

    /**
     * Issue #1329 : les données métier sont aussi des actifs supports d'un risque (fichier clients
     * volé, données de paie altérées), par la même table de liaison. Gardées hors de
     * getLinkableItemtypes() (actifs de la CMDB) pour la même raison que les fournisseurs.
     */
    public const BUSINESS_DATA_ITEMTYPES = [BusinessData::class];

    /** Issue #1873 : objets cibles d'IT-Grundschutz (démarche 200-3), de la même façon. */
    public const GRUNDSCHUTZ_ITEMTYPES = [GrundschutzObject::class];

    /**
     * Issue #1871 : zones et conduits IEC 62443, par la même table de liaison et pour la même raison ;
     * proposés seulement quand le référentiel est activé (Iec62443Zone::canView()).
     */
    public const INDUSTRIAL_ITEMTYPES = [Iec62443Zone::class];

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_risks';
    }

    /**
     * Issue #1181 : familles du registre, les cinq d'origine puis celles ajoutées par l'organisation
     * dans la taxonomie (RiskCategory, clé « tx<id> »). Tous les écrans qui proposent ou affichent une
     * catégorie de risque (registre, indicateurs, audits, notifications) les reçoivent ainsi.
     *
     * @return array<string, string>
     */
    public static function getCategories(): array
    {
        return self::traitCategories() + RiskCategory::families();
    }

    /**
     * Issue #1181 : les cinq familles d'origine seules.
     *
     * @return array<string, string>
     */
    public static function builtinCategories(): array
    {
        return self::traitCategories();
    }

    /**
     * Issue #1181 : sous-catégorie, vélocité et tendance. La famille suit la sous-catégorie choisie
     * (côté serveur) ; une sous-catégorie qui n'appartient plus à la famille choisie est retirée.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function applyTaxonomy(array $input): array
    {
        if (array_key_exists('plugin_grcmanager_riskcategories_id', $input)) {
            $nodeId = (int) $input['plugin_grcmanager_riskcategories_id'];
            if ($nodeId > 0 && RiskCategory::isSubcategory($nodeId)) {
                $input['category'] = RiskCategory::familyOf($nodeId);
            } else {
                $input['plugin_grcmanager_riskcategories_id'] = 0;
            }
        } elseif (isset($input['category'])) {
            $current = (int) ($this->fields['plugin_grcmanager_riskcategories_id'] ?? 0);
            if ($current > 0 && RiskCategory::familyOf($current) !== (string) $input['category']) {
                $input['plugin_grcmanager_riskcategories_id'] = 0;
            }
        }
        if (array_key_exists('velocity', $input)) {
            $input['velocity'] = RiskTaxonomyRules::normalizeVelocity($input['velocity']);
        }
        if (array_key_exists('trend', $input)) {
            $input['trend'] = RiskTaxonomyRules::normalizeTrend($input['trend']);
        }
        unset($input['appetite_position']);
        // Issue #1183 : perte annuelle attendue calculée depuis les événements de perte, jamais saisie.
        unset($input['annual_loss_expectancy']);

        return $input;
    }

    /**
     * Le titre tient lieu de nom : sans cela, l'en-tête de la fiche et les listes déroulantes
     * affichaient « N/A » (même correctif que Policy::getNameField()).
     */
    public static function getNameField()
    {
        return 'title';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Risk', 'Risks', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-exclamation';
    }

    /**
     * Rubrique « Risques » du menu : risques fournisseurs, analyse d'impact, effet domino et
     * dérogations en sous-pages (Menu::sections()).
     */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }

    /**
     * The one validation this class adds on top of RiskAssessmentTrait's shared scoring (issue #31,
     * ISO 27001 clause 8.3/6.1.3) : a risk being closed while its decision is `mitigate`/`transfer`
     * (see TreatmentPlanRules::isTreatmentPlanRelevant()) must have at least one recorded treatment
     * action - mirrors Nonconformity's own "corrective action mandatory to
     * close/verify" pattern (CapaRequirementService::isCapaMandatory()), applied here to closing a
     * risk instead of closing a non-conformity. Delegates the actual probability x impact scoring
     * to the trait's own computeRiskLevel() so this override never duplicates that logic, same
     * pattern as SupplierRisk::validateSupplierAndComputeRiskLevel().
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        // Issue #536 : un risque appartient à une entité (par défaut l'entité active), sans ses
        // sous-entités sauf choix contraire.
        $input['entities_id']  = (int) ($input['entities_id'] ?? EntityPerimeter::activeEntity());
        $input['is_recursive'] = (int) (bool) ($input['is_recursive'] ?? 0);
        if (EntityPerimeter::hasSession() && !Session::haveAccessToEntity($input['entities_id'])) {
            Session::addMessageAfterRedirect(
                __('You cannot create a risk in this entity.', 'grcmanager'),
                false,
                ERROR
            );

            return false;
        }

        return $this->validateTreatmentPlanAndComputeRiskLevel($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Issue #536 : un risque ne part que vers une entité de la session (modification en masse).
        if (
            isset($input['entities_id'])
            && EntityPerimeter::hasSession()
            && !Session::haveAccessToEntity((int) $input['entities_id'])
        ) {
            unset($input['entities_id']);
        }

        return $this->validateTreatmentPlanAndComputeRiskLevel($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validateTreatmentPlanAndComputeRiskLevel(array $input)
    {
        // Issue #1182 : une revue enregistrée ne change que la date de la prochaine revue ; rien
        // d'autre n'est recalculé ni signé.
        if (self::isReviewDateOnly($input)) {
            $input['review_date'] = TreatmentEffectivenessRules::normalizeExpiry(
                $input['review_date'] ?? null,
                '0000-00-00'
            );

            return $input['review_date'] === null ? false : $input;
        }
        // Issue #1182 : risque cible, un niveau connu ou vide (non défini).
        if (array_key_exists('target_level', $input)) {
            $input['target_level'] = TreatmentEffectivenessRules::normalizeTarget($input['target_level']);
        }
        $status    = (string) ($input['status'] ?? ($this->fields['status'] ?? 'identified'));
        $treatment = (string) ($input['treatment'] ?? ($this->fields['treatment'] ?? ''));
        $riskId    = (int) ($this->fields['id'] ?? 0);

        if (
            $status === 'closed'
            && TreatmentPlanRules::isTreatmentPlanRelevant($treatment)
            && ($riskId <= 0 || RiskTreatmentAction::countForRisk($riskId) === 0)
        ) {
            Session::addMessageAfterRedirect(
                __(
                    'A treatment plan (at least one action) is required to close a risk being mitigated or '
                        . 'transferred.',
                    'grcmanager'
                ),
                false,
                ERROR
            );

            return false;
        }

        if (array_key_exists('external_ref', $input)) {
            $input['external_ref'] = mb_substr(trim((string) $input['external_ref']), 0, 100);
        }
        $input = $this->applyTaxonomy($input);
        // Issue #541 : estimation financière facultative ; pertes annuelles estimées recalculées.
        $input = RiskFinancialEstimate::prepareRiskInput($input, $this->fields);
        if ($input === false) {
            return false;
        }
        // Issue #885 : validation active, une modification de cotation d'un risque existant est
        // retirée de la saisie et devient une demande, créée si le reste de la saisie est accepté.
        [$input, $ratingRequest] = RiskRatingRequest::intercept($this, $input);
        $input = $this->computeRiskLevel($input);
        $input = $this->computeResidualLevel($input);
        $input = $this->applyAppetite($input);
        if ($input !== false && $ratingRequest !== null) {
            RiskRatingRequest::submit($this, $ratingRequest);
        }

        return $input;
    }

    /**
     * Issue #1182 : mise à jour qui ne porte que sur la date de revue (revue enregistrée depuis
     * l'onglet « Revues »).
     *
     * @param array<string, mixed> $input
     */
    private static function isReviewDateOnly(array $input): bool
    {
        $keys = array_diff(array_keys($input), ['id', '_no_message', '_no_history']);

        return array_values($keys) === ['review_date'];
    }

    /**
     * Issue #378 : risque résiduel, après traitement. Probabilité et impact facultatifs (vides : non
     * évalué), niveau calculé avec la même matrice que le risque initial ; jamais saisi directement.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function computeResidualLevel(array $input): array
    {
        unset($input['residual_level'], $input['residual_score']);
        if (!array_key_exists('residual_probability', $input) && !array_key_exists('residual_impact', $input)) {
            return $input;
        }
        $probability = (string) ($input['residual_probability'] ?? ($this->fields['residual_probability'] ?? ''));
        $impact = (string) ($input['residual_impact'] ?? ($this->fields['residual_impact'] ?? ''));
        $probability = array_key_exists($probability, self::getProbabilities()) ? $probability : '';
        $impact = array_key_exists($impact, self::getImpacts()) ? $impact : '';
        $input['residual_probability'] = $probability;
        $input['residual_impact'] = $impact;
        $input['residual_level'] = $probability !== '' && $impact !== ''
            ? RiskMatrixConfig::scoring()->level($probability, $impact)
            : '';
        // Issue #1163 : score résiduel, à comparer au score initial ; vide tant que non évalué.
        $input['residual_score'] = $probability !== '' && $impact !== ''
            ? RiskMatrixConfig::scoring()->score($probability, $impact)
            : null;

        return $input;
    }

    /**
     * Issue #1163 : score enregistré (décimal en base) affiché sans décimales inutiles (« 12 »).
     */
    public static function formatScore(mixed $value): string
    {
        $score = (float) $value;

        return abs($score - round($score)) < 0.001
            ? (string) (int) round($score)
            : number_format($score, 2, '.', '');
    }

    /**
     * Issue #1163 : score initial et score résiduel côte à côte, avec le score maximal de la matrice
     * configurée ; résiduel null tant qu'il n'est pas évalué.
     *
     * @param array<string, mixed> $fields
     * @return array{initial: string, residual: string|null, max: int}
     */
    public static function scoreComparison(array $fields): array
    {
        $residual = $fields['residual_score'] ?? null;
        if (($residual === null || $residual === '') && (string) ($fields['residual_level'] ?? '') !== '') {
            // Risque évalué avant l'ajout de la colonne et jamais réenregistré depuis.
            $residual = RiskMatrixConfig::scoring()->score(
                (string) $fields['residual_probability'],
                (string) $fields['residual_impact']
            );
        }
        $size = RiskMatrixConfig::size();

        return [
            'initial'  => self::formatScore($fields['computed_score'] ?? 0),
            'residual' => $residual === null || $residual === '' ? null : self::formatScore($residual),
            'max'      => RiskScale::probabilityLevels($size) * RiskScale::impactLevels($size),
        ];
    }

    /**
     * Niveau comparé à l'appétence : résiduel s'il est évalué, sinon initial.
     *
     * @param array<string, mixed> $fields
     */
    public static function appetiteLevel(array $fields): string
    {
        return RiskAppetiteRules::retainedLevel(
            (string) ($fields['residual_level'] ?? ''),
            (string) ($fields['risk_level'] ?? '')
        );
    }

    /**
     * Issue #378 : un risque accepté alors qu'il dépasse l'appétence de sa catégorie est une
     * acceptation formelle. Elle doit être justifiée, et la personne qui l'enregistre (droit de
     * modifier le registre) la signe : son identifiant et la date sont conservés. Rien ne change
     * tant que la catégorie n'a pas d'appétence (RiskAppetite).
     *
     * Issue #1182 : toute acceptation peut aussi être signée (ou renouvelée) à la demande, case
     * « sign_acceptance » du formulaire. Une signature n'est jamais celle du propriétaire du risque
     * (séparation des tâches, contrôlée ici, côté serveur) et vaut jusqu'à une date d'expiration
     * (saisie, sinon dans DEFAULT_VALIDITY_MONTHS mois) ; la signer de nouveau la renouvelle. La
     * signature et son expiration ne viennent jamais de la requête.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function applyAppetite(array $input)
    {
        $requested   = !empty($input['sign_acceptance']);
        $expiryInput = $input['acceptance_expiry'] ?? null;
        unset(
            $input['users_id_acceptance'],
            $input['date_acceptance'],
            $input['is_direction_acceptance'],
            $input['date_acceptance_expiry'],
            $input['sign_acceptance'],
            $input['acceptance_expiry']
        );
        $category  = (string) ($input['category'] ?? ($this->fields['category'] ?? ''));
        $level     = self::appetiteLevel($input + $this->fields);
        $treatment = (string) ($input['treatment'] ?? ($this->fields['treatment'] ?? ''));
        // Issue #1181 : appétence de la sous-catégorie, héritée de ses parents puis de la famille.
        $position  = RiskAppetite::positionForCategory(
            $category,
            (int) ($input['plugin_grcmanager_riskcategories_id']
                ?? ($this->fields['plugin_grcmanager_riskcategories_id'] ?? 0)),
            $level
        );
        // Position enregistrée pour filtrer et trier le registre (RiskAppetite::refreshPositions()).
        $input['appetite_position'] = $position;
        $owner     = (int) ($input['users_id'] ?? ($this->fields['users_id'] ?? 0));
        $signedBy  = (int) ($this->fields['users_id_acceptance'] ?? 0);
        // Issue #1182 : une signature du propriétaire du risque (devenu propriétaire après coup, ou
        // signée avant ce contrôle) ne vaut pas acceptation.
        $alreadySigned = $signedBy > 0
            && ($this->fields['treatment'] ?? '') === 'accept'
            && TreatmentEffectivenessRules::isSegregationRespected($signedBy, $owner);
        $signer   = (int) Session::getLoginUserID();
        $decision = RiskAppetiteRules::ACCEPT_NONE;
        $resign   = false;

        if (RiskAppetiteRules::isFormalAcceptance($position, $treatment)) {
            $justification = trim((string) ($input['justification'] ?? ($this->fields['justification'] ?? '')));
            if ($justification === '') {
                Session::addMessageAfterRedirect(
                    __(
                        'This risk exceeds the appetite of its category: accepting it requires a justification.',
                        'grcmanager'
                    ),
                    false,
                    ERROR
                );

                return false;
            }
            $directionId = RiskAppetite::getDirectionGroupId();
            $signedByDirection = (int) ($this->fields['is_direction_acceptance'] ?? 0) === 1;
            $decision = RiskAppetiteRules::acceptance(
                $position,
                $treatment,
                $directionId > 0,
                RiskAppetite::isDirection($signer)
            );
            // Une acceptation déjà signée reste valable ; seule la direction peut la reprendre à son
            // compte. Issue #1182 : un renouvellement demandé signe de nouveau.
            $resign = !$alreadySigned || $requested
                || ($decision === RiskAppetiteRules::ACCEPT_DIRECTION && !$signedByDirection);
            if ($decision === RiskAppetiteRules::ACCEPT_REFUSED && (!$alreadySigned || $requested)) {
                Session::addMessageAfterRedirect(
                    sprintf(
                        __(
                            'This risk exceeds the tolerance of its category: only a member of the management group '
                                . '(%s) can accept it. Choose a treatment, or ask management to sign the acceptance.',
                            'grcmanager'
                        ),
                        Dropdown::getDropdownName('glpi_groups', $directionId)
                    ),
                    false,
                    ERROR
                );
                AuditLog::record('risk_acceptance', self::class, (int) ($this->fields['id'] ?? 0), 0, 'denied', [
                    'category' => $category, 'level' => $level, 'position' => $position,
                ]);

                return false;
            }
        } elseif ($treatment === 'accept' && $requested) {
            // Issue #1182 : acceptation dans l'appétence signée à la demande.
            $decision = RiskAppetiteRules::ACCEPT_SIGN;
            $resign = true;
        }

        if ($resign) {
            // Issue #1182 : séparation des tâches, jamais le propriétaire du risque.
            if (!TreatmentEffectivenessRules::isSegregationRespected($signer, $owner)) {
                Session::addMessageAfterRedirect(
                    __(
                        'The owner of a risk cannot sign its acceptance (segregation of duties). Ask the risk '
                            . 'manager, the risk committee or management to sign it.',
                        'grcmanager'
                    ),
                    false,
                    ERROR
                );
                AuditLog::record('risk_acceptance', self::class, (int) ($this->fields['id'] ?? 0), 0, 'denied', [
                    'category' => $category, 'level' => $level, 'position' => $position, 'reason' => 'segregation',
                ]);

                return false;
            }
            $now = (string) (Session::getCurrentTime() ?? date('Y-m-d H:i:s'));
            $today = substr($now, 0, 10);
            $input['users_id_acceptance']     = $signer;
            $input['date_acceptance']         = $now;
            $input['is_direction_acceptance'] = (int) ($decision === RiskAppetiteRules::ACCEPT_DIRECTION);
            $input['date_acceptance_expiry']  = TreatmentEffectivenessRules::normalizeExpiry($expiryInput, $today)
                ?? TreatmentEffectivenessRules::defaultExpiry($today);
            AuditLog::record('risk_acceptance', self::class, (int) ($this->fields['id'] ?? 0), 0, 'success', [
                'category' => $category, 'level' => $level, 'position' => $position,
                'direction' => $decision === RiskAppetiteRules::ACCEPT_DIRECTION,
                'renewal'   => $signedBy > 0, 'expiry' => $input['date_acceptance_expiry'],
            ]);
        } elseif ($signedBy > 0 && ($treatment !== 'accept' || !$alreadySigned)) {
            // Décision changée, ou signataire devenu propriétaire du risque : la signature ne vaut plus.
            $input['users_id_acceptance']     = 0;
            $input['date_acceptance']         = null;
            $input['is_direction_acceptance'] = 0;
            $input['date_acceptance_expiry']  = null;
        }

        return $input;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'       => 1,
            'table'    => $this->getTable(),
            'field'    => 'title',
            'name'     => __('Title', 'grcmanager'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        $tab[] = [
            'id'       => 2,
            'table'    => $this->getTable(),
            'field'    => 'category',
            'name'     => __('Category', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 3,
            'table'    => $this->getTable(),
            'field'    => 'probability',
            'name'     => __('Probability', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 4,
            'table'    => $this->getTable(),
            'field'    => 'impact',
            'name'     => __('Impact', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 5,
            'table'    => $this->getTable(),
            'field'    => 'risk_level',
            'name'     => __('Risk level', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 6,
            'table'    => $this->getTable(),
            'field'    => 'treatment',
            'name'     => __('Treatment', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 7,
            'table'    => 'glpi_users',
            'field'    => 'name',
            'name'     => _x('owner', 'Owner', 'grcmanager'),
            'datatype' => 'dropdown',
            'right'    => 'all',
        ];

        $tab[] = [
            'id'       => 8,
            'table'    => $this->getTable(),
            'field'    => 'status',
            'name'     => __('Status', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 9,
            'table'    => $this->getTable(),
            'field'    => 'review_date',
            'name'     => __('Review date', 'grcmanager'),
            'datatype' => 'date',
        ];

        // Row link (a list with no way back to showForm() is not self-explanatory, lesson learned
        // on the sibling plugin glpi-vulnerability-manager, see its own inc/risk.class.php and
        // TECH_DEBT.md, applied here from the very first commit rather than fixed after the fact).
        $tab[] = [
            'id'       => 10,
            'table'    => $this->getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        // Issue #378 : acceptation formelle d'un risque au-dessus de l'appétence.
        $tab[] = [
            'id'        => 11,
            'table'     => 'glpi_users',
            'field'     => 'name',
            'linkfield' => 'users_id_acceptance',
            'name'      => __('Formally accepted by', 'grcmanager'),
            'datatype'  => 'dropdown',
            'right'     => 'all',
        ];
        $tab[] = [
            'id'       => 12,
            'table'    => $this->getTable(),
            'field'    => 'date_acceptance',
            'name'     => __('Formal acceptance date', 'grcmanager'),
            'datatype' => 'datetime',
        ];
        // Issue #378 : risque résiduel.
        foreach (
            [
                13 => ['residual_probability', __('Residual probability', 'grcmanager')],
                14 => ['residual_impact', __('Residual impact', 'grcmanager')],
                15 => ['residual_level', __('Residual risk level', 'grcmanager')],
            ] as $id => [$field, $name]
        ) {
            $tab[] = [
                'id'            => $id,
                'table'         => $this->getTable(),
                'field'         => $field,
                'name'          => $name,
                'datatype'      => 'specific',
                'searchtype'    => ['equals', 'notequals'],
                'massiveaction' => false,
            ];
        }

        // Issue #1163 : score avant et après traitement, deux colonnes côte à côte dans la liste.
        $tab[] = [
            'id'            => 17,
            'table'         => $this->getTable(),
            'field'         => 'computed_score',
            'name'          => __('Initial score', 'grcmanager'),
            'datatype'      => 'specific',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'            => 18,
            'table'         => $this->getTable(),
            'field'         => 'residual_score',
            'name'          => __('Residual score', 'grcmanager'),
            'datatype'      => 'specific',
            'massiveaction' => false,
        ];

        // Issue #1182 : risque cible du traitement et fin de validité de l'acceptation signée.
        $tab[] = [
            'id'            => 19,
            'table'         => $this->getTable(),
            'field'         => 'target_level',
            'name'          => __('Target risk level', 'grcmanager'),
            'datatype'      => 'specific',
            'searchtype'    => ['equals', 'notequals'],
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'            => 20,
            'table'         => $this->getTable(),
            'field'         => 'date_acceptance_expiry',
            'name'          => __('Acceptance valid until', 'grcmanager'),
            'datatype'      => 'date',
            'massiveaction' => false,
        ];
        // Issue #1234 : justification du traitement (acceptation), pour l'export CSV du registre.
        $tab[] = [
            'id'            => 25,
            'table'         => $this->getTable(),
            'field'         => 'justification',
            'name'          => __('Justification', 'grcmanager'),
            'datatype'      => 'text',
            'massiveaction' => false,
        ];

        // Issue #1181 : sous-catégorie de la taxonomie, position par rapport à l'appétence
        // (enregistrée, pour filtrer et trier le registre), vélocité et tendance.
        $tab[] = [
            'id'            => 21,
            'table'         => $this->getTable(),
            'field'         => 'plugin_grcmanager_riskcategories_id',
            'name'          => __('Sub-category', 'grcmanager'),
            'datatype'      => 'specific',
            'searchtype'    => ['equals', 'notequals'],
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'            => 22,
            'table'         => $this->getTable(),
            'field'         => 'appetite_position',
            'name'          => __('Position against appetite', 'grcmanager'),
            'datatype'      => 'specific',
            'searchtype'    => ['equals', 'notequals'],
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'       => 23,
            'table'    => $this->getTable(),
            'field'    => 'velocity',
            'name'     => __('Velocity', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id'       => 24,
            'table'    => $this->getTable(),
            'field'    => 'trend',
            'name'     => __('Trend', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        // Issue #1183 : perte annuelle attendue (pertes réelles des trois dernières années),
        // enregistrée pour trier et filtrer le registre ; vide sans perte (LossEvent).
        $tab[] = [
            'id'            => LossEvent::ALE_SEARCH_OPTION,
            'table'         => $this->getTable(),
            'field'         => 'annual_loss_expectancy',
            'name'          => __('Annual loss expectancy', 'grcmanager'),
            'datatype'      => 'decimal',
            'massiveaction' => false,
        ];

        // Issue #541 : pertes annuelles estimées avant et après traitement (si l'estimation est activée).
        array_push($tab, ...RiskFinancialEstimate::searchOptions($this->getTable()));

        // Issue #1198 : nombre d'actions de traitement du risque, calculé par la base (TABLE est
        // remplacé par la table de la recherche, option « computation »). Ce sont les actions que
        // montre déjà la fiche du risque (RiskTreatmentAction::getActionsForRisk(), même droit,
        // rangées dans l'entité du risque) : la colonne n'en dit pas plus que la fiche.
        $tab[] = [
            'id'            => self::TREATMENT_ACTIONS_SEARCH_OPTION,
            'table'         => $this->getTable(),
            'field'         => 'id',
            'name'          => __('Number of treatment actions', 'grcmanager'),
            'datatype'      => 'integer',
            'massiveaction' => false,
            'computation'   => '(SELECT COUNT(*) FROM `' . RiskTreatmentAction::getTable() . '` AS `rta`'
                . ' WHERE `rta`.`plugin_grcmanager_risks_id` = TABLE.`id`)',
        ];

        // Issue #1198 : date de création, pour la liste des risques identifiés pendant un trimestre
        // (rapport au comité).
        $tab[] = [
            'id'            => self::CREATION_SEARCH_OPTION,
            'table'         => $this->getTable(),
            'field'         => 'date_creation',
            'name'          => __('Creation date'),
            'datatype'      => 'datetime',
            'massiveaction' => false,
        ];

        // Issue #602 : référence du risque dans le registre tenu en tableur (clé de l'import CSV).
        $tab[] = [
            'id'       => 16,
            'table'    => $this->getTable(),
            'field'    => 'external_ref',
            'name'     => __('External reference', 'grcmanager'),
            'datatype' => 'string',
        ];

        // Issue #536 : périmètre du risque (entité GLPI) et visibilité dans les sous-entités.
        $tab[] = [
            'id'       => 80,
            'table'    => 'glpi_entities',
            'field'    => 'completename',
            'name'     => Entity::getTypeName(1),
            'datatype' => 'dropdown',
            // Modification en masse permise : ranger les risques migrés dans leurs entités.
            'massiveaction' => true,
        ];
        $tab[] = [
            'id'       => 86,
            'table'    => $this->getTable(),
            'field'    => 'is_recursive',
            'name'     => __('Child entities'),
            'datatype' => 'bool',
        ];

        return $tab;
    }

    /**
     * Translates the raw DB enum values into color-coded Tabler badges instead of showing the
     * untranslated raw string, same UX lesson already applied on the sibling plugin
     * glpi-vulnerability-manager after a real live-instance review found its lists unusable
     * without it, see TECH_DEBT.md there. Applied here from the start. Every column here is shared
     * with the Sprint 5 supplier risk register, see RiskAssessmentTrait::commonValueToDisplay().
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        // Issue #1163 : scores initial et résiduel, entiers (rang x rang) ; résiduel vide tant
        // qu'il n'est pas évalué.
        if ($field === 'computed_score' || $field === 'residual_score') {
            $value = $values[$field] ?? null;

            return $value === null || $value === ''
                ? htmlescape(__('To be assessed', 'grcmanager'))
                : htmlescape(self::formatScore($value));
        }
        // Issue #1181 : sous-catégorie, position, vélocité et tendance.
        $taxonomy = self::taxonomyValueToDisplay($field, (string) ($values[$field] ?? ''));
        if ($taxonomy !== null) {
            return $taxonomy;
        }
        // Issue #1182 : risque cible, vide tant qu'il n'est pas défini.
        if ($field === 'target_level') {
            $value = (string) ($values[$field] ?? '');

            return $value === '' ? htmlescape(__('Not defined', 'grcmanager'))
                : (string) self::commonValueToDisplay('risk_level', $value);
        }
        // Issue #378 : risque résiduel, vide tant qu'il n'est pas évalué.
        $residual = self::RESIDUAL_FIELDS;
        if (isset($residual[$field])) {
            $value = (string) ($values[$field] ?? '');

            return $value === '' ? htmlescape(__('To be assessed', 'grcmanager'))
                : (string) self::commonValueToDisplay($residual[$field], $value);
        }
        $common = self::commonValueToDisplay($field, $values[$field] ?? null);
        if ($common !== null) {
            return $common;
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Renders a real `<select>` filter widget in the search form for every fixed-enum column
     * (category/probability/impact/risk_level/treatment/status), instead of GLPI's default
     * free-text box for `datatype => 'specific'` fields (confirmed by reading GLPI 11 core,
     * src/Glpi/Search/Input/QueryBuilder.php: 'specific' falls through to the same generic
     * text-input pattern as 'string' unless this hook is overridden). Sprint 1 shipped translated,
     * color-coded values in the *list*, but left every one of these columns filterable only by
     * typing the raw untranslated DB key (e.g. "third_party") into a text box, genuinely
     * filterable in the sense that GLPI's search does apply it, but not self-explanatory for a
     * non-technical user, and not what Sprint 2 asks for. Sorting was never affected (GLPI sorts
     * by the raw SQL column for any datatype), only filtering needed this. Every column here is
     * shared with the Sprint 5 supplier risk register, see RiskAssessmentTrait::commonValueToSelect().
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        $options['display'] = false;
        $options['name']    = $name;
        $options['value']   = $values[$field] ?? '';

        // Issue #1181 : listes de la taxonomie, de la position, de la vélocité et de la tendance.
        $choices = self::taxonomyChoices($field);
        if ($choices !== null) {
            return ChoiceSearch::select($name, $choices, $options);
        }
        $residual = self::RESIDUAL_FIELDS + ['target_level' => 'risk_level'];
        $common = self::commonValueToSelect($residual[$field] ?? $field, $name, $options);
        if ($common !== null) {
            return $common;
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * Issue #171 : le risque s'affiche avec ses onglets (formulaire, puis ceux enregistrés par
     * d'autres classes, comme « Effet domino »).
     */
    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            // Issue #377 : processus métier menacés par ce risque (droit de la continuité requis).
            ->addStandardTab(BusinessProcessRisk::class, $tabs, $options)
            // Issue #1182 : revues datées, avec l'instantané de la cotation et sa courbe.
            ->addStandardTab(RiskReview::class, $tabs, $options)
            // Registre sensible : modifications historisées.
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = []): bool
    {
        global $DB, $CFG_GLPI;

        $this->initForm($ID, $options);
        $isNew = $this->isNewID($ID);
        $treatment = (string) ($this->fields['treatment'] ?? '');
        $planRelevant = TreatmentPlanRules::isTreatmentPlanRelevant($treatment);

        // Issue #25 : une sélection multiple par type d'actif liable, seulement pour les types qui
        // ont des actifs visibles. Issue #26 : chaque option porte sa classification C/I/D (lecture
        // seule, l'édition reste sur l'onglet « Classification C/I/D » de l'actif).
        $linkedIdsByType = $isNew ? [] : self::getLinkedAssetIdsByType((int) $ID);
        $assetGroups = self::linkGroups(self::getLinkableItemtypes(), $linkedIdsByType);
        // Issue #1095 : fournisseurs liés au risque, même table de liaison et même sélection.
        $supplierGroups = self::linkGroups(self::SUPPLIER_ITEMTYPES, $linkedIdsByType);
        // Issue #1329 : données métier concernées par le risque (droit de la continuité requis).
        $dataGroups = self::linkGroups(self::BUSINESS_DATA_ITEMTYPES, $linkedIdsByType);

        // Issue #368 : alertes Wazuh récentes des ordinateurs liés (déjà filtrés sur les droits de
        // l'utilisateur par getLinkedAssets()), lecture seule ; rien si le plugin Wazuh est absent.
        $wazuhAlerts = null;
        if (!$isNew && WazuhEvidenceProvider::isAvailable()) {
            $wazuhAlerts = WazuhEvidenceProvider::fetchRecentAlerts(
                array_map('intval', $linkedIdsByType[\Computer::class] ?? []),
                date('Y-m-d H:i:s', (int) strtotime('-' . WazuhEvidence::ALERT_DAYS . ' days'))
            );
            foreach ($wazuhAlerts ?? [] as $key => $alert) {
                $wazuhAlerts[$key]['computer'] = Dropdown::getDropdownName('glpi_computers', $alert['computers_id']);
                $wazuhAlerts[$key]['computer_url'] = \Computer::getFormURLWithID($alert['computers_id']);
            }
        }

        TemplateRenderer::getInstance()->display('@grcmanager/risk_form.html.twig', [
            'item'                => $this,
            'params'              => $options,
            'is_new'              => $isNew,
            'wazuh_alerts'        => $wazuhAlerts,
            'wazuh_alert_days'    => WazuhEvidence::ALERT_DAYS,
            'wazuh_alert_max'     => WazuhEvidence::MAX_ALERTS,
            'categories'          => self::getCategories(),
            'probabilities'       => self::getProbabilities(),
            'impacts'             => self::getImpacts(),
            'treatments'          => self::getTreatments(),
            'statuses'            => self::getStatuses(),
            'risk_level_badge'    => self::riskLevelBadge($this->fields['risk_level'] ?? null),
            'high_classification' => !$isNew && self::hasHighClassificationAmongLinkedAssets((int) $ID),
            'plan_relevant'       => $planRelevant,
            'asset_groups'        => $assetGroups,
            'supplier_groups'     => $supplierGroups,
            'data_groups'         => $dataGroups,
            // Issue #1871 : zones et conduits IEC 62443 concernés, quand le référentiel est activé.
            'industrial_groups'   => self::linkGroups(self::INDUSTRIAL_ITEMTYPES, $linkedIdsByType),
            'grundschutz_groups'  => self::linkGroups(self::GRUNDSCHUTZ_ITEMTYPES, $linkedIdsByType),
            // Issue #378 : position par rapport à l'appétence, acceptation formelle, KRI liés.
            'appetite_position'   => $isNew
                ? RiskAppetiteRules::UNDEFINED
                : RiskAppetite::positionForRisk($this->fields),
            'residual_probabilities' => ['' => __('To be assessed', 'grcmanager')] + self::getProbabilities(),
            'residual_impacts'    => ['' => __('To be assessed', 'grcmanager')] + self::getImpacts(),
            'residual_badge'      => (string) ($this->fields['residual_level'] ?? '') !== ''
                ? self::riskLevelBadge((string) $this->fields['residual_level']) : '',
            // Issue #1163 : badges du comparatif des scores, inclus par le gabarit (échappés, sans |raw).
            'risk_level_badge_data' => self::riskLevelBadgeData($this->fields['risk_level'] ?? null),
            'residual_badge_data' => (string) ($this->fields['residual_level'] ?? '') !== ''
                ? self::riskLevelBadgeData((string) $this->fields['residual_level']) : null,
            'appetite_on_residual' => (string) ($this->fields['residual_level'] ?? '') !== '',
            'scores'              => $isNew ? null : self::scoreComparison($this->fields),
            'appetite_url'        => RiskAppetite::getSearchURL(),
            'accepted_by'         => (int) ($this->fields['users_id_acceptance'] ?? 0) > 0
                ? getUserName((int) $this->fields['users_id_acceptance']) : '',
            'accepted_on'         => (string) ($this->fields['date_acceptance'] ?? ''),
            'accepted_direction'  => (int) ($this->fields['is_direction_acceptance'] ?? 0) === 1,
            'direction_group'     => RiskAppetite::getDirectionGroupId() > 0
                ? Dropdown::getDropdownName('glpi_groups', RiskAppetite::getDirectionGroupId()) : '',
            'needs_direction'     => !$isNew && RiskAppetiteRules::needsDirectionSignature(
                RiskAppetite::positionForRisk($this->fields),
                (string) $this->fields['treatment'],
                RiskAppetite::getDirectionGroupId() > 0,
                (int) ($this->fields['is_direction_acceptance'] ?? 0) === 1
            ),
            'indicators'          => $isNew ? [] : RiskIndicator::forRisk((int) $ID),
        ] + $this->effectivenessFormData($isNew) + $this->taxonomyFormData($isNew)
            // Issue #885 : modification de cotation soumise à validation.
            + RiskRatingRequest::formData($this, $isNew)
            // Issue #1444 : cotation résiduelle proposée et alerte « mesure en échec ».
            + RiskResidualSuggestion::formData($this, $isNew)
            // Issue #1904 : dernier calcul par une méthode de cotation (CVSS, OWASP, DREAD).
            + RiskScoringMethod::formData($this, $isNew));

        // Issue #31 : le plan de traitement est un vrai enfant (ajout, statut, suppression par
        // ligne) qui poste vers front/risktreatmentaction.form.php, donc hors du formulaire du risque.
        if ($planRelevant) {
            $actions = [];
            if (!$isNew) {
                foreach (RiskTreatmentAction::getActionsForRisk((int) $ID) as $action) {
                    $actions[] = [
                        'id'              => (int) $action['id'],
                        'description'     => (string) ($action['description'] ?? ''),
                        'user'            => getUserName((int) $action['users_id']),
                        'due_date'        => (string) ($action['due_date'] ?? ''),
                        'completion_date' => (string) ($action['completion_date'] ?? ''),
                        'status'          => $action['status'] ?? TreatmentPlanRules::DEFAULT_STATUS,
                        'status_html'     => RiskTreatmentAction::statusBadge(
                            $action['status'] ?? null
                        ),
                        'overdue'         => TreatmentPlanRules::isOverdue(
                            $action['due_date'] ?? null,
                            (string) $action['status']
                        ),
                        // Issue #1200 : projet, politique ou procédure liés (null pour une action libre).
                        'item'            => RiskTreatmentItem::describe($action),
                    ];
                }
            }
            $canEdit = Session::haveRight(self::$rightname, UPDATE);
            $ownerRand = random_int(1, mt_getrandmax());
            TemplateRenderer::getInstance()->display('@grcmanager/risk_treatment_plan.html.twig', [
                'saved'           => !$isNew,
                'risk_id'         => (int) $ID,
                'can_edit'        => $canEdit,
                'action'          => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/risktreatmentaction.form.php',
                'actions'         => $actions,
                'action_statuses' => RiskTreatmentAction::getStatuses(),
                // Recette des parcours de certification : liste nommée par son libellé (accessibilité).
                'user_dropdown'   => $canEdit && !$isNew
                    ? User::dropdown([
                        'name' => 'users_id', 'value' => 0, 'right' => 'all', 'display' => false,
                        'rand' => $ownerRand,
                    ])
                    : '',
                'user_dropdown_id' => 'dropdown_users_id' . $ownerRand,
                // Issue #1200 : sortes d'éléments à relier et leurs listes.
                'link_kinds'      => RiskTreatmentItem::availableKinds(),
                'link_icons'      => RiskTreatmentItem::kindIcons(),
                'link_dropdowns'  => $canEdit && !$isNew ? RiskTreatmentItem::formDropdowns() : [],
            ]);
        }

        return true;
    }

    /**
     * Issue #1181 : variables du gabarit pour la sous-catégorie, la vélocité, la tendance et
     * l'origine de l'appétence appliquée (catégorie qui la fixe).
     *
     * @return array<string, mixed>
     */
    private function taxonomyFormData(bool $isNew): array
    {
        $category = (string) ($this->fields['category'] ?? '');
        $nodeId = (int) ($this->fields['plugin_grcmanager_riskcategories_id'] ?? 0);
        $effective = RiskCategory::effective($category, $nodeId);

        return [
            'subcategories'   => [0 => Dropdown::EMPTY_VALUE] + RiskCategory::subcategoryOptions(),
            'subcategory_id'  => $nodeId,
            'velocities'      => ['' => __('Not assessed', 'grcmanager')] + self::getVelocities(),
            'trends'          => ['' => __('Not assessed', 'grcmanager')] + self::getTrends(),
            'appetite_source' => $isNew ? '' : RiskCategory::sourceLabel($effective, $category),
            'appetite_levels' => $isNew || !$effective['defined'] ? null : [
                'appetite'  => self::getRiskLevels()[$effective['appetite']] ?? '',
                'tolerance' => self::getRiskLevels()[$effective['tolerance'] ?: $effective['appetite']] ?? '',
            ],
        ];
    }

    /**
     * Issue #1181 : vélocité (délai avant que le risque produise ses effets).
     *
     * @return array<string, string>
     */
    public static function getVelocities(): array
    {
        return [
            'immediate' => __('Immediate (days)', 'grcmanager'),
            'weeks'     => __('Within weeks', 'grcmanager'),
            'months'    => __('Within months', 'grcmanager'),
            'years'     => __('A year or more', 'grcmanager'),
        ];
    }

    /**
     * Issue #1181 : tendance de l'exposition.
     *
     * @return array<string, string>
     */
    public static function getTrends(): array
    {
        return [
            'increasing' => __('Increasing', 'grcmanager'),
            'stable'     => __('Stable', 'grcmanager'),
            'decreasing' => __('Decreasing', 'grcmanager'),
        ];
    }

    /**
     * Issue #1181 : choix proposés par le filtre du registre pour les colonnes de la taxonomie.
     *
     * @return array<int|string, string>|null
     */
    private static function taxonomyChoices(string $field): ?array
    {
        return match ($field) {
            'plugin_grcmanager_riskcategories_id' => [0 => __('None', 'grcmanager')]
                + RiskCategory::subcategoryOptions(),
            'appetite_position' => RiskAppetite::getPositions(),
            'velocity'          => ['' => __('Not assessed', 'grcmanager')] + self::getVelocities(),
            'trend'             => ['' => __('Not assessed', 'grcmanager')] + self::getTrends(),
            default             => null,
        };
    }

    /**
     * Issue #1181 : affichage des colonnes de la taxonomie dans le registre (texte échappé ici).
     */
    private static function taxonomyValueToDisplay(string $field, string $value): ?string
    {
        switch ($field) {
            case 'plugin_grcmanager_riskcategories_id':
                return (int) $value > 0 ? htmlescape(RiskCategory::pathLabel((int) $value)) : '';
            case 'appetite_position':
                $badge = RiskAppetite::positionBadgeData($value === '' ? RiskAppetiteRules::UNDEFINED : $value);

                return Badge::html($badge['class'], $badge['icon'], $badge['label']);
            case 'velocity':
            case 'trend':
                $labels = $field === 'velocity' ? self::getVelocities() : self::getTrends();

                return htmlescape($labels[$value] ?? __('Not assessed', 'grcmanager'));
        }

        return null;
    }

    /**
     * Issue #1182 : variables du gabarit pour le risque cible, l'efficacité du traitement et
     * l'acceptation signée (expiration, renouvellement, séparation des tâches).
     *
     * @return array<string, mixed>
     */
    private function effectivenessFormData(bool $isNew): array
    {
        $today = date('Y-m-d');
        $state = $isNew ? null : RiskEffectiveness::forRisk($this->fields)['state'];
        $acceptance = $isNew ? TreatmentEffectivenessRules::ACCEPTANCE_NONE
            : RiskEffectiveness::acceptanceState($this->fields, $today);
        $expiry = (string) ($this->fields['date_acceptance_expiry'] ?? '');

        return [
            'target_levels'         => ['' => __('Not defined', 'grcmanager')] + self::getRiskLevels(),
            'effectiveness'         => $state === null || $state === TreatmentEffectivenessRules::NO_TARGET
                ? null : RiskEffectiveness::stateStyle($state),
            'effectiveness_alert'   => $state !== null && TreatmentEffectivenessRules::isAlert($state),
            'acceptance_badge'      => RiskEffectiveness::acceptanceStyle($acceptance),
            'acceptance_renew'      => TreatmentEffectivenessRules::needsRenewal($acceptance),
            'acceptance_expiry'     => $expiry !== '' ? Html::convDate($expiry) : '',
            'acceptance_default'    => TreatmentEffectivenessRules::defaultExpiry($today),
            'acceptance_signed'     => $acceptance !== TreatmentEffectivenessRules::ACCEPTANCE_NONE,
            'acceptance_signed_by'  => (int) ($this->fields['users_id_acceptance'] ?? 0) > 0
                ? getUserName((int) $this->fields['users_id_acceptance']) : '',
            'acceptance_signed_on'  => (string) ($this->fields['date_acceptance'] ?? ''),
            'is_risk_owner'         => !$isNew && (int) ($this->fields['users_id'] ?? 0) > 0
                && (int) ($this->fields['users_id'] ?? 0) === (int) Session::getLoginUserID(),
            'can_sign_acceptance'   => !$isNew && Session::haveRight(self::$rightname, UPDATE),
        ];
    }

    /**
     * Une sélection multiple par type liable qui a des éléments visibles (issue #25), chaque option
     * avec sa classification C/I/D (issue #26). Sert aux actifs de la CMDB et, depuis l'issue #1095,
     * aux fournisseurs.
     *
     * @param array<int, string>              $itemtypes
     * @param array<string, array<int, int>>  $linkedIdsByType
     *
     * @return list<array{field:string, label:string, options:array<int, string>, values:array<int, int>}>
     */
    private static function linkGroups(array $itemtypes, array $linkedIdsByType): array
    {
        global $DB;

        $groups = [];
        foreach ($itemtypes as $itemtype) {
            if (!is_a($itemtype, CommonDBTM::class, true) || !$itemtype::canView()) {
                continue;
            }
            // Issue #1329 : une donnée métier porte sa propre classification C/I/D.
            $classificationsByItemsId = $itemtype === BusinessData::class
                ? BusinessData::classificationsById()
                : AssetClassification::getByItemtype($itemtype);

            // Le risque est global, les actifs non : seulement ceux que l'utilisateur voit (entités
            // de la session), hors corbeille et gabarits.
            $prototype = new $itemtype();
            $table     = $itemtype::getTable();
            $where     = getEntitiesRestrictCriteria($table, '', '', $prototype->maybeRecursive())
                + $itemtype::getSystemSQLCriteria($table);
            if ($prototype->isField('is_deleted')) {
                $where["$table.is_deleted"] = 0;
            }
            if ($prototype->isField('is_template')) {
                $where["$table.is_template"] = 0;
            }

            $assetOptions = [];
            foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => 'name']) as $row) {
                $itemsId = (int) $row['id'];
                $label   = $row['name'] !== '' ? $row['name'] : sprintf('#%d', $itemsId);

                $classification = $classificationsByItemsId[$itemsId] ?? null;
                if (ClassificationLevels::isClassified($classification)) {
                    $label .= ' ' . sprintf(
                        __('(C: %1$s, I: %2$s, A: %3$s)', 'grcmanager'),
                        self::classificationLevelLabel($classification['confidentiality'] ?? null),
                        self::classificationLevelLabel($classification['integrity'] ?? null),
                        self::classificationLevelLabel($classification['availability'] ?? null)
                    );
                }
                $assetOptions[$itemsId] = $label;
            }
            if ($assetOptions === []) {
                continue;
            }
            $groups[] = [
                'field'   => self::linkedAssetFieldName($itemtype),
                'label'   => $itemtype::getTypeName(2),
                'options' => $assetOptions,
                'values'  => $linkedIdsByType[$itemtype] ?? [],
            ];
        }

        return $groups;
    }

    /**
     * @return array<int, string> itemtype class names a risk may be linked to. The fixed default
     *         list (LinkableItemtypes::DEFAULT_ITEMTYPES) plus any active GLPI custom asset
     *         definition, enumerated dynamically at each call so an asset type created or
     *         activated after this plugin's install is usable without reinstalling it: same
     *         dynamic-discovery approach and same `glpi_assets_assetdefinitions` query as the
     *         sibling plugin assetsign-glpi's own Config::getAllManageableItemtypes().
     */
    public static function getLinkableItemtypes(): array
    {
        global $DB;

        $itemtypes = LinkableItemtypes::DEFAULT_ITEMTYPES;

        if ($DB->tableExists('glpi_assets_assetdefinitions')) {
            foreach ($DB->request(['FROM' => 'glpi_assets_assetdefinitions', 'WHERE' => ['is_active' => 1]]) as $row) {
                $itemtypes[] = 'Glpi\\CustomAsset\\' . $row['system_name'] . 'Asset';
            }
        }

        return $itemtypes;
    }

    /**
     * Issue #1095 : tout ce que le formulaire du risque peut lier (actifs de la CMDB et fournisseurs).
     *
     * @return array<int, string>
     */
    public static function getRiskLinkItemtypes(): array
    {
        return array_merge(
            self::getLinkableItemtypes(),
            self::SUPPLIER_ITEMTYPES,
            self::BUSINESS_DATA_ITEMTYPES,
            self::INDUSTRIAL_ITEMTYPES,
            self::GRUNDSCHUTZ_ITEMTYPES
        );
    }

    /**
     * Issue #1095 : un élément supprimé définitivement (fournisseur, actif) n'est plus lié à aucun
     * risque (Hooks::ITEM_PURGE, voir hook.php).
     */
    public static function forgetLinkedItem(CommonDBTM $item): void
    {
        global $DB;

        if ($DB->tableExists(self::ITEMS_LINK_TABLE) && in_array($item::class, self::getRiskLinkItemtypes(), true)) {
            $DB->delete(self::ITEMS_LINK_TABLE, ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
        }
    }

    /**
     * Issue #1095 : risques généraux liés à un fournisseur, dans les entités de la session.
     *
     * @return array<int, array{id:int, title:string, risk_level:?string}>
     */
    public static function getRisksLinkedToSupplier(int $suppliersId): array
    {
        if ($suppliersId <= 0 || !self::canView()) {
            return [];
        }

        return self::getRisksLinkedToItem(Supplier::class, $suppliersId);
    }

    /**
     * @return array<int, array{itemtype:string, items_id:int, name:string, url:string}>
     */
    public static function getLinkedAssets(int $riskId): array
    {
        global $DB;

        $items = [];

        $rows = $DB->request([
            'FROM'  => self::ITEMS_LINK_TABLE,
            'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
        ]);

        foreach ($rows as $row) {
            $itemtype = (string) $row['itemtype'];
            $itemsId  = (int) $row['items_id'];

            if (!is_a($itemtype, CommonDBTM::class, true)) {
                // Classe disparue depuis la création du lien (ex. désinstallation du plugin qui
                // fournissait un actif personnalisé) : ignorée plutôt que de faire échouer tout
                // l'affichage du formulaire pour un seul lien orphelin.
                continue;
            }

            $item = new $itemtype();
            $exists = $item->getFromDB($itemsId);
            // Le risque est global à l'instance, ses actifs liés non : un actif d'une entité hors
            // du périmètre de l'utilisateur n'est pas affiché (ni son nom, ni son lien). Issue #1095 :
            // ni un élément dont il n'a pas le droit de lecture (ex. fournisseurs sans contact_enterprise).
            if (!$itemtype::canView() || ($exists && !$item->can($item->getID(), READ))) {
                continue;
            }
            $name = $exists
                ? $item->getName()
                : sprintf(__('%1$s #%2$d (deleted)', 'grcmanager'), $itemtype::getTypeName(1), $itemsId);

            $items[] = [
                'itemtype' => $itemtype,
                'items_id' => $itemsId,
                'name'     => $name,
                'url'      => $item->getFormURLWithID($itemsId),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, array<int, int>> itemtype => linked item ids, to pre-select each
     *         per-itemtype multi-select in showForm() above.
     */
    public static function getLinkedAssetIdsByType(int $riskId): array
    {
        $byType = [];
        foreach (self::getLinkedAssets($riskId) as $item) {
            $byType[$item['itemtype']][] = $item['items_id'];
        }

        return $byType;
    }

    /**
     * Issue #26 : soft, non-blocking suggestion backing the hint shown next to the Impact field in
     * showForm() above - true as soon as ONE of this risk's currently linked CMDB assets carries a
     * HIGH classification on any of its three C/I/D axes (pure decision in
     * ClassificationLevels::hasHighAxis(), unit tested there). Never used to change `impact`
     * itself, only to decide whether to print the hint.
     */
    private static function hasHighClassificationAmongLinkedAssets(int $riskId): bool
    {
        foreach (self::getLinkedAssets($riskId) as $asset) {
            // Issue #1329 : une donnée métier porte sa propre classification C/I/D.
            $classification = $asset['itemtype'] === BusinessData::class
                ? (BusinessData::classificationsById()[$asset['items_id']] ?? null)
                : AssetClassification::getByItem($asset['itemtype'], $asset['items_id']);
            if (ClassificationLevels::hasHighAxis($classification)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Translated label for one raw C/I/D level value, used only for the inline read-only hint next
     * to a linked asset's multi-select option above - the color-coded badge
     * (AssetClassification::levelBadge()) is HTML and cannot be embedded in a plain
     * `<option>` label text, hence this plain-text equivalent kept in sync with the same three
     * levels (ClassificationLevels::ALLOWED).
     */
    private static function classificationLevelLabel(?string $value): string
    {
        return AssetClassification::getLevels()[$value] ?? __('Not classified', 'grcmanager');
    }

    /**
     * Reverse lookup (issue #25: "inversement partir d'un risque pour voir les actifs concernés",
     * and its mirror direction): every risk currently linked to one specific CMDB item, for the
     * read-only "Risques" tab this plugin adds on each linkable itemtype (see setup.php,
     * getTabNameForItem()/displayTabContentForItem() below).
     *
     * @return array<int, array{id:int, title:string, risk_level:?string}>
     */
    public static function getRisksLinkedToItem(string $itemtype, int $itemsId): array
    {
        global $DB;

        // Filtre SQL uniquement sur itemtype (indexé, voir la clé `item` du schéma) : le nombre de
        // liens pour un seul type reste faible en pratique, le filtre exact sur items_id est fait
        // ensuite en PHP par RiskItemLinkNormalizer::findRiskIdsForItem(), la même logique que
        // celle couverte par les tests unitaires (voir
        // tests/Unit/Services/Risk/RiskItemLinkNormalizerTest.php), pour ne jamais diverger entre
        // le code réellement exécuté et celui testé.
        $links = iterator_to_array($DB->request([
            'FROM'  => self::ITEMS_LINK_TABLE,
            'WHERE' => ['itemtype' => $itemtype],
        ]));

        $riskIds = RiskItemLinkNormalizer::findRiskIdsForItem($links, $itemtype, $itemsId);
        if ($riskIds === []) {
            return [];
        }

        $risks = [];

        // Issue #536 : seuls les risques des entités de la session.
        $rows = $DB->request([
            'SELECT' => ['id', 'title', 'risk_level'],
            'FROM'   => self::getTable(),
            'WHERE'  => array_merge(['id' => $riskIds], EntityPerimeter::criteria(self::getTable())),
        ]);

        foreach ($rows as $row) {
            $risks[] = [
                'id'         => (int) $row['id'],
                'title'      => $row['title'],
                'risk_level' => $row['risk_level'],
            ];
        }

        return $risks;
    }

    /**
     * Replaces the full set of CMDB items linked to this risk with exactly $pairs (delete then
     * re-insert), same "supprimer-puis-réinsérer" convention already used by every other simple
     * link table in this plugin (Control::syncLinkedRisks(),
     * Audit::syncLinkedControls()...), see TECH_DEBT.md. An empty $pairs array is
     * the expected, non-error baseline for a purely organizational risk with no CMDB counterpart
     * (issue #25, "processus de recrutement").
     *
     * @param array<int, array{itemtype:string, items_id:int}> $pairs
     */
    private static function syncLinkedAssets(int $riskId, array $pairs): void
    {
        global $DB;

        $allowed = self::getRiskLinkItemtypes();

        // Le formulaire ne propose que les actifs visibles par l'utilisateur (ses entités) : il ne
        // remplace donc que ces liens-là. Les liens vers des actifs qu'il ne voit pas (posés par
        // quelqu'un d'une autre entité) sont conservés, au lieu d'être effacés en silence.
        $kept = [];
        $links = $DB->request([
            'FROM'  => self::ITEMS_LINK_TABLE,
            'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
        ]);
        foreach ($links as $row) {
            $itemtype = (string) $row['itemtype'];
            $item = is_a($itemtype, CommonDBTM::class, true) ? new $itemtype() : null;
            // Issue #1095 : ni ceux d'un type qu'il ne peut pas lire (sa sélection n'est pas affichée).
            if (
                $item !== null && (!$itemtype::canView()
                || ($item->getFromDB((int) $row['items_id']) && !$item->can($item->getID(), READ)))
            ) {
                $kept[$itemtype . ':' . (int) $row['items_id']] = true;
                continue;
            }
            $DB->delete(self::ITEMS_LINK_TABLE, ['id' => (int) $row['id']]);
        }

        foreach ($pairs as $pair) {
            $itemtype = (string) ($pair['itemtype'] ?? '');
            $itemsId  = (int) ($pair['items_id'] ?? 0);

            if (
                !RiskItemLinkNormalizer::isLinkable($itemtype, $itemsId, $allowed)
                || isset($kept[$itemtype . ':' . $itemsId])
            ) {
                continue;
            }
            // Jamais un actif invisible pour l'utilisateur (id forgé dans le POST).
            $item = new $itemtype(); // nosemgrep
            if (!$item->can($itemsId, READ)) {
                continue;
            }

            $DB->insert(self::ITEMS_LINK_TABLE, [
                'plugin_grcmanager_risks_id' => $riskId,
                'itemtype'                   => $itemtype,
                'items_id'                   => $itemsId,
                'date_creation'              => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Rebuilds the candidate itemtype/items_id pairs from the per-itemtype multi-selects rendered
     * in showForm() above, then delegates to syncLinkedAssets(). Does nothing if NONE of the
     * `linked_items_<Itemtype>` fields are present in the submitted input: an HTML multi-select
     * with zero selections submits no field at all, indistinguishable from "this form section
     * wasn't rendered" (e.g. a future programmatic/API caller that doesn't know about this block) -
     * only ever wipes existing links when the real form was genuinely submitted.
     */
    private function syncLinkedAssetsFromInput(): void
    {
        $itemtypes = self::getRiskLinkItemtypes();

        $formWasSubmitted = false;
        foreach ($itemtypes as $itemtype) {
            if (array_key_exists(self::linkedAssetFieldName($itemtype), $this->input)) {
                $formWasSubmitted = true;
                break;
            }
        }

        if (!$formWasSubmitted) {
            return;
        }

        $pairs = [];
        foreach ($itemtypes as $itemtype) {
            foreach ((array) ($this->input[self::linkedAssetFieldName($itemtype)] ?? []) as $itemsId) {
                $pairs[] = ['itemtype' => $itemtype, 'items_id' => (int) $itemsId];
            }
        }

        self::syncLinkedAssets((int) $this->fields['id'], $pairs);
    }

    /**
     * Issue #602 : liens vers les actifs donnés par l'import CSV du registre, mêmes règles que le
     * formulaire (seuls les actifs visibles sont remplacés, voir syncLinkedAssets()).
     *
     * @param array<int, array{itemtype:string, items_id:int}> $pairs
     */
    public static function syncImportedAssets(int $riskId, array $pairs): void
    {
        self::syncLinkedAssets($riskId, $pairs);
    }

    private static function linkedAssetFieldName(string $itemtype): string
    {
        return 'linked_items_' . str_replace('\\', '_', $itemtype);
    }

    public function post_addItem()
    {
        parent::post_addItem();
        $this->syncLinkedAssetsFromInput();
        if (!$this->channelRestricted) {
            ChannelNotification::riskPositionSaved((int) $this->getID(), '');
        }
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->syncLinkedAssetsFromInput();
        // Issue #536 : les actions de traitement suivent le risque dans sa nouvelle entité.
        if (array_intersect(['entities_id', 'is_recursive'], $this->updates) !== []) {
            RiskTreatmentAction::followRisk(
                $this->getID(),
                (int) $this->fields['entities_id'],
                (int) $this->fields['is_recursive']
            );
        }
        // Issue #1906 : passage au-dessus de l'appétence.
        if (in_array('appetite_position', $this->updates, true)) {
            ChannelNotification::riskPositionSaved(
                (int) $this->getID(),
                (string) ($this->oldvalues['appetite_position'] ?? '')
            );
        }
    }

    /**
     * Purges this risk's own rows in the polymorphic link table when the risk itself is purged, so
     * a deleted risk never leaves orphaned `glpi_plugin_grcmanager_risks_items` rows behind. Not
     * strictly forced by a real GLPI foreign key (same reason as every other simple link table in
     * this plugin, see TECH_DEBT.md), but cheap and worth doing here since this table can grow
     * unboundedly with real CMDB items, unlike this plugin's small fixed-catalog link tables
     * (controls_risks, audits_controls).
     */
    public function post_purgeItem()
    {
        parent::post_purgeItem();

        global $DB;
        $DB->delete(self::ITEMS_LINK_TABLE, ['plugin_grcmanager_risks_id' => $this->fields['id']]);
        // Ni ses liens vers les mesures de l'Annexe A.
        $DB->delete(
            'glpi_plugin_grcmanager_controls_risks',
            ['plugin_grcmanager_risks_id' => $this->fields['id']]
        );

        // Issue #31 : contrairement à ObjectiveMeasurement (jamais nettoyée quand
        // son objectif parent est supprimé, voir TECH_DEBT.md issue #32), on nettoie ici : ce hook
        // existe déjà pour ITEMS_LINK_TABLE ci-dessus, le coût marginal d'un second $DB->delete()
        // est nul, et une action de traitement orpheline ne serait, elle, plus jamais visible ni
        // supprimable (aucun menu, aucun écran de recherche propre à cet itemtype).
        // Issue #1865 : ni les ressources (coût réel, charge, financement) saisies sur ces actions.
        IsmsResourceTab::forget(RiskTreatmentAction::class, array_map(
            'intval',
            array_column(RiskTreatmentAction::getActionsForRisk((int) $this->fields['id']), 'id')
        ));
        $DB->delete(
            RiskTreatmentAction::getTable(),
            ['plugin_grcmanager_risks_id' => $this->fields['id']]
        );
        // Issue #377 : le risque n'est plus lié à aucun processus métier.
        $DB->delete(BusinessProcessRisk::getTable(), ['plugin_grcmanager_risks_id' => $this->fields['id']]);
        // Issue #1182 : ni ses revues.
        RiskReview::forgetRisk((int) $this->fields['id']);
        // Issue #885 : ni ses demandes de modification de cotation.
        RiskRatingRequest::forgetRisk((int) $this->fields['id']);
        // Issue #1904 : ni ses calculs par une méthode de cotation.
        RiskScoringMethod::forgetRisk((int) $this->fields['id']);
        // Issue #1878 : ni par la grille d'un système d'IA.
        AiSystemRisk::forgetRisk((int) $this->fields['id']);
        // Issue #608 : ni cité par le contexte de l'organisation.
        ContextItem::forgetLinkedItem($this);
    }

    /**
     * Issue #25, reverse view: read-only "Risques" tab on every linkable itemtype's own page (see
     * setup.php, Plugin::registerClass()/addtabon). Guarded to only fire for a genuinely linkable
     * $item (this method is invoked by GLPI core for every plugin class registered via addtabon,
     * regardless of which item is currently displayed) and behind the plugin's own read right,
     * same right as every other screen of this plugin.
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        // Issue #1329 : onglet « Risques » aussi sur les données métier (actifs supports).
        // Issue #1871 : et sur les zones et conduits IEC 62443.
        $itemtypes = array_merge(
            self::getLinkableItemtypes(),
            self::BUSINESS_DATA_ITEMTYPES,
            self::INDUSTRIAL_ITEMTYPES
        );
        if (!$item instanceof CommonDBTM || !in_array($item->getType(), $itemtypes, true)) {
            return '';
        }

        if (!Session::haveRight(self::$rightname, READ)) {
            return '';
        }

        $count = count(self::getRisksLinkedToItem($item->getType(), (int) $item->getID()));

        return self::createTabEntry(self::getTypeName(2), $count);
    }

    /**
     * Minimal read-only list (title + risk level badge, linked to the risk's own form): this
     * plugin registers no other reverse tab anywhere else (confirmed by inspecting every other
     * inc/*.class.php file), so there is no richer existing convention to match here, and the
     * "many risks per asset" cardinality this issue describes (issue #25, "panne électrique du
     * site") stays small enough that a full itemtype/list-search screen would be over-engineering
     * for what this issue actually asks for.
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : même contrôle
        // ici (revue de sécurité 2.11.0, trouvé par la matrice d'accès de bout en bout).
        if (!$item instanceof CommonDBTM || !Session::haveRight(self::$rightname, READ)) {
            return false;
        }
        $rows = [];
        foreach (self::getRisksLinkedToItem($item->getType(), (int) $item->getID()) as $risk) {
            $rows[] = [
                'url'        => self::getFormURLWithID($risk['id']),
                'title'      => $risk['title'],
                // Badge déjà échappé, rendu par Services\Ui\Badge.
                'level_html' => self::riskLevelBadge($risk['risk_level']),
            ];
        }
        // Issue #199 : onglet passé de PHP à Twig.
        TemplateRenderer::getInstance()->display('@grcmanager/risk_asset_tab.html.twig', ['risks' => $rows]);

        return true;
    }

    /**
     * GLPI Cron entry point, registered via CronTask::Register() in the plugin installer
     * (src/Install/Installer.php), same structure as the sibling plugin
     * glpi-vulnerability-manager's own cronSynchronize() entry points. Finds risks whose review
     * date has passed or is within the reminder window and raises a real GLPI Notification for
     * each (see ReviewReminderService, inc/notificationtargetrisk.class.php); the dashboard card
     * `grcmanager_risks_pending_review` (Sprint 1) already gives a permanent in-app signal
     * regardless of whether GLPI notifications are enabled; this cron adds the active, per-risk
     * one (email to the risk owner, when notifications are configured).
     *
     * @return int 0 if no risk was due, 1 otherwise
     */
    public static function cronReviewreminder(CronTask $task): int
    {
        $result = (new ReviewReminderService(self::class))->notify();

        $task->addVolume($result->getNotified());
        $task->log(sprintf(
            __('%d risk(s) awaiting review, %d notification(s) raised.', 'grcmanager'),
            $result->getDue(),
            $result->getNotified()
        ));

        return $result->getDue() > 0 ? 1 : 0;
    }

    /**
     * Libellé de l'action automatique dans la liste de GLPI.
     *
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === 'reviewreminder'
            ? ['description' => __('Reminds the owner of each risk whose review is due', 'grcmanager')]
            : [];
    }
}
