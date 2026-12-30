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

namespace GlpiPlugin\Grcmanager\Services;

/**
 * Default search-result columns per admin itemtype, keyed by class name (search option IDs from
 * each class's own rawSearchOptions()). Passed as `Search::showList()`'s `$forcedisplay` by the
 * front/*.php lists through SearchPage::show(), only when no display preference exists (issue
 * #1201: forced columns replace the user's personal view and the global view), and also seeded
 * once into `glpi_displaypreferences` at install (see Installer::seedDisplayPreferences()) so the
 * "colonnes a afficher" GLPI dialog starts from a sensible, self-explanatory default rather than
 * an empty list, matching the
 * lesson learned on the sibling plugin glpi-vulnerability-manager (see its own
 * DefaultSearchColumns.php docblock and TECH_DEBT.md).
 */
final class DefaultSearchColumns
{
    public const COLUMNS = [
        'GlpiPlugin\\Grcmanager\\Risk'    => [10, 1, 2, 5, 3, 4, 6, 7, 8, 9],
        // Sprint 3 (SoA) : id-then-theme-then-code first, same "clickable row first" convention
        // as the risk register above.
        // Issue #380 : dernier test d'efficacité et échéance du suivant.
        'GlpiPlugin\\Grcmanager\\Control' => [8, 2, 1, 3, 4, 11, 13, 9, 10, 6, 7],
        // Issue #113 : exigence (lien) puis article, statut, responsable, dernière modification.
        'GlpiPlugin\\Grcmanager\\IsmsRequirement' => [1, 2, 3, 4, 7],
        // Sprint 4 (audits internes et CAPA), same "id first" convention.
        // Issue #772 : type d'audit (30, interne ou de certification) juste après le titre.
        'GlpiPlugin\\Grcmanager\\Audit'         => [9, 1, 30, 2, 3, 4, 5, 6],
        // Issue #27 : id 13 (finding_type) juste apres le titre, avant severite (2), pour que le
        // type de constat (non-conformite/observation) soit visible d'emblee dans la liste.
        'GlpiPlugin\\Grcmanager\\Nonconformity' => [12, 1, 13, 2, 3, 4, 5, 7],
        // Sprint 5 (risques fournisseurs/tiers), same "id first" convention, supplier column
        // second (the whole point of this register) then the same scoring/treatment order as
        // \GlpiPlugin\Grcmanager\Risk above.
        'GlpiPlugin\\Grcmanager\\SupplierRisk'  => [11, 1, 2, 3, 6, 4, 5, 7, 8, 9],
        // Sprint 6 (formations et revues de direction), same "id first" convention.
        'GlpiPlugin\\Grcmanager\\Training'         => [8, 1, 2, 3, 4, 5, 6],
        // Issue #604 : nom, date, outil, population ciblée, messages reçus, entité.
        'GlpiPlugin\\Grcmanager\\PhishingCampaign' => [1, 3, 4, 5, 6, 80],
        'GlpiPlugin\\Grcmanager\\ManagementReview' => [6, 1, 2, 3, 4, 5],
        // Issue #126 : campagne (lien), statut, fréquence, dates, pilote, entité.
        'GlpiPlugin\\Grcmanager\\AccessReview'     => [1, 2, 3, 4, 5, 6, 80],
        // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1), same "id first"
        // convention. Issue #775 : catégorie (politique ou procédure d'exploitation) après le titre.
        'GlpiPlugin\\Grcmanager\\Policy'           => [8, 1, 9, 2, 3, 4, 5, 6],
        'GlpiPlugin\\Grcmanager\\Evidence'         => [2, 3, 4, 5, 6, 80],
        // Issue #380 : mesure, date, méthode, résultat, testeur, prochain test, non-conformité.
        'GlpiPlugin\\Grcmanager\\ControlTest'      => [1, 2, 3, 4, 5, 6, 8],
        // Issue #144 : nom, type, source, destination, protocole, ports, propriétaire, fin, contrôles.
        'GlpiPlugin\\Grcmanager\\NetworkFlow'      => [1, 2, 3, 4, 5, 6, 8, 9, 11],
        // Issue #183 : fuite, utilisateur, date de la fuite, données exposées, statut, détection.
        'GlpiPlugin\\Grcmanager\\BreachExposure'   => [1, 2, 4, 6, 7, 8, 14],
        // Issue #375 : référence, nom, statut, base légale, personnes, AIPD, responsable, écarts, entité.
        'GlpiPlugin\\Grcmanager\\ProcessingActivity' => [2, 1, 3, 6, 7, 12, 13, 15, 80],
        'GlpiPlugin\\Grcmanager\\DataSubjectRequest' => [1, 3, 4, 5, 6, 8, 80],
        // Issue #620 : nom, prise de connaissance, notification, risque, information, personnes, entité.
        'GlpiPlugin\\Grcmanager\\DataBreach' => [1, 3, 4, 5, 6, 7, 80],
        // Issue #608 : nom, nature de la fiche, catégorie, type de partie, décision, propriétaire,
        // date de revue, entité.
        'GlpiPlugin\\Grcmanager\\ContextItem' => [1, 3, 5, 6, 7, 8, 9, 80],
        // Issue #170 : nom, statut, date de fin, responsable, mesure, politique.
        'GlpiPlugin\\Grcmanager\\Waiver'           => [1, 3, 4, 5, 6, 7],
        // Issue #164 : nom, type d'actif, catégorie de document, mesure, exigence, active.
        'GlpiPlugin\\Grcmanager\\CoverageRule'     => [1, 3, 4, 5, 6, 7],
        'GlpiPlugin\\Grcmanager\\Playbook'         => [1, 3, 4, 6],
        // Issue #616 : nom, situation, étape, public, actif.
        'GlpiPlugin\\Grcmanager\\CrisisMessageTemplate' => [1, 3, 4, 5, 6],
        // Issue #864 : modèles de questionnaire fournisseur (nom, domaine, version, actif, entité).
        'GlpiPlugin\\Grcmanager\\SupplierQuestionnaireTemplate' => [1, 3, 4, 5, 6, 80],
        // Issue #377 : nom, entité, responsable, criticité, DMIA, RTO, RPO, dernière BIA.
        'GlpiPlugin\\Grcmanager\\EbiosStudy'       => [1, 3, 4, 6],
        // Issue #1644 : catégorie du processus (15) après la criticité.
        'GlpiPlugin\\Grcmanager\\BusinessProcess'  => [1, 80, 3, 5, 15, 6, 7, 8, 9],
        // Issue #142 : nom, type, debut, fin, statut, responsable, prestataire.
        'GlpiPlugin\\Grcmanager\\ComplianceEvent'  => [1, 2, 3, 4, 5, 6, 7],
        // Issue #30 (registre des obligations légales/réglementaires/contractuelles), same
        // "id first" convention.
        'GlpiPlugin\\Grcmanager\\ComplianceObligation' => [9, 1, 2, 3, 4, 5, 6, 7],
        // Issue #32 (objectifs ISMS et suivi de KPI dans le temps), same "id first" convention:
        // titre, statut, échéance, valeur cible, propriétaire.
        'GlpiPlugin\\Grcmanager\\Objective' => [8, 1, 2, 3, 4, 6],
        // Issue #378 (indicateurs de risque) : nom, statut, dernière valeur, date, seuils, entité.
        'GlpiPlugin\\Grcmanager\\RiskIndicator' => [10, 1, 2, 3, 4, 5, 6, 80],
        // Issue #29 (registre des incidents de sécurité de l'information, A.5.24-27), same
        // "id first" convention: titre, catégorie, sévérité, statut, date, responsable.
        'PluginGrcmanagerSecurityIncident' => [13, 1, 2, 3, 4, 5, 6],
        // Corrélation CPE des CVE avec le parc GLPI (cf. ROADMAP.md) : seulement 2 colonnes
        // (éditeur, produit), pas de convention "id first" à respecter faute de colonne ID dédiée
        // - même choix que le CanonicalProduct du plugin jumeau glpi-vulnerability-manager, qui n'a
        // lui non plus pas de colonne de titre naturelle.
        'GlpiPlugin\\Grcmanager\\CanonicalProduct' => [1, 2],
    ];
}
