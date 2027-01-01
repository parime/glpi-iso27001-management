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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Grcmanager\Compat\RequirementChecker;

// GLPI does NOT autoload plugin src/ classes on its own (confirmed against a real GLPI 11
// instance by the sibling plugins of this same author, see docs/design/DEVELOPMENT_PLAN.md
// "Sprint 1"). `composer install --no-dev` must be run after cloning, and any release package
// must bundle vendor/, see .github/workflows/release.yml.
// Sans vendor/ (archive incomplète, clone sans `composer install --no-dev`), le plugin refuse de
// s'installer avec un message (check_prerequisites) au lieu d'une erreur fatale à chaque page.
if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    // Issue #293 : anciens noms PluginGrcmanagerX des classes passées dans src/.
    \GlpiPlugin\Grcmanager\Install\ItemtypeRenames::registerAliases();
    // Issue #658 : ancien espace de noms Compatibility\ (devenu Compat\), le temps d'une version.
    \GlpiPlugin\Grcmanager\Compat\LegacyNamespace::register();
}

define('PLUGIN_GRCMANAGER_VERSION', '2.127.0');
define('PLUGIN_GRCMANAGER_MIN_GLPI', '11.0.0');
// GLPI 11 and 12 from a single code base (see src/Compat/).
define('PLUGIN_GRCMANAGER_MAX_GLPI', '12.99.99');
// Relevé de 8.1.0 à 8.2.0 en v2.0.0 : exigence héritée du module Incidents de sécurité absorbé
// depuis glpi-security-incidents (ROADMAP.md "Version 2.0"), qui exigeait déjà PHP 8.2 minimum.
define('PLUGIN_GRCMANAGER_MIN_PHP', '8.2.0');

/**
 * Issue #876 : appelé par GLPI au démarrage, AVANT l'ouverture de la session (BootPlugins passe avant
 * SessionStart) ; plugin_init_grcmanager() vient trop tard pour déclarer une ressource sans état. Le
 * point d'entrée MCP est sans état, comme l'API de GLPI : aucun cookie de session lu ni envoyé, pas
 * de jeton CSRF (un client MCP n'est pas un navigateur) ; la page vérifie elle-même l'en-tête Origin
 * et s'authentifie par le jeton personnel MCP (McpToken).
 */
function plugin_grcmanager_boot(): void
{
    // Méthode absente des premières versions 11.0.x : garde conservée malgré l'analyse sur une version récente.
    // @phpstan-ignore function.alreadyNarrowedType
    if (method_exists(\Glpi\Http\SessionManager::class, 'registerPluginStatelessPath')) {
        \Glpi\Http\SessionManager::registerPluginStatelessPath('grcmanager', '#^/front/mcp\.php$#');
    }
}

/**
 * Called by GLPI on every page load once the plugin is active. Registers hooks.
 */
