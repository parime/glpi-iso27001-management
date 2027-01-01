# GLPI GRC Manager

[![Licence: GPLv3](https://img.shields.io/badge/licence-GPLv3-blue)](LICENSE) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)](composer.json) [![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-green)](setup.php) [![CI](https://img.shields.io/github/actions/workflow/status/parime/glpi-iso27001-management/ci.yml?branch=dev&label=CI)](https://github.com/parime/glpi-iso27001-management/actions/workflows/ci.yml) [![Version](https://img.shields.io/github/v/release/parime/glpi-iso27001-management?label=version)](https://github.com/parime/glpi-iso27001-management/releases/latest) [![Téléchargements](https://img.shields.io/github/downloads/parime/glpi-iso27001-management/total?label=t%C3%A9l%C3%A9chargements)](https://github.com/parime/glpi-iso27001-management/releases) [![PHPStan niveau 6](https://img.shields.io/badge/PHPStan-niveau%206-brightgreen)](phpstan.neon.dist) [![Barrière qualité](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Couverture](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=coverage)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Sécurité](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Fiabilité](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![Maintenabilité](https://sonarcloud.io/api/project_badges/measure?project=parime_glpi-iso27001-management&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=parime_glpi-iso27001-management) [![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parime/glpi-iso27001-management/badge)](https://scorecard.dev/viewer/?uri=github.com/parime/glpi-iso27001-management)

<p align="center"><img src="logo.png" alt="GLPI GRC Manager" width="180"></p>

> Pilotez votre SMSI ISO 27001 et votre conformité NIS2, RGPD ou DORA directement dans GLPI :
> risques, SoA, preuves, audits, incidents et vulnérabilités reliés à votre parc réel.

🇫🇷 **Français** | [🇬🇧 English](README.en.md)

## Par où commencer ?

Choisissez votre rôle : chaque parcours tient en quelques étapes, avec les menus exacts
([tous les parcours](docs/ROLES.md)).

| Vous êtes... | Vous voulez... | Parcours |
|---|---|---|
| Administrateur GLPI | Installer le plugin, donner les droits, le régler | [Administrateur du plugin](docs/ROLES.md#administrateur-du-plugin) |
| RSSI, responsable du SMSI | Tenir les risques et la SoA de chaque entité, préparer la revue de direction | [RSSI](docs/ROLES.md#rssi-ou-responsable-du-smsi) |
| Propriétaire d'une mesure ou d'un risque | Voir ce qui vous attend et le traiter | [Mon espace GRC](docs/ROLES.md#propriétaire-de-mesure-ou-de-risque) |
| Auditeur | Conduire un audit, demander et examiner les preuves | [Auditeur](docs/ROLES.md#auditeur) |
| Direction | Approuver la SoA et les politiques, suivre le tableau de bord | [Direction](docs/ROLES.md#direction) |

Pour découvrir tout le plugin écran par écran : [tutoriel](docs/TUTORIAL.md).

## Le problème

GLPI sait exactement quels matériels, logiciels, contrats et fournisseurs composent votre
organisation. Ce qu'il ne dit pas, c'est ce que demandent un RSSI ou un auditeur ISO 27001 :

> **Quels sont nos risques, pas seulement techniques, qui les a acceptés et pourquoi, quelles
> mesures sont en place, et où est la preuve ?**

Ces réponses vivent souvent dans des tableurs et des dossiers partagés, qui vieillissent dès le
lendemain de l'audit. **GLPI GRC Manager** les met dans GLPI, à côté des données qui les prouvent :
les risques sont liés aux vrais actifs, les preuves viennent des tickets et de l'inventaire, et
chaque échéance devient un ticket ou une notification pour la bonne personne.

## En bref

| Vous voulez... | Le plugin vous donne |
|---|---|
| Décider sur des risques à jour | Registre des risques lié aux actifs GLPI, matrice réglable, cartographie, plans de traitement, études EBIOS RM, simulation Monte-Carlo, risques fournisseurs avec questionnaire par lien sécurisé |
| Prouver votre conformité | SoA des 93 mesures de l'Annexe A approuvée et figée par la direction ; plus de 25 normes et référentiels activables : NIS2 et ses déclinaisons française (ReCyF), italienne (ACN) et portugaise, ANSSI, NIST CSF 2.0, CIS Controls v8, DORA, ISO 27701, ISO 22301, ISO 42001, PCI DSS, SOC 2, AI Act, HDS, ou vos propres référentiels (CSV, OSCAL) ; une même évaluation projetée sur plusieurs normes |
| Tenir plusieurs normes au même endroit | ISO 9001, ISO 14001, ISO 45001, TAPA et RGPD (traitements, AIPD, demandes des personnes, violations) à côté de l'ISO 27001 |
| Arriver serein à l'audit | Preuves datées avec rappel, demandes de preuves aux équipes, accès auditeur limité dans le temps, contrôles de cohérence, pack de preuves ZIP, export OSCAL |
| Informer la direction | Tableaux de bord RSSI et Direction, score de maturité, dossier de revue de direction en PDF et PowerPoint |
| Réagir vite à un incident | Incident de sécurité ITIL avec délais NIS2, RGPD, DORA, CRA et AI Act, cellule de crise, exercices, rapport post-incident |
| Réduire l'exposition du parc | CVE des logiciels installés (NVD, KEV, EPSS, CERT-FR), un ticket par logiciel, délais de correction, couverture EDR et sauvegardes, revues des accès, matrice des flux |
| Que chacun sache quoi faire | « Mon espace GRC » liste à chaque personne ce qui l'attend, triée par échéance |

Le plugin ne change jamais un statut, un droit ou une affectation de lui-même : il crée le ticket
ou la notification, et l'équipe décide. Les référentiels et connecteurs optionnels sont désactivés
par défaut. Logiciel libre (GPL), auto-hébergé, sans abonnement par utilisateur.

<p align="center"><img src="docs/screenshots/catalogue/01-tableau-de-bord-rssi.png" alt="Tableau de bord du RSSI : risques, mesures, incidents et échéances" width="720"></p>

## Ce que le plugin apporte (voir ROADMAP.md)

**Risques**
- **Registre de risques génériques** : catégorie (humain/processus/physique/tiers/technique),
  probabilité, impact, niveau de risque calculé, décision de traitement (accepter/réduire/
  transférer/éviter), propriétaire, justification, date de revue ; matrice probabilité x impact
  administrable et cartographie interactive.
- **Méthodes de cotation CVSS, OWASP et DREAD** : niveaux proposés sur votre matrice, calcul expliqué,
  jamais appliqués sans votre accord.
- **Registre de risques fournisseurs/tiers**, avec **questionnaire d'évaluation de sécurité**
  (score, contrats GLPI du fournisseur, preuves, ticket de réévaluation à l'échéance) et
  **veille de sécurité** (avis du CERT-FR qui citent le fournisseur, notification au propriétaire).
- **Catalogue de risques types d'infrastructure**, à importer dans le registre.
- **Import CSV d'un registre des risques tenu en tableur** : modèle téléchargeable, analyse à blanc
  (lignes rejetées avec leur motif, changements prévus), réimport sans doublon grâce à la référence
  externe, export au même format pour l'aller-retour avec le tableur.
- **Effet domino** : liens cause → conséquence entre risques et incidents, en graphe.
- **Dérogations de sécurité** : exceptions limitées dans le temps, validées et réévaluées.

**Conformité**
- **Déclaration d'Applicabilité (SoA)** : les 93 contrôles de l'Annexe A ISO 27001:2022 (clause
  6.1.3), export PDF.
- **Attributs des mesures (ISO/IEC 27002:2022)** : type de mesure, propriétés de sécurité, concepts
  de cybersécurité, capacités opérationnelles et domaines de sécurité livrés pour les 93 mesures
  (modifiables sur la fiche), filtres et colonnes dans la SoA, synthèse « taux de mise en œuvre par
  attribut » au-dessus de la liste, carte « Mise en œuvre par fonction », attributs dans les exports
  CSV et PDF.
- **Approbation de la SoA par la direction** : version figée et datée (PDF conservé dans les
  documents GLPI avec son empreinte SHA-256), approbateurs désignés qui approuvent depuis GLPI,
  historique des versions ; toute modification ultérieure de la SoA demande une nouvelle version.
- **Exigences du SMSI (articles 4 à 10)** : les 30 sous-articles 4.1 à 10.2, avec statut,
  responsable, preuves (documents GLPI liés), lien vers le module qui les couvre déjà et taux de
  complétude, inclus dans l'export PDF.
- **Référentiels NIS2** (directive (UE) 2022/2555) et **guide d'hygiène informatique de l'ANSSI**
  reliés à l'Annexe A.
- **Référentiel DORA** (règlement (UE) 2022/2554, secteur financier), optionnel et désactivé par
  défaut : exigences de 20 articles clés (5 à 45) résumées, reliées à l'Annexe A, références affichées sur les
  mesures et taux de conformité DORA.
- **Programme de tests DORA** (issue #1893, articles 24 à 27) : tests annuels par fonction critique ou
  importante, constats suivis en non-conformités, et cycle des TLPT pour les entités désignées, sous un
  droit dédié.
- **Vie privée ISO/IEC 27701:2025**, optionnel et désactivé par défaut : objectifs de l'Annexe A par
  rôle (responsable de traitement, sous-traitant, sécurité commune) résumés, reliés à l'Annexe A
  ISO 27001 et aux modules RGPD du plugin (registre, AIPD, demandes des personnes, incidents,
  fournisseurs), références affichées sur les mesures et taux de conformité ISO 27701.
- **Continuité d'activité ISO 22301:2019**, optionnel et désactivé par défaut : principales exigences
  des articles 4 à 10 résumées, reliées à l'Annexe A ISO 27001 et aux modules du plugin (risques,
  exercices de crise, incidents, fournisseurs, audits, revue de direction), références sur les
  mesures et taux de conformité ISO 22301.
- **Management de l'IA ISO/IEC 42001:2023**, optionnel et désactivé par défaut : les neuf groupes de
  mesures de l'Annexe A (A.2 à A.10) résumés et rassemblés par thème, reliés à l'Annexe A ISO 27001
  et aux modules du plugin (risques types d'IA, AIPD, registre, incidents, fournisseurs), références
  sur les mesures et taux de conformité ISO 42001. Complète ISO/IEC 27090 (sécurité de l'IA).
- **Risques liés à l'IA ISO/IEC 23894:2023**, optionnel et désactivé par défaut : démarche en 23 articles
  résumés et reliés à l'Annexe A ISO 27001, et grille par système d'IA qui relie les risques du registre à ce
  qui peut les causer et à ce qu'ils peuvent toucher, sans second registre ni note calculée.
- **Cartes de paiement PCI DSS v4.0.1**, optionnel et désactivé par défaut : les douze exigences
  principales résumées et rassemblées par objectif, reliées à l'Annexe A ISO 27001 et aux modules du
  plugin (flux réseau, hygiène des comptes, vulnérabilités, revues des accès, politiques,
  formations, fournisseurs, risques, incidents), références sur les mesures et taux PCI DSS.
- **SOC 2 (Trust Services Criteria 2017)**, optionnel et désactivé par défaut : critères communs CC1
  à CC9 et critères complémentaires (disponibilité, confidentialité, intégrité du traitement, vie
  privée) résumés, reliés à l'Annexe A ISO 27001 et aux modules qui produisent les preuves,
  références sur les mesures et taux SOC 2.
- **AI Act (règlement (UE) 2024/1689)**, optionnel et désactivé par défaut : version consolidée du
  27/07/2026 (omnibus numérique 2026/1744 compris), obligations par rôle (toute organisation,
  déployeurs, fournisseurs de systèmes à haut risque) avec leur date d'application, reliées à
  l'Annexe A ISO 27001 et aux modules du plugin, références sur les mesures et taux AI Act. Chaque
  système d'IA à haut risque a son suivi : obligations du fournisseur et du déployeur avec état
  justifié, responsable, échéance et preuve.
- **Évaluations d'impact des systèmes d'IA (AI Act, article 27 ; ISO/IEC 42001)** : onglets de la fiche du
  système, questions guidées, renvoi à l'AIPD au lieu de la recopier, conclusion choisie par la personne,
  versions approuvées figées en PDF avec leur empreinte SHA-256, écarts signalés dans la cohérence.
- **HDS v2.0 (Hébergeur de données de santé)**, optionnel et désactivé par défaut : les 31
  exigences du référentiel de certification (SMSI, clauses du contrat client, souveraineté des
  données), reliées à l'Annexe A ISO 27001 et aux modules du plugin, badges « HDS EXI n » sur les
  mesures et taux HDS.
- **Programme CaRE (établissements de santé)**, optionnel et désactivé par défaut : prérequis et objectifs
  des domaines 1, 1 bis et 2 suivis par entité, valeur atteinte face à la cible, preuves à réunir, liens
  vers les écrans du plugin où elles existent déjà, dates officielles, rapport PDF et export CSV.
- **MonServiceSécurisé (ANSSI), ETSI EN 319 401 et Secure Controls Framework**, optionnels et
  désactivés par défaut : les 135 mesures du référentiel MonServiceSécurisé v2 en 29 thèmes, les
  paragraphes 5 à 7 d'ETSI EN 319 401 V3.2.1 (prestataires de services de confiance) et les 34
  domaines du SCF, reliés à l'Annexe A ISO 27001 et aux modules du plugin, badges sur les mesures et
  taux par référentiel.
- **Référentiels personnalisés** : un référentiel absent du plugin (exigences d'un groupe, plan
  d'assurance sécurité d'un client) s'importe depuis un tableur enregistré en CSV, à partir d'un
  modèle téléchargeable, avec le rapport des lignes rejetées. Activable comme les autres, mesuré par
  les mesures de l'Annexe A citées, auto-évaluation par exigence ; une nouvelle version du fichier
  le met à jour sans perdre les statuts saisis.
- **Modèles et jeux de données des systèmes d'IA (ISO/IEC 42001)** : provenance, licence, versions,
  vérifications et validations conservées sans modification possible, contrôles de qualité et de biais, lien
  vers le registre des traitements ; un même modèle ou jeu de données sert à plusieurs systèmes.
- **Sécurité des systèmes d'IA (ISO/IEC 27090:2026)** : sections de la norme reliées à l'Annexe A,
  et risques types d'IA (services d'IA publics, injection de prompt, fuite de données, chaîne
  d'approvisionnement, empoisonnement, vol de modèle, systèmes non inventoriés) à importer dans le
  registre depuis le catalogue de risques.
- **Preuves avec date de validité** : responsable du renouvellement, rappel avant l'échéance,
  ticket « Renouveler la preuve » à l'expiration.

**Audit et amélioration**
- **Programme d'audit interne** : non-conformités, actions correctives et préventives (CAPA).
- **Revues de direction.**

**Personnes et accès**
- **Suivi des formations de sensibilisation**, dont le taux de réussite des évaluations.
- **Revue périodique des accès** : campagnes validées par les responsables, un ticket par
  modification ou retrait demandé, rapport PDF archivé sur la mesure A.5.18.
- Avec le plugin [assetsign](https://github.com/parime/assetsign-glpi) : remises et restitutions
  de matériel signées comme preuves des mesures A.5.9 à A.5.11, et taux de signature de la charte
  informatique sur A.5.10 et A.6.3.
- Avec le plugin [Wazuh](https://github.com/initiativa/wazuh) (optionnel, lecture seule) : agents
  actifs et part des ordinateurs couverts comme preuve des mesures A.8.16 et A.8.7, et carte de
  tableau de bord « couverture Wazuh ». Sans le plugin, rien ne change.
- **Connecteur SentinelOne** (optionnel, lecture seule, voir « Connecteur SentinelOne » plus bas) :
  agents actifs et part des ordinateurs couverts comme preuve des mesures A.8.16 et A.8.7.
- **Connecteur Trend Vision One** (optionnel, lecture seule) : alertes Workbench proposées comme
  incidents de sécurité, postes rapprochés des ordinateurs et couverture en preuve des mêmes mesures.
- Avec le plugin [Inventaire Docker](https://github.com/parime/glpi-docker-inventory) (optionnel,
  lecture seule) : services, stacks, nœuds et dernier import réussi de chaque connexion sur A.5.9 ;
  écarts de version et vulnérabilités Harbor des images sur A.8.8 ; configuration des services et
  part des images venant d'un registre maîtrisé sur A.8.9 ; changements de version des 90 derniers
  jours sur A.8.32 ; avec la version 0.34.0 ou plus récente, licences des composants des images
  (SBOM) sur A.5.32 et alertes d'exécution de Falco sur A.8.16. Les images vulnérables (critiques ou hautes) apparaissent aussi sur la page des
  vulnérabilités du parc. On ne voit que ce que l'on voit dans l'inventaire Docker (droits, entités
  actives). Sans le plugin, rien ne change.
- Avec le plugin [Configuration GLPI Auto](https://github.com/parime/Configuration-glpi-auto) 1.30.0
  ou plus récent (optionnel, lecture seule) : dernier audit de la configuration de GLPI (note de
  durcissement, contrôles réussis ou en échec, dérive par rapport au Blueprint) comme preuve, entre
  autres, des mesures A.5.17, A.8.2, A.8.5, A.8.9, A.8.15 et A.8.32. Correspondance et durée de
  validité réglables. Sans le plugin, rien ne change.
- Avec le plugin [FinOps](https://github.com/parime/glpi-finops) (optionnel, lecture seule, version
  qui fournit l'API de lecture des coûts) : coût cloud des 12 derniers mois terminés, par monnaie, sur
  la fiche d'un fournisseur (avec sa part dans la dépense) et sur les dépendances d'un processus
  métier. On ne voit que ce que l'on voit dans FinOps. Sans le plugin, rien ne change.

**Incidents de sécurité**
- Objet ITIL complet dans le menu Assistance (acteurs, workflow, tâches, notifications, suivi
  CVE), avec classification ISO 27001 (catégorie, sévérité, cause racine/enseignements tirés
  obligatoires à la clôture) fusionnée dessus (Annexe A A.5.24-27).
- Qualification d'un ticket en incident de sécurité, et **délais de notification NIS2 (24 h,
  72 h, 1 mois) et RGPD (72 h)** suivis par une tâche planifiée.
- **Délais DORA et CRA** (issue #600), avec les mêmes bandeaux, alertes et dates « notifié le » :
  - case « Incident TIC majeur (DORA) », visible quand le référentiel DORA est activé : notification
    initiale dans les 4 h suivant la classification comme majeur et au plus tard 24 h après la
    détection (4 h depuis la classification si elle intervient après ces 24 h), rapport
    intermédiaire sous 72 h après la notification initiale, rapport final un mois après le rapport
    intermédiaire (règlement (UE) 2022/2554, article 19, et règlement délégué (UE) 2025/301,
    article 5) ;
  - « Signalement CRA », visible quand l'option est activée dans la configuration du module
    (fabricants de produits comportant des éléments numériques) : vulnérabilité activement exploitée
    ou incident grave touchant le produit, alerte précoce sous 24 h, notification sous 72 h, rapport
    final 14 jours après la mise à disposition d'une mesure corrective (vulnérabilité) ou un mois
    après la notification (incident) (règlement (UE) 2024/2847, article 14, applicable depuis le
    11 septembre 2026) ;
  - le plugin n'envoie rien à une autorité et ne change ni le statut, ni la priorité, ni
    l'attribution de l'incident. Le report au jour ouvré suivant prévu par DORA (règlement délégué
    2025/301, article 5.4) n'est pas appliqué : l'échéance affichée reste la plus prudente.
- **Classification DORA guidée** (issue #1894), onglet de l'incident quand le référentiel DORA est
  activé : questions simples, seuils du règlement délégué (UE) 2024/1772, proposition expliquée critère
  par critère, décision motivée de la personne et historique ; contenu des notifications prérempli en
  CSV et PDF (règlement d'exécution (UE) 2025/302). Rien n'est envoyé.
- Chaque partie du module est activable/désactivable indépendamment (Configuration > Plugins).

**Vulnérabilités et continuité**
- **Vulnérabilités du parc** : CVE des logiciels installés, des firmwares et des systèmes
  d'exploitation (NVD), exploitation réelle (CISA KEV,
  FIRST EPSS), avis du CERT-FR, un ticket de mise à jour par logiciel (création automatique
  désactivée par défaut), onglet « Vulnérabilités » sur les ordinateurs.
- **Délais de correction** par niveau (exploitée, critique, élevée, moyenne, faible ; désactivés par
  défaut, raccourcis pour les actifs classés élevés en C/I/D) : échéance et retard de chaque
  vulnérabilité, dérogations prises en compte, taux de correction dans les délais, délai moyen de
  correction, sur la page, le tableau de bord et le rapport par e-mail.
- Suivi EPSS/KEV des CVE des incidents, et **plan d'action (CAPA) proposé** à partir d'une CVE.
- **Impact d'une panne** (analyse d'impact de GLPI), points de défaillance uniques, objectifs de
  reprise **RTO/RPO** et export pour le plan de continuité.
- **Couverture des preuves** : quels actifs doivent avoir quel document.
- **Sécurité physique des sites (A.7.1 à A.7.14)** : grille d'évaluation par lieu de GLPI (état,
  constat, preuves, action corrective), zones et contrôles d'accès, rappel de réévaluation annuelle,
  comparaison des sites et rapport PDF de l'évaluation pour l'auditeur.
- **Processus métier et analyse d'impact sur l'activité (BIA)** : responsable, criticité, DMIA, RTO,
  RPO, impacts par durée d'interruption, éléments GLPI et autres processus dont dépend chaque
  processus, signalement des actifs et processus plus lents que lui, risques liés (et risque proposé
  pour un actif trop lent), stratégie de reprise et tests mesurés, carte des dépendances (exportable en image PNG, JPEG ou SVG
  pour un document ou une présentation), rappels
  des BIA à revoir et des tests de reprise à refaire, indicateurs du tableau de bord, plan de
  continuité (PCA / PRA) en PDF et export CSV.
- **Exercices de crise** (rançongiciel, fuite de données, panne) : incident fictif, étapes
  chronométrées, rapport d'exercice archivé comme preuve (A.5.29, A.5.30).
- **Cellule de crise** sur un incident réel : plan de réponse, reprise des éléments touchés face à
  leur RTO, journal de crise et rapport.
- **Rapport post-incident** en PDF (chronologie, notifications NIS2, RGPD, DORA, CRA et AI Act tenues ou non, enseignements), archivé
  comme preuve (A.5.27).

**Pilotage**
- Tableau de bord ISMS par défaut et indicateurs à ajouter aux tableaux de bord GLPI, dont la
  conformité par référentiel (ISO 27001, NIS2, ANSSI, NIST CSF, CIS Controls, et DORA, ISO 27701, ISO 22301, ISO 42001, PCI DSS, SOC 2, AI Act, HDS, MonServiceSécurisé, ETSI EN 319 401, SCF si activés), les échéances à 90 jours, la revue des accès
  et les délais de notification (NIS2, RGPD, DORA, CRA) en alerte ; menu GRC & Conformité > Tableau de bord, vues ISMS et
  Direction, tendance mensuelle.
- **Formations notées**, en une ou plusieurs sessions (formateur, lieu, note, seuil de réussite,
  rattrapage, rapport PDF avec émargement, copie de quiz de chaque participant réservée au
  participant, au formateur et au RSSI), et **audits internes** avec constats, notes de travail,
  équipe d'audit, documents réservés à l'équipe (téléchargements historisés) et rapport PDF archivé
  à la clôture.
- **Matrice des flux** : import de l'export CSV de la politique d'un pare-feu Stormshield (services
  courants traduits en ports, publications vers leur cible interne) et d'une sauvegarde pfSense
  (zones nommées d'après les interfaces, interface côté Internet au choix, règles identiques
  fusionnées, redirections NAT reliées à leur règle, tunnels IPsec en flux inter-sites avec les
  réseaux distants qui chevauchent un réseau du pare-feu signalés ; seuls les interfaces, alias,
  règles, redirections et réseaux des tunnels sont lus, le fichier n'est jamais conservé et une sauvegarde contenant des secrets est
  signalée), vue matrice zone × zone et site × site (chaque case colorée selon le pire écart de ses
  flux), réseaux partenaires en conflit avec un réseau interne, rapport PDF pour l'auditeur.
- **Mon espace GRC** : une page personnelle avec tout ce qui attend l'utilisateur connecté (risques
  et actions de traitement, tests de mesures, preuves à renouveler, non-conformités, revues
  périodiques et revues d'accès, politiques, formations, approbations de la SoA...), triée par
  échéance, retards surlignés, nombre d'éléments en attente dans le menu. Rien de ce que
  l'utilisateur n'a pas le droit de voir.
- **Demandes de preuves d'audit** : liste des pièces demandées par l'auditeur (saisie ou import
  CSV), personne désignée et échéance, soumission depuis « Mes demandes de preuves » sans droit sur
  le plugin, revue (acceptée ou à compléter avec motif), relances, avancement ; accès en lecture
  d'un auditeur limité à un audit et dans le temps, pièces soumises seulement, téléchargements
  historisés.
- **Registre d'informations DORA** (référentiel DORA activé) : registre des contrats avec des
  prestataires tiers de services TIC exigé par l'article 28, paragraphe 3, du règlement (UE)
  2022/2554, construit depuis les contrats, fournisseurs et processus métier de GLPI sans les
  dupliquer. Onglet « Registre DORA » du contrat (type d'accord, services S01 à S19, préavis, droit
  applicable, lieux de stockage et de traitement, sensibilité, dépendance, substituabilité, plan de
  sortie, fonctions soutenues, chaîne de sous-traitance avec rangs calculés), du fournisseur (LEI ou
  autre code, pays du siège, groupe) et du processus métier (fonction critique ou importante, activité
  agréée ; RTO, RPO et impact repris de la BIA). Contrôle des champs obligatoires avant l'export,
  avec renvoi vers la fiche à compléter. **Export** : un CSV par modèle du règlement d'exécution (UE)
  2024/2956 (B_01.01 à B_99.01), en-têtes c0010..., UTF-8, virgule, dans une archive `reports/`
  comme un paquet xBRL-CSV. **Reste à faire à la main** : succursales (B_01.03), accords
  intragroupe (B_02.03, B_03.03) et entités d'un groupe (B_01.02 ne contient que l'entité qui tient
  le registre, B_04.01 ne déclare aucune succursale), définitions internes de B_99.01, conversion
  des listes fermées (écrites avec leur libellé officiel anglais) en codes de la taxonomie de l'EBA
  et fichiers du paquet (report.json, paramètres, indicateurs de dépôt), par votre outil de
  déclaration. Sources : [règlement (UE) 2022/2554](https://eur-lex.europa.eu/eli/reg/2022/2554/oj),
  [règlement d'exécution (UE) 2024/2956](https://eur-lex.europa.eu/eli/reg_impl/2024/2956/oj).
- **Prise de connaissance des politiques** : public cible (groupes, profils, entités) et délai
  de réponse sur chaque politique approuvée, campagne par version, confirmation par chacun depuis
  ses préférences ou Mon espace GRC, taux par politique et par entité, relances hebdomadaires,
  liste des retardataires (CSV, PDF) archivée comme preuve sur la mesure A.5.1.
- **Approbation des politiques par la direction** (à activer) : approbateurs désignés et règle de
  validation, version figée en PDF avec empreinte SHA-256, approbation ou refus motivé depuis Mon
  espace GRC, contenu figé après approbation (nouvelle version), historique exportable et
  procès-verbal archivé comme preuve sur la mesure A.5.1.
- **Score de maturité** cyber (0 à 100) avec le détail du calcul et son historique mensuel.
- **Contrôles de cohérence du SMSI avant un audit** : 22 règles (risque sans propriétaire, mesure
  mise en œuvre sans preuve ni test, preuve expirée, politique non revue, non-conformité close sans
  action...) avec gravité, lien vers la fiche à corriger, score, tendance mensuelle, export CSV/PDF et
  carte de tableau de bord ; règles et seuils réglables, en lecture seule.
- **Évaluation par référentiel** : pour chaque référentiel activé, taux de mise en œuvre, taux de
  preuve (documents non expirés rattachés aux mesures) et score des mesures à la fois faites et
  prouvées, avec la liste des écarts menant à chaque mesure.
- **Contrôles techniques automatiques** : score ISO 27001, NIS2 et RGPD à partir des données de GLPI
  (antivirus, chiffrement, inventaire, validation des changements, comptes) et ticket de mise en
  conformité par contrôle.
- **Surveillance des fuites de données** (Have I Been Pwned) : chaque nuit, les adresses
  professionnelles des domaines choisis sont comparées aux fuites publiées ; le RSSI reçoit le
  nombre de nouvelles expositions et le lien, jamais les adresses ni les noms des fuites.
- **Registre des activités de traitement (RGPD, article 30)** : une fiche par traitement (finalité, base
  légale, personnes et données, destinataires, transferts hors UE, conservation, mesures de sécurité), liée
  aux applications, actifs et fournisseurs GLPI et aux mesures de la SoA, avec ses écarts, une revue annuelle
  et un export PDF ou CSV pour l'autorité de contrôle. Droit dédié « Protection des données personnelles »
  (avec la lecture du droit général pour voir l'entrée dans le menu).
- **Durées de conservation (RGPD, article 5.1.e)** : référentiel réglable sans plafond (jours, mois, années), jeu
  de départ aux sources citées, lien avec les traitements, liste en lecture seule des tickets, comptes désactivés
  et documents GLPI à échéance, exceptions justifiées (contentieux, gel légal). Effacement facultatif, désactivé par défaut : aperçu, confirmation
  par une personne et procès-verbal (corbeille pour les documents, anonymisation des comptes désactivés).
- **Analyses d'intérêt légitime (RGPD, article 6.1.f)** : onglet de la fiche du traitement en trois étapes
  (finalité, nécessité, mise en balance), avis du DPO, conclusion choisie par la personne, versions
  approuvées figées en PDF avec leur empreinte SHA-256, écarts signalés dans le registre et la cohérence.
- **Analyses d'impact (AIPD, RGPD article 35)** : une par traitement, figée une fois approuvée, et
  **demandes d'exercice des droits** (articles 15 à 22) avec leur délai de réponse ; même droit que le
  registre des traitements.
- **Registre des communications de données à des tiers et aux autorités (ISO/IEC 27701)** : demande,
  destinataire, fondement, données, décision et son auteur, personnes et client informés ou motif, onglet du
  ticket d'origine, export PDF et CSV, durée de conservation réglable ; même droit, aucune conclusion juridique.
- **Registre des violations de données personnelles (RGPD, article 33.5)** : chaque violation est
  documentée, notifiée ou non (faits, nature, personnes et données concernées, traitements touchés,
  conséquences, mesures), avec le délai de 72 h, la décision motivée de notifier ou non l'autorité de
  contrôle (motifs du retard au-delà de 72 h) et celle d'informer les personnes (article 34), plus l'avis
  du DPO. Création depuis l'incident de sécurité qualifié de violation (proposition préremplie, l'incident
  n'est jamais modifié), lien depuis l'étape du plan de remédiation, export PDF ou CSV pour l'autorité.
  Même droit « Protection des données personnelles » que le registre des traitements.
- Chaque écran du menu explique à quoi il sert et ce qui est attendu. Les écrans d'un même travail
  sont regroupés en rubriques (une entrée de menu, une barre d'onglets commune), dans l'ordre du
  cycle du SMSI.

**Principe commun** : le plugin ne modifie jamais lui-même un statut, un droit ni une
affectation. Il crée le ticket ou la notification, et l'équipe décide.

## Organisation du menu

Le menu **GRC & Conformité** compte six rubriques, dans l'ordre du cycle du SMSI. Chaque rubrique
ouvre sa première page ; les autres pages de la rubrique sont accessibles par la barre d'onglets en
tête de page et par le fil d'Ariane. Juste après le tableau de bord, **Mon espace GRC** affiche le
nombre d'éléments qui attendent l'utilisateur.

| Rubrique | Pages |
|---|---|
| Tableau de bord | Tableau de bord, Score de maturité, Évaluation par référentiel, Calendrier de conformité, Contrôles de cohérence |
| Risques | Risques, Risques fournisseurs, Analyse d'impact, Effet domino, Dérogations |
| Conformité | Mesures de l'Annexe A (SoA), Référentiels, Exigences SMSI, Obligations, Registre des traitements, Registre des violations, Politiques, Preuves, Couverture des preuves, Sécurité physique |
| Audits et amélioration | Audits internes, Non-conformités, Objectifs ISMS, Revues de direction |
| Opérations | Revues des accès, Hygiène des comptes, Revues périodiques, Formations, Exercices de crise, Processus métier |
| Sécurité technique | Contrôles techniques automatiques, Vulnérabilités du parc, Machines les plus exposées, Logiciels à surveiller, Licences logicielles, Produits, Matrice des flux, Fuites de données |

Les incidents de sécurité sont dans **Assistance**, à côté des tickets. Les droits du plugin se
donnent à n'importe quel profil depuis l'onglet **GRC Manager** d'Administration > Profils.

Le menu suit les **normes actives** (onglet **Général** de la configuration du plugin). Sans
ISO/IEC 27001 (ISO 9001 seule, par exemple), les écrans propres au SMSI ne sont plus proposés
(Déclaration d'applicabilité, pack de preuves, export OSCAL, HDS) et les écrans communs parlent du
« système de management » au lieu du SMSI.

## Registres sensibles

Le registre des risques, les vulnérabilités du parc, la matrice des flux et les fuites de données
décrivent les points faibles de l'organisation : la carte idéale pour un attaquant. Le plugin les protège à son niveau :

- un **droit dédié**, « Registres sensibles », distinct du droit général du SMSI : donnez-le au RSSI
  et aux propriétaires de risques seulement (Administration > Profils, onglet GRC Manager). Sans lui,
  ces registres n'apparaissent nulle part, ni dans les autres fiches, ni dans le tableau de bord ;
- l'**historique** des modifications des risques, et la **trace des exports** du registre dans le
  journal des événements de GLPI ;
- des **e-mails sans détail** par défaut (« Risque n° X » et le lien vers la fiche).

### Fuites de données et RGPD

La surveillance des fuites traite des adresses e-mail de personnes. Avant de l'activer
(Configuration > Surveillance des fuites), inscrivez ce traitement au **registre des activités de
traitement** (finalité : sécurité du système d'information ; base légale : intérêt légitime) et
informez les salariés. Le plugin limite les données au strict nécessaire :

- seules les adresses des **domaines professionnels** listés sont envoyées, jamais les adresses
  personnelles ; un domaine vérifié chez Have I Been Pwned part en une seule requête, sans adresse ;
- une exposition liée à un utilisateur GLPI ne stocke **pas l'adresse**, seulement l'utilisateur, la
  fuite, sa date et les types de données touchées ; elle est supprimée avec l'utilisateur ;
- la **clé d'API** est chiffrée avec la clé de GLPI, masquée dans l'historique et jamais réaffichée ;
- consultation et traitement réservés au droit « Registres sensibles » ; seuls le statut et le
  commentaire sont modifiables.
## Connecteur SentinelOne (lecture seule)

En plus de l'import d'un fichier CSV d'EDR / XDR, le plugin peut lire directement la console
SentinelOne (Management API v2.1), dans **Configuration > Plugins > GRC Manager**, carte
« Connecteur SentinelOne ».

- **Alertes et menaces** : la tâche automatique « sentinelone » (chaque heure, **désactivée** tant
  que le connecteur n'est pas activé) lit les nouveautés depuis la dernière lecture (30 derniers
  jours la première fois). Elles sont **proposées** dans l'écran d'import EDR (menu des incidents de
  sécurité, « Import EDR / XDR »), section « Alertes SentinelOne à vérifier » : chacune devient un
  incident seulement si vous la cochez, ou peut être écartée. Aucun doublon (identifiant
  SentinelOne, y compris une alerte déjà importée par un fichier CSV), aucun statut ni affectation
  modifié automatiquement.
- **Ordinateurs** : chaque agent est rapproché d'un ordinateur GLPI par numéro de série, puis par
  nom exact ; jamais par un nom ressemblant. Les agents non rapprochés sont listés dans la carte de
  configuration. Une proposition prend l'entité de son ordinateur (sinon l'entité choisie dans la
  configuration) : chacun ne voit et ne traite que les alertes de ses entités.
- **Vulnérabilités applicatives** (si la licence les fournit) : versées à la page « Vulnérabilités
  du parc », section « Détectées par SentinelOne seulement », ou en badge sur une CVE déjà suivie.
- **Lecture seule stricte** : seules des requêtes GET partent vers la console, sur une liste fermée
  de chemins ; aucune action (isolement, résolution, changement de statut) n'est jamais envoyée.
  Les erreurs 401, 403, 404 et 429 n'interrompent rien : elles sont affichées dans la carte de
  configuration et la lecture reprend au passage suivant.
- **Appels sortants** : HTTPS obligatoire, proxy de GLPI, délai d'attente, redirections refusées ;
  une console à une adresse interne n'est joignable que si un administrateur autorise les adresses
  internes (carte « Connexions sortantes »).

**Droits minimaux du jeton d'API** : créez dans SentinelOne un **utilisateur de service** dédié,
avec le rôle **Viewer** (lecture seule), limité aux comptes ou sites à surveiller, et générez son
jeton d'API. Aucun autre rôle n'est nécessaire : un rôle plus élevé n'apporte rien au plugin. Le
jeton est chiffré avec la clé de GLPI, n'est jamais réaffiché ni journalisé ; le bouton « Tester la
connexion » signale un jeton accepté qui ne voit rien (rôle sans site). Pensez à renouveler le jeton
avant son expiration (SentinelOne les limite dans le temps).

## Périmètres (entités GLPI)

Le SMSI se découpe selon les entités de GLPI (issue #536). Les **risques** et leurs **actions de
traitement**, les **mesures de la SoA** et ses **versions approuvées**, les **audits internes** et les
**non-conformités** appartiennent à une entité. Il en va de même des **risques fournisseurs**,
**formations**, **revues de direction**, **objectifs**, **obligations**, **dérogations**, **flux
réseau** et **études EBIOS RM**. Un utilisateur ne
voit et ne modifie que ceux des entités de son profil, partout (listes, fiches, exports, tableau de
bord, API, notifications, contrôles de cohérence).

- **Données communes** : les référentiels, le catalogue de l'Annexe A, les exigences des articles 4
  à 10 et les politiques restent communs à toutes les entités. La SoA commune est dans l'entité racine, lisible des sous-entités.
- **Une SoA par entité** : dans une filiale, la liste des mesures (Conformité > Mesures de l'Annexe A)
  indique la SoA suivie et propose **Créer la SoA de cette entité**. La copie reprend l'applicabilité
  et les justifications ; chaque mesure est à revoir et à mettre en œuvre dans la filiale. Ses
  sous-entités suivent cette SoA. L'approbation par la direction et la numérotation des versions sont
  propres à chaque SoA.
- **Vue consolidée** : dans une entité parente, en vue arborescente, Tableau de bord > **Périmètres**
  donne pour chaque entité enfant la SoA suivie, son taux de mise en œuvre, sa dernière version
  approuvée, ses risques ouverts par niveau et ses non-conformités ouvertes par gravité.
- **Audits** : une action de traitement suit l'entité de son risque, une non-conformité celle de son
  audit. L'équipe, les personnes qui fournissent les preuves et les auditeurs invités doivent avoir un
  profil dans l'entité de l'audit ; un auditeur limité à une entité ne voit rien d'une autre.
- **Après la mise à jour**, les données existantes sont dans l'entité racine (la SoA en récursif),
  sauf les actions de traitement (entité de leur risque) et les non-conformités dont l'audit ou
  l'incident désigne sans ambiguïté une autre entité. Les formations, revues de direction, objectifs
  et obligations restent visibles des sous-entités. Rangez chaque registre dans ses entités par une
  modification en masse (colonne « Entité »).
- **Éléments rattachés** : les mesures d'un objectif, les actions d'une revue de direction et les
  éléments d'une étude EBIOS suivent leur parent. Le risque créé depuis une étude EBIOS va dans
  l'entité de l'étude, et le dossier d'une revue porte sur l'entité de la revue.
- Risques fournisseurs, formations, revues de direction, objectifs et autres registres : troisième
  lot de l'issue #536, selon les retours.

## État du projet

**Stable**, publié et installable dès maintenant, pour GLPI 11 et 12 : voir la
[dernière version](https://github.com/parime/glpi-iso27001-management/releases/latest) et le
[CHANGELOG](CHANGELOG.md) pour l'historique complet. Prochaines étapes : voir
[ROADMAP.md](ROADMAP.md).

## Installation

**1. Récupérer le code** dans `plugins/` de votre GLPI, sous le nom **`grcmanager`** (GLPI en
déduit la clé du plugin) :

- Depuis une [release](https://github.com/parime/glpi-iso27001-management/releases) (recommandé,
  aucune dépendance à installer - `vendor/` est déjà inclus dans le ZIP) : téléchargez
  `glpi-iso27001-management-X.Y.Z.zip`, extrayez-la dans `plugins/`, puis renommez le dossier extrait
  en `grcmanager`.
- Ou en développement, depuis le code source :

```bash
cd /var/www/glpi/plugins
git clone https://github.com/parime/glpi-iso27001-management.git grcmanager
cd grcmanager
composer install --no-dev
```

**2. Installer et activer**, depuis l'interface (**Configuration > Plugins**, « GLPI GRC Manager »)
ou en ligne de commande :

```bash
php bin/console plugin:install grcmanager
php bin/console plugin:activate grcmanager
```

**Sauvegarde des données** : avant chaque mise à jour, les tables du plugin sont copiées (retour
arrière possible) ; avant la désinstallation, ses données sont exportées dans
`files/_plugins/grcmanager/backups/`, et la désinstallation est refusée si l'export échoue. Ces
fichiers contiennent des données personnelles et suivent votre politique de conservation. Voir
[docs/DATA_BACKUP.md](docs/DATA_BACKUP.md) (restauration, retour arrière, procédure SQL).

## Documentation

Règles communes à tous les plugins de parime, à lire avant de contribuer : [charte commune des plugins](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md).

📖 **[Voir le tutoriel complet](docs/TUTORIAL.md)** : le flux entier du plugin, de l'activation au
tableau de bord, en passant par le registre de risques, la matrice probabilité x impact, la SoA et
les audits/CAPA, avec une capture d'écran réelle par étape (disponible en français et en anglais).

| Document | Contenu |
|---|---|
| [docs/ROLES.md](docs/ROLES.md) | Parcours par rôle : administrateur, RSSI, propriétaire, auditeur, direction |
| [docs/INTEGRATION.md](docs/INTEGRATION.md) | Surface d'intégration en lecture seule pour les plugins tiers : classes, droits, champs et valeurs stables |
| [docs/DATA_BACKUP.md](docs/DATA_BACKUP.md) | Sauvegarde des données avant désinstallation et mise à jour, restauration, retour arrière |
| [docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md) | Déclaration d'accessibilité : niveau visé (RGAA 4.1, WCAG 2.2 AA), défauts connus, méthode |
| [docs/design/DEVELOPMENT_PLAN.md](docs/design/DEVELOPMENT_PLAN.md) | Plan de développement par sprints |
| [ROADMAP.md](ROADMAP.md) | Roadmap publique par version |
| [CHANGELOG.md](CHANGELOG.md) | Historique des évolutions |

## Compatibilité cible

- GLPI 11.x et GLPI 12.x (un seul paquet pour les deux versions)
- PHP selon la matrice de compatibilité de la version de GLPI utilisée (PHP 8.2 minimum)
- Interface en 6 langues : français, anglais, allemand, espagnol, italien et portugais du Brésil.
  Les titres des mesures de l'Annexe A dans les langues autres que le français et l'anglais sont
  une traduction de ce projet, pas le texte des éditions nationales de la norme.
- Modèles de notification avec une traduction par langue (anglais par défaut, français, italien,
  allemand, espagnol, polonais, portugais du Brésil) : chaque destinataire reçoit sa langue.
  Référentiels affichés dans la langue de l'utilisateur quand ils l'ont (NIS2, DORA et AI Act en
  italien), en anglais sinon.

## Avertissement : ISO 27001 et référentiels tiers

**Ce projet n'est ni affilié à l'ISO (Organisation internationale de normalisation), ni à l'IEC,
ni à l'AFNOR, ni approuvé ou certifié par ces organismes.** La mention « ISO 27001 » dans le nom
du dépôt et dans la documentation indique uniquement le référentiel que le plugin aide à suivre.

- **Ce que le plugin contient** : uniquement les **références** des 93 contrôles de l'Annexe A
  d'ISO/IEC 27001:2022 (A.5.1 à A.8.34), leur thème et un **titre court** par contrôle, ainsi
  que les numéros des sous-articles 4.1 à 10.2 avec un titre court rédigé par ce projet.
- **Ce qu'il ne contient pas** : le texte des contrôles, les recommandations de mise en œuvre
  d'ISO/IEC 27002, ni le texte des exigences (clauses 4 à 10). Les champs de justification et de
  mise en œuvre sont à rédiger par votre organisation.
- **La norme doit être acquise** auprès de l'[ISO](https://www.iso.org/standard/27001) ou de
  l'[AFNOR](https://www.boutique.afnor.org/) : le texte officiel d'ISO/IEC 27001 (exigences) et,
  idéalement, d'ISO/IEC 27002 (guide de mise en œuvre) est indispensable pour mettre en œuvre un
  SMSI et viser la certification.
- **Le plugin ne délivre aucune certification** : celle-ci est délivrée par un organisme de
  certification accrédité. Le plugin aide à préparer l'audit, rien de plus.

**Référentiels complémentaires consultables dans le plugin :**

- **CIS Critical Security Controls® v8** : les intitulés des 18 contrôles et 153 mesures
  (*Safeguards*) sont reproduits sans modification, en anglais, d'après la publication du
  [Center for Internet Security, Inc.](https://www.cisecurity.org/controls), sous licence
  [Creative Commons Attribution-NonCommercial-NoDerivatives 4.0 International (CC BY-NC-ND 4.0)](https://creativecommons.org/licenses/by-nc-nd/4.0/).
  © Center for Internet Security, Inc. CIS Controls® et CIS Critical Security Controls® sont des
  marques du Center for Internet Security, Inc. Ce projet n'est ni affilié ni approuvé par le CIS.
  Cet extrait n'est pas couvert par la licence GPLv3 du plugin et ne peut pas être réutilisé à
  des fins commerciales. La correspondance entre les 18 contrôles et l'Annexe A d'ISO 27001, qui
  sert au score CIS, est indicative et établie par ce projet : elle ne reprend pas celle du CIS.
- **NIST Cybersecurity Framework (CSF) 2.0** : publication du
  [National Institute of Standards and Technology](https://www.nist.gov/cyberframework)
  (gouvernement fédéral des États-Unis), dans le domaine public.
- **Directive (UE) 2022/2555 « NIS2 »** : articles 20, 21 §2 et 23 §4. Les dix mesures de
  l'article 21 §2 sont reproduites d'après les versions officielles française, anglaise et
  italienne (version consolidée) publiées sur [EUR-Lex](https://eur-lex.europa.eu/eli/dir/2022/2555/oj),
  les articles 20 et 23 sont résumés. © Union européenne, https://eur-lex.europa.eu/ - réutilisation autorisée
  (décision 2011/833/UE de la Commission). Seule la version publiée au Journal officiel de l'UE
  fait foi. La correspondance avec l'Annexe A ISO 27001 est indicative et établie par ce projet.
- **TISAX / VDA ISA** (référentiel facultatif) : questionnaire VDA ISA version 2027.1 du 30 septembre
  2026, © ENX Association, publié par le VDA sous licence CC BY-ND 4.0
  ([page officielle](https://enx.com/en-US/TISAX/ISA/)). Seuls les numéros des questions sont repris ;
  les libellés courts et les correspondances (ISO 27001, ISO 27701, RGPD) sont écrits par ce projet,
  sans lien avec l'ENX ni le VDA et sans leur approbation. Seul le questionnaire officiel fait foi.
  TISAX est une marque déposée de l'ENX Association.
- **NIS2 Portugal** (déclinaison facultative) : Decreto-Lei n.º 125/2025 du 4 décembre 2025
  ([Diário da República](https://diariodarepublica.pt/dr/detalhe/decreto-lei/125-2025-962603401),
  1.ª série, n.º 234), qui approuve le Regime Jurídico da Cibersegurança, et Regulamento
  n.º 756/2026 du CNCS
  ([Diário da República](https://diariodarepublica.pt/dr/detalhe/regulamento/756-2026-1134399056),
  2.ª série, n.º 118). Catalogue de 34 exigences proposé par
  [spyki77](https://github.com/spyki77) (issue #1255) : textes portugais, articles sources,
  références du QNRCS et correspondance indicative avec l'Annexe A ISO 27001. Traductions anglaise et
  française et correspondance avec NIS2 faites par ce projet. Seul le texte publié au Diário da
  República fait foi.
- **Règlement (UE) 2022/2554 « DORA »** : intitulés de 20 articles clés (5 à 45) d'après les versions
  officielles française, anglaise et italienne publiées sur
  [EUR-Lex](https://eur-lex.europa.eu/eli/reg/2022/2554/oj) ; les exigences sont résumées par ce
  projet, pas reproduites. © Union européenne, https://eur-lex.europa.eu/ - réutilisation autorisée
  (décision 2011/833/UE de la Commission). Seule la version publiée au Journal officiel de l'UE fait
  foi. La correspondance avec l'Annexe A ISO 27001 est indicative et établie par ce projet.
- **Délais de notification DORA et CRA** : règlement délégué (UE) 2025/301, article 5 (délais de
  notification des incidents TIC majeurs), et règlement (UE) 2024/2847, articles 14 et 71.2
  (signalement des vulnérabilités activement exploitées et des incidents graves) ; seuls les délais
  sont repris, résumés par ce projet. © Union européenne, https://eur-lex.europa.eu/ - réutilisation
  autorisée (décision 2011/833/UE de la Commission). Seule la version publiée au Journal officiel de
  l'UE fait foi.
- **Classification et rapports d'incidents DORA** : règlement délégué (UE) 2024/1772 (critères et
  seuils, résumés par ce projet) et règlement d'exécution (UE) 2025/302 (intitulés officiels des champs
  des annexes I et III). © Union européenne, https://eur-lex.europa.eu/ - réutilisation autorisée
  (décision 2011/833/UE de la Commission). Seule la version publiée au Journal officiel de l'UE fait foi.
- **ISO/IEC 27701:2025** : norme protégée par le droit d'auteur (© ISO/IEC). Seuls les numéros
  des tables et des objectifs de l'Annexe A sont repris ; leur objet est résumé par ce projet et la
  correspondance avec l'Annexe A ISO 27001 est indicative. Ce projet n'est pas affilié à l'ISO ni à
  la CEI : [iso.org](https://www.iso.org/standard/27701).
- **ISO 22301:2019** : norme protégée par le droit d'auteur (© ISO). Seuls les numéros d'articles
  sont repris ; leur objet est résumé par ce projet et la correspondance avec l'Annexe A ISO 27001
  est indicative. Ce projet n'est pas affilié à l'ISO :
  [iso.org](https://www.iso.org/standard/75106.html).
- **ISO/IEC 42001:2023** : norme protégée par le droit d'auteur (© ISO/IEC). Seuls les numéros des
  groupes de l'Annexe A sont repris ; thèmes et résumés sont rédigés par ce projet et la
  correspondance avec l'Annexe A ISO 27001 est indicative. Ce projet n'est pas affilié à l'ISO ni à
  la CEI : [iso.org](https://www.iso.org/standard/81230.html).
- **IEC 62443-2-1:2024 et 62443-3-3:2013** (référentiel facultatif) : norme payante, © IEC et ISA. Seuls
  les numéros officiels sont repris ; les libellés et la correspondance avec l'Annexe A ISO 27001 sont
  écrits par ce projet, qui n'est affilié ni à l'IEC ni à l'ISA :
  [webstore.iec.ch](https://webstore.iec.ch/publication/7033), [isa.org](https://www.isa.org/standard/isa-62443-2-1).
- **IT-Grundschutz (BSI)** (référentiel facultatif) : aucun texte du BSI n'est livré. Le catalogue Grundschutz++, que
  vous importez vous-même, est publié par le BSI sous licence CC BY-SA 4.0 ; sa source et sa licence sont affichées
  dans le plugin. Ce projet n'est pas affilié au BSI :
  [Stand-der-Technik-Bibliothek](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek).
- **ISO/IEC 23894:2023** : norme protégée par le droit d'auteur (© ISO/IEC). Seuls des numéros d'articles et
  d'annexes sont repris ; intitulés, résumés et correspondances sont rédigés par ce projet. Ce projet n'est pas
  affilié à l'ISO ni à la CEI : [iso.org](https://www.iso.org/standard/77304.html).
- **PCI DSS v4.0.1** : standard protégé par le droit d'auteur (© PCI Security Standards Council).
  Seuls les numéros des douze exigences sont repris ; résumés et regroupement sont rédigés par ce
  projet et la correspondance avec l'Annexe A ISO 27001 est indicative. Ce projet n'est pas affilié
  au PCI SSC : [pcisecuritystandards.org](https://www.pcisecuritystandards.org/document_library/).
- **Règlement (UE) 2024/1689 « AI Act »** : intitulés officiels des articles d'après la version
  consolidée publiée sur [EUR-Lex](https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02024R1689-20260727) ;
  les obligations sont résumées par ce projet. © Union européenne, https://eur-lex.europa.eu/ -
  réutilisation autorisée (décision 2011/833/UE de la Commission). Seule la version publiée au
  Journal officiel de l'UE fait foi. La correspondance avec l'Annexe A ISO 27001 est indicative.
- **Référentiel de certification HDS v2.0** : publié par l'Agence du Numérique en Santé
  ([esante.gouv.fr](https://esante.gouv.fr/offres-services/hds/certification-hebergeur-de-donnees-de-sante)),
  approuvé par l'arrêté du 26 avril 2024, document public. Les numéros d'exigences sont les numéros
  officiels ; les exigences sont résumées par ce projet et la correspondance avec l'Annexe A ISO
  27001 est indicative. Seul le référentiel publié par l'ANS fait foi.
- **Programme CaRE** (ministère de la Santé, Agence du numérique en santé) : arrêtés du 18 mars 2024, du
  22 janvier 2025, du 3 juillet 2025, du 8 septembre 2025 et du 27 janvier 2026, lus au Journal officiel
  dans les [données ouvertes de la DILA](https://www.data.gouv.fr/datasets/jorf-les-donnees-de-l-edition-lois-et-decrets-du-journal-officiel),
  sous [Licence Ouverte / Open Licence (Etalab)](https://www.etalab.gouv.fr/licence-ouverte-open-licence/), et
  documents de l'ARS Normandie. Sont repris les codes, les valeurs cibles et les dates (vérifiés le 28
  décembre 2026) ; les libellés, les preuves et les correspondances, indicatives, sont rédigés par ce
  projet, que l'Agence n'approuve pas. Seuls les textes officiels font foi.
- **MonServiceSécurisé** : référentiel de mesures (version 2) publié par l'ANSSI dans le code source
  du service ([github.com/betagouv/mon-service-securise](https://github.com/betagouv/mon-service-securise)),
  sous licence [Apache 2.0](https://www.apache.org/licenses/LICENSE-2.0) ; mesures RGPD issues de la
  CNIL. Les identifiants des mesures sont repris, les thèmes sont résumés par ce projet et la
  correspondance avec l'Annexe A ISO 27001 est indicative. Ce projet n'est pas affilié à l'ANSSI.
- **ETSI EN 319 401 V3.2.1 (2026-01)** : norme protégée par le droit d'auteur (© ETSI, tous droits
  réservés), téléchargeable gratuitement sur [etsi.org](https://www.etsi.org/deliver/etsi_en/319400_319499/319401/03.02.01_60/).
  Seuls les numéros des paragraphes sont repris ; résumés et correspondance avec l'Annexe A ISO 27001
  sont rédigés par ce projet, qui n'est pas affilié à l'ETSI.
- **Secure Controls Framework (SCF)** : identifiants et noms des 34 domaines, © SCF Council, sous
  licence [CC BY-ND 4.0](https://creativecommons.org/licenses/by-nd/4.0/), reproduits sans
  modification et non traduits ([securecontrolsframework.com](https://securecontrolsframework.com/)).
  La correspondance avec l'Annexe A ISO 27001 est indicative et rédigée par ce projet (elle ne
  reprend pas celle du SCF) ; ce projet n'est ni affilié au SCF Council ni approuvé par lui.
- **SOC 2 / Trust Services Criteria** : critères protégés par le droit d'auteur (© AICPA). Seuls
  leurs identifiants sont repris ; les résumés sont rédigés par ce projet et la correspondance avec
  l'Annexe A ISO 27001 est indicative (elle ne reprend pas celle de l'AICPA). Ce projet n'est pas
  affilié à l'AICPA : [aicpa-cima.com](https://www.aicpa-cima.com/topic/audit-assurance/audit-and-assurance-greater-than-soc-2).
- **Guide d'hygiène informatique de l'ANSSI (42 mesures)** : intitulés des 42 mesures et des
  10 thèmes reproduits d'après le guide « Renforcer la sécurité de son système d'information en
  42 mesures », version 2.0 de septembre 2017, publié par l'
  [ANSSI](https://cyber.gouv.fr/publications/guide-dhygiene-informatique) sous
  [Licence Ouverte / Open Licence (Etalab)](https://www.etalab.gouv.fr/licence-ouverte-open-licence/).
  La traduction anglaise et la correspondance avec l'Annexe A sont indicatives et établies par
  ce projet ; ce projet n'est ni affilié à l'ANSSI ni approuvé par elle.
- **ENS, Esquema Nacional de Seguridad (Espagne)** : Real Decreto 311/2022, texte consolidé à caractère
  informatif mis à jour le 6 novembre 2024
  ([boe.es](https://www.boe.es/buscar/act.php?id=BOE-A-2022-7191)). Basado en datos de la Agencia Estatal
  Boletín Oficial del Estado. Sont repris les numéros des mesures et des renforts de l'Annexe II et les
  niveaux où ils sont exigés ; les libellés et les correspondances, indicatives, sont rédigés par ce
  projet, que l'Agence n'approuve ni ne parraine. Seul le texte publié au journal officiel fait foi.
- **II 901 (systèmes sensibles et Diffusion Restreinte)** : instruction interministérielle
  n° 901/SGDSN/ANSSI du 28 janvier 2015, lue dans la copie publiée par la
  [direction générale de l'armement](https://armement.defense.gouv.fr/sites/default/files/2022-03/7.%20IGI%20901%20du%2028%2001%2015%20pour%20les%20SI%20sensibles_0.pdf).
  Seuls les numéros d'article et les codes des règles sont repris ; les libellés et les
  correspondances, indicatives, sont rédigés par ce projet, qui n'est ni affilié à l'ANSSI ni
  approuvé par elle. Seul le texte officiel fait foi.
- **RGS 2.0 (référentiel général de sécurité)** : corps du texte, version 2.0 du 13 juin 2014, publié par l'
  [ANSSI](https://cyber.gouv.fr/reglementation/reglementation-identite-confiance-numerique/securite-echanges-voie-electronique/referentiel-general-de-securite/documents-referentiel-general-de-securite/).
  Seuls les numéros de chapitre et de section sont repris ; les libellés et les correspondances,
  indicatives, sont rédigés par ce projet, qui n'est ni affilié à l'ANSSI ni approuvé par elle.
  Seul le texte officiel fait foi. Sa base légale a été abrogée par la loi n° 2026-1234 du
  23 décembre 2026 ([dossier législatif](https://www.senat.fr/dossier-legislatif/pjl24-033.html)).
- **ISO/IEC 27090:2026** (sécurité des systèmes d'IA) : document protégé par le droit d'auteur
  (© ISO/IEC 2026). Seuls ses numéros de section sont repris ; l'objet de chaque section, les
  risques types d'IA et la correspondance avec l'Annexe A ISO 27001 sont rédigés par ce projet,
  qui n'est affilié ni à l'ISO ni à l'IEC. Le texte de la norme s'obtient auprès de
  l'[ISO](https://www.iso.org/standard/27090) ou de l'organisme national de normalisation.

## Traductions

Le plugin est traduit en français, anglais, allemand, espagnol, italien, polonais et portugais
(Brésil). **Les contributions de traduction sont bienvenues sur [Hosted Weblate](https://hosted.weblate.org/engage/glpi-iso27001-management/)** :
corriger un terme, améliorer le vocabulaire métier ou ajouter une langue se fait directement dans
le navigateur, sans Git. Weblate propose ensuite les traductions par une Pull Request, relue avant
d'être fusionnée.

## Réutilisation et citation

Ce projet est sous licence **GPL-3.0-or-later**. Si vous reprenez du code, même partiellement, sans
forker le dépôt : conservez les en-têtes de copyright et le fichier [NOTICE](NOTICE), gardez la même
licence avec le code source, indiquez vos modifications et citez le projet d'origine
(https://github.com/parime/glpi-iso27001-management). Pour citer le projet, voir [CITATION.cff](CITATION.cff) (bouton « Cite this repository »
de GitHub). Les assistants de code trouveront ces consignes dans [AGENTS.md](AGENTS.md).

## Licence

Distribué sous licence [GNU GPLv3](LICENSE). Projet gratuit, communautaire, sans fonctionnalité
payante obligatoire. Les extraits de référentiels tiers (CIS Controls, NIST CSF, NIS2, DORA, guide ANSSI) restent sous
leur licence d'origine : voir l'avertissement ci-dessus.

## Contribuer

Les contributions sont bienvenues. Voir [CONTRIBUTING.md](CONTRIBUTING.md),
[CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) et [GOVERNANCE.md](GOVERNANCE.md).

## Sécurité

Pour signaler une vulnérabilité, **ne pas ouvrir d'issue publique** : voir la procédure décrite
dans [SECURITY.md](SECURITY.md).

## Support

Voir [SUPPORT.md](SUPPORT.md) pour les canaux d'aide et de discussion.