function plugin_init_grcmanager(): void
{
    global $PLUGIN_HOOKS, $CFG_GLPI;

    $PLUGIN_HOOKS['csrf_compliant']['grcmanager'] = true;

    if (!Plugin::isPluginActive('grcmanager')) {
        return;
    }

    // Issue #1600 : droits du plugin relus sans reconnexion (droit nouveau, ajouté ou retiré).
    \GlpiPlugin\Grcmanager\SessionRightsRefresh::apply();

    // Issue #1317 : un lien direct vers un onglet d'une fiche du plugin (`forcetab`) ouvrait
    // l'onglet principal ; le cœur range l'onglet demandé sous un autre type (voir TabLink).
    if (isset($_GET['forcetab'], $_SERVER['REQUEST_URI'])) {
        \GlpiPlugin\Grcmanager\TabLink::restoreForcedTab(
            (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH),
            $_GET['forcetab']
        );
    }

    // Issue #142, phase 2 : le flux iCal d'abonnement est lu par un agenda externe, sans session.
    // Seule page du plugin ainsi ouverte : elle s'authentifie elle-même par le jeton dédié au
    // calendrier (issue #664, CalendarToken ; voir front/compliancecalendar.ics.php).
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/compliancecalendar\.ics\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );
    // Issue #865, lot 2 : questionnaire du fournisseur par lien sécurisé, sans compte GLPI ; la page
    // s'autorise par le jeton du lien (SupplierEvaluationLink) et la fonction est désactivée par défaut.
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/supplierportal\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );
    // Issue #1445 : signalement d'un risque ou d'un incident par un fournisseur, sans compte GLPI ; la
    // page s'autorise par le jeton du lien (SupplierReport) et la fonction est désactivée par défaut.
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/supplierreport\.public\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );
    // Issue #874 : page de confiance publique, sans session ; désactivée par défaut, elle ne montre que
    // les éléments publiés et s'autorise par le jeton d'accès pour les éléments réservés (TrustCenterToken).
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/trustcenter\.public\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );
    // Issue #1441 : canal de signalement anonyme, sans session ; désactivé par défaut, il ne garde ni
    // adresse IP, ni navigateur, ni compte de l'auteur (WhistleblowChannel), débit limité, jeton CSRF.
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/whistleblowing\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );
    // Issue #876 : serveur MCP pour un assistant IA (lecture seule, désactivé par défaut), déclaré sans
    // état dans plugin_grcmanager_boot() ; la page s'authentifie par le jeton personnel MCP (McpToken).
    \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
        'grcmanager',
        '#^/front/mcp\.php$#',
        \Glpi\Http\Firewall::STRATEGY_NO_CHECK
    );

    // GLPI's own legacy `inc/{name}.class.php` autoloader (src/autoload/legacy-autoloader.php,
    // glpi_autoload()) only fires for a classname that itself STARTS WITH "Plugin" (or the PSR-4
    // namespace prefix) -- confirmed by reading that function directly. GLPI core's own rule-engine
    // convention (CommonITILObject::getRuleCollectionClassInstance(), `'Rule' . static::getType() .
    // 'Collection'`) always produces a name where "Plugin..." sits in the MIDDLE
    // ("RulePluginGrcmanagerSecurityIncidentCollection"), never at the start -- so for ANY plugin
    // exposing a custom CommonITILObject, its Rule/RuleCollection pair can never be reached by
    // either of glpi_autoload()'s two lookup paths, no matter where the files live. Every other
    // class in inc/ is named `PluginGrcmanagerXxx` and loads fine through that same autoloader;
    // only these two are structurally unreachable by it. Confirmed live: linking an asset to a
    // security incident fatals with "Collection class RulePluginGrcmanagerSecurityIncidentCollection
    // does not exists" without this explicit require, even though both classes already exist with
    // correct content. Deliberately here, not at this file's top level: `RuleCommonITILObject`
    // (the parent class) only exists inside a real GLPI Kernel boot, and setup.php is also
    // require_once'd standalone by SetupMenuRedefinitionTest (tests/Unit/) with no GLPI loaded at
    // all: a top-level require here would fatal that test with "Class RuleCommonITILObject not
    // found" (confirmed the hard way, first attempt at this fix).
    require_once __DIR__ . '/inc/rulesecurityincident.class.php';
    require_once __DIR__ . '/inc/rulesecurityincidentcollection.class.php';

    // Issue #951 : tables raccourcies des gabarits d'incident, inconnues de getItemTypeForTable().
    \GlpiPlugin\Grcmanager\Compat\ShortTableItemtypes::register();

    // Menu « GRC & Conformité » : un secteur de premier niveau dédié. Une clé de catégorie inconnue
    // des secteurs natifs fait créer par Html::generateMenuSession() (cœur de GLPI) une nouvelle
    // entrée de la barre latérale. \GlpiPlugin\Grcmanager\Menu, ancre sans table, est placée EN TÊTE
    // du secteur pour que son titre et son icône soient les siens et non ceux du premier écran
    // fonctionnel ; plugin_grcmanager_redefine_menus() retire ensuite sa ligne.
    //
    // Issue #1037 : chaque rubrique (une entrée de menu, ses autres écrans en sous-pages avec une
    // barre d'onglets commune et le fil d'Ariane « Rubrique > Page ») est déclarée dans son fichier
    // src/Navigation/Section/<X>Section.php : son secteur GLPI (menu du plugin, Assistance, Parc,
    // Gestion, Outils), sa place, son droit et ses sous-pages. Ce tableau n'est plus écrit à la main.
    // Les incidents de sécurité vivent ainsi dans le secteur Assistance, aux côtés des tickets.
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['grcmanager'] = \GlpiPlugin\Grcmanager\Navigation\Sections::menuToAdd();
    // Issue #247 : Html::header() ne charge la grille et les graphiques des tableaux de bord que
    // pour les pages déclarées ici (même mécanisme que Parc > Tableau de bord ; clé en minuscules).
    $CFG_GLPI['javascript']['grcmanager'][strtolower(\GlpiPlugin\Grcmanager\Dashboard::class)] = ['dashboard'];

    // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1) : le fichier joint
    // (PDF, Word...) d'une politique est stocké via le mécanisme natif GLPI Document/Document_Item,
    // jamais un système de stockage propre à ce plugin. Un CommonDBTM de plugin ne reçoit l'onglet
    // "Documents" que si son propre itemtype figure dans $CFG_GLPI['document_types'] (voir
    // src/Glpi/Asset/Capacity/HasDocumentsCapacity::enable(), qui fait exactement ce push pour les
    // actifs personnalisés dotés de la capacité "Documents", et src/autoload/CFG_GLPI.php pour la
    // liste figée des itemtypes cœur), en plus de l'appel explicite à
    // addStandardTab(Document_Item::class, ...) fait dans \GlpiPlugin\Grcmanager\Policy::defineTabs().
    // Sans cette ligne, l'onglet s'afficherait quand même (Document_Item::getTabNameForItem() ne
    // vérifie que Document::canView(), pas getItemtypesThatCanHave()), mais
    // Document::getItemtypesThatCanHave() - utilisée ailleurs dans GLPI core (API, nettoyage
    // polymorphe CommonDBTM::cleanDBonPurge()) - ignorerait cette politique.
    global $CFG_GLPI;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Policy::class;
    // Issue #1083 : annexes des plans de continuité et de reprise.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ContinuityPlan::class;
    // Issue #775, lot 2 : le texte d'une procédure d'exploitation peut être un article de la base de
    // connaissances, lié par l'onglet natif « Base de connaissances » (KnowbaseItem_Item), dans les
    // deux sens (depuis la procédure ou depuis l'article).
    $CFG_GLPI['kb_types'][] = \GlpiPlugin\Grcmanager\Policy::class;
    // Issue #375 : preuve de la réponse à une demande d'exercice des droits.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\DataSubjectRequest::class;
    // Issue #620 : pièces d'une violation de données (accusé de réception de l'autorité, avis du DPO...).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\DataBreach::class;
    // Issue #608 : analyse du contexte (étude, compte rendu d'entretien avec une partie intéressée).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ContextItem::class;
    // Issue #703 : documents et preuves d'une exigence NIS2 Italia - ACN (verbale, piano, registro).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\AcnRequirement::class;
    // Issue #599 : documents et preuves d'une mesure du ReCyF (procédures, plans, comptes rendus).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\RecyfRequirement::class;
    // Issue #1874 : preuves d'une mesure ENS (Espagne).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\EnsRequirement::class;
    // Issue #1882 : preuves (non Diffusion Restreinte) d'une règle II 901.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Ii901Requirement::class;
    // Issue #1882 : preuves d'une exigence du RGS.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\RgsRequirement::class;
    // Issue #1255 : documents et preuves d'une exigence NIS2 Portugal (DL n.º 125/2025).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Dl125Requirement::class;
    // Issue #1871 : preuves d'une exigence IEC 62443.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Iec62443Requirement::class;
    // Issue #1872 : preuves d'un critère BSI C5.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\C5Requirement::class;
    // Issue #1883 : preuves d'un objectif du programme CaRE (rapports, attestations, comptes rendus).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\CareObjective::class;
    // Issue #1870 : preuves d'une question TISAX / VDA ISA.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\TisaxRequirement::class;
    // Issue #1877 : preuves d'un point ISO/IEC 27035.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Iso27035Requirement::class;
    // Issue #1884 : preuves d'une exigence Cyber Essentials.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\CeRequirement::class;
    // Issue #1886 : preuves d'une mesure Swift CSCF.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\SwiftRequirement::class;
    // Issue #621 : preuves d'un système d'IA (classification, notice d'utilisation, analyse d'impact).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\AiSystem::class;
    // Issue #1892 : preuves d'un modèle (rapport de validation, licence) et d'un jeu de données d'IA.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\AiModel::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\AiDataset::class;
    // Issue #1867 : certificat, rapport ou attestation joint à une pièce de sécurité d'un fournisseur.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\SupplierCertification::class;
    // Issue #1809 : preuves d'un produit du Cyber Resilience Act (analyse de risque, tests, politique).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\CraProduct::class;
    // Issue #1903 : preuves d'une analyse de risque ciblée de PCI DSS (matrice de contrôle, tests, analyse signée).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\PciTra::class;
    // Issue #1876 : preuves d'un point ISO/IEC 27036.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Iso27036Requirement::class;
    // Issue #1893 : rapports des tests de résilience (DORA), attestation d'un TLPT ; réservés aux lecteurs de
    // la fiche (RestrictedDocument::onDocumentItemAdd()).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\DoraTest::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\DoraTlpt::class;
    // Issue #1901 : accord signé, pièces d'un rapport de service, compte rendu signé d'une revue.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ServiceAgreement::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ServiceReport::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ServiceReview::class;
    // Issue #544 : fichier d'origine d'un questionnaire client (classeur, PDF) et réponse envoyée.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\CustomerQuestionnaire::class;
    // Issue #547 : dossier d'homologation figé, décision signée sur papier, pièces du dossier.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Accreditation::class;
    // Issue #170 : validation signée d'une dérogation, analyse de risque jointe.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Waiver::class;
    // Issue #139 : feuille d'émargement, support et quiz d'une session de formation.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Training::class;
    // Issue #140 : pièces d'un audit interne et de ses constats.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Audit::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Nonconformity::class;
    // Issue #1866 : preuves d'une communication réalisée (compte rendu, courriel, support).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence::class;
    // Issue #1864 : pièces d'une modification du SMSI (étude, décision, plan de transition).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\IsmsChange::class;
    // Issue #113 : preuves des exigences du SMSI, même mécanisme.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\IsmsRequirement::class;
    // Issue #127 : preuves de l'évaluation d'un fournisseur (questionnaire signé, certificats).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\SupplierRisk::class;
    // Issue #126 : rapport PDF de clôture d'une revue des accès, sur la campagne et sur la mesure.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\AccessReview::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\Control::class;
    // Issue #142 : documents d'un evenement de conformite (rapport d'audit, de pentest...).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ComplianceEvent::class;
    // Issue #542 : dossiers préparatoires archivés et compte rendu de la revue de direction.
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\ManagementReview::class;
    // Issue #778 : photos et procès-verbaux d'une évaluation de la sécurité physique d'un site,
    // réservés aux lecteurs de l'évaluation (RestrictedDocument::onDocumentItemAdd()).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\PhysicalSecurityAssessment::class;
    // Issue #774 : fiche de poste signée d'une fonction, preuve d'une compétence déclarée (certificat,
    // diplôme), réservée aux lecteurs de la déclaration (RestrictedDocument::onDocumentItemAdd()).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\IsmsFunction::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\CompetenceDeclaration::class;
    // Issue #615 : preuves d'une évaluation de transfert hors EEE et d'un sous-traitant ultérieur,
    // réservées au droit du registre des traitements (RestrictedDocument::onDocumentItemAdd()).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\TransferAssessment::class;
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\SubProcessor::class;
    // Issue #1899 : pièces d'une communication de données (demande de l'autorité, accusé de réception),
    // réservées au même droit (RestrictedDocument::onDocumentItemAdd()).
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\DataDisclosure::class;
    // Echeances de conformite dans le planning GLPI de chaque responsable (lecture seule).
    $CFG_GLPI['planning_types'][] = \GlpiPlugin\Grcmanager\ComplianceEvent::class;

    // Sprint 2 (matrice de risque administrable, front/config.php) : reachable via
    // Configuration > Plugins > wrench icon on this plugin's row, same minimal-footprint pattern
    // as the sibling plugin glpi-vulnerability-manager's own remise-glpi-inspired Config screen
    // (its own setup.php notes it "likewise has no MENU_TOADD entry of its own"). Revisit with a
    // dedicated menu entry only if a later sprint makes this screen something used daily rather
    // than an occasional admin setting.
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['grcmanager'] = 'front/config.php';

    // Issue #1026 : classes bg-X-subtle / text-X-emphasis des couleurs nommées de Tabler (orange,
    // blue, green...), absentes de GLPI et de Tabler. Chargée sur toutes les pages, car les badges
    // GRC apparaissent aussi dans les onglets des fiches du cœur (tickets, actifs...).
    // Issue #1832 : croix de sécurité et histogramme du tableau QRQC d'équipe.
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['grcmanager'] = [
        'css/grcmanager.css',
        'css/grcmanager-a11y.css',
        'css/grcmanager-qrqc.css',
    ];
    // Issue #1076 : messages annoncés aux lecteurs d'écran (zones role=status et role=alert, filtres
    // des listes), sur toutes les pages pour les onglets GRC des fiches du cœur.
    // Issue #1949 : onglet courant visible dans une barre d'onglets qui défile.
    // Page de configuration : sommaire de l'onglet et retour sur le bloc enregistré.
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['grcmanager'] = [
        'js/grcmanager-a11y.js',
        'js/grcmanager-tabs.js',
        'js/grcmanager-config.js',
        // Question posée avant une suppression (attribut data-grc-confirm).
        'js/grcmanager-actions.js',
    ];

    // Issue #25 (lien registre de risques <-> actifs GLPI/CMDB) : onglet "Risques" en lecture
    // seule sur la fiche de chaque actif potentiellement lié (voir
    // \GlpiPlugin\Grcmanager\Risk::getTabNameForItem()/displayTabContentForItem()), même mécanisme
    // Plugin::registerClass()/addtabon que le plugin jumeau assetsign-glpi pour ses propres
    // onglets (voir son setup.php).
    //
    // Issue #88 : cette liste utilisait auparavant LinkableItemtypes::DEFAULT_ITEMTYPES (fixe),
    // ce qui privait tout actif personnalisé créé par un autre plugin (Configuration-glpi-auto :
    // Vehicule, Serveur, Local...) de cet onglet sur sa propre fiche, même si le lien
    // registre-de-risques/actif restait fonctionnel depuis le formulaire du risque lui-même.
    // \GlpiPlugin\Grcmanager\Risk::getLinkableItemtypes() interroge déjà directement la table SQL
    // glpi_assets_assetdefinitions (voir son docblock) plutôt que
    // Glpi\Asset\AssetDefinitionManager::getInstance()->getDefinitions() (qui renverrait un
    // tableau vide ici : ce hook s'exécute pendant le listener InitializePlugins, avant
    // CustomObjectsBoot) : exactement le même contournement, déjà éprouvé en production, que
    // Config::getAllManageableItemtypes() du plugin jumeau assetsign-glpi, qui l'appelle lui
    // aussi directement depuis son propre plugin_init() pour construire ses listes d'addtabon.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Risk::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\Risk::getLinkableItemtypes(),
    ]);

    // Issue #26 (classification Confidentialité/Intégrité/Disponibilité des actifs) : même
    // mécanisme qu'immédiatement ci-dessus pour l'onglet "Risques" de l'issue #25 (voir son
    // commentaire, y compris pour le correctif de l'issue #88), un second onglet indépendant sur
    // la fiche de chaque actif liable pour consulter/éditer sa classification C/I/D (voir
    // \GlpiPlugin\Grcmanager\AssetClassification::getTabNameForItem()/displayTabContentForItem()).
    // Issue #377, troisième étape : aussi sur les applications, instances de bases de données et
    // fournisseurs, pour leur RTO et leur RPO.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\AssetClassification::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\AssetClassification::getItemtypes(),
    ]);

    // Issue #777 : onglet « Développement sécurisé » des applications, et « Validation sécurité de
    // mise en production » des changements liés à une application.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ApplicationSecurity::class, ['addtabon' => [Appliance::class]]);
    // Issue #869 : onglet « SBOM et VEX » des applications (nomenclatures et déclarations VEX).
    // Issue #1443 : même onglet sur la fiche du fournisseur (SBOM et VEX reçus).
    Plugin::registerClass(
        \GlpiPlugin\Grcmanager\ProductSbom::class,
        ['addtabon' => [Appliance::class, Supplier::class]]
    );
    // Issue #858 : onglet « Sécurité du code » des applications (alertes GitHub et GitLab, lecture seule).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CodeSecurity::class, ['addtabon' => [Appliance::class]]);
    // Issue #1688 : onglet « Analyse des menaces » des applications (grille STRIDE).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ThreatModel::class, ['addtabon' => [Appliance::class]]);
    // Issue #622 : onglet « Usage autorisé » des applications, et « Applications autorisées » des préférences.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ApprovedApplication::class, [
        'addtabon' => [Appliance::class, Preference::class],
    ]);
    // Issue #1900 : onglet « Disponibilité et capacité » des applications (services, ISO/IEC 20000-1).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ServiceAssurance::class, ['addtabon' => [Appliance::class]]);
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ReleaseValidation::class, ['addtabon' => [Change::class]]);

    // Issue #145 : onglet « Validités des preuves » sur les éléments dont les documents prouvent
    // quelque chose pour une durée limitée (mesures, risques fournisseurs, audits, politiques).
    // Issue #170 : onglet « Dérogations » sur les actifs, les mesures et les politiques.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Waiver::class, [
        'addtabon' => array_merge(
            \GlpiPlugin\Grcmanager\Risk::getLinkableItemtypes(),
            [\GlpiPlugin\Grcmanager\Control::class, \GlpiPlugin\Grcmanager\Policy::class]
        ),
    ]);

    // Issue #160, phase 2 : onglet « Vulnérabilités » sur les éléments qui portent des logiciels.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ParkVulnerability::class, [
        'addtabon' => $CFG_GLPI['software_types'] ?? ['Computer'],
    ]);

    // Issue #375 : onglet « Registre des traitements » sur les applications, logiciels, bases de
    // données, fournisseurs et actifs cités par une fiche (droit dédié du registre RGPD).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ProcessingActivity::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\ProcessingActivity::getTabItemtypes(),
    ]);

    // Issue #183 : onglet « Expositions à des fuites de données » sur la fiche de l'utilisateur (registre
    // sensible), et clé d'API Have I Been Pwned chiffrée par GLPI (configuration sécurisée).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\BreachExposure::class, ['addtabon' => [User::class]]);
    // Issue #1225 : onglet « Sensibilisation (Mantra) » sur la fiche de l'utilisateur.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\MantraAwareness::class, ['addtabon' => [User::class]]);
    // Issue #707 : jeton d'API SentinelOne, chiffré de la même façon ; #852 : secret de
    // l'application Microsoft Graph (couverture MFA) ; #836 : jeton d'API Zabbix.
    $PLUGIN_HOOKS[Hooks::SECURED_CONFIGS]['grcmanager'] = array_merge(
        \GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorConfig::SECURED,
        \GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig::SECURED,
        // Issue #850 : secret du client d'API de Sophos Central.
        \GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig::SECURED,
        // Issue #850 : mot de passe du compte API d'ESET PROTECT (ESET Connect).
        \GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig::SECURED,
        // Issue #850 : secret du client d'API de CrowdStrike Falcon.
        \GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig::SECURED,
        // Issue #1918 : clé d'API de Trend Vision One.
        \GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig::SECURED,
        \GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig::SECURED,
        \GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig::SECURED,
        \GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig::SECURED,
        \GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig::SECURED,
        // Issue #838 : mot de passe du compte de lecture de Veeam Backup & Replication.
        \GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig::SECURED,
        // Issue #842 : clé d'API d'Uptime Kuma (lecture de /metrics).
        \GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig::SECURED,
        // Issue #924 : secrets de lecture de Graylog, d'Elastic ou d'OpenSearch et de Splunk.
        \GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig::SECURED,
        // Issue #858 : jetons de lecture des alertes de sécurité du code (GitHub, GitLab).
        \GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig::SECURED,
        // Issue #859 : secret de la clé d'API d'organisation de Bitwarden (lecture des membres).
        \GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig::SECURED,
        // Issue #1225 : secret du client de l'API publique de Mantra (sensibilisation).
        \GlpiPlugin\Grcmanager\Services\Training\MantraConfig::SECURED,
        // Issue #840 : secret du jeton Proxmox VE et mot de passe du compte vCenter (lecture seule).
        \GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig::SECURED,
        // Issue #1442 : clé d'API de l'équipe Dependency-Track (lecture seule).
        \GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig::SECURED,
        // Issue #1480 : clé d'accès et clé secrète de l'API de Tenable Security Center (lecture seule).
        \GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig::SECURED
    );
    // Issue #1635 : secret de chaque connexion de virtualisation, chiffré par GLPIKey dans sa table ;
    // déclaré pour que la commande de changement de clé de GLPI le rechiffre.
    $PLUGIN_HOOKS[Hooks::SECURED_FIELDS]['grcmanager'] =
        \GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections::SECURED_FIELDS;
    // Issue #836 : onglet « Supervision Zabbix » sur les ordinateurs, les matériels réseau et les
    // processus métier (lecture seule).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ZabbixMonitoring::class, [
        'addtabon' => [Computer::class, NetworkEquipment::class, \GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);

    // Issue #169 : onglet « Rapport post-incident » sur les incidents de sécurité.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SecurityIncidentPostMortem::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class],
    ]);
    // Issue #1894 : onglet « Classification DORA » sur les incidents de sécurité (référentiel DORA activé).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\DoraClassification::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class],
    ]);
    // Issue #843 : onglet « Contrôleur de gestion » sur les ordinateurs (iLO, iDRAC, XClarity, IPMI),
    // lecture seule.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ServerManagement::class, ['addtabon' => ['Computer']]);
    // Mot de passe des contrôleurs de gestion, chiffré par GLPIKey dans sa table : déclaré pour que la
    // commande de changement de clé de GLPI le rechiffre. Ajouté aux colonnes déjà déclarées.
    $PLUGIN_HOOKS[Hooks::SECURED_FIELDS]['grcmanager'] = array_merge(
        (array) ($PLUGIN_HOOKS[Hooks::SECURED_FIELDS]['grcmanager'] ?? []),
        \GlpiPlugin\Grcmanager\ServerManagement::SECURED_FIELDS,
        // Issue #1797 : clé d'API de chaque connexion SentinelOne (rechiffrée par security:change_key).
        \GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections::SECURED_FIELDS
    );
    // Issue #840 : onglet « Virtualisation » des ordinateurs (VM lues dans Proxmox VE et vCenter, hôte),
    // lecture seule, affiché quand un hyperviseur est configuré.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Virtualization::class, ['addtabon' => ['Computer']]);
    // Issue #1691 : onglet « Biens confiés » des éléments du parc et des fournisseurs (ISO 9001, 8.5.3).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\EntrustedProperty::class, [
        'addtabon' => array_merge(\GlpiPlugin\Grcmanager\EntrustedProperty::ITEMTYPES, [Supplier::class]),
    ]);
    // Issue #1507 (lot 4) : onglet « Étalonnage » des matériels (équipements de mesure, ISO 9001, 7.1.5).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CalibrationPlan::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\CalibrationPlan::ITEMTYPES,
    ]);
    // Issue #1507 (lot 5) : onglet « Éléments de sortie non conformes » des non-conformités liées.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\NonconformingOutput::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Nonconformity::class],
    ]);
    // Issue #1690 : onglet « Conception et développement » des projets GLPI (ISO 9001, 8.3).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\DesignProject::class, [
        'addtabon' => ['Project'],
    ]);
    // Issue #1039 : onglet « Fin de vie constructeur » des fiches de modèles de matériel (ComputerModel,
    // MonitorModel, NetworkEquipmentModel…), sorti de la page de configuration.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\HardwareModelEol::class, [
        'addtabon' => array_keys(\GlpiPlugin\Grcmanager\HardwareModelEol::modelItemtypes()),
    ]);
    // Issue #837 : onglet « Sécurité 360° » des ordinateurs et matériels réseau (sources du registre
    // src/Feature/, lecture seule).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\AssetSecurity360::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\AssetSecurity360::ITEMTYPES,
    ]);
    // Issue #843, lot 2 : onglet « Comptes des contrôleurs de serveurs » des campagnes de revue des accès.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\AccessReviewBmcAccount::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\AccessReview::class],
    ]);
    // Issue #1269 : onglet « Comptes des plateformes de conteneurs » des campagnes de revue des accès
    // (affiché seulement avec le plugin Inventaire Docker, ou si des comptes sont déjà figés).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\AccessReviewContainerAccount::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\AccessReview::class],
    ]);
    // Issue #859 : onglet « Comptes à privilèges » des campagnes de revue des accès (coffre-fort).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PrivilegedVault::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\AccessReview::class],
    ]);
    // Issue #620 : onglet « Violation de données personnelles » de l'incident qualifié de violation.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\DataBreach::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class],
    ]);
    // Issue #1899 : onglet « Communications de données » du ticket (demande d'une autorité), pour les
    // seuls profils qui ont le droit « Protection des données personnelles ».
    Plugin::registerClass(\GlpiPlugin\Grcmanager\DataDisclosure::class, [
        'addtabon' => ['Ticket'],
    ]);
    // Issue #771 : onglet « Contacts officiels » des incidents et des violations de données.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\OfficialContact::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class, \GlpiPlugin\Grcmanager\DataBreach::class],
    ]);
    // Issue #771, lot 2 : onglet « Prises de contact tracées » de la fiche d'un contact officiel.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\OfficialContactNotification::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\ContextItem::class],
    ]);
    // Issue #616 : onglet « Communication de crise » des incidents et des violations de données.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CrisisCommunication::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class, \GlpiPlugin\Grcmanager\DataBreach::class],
    ]);
    // Issue #776 : onglet « Scénarios de crise » des processus métier.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CrisisScenario::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);
    // Issue #1083 : onglet « Plans de continuité et de reprise » des processus métier.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ContinuityPlan::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);
    // Issue #1897 : onglet « Alertes de crise » des plans de continuité.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CrisisAlert::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\ContinuityPlan::class],
    ]);
    // Issue #185 : onglet « Cellule de crise » de l'incident.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CrisisExercise::class, [
        'addtabon' => [PluginGrcmanagerSecurityIncident::class],
    ]);

    // Issue #171 : onglet « Effet domino » sur les risques, risques fournisseurs et incidents.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CausalLink::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\CausalLink::getLinkableItemtypes(),
    ]);
    // Issue #177 : onglet « Impact d'une panne » sur les actifs.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ImpactAnalysis::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\Risk::getLinkableItemtypes(),
    ]);
    // Issue #1200 : onglet « Risques traités » sur le projet GLPI, la politique et la procédure
    // d'exploitation qui sont des éléments d'un plan de traitement.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskTreatmentItem::class, [
        'addtabon' => ['Project', \GlpiPlugin\Grcmanager\Policy::class],
    ]);
    // Issue #1869 : onglet « Veille réglementaire » d'une obligation ; pièces d'une évolution réglementaire.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RegulatoryChange::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\ComplianceObligation::class],
    ]);
    $CFG_GLPI['document_types'][] = \GlpiPlugin\Grcmanager\RegulatoryChange::class;
    // Issue #1868 : onglet « Sécurité » de la fiche Projet (mesure A.5.8).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ProjectSecurity::class, ['addtabon' => ['Project']]);

    // Issue #1082 : onglet « Cartographie du SI » sur les ordinateurs, matériels réseau et processus.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Cartography::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\Cartography::tabItemtypes(),
    ]);

    // Issue #377 : onglet « Processus métier » sur les éléments dont un processus peut dépendre
    // (applications et instances de bases de données du cœur, actifs, fournisseurs), et onglets
    // « BIA » et « Dépendances » du processus.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\BusinessProcessItem::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\BusinessProcessItem::getItemtypes(),
    ]);

    // Issue #1329 : onglet « Données métier » du processus (données qu'il crée, modifie ou lit), et
    // onglet « Données métier » des éléments qui en stockent ou en traitent (seulement s'il y en a).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\BusinessDataProcess::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);
    Plugin::registerClass(\GlpiPlugin\Grcmanager\BusinessDataItem::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\BusinessDataItem::getItemtypes(),
    ]);

    // Issue #1873 : objets cibles d'IT-Grundschutz où figure l'élément (onglet montré seulement s'il y en a).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\GrundschutzObjectItem::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\GrundschutzObjectItem::itemtypes(),
    ]);

    // Issue #1896 : onglet « Ressources de reprise » du processus (niveau minimal d'activité, ressources).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RecoveryResource::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);

    // Issue #540 : onglet « Registre DORA » des fournisseurs (prestataires TIC), des contrats (accords
    // contractuels) et des processus métier (fonctions soutenues), si le référentiel DORA est activé.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\DoraRegister::class, [
        'addtabon' => [Supplier::class, Contract::class, \GlpiPlugin\Grcmanager\BusinessProcess::class],
    ]);

    // Issue #1040 : onglet « Sécurité » de la fiche Fournisseur (risques, évaluations, réévaluation).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SupplierSecurityTab::class, ['addtabon' => [Supplier::class]]);
    // Issue #1507 (lot 7) : onglet « Qualité » des fournisseurs (évaluation sur les critères qualité,
    // ISO 9001 8.4), à côté de l'onglet « Sécurité » ; proposé seulement avec ISO 9001 active.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SupplierQualityEvaluation::class, [
        'addtabon' => [Supplier::class],
    ]);
    // Issue #1529 (lot C) : onglet « Normes » des objets communs à plusieurs normes.
    Plugin::registerClass(
        \GlpiPlugin\Grcmanager\ItemStandardTab::class,
        ['addtabon' => \GlpiPlugin\Grcmanager\ItemStandard::ITEMTYPES]
    );
    // Issue #1445 : onglet « Signalements du fournisseur » (lien sécurisé et déclarations reçues),
    // montré seulement quand la fonction est activée.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SupplierReport::class, ['addtabon' => [Supplier::class]]);

    // Issue #875 : onglet « Posture externe » de l'évaluation d'un fournisseur (lecture passive).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SupplierPosture::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\SupplierEvaluation::class],
    ]);

    // Issue #164 : onglet « Couverture des preuves » sur les mesures et les exigences du SMSI.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CoverageRule::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Control::class, \GlpiPlugin\Grcmanager\IsmsRequirement::class],
    ]);

    // Issue #608, lot 2 : onglet « Contexte de l'organisation » des risques, obligations et mesures
    // (enjeux et parties intéressées qui les citent).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ContextItem::class, [
        'addtabon' => array_values(\GlpiPlugin\Grcmanager\ContextItem::LINK_FIELDS),
    ]);

    // Issue #380 : onglet « Tests d'efficacité » des mesures de l'Annexe A.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ControlTest::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Control::class],
    ]);
    // Issue #1440 : onglet « Tests automatiques » des mesures (règle sur un indicateur, historique).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ControlAutoTest::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Control::class],
    ]);

    Plugin::registerClass(\GlpiPlugin\Grcmanager\Evidence::class, [
        'addtabon' => \GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity::ITEMTYPES,
    ]);

    // Issue #128 : qualifier un ticket en incident de sécurité (onglet sur les deux objets) ; les
    // liens disparaissent avec le ticket ou l'incident supprimé définitivement.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SecurityIncidentTicket::class, [
        'addtabon' => ['Ticket', PluginGrcmanagerSecurityIncident::class],
    ]);
    // Issue #372 : onglet « Incidents de sécurité » des autres éléments liés, avec « Déclarer un
    // incident » (le ticket garde le sien ci-dessus) ; sur l'incident, « Autres éléments liés ».
    Plugin::registerClass(\GlpiPlugin\Grcmanager\SecurityIncidentLinkedItem::class, [
        'addtabon' => array_merge(
            \GlpiPlugin\Grcmanager\SecurityIncidentLinkedItem::ITEMTYPES,
            [PluginGrcmanagerSecurityIncident::class]
        ),
    ]);
    // Issue #139 : « Mes formations » dans les préférences (résultats et copies de quiz de
    // l'utilisateur, sans droit sur le plugin).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\TrainingQuiz::class, ['addtabon' => [Preference::class]]);
    // Issue #535 : « Politiques à lire », dans les préférences de chaque utilisateur.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PolicyAcknowledgement::class, ['addtabon' => [Preference::class]]);
    // Issue #1783 : « Mes politiques », juste après « Politiques à lire » (lecture seule, sans droit).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PolicyLibrary::class, ['addtabon' => [Preference::class]]);
    // Issue #1783 (lot 4) : journal de consultation d'une politique, lu par les gestionnaires.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PolicyConsultation::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Policy::class],
    ]);
    // Issue #879 : onglets « Mesures couvertes » d'une politique et « Textes de référence » d'une mesure.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PolicyCoverage::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Policy::class, \GlpiPlugin\Grcmanager\Control::class],
    ]);
    // Issue #546 : fiche de conformité sécurité, sur chaque utilisateur et dans ses préférences.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PersonnelCompliance::class, [
        'addtabon' => [User::class, Preference::class],
    ]);
    // Issue #778 : onglet « Sécurité physique » des lieux de GLPI (évaluations du site).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PhysicalSecurityAssessment::class, [
        'addtabon' => [Location::class],
    ]);
    // Issue #872 : « Mes signalements de risques » dans les préférences (toute session), et sur chaque
    // risque les signalements qui l'ont créé ou lui ont été rattachés (lecture du registre).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ReportedRisk::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class, Preference::class],
    ]);
    // Issue #1398 : « Mes abonnements aux services » dans les préférences (toute session), quand les
    // abonnements à l'état des services sont activés.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\ServiceStatusSubscription::class, [
        'addtabon' => [Preference::class],
    ]);
    // Issue #871 : trajectoire projetée du risque, d'après les échéances de son plan de traitement.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskTrajectory::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class],
    ]);
    // Issue #621 : onglet « Systèmes d'IA » des logiciels, applications et fournisseurs.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\AiSystem::class, [
        'addtabon' => array_values(\GlpiPlugin\Grcmanager\AiSystem::ASSET_FIELDS),
    ]);
    // Issue #1809 : onglet « Cyber Resilience Act » des applications et des logiciels.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CraProduct::class, [
        'addtabon' => array_values(\GlpiPlugin\Grcmanager\CraProduct::ASSET_FIELDS),
    ]);
    // Issue #544 : onglet « Questionnaires clients » (historique) des fournisseurs et des entités.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CustomerQuestionnaire::class, [
        'addtabon' => [Supplier::class, Entity::class],
    ]);
    // Issue #547 : onglet « Homologation » des applications (dossiers d'homologation de sécurité).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Accreditation::class, ['addtabon' => [Appliance::class]]);
    // Issue #1183 : onglet « Événements de perte » du risque (historique, cotation suggérée) et de
    // l'incident de sécurité (report dans la base sans double saisie).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\LossEvent::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class, PluginGrcmanagerSecurityIncident::class],
    ]);
    // Issue #541 : onglet « Estimation financière » du risque (affiché si l'estimation est activée).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskFinancialEstimate::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class],
    ]);
    // Issue #1865 : onglet « Ressources » du risque (coût et charge de ses actions) et de la mesure.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\IsmsResourceTab::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class, \GlpiPlugin\Grcmanager\Control::class],
    ]);
    // Issue #880 : onglet « MITRE ATLAS » du risque (affiché si le catalogue est activé).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskAtlasTechnique::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class],
    ]);
    // Issue #885 : onglet « Validation de la cotation » du risque (validation active ou historique).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskRatingRequest::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class],
    ]);
    // Issue #1444 : onglet « Risque résiduel proposé » du risque.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\RiskResidualSuggestion::class, [
        'addtabon' => [\GlpiPlugin\Grcmanager\Risk::class],
    ]);
    // Issue #604 : « Mes simulations d'hameçonnage » dans les préférences (ses propres résultats).
    Plugin::registerClass(\GlpiPlugin\Grcmanager\PhishingResult::class, ['addtabon' => [Preference::class]]);
    // Issue #774 : compétences d'une personne, sur chaque utilisateur et dans ses préférences.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\CompetenceMatrix::class, [
        'addtabon' => [User::class, Preference::class],
    ]);
    // Issue #1511 : le droit de signalement en libre-service vaut aussi pour les profils de
    // l'interface simplifiée. Sans cette déclaration, GLPI (Profile::cleanProfile()) retire de leur
    // session tout droit qui n'est pas dans sa liste : un profil Self-Service ne pourrait jamais
    // signaler, même avec le droit coché.
    if (!in_array(\GlpiPlugin\Grcmanager\Install\Installer::REPORT_RISK_RIGHT, Profile::$helpdesk_rights, true)) {
        Profile::$helpdesk_rights[] = \GlpiPlugin\Grcmanager\Install\Installer::REPORT_RISK_RIGHT;
    }
    // Issue #538 : dans l'interface simplifiée, une entrée « GRC Manager » mène l'auditeur à son
    // espace (accès en vigueur à un audit), ou la personne à ses demandes de preuves en attente.
    if (Session::getCurrentInterface() === 'helpdesk') {
        $helpdeskEntry = \GlpiPlugin\Grcmanager\AuditorAccess::helpdeskMenuEntry();
        if ($helpdeskEntry !== null) {
            $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY]['grcmanager'] = $helpdeskEntry;
            $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY_ICON]['grcmanager']
                = \GlpiPlugin\Grcmanager\AuditorAccess::getIcon();
        }
    }
    // Types proposés dans les fiches de Configuration > Notifications (notification et modèle). Sans cette
    // déclaration, GLPI laisse le champ « Type » vide et refuse l'enregistrement : la notification ne peut
    // être ni activée ni modifiée. Toute nouvelle notification du plugin ajoute ici le type de son objet
    // (contrôlé par NotificationTypesDeclaredTest).
    foreach (
        [
            PluginGrcmanagerSecurityIncident::class,
            \GlpiPlugin\Grcmanager\AccessReview::class,
            \GlpiPlugin\Grcmanager\Audit::class,
            \GlpiPlugin\Grcmanager\AuditEvidenceRequest::class,
            \GlpiPlugin\Grcmanager\BackupAlert::class,
            \GlpiPlugin\Grcmanager\BreachExposure::class,
            \GlpiPlugin\Grcmanager\BusinessProcess::class,
            \GlpiPlugin\Grcmanager\CalibrationPlan::class,
            \GlpiPlugin\Grcmanager\CompetenceGapAlert::class,
            \GlpiPlugin\Grcmanager\ComplianceEvent::class,
            \GlpiPlugin\Grcmanager\ComplianceObligation::class,
            \GlpiPlugin\Grcmanager\ContextItem::class,
            \GlpiPlugin\Grcmanager\ContinuityPlan::class,
            \GlpiPlugin\Grcmanager\Control::class,
            \GlpiPlugin\Grcmanager\CrisisAlert::class,
            \GlpiPlugin\Grcmanager\DataBreach::class,
            \GlpiPlugin\Grcmanager\DataSubjectRequest::class,
            \GlpiPlugin\Grcmanager\DoraTlpt::class,
            \GlpiPlugin\Grcmanager\Evidence::class,
            \GlpiPlugin\Grcmanager\EvidencePackRun::class,
            \GlpiPlugin\Grcmanager\IncidentAccessWatch::class,
            \GlpiPlugin\Grcmanager\IsmsChange::class,
            \GlpiPlugin\Grcmanager\LicenseExpiryAlert::class,
            \GlpiPlugin\Grcmanager\NonconformingOutput::class,
            \GlpiPlugin\Grcmanager\Nonconformity::class,
            \GlpiPlugin\Grcmanager\PersonalDigest::class,
            \GlpiPlugin\Grcmanager\PersonnelCompliance::class,
            \GlpiPlugin\Grcmanager\PhysicalSecurityAssessment::class,
            \GlpiPlugin\Grcmanager\Policy::class,
            \GlpiPlugin\Grcmanager\PolicyVersion::class,
            \GlpiPlugin\Grcmanager\ReadinessAlert::class,
            \GlpiPlugin\Grcmanager\ReportedRisk::class,
            \GlpiPlugin\Grcmanager\ResponsibilityAcknowledgement::class,
            \GlpiPlugin\Grcmanager\Risk::class,
            \GlpiPlugin\Grcmanager\RiskIndicator::class,
            \GlpiPlugin\Grcmanager\RiskTreatmentAction::class,
            \GlpiPlugin\Grcmanager\ServiceStatus::class,
            \GlpiPlugin\Grcmanager\SoaVersion::class,
            \GlpiPlugin\Grcmanager\SupplierRisk::class,
            \GlpiPlugin\Grcmanager\Training::class,
            \GlpiPlugin\Grcmanager\VulnerabilityDigest::class,
            \GlpiPlugin\Grcmanager\Waiver::class,
            \GlpiPlugin\Grcmanager\WhistleblowReport::class,
            // Issue #2017 : rapports de tests de sécurité non lus dans un dossier surveillé.
            \GlpiPlugin\Grcmanager\ScanFolder::class,
            \GlpiPlugin\Grcmanager\ConnectorAlert::class,
        ] as $notifiedItemtype
    ) {
        Plugin::registerClass($notifiedItemtype, ['notificationtemplates_types' => true]);
    }
    // Onglet « GRC Manager » des profils : attribuer les droits du plugin sans passer par la base.
    Plugin::registerClass(\GlpiPlugin\Grcmanager\Profile::class, ['addtabon' => [Profile::class]]);
    // Issue #141 : le ticket créé par le ticket récurrent d'une revue devient son ticket en cours ;
    // sa résolution date la revue (\GlpiPlugin\Grcmanager\PeriodicReview::onTicketAdd()/onTicketUpdate()).
    // Issue #140 : un document joint à un audit, ou à un constat d'audit, est réservé à l'équipe
    // de l'audit (\GlpiPlugin\Grcmanager\RestrictedDocument::onDocumentItemAdd()).
    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['grcmanager'] = [
        'Ticket'        => 'plugin_grcmanager_periodic_review_ticket_add',
        'Document_Item' => 'plugin_grcmanager_restricted_document_item_add',
    ];
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['grcmanager'] = [
        'Ticket'   => 'plugin_grcmanager_periodic_review_ticket_update',
        'Document' => 'plugin_grcmanager_evidence_document_update',
        // Issue #862 (lot 3) : un Problème résolu repasse en Opérationnel les services qui lui sont
        // liés, si le réglage le demande (\GlpiPlugin\Grcmanager\ServiceStatus::onProblemUpdate()).
        'Problem'  => 'plugin_grcmanager_service_status_problem_update',
    ];
    // Issue #371 : journal d'audit chaîné des incidents de sécurité et de ce qui leur est rattaché.
    foreach (\GlpiPlugin\Grcmanager\Services\Incident\AuditedItems::ITEMTYPES as $auditedItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_ADD]['grcmanager'][$auditedItemtype] ??= 'plugin_grcmanager_audit_add';
        $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['grcmanager'][$auditedItemtype] ??= 'plugin_grcmanager_audit_update';
        $PLUGIN_HOOKS[Hooks::ITEM_DELETE]['grcmanager'][$auditedItemtype] = 'plugin_grcmanager_audit_delete';
        $PLUGIN_HOOKS[Hooks::ITEM_RESTORE]['grcmanager'][$auditedItemtype] = 'plugin_grcmanager_audit_restore';
    }
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'] = [
        'Ticket'                                => 'plugin_grcmanager_purge_security_incident_links',
        PluginGrcmanagerSecurityIncident::class => 'plugin_grcmanager_purge_security_incident_links',
        'Document'                              => 'plugin_grcmanager_forget_restricted_document',
        // Issue #540 : un contrat supprimé définitivement quitte le registre DORA (les fournisseurs
        // passent par les rappels ci-dessous, qui oublient aussi leurs champs DORA).
        'Contract'                              => 'plugin_grcmanager_forget_dora_item',
        // Issue #1889 : un système d'IA supprimé définitivement emporte ses évaluations d'impact.
        \GlpiPlugin\Grcmanager\AiSystem::class  => 'plugin_grcmanager_forget_ai_system',
        // Issue #777 : un changement supprimé définitivement emporte sa validation de mise en production.
        'Change'                                => 'plugin_grcmanager_forget_release_validation',
        // Issue #1826 : un utilisateur supprimé définitivement emporte son journal de consultation
        // des politiques (données personnelles).
        'User'                                  => 'plugin_grcmanager_forget_user',
    ];
    // Issue #1878 : la grille des risques part avec son système d'IA. Rappel AVANT suppression : le rappel
    // ITEM_PURGE n'accepte qu'une fonction par type d'objet.
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_PURGE]['grcmanager'][\GlpiPlugin\Grcmanager\AiSystem::class]
        = 'plugin_grcmanager_forget_ai_system_risks';
    // Issue #1200 : un projet supprimé définitivement quitte les plans de traitement des risques
    // (les textes de la bibliothèque passent par Policy::cleanDBonPurge()).
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager']['Project'] = 'plugin_grcmanager_forget_treatment_item';
    foreach (\GlpiPlugin\Grcmanager\Services\Incident\AuditedItems::ITEMTYPES as $auditedItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$auditedItemtype] ??= 'plugin_grcmanager_audit_purge';
    }
    // Issue #377 : un élément supprimé définitivement n'est plus une dépendance d'un processus métier.
    foreach (\GlpiPlugin\Grcmanager\BusinessProcessItem::getItemtypes() as $processItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$processItemtype]
            ??= 'plugin_grcmanager_forget_business_process_item';
    }
    // Issue #375 : ni cité par le registre des traitements. En dernier : un seul rappel par type, et
    // ceux déjà posés ci-dessus oublient aussi ces liens (ProcessingActivity::forgetItem()).
    foreach (\GlpiPlugin\Grcmanager\ProcessingActivity::getTabItemtypes() as $processingItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$processingItemtype]
            ??= 'plugin_grcmanager_forget_processing_activity_item';
    }
    // Issue #1507 : un matériel supprimé définitivement emporte son plan d'étalonnage, et un élément lié à
    // un élément de sortie non conforme n'y est plus lié. Les rappels déjà posés ci-dessus le font aussi.
    foreach (
        array_merge(
            \GlpiPlugin\Grcmanager\CalibrationPlan::ITEMTYPES,
            \GlpiPlugin\Grcmanager\NonconformingOutput::ITEMTYPES,
            // Issue #1507 (lot 7) : un fournisseur supprimé définitivement emporte ses évaluations qualité.
            [Supplier::class]
        ) as $qualityItemtype
    ) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$qualityItemtype] ??= 'plugin_grcmanager_forget_quality_item';
    }
    // Issue #1691 : un élément du parc supprimé définitivement n'est plus lié à un bien confié (les
    // rappels déjà posés pour ces types appellent aussi plugin_grcmanager_forget_quality_item, sauf
    // celui des documents, qui oublie lui-même le lien).
    foreach (\GlpiPlugin\Grcmanager\EntrustedProperty::ITEMTYPES as $entrustedItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$entrustedItemtype] ??= 'plugin_grcmanager_forget_quality_item';
    }
    // Issue #2058 : une entité supprimée emporte ses responsables de norme.
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager']['Entity'] ??= 'plugin_grcmanager_forget_entity';
    // Issue #2058 : message court des adresses génériques, à la place de celui du modèle.
    $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['grcmanager']['QueuedNotification']
        = 'plugin_grcmanager_generic_address_message';
    // Issue #1896 : une équipe ou un site de repli supprimé définitivement n'est plus une ressource de reprise.
    foreach (['Group', 'Location'] as $recoveryItemtype) {
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['grcmanager'][$recoveryItemtype]
            ??= 'plugin_grcmanager_forget_recovery_resource';
    }
    // Rapports générés (audit, revue des accès, post-incident, cellule de crise) : lisibles par
    // les seules personnes qui lisent leur objet source, voir \GlpiPlugin\Grcmanager\RestrictedDocument.
    $PLUGIN_HOOKS[Hooks::ITEM_CAN]['grcmanager'] = ['Document' => 'plugin_grcmanager_restricted_document_can'];
    $PLUGIN_HOOKS[Hooks::ADD_DEFAULT_WHERE]['grcmanager'] = 'plugin_grcmanager_restricted_documents_where';

    // Dashboard KPI cards, kept accumulator-safe from the start (?array $cards = null, merged
    // onto rather than replacing): a bare no-argument signature returning only this plugin's own
    // cards would silently discard every other plugin's contribution when
    // Plugin::doHookFunction() chains multiple plugins hooking the same point, and would itself
    // be discarded when this plugin runs earlier in that chain. See hook.php.
    $PLUGIN_HOOKS[Hooks::DASHBOARD_CARDS]['grcmanager'] = 'plugin_grcmanager_dashboard_cards';
    // Issue #1505 (lot 2) : filtre « Norme » des cartes des objets communs.
    $PLUGIN_HOOKS[Hooks::DASHBOARD_FILTERS]['grcmanager'] = [
        \GlpiPlugin\Grcmanager\Services\Dashboard\StandardDashboardFilter::class,
    ];

    // Fiche enregistrée sans son titre : refus commun à tous les types (formulaire, action en masse, import, API),
    // et champ en cause transmis à la page affichée après le refus.
    \GlpiPlugin\Grcmanager\RequiredField::register($PLUGIN_HOOKS);
    $formErrors = \GlpiPlugin\Grcmanager\FormErrors::headerTag($_SERVER);
    if ($formErrors !== null) {
        $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['grcmanager'] = [$formErrors];
    }

    // Encarts de l'accueil : état des services en interface simplifiée (issue #862), formations en
    // attente de la personne connectée dans les deux interfaces (issue #1956).
    $PLUGIN_HOOKS[Hooks::DISPLAY_CENTRAL]['grcmanager'] = [
        \GlpiPlugin\Grcmanager\HomeBanners::class, 'display',
    ];

    // Strips \GlpiPlugin\Grcmanager\Menu's own row from the "GRC & Conformité" submenu (v1.1.4): it must
    // stay in the MENU_TOADD array above, FIRST, so Html::generateMenuSession() (GLPI core) still
    // picks up its title/icon for the whole sector - but once that title/icon are set, its own
    // clickable row is a pure visual duplicate of the sector header just above it ("GRC &
    // Conformité" appearing twice, once as the collapsible section and once as its own first
    // link). Html::header() calls Plugin::doHookFunction(Hooks::REDEFINE_MENUS, $menu) right after
    // Html::generateMenuSession() (see GLPI core), specifically to let a plugin post-process the
    // fully-built $menu array - the row is safe to drop by then, title/icon already copied onto
    // $menu['grcmanager'] itself.
    $PLUGIN_HOOKS[Hooks::REDEFINE_MENUS]['grcmanager'] = 'plugin_grcmanager_redefine_menus';

    // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : rend l'accordéon "Analyse"
    // (impact/contrôles/plan de retour arrière) et le nouvel accordéon "Classification ISO 27001"
    // directement dans le panneau principal de l'objet ITIL fusionné, exactement là où vivent les
    // accordéons natifs "Analyse"/"Plans" de Change/Problem (câblés en dur pour ces deux seuls
    // types dans components/itilobject/fields_panel.html.twig, non extensibles par un tiers) - ce
    // hook, appelé à la toute fin de ce même panneau, est le point d'extension réel confirmé cette
    // session pour obtenir le même rendu visuel sans patcher le cœur.
    $PLUGIN_HOOKS[Hooks::POST_ITIL_INFO_SECTION]['grcmanager'] = 'plugin_grcmanager_post_itil_info_section';
    $PLUGIN_HOOKS[Hooks::PRE_ITIL_INFO_SECTION]['grcmanager'] = 'plugin_grcmanager_pre_itil_info_section';

    // Issue #165 : « Qualifier en incident de sécurité » aussi en action groupée sur les tickets
    // (plugin_grcmanager_MassiveActions(), hook.php).
    $PLUGIN_HOOKS[Hooks::USE_MASSIVE_ACTION]['grcmanager'] = 1;
}

/**
 * @param array<string, mixed> $menu
 * @return array<string, mixed>
 */
function plugin_grcmanager_redefine_menus(array $menu): array
{
    unset($menu['grcmanager']['content'][strtolower(\GlpiPlugin\Grcmanager\Menu::class)]);
    // Issue #1377 : l'ancre est toujours ajoutée (titre et icône du secteur). Sans aucune rubrique
    // visible pour ce profil, le secteur restait affiché, vide, et son lien menait à une erreur de
    // droits : il est alors retiré du menu.
    if (isset($menu['grcmanager']) && ($menu['grcmanager']['content'] ?? []) === []) {
        unset($menu['grcmanager']);
    }

    // Issue #539 : le menu est gardé en session ; le nombre d'éléments en attente de « Mon espace
    // GRC » est donc ajouté ici, à chaque page (MySpace::menuTitle() le recalcule au plus toutes
    // les cinq minutes).
    $mySpace = strtolower(\GlpiPlugin\Grcmanager\MySpace::class);
    if (isset($menu['grcmanager']['content'][$mySpace]['title'])) {
        $menu['grcmanager']['content'][$mySpace]['title'] = \GlpiPlugin\Grcmanager\MySpace::menuTitle();
    }

    // Issue #1037 : GLPI ajoute les entrées des plugins à la fin d'un secteur ; une rubrique peut
    // demander à suivre une entrée du cœur (after(), par exemple Change::class dans Assistance).
    return \GlpiPlugin\Grcmanager\Navigation\Sections::reorderMenu($menu);
}

/**
 * Plugin metadata displayed in GLPI's plugin list.
 */
function plugin_version_grcmanager(): array
{
    return [
        'name'         => 'GLPI GRC Manager',
        'version'      => PLUGIN_GRCMANAGER_VERSION,
        'author'       => 'Vincent GUILLOTTE',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/parime/glpi-grc-manager',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_GRCMANAGER_MIN_GLPI,
                'max' => PLUGIN_GRCMANAGER_MAX_GLPI,
            ],
            'php' => [
                'min' => PLUGIN_GRCMANAGER_MIN_PHP,
            ],
        ],
    ];
}

/**
 * Checked by GLPI before allowing activation. Must not assume GLPI's own autoloading has run for
 * plugin classes yet, hence the explicit require above.
 */
function plugin_grcmanager_check_prerequisites(): bool
{
    if (!is_readable(__DIR__ . '/vendor/autoload.php')) {
        echo 'Dépendances manquantes : exécutez « composer install --no-dev » dans le dossier du plugin.';
        return false;
    }

    $checker = new RequirementChecker();

    if (!$checker->isPhpVersionSupported(PHP_VERSION, PLUGIN_GRCMANAGER_MIN_PHP)) {
        echo sprintf(
            'Cette version du plugin nécessite PHP %s minimum.',
            PLUGIN_GRCMANAGER_MIN_PHP
        );
        return false;
    }

    if (
        defined('GLPI_VERSION')
        && !$checker->isGlpiVersionSupported(
            GLPI_VERSION,
            PLUGIN_GRCMANAGER_MIN_GLPI,
            PLUGIN_GRCMANAGER_MAX_GLPI
        )
    ) {
        echo sprintf(
            'Cette version du plugin nécessite GLPI %s minimum (jusqu\'à %s).',
            PLUGIN_GRCMANAGER_MIN_GLPI,
            PLUGIN_GRCMANAGER_MAX_GLPI
        );
        return false;
    }

    return true;
}

/**
 * Checked by GLPI to verify the plugin's own configuration is valid (none required yet).
 */
function plugin_grcmanager_check_config(bool $verbose = false): bool
{
    return true;
}
