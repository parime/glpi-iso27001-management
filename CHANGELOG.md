# Changelog

Toutes les évolutions notables de ce projet sont documentées dans ce fichier.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), et ce projet adhère au
[Semantic Versioning](https://semver.org/lang/fr/) (`MAJEUR.MINEUR.CORRECTIF`).

## [Unreleased]

## [2.129.0] - 2027-01-01

### Added

- **IT-Grundschutz du BSI appliqué objet par objet** (issue #1873). Après l'import et l'activation du catalogue
  Grundschutz++ du BSI, l'écran Réglementations > Guides nationaux > IT-Grundschutz permet de décrire des objets
  cibles (une application, un processus, un équipement, un lieu, ou un groupe d'éléments semblables). Chaque objet
  reçoit les exigences de ses catégories et de son niveau de sécurité, normal ou élevé.
- Chaque exigence se vérifie sur chaque objet : statut, justification, responsable, échéance et preuve, une par une
  ou plusieurs à la fois. Le taux de conformité distingue les exigences obligatoires (MUSS), attendues (SOLLTE) et
  facultatives (KANN) ; il existe aussi en carte de tableau de bord. Les exigences non tenues se reprennent dans un
  risque du registre, et un risque existant peut être lié à un objet cible.
- Le plugin ne contient aucun texte du BSI : vous importez le catalogue vous-même, sa source et sa licence
  (CC BY-SA 4.0) sont affichées. Pour un catalogue déjà importé, choisissez « Importer une nouvelle version » avec le
  même fichier afin de compléter les niveaux et les catégories.

- **État des connecteurs** (idée reprise du plugin Docker Inventory). Un tableau en tête de Configuration >
  Connecteurs montre la dernière lecture de chaque outil réglé, la raison d'un échec et l'étape suivante. Les pages
  qui dépendent d'un outil annoncent une lecture en échec en haut de la page : une liste ancienne ne passe plus pour à
  jour. Chacun ne voit que les outils des pages et des entités auxquelles il a accès.
- Import CSV de la SoA : les en-têtes `applicability` et `implementation_status` sont acceptés, comme les en-têtes
  français du fichier exporté.

### Changed

- Un référentiel personnalisé auquel des objets cibles sont rattachés ne peut plus être supprimé (issue #1873) :
  supprimez d'abord les objets, ou désactivez seulement le référentiel.

- **Formulaires de connexion** : les champs confidentiels (mots de passe, clés, jetons) sont à saisir de nouveau après
  un refus ; un message le rappelle au-dessus du formulaire.
- **Développement sécurisé** : l'adresse d'un dépôt de code s'enregistre sans identifiant ni mot de passe.

- **Une question avant chaque suppression** : une soixantaine de boutons supprimaient, retiraient ou remettaient à zéro
  sans demander confirmation. La question dit ce qui est perdu et ce qui est gardé. Un test refuse un nouveau bouton
  sans question.

### Fixed

- Imports CSV des alertes EDR, de la journalisation, de l'authentification multifacteur, des partages, du coffre-fort et
  des contrôleurs de serveurs : une colonne française avec un accent (« Hôte », « Gravité », « Modèle ») n'était pas
  reconnue. Les noms français sont acceptés avec ou sans accents.
- Coffre-fort : un fichier avec une colonne française de secret (« Clé API », « Code PIN », « Jeton ») est refusé en
  entier, comme avec son nom anglais.
- Quiz d'une formation : le bouton d'envoi de la copie n'apparaît plus deux fois.

## [2.128.0] - 2027-01-01

### Added

- **Vues toutes prêtes au-dessus des registres** : risques, plan de traitement, mesures, preuves, audits et
  non-conformités montrent d'un clic ce qui demande une action (à traiter en premier, en retard, à examiner,
  à renouveler) ou ce qui vous concerne. La liste s'ouvre comme avant.
- **Registre vide : quoi faire et où aller**. Un encadré explique comment commencer et y mène. Tant que rien
  n'est inscrit, le tableau de bord affiche « Par où commencer ? » avec les étapes que le profil peut faire.
- **Sommaire dans les réglages** : un onglet long commence par la liste de ses réglages, et la page revient sur
  le réglage que vous venez d'enregistrer.

- **Accessibilité : messages d'erreur, écrans étroits et infobulles** (issue #663). Un champ refusé porte son message,
  lu par les lecteurs d'écran ; les textes d'aide sont reliés à leur champ. À 320 px de large, les pages ne
  défilent plus dans les deux sens. L'explication d'un badge s'affiche aussi au clavier et se ferme avec Échap. La
  courbe de la simulation des pertes a un tableau de ses valeurs.

### Changed

- **Contrôles de cohérence** (issue #2035) : une règle « Fiches sans titre » liste les fiches enregistrées sans titre
  avant cette version. Elles restent modifiables.
- **Contrôles automatiques plus rapides** (intégration continue, sans effet sur le plugin installé) : les vérifications
  dans un vrai GLPI 11 et 12 (matrice d'accès, XSS, erreurs JavaScript, accessibilité, anciennes adresses, purge)
  tournent dans des jobs parallèles au lieu d'un seul job d'une heure par version. Les mêmes contrôles sont exécutés.

- **Fiche d'une mesure plus courte** : les attributs et les correspondances avec d'autres référentiels sont
  repliés sous les champs à remplir. Aucun champ n'est retiré.
- **Aide « À quoi sert cette page ? »** : ouverte à la première visite d'une page, repliée ensuite.
- **Un seul mot par notion en français** : « mesure » pour l'Annexe A, « réduire » au lieu de « mitiger »,
  « probabilité » pour les risques, « Carte des risques ». Un fichier CSV qui contient « Mitiger » reste reconnu
  à l'import.
- **Liste des risques** : les boutons qui répétaient les onglets sont retirés ; l'export PDF reste.

### Fixed

- **Gros dossiers de preuves** (issue #2030) : la génération s'arrêtait faute de mémoire dès environ
  2 000 pièces, et sa durée s'envolait avec leur nombre. L'archive est maintenant écrite en une fois et
  l'index mis en page par parties, dans un seul PDF : 5 000 pièces passent avec la mémoire habituelle
  de GLPI (256 Mo).
- **Index du dossier de preuves complet** (issue #2030) : au-delà d'une vingtaine de pièces pour une même
  mesure, les dernières sortaient de la page. Chaque pièce a maintenant sa propre ligne. Un dossier déjà
  archivé garde son ancien index : le générer de nouveau si une mesure a beaucoup de pièces.
- **Archive du dossier de preuves** (issue #2030) : la copie temporaire est retirée du serveur dès la fin
  de la génération, et un échec d'enregistrement (type ZIP refusé, disque plein) est signalé au lieu de
  donner un dossier vide.

- **Fiches sans titre** (issue #2035) : une fiche ne s'enregistre plus sans son titre (ou son nom, son sujet, sa
  description pour une action), depuis un formulaire, une action en masse, un import ou l'API, et une modification ne
  peut plus l'effacer. Les tâches planifiées et les connecteurs continuent de créer leurs fiches, avec un titre
  provisoire si la source n'en donne pas.
- **Formulaire refusé par le serveur** (issue #2035) : la saisie revient dans le formulaire et le message est écrit
  sous le champ à corriger, ou au-dessus du formulaire quand il ne désigne pas un champ. Les fichiers joints sont à
  choisir de nouveau.
- **Infobulles au clavier** (issue #2035) : l'explication suit son élément quand la page défile, au lieu de se fermer.
- **Listes d'utilisateurs** (issue #2035) : dans 16 formulaires (évaluation d'une application, demandes de preuves,
  liste de contrôle d'audit, campagne de maturité...), le libellé d'une liste d'utilisateurs désigne maintenant bien
  sa liste, y compris quand la page en a plusieurs.
- **Exigences ISO/IEC 27035, vulnérabilités d'un poste, nomenclatures d'un fournisseur** (issue #2035) : liens
  soulignés et assez espacés pour être visés, ordre des titres respecté.

- **« Mon espace GRC » et la déclaration d'applicabilité sur téléphone** : la page ne déborde plus en largeur.
- **Pluriels** : « 1 action », « 0 mesure » au lieu de formes entre parenthèses ou toujours au pluriel.

- **Pages publiques** (signalement anonyme, questionnaire et signalement d'un fournisseur, issue #663) : après un envoi
  refusé, le premier champ en cause reçoit le focus et chaque message renvoie à son champ ; les questions nomment leur
  groupe de champs.
- **Graphiques** (issue #663) : textes lisibles dans les palettes sombres, dessin ajusté à la largeur de l'écran.
- **Tableau QRQC** (issue #663) : l'état de chaque jour se lit aussi à une icône, pas seulement à sa couleur.

## [2.127.0] - 2026-12-31

### Added

- **Rapports de tests d'intrusion lus automatiquement** (issue #2017, mesures A.8.8 et A.8.29). GLPI lit chaque heure
  les rapports ZAP, Nuclei, Nmap et Burp Suite déposés dans un dossier du serveur, pour l'entité et le test
  d'intrusion choisis dans Configuration > Parc. Désactivé par défaut : le serveur doit d'abord permettre un dossier
  (`PLUGIN_GRCMANAGER_SCAN_DIRS` dans `config/local_define.php`). La page des rapports de scanners montre chaque
  fichier lu ou refusé, avec la raison. Un même rapport n'est jamais importé deux fois, aucun fichier n'est supprimé,
  et un échec est signalé une seule fois.
- **Vulnérabilités signalées par les scripts de Nmap** (issue #2017) : celles des scripts de la catégorie « vuln » et
  du script « vulners » deviennent des constats, avec leur CVE et leur gravité quand Nmap les donne.

- **Import du nouveau fichier d'une preuve suivie** (issue #2021, article 7.5). Quand une source surveillée
  propose un renouvellement, **Importer le fichier et renouveler** copie le fichier dans les documents de
  GLPI, le rattache à l'élément et renouvelle la validité. Seulement sur clic : la vérification ne lit que
  les noms, les tailles et les dates.
- **Plusieurs périmètres pour le dossier de preuves planifié** (issue #2021) : chacun a sa fréquence, sa
  personne responsable et son nombre de dossiers conservés. Le réglage existant est gardé. L'échec d'un
  périmètre n'empêche pas les autres.
- **Deux notifications, livrées désactivées** (issue #2021) : « Renouvellement de preuve proposé », à la
  personne responsable du renouvellement, et « Dossier de preuves planifié prêt », à qui peut lire le dossier.

- **État des services : retour au vert complété** (issue #2022, mesures A.5.24, A.5.26 et A.5.30). Quand le
  retour automatique est activé, lier un Problème déjà résolu à un service en panne le repasse en
  opérationnel. Le message affiché au retour au vert est préréglé (« Service rétabli ») et se modifie dans
  la configuration du plugin, bloc « État des services » ; vide, aucun message n'est affiché. Chaque
  changement d'état, manuel ou automatique, est inscrit au journal d'audit de sécurité.
- **Dependency-Track : indicateur de risque et carte du tableau de bord** (issue #2022, mesures A.8.28 et
  A.8.30). Nombre de constats critiques ou élevés encore ouverts des applications rattachées à un projet,
  dans les entités visibles.
- **Canal d'alerte anonyme : suivi du récapitulatif quotidien** (issue #2022, mesure A.6.8). Un encadré, dans
  les réglages et sur la liste des signalements, avertit quand la tâche planifiée `whistleblowdigest` n'a pas
  tourné depuis un jour. À l'installation, elle suit le mode de la tâche d'envoi des courriels de GLPI. Les
  sauvegardes du plugin contiennent les signalements et les échanges, sans les données de travail du canal.

- **Plans de continuité : approbateur prévenu, réponse sans droit, dépendances choisies dans la cartographie**
  (issue #2026, mesures A.5.29 et A.5.30). Un approbateur sans droit sur la continuité lit la version figée et répond
  depuis Mon espace GRC, comme pour les politiques ; son remplaçant déclaré peut répondre pendant une absence si ce
  type de décision est délégable. Nouvel onglet « Dépendances » : les éléments dont dépendent les processus couverts
  sont proposés depuis la cartographie du système d'information, puis rangés par ordre de reprise et figés avec le
  plan. Trois notifications, désactivées à l'installation : approbation demandée, décision, plan à revoir.
- **Dossiers de vie privée confiés au groupe DPO** (issue #2026, RGPD articles 12, 33 et 35). Une demande de droits ou
  une violation peut être confiée à un groupe : elle apparaît dans Mon espace GRC de ses membres tant que personne
  n'est nommé. L'avis du DPO sur une analyse d'impact se signe, par un membre du groupe DPO ou son remplaçant ; une
  modification de l'analyse retire la signature. Quatre notifications, désactivées à l'installation : nouvelle demande,
  nouvelle violation, échéance proche ou dépassée, sans jamais citer de personne. Le bloc « Rôles du SMSI » propose
  d'ajouter le groupe DPO aux notifications existantes, sur clic.

### Changed

- Page des rapports de scanners (issue #2017) : un rapport plus ancien qu'un contre-test ne change plus le résultat de
  ce contre-test.

### Fixed

- **Preuves suivies dans un très grand dossier** (issue #2021) : au-delà de 1 000 fichiers, sur le serveur ou
  dans SharePoint, le plus récent pouvait être manqué. Le dossier est lu jusqu'au bout ; s'il est trop
  grand, la page le dit et aucun renouvellement n'est proposé.

- **État des services sous GLPI 11** (issue #2022) : la liste « Services affichés » reprend les services déjà
  choisis, et enregistrer le bloc de réglages les conserve.

## [2.126.0] - 2026-12-31

### Added

- **Licences des images et alertes d'exécution de l'inventaire Docker** (issue #2000, mesures A.5.32 et
  A.8.16). Avec le plugin Inventaire Docker 0.34.0 ou plus récent, le champ « Preuves de l'inventaire
  Docker » montre sur A.5.32 les services dont le SBOM est connu et ceux qui ont une licence surveillée
  ou inconnue, et sur A.8.16 les alertes de Falco des derniers jours, par priorité, avec la dernière
  lecture de chaque connexion. Un service sans SBOM, une liste de licences vide ou une lecture ancienne
  sont signalés. Lecture seule ; rien ne change sans le plugin ou avec une version plus ancienne.

- **Écarts de chiffrement en CSV** (issue #2004, mesures A.8.24 et A.8.1). Le bouton « Exporter les écarts
  (CSV) » de la page Chiffrement des disques télécharge tous les écarts, limités aux ordinateurs que la
  personne peut lire. Le cadre de preuve figure aussi sur les mesures A.7.9 (biens hors des locaux) et
  A.7.10 (supports de stockage).
- **Correctifs dans la préparation à la certification** (issue #2004, mesure A.8.8). L'étape de la
  Déclaration d'Applicabilité donne le taux d'ordinateurs dans leur délai cible, les retards et les serveurs
  critiques en retard, sans changer l'état de l'étape.
- **Rapport de site archivé comme preuve** (issue #2004, mesures A.7.1 à A.7.14). Le rapport PDF d'une
  évaluation terminée peut être archivé sur chaque mesure évaluée. Une évaluation dont un rapport est archivé
  ne peut plus être supprimée tant que ce rapport est conservé. L'onglet « Sécurité physique » d'un lieu a un
  lien PDF sur chaque ligne.

- **Dossier de preuves plus complet** (issue #2005, mesures A.5.1, A.5.19 et A.5.27). Le dossier
  comprend maintenant les documents joints directement aux politiques et aux risques fournisseurs,
  ainsi que les rapports post-incident archivés. L'index PDF les range dans leurs propres parties.
  Le rapport d'un incident lié à une alerte interne ou à une violation de données personnelles n'est
  pas ajouté : il se remet à la main si besoin.
- **Dossier de preuves depuis l'espace auditeur** (issue #2005). Une personne qui a déjà le droit de
  l'ouvrir trouve, sur la page de l'audit, le bouton de téléchargement du dernier dossier du
  périmètre et le lien vers la page des dossiers.
- **Rappel des délais de l'organisme de certification** (issue #2005, article 10.2). Dans les sept
  jours avant la date d'envoi du plan d'actions ou des preuves, le responsable de l'audit et ceux des
  constats encore à envoyer peuvent recevoir un rappel, une fois par délai. La notification est
  **désactivée par défaut** : elle s'active dans Configuration > Notifications, « Échéance de
  l'organisme de certification proche ». Ces deux délais apparaissent aussi dans le calendrier de conformité.
- **Plan d'actions envoyé pour plusieurs constats** (issue #2005). L'onglet Réponse à l'organisme
  permet de cocher les constats et de noter l'envoi à la date du jour en une fois.
- **Indépendance des auditeurs étendue** (issue #2005, article 9.2, ISO 19011). Un audit interne
  indique les processus métier qu'il audite : leur propriétaire et les membres de leur service sont
  comparés aux auditeurs, et chaque conflit se justifie comme les autres. Un auditeur qui est aussi
  la personne interrogée sur une ligne de sa grille est signalé, sans bloquer l'audit.

- **Mesures bloquées : filtre par catégorie et export CSV** (issue #2007). La page n'affiche, ne
  compte et n'exporte que la catégorie choisie ; le fichier reprend le filtre et le tri de l'écran.
- **Mesures bloquées : nouvelles sources** (issue #2007). Imports Docker Inventory trop anciens
  (A.5.9), images de conteneurs vulnérables (A.8.8), configuration à risque et exceptions expirées
  (A.8.9), fiches de remise ou de restitution AssetSign expirées sans signature (A.5.9, A.5.10,
  A.5.11), charte informatique non signée par tous (A.5.10, A.6.3), politiques en attente
  d'approbation ou refusées (A.5.1). La Déclaration d'Applicabilité non approuvée est signalée une
  fois pour toute la page, sans compter comme un blocage de chaque mesure.
- **Alerte avant l'échéance d'une licence logicielle** (issue #2007, A.5.32), à activer dans
  **Configuration > Plugins > GRC Manager**, onglet Parc : une notification par entité pour les
  licences utilisées, bientôt expirées et sans renouvellement saisi, une seule fois par date
  d'échéance. Désactivée par défaut.
- **Écarts de compétence : destinataire « Responsable hiérarchique de la personne »** (issue #2007),
  à ajouter dans la notification GLPI. Il reçoit les écarts de ses collaborateurs qu'il peut lire.

- **Suites données aux constats de tests d'intrusion et de scanners** (issue #2012, mesures A.8.8 et A.8.29).
  Un constat peut être classé « risque accepté » ou « faux positif », avec un motif obligatoire, son auteur
  et sa date. Accepter le risque crée une dérogation à faire approuver par une autre personne, avec une date
  de révision : à l'échéance, le constat est de nouveau à traiter. Un risque accepté reste compté parmi les
  constats ouverts ; un faux positif en sort et est compté à part. Une non-conformité s'ouvre en un clic,
  une seule par constat, avec un lien dans les deux sens. Tous les contre-tests d'un constat sont conservés ;
  ceux déjà enregistrés sont repris.
- **Historique des tests automatiques d'une mesure utilisable comme preuve** (issue #2012). Un clic ajoute un
  PDF des douze derniers mois aux documents de la mesure, donc au dossier de preuves. Un test d'efficacité
  est proposé d'après cet historique et n'est enregistré qu'après votre clic. Nouvelle notification
  « Test automatique d'une mesure revenu au vert », livrée désactivée.

- **Dossier de preuves généré automatiquement** (issue #2013, article 7.5). Dans **Configuration >
  Plugins > GRC Manager**, une planification prépare le dossier chaque semaine, mois, trimestre ou
  année. Le dossier est celui que la personne responsable désignée obtiendrait en cliquant elle-même
  sur le bouton : mêmes documents, mêmes lecteurs. Le nombre de dossiers planifiés conservés se
  règle ; un dossier généré à la main ou rattaché à une fiche n'est jamais supprimé. Un échec
  s'affiche sur la page et prévient la personne responsable. Désactivé par défaut ; demande le
  planificateur du système (mode CLI).
- **Direction destinataire des rapports d'audit interne** (issue #2013, article 9.2). La configuration
  désigne les personnes ou les groupes de la direction : le destinataire de la remise se choisit
  parmi eux, et une notification, désactivée par défaut, les prévient. Livré vide : rien ne change.
- **Date choisie au moment de planifier un audit** depuis le programme (issue #2013) : la date proposée
  peut être changée, dans l'année de la case.
- **Plan d'échantillonnage de l'organisme et mesures bloquées en PDF** (issue #2013), avec le cycle, le
  filtre et le tri affichés.

- **Nombre de blocages dans le titre de l'onglet « Ce qui bloque cette mesure »** (issue #2019). Il est
  calculé à chaque ouverture de la fiche avec les droits et les entités de la personne : c'est
  exactement le nombre de blocages que l'onglet lui montre. Il suit la préférence GLPI des compteurs
  dans les onglets.

### Changed

- **Écarts de compétence** (issue #2007) : un écart comblé puis réapparu est signalé de nouveau, et
  chaque destinataire reçoit les écarts des entités qu'il peut lire. Un responsable qui ne voit
  qu'une partie des entités est donc prévenu pour cette partie.

- **Risque résiduel proposé** (issue #2012) : les tests automatiques d'une mesure peuvent limiter son effet,
  avec l'explication à l'écran. Un risque déjà évalué ne change jamais seul.

- **Processus d'un constat choisi dans la liste des processus** (issue #2013). Le constat suit le
  processus quand celui-ci change de nom, et deux processus de même nom ne se confondent plus. Les
  constats existants sont reliés à la mise à jour quand un seul processus porte le nom saisi ; ce nom
  n'est jamais modifié.

- **Mesures bloquées et contrôles de cohérence plus rapides** (issue #2019). Les preuves, leurs éléments
  et leurs documents sont lus en une fois au lieu d'une dizaine de requêtes par preuve. La préparation
  à la certification, le tableau de bord et le dossier de revue de direction, qui utilisent le même
  calcul, en profitent aussi. Les résultats affichés ne changent pas.

### Fixed

- La déclaration de sauvegarde de la clé de récupération est retirée quand l'ordinateur est supprimé
  définitivement (issue #2004). La mise à jour retire aussi celles qui étaient restées.
- Le rapport PDF d'un site n'indique plus « Pas encore d'action » pour une mesure conforme ou non évaluée
  (issue #2004).

- **Notifications du plugin de nouveau réglables depuis leur fiche** (issue #2010). Dans Configuration >
  Notifications, le champ « Type » des notifications et des modèles du plugin était vide et GLPI refusait
  l'enregistrement. Elles peuvent maintenant être activées, désactivées, renommées et adressées à d'autres
  destinataires. Aucune notification ne change d'état à la mise à jour : celles qui sont livrées
  désactivées le restent.
- **Alertes d'accès au module des incidents : fiche complète** (issue #2010). Les deux notifications
  « Accès aux incidents de sécurité modifiés » et « Module des incidents de sécurité désactivé »
  n'avaient pas d'onglet principal : leur fiche permet maintenant de les activer ou de les désactiver.

- Page des rapports de scanners et onglet « Tests automatiques » : affichage des ordinateurs et des
  non-conformités aligné sur leurs fiches (issue #2012).

- **Plan d'audit de l'organisme** (issue #2013) : affichage des constats aligné sur leur liste.
- **Programme d'audit** (issue #2013) : la liste des exigences non couvertes passe à la ligne au lieu de
  dépasser de l'écran.

- **Textes illisibles dans les palettes sombres de GLPI** (#2016). Aide des formulaires, textes et boutons de
  couleur, étiquettes et fonds clairs des écrans du plugin suivent maintenant le thème, en palette sombre
  comme en palette claire. Les écrans de GLPI ne sont pas modifiés.

## [2.125.0] - 2026-12-30

### Added

- **Coûts cloud de FinOps** (issue #1992, mesures A.5.19, A.5.22 et A.5.23). Quand le plugin FinOps est
  actif et que son API de lecture des coûts est disponible, l'onglet **Sécurité** d'un fournisseur montre
  le coût des 12 derniers mois terminés et sa part dans la dépense importée ; l'onglet **Dépendances**
  d'un processus métier montre le coût des éléments liés, par fournisseur cloud, avec et sans les
  dépendances indirectes. Un montant par monnaie, jamais additionnés. Rien n'est copié dans GRC Manager,
  la criticité n'est pas modifiée, et rien ne change sans FinOps ou sans le droit de le lire.

### Fixed

- **Liens vers les listes filtrées** : les critères des liens « à échéance » et « risques ouverts » sont réunis dans un seul groupe, comme dans les autres listes.

## [2.124.0] - 2026-12-30

### Added

- **Référentiel RGS 2.0, téléservices des administrations** (issue #1882). Référentiel général de sécurité du
  13 juin 2014, facultatif et désactivé par défaut, rangé avec les autres guides de l'ANSSI.
  - Un registre par système, rattaché à un dossier d'homologation : 35 lignes pour les chapitres 1 à 7, avec état,
    exclusion justifiée, responsable, échéance, notes et preuves.
  - Export CSV et PDF, évaluation par référentiel, carte du tableau de bord, lien depuis le dossier
    d'homologation et exigences reliées affichées sur les mesures de l'Annexe A.
  - Chaque écran rappelle que la base légale du RGS a été abrogée par la loi n° 2026-1234 du 23 décembre 2026.
  - Numéros du texte officiel, libellés et correspondances rédigés par ce projet. Le contenu des annexes du RGS
    n'est pas repris.

### Changed

- **Registre II 901** (issue #1882) : même code que le registre RGS, sans changement à l'écran.

- **Contrôle des droits harmonisé, suite** : onglets, boutons et listes suivent le même contrôle de GLPI.

- **Contrôle des droits harmonisé** : la lecture et la modification des éléments passent partout par le
  même contrôle de GLPI.

### Fixed

- Les vulnérabilités du parc et la date d’activation des revues périodiques suivent l’horloge de session de GLPI, comme les dates écrites par les connecteurs ; les tests ne dépendent plus de l’heure d’exécution (#1978).

## [2.123.0] - 2026-12-30

### Added

- **Courriel à l'arrivée d'un risque signalé** (issue #1958, clause 6.1.2 et mesure A.6.8). Quand un
  collaborateur signale un risque, les personnes qui peuvent le trier dans son entité (lire, créer et
  modifier les risques) reçoivent un message avec le lien vers le signalement. Par défaut, il ne donne ni
  le titre, ni l'auteur, ni la description, comme les autres messages des registres sensibles. La
  notification « Risque signalé à trier » est créée active à l'installation et à la mise à jour ; elle se
  modifie ou se désactive dans Configuration > Notifications. Rien n'est envoyé pour les signalements déjà
  enregistrés.
- **Risques signalés dans « Mon espace GRC »** (issue #1958) : un signalement à trier y attend les mêmes
  personnes, ainsi que dans « Ce qui vous attend » sur l'accueil de la rubrique Risques et dans le récapitulatif
  personnel par courriel, jusqu'à la décision. Les signalements déjà en attente y apparaissent aussi.

- **Prévenir la personne concernée par une fuite de données** (issue #1960, mesures A.5.7 et A.5.17). Un
  nouvel événement « Fuite de données : message à la personne concernée », **désactivé par défaut**, écrit à
  l'utilisateur GLPI lié aux expositions que la surveillance vient de trouver : un seul message par personne,
  dans sa langue, avec la fuite, le site, la date et les types de données. Les consignes changent si des mots
  de passe sont exposés. Une exposition n'est jamais envoyée deux fois, et celles déjà au registre ne partent
  pas à l'activation. Le modèle se modifie dans Configuration > Notifications.
- **Action « Prévenir l'utilisateur »** (issue #1960) dans la liste des expositions, pour envoyer le message à
  la demande, y compris pour les expositions existantes. La date d'envoi est visible dans la liste, sur la
  fiche et dans son historique ; la fiche dit aussi pourquoi une personne ne peut pas être prévenue (aucun
  utilisateur, aucune adresse).

- **Tickets de remédiation par CVE et par entité** (issue #1963, mesure A.8.8). Un troisième choix, « Par
  vulnérabilité (CVE) et par entité », s'ajoute à **Regrouper les tickets** (Configuration > Plugins > GRC
  Manager, onglet Parc) ; « Par logiciel » reste le choix par défaut. Chaque CVE donne un seul ticket par
  entité, tous logiciels confondus, créé dans l'entité des machines et lié à elles seules. Les nouvelles
  machines vulnérables rejoignent le ticket ouvert, avec un suivi. Un ticket résolu ou clos n'est jamais
  rouvert : s'il reste des machines vulnérables 7 jours après sa résolution, un nouveau ticket le cite.
  Quand plus aucune machine n'est vulnérable, un suivi invite à vérifier puis à clore ; le plugin ne ferme
  rien. Les exclusions de CVE sont respectées, et une dérogation validée empêche la création automatique
  dans son entité. Au plus 10 tickets sont créés par passage : ceux qui attendent sont annoncés dans le
  journal de la tâche et dans les réglages. Un bouton de **Vulnérabilités du parc** et de « Vérifier une
  CVE » crée ou complète ces tickets à la demande. Une même CVE signalée aussi par SentinelOne ou Defender
  partage le même ticket.

- **Supervision (NMS) : Centreon** (issue #1969, mesures A.8.16, A.8.6 et A.5.30). Nouveau type de NMS,
  lu **en lecture seule** par l'API REST v2 : hôtes, problèmes confirmés et maintenances des hôtes
  servent à la couverture, aux preuves et aux indicateurs, comme avec les autres outils. Un hôte
  UNREACHABLE n'est pas compté comme DOWN, un hôte PENDING est signalé « Pas encore vérifié », et une
  maintenance en cours ou prévue s'affiche avec ses dates. Un hôte qui correspond à plusieurs actifs est
  listé, sans rattachement automatique. La disponibilité reste estimée d'après les problèmes. Seuls
  quatre chemins de lecture peuvent être appelés ; le jeton est chiffré, lié à son serveur et jamais
  réaffiché.

### Changed

- Les **types de données exposées** (issue #1960) sont traduits dans la liste, la fiche et l'onglet des
  utilisateurs.

## [2.122.1] - 2026-12-29

### Changed

- **Canal d'alerte anonyme, affluence** : au-dessus de 60 signalements en une heure, le canal reste
  ouvert. Les suivants sont acceptés et marqués **À modérer** (filtre dans la liste, bouton sur la fiche),
  et l'avis groupé suivant le dit une fois. Un signalement n'est refusé qu'au-dessus de 10 par heure
  depuis une même adresse, ou de 1 000 par heure au total. Si GLPI est derrière un mandataire inverse,
  réglez l'adresse réelle des visiteurs dans le serveur web : le tutoriel du canal explique comment.

- **Taux et relances de prise de connaissance** : une personne arrivée en cours de campagne reçoit la
  demande de lecture au passage quotidien de l'action automatique `policyacknowledgementreminder`,
  avec le même délai compté depuis son arrivée. Une personne sortie sans avoir confirmé n'est plus
  attendue ni relancée ; sa ligne reste, signalée « N'est plus dans le public ». Toutes les
  confirmations sont conservées. À la clôture, le public est figé avec le rapport.
- **À vérifier après la mise à jour** : le public défini sur chaque politique diffusée (onglet
  « Prise de connaissance »), qui décide désormais de l'accès, et que l'action automatique
  `policyacknowledgementreminder` est active. Les taux des campagnes ouvertes peuvent changer, et les
  personnes arrivées depuis leur lancement recevront une demande de lecture.

### Fixed

- **Limites de débit** : les limites horaires des pages publiques (canal d'alerte, liens fournisseurs,
  centre de confiance) et du serveur MCP sont comptées exactement, même quand beaucoup de requêtes
  arrivent ensemble ou au changement d'heure. Les compteurs d'accès de ces liens et jetons sont exacts
  eux aussi.

- **Décisions prises une seule fois** : accepter, relier ou refuser un signalement (fournisseurs, risques
  signalés, canal d'alerte), importer les incidents EDR proposés, enregistrer les réponses d'un
  fournisseur, répondre à une revue des accès, à une demande de notation ou à une approbation de
  politique, et créer un ticket, un risque ou une non-conformité depuis un élément. Deux requêtes
  simultanées donnent un seul résultat, et rien n'est enregistré si la création échoue.
- **Journal d'audit** : les entrées écrites au même moment par plusieurs personnes s'enchaînent l'une
  après l'autre ; la vérification d'intégrité ne signale plus de rupture dans ce cas.

### Security

- **Canal d'alerte anonyme, avis groupé** : les personnes habilitées sont prévenues une fois par jour, à
  partir de 8 h, par un seul courriel par entité. Il donne le nombre de signalements et de messages reçus
  les jours précédents et un lien vers la liste, à la place d'un courriel par signalement. La file de
  notifications de GLPI ne garde plus ni heure exacte ni numéro de signalement ; la mise à jour en retire
  les entrées laissées par les versions précédentes. **À vérifier : l'action automatique
  `whistleblowdigest` est active et le cron de GLPI tourne.** Les modèles de notification en place restent
  utilisables : la balise `##whistleblow.id##` donne maintenant le nombre de signalements ou de messages.
  Une notification filtrée par une recherche enregistrée est à revoir : l'avis ne porte plus sur un
  signalement précis.

- **Connecteurs : un secret enregistré reste lié à son serveur.** Changer l'adresse, le protocole, le
  port, la région ou le serveur d'un connecteur, ou désactiver la vérification du certificat, demande
  de saisir de nouveau le mot de passe, le jeton ou la clé ; sinon rien n'est enregistré et les champs
  saisis restent à l'écran. Vider l'adresse efface aussi le secret. Une même adresse écrite autrement
  est acceptée. Rien à refaire pour les connecteurs en service ; seul un secret enregistré sans
  adresse est à saisir de nouveau.
- **Réglages en fichier (YAML)** : le fichier ne change plus l'adresse d'un connecteur dont le secret
  est enregistré. La ligne est refusée avec sa raison ; faites le changement dans l'écran du
  connecteur.

- Bibliothèque `masterminds/html5`, utilisée pour produire les PDF, passée de 2.13.0 à 2.15.1 (avis publiés le
  28/12/2026).

- **Journal d'audit par entité** : chaque nouvelle entrée porte son entité, scellée dans la chaîne
  d'intégrité. La page, ses filtres et l'export CSV montrent seulement les entrées des entités
  sélectionnées dans la session. Les entrées sans entité connue (réglages généraux, comptes, et toutes
  celles écrites avant cette version) demandent l'accès récursif à l'entité racine. La vérification
  d'intégrité porte toujours sur tout le journal ; sans accès à tout le journal, elle ne donne que le
  résultat, et l'export CSV n'a pas d'empreintes. Rien ne change avec une seule entité. **À vérifier après
  la mise à jour** : les personnes qui doivent lire les anciennes entrées ont un profil sur l'entité
  racine, avec ses sous-entités.

- **Politiques : l'accès suit le public du moment.** Le texte et les documents d'une politique
  diffusée sont remis aux personnes qui font partie de son public (groupes, profils, entités) au
  moment où elles l'ouvrent, et non plus à celles du lancement de la campagne. Une personne sortie du
  public ne peut plus l'ouvrir ni la confirmer ; une personne arrivée depuis peut la lire et la
  confirmer sans attendre une nouvelle campagne.
- **Confirmations de versions remplacées** : le texte de la version en vigueur n'y est plus associé.
  C'est celui de la version confirmée quand le circuit d'approbation l'a figé, aucun sinon.
- **Politique liée à un article de la base de connaissances** : son titre n'est montré qu'aux
  personnes qui peuvent lire la politique ; les autres voient seulement « Politique de sécurité ».

## [2.122.0] - 2026-12-29

### Added

- **IEC 62443 : zones et conduits** (issue #1871). Depuis **Réglementations > IEC 62443**, le bouton
  **Zones et conduits** ouvre le découpage du site industriel : les zones (équipements qui ont les mêmes
  besoins de sécurité) et les conduits (liaisons entre deux zones). Chaque fiche porte un responsable, les
  protections en place, les équipements de GLPI rattachés et, pour chacune des sept exigences
  fondamentales, le niveau de sécurité visé et le niveau atteint (0 à 4). L'onglet **Écarts** montre, pour
  chaque niveau non atteint, les exigences du registre qui restent à mettre en œuvre, les mesures de
  l'Annexe A reliées et les risques liés ; il permet de créer le risque de cet écart dans le registre des
  risques. Les zones et conduits figurent dans la déclaration d'applicabilité en PDF. Rien ne s'affiche
  tant que le référentiel est désactivé.

- **Référentiel Swift CSCF v2026 et attestation annuelle** (issue #1886). Référentiel facultatif, désactivé
  par défaut, rangé dans les référentiels sectoriels de la configuration et dans Réglementations > Filières
  et produits. Chaque entité GLPI suivie a son type d'architecture (A1 à A4, B) et son registre : 32
  exigences, classées obligatoires ou recommandées, avec applicabilité justifiée, état, responsable, échéance et
  preuves. Un cadre suit l'attestation annuelle : état de la campagne (du 1er juillet au 31 décembre, dates
  réglables), dernière évaluation indépendante, dernière attestation envoyée, rappel au responsable dans
  Mon espace GRC. Exports CSV et PDF, évaluation par référentiel, carte du tableau de bord, correspondances
  indicatives avec l'Annexe A d'ISO 27001, NIST CSF 2.0, DORA et PCI DSS. Swift réserve son document à ses
  utilisateurs : seuls les identifiants sont repris, depuis des sources publiques. Le classement obligatoire
  ou recommandé est reconstitué à partir de ces sources et n'a pas été contrôlé sur le document de Swift :
  l'écran, le PDF et le CSV le disent, jusqu'à ce que l'entité note « Classement vérifié sur le document
  Swift » (date et personne) ; l'avertissement revient si le classement change ensuite. Les libellés sont ceux
  du projet, qui n'est pas affilié à Swift. Les exigences applicables à chaque type d'architecture n'ont pas
  pu être vérifiées : le plugin les garde toutes et l'organisation écarte celles qui ne la concernent pas.

- **Courriel à l'inscription à une formation** (issue #1956, clauses 7.2 et 7.3). Chaque personne
  ajoutée aux participants reçoit un message avec la description, le format, la date ou l'échéance, le
  lieu ou le lien de la formation, le quiz s'il existe et « Mes formations ». Seules les personnes
  nouvellement inscrites le reçoivent : rien pour les inscriptions déjà enregistrées à la mise à jour,
  ni en réenregistrant la fiche, ni pour une formation passée. Pour un programme par cycles, le message
  part à l'ouverture de chaque cycle. La notification « Inscription à une formation » est active et se
  modifie ou se désactive dans Configuration > Notifications.
- **Formations à suivre sur la page d'accueil** (issue #1956), en interface standard et en interface
  simplifiée : un encart liste les formations en attente de la personne connectée et mène à « Mes
  formations ». Rien ne s'affiche quand il n'y en a pas.

### Changed

- **Encart d'état des services** de l'accueil simplifié (issue #1956) : lisible avec les thèmes sombres.
- **« Mes formations »** (préférences, issue #1956) donne le format, le formateur, le lieu et la
  description de chaque formation, et un bouton « Ouvrir la formation » placé avant le quiz quand le
  champ « Lieu ou lien » contient une adresse http ou https.

### Fixed

- **Barres d'onglets** : à 1280 px de large, chaque barre des rubriques tient sur une ligne et montre tous
  ses onglets, dans les 7 langues. Les noms trop longs sont raccourcis dans la barre ; le nom complet reste
  sur la page, dans le menu et en infobulle. Un trait sépare les groupes d'onglets (#1949).
- **Écran étroit** : quand une barre défile, l'onglet de la page ouverte est toujours visible, et un onglet
  atteint au clavier est montré en entier (#1949).

- **Boutons survolés ou atteints au clavier** (issue #663) : le texte reste lisible dans tous les thèmes
  de GLPI. Un bouton rouge « contour » tombait à 1,4:1 en thème clair, un bouton gris à 2,4:1 avec
  le thème « darker » ; ils ont maintenant au moins 4,5:1.
- **Textes de couleur** (issue #663) : les libellés rouges, verts ou orange restent lisibles en thème
  clair et sombre sur tous les écrans du plugin, y compris les onglets posés sur une fiche de GLPI (champs
  manquants de l'onglet DORA d'un contrat). Le focus clavier des boutons du plugin a un contour visible.
- **Contrastes des fiches** (issue #663) : titres de section sous GLPI 11, pastille d'entité et champs en
  lecture seule.
- **Lecteurs d'écran** (issue #663) : les courbes de la trajectoire et des revues d'un risque ont une
  description en texte ; les en-têtes de tableau, les icônes et les libellés de champs sont reliés à
  leur contenu sur tous les écrans du plugin ; des boutons et des champs sans nom en ont un.
- **Rôles du SMSI** (issue #663) : un rôle dont le groupe a été supprimé de GLPI est affiché « Sans groupe »,
  sans lien vide.
- **Contrôles de cohérence** (issue #1903) : plus d'avertissement PHP quand PCI DSS n'est pas activé.

### Security

- **Éléments liés** : suite de l'harmonisation des contrôles de droits commencée dans la version
  précédente. Un lien existant est gardé quand la fiche est modifiée.

### Documentation

- **Accessibilité** (issue #663) : la déclaration précise que la conformité n'est pas établie et ce qui
  n'est pas vérifié. Une fiche décrit les cinq parcours à essayer avec le lecteur d'écran NVDA.

## [2.121.0] - 2026-12-29

### Added

- **Qualification SecNumCloud des fournisseurs, avec alerte avant échéance** (issue #1813). Quand le
  référentiel SecNumCloud est activé, l'onglet Sécurité d'un fournisseur gagne un cadre
  **Qualification SecNumCloud** : case « Prestataire qualifié SecNumCloud », date de fin de la
  qualification et service qualifié. Un badge donne l'état (non qualifié, date de fin manquante,
  valide, bientôt échue, échue). Une tâche automatique quotidienne ouvre un ticket dans l'entité du
  fournisseur 90 jours avant la date de fin, ou dès qu'elle est passée, une seule fois par échéance
  tant que le ticket reste ouvert ; changer la date de fin réarme l'alerte. Le cadre renvoie aux
  points à vérifier chez un prestataire qualifié. Écriture réservée au droit de modification des
  risques fournisseurs, dans les entités visibles, avec jeton CSRF et journal d'audit.

- **Référentiel SecNumCloud v3.2 (ANSSI), vu du prestataire ou du client** (issue #1813). Nouveau
  référentiel facultatif, désactivé par défaut, rangé dans le bloc ANSSI de l'onglet Référentiels
  et lié à la norme ISO 27001. Un réglage choisit la perspective : **prestataire cloud** (les 95
  sections d'exigences 5.1 à 19.6, résumées avec les lettres du texte) ou **client d'un prestataire**
  (18 points à vérifier chez un prestataire qualifié : qualification et attestation dans la
  convention, clauses de la convention de service, localisation des données dans l'Union,
  immunité au droit extra-européen, réversibilité, fin de contrat, information sur les incidents
  et les sous-traitants), chacun justifié par les lettres du référentiel ou de son annexe 2. Les
  exigences de protection vis-à-vis du droit extra-européen sont repérées par un badge. Carte sur
  la page Référentiels, repères « SecNumCloud 19.6 » sur les mesures de l'Annexe A, état déduit des
  mesures reliées dans l'évaluation par référentiel et le tableau de bord. Correspondance indicative
  avec l'Annexe A d'ISO 27001:2022, établie par le projet à partir de la structure de l'Annexe A de
  2013 que suit le référentiel ; aucun texte du référentiel n'est recopié.

- **Usages d'IA repérés sur le parc** (issue #1825). Nouvelle page Réglementations > Usages d'IA
  repérés, après le registre des systèmes d'IA : les logiciels inventoriés par GLPI sont comparés à
  un catalogue d'outils d'IA connus (assistants, agents, serveurs MCP, modèles locaux), puis au
  registre des systèmes d'IA et aux applications approuvées. Pour chaque outil trouvé : statut
  (déclaré, refusé mais installé, non déclaré), postes et utilisateurs concernés, plus ancienne
  installation connue et dernier inventaire. Actions proposées, jamais automatiques : inscrire
  l'outil au registre des systèmes d'IA (fiche pré-remplie), l'approuver ou le refuser comme
  application, ouvrir un ticket (un par outil et par entité tant qu'il reste ouvert, attribué au
  responsable de la fiche du registre s'il y en a un). Le catalogue livré (une vingtaine d'outils)
  se modifie dans la configuration du plugin, onglet Parc, cadre « Outils d'IA connus » ; « Rétablir
  le catalogue livré » rajoute les outils manquants sans toucher aux autres. Carte « Usages d'IA non
  déclarés » du tableau de bord, encadré d'alerte sur le registre des systèmes d'IA, et lien depuis
  l'article 26 de l'AI Act et le groupe A.4 d'ISO/IEC 42001 dans l'évaluation des référentiels. Rien
  n'est envoyé hors de GLPI ; droits du registre des systèmes d'IA et lecture des logiciels, postes et
  utilisateurs avec la lecture des ordinateurs, entités de la session et parc actif.

- **Liste des sauvegardes avec la version de leurs données** (issue #1860, report du modèle de plugin). Nouvelle commande `php bin/console plugins:grcmanager:backup:list`, en lecture seule : version des données installées, fichiers d'export et copie des tables d'avant la dernière migration, avec les colonnes « Version des données » et « Avant la mise à jour vers ». L'en-tête des nouveaux fichiers d'export porte la version des données (`data_version`) à côté de celle du plugin qui l'a écrit.

- **Périmètre du SMSI** (issue #1863, exigence 4.3). Nouvelle page Organisation du SMSI > Exigences
  et périmètre > Périmètre du SMSI, une par entité : déclaration de périmètre et limites
  organisationnelles, physiques et techniques ; éléments inclus choisis parmi les objets GLPI
  (entités, lieux, processus métier, applicatifs, groupes, fournisseurs) ou en texte libre ;
  exclusions, chacune avec sa justification ; interfaces et dépendances avec la nature de l'échange.
  Version figée (copie, empreinte SHA-256, PDF) soumise aux approbateurs choisis, sur le modèle de
  l'approbation de la matrice des responsabilités : l'auteur ne s'approuve pas, un refus suffit,
  changements depuis la version approuvée, historique des révisions, brouillon en PDF, prochaine
  revue avec rappel dans « Mon espace GRC » (versions à approuver, revue à mener). Contrôles de
  cohérence : fournisseurs au risque élevé ou critique absents des interfaces, processus métier
  exclus qui portent des risques du registre. L'exigence 4.3 renvoie désormais vers cette page et
  affiche l'état du périmètre. Réglages (fréquence de revue, approbateurs proposés) dans la
  configuration du plugin, onglet Personnes et politiques. Droits de la rubrique Organisation du
  SMSI et accès au SMSI, entité active seulement, aucune entrée publique.

- **Planification des modifications du SMSI** (issue #1864, exigence 6.3). Nouvelle page
  Non-conformités et amélioration > Modifications du SMSI, après les objectifs : chaque modification
  du système de management lui-même (nouveau site, rachat, changement d'hébergeur, réorganisation,
  nouveau référentiel, départ du RSSI...) a son objet, son motif, ses conséquences possibles, le
  maintien du SMSI pendant la modification, ses ressources, son demandeur, son responsable, sa date
  prévue et un lien facultatif vers le changement ou le projet GLPI qui porte le travail technique
  (les changements GLPI, contrôlés pour A.8.32, ne sont pas dupliqués) et vers la revue de
  direction. Une modification commence proposée ; elle est approuvée ou refusée (motif obligatoire)
  par une autre personne que le demandeur, ou seulement par les approbateurs réglés dans la
  configuration (onglet Général, cadre « Approbation des modifications du SMSI »), prévenus par la
  notification « Modification du SMSI à approuver ». Onglet « Analyse d'impact » : chaque domaine
  coché (périmètre, contexte, risques, déclaration d'applicabilité, politiques, responsabilités,
  formation, communication) devient une tâche de mise à jour avec un responsable, une échéance et
  un lien vers l'écran à mettre à jour ; la modification ne passe à « Réalisée » que lorsque ses
  tâches sont faites ou justifiées, puis la revue après mise en œuvre se note sur la fiche. Preuve
  automatique sur l'exigence 6.3 (qui pointe désormais vers ce registre), section « Modifications
  du système de management » du dossier préparatoire de la revue de direction, carte « Modifications
  du SMSI en cours » du tableau de bord, documents et historique (tâches comprises) sur la fiche.
  Droit de la rubrique « Non-conformités et amélioration », entités de la session.

- **Ressources du SMSI** (issue #1865, ISO 27001, exigence 7.1). Nouvelle page dans **Organisation du
  SMSI** : budget accordé, effectifs internes et prestataires de l'entité pour chaque exercice ;
  consommé, engagé, disponible et en attente de financement ; charge prévue comparée aux jours
  disponibles ; actions de traitement à chiffrer ou à financer ; ventilation par risque, par domaine de
  l'Annexe A et par mesure ; coût du point de score de risque gagné (résiduel saisi, sinon proposé).
- Onglet **Ressources** sur les risques (coût prévu, coût réel, charge, exercice et financement de chaque
  action) et sur les mesures (une ligne par exercice). Les coûts d'un projet GLPI lié sont lus dans le
  projet, jamais recopiés, et comptés une seule fois.
- Droit **Budget du SMSI** (lecture, modification) : sans lui, aucun montant n'est affiché. À la mise à
  jour, il est donné au Super-Admin et à la personne qui met à jour ; à attribuer aux autres profils.
- Preuve automatique sur l'exigence 7.1 et section **Ressources** dans le dossier de revue de direction.
  Les montants n'y sont repris que sur demande ; le PDF ne s'ouvre alors qu'avec le droit du budget.
- Réglages dans la configuration du plugin : devise, premier mois de l'exercice, jours travaillés par an.

- **Plan de communication** (issue #1866, exigence 7.4). Nouvelle page Organisation du SMSI >
  Communication et contacts > Plan de communication : chaque communication a son sujet, ce qui est
  communiqué, son public (texte libre, groupes, parties intéressées, contacts officiels,
  fournisseurs), son sens (interne, externe), son canal, la personne qui communique, sa première
  échéance et son rythme (celui des preuves récurrentes). Le plan est prérempli une seule fois
  (comité sécurité, revue de direction, sensibilisation, publication des politiques, information
  des parties intéressées), inactif tant qu'il n'est pas complété : une ligne supprimée ne revient
  pas. Chaque échéance d'une communication active devient une communication à réaliser, rappelée
  dans « Mon espace GRC » de l'émetteur et dans son récapitulatif personnel ; il la clôt avec la
  date réelle, un compte rendu et une pièce jointe, sans avoir besoin d'un autre droit sur le
  plugin, ou indique pourquoi elle n'aura pas lieu. Tâche automatique quotidienne
  « ismscommunications » (aucun doublon si elle est relancée, aucun courriel). Preuve automatique
  sur l'exigence 7.4 (part réalisée à temps, retards, réalisations sans pièce jointe) et carte
  « Communications prévues en retard » du tableau de bord. Réglages dans la configuration du
  plugin, onglet « Personnes et politiques » : délai de rappel, pièce jointe obligatoire. Le plugin
  n'envoie rien au public. Droit de la rubrique « Organisation du SMSI », entités de la session.

- **Criticité inhérente des fournisseurs et registre de leurs certifications** (issue #1867, mesures
  A.5.19 à A.5.22).
  - L'onglet Sécurité de la fiche Fournisseur classe le fournisseur (critique, élevé, moyen, faible)
    avant toute évaluation : données confiées, accès au système d'information, criticité des processus
    soutenus (reprise de la BIA), facilité de remplacement, localisation et sous-traitance ultérieure
    (reprises du registre des sous-traitants ultérieurs). Un niveau imposé à la main exige un motif ;
    son auteur et sa date sont affichés, et le journal d'audit garde chaque changement.
  - Le niveau propose le modèle de questionnaire, les pièces à demander et la fréquence de
    réévaluation. **Aucune échéance existante ne change toute seule** : les nouvelles dates sont
    proposées, et appliquées aux seuls risques fournisseurs que vous cochez.
  - Registre des certifications et pièces de sécurité (ISO 27001, HDS, rapport SOC 2, plan d'assurance
    sécurité, assurance...) : périmètre, organisme, numéro, dates, fichier joint. Un périmètre qui ne
    couvre pas le service acheté est signalé, et un ticket est ouvert 30 jours avant l'échéance.
  - Nouvelle page Gestion > Sécurité des fournisseurs > Fournisseurs par niveau : réévaluations en
    retard et pièces à demander ; preuve automatique sur les mesures A.5.19 et A.5.22.
  - La grille (poids, seuils, exigences de chaque niveau) se règle dans la configuration du plugin,
    onglet Risques et incidents.

- **Sécurité dans les projets GLPI** (issue #1868, mesure A.5.8). Nouvel onglet « Sécurité » sur la
  fiche Projet, sans entrée de menu. Sept questions courtes (classification des informations, données
  personnelles, nouveau fournisseur, nouveau service en ligne, exposition à Internet, continuité,
  locaux) donnent le niveau de sécurité du projet : aucun, léger ou complet. Sur demande, les exigences
  de ce niveau deviennent des tâches du projet, sans doublon si l'action est relancée. Les jalons
  (cadrage, conception, avant mise en service) sont visés dans l'ordre par un membre du groupe RSSI, ou
  par le suppléant d'un membre absent (nouveau type de décision délégable « Visa de sécurité des
  projets ») : auteur, date et motif sont gardés, un visa rouvert reste dans la liste des décisions.
  Un jalon dont une exigence n'est pas terminée ne peut être visé qu'avec des réserves motivées.
  Depuis l'onglet : créer un risque du registre relié au projet (plan de traitement), ouvrir l'AIPD,
  relier l'application approuvée et le fournisseur et voir leur état. Les types de projet soumis, les
  questions et les exigences se règlent dans Configuration > Plugins > GRC Manager, onglet Mesures, audits et preuves.
  Preuve automatique sur la mesure A.5.8 (part des projets ouverts depuis douze mois qualifiés, projets
  terminés sans visa), deux cartes de tableau de bord, une source d'indicateur de risque et les jalons
  à viser dans Mon espace GRC. La purge d'un projet efface sa qualification et ses visas.

- **Veille réglementaire** (issue #1869, mesure A.5.31 et exigence 4.2). Nouvelle page Réglementations >
  Veille réglementaire : chaque évolution d'un texte (nouveau texte, modification, acte d'exécution,
  transposition, recommandation d'une autorité, exigence d'un client) a son émetteur, son lien officiel, ses
  dates, un résumé rédigé par la personne et un responsable. Celui-ci la déclare **applicable** (analyse
  d'impact obligatoire) ou **non applicable** (motif obligatoire) dans le délai réglé, avec les obligations du
  registre et les référentiels concernés. Une évolution applicable donne des actions (mettre à jour une
  obligation, une politique, une mesure, la déclaration d'applicabilité...) avec un responsable et une
  échéance, visibles dans « Mon espace » ; elle se clôt une fois les actions faites ou justifiées. Aucun statut
  de conformité ni aucune évaluation ne change tout seul. Onglet « Veille réglementaire » sur la fiche d'une
  obligation, lien facultatif vers une modification du SMSI (exigence 6.3) quand ce registre est installé.
- **Sources publiques de la veille**, désactivées par défaut (Configuration > Plugins > GRC Manager, onglet
  Référentiels) : EUR-Lex, CNIL, Comité européen de la protection des données et Commission européenne
  (stratégie numérique), lues une fois par jour par la tâche automatique « Regulatoryfeed », avec le proxy de
  GLPI. Les publications attendent d'être suivies ou écartées par une personne ; rien n'entre seul dans le
  registre.
- Preuve automatique sur la mesure A.5.31 et l'exigence 4.2, section « Veille réglementaire » du dossier de la
  revue de direction, carte « Évolutions réglementaires à qualifier » du tableau de bord.

- **Référentiel TISAX / VDA ISA (automobile)** (issue #1870). Nouveau référentiel sectoriel,
  facultatif et désactivé par défaut, pour préparer l'auto-évaluation demandée par les constructeurs
  et leurs sous-traitants. La configuration choisit, pour chaque entité GLPI, le niveau d'évaluation
  (AL 1 à AL 3) et les modules : sécurité de l'information, protection des prototypes, protection des
  données personnelles. Le registre **Réglementations > TISAX** suit les 77 questions de la version
  2027.1 : niveau de maturité de 0 à 5 saisi dans le tableau (niveau visé : 3), conforme ou non pour
  les données personnelles, non applicable avec justification obligatoire, responsable, échéance et
  preuves. Résultat par module calculé comme dans le questionnaire, exports CSV et PDF, carte du
  tableau de bord, score dans l'évaluation par référentiel, questions reliées affichées sur les
  mesures de l'Annexe A. Les correspondances avec ISO 27001, ISO 27701 et le RGPD sont indicatives ;
  seuls les numéros officiels sont repris, les libellés courts sont écrits par le projet.

- **Référentiel IEC 62443, sécurité des systèmes industriels** (issue #1871). Référentiel sectoriel,
  facultatif et désactivé par défaut, en deux volets : le programme de sécurité de l'exploitant
  (62443-2-1:2024, 87 exigences) et les exigences sur les systèmes (62443-3-3, 51 exigences et 49
  renforcements). La configuration choisit, pour chaque entité GLPI, les volets suivis et le niveau de
  sécurité visé (SL 1 à SL 4), qui fixe les exigences demandées. Le registre **Réglementations > IEC
  62443** suit l'applicabilité et sa justification, l'état, le responsable, l'échéance et les preuves, et
  indique le niveau atteint pour chacune des sept exigences fondamentales. Déclaration d'applicabilité en
  PDF, export CSV, évaluation par référentiel, carte du tableau de bord et exigences reliées affichées sur
  les mesures de l'Annexe A. Seuls les numéros officiels sont repris ; les libellés et les correspondances
  indicatives sont écrits par le projet. Le niveau de SR 3.4, qui diffère selon les sources publiques, est
  signalé « À confirmer ». Les zones et conduits feront l'objet d'un prochain lot.

- **Référentiel BSI C5:2026, critères de sécurité des services cloud attendus en Allemagne** (issue
  #1872). Référentiel facultatif, désactivé par défaut, rangé dans les guides nationaux de l'onglet
  Référentiels. Chaque entité GLPI est réglée comme **prestataire cloud** (168 critères de base, avec ou
  sans les parts complémentaires de 79 d'entre eux) ou comme **client** (60 points qui restent à sa
  charge). Son registre, dans Réglementations, suit pour chaque critère l'applicabilité et sa
  justification, l'état, le responsable, l'échéance et les preuves ; les états se saisissent aussi
  directement dans le tableau. Taux séparés pour les critères de base et complémentaires, déclaration
  d'applicabilité en PDF, export CSV, évaluation par référentiel, carte du tableau de bord et critères
  reliés affichés sur les mesures de l'Annexe A. Correspondances indicatives avec l'Annexe A
  d'ISO 27001, ISO 27017 et ISO 27018. Seuls les numéros officiels sont repris : les libellés sont ceux
  du projet, qui n'est pas affilié au BSI.

- **Référentiel ENS, Esquema Nacional de Seguridad (Espagne, Real Decreto 311/2022)** (issue #1874).
  Référentiel facultatif, désactivé par défaut, rangé dans les guides nationaux de l'onglet Référentiels ;
  il ne dépend pas de NIS2. Pour chaque entité GLPI, le niveau des cinq dimensions de sécurité
  (confidentialité, intégrité, traçabilité, authenticité, disponibilité) donne la catégorie du système
  (BÁSICA, MEDIA ou ALTA) et choisit, parmi les 73 mesures de l'Annexe II, celles qui sont exigées et
  leurs renforts. Le registre, dans Réglementations, suit l'état, les renforts en place, l'applicabilité
  et sa justification, les mesures compensatoires, le responsable, l'échéance et les preuves. Une mesure
  à laquelle il manque un renfort exigé n'est pas comptée comme mise en œuvre, y compris après un passage
  à une catégorie supérieure. Déclaration d'applicabilité en PDF, export CSV, évaluation par référentiel,
  carte du tableau de bord et mesures reliées affichées sur celles de l'Annexe A. Correspondances
  indicatives avec l'Annexe A d'ISO 27001, NIS2 et ses déclinaisons ACN, DL 125/2025 et ReCyF. Seuls les
  numéros officiels sont repris : les libellés sont ceux du projet, le texte publié au BOE fait foi.

- **ISO/IEC 27036-2, sécurité des relations avec les fournisseurs** (issue #1876). Référentiel facultatif,
  désactivé par défaut (Configuration > Référentiels) : 23 points de la partie 2 (édition 2022), de la
  façon d'acheter à la fin d'une relation.
  - Chaque entité GLPI choisie tient son registre (Gestion > Sécurité des fournisseurs > ISO/IEC 27036) :
    applicabilité justifiée, état, responsable, échéance, notes et documents, export CSV et PDF.
  - L'onglet Sécurité de la fiche Fournisseur suit les cinq étapes de la relation : préparer, choisir,
    s'engager, suivre, terminer. À côté de chacune, ce que GRC sait déjà : risques fournisseurs, dernière
    évaluation, contrats en cours, réévaluation en retard, plan de sortie du registre DORA. L'état reste
    choisi par une personne, et aucun fournisseur n'est recopié dans un second registre.
  - Tableau et export de la situation de chaque fournisseur suivi.
  - Points reliés affichés sur les mesures de l'Annexe A (A.5.19 à A.5.23 et voisines), correspondances
    indicatives avec NIS2, DORA et NIST CSF 2.0, évaluation par référentiel et carte du tableau de bord.
  - Numéros d'articles seulement, libellés rédigés par le projet ; parties 1, 3 et 4 non couvertes.

- **ISO/IEC 27035, processus de gestion des incidents** (issue #1877). Référentiel facultatif,
  désactivé par défaut (Configuration > Référentiels) : 40 points des parties 1 et 2 (éditions 2023),
  rangés en cinq phases, de la préparation aux enseignements. Chaque entité GLPI choisie tient son
  registre (Assistance > Incidents de sécurité > ISO/IEC 27035) : applicabilité justifiée, état,
  responsable, échéance, notes et documents, export CSV et PDF. Les incidents restent dans leur
  registre : dix indicateurs y sont lus (origine du signalement, délai moyen de prise en compte et de
  confinement, notifications dans les délais, actions journalisées, incidents clos avec retour
  d'expérience et cause racine, suites en non-conformité, exercices, procédures, contacts officiels),
  sans jamais changer un état. Points reliés affichés sur les mesures de l'Annexe A (A.5.24 à A.5.28,
  A.6.8 et voisines), correspondances indicatives avec NIS2, DORA et NIST CSF 2.0, évaluation par
  référentiel et carte du tableau de bord. Numéros d'articles seulement, libellés rédigés par le
  projet.

- **Gestion des risques liés à l'IA, ISO/IEC 23894:2023** (issue #1878). Référentiel optionnel, désactivé par
  défaut : 23 articles résumés avec nos mots, reliés à l'Annexe A ISO 27001 et aux écrans de GRC, avec taux de
  conformité et références sur les mesures. Pour chaque système d'IA, une **grille de 18 points** aide à ne
  rien oublier : d'où le problème peut venir (apprentissage, autonomie, matériel...) et ce qu'il peut toucher
  (équité, vie privée, sécurité des personnes...). On relie à chaque point des risques du registre, ou on écrit
  pourquoi il ne concerne pas le système. Le niveau, le traitement et la date de revue sont lus dans le registre
  des risques ; rien n'est coté dans la grille. Les points sans réponse sont signalés, avec les risques types du
  catalogue. Un risque que la personne ne peut pas lire n'est ni nommé ni compté. Résumé sous la fiche du
  système, page **Grilles de risques d'IA**, carte « Grilles de risques d'IA à compléter ». Activer ce
  référentiel ouvre aussi le registre des systèmes d'IA.

- **Équipements radio : directive RED et normes EN 18031** (issue #1879). Nouveau référentiel facultatif,
  désactivé par défaut, à cocher sous le Cyber Resilience Act : il évalue les produits du même registre. Un
  cadre sous la fiche du produit ouvre son évaluation en cinq étapes : exigences essentielles applicables
  (réseau, données personnelles, fraude), restrictions officielles de la décision (UE) 2025/138, exigences
  des trois parties de la norme (44 codes), conclusion, approbation. L'approbation garde une copie figée avec
  son empreinte ; un changement du produit ou d'une preuve est ensuite signalé. Le plugin montre les règles et
  leur source : il ne déduit ni présomption de conformité ni besoin d'un organisme notifié. Chaque exigence
  rappelle l'état des points proches du CRA, pour préparer la bascule du 11 décembre 2027 (règlement (UE)
  2026/339). Seuls les codes et numéros d'articles de la norme, protégée, sont repris. Liste des produits,
  carte sur la page Référentiels, évaluation par référentiel et carte du tableau de bord.

- **Norme ISO 37301, management de la conformité** (issue #1880). Une nouvelle norme peut être activée dans
  la configuration du plugin (désactivée par défaut). Elle ouvre la rubrique **Conformité (ISO 37301)** :
  les 42 exigences des articles 4 à 10, résumées avec nos mots, à évaluer entité par entité avec un
  statut, une justification et une preuve, et l'écran du plugin qui aide à répondre à chacune. Le taux de
  conformité et les obligations à compléter sont proposés en cartes du tableau de bord. L'accès dépend
  d'un droit propre à la rubrique et d'un droit d'accès à la norme.
- **Obligations de conformité : contrôle associé** (issue #1880). La fiche d'une obligation indique
  désormais le contrôle en place et, si besoin, la mesure de la déclaration d'applicabilité qui y répond,
  en plus de sa source, de son propriétaire et de son risque.

- **Anticorruption : ISO 37001 et loi Sapin II** (issue #1881). Deux référentiels s'activent séparément dans
  la configuration du plugin (désactivés par défaut) et ouvrent la rubrique **Anticorruption** : les 47
  exigences d'ISO 37001:2025, résumées avec nos mots, et les huit mesures de l'article 17 de la loi Sapin
  II. Chacune s'évalue entité par entité, avec un statut, une justification et une preuve. Les critères de
  la loi sont rappelés, mais c'est à une personne de conclure si elle s'applique.
- **Risques types de corruption** (issue #1881) : cinq risques à ajouter au registre depuis le catalogue des
  risques types, si l'un des deux référentiels est actif.
- **Questionnaire d'intégrité des tiers** (issue #1881) : un modèle de questionnaire fournisseur à créer
  depuis la rubrique, puis à adapter.

- **Référentiel II 901, systèmes sensibles et Diffusion Restreinte** (issue #1882). Instruction
  interministérielle n° 901/SGDSN/ANSSI du 28 janvier 2015, référentiel facultatif, désactivé par défaut,
  rangé avec les publications de l'ANSSI. Un registre par système, rattaché à son dossier d'homologation :
  le profil du système (sensible ou Diffusion Restreinte, hors État ou administration de l'État) choisit
  les règles applicables parmi les articles 5 à 18 et les 182 règles de l'annexe 1. État, applicabilité
  justifiée, responsable, échéance, notes et preuves pour chaque règle ; export CSV et PDF, évaluation par
  référentiel, carte du tableau de bord et règles reliées affichées sur les mesures de l'Annexe A.
  Correspondances indicatives avec l'Annexe A, le guide d'hygiène ANSSI, MonServiceSécurisé, NIS2 et
  SecNumCloud. Aucune conformité ni homologation n'est déduite. Un avertissement rappelle partout de ne
  saisir aucune information Diffusion Restreinte dans une instance GLPI qui n'est pas homologuée pour cela.
  Seuls les numéros et codes officiels sont repris : les libellés sont ceux du projet.

- **Programme CaRE, cybersécurité des établissements de santé** (issue #1883). Référentiel facultatif,
  désactivé par défaut, rangé avec les référentiels sectoriels. Pour chaque entité GLPI, la forme de
  l'établissement (GHT, public, privé) et ses domaines créent un registre des prérequis et objectifs :
  domaine 1 (annuaires et exposition sur internet), domaine 1 bis (périmètre complémentaire) et domaine 2
  (continuité et reprise d'activité). Chaque fiche donne la preuve à réunir, la valeur demandée, la valeur
  atteinte, le responsable, l'échéance et les documents, et renvoie aux écrans du plugin où la preuve
  existe déjà (audits de l'annuaire, surface d'attaque, exercices de crise, plans de continuité,
  sauvegardes). Un objectif sous sa cible n'est pas compté comme mis en œuvre. Dates officielles de chaque
  domaine, rapport PDF, export CSV, évaluation par référentiel, carte du tableau de bord et
  correspondances indicatives avec l'Annexe A d'ISO 27001, NIS2, ReCyF et HDS. Aucune conclusion sur un
  financement et aucun échange avec l'Agence du numérique en santé.

- **Référentiel Cyber Essentials (NCSC, Royaume-Uni), exigences v3.3 d'avril 2026** (issue #1884).
  Référentiel facultatif, désactivé par défaut, rangé dans les guides nationaux de l'onglet
  Référentiels. Chaque entité GLPI suivie a son registre, dans Réglementations : 32 exigences en cinq
  thèmes (pare-feu, configuration sécurisée, mises à jour, comptes et accès, logiciels malveillants),
  avec applicabilité justifiée, état, responsable, échéance et preuves. La fiche propose les chiffres
  que GLPI et le plugin connaissent déjà (fin de support, correctifs, EDR et antivirus, MFA, comptes
  inactifs, revues des accès, applications approuvées, surface exposée), selon les droits de la
  personne, avec un lien vers la page d'origine. Ces chiffres ne changent aucun état et ne concluent à
  aucune conformité. Exports CSV et PDF, évaluation par référentiel, carte du tableau de bord,
  correspondances indicatives avec l'Annexe A d'ISO 27001, CIS Controls v8 et le guide d'hygiène de
  l'ANSSI. Le document du NCSC ne numérote que ses thèmes : les repères (FW-01...) et les libellés sont
  ceux du projet, qui n'est affilié ni au NCSC ni à IASME.

- **Référentiels américains NIST SP 800-53 et CMMC** (issue #1885). Deux référentiels peuvent être activés
  dans la configuration du plugin (désactivés par défaut) ; chacun ouvre son registre dans la rubrique
  **Réglementations**, sous **Filières et produits**. Les mesures ou exigences s'évaluent entité par entité,
  une famille à la fois : statut, justification, preuve, export CSV et carte du tableau de bord.
  - **NIST SP 800-53 rév. 5** : l'administrateur importe une fois le catalogue officiel du NIST (OSCAL), puis
    choisit la ligne de base LOW, MODERATE ou HIGH, ou le profil OSCAL appliqué à l'import.
  - **CMMC** : les 15 exigences du niveau 1 ou les 110 du niveau 2 (NIST SP 800-171 rév. 2), le score du
    niveau 2 selon le 32 CFR 170.24 et les exigences qu'un plan d'action ne peut pas couvrir.
  - Les correspondances avec l'Annexe A et le NIST CSF 2.0 sont indicatives. Aucune conformité ni
    certification n'est déduite, et l'écran rappelle de ne jamais saisir d'information classifiée ou CUI.

- **Incidents graves de l'AI Act dans les notifications réglementaires** (issue #1888). Quand le
  référentiel AI Act est activé, l'incident de sécurité propose « Incident grave (AI Act) » : l'équipe
  choisit le cas, le système d'IA du registre et le rôle de l'organisation, repris de la fiche du
  système. Fournisseur : signalement à l'autorité au plus tard 15 jours après la détection, 10 jours en
  cas de décès, 2 jours pour une infrastructure critique ou une infraction de grande ampleur, puis
  signalement complet, sans délai chiffré dans le règlement (article 73). Déployeur : informer
  immédiatement le fournisseur, puis l'importateur ou le distributeur et l'autorité, avec le rappel de
  suspendre l'usage si nécessaire ; si le fournisseur est injoignable, les délais de l'article 73
  s'appliquent à lui (article 26). Mêmes bandeaux, alertes, date « notifié le », cartes du tableau de
  bord, « Mon espace » et rapport post-incident que NIS2, RGPD, DORA et CRA, dont les délais ne changent
  pas. Dates d'application du règlement modifié par le règlement (UE) 2026/1744 : 2 décembre 2027
  (annexe III) et 2 août 2028 (annexe I) ; un incident détecté avant est affiché « non applicable ».
  Réglage dans la page du plugin, onglet des risques et incidents, cadre « Incidents graves des systèmes
  d'IA (AI Act) » (activé par défaut). Rien n'est envoyé à une autorité.

- **Évaluation d'impact des systèmes d'IA** (issue #1889 ; AI Act, article 27 ; ISO/IEC 42001, 6.1.4, 8.4 et
  A.5). Deux onglets sur la fiche du système d'IA, un par référentiel activé : analyse d'impact sur les droits
  fondamentaux (article 27) et évaluation d'impact ISO 42001. Questions guidées rédigées par nous (usage,
  personnes touchées, société, mesures, plaintes), droits de la Charte concernés, conclusion toujours choisie par
  la personne. « Pas concerné par l'article 27 » se note avec ses motifs. L'AIPD du traitement lié peut répondre
  à une question : son contenu ne se lit qu'avec le droit « Protection des données personnelles » et n'est jamais
  recopié. L'approbation fige un PDF avec son empreinte SHA-256 ; les versions restent consultables. Date de
  notification à l'autorité notée à la main, rien n'est envoyé. Écarts sur la fiche et deux contrôles de
  cohérence (système à haut risque sans évaluation approuvée et favorable, fiche modifiée depuis l'approbation),
  preuve automatique sur la mesure A.5.34, rappel dans le ticket de revue périodique. Droits et entité du
  registre des systèmes d'IA, aucun réglage. Source : règlement (UE) 2024/1689, version consolidée du 27/07/2026
  modifiée par le règlement (UE) 2026/1744 ; article 27 applicable au 02/12/2027.

- **Obligations AI Act suivies sur chaque système d'IA à haut risque** (issue #1890). Nouvel onglet
  « Obligations AI Act » sur la fiche d'un système classé à haut risque, sans entrée de menu : obligations
  du fournisseur et du déployeur selon le rôle (ou les deux), reliées au référentiel AI Act du plugin,
  chacune avec un état, un responsable, une échéance, une preuve prise parmi les documents du système et
  une justification, obligatoire pour « Réalisée » et « Non applicable ». Champs dédiés : annexe III ou I et
  date d'application, numéro dans la base de données de l'UE, date de la déclaration UE de conformité,
  conservation et lieu des journaux, personnes chargées du contrôle humain. La formation, les incidents
  graves, l'évaluation d'impact, l'AIPD et les fournisseurs renvoient vers leur écran. L'avancement est repris
  dans l'évaluation du référentiel AI Act et comme preuve de la mesure A.5.31 ; les obligations ouvertes
  apparaissent dans Mon espace GRC et dans une nouvelle règle des contrôles de cohérence. GRC ne conclut pas
  sur la conformité. Source : règlement (UE) 2024/1689, version consolidée du 27/07/2026.

- **Formation des utilisateurs de chaque système d'IA** (issue #1891, AI Act, article 4). Nouvel onglet
  « Formation des utilisateurs » sur la fiche d'un système d'IA, sans entrée de menu : groupes GLPI des
  utilisateurs et des exploitants, formations attendues choisies dans le registre des formations. GRC
  calcule le taux de personnes formées (sessions, cycles, dispenses et renouvellements compris), liste les
  personnes à former avec un export CSV, et inscrit d'un clic les manquantes à la formation : elles la
  voient dans Mon espace GRC et reçoivent les relances du programme existant. Preuve automatique sur la
  mesure A.6.3, à laquelle sont reliés l'article 4 et le groupe A.4 d'ISO/IEC 42001, cadre dans le registre
  des systèmes d'IA et carte de tableau de bord. Les noms demandent la lecture des formations et le droit
  « Lire les résultats nominatifs », dans les entités de la personne ; sinon des nombres seulement, masqués
  sous le seuil minimal de répondants. L'écran donne des faits, sans conclure sur la conformité : depuis le
  règlement (UE) 2026/1744, l'article 4 demande des mesures et n'impose aucun niveau.

- **Modèles et jeux de données des systèmes d'IA** (issue #1892). Deux nouvelles vues, à côté du registre des
  systèmes d'IA. Un **modèle** a une origine, une licence, un fournisseur et un logiciel de GLPI, et ses
  versions avec leurs dates de production et de fin d'utilisation. Chaque version reçoit ses vérifications et
  ses validations : critères, résultat, document justificatif, personne qui se prononce. Un résultat enregistré
  ne se modifie et ne se supprime plus ; on le corrige en en ajoutant un autre. Un **jeu de données** décrit sa
  provenance, sa version, les contrôles de qualité et de biais réalisés, et renvoie au traitement du registre
  RGPD pour la base légale. Un même modèle ou jeu de données sert à plusieurs systèmes : on les relie sous la
  fiche du système d'IA, sans nouvel onglet. Un élément que la personne ne peut pas lire n'y est pas nommé.
  Deux nouvelles règles dans les contrôles de cohérence : système d'IA approuvé sans version de modèle
  validée, jeu de données personnelles sans traitement lié. Preuve en nombres sur les mesures A.5.9, A.5.34 et
  A.8.29, liens depuis les groupes A.4, A.6 et A.7 de l'ISO/IEC 42001. Origines et usages des jeux de données
  à compléter dans la configuration du plugin, onglet du parc.

- **Programme de tests DORA et cycle des TLPT** (issue #1893, articles 24 à 27 du règlement (UE) 2022/2554).
  Nouvelle rubrique « Tests de résilience (DORA) » du menu GRC, présente seulement si le référentiel DORA
  est activé. **Programme de tests** : un test par ligne (type de l'article 25, systèmes, fonctions couvertes
  reprises des processus métier et du registre DORA, testeurs internes ou fournisseur externe et leur
  indépendance, dates prévue et réalisée, résultat), rapport de test d'intrusion importé ou exercice de crise
  à lier ; pour l'année choisie, taux de réalisation, tests en retard, fonctions critiques ou importantes non
  testées, constats dont la correction est en retard, et reprise du programme de l'année précédente. Les
  constats sont des non-conformités (gravité, responsable, échéance, action corrective). **TLPT**, facultatif,
  pour les seules entités désignées par leur autorité (Configuration > Référentiels) : phases, jalons et délais
  du règlement délégué (UE) 2025/1190, attestation, échéance du suivant (36 mois, réglable) et rappel par
  courriel. L'accès aux TLPT demande un droit dédié qu'aucun profil ne reçoit par défaut, Super-Admin compris.
  Deux cartes de tableau de bord, preuves calculées sous le référentiel DORA et sur les mesures A.5.7, A.5.35,
  A.8.8 et A.8.29 ; l'article 27 rejoint le catalogue DORA. Les documents joints ne se lisent qu'avec le droit
  d'ouvrir la fiche.

- **Classification guidée des incidents TIC majeurs DORA** (issue #1894). Quand le référentiel DORA est
  activé, l'incident de sécurité a un onglet « Classification DORA ». L'équipe répond à des questions
  simples ; GRC compare les réponses aux critères et aux seuils du règlement délégué (UE) 2024/1772
  (services critiques, clients et transactions, réputation, durée, étendue géographique, données, coûts,
  incidents récurrents) et propose « majeur », « non majeur » ou « impossible de conclure », avec
  l'article et l'état de chaque condition. Une réponse manquante reste « inconnue », jamais « non ».
  La personne décide et motive ; sa décision coche ou décoche la case « Incident TIC majeur (DORA) » et
  en fixe la date, dont partent les délais existants. Chaque évaluation et chaque décision restent dans
  l'historique et la dernière figure au rapport post-incident.
- **Contenu des notifications DORA** (issue #1894) : notification initiale, rapports intermédiaire et
  final, reclassement en non majeur et notification volontaire d'une cybermenace importante, préremplis
  depuis l'incident selon les modèles du règlement d'exécution (UE) 2025/302, en CSV et en PDF, avec les
  champs restant à compléter. Rien n'est envoyé à une autorité.
- Seuils internes plus stricts que le règlement, en option, dans la page du plugin, onglet des risques et
  incidents, cadre « Classification des incidents TIC (DORA) » : ils ajoutent une alerte, sans changer la
  proposition tirée du texte.

- **Classe, procédure, documentation technique et déclaration UE de conformité des produits CRA** (issue
  #1895, règlement (UE) 2024/2847). La fiche d'un produit du registre a trois nouveaux onglets, sans entrée
  de menu. « Classe et procédure » : fonctionnalité essentielle, 26 catégories des annexes III et IV avec leur
  description officielle (règlement d'exécution (UE) 2025/2392), puis avis du plugin sur chaque procédure de
  l'article 32, avec l'article qui le fonde ; la personne décide, un choix contraire est signalé, et chaque
  décision motivée est gardée avec son auteur et sa date. « Documentation technique » : les points de
  l'annexe VII, un document par point, taux de complétude et durée de conservation. « Déclaration UE de
  conformité » : PDF dans l'ordre de l'annexe V, approbation qui fige la version avec son empreinte SHA-256,
  dates de mise sur le marché et de marquage CE. Le registre affiche la classe et le nombre de points à
  vérifier : procédure impossible pour la classe, déclaration absente à l'approche du 11 décembre 2027 ou
  périmée par une nouvelle version, certificat expiré. Droits de la rubrique existants, option « Cyber
  Resilience Act » existante, rien n'est envoyé à une autorité.

- **Niveau minimal d'activité et ressources de reprise des processus métier** (issue #1896,
  ISO 22301 8.2.2 et 8.3, mesure A.5.30). Nouvel onglet « Ressources de reprise » sur la fiche du
  processus, sans entrée de menu : à chaque palier de temps, part d'activité à rétablir (MBCO),
  effectif et postes minimaux ; puis personnes et équipes clés, sites de repli et leur capacité,
  documents vitaux, et les éléments ou fournisseurs indispensables, choisis parmi les dépendances
  déjà liées. Le mode dégradé et les données métier déjà saisis sont rappelés, pas redemandés. Les
  incohérences sont signalées sans rien corriger : niveau attendu après la durée maximale
  d'interruption ou qui baisse, ressource qui reprend trop tard, personne clé unique de plusieurs
  processus critiques, site de repli trop petit, fournisseur sans évaluation ni plan. Ces besoins
  figurent dans le plan de continuité en PDF, la cellule de crise et la preuve de la mesure A.5.30.
  Les paliers se règlent dans Configuration > Plugins > GRC Manager, onglet Risques et incidents.
  Droits : ceux de la continuité, dans l'entité du processus. Les BIA existantes ne changent pas.

- **Alerte de crise avec accusé de réception et appel en cascade des suppléants** (issue #1897,
  ISO 22301 8.4.3, mesure A.5.29). Depuis la cellule de crise, un exercice ou un plan de continuité,
  bouton « Préparer une alerte » : modèle de message, personnes et groupes de sa liste de diffusion
  avec leurs suppléants (et responsable, cellule de crise et astreinte du plan), vérification puis
  confirmation. Chaque personne reçoit un courriel de GLPI, se connecte et répond « reçu »,
  « disponible » ou « indisponible », depuis le lien ou Mon espace GRC. Si personne ne confirme dans le
  délai réglé, le suppléant est appelé, d'un clic ou par la tâche automatique si la suite automatique a
  été demandée au lancement ; chaque personne n'est appelée qu'une fois et l'alerte s'arrête à tout
  moment, au plus tard après 24 heures. Le suivi montre les réponses, les délais et, pour qui gère la
  crise, les numéros des fiches GLPI. Le délai de mobilisation figure dans le rapport d'exercice et le
  journal de crise. Un exercice est annoncé dans l'objet et en tête de chaque message. Le courriel ne
  contient aucun jeton de réponse ni numéro ; chaque étape est au journal d'audit. GLPI n'envoie ni SMS
  ni appel téléphonique. Désactivé par défaut : Configuration > Plugins > GRC Manager, onglet Risques et
  incidents.

- **Analyse d'intérêt légitime** (issue #1898, RGPD article 6.1.f, ISO/IEC 27701). Un traitement fondé sur
  les intérêts légitimes a un nouvel onglet « Analyse d'intérêt légitime », sans entrée de menu : neuf
  questions guidées en trois étapes (finalité, nécessité, mise en balance), garanties, avis du DPO et
  conclusion, toujours choisie par la personne. L'approbation fige l'analyse et garde un PDF avec son
  empreinte SHA-256 ; la rouvrir retire l'approbation, les versions approuvées restent consultables. Le
  registre et les contrôles de cohérence signalent un intérêt légitime sans analyse approuvée, une analyse
  qui conclut contre lui, et un traitement modifié depuis l'approbation (l'onglet dit quels champs). La
  conclusion approuvée figure dans l'export PDF et CSV du registre. Preuve automatique sur la mesure A.5.34
  et analyses à faire, ou avis de DPO attendu, dans Mon espace GRC. Droit « Protection des données
  personnelles » existant, aucun réglage. Sources : lignes directrices 1/2024 de l'EDPB et page de la CNIL.

- **Registre des communications de données à des tiers et aux autorités** (issue #1899, ISO/IEC 27701,
  objectifs A.1.5 et A.2.5). Nouvelle page de la rubrique « Vie privée (RGPD) » pour chaque communication
  ponctuelle réellement faite, ou refusée : destinataire (fournisseur, contact officiel ou nom saisi),
  référence et date de la demande, fondement, traitements et données concernés, décision, son auteur et son
  motif, personnes et client informés ou raison de ne pas le faire. La fiche se crée aussi depuis un nouvel
  onglet du ticket, qui n'est jamais modifié. Points manquants signalés, sans aucune conclusion juridique.
  Export PDF et CSV tracé, preuve automatique sur la mesure A.5.34 et liens depuis le référentiel
  ISO/IEC 27701. Droit « Protection des données personnelles » existant : sans lui, rien n'apparaît, pas même
  un nombre, y compris dans le journal d'audit. Nouveau réglage : durée de conservation, en années (onglet des
  personnes de la configuration) ; les fiches qui l'ont dépassée sont signalées, jamais supprimées
  automatiquement.
- **Journal d'audit** (issue #1899) : la page et son aide précisent que l'export CSV suit les filtres et les
  droits de la personne ; la chaîne se vérifie avec le bouton de vérification, pas dans ce fichier.

- **Disponibilité et capacité par service** (issue #1900, ISO/IEC 20000-1, articles 8.4.3 et 8.7.1 ;
  mesures A.8.6 et A.8.14). Un service est une application de GLPI : nouvel onglet « Disponibilité et
  capacité » sur sa fiche, sans second registre ni entrée de menu, quand le référentiel ISO/IEC 20000-1
  est activé. **Disponibilité** : objectif, heures de service reprises d'un calendrier de GLPI (plages et
  fermetures), journal des arrêts, planifiés ou non, reliés à un ticket ou à un changement de
  l'application. La formule est écrite à l'écran : les arrêts planifiés sortent du temps convenu, ceux
  hors des heures de service ne comptent pas, ceux qui se chevauchent comptent une fois. Un mois reste
  « inconnu » tant que personne ne l'a confirmé, jamais 100 % ; une fois confirmé, ses chiffres et son
  objectif sont figés, et un arrêt modifié ensuite demande de le confirmer de nouveau. Le taux lu dans un
  outil de supervision peut aussi être saisi, avec sa source. **Capacité** : ressources (personnes,
  stockage, réseau, licences lues dans GLPI...), mesures datées, seuil d'alerte, date de saturation
  estimée par la tendance, action prévue et changement lié, revue périodique rappelée dans Mon espace GRC.
  Tableau des services et deux indicateurs dans la page des référentiels, preuves automatiques sur A.8.6
  et A.8.14, deux cartes de tableau de bord (« Services sous leur objectif de disponibilité »,
  « Ressources de service proches de la saturation »). Période affichée, seuils et délais se règlent dans
  Configuration > Plugins > GRC Manager, onglet Référentiels. Aucune connexion à un outil externe.

- **Accords, rapports et revues de service par client** (issue #1901, ISO/IEC 20000-1). Une nouvelle
  entrée **Assistance > Accords de service**, visible quand le référentiel ISO/IEC 20000-1 est activé,
  décrit ce qui est convenu avec chaque client : services couverts (applications de GLPI), SLA promis et
  part de tickets à traiter dans les délais, interlocuteurs, contrat, fréquence des rapports et des revues.
- Le **rapport de service** d'une période reprend les tickets, le respect des SLA, les incidents majeurs,
  les changements, la satisfaction et les réclamations du client. Une fois émis, il ne change plus et se
  télécharge en PDF. Un chiffre qui ne peut pas être mesuré s'affiche « inconnu » avec sa raison, jamais
  « respecté ». Rien n'est envoyé au client.
- La **revue de service** garde les participants, les constats et les décisions ; chaque action devient une
  non-conformité suivie. Close, elle ne change plus.
- Les rapports à produire et les revues à tenir apparaissent dans **Mon espace GRC** du responsable, et
  les accords, revues et rapports comptent dans les preuves ISO/IEC 20000-1. Les fréquences et l'objectif
  proposés se règlent dans la configuration du plugin, onglet **Référentiels**.

- **Référence énergétique normalisée** (issue #1902, ISO 50001, exigences 6.4, 6.5 et 9.1.1). Nouvel
  onglet « Référence normalisée » sur la fiche d'un indicateur de performance énergétique : une à trois
  variables pertinentes (degrés-jours, production, occupation), leurs valeurs mensuelles saisies ou
  importées d'un fichier CSV (simulation d'abord), et le calcul, dans le plugin, de la consommation
  attendue par régression linéaire sur la période de référence de l'indicateur. L'équation, le R², le
  nombre de mois et une phrase simple sont affichés pour chaque combinaison de variables. Trop peu de
  mois, variable constante, variables liées entre elles, relevé manquant ou mois hors de la plage
  observée : le plugin dit pourquoi le calcul n'est pas possible ou est fragile, au lieu d'un chiffre
  trompeur. Une personne valide la référence, qui est alors figée et versionnée (motif obligatoire si
  elle est fragile). Les mois suivants sont comparés à la consommation attendue : courbe, amélioration en
  kWh et en pourcentage par année. Une alerte demande la revue de la référence quand les données, la
  période, l'usage ou les compteurs ont changé, quand trop de mois sortent de la plage ou après un
  changement majeur signalé. La page « Exigences d'ISO 50001 » compte les indicateurs qui ont une
  référence validée. Seuil de R² réglable dans Configuration > Plugins > GRC Manager, onglet Mesures,
  audits et preuves. La référence simple reste possible et aucune valeur enregistrée ne change.

- **Analyses de risque ciblées de PCI DSS** (issue #1903, exigences 12.3.1 et 12.3.2 de PCI DSS v4.0.1).
  Quand le référentiel PCI DSS est activé, la rubrique « Réglementations » gagne une page (onglet replié
  « Filières et produits », avec les produits CRA) : les neuf exigences qui laissent choisir une fréquence
  ou un délai, l'état de l'analyse de chacune et le taux de couverture, puis les exigences satisfaites par
  l'approche personnalisée. Chaque fiche garde les actifs protégés, les menaces, les facteurs de
  probabilité et d'impact, la fréquence ou la méthode retenue et sa justification, le risque du registre
  concerné (titre visible seulement avec le droit sur les risques) et les documents joints ; une exigence
  sans objet se note avec sa justification. La revue a lieu dans les douze mois au plus tard : le
  responsable est prévenu dans « Mon espace », et une revue périodique facultative crée le ticket annuel.
  L'approbateur désigné approuve le contenu qu'il a lu ; une modification ultérieure est signalée et
  l'approbation redemandée. Nouvelle règle dans les contrôles de cohérence, couverture sur la page des
  référentiels et export PDF pour l'évaluateur, tracé. Seuls les numéros d'exigence viennent du PCI SSC.

- **Méthodes de cotation CVSS, OWASP et DREAD, projetées sur la matrice de l'organisation** (issue
  #1904). Trois méthodes facultatives, à activer dans la configuration du plugin (onglet Risques,
  cadre « Méthodes de cotation ») : CVSS 3.1 et 4.0 (vecteur collé, ou repris d'une CVE déjà connue
  de la veille), OWASP Risk Rating et DREAD (grille de réponses, menaces STRIDE liées au risque
  affichées). Depuis la fiche du risque, une page calcule le résultat, explique le calcul et propose
  une probabilité et un impact pour toutes les tailles de matrice permises. La personne applique la
  proposition, ou la modifie avec un motif ; la validation des modifications de cotation, l'appétence
  et l'historique s'appliquent comme pour toute autre modification. Un score CVSS mesure une gravité,
  pas un risque : il ne sert qu'à l'impact, et la vraisemblance n'est proposée que si le vecteur
  donne la maturité de l'exploitation. Correspondance avec les niveaux réglable. Rien ne change pour
  les risques déjà cotés, et aucune méthode n'est active par défaut.

- **Audits internes : feuilles de travail validées par un relecteur distinct du préparateur** (issue
  #1905, ISO 19011 et ISO 27001, 9.2). Chaque ligne renseignée de la grille d'audit garde son
  préparateur et les personnes qui l'ont complétée. Un autre auditeur de l'équipe, ou le responsable de
  l'audit, la valide ; aucune personne qui a renseigné la feuille ne le peut, ni un audité, ni une session
  ouverte sous l'identité d'un autre. Le contrôle est fait par le serveur, et ces informations ne se
  prennent jamais dans un formulaire. Une feuille validée est figée : la rouvrir demande un motif,
  inscrit au journal d'audit de sécurité et dans l'historique de l'audit. L'onglet **Grille d'audit** et le
  rapport PDF montrent l'avancement, le préparateur et le relecteur ; les feuilles à relire apparaissent
  dans **Mon espace GRC**. En option (Configuration > Plugins > GRC Manager, onglet Mesures, audits et
  preuves), un audit interne ne se termine que si toutes ses lignes sont validées. À la mise à jour, la
  dernière personne à avoir enregistré une ligne déjà auditée en devient le préparateur.

- **Événements de GRC dans un canal d'équipe** (issue #1906). Dans la configuration du plugin, onglet
  Général, saisissez l'adresse e-mail d'un canal (Microsoft Teams, par exemple) et cochez les événements
  à y envoyer : incident de sécurité qualifié, risque au-dessus de l'appétence, indicateur de risque en
  alerte, preuve à renouveler, non-conformité ouverte, approbation de la déclaration d'applicabilité ou
  d'une politique demandée. Le message donne seulement l'événement, le type, l'identifiant, le niveau ou
  l'état et le lien ; le titre est une option. Rien n'est envoyé par défaut, y compris après une mise à
  jour. Les incidents avec violation de données personnelles ou liés à un signalement, les exercices et
  les registres sensibles sont exclus. L'envoi passe par les notifications de GLPI, car GLPI ne laisse
  pas un plugin ajouter ses types d'objets aux webhooks.

- **Durées de conservation des données personnelles** (RGPD, article 5.1.e, issue #1907). Nouvelle page de
  la rubrique « Vie privée (RGPD) » : pour chaque catégorie de données, la durée en jours, mois ou années,
  sans plafond, le point de départ, le sort prévu à l'échéance et le texte qui la justifie. Les lignes se
  règlent dans la configuration du plugin, onglet Personnes ; un jeu de départ cite ses sources officielles
  (CNIL, règlement (UE) 2021/1060). C'est une base à valider et à adapter, pas un avis juridique : une
  donnée sans durée officielle vérifiée (tickets, comptes, dossiers de formation) reste « à fixer ».
- Chaque traitement du registre peut être relié à une ou plusieurs lignes ; le texte libre « Durée de
  conservation » reste inchangé, et les exports du registre ajoutent les durées reliées.
- **Données GLPI à échéance**, en lecture seule : tickets clos, comptes désactivés et documents d'une rubrique
  qui ont dépassé leur durée, limités à ce que la personne peut lire dans ses entités. Une exception
  justifiée (contentieux, gel légal, obligation plus longue) garde un élément au-delà de sa durée ; en
  cours sur un compte, elle bloque aussi son anonymisation demandée par la personne concernée.
- La mesure A.5.34 montre les durées fixées, leur validation depuis moins d'un an et la part des traitements
  reliés.

- **Effacement des données GLPI à échéance** (RGPD, issue #1907), désactivé par défaut et jamais automatique :
  documents d'une rubrique mis à la corbeille de GLPI, comptes désactivés anonymisés avec le moteur des
  demandes d'effacement. Un droit dédié est nécessaire, accordé à aucun profil à l'installation, en plus des
  droits de GLPI sur chaque élément et chaque entité. L'aperçu montre la liste exacte, l'échéance de chaque
  élément et ce qui est gardé avec la raison ; après confirmation, seule cette liste est traitée, 25
  documents ou 10 comptes à la fois. Un élément modifié depuis, protégé par une exception, ou cité par un
  registre, une approbation, un incident ou une violation est écarté. Un document utilisé par un autre plugin, ou
  joint à un ticket, un problème ou un changement non clos, est gardé aussi ; l'aperçu montre à quoi chaque
  document est encore joint, quels autres plugins mentionnent un compte et dans combien de prises de connaissance
  ou de formations il figure. Si ces vérifications échouent, rien
  n'est effacé.
- **Procès-verbal** de chaque effacement : auteur, date, ligne appliquée, résultat de chaque élément,
  identifiants techniques sans aucun nom. Une opération interrompue est signalée avec les éléments non traités et
  ne peut pas être relancée ; l'opération figure aussi au journal d'audit. La mesure A.5.34
  montre la part des échéances traitées dans les 90 jours.
- Les tickets restent en lecture seule : GLPI ne sait pas les anonymiser sans perdre leurs statistiques.

- **L'audit de configuration de GLPI comme preuve** (issue #1908). Quand le plugin Configuration GLPI
  Auto (1.30.0 ou plus récent) est actif, son dernier audit s'affiche sur les fiches des mesures de
  l'Annexe A qui portent sur GLPI lui-même : date de l'audit, note de durcissement, contrôles réussis,
  à surveiller ou en échec avec la date du début de l'échec, dérive par rapport au Blueprint sur A.8.9
  et A.8.32, lien vers la page d'audit. Par défaut : A.5.9, A.5.17, A.5.18, A.8.2, A.8.5, A.8.7, A.8.8,
  A.8.9, A.8.15, A.8.31 et A.8.32. Un audit de plus de 30 jours (réglable) est affiché comme expiré et
  ne compte plus comme preuve. Un contrôle critique en échec à deux audits de suite propose un écart :
  une non-conformité pré-remplie, à relire puis à enregistrer, jamais créée automatiquement ; l'écart
  ouvert est ensuite cité à la place de la proposition. Réglages dans la configuration du plugin, onglet
  Connecteurs : activation, durée de validité, mesures couvertes par chaque contrôle. Lecture seule :
  rien n'est modifié dans Configuration GLPI Auto. La preuve révèle les faiblesses de GLPI, elle n'est
  donc montrée qu'aux profils qui peuvent ouvrir cette page d'audit. Sans le plugin, rien ne change.

- **Connecteur Trend Vision One, en lecture seule** (issue #1918). Les alertes Workbench sont proposées
  comme incidents de sécurité dans Assistance > Incidents de sécurité > Import des alertes EDR, sans
  création automatique ; les postes sont rapprochés des ordinateurs de GLPI et leur couverture sert de
  preuve des mesures A.8.7 et A.8.16, de la page Couverture EDR et de l'onglet Sécurité 360°. Réglage
  dans la configuration du plugin, onglet Connecteurs : région, clé d'API (chiffrée, jamais réaffichée)
  et test de la connexion. Désactivé par défaut ; rien n'est envoyé à Trend Vision One. Construit sur la
  documentation publique de Trend et testé avec des données simulées, pas sur une vraie console.

- **Assistant IA (MCP) : noms de personnes masqués par défaut** (issue #876). L'assistant sait
  qu'un propriétaire, un auditeur ou un responsable est désigné, sans recevoir son nom. Une case
  « Donner les noms des personnes » du bloc Configuration > Connecteurs > Assistant IA (MCP) permet
  à un administrateur de les transmettre. **À savoir en mettant à jour** : un serveur déjà activé
  cesse d'envoyer ces noms tant que la case n'est pas cochée.
- **Assistant IA (MCP) : avertissement clair avant l'activation** : ce que lit un assistant en ligne
  part chez son fournisseur, un texte saisi dans une fiche peut cacher une instruction destinée à
  l'assistant, et la liste de ce qui n'est jamais transmis. Le tutoriel l'explique aussi.

### Changed

- Les exigences des clauses 4 à 10 et le périmètre du SMSI sont regroupés sous l'onglet
  « Exigences et périmètre » de la rubrique Organisation du SMSI (barre de 7 onglets au plus).

- **Estimation financière des risques** : le coût des actions et leur retour sur investissement
  demandent maintenant le droit **Budget du SMSI**. Les coûts déjà saisis sont conservés.

- Rubrique Réglementations : l'évaluation par référentiel et les correspondances entre référentiels partagent
  un même onglet, pour garder une barre de sept onglets au plus. Le menu est gardé en session : la nouvelle
  page y apparaît à la connexion suivante.

- **Import OSCAL des grands catalogues** (issue #1873). Un catalogue OSCAL peut maintenant peser
  jusqu'à 16 Mo (8 Mo en YAML) au lieu de 2 Mo : le catalogue SP 800-53 du NIST (10 Mo en JSON)
  passe en entier. Taille réelle, profondeur et nombre d'éléments sont contrôlés avant la lecture ;
  2 000 exigences au plus, comme avant. La limite d'un CSV reste de 2 Mo. Si le serveur accepte
  moins que cela, l'écran l'indique et nomme les réglages PHP à relever.
- **Import d'un référentiel en une fois** (issue #1873), quel que soit son format : plus rapide pour
  un grand catalogue, et une erreur en cours de route ne laisse plus un référentiel à moitié importé.
- **Paramètres des catalogues OSCAL lisibles** (issue #1873). Un paramètre cité dans un thème, un
  intitulé ou un texte est remplacé par sa valeur, sinon par son libellé ou ses choix entre
  crochets, au lieu du marqueur `{{ insert: param, … }}`. Pour un catalogue déjà importé,
  « Nouvelle version » avec le même fichier corrige les textes, sans toucher aux statuts.

- **Réglementations : registres d'un pays en deux onglets** (issue #1884). « NIS2 par pays » (France, Italie,
  Portugal) et « Guides nationaux » (BSI C5, CaRE, Cyber Essentials, ENS, II 901), comme dans la
  configuration, au lieu d'un seul onglet qui dépassait 7 pages.

- L'approbation figée de l'analyse d'intérêt légitime et celle des évaluations d'impact partagent le même code
  (`FrozenApprovalTrait`), sans changement pour l'utilisateur.

- L'anonymisation d'un compte supprime ses adresses de courriel par l'objet de GLPI, et non plus directement
  dans la table.

- **Organisation du SMSI : 7 onglets au plus** : les décisions déléguées rejoignent la matrice des
  responsabilités et son approbation sous l'onglet « Responsabilités », et les obligations de conformité
  passent sous l'onglet « Exigences et périmètre ». La barre comptait 8 onglets avec le centre de
  confiance et les alertes internes activés (issue #618).

### Fixed

- **Libellés** : le bouton du profil II 901 affiche « Modifier », celui de la veille réglementaire
  « Écarter », et les colonnes de réponse « Réponse ».
- **Icônes** : celles qui n'existent pas dans toutes les versions de GLPI 11 et 12 sont remplacées ; un
  test le vérifie sur la version installée.
- **Affichage** : pastille « Active » des normes actives, listes d'état des registres (CaRE, C5, ENS, IEC
  62443, II 901, Cyber Essentials) et icônes des cartes ne sont plus coupées ni écrasées.

- **Version des données après un retour arrière ou une mise à jour non lancée** (issue #1860). GLPI inscrit la nouvelle version du plugin avant la migration : le plugin garde désormais lui-même la version de ses données (réglage réservé `plugin:grcmanager:backup`, noté à chaque installation, restauration et retour arrière, retiré à la désinstallation). Après `backup:rollback --apply`, la mise à jour suivante part de la version d'avant la migration annulée, et non plus de sa version cible. La restauration compare la version des données du fichier : un export fait alors que la mise à jour n'avait pas été lancée n'est plus restauré sans avertissement sur un schéma plus récent.

- Évaluation d'un fournisseur : une évaluation terminée et son score ne changent plus que par les actions prévues (terminer, rouvrir, répondre), quelles que soient les valeurs envoyées (#1867).

- **DORA, reclassement** : le rapport « Incident majeur reclassé comme non majeur » n'est proposé, et ne
  s'exporte, que si une décision « majeur » a précédé ou si une notification DORA porte déjà une date
  (issue #1894).
- **Registres** : le bouton à côté du choix du registre affiche « Ouvrir » au lieu de « Ouverte ».
- **Réglementations** : la barre tient en 7 onglets, page principale comprise. L'évaluation par
  référentiel, les correspondances et les homologations de sécurité sont sous l'onglet « Évaluations ».

- **Anonymisation d'un compte** (RGPD, demandes d'effacement comprises) : l'identifiant de connexion et les anciens
  noms de la personne restaient dans l'historique d'autres objets, et l'identifiant dans le journal des
  événements de GLPI. Ils sont maintenant remplacés, seulement là où GLPI les écrit lui-même.
- **Demandes d'exercice des droits** : sous GLPI 12, le mot de passe est redemandé avant d'exporter les données d'une
  personne ou d'anonymiser son compte, comme pour ouvrir sa fiche. Le droit de lire les comptes de GLPI est demandé
  en plus de celui sur les demandes ; sans lui, l'onglet « Exécution dans GLPI » l'indique.

- **Purge d'un incident de sécurité : plus de lignes liées oubliées** (issue #1942). Supprimer
  définitivement un incident laissait en base ses CVE, indicateurs de compromission, techniques,
  actions, tâches de playbook, imports EDR et membres d'équipe, avec un avertissement par type dans
  le journal de GLPI. Ces lignes partent maintenant avec l'incident, et chaque suppression est tracée
  dans le journal d'audit des incidents (sauf les imports EDR, qu'il ne suit pas). La mise à jour
  retire aussi celles qui restaient d'incidents déjà supprimés et indique leur nombre ; les
  incidents à la corbeille ne sont pas touchés.

- **Dupliquer un incident de sécurité donne un nouvel incident, avec sa propre référence** (issue #1947).
  La copie gardait la référence de l'original (par exemple `SEC-2026-0014` deux fois), son statut, ses
  dates et ses notifications aux autorités. Elle reçoit maintenant la prochaine référence de l'année et
  s'ouvre au statut « Nouveau », ou « En cours » si un technicien y est attribué. La détection prend la
  date et l'heure de la copie : à corriger si besoin, car les délais réglementaires en partent. Ne sont
  plus repris : phases de réponse, clôture, durées, cause et enseignements, dates de notification (NIS2,
  RGPD, DORA, CRA, AI Act), alertes déjà envoyées, classement DORA « majeur », fournisseur d'IA
  injoignable et identifiant externe. La description, la gravité, le risque lié, les autres régimes
  auxquels l'incident est soumis et la marque « exercice » sont gardés. Un incident clos peut toujours
  être dupliqué. Les références déjà en double ne sont pas modifiées : le journal de mise à jour de GLPI
  (`files/_log/migration_to_<version>.log`) les signale, avec le numéro des incidents.
- **Canal d'équipe** (issue #1947) : règles d'exclusion renforcées. La copie d'un incident suit celles de
  son original.

- **« Expiré » accordé en français, espagnol, italien, polonais et portugais** : l'état d'un jeton, d'un lien
  ou d'un certificat ne s'affiche plus « Expirées », et celui d'une compétence s'affiche « Expirée »
  (issue #876).

### Security

- **Droits de lecture vérifiés sur les éléments liés**. Un élément d'une autre rubrique n'est nommé
  qu'avec le droit de le lire ; sinon il est absent ou affiché « Élément non visible ». Un
  enregistrement garde les liens existants que la personne ne peut pas lire.

- **Contrôles de sécurité communs v1.17.0** (depuis v1.15.6, parime/glpi-plugin-security#62) :
  cliquet de couverture des tests (la couverture globale, tests unitaires et d'intégration, ne peut
  plus passer de plus de 0,5 point sous le seuil `.github/coverage-baseline.txt`, qui ne fait que
  monter), OpenSSF Scorecard (`.github/workflows/scorecard.yml`), rapport qualité joint à chaque
  version publiée (couverture, notes SonarQube Cloud, PHPStan, tests, Scorecard, contrôles du
  commit), badges OpenSSF Scorecard et niveau PHPStan dans les README ; et ce qu'apportait v1.16 :
  règle Semgrep bloquante contre un secret déchiffré par `GLPIKey::decrypt()` écrit dans un fichier
  ou un journal, essai CSRF de la matrice d'accès valable sous GLPI 12, téléchargement fiable
  d'axe-core pour le parcours des pages.

- **Contrôles de sécurité communs v1.18.1** (parime/glpi-plugin-security#62) : images Docker de la
  CI tirées avec miroir et relances (action `docker-pull`), et seuil du cliquet de couverture
  (`.github/coverage-baseline.txt`, 91,9 %).

- **Assistant IA (MCP) : les fiches issues d'une alerte interne ne sont plus transmises** (issue
  #876) : risques, incidents et leurs copies, non-conformités et documents de ces fiches, notes des
  tests de continuité liés, même après la suppression du signalement. L'écran et le tutoriel disent sur
  quoi repose ce tri et ses limites.
- **Assistant IA (MCP) : une famille de données décochée n'est plus citée par une autre** : nom d'un
  incident dans un test de continuité ou une non-conformité, fournisseur ou audit porteur d'une
  preuve, risques liés dans la fiche d'un fournisseur. Un réglage illisible n'expose plus aucune donnée.
- **Assistant IA (MCP) : chaque accès est tracé** dans Administration > Journaux, quel que soit le
  niveau de journalisation choisi dans GLPI, et la taille d'une réponse est plafonnée.

### Documentation

- **Surface d'intégration : applicabilité et mise en œuvre des mesures** (issue #1848). La page
  `docs/INTEGRATION.md` (et sa version anglaise) documente pour `Control` les champs stables
  `applicability` (`yes`, `no`, `partial`) et `implementation_status` (`not_started`,
  `in_progress`, `implemented`, `verified`), la signification de chaque valeur et la règle de
  lecture par la classe et ses droits. Un plugin tiers peut ainsi distinguer une mesure non
  applicable d'une mesure applicable mais non couverte, en lecture seule. Le test de contrat de la
  page vérifie ces champs et ces valeurs.

- **Message d'erreur du webhook sur les suivis d'incident** (issue #1939). Avec un webhook de GLPI actif sur
  les suivis ou les solutions, GLPI affiche une erreur quand on en ajoute, modifie ou supprime un sur un
  incident de sécurité : l'élément est enregistré, seul le webhook ne part pas. Le défaut est dans GLPI et
  GRC Manager ne peut pas l'éviter proprement. L'aide de la page Incidents de sécurité et le tutoriel
  l'expliquent et disent comment l'éviter.

## [2.120.0] - 2026-12-27

### Fixed

- **Accessibilité des fiches existantes et de leurs onglets** (issue #663). Le titre de la fiche
  dans l'en-tête (nom de l'objet) est écrit dans la couleur du texte : il passait sous le contraste
  demandé, en clair comme en sombre, sur toutes les fiches du plugin. Les onglets des fiches
  commencent par un titre de niveau 2 sous le titre de la page, sans saut de niveau (53 gabarits),
  avec la même taille qu'avant. Contrastes corrigés dans la frise des phases d'un incident, le lien
  du bandeau d'échéance, les dépliants « Comment est-ce calculé ? » et l'onglet « Normes ».

### Added

- **Contrôles d'accessibilité** (issue #663) : `tests/security/a11y-audit.py` audite, avec
  `A11Y_RECORDS=1`, une fiche existante de chaque formulaire, onglet par onglet ;
  `tests/security/a11y-keyboard.py` parcourt au clavier seul les écrans des cinq parcours clés
  (focus visible, nom accessible, piège au clavier, bouton d'action atteint).

- **Couverture des sauvegardes : indicateur « dernière copie hors ligne »** (issue #1618, règle
  3-2-1). Colonne facultative `kind` (ou `type`, `copy`) dans les exports CSV et le dossier surveillé :
  `tape`, `bande`, `offline` ou `hors ligne` désignent une copie hors ligne (bande, support
  déconnecté), toute autre valeur une sauvegarde principale. Les copies hors ligne sont suivies à
  part et ne changent jamais l'état ni la date de la sauvegarde principale, le KRI « Actifs critiques
  sans sauvegarde récente », l'alerte des sauvegardes en retard, l'état de la vue Sécurité 360° ni
  l'historique des exécutions (qui reste celui des sauvegardes principales). Nouveau réglage
  « ancienneté maximale d'une copie hors ligne » (30 jours par défaut, `0` = désactivé) dans l'onglet
  Parc de la configuration. Dès qu'une copie hors ligne a été importée : colonne « Copie hors ligne » et filtre
  « Sans copie hors ligne récente » sur la page, badge « Actifs critiques avec une copie hors ligne
  récente : X / Y » dans la preuve des mesures A.8.13 et A.5.30, date de la dernière copie hors ligne
  dans la vue 360°. Les profils de sauvegarde attendus sont toujours calculés sur tous les actifs,
  filtre ou non. Le connecteur Veeam reste limité aux sauvegardes principales.

- **« Mes politiques » : catalogue par type** (issue #1783, mesure A.5.1). Chaque politique reçoit
  un type sur sa fiche (sécurité de l'information, protection des données personnelles, santé et
  sécurité au travail, ressources humaines, qualité, environnement, gouvernance). La liste se règle
  dans la configuration du plugin, onglet Personnes : types par défaut à cocher, plus vos propres
  types, un par ligne. Dans « Mes politiques », les politiques sont regroupées par type, avec un
  filtre « Type de politique » qui indique le nombre de politiques de chaque type. Une procédure
  d'exploitation sans type rejoint le groupe des procédures, avec son domaine.
- **« Mes politiques » : recherche dans le texte** (issue #1783). La recherche porte aussi sur le
  texte approuvé en vigueur, sans tenir compte des majuscules ni des accents. Les politiques
  trouvées par leur code ou leur nom passent en premier ; pour les autres, un extrait montre le
  passage trouvé, le terme surligné. Le public est toujours appliqué avant la recherche : une
  politique qui ne vous est pas destinée n'apparaît ni dans les résultats, ni dans les compteurs,
  ni dans les suggestions, même en cherchant un mot de son texte.
- **Classification de confidentialité des politiques** (issue #1783, mesure A.5.12). Sur la fiche :
  publique (visible dans « Mes politiques » par toute personne connectée de l'entité, même sans
  diffusion, avec la mention « Pour information »), interne (destinataires de la diffusion en
  vigueur) ou restreinte (destinataires, responsable de la politique et personnes qui peuvent
  modifier les politiques). Toutes les politiques existantes sont internes : rien ne change tant
  que vous ne modifiez pas ce réglage. Les documents de la politique suivent la même règle.
- **Journal de consultation facultatif** (issue #1783). Case « Journaliser les consultations » sur
  la fiche d'une politique, décochée par défaut. Cochée, la politique s'ouvre dans « Mes
  politiques » par sa propre page de lecture, qui enregistre qui l'a ouverte, quand et quelle
  version (ainsi que le téléchargement de ses documents) ; le lecteur en est prévenu. Le journal se
  lit dans l'onglet « Journal de consultation » de la politique, réservé aux personnes qui peuvent
  modifier les politiques. Ce sont des données personnelles : rien n'est enregistré tant que la
  case est décochée, et le journal est supprimé avec la politique.

- **Connecteur SentinelOne : plusieurs sites** (issue #1797, mesures A.8.7, A.8.8 et A.8.16).
  L'onglet Connecteurs de la configuration accepte plusieurs connexions SentinelOne, chacune avec
  le nom du site, l'adresse de sa console, sa propre clé d'API (chiffrée avec la clé de GLPI, jamais
  réaffichée ni journalisée), l'entité GLPI de ses alertes sans ordinateur reconnu et son
  interrupteur. Chaque connexion a son bouton « Tester la connexion », l'état de ses droits, la date
  et l'état de sa dernière lecture, et peut être modifiée ou supprimée. La tâche automatique lit
  chaque connexion active à son tour : une connexion en échec (clé refusée, console injoignable,
  erreur inattendue) est notée dans son bilan et n'empêche pas la lecture des autres. Agents,
  vulnérabilités et alertes gardent leur site : une liste complète d'un site ne retire que ses
  propres lignes. Dans Vulnérabilités du parc, un filtre « Site SentinelOne » apparaît dès deux
  connexions. La criticité minimale et le délai d'attente restent communs à toutes les connexions.

- **Sauvegarde des données avant la désinstallation et avant chaque mise à jour, avec
  restauration** (issue #1800). Avant la désinstallation, toutes les tables du plugin et ses lignes
  dans les tables de GLPI (réglages, droits des profils, notes, liens, historique, règles) sont
  exportées dans `files/_plugins/grcmanager/backups/` (JSON Lines compressé) ; si l'export échoue,
  la désinstallation est refusée avec un message et rien n'est effacé. Avant chaque migration, la
  structure de chaque table du plugin est notée et le contenu des tables non vides est copié dans
  des tables `grcbak_*` ; une seule copie est gardée, jamais écrasée par un nouvel essai après un
  échec. Nouvelles commandes console, en simulation par
  défaut (`--apply` pour écrire) : `plugins:grcmanager:backup:export`,
  `plugins:grcmanager:backup:restore` et `plugins:grcmanager:backup:rollback`. Les secrets chiffrés
  par la clé de GLPI restent chiffrés dans l'export. Procédure SQL de retour arrière quand le plugin
  ne s'active plus, données personnelles et conservation : `docs/DATA_BACKUP.md`.

- **Référentiel Cyber Resilience Act** (issue #1809, règlement (UE) 2024/2847). Nouveau référentiel
  facultatif, désactivé par défaut, dans la famille **Réglementations européennes** : les 22 exigences
  essentielles de l'Annexe I (partie I, points 1 et 2 a) à m) ; partie II, points 1 à 8),
  résumées par ce projet, avec une correspondance indicative vers l'Annexe A d'ISO 27001. La page
  **Référentiels** affiche les échéances de l'article 71 (signalement depuis le 11/09/2026,
  application générale le 11/12/2027) avec le nombre de jours restants.
- **Produits CRA et évaluation de l'Annexe I par produit** (issue #1809). Nouvelle sous-page
  **Réglementations > Produits CRA** et onglet **Cyber Resilience Act** des applications et des
  logiciels : une fiche par produit comportant des éléments numériques (version, application et
  logiciel de GLPI, responsable, fin de la période de support, adresse de signalement des
  vulnérabilités, politique de divulgation coordonnée, documents). L'onglet **Évaluation de
  l'Annexe I** donne à chaque exigence un statut (conforme, partiellement conforme, non conforme,
  non applicable avec justification, réservé aux points 2 a) à m) de la partie I) et une preuve
  choisie parmi les documents du produit. Les exigences de gestion des vulnérabilités montrent les
  preuves déjà tenues par GRC : SBOM et déclarations VEX de l'application liée (dont celles encore
  « affecté »), SBOM reçus des fournisseurs pour le logiciel lié, adresse de signalement et période
  de support. Taux de conformité par produit (registre, onglet) et global dans l'**évaluation par
  référentiel**.

- **ISO/IEC 20000-1:2018, gestion des services informatiques** (issue #1810). Nouveau référentiel de
  la famille **Normes ISO**, désactivé par défaut : exigences des articles 4 à 10 résumées avec les
  mots du projet (seuls les numéros d'articles sont repris), celles de l'article 8 regroupées par
  processus (8.1 à 8.7), liens vers les audits, revues de direction, non-conformités, risques,
  fournisseurs, politiques et formations du plugin. Correspondance indicative vers l'Annexe A d'ISO
  27001 limitée aux rapprochements évidents (changements et mises en production A.8.32, actifs A.5.9,
  configuration A.8.9, capacité A.8.6, fournisseurs A.5.19 à A.5.22, problèmes A.5.27, continuité
  A.5.29 et A.5.30...) : taux de conformité dans l'évaluation par référentiel et le tableau de bord.
- **Preuves ISO/IEC 20000-1 tirées de GLPI** (issue #1810). Sur la page **Référentiels**, un tableau
  calcule pour chaque processus de l'article 8, dans les entités de la session et sur 1, 3 ou 12 mois :
  incidents et demandes ouverts et part tenue dans le délai de résolution (8.6.1, 8.6.2), problèmes
  en cours dont la cause est décrite (8.6.3), changements approuvés (8.5.1), changements avec plan de
  déploiement et plan de retour arrière (8.5.3), SLA et OLA définis et tickets couverts par un SLA
  (8.3.3), catégories et formulaires du catalogue (8.2.4), matériels du parc (8.2.5) et applications
  reliées au parc (8.2.6). Chaque ligne donne sa période et un lien vers la recherche GLPI
  correspondante. Lecture seule ; une ligne dont le profil ne peut pas lire les objets n'est pas
  calculée.

- **Import des bibliothèques CISO Assistant** (issue #1811). Dans **Configuration > Référentiels >
  Créer ou importer un référentiel personnalisé**, un fichier de bibliothèque CISO Assistant (YAML,
  format v2, jusqu'à 5 Mo) fourni par l'utilisateur devient un référentiel personnalisé : chaque
  nœud évaluable donne une exigence (référence, intitulé, description et annotation), rangée sous
  la section la plus proche, dans la langue de l'utilisateur quand la bibliothèque la traduit.
  L'aperçu affiche la licence et le copyright de la bibliothèque, son éditeur, et compte ce qui
  n'est pas importé (matrices de risque, menaces, mesures de référence, groupes de mise en œuvre,
  questions, échelles de score). La licence reste affichée sur la fiche du référentiel importé. En
  option, la table de correspondance de la même bibliothèque vers ISO/IEC 27001:2022 relie les
  exigences aux mesures de l'Annexe A (taux de conformité). Le plugin ne télécharge et n'embarque
  aucune bibliothèque : l'écran rappelle que l'utilisateur doit avoir le droit d'utiliser le contenu
  (certaines reprennent des normes protégées).
- **Tables de correspondance CISO Assistant** (issue #1811) : le cadre **Correspondances entre
  référentiels** accepte aussi un fichier de correspondance CISO Assistant entre deux référentiels
  du plugin. Les exigences sont reconnues par leur urn (référentiel importé de CISO Assistant) ou par
  la fin de leur urn (« a.5.1 » pour A.5.1) ; la table du fichier qui correspond le mieux aux deux
  référentiels choisis est retenue, au besoin dans l'autre sens. Relations equal, subset, superset et
  intersect reprises, « not_related » refusée ; le copyright du fichier sert de licence si le champ
  est vide.

- **Norme ISO 50001 : management de l'énergie** (issue #1812). Nouvelle norme « ISO 50001 : énergie »
  dans l'encadré « Normes actives » (configuration du plugin, onglet Général), désactivée par défaut,
  avec son accès dans l'onglet GRC Manager des profils. Elle rejoint les normes certifiables
  (préparation à la certification, cartes par norme du tableau de bord, responsable du système de
  management, rattachement des objectifs, audits, non-conformités et revues de direction).
- **Rubrique « Énergie (ISO 50001) »** du menu GRC, sous son propre droit (seul le Super-Admin le
  reçoit à la mise à jour), visible quand la norme est active :
  - **Usages énergétiques significatifs** (revue énergétique, exigence 6.3) : énergie, famille
    d'usage (informatique et salles serveurs, chauffage et climatisation, éclairage, procédés...),
    consommation annuelle estimée en kWh (et son équivalent en TJ), significatif ou non et pourquoi,
    variables pertinentes, personnes dont le travail influe sur l'usage, pistes d'amélioration, lieu
    de GLPI, revue périodique (12 mois par défaut) ;
  - **Indicateurs de performance énergétique** (exigences 6.4, 6.5, 6.6 et 9.1.1) : usage suivi,
    situation énergétique de référence (valeur et période), normalisation, cible et échéance,
    mesures avec évolution et écart à la référence en pourcentage ; chaque nouvelle valeur s'ajoute
    aux mesures de l'objectif lié, comme pour les indicateurs environnementaux d'ISO 14001 ;
  - **Plans d'action énergie** (exigences 6.2 et 10.2) : usage et indicateur visés, objectif,
    responsable, échéance, mêmes statuts que les autres plans d'action du plugin, gains attendus et
    constatés en kWh par an, méthode de vérification ;
  - **Exigences d'ISO 50001** : articles 4 à 10 résumés avec nos mots (aucun texte de la norme), l'écran
    qui aide à répondre à chacune, et le rappel de la directive (UE) 2023/1791, article 11 (système de
    management de l'énergie au-delà de 85 TJ par an au plus tard le 11 octobre 2027, audit
    énergétique au-delà de 10 TJ), avec la consommation estimée des usages enregistrés en TJ.
  Chaque fiche peut créer sa non-conformité rattachée à ISO 50001. Trois cartes du tableau de bord :
  usages énergétiques significatifs, indicateurs énergétiques à mesurer, actions énergie en retard.

- **Relevés de consommation d'énergie** (issue #1812, lot 3), nouvelle page de la rubrique
  « Énergie (ISO 50001) » (collecte des données énergétiques, exigences 6.6 et 9.1.1) : période,
  énergie, quantité et unité, équivalent en kWh (calculé pour les kWh, MWh, GWh, Wh et GJ, repris de
  la facture pour les m3, litres ou kg), usage énergétique, lieu de GLPI et élément du parc (serveur,
  baie, PDU...). Saisie à la main depuis la liste ou la fiche d'un usage (**Saisir un relevé de
  consommation**), ou **import d'un fichier CSV** (en-têtes français ou anglais, simulation d'abord,
  sans doublon, noms inconnus signalés par ligne). Aucun connecteur payant.
- Compteurs de la liste : kWh et TJ des 12 derniers mois, usages significatifs sans relevé, dernier
  jour relevé ; consommation relevée affichée sur la fiche de l'usage et à côté du rappel de la
  directive (UE) 2023/1791 sur la page des exigences ; nouvelle carte du tableau de bord « Usages
  énergétiques significatifs sans relevé depuis 12 mois ».

- **Sécurité du parc limitée au matériel actif** (issue #1818, demande d'utilisateur). Nouveau cadre
  « Matériel actif » dans l'onglet Parc de la configuration : un ou plusieurs statuts GLPI du
  matériel réellement en service. Les pages de Parc > Sécurité du parc qui comptent le parc et leurs
  indicateurs ne retiennent alors que ce matériel : vulnérabilités du parc et machines les plus
  exposées, logiciels à surveiller, fin de vie et garanties, contrôles techniques, chiffrement,
  correctifs, journalisation, supervision (Zabbix, Uptime Kuma), contrôleurs de gestion, sauvegardes,
  couverture EDR, conformité des postes, virtualisation. Un statut parent englobe ses sous-statuts
  (y compris ceux créés plus tard), comme la recherche « sous » de GLPI. Le matériel sans statut
  reste compté par défaut (case à décocher). Ces pages affichent « Parc limité aux statuts : ... »
  avec un lien vers le réglage pour qui peut le modifier ; l'onglet Sécurité 360° d'un matériel hors
  du parc actif le signale. Sans statut réglé, rien ne change.

- **Activité d'un compte** (issue #1823, ISO/IEC 27001 A.8.15 et A.5.28) : nouvel onglet
  **Accès et comptes > Comptes > Activité d'un compte** (onglet replié avec l'hygiène des comptes) pour une enquête (incident de sécurité, compte
  compromis, départ conflictuel) ou un audit de la journalisation. Il lit tels quels, sans copie,
  l'historique natif des éléments (créations, modifications, mises à la corbeille, liens, y compris
  sous une identité prise), le journal des événements du cœur (connexions réussies, échouées,
  refusées, prises d'identité ; avec le droit natif de lire les journaux) et les téléchargements de
  documents. Filtres par compte, période, type d'élément et type d'action ; seuls les éléments que
  la personne qui consulte peut lire sont détaillés, les autres sont comptés sans être nommés.
  Exports CSV et PDF (avec l'empreinte SHA-256 du CSV) et bouton **Joindre à l'incident** : l'extrait
  figé devient une preuve scellée de l'incident de sécurité, réservée à ses lecteurs. Réservé au
  droit des registres sensibles avec la lecture des utilisateurs ; chaque consultation, chaque
  export et chaque refus est inscrit au journal d'audit de sécurité.
- **Journal des téléchargements de tous les documents** (issue #1823), facultatif et désactivé par
  défaut (configuration du plugin, onglet Personnes et politiques) : document, compte, adresse IP et
  date ; durée de conservation de 1 à 1095 jours (180 par défaut), comptes techniques exclus, tâche
  quotidienne `documentdownloadretention`, lignes d'un utilisateur supprimées à sa purge.

- **RGPD : exécuter une demande d'accès ou d'effacement dans GLPI** (issue #1824, articles 15 et
  17). Nouvel onglet **Exécution dans GLPI** sur la demande d'exercice des droits : on y choisit le
  compte GLPI de la personne concernée et l'on voit où elle apparaît, par catégorie avec un compteur
  et un lien (fiche, adresses, groupes et habilitations, tickets, problèmes et changements comme
  demandeur, technicien, observateur ou rédacteur, suivis et tâches, documents, matériel attribué,
  réservations, notes, articles, historique, enregistrements du plugin GRC), dans les entités de la
  session.
  - Droit d'accès : rapport PDF des données joint à la demande (document lisible seulement avec le
    droit RGPD et l'entité de la demande) et export JSON téléchargé à la demande, sans mot de passe
    ni jeton.
  - Droit à l'effacement : page d'aperçu de l'anonymisation (ce qui sera modifié, avec le nombre
    d'éléments, et ce qui sera gardé, avec la raison), puis exécution après confirmation explicite
    seulement si les données n'ont pas changé depuis l'aperçu. Les liens restent (tickets, matériel,
    statistiques) : le compte est désactivé, son identifiant remplacé selon un modèle réglable
    (Configuration > Plugins > GRC Manager, onglet Personnes), son nom remplacé par un libellé
    neutre, prénom, coordonnées, photo, lien à l'annuaire et secrets de connexion vidés ; ses
    adresses de courriel sont supprimées et son nom est remplacé dans l'historique de GLPI. Un
    rapport horodaté, sans l'identité effacée, est joint à la demande, qui peut passer à « Répondue ».
  - Exige le droit de modifier la demande ; l'anonymisation exige en plus la suppression définitive
    dans le registre RGPD et le droit de modifier le compte. Chaque export et chaque anonymisation
    est tracé dans le journal d'audit et dans la liste des actions de la demande. Aucune tâche
    automatique.

- **Journal de consultation des politiques : conservation limitée** (issue #1826, RGPD). Les
  entrées d'un utilisateur sont supprimées quand il est purgé de GLPI. Une durée de conservation,
  réglable dans la configuration du plugin (onglet Personnes, bloc des types de politiques de
  « Mes politiques »), vaut 365 jours par défaut, entre 0 (sans limite) et 3650 jours ; la tâche
  automatique quotidienne `policyconsultationretention` supprime les entrées plus anciennes.

- **Tableau QRQC d'équipe, animation et compte rendu** (issue #1832, second lot) :
  - **État d'esprit** (violet) : vote anonyme en cinq visages (seul le visage est enregistré, ni la
    personne ni l'heure), moyenne de la semaine comparée à la semaine précédente ;
  - **Animation** : chronomètre par zone (4, 3, 3, 3 et 2 minutes, réglables sur la fiche du
    tableau), passage automatique à la zone suivante avec un signal sonore, zone en cours encadrée,
    plein écran, thème clair ou sombre gardé par le navigateur ;
  - **Clôturer la réunion** : date et heure, durée (remplie par le chronomètre), animateur et
    nombre de présents, commentaire ; liste des réunions de la semaine ;
  - **Compte rendu de la semaine** : page autonome, sans ressource extérieure, à imprimer, à
    enregistrer en PDF ou à télécharger en HTML (réunions, sécurité, objectifs, performance, actions,
    état d'esprit), trace de la consultation des travailleurs (ISO 45001, 5.4) et du suivi
    (ISO 9001, 9.1 et 10.3).

- **Tableau QRQC d'équipe** (issue #1832, premier lot) : nouvelle page « Tableaux QRQC d'équipe » de
  la rubrique « Santé et sécurité au travail (ISO 45001) », pour la réunion courte des équipes de
  terrain, chaque jour ou chaque semaine. Un tableau par équipe (groupe de GLPI), relié au lieu ou à
  l'unité de travail du registre des accidents, avec navigation par semaine. Il réutilise les données
  du plugin au lieu de les recopier :
  - **Sécurité** (vert) : croix de sécurité du mois alimentée par le registre des accidents,
    incidents et presque-accidents (accident, alerte, jour sûr, jour à valider), jours sans accident
    depuis le dernier, boutons « + Accident », « + Presque-accident » et « + Situation dangereuse »
    qui enregistrent l'événement dans le registre (sans nom), jour sûr validé en un clic ;
  - **Objectifs de la semaine** (bleu) : trois au plus, à faire, en cours ou atteint, reliés au
    besoin à un objectif du système de management ;
  - **Performance** (jaune) : indicateur choisi dans les réglages du tableau (cible, sens attendu,
    objectif mesuré lié), valeur saisie par jour ouvré, histogramme avec la ligne de la cible, barres
    vertes ou rouges ;
  - **Actions** (gris) : non-conformités suivies par le tableau (problème, action, responsable,
    échéance), en quatre étapes jusqu'à l'efficacité vérifiée, retards signalés ; une action décidée
    en réunion crée une non-conformité rattachée à ISO 45001.
  Droits de la rubrique, accès à ISO 45001 et entités respectés ; zones d'au moins 44 px, utilisables
  au doigt, en thème clair ou sombre.

### Changed

- **Couverture des sauvegardes : un import ne remplace que les lignes des natures qu'il contient**
  (issue #1618). L'export des copies sur bande d'un outil n'efface plus ses sauvegardes principales,
  et inversement ; un fichier sans colonne `kind` remplace, comme avant, les sauvegardes principales
  de l'outil dans l'entité.

- **Vulnérabilités du parc : nombre maximal de machines liées à un ticket réglable** (demande d'un
  utilisateur, mesure A.8.8). Nouveau champ « Machines liées à un ticket, au plus » dans le bloc
  « Vulnérabilités du parc » de la configuration, à côté des seuils des tickets automatiques :
  50 par défaut (comportement inchangé), de 1 à 500. Le ticket indique toujours le nombre total de
  machines touchées ; au-delà de la limite, les autres machines restent sur la page Vulnérabilités
  du parc. Un ancien envoi du formulaire sans le champ garde la valeur enregistrée. Les machines
  corrigées restent liées au ticket.

- **SentinelOne : reprise de la configuration actuelle** (issue #1797). À la mise à jour, la
  console, le jeton, l'entité, l'interrupteur et la reprise des lectures déjà enregistrés deviennent
  la première connexion, et les agents, vulnérabilités et alertes déjà lus lui sont rattachés.
  Rien n'est à ressaisir ; l'ancien jeton n'est plus gardé qu'à un seul endroit.

- **CI : contrôles de sécurité communs v1.15.5** (parime/glpi-plugin-security#80). Le badge Weblate
  sort du jeu commun de badges du README et donne un avertissement s'il revient.

- **CI : une PR de documentation seule ne lance plus les jobs lourds** (glpi-plugin-security
  v1.15.6). README et autres `.md` de la racine, `.md` et captures de `docs/`, fragments de
  CHANGELOG, formulaires d'issue et fiche du catalogue (`grcmanager.xml`) : installations réelles
  sur GLPI 11 et 12, PHPUnit, qualité PHP, parcours des pages, mise à jour et tests d'intégration
  sont sautés (« skipped », accepté pour un contrôle exigé). `docs/INTEGRATION*.md` et
  `docs/tutorial/`, lus par les tests, et tout autre fichier, même inconnu, lancent tout ; push,
  nuit et lancement manuel aussi. Les contrôles légers (hygiène du dépôt, fiche du catalogue par
  xmllint, charte, archive, secrets, Semgrep, CodeQL) et l'analyse SonarQube Cloud tournent
  toujours.

### Security

- **Lecture sûre du YAML des bibliothèques** (issue #1811) : symfony/yaml sans objets PHP, balises
  personnalisées, constantes ni énumérations (refusées), taille du fichier bornée à 5 Mo, profondeur
  et nombre de valeurs bornés (alias YAML imbriqués refusés), nombre de nœuds et d'exigences bornés ;
  aucune adresse du fichier n'est ouverte, tous les textes sont échappés à l'affichage.

### Documentation

- **Captures d'écran du catalogue refaites** (suite de l'issue #1806, catalogue des plugins GLPI et
  README) : huit vues actuelles sur une société fictive, au lieu des captures du premier tutoriel.
  Tableau de bord du RSSI, cartographie et trajectoire des risques, Déclaration d'applicabilité,
  choix des normes gérées (ISO 27001, ISO 9001, ISO 14001, ISO 45001, RGPD), incident de sécurité
  avec ses délais NIS2 et RGPD, vulnérabilités du parc et délais de correction, « Mes politiques »,
  connecteur SentinelOne à plusieurs sites. Le README montre le nouveau tableau de bord ; les
  captures du tutoriel restent en place.

- **Présentation du plugin revue** (issue #1806, catalogue des plugins GLPI et README) : description courte
  orientée bénéfice, description longue en sections avec de vraies listes Markdown (une ligne vide
  avant chaque liste, plus d'indentation lue comme du code), mise à jour avec les ajouts récents
  (ISO 9001, ISO 14001, ISO 45001, TAPA, connecteurs EDR et Veeam, « Mes politiques », AIPD et
  demandes des personnes), mots-clés du catalogue complétés et alignés entre français et anglais
  (NIS2, RGPD, DORA, EBIOS RM, vulnérabilités, plan de continuité...). README : accroche et tableau
  « En bref » ; la mention « AIPD et demandes d'exercice des droits à venir », périmée, est corrigée.

- **Fiche du catalogue : section « Avec nos autres plugins »** (PR #1822, `grcmanager.xml`) : ce que
  GRC Manager reprend d'AssetSign (fiches signées et taux de signature de la charte comme preuves,
  départs dans les revues des accès, chaîne de possession sur les incidents) et de l'Inventaire
  Docker (images vulnérables, durcissement, comptes Portainer et Kubernetes, routes exposées), ce
  que Configuration GLPI Auto prépare (groupe RSSI, revues périodiques, catalogue de risques,
  catégories « Sécurité SI »), et FinOps en complément. Le paragraphe « Logiciel libre (GPL),
  auto-hébergé, en français et en anglais, sans abonnement par utilisateur. » est retiré : il
  n'apprenait rien.

- **Badge de traduction retiré des README** : le badge Weblate s'affichait cassé en tête de
  `README.md` et `README.en.md`. Il quitte la ligne des badges et la section des traductions, qui
  garde son lien texte vers Hosted Weblate.

## [2.119.0] - 2026-12-23

### Added

- **Aspects et impacts environnementaux** (issue #1506, lot 1, ISO 14001 exigence 6.1.2). Nouvelle
  rubrique **Environnement (ISO 14001)**, sous son propre droit (donné au seul Super-Admin à
  l'installation), affichée seulement quand ISO 14001 est active et que le profil a l'accès à la
  norme. Sa page **Aspects et impacts environnementaux** est le registre des aspects par activité,
  produit ou service (lieu de GLPI au besoin) : famille d'aspect (rejets dans l'air, dans l'eau,
  déchets, sols, énergie, ressources, nuisances locales, transport...), impact, aspect direct ou
  indirect, condition de fonctionnement (normale, anormale, urgence), cotation gravité x fréquence de
  1 à 4, obligation de conformité liée (registre des obligations) et attente des parties intéressées.
  La **significativité** est calculée à chaque enregistrement : score d'au moins 9 (grille par
  défaut), obligation liée, attente des parties intéressées ou situation d'urgence de gravité 3 ou
  plus, avec la raison affichée sur la fiche. Moyens de maîtrise et leur efficacité, actions prévues
  avec échéance et responsable, dernière revue ; le statut (identifié, actions en cours, maîtrisé) est
  choisi par l'utilisateur. Un aspect significatif sans maîtrise efficace ni action prévue est
  signalé ; **Créer la non-conformité** la rattache à ISO 14001 (exigence 6.1.2). Indicateurs
  au-dessus de la liste et carte **Aspects environnementaux significatifs** pour le tableau de bord.
  Critères publics suivis : règlement EMAS (CE) n° 1221/2009, annexe I points 4 et 5 ; aucun texte de
  norme repris.

- **Indicateurs de performance environnementale** (issue #1506, lot 3, ISO 14001 exigences 6.2 et
  9.1.1). La rubrique **Environnement (ISO 14001)** a une troisième page, **Indicateurs de
  performance environnementale** : pour chaque indicateur, domaine (énergie, matières, eau, déchets,
  utilisation des sols et biodiversité, émissions, autre), unité, sens attendu (plus bas ou plus haut,
  c'est mieux), aspect environnemental suivi, **objectif lié**, valeur de départ, cible, périodicité de
  mesure (3 mois par défaut, 12 au plus), source des données et responsable. À chaque mesure, la
  nouvelle valeur remplace la précédente, qui est gardée pour afficher l'évolution, et elle est
  **ajoutée aux mesures de l'objectif lié** quand l'utilisateur peut modifier cet objectif. La fiche
  affiche l'état (jamais mesuré, mesure en retard, cible atteinte ou non, pas de cible chiffrée) et
  l'évolution ; la prochaine mesure et l'atteinte de la cible sont calculées. **Suivre cet aspect avec
  un indicateur** depuis la fiche d'un aspect significatif ouvre une fiche préremplie. **Créer la
  non-conformité** la rattache à ISO 14001 (exigence 9.1.1). Compteurs au-dessus de la liste (mesures
  à faire, cibles non atteintes, indicateurs sans objectif, aspects significatifs sans indicateur) et
  carte **Indicateurs environnementaux à mesurer** pour le tableau de bord. Supprimer un aspect ou un
  objectif délie les indicateurs qui y renvoyaient. Référence publique : règlement EMAS (CE)
  n° 1221/2009, annexe IV (indicateurs de base) ; aucun texte de norme repris.

- **Situations d'urgence environnementales** (issue #1506, lot 2, ISO 14001 exigence 8.2). La rubrique
  **Environnement (ISO 14001)** a une seconde page, **Préparation et réponse aux situations
  d'urgence** : pour chaque situation (déversement, fuite, incendie, inondation), aspect
  environnemental lié, lieu, ce qui peut se produire, conséquences, moyens d'intervention, actions de
  réponse, personne qui déclenche et coordonne, autorités et services à alerter, scénario de crise du
  plan de continuité lié. La fiche signale une réponse incomplète. Exercices : périodicité (12 mois par
  défaut, 36 au plus), date, résultat et retour d'expérience (obligatoire si la réponse n'a pas
  entièrement fonctionné) ; le prochain exercice est calculé et son état affiché (jamais fait, en
  retard, sous 30 jours, à jour). **Préparer la réponse à cette situation d'urgence** depuis la fiche
  d'un aspect en situation d'urgence ouvre une fiche préremplie. **Créer la non-conformité** la
  rattache à ISO 14001 (exigence 8.2). Indicateurs au-dessus de la liste (dont les aspects d'urgence
  significatifs sans réponse préparée) et carte **Exercices d'urgence environnementale à faire** pour
  le tableau de bord. Supprimer un aspect ou une obligation de conformité délie les fiches qui y
  renvoyaient. Référence publique : directive Seveso III 2012/18/UE, article 12 et annexe IV ; aucun
  texte de norme repris.

- **Accidents, incidents et presque-accidents** (issue #1508, lot 2, ISO 45001 exigence 10.2).
  Deuxième page de la rubrique **Santé et sécurité au travail (ISO 45001)**, qui devient une rubrique
  à page d'accueil : accidents avec ou sans arrêt, de trajet, incidents sans blessure,
  presque-accidents et situations dangereuses, avec la date, l'unité de travail, le lieu, les faits,
  les mesures immédiates, l'analyse des causes, les actions décidées, le responsable et le risque du
  registre lié. Aucune donnée de santé : ni nom, ni nature de lésion, ni diagnostic, seulement la
  référence de la déclaration et les jours d'arrêt. Le statut (signalé, analysé, clos) est choisi par
  l'utilisateur ; l'analyse est exigée dès « analysé », les actions pour clore. **Créer la
  non-conformité** la rattache à ISO 45001 (exigence 10.2). Au-dessus de la liste, sur 3 à 24 mois :
  événements par type, jours perdus, **taux de fréquence** et **taux de gravité** (formules de
  l'INRS, heures travaillées saisies et non enregistrées), événements à analyser ; carte **Accidents
  et incidents à analyser** pour le tableau de bord.

- **Dangers et risques professionnels** (issue #1508, lot 1, ISO 45001 exigence 6.1.2). Nouvelle
  rubrique **Santé et sécurité au travail (ISO 45001)**, sous son propre droit (donné au seul
  Super-Admin à l'installation), affichée seulement quand ISO 45001 est active et que le profil a
  l'accès à la norme. Sa page **Dangers et risques professionnels** est le registre des risques par
  unité de travail (lieu de GLPI au besoin) : type de danger, situation d'exposition, personnes
  exposées, cotation initiale gravité x probabilité de 1 à 4 (niveau élevé dès 9, moyen dès 4, grille
  par défaut), mesures en place et cotation résiduelle (jamais au-dessus de l'initiale), actions de
  prévention avec leur type dans l'ordre des principes généraux de prévention, échéance et
  responsable, date de la dernière mise à jour (au moins annuelle). Le statut (identifié, actions en
  cours, maîtrisé) est choisi par l'utilisateur ; un risque élevé traité seulement par la protection
  individuelle est signalé. **Créer la non-conformité** la rattache à ISO 45001 (exigence 6.1.2).
  Indicateurs au-dessus de la liste (niveau actuel, actions en retard, mises à jour attendues), carte
  **Risques professionnels élevés** pour le tableau de bord ; l'export CSV ou PDF de la liste donne
  l'inventaire d'un document unique d'évaluation des risques. Sources publiques citées (INRS) ; aucun
  texte de norme repris.

- **« Mes politiques » : retrouver et relire les politiques reçues** (issue #1783, lot 1, mesures A.5.1
  et A.6.3). Nouvel onglet des préférences, juste après « Politiques à lire » (aussi dans l'interface
  simplifiée), et page `front/policylibrary.php` : la liste permanente des politiques approuvées que
  la personne a reçues par diffusion, dans leur version approuvée en vigueur, avec l'état de son
  accusé de lecture (confirmé le..., à confirmer, non confirmé). Lecture seule, sans aucun droit sur
  le plugin. Recherche par **code** et par **nom**, sans tenir compte de la casse ni des accents. Le
  public est appliqué avant la recherche : une politique qui n'est pas destinée à la personne
  n'apparaît ni dans les résultats, ni dans les compteurs, ni dans les suggestions. Une politique
  retirée (archivée) disparaît ; l'historique des accusés est conservé.
- **Code court d'une politique** (POL-SI-001), facultatif, saisi sur la fiche de la politique, unique
  par entité sans tenir compte de la casse, avec une colonne et un critère de recherche « Code ».

- **Vulnérabilités du parc : export CSV de toute la liste** (mesure A.8.8). Bouton « Exporter en
  CSV » à côté du rapport PDF, avec les filtres affichés : une ligne par CVE et par logiciel, toutes
  les lignes (la page n'en affiche que 200), avec les versions touchées, les machines, CVSS, EPSS,
  CISA KEV, le niveau et l'état de correction, l'échéance, la première détection, la régression et
  le ticket. Mêmes droits et entités que la page ; export journalisé.

- **Audit d'accessibilité complet** (issue #663). Nouveau script `tests/security/a11y-audit.py` : il
  lance toutes les règles axe-core des WCAG 2.0, 2.1 et 2.2 (A et AA) et les bonnes pratiques sur
  toutes les pages du plugin, hors éléments du cœur de GLPI, et compte les nœuds en défaut par page et
  par règle (JSON et résumé en Markdown). Il s'exécute en tranches parallèles pour auditer les
  quelque 340 pages en quelques minutes.

- **Cliquet d'accessibilité en CI** (issue #663). Le contrôle `tests/security/a11y-check.py`
  continue d'échouer sur toute violation grave d'une règle déjà corrigée. Sur ses pages clés, il
  lance aussi toutes les règles axe-core des WCAG 2.2 A et AA et les bonnes pratiques. Une règle
  qui se met à échouer sur une page où elle passait fait échouer la CI, quelle que soit sa gravité.
  La référence est `tests/security/a11y-baseline.json`, en clair et en sombre, sur GLPI 11 et 12.
  Le cliquet compte des couples (page, règle) et non des nœuds, qui varient avec les données. Un
  couple corrigé est signalé pour qu'on le retire du fichier.

- **Déclaration d'accessibilité** (issue #663), en français et en anglais :
  `docs/ACCESSIBILITY.md` et `docs/ACCESSIBILITY.en.md`. Elle indique le niveau évalué
  (partiellement conforme au niveau AA du RGAA 4.1 et des WCAG 2.2, sur la base de tests
  automatisés), les défauts connus du plugin et du cœur de GLPI, ce qui n'a pas été vérifié
  (lecteur d'écran) et la méthode.

- **Couverture EDR du parc, quel que soit l'éditeur** (issue #850, mesures A.8.7 et A.8.16). Nouvelle
  page Parc > Sécurité du parc > **Couverture EDR** : part des ordinateurs protégés par un agent EDR
  actif, toutes sources confondues (SentinelOne, Sophos Central, ESET PROTECT, CrowdStrike Falcon et
  Microsoft Defender for Endpoint), état de chaque source et liste des ordinateurs **sans agent** ou
  **à l'agent inactif** (source et dernier contact). Le même taux alimente une carte du tableau de
  bord et une source d'indicateur de risque (KRI) « Couverture EDR du parc (%) ». Lecture seule :
  rien n'est envoyé aux éditeurs.

### Changed

- **Vulnérabilités du parc : correction confirmée par l'inventaire** (mesure A.8.8). Une
  vulnérabilité qui n'est plus trouvée ne compte comme corrigée que si chaque machine qui portait la
  version touchée a remonté depuis un inventaire récent (moins de 30 jours), ou a été retirée de
  GLPI. Sinon sa correction reste **à confirmer** : elle reste ouverte et son délai court toujours.
  Quand la version touchée est toujours installée mais que la source ne la vise plus, la
  vulnérabilité est **close** sans compter comme corrigée. Une vulnérabilité qui revient après une
  correction confirmée est signalée comme **régression** sur sa ligne et dans les indicateurs.

- **CI : contrôles de sécurité communs v1.15.3** (parime/glpi-plugin-security#74, #76). L'archive
  publiée est contrôlée aussi pour les documents et scripts internes : `tools/` et `docs/design/`
  n'y sont plus livrés. Un contrôle dans un vrai GLPI vérifie aussi que tout secret chiffré par
  GLPIKey est déclaré à GLPI, pour qu'un changement de clé le rechiffre.

- **CI : contrôles de sécurité communs v1.15.4** (parime/glpi-plugin-security#78). `AGENTS.md`,
  destiné aux assistants de code qui travaillent sur le dépôt, est un fichier de développement :
  il n'est plus livré dans l'archive publiée (`export-ignore`), et le contrôle de l'archive refuse
  désormais ces consignes (`AGENTS.md`, `CLAUDE.md`, `.cursorrules`).

### Fixed

- **Accessibilité, corrections communes** (issue #663, audit complet de décembre).
  - Contraste (WCAG 1.4.3, RGAA 3.2), sur tous les écrans du plugin et ses formulaires génériques :
    - en thème clair : boutons « contour » et « fantôme » (primaire, avertissement, succès, danger) et boutons pleins « succès », « danger » et « info » ;
    - choix des normes actives de la configuration ;
    - adresse du centre de confiance ;
    - en thème sombre, les règles déjà appliquées aux écrans du plugin valent aussi pour ses formulaires génériques : aides, liens, boutons pleins et case « Sous-entités ».
  - Ordre des titres : les cartes des pages de synthèse passent en h2 sous le titre h1 de la page. Sont concernées les pages Systèmes d'IA, Pertes, Coffre des comptes à privilèges, Bibliothèque de réponses, Homologations, Simulation des risques, Rapport du comité des risques, Correspondance des référentiels, Validation de la matrice des responsabilités, Centre de confiance, Préparation NIS2 et Abonnements à l'état des services. Les blocs de la page de configuration ont aussi été remontés : le premier titre de chaque bloc passe en h2, sans changement de taille.
  - Rapport du comité des risques : la première colonne a un en-tête nommé, visible des seuls lecteurs d'écran.

- **Accessibilité** (issue #663) : les colonnes d'action et de libellé sans en-tête ont un en-tête
  nommé, lu par les lecteurs d'écran (17 tableaux). Dans « Mon espace », « Mes responsabilités »
  passe en titre de niveau 3 sous le titre de la carte. Le cliquet d'accessibilité ne tolère plus
  de défaut sur les référentiels personnalisés et « Mon espace » ; les notifications « toast » de
  GLPI sont exclues du contrôle, comme les autres éléments du cœur.

### Security

- **Politique retirée** (issue #1783) : une politique archivée n'est plus proposée « à lire » et ses
  documents ne sont plus remis à son public ; la confirmation déjà donnée reste dans l'historique,
  sans le texte. « Mes politiques » n'affiche jamais un premier brouillon jamais approuvé.

## [2.118.0] - 2026-12-23

### Added

- **Risques d'entreprise du plugin ERM dans le rapport au comité des risques** (issue #1198). Quand
  le plugin ERM (daniellopez6/glpi-plugin-erm) est actif, le rapport du trimestre en cours (page et
  PDF) montre une carte « Risques d'entreprise (plugin ERM) » : risques ouverts par niveau résiduel,
  identifiés pendant le trimestre, acceptés, acceptations échues, revues en retard, et les cinq
  risques ouverts au score résiduel le plus élevé (lien vers leur fiche ERM). Lecture seule, par la
  classe du plugin ERM et ses droits dans la session (droit de lecture, puis visibilité de chaque
  risque, y compris le droit « ses propres risques ») ; GRC n'écrit rien chez le plugin ERM et
  n'ouvre aucune entrée par laquelle il écrirait dans GRC. Plugin absent ou inactif, ou droit
  manquant : la carte n'apparaît pas. Pas d'instantané pour les trimestres passés (la tâche
  planifiée n'a pas de session).

- **Certification TAPA FSR d'un site** (issue #1509). Avec la norme TAPA active et l'accès à cette
  norme, l'évaluation de sécurité physique d'un site a un onglet « TAPA FSR » : niveau visé (A, B,
  C), mode de certification (mono-site, multi-site, auto-certification au niveau C seulement),
  version de la norme, date et numéro du certificat, et référentiel personnalisé où l'organisation a
  importé ses exigences FSR (avancement de leur auto-évaluation). Échéances calculées : audits
  intermédiaires aux 1er et 2e anniversaires (remis au plus tard 30 jours après, faits quand une
  évaluation terminée du site tombe dans leur période), audit de recertification conseillé trois
  mois avant la fin, fin de validité à trois ans. Rappel du délai d'une action corrective (SCAR) :
  réponse sous 10 jours ouvrés, clôture sous 60 jours. La réévaluation du site reprend ces réglages.
  Aucun texte TAPA dans le plugin : seuls les faits publiés dans le document public « FSR 2023
  Certification Framework Document » sont repris.

- **Niveaux des exigences d'un référentiel personnalisé** (issue #1509). Le fichier importé peut avoir
  une colonne facultative « levels » (aussi « niveaux », « niveau », « level ») : niveaux auxquels
  s'applique chaque exigence, par exemple « A B » pour TAPA FSR ; vide, l'exigence s'applique à tous
  les niveaux. Un niveau invalide rejette la ligne avec un message ; un fichier sans cette colonne
  garde les niveaux déjà importés. Les niveaux s'affichent sur chaque exigence, et l'onglet TAPA FSR
  d'un site ne compte que les exigences de son niveau visé.

- **Connecteur CrowdStrike Falcon en lecture seule** (issue #850, mesures A.8.7, A.8.16, A.5.25 et
  A.5.26), sur le modèle de SentinelOne, Sophos Central et ESET PROTECT. Dans l'onglet
  **Connecteurs** de la configuration : cloud de la console (US-1, US-2, EU-1, US-GOV-1),
  identifiant et secret d'un client d'API qui n'a que la lecture de Hosts et d'Alerts (secret
  chiffré avec la clé de GLPI, jamais réaffiché), test de la connexion avec l'état de chaque
  droit, lecture automatique toutes les heures (désactivée par défaut). Les postes sont rapprochés
  des ordinateurs GLPI (numéro de série, puis nom exact) avec la version du capteur ; les alertes
  sont **proposées** dans Assistance > Incidents de sécurité > Import des alertes EDR, avec la
  tactique et la technique MITRE ATT&CK, et ne deviennent des incidents que sur clic. Cadre
  **Couverture CrowdStrike Falcon** sur les mesures A.8.7 et A.8.16, source dans l'onglet
  Sécurité 360° de l'ordinateur. Rien n'est jamais envoyé à CrowdStrike : ni isolement, ni
  changement d'état d'une alerte.

- **Carte du tableau de bord « Actifs critiques avec une sauvegarde récente (%) »** (issue #958,
  premier lot). Dans GRC > Pilotage > Tableau de bord, à côté des actifs critiques sans
  journalisation : part des actifs critiques dont la dernière sauvegarde réussie respecte leur RPO,
  calculée comme le taux de la page Couverture des sauvegardes, avec un lien vers cette page. La
  carte reste vide sans le droit de lecture des sauvegardes et des ordinateurs.

- **Échecs de sauvegarde par machine depuis Veeam** (issue #958). La lecture de Veeam Backup &
  Replication lit aussi les sessions de tâche de sauvegarde des mêmes jours (`GET
  /api/v1/taskSessions`, rôle Backup Viewer suffisant) : chaque machine prend le résultat de sa
  dernière session (réussite, avertissement ou échec) et non plus seulement sa dernière sauvegarde
  réussie, si bien qu'une machine dont la dernière sauvegarde a échoué apparaît « en échec » même
  quand un point de restauration plus ancien existe encore. Chaque session terminée devient une
  exécution de l'historique, avec son début, sa durée et la taille transférée. Les sessions en
  cours sont ignorées. Si le serveur ne donne pas les sessions de tâche (droits, révision), la
  lecture se fait comme avant à partir des seuls points de restauration.

- **Lecture planifiée de Veeam** (issue #958). Dans Configuration > onglet **Connecteurs**, bloc
  Veeam, nouvelle partie **Lecture planifiée** : interrupteur « Lire Veeam automatiquement » et
  entité des résultats. L'action automatique `backupveeamread` (désactivée par défaut, une fois par
  jour, fréquence réglable dans Configuration > Actions automatiques) lit Veeam comme le bouton
  « Lire maintenant depuis Veeam », avec la même adresse, le même compte, la même révision de l'API
  et l'option « Ne pas passer par le proxy de GLPI » (#1735), puis remplace les résultats Veeam de
  l'entité choisie. Le bloc affiche le bilan du dernier passage (date, machines lues ou message
  d'erreur) ; le journal de l'action automatique ne reçoit qu'un code d'erreur. Le réglage exige,
  comme le dossier surveillé, le droit de modifier la configuration de GLPI.

## [2.117.3] - 2026-12-22

### Fixed

- **Connecteur Veeam derrière le proxy de GLPI** (issue #1735). Quand un proxy est réglé dans GLPI
  et que le serveur Veeam a une adresse interne, le proxy ne pouvait pas le joindre et répondait
  par sa propre page d'erreur (HTTP 502 de Squid) ; le connecteur affichait alors « vérifiez la
  révision de l'API REST », ce qui orientait vers une fausse piste. Nouveau réglage **Ne pas passer
  par le proxy de GLPI** dans les réglages du connecteur Veeam : GLPI appelle alors le serveur
  directement (les autres contrôles des connexions sortantes restent appliqués, et les adresses
  internes doivent toujours être autorisées). Une réponse qui vient visiblement du proxy (en-tête
  `X-Squid-Error`, ou code 502, 503 ou 504 avec un en-tête `Via` ou une page HTML) donne un message
  dédié qui propose ce réglage ou de vérifier le proxy, sans plus évoquer la révision de l'API ; le
  diagnostic (code HTTP, extrait de la réponse) reste affiché.

## [2.117.2] - 2026-12-22

### Security

- **Virtualisation : secret des connexions lié à leur adresse et repris au changement de clé**
  (issue #1635). Changer l'adresse d'une connexion Proxmox VE ou vCenter exige désormais de saisir à
  nouveau son secret (ou son mot de passe) : le secret enregistré n'est jamais envoyé à un autre
  serveur que celui pour lequel il a été saisi (le même serveur écrit autrement reste accepté). La
  colonne du secret est déclarée à GLPI, si bien que la commande de changement de clé de GLPI
  (`glpi:security:change_key`) la rechiffre comme les autres secrets ; sans cela, les connexions
  devenaient inutilisables après un changement de clé.

- **Gestion des serveurs : mot de passe des contrôleurs repris au changement de clé de GLPI**
  (PR #1733). Le mot de passe des contrôleurs de gestion (iLO, iDRAC, XClarity, IPMI) est chiffré
  par la clé de GLPI ; sa colonne est désormais déclarée à GLPI, si bien que la commande de
  changement de clé (`glpi:security:change_key`) le rechiffre comme les autres secrets. Sans cela,
  la lecture Redfish échouait après un changement de clé. Si la clé de GLPI a déjà été changée
  depuis l'enregistrement d'un contrôleur, saisissez à nouveau son mot de passe.

## [2.117.1] - 2026-12-22

### Fixed

- **Droits du plugin à l'installation** (issue #1717, règle de glpi-plugin-template) : les droits
  étaient accordés, à l'installation et à chaque mise à jour, au profil trouvé par son nom
  « Super-Admin ». Un profil renommé ne recevait rien, et un Super-Admin volontairement restreint
  retrouvait tous ses droits à la mise à jour suivante. Désormais, chaque droit est accordé à sa
  création seulement, au profil d'id 4 (le Super-Admin livré par GLPI, même renommé) et au profil
  actif de la personne qui installe ; la session est mise à jour, le menu apparaît sans se
  reconnecter. Une mise à jour ne réécrit plus aucun droit déjà présent, et n'en retire aucun. La
  liste de démarrage reconnaît aussi le Super-Admin à son id.

## [2.117.0] - 2026-12-22

### Fixed

- **Connecteur Veeam : révision de l'API refusée par le serveur** (issue #1718). Un serveur Veeam
  Backup & Replication 13.1 n'accepte que les révisions 1.3-rev0 à 1.3-rev2 (et les révisions
  dépréciées 1.1 et 1.2) ; la révision 1.3-rev3, apparue avec la version 13.2, y était refusée et
  le test de connexion répondait seulement « Veeam a renvoyé une erreur ». Quand le serveur refuse
  la révision réglée et annonce celles qu'il accepte (en-têtes `api-supported-versions` et
  `api-deprecated-versions`), le connecteur refait la demande une fois avec la plus récente des
  révisions annoncées qu'il connaît, puis l'utilise pour toute la lecture ; le test de connexion
  indique alors la révision à enregistrer. Si aucune révision annoncée ne convient, le message
  donne la révision demandée et celles acceptées par le serveur. Chaque erreur de Veeam affiche
  aussi un diagnostic : code HTTP, révision envoyée, révisions acceptées par le serveur et extrait
  de sa réponse (sans le mot de passe ni le jeton).

## [2.116.0] - 2026-12-21

### Added

- **Import des tables de correspondance OSCAL** (issue #1448, dernier lot). Le cadre
  **Correspondances entre référentiels** (onglet **Référentiels** de la configuration) accepte, en
  plus du CSV, une table publiée au format OSCAL Control Mapping du NIST (objet
  `mapping-collection`, fichier JSON, XML ou YAML de 2 Mo au plus). Le fichier est d'abord contrôlé
  avec le schéma officiel OSCAL 1.2.3, joint au plugin : rien n'est retenu d'un fichier non
  conforme. Les relations `equal-to` et `equivalent-to`, `subset-of`, `superset-of` et
  `intersects-with` deviennent les relations du plugin ; une entrée à plusieurs sources ou cibles
  donne une paire par combinaison. Les mesures d'un référentiel importé d'un catalogue OSCAL sont
  reconnues par leur identifiant OSCAL (`ac-2.1` pour `AC-02(01)`). Les entrées `no-relationship`,
  les parties de texte (`statement`) et les relations d'un autre vocabulaire sont rejetées avec leur
  raison, comme les lignes d'un CSV. Lecture sûre : déclarations DOCTYPE et entités XML refusées,
  aucun accès réseau, et les adresses des catalogues citées dans le fichier ne sont jamais ouvertes.
  Mêmes droits que l'import CSV, même analyse avant confirmation, import journalisé.

- **Projection d'une évaluation sur un autre référentiel** (issue #1448, deuxième lot). La page
  **Réglementations > Correspondances entre référentiels** montre ce que donne l'évaluation d'un
  référentiel pour un autre, à travers les tables de correspondance importées et sans passer par
  l'Annexe A : par exemple l'état des mesures ISO 27001 de la Déclaration d'applicabilité projeté sur
  NIS2 ou sur un référentiel de groupe. Pour chaque exigence cible : le niveau déduit (satisfaite,
  partiellement satisfaite, non satisfaite, non applicable, non évaluée dans la source), l'état de
  preuve, les exigences source dont il vient avec leur relation et leur table, et les exigences
  **sans correspondance**. Règle prudente : une exigence n'est satisfaite que si une exigence source
  qui la couvre entièrement (équivalente ou plus large) est mise en œuvre. Sources possibles : ISO
  27001 et les référentiels personnalisés, les seuls dont le plugin tient une évaluation propre.
  Quand la cible est un référentiel personnalisé, les niveaux déduits se recopient **sur clic** dans
  les exigences pas encore évaluées (jamais d'écrasement), avec un commentaire qui cite la source ;
  la copie est inscrite au journal d'audit.

- **ISO/IEC 27017 et ISO/IEC 27018 (cloud) en complément d'ISO 27001** (issue #1689). Deux
  référentiels de la famille **Normes ISO**, désactivés par défaut et proposés seulement quand la
  norme ISO 27001 est active : ISO/IEC 27017:2026 (mesures propres au cloud `CLD.5.38`, `CLD.5.39`,
  `CLD.8.35`, `CLD.8.36` et surveillance des services cloud de l'annexe B) et ISO/IEC 27018:2025
  (données personnelles dans le cloud public, rangées par principe de protection de la vie privée,
  `PII.1` à `PII.11` dans l'ordre d'ISO/IEC 29100). Comme pour ISO 27701, seuls les numéros et des
  intitulés rédigés par le projet sont repris, avec un lien vers la page officielle de l'ISO ; le
  texte détenu par l'organisation s'importe en référentiel personnalisé. Chaque mesure est reliée de
  façon indicative aux mesures de l'Annexe A : badge sur la fiche de la mesure, carte sur la page
  Référentiels, état déduit dans l'évaluation par référentiel, taux sur le tableau de bord et codes
  reconnus par les tables de correspondance.

- **Biens des clients ou des prestataires externes** (issue #1691, ISO 9001 exigence 8.5.3). Avec
  ISO 9001 active, la rubrique **Qualité (ISO 9001)** a une nouvelle page **Biens d'un client ou d'un
  prestataire externe** : chaque bien confié (matériel, logiciel, document, données) a son
  propriétaire (client ou prestataire : fournisseur de GLPI, ou nom), l'élément du parc GLPI concerné
  s'il y est (le parc n'a pas de champ propriétaire et n'est pas recopié), la date et l'état constaté à
  la réception, la protection convenue, la restitution prévue et faite. L'onglet **Pertes, dommages et
  biens inutilisables** enregistre chaque événement avec la date à laquelle le propriétaire a été
  prévenu (bouton **Propriétaire prévenu** pour la noter plus tard). Un bien ne passe à **Restitué**
  qu'avec sa date de restitution, à **Perdu ou inutilisable** qu'avec l'événement, et dans les deux cas
  qu'une fois le propriétaire prévenu de chaque événement. Une non-conformité se crée depuis le bien,
  rattachée à ISO 9001 (exigence 8.5.3), ou s'y lie ; les preuves se joignent dans l'onglet
  **Documents**. Les fiches des éléments du parc et des fournisseurs ont un onglet qui liste leurs
  biens confiés. Carte de tableau de bord **Biens confiés détenus**. Il faut le droit **Qualité,
  ISO 9001** et l'accès à la norme ; sans ISO 9001 active, rien de nouveau n'apparaît. Un élément ou un
  fournisseur supprimé définitivement laisse le bien au registre, sans lien (le nom du fournisseur est
  gardé). Rien n'est modifié automatiquement.

- **Analyse des menaces : rapport PDF et création d'un risque depuis une menace** (issue #1701).
  Dans l'onglet **Analyse des menaces** d'une application :
  - le bouton **Exporter l'analyse en PDF** produit un rapport à remettre à l'auditeur (preuve
    pour A.8.25 à A.8.27) : bilan, menaces par catégorie STRIDE avec le composant, la mesure
    retenue, le statut et le risque lié, revues datées de l'analyse ;
  - le bouton **Créer un risque** d'une menace sans risque crée un risque du registre prérempli
    (application, catégorie, composant, menace, mesure retenue), le lie à la menace et ouvre sa
    fiche pour compléter la cotation. Il faut le droit de créer un risque dans l'entité de
    l'application.

### Changed

- **Surface d'intégration** (#1637) : le responsable d'un risque fournisseur (`users_id` de
  `SupplierRisk`) rejoint les champs stables documentés dans `docs/INTEGRATION.md`, à la demande
  d'un plugin tiers qui l'affiche ; le test de contrat le vérifie.

## [2.115.0] - 2026-12-21

### Added

- **SBOM et VEX reçus des fournisseurs** (issue #1443, mesures A.5.19 à A.5.22 et A.8.8). La fiche
  d'un fournisseur GLPI a désormais l'onglet **SBOM et VEX**, le même que celui des applications
  (#869) : on y importe la nomenclature logicielle que le fournisseur livre pour un produit
  (CycloneDX en JSON ou en XML, SPDX 2.3 en JSON) puis ses documents VEX (CycloneDX VEX, OpenVEX ou
  CSAF 2.0 profil VEX). Le produit décrit par le fichier est **rapproché d'un logiciel du parc** :
  par identifiant CPE (produits et alias de la veille du parc), par purl, sinon par nom, avec un
  statut clair (**rapproché**, **ambigu**, **non trouvé**, **rapproché à la main**) ; le logiciel
  peut être choisi à la main, et la carte indique si la version est installée et combien de fois.
  Les vulnérabilités des composants (citées par le fichier ou connues de la veille du parc) sont
  montrées avec la déclaration VEX du fournisseur. Réimporter le même produit et la même version
  remplace le fichier précédent, sans doublon. L'onglet **Sécurité** du fournisseur affiche un badge
  **SBOM absent** ou le nombre de produits couverts, et la mesure A.5.21 compte les fournisseurs qui
  ont envoyé un SBOM. Lecture sûre : taille et nombre d'éléments bornés, profondeur JSON limitée,
  XML refusé s'il déclare un DOCTYPE ou des entités, aucun accès réseau.

- **Licences des composants des SBOM** (issue #1446, mesures A.5.32 et A.8.28). Nouveau cadre
  « Licences des composants des SBOM » dans Configuration > Plugins > GRC Manager, onglet Parc :
  chaque licence SPDX est autorisée, à examiner ou interdite, avec un statut pour les licences sans
  règle (à examiner par défaut) et quatre familles de copyleft proposées (faible, fort, réseau,
  maximal, d'après la liste du Blue Oak Council). Les identifiants sont vérifiés contre la liste
  officielle des licences SPDX (version 3.29.0), embarquée dans le plugin. Dans l'onglet « SBOM et
  VEX » d'une application, chaque composant a un badge coloré (autorisée, à examiner, interdite,
  licence non déclarée, couverte par une dérogation), les composants à traiter sont listés avec la
  licence en cause, et une dérogation (#170) peut couvrir un composant pour une version ou pour
  toutes. Les expressions SPDX sont lues selon l'annexe D de la spécification SPDX 2.3 : avec AND,
  la règle la plus stricte l'emporte ; avec OR, la plus favorable ; une expression illisible est
  toujours à examiner. Encadré sur la mesure A.5.32 et sur la page du registre du développement
  sécurisé. Calcul local, aucun appel extérieur.

- **Import des analyses d'infrastructure as code (Checkov, KICS, Trivy, SARIF)** (issue #1447,
  mesures A.8.9, A.8.27 et A.8.32). Sur la page **Sécurité du code** (cadre **Analyses
  d'infrastructure as code**) et dans l'onglet **Sécurité du code** d'une application, un formulaire
  importe le rapport d'une analyse de fichiers Terraform, CloudFormation, Kubernetes ou Dockerfile :
  SARIF 2.1.0 (Checkov `-o sarif`, KICS, Trivy ou tout outil SARIF), JSON de KICS et JSON de Trivy
  (`trivy config --format json`). Le JSON natif de Checkov, non décrit par sa documentation, n'est
  pas lu. Chaque rapport d'un outil est comparé au précédent pour la même application : constats
  apparus, toujours présents, corrigés (absents du rapport) ou réapparus ; le même fichier importé
  deux fois et un rapport plus ancien que le dernier sont refusés. Les constats ouverts rejoignent
  les alertes de la sécurité du code (badge **Infrastructure as code**, gravité colorée, échéance de
  la politique de correction, indicateur des alertes hors délai) ; historique des imports et liste
  des constats corrigés ; cadre de preuve sur A.8.9, A.8.27 et A.8.32. GLPI ne lance aucune analyse ;
  le fichier (10 Mo et 5 000 constats au plus) est seulement décodé comme du JSON, jamais conservé ni
  exécuté, et aucun extrait de code n'est gardé. Droits : ceux de la sécurité du code (lecture du
  plugin et des applications) ; import et effacement : modification du plugin, pour une application
  des entités de la session.

- **Correspondances directes entre référentiels** (issue #1448, premier lot). Deux référentiels
  quelconques se relient désormais sans passer par l'Annexe A de l'ISO 27001 : par exemple ISO 9001
  et NIS2, NIS2 et le NIST CSF, ou un référentiel personnalisé et un référentiel intégré. Dans
  **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, le cadre **Correspondances
  entre référentiels** importe une table de correspondance en CSV (une paire d'exigences par ligne :
  `source_code`, `target_code`, `relationship`, `comment`) avec analyse, lignes rejetées et
  confirmation avant tout enregistrement. Les codes sont vérifiés contre le catalogue du plugin
  quand il le connaît (« 5.1 » est lu « A.5.1 ») ; la relation suit les relations ensemblistes du
  NIST IR 8278 Rev.1 (équivalente, couverte par l'autre, couvre l'autre, recouvrement partiel,
  liée). La source et la licence de chaque table sont enregistrées, puisque les tables publiées
  (programme OLIR du NIST, table de l'ENISA pour le règlement d'exécution 2024/2690) ont leur
  propre licence ; aucune table n'est livrée avec le plugin. La nouvelle page **Réglementations >
  Correspondances entre référentiels** cherche les correspondances d'une exigence dans les deux sens
  et montre les paires de chaque table. Import et suppression sont journalisés.

- **Évaluation qualité des fournisseurs** (issue #1507, lot 7, ISO 9001 exigence 8.4). Avec ISO 9001
  active, la fiche d'un fournisseur de GLPI a un onglet **Qualité**, à côté de l'onglet **Sécurité**
  (questionnaires et risques fournisseurs, inchangés) : pas de nouveau registre. Chaque évaluation
  (sélection d'un nouveau fournisseur, réévaluation périodique ou après un événement) note cinq
  critères qualité de 1 à 4 (conformité des livraisons, respect des délais, réactivité, traitement des
  réclamations, management de la qualité du fournisseur), calcule un score sur 100 et enregistre la
  décision de l'évaluateur (approuvé, approuvé sous conditions, non approuvé), ses conditions ou son
  motif, obligatoires hors approbation, et la prochaine réévaluation (un an par défaut). La nouvelle
  page **Évaluations qualité des fournisseurs** de la rubrique **Qualité (ISO 9001)** liste la
  dernière décision de chaque fournisseur, avec un compteur par statut (non approuvé, réévaluation en
  retard ou bientôt due, à jour). Il faut le droit **Qualité, ISO 9001**, l'accès à la norme et la
  lecture des fournisseurs ; sans ISO 9001 active, rien de nouveau n'apparaît. Un fournisseur supprimé
  définitivement emporte ses évaluations. Rien n'est modifié automatiquement.

- **Satisfaction des clients** (issue #1507, lot 6, ISO 9001 exigence 9.1.2). Nouvelle page de la
  rubrique **Qualité (ISO 9001)** : enquêtes de satisfaction (période, questionnaires envoyés,
  répondants, note moyenne sur 5), réclamations, compliments et suggestions, avec le client ou
  segment, la date, le ticket de GLPI au besoin, l'analyse et les actions décidées, le responsable et,
  pour une réclamation, la date de réponse au client. Le statut (à analyser, analysé, clos) est choisi
  par l'utilisateur : l'analyse est exigée dès « analysé », une réclamation ne se clôt pas sans
  réponse au client. **Créer la non-conformité** crée une non-conformité rattachée à ISO 9001
  (exigence 9.1.2), une seule fois, ou une non-conformité existante peut être liée. Au-dessus de la
  liste, sur 3 à 24 mois : retours par type, note moyenne des enquêtes pondérée par les répondants,
  retours à analyser, réclamations non closes. Les **enquêtes de satisfaction des tickets de GLPI**
  sont lues directement, sans système parallèle (droit **Statistiques** de GLPI, entités de la
  session) : envoyées, réponses et taux de réponse, note moyenne ramenée sur 5, satisfaits et
  insatisfaits ; **Enregistrer ces résultats** ouvre une enquête préremplie pour les garder comme
  preuve. Carte **Retours clients à analyser** pour le tableau de bord. Sans le droit de la rubrique,
  l'accès à ISO 9001 ou la norme active, rien n'apparaît.

- **Choix des normes dans la liste de démarrage** (issue #1568). Sur une installation neuve, la
  liste de démarrage de l'onglet Général commence par les cases des normes à gérer (ISO/IEC 27001,
  ISO 9001, ISO 14001, ISO 45001, TAPA, RGPD) et un bouton « Confirmer les normes ». Le choix est
  enregistré par le réglage « Normes actives », avec le même contrôle : au moins une norme reste
  active. Les étapes suivantes suivent ce choix : sans ISO/IEC 27001, ni groupe RSSI, ni test de
  connecteur, ni cadrage de la SoA, mais le groupe de chaque rôle proposé par les normes. Une
  installation mise à jour n'est pas concernée : l'étape y est déjà faite.

- **Alerte quand une sauvegarde attendue n'arrive pas** (issue #1637, mesure A.8.13). Dans la
  configuration du plugin, onglet **Parc**, cadre **Alerte quand une sauvegarde attendue n'arrive
  pas** (sous les profils de sauvegarde attendus de #1646), un interrupteur active l'action
  automatique `backupalert` (toutes les heures, désactivée par défaut). Elle compare la dernière
  sauvegarde réussie connue de chaque actif à l'intervalle maximal de son profil et envoie la
  notification GLPI « Expected backup missing » (une par entité, liste des actifs en retard ou sans
  sauvegarde réussie connue, lien vers la couverture des sauvegardes). Destinataires réglables dans
  la notification (groupe RSSI par défaut, profils, groupes, utilisateurs), chacun devant lire la
  rubrique Sécurité du parc et les ordinateurs de l'entité. Un retard n'est signalé qu'une fois pour
  une même dernière sauvegarde réussie ; il l'est de nouveau seulement s'il se résout puis revient.
  Les actifs sans profil ne sont pas surveillés. Aucune sauvegarde lancée, rien de modifié, aucun
  point d'entrée public ni sans session. Lecture interne `BackupCoverage::rowsForPerimeter()`.

- **Rapport de preuve des sauvegardes par groupe de processus (PDF)** (issue #1645, mesures A.8.13 et
  A.5.30, suite de #1637). Sur la page **Couverture des sauvegardes**, le cadre **Rapport de preuve
  des sauvegardes (PDF)** produit, pour une catégorie de processus métier (#1644), toutes ou quelques
  processus choisis, un rapport regroupé par catégorie : actifs concernés utilisés par chaque
  processus, état de leurs sauvegardes au regard du RPO, conformité au profil attendu (#1646),
  dernier test de reprise du processus au regard du RTO et du RPO, présence d'une preuve jointe
  (#1647) et synthèse chiffrée par processus, par catégorie et pour tout le périmètre. Deux
  versions : **interne** (noms des actifs, dernière sauvegarde, travail et outil, écarts au profil,
  noms des fichiers de preuve) et **externe** pour un auditeur ou un client (chiffres seulement : ni
  noms d'actifs, ni noms d'hôtes, ni adresses IP, ni travaux, ni outils, ni noms de fichiers de
  preuve, ni nom de la personne qui génère le rapport ; les noms des processus et des catégories
  restent). Droits : lecture de la couverture des sauvegardes (rubrique Sécurité du parc et lecture
  des ordinateurs) et lecture des processus métier ; processus lisibles et actifs des entités de la
  session seulement. Rapport produit à la demande, jamais conservé, export tracé dans le journal.

- **Analyse des menaces (STRIDE) des applications développées en interne** (issue #1688). Nouvel
  onglet **Analyse des menaces** sur la fiche d'une application (Parc > Applications), à côté du
  **Développement sécurisé** :
  - une ligne par menace : catégorie de la grille STRIDE (usurpation d'identité, altération,
    répudiation, divulgation d'informations, déni de service, élévation de privilèges), composant
    ou flux concerné, description, mesure retenue, statut (à traiter, mesure prévue, mesure en
    place, risque accepté) et lien facultatif vers un risque du registre ;
  - un bilan par catégorie, qui montre les catégories encore sans menace étudiée ;
  - des revues datées de l'analyse (personne, commentaire, nombre de menaces et de menaces
    ouvertes), avec la date de la prochaine revue (12 mois) et une alerte de revue en retard ;
  - un lien vers la documentation Microsoft qui définit les catégories STRIDE.
  Sur la fiche des mesures A.8.25 à A.8.27, un cadre de preuve compte les applications du
  registre qui ont une analyse, celles revues dans les 12 derniers mois et les menaces ouvertes.
  Droits : rubrique **Sécurité du parc** et lecture des applications, dans les entités de la
  personne.

- **Conception et développement** (issue #1690, ISO 9001 exigence 8.3). Avec ISO 9001 active, la
  rubrique **Qualité (ISO 9001)** a une nouvelle page **Dossiers de conception et développement** :
  un dossier par nouveau produit ou service, éventuellement lié au projet GLPI qui porte le planning
  et les tâches (pas de doublon des projets). Le dossier décrit la planification (8.3.2), les
  éléments d'entrée (8.3.3) et de sortie (8.3.5) ; son onglet **Revues, vérifications, validations
  et modifications** enregistre chaque revue, vérification et validation (8.3.4) avec sa date, son
  résultat et les actions décidées, et chaque modification de la conception (8.3.6) avec la personne
  qui l'a autorisée. Les preuves se joignent dans l'onglet **Documents** de GLPI. Un encadré montre
  les étapes faites ; le dossier ne passe à **Terminé** qu'une fois toutes faites, dont une
  validation conforme. Un problème trouvé crée une non-conformité rattachée à ISO 9001 (exigence
  8.3), ou se lie à une non-conformité existante. La fiche d'un projet GLPI a un onglet listant ses
  dossiers, avec un bouton pour en ouvrir un. Carte de tableau de bord **Conceptions en cours**. Il
  faut le droit **Qualité, ISO 9001** et l'accès à la norme ; sans ISO 9001 active, rien de nouveau
  n'apparaît. Un projet GLPI supprimé définitivement laisse le dossier au registre, sans lien. Rien
  n'est modifié automatiquement.

### Changed

- **Normes actives : écrans des audits sans le SMSI** (issue #1567, deuxième lot). Quand ISO/IEC
  27001 n'est pas une norme active (ISO 9001 seule, par exemple), les écrans des audits parlent du
  « système de management » : type de ligne et exigences proposées de la grille d'audit, page de
  couverture, programme d'audit et onglet **Programme et indépendance**, échantillonnage de
  certification, règles de couverture (formulaire et recherche), aides des pages des audits, du
  programme et de l'échantillonnage (articles 9.2 et 9.2.2 des normes ISO de systèmes de management,
  ISO/IEC 17021-1). Le **Groupe RSSI** des audits internes s'appelle alors **Groupe d'accès à tous
  les audits** (bloc de la configuration, onglets **Équipe**, **Grille d'audit** et
  téléchargements d'un audit). Avec ISO/IEC 27001 active, rien ne change.

- **Normes actives : le groupe RSSI sans ISO/IEC 27001** (issue #1567, quatrième lot). Quand
  ISO/IEC 27001 n'est pas une norme active, le groupe RSSI (lecture de tous les audits, alertes)
  s'appelle **Groupe d'accès à tous les audits** et se choisit dans le bloc **Audits internes** de
  l'onglet **Mesures, audits et preuves** (issue #1671), où renvoient les aides. Ce nom remplace
  « groupe RSSI » dans les destinataires des notifications de GLPI (groupe et adresse générique),
  les aides de l'alerte de sauvegarde attendue, de la surveillance des fuites de données, du rapport
  des vulnérabilités du parc, des alertes d'indicateurs de risque, des tests de reprise d'un
  processus et des copies de quiz de formation. Le profil prêt à l'emploi « Audit interne » et la
  page des compétences sans fonction ne parlent plus du SMSI ni du RSSI. Un champ absent du
  formulaire des rôles ne remet plus le groupe ou l'adresse d'un rôle à zéro. Avec ISO/IEC 27001
  active, rien ne change.

- **Normes actives : pilotage et tableau de bord sans le SMSI** (issue #1567, troisième lot). Quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple), les écrans de pilotage
  parlent du « système de management » : nom du tableau de bord (**GRC Manager - Vue d'ensemble**,
  appliqué à l'enregistrement des normes actives si le nom par défaut n'a pas été changé) et message
  « tableau de bord indisponible », cartes des écarts de cohérence et des objectifs par statut,
  page, bloc de configuration et rapport PDF des contrôles de cohérence, composantes et graphique
  par thème du score de maturité, dossier de revue de direction (PDF), colonnes du rapport du
  contexte, étape des droits de la liste de démarrage. Les rappels des tests d'efficacité et
  l'escalade des tests automatisés (configuration et onglet d'une mesure) parlent du **groupe
  d'accès à tous les audits** au lieu du **groupe RSSI**. Avec ISO/IEC 27001 active, rien ne change.

- **Normes actives : derniers écrans du SMSI hors ISO/IEC 27001** (issue #1567, dernier lot). Sans
  ISO/IEC 27001 active, le **pack de preuves**, l'**export OSCAL** de la Déclaration d'applicabilité
  et le référentiel **HDS** ne sont plus proposés (menus, boutons et anciennes adresses refusées ; la
  case HDS de l'onglet Référentiels est grisée comme celle de l'Annexe A et garde son état). Les
  articles 4 à 10, communs aux normes de systèmes de management, deviennent les **Exigences du
  système de management (articles 4 à 10)** (nom, en-tête de la liste, complétude, titre de
  l'article 6.2 et aide de la page).
  L'aide des pages communes (contexte, obligations de conformité, politiques, objectifs, compétences,
  formations, revue de direction, non-conformités) cite les articles des normes ISO de systèmes de
  management au lieu d'ISO/IEC 27001, et les descriptions du tableau de bord, du score de maturité,
  des contrôles de cohérence, de la préparation à la certification et des imports de scanners et du
  cloud parlent du système de management. Le commentaire par défaut de la notification des écarts de
  compétence (nouvelles installations) ne parle plus des fonctions du SMSI. Avec ISO/IEC 27001
  active, rien ne change.

- **Normes actives : textes de l'organisation sans le SMSI** (issue #1567, premier lot). Quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple), les écrans communs de
  l'organisation parlent du « système de management » et non plus du SMSI : bloc **Rôles du système
  de management** (onglet Personnes et politiques, matrice des responsabilités et son PDF), activités
  et matrice des responsabilités (page, PDF, archive, version figée, e-mail de prise de
  connaissance), fonctions et compétences (page, fiche d'une personne, PDF, archive), **Mes
  responsabilités dans le système de management** et aide de Mon espace GRC, titres des articles 4.3
  et 4.4 cités par la matrice, libellé du droit de la rubrique Organisation et aide des pages
  (articles 5.3 et 7.2 des normes ISO de systèmes de management).
  Avec ISO/IEC 27001 active, rien ne change. Règle commune : `IsmsWording`.

- **SBOM et VEX des fournisseurs, suite** (issue #1679, après #1443).
  - Réimporter un SBOM n'écrase plus une déclaration VEX importée à part ou saisie dans l'onglet :
    un document VEX explicite l'emporte sur l'analyse intégrée à la nomenclature. Entre deux
    documents de même nature, le plus récent selon la date écrite dans le document l'emporte, et
    non le dernier importé (CycloneDX `metadata.timestamp`, SPDX `creationInfo.created`, OpenVEX
    `last_updated` ou `timestamp`, CSAF `current_release_date`). Les déclarations existantes
    reçoivent leur origine à la mise à jour.
  - L'onglet **SBOM et VEX** de la fiche fournisseur a son encadré « À quoi sert cette page ? ».
  - Les règles de licence (#1446) s'appliquent aux nomenclatures des fournisseurs : badges et
    constats par composant, dérogation rattachable à un composant, et prise en compte dans
    l'encadré de la mesure A.5.32.

- **Approbations de la SoA en attente sans ISO 27001** (issue #1693, suite). Quand ISO/IEC 27001
  n'est pas une norme active, **Mon espace GRC**, l'accueil des rubriques et le récapitulatif
  personnel par e-mail ne proposent plus d'approuver une version de la SoA en attente, ni pour soi
  ni pour un absent qu'on remplace : la page d'approbation est refusée dans ce cas. Un lien reçu
  plus tôt par e-mail mène à un message qui explique que la norme n'est pas active et où
  l'activer. Avec ISO/IEC 27001 active, rien ne change.

- **Mesures de sécurité sans ISO 27001 : plus de SoA ni d'approbation** (issue #1693). Quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple), la rubrique s'appelle
  **Mesures de sécurité** dans le menu GRC et dans la liste de démarrage, sa description et l'en-tête
  de la liste des mesures ne citent plus la Déclaration d'applicabilité ni la clause 6.1.3, et l'aide
  de la page ne demande plus de faire approuver la SoA. Avec plusieurs entités, le bandeau du
  périmètre parle des **mesures propres** ou **héritées** de l'entité au lieu de sa SoA. Le bouton **Approbation par la direction** et
  les rappels d'approbation de la SoA sont masqués, au lieu de mener à une page refusée. Avec
  ISO/IEC 27001 active, rien ne change. Règle commune : `IsmsWording`.

- **Registres sensibles : conseil sans le RSSI hors ISO 27001** (issue #1694). Dans la page du
  plugin, onglet Général, le bloc **Registres sensibles** conseille de donner le droit des registres
  sensibles au responsable du système de management et aux propriétaires de risques quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple). Avec ISO/IEC 27001 active,
  le conseil cite toujours le RSSI. Règle commune : `IsmsWording`.

### Fixed

- **GLPI 12 : plus d'avertissement de dépréciation du jeton CSRF** (issue #1668). Les pages du plugin
  qui préparaient un jeton par `Session::getNewCSRFToken()` (configuration, fin de vie des modèles,
  approbations de politiques et de la SoA, veille logicielle, périmètre, notation et risque
  résiduel) passent par une aide qui garde le jeton sous GLPI 11, où il est toujours vérifié, et ne
  l'appelle plus sous GLPI 12, qui protège les formulaires sans jeton.
- **Tests de reprise : colonne « Preuve » allégée** (issue #1668, suite de #1647). Chaque ligne
  n'affiche plus qu'un bouton **Joindre** ; le champ fichier s'ouvre au clic.
- **Traduction** : « Component » s'affiche désormais « Composant » en français (au lieu de
  « Composante »), dans les écrans SBOM, Dependency-Track, conformité du personnel et maturité.
- **Mise à jour depuis une ancienne version** : l'installation s'arrêtait sur « Unknown column
  'origin' in glpi_plugin_grcmanager_parkcves » quand la base précédait à la fois #1620 et la colonne
  `origin` des CVE du parc ; la colonne `origin` est maintenant ajoutée avant `platforms`.
- **Règles de licences SBOM** (issue #1668, suite de #1446) : le bouton **Retirer toutes les
  règles** demande désormais une confirmation, comme les autres suppressions du plugin.

- **Groupe d'accès à tous les audits sans ISO/IEC 27001** (issue #1671). Avec des normes actives
  sans ISO/IEC 27001 (par exemple ISO 9001 seule), le rôle RSSI n'est pas proposé dans les rôles du
  système de management, et le groupe qui lit les documents de tous les audits internes ne pouvait
  plus être choisi : le lien de l'encadré **Audits internes** menait à un réglage absent. Ce groupe
  se choisit maintenant directement dans l'encadré **Audits internes** (onglet **Contrôles, audits
  et preuves**), avec le droit de modifier la configuration du plugin. Même réglage
  (`ciso_groups_id`) : avec ISO/IEC 27001 active, rien ne change (choix dans le rôle RSSI, lien
  conservé) et le groupe déjà choisi est gardé.

- **GLPI 12 : plus d'avertissement de dépréciation du jeton CSRF dans les formulaires** (issue
  #1674, suite de #1668). Tous les gabarits du plugin obtiennent leur jeton par
  `Compat\Csrf::token()` au lieu de la fonction Twig `csrf_token()` de GLPI : le jeton reste envoyé
  et vérifié sous GLPI 11, et GLPI 12 n'appelle plus `Session::getNewCSRFToken()`, déprécié. Un test
  empêche de réintroduire `csrf_token()` dans les gabarits.

- **Installation sur les premières versions de GLPI 11.0** (issue #1700). Sur GLPI 11.0.0 à 11.0.8
  environ, l'installation s'arrêtait sur une erreur fatale : la tâche automatique des incidents de
  sécurité déclarait `cronInfo(string $name)`, alors que GLPI y déclare encore
  `CommonITILObject::cronInfo($name)` sans type. Les 39 déclarations `cronInfo()` du plugin
  reprennent la signature de GLPI (paramètre sans type, type documenté). Le contrôle de
  compatibilité de la CI charge désormais toutes les classes du plugin, et plus seulement celles
  des couches de compatibilité, y compris sur GLPI 11.0.0, la plus ancienne version prise en charge.

## [2.114.0] - 2026-12-20

### Added

- **Historique des exécutions de sauvegarde** (issue #1637, mesures A.8.13 et A.5.30). Chaque
  import de la couverture des sauvegardes (fichier CSV, dossier surveillé, lecture de Veeam) garde
  désormais, en plus de la dernière photographie, une ligne par exécution : date, début, durée et
  taille quand l'outil les donne, résultat, outil et travail. Rejouer le même export n'ajoute rien.
  Le lien « Historique des exécutions » de chaque actif ouvre la liste chronologique, avec le
  résultat en badge de couleur ; la vue Sécurité 360° y mène aussi. L'état de l'actif et
  l'indicateur de risque restent calculés sur la dernière photographie. Conservation réglable dans
  la configuration du plugin (onglet Parc, 365 jours par défaut), purge après chaque import et par
  l'action automatique `backupcoverageimport`. Mêmes droits que la page.
- **Surface d'intégration** : nouvelle lecture stable `BackupCoverage::assetBackupRuns()`
  (exécutions d'un actif, droits appliqués par la méthode), documentée dans `docs/INTEGRATION.md`
  et couverte par le test de contrat.

- **Catégorie de processus métier** (issue #1644, suite de #1637 et #1634). Nouvel intitulé
  « Catégorie de processus », commun aux entités, géré depuis Configuration > Plugins > GRC Manager,
  onglet Risques et incidents (ajout, modification, suppression, nombre de processus par
  catégorie). Champ facultatif sur le processus métier, colonne de la liste et de la
  recherche. Le plan de continuité (PDF) range les processus par catégorie, l'export CSV a une
  colonne de la catégorie, et la couverture des sauvegardes donne une synthèse par catégorie des
  processus qui utilisent les actifs. Même droit que les processus (continuité d'activité). Les
  processus existants restent sans catégorie.

- **Profils de sauvegarde attendus par type d'actif** (issue #1646, mesure A.8.13, suite de #1637).
  Dans la configuration du plugin, onglet **Parc**, cadre **Profils de sauvegarde attendus par type
  d'actif**, chaque profil écrit la politique de sauvegarde d'une famille d'actifs (serveurs, postes,
  matériels réseau ou tous), éventuellement d'un type d'ordinateur de GLPI et des seuls actifs
  critiques : fréquence attendue des sauvegardes et des tests de restauration (vérifiées par GLPI),
  rétention, nombre de copies, copie hors site, hors ligne ou immuable et chiffrement (déclarés,
  affichés comme tels). Chaque actif suit le profil le plus précis qui le vise. La page **Couverture
  des sauvegardes** montre les profils, le nombre d'actifs conformes, en écart et sans profil, la
  liste des actifs en écart (sauvegarde moins fréquente que le profil, test de restauration absent,
  trop ancien ou en échec) et, sous l'état de chaque actif, un badge « conforme » ou ses écarts. Les
  profils et les écarts figurent dans la preuve de la mesure A.8.13. Rien ne change pour l'état
  principal des actifs, le taux de couverture ni l'indicateur de risque « Actifs critiques sans
  sauvegarde récente (%) », toujours calculés sur le RPO, ni pour `BackupCoverage::assetBackupStatus()`.
  Mêmes droits que les réglages des sauvegardes : rubrique Sécurité du parc et lecture des
  ordinateurs, modification de la rubrique pour enregistrer les profils.

- **Preuve jointe à un test de reprise** (issue #1647, mesure A.5.30, suite de #1637). Dans l'onglet
  **Stratégie de reprise** d'un processus métier, une capture ou un journal de restauration se joint
  au test, à sa saisie ou ensuite (bouton **Joindre**). C'est un document de la GED de GLPI, rangé
  dans l'entité du processus et lisible seulement par qui voit le processus (droit **Continuité
  d'activité** et entité), même avec le droit Documents de GLPI. La preuve apparaît dans l'historique
  des tests de l'actif testé (onglet **Processus métier**), et la preuve des mesures A.8.13 et A.5.30
  compte les tests récents qui en ont une. Elle se retire seule, et disparaît avec le test. Aucun
  autre plugin n'écrit ici : un outil tiers peut produire le fichier, l'utilisateur le joint lui-même.

### Changed

- **Surface d'intégration** (`docs/INTEGRATION.md`, issue #1644) : nouvelle classe lisible
  `BusinessProcessCategory` (champs `id`, `name`, `comment`, droit de la continuité) et nouveau
  champ stable `plugin_grcmanager_businessprocesscategories_id` de `BusinessProcess` (`0` : sans
  catégorie). La page ne dit plus qu'aucune catégorie de processus n'existe.

## [2.113.0] - 2026-12-20

### Added

- **Surface d'intégration pour les plugins tiers** (issue #1634). Nouvelle page
  [docs/INTEGRATION.md](docs/INTEGRATION.md) (en anglais : docs/INTEGRATION.en.md) : ce qu'un autre
  plugin GLPI peut lire dans GRC Manager, en lecture seule et dans la session de l'utilisateur
  (classes `Risk`, `SupplierRisk`, `Control`, `ControlTest`, `BusinessProcess`,
  `ComplianceObligation`, `Objective`, leurs droits, leurs champs stables, dont le RTO, le RPO et la
  DMIA des processus, et les valeurs des niveaux de risque et des résultats de test). Toute
  modification de cette surface sera annoncée dans le CHANGELOG. Un test de contrat vérifie dans la
  CI que la page et le code restent d'accord.
- **Couverture des sauvegardes d'un actif en lecture** : nouvelle méthode
  `BackupCoverage::assetBackupStatus()`, qui renvoie l'état de sauvegarde d'un actif (dernière
  réussite, dernier résultat, RPO respecté ou non, dernier test de restauration) en appliquant les
  droits de la session, ou rien si l'utilisateur ne voit pas l'actif.

- **Virtualisation : plusieurs connexions Proxmox VE et vCenter** (issue #1635, suite de #840). Le
  cadre « Virtualisation : Proxmox VE et vCenter (lecture seule) » de l'onglet Connecteurs de la
  configuration accepte une connexion par serveur (serveurs Proxmox VE autonomes de sites différents,
  vCenter non liés), chacune avec un nom libre, son adresse, son identifiant de jeton ou son
  utilisateur vCenter, son secret chiffré par la clé de GLPI et jamais réaffiché (laissé vide, il est
  gardé), sa vérification du certificat, une entité de rangement facultative (sinon l'entité commune
  des lectures), son bouton « Tester la connexion » et le bilan de sa dernière lecture. Les hôtes et VM
  lus portent leur connexion : une VM de même nom ou de même identifiant sur deux serveurs ne remplace
  plus l'autre ; le rapprochement avec le parc, les instantanés anciens et la haute disponibilité
  couvrent toutes les connexions. La suppression d'une connexion, confirmée, efface ses lectures. Tout
  ajout, changement ou suppression est tracé dans le journal d'audit, sans le secret. Mise à jour : les
  réglages uniques existants deviennent la première connexion, avec leurs lectures, sans rien perdre.

## [2.112.0] - 2026-12-19

### Added

- **Couverture des sauvegardes : import planifié depuis un dossier surveillé** (issue #1452). Un
  dossier sous le dossier des fichiers de GLPI (onglet Connecteurs de la configuration ; droit de
  modifier la rubrique Sécurité du parc et la configuration de GLPI) reçoit les exports CSV d'un outil de sauvegarde ;
  l'action automatique `backupcoverageimport`, désactivée par défaut, les importe toutes les heures
  comme l'import manuel, puis range chaque fichier dans `imported` ou `rejected`. L'entité et l'outil
  des lignes importées sont fixés par l'administrateur, jamais par le fichier, et l'import ne dépend
  pas de l'entité de la session. La provenance est gardée et affichée sur la page et dans la preuve
  des mesures A.8.13 et A.5.30 : origine « dossier surveillé », nom du fichier et date. Bouton
  « Importer le dossier maintenant » sur la page (droit de modifier la rubrique Sécurité du parc). Rien n'est écrit dans
  le plugin par un autre outil : le plugin lit le dossier.
- **Colonne facultative `computers_id`** dans les exports de sauvegarde (issue #1452) : l'identifiant
  de l'ordinateur dans GLPI passe avant le nom et l'adresse IP. Il est vérifié à l'import et ignoré
  si l'ordinateur n'existe pas, est à la corbeille, est un gabarit ou n'est pas dans l'entité de
  l'import ou ses sous-entités. Un fichier qui n'a que cette colonne (sans nom ni adresse) est
  accepté.

- **Filtre « Norme » choisi par l'utilisateur** (issue #1505, lot 2). Les audits, non-conformités,
  objectifs, revues de direction, politiques, enjeux et parties intéressées et obligations légales
  ont un critère de recherche **Normes** (« est », « n'est pas », « contient »), affichable en
  colonne et repris par les exports CSV, PDF et ODS ; la valeur « Sans rattachement » retrouve les
  objets sans norme. Le tableau de bord a un filtre **Norme** : les cartes de ces objets ne
  comptent plus que les objets de la norme choisie et ceux sans rattachement, qui relèvent de toute
  norme. L'action massive **Rattacher à une norme** ajoute ou retire une norme sur plusieurs objets,
  avec les contrôles de l'onglet « Normes » (droit de modifier l'objet, norme active et accessible,
  dernière norme jamais retirée). Le filtre ne fait que restreindre : seules les normes actives
  auxquelles le profil a accès sont proposées.

- **Parties intéressées et obligations légales rattachables à plusieurs normes** (issue #1505,
  lot 1). Les enjeux et parties intéressées du contexte de l'organisation et les obligations
  légales, réglementaires et contractuelles ont, comme les audits ou les politiques, un onglet
  « Normes ». Une fiche rattachée n'est lue que par un profil qui a accès à l'une de ses normes, sur
  la fiche, dans la liste et chez les autres lecteurs : calendrier de conformité, Mon espace,
  cartes du tableau de bord, contrôle de cohérence, contacts officiels et communication de crise,
  couverture des journaux, exports et rappels par courriel. Une fiche sans rattachement reste
  visible de tout profil qui a au moins une norme : la mise à jour ne change aucun accès. Le droit
  de la rubrique de l'organisation reste exigé. La fiche d'une obligation affiche désormais ses
  onglets.

- **Revue de direction et rapports par norme** (issue #1505, lot 3). Une revue de direction
  rattachée à des normes ne reprend dans son dossier préparatoire (onglet, PDF archivé, diaporama),
  dans les actions des revues précédentes et dans la liste des objectifs examinés que les objets de
  ces normes et ceux sans rattachement ; sans ISO/IEC 27001 parmi elles, les sections propres au
  SMSI (indicateurs de risque, incidents de sécurité, risques, SoA, maturité et cohérence) sont
  absentes. Une revue sans rattachement garde le dossier habituel. Le stock d'écarts (écran, CSV,
  PDF, archive), la préparation à la certification (écran et PDF) et le rapport PDF du programme
  d'audit se font pour une norme choisie parmi les normes actives et accessibles ; une norme non
  accessible est refusée, et sans choix les rapports sont inchangés.

- **Éléments de sortie non conformes** (issue #1507, lot 5, ISO 9001 exigence 8.7). Nouvelle page de
  la rubrique **Qualité (ISO 9001)**, qui reçoit une page d'accueil maintenant qu'elle a deux écrans.
  Chaque produit ou service non conforme est enregistré avec sa date de détection, qui l'a détecté, la
  quantité ou le lot, une description et, au besoin, le logiciel, l'application, le matériel ou le
  contrat de GLPI concerné. Une personne habilitée (droit **Qualité, ISO 9001** et accès à la norme
  dans l'entité) est désignée et prévenue par la notification **Décision attendue sur un élément de
  sortie non conforme** ; elle enregistre la décision (reprise ou correction, dérogation ou acceptation
  par le client, rebut, retour ou rappel, autre), sa date et sa justification. Le statut (ouvert,
  décidé, clos) est choisi par l'utilisateur : un élément ne peut pas être clos sans décision
  complète, une dérogation doit être justifiée, une dérogation ou un rappel suppose le client informé.
  Le bouton **Créer la non-conformité** crée une non-conformité rattachée à ISO 9001 (exigence 8.7),
  une seule fois, ou une non-conformité existante peut être liée ; sa fiche montre alors l'onglet des
  éléments liés aux personnes qui ont la rubrique et l'accès à ISO 9001. Un étalonnage non conforme
  propose **Ouvrir un élément non conforme** pour vérifier les mesures déjà faites. La liste a des
  compteurs par statut, les filtres et l'export CSV ou PDF du moteur de recherche, et la carte
  **Éléments de sortie non conformes ouverts** du tableau de bord. Sans le droit de la rubrique,
  l'accès à ISO 9001 ou la norme active, rien n'apparaît.

- **Équipements de surveillance et de mesure** (issue #1507, lot 4, ISO 9001 exigence 7.1.5). Nouvelle
  rubrique **Qualité (ISO 9001)** du menu GRC, avec son propre droit **Qualité, ISO 9001** dans
  l'onglet **GRC Manager** des profils (donné au seul Super-Admin à l'installation et à la mise à
  jour). Un onglet **Étalonnage** sur les périphériques, matériels réseau, ordinateurs et équipements
  passifs suit le plan d'étalonnage du matériel (périodicité, délai d'alerte, responsable, échéance) et
  l'historique des étalonnages et vérifications (date, échéance, résultat conforme, ajusté ou non
  conforme, organisme ou personne, référence et document du certificat). La page **Équipements de
  mesure** liste ceux des entités de la session par statut (non conforme, en retard, bientôt dû, à
  jour). Un
  résultat non conforme propose une non-conformité rattachée à ISO 9001. La tâche automatique
  **calibrationdue** et la notification **Équipement de mesure à étalonner** préviennent avant
  l'échéance et en cas de retard, seulement les personnes qui ont la rubrique et l'accès à ISO 9001
  dans l'entité de l'équipement. Il faut à la fois le droit de la rubrique, l'accès à ISO 9001 et la
  norme active : sinon rien n'apparaît (menu, onglet, alerte). Le nouveau menu apparaît à la
  connexion suivante.

- **Normes actives : cartes du tableau de bord par norme** (issue #1563, suite de #1531). ISO 9001,
  ISO 14001, ISO 45001, TAPA et le RGPD ont chacun trois cartes : non-conformités ouvertes, audits
  internes par statut et objectifs par statut, qui ne comptent que les objets rattachés à la norme
  (onglet « Normes »). Seules les cartes des normes actives sont proposées et placées sur la vue
  d'ensemble, une rangée par norme ; les cartes de la Déclaration d'applicabilité ne sont placées
  que si ISO 27001 est active. Les cartes communes (risques, non-conformités, actions, audits)
  restent quelles que soient les normes. Activer une norme ajoute ses cartes à une place libre ; la
  désactiver ne retire rien d'un tableau de bord déjà personnalisé (ses cartes sont seulement
  masquées).

- **Vulnérabilités du parc : exclure une CVE (faux positif) avec une justification** (issue #1621,
  mesure A.8.8). Sur la page des vulnérabilités du parc, « Exclure (faux positif) » sous une CVE
  ouvre un court formulaire : motif à choisir (version non touchée, autre système d'exploitation,
  correctif rétroporté, composant absent, CVE d'un autre produit ou rejetée, risque accepté),
  justification écrite obligatoire et date de réexamen facultative. L'exclusion vaut pour ce
  logiciel du catalogue, cette CVE et une entité : l'entité active de la personne (au choix parmi
  ses entités actives dans le formulaire libre), avec ses sous-entités si elle le coche et que son
  profil le permet ; elle ne retire la CVE que des machines de ce périmètre. Le filtre « Exclues »
  ne montre que les exclusions des entités visibles, et seule une personne qui a accès à l'entité
  d'une exclusion peut l'annuler. La CVE ne compte plus dans les indicateurs, les rapports, le
  classement des machines, l'onglet « Vulnérabilités » des actifs ni les tickets automatiques ; la
  synchronisation NVD garde l'exclusion. Le filtre « Exclues » montre l'historique (entité,
  motif, justification, auteur, date, réexamen, état), permet d'exclure une CVE qui n'est pas dans les
  premières lignes et d'annuler une exclusion : la CVE compte de nouveau, la ligne reste dans
  l'historique. À la date de réexamen, l'exclusion cesse d'agir et la CVE revient. Création et
  annulation demandent le droit de modifier les vulnérabilités du parc et sont inscrites au
  journal d'audit. Une vraie vulnérabilité acceptée pour un temps reste du ressort des dérogations.

### Changed

- **Libellés neutres pour une installation sans SMSI** (issue #1505, lot 3) : objectifs et mesures
  d'objectifs, objectifs examinés en revue de direction, dossier préparatoire et diaporama de la
  revue, contexte de l'organisation (« Retenu par le système de management »), aide des audits et
  des objectifs, étapes de la préparation sans ISO/IEC 27001 et rapport du stock d'écarts ne parlent
  plus du SMSI ; l'encadré « À quoi sert cette page ? » ne renvoie aux articles d'ISO/IEC 27001
  qu'avec l'accès au SMSI. Les mesures de l'Annexe A ne sont proposées sur la fiche d'un audit qu'avec l'accès
  au SMSI, et l'archivage du stock d'écarts (joint aux exigences 10.1 et 10.2 du SMSI) qu'avec leur
  lecture.

- **Équipements de mesure** (issue #1507) : retirer le suivi d'un équipement demande confirmation, et
  un matériel supprimé définitivement emporte son plan d'étalonnage et son historique.

- **Normes actives : Annexe A sans ISO 27001** (issue #1564, suite de #1531). Quand ISO 27001
  n'est pas une norme active, le référentiel ISO/IEC 27001 Annexe A n'est plus proposé à
  l'activation dans l'onglet Référentiels de la configuration : sa case est grisée, marquée
  « Norme inactive », avec un lien vers le réglage « Normes actives ». Son état enregistré est
  gardé, même si le formulaire est modifié à la main : les mesures déjà créées et leurs données
  sont conservées. NIS2, DORA et les référentiels personnalisés restent disponibles.

- **Normes actives : RSSI et DPO selon les normes** (issue #1565, suite de #1531). Le bloc « Rôles
  du SMSI » et les fonctions proposées par défaut (page des compétences) ne proposent le RSSI
  qu'avec ISO 27001 et le DPO qu'avec le RGPD. Avec ISO 9001, ISO 14001, ISO 45001 ou TAPA, un
  rôle et une fonction « Responsable du système de management » sont proposés (groupe GLPI et
  adresse générique, compétences exigées). Un rôle qui n'est plus proposé garde son groupe et son
  adresse ; les fonctions déjà créées ne sont pas touchées.

- **Normes actives : préparation à la certification par norme** (issue #1566, suite de #1531).
  Sans ISO 27001, la page ne demande plus la Déclaration d'applicabilité ni les exercices de
  continuité, et les chapitres ne sont plus présentés comme ceux d'ISO 27001 : restent les étapes
  de la structure harmonisée (périmètre, contexte, politique, rôles, risques, objectifs,
  compétences, sensibilisation, audit interne, revue de direction, non-conformités). Quand
  plusieurs normes certifiables sont actives (ISO 27001, 9001, 14001, 45001, TAPA), un indicateur
  par norme s'affiche sous le score, calculé sur ses seules étapes.

- **CI : contrôles de sécurité communs v1.15.2** (parime/glpi-plugin-security#71). La règle Semgrep
  sur la liste d'adresses autorisées de GLPI ne signale plus `Toolbox::callCurl()` appelé avec
  `check_url_safeness` à `true`, déjà contrôlé par GLPI lui-même.

### Fixed

- **Veeam : révision 1.3-rev3 de l'API** (issue #1087). La révision de Veeam 13.2 (13.2.0.193,
  d'après la documentation officielle de l'API REST) peut être choisie dans la configuration du
  connecteur, et l'aide l'indique. Une révision déjà enregistrée ne change pas.

- **Indicateur « tests d'efficacité en retard » sur une sous-entité sans SoA propre** (issue #1607,
  suite de #1604). Une sous-entité qui ne tient pas sa propre déclaration d'applicabilité suit celle
  de sa mère la plus proche, comme l'évaluation héritée : l'indicateur posé sur elle compte
  désormais les tests en retard des mesures de cette SoA héritée, au lieu de relever un 0 rassurant.
  Seules les mesures récursives de la SoA héritée, donc visibles depuis la sous-entité, sont
  comptées. Si aucune mesure applicable n'est visible, l'indicateur ne relève rien (pas de donnée)
  plutôt que 0.

- **Vulnérabilités du parc : les CVE rejetées par NVD n'apparaissent plus** (issue #1619). Une CVE
  au statut « Rejected » dans NVD (par exemple un identifiant retiré, « DO NOT USE THIS CANDIDATE
  NUMBER ») n'est pas une vulnérabilité. La recherche par version installée demande désormais à NVD
  de les écarter (paramètre `noRejected` de l'API CVE 2.0), et une entrée rejetée reçue malgré tout
  n'est pas enregistrée. Celles déjà en base sont purgées à la mise à jour et à chaque passage de la
  tâche planifiée : cache, CVE du parc, CVE écartées, signaux KEV et EPSS, correctifs de
  distribution. Aucun ticket GLPI n'est supprimé : le ticket ouvert pour la CVE ou son logiciel
  reçoit au passage suivant le suivi habituel « plus détectée », et le technicien le clôt. Une CVE
  rejetée citée par un incident de sécurité y reste rattachée, sans données NVD.

- **Vulnérabilités du parc : le système d'exploitation visé par une CVE est pris en compte**
  (issue #1620). NVD décrit parfois un même logiciel avec des plages de versions différentes selon
  le système (champ `target_sw` des critères CPE) : par exemple une CVE de FortiClient qui touche la
  version installée sous Linux seulement. Un poste Windows recevait aussi ces CVE. Le système de
  chaque machine, lu dans l'inventaire GLPI, est désormais comparé aux systèmes visés par les
  critères qui couvrent la version installée : la CVE n'est plus rattachée à un poste dont le
  système n'est pas visé (onglet « Vulnérabilités » de l'actif, nombre de machines, classement des
  machines, machines liées aux tickets automatiques). Si aucune machine de la version n'est sur un
  système visé, la CVE passe dans le bloc des vulnérabilités écartées, avec la raison (« Ne
  concerne que Linux, pas le système de ces machines »). Par prudence, une machine dont le système
  est inconnu ou non classable garde la CVE, comme une CVE dont les critères ne précisent pas de
  système. Les données existantes restent valables et sont recalculées au passage suivant de la
  tâche planifiée.

- **Incidents de sécurité : un profil coché mais refusé sait pourquoi** (issue #1625). Quand le
  groupe sécurité est réglé dans le plugin (« Groupe sécurité (facultatif) »), un utilisateur hors de
  ce groupe ne voit pas le module, quels que soient les droits de son profil. La liste s'ouvrait vide
  et le menu disparaissait sans explication, ce qui faisait chercher une case manquante dans le
  profil : la liste et la fiche d'un incident le refusent désormais avec un message qui nomme le
  groupe (et, pour qui peut modifier la configuration du plugin, un lien vers le réglage). L'onglet
  GRC Manager des profils signale ce groupe et explique la ligne « Incidents de sécurité » : « Voir
  (auteur) » ouvre les incidents dont la personne est demandeur, observateur, assignée ou membre de
  l'équipe d'intervention, « Voir tout » tous ceux de ses entités ; comme pour les changements de
  GLPI, cette ligne n'a pas de case « Lire ». Aucun droit n'est modifié.

## [2.111.0] - 2026-12-15

### Added

- **Droits par rubrique : accès et comptes** (issue #1481, suite de #1478). Un nouveau droit
  « Accès et comptes » ouvre les revues des accès, les revues périodiques, l'hygiène des comptes,
  la couverture de l'authentification multifacteur, les accès aux partages de fichiers et le coffre
  des comptes à privilèges, avec les cartes des revues du tableau de bord. Les comptes demandent
  toujours la lecture des utilisateurs, et les partages de fichiers le droit des registres
  sensibles ; l'audit de l'Active Directory reste un registre sensible. Les responsables d'une
  revue n'ont toujours besoin d'aucun droit pour y répondre. À la mise à jour, chaque profil reçoit
  pour ce droit la valeur de son droit commun « Gouvernance de la sécurité (SMSI) » : personne ne
  gagne ni ne perd un accès. Les personnes déjà connectées doivent se reconnecter.

- **Droits par rubrique : audits** (issue #1481, suite de #1478). Un nouveau droit « Audits » ouvre
  les audits, le programme d'audit, l'équipe d'audit, les demandes de preuves des auditeurs, les
  réponses et l'échantillonnage de certification, avec la carte « Audits par statut » du tableau de
  bord ; les constats de certification demandent en plus la lecture des non-conformités. Un profil
  qui n'a que ce droit ne voit que les audits. Les preuves des mesures (validités des preuves,
  dossiers de preuves, règles de couverture) suivent l'élément qui les porte et restent sous le
  droit commun. À la mise à jour, chaque profil reçoit pour ce droit la valeur de son droit commun
  « Gouvernance de la sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà
  connectées doivent se reconnecter.

- **Droits par rubrique : rubrique « Sécurité des fournisseurs »** (issue #1481, suite de #1478).
  Un nouveau droit « Sécurité des fournisseurs » ouvre les risques fournisseurs, les évaluations,
  les questionnaires et leurs modèles, la posture et les signalements des fournisseurs, avec
  l'onglet sécurité de la fiche fournisseur, les cartes des fournisseurs du tableau de bord et les
  outils fournisseurs du serveur MCP. Un profil qui n'a que ce droit (avec la lecture des
  fournisseurs de GLPI) ne voit que cette rubrique du plugin. À la mise à jour, chaque profil reçoit
  pour ce droit la valeur qu'il avait pour les registres sensibles, que ces écrans exigeaient :
  personne ne gagne ni ne perd un accès. Le droit « Registres sensibles » garde les vulnérabilités
  du parc, les flux réseau et l'audit de l'Active Directory. Changer la taille de la matrice des
  risques demande les droits des risques et des fournisseurs. Les personnes déjà connectées doivent
  se reconnecter.

- **Droits par rubrique : mesures de sécurité (SoA)** (issue #1481, suite de #1478). Un nouveau
  droit « Mesures de sécurité » ouvre les mesures de l'Annexe A, le cadrage et les versions de la
  déclaration d'applicabilité, les tests et les blocages des mesures, les dérogations, les preuves
  des mesures (dossiers de preuves, règles de couverture, sources de preuves), l'export OSCAL et le
  registre d'informations DORA, avec les cartes de la SoA, des preuves à renouveler et des tests en
  retard du tableau de bord. Un profil qui n'a que ce droit ne voit que cette rubrique (et la page
  des référentiels, qui suit encore le droit des mesures jusqu'au lot « Réglementations »). À la
  mise à jour, chaque profil reçoit pour ce droit la valeur de son droit commun « Gouvernance de
  la sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà connectées
  doivent se reconnecter.

- **Droits par rubrique : non-conformités et amélioration** (issue #1481, suite de #1478). Un
  nouveau droit « Non-conformités et amélioration » ouvre les non-conformités et leurs actions
  correctives, le stock d'écarts, les objectifs de sécurité et leurs mesures, les revues de
  direction et leurs actions, avec les cartes « Non-conformités ouvertes », « Actions correctives en
  retard », « Objectifs par statut » et « Revues de direction par statut » du tableau de bord. Un
  profil qui n'a que ce droit ne voit que cette rubrique. Créer une non-conformité depuis un test de
  mesure, un audit, une liste de contrôle ou un exercice demande désormais ce droit. À la mise à
  jour, chaque profil reçoit pour ce droit la valeur de son droit commun « Gouvernance de la
  sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà connectées doivent
  se reconnecter.

- **Droits par rubrique : organisation du SMSI** (issue #1481, suite de #1478). Un nouveau droit
  « Organisation du SMSI » ouvre le contexte et les parties intéressées, les exigences des clauses
  4 à 10, la matrice des responsabilités et ses versions, le journal des délégations, les contacts
  officiels et leurs notifications, les obligations et le centre de confiance. Les contacts
  officiels montrés dans la continuité, la crise et les exercices suivent ce droit. Les signalements
  des lanceurs d'alerte gardent leur droit dédié, et les réglages restent sous le droit commun. À la
  mise à jour, chaque profil reçoit pour ce droit la valeur de son droit commun « Gouvernance de la
  sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà connectées doivent
  se reconnecter.

- **Droits par rubrique : sécurité du parc** (issue #1481, suite de #1478). Un nouveau droit
  « Sécurité du parc » ouvre la page de la rubrique et la vue sécurité de chaque équipement, les
  produits et leurs références, les rapports de scanners (et la lecture de Tenable Security
  Center), la fin de vie du matériel, les correctifs, le durcissement, le cloud, les postes, la
  journalisation, la supervision, la virtualisation, la gestion des serveurs, les sauvegardes, la
  messagerie, la surface d'attaque, la sécurité physique, le développement sécurisé (fiches des
  applications, nomenclatures logicielles, Dependency-Track) et la sécurité du code. La décision de
  mise en production passe sur ce droit. Les écrans demandent toujours les droits de GLPI qu'ils
  exigeaient (ordinateurs, applications, changements) ; les vulnérabilités du parc, les flux
  réseau et la conformité des licences restent des registres sensibles, et les réglages restent
  sous le droit commun. À la mise à jour, chaque profil reçoit pour ce droit la valeur de son droit
  commun « Gouvernance de la sécurité (SMSI) », décision de mise en production comprise : personne
  ne gagne ni ne perd un accès. Les personnes déjà connectées doivent se reconnecter.

- **Droits par rubrique : pilotage et tableau de bord** (issue #1481, suite de #1478). Un nouveau
  droit « Pilotage » ouvre la maturité et ses campagnes, le calendrier de conformité, les contrôles
  de cohérence et la préparation à la certification et à NIS2, avec leurs cartes du tableau de
  bord ; les cartes des obligations suivent le droit « Organisation du SMSI ». La page du tableau de
  bord s'ouvre désormais à tout profil qui a au moins une rubrique du plugin, avec les seules cartes
  de ses rubriques ; quand aucune carte ne lui est permise, un message l'explique au lieu d'une
  grille vide. À la mise à jour, chaque profil reçoit pour le droit « Pilotage » la valeur de son
  droit commun « Gouvernance de la sécurité (SMSI) » : personne ne perd d'accès. Les personnes déjà
  connectées doivent se reconnecter.

- **Droits par rubrique : politiques et procédures** (issue #1481, suite de #1478). Un nouveau
  droit « Politiques et procédures » ouvre les politiques, leurs modèles, leurs versions et leurs
  approbations, les campagnes de prise de connaissance, les procédures d'exploitation, la
  couverture des mesures par les politiques et les applications approuvées, avec les cartes
  « Politiques à revoir » et « Politiques par statut » du tableau de bord. Un profil qui n'a que ce
  droit ne voit que cette rubrique. Les approbateurs et les personnes invitées à prendre
  connaissance d'une politique n'ont toujours besoin d'aucun droit. À la mise à jour, chaque profil
  reçoit pour ce droit la valeur de son droit commun « Gouvernance de la sécurité (SMSI) » :
  personne ne gagne ni ne perd un accès. Les personnes déjà connectées doivent se reconnecter.

- **Droits par rubrique : réglementations** (issue #1481, suite de #1478). Un nouveau droit
  « Réglementations » ouvre la page des référentiels, l'évaluation des autres référentiels, les
  registres ReCyF, ACN et DL 125/2025 et les référentiels personnalisés (et leur import), le registre des systèmes d'IA et les
  homologations. La page
  des référentiels ne suit plus le droit des mesures de sécurité. Un profil qui n'a que ce droit
  ne voit que cette rubrique, sans l'état de la SoA. À la mise à jour, chaque profil reçoit pour ce
  droit la valeur de son droit commun « Gouvernance de la sécurité (SMSI) » : personne ne gagne ni
  ne perd un accès. Les personnes déjà connectées doivent se reconnecter.

- **Droits par rubrique : rubrique « Risques »** (issue #1481, suite de #1478). Un nouveau droit
  « Risques » ouvre les rubriques « Risques » et « Analyses de risques » : registre des risques,
  risques signalés, appétence, indicateurs de risque, liens de cause à effet, études EBIOS RM,
  analyses d'impact et événements de perte, avec lecture, création, modification, corbeille et
  suppression. Il se règle dans Administration > Profils > (profil) > onglet **GRC Manager**. Un
  profil qui n'a que ce droit ne voit que ces rubriques ; le droit « Registres sensibles » garde les
  risques fournisseurs, les vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
  À la mise à jour, chaque profil reçoit pour ce droit la valeur qu'il avait pour les registres
  sensibles, que le registre des risques exigeait : personne ne gagne ni ne perd un accès. Les
  profils prêts à l'emploi de la gestion des risques reçoivent ce droit à la place des registres
  sensibles. Les personnes déjà connectées doivent se reconnecter.

- **Vulnérabilités du parc : postes d'un logiciel, avec architecture et adresse IP** (issue #1493,
  suite de #1492). Le nombre de postes d'une vulnérabilité ou d'une version installée ouvre la
  liste des postes qui ont le logiciel : version, architecture (`glpi_softwareversions.arch`, lue à
  part), adresse IP de contact de l'agent d'inventaire (`glpi_agents.remote_addr`, seulement avec
  le droit de lecture des ordinateurs) et date du dernier inventaire avec l'heure. Exports CSV et
  PDF avec les mêmes colonnes et les mêmes droits ; seuls les postes des entités actives
  apparaissent, et les exports sont journalisés.

- **Vulnérabilités du parc : rapport PDF pour la direction** (issue #1493, suite de #1492, mesure
  A.8.8). Le bouton « Rapport PDF pour la direction » de la page produit un PDF avec le
  pourcentage d'installations à jour (vert, orange ou rouge selon les seuils de 90 % et 70 %), une
  phrase sur l'état du parc, les tuiles et l'historique des six derniers mois (détectées,
  corrigées, encore ouvertes), « Que faire d'abord ? » (dix logiciels, avec la raison et l'échéance
  CISA), les 10 vulnérabilités les plus graves (les exploitées d'abord) et les logiciels qui
  demandent une action. Mêmes droits, entités et filtres que la page ; l'export est journalisé.

- **Import d'un registre des traitements rempli dans le modèle de la CNIL** (issue #1494, deuxième
  partie, RGPD article 30). Nouveau bouton **Importer un registre au format CNIL** sur la liste du
  registre : le modèle de registre simplifié de la CNIL rempli (`registre-traitement-simplifie.ods`,
  fichier du 18/02/2020) ou un export au format CNIL de GRC est lu, puis présenté en aperçu ligne
  par ligne (nouveau, à compléter, identique, non autorisé, avec les valeurs avant et après) ;
  seules les lignes cochées sont appliquées, sans jamais vider un champ. Coordonnées du
  responsable, du représentant et du DPO reprises pour l'entité choisie.
- Sécurité de l'import : droit de modifier le registre exigé, entité vérifiée, fichier OpenDocument
  seulement et borné (5 Mo, taux de compression, nombre d'onglets, de lignes et de colonnes), XML
  lu sans DOCTYPE ni entités et sans accès réseau, fichier jamais conservé ; chaque application
  est inscrite au journal d'audit.

- **Registre des traitements au format du modèle de la CNIL** (issue #1494, première partie,
  RGPD article 30). Nouvel export **Export au format CNIL (ODS)** sur la liste du registre : même
  présentation que le modèle de registre simplifié de la CNIL (`registre-traitement-simplifie.ods`,
  fichier du 18/02/2020, https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement),
  avec l'onglet « Liste des traitements » et une fiche de registre par traitement. Classeur
  OpenDocument généré sans bibliothèque tierce, cellules en texte seulement et neutralisées contre
  les formules ; export horodaté et inscrit au journal d'audit, limité aux entités et aux droits de
  la personne.
- **Responsable de traitement, représentant et DPO par entité** : nouveau cadre de l'onglet
  Personnes et politiques de la configuration, suivant le droit du registre des traitements
  (lecture pour voir, modification pour enregistrer, entités de la session seulement), journalisé ;
  une entité sans coordonnées reprend celles de l'entité parente. Ces coordonnées figurent en tête
  de l'export PDF et de l'export au format CNIL.
- **Sous-finalités** et **documentation des garanties de transfert** sur la fiche d'un traitement
  (champs du modèle de la CNIL), dans la recherche et les exports PDF et CSV.

- **Reprise du registre des traitements tenu dans dporegister ou gdprropa** (issue #1494, dernière
  partie). Sur la page d'import du registre, nouveau cadre **Reprendre le registre d'un autre
  plugin** : les traitements de l'entité choisie sont lus dans les tables de DPO Register ou de GDPR
  Records of Processing Activities (schéma de leur code officiel, gdprropa 1.0.3), en lecture seule,
  puis présentés dans le même aperçu ligne par ligne que l'import CNIL. Repris : finalités, bases
  légales, catégories de données et données sensibles, durées de conservation, destinataires,
  transferts hors UE, personnes concernées, mesures de sécurité, responsables conjoints, logiciels et
  fournisseurs reliés, DPO et représentant de l'entité. Droit de modifier le registre et droit de
  lecture du plugin source exigés, entité vérifiée, application journalisée.

- **Référentiels personnalisés : niveau « Conforme + »** (issue #1500). L'auto-évaluation d'une exigence propose un quatrième niveau, « Conforme + », pour les référentiels de maturité qui distinguent les mesures qui dépassent l'exigence. Il a son badge sur la fiche du référentiel et compte comme conforme dans le taux d'auto-évaluation et dans l'évaluation par référentiel (Réglementations). Les statuts existants ne changent pas.

- **Référentiels personnalisés : auto-évaluation par entité** (issue #1500). Le référentiel et ses exigences restent communs (un seul import, un seul réimport à chaque nouvelle édition), mais chaque entité peut tenir sa propre auto-évaluation, sur le modèle de la SoA par entité. Sur la fiche du référentiel, un encadré indique l'évaluation suivie par l'entité active ; le bouton « Créer l'évaluation de cette entité » la crée à partir de celle de l'entité parente (exigences non applicables et leur justification reprises, le reste à évaluer sur place). Une sous-entité suit sa parente tant qu'elle n'a pas la sienne. Une évaluation n'est modifiable que par un profil qui a accès à son entité. Le taux de la fiche, la liste des référentiels et l'évaluation par référentiel suivent l'entité active, et Tableau de bord > Périmètres affiche le taux d'auto-évaluation de chaque référentiel personnalisé activé, par entité. Aucune migration de données : l'évaluation existante devient celle de l'entité racine, et rien ne change pour une instance à une seule entité.

- **Onglet « Normes » des objets communs** (issue #1529, dernière partie). Sur un audit, une
  non-conformité, un objectif, une revue de direction ou une politique, l'onglet « Normes » permet
  de rattacher l'objet aux normes que gère la personne. Seules les normes auxquelles son profil a
  accès peuvent être cochées ; les autres normes de l'objet restent affichées et inchangées.
  Retirer la dernière norme d'un objet rattaché est refusé : sans norme, il deviendrait visible de
  tout profil. Matrice d'accès avec un profil qualité seul, un profil SMSI seul et un DPO seul.

- **Droits par norme** (issue #1529, première partie). L'onglet GRC Manager des profils propose
  une case « Accès » par norme active (ISO 27001, ISO 9001, ISO 14001, ISO 45001, TAPA ; le RGPD
  garde son droit). Elle limite le profil aux écrans et aux données des normes auxquelles il a
  accès ; ce qu'il peut y faire suit toujours les droits des rubriques. La Déclaration
  d'applicabilité (cadrage, approbations, cartes du tableau de bord) demande désormais l'accès au
  SMSI en plus du droit des mesures ; sans lui, ses pages répondent par un message qui nomme la
  norme. Un approbateur désigné garde l'accès à ses versions à approuver. À la mise à jour, chaque
  profil qui avait déjà un accès au module reçoit l'accès au SMSI, et aucune autre norme (le
  Super-Admin les reçoit toutes) : personne ne gagne ni ne perd un accès.

- **Objets communs filtrés par norme** (issue #1529, deuxième partie). Les audits,
  non-conformités, objectifs, revues de direction et politiques peuvent être rattachés à une ou
  plusieurs normes. Un objet rattaché n'est lu, modifié ou supprimé que par un profil qui a accès à
  une de ses normes, en plus du droit de sa rubrique ; un objet sans rattachement reste visible de
  tout profil qui a accès à au moins une norme (une installation ISO 9001 seule voit ainsi tous ses
  objets). Le filtre s'applique aux fiches, aux listes et recherches, et aux cartes du tableau de
  bord (audits par statut, non-conformités ouvertes, actions en retard). Un profil sans accès à
  aucune norme ne voit plus ces écrans. Aucun objet existant n'est rattaché : rien ne change à la
  mise à jour.

- **Normes actives** (issue #1531, première partie). L'onglet **Général** de la configuration du
  plugin propose une case par système de management : ISO/IEC 27001 (SMSI), ISO 9001 (qualité),
  ISO 14001 (environnement), ISO 45001 (santé et sécurité au travail), TAPA (sûreté de la chaîne
  logistique) et RGPD (protection des données personnelles). Le réglage vaut pour toute
  l'installation ; au moins une norme reste active, et l'enregistrement est refusé sinon. Aucune
  donnée n'est supprimée quand une norme est désactivée. À la mise à jour, rien ne change : le SMSI
  reste actif, et le RGPD aussi si son registre (traitements, demandes, violations, analyses
  d'impact) contient déjà une fiche. Les effets d'une norme inactive sur les menus, pages et
  tableaux de bord arrivent dans les parties suivantes.

- **Norme RGPD désactivable** (issue #1531, deuxième partie). Quand le RGPD n'est pas coché dans
  les normes actives (onglet **Général** de la configuration du plugin), la rubrique « Vie privée
  (RGPD) » et ses écrans (registre des traitements, demandes des personnes concernées, violations de
  données, analyses d'impact, transferts hors EEE, sous-traitants ultérieurs) ne sont plus proposés :
  menu, onglets des autres fiches, recherches, « Mon espace » et liens des autres modules. Leurs
  pages répondent par un message clair qui nomme la norme et indique où l'activer (avec un lien vers
  le réglage pour qui peut le modifier). Le droit « Protection des données personnelles » n'est plus
  affiché dans l'onglet GRC Manager des profils, sans être modifié. Aucune donnée n'est supprimée :
  réactiver le RGPD retrouve tout. Le menu est recalculé aussitôt pour l'administrateur qui change
  le réglage, à la prochaine connexion pour les autres.

- **GRC sans le SMSI** (issue #1531, troisième partie). Quand ISO/IEC 27001 n'est pas une norme
  active (ISO 9001 seule, par exemple) : le cadrage et les approbations de la Déclaration
  d'applicabilité ne sont plus proposés et leurs pages répondent par un message clair ; la liste de
  démarrage de l'administrateur ne demande plus de cadrer la SoA ; les libellés propres au SMSI
  deviennent neutres (droit commun « Administration du plugin GRC (réglages) » dans l'onglet des
  profils et les profils prêts à l'emploi, vue « Vue d'ensemble » du tableau de bord, rubrique
  « Organisation du système de management »). Le menu « GRC & Conformité » garde son nom, déjà
  neutre. Les modules communs (risques, mesures, audits, non-conformités, documents) restent
  proposés. Rien ne change tant qu'ISO 27001 est active.

- **Domaines UPN autorisés pour le suivi MFA d'Entra ID** (issue #1544). Le réglage du connecteur
  Microsoft Entra ID (configuration du plugin, onglet Connecteurs) accepte une liste de domaines UPN.
  Seuls les comptes dont l'UPN se termine exactement par l'un d'eux sont lus et comptés dans les
  indicateurs MFA : un locataire partagé entre plusieurs sociétés ne mélange plus les périmètres.
  La casse est ignorée ; un sous-domaine doit être listé à part. Les comptes déjà importés d'autres
  domaines ne comptent plus dans les indicateurs, et la lecture indique combien de comptes ont été
  écartés. Liste vide : tout le locataire, comme avant.

- **Filtre par norme sur tous les lecteurs des objets communs** (issue #1592, suite de #1529).
  Les audits, non-conformités, objectifs, revues de direction et politiques rattachés à une norme
  n'apparaissent plus, pour un profil qui n'y a pas accès, dans les autres cartes du tableau de bord
  (revues de direction, politiques, objectifs), dans **Mon espace** et son récapitulatif par
  courriel, dans le rapport PDF du programme d'audit, la matrice du programme d'audit, le dossier de
  revue de direction (PDF et PowerPoint) et les outils de l'assistant (MCP). Les rappels par
  courriel (action corrective en retard, revue de politique due, preuve d'audit déposée) ne partent
  qu'aux personnes dont un profil donne accès à l'une des normes de l'objet. Un objet sans
  rattachement reste traité comme avant ; les demandes adressées à une personne désignée (lecture
  d'une politique, approbation, preuve à fournir) ne changent pas.

- **Filtre par norme dans les calculs agrégés** (issue #1598, suite de #1592). Le score de
  maturité, la préparation NIS2 (et les étapes de la préparation ISO 27001 qu'elle reprend), le
  contrôle de cohérence et le stock des écarts ne comptent plus, pour un profil qui n'y a pas accès,
  les audits, non-conformités, objectifs, revues de direction et politiques rattachés à une autre
  norme. Un objet sans rattachement reste compté pour tout profil qui a au moins une norme. Les
  tâches automatiques, hors session, comptent tout comme avant.

- **Droit « Modèles de messages de crise »** (issue #1600). La bibliothèque des modèles de messages
  de crise et leurs listes de diffusion ont leur propre ligne dans l'onglet GRC Manager des profils.
  À la mise à jour, chaque profil la reçoit avec les cases de son droit commun : personne ne gagne
  ni ne perd d'accès.

### Changed

- **Nouvelles CVE lues tout de suite** (issue #1492). Les enregistrements CVE découverts par la
  recherche du jour sont lus dans la même passe, les plus récents d'abord ; les relectures
  d'enregistrements déjà connus restent plafonnées.

- **Qualité du code : couverture mesurée sur les tests d'intégration** (issue #1501). SonarQube Cloud
  reçoit désormais la couverture de la suite d'intégration exécutée sur un vrai GLPI 11, en plus de
  celle des tests unitaires, et analyse aussi `inc/`, `front/`, `setup.php` et `hook.php`. Aucun
  changement de comportement du plugin.

- **Qualité du code : tests complémentaires des écrans et des messages** (issue #1513) : nouveaux tests d'intégration pour la sécurité physique (onglets, sites limités aux entités de la session, relance des réévaluations), les plans de continuité (réglages bornés et tracés, préremplissage, onglet du processus), les non-conformités (onglet de l'audit limité aux entités, préremplissage depuis un audit ou un contrôle physique, actions en retard), les messages d'erreur des connecteurs MFA et journaux, les réglages de la couverture des journaux, les imports de référentiels personnalisés, les demandes de preuves d'audit (onglet refusé hors entité, page de la personne désignée, relance) et le connecteur Dependency-Track (droits, tâche automatique, clé jamais exposée). Aucun changement de comportement du plugin.

- **Qualité du code : tests des connecteurs et des appels sortants** (issue #1513). Nouveaux tests
  d'intégration des blocs de réglages des connecteurs (enregistrement refusé sans le droit de
  modification, adresses et identifiants invalides refusés, secrets chiffrés en base et jamais
  réaffichés), du point de passage unique des appels HTTP sortants (adresses déguisées refusées,
  épinglage sur l'adresse contrôlée, corps envoyé, erreurs de transport), et des ponts en lecture
  seule vers les plugins Wazuh et assetsign (cloisonnement par entité). Aucun changement de
  comportement du plugin.

- **Qualité : tests des imports, des exports et des calculs de risques** (issue #1513). Nouveaux
  tests d'intégration sur l'import des référentiels personnalisés et des profils OSCAL depuis la
  configuration (droits exigés, analyse expirée ou falsifiée refusée, import tracé dans le journal
  d'audit), le dossier surveillé des rapports de configuration (chemin hors du dossier des fichiers
  de GLPI refusé), les actions sur les constats des scanners (fichier avec DTD refusé, rattachement
  à un ordinateur visible seulement, un ticket par constat), la trajectoire projetée des risques et
  les règles du registre (pas de clôture sans plan de traitement, pas de déplacement hors des
  entités de la session). Aucun changement de comportement du plugin.

- **Qualité du code : tests de la mise à jour et des déclarations du plugin** (issue #1513).
  L'installation rejouée sur une base déjà installée, comme lors d'une mise à jour, est vérifiée :
  rien n'est dupliqué (droits, notifications, colonnes des listes, tâches planifiées, catalogue des
  mesures et des exigences), rien de ce que l'organisation a saisi n'est écrasé. Un garde-fou liste
  les seules pages ouvertes sans session, chacune protégée par son propre jeton, et vérifie que
  chaque crochet déclaré mène à du code existant. Aucun changement de comportement du plugin.
- **Qualité du code : cycle complet de désinstallation puis d'installation mesuré** (issues #1501 et
  #1513). La CI rejoue, après la suite d'intégration, la désinstallation puis l'installation par les
  fonctions que GLPI appelle (suite PHPUnit « install-cycle », GLPI 11 et 12) : seules les tables à
  valeur probante (journal d'audit chaîné, empreintes des preuves d'incident) restent après la
  désinstallation, aucun droit ni tâche planifiée ne subsiste, et l'installation recrée le même
  schéma. Sa couverture est transmise à SonarQube Cloud.

- **Qualité du code : tests des entrées publiques à jeton et du serveur MCP** (issue #1513).
  Nouveaux tests d'intégration du serveur MCP (échecs limités par adresse, même avec un jeton
  valide ; débit limité par jeton ; refus tracés ; outils en lecture seule ; réglages réservés au
  droit de configuration de GLPI ; jeton montré une seule fois), du canal de signalement anonyme,
  de la page de confiance et du signalement par les fournisseurs. Aucun changement de comportement
  du plugin.

- **Qualité du code : tests du portail fournisseur et du questionnaire par fichier** (issue #1513).
  Nouveaux tests d'intégration du lien sécurisé (jeton gardé par son empreinte et montré une seule
  fois, révocation, limitation de débit, envois comptés, brouillons relus avant d'entrer dans
  l'évaluation, pièces rangées sous un nom aléatoire contrôlé) et de l'échange du questionnaire par
  fichier CSV (fichier d'une autre évaluation refusé, formules neutralisées, rien sur une évaluation
  terminée, onglets fermés hors du périmètre). Aucun changement de comportement du plugin.

- **Qualité du code : tests des preuves et tableaux de bord, suite** (issue #1513). Nouveaux tests
  d'intégration des cartes du tableau de bord par entité, des règles du contrôle de cohérence
  (exclusion mal justifiée, action en retard, dérogation ou preuve expirée, profil sans droit), de
  l'onglet et de la page des nomenclatures SBOM et VEX, du suivi de la sensibilisation Mantra
  (entités, droit des données sensibles, tâche automatique) et des sources « protection des postes »
  et « journalisation » de la vue Sécurité 360°.

- **Qualité du code : tests des connecteurs EDR, des signaux de vulnérabilité et des sources de
  preuves** (issue #1513). Nouveaux tests d'intégration de l'écran de vérification des alertes ESET
  PROTECT, Sophos Central et SentinelOne (propositions limitées aux entités de la session, lien de
  console non HTTP(S) jamais repris, rien lu ni appelé sans connecteur configuré, secret jamais
  renvoyé à l'écran, adresse interne refusée sans appel réseau) et du catalogue CISA KEV et des
  sources complémentaires de CVE (drapeau KEV qui suit le catalogue, résultats remplacés sans
  doublon, aucun appel quand rien n'est dû). Également couverts : l'inventaire de la surface
  d'attaque externe et les domaines surveillés (entité active seulement, journal d'audit),
  les sources Risques et Incidents de la vue Sécurité 360°, la source SharePoint des preuves
  (bibliothèque non autorisée refusée sans appel) et l'onglet des tests automatiques d'une
  mesure (indicateurs limités aux entités et aux droits). Aucun changement de comportement du
  plugin.

- **Qualité : tests des rapports et rappels du registre des risques** (issue #1513). Nouveaux tests
  d'intégration sur l'instantané trimestriel du comité des risques (un par entité et par trimestre,
  comparaison avec le trimestre précédent, rapport PDF), l'archivage du PDF du stock d'écarts comme
  preuve des exigences 10.1 et 10.2 (refusé sans droit de modification, tracé dans le journal
  d'audit) et les rappels des revues de risques et des actions de traitement en retard. Aucun
  changement de comportement du plugin.

Tests de couverture des signalements de risque (vue de l'auteur, fusion, décision et file limitées aux entités de la session, onglet du risque) et des dérogations (badges d'état, poste d'une autre entité ni lié ni nommé, préremplissage depuis un poste et une CVE, onglet du poste selon le droit).

- **Qualité du code : tests des revues d'accès, des transferts, des pertes et du calendrier**
  (issue #1513). Nouveaux tests d'intégration : saisie contrôlée et campagne suivante des revues
  d'accès, évaluations des transferts nées dans l'entité de leur traitement et fiches liées
  invisibles jamais nommées, perte annuelle attendue recalculée (tâche planifiée, purge),
  échéances des autres registres dans le calendrier de conformité limitées aux entités et aux
  droits de la session. Aucun changement de comportement du plugin.

- **Qualité du code : tests du registre ACN, des questionnaires et de leurs modèles**
  (issue #1513). Nouveaux tests d'intégration : registre NIS2 Italia - ACN ouvert parmi ceux de la
  session et liens vers les politiques remplacés par le seul formulaire, onglet des versions et
  bibliothèque de réponses limités aux entités de la session, questionnaires clients avec un seul
  client accessible, modèles de questionnaires fournisseurs (version jamais saisie, copie avec ses
  questions, modèle repris non supprimable). Aucun changement de comportement du plugin.

- **Qualité du code : tests des registres sensibles** (issue #1513). Nouveaux tests d'intégration des
  dossiers d'homologation (contenu limité à ce que la personne peut lire, liens refusés vers un objet
  d'une autre entité, purge, état calculé de l'échéance, réglages bornés) et de la conformité
  sécurité du personnel (fiche visible de la personne, du gestionnaire habilité ou du responsable
  hiérarchique seulement, liste et exports limités au périmètre, alerte du responsable au plus une
  fois par semaine), du registre des systèmes d'IA (fermé sans référentiel IA activé, écarts
  calculés, liens limités au périmètre) et du coffre-fort des comptes à privilèges (page, onglet de
  la revue des accès, preuve et effacement d'un import réservés au bon droit). Aucun changement de comportement du plugin.

- **Qualité du code : tests de la page de configuration, des connecteurs de sécurité et des notifications** (issue #1513). Chaque onglet de la page de configuration est vérifié : tous ses blocs s'affichent, aucun secret enregistré n'y est réaffiché, un profil en lecture seule ne peut rien enregistrer, et un formulaire vide est traité sans erreur. Les connecteurs ESET, Sophos, Tenable, Dependency-Track, Okta, Google et Entra sont testés : valeurs invalides refusées, secrets chiffrés et effaçables, adresses internes refusées. Les destinataires des notifications de revue des accès et de surveillance des accès sont limités aux bonnes personnes. Aucun changement de comportement du plugin.

- **CI : gettext installé malgré un dépôt tiers du runner en échec.** Sur Ubuntu 26.04, le dépôt
  packages.microsoft.com des runners GitHub répond 403 et faisait échouer `apt-get update`, donc les
  tests d'intégration et la compilation des traductions. Contrôles communs passés à v1.15.1.

- CI : le script commun qui décide des contrôles lourds (`heavy-changes.sh`) est lu dans
  glpi-plugin-security v1.15.1, même version que `security.yml` et le job `sonar` (il restait en
  v1.14.0).

- **Droit commun renommé « Administration du plugin GRC (réglages) »** (issue #1600, suite de
  #1481). Chaque rubrique ayant désormais son droit, l'ancienne ligne « Gouvernance de la sécurité
  (SMSI) » ne porte plus que les réglages du plugin et quelques écrans sans ligne propre
  (classification C/I/A, questionnaires clients, playbooks de remédiation) ; son nom et l'encadré de
  l'onglet des profils le disent. Sa valeur ne change pas.

- **Droits du plugin appliqués sans reconnexion** (issue #1600, suite de #1481). Les droits du
  plugin du profil actif sont relus en base au plus tard cinq minutes après leur modification, et
  tout de suite pour un droit créé par une mise à jour : un droit ajouté ou retiré par
  l'administrateur s'applique sans que la personne ait à se reconnecter. Seule la valeur réglée
  pour le profil est reprise ; les droits de GLPI et des autres plugins ne sont pas touchés.
- **Tableau de bord sans le droit de GLPI « Tous les tableaux de bord »** : au lieu de « tableau de
  bord indisponible », la page explique que le profil ne peut pas lire les tableaux de bord de GLPI
  et où un administrateur règle ce droit.

### Fixed

- **Profils prêts à l'emploi des risques** (issue #1481). Le profil « GRC - Gestionnaire des
  risques » et les autres profils prêts à l'emploi créés depuis la configuration reçoivent de nouveau la lecture de tout le SMSI : la lecture des rubriques sorties du droit
  commun (personnel, audits, non-conformités, politiques, mesures) leur est donnée avec celle du
  droit commun.

- **Droits par rubrique : notes des audits** (issue #1481). Le droit « Audits » reprend la lecture
  et la modification des notes de travail des audits que le droit commun du SMSI portait. Les
  profils qui les avaient les retrouvent à la mise à jour, et l'onglet des profils les propose sur
  la ligne des audits.

- **Vulnérabilités du parc : enregistrements CVE par édition** (issue #1492, suite de #1292,
  mesure A.8.8). Les enregistrements CVE JSON 5 qui donnent l'éditeur à part et un produit par
  édition (TeamViewer « Full Client », « Host », « Quick Support », « Portable ») sont rapprochés
  par éditeur et produit ensemble ; les lignes réservées à macOS, Linux, Android ou iOS sont
  écartées quand l'enregistrement a des lignes Windows ; parmi plusieurs correctifs d'une même
  ligne de versions, le plus bas est gardé, et une ligne de maintenance qui a son propre correctif
  (15.64.12 face à 15.84.7) n'est plus déclarée touchée.
- **« Vérifier une CVE » ne rassure plus sans données de version** (issue #1492). « Aucun logiciel
  touché » (en vert) n'apparaît que si l'on connaît des versions touchées pour la CVE ; sinon un
  message orange indique « CVE connue, sans versions touchées pour l'instant » ou « CVE absente des
  données ». La page rappelle que « 0 CVE » ne veut pas dire « sûr ».

- **Plugin désactivé après une réinstallation** (issue #1511). Une requête de GLPI (tâche
  planifiée) qui démarrait entre la désinstallation et la réinstallation du plugin lisait la table
  de configuration des incidents de sécurité, absente à ce moment : l'erreur faisait désactiver le
  plugin. Les menus reprennent désormais les réglages par défaut tant que la table n'existe pas.

- **Modèles d'incident de sécurité : type des références dans les tables GLPI** (issue #1512,
  contribution de kenllyacosta). Les colonnes `plugingrcmanagersecurityincidenttemplates_id` des
  entités, des catégories ITIL et des profils sont créées en clé étrangère non signée, comme les
  identifiants des modèles. Une installation existante est convertie une seule fois : une colonne
  déjà correcte n'est plus modifiée à chaque mise à jour, et la mise à jour s'arrête avec un message
  explicite si une valeur négative est trouvée, au lieu de la tronquer.

- **Tableau de bord : chiffres limités aux entités de la session** (issue #1513). Les cartes « taux
  de réalisation des formations », « taux de réussite des formations évaluées », « politiques à
  revoir » et « politiques par statut » comptaient aussi les formations et les politiques des autres
  entités. Elles ne comptent plus que celles des entités de la session, comme les autres cartes.

- **Tests de sécurité : matrice d'accès** : les identifiants du jeu de données passent par un
  fichier et non plus en argument ; leur taille dépassait la limite d'un argument sous Linux
  (« Argument list too long »), ce qui arrêtait la matrice dans la CI (#1571). Les étapes xss et edit
  reçoivent les identifiants sans les listes de pages par rubrique, lues seulement par la matrice.

- **Stock d'écarts archivé : exigences retrouvées par leur identifiant** (issue #1587). L'archivage
  du rapport cherchait les exigences 10.1 et 10.2 du SMSI par leur code et ne trouvait rien quand un
  code était présent deux fois (ancienne base, reprise de données) : le PDF était alors créé sans
  être rattaché aux exigences ni réservé aux personnes qui ont le droit de le lire. Les exigences
  sont maintenant lues par identifiant (la plus ancienne ligne d'un code), et aucun document n'est
  créé si elles manquent.

### Security

- **Formations des auditeurs gardées par le droit du personnel** (issue #1481). Dans le programme
  d'audit, la qualification des auditeurs reste affichée, mais le détail de leurs formations
  (titres, dates, résultats) n'est montré qu'avec le droit « Personnel et sensibilisation ».

- **Non-conformités affichées ailleurs gardées par le droit de leur rubrique** (issue #1481). Les
  constats d'un audit (rapport PDF de l'audit), les constats rattachés aux listes de
  contrôle, aux contrôles de sécurité physique et à l'audit de l'Active Directory, les actions du
  retour d'expérience d'un incident et la colonne « Non-conformité » de la recherche des tests de
  mesures ne sont plus montrés sans le droit « Non-conformités et amélioration ». L'espace de
  l'auditeur externe garde les constats de l'audit qui lui est ouvert.

- **Titre des politiques gardé dans les dérogations** (issue #1481). Sans le droit « Politiques et
  procédures », le formulaire d'une dérogation ne liste plus les titres des politiques (la
  politique déjà liée reste choisie, désignée par son numéro) et la recherche des dérogations n'a
  plus la colonne « Politique ».

- **Cartes des risques gardées par le droit des risques** (issue #1481). Les cartes du tableau de
  bord tirées des risques (dont « Actions de traitement en retard », qui suivait le seul droit
  commun du SMSI) et la tendance mensuelle des risques demandent le droit « Risques ». Changer la
  taille de la matrice des risques demande aussi ce droit.

- **Vulnérabilités du parc : plus de « aucune vulnérabilité » en vert sans versions vérifiées**
  (issue #1492, point 2, mesure A.8.8). L'onglet « Vulnérabilités » d'un ordinateur n'affiche la
  coche verte que si toutes les versions surveillées qui y sont installées ont été vérifiées.
  Sinon, un message orange sans conclusion rassurante : aucun logiciel surveillé sur ce poste, ou
  logiciels surveillés pas encore vérifiés ; une vérification partielle est signalée (« 2 versions
  vérifiées sur 3 »). La page « Vulnérabilités du parc » et le rapport PDF pour la direction
  suivent la même règle tant qu'aucune version n'a été vérifiée. Le rappel « 0 CVE ne veut pas
  dire sûr » est affiché sur l'onglet du poste.

- **Contrôles de sécurité communs v1.15.0** : règles Semgrep sur les exports CSV (formules neutralisées) et sur la liste d'adresses autorisées de GLPI pour les appels HTTP sortants ; analyse SonarQube Cloud par le même workflow commun ; `sonar-project.properties` exclu de l'archive publiée.

- **Alertes de sécurité SonarQube Cloud traitées** (issue #1498). Les identifiants des formulaires
  et le nom temporaire d'une copie de quiz déposée sont tirés d'un générateur cryptographique
  (`random_int()` de PHP, `Toolbox::getRandomString()` du cœur de GLPI pour le fichier) au lieu de
  `mt_rand()` et `uniqid()` : le nom du fichier temporaire n'est plus prévisible. Les scripts
  Python de la CI (génération du wiki, catalogue de la marketplace) n'acceptent plus de chemin
  sortant du dépôt ou du dossier de sortie. Les empreintes sha1 restantes sont des clés de
  rapprochement déjà enregistrées (aucune valeur de sécurité), les URL `http://` des espaces de
  noms OSCAL et les plages d'adresses privées sont des identifiants normalisés, jamais contactés :
  chacune porte sa justification dans le code.

- **Exports CSV protégés contre l'injection de formules, partout** (PR #1504, audit interne). Toute cellule de tout export CSV du plugin (registres NIS2 Italia, Portugal et France, journal d'audit, SoA, contexte, stock d'écarts, conformité du personnel, politiques, cadrage de la SoA, statistiques de formation, fin de support et de garantie, licences, processus, cartographie, analyse d'impact, traitements, violations, accusés de lecture, cohérence, registre des risques, matrice des responsabilités, référentiel personnalisé, questionnaires, registre DORA), en-têtes compris, passe par une seule fonction : un texte qui commence par `=`, `+`, `-`, `@`, une tabulation ou un retour chariot est précédé d'une apostrophe, pour que le tableur ne l'exécute pas comme une formule. Un nombre signé (`-5`, `12.50`) reste un nombre. Les registres NIS2 écrivaient jusqu'ici la justification et le commentaire tels quels.
- **Connecteurs soumis à la liste d'adresses autorisées de GLPI** (PR #1504, audit interne). Tout appel sortant du plugin (NVD, CISA KEV, EPSS, CERT-FR, Have I Been Pwned, connecteurs de supervision, sauvegarde, EDR, coffres, etc.) respecte la liste GLPI_SERVERSIDE_URL_ALLOWLIST de GLPI 11 (protocole et hôte ; le port n'est pas contrôlé, pour ne pas couper les connecteurs existants), comme les webhooks, flux RSS et calendriers externes du cœur, en plus de la protection des adresses internes, qui ne change pas. Une adresse refusée l'est avant tout appel, avec un message qui indique l'hôte et la constante à compléter dans `config/local_define.php`. GLPI 12 n'a plus cette liste : rien ne change.

- **Droit dédié au signalement de risques en libre-service** (issue #1511, contribution de
  kenllyacosta, mesure A.5.15). « Mes signalements de risques » (page, onglet des préférences,
  entrée du menu simplifié, liens de « Mon espace » et des demandes de preuves) suit un droit de
  profil distinct du registre des risques : lecture pour ouvrir la page et suivre ses signalements,
  création pour en envoyer un. À la création du droit, à l'installation comme à la mise à jour,
  chaque profil existant, interface simplifiée comprise, reçoit lecture et création : personne ne
  perd l'accès. L'administrateur le retire ensuite aux profils à exclure, dans l'onglet
  GRC Manager du profil (désormais proposé aussi aux profils de l'interface simplifiée, pour ce
  seul droit) ; une mise à jour ne revient jamais sur ce réglage. Un profil créé plus tard n'a pas
  le droit tant qu'on ne le lui donne pas. Chacun voit toujours ses propres signalements, quelle que
  soit l'entité active ; le périmètre des entités reste celui de GLPI.

- **Formulaires préremplis depuis l'URL : seulement les objets lisibles** (issue #1534). À la
  création d'un questionnaire client, d'une évaluation fournisseur, d'une évaluation de sécurité
  physique, d'un sous-traitant, d'une analyse de transfert, d'un système d'IA, d'un dossier
  d'homologation ou d'un événement de perte, le fournisseur, l'entité cliente, le lieu, le risque,
  le traitement ou l'application reçus dans l'adresse ne sont repris que s'ils existent, que
  l'utilisateur a le droit de les lire et qu'ils sont visibles depuis les entités de la session.
  Sinon ils sont ignorés : le formulaire n'affiche plus le nom d'un objet d'une autre entité.

- **Écarts de conformité du personnel gardés dans la revue des accès** (issue #1550). Les raisons
  « à examiner » tirées de la fiche de conformité d'un collaborateur (formations obligatoires,
  charte, prise de connaissance des politiques) ne montrent plus le titre des formations ni des
  politiques à qui ne peut pas voir cette fiche : relecteur sans droit dans « Mes revues d'accès »,
  profil sans le droit « Personnes et sensibilisation », rapport PDF de clôture. Le titre des
  politiques demande en plus le droit « Politiques et procédures ». Une raison neutre « écart de
  conformité du personnel, détail réservé » les remplace ; la suggestion reste « à examiner ». Le
  responsable hiérarchique, le collaborateur lui-même et les profils qui ont les droits voient
  toujours le détail.

- **Contenu du dossier d'homologation limité aux droits de chaque rubrique** (issue #1552). L'onglet
  « Contenu du dossier » et le dossier PDF ne reprennent plus un risque (risques du système, risques
  résiduels acceptés, risques traités par les mesures) ni l'étude EBIOS RM sans le droit de la
  rubrique Risques, ni le processus métier sans le droit Continuité, ni l'application sans la
  lecture des applications : ces éléments sont comptés comme masqués. Un tel élément ne peut pas non
  plus être choisi dans le dossier sans ce droit. Le dossier figé à la soumission se lit avec la
  lecture du dossier et le droit Risques ; l'autorité d'homologation et la personne qui l'a soumis
  le lisent toujours, pour la décision. Les profils qui ont les droits voient le dossier complet.

- Rapport PDF « Programme d'audit interne et CAPA » : les non-conformités, les actions correctives et
  leurs compteurs n'y figurent plus qu'avec le droit de la rubrique « Non-conformités et
  amélioration ». Un profil qui n'a que le droit des audits obtient le rapport des audits seuls
  (#1553).

- **Rapports PDF archivés lus avec les droits de leur contenu** (issue #1554). Le rapport du stock
  d'écarts archivé (joint aux exigences 10.1 et 10.2 du SMSI, repris par le dossier de preuves) ne
  se lit plus avec la seule lecture des exigences : il faut aussi le droit « Non-conformités et
  amélioration », comme pour l'écran du stock d'écarts ; les rapports déjà archivés sont repris à la
  mise à jour. Le dossier préparatoire de revue de direction archivé ne se lit plus avec la seule
  lecture de la revue : il faut aussi le droit de chacune des parties qu'il contient (risques et
  indicateurs de risque, audits, incidents de sécurité, mesures, contexte, responsabilités, maturité
  et cohérence) ; un dossier archivé avant cette version les exige toutes. Ses chiffres et ses listes
  sont désormais limités au périmètre de la revue (son entité et ses sous-entités) au lieu de toutes
  les entités de la session : le dossier d'une filiale ne montre plus rien de sa mère ni de ses sœurs. Aucun accès n'est retiré à un profil qui a
  tous ces droits.

- « Politiques à lire » : le texte montré aux personnes d'une campagne de prise de connaissance est
  toujours celui figé à la dernière approbation. Pendant la préparation d'une nouvelle version, le
  brouillon en cours n'y apparaît plus (#1555).

- **Calque des flux de la cartographie sous le droit de la matrice des flux** (issue #1556). La
  cartographie du SI (page et onglet « Cartographie du SI » des matériels, applications et
  processus) suit le droit de la rubrique « Risques » ; son calque des flux lisait pourtant la
  matrice des flux, registre sensible cloisonné par entité. Le calque n'est plus proposé sans le
  droit des registres sensibles, et seuls les flux des entités de la session sont lus (source,
  destination, protocole, ports, parcours du graphe). L'onglet « Classification » ne montre plus le
  nombre de flux de publication vers Internet sans ce droit ; l'exposition retenue pour l'actif
  reste affichée. Les profils qui ont les deux droits voient la carte comme avant.

- **Alerte des écarts de compétence limitée aux destinataires qui lisent toutes les entités citées**
  (issue #1557). L'alerte de la tâche planifiée cite des personnes de plusieurs entités ; elle
  partait à tout destinataire qui avait les droits « Personnes et sensibilisation » et lecture des
  utilisateurs dans une seule sous-entité. Chaque écart enregistre désormais les entités des
  fonctions qui exigent la compétence, et le destinataire doit avoir ces droits dans chacune d'elles.
  Une alerte enregistrée avant cette version exige ces droits dans toutes les entités.

- **Classification des actifs gardée dans l'analyse d'impact et la cartographie** (issue #1558).
  L'onglet « Impact d'une panne », la page des analyses de risques, son export pour le plan de
  continuité et la cartographie du SI (rubrique « Risques ») montrent la disponibilité, le RTO et le
  RPO de la classification des actifs seulement avec le droit de la classification (droit commun du
  SMSI), et jamais pour un élément que la personne ne peut pas lire : un « élément non visible »
  n'a plus de niveau ni de durée, et n'est plus annoncé comme élément critique d'un point de
  défaillance unique ni cité dans un objectif de reprise incohérent. Les profils qui ont les deux
  droits voient l'analyse comme avant.

- **Petites données d'une rubrique gardées par son droit** (issue #1559).
  - Score de maturité : chaque composante suit le droit de sa rubrique et les entités de la
    session (mesures et SoA, preuves, audits, formations ; pénalités des actions correctives en
    retard et des incidents non résolus). Une composante que la personne ne lit pas est écartée
    du calcul (« pas de donnée », son poids est réparti sur les autres) et une pénalité qu'elle ne
    lit pas compte pour zéro. Le score de la tâche planifiée et celui d'un profil qui a tous les
    droits ne changent pas, hormis le filtre d'entité désormais appliqué aux preuves et formations.
  - Notification de non-conformité : la balise de l'audit d'origine donne sa référence (« #12 »)
    et non plus son titre, les destinataires n'ayant pas forcément le droit des audits.
  - Rapport post-incident : un élément lié n'est nommé qu'avec le droit de lecture de son type.
  - Onglet « Tickets liés » d'un incident : le compteur ne compte que les tickets lisibles.

- « Politiques à lire » : seuls les documents destinés au lecteur sont remis. Les preuves déclarées sur
  la politique (onglet « Validités des preuves ») et les documents hors des entités de la session ne le
  sont plus, et seules les personnes de la campagne en cours peuvent les télécharger (#1584).

- **Compteurs limités à ce que la personne peut voir** (issue #1585, suite du contrôle des droits).
  La source automatique d'indicateur de risque « actions correctives en retard » compte désormais
  les non-conformités du périmètre de l'indicateur (son entité et ses sous-entités), et non plus
  celles de toutes les entités ; comme les autres sources mesurées par entité, l'indicateur n'est
  visible que par qui voit tout ce périmètre. Les valeurs déjà relevées ne sont pas recalculées.
  Dans les contrôles de cohérence du SMSI, le total de chaque règle (et donc le score et la
  tendance mensuelle) ne compte plus que les éléments que la personne peut lire.

- **Indicateur « tests d'efficacité en retard » limité à son périmètre** (suite des issues #1585 et
  #1598). La source automatique d'indicateur de risque « tests d'efficacité en retard » compte
  désormais les tests en retard des mesures du périmètre de l'indicateur (son entité et ses
  sous-entités), et non plus celles des entités de la personne connectée ou de toutes les entités
  dans la tâche planifiée ; comme les autres sources mesurées par entité, l'indicateur n'est visible
  que par qui voit tout ce périmètre. La règle de retard reste celle de la carte du tableau de bord,
  qui ne change pas. Les valeurs déjà relevées ne sont pas recalculées.

- Onglet « Classification » : sans le droit de la matrice des flux, l'exposition à Internet déduite des
  flux de publication n'est plus affichée (indicateur réservé). Une exposition saisie sur l'actif reste
  affichée (#1586).

## [2.110.0] - 2026-12-11

### Added

- **Droits par rubrique, premier lot : Personnel et sensibilisation** (issue #1478, clause 7.2). Dans
  l'onglet **GRC Manager** des profils, une nouvelle ligne **Personnel et sensibilisation** (lecture,
  création, modification, corbeille, suppression) ouvre les formations, les simulations
  d'hameçonnage, les compétences et fonctions du SMSI, la conformité du personnel et la
  sensibilisation Mantra, et rien d'autre du plugin : un profil qui n'a que cette ligne ne voit dans
  le menu que cette rubrique, et toute autre page lui est refusée. Les cartes du tableau de bord sur
  les formations suivent ce droit. Un encadré explique ce que chaque ligne de la matrice ouvre. À la
  mise à jour, chaque profil existant reçoit pour cette ligne les cases qu'il avait pour
  **Gouvernance de la sécurité (SMSI)** : personne ne gagne ni ne perd un accès. Les autres
  rubriques suivront.

- **Connecteur Tenable Security Center en lecture seule** (issue #1480, mesures A.8.8 et A.5.9). Réglage dans Configuration > Plugins > GRC Manager > Connecteurs : adresse (HTTPS), clé d'accès et clé secrète de l'API chiffrées par GLPI et jamais réaffichées, vérification du certificat active par défaut (à couper seulement pour un certificat auto-signé), délai, entité des constats, choix des dépôts à lire, « Tester la connexion » qui affiche la version, le compte et son rôle, et l'état de chaque lecture. Une fois par jour si on l'active (tâche automatique désactivée par défaut), ou sur « Lire maintenant » dans la page des rapports de scanners de vulnérabilités : les vulnérabilités de gravité faible à critique deviennent des constats de l'outil « Tenable Security Center » à côté des rapports importés (Nessus, OpenVAS, Qualys...), rattachés à l'ordinateur GLPI de même nom ou de même adresse IP, avec la date de première détection de Security Center, le suivi apparu, persistant, corrigé, le délai de correction, le ticket sur clic, l'onglet Sécurité 360° et la preuve de la mesure A.8.8 ; une lecture complète marque corrigé ce que Security Center ne voit plus, une lecture incomplète ou en échec ne change rien. Les hôtes connus de Security Center sont rapprochés des ordinateurs et ceux qui manquent à l'inventaire sont listés. Rien n'est jamais écrit dans Security Center : des requêtes GET, et la seule requête d'analyse POST /rest/analysis, documentée par Tenable comme la seule façon de lire les vulnérabilités. Écrit d'après la documentation officielle de l'API de Tenable (docs.tenable.com) et testé contre un serveur simulé bâti sur elle, faute d'instance.

## [2.109.0] - 2026-12-10

### Added

- **Tests d'intrusion et analyses applicatives : constats importés, contre-tests et échéances**
  (issue #1439, mesures A.8.29 et A.8.8). La page **Parc > Sécurité du parc > Rapports des scanners
  de vulnérabilités** lit aussi les rapports JSON ou XML de **ZAP**, les fichiers JSONL (ou JSON) de
  **Nuclei**, la sortie XML de **Nmap** (chaque port ouvert devient un constat faible, à revoir),
  l'export XML des problèmes de **Burp Suite** et un **CSV générique** décrit dans le tutoriel, avec
  un fichier d'exemple fictif par format. Un constat peut aussi être **saisi à la main** (rapport
  d'un prestataire, revue de code). Chaque constat garde l'adresse concernée et la confiance donnée
  par l'outil, suit les délais de correction par gravité de la politique du plugin et se clôt par un
  **contre-test daté** (corrigé ou toujours présent, avec un commentaire). Filtre « Source » pour ne
  voir que les tests de sécurité ; ticket proposé sur clic, même sans ordinateur rattaché (site
  web, application). Preuve sur la mesure A.8.29 (constats ouverts par gravité, en retard,
  corrigés, contre-tests des douze derniers mois) et mention dans celle de la mesure A.8.8. Réglage
  dans **Configuration > Parc** : ne clore un constat de test de sécurité qu'après un contre-test
  daté. GLPI ne lance aucune analyse : il lit seulement les fichiers importés. Formats lus d'après
  la documentation officielle de chaque outil, citée dans le code ; Burp Suite Professional, payant,
  d'après la seule documentation de PortSwigger.

- **Canal de signalement anonyme (alerte éthique et sécurité)** (issue #1441, mesure A.6.8,
  directive (UE) 2019/1937). Une page publique servie par GLPI, sans compte, permet à toute personne
  de signaler un manquement (sécurité de l'information, fraude, corruption, harcèlement, données
  personnelles, sécurité des personnes) sans donner son nom. L'auteur reçoit un **code de suivi**
  aléatoire (160 bits), montré une seule fois, pour lire les réponses et écrire de nouveau ; seule
  son empreinte est gardée et il ne passe jamais dans une adresse. Rien ne désigne l'auteur : ni
  adresse IP, ni navigateur, ni cookie, ni session ou compte GLPI, ni historique ; aucune pièce
  jointe (leurs propriétés peuvent révéler l'auteur) ; la réception et les messages de l'auteur ne
  gardent que le jour, jamais l'heure, pour ne pas être rapprochés des journaux du serveur web. Débit limité par heure sans adresse IP en
  clair (compteur global et empreinte salée dont le sel est effacé chaque heure), tailles maximales,
  jeton CSRF. Désactivé par défaut : **Configuration > Plugins > GRC Manager**, onglet **Général**,
  bloc **Canal d'alerte anonyme** (entité qui reçoit les signalements, texte d'accueil, adresse à
  communiquer, avertissement sur les journaux du serveur web).
- **Registre des signalements d'alerte** : **GRC > Organisation du SMSI > Signalements d'alerte**,
  réservé à un **droit dédié** accordé à aucun profil par défaut (pas même Super-Admin), limité aux
  entités de la session. Badges des délais de la directive : accusé de réception sous 7 jours,
  retour d'information sous 3 mois, à l'heure, proches ou dépassés. Accuser réception, répondre,
  clore avec son issue, supprimer un signalement clos ; chaque consultation et action est tracée au
  nom du gestionnaire. Sur clic, un signalement devient un **incident de sécurité** ou un **risque**,
  avec un texte relu et expurgable avant la création. Les gestionnaires sont prévenus par un
  courriel interne (file d'envoi de GLPI) qui ne contient que le numéro, l'échéance et un lien.

- **Connecteur OWASP Dependency-Track en lecture seule** (issue #1442, mesures A.8.28 et A.8.30). Réglage dans Configuration > Plugins > GRC Manager > Connecteurs : adresse du serveur d'API (HTTPS ; HTTP seulement en cochant « laboratoire de test »), clé d'API d'une équipe chiffrée par GLPI, délai, « Tester la connexion » qui affiche la version du serveur, l'équipe et l'état des trois droits de lecture (VIEW_PORTFOLIO, VIEW_VULNERABILITY, VIEW_POLICY_VIOLATION), et signale une clé qui pourrait modifier Dependency-Track. Une fois par jour si on l'active (tâche automatique désactivée par défaut), ou sur « Lire maintenant » : projets actifs et leurs métriques, constats avec l'état d'analyse, la suppression, le CVSS et l'EPSS, violations des règles. Chaque projet se rattache sur clic à son application, dans l'onglet « SBOM et VEX » (projet de même nom proposé), qui montre ensuite ses constats et ses règles enfreintes. Les constats ouverts des applications rattachées figurent dans « Vulnérabilités du parc » avec KEV et EPSS de la veille. Ticket sur clic, un seul par constat, lié à l'application. Cadre de preuve sur A.8.28 et A.8.30. Uniquement des requêtes GET avec l'en-tête X-Api-Key : rien n'est jamais écrit dans Dependency-Track. Écrit d'après docs.dependencytrack.org et la spécification OpenAPI 4.14, testé contre un vrai serveur du laboratoire.

- **Risque résiduel proposé d'après les mesures liées et le plan de traitement** (issue #1444,
  exigences 6.1.3 et 8.3). Sur la fiche du risque, sous la cotation, une ligne **Risque résiduel
  proposé** donne la cotation résiduelle suggérée et indique si elle diffère de la cotation
  actuelle ; le nouvel onglet **Risque résiduel proposé** l'explique mesure par mesure (état de
  mise en œuvre, dernier test d'efficacité, maturité de la dernière campagne, effet retenu),
  avec l'avancement du plan de traitement et la formule. Une proposition seulement : le
  propriétaire du risque (ou, sans propriétaire, une personne qui peut le modifier) l'accepte d'un
  clic, et la modification passe par la validation des modifications de cotation (#885) quand
  elle est active ; sinon rien ne change. Une **alerte** s'affiche quand une mesure liée échoue à
  son test alors que le risque était jugé acceptable (accepté ou dans l'appétence), un message
  prévient à l'enregistrement du test, et la carte **Risques acceptables avec une mesure en
  échec** les compte sur le tableau de bord. Réglages dans l'onglet **Risques** de la
  configuration : affichage de la proposition (actif par défaut) et baisse maximale de la
  probabilité (2 crans par défaut). Aucune table ajoutée.

- **Signalement de risques et d'incidents par les fournisseurs et les partenaires** (issue #1445,
  article 6.1.2, mesures A.5.19 à A.5.22). Nouveau réglage **Signalement de risques et d'incidents
  par les fournisseurs** (désactivé par défaut) dans l'onglet **Général** de la configuration,
  après le lien des questionnaires. Activé, l'onglet **Signalements des fournisseurs** de la fiche
  Fournisseur de GLPI crée un lien personnel propre à ce fournisseur (jeton aléatoire dont seule
  l'empreinte est gardée, 90 jours par défaut et 365 au plus, 10 envois par défaut et 50 au plus,
  révocable). Sa page publique, sans compte GLPI, demande seulement le type (risque ou incident),
  un titre, une description bornée à 5 000 caractères, une gravité ressentie et un contact
  facultatif ; aucune pièce jointe ; le fournisseur et l'entité viennent du lien, jamais du
  formulaire. Les signalements se trient dans **Gestion > Sécurité des fournisseurs > Signalements
  des fournisseurs** : sur clic, risque fournisseur créé, incident de sécurité créé (source
  « Fournisseur ou partenaire », lié au fournisseur), rattachement à un risque fournisseur
  existant sans le modifier, ou rejet motivé. Rien n'est créé automatiquement et un signalement
  n'est jamais une preuve. Tables `glpi_plugin_grcmanager_supplierreportlinks` et
  `glpi_plugin_grcmanager_supplierreports` ajoutées.

- **Preuves tirées d'un dossier surveillé ou d'une bibliothèque SharePoint** (issue #1449, suite de
  #145, #886 et #933). Dans l'onglet **Validités des preuves** d'une mesure, d'un risque fournisseur,
  d'un audit ou d'une politique, chaque preuve datée peut suivre une source :
  - un sous-dossier du **dossier des preuves**, lui-même sous le dossier des fichiers de GLPI ;
  - un dossier d'une **bibliothèque SharePoint** autorisée par l'administrateur, lue par la connexion
    Microsoft Entra ID existante (Microsoft Graph, permissions d'application Sites.Read.All et
    Files.Read.All), seulement en lecture (GET).
  - Quand un fichier plus récent y apparaît, GRC **propose** une nouvelle date de validité (date du
    fichier + durée de validité de la source, 365 jours par défaut) ; une validité déjà plus longue
    n'est jamais raccourcie. La preuve ne change que sur clic (« Renouveler la validité » ou
    « Ignorer ce fichier ») ; la décision est inscrite au journal d'audit (maîtrise des informations
    documentées, clause 7.5.3). Une preuve à rythme récurrent (#886) prend la date du fichier comme
    dernière collecte.
  - Vérification sur clic (« Vérifier maintenant ») ou par l'action automatique quotidienne
    `evidencesourcewatch`, **désactivée par défaut**.
  - Réglages dans **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
    **Preuves : sources surveillées** : dossier des preuves, bibliothèques SharePoint autorisées (une
    par ligne, « adresse du site | bibliothèque »), taille maximale d'un fichier, interrupteur de la
    vérification automatique. Aucune nouvelle entrée de menu.

- **Réglages en fichier (YAML)** (issue #1450, clause 7.5.3) : nouveau cadre « Réglages en fichier
  (YAML) » dans l'onglet **Général** de la configuration du plugin, pour versionner les réglages,
  les faire relire ou les recopier d'une instance de test vers la production.
  - **Export** : un fichier YAML lisible et trié (matrice des risques avec ses libellés, délais et
    seuils, modules et référentiels activés, réglages des connecteurs). Aucun secret : mots de
    passe, jetons et clés (configurations chiffrées par GLPI, ou dont le nom désigne un secret)
    sont remplacés par le repère `<secret not exported>`. L'état technique tenu par le plugin
    (dates de dernière lecture, curseurs, marqueurs de migration) n'est pas exporté.
  - **Import** : le fichier envoyé n'est appliqué qu'après un aperçu des différences, ligne par
    ligne (valeur actuelle, valeur du fichier) ; seules les lignes cochées sont appliquées, et
    chaque changement est inscrit au journal d'audit (avant, après). Le repère d'un secret garde la
    valeur en place ; un secret ne se saisit jamais depuis un fichier.
  - Refusés et listés avec leur raison : clé inconnue de l'instance (l'import n'écrit que des
    réglages déjà présents du plugin, jamais la configuration de GLPI), état technique, valeur
    d'une autre nature que celle en place, groupe ou entité absent, autre taille de matrice (elle
    change par son écran dédié).
  - Fichier de 256 Ko au plus, lu sans objets PHP, constantes ni balises personnalisées, avec une
    profondeur et un nombre de nœuds bornés.
  - Droits : export et aperçu avec le droit de modifier la configuration du plugin ; l'application
    exige aussi les droits de modifier la configuration générale de GLPI et les registres
    sensibles, comme les écrans des réglages concernés.

- **Revue de direction et rapport au comité des risques en PowerPoint** (issue #1451). Un bouton
  « Télécharger en PowerPoint », à côté du bouton PDF (onglet « Dossier préparatoire » de la revue,
  page du rapport au comité), produit un diaporama 16:9 : page de titre, chiffres clés, KRI ou
  objectifs, cartographie des risques en tableau coloré par niveau, actions en retard et décisions
  attendues (propositions tirées des chiffres). Mêmes données, même période et mêmes droits que le
  PDF ; chaque téléchargement est tracé dans le journal des événements. Fichier généré sur le
  serveur (Office Open XML par ZipArchive, sans bibliothèque ni service externe), vérifié dans
  LibreOffice Impress.

### Changed

- **Surface d'attaque externe** : la page **Services exposés (Uptime Kuma)** propose un
  lien vers la page de la surface d'attaque externe, que le menu masque tant que la recherche est
  désactivée.

### Security

- **Lecture des rapports de tests d'intrusion** (issue #1439) : XML lu sans réseau ni chargement
  de DTD ni entité ; seules la déclaration nue `<!DOCTYPE nmaprun>` de Nmap et la DTD interne de
  Burp Suite faite uniquement de déclarations ELEMENT et ATTLIST sont admises (toute entité, entité
  paramètre, notation ou référence externe est refusée). JSON décodé avec une taille plafonnée,
  lignes JSONL bornées, CSV lu de façon stricte. Saisie manuelle et contre-test réservés au droit
  de modification du plugin, jeton CSRF sur chaque formulaire.

- La page publique du signalement par les fournisseurs (`front/supplierreport.public.php`) répond
  404 tant que la fonction est désactivée ; elle reprend les protections du lien des
  questionnaires : jeton CSRF, limitation de débit par adresse IP, par jeton et pour les jetons
  faux, en-têtes CSP, `no-store`, `noindex`, `X-Frame-Options: DENY`, `Referrer-Policy:
  no-referrer`. Création, ouverture, envoi, révocation et décision sont inscrits dans le journal
  d'audit sécurité.

- Sources des preuves (issue #1449) : chemins normalisés, sans « .. » ni chemin absolu, et vérifiés
  sur le chemin réel (un lien symbolique qui sortirait du dossier des preuves est refusé) ; seuls les
  fichiers ordinaires du dossier aux extensions de documents, tableaux, images et exports texte, sous
  la taille maximale, sont retenus (ni scripts, ni programmes, ni archives, ni pages web, ni fichiers
  cachés). Aucun fichier n'est ouvert, déplacé ni écrit ; rien n'est écrit dans SharePoint. Seules
  les bibliothèques listées par un administrateur (droit de modifier la configuration de GLPI)
  peuvent être choisies, et une adresse hors de `*.sharepoint.com` est refusée.

## [2.108.0] - 2026-12-10

### Added

- **Vulnérabilités du parc : « Vérifier une CVE »** (issue #1266, étape 3, mesure A.8.8). Nouvelle
  carte sur la page des vulnérabilités du parc : jusqu'à 5 identifiants CVE saisis, et pour chacun
  le score CVSS, l'EPSS, le badge KEV, la description et les liens de correctif, puis les logiciels
  du parc touchés (versions, machines) avec leur ticket ouvert. La fiche NVD manquante est lue à la
  demande si l'enrichissement NVD est activé et que l'utilisateur peut modifier les vulnérabilités
  du parc. Un bouton « Créer le ticket de cette CVE » crée un ticket par CVE pour un logiciel du
  parc, même sous les seuils, limité aux machines et aux entités de l'utilisateur, puis suivi par la
  tâche planifiée comme les autres (#1266, étape 2). Ce ticket est noté « à la main » : il ne reçoit
  le suivi « plus aucune machine vulnérable » qu'une fois sa CVE vue par la tâche planifiée
  (colonnes `origin` et `seen_by_sync`, ajoutées à la table des tickets par CVE à la mise à
  jour). Jamais de doublon : le ticket par CVE ouvert,
  ou le ticket ouvert du logiciel qui signale déjà la CVE, s'ouvre à la place. Une CVE que la
  vérification du parc ne liste pas encore n'a pas de bouton : les actifs désignés par le
  rapprochement de l'inventaire s'affichent pour information (50 au plus). Mêmes droits que le
  ticket d'un logiciel (modifier les vulnérabilités du parc et créer un ticket).

- **Abonnements à l'état des services** (issue #1398, suite de #862, mesures A.5.24 et A.5.26).
  Une personne connectée, y compris dans l'interface simplifiée et sans aucun droit sur le plugin,
  s'abonne aux services affichés de ses entités avec le bouton **Me prévenir des changements** :
  dans le bandeau de l'accueil, sur la page **Mes abonnements aux services** (lien du bandeau et
  onglet de ses **préférences**, sans nouvelle entrée de menu) ou sur l'onglet **État des
  services** de **Assistance > Crise et continuité**, qui montre aussi le nombre d'abonnés (et leur
  liste pour qui peut changer l'état). À chaque changement d'état fait par une personne (panne,
  perturbation, maintenance, retour à l'état opérationnel), les abonnés qui voient encore le
  service reçoivent la notification GLPI **Changement d'état d'un service** : modèle modifiable dans
  **Configuration > Notifications**, envoi par la file d'attente des courriels de GLPI, aucun autre
  canal. Un message modifié seul ne prévient personne. Réglage **Permettre aux utilisateurs de
  s'abonner aux services** (désactivé par défaut) dans le bloc **État des services** de l'onglet
  **Risques et incidents** de la configuration. La désinstallation supprime la table, le réglage, la
  notification et son modèle.

- **Vulnérabilités du parc : Microsoft Defender for Endpoint comme source** (issue #1410, mesure
  A.8.8). Les couples machine et CVE lus dans Defender for Endpoint
  (`/api/vulnerabilities/machinesVulnerabilities`, lecture de la conformité des postes #839)
  alimentent le cadre **Détectées sur les ordinateurs (SentinelOne, Defender for Endpoint)** de la
  page Vulnérabilités du parc. Une même CVE sur le même ordinateur, signalée par Defender et
  SentinelOne ou trouvée par la veille, reste une seule ligne : la colonne **Sources** affiche
  « Defender for Endpoint » à côté des autres. Première détection, échéance de la politique de
  délais de correction (#601), KEV, EPSS, dérogation et ticket à la demande s'appliquent comme pour
  SentinelOne. Defender ne donnant pas de score CVSS, le score de NVD est repris quand la veille le
  connaît, sinon la gravité de Defender fixe le niveau d'échéance. Une vulnérabilité que Defender
  ne signale plus passe corrigée à sa lecture complète suivante (une lecture en échec garde la
  précédente). Réglage **Verser les vulnérabilités de Defender dans le suivi des vulnérabilités du
  parc**, activé par défaut, dans le bloc Microsoft Entra ID de l'onglet Connecteurs : décoché, ou
  après **Supprimer les lectures**, la source Defender est retirée du suivi. Rien n'est écrit chez
  Microsoft.
- **Tickets automatiques des vulnérabilités détectées sur les ordinateurs** (issue #1410).
  Avec la création automatique des tickets du parc activée, la tâche planifiée des vulnérabilités
  du parc crée, avec les mêmes seuils (KEV, CVSS, EPSS) et le même plafond par passage, un ticket
  par CVE et par entité qui lie les ordinateurs touchés (SentinelOne et Defender for Endpoint). Un
  ordinateur touché plus tard rejoint le ticket encore ouvert, avec un suivi. Pas de second ticket
  pour une CVE qui a déjà un ticket ouvert de la veille (par logiciel ou par CVE, #1266).
- Les scores EPSS des CVE détectées sur les ordinateurs sont désormais lus avec ceux de la veille.
- Table `glpi_plugin_grcmanager_defendervulnerabilities` (dernière lecture des vulnérabilités de
  Defender) et colonne `is_auto_ticket` de `glpi_plugin_grcmanager_endpointvulnerabilities`, créées
  à l'installation et à la mise à jour, supprimées à la désinstallation.

- **Matrice des responsabilités complétée** (issue #1413, article 5.3 et mesure A.5.2). Douze
  activités s'ajoutent à la liste proposée par défaut, pour une matrice SMSI type : périmètre du
  SMSI (4.3), déclaration d'applicabilité (6.1.3), programme d'audit interne (9.2.2), documents et
  enregistrements (7.5), non-conformités et actions correctives (10.1, 10.2), veille légale et
  normative (4.1, 4.2), arrivées et départs (A.6.1, A.6.5), classification des informations
  (A.5.12, A.5.13), notification des violations de données (RGPD art. 33 et 34), communication de
  crise et externe (7.4), tests d'intrusion (A.5.36, A.8.8) et incidents de sécurité physique (A.7).
  L'indicateur « sensible » (séparation des tâches) est posé sur la déclaration d'applicabilité, les
  actions correctives et les tests d'intrusion.
- Une activité référence désormais les **exigences des articles 4 à 10** (« 5.3 », « 9.2.2 ») et des
  **articles du RGPD**, à côté des mesures de l'Annexe A : liste de choix groupée sur la fiche,
  badges distincts dans la matrice (lien vers l'exigence ou la mesure de la SoA) et dans le PDF.
- Mise à jour : les nouvelles activités sont proposées une seule fois aux installations existantes,
  sans doublon ; les activités présentes ne sont jamais modifiées et une activité supprimée ne
  revient pas (clés déjà proposées gardées dans la configuration du plugin).

- **Prise de connaissance des responsabilités** (issue #1414, clause 5.3 : responsabilités
  attribuées **et communiquées**). Chaque utilisateur affecté à une activité de la matrice des
  responsabilités, directement ou par un groupe, trouve dans « Mon espace GRC » la tâche « Prendre
  connaissance de mes responsabilités » et le bloc « Mes responsabilités dans le SMSI » : ses
  activités, ses rôles et le groupe par lequel il les tient. Il confirme d'une case à cocher, sans
  aucun droit sur le plugin ; il ne voit et ne confirme que ses propres affectations et ne modifie
  rien de la matrice.
- Chaque confirmation est conservée : qui, quand, et la version confirmée de ses affectations
  (empreinte et copie). Une activité ajoutée ou retirée, ou un rôle changé, redemande une prise de
  connaissance ; les nouvelles activités sont signalées.
- Matrice et PDF : taux de prise de connaissance (badge coloré) et liste des personnes en attente
  ou à reconfirmer, sur les activités des entités de la session. Relance facultative par un bouton
  de la matrice, avec la notification « Responsabilités à confirmer », **créée désactivée**.

- **Approbation de la matrice des responsabilités par la direction** (issue #1415, clauses 5.3, 7.5
  et 9.3). Nouvelle page **Approbation de la matrice** dans « Organisation du SMSI », juste après la
  matrice : une révision fige la matrice (activités, et qui réalise, approuve, est consulté ou
  informé) avec son empreinte, son auteur, sa date et son motif, puis la soumet aux approbateurs
  choisis, sur le modèle des versions de la SoA. L'auteur ne peut pas s'approuver lui-même ; un refus
  suffit à refuser la version. Les approbateurs, même sans droit sur le plugin, répondent depuis cette
  page, annoncée dans « Mon espace GRC ». Chaque version se lit en PDF figé.
- **Historique des révisions** : date, auteur, motif, statut, réponses des approbateurs et
  activités ou affectations ajoutées ou retirées depuis la version approuvée.
- **Revue annuelle** : date de la prochaine revue (un an par défaut), badge « Revue en retard » ou
  « Revue prévue » sur la matrice, tâche dans « Mon espace GRC » pour l'auteur de la dernière version
  approuvée, et « Revue proposée » quand la matrice a changé ou que des alertes d'organisation
  apparaissent (utilisateur désactivé, groupe sans membre actif, activité sans approbateur). Rien
  n'est modifié automatiquement.
- **Revue de direction** : le dossier préparatoire a une section « Matrice des responsabilités »
  (version approuvée, changements, échéance de revue, alertes, taux de prise de connaissance).
- **Export tableur** de la matrice (CSV, cellules protégées contre l'injection de formule), en plus
  du PDF ; le PDF de la matrice indique la version approuvée et la prochaine revue.

- **Formations : confidentialité des résultats** (issue #1426, RGPD et mesure A.6.3).
  - **Seuil minimal de répondants**, réglable dans Configuration > Plugins > GRC Manager, onglet
    « Personnes et politiques » (5 par défaut, de 1 à 100). En dessous, les taux de réussite d'une
    session, d'une formation ou d'un cycle et les statistiques par question sont remplacés par
    « Pas assez de répondants pour afficher un taux » : fiche et onglet « Sessions » des
    formations, page « Statistiques par question » et son export CSV, rapport PDF de session,
    cartes « Taux de réussite » du tableau de bord (une session sous le seuil n'apparaît pas dans le
    graphique par session). Une question posée à moins de personnes que le seuil est masquée aussi.
  - **Droit distinct « Lire les résultats nominatifs »** (Administration > Profils, onglet GRC
    Manager). Sans lui, la note et le résultat de chaque participant ne s'affichent ni sur la fiche
    de la formation, ni dans l'onglet « Copies de quiz », ni dans le PDF de session (la feuille
    d'émargement reste), et la session de rattrapage n'est pas proposée ; enregistrer la fiche ne
    modifie pas les résultats déjà saisis. Chacun voit toujours ses propres résultats dans « Mes
    formations » et « Mon espace GRC ». À la mise à jour, les profils qui lisent les formations
    reçoivent ce droit : personne ne perd de fonction.

- Politiques à blocs conditionnels (#1429) : conditions « module activé » (page de confiance,
  circuit d'approbation des politiques, évaluation de la posture externe des fournisseurs, etc.) et
  « entité », avec ou sans ses sous-entités. Une politique de l'entité racine remet à chaque lecteur
  le texte de son entité active ; le texte figé à l'approbation garde ces paragraphes pour les
  résoudre à la lecture.
- Aperçu en direct des blocs conditionnels pendant la saisie, sans enregistrer, pour une entité
  choisie.
- PDF de la demande d'approbation : paragraphes réservés à une entité encadrés et nommés, nombre de
  blocs masqués par leur condition noté en pied de document.

- **OSCAL : catalogues et profils en XML et YAML, profils imbriqués** (issue #1432, suite de #1369
  et #1382).
  - L'import d'un catalogue et l'application d'un profil lisent les trois formats officiels d'OSCAL
    1.2.3 (JSON, XML, YAML), reconnus d'après le contenu du fichier, avec la même validation et les
    mêmes messages : schéma XSD officiel du NIST pour le XML (copié dans `resources/oscal/v1.2.3`),
    schéma JSON pour le JSON et le YAML. Un même catalogue donne les mêmes exigences dans les trois
    formats.
  - XML lu sans DOCTYPE ni entités (protection contre les entités externes, XXE) et sans accès
    réseau.
  - Profil qui importe d'autres profils : ils s'envoient ensemble dans le même champ (10 fichiers au
    plus), reconnus par leur nom de fichier ou par une ressource de l'annexe (`#uuid`), même publiés
    dans un autre format. Le profil importé est résolu d'abord ; le profil qui l'importe ne retient
    que parmi ses mesures, et ses réglages de paramètres remplacent ceux du profil importé. Boucles
    refusées, 8 niveaux au plus. Aucune adresse citée n'est ouverte : le catalogue est le référentiel
    choisi. L'aperçu montre ce que désigne chaque import.
  - Nouvelle dépendance `symfony/yaml` (lecture du YAML), absente de GLPI 11 et de GLPI 12.

- **Assistant IA (MCP) : audits, fournisseurs et continuité** (issue #1433). Le serveur MCP en
  lecture seule répond aussi sur le programme d'audit pluriannuel, les audits planifiés et réalisés,
  les constats et non-conformités avec leurs actions correctives et leur échéance, les fournisseurs
  suivis (criticité, dernière évaluation, prochaine revue, posture externe), les analyses d'impact
  (DMIA, RTO, RPO, tests de reprise et leur résultat) et les plans de continuité et de reprise (statut,
  revue, tests et exercices, manques). Chaque nouvel outil déclare son schéma de sortie. Les mêmes
  données sont proposées en **ressources MCP** (`grcmanager://audits/programme`,
  `grcmanager://audits/{id}`, `grcmanager://suppliers/{id}`, etc.) pour les assistants qui les lisent.
  Mêmes règles que le premier lot : droits GLPI et entités de l'utilisateur du jeton, listes paginées,
  aucune écriture, lecture de chaque ressource inscrite dans **Administration > Journaux**. Trois
  nouvelles cases dans **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
  **Assistant IA (MCP)** ; un réglage déjà enregistré ne les coche pas d'office.

- **Tests automatiques d'une mesure** (issue #1440, clause 9.1, A.5.36) : nouvel onglet « Tests
  automatiques » sur chaque mesure de l'Annexe A. Un test lit un indicateur de risque (KRI) déjà
  relevé par GRC (recherche enregistrée de GLPI, donnée d'un connecteur ou saisie) et échoue quand
  l'indicateur est au rouge, à l'orange ou au rouge, ou quand sa valeur atteint un seuil propre au
  test.
  - Relevé quotidien par l'action automatique « controlautotest » (l'indicateur est relevé d'abord
    s'il ne l'a pas été dans la journée) ; un résultat par jour, réussi, en échec ou non mesuré,
    conservé avec la valeur et la condition appliquée : preuve de surveillance de la mesure.
  - Échec : notification « Test automatique d'une mesure en échec » au responsable du plan de test,
    puis « ... toujours en échec » au groupe RSSI après N jours (7 par défaut, réglable dans l'onglet
    « Mesures, audits et preuves » de la configuration, 0 : jamais).
  - Aucune correction automatique : ticket (groupe RSSI, catégorie sécurité) et non-conformité
    (rattachée à la mesure, visible dans « Ce qui bloque cette mesure ») seulement sur clic.
  - Droits : aucune recherche enregistrée n'est exécutée par le test lui-même, il lit la valeur
    relevée par le KRI avec les droits de la personne qui l'a choisie ; créer ou régler un test exige
    de pouvoir modifier la mesure et voir l'indicateur ; la valeur n'est montrée qu'à qui voit
    l'indicateur.

- **Connecteur ESET PROTECT en lecture seule** (issue #850, mesures A.8.7, A.8.16, A.5.25 et A.5.26), par ESET Connect, sur le modèle de SentinelOne et Sophos Central. Réglage dans Configuration > Plugins > GRC Manager > Connecteurs (région de la console, adresse e-mail et mot de passe d'un utilisateur API dédié avec « Integrations », mot de passe chiffré par GLPI ; tableau des prérequis et « Tester la connexion »). Toutes les heures si on l'active (désactivé par défaut) : les ordinateurs gérés sont rapprochés de ceux de GLPI (numéro de série du BIOS, puis nom exact) avec leur état de fonctionnement, leur inscription, les composants ESET déployés et la dernière synchronisation ; les détections (hors informatives, vulnérabilités et correctifs) sont **proposées** comme incidents dans Assistance > Incidents de sécurité > Import des alertes EDR, jamais créées toutes seules. Couverture du parc, postes signalés par ESET et appareils non gérés en preuve sur les mesures A.8.7 et A.8.16, dans les blocages des mesures, et source « Protection du poste (ESET PROTECT) » de l'onglet Sécurité 360° de l'ordinateur. Rien n'est jamais envoyé à ESET (ni tâche, ni isolement, ni détection résolue). Écrit d'après la documentation publique d'ESET Connect (help.eset.com/eset_connect).

- **État des services : retour automatique au vert quand le Problème lié est résolu** (issue #862,
  dernier lot, mesures A.5.24 et A.5.26). Nouveau réglage **Repasser un service en opérationnel
  quand son Problème lié est résolu** (désactivé par défaut) dans le bloc **État des services** de
  l'onglet **Risques et incidents** de la configuration. Activé, la résolution ou la clôture du
  Problème GLPI lié à un service affiché le repasse aussitôt en **Opérationnel** (message vidé,
  Problème gardé pour l'historique), le bandeau de l'interface simplifiée disparaît et les abonnés
  (#1398) reçoivent la notification GLPI **Changement d'état d'un service**, par la file d'attente
  des courriels de GLPI, sans aucun envoi externe. Un service déjà opérationnel n'est pas touché ;
  un Problème rouvert puis résolu à nouveau joue de nouveau. L'historique et la colonne « Depuis »
  de **Assistance > Crise et continuité > État des services** marquent ce changement d'un badge
  **Automatique**, avec la personne qui a résolu le Problème. Désactivé, la page continue de
  proposer **Repasser en opérationnel** en un clic. Migration : colonne `is_automatic` ajoutée à
  l'historique des états.

### Fixed

- **Accessibilité de la rubrique « Pilotage »** (issue #1066, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : tableau de bord du SMSI et ses vues (dont la consolidation par périmètre), score
  de maturité, campagnes de maturité par mesure et leurs onglets, contrôles de cohérence, préparation
  à la certification, ainsi que le journal d'audit des incidents de sécurité.
  - Ordre des titres : cartes de `h3` à `h2` sous le titre de la page (apparence inchangée).
  - Graphiques : alternative textuelle des graphiques du score de maturité (taux par thème, tendance
    mensuelle), des écarts d'une campagne (niveaux actuel et cible par thème) et de la tendance des
    contrôles de cohérence ; jauge décorative masquée, le score restant écrit en clair.
  - Chiffres nommés pour les lecteurs d'écran : nombre d'écarts et évolution depuis le mois
    précédent de chaque règle de cohérence, compteurs des étapes de chaque phase de la préparation.
  - Thème clair : boutons « contour » (« Créer l'action », liens des étapes de la préparation,
    « Vérifier l'intégrité ») assombris dans leur teinte ; badge du niveau de maturité et nombre
    d'écarts d'une règle sur des teintes plus foncées ; textes verts, rouges et orange plus contrastés.
  - Thème sombre : textes de couleur (pénalités du score, évolutions), aides et bouton « Ajouter » du
    formulaire d'une campagne, case « Sous-entités » éclaircis ou contrastés.
  - Tableau de bord : texte des cartes « liste » du plugin (notifications réglementaires à suivre)
    foncé sur leur fond clair.
  - Focus clavier net sur les boutons, liens, champs et sections dépliables ; couleur de survol des
    liens lisible.

- **Accessibilité de la rubrique « Mon espace »** (issue #1067, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : « Mon espace GRC », « Mes demandes de preuves » et « Signaler un risque ».
  - Les titres des cartes passent en `h2`, juste sous le titre `h1` de la page, et le sous-titre
    « Documents de cette demande » en `h3` : la hiérarchie des titres est continue, sans changement
    d'apparence.
  - Thème clair : sur une ligne en retard (fond rouge pâle), la date d'échéance est écrite en rouge
    foncé, lisible (au moins 4,5:1), au lieu du rouge vif de Tabler qui passait sous ce seuil.
  - Thème sombre : les lignes de tableau « en retard » gardaient le texte foncé du thème clair sur
    un fond rouge sombre (1,3:1) ; texte clair et date en rouge pâle (au moins 7:1).
  - Focus clavier net (contour de 2 px) sur les boutons, liens et champs de ces pages, en clair
    comme en sombre.
  - « Mes demandes de preuves » : boutons « Ajouter » en contour gris (texte lisible), au lieu du
    contour de la couleur principale, trop pâle avec certaines palettes claires (jaune d'auror).
  - Interface simplifiée : ces pages ont elles aussi leur titre `h1` (lu par les lecteurs d'écran).
  - Bouton « Retirer » d'une pièce (icône seule) : nom lu par les lecteurs d'écran, avec le nom
    du document.
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre les trois pages et
    vérifie le contraste de tout le contenu de leurs cartes.

- **Accessibilité de la rubrique « Gouvernance »** (issue #1068, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : exigences du SMSI, contexte, matrice des responsabilités, compétences et
  fonctions, politiques, modèles et procédures, formations, objectifs, revues de direction,
  dérogations et décisions déléguées, avec leurs fiches et leurs onglets.
  - Titres continus : les cartes des pages et des onglets passent en `h2` juste sous le titre `h1`
    de la page ou de la fiche, leurs sous-titres en `h3` ; les titres de section des formulaires
    passent aussi en `h2`. Apparence inchangée.
  - Thème clair : avec la palette par défaut de GLPI (primaire jaune pâle), les boutons « contour »
    (téléchargement PDF, ajout d'une procédure, préparation d'une session...) écrivaient leur texte
    à 1,5:1 ; texte dans la même teinte assombrie, au moins 4,5:1. Bouton orange « Répondre » du
    contexte en texte foncé.
  - Thème sombre : aides des formulaires, en-têtes de tableau et liens des fiches de la rubrique
    lisibles (les corrections communes de #1076 s'y appliquent désormais) ; alertes rouges et
    orange de la matrice des responsabilités éclaircies ; bouton « Ouvrir un nouveau cycle » de
    formation assombri.
  - Colonnes d'actions avec un en-tête lu par les lecteurs d'écran ; bouton de dépôt d'une copie
    de quiz (icône seule) nommé.
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre sept pages de la
    rubrique et vérifie le contraste de leurs cartes et de leurs boutons.

- **Accessibilité de la rubrique « Risques »** (issue #1069, suite de #663, niveau AA du RGAA 4.1 et
  des WCAG 2.2).
  - Cartographie des risques : le niveau de chaque case (faible, moyen, élevé, critique) est écrit en
    toutes lettres sous le nombre de risques, lisible sans la couleur ; chaque case annonce aux
    lecteurs d'écran le nombre de risques, la probabilité, l'impact et le niveau ; en-têtes de
    lignes et de colonnes reliés aux cases.
  - Ordre des titres : sous le titre de la page, les cartes commencent au niveau 2 (import et
    export, signalements à trier, appétence, applications approuvées, effet domino, trajectoire du
    registre, historique d'un indicateur, plan de traitement, sections des fiches risque et
    dérogation), apparence inchangée.
  - Contrastes en thème clair : boutons « contour » jaunes ou orange de la palette par défaut de
    GLPI et boutons pleins « Accepter » et « Relier » de la file des signalements assombris dans la
    même teinte (au moins 4,5:1).
  - Contrastes en thème sombre : aides des champs, cases à cocher et boutons des fiches (risque,
    dérogation, risque fournisseur, indicateur, processus métier, étude EBIOS RM, modèle de
    questionnaire) éclaircis comme le reste du plugin ; textes d'avertissement des applications
    approuvées lisibles.
  - Focus clavier net sur les boutons, liens, champs et cases de la cartographie.
  - Contrôle en CI : neuf pages de la rubrique ajoutées au test axe-core, contraste vérifié sur tout
    leur contenu, en clair et en sombre, et ordre des titres contrôlé.

- **Accessibilité de la rubrique « Mesures et SoA »** (issue #1070, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : référentiels, cadrage, approbation et import CSV de la SoA, couverture par les
  politiques, mesures bloquées, évaluation par référentiel, registres ReCyF, ACN, DL 125 et DORA,
  référentiels personnalisés, fiches des mesures et des exigences.
  - Les titres des cartes passent en `h2`, juste sous le titre `h1` de la page, et leurs sous-titres
    en `h3` : la hiérarchie des titres est continue, sans changement d'apparence.
  - Thème clair : les boutons « contour » primaires restaient écrits dans la couleur primaire de la
    palette, illisible quand elle est pâle (jaune de la palette par défaut, 1,5:1) ; même teinte
    assombrie (au moins 4,5:1). Le bouton « Supprimer le référentiel » (contour rouge) et le bouton
    « Activer » (vert plein) passent aussi au-dessus de 4,5:1, ce dernier dans tous les thèmes.
  - Thème sombre : libellés obligatoires et messages d'erreur en rouge éclairci (registre DORA).
  - Codes de mesures cliquables des tableaux de correspondance : cibles d'au moins 24 px.
  - Champs « Filtrer… » des référentiels nommés pour les lecteurs d'écran (« Filtrer : <référentiel> »).
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre les pages de la
    rubrique, le contraste de tout leur contenu et la taille des cibles.

- **Accessibilité de la rubrique « Audits et amélioration »** (issue #1071, suite de #663, niveau AA
  du RGAA 4.1 et des WCAG 2.2) : programme d'audit, couverture, plan et constats de l'organisme de
  certification, préparation à la certification, audit de conformité technique, stock des écarts,
  dossier de preuves, fiches audit, non-conformité, revue de direction et objectif, et leurs onglets.
  - Ordre des titres : cartes de `h3` à `h2` sous le titre de la page, sous-titres en `h3` (apparence
    inchangée) ; section « Réponse à l'organisme de certification » de la fiche non-conformité au
    niveau 2 ; colonnes sans titre du stock des écarts nommées pour les lecteurs d'écran.
  - Thème clair : boutons « contour » et « fantôme » (Planifier, Enregistrer, Importer, Relancer,
    Exporter, Archiver comme preuve) assombris dans leur teinte, la palette par défaut les rendant
    illisibles sur blanc ; bouton « Accepter » d'une preuve plus foncé ; en-tête de l'année en cours
    lisible.
  - Thème sombre : avertissements de la revue de direction éclaircis, pastilles des étapes de la
    préparation à la certification gardées lisibles, règles communes du thème sombre appliquées aux
    onglets des fiches.
  - Focus clavier net sur les boutons, liens et champs de la rubrique.

- **Accessibilité de la rubrique « Réglementaire et vie privée »** (issue #1072, suite de #663, niveau
  AA du RGAA 4.1 et des WCAG 2.2) : registre des traitements, demandes d'exercice des droits,
  violations de données, transferts hors EEE, sous-traitants ultérieurs, contacts officiels,
  obligations et calendrier de conformité, expositions à des fuites, et leurs fiches.
  - Ordre des titres : sous le titre de la page, les cartes et les sections des fiches commencent au
    niveau 2 (fiches traitement, violation de données, demande d'exercice des droits, évaluation de
    transfert, sous-traitant ultérieur ; points à traiter des transferts ; mois du calendrier),
    apparence inchangée.
  - Contrastes en thème clair : boutons « contour » jaunes, orange ou rouges de la palette par défaut
    de GLPI assombris dans la même teinte (« Imprimer le registre », « Créer un ticket de suivi »,
    « Mettre à la corbeille »...) ; champs en lecture seule des expositions à des fuites écrits dans
    la couleur du texte.
  - Contrastes en thème sombre : aides des champs, cases à cocher et boutons des fiches éclaircis
    comme le reste du plugin ; points à compléter d'une violation de données et « À vérifier » des
    contacts officiels lisibles ; filtre actif du calendrier de conformité plus contrasté.
  - Calendrier de conformité : le filtre actif (« Toutes les échéances » ou « Mes échéances ») est
    annoncé aux lecteurs d'écran, et le bouton « Copier » du lien d'abonnement a un nom.
  - Focus clavier net sur les boutons, liens et champs de la rubrique, en clair comme en sombre.
  - Contrôle en CI : dix-sept pages de la rubrique ajoutées au test axe-core, contraste vérifié sur
    tout leur contenu, en clair et en sombre, et ordre des titres contrôlé hors formulaires génériques
    (en-tête et sections fixés par GLPI 11).

- **Accessibilité de la rubrique « Personnes et accès »** (issue #1073, suite de #663, niveau AA du
  RGAA 4.1 et des WCAG 2.2) : revues des accès (campagnes, « Mes revues d'accès », comptes des
  contrôleurs de serveurs et des plateformes de conteneurs), revues périodiques, hygiène des comptes,
  couverture MFA, partages de fichiers, audit de l'Active Directory, conformité du personnel
  (arrivées et départs), formations, questionnaires et statistiques par question, hameçonnage,
  fonctions et compétences, fuites de données.
  - Ordre des titres : cartes de `h3` ou `h4` à `h2` sous le titre de la page, sous-titres en `h3`
    (apparence inchangée) ; sections des fiches fonction, compétence et campagne d'hameçonnage au
    niveau 2 ; colonnes sans titre nommées pour les lecteurs d'écran.
  - Thème clair : boutons « contour » et « fantôme » (Rapport PDF, Préremplir avec les suggestions,
    Avertir le responsable, Créer le risque, Statistiques par question) assombris dans leur teinte,
    la palette par défaut les rendant illisibles sur blanc ; boutons « Clore la revue » et
    « Activer » sur un vert plus foncé ; « Proposer une formation de rattrapage » écrit en noir ;
    champs en lecture seule d'une exposition à une fuite opaques.
  - Thème sombre : textes de couleur hors badges éclaircis, encadré des règles de suggestion d'une
    revue des accès lisible, bouton « Ouvrir un nouveau cycle » plus contrasté ; règles communes du
    thème sombre appliquées aux formulaires et aux onglets des fiches.
  - Questionnaires : la règle des questions à plusieurs réponses est lue avec la question, cases à
    cocher et boutons de décision d'une revue des accès entourés d'un focus clavier net ; groupe des
    décisions de chaque compte nommé, tableau des comptes à revoir joignable au clavier ; boutons
    d'envoi et de retrait d'une copie de questionnaire nommés.

- **Accessibilité de la rubrique « Parc et sécurité technique »** (issue #1074, suite de #663, niveau
  AA du RGAA 4.1 et des WCAG 2.2) : page d'accueil de Parc > Sécurité du parc et ses écrans
  (vulnérabilités du parc, logiciels à surveiller, fin de vie, correctifs, licences, contrôles
  techniques, conformité de configuration et des postes, cloud, chiffrement, journalisation,
  supervision, sauvegardes, messagerie, surface d'attaque, flux réseau, sécurité physique,
  développement et code), import EDR, fiches et onglets de fiche (Sécurité 360°...).
  - Ordre des titres : sous le titre de la page, les cartes commencent au niveau 2 et les sections
    des fiches (flux réseau, évaluation de sécurité physique) aussi, apparence inchangée.
  - En-têtes de tableau : colonnes d'actions et colonnes d'icônes (chiffrement des disques) nommées
    pour les lecteurs d'écran ; colonne d'état de l'aperçu d'import des flux titrée.
  - Contrastes en thème clair : boutons « contour » jaunes, orange, rouges et verts de la palette
    par défaut de GLPI assombris dans la même teinte, bouton « Surveiller » et chiffres clés verts,
    orange ou rouges lisibles ; badge GitHub de la sécurité du code plus contrasté.
  - Contrastes en thème sombre : messages rouges (« En panne depuis... », serveur injoignable),
    aides des champs, boutons des fiches et case « Sous-entités » éclaircis.
  - Focus clavier net sur les boutons, liens et champs de la rubrique, en clair comme en sombre ;
    liens survolés lisibles (la couleur de survol de GLPI est trop pâle).
  - Plus de lien vide pour un modèle de matériel sans nom (fin de vie constructeur).
  - Contrôle en CI : vingt-six pages de la rubrique ajoutées au test axe-core, contraste vérifié
    sur tout leur contenu, en clair et en sombre, et ordre des titres contrôlé.

- **Accessibilité de la rubrique « Assistance : incidents de sécurité et crise »** (issue #1075, suite
  de #663, niveau AA du RGAA 4.1 et des WCAG 2.2) : accueil « Crise et continuité », scénarios et
  exercices de crise, salle de crise et bilan d'exercice, programme des tests de reprise, état des
  services, modèles de messages de crise, procédures de remédiation et onglets de la fiche d'un
  incident de sécurité (classification, remédiation, communication de crise, cellule de crise,
  rapport post-incident, MITRE ATT&CK, journal des actions, contacts officiels, effet domino).
  - Ordre des titres : cartes et sections de `h3` ou `h4` à `h2` sous le titre de la page, sous-titres
    en `h3` (apparence inchangée) ; sections de la fiche d'un scénario de crise au niveau 2 ;
    colonnes d'actions de la salle de crise et du bilan nommées pour les lecteurs d'écran.
  - Thème clair : boutons « contour » (Rapport PDF, Ajouter les scénarios types, Changer l'état,
    Marquer la liste comme revue, Ajouter) assombris dans leur teinte ; boutons « Valider le
    bilan », « Lancer l'exercice » et « Activer la cellule de crise » sur un vert ou un rouge plus
    foncé ; textes verts, rouges et orange plus contrastés ; pastilles de la phase en cours et des
    tactiques MITRE ATT&CK observées plus foncées.
  - Thème sombre : textes de couleur, libellés des champs de la fiche d'un incident, aides des
    formulaires et boutons pleins éclaircis ou contrastés.
  - Focus clavier net sur les boutons, liens et champs ; liens des aides soulignés ; lien PDF du
    journal des actions annoncé comme indisponible quand le journal est vide ; chaîne d'attaque MITRE
    ATT&CK conforme à ARIA (éléments de liste).

## [2.107.0] - 2026-12-09

### Added

- **Prérequis SentinelOne à l'écran de réglage** (issue #1084). Le bloc « Connecteur SentinelOne » (Configuration > Plugins > GRC Manager > Connecteurs) explique en langage simple comment créer l'utilisateur de service, liste chaque lecture (ordinateurs, menaces, alertes, vulnérabilités) avec le droit du rôle SentinelOne qu'elle exige, et, après « Tester la connexion », l'état de chacune : lisible, droit absent, non proposé par la console (contrat) ou vérification impossible.

- **Liste des actions de traitement des risques** (issue #1198, clauses 6.1.3 et 8.3), dans
  « Risques » (groupe « Registre ») : toutes les actions des plans de traitement de vos entités, avec
  leur risque, leur responsable, leur échéance et leur statut, filtrables comme toute liste de GLPI.
  Lecture seule : une action s'ouvre sur la fiche de son risque, où elle se modifie. Le chiffre
  « Actions de traitement en retard » du tableau de bord y mène, filtré sur les actions en retard.
- **Rapport au comité des risques : chiffres cliquables** (issue #1198, clause 9.3). Pour le
  trimestre en cours, chaque chiffre (risques ouverts, par niveau, identifiés pendant le trimestre,
  actions en retard, cases de la carte des risques, pour les risques SI comme pour les risques
  fournisseurs) ouvre la liste exacte qu'il compte, limitée à l'entité du rapport et à ses
  sous-entités. Il faut pour cela afficher l'entité active avec ses sous-entités (le rapport le
  rappelle sinon). Le nom de chaque KRI ouvre sa fiche.

- **Vulnérabilités du parc : tickets regroupés par CVE, au choix** (issue #1266, étape 2, mesure
  A.8.8). Nouveau réglage « Regrouper les tickets » dans les tickets des vulnérabilités du parc :
  **par logiciel** (comportement actuel, par défaut) ou **par vulnérabilité (CVE)**. Par CVE, chaque
  couple CVE et produit du catalogue au-delà des seuils reçoit son ticket, par exemple
  « CVE-2026-0001 (CVSS 9.8, KEV) : Produit, 3 machine(s) », avec la description NVD, les liens de
  correctif, l'échéance de correction (#601) et les seules machines touchées par cette CVE, liées
  comme en #702. Mêmes seuils, même plafond par passage (les plus graves d'abord) et mêmes suivis
  (plus de machines, devenue KEV, machines liées, plus aucune machine vulnérable). Jamais deux
  tickets pour la même CVE quand le regroupement change : une CVE déjà signalée dans le ticket
  ouvert de son logiciel n'a pas de ticket par CVE, et une CVE qui a son ticket par CVE ouvert ne
  justifie pas un ticket par logiciel. Les tickets ouverts gardent leurs suivis jusqu'à leur
  clôture. La page des vulnérabilités du parc montre le ticket de la CVE sur sa ligne.
- Table `glpi_plugin_grcmanager_parkcveticketcves` (un ticket par CVE et par produit), créée à
  l'installation et à la mise à jour, supprimée à la désinstallation.

- **Application d'un profil OSCAL à un référentiel personnalisé** (issue #1382, suite de #1369).
  Un profil OSCAL 1.2.3 (JSON), par exemple une ligne de base NIST SP 800-53 LOW, MODERATE ou HIGH,
  s'applique au référentiel importé depuis son catalogue : onglet **Référentiels** de la
  configuration, bloc **Appliquer un profil OSCAL**. Le profil est contrôlé par rapport au schéma
  officiel du NIST, puis un aperçu montre les mesures retenues, les mesures exclues proposées « non
  applicables » (justification à écrire), les paramètres fixés et ce qui est ignoré (mesures absentes
  du référentiel, modifications de texte). Rien n'est enregistré avant la confirmation ; l'application
  est tracée dans le journal d'audit. Un statut déjà évalué ou une justification déjà écrite ne sont
  jamais remplacés. La fiche du référentiel affiche le profil appliqué, la sélection et les paramètres
  de chaque exigence.
- L'import d'un catalogue OSCAL garde désormais l'identifiant OSCAL de chaque mesure, de sa mesure
  parente et de ses paramètres ; un profil envoyé par erreur à la place d'un catalogue est reconnu.

- **Rapport PDF EBIOS RM : données métier de chaque valeur métier** (issue #1383, suite de #1372).
  L'atelier 1 du rapport cite, sous chaque valeur métier, les données métier reliées avec leur
  classification (confidentialité, intégrité, disponibilité) et l'indication « contient des données
  personnelles ». Les droits du lecteur sont respectés : une donnée qu'il ne peut pas consulter
  (droit de la continuité ou entité) n'est jamais nommée, seulement comptée.

- **Formations : plusieurs bonnes réponses par question et statistiques par question** (issue #1384,
  suite de la banque de questions #883, mesure A.6.3). Une question de la banque peut avoir plusieurs
  bonnes réponses (« 1, 3 ») : le participant coche alors des cases, et la question n'est réussie
  qu'avec toutes les bonnes réponses et aucune mauvaise, règle affichée à l'auteur et au participant.
  Les questions existantes gardent leur unique bonne réponse. Nouvelle page **Statistiques par
  question**, ouverte depuis l'onglet **Banque de questions** (bouton général et lien sur chaque
  question) : taux de réussite par question avec un badge de couleur (bien comprise, à renforcer,
  mal comprise), réponses fausses les plus choisies, questions jamais posées, filtres par période
  d'envoi, entité et session ou cycle, export CSV. Seuls des totaux sont affichés : ni nom, ni réponse
  d'une personne.

- **Conformité des postes lue dans Microsoft Intune et Microsoft Defender for Endpoint** (issue #839,
  mesures A.8.1, A.8.7, A.8.8 et A.8.24), en lecture seule. Nouvel onglet **Parc > Sécurité du
  parc > Conformité des postes** (groupe Durcissement) : état de conformité Intune (`complianceState`),
  chiffrement (`isEncrypted`), dernière synchronisation, et pour Defender for Endpoint l'état du
  capteur, le niveau d'exposition et les vulnérabilités par machine (gravité, CVE). Chaque appareil
  est rapproché d'un ordinateur GLPI par son numéro de série, puis par son nom ; une machine Defender
  aussi par l'appareil Entra ID d'Intune. Les ordinateurs GLPI inconnus d'Intune ou de Defender sont
  listés comme non gérés. Source de la vue sécurité 360° des ordinateurs, trois indicateurs de risque,
  une carte du tableau de bord et une preuve sur les mesures A.8.1, A.8.7, A.8.8 et A.8.24. Même
  application Entra ID que la couverture MFA : deux cases à cocher dans le bloc Microsoft Entra ID
  de l'onglet Connecteurs, prérequis (permissions `DeviceManagementManagedDevices.Read.All`,
  `Machine.Read.All`, `Vulnerability.Read.All`, licences) vérifiés par « Tester la connexion ». Tâche
  automatique quotidienne désactivée par défaut. Rien n'est jamais lancé ni modifié dans Intune ou
  Defender.

- **Connecteur Sophos Central en lecture seule** (issue #850, mesures A.8.7, A.8.16, A.5.25 et A.5.26), sur le modèle de SentinelOne. Réglage dans Configuration > Plugins > GRC Manager > Connecteurs (identifiant et secret du client d'API, chiffré par GLPI ; rôle « Service Principal Read-Only » ; tableau des prérequis et « Tester la connexion »). Toutes les heures si on l'active (désactivé par défaut) : les ordinateurs protégés sont rapprochés de ceux de GLPI (numéro de série, puis nom exact) avec leur santé, leur protection contre la falsification, la version de l'agent et le dernier contact ; les alertes de détection (logiciel malveillant, application indésirable, comportement suspect, alerte d'attaque critique, MDR, réputation, élément bloqué) sont **proposées** comme incidents dans Assistance > Incidents de sécurité > Import des alertes EDR, jamais créées toutes seules. Couverture du parc et postes en mauvaise santé en preuve sur les mesures A.8.7 et A.8.16, dans les blocages des mesures, et source « Protection du poste (Sophos Central) » de l'onglet Sécurité 360° de l'ordinateur. Rien n'est jamais envoyé à Sophos (ni isolement, ni analyse, ni acquittement). Écrit d'après la documentation publique de Sophos (developer.sophos.com).

- **État des services pour les utilisateurs pendant une panne** (issue #862, mesures A.5.24, A.5.26
  et A.5.30). Nouvel onglet **État des services** dans **Assistance > Crise et continuité** (groupe
  « Communiquer ») : pour chaque service affiché (processus métier de la BIA), un badge coloré
  **Opérationnel**, **Perturbé**, **Panne** ou **Maintenance**, un message court, l'heure et
  l'auteur du dernier changement, le **Problème GLPI** et l'incident de sécurité liés, et
  l'historique des changements d'état. Quand le Problème lié est résolu, la page **propose** de
  repasser le service en Opérationnel (rien n'est changé seul) ; les sondes Uptime Kuma liées au
  service suggèrent un état, la disponibilité Zabbix est affichée, sans jamais changer l'état sans
  confirmation. Les utilisateurs de l'interface simplifiée voient un **bandeau** sur leur page
  d'accueil, seulement pour les services de leurs entités qui ne sont pas opérationnels, avec le
  message « inutile d'ouvrir un ticket ». Réglages dans **Configuration > Plugins > GRC Manager**,
  onglet **Risques et incidents**, bloc **État des services** : activation (désactivée par défaut)
  et services affichés. L'onglet apparaît à la connexion suivante (menu gardé en session).

- **Assistant IA : serveur MCP en lecture seule, premier lot** (issue #876). Un assistant IA choisi
  par l'organisation peut lire, par le protocole MCP (spécification 2026-07-28, transport Streamable
  HTTP, versions 2025-03-26 à 2025-11-25 encore acceptées), les risques (liste filtrée et fiche), la
  conformité par référentiel et les mesures de la Déclaration d'applicabilité, les métadonnées des
  preuves (jamais les fichiers) et les incidents de sécurité (liste et fiche). Réglages dans
  **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc **Assistant IA (MCP)** :
  activation (désactivé par défaut), données exposées (incidents non exposés par défaut), appels par
  minute, validité des jetons, bouton **Tester**, aide pour connecter un assistant. Chaque utilisateur
  crée ses jetons personnels (affichés une seule fois, seule l'empreinte est gardée, expiration,
  révocation) ; l'administrateur voit et révoque tous les jetons. Chaque appel ouvre une session GLPI
  de l'utilisateur du jeton : droits, profil et entités appliqués par les classes existantes, aucune
  écriture possible. En-tête Origin vérifié, débit limité par jeton, échecs limités par adresse IP,
  jeton refusé dans l'adresse ; chaque appel et chaque refus sont inscrits dans **Administration >
  Journaux**.

- **Politiques à blocs conditionnels** (issue #882, mesure A.5.1). Un paragraphe d'une politique
  s'affiche ou se masque selon les référentiels activés (onglet Référentiels de la configuration) ou
  les connecteurs configurés (onglet Connecteurs). Sous la description de la politique, l'auteur
  choisit la condition dans une liste et clique sur **Insérer un bloc conditionnel**, sans connaître
  de syntaxe ; les repères `[[if ...]]` / `[[endif]]` forment une liste fermée, jamais évaluée comme
  du code. Un aperçu liste chaque bloc, affiché ou masqué, avec sa raison (référentiel désactivé,
  connecteur non configuré, condition inconnue, repère mal fermé) et le texte tel que les lecteurs le
  verront. Le texte rendu est celui du PDF soumis à l'approbation et de l'onglet **Mes politiques** ;
  il est figé à l'approbation : si un référentiel ou un connecteur change ensuite, la politique
  approuvée n'est pas modifiée en silence, l'onglet **Approbation** et la fiche signalent « Texte
  rendu changé depuis l'approbation ». Les modèles de politiques fournis en donnent des exemples
  (notification NIS2 et DORA, relevé des sauvegardes Veeam, MFA lue dans Entra ID, plateforme de
  journaux).

### Changed

- **Prérequis du connecteur Microsoft Graph visibles** (issue #1086). Dans Configuration > Plugins
  > GRC Manager > Connecteurs, le bloc Microsoft Entra ID liste chaque prérequis (à quoi il sert,
  permission à accorder, licence) ; « Tester la connexion » vérifie chacun et affiche son état :
  accordée, permission absente, licence absente.

- **Fiche de la donnée métier : 7 onglets au plus** (issue #1383). Les onglets « EBIOS RM » et
  « Registre des activités de traitement » sont regroupés dans un seul onglet **Usages (EBIOS RM,
  traitements)** à deux sections, chacune affichée selon son droit. Les actions relier et délier un
  traitement et le bouton « Marquer comme contenant des données personnelles » restent dans la
  section du registre ; les anciens liens vers l'onglet du registre restent servis.

- **Carte de revue des alertes EDR et tableau des prérequis communs** (issue #850) : SentinelOne et Sophos Central partagent le même écran de revue (cocher, créer les incidents, écarter, dernière lecture, postes sans ordinateur GLPI) et le même tableau « Avant de commencer » ; rien ne change pour SentinelOne.

### Fixed

- **Accessibilité, points communs à toutes les pages** (issue #1076, suite de #663, niveau AA du
  RGAA 4.1 et des WCAG 2.2).
  - Chaque page du plugin a un titre `h1` unique, au nom de la page, posé par l'en-tête commun
    (`Menu::header()`, ou `Menu::pageTitle()` pour la configuration et le changement de taille de
    la matrice) : masqué à l'écran, où le fil d'Ariane montre déjà ce nom, il est lu par les
    lecteurs d'écran. Les fiches gardent le `h1` de GLPI : le script commun retire le titre masqué
    quand l'en-tête de fiche de GLPI en apporte un, et en pose un à une page restée sans titre.
  - Thème sombre de GLPI (palettes darker, auror_dark, midnight) : textes secondaires, en-têtes de
    tableau, libellés de groupe des onglets de rubrique, boutons « secondaires », « contour » et
    « fantômes » éclaircis jusqu'à 4,5:1 au moins, dans la teinte de la palette ; avec la palette
    darker, liens éclaircis et texte des boutons principaux en blanc ; bouton « info » assombri.
    Écrans du plugin seulement.
  - Messages annoncés aux lecteurs d'écran : deux zones `role="status"` et `role="alert"` présentes
    dès le chargement de chaque page reçoivent les messages qu'un script fait apparaître (message
    caché puis révélé, comme « Copié » dans la communication de crise ou le résultat du
    préremplissage de la revue des accès) et, après la saisie dans un filtre (référentiels, registres
    ACN, DL 125, RECYF, MITRE ATLAS, exigences d'un référentiel personnalisé), le nombre de lignes
    encore affichées.
  - Contrôle de non-régression : le parcours des pages échoue sur toute page sans `h1` ou avec
    plusieurs ; le test axe-core vérifie aussi, en thème sombre, le contraste des textes
    secondaires, en-têtes de tableau, boutons, liens et onglets des rubriques.

- **Connecteur SentinelOne conforme à la spécification publiée de l'API** (issue #1084, mesures A.8.7 et A.8.16). Les alertes des règles de détection (STAR) ne lisent plus de champs absents des réponses de l'API : la criticité vient de la règle, la date de l'alerte elle-même, le fichier visé du processus cible, et l'ordinateur est retrouvé par l'UUID de l'agent (une alerte ne donne pas son identifiant). Les alertes ne portent pas de tactique ni de technique MITRE ATT&CK : ces champs restent vides, à compléter sur l'incident ; les menaces, elles, les portent toujours. Les alertes sont triées par la colonne que l'API accepte, ce qui évite un refus de la console. Les vulnérabilités applicatives lisent seulement les champs documentés : le score NVD est utilisé quand le score de base manque (offre Singularity Vulnerability Management) et une vulnérabilité disparue du poste n'est plus importée. Le lien vers la console ouvre la console elle-même, l'adresse d'une page précise n'étant pas documentée.

- **Connecteur Microsoft Graph conforme à la documentation officielle** (issue #1086, mesures A.5.15
  et A.8.5). Les sites SharePoint sont listés par `GET /sites/getAllSites` (la recherche
  `sites?search=*` n'est pas documentée), les sites personnels écartés par `isPersonalSite`. Les
  droits hérités d'une bibliothèque ne sont plus comptés deux fois : SharePoint et OneDrive
  Entreprise ne renvoient pas `inheritedFrom`, ils sont reconnus en les comparant aux droits de la
  racine. Une identité Graph n'ayant pas d'adresse électronique, l'adresse et le type invité d'un
  compte sont lus dans l'annuaire par son identifiant. Propriétaires et membres d'équipe lus en
  requête avancée, comme l'exige la documentation. Permission `Organization.Read.All` ajoutée à la
  liste. Sans licence Microsoft Entra ID P1 ou P2, la lecture du rapport MFA affiche un message
  clair et propose l'import CSV, au lieu d'un refus d'accès générique.

- **Tableau de bord des risques : chaque chiffre ouvre la liste exacte qu'il compte** (issue #1198).
  « Risques ouverts au-dessus de l'appétence » et « au-delà de la tolérance » mènent à la liste de la
  page d'appétence (réduite aux risques au-delà de la tolérance pour le second) ; « KRI au rouge » ne
  liste plus que les KRI actifs, comme le chiffre ; « Fournisseurs avec au moins un risque élevé ou
  critique ouvert » ouvre la liste de ces fournisseurs ; « Plans terminés sans atteindre la cible »,
  « Acceptations de risque à renouveler » et « Risques sous-estimés d'après l'historique des pertes »
  ouvrent la liste de ces risques au lieu du registre entier.

## [2.106.0] - 2026-12-08

### Added

- **Supervision (NMS) : pilote Paessler PRTG** (issue #1284, mesures A.8.16, A.8.6 et A.5.30).
  Nouveau type de NMS « Paessler PRTG », en lecture seule : équipements et capteurs en état
  d'alarme, par l'API HTTP classique (`/api/table.json`, seul chemin appelé) et une clé d'API
  envoyée dans l'en-tête `Authorization: Bearer`, jamais dans l'adresse. Les équipements sont
  rapprochés des actifs GLPI par leur nom ou leur adresse IP ; un équipement en pause n'est pas
  supervisé ; un capteur Down (5, 13, 14) donne un problème de gravité 5, Warning ou Unusual (4,
  10) de gravité 3 ; « Down (acquitté) » est affiché comme acquitté. L'état d'un équipement
  résume ses capteurs : il n'est pas lu comme une indisponibilité. Pas de SLA, de numéro de série
  ni d'heure de retour à la normale. Écrit d'après la documentation officielle avec un faux
  serveur (`tests/mock-prtg/`), pas vérifié sur une instance réelle (l'édition gratuite ne
  fonctionne que sous Windows) ; l'enveloppe JSON, l'orthographe des colonnes brutes et le fuseau
  horaire des dates brutes ne sont pas documentés et restent à vérifier
  (`PrtgDriver::RAW_DATE_ZONE`). Code repris du plugin « NMS Integration » (Teguh DHAMAR,
  GPL-3.0-or-later), voir `NOTICE`.

- **Vulnérabilités du parc : inventaire Ansible des postes à mettre à jour** (issue #1359, dernier
  point de #1292, mesure A.8.8). Le bouton « Inventaire Ansible » du cadre « Statut des versions
  installées » télécharge un inventaire au format INI de la documentation d'Ansible : un groupe par
  logiciel (`grc_update_<logiciel>_<n>`, nom valide selon les règles des noms de variables), avec
  les ordinateurs qui portent une version « à mettre à jour » ou « action requise », et le groupe
  parent `grc_updates`. Seul le nom GLPI de l'ordinateur est écrit ; un nom qui n'est pas un nom
  d'hôte valide est laissé de côté. L'export respecte la lecture des ordinateurs et les entités de
  la personne, et il est journalisé.

- **Vulnérabilités du parc : correctifs Debian et Ubuntu** (issue #1338, partie de #1292, mesure
  A.8.8). Un paquet Debian ou Ubuntu dont la version de distribution est corrigée (par exemple
  `openssl 3.0.15-1~deb12u1` sur Debian 12) n'est plus signalé, même si NVD juge vulnérable son
  numéro amont. Les versions corrigées viennent du suivi de sécurité de Debian et du suivi des CVE
  d'Ubuntu, au format OSV (OSV.dev) ; les versions sont comparées comme dpkg (époque, `~`,
  révision). Une CVE n'est écartée que si toutes les machines qui portent la version ont une
  distribution qui la corrige. La page des vulnérabilités du parc liste à part les CVE écartées,
  avec la raison (« Corrigée par Debian 12 dans 3.0.15-1~deb12u1 »). Les versions de paquets avec
  une époque ou un `~`, jusqu'ici « à vérifier à la main », sont interrogées par leur version amont.
- **Vulnérabilités du parc : enregistrements CVE du CNA** (issue #1339, partie de #1292). Pour
  7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk et curl,
  les CVE que NVD n'a pas encore décrites par des plages de versions sont lues dans le dépôt public
  cvelistV5 (versions touchées du CNA, puis de CISA ADP, schéma CVE JSON 5) et comparées aux
  versions installées. Elles portent le badge « Enregistrement CVE ». Une version en texte libre
  n'est jamais interprétée.
- Réglages dans Configuration > Plugins > GRC Manager, onglet Parc, bloc « Sources qui affinent
  les vulnérabilités du parc » (activés par défaut, lus seulement si l'enrichissement NVD l'est).
  Rien de l'inventaire n'est envoyé : seuls l'identifiant public d'une CVE ou le nom d'un logiciel
  de la liste fixe figurent dans les requêtes.

- **Vulnérabilités du parc : statut de chaque version installée** (issues #1350, #1351 et #1352,
  partie de #1292, mesure A.8.8). La page des vulnérabilités du parc ajoute le cadre « Statut des
  versions installées » : à jour, à mettre à jour, action requise ou inconnu, avec la raison sur
  chaque ligne (référence utilisée, sa source, sa date, fin du délai).
  - Chrome et Edge sont comparés à la version publiée par l'éditeur pour la plateforme des machines
    (Windows, macOS, Linux) : API VersionHistory de Google (version stable déployée pour tous les
    utilisateurs, pas l'Early Stable) et liste de mises à jour de Microsoft Edge. Une réponse
    inattendue, ou une liste dont la dernière publication date de plus de 45 jours, est ignorée.
    Les mêmes requêtes pour toutes les installations, une fois par jour : rien de l'inventaire
    n'est envoyé.
  - Délai de déploiement : une version dépassée reste « à mettre à jour » pendant 7 jours (réglable)
    après la publication de la version plus récente, puis passe « action requise ». Pas de délai
    quand une CVE exploitée (CISA KEV) ou une CVE de score CVSS 7 ou plus touche la version exacte.
  - Les autres logiciels sont comparés à la version la plus récente trouvée dans GLPI. Cette
    référence faible peut rendre une version « à mettre à jour », jamais « action requise ».
- Réglages dans Configuration > Plugins > GRC Manager, onglet Parc, bloc « Statut des versions
  installées » (versions des éditeurs activées par défaut, lues seulement si l'enrichissement NVD
  l'est ; délai de déploiement de 0 à 90 jours).

- **Validation des cotations pendant l'absence d'un valideur** (issue #1361, suite de #885). Le
  suppléant déclaré dans GLPI (préférences, onglet **Suppléants autorisés**, dates de début et de
  fin) tranche l'étape pour le compte du valideur absent, une fois **Validation de la cotation des
  risques** cochée dans Configuration > Plugins > GRC Manager, onglet **Personnes**, encadré
  **Délégation pendant une absence**. Il est prévenu par la notification « Modification de cotation
  à valider », retrouve la demande dans **GRC > Mon espace** (« Pour le compte de ... ») et décide
  depuis l'onglet **Validation de la cotation** du risque ; l'historique de la demande indique
  « X pour le compte de Y », la décision figure dans **Décisions déléguées** et dans le journal
  d'audit. Jamais l'auteur de la demande, même par délégation, ni deux étapes par la même personne.

- **Import d'un catalogue OSCAL en référentiel personnalisé** (issue #1369, suite de l'export de #884) :
  le bloc d'import des référentiels personnalisés (Configuration > Plugins > GRC Manager, onglet
  Référentiels) accepte un catalogue OSCAL 1.2.3 du NIST en JSON, à côté du CSV. Le fichier est
  validé contre le schéma officiel avant toute lecture (un catalogue non conforme est refusé sans
  rien enregistrer) ; groupes en thèmes, mesures en exigences (libellé ou identifiant, intitulé,
  énoncé, liens vers l'Annexe A). Même aperçu et même confirmation que le CSV, réimport rapproché par
  code sans doublon, taille, profondeur et nombre de mesures bornés, texte importé toujours échappé,
  import tracé dans le journal d'audit. Un export OSCAL du plugin se réimporte à l'identique.

- **Données métier : liens vers EBIOS RM et le registre RGPD** (issue #1372, suite de #1329).
  Dans l'atelier 1 d'une étude EBIOS RM, chaque valeur métier choisit les données métier qu'elle
  recouvre ; l'onglet « EBIOS RM » de la donnée liste les études et les valeurs qui la citent. Une
  donnée métier se relie aussi aux traitements du registre RGPD, des deux côtés : onglet
  « Registre des activités de traitement » de la donnée, liste « Données métier » de la fiche du
  traitement. Si un traitement cite une donnée qui n'est pas marquée « Contient des données
  personnelles », l'onglet et la fiche le signalent et proposent de la marquer. Droits de l'objet
  lié et entités respectés (une étude, un traitement ou une donnée invisible est seulement
  compté), liens retirés à la suppression de l'un ou l'autre, historique des deux fiches.

- **Matrice des flux : protocole applicatif, chiffrement, sites et serveurs OpenVPN de pfSense**
  (issue #832, mesures A.8.20, A.8.21 et A.8.24). La fiche d'un flux a un bloc **Protocole
  applicatif et sites** : protocole applicatif (proposé d'après le port, numéros du registre de
  l'IANA, modifiable), flux chiffré ou non (déduit du protocole quand il chiffre toujours ou jamais,
  inconnu quand le chiffrement est une option), site source et site de destination (lieux GLPI ;
  vides, ce sont les lieux des actifs liés). Deux nouveaux contrôles, en signalement : **Protocole
  non chiffré exposé sur Internet** et **Protocole d'administration non chiffré** (Telnet, VNC,
  WinRM en HTTP, SNMP v1 et v2c, ou tout protocole non chiffré sur un flux d'administration). La
  vue par zones de la matrice se regroupe aussi par **lieu GLPI**, avec un filtre de site (sous-lieux
  compris), et la liste des flux d'une case signale les **flux inter-sites**. L'import CSV accepte
  les colonnes facultatives protocole_applicatif, chiffre, site_source et site_destination. L'import
  d'une sauvegarde pfSense reprend aussi chaque serveur OpenVPN actif : tunnel entre sites (mode
  peer to peer) ou VPN d'accès à distance, avec son port, ses algorithmes de chiffrement des données,
  son condensat et son mode d'authentification (jamais la clé partagée ni la clé TLS ; la version
  minimale de TLS, absente de la sauvegarde, se saisit sur la fiche). Les écarts VPN et applicatifs
  colorent désormais aussi les cases de la vue par zones.

- **Matrice des flux : VPN d'accès à distance, paramètres cryptographiques des VPN et protocoles
  VPN** (issue #832, mesures A.8.20, A.8.21 et A.8.24). Nouveau type de flux **VPN d'accès à
  distance** (nomades, télétravail) avec le groupe GLPI des utilisateurs concernés, la méthode
  d'authentification et la MFA ; nouveaux protocoles GRE, ESP, WireGuard, OpenVPN et VPN SSL. La
  fiche d'un tunnel ou d'un VPN d'accès à distance a un bloc **VPN** : technologie, version d'IKE,
  chiffrement, intégrité, groupes Diffie-Hellman, PFS, durées de vie des phases 1 et 2, versions et
  suites TLS (WireGuard : paramètres fixés par le protocole). Nouveaux contrôles, en signalement
  seulement : VPN utilisateur sans MFA, clé partagée sur un VPN d'accès à distance, algorithme
  faible ou obsolète (DES, 3DES, MD5, SHA-1, groupes DH 1 et 2, SSLv3, TLS 1.0 et 1.1), paramètre
  hors de la politique de cryptographie, IKEv1 en mode agressif, absence de PFS, durée de vie trop
  longue. La **politique de cryptographie des VPN** (algorithmes, versions d'IKE et de TLS, durées de
  vie maximales) se règle dans Configuration > Plugins > GRC Manager, onglet **Parc** ; ses valeurs
  par défaut reprennent les recommandations de l'ANSSI pour IPsec (DAT-NT-003, version 1.1 du
  3 août 2015) et pour TLS (SDE-NT-35, version 1.2 du 26 mars 2020), et le bouton **Revenir aux
  valeurs de l'ANSSI** les remet. La fiche des mesures A.8.24 et A.8.21 affiche le cadre
  **Cryptographie des VPN** (VPN décrits, paramètres renseignés, écarts, VPN d'accès à distance sans
  MFA). L'import d'une sauvegarde pfSense (config.xml) reprend les paramètres de chaque tunnel IPsec
  (jamais la clé) et crée un VPN d'accès à distance pour les clients nomades (phase 1 « mobile ») ;
  un tunnel déjà importé reçoit ses paramètres à l'import suivant. L'export Stormshield ne contient
  pas la configuration des tunnels : les paramètres s'y saisissent sur la fiche.

- **Catalogue MITRE ATLAS des menaces sur les systèmes d'IA** (issue #880, ISO/IEC 42001 et
  ISO/IEC 27001 A.5.7) : vue **Menaces sur l'IA (MITRE ATLAS)** du catalogue de risques (GRC >
  Risques > Catalogue de risques types) avec les tactiques dans l'ordre de la matrice, les techniques
  et sous-techniques (description, plateformes, maturité, nombre de risques reliés), un filtre, et
  les mesures d'atténuation. Données officielles de MITRE ATLAS 2026.11 (27/11/2026), extraites du
  dépôt `mitre-atlas/atlas-data` par `tools/atlas_compact.py`, embarquées sans accès réseau.
- **Onglet MITRE ATLAS sur la fiche du risque** : rattachement d'une technique depuis la liste ou par
  identifiant (`AML.T0051`, `AML.T0051.000`) ou nom, commentaire, retrait ; pour chaque technique,
  les atténuations publiées par MITRE et, en bas, les mesures de l'Annexe A qu'elles suggèrent, avec
  un lien vers leur fiche (Mesures de sécurité (SoA)) et la marque de celles déjà reliées au risque. Mêmes
  droits que le risque.
- **Correspondance indicative atténuations ATLAS / Annexe A**, proposée par le projet (et non par
  MITRE) avec sa justification pour chacune des 44 atténuations, affichée comme telle.
- **Réglage** dans Configuration > Plugins > GRC Manager, onglet **Référentiels**, famille
  **Catalogues de mesures** : MITRE ATLAS, désactivé par défaut ; désactivé, rien n'en paraît et
  aucun rattachement n'est supprimé.
- **Licence** : MITRE ATLAS(TM), Copyright 2021-2026 MITRE, Apache License 2.0 ; texte de la licence
  et modifications apportées dans `resources/mitre-atlas-LICENSE.txt`, mention dans `NOTICE` et sous
  chaque écran qui montre ces données.

- **Formations : banque de questions tirées au hasard et programmes par cycles** (issue #883,
  clauses 7.2 et 7.3, mesure A.6.3). Sur chaque formation principale, un onglet « Banque de
  questions » reçoit des questions à choix multiple (thème facultatif, réponses proposées, bonne
  réponse). Chaque participant passe un quiz en ligne depuis l'onglet « Mes formations » de ses
  préférences, sans droit sur le plugin : il reçoit son propre tirage de N questions (N réglable par
  formation, réparti entre les thèmes si demandé, réponses dans un ordre propre à chacun), mémorisé
  pour la tentative ; la note est calculée sur ses questions et reportée sur sa participation
  (réalisée, note, réussie ou échouée selon le seuil de la formation, 80 % sinon). Une tentative
  échouée se repasse avec un nouveau tirage. Une formation sans question garde son fonctionnement
  (note saisie par le formateur, copie de quiz jointe). Sur l'onglet « Sessions » de la formation,
  le bloc « Programme et cycles » rend le programme unique ou répété (par exemple tous les 12 mois) :
  chaque cycle crée une session avec les participants du programme et une échéance, et l'historique
  des cycles (avancement, taux de réussite, relances envoyées) reste comme preuve. Relances
  réglables par programme (délai, nombre), valeurs par défaut dans Configuration > onglet Personnes
  et politiques ; la tâche automatique « trainingcycle » (cycles suivants et relances, notification
  « Formation à faire (relance du cycle) ») est désactivée à l'installation.

- **Export OSCAL du catalogue, de la SoA et des résultats des tests** (issue #884, clause 7.5) : bouton
  **Exporter en OSCAL** sur GRC > Mesures de sécurité (SoA) (liste des mesures et cadrage de la SoA) et sur les
  tests d'efficacité. Fichiers JSON au format OSCAL 1.2.3 du NIST, lus par d'autres outils de GRC :
  catalogue des mesures (Annexe A et référentiels activés, intégrés ou personnalisés, avec leurs
  correspondances vers l'Annexe A), profil (mesures retenues dans la SoA), plan de sécurité du système
  (applicabilité, justification, état de mise en œuvre, motifs de sélection et détail des exclusions de
  chaque mesure) et résultats d'évaluation (une observation par test d'efficacité, un constat par mesure
  testée). Seulement les codes et intitulés affichés par le plugin, jamais le texte des normes ; SoA de
  l'entité active, droit de lecture de la SoA, chaque export tracé dans le journal d'audit. Chaque
  document est validé dans les tests contre les schémas JSON officiels du NIST.

- **Validation en plusieurs étapes des modifications de cotation des risques** (issue #885,
  exigences 6.1.2 et 8.2). Facultative, désactivée par défaut : Configuration > Plugins > GRC
  Manager, onglet **Risques**, cadre **Validation des modifications de cotation** (nombre d'étapes,
  de 1 à 5, et groupe valideur de chaque étape). Active, une modification de la probabilité ou de
  l'impact d'un risque existant, initial ou résiduel, n'est plus appliquée directement, qu'elle
  vienne de la fiche du risque, d'une modification en masse, de l'import CSV du registre ou de
  l'API : elle devient une demande, validée étape par étape par un membre du groupe de chaque étape
  (jamais son auteur, jamais deux étapes par la même personne) ou refusée avec un motif ; la
  cotation est appliquée à la dernière validation. Nouvel onglet **Validation de la cotation** sur
  la fiche du risque (demande en cours, avant/après, niveaux, étapes, historique complet), file des
  valideurs dans **GRC > Mon espace**, notifications GLPI (« Modification de cotation à valider »,
  « Modification de cotation tranchée ») et journal d'audit du plugin.

### Changed

- **Cartographie du SI** : l'aide de la page cite la couche « Données métier » (issue #1372).

### Fixed

- **Écran des réponses aux questionnaires clients plus rapide** (issue #1149). Les réponses de la
  bibliothèque sont découpées en mots une seule fois par page, au lieu d'une fois par question :
  avec 150 réponses validées, une page de 25 questions se prépare en 35 ms au lieu de 670 ms. Les
  réponses proposées et leur ordre ne changent pas.

- Import d'un référentiel personnalisé : un fichier sans aucune ligne valide ne propose plus, pour une
  nouvelle version, de retirer toutes les exigences existantes.

- **Menu « GRC & Conformité » masqué pour un profil sans droit sur le plugin** (issue #1377). Le
  secteur restait affiché, vide, dans la barre latérale, et son lien menait à une erreur d'accès. Il
  n'apparaît plus que si au moins une de ses rubriques est visible pour le profil (dont « Mon espace
  GRC » quand quelque chose attend l'utilisateur).

### Documentation

- **Tutoriel « Lire la supervision NMS »** (issue #1284, étape 3) : préparation d'un compte de
  lecture LibreNMS (niveau Global Read et jeton d'API) et PRTG (utilisateur en lecture seule et clé
  d'API), ce que lit chaque outil (rapprochement, gravité, acquittement, limites), et saisie de
  l'adresse en champs séparés (nom ou adresse IP, port, case HTTP) depuis #1288, en français et en
  anglais. Les étapes qui citaient Zabbix et OpManager (Sécurité à 360°, liste de démarrage,
  Sécurité du parc, disponibilité mesurée) citent aussi LibreNMS et PRTG.

## [2.105.0] - 2026-12-08

### Added

- **Simulation de Monte-Carlo des pertes** (issue #1183, dernier lot, après le registre des événements
  de perte et l'estimation financière #541) : GRC & Conformité > Analyses de risques > Pertes financières >
  Simulation des pertes (onglet replié partagé avec les événements de perte).
  Chaque année simulée tire le nombre de pertes de chaque risque (loi de Poisson sur sa fréquence
  annuelle) et leur montant : loi bêta-PERT sur la fourchette minimum, probable, maximum de
  l'estimation financière, ou, sans estimation, loi lognormale ajustée sur les pertes réelles des trois
  dernières années (la moyenne simulée retrouve alors la perte annuelle attendue). Perte annuelle par
  risque et pour le portefeuille avant et après traitement : année moyenne, P50, P90, P95, P99,
  probabilité d'une perte dans l'année, courbe de dépassement de perte (probabilité de dépasser chaque
  montant), méthode expliquée à l'écran. Calcul à la demande (droit de modifier le registre des
  risques), résultat gardé par périmètre d'entités : l'ouverture de la page ne calcule rien et signale
  un résultat antérieur à une modification des risques ou des pertes. Graine reproductible et nombre
  d'années simulées (1 000 à 50 000, réduit automatiquement avec beaucoup de risques) réglables dans
  Configuration > onglet Risques.

- **Données métier, distinctes des actifs informatiques** (issue #1329, mesures A.5.9, A.5.12 et
  A.5.30). Nouvelle page **Assistance > Crise et continuité > Données métier** : chaque donnée
  (fichier clients, paie, plans de fabrication...) a un responsable, une classification C/I/D, un
  RPO (perte de données maximale admissible) et l'indication des données personnelles. L'onglet
  **Processus métier** de la donnée et le nouvel onglet **Données métier** du processus lient les
  deux, avec l'usage (crée, modifie, lit) : on part du processus comme de la donnée. Un processus
  qui crée ou modifie la donnée lui impose son RPO, et un écart est signalé. L'onglet **Stockage et
  traitement** liste les applications, bases, serveurs ou fournisseurs qui la stockent ou la
  traitent, et signale ceux qui ne tiennent pas son RPO ; l'élément montre à son tour un onglet
  **Données métier**. La **cartographie du SI** a une couche **Données métier** entre les
  applications et les processus (une donnée n'apparaît plus parmi les serveurs) et propose de
  partir d'une donnée. Dans le **registre des risques**, une donnée métier se lie comme actif
  support (champ **Données métier liées**, onglet **Risques** de la donnée), avec sa propre
  classification C/I/D.

- **Dossier d'homologation de sécurité d'un système d'information** (issue #547, RGS et PSSIE) :
  onglet **Homologation** sur la fiche de l'application (Gestion > Applications) et liste des
  systèmes homologués, en attente de décision, bientôt échus et expirés dans GRC >
  **Réglementations** > **Homologations de sécurité**. Le dossier est rattaché à l'application, au
  besoin au processus métier, et assemble sans rien recopier l'étude EBIOS RM, les risques du
  registre (retenus, issus de l'étude ou liés au processus) avec leurs mesures de l'Annexe A, les
  risques résiduels acceptés et les dérogations. Entité et visibilité dans les sous-entités comme
  les autres registres ; un objet lié n'est montré qu'à qui peut le lire.
- **Soumission et décision** : la soumission fige le dossier PDF dans un document de GLPI (lisible
  avec les seuls droits du dossier) avec son empreinte SHA-256 ; l'autorité d'homologation signe la
  décision (homologation, autorisation provisoire ou refus, date, durée, réserves) dans sa session
  GLPI, ou une décision signée sur papier est enregistrée avec le document joint. Celui qui soumet
  le dossier ne le signe pas comme autorité. Échéance calculée, jamais de statut changé
  automatiquement.
- **Rappel avant l'échéance** : tâche automatique `accreditationreminder` (mode externe) qui ouvre
  un ticket de renouvellement pour le responsable du dossier, lié à l'application, une fois par
  dossier.
- **Réglages** dans Configuration > Plugins > GRC Manager, onglet **Mesures, audits et preuves** :
  délai du rappel, durée de validité et autorité d'homologation proposées.

- **Règlement d'exécution NIS2 (UE) 2024/2690** (issue #617) : référentiel facultatif, désactivé par
  défaut (Configuration > onglet Référentiels, famille « Réglementations européennes »), pour les
  fournisseurs de services DNS, registres de noms de domaine, fournisseurs d'informatique en nuage, de
  centres de données, de réseaux de diffusion de contenu, de services gérés et de sécurité gérés,
  places de marché, moteurs de recherche, réseaux sociaux et prestataires de services de confiance.
  Les 49 points de l'annexe, regroupés selon ses 13 thèmes avec leur intitulé officiel et un résumé,
  sur une carte de la page Référentiels (source EUR-Lex et version du Journal officiel du
  18 octobre 2024) ; correspondance vers les articles NIS2 (article 21 §2) et vers l'Annexe A
  d'ISO 27001, chaque mesure justifiée par un point précis de l'annexe ; badges sur les mesures, taux
  dans l'évaluation par référentiel et au tableau de bord. Les critères d'incident important des
  articles 3 à 14, texte officiel par type d'entité, sont rappelés dans les notifications
  réglementaires d'un incident de sécurité.

- **Virtualisation : Proxmox VE et vCenter en lecture seule** (issue #840, mesures A.5.9 et A.8.14).
  Parc > Sécurité du parc, groupe Supervision, onglet « Virtualisation » : hôtes, clusters et VM lus
  par l'API REST de Proxmox VE (jeton d'API, rôle PVEAuditor) et de vCenter (compte en lecture seule),
  rapprochés des ordinateurs GLPI (identifiant SMBIOS, nom, adresse) ; VM absentes de GLPI, instantanés
  Proxmox VE plus anciens que l'âge maximal (onglet Parc de la configuration), VM critiques sans haute
  disponibilité et VM critiques ou d'un même processus métier concentrées sur un seul hôte. Onglet
  « Virtualisation » sur la fiche Ordinateur (VM ou hôte), source de la vue sécurité 360°, preuve des
  mesures et trois indicateurs de risque. Connexions dans Configuration > Connecteurs avec « Tester la
  connexion » ; secrets chiffrés ; lecture automatique quotidienne désactivée par défaut. Rien n'est
  jamais lancé ni modifié dans les hyperviseurs ; les instantanés vCenter ne sont pas exposés par son
  API REST.

- **Page de confiance (Trust Center) servie par GLPI, désactivée par défaut** (issue #874) : une page
  publique où les clients et prospects lisent ce que l'organisation choisit de partager, élément par
  élément : certificats (organisme, date de validité, fichier), résumé de la SoA par thème (mesures
  applicables, mises en œuvre, exclues), politiques approuvées (titre, version, date d'approbation),
  réponses validées de la bibliothèque des questionnaires clients (#544) en questions fréquentes, et
  documents. Chaque élément est créé non publié et réservé ; un élément « réservé » n'est que nommé
  sur la page, son contenu s'ouvre avec un lien d'accès personnel accordé après un accord de
  confidentialité (expirant, révocable, limité à l'entité qui l'accorde et à ses sous-entités).
  Une politique qui n'est plus approuvée, une réponse retirée ou un certificat expiré disparaît seul
  de la page. Exploitation : GRC > Organisation du SMSI, onglet « Page de confiance » (éléments,
  liens d'accès, consultations) ; réglages : Configuration > onglet Général (activation, adresse
  publique, nom affiché, durée par défaut des liens).

### Security

- Page publique sans session GLPI sur le modèle du lien sécurisé des fournisseurs (#865) : jeton de
  32 octets dont seule l'empreinte SHA-256 est gardée, recherche par index puis comparaison en temps
  constant, téléchargements par clé aléatoire (aucun identifiant à énumérer), lecture seule,
  en-têtes de sécurité (CSP sans script, pas de cadre ni de référent, pas d'indexation), débit
  limité par adresse IP et par lien, aucune entité ni utilisateur affiché, chaque consultation faite
  avec un lien journalisée (table dédiée et journal d'audit sécurité, avec l'adresse IP). Ouvrir la
  page exige le droit de configuration de GLPI en plus du droit du plugin.

## [2.104.0] - 2026-12-07

### Added

- **Couverture de la journalisation lue par API** (issue #924, suite de #853) : Graylog (API de
  recherche par script, `POST /api/search/aggregate`), Elastic ou OpenSearch (`POST /<index>/_search`,
  agrégation composite paginée et date maximale) et Splunk (`POST /services/search/jobs` en mode
  bloquant avec `| metadata type=hosts`, puis `GET /services/search/v2/jobs/<sid>/results`), sur
  clic et en lecture seule, depuis Parc > Sécurité du parc > Couverture de la journalisation. Réglages
  dans Configuration > onglet Connecteurs : adresse en champs séparés, secret chiffré jamais
  réaffiché, index et champs, période lue, « Tester la connexion ». Une lecture en échec, partielle ou
  trop volumineuse ne remplace pas l'import précédent ; l'origine (CSV ou API) de chaque hôte est
  gardée (colonne `origin`).
- **Carte du tableau de bord « Actifs critiques sans journalisation »** et constat de la préparation
  à la certification quand des actifs critiques n'envoient pas leurs journaux ou que la conservation
  déclarée est plus courte que la politique.

### Changed

- Un hôte connu sans date de dernier événement (agent Wazuh actif quand le plugin Wazuh ne donne pas
  le dernier contact, export sans colonne de date) reste compté comme émetteur, mais il est signalé
  « Date inconnue » sur la page, et la page explique que le plugin Wazuh ne fournit pas cette date.

## [2.103.0] - 2026-12-07

### Added

- **Tableau de bord des risques : « Risques à atténuer/transférer sans plan de traitement » cliquable**
  (issue #1198, clause 9.3). Le chiffre ouvre la liste exacte de ces risques (traitement « atténuer »
  ou « transférer », encore ouverts, sans aucune action de traitement), sous les droits et les
  entités habituels de la liste des risques. La liste des risques gagne pour cela la colonne et le
  critère de recherche « Nombre d'actions de traitement ». « Actions de traitement en retard » reste
  non cliquable : les actions de traitement n'ont pas de liste propre.

- **Estimation financière des risques** (issue #541, exigences 6.1.2 et 6.1.3). Facultative et
  désactivée par défaut : Configuration > Plugins > GRC Manager, onglet **Risques**, cadre
  **Estimation financière des risques** (activation et devise, EUR par défaut ; les montants suivent
  le format des nombres de GLPI). Une fois activée, la fiche de chaque risque a un onglet
  **Estimation financière** : fréquence annuelle des événements de perte et perte par événement
  (minimum, probable, maximum), avant et après traitement. Le plugin calcule la perte annuelle
  estimée avant et après traitement (perte par événement en moyenne PERT, (minimum + 4 x probable +
  maximum) / 6, multipliée par la fréquence, découpage de la méthode FAIR) et la perte évitée par
  le traitement. L'onglet la compare, sans les mélanger, à la perte annuelle attendue d'après
  l'historique des pertes (#1183) et au niveau d'impact financier du BIA des processus menacés. Pour
  chaque action du plan de traitement : coût et part de la réduction qu'elle apporte, perte évitée
  par an, retour sur investissement (ROSI de l'ENISA) et délai de rentabilisation, puis le total du
  plan. Colonnes **Perte annuelle estimée avant traitement** et **après traitement** du registre
  des risques (triables et filtrables), cartes **Exposition annuelle estimée par catégorie de
  risque** (avant et après traitement) du tableau de bord, et page **Exposition financière annuelle
  estimée par catégorie de risque** dans le PDF du registre. La cotation qualitative (probabilité x
  impact) ne change pas.

- **Réponses aux questionnaires de sécurité des clients** (issue #544). Nouvelle sous-page
  **Réponses aux questionnaires** de la rubrique Politiques et procédures : une bibliothèque de
  réponses validées et versionnées (sujet, question type, texte, mots-clés, propriétaire, prochaine
  revue fixée à douze mois de la validation par défaut), reliées aux mesures de la SoA, aux
  politiques et aux validités de preuves. Modifier le texte crée une nouvelle version, à valider de
  nouveau (onglet **Versions**) ; une réponse dont une preuve a expiré (liée directement, ou
  rattachée à une mesure ou une politique liée) est signalée sur sa fiche, dans l'encadré
  « Réponses à vérifier » et dans les réponses proposées. Depuis la même page, **Questionnaires
  clients** : un questionnaire par client (fournisseur ou entité de GLPI), import du fichier CSV du
  client avec aperçu et colonnes reconnues (code, section, question, réponse), réimport sans
  doublon, réponses validées proposées par mots-clés pour chaque question, puis export du fichier
  du client rempli. Historique des questionnaires d'un client dans l'onglet **Questionnaires
  clients** de sa fiche fournisseur ou entité. Sens inverse des questionnaires envoyés aux
  fournisseurs (Sécurité des fournisseurs), qui ne changent pas. Le menu est gardé en session : la
  sous-page apparaît à la connexion suivante.

- **Rapports des scanners du commerce : Tenable Nessus, Qualys VM et Rapid7 InsightVM** (issue #841,
  mesure A.8.8). La page **Parc > Sécurité du parc > Rapports des scanners de vulnérabilités** lit
  désormais, en plus de Greenbone / OpenVAS, les fichiers `.nessus` de Nessus, les rapports de scan
  XML de Qualys (rapport par hôte) et les exports CSV d'InsightVM, format reconnu tout seul, avec
  un fichier d'exemple fictif par outil. Même écran de rattachement des hôtes aux ordinateurs GLPI
  (nom ou adresse IP). Chaque constat indique son suivi d'un import à l'autre (apparu, présent
  depuis N jours, corrigé) et son échéance de correction d'après la politique de délais du plugin
  (Configuration, onglet Parc) ; l'historique compte les constats apparus, toujours présents et
  corrigés. Les constats dont les CVE sont déjà connues du parc pour le même ordinateur (veille des
  logiciels, EDR), ou signalées par un autre scanner, sont marqués et ne sont pas comptés deux fois
  dans la Sécurité 360° de l'ordinateur. Lecture de fichiers seulement : aucun appel aux outils.
  Formats lus d'après la documentation officielle des éditeurs, citée dans le code ; le CSV de
  Qualys n'est pas lu, ses en-têtes de colonnes n'étant pas publiés.

- **Surface d'attaque externe en mode passif** (issue #856, mesures A.5.9, A.8.20 et A.8.22). Nouvel
  écran **Parc > Sécurité du parc**, groupe **Sauvegardes et réseau**, onglet **Surface d'attaque
  externe** : les sous-domaines de vos domaines trouvés dans les journaux publics de transparence des
  certificats (service public et gratuit crt.sh, seul le nom de domaine est envoyé, User-Agent
  générique, délai d'attente et budget par exécution de la tâche automatique, service lent ou
  indisponible signalé), comparés à l'inventaire de GLPI (ordinateurs, matériels réseau, applications,
  enregistrements des domaines, certificats), aux flux « publié sur Internet » de la matrice des flux,
  aux routes Traefik de l'Inventaire Docker (s'il est installé) et aux sondes Uptime Kuma. Un nom
  inconnu de l'inventaire est signalé ; sur clic, on déclare l'application ou la publication, ou on
  marque le nom comme revu. Import facultatif d'un export **Shodan** (fichier de bannières, `.json` ou
  `.json.gz`) ou **Censys** (enregistrements d'hôtes JSON) déjà réalisé par l'équipe : GLPI
  n'interroge jamais ces services ; taille plafonnée, JSON strict, import rejouable sans doublon.
  Preuve sur les mesures A.5.9, A.8.20 et A.8.22. Désactivé par défaut : l'interrupteur, les domaines
  surveillés (activés un par un) et le budget de la tâche automatique sont dans **Configuration >
  Plugins > GRC Manager**, onglet **Connecteurs**. Le nouvel onglet apparaît à la connexion suivante.

- **Sécurité du cloud public par import des rapports Prowler et ScoutSuite** (issue #857, mesures
  A.5.23 et A.8.9). Nouvelle page **Parc > Sécurité du parc > Durcissement > Sécurité du cloud
  public** : on importe le rapport JSON-OCSF de Prowler (`prowler aws -M json-ocsf`, aussi Azure,
  GCP, Microsoft 365, Kubernetes) ou le fichier `scoutsuite_results_*.js` de ScoutSuite. Les
  contrôles en échec deviennent des constats par compte cloud et par service, avec leur gravité,
  leurs références CIS et ISO/IEC 27001 et la correction conseillée par l'outil, suivis d'un import
  à l'autre (nouveau, toujours présent, corrigé) ; réimporter le même rapport ne crée aucun
  doublon. Chaque compte se lie à son fournisseur du registre (proposé d'après le nom), dont
  l'onglet **Sécurité** montre alors les constats ouverts. Sur un constat, une non-conformité ou
  une action de traitement d'un risque est proposée sur clic seulement. Preuve sur les mesures
  A.5.23 et A.8.9, indicateur de risque des constats critiques ou élevés ouverts, source de la vue
  Sécurité 360° d'un ordinateur. Lecture seule : le plugin ne se connecte à aucun compte cloud, ne
  conserve pas le fichier et n'exécute rien de son contenu (JSON strict, taille plafonnée).

- **Couverture MFA : lecture planifiée et connecteurs Okta et Google Workspace** (issue #917, suite
  de #852, mesures A.8.5 et A.5.17). Une action automatique « mfasync », désactivée par défaut,
  relit chaque jour le rapport des inscriptions MFA d'Entra ID par Microsoft Graph, et désormais
  aussi Okta (facteurs actifs de chaque utilisateur, jeton d'API) et Google Workspace (inscription
  à la validation en deux étapes, compte de service avec délégation au niveau du domaine). Chaque
  fournisseur se règle et s'active dans Configuration > Plugins > GRC Manager, onglet Connecteurs,
  avec l'entité où ranger le résultat ; la page Couverture MFA propose « Lire maintenant » pour
  Okta et Google Workspace. Lecture seule, secrets chiffrés et jamais réaffichés, attente
  respectée quand le fournisseur demande de ralentir ; une lecture en erreur ou incomplète ne
  remplace rien. L'import CSV reste disponible. L'encadré « À quoi sert cette page ? » présente la
  lecture directe.

### Fixed

- **Liens directs vers un onglet** (issue #1317). Un lien qui ouvre une fiche du plugin sur un
  onglet précis (notification, tableau de bord, mon espace, liens entre fiches : « Trajectoire
  projetée » d'un risque, « Grille d'audit », « Tests d'efficacité » d'une mesure...) ouvrait
  l'onglet principal de la fiche. Il ouvre désormais l'onglet demandé, sous GLPI 11 et 12. Tous
  les liens vers un onglet passent par un utilitaire commun ; deux liens qui nommaient mal leur
  onglet sont corrigés : « Voir l'impact » des points de défaillance uniques et l'onglet des vulnérabilités
  d'une machine depuis la liste des machines touchées par une vulnérabilité.

- **Couverture MFA** (issue #917) : le bloc Microsoft Graph de l'onglet Connecteurs affiche de
  nouveau la date de la dernière lecture.

### Security

- **Lecture des rapports de scanners** (issue #841) : XML lu sans réseau, sans chargement de DTD
  ni entité (seule la déclaration de DTD externe des rapports Qualys est admise, sans être
  chargée), taille plafonnée, CSV lu de façon stricte (même nombre de colonnes sur chaque ligne,
  aucun octet nul), aucun chemin repris du fichier.

## [2.102.0] - 2026-12-07

### Added

- **Supervision (NMS) : pilote LibreNMS** (issue #1284, mesures A.8.16, A.8.6 et A.5.30). Nouveau
  type de NMS « LibreNMS », en lecture seule : version, équipements, règles d'alerte et alertes
  ouvertes, par l'API REST v0 et un jeton d'API envoyé dans l'en-tête `X-Auth-Token`, jamais dans
  l'adresse. Les équipements sont rapprochés des actifs GLPI par leur nom, leur adresse IP ou leur
  numéro de série ; un équipement désactivé ou ignoré n'est pas supervisé ; la gravité vient de la
  règle (critical, warning) ; l'acquittement fait dans LibreNMS est affiché. Pas de SLA ni d'heure
  de retour à la normale. Écrit d'après la documentation officielle avec un faux serveur
  (`tests/mock-librenms/`), pas encore vérifié sur une instance réelle ; le fuseau horaire des
  heures d'alerte est une hypothèse à vérifier (`LibreNmsDriver::TIMESTAMP_ZONE`). Code repris du
  plugin « NMS Integration » (Teguh DHAMAR, GPL-3.0-or-later), voir `NOTICE`.

- **Conformité de configuration : Lynis, dossier surveillé et carte du tableau de bord** (issue #933,
  suite de #781, mesure A.8.9). La page Sécurité technique > **Conformité de configuration** importe
  aussi les résultats de **Lynis** : rapport `lynis-report.dat` ou journal `lynis.log`, reconnus
  d'après leur contenu. Un avertissement de Lynis compte comme une règle de gravité haute, une
  suggestion comme une règle de gravité basse ; le taux est la part des tests exécutés sans constat
  et l'indice de durcissement est gardé comme score de l'outil. Même rapprochement avec les
  ordinateurs, même détection des doublons, mêmes tickets de remédiation qu'avec OpenSCAP. Un
  fichier d'exemple Lynis (vraie analyse rendue anonyme) est téléchargeable. Nouveau bloc
  **Conformité de configuration : dossier surveillé** dans Configuration > Plugins > GRC Manager,
  onglet **Connecteurs** : dossier sous le dossier des fichiers de GLPI (sans remontée de chemin ni
  lien symbolique qui en sortirait), action automatique `configscanimport` (toutes les heures,
  **désactivée par défaut**) qui importe les fichiers déposés puis les range dans `imported` ou
  `rejected`, bouton « Importer le dossier maintenant ». Nouvelle carte du tableau de bord
  « Ordinateurs avec une règle de configuration de gravité haute en échec », qui ouvre la liste
  filtrée de ces ordinateurs. CIS-CAT : ses rapports ARF suivent le format SCAP standard déjà lu,
  mais aucun fichier CIS-CAT réel n'a pu être vérifié ; les formats CSV et JSON de CIS-CAT ne sont
  pas lus (colonnes et champs non publiés par le CIS).

- **Disponibilité des hôtes mesurée par la supervision** (issue #945, suite de #836). Avec Zabbix,
  la disponibilité de chaque hôte est lue dans les tendances horaires de ses éléments de ping
  (`icmpping`, sinon `agent.ping`) par `item.get`, `trend.get` et `history.get` (heures où l'hôte a
  été tour à tour joignable et injoignable), toujours en lecture seule. La liste des actifs, les
  hôtes non rapprochés et l'onglet de l'actif disent si le chiffre est mesuré (ping ICMP, ping de
  l'agent) ou estimé d'après les problèmes de gravité haute. Capacité déclarée par chaque pilote
  (`MonitoringDriver::CAPABILITY_HOST_AVAILABILITY`) : un pilote qui ne la fournit pas (OpManager)
  garde l'estimation et la page l'indique. Une mesure refusée ou en échec n'empêche pas la lecture.
- **Carte du tableau de bord « Actifs critiques non supervisés (NMS) »** et constat de la
  préparation à la certification (étape de la déclaration d'applicabilité).

### Changed

- Supervision (NMS) : le badge d'acquittement d'un problème nomme l'outil lu (« Acquitté dans
  LibreNMS »), et non plus toujours Zabbix.

- **Rapprochement d'hôtes commun** (`Services/Reconciliation`) à la supervision, à la couverture de
  la journalisation et aux sauvegardes : même inventaire des actifs, même criticité, même ordre de
  rapprochement (numéro de série, nom, nom court, adresse IP), sans changement de comportement.
- L'indicateur de risque « Problèmes ouverts de gravité haute (NMS) » ne compte plus les hôtes non
  rapprochés d'un actif de l'entité des lectures.

## [2.101.0] - 2026-12-07

### Added

- **Sécurité du code : connecteur Forgejo / Gitea** (issue #1106, mesures A.8.28 et A.8.29). Dans
  Configuration > Plugins > GRC, onglet Connecteurs, le cadre de connexion aux forges a une partie
  Forgejo / Gitea : adresse du serveur, jeton en lecture (portées `read:repository` et `read:issue`,
  chiffré, jamais réaffiché) et étiquettes de sécurité (par défaut `Kind/Security` et `security`).
  « Lire maintenant », sur la page Sécurité du code, lit en lecture seule le dépôt de chaque
  application et ses tickets ouverts portant l'une de ces étiquettes, qui deviennent une nouvelle
  famille « Ticket de sécurité » avec gravité (étiquette `Priority/High`, `critical`...), référence
  CVE du titre et échéance de la politique. Forgejo et Gitea n'exposant ni alerte de dépendance, ni
  détection de secret, ni analyse du code dans leur API, ces familles sont affichées « Non activée ».

- **NIS2 Portugal : déclinaison nationale facultative du Decreto-Lei n.º 125/2025** (issue #1255,
  catalogue proposé par spyki77, merci à lui). Troisième déclinaison nationale de NIS2, après la
  France (ReCyF) et l'Italie (ACN) : Regime Jurídico da Cibersegurança (DL n.º 125/2025) et
  Regulamento n.º 756/2026 du CNCS (QNRCS et mesures minimales des entités publiques pertinentes).
  Désactivée par défaut ; à cocher sous NIS2 dans l'onglet Référentiels de la configuration
  (« Portugal (DL 125/2025) »), active seulement avec NIS2.
  - 34 exigences en cinq thèmes (qualification et gouvernance, gestion des risques, notification des
    incidents, entités publiques pertinentes, supervision), chacune avec ses articles sources, ses
    références QNRCS et sa correspondance indicative avec l'Annexe A d'ISO/IEC 27001. Textes
    portugais du contributeur, traductions anglaise et française et renvois vers NIS2 (UE) faits
    par le projet ; liens vers le Diário da República.
  - Catégorie réglée par entité GLPI : entité essentielle, importante, ou entité publique
    pertinente du groupe A ou B ; chaque catégorie ne voit que les exigences qui la concernent
    d'après les articles cités (le groupe A applique aussi celles du groupe B). Une sous-entité suit
    sa parente ; changer ou retirer la catégorie ne supprime rien.
  - Registre (Réglementations > Exigences NIS2 Portugal) avec synthèse par thème, une fiche par
    exigence (applicabilité justifiée, état, responsable, échéance, notes, documents et preuves),
    exports CSV et PDF, carte sur la page Référentiels, et score propre dans l'évaluation par
    référentiel. Droits d'entité standards ; désinstallation complète.

- **Sous-traitants ultérieurs et évaluations des transferts hors EEE** (issue #615, RGPD articles 28 et 44 à 49, mesure A.5.34). Sur la fiche d'un fournisseur, l'onglet **Sécurité** liste ses sous-traitants ultérieurs (droit « Protection des données personnelles ») : prestation, pays de traitement et de stockage (EEE, décision d'adéquation ou pays tiers), données concernées, autorisation générale ou spécifique, date d'information du changement, décision (à examiner, accepté, refusé, plus utilisé), revue, et la chaîne (sous-traitant d'un sous-traitant, rang affiché). Nouvelle page **Transferts hors EEE** dans GRC > Vie privée (RGPD) : pour chaque transfert, le traitement et le destinataire, le pays, l'outil (décision d'adéquation, clauses contractuelles types de 2021 et leur module, règles d'entreprise contraignantes, code ou certification, clauses ad hoc, dérogation), la législation du pays et le risque d'accès par ses autorités, les mesures complémentaires, la conclusion, la date et la revue proposée un an après ; preuves dans l'onglet Documents, réservées au même droit ; rapport PDF. Alertes calculées, sans rien modifier : transfert sans base juridique, évaluation à faire ou échue, conclusion défavorable, adéquation déclarée pour un pays hors liste, sous-traitant ultérieur hors EEE non évalué, changement à examiner, traitement déclarant un transfert hors UE sans évaluation (aussi dans un nouvel onglet de la fiche du traitement, avec les sous-traitants ultérieurs de ses fournisseurs). La liste des pays adéquats est datée et renvoie à la page officielle de la Commission européenne ; un cadre de preuve s'affiche sur la mesure A.5.34.

- **Registre des systèmes d'IA** (issue #621, règlement (UE) 2024/1689 et ISO/IEC 42001). Nouvelle
  sous-page **Systèmes d'IA** de la rubrique Réglementations, présente quand le référentiel AI Act
  ou ISO/IEC 42001 est activé : une fiche par système utilisé ou fourni (rôle de l'organisation,
  catégorie de risque justifiée, finalité, services utilisateurs, responsable, données utilisées et
  niveau maximal autorisé, contrôle humain, statut d'approbation, revue périodique), liée au
  fournisseur, au logiciel et à l'application de GLPI, au traitement du registre RGPD (avec son
  AIPD) et au risque du registre, preuves dans l'onglet Documents. Les obligations du catalogue
  AI Act qui s'appliquent selon le rôle et la catégorie s'affichent sur la fiche, avec le lien vers
  EUR-Lex ; une pratique interdite ne peut pas être approuvée. Onglet **Systèmes d'IA** sur les
  logiciels, applications et fournisseurs, cartes « Systèmes d'IA par catégorie de risque » et
  « Systèmes d'IA non approuvés », ticket de revue ouvert pour le responsable à l'échéance (tâche
  automatique `aisystemreview`). Le menu est gardé en session : la sous-page apparaît à la
  connexion suivante.

- **Posture externe passive des fournisseurs** (issue #875, mesures A.5.19 à A.5.22). Sur la fiche
  d'un fournisseur (onglet **Sécurité**) et sur chacune de ses évaluations (onglet **Posture
  externe**), on saisit le domaine du fournisseur (proposé d'après son site web) puis on clique sur
  **Vérifier maintenant** : protection de ses e-mails contre l'usurpation (SPF, DMARC), serveurs de
  messagerie (MX), autorités de certification autorisées (CAA), certificat présenté par son site sur
  le port 443 (émetteur, expiration, protocole négocié) et date d'expiration du domaine dans le
  registre public RDAP. Lecture passive seulement : aucun balayage de ports, aucune page lue, rien
  d'envoyé au fournisseur. Écarts signalés avec leur gravité et un conseil, preuve sur les mesures
  A.5.19 à A.5.22. Désactivée par défaut : elle s'active dans **Configuration > Plugins > GRC
  Manager**, onglet **Connecteurs**, avec le nombre de domaines relus par exécution de la tâche
  automatique de revue périodique (tous les 30 jours). Les adresses internes suivent la politique
  des connexions sortantes du plugin.

### Changed

- **Contrôles de sécurité communs v1.13.0 : pages de calcul sous le seuil de 3 s en CI** (issue #1149). Le
  parcours des pages installait le plugin sans ses traductions compilées (les `.mo` ne sont pas
  versionnés, #985) : chaque libellé traduit réécrivait alors le cache des traductions de GLPI, et
  la préparation à la certification, le calendrier de conformité ou les mesures bloquées mettaient
  5 à 9 s au lieu de 0,1 à 0,2 s. Les contrôles communs compilent désormais les traductions avant le
  parcours, comme dans l'archive publiée ; les 18 exceptions de lenteur du parcours sont retirées.
  Les utilisateurs n'étaient pas concernés : l'archive publiée contient les `.mo`.
  Le contraste des liens est aussi contrôlé souris hors de la page : le pointeur laissé par un clic
  faisait mesurer un lien survolé (échec intermittent sur la gestion des serveurs).

### Fixed

- **Pages de calcul plus rapides** (issue #1149). Les mesures bloquées, le calendrier de conformité, la préparation à la certification, les contrôles de cohérence et la couverture des politiques relisaient chaque mesure, risque ou politique en base pour vérifier le droit de lecture (une requête par ligne), relançaient le même contrôle technique du parc pour plusieurs mesures (avec une lecture du nom de lieu par ordinateur) et la même règle de cohérence plusieurs fois dans une même page. Le droit se vérifie désormais sur la ligne déjà lue, les lieux sont lus en une requête, et contrôles et règles sont calculés une fois par page : par exemple 615 requêtes SQL ramenées à 119 sur les mesures bloquées.
- **Couleurs lisibles quelle que soit la palette de GLPI** (issue #1149). Les étapes de l'import EDR et le détail d'une échéance en retard dans « Mon espace » ne sont plus en gris pâle.

- **Gestion des serveurs** : les liens « Vulnérabilités du parc » et « Fin de support » de l'aide
  sur les micrologiciels des contrôleurs ne sont plus en texte atténué (contraste insuffisant sous
  GLPI 11).

## [2.100.0] - 2026-12-06

### Added

- **Vulnérabilités du parc : suivi « nouvelle vulnérabilité » sur le ticket ouvert d'un logiciel**
  (issue #1266, étape 1, mesure A.8.8). Une CVE au-delà des seuils des tickets (KEV, CVSS ou EPSS)
  apparue sur un logiciel qui a déjà un ticket ouvert passait inaperçue tant que le nombre de
  machines ne changeait pas. Elle donne maintenant un suivi qui la nomme, avec son CVSS et le badge
  KEV (20 CVE au plus, les autres comptées), une seule fois par ticket. Les seuils réglés servent
  aussi aux tickets ouverts à la main, même si la création automatique est coupée. Aucun
  changement de statut, de priorité ni d'affectation. Les tickets ouverts avant la mise à jour ne
  reçoivent pas de rafale de suivis : la liste de leurs CVE est posée au passage suivant.
- Colonne `reported_cves` sur la table des tickets des vulnérabilités du parc (CVE déjà signalées),
  ajoutée par une migration rejouable.

### Fixed

- **Connecteurs : adresse saisie en hôte, port et protocole, sans adresse complète dans la requête**
  (issue #1288). Un pare-feu applicatif (FortiGate, signature 20000008) bloquait l'enregistrement
  d'un connecteur, car le champ d'adresse envoyait `https://…` ; sans protocole, le navigateur
  refusait l'envoi (champ de type `url`). Les dix champs d'adresse (OpManager, Zabbix, Uptime Kuma,
  SentinelOne, Bitwarden, Mantra, GitHub Enterprise, GitLab, Veeam et le contrôleur BMC de la
  gestion des serveurs) envoient désormais l'hôte (avec un chemin éventuel), le port et la case
  « Utiliser HTTP », proposée seulement quand les adresses internes sont autorisées. Le serveur
  reconstruit l'adresse et la contrôle (nom, IPv4, IPv6, port, chemin), puis les règles propres à
  chaque connecteur s'appliquent comme avant. Le champ complet reste accepté pour les appels
  directs. Aucune migration : l'adresse enregistrée ne change pas.

### Security

- **Indicateurs de risque : droits natifs des sources globales** (issue #1273). La liste des KRI,
  son export, les cartes du tableau de bord et la fiche d'un risque montraient le nom et la dernière
  valeur d'un KRI de source globale (tests d'efficacité ou actions correctives en retard) à un profil
  qui n'avait pas le droit de lire ces données, alors que la fiche du KRI le lui refusait déjà. Tous
  ces écrans suivent désormais la même règle : droits natifs de la source, et pour une source par
  entité, tout le périmètre. Les KRI saisis à la main et ceux du registre des risques restent
  visibles avec le seul droit des registres sensibles. Règle décrite dans docs/ROLES.md.

## [2.99.0] - 2026-12-05

### Changed

- **Supervision (NMS), pilote OpManager** (issue #1281) : d'après des constats vérifiés sur une instance OpManager de production par un contributeur (issue #1254). Une alarme dont l'équipement (`deviceName`) n'est pas dans la liste des équipements, comme une VM sur un hôte VMware, est rattachée par son nom affiché puis par son adresse IP. OpManager ne donnant ni début ni fin d'alarme, le plugin mémorise la première lecture où l'alarme est vue ouverte et la première où elle ne l'est plus (précision : l'intervalle entre deux lectures) : les alarmes effacées gardent leur gravité et leur durée, et entrent dans la comparaison au RTO des processus. La même alarme qui revient sur un appareil (même `alarmcode`) porte un badge « Alarme récurrente ». Une lecture qui dépasse la limite de 5 000 alarmes est signalée clairement à l'écran ; les alarmes ouvertes sont toujours gardées en premier. Restent à confirmer sur un vrai OpManager, sans rien supposer : l'heure portée par `modTimeLong` d'une alarme effacée, ainsi que le sens et le fuseau horaire de `fromTime` / `toTime`.

## [2.98.0] - 2026-12-05

### Fixed

- Indicateurs de risque (KRI) : la liste s'ouvre de nouveau rapidement. Le filtre des indicateurs visibles, appliqué à chaque requête de la liste, vérifiait chaque source automatique pour chaque entité active et reconstruisait à chaque fois la liste des sources ; il vérifie maintenant les droits une fois par source et le périmètre une fois par entité, et les indicateurs alimentés par une recherche enregistrée sont jugés sans relire leur recherche un par un. Mêmes colonnes, mêmes indicateurs visibles (#1263).

## [2.97.0] - 2026-12-05

### Added

- **Revue des accès : comptes Portainer et sujets Kubernetes de l'inventaire Docker** (issue #1269, mesures A.5.18 et A.8.2). Quand le plugin Inventaire Docker (0.20.0 et suivantes) est actif et fournit `Evidence::accessReview()`, une campagne de revue des accès a un onglet « Comptes des plateformes de conteneurs ». Au lancement, les comptes Portainer et les sujets Kubernetes des entités de la campagne sont figés dans une table de GRC, avec une suggestion d'après les écarts : utilisateur GLPI désactivé, à retirer ; administrateur, personne sans utilisateur GLPI, accès à tous les environnements ou écart grave, à examiner. Le gestionnaire de la campagne garde ou retire chaque accès (garder un compte à retirer demande un commentaire) ; rien n'est changé sur Portainer ni sur Kubernetes, un lien mène à la page du plugin pour agir. La date de dernière lecture de chaque plateforme est affichée, avec un avertissement si elle date de plus de 7 jours au lancement. Un bouton fige les comptes d'une campagne lancée avant cette version. La dernière revue visible sert de preuve sur les mesures A.5.18 et A.8.2. Sans le plugin, rien n'apparaît ; une revue déjà figée reste consultable.

## [2.96.0] - 2026-12-04

### Added

- **Pilote ManageEngine OpManager pour la Supervision (NMS)** (issue #1254). Un réglage « Type de NMS » dans le bloc du connecteur (Configuration > Plugins > GRC Manager > Connecteurs) choisit Zabbix (par défaut) ou OpManager, avec les champs propres à chacun ; les réglages de l'autre type sont gardés. Le pilote OpManager lit en lecture seule stricte les équipements (`listDevices` v2, page par page) et les alarmes (`listAlarms` de la période et alarmes en cours), rien d'autre : aucun acquittement, note ni effacement. Clé d'API envoyée dans l'en-tête `apikey`, chiffrée avec la clé de GLPI et jamais réaffichée ; même politique « Connexions sortantes » pour les adresses internes ; certificat TLS vérifié. Les équipements sont rapprochés des actifs GLPI par leur nom et leur adresse IP ; les alarmes alimentent les mêmes indicateurs de risque, preuves (A.8.16, A.8.6, A.5.30) et propositions d'incident ou de ticket. OpManager ne fournissant pas de SLA par ces appels, la disponibilité des services est masquée pour ce type. Pilote et faux serveur de test écrits uniquement d'après la documentation officielle de l'API REST d'OpManager.
- Identifiants des tables de supervision passés en `varchar(255)` et colonne `source` (outil lu) sur les trois tables, par une migration rejouable ; le contrôle numérique des identifiants reste propre au pilote Zabbix.

### Changed

- **La « Supervision Zabbix » devient « Supervision (NMS) »** (issue #1254, mesures A.8.16, A.8.6 et A.5.30). Le module lit désormais l'outil de supervision réseau par un pilote : Zabbix est le premier, sans aucun changement pour ses utilisateurs (mêmes appels en lecture seule, mêmes réglages, mêmes droits, même action automatique « zabbix », mêmes indicateurs de risque et mêmes preuves). Seuls les libellés du module et des indicateurs passent de « Zabbix » à « NMS ».

## [2.95.0] - 2026-12-04

### Fixed

- Tableaux de bord : après la mise à jour 2.93.0, le tableau de bord GRC pouvait ne plus s'afficher du tout. Une carte modifiée depuis l'écran natif (type de graphique, couleur) reçoit un nouvel identifiant ; la mise à jour remettait la carte d'origine par-dessus et GLPI refusait d'afficher la grille. La carte modifiée est maintenant reconnue, le doublon laissé par la 2.93.0 est retiré, une nouvelle carte ne se pose jamais sur une autre et la grille s'agrandit si besoin (#1253).

## [2.94.0] - 2026-12-02

### Fixed

- **Veeam : révisions de l'API de Veeam 13** (issue #1087). La révision 1.3-rev1 (Veeam 13.0.1) est proposée à côté de 1.3-rev0 et 1.3-rev2 (Veeam 13.1). Une nouvelle configuration utilise par défaut 1.3-rev0 au lieu de 1.1-rev2, marquée « dépréciée » par la documentation de Veeam 13 ; une révision déjà enregistrée n'est pas changée. Les révisions dépréciées (1.1 et 1.2, Veeam 12) restent proposées avec la mention « dépréciée par Veeam », et l'aide donne la révision de chaque version. D'après la table officielle des révisions ; non vérifié contre un vrai serveur.

## [2.93.0] - 2026-12-02

### Added

- **Base des événements de perte et cotation suggérée par l'historique** (issue #1183, exigence
  6.1.2). Pertes, quasi-accidents et gains reliés à un risque du registre et, au choix, à un ticket,
  un problème, un changement ou un incident de sécurité de GLPI ; page **Événements de perte** dans
  la rubrique Analyses de risques (même droit que le registre des risques, entités de la session). Les trois
  dernières années suggèrent la probabilité (fréquence annuelle des pertes et quasi-accidents) et
  l'impact (plus grande perte comparée aux critères d'impact économique) de chaque risque : onglet
  **Événements de perte** sur la fiche du risque, avec une alerte quand la cotation actuelle est plus
  basse, cadre des risques sous-estimés et carte du tableau de bord. Un incident de sécurité résolu
  ou clos se reporte sans double saisie (titre, date, risque, ticket et total de ses coûts repris),
  depuis la page ou l'onglet de l'incident. Critères (bornes financières de l'impact, bornes de
  fréquence de la probabilité) dans Configuration > Plugins > GRC Manager, onglet **Risques**. Rien
  n'est modifié automatiquement sur les risques.

- **Perte annuelle attendue des risques** (issue #1183, lot 2, exigence 6.1.2). À partir des
  événements de perte reliés à chaque risque : fréquence annuelle des pertes réelles sur les trois
  dernières années multipliée par la perte moyenne par événement, dans la devise de l'organisation
  (la même que pour les montants des événements). Affichée sur l'onglet **Événements de perte** de
  la fiche du risque, colonne **Perte annuelle attendue** du registre des risques (triable et
  filtrable, par exemple « >10000 »), carte **Perte annuelle attendue par catégorie de risque** du
  tableau de bord. Vide tant qu'aucune perte réelle n'est enregistrée sur la période ; recalculée à
  chaque saisie et chaque nuit (tâche automatique `lossexpectancy`).

- **Registre des risques en PDF : risque résiduel, cible et acceptations** (issue #1234). Le PDF passe en paysage et montre, pour chaque risque, le risque résiduel (probabilité, impact, niveau), le niveau cible, l'appétence et la tolérance applicables (taxonomie) et la position par rapport à l'appétence, avec une légende des niveaux et des positions. Une nouvelle section liste les acceptations formelles : signataire (et signature de la direction), date, justification, date d'expiration et état. Une valeur absente laisse la case vide. La justification devient aussi une colonne du registre, donc de son export CSV.

### Fixed

- **Recette des parcours de certification** (issue #1233) : petits défauts relevés en parcourant les
  écrans et les exports comme un responsable sécurité.
  - La fiche d'une revue de direction ou d'une formation affichait « N/A » au lieu de son titre ;
    même correctif pour les objectifs et les obligations de conformité (listes déroulantes).
  - « Objectifs ISMS » devient « Objectifs du SMSI » en français, comme dans le reste du plugin.
  - PDF d'un plan de continuité ou du plan de continuité des processus métier : l'en-tête affichait
    « Périmètre : 1 » au lieu du nom de l'entité ; le titre des PDF, plus compact, ne passe plus sous
    le filet de l'en-tête quand il tient sur deux lignes.
  - Dossier préparatoire de la revue de direction : une revue datée dans le futur n'ouvre plus la
    période proposée (qui pouvait ne durer qu'un jour) ; les pastilles des clauses ne sont plus
    tronquées.
  - Onglet « Demandes de preuves » d'un audit : l'adresse de l'espace auditeur est affichée à copier,
    et non plus comme un lien qui répondait « accès refusé » à l'administrateur ; l'exemple de fichier
    CSV est traduit.

- **Tableaux de bord du plugin conservés à la mise à jour** (issue #1241) : une mise à jour du plugin
  ne remet plus les cartes des tableaux de bord « GRC Manager » à leurs réglages d'origine. Le type
  de graphique choisi (barres horizontales, par exemple), la couleur, la taille, la place et le nom
  du tableau de bord sont gardés ; une carte retirée ne revient pas. Seules les nouvelles cartes
  proposées par une version sont ajoutées.

## [2.92.0] - 2026-12-01

### Added

- **Taxonomie hiérarchique des risques et appétence par catégorie** (issue #1181, ISO/IEC 27001
  clause 6.1.2, ISO/IEC 27005 et ISO 31000 : critères de risque déclinés par catégorie).
  - Configuration, onglet **Risques**, bloc **Taxonomie des risques** : ajout de familles aux cinq
    familles d'origine (stratégique, financier, conformité, fraude, réputation...) et de
    sous-catégories sur cinq niveaux au plus, avec un code court ; renommage ; suppression refusée
    tant qu'une catégorie porte des risques, des indicateurs ou des sous-catégories.
  - Page **Appétence et tolérance au risque** présentée en arbre : appétence, tolérance et
    déclaration d'appétence à chaque niveau, avec l'approbateur et la date ; une sous-catégorie sans
    réglage propre hérite de son parent le plus proche, puis de la famille (« Héritée de... »), et
    chaque ligne compte les risques ouverts dans, au-dessus de l'appétence et au-delà de la tolérance.
  - Fiche du risque : **sous-catégorie** (la famille la suit), **vélocité** (délai avant les effets)
    et **tendance** (en hausse, stable, en baisse), catégorie dont vient l'appétence appliquée.
  - Registre : colonnes et filtres **Sous-catégorie**, **Position par rapport à l'appétence**
    (enregistrée et recalculée à chaque changement d'appétence), **Vélocité** et **Tendance** ; les
    cartes du tableau de bord, les indicateurs et l'acceptation formelle tiennent compte de
    l'appétence héritée.
  - Mise à jour sans déplacement de données : les risques existants gardent leur famille, sans
    sous-catégorie, et leur position est calculée une fois.

- **Courriel quand un plan de traitement se termine sans atteindre le risque cible** (issue #1196,
  suite de l'issue #1182, exigences 6.1.3 et 9.1). Nouvel événement de notification du risque
  « Plan terminé, cible non atteinte », avec son modèle dans les langues du plugin, déclenché par la
  tâche automatique quotidienne `treatmenttarget` selon la même règle que la fiche du risque,
  l'onglet Revues de risque et la carte du tableau de bord (toutes les actions du plan terminées et
  risque résiduel au-dessus de la cible, ou pas réévalué). Destinataires par défaut : propriétaire
  du risque, responsables des actions du plan et personnes du profil « GRC - Gestionnaire des
  risques » dans l'entité du risque ; chacun ne reçoit le courriel que s'il peut lire ce risque. Un
  seul envoi par plan terminé : la mémoire de l'envoi est effacée quand une action est rouverte ou
  que la cible est atteinte. Notification modifiable dans Configuration > Notifications ; aucune
  donnée du risque n'est modifiée.

- **Connecteur Mantra (LibraCyber) : sensibilisation et simulations d'hameçonnage** (issue #1225,
  exigence 7.3 et mesure A.6.3). Lecture seule de l'API publique de Mantra
  (https://api.mantra.ms/docs/) : les leçons deviennent des formations en ligne notées sur 100
  (seuil de réussite de la société), la progression de chaque personne une participation (réalisée
  et réussie, à repasser, en attente) ; les simulations d'hameçonnage sont regroupées en une
  campagne par mois (ouvert, lien cliqué, informations communiquées, signalé), avec la tendance, les
  taux par service, la conservation et la formation de rattrapage existants. Personnes rapprochées
  des utilisateurs GLPI par adresse électronique ; seules les données utiles au suivi sont gardées.
  Réglages (identifiant et secret chiffré, société, entité, délai d'attente, synchronisation
  automatique et sa fréquence, essai de la connexion) dans Configuration > Plugins > GRC Manager,
  onglet **Connecteurs** ; page **Sensibilisation (Mantra)** dans Personnes et sensibilisation
  (synchronisation à la demande, personnes à accompagner, adresses sans utilisateur) ; onglet
  **Sensibilisation (Mantra)** sur la fiche de l'utilisateur ; deux cartes du tableau de bord.

## [2.91.0] - 2026-11-30

### Added

- **Délai d'attente réglable du connecteur SentinelOne** (issue #1206). Le délai d'attente des
  requêtes vers la console se règle dans la configuration du connecteur (Configuration > Plugins >
  GRC Manager > Connecteurs) : 20 secondes par défaut, de 5 à 300 secondes, pour les consoles qui
  répondent lentement. Il n'est plus nécessaire de modifier le code du plugin.

- **Vulnérabilités SentinelOne suivies dans « Vulnérabilités du parc »** (issue #1206). Dans Parc >
  Sécurité du parc > Vulnérabilités du parc, le cadre « Détectées sur les ordinateurs
  (SentinelOne) » remplace « Détectées par SentinelOne seulement » et suit chaque vulnérabilité
  applicative remontée par SentinelOne comme celles de la veille : date de première détection,
  criticité (CVSS, KEV, EPSS), échéance de la politique de délais de correction (classification de
  l'ordinateur et contexte compris), dérogation validée qui couvre la CVE, statut ouvert ou corrigé
  (une vulnérabilité que SentinelOne ne signale plus passe corrigée, et rouvre si elle revient), et
  ticket de remédiation lié à l'ordinateur, créé à la demande, un seul par vulnérabilité. Une ligne
  par ordinateur et CVE : la même CVE vue aussi par Wazuh ou trouvée par la veille sur le même
  ordinateur reste une seule ligne qui liste ses sources, et n'est plus répétée dans « Détectées par
  Wazuh seulement ». Les filtres « Prioritaires » et « En retard » s'appliquent au cadre. Le seuil de
  criticité minimale du connecteur (#1160) s'applique toujours avant l'enregistrement. À la mise à
  jour, les vulnérabilités SentinelOne déjà importées sont reprises, avec la date de leur dernière
  lecture comme première détection.

## [2.90.0] - 2026-11-30

### Added

- **Projets, politiques et procédures dans le plan de traitement d'un risque** (issue #1200, clauses 6.1.3 et 8.3). Un élément du plan de traitement peut désormais être un projet GLPI, une politique ou une procédure d'exploitation, en plus des actions libres : son statut suit l'élément lié (avancement et état du projet, approbation du texte ; une revue en retard est signalée), il compte comme les autres actions dans l'efficacité du traitement, la trajectoire et les rappels d'échéance, et le registre PDF résume le plan de chaque risque. Onglet « Risques traités » sur la fiche du projet, de la politique et de la procédure, limité aux risques des entités de la session. Les actions existantes restent des actions libres.

### Fixed

- **Bouton « Épingler ce panneau » des recherches enregistrées** (issue #1201, second point). Dans le
  registre des risques et les autres listes du plugin, épingler le panneau des recherches
  enregistrées (icône étoile) ne faisait rien : le script du cœur envoyait le type d'objet sans ses
  barres obliques inverses (« GlpiPluginGrcmanagerRisk »), que GLPI refusait. Le bouton envoie
  désormais le type complet ; le panneau reste ouvert au prochain affichage et se détache d'un
  nouveau clic, comme pour les listes du cœur.

## [2.89.1] - 2026-11-29

### Fixed

- **Colonnes choisies conservées dans les listes du plugin** (issue #1201). Les colonnes ajoutées
  dans la fenêtre des colonnes à afficher (vue personnelle ou vue globale réglée par un
  administrateur) n'apparaissaient qu'après un tri ou un changement de page, puis disparaissaient au
  chargement suivant de la page, par exemple après une reconnexion. Le registre des risques et les
  27 autres listes qui ont des colonnes par défaut suivent désormais la vue choisie ; ces colonnes
  par défaut ne s'appliquent plus que lorsqu'aucune vue n'existe. Les vues étaient bien
  enregistrées, seulement ignorées à l'affichage : elles réapparaissent telles quelles, sans rien
  refaire, et rien n'est réécrit dans les préférences.

## [2.89.0] - 2026-11-29

### Added

- **Efficacité du traitement des risques** (issue #1182, ISO/IEC 27001 clauses 6.1.3, 8.3 et 9.1).
  - Onglet **Revues** sur chaque risque : une revue datée garde un instantané de la cotation (niveaux
    et scores initial et résiduel, risque cible, traitement, avancement du plan) avec le constat de
    la personne qui revoit, et fixe la prochaine date de revue. Une courbe montre l'évolution des
    niveaux d'une revue à l'autre. Une revue enregistrée n'est jamais modifiée.
  - **Risque cible** par risque (colonne de la liste) : une fois toutes les actions du plan de
    traitement terminées, une alerte apparaît sur la fiche si le risque résiduel reste au-dessus de
    la cible, ou s'il n'a pas été réévalué. Carte du tableau de bord « Plans de traitement terminés
    sans atteindre la cible ».
  - **Acceptation signée** : toute acceptation peut être signée, puis renouvelée, depuis la fiche du
    risque, avec une date d'expiration (12 mois par défaut). Le propriétaire du risque ne peut jamais
    la signer (séparation des tâches, contrôlée par le serveur, y compris pour l'acceptation formelle
    au-delà de l'appétence). Carte « Acceptations de risque à renouveler » (expirées ou à moins de
    30 jours), colonne « Acceptation valable jusqu'au ».
  - **Profils prêts à attribuer** (configuration, onglet Risques) : gestionnaire des risques,
    propriétaire de risque, responsable de traitement, comité des risques et audit interne (lecture
    seule), créés d'un clic avec les seuls droits du plugin nécessaires, sans aucun accès au parc.

- **KRI alimentés par une recherche enregistrée de GLPI** (issue #1184, clause 9.1). Nouvelle source
  d'indicateur de risque « Recherche enregistrée de GLPI (nombre de résultats) » : le nombre de
  résultats d'une de ses recherches ou d'une recherche publique, compté sur l'entité du KRI et ses
  sous-entités, avec seuils, alertes et historique comme les autres sources. La recherche est
  exécutée par le moteur de recherche de GLPI avec les droits de la personne qui l'a choisie
  (relevé à la demande par elle seule, relevé quotidien par l'action automatique en ligne de
  commande) ; une recherche privée d'un autre utilisateur, un type de plugin ou à visibilité
  personnelle et un type que l'on ne lit pas en entier sont refusés ; le KRI n'est montré (fiche,
  liste, tableau de bord, rapport, alertes) qu'à qui remplit les mêmes conditions.
- **Rapport trimestriel au comité de direction** (issue #1184, clause 9.3). GRC > Analyses de
  risques > Rapport au comité des risques : risques SI et risques fournisseurs ouverts par niveau et
  leur carte, actions de traitement en retard et KRI de l'entité active et de ses sous-entités,
  comparés au trimestre précédent, en page et en PDF. Instantané trimestriel tenu à jour chaque jour
  par l'action automatique « riskcommitteesnapshot ».

### Changed

- Une acceptation formelle signée par la personne devenue propriétaire du risque ne vaut plus : elle
  doit être signée de nouveau par quelqu'un d'autre (issue #1182).

- **Chiffres des risques cliquables dans le tableau de bord** (issue #1184) : risques ouverts, par
  niveau, par catégorie, à revoir, risques fournisseurs par niveau et KRI par statut ouvrent la liste
  correspondante, avec les droits habituels de la liste.

## [2.88.0] - 2026-11-28

### Added

- **Échelle de conformité dans les questionnaires fournisseurs** (issue #1159, mesures A.5.19 à
  A.5.22). Chaque question d'un modèle a un type de réponse : « Oui / Non » (par défaut, celui de
  toutes les questions existantes, reprises sans changement) ou « Échelle de conformité » (Conforme,
  Partiellement conforme, Non conforme, Non applicable). La note compte Conforme pour 1 point,
  Partiellement conforme pour 0,5, Non conforme pour 0, multipliés par la pondération ; Non
  applicable est exclu du calcul. L'échelle s'affiche dans l'évaluation, sur la page du lien
  sécurisé, dans le fichier CSV exporté (dont les libellés sont reconnus au réimport) et dans
  l'aperçu avant enregistrement.

- Connecteur SentinelOne : réglage « Criticité minimale des vulnérabilités importées » (Configuration > Plugins > GRC Manager > Connecteurs). Les vulnérabilités applicatives sous le seuil sont écartées avant l'enregistrement, ce qui allège la base sur un grand parc ; par défaut tout est importé, comme avant. La criticité fournie par SentinelOne est utilisée, sinon le score CVSS ; relever le seuil n'efface pas les vulnérabilités déjà importées (#1160).

- **Matrice des risques de 3 à 5 niveaux sur chaque axe, indépendamment** (issue #1163, clause 6.1.2).
  Configuration > Plugins > GRC Manager, onglet Risques, bloc « Taille de la matrice » : en plus de
  4 x 4 et 5 x 5, on choisit 3 x 3, 3 x 5 (3 niveaux de probabilité, 5 d'impact), 5 x 3, 3 x 4,
  4 x 3, 4 x 5 ou 5 x 4. Le changement passe par l'écran de correspondance existant (aperçu de
  l'effet sur les risques, historique de chaque risque converti). Les couleurs de la nouvelle grille
  sont proposées d'après le score (seuils au quart, à la moitié et aux trois quarts du score
  maximal) et restent modifiables ; les libellés des niveaux se renomment comme avant (par exemple
  Faible, Moyen, Élevé pour la probabilité). Une matrice 4 x 4 ou 5 x 5 existante ne change pas.
  La carte des risques, l'import CSV, EBIOS RM et l'AIPD suivent la forme choisie.
- **Score avant et après traitement** (issue #1163, clause 6.1.3, risque résiduel). La fiche du
  risque montre côte à côte le score initial et le score résiduel (sur le score maximal de la
  matrice), avec leurs niveaux ; la liste des risques propose deux colonnes « Score initial » et
  « Score résiduel ». Le score résiduel est calculé et enregistré avec le niveau résiduel ; les
  risques déjà évalués sont remplis à la mise à jour.

- **Alertes Wazuh transformées en incidents de sécurité** (issue #1185, mesures A.5.24 à A.5.26).
  Assistance > Incidents de sécurité, onglet Import des alertes EDR : quand le plugin GLPI Wazuh est
  actif, le cadre « Alertes Wazuh à revoir » liste les alertes des 30 derniers jours sur les
  ordinateurs visibles, regroupées par règle et ordinateur (alertes répétées), avec le niveau de la
  règle, l'agent, les horodatages et un lien vers les alertes dans le plugin Wazuh, filtrables par
  niveau minimal. Les groupes cochés deviennent des incidents de sécurité (origine SIEM, gravité
  tirée du niveau, ordinateur rattaché, techniques MITRE ATT&CK de la règle) ; une alerte n'est
  importée qu'une fois et ses répétitions s'ajoutent à l'incident tant qu'il reste ouvert. Droit de
  créer un incident, lecture seule des tables du plugin Wazuh.
- **Ordinateurs avec des vulnérabilités critiques non traitées, d'après Wazuh** (issue #1185, mesure
  A.8.8). Parc > Sécurité du parc, cadre « Détectées par Wazuh seulement » : ordinateurs touchés par
  chaque vulnérabilité (nommés avec le droit de lecture des ordinateurs) et, en tête, les ordinateurs
  avec une vulnérabilité critique (CVSS de 9 ou plus) toujours signalée par Wazuh et sans dérogation
  validée en cours. Même indicateur en carte du tableau de bord et en source de KRI.

### Fixed

- Le risque créé depuis l'analyse des chemins d'attaque Active Directory reçoit de nouveau une
  probabilité et un impact de l'échelle configurée (au lieu des valeurs par défaut).

- **Ouverture d'une politique ou d'une procédure d'exploitation** (issue #1165). Avec un profil qui
  ne voit pas toutes les entités, la fiche plantait sur une erreur SQL (« Unknown column
  glpi_plugin_grcmanager_policies.entities_id ») : l'onglet natif « Base de connaissances » de GLPI
  11 et 12 filtre toujours sur l'entité de l'objet lié. La bibliothèque reçoit les colonnes attendues
  avec des valeurs fixes (entité racine, récursive) et reste commune à toutes les entités.

## [2.87.0] - 2026-11-27

### Added

- **Parcours de mise en conformité NIS2** (#1158) : nouvelle page à côté de la préparation à la
  certification ISO 27001 (GRC > Tableau de bord > Parcours de mise en conformité NIS2), visible
  quand le référentiel NIS2 est activé. Quatorze critères rangés en cinq groupes (champ et
  enregistrement, gouvernance, mesures de l'article 21, notification des incidents, conformité au
  quotidien), chacun avec l'article de la directive (UE) 2022/2555, son état calculé depuis les
  données de GRC, un bouton vers l'écran à compléter et son chemin dans le menu. Avec le ReCyF de
  l'ANSSI : catégorie de l'entité, mesures non couvertes, mesures mises en œuvre sans preuve
  jointe ; revues récurrentes (droits, comptes à privilèges, tests de restauration et de
  continuité). Même moteur que la préparation ISO 27001 : les étapes communes sont reprises telles
  quelles. Lecture seule, rien n'est modifié.

### Changed

- **Contrôles de sécurité communs v1.12.2** : parcours des pages en tranches parallèles (CI plus
  rapide) et éléments du cœur de GLPI reconnus par le contrôle lui-même ; 135 exceptions du
  parcours des pages deviennent inutiles et sont retirées. Restent les contrastes propres au
  plugin (#1149), les pages de calcul lentes et quelques cas isolés justifiés.

## [2.86.0] - 2026-11-24

### Added

- **Anciennes adresses vérifiées en CI** (issue #1050). Les pages déplacées (liste versionnée
  `tests/security/old-urls.txt`) et les anciennes ancres de la page de configuration doivent mener à
  leur nouvelle place, avec un fil d'Ariane, pour l'administrateur comme pour un lecteur, sous
  GLPI 11 et 12. Le lancement local du parcours de toutes les pages est documenté dans
  `tests/security/README.md`.

- **Rôles du SMSI : RSSI et DPO** (issue #1054, mesure A.5.2). Dans **Configuration > Plugins >
  GRC Manager**, onglet **Personnes et politiques**, le bloc **Rôles du SMSI** donne à chacun des
  deux rôles un **groupe GLPI** (titulaires et suppléants) et une **adresse e-mail générique**
  (`rssi@…`, `dpo@…`), stable quand la personne change ; le format de l'adresse est vérifié. Le
  groupe RSSI est celui qui lisait déjà les documents des audits internes : il ne se choisit plus
  que dans ce bloc. Les deux rôles, leurs membres actifs et leurs adresses sont affichés en tête de
  la **matrice des responsabilités** (rubrique **Organisation du SMSI**) et dans son PDF.
- **Notifications aux rôles du SMSI** (issue #1054). La notification « Nouvelles expositions à des
  fuites de données » propose les destinataires **Groupe DPO**, **Adresse générique du DPO** et
  **Adresse générique du RSSI** ; le groupe DPO est ajouté par défaut sur une nouvelle
  installation.

- **Surveillance des fuites de données avec XposedOrNot, gratuit** (issue #1055, mesure A.5.7). La
  surveillance n'exige plus de clé payante Have I Been Pwned : dans Configuration > Plugins >
  GRC Manager > **Connecteurs**, on choisit le fournisseur. XposedOrNot vérifie les adresses
  professionnelles sans clé, 20 au plus par passage (le service en accepte 25 par heure et 100 par
  jour), le passage suivant reprenant au même utilisateur ; une clé de domaine XposedOrNot gratuite
  (domaine vérifié sur leur tableau de bord) vérifie tout le domaine en une requête. Mêmes règles
  qu'avant : adresses des domaines déclarés seulement, registre sensible, alerte au groupe RSSI, clé
  chiffrée par GLPI. Le bouton « Tester la connexion » n'envoie aucune adresse réelle. Les résultats
  restent dans GRC > Personnel et sensibilisation > Expositions à des fuites. Une nouvelle
  installation sans clé Have I Been Pwned utilise XposedOrNot par défaut ; une installation qui a déjà
  une clé garde Have I Been Pwned.

- **Fin de support : correspondances proposées** (issue #1056, mesures A.8.8 et A.5.9). Sur
  **Parc > Sécurité du parc > Fin de vie et correctifs > Logiciels à surveiller**, les noms de
  l'inventaire qui ne sont reliés à aucun produit endoflife.date reçoivent une proposition, tirée
  du catalogue de l'API v1 (nom et alias des produits, identifiants CPE et purl). Rien n'est
  appliqué sans validation : on coche les propositions justes et on les accepte (elles deviennent
  des correspondances manuelles), on refuse les autres (elles ne sont plus proposées). Égalité
  exacte uniquement, jamais de ressemblance ; un terme trop vague ne donne rien. Le catalogue est
  relu au plus une fois par semaine, par « Mettre à jour maintenant » ou la tâche quotidienne.

- **Cartographie du SI, deuxième lot** (issue #1082) :
  - export de la carte en **CSV** et en **PDF**, pour le PCA/PRA et la documentation d'audit ;
  - onglet **Cartographie du SI** sur la fiche des ordinateurs, des matériels réseau et des processus
    métier : ce que touche la panne de l'équipement, ou ce dont dépend le processus ;
  - choix des **couches affichées**, et un clic sur une case **repart de cet élément**, sans
    JavaScript ;
  - calque des **flux inter-applicatifs**, lus dans la matrice des flux (flux actifs entre deux actifs
    GLPI ; la source dépend de la destination), tracés en pointillés et listés avec leur protocole et
    leurs ports.

- **Cartographie du SI, troisième lot** (issue #1082) :
  - nouvelle couche **VLAN et réseaux IP** entre le réseau physique et les serveurs, lue dans les
    objets natifs de GLPI : VLAN des ports réseau, réseaux IP des adresses, champ « Réseau » des
    matériels et relation « Réseau » des éléments d'une application. Le switch porte le VLAN, le VLAN
    porte les machines : la panne d'un switch remonte par ses VLAN. Un VLAN, un réseau IP ou un
    réseau peut servir de point de départ ;
  - **environnements des applications** (production, recette, préproduction : champ natif des
    applicatifs GLPI) : badge sur chaque application, tableau **Applications par environnement**
    avec leurs serveurs et instances, colonne dans les exports CSV et PDF, et filtre
    **Environnement des applications** qui ne parcourt que les applications de l'environnement choisi ;
  - onglet **Cartographie du SI** sur la fiche des applicatifs (ce dont l'application dépend,
    jusqu'au réseau) et applications proposées comme point de départ.

- **Cartographie du SI par couches, du switch au processus métier** (issue #1082, mesures A.5.9 et
  A.5.30). Nouvel onglet **Cartographie du SI** de la rubrique **Analyses de risques**, à côté de
  l'analyse d'impact et de l'effet domino. À partir d'un élément (matériel réseau, ordinateur,
  logiciel, application, instance de base de données, service Docker, processus métier), la page
  répond à « que touche la panne de cet équipement ? » (jusqu'aux processus métier du BIA, rangés
  par RTO) et à « de quoi dépend ce processus ? » (jusqu'au réseau). Quatre couches : réseau ;
  serveurs, postes et virtualisation ; applications ; processus métier. Rien n'est dessiné à la
  main : la carte lit les connexions réseau, les machines virtuelles (même UUID), les logiciels
  installés, les applications et instances de bases de données de GLPI, l'analyse d'impact de GLPI,
  les services de l'Inventaire Docker s'il est actif, et les dépendances des processus métier.
  Schéma SVG dessiné par le plugin (aucune bibliothèque externe), chaque case joignable au clavier,
  avec la liste par couche en équivalent textuel. Un élément que la personne ne peut pas voir est
  compté sans être nommé. Point d'extension pour d'autres sources de liens
  (`CartographySourcesProvider`).

- **Rapports des scanners de vulnérabilités** (issue #543, mesure A.8.8) : nouvelle page
  « Rapports des scanners de vulnérabilités » dans Parc > Sécurité du parc, groupe Vulnérabilités :
  - import du rapport XML de Greenbone Community Edition / OpenVAS (format « XML » de l'interface ou
    réponse get_reports du protocole GMP), lu en flux, sans réseau, DTD ni entité ; le fichier
    n'est pas conservé, et un rapport d'exemple fictif est téléchargeable ;
  - chaque constat (test, gravité CVSS, port, CVE, solution, qualité de détection) est rattaché à
    l'ordinateur GLPI visible du même nom, nom court ou adresse IP ; les hôtes non rapprochés sont
    listés et se rattachent à la main, choix repris aux imports suivants ;
  - un constat est unique par outil, hôte, port et test : rejouer un rapport ne crée aucun doublon,
    et un constat absent d'une analyse plus récente du même hôte passe « corrigé » ;
  - historique par import (constats par gravité, évolution, corrigés depuis l'analyse précédente),
    filtres par statut, gravité et ordinateur ;
  - ticket de remédiation lié à l'ordinateur, proposé et créé seulement sur un clic ;
  - preuve sur la fiche de la mesure A.8.8, source « Constats du scanner réseau » de l'onglet
    Sécurité 360° de l'ordinateur, KRI « Constats critiques ou élevés ouverts (scanner) ».
  Cadre commun des formats (Services\Scanner) prêt pour d'autres outils ; les formats du commerce
  (Nessus, Qualys, Rapid7) restent à l'issue #841.

- **Comptes à privilèges et coffre-fort de mots de passe** (issue #859, mesures A.5.17 et A.8.2).
  Nouvelle page **GRC > Accès et comptes > Comptes à privilèges** : éléments du coffre (comptes
  partagés, mots de passe des équipements) et membres, importés en CSV de métadonnées (Bitwarden,
  Vaultwarden par l'interface `bw`, solution PAM) ou, pour les membres, lus sur clic par l'API
  publique d'organisation de Bitwarden. Un fichier qui peut contenir un secret (mot de passe, code
  TOTP, notes, champs personnalisés) est refusé en entier. Écarts signalés : mot de passe non changé
  dans le délai choisi (onglet Personnes et politiques), personne partie qui a encore accès, membre
  inconnu de GLPI, administrateur du coffre sans connexion en deux étapes, compte d'administration
  d'un contrôleur de serveur absent du coffre. Repris dans un onglet des campagnes de revue des
  accès, en preuve des mesures A.5.17 et A.8.2 et dans la source de KRI « mots de passe partagés non
  changés ». Connexion à Bitwarden dans l'onglet Connecteurs ; lecture seule, rien n'est modifié.

### Changed

- **Contact du DPO sur les registres** (issue #1054). Le registre des traitements (article 30) et
  le registre des violations de données affichent le groupe DPO, ses membres et l'adresse
  générique, à la place du champ texte libre « Délégué à la protection des données », supprimé. La
  mise à jour reprend sa valeur : une adresse trouvée devient l'adresse générique, le reste est
  gardé comme note **à reprendre**, affichée sur les registres tant qu'aucun groupe ni adresse
  n'est choisi.

- **Version du plugin : composant commun** (issue #1064, parime/glpi-plugin-template#12). L'encadré de la configuration affiche la version installée, la dernière release publiée sur GitHub et un badge « À jour », « Mise à jour disponible » (avec liens vers les notes et l'archive) ou « Dernière version inconnue ». Quand la lecture échoue, il donne **la raison** (pas d'accès à GitHub, limite de requêtes, délai de 3 s dépassé, aucune release, réponse illisible) et la date de la dernière vérification réussie, dont le résultat reste affiché jusqu'à 7 jours. Cache de 12 h, nouvel essai une heure après un échec. Comme avant, aucun appel à GitHub tant que l'action automatique « checkupdate » de GLPI est désactivée : l'encadré le dit désormais. Remplace `GithubVersionChecker`.

- **Exceptions des contrôles de sécurité en fragments** (issue #1098). Les exceptions justifiées sont rangées par sujet dans `.glpi-security-exceptions.d/` (`1035-menus`, `1078-assertions-traduites`), le fichier racine ne garde qu'un en-tête qui renvoie au dossier. Une nouvelle exception s'ajoute en créant un fichier, ce qui supprime la première source de conflits entre lots. Les contrôles lisent exactement les mêmes 37 exceptions qu'avant. La règle est ajoutée à `docs/ARCHITECTURE.md` (« Ajouter une fonctionnalité sans conflit »).

- **Page de configuration** (issue #1110) : l'encadré « Version du plugin » est désormais le premier bloc affiché. Dans la liste de démarrage, l'étape « Cadrer la déclaration d'applicabilité » a maintenant un bouton « Ouvrir l'écran » et indique le chemin complet du menu (GRC & Conformité > Mesures de sécurité (SoA) > Cadrage de la SoA).

- **Contrôle de navigation et parcours de toutes les pages bloquants en CI** (issue #1114). La
  refonte de la navigation (#1035) étant terminée, le contrôle d'ergonomie (réglages, menus,
  en-têtes) et le parcours de toutes les pages (fil d'Ariane, onglets, accessibilité, pages
  refusées) ne sont plus de simples avertissements : une régression arrête la CI. Les écarts qui
  viennent de composants du cœur de GLPI sont listés, avec leur raison, dans
  `.glpi-security-exceptions.d/1114-parcours-pages`.
- **Configuration en sept onglets** (issue #1114). Les réglages des incidents de sécurité et des
  plans de continuité rejoignent l'onglet « Risques et incidents » ; l'ancienne adresse
  `config.php?tab=incidents` ouvre ce nouvel onglet.

- **Configuration sans porte d'entrée vers l'exploitation** (issue #1121) : les blocs Sauvegardes, Veeam, Messagerie et DNS, Uptime Kuma et Zabbix n'ont plus de lien « Voir les résultats » ; ils indiquent le chemin de l'écran dans le menu (Parc > Sécurité du parc > …).

- **Accueil de la rubrique Risques : cartes parlantes** (issue #1128). « Risques » devient « Registre des risques », « Risques signalés » devient « Signalements à trier », et chaque carte porte un court sous-titre qui dit à quoi elle sert. Les cartes des rubriques acceptent désormais un titre et un sous-titre facultatifs (`parentCard()` de la rubrique, options `card_title` et `card_description` d'une sous-page). Aucun droit ni écran modifié.

### Fixed

- **Tests indépendants de la langue de l'interface** (issue #1078). Les tests qui comparaient un libellé traduit passaient en anglais (CI) et échouaient en français (instance de développement), ou l'inverse. Les données de test qui ressemblaient à un libellé ont été renommées ; les tests qui vérifient un libellé forcent l'anglais pendant leur exécution (`ForcesEnglishLanguage`) et sont déclarés dans `.glpi-security-exceptions`, comme les catalogues testés dans une langue passée explicitement. Le contrôle commun « assertions sur un libellé traduit » bloque désormais la CI.

- **Test de la cartographie indépendant de la langue** (suite de l'issue #1078). Un test du premier lot de la cartographie comparait le libellé d'interface « Serveur » ; depuis que le contrôle des assertions traduites bloque la CI, il faisait échouer `dev` et toutes les PR. Il utilise maintenant une valeur fictive.

- **Contrôleurs de gestion des serveurs (Redfish) : ressources lues aux emplacements documentés** (issue #1085). La politique de sécurité DMTF est lue au bon endroit (`TLS.Server.Allowed.Versions`, avec `Denied.Versions` prioritaire et les valeurs `ALL` et `NONE`) : l'ancien chemin ne trouvait jamais rien et le test reprenait l'erreur. Le mode de sécurité `SecureStandard` d'iLO 7 (équivalent de HighSecurity, mode par défaut) est reconnu comme « TLS 1.2 et plus seulement ». Le certificat HTTPS est aussi cherché dans le service de certificats DMTF (`CertificateLocations`) et, pour HPE iLO, dans `SecurityService/HttpsCert` quand les protocoles réseau ne donnent pas de lien. La santé du châssis lit d'abord `ThermalSubsystem` et `PowerSubsystem`, les ressources `Thermal` et `Power` (dépréciées depuis Chassis v1_15_0) restant lues à défaut. Tests sur une copie partielle de la maquette publique DMTF public-rackmount1. Non vérifié contre un vrai contrôleur HPE, Dell ou Lenovo.

- **Veeam : révisions de l'API d'après la documentation officielle** (issue #1087, lot 1). L'aide de la configuration indiquait à tort que la révision 1.1-rev2 fonctionne à partir de Veeam 12.1 : d'après la table officielle des révisions, elle arrive avec Veeam 12.2 (1.1-rev1 avec 12.1, 1.2 avec 12.3). L'aide est corrigée et la révision 1.3-rev2 de la documentation actuelle (Veeam 13) est proposée. Les sources sont citées dans le code. Non vérifié contre un vrai serveur : la négociation automatique de la révision et la dépréciation éventuelle de 1.1-rev2 en v13 attendent le test sur la VM du laboratoire.

- **Avertissements lisibles** (issue #1114). Les messages d'avertissement écrits en jaune (contrôles
  d'une violation de données, recette d'une mise en production, matrice des responsabilités,
  acceptation d'un risque, appétence, import de risques, atelier 5 EBIOS, développement sécurisé,
  applications approuvées, résumé de contexte) utilisent la variante foncée du jaune : le contraste
  avec le fond atteint le niveau AA.
- **Barres d'onglets sur une seule ligne et lisibles** (issue #1114). Les barres des rubriques et
  de la configuration ne passent plus à la ligne (onglets plus serrés, défilement horizontal si
  besoin) ; leurs libellés gardent la couleur du texte quelle que soit la palette de GLPI.
- **Chiffres clés du tableau de bord lisibles** (issue #1114) : couleurs des cartes choisies pour
  un contraste d'au moins 4,5:1 avec le texte que GLPI y écrit.
- **Liens reconnaissables sans la couleur** (issue #1114) : les liens placés dans un texte des
  écrans du plugin sont soulignés.
- **Pages sans écran propre** (issue #1114). Les points d'envoi des formulaires des onglets, le
  changement de taille de la matrice des risques, le dossier de revue de direction, les comptes des
  contrôleurs de serveurs et les réponses fournisseur hors ligne, ouverts directement, répondent
  « requête invalide » au lieu de renvoyer vers l'accueil ou un autre écran.
- **Écrans atteignables par le menu** (issue #1114) : la liste des événements de conformité
  s'ouvre depuis le calendrier, les nomenclatures SBOM depuis le développement sécurisé.

- **Purge du jeu de données des tests de sécurité** (issue #1125). `tests/security/purge.php` ne cherchait la charge XSS que dans les noms et les titres : le produit canonique piégé (fabricant, produit), sa référence CPE et son alias restaient en base, et le passage suivant de `setup.php xss` échouait sur une instance partagée. Dans les tables du plugin, toute colonne de texte contenant le marqueur `xss-canary` est maintenant purgée, ce qui couvre aussi les fragments `setup-xss.d/`. Le marqueur n'existe dans aucune donnée réelle.

- **Tests de sécurité** (issue #1132) : la matrice d'accès ne compte plus la photo mensuelle de maturité, écrite par la tâche automatique de GLPI et non par le profil testé.

- **Comptes à privilèges : élément jamais modifié** (issue #1145). Bitwarden et Vaultwarden laissent
  `passwordRevisionDate` vide tant que le mot de passe n'a jamais été changé : l'import CSV retient
  alors la date de création de l'élément (`creationDate`) au lieu de signaler « date inconnue ».
  Constaté en vrai contre Vaultwarden (brique du laboratoire de test).

## [2.85.0] - 2026-11-23

### Added

- **Onglet Sécurité sur la fiche Fournisseur** (#1040) : les risques fournisseurs du fournisseur,
  leur niveau, la dernière évaluation (score et statut), la prochaine réévaluation (signalée si
  elle est dépassée), un bouton **Évaluer ce fournisseur** (risque prérempli) et l'accès à ses
  questionnaires. Lecture avec le droit des risques fournisseurs, dans les entités de la session.

- **Liste de démarrage dans l'onglet Général de la configuration** (#1046) : six étapes de mise
  en route (référentiels choisis, matrice des risques validée, droits donnés à un profil, groupe
  RSSI choisi, un connecteur lu avec succès, SoA cadrée), avec un pourcentage d'avancement et,
  pour chaque étape, un bouton vers le réglage concerné. Chaque étape est lue dans l'existant,
  rien n'est modifié. Une fois tout fait, la liste se replie sur une ligne. Réservée aux
  personnes qui peuvent modifier la configuration du plugin.

- **Plans de continuité et de reprise** (#1083, mesures A.5.29 et A.5.30, ISO 22301) : nouvel
  onglet **Assistance > Crise et continuité > Plans de continuité et de reprise**, dans le groupe
  « Se préparer », juste après les scénarios de crise.
  - Quatre types : PCA et PRA (activités métier), PCI et PRI (systèmes informatiques). Chaque plan
    réunit son périmètre, ses critères et son autorité de déclenchement, ses rôles et contacts, ses
    étapes, ses solutions de repli, ses dépendances et ordre de reprise, sa communication, sa
    cellule de crise et son astreinte (groupes GLPI).
  - Le plan est lié aux processus métier qu'il couvre, avec leurs DMIA/PDMA (RTO/RPO) et leur durée
    maximale d'interruption issues du BIA, et le dernier test de reprise de chaque processus (écart
    signalé au-delà du RTO), ainsi qu'aux scénarios de crise et aux fournisseurs concernés. Un
    nouvel onglet sur la fiche d'un processus liste les plans qui le couvrent.
  - Versions et approbation : la demande fige la version (contenu et empreinte SHA-256, gardés
    dans l'historique et imprimables) ; l'approbateur désigné sur le plan, sinon les approbateurs
    par défaut des politiques, approuve ou refuse (commentaire obligatoire). Le contenu reste figé
    pendant l'approbation et après ; une nouvelle version le rouvre, la version approuvée restant
    en vigueur jusque-là. La date de revue est calculée à l'approbation.
  - Tests du plan : date, type d'exercice, résultat, exercice de crise du plugin, écarts constatés,
    transformés à la demande en non-conformité (A.5.30) rattachée au test.
  - Impression en PDF (version actuelle ou version figée) pour consulter le plan quand GLPI est
    indisponible, avec les contacts officiels à prévenir.
  - Indicateurs sur la page d'accueil de la rubrique et dans la liste : plans non approuvés, revue
    dépassée, plans jamais testés ou testés il y a plus d'un an, processus critiques sans plan.
    La fiche signale aussi un responsable ou un approbateur parti (compte inactif).
  - Preuve sur les mesures A.5.29 et A.5.30 de la SoA : plans par type, approuvés, testés dans
    l'année, revues dépassées.
  - Réglages dans **Configuration > Plugins > GRC Manager**, onglet **Incidents et continuité** :
    périodicité de revue par défaut, rappel avant la date de revue, modèle proposé pour un nouveau
    plan. Le menu étant gardé dans la session, l'onglet apparaît à la connexion suivante.

- **Fournisseurs liés à un risque général** (#1095) : sur la fiche d'un risque (Risques >
  Registre des risques), la nouvelle rubrique « Fournisseurs liés » permet de choisir un ou
  plusieurs fournisseurs GLPI concernés, en plus des actifs de la CMDB, par la même liaison.
  Seuls les fournisseurs que la personne peut lire (droit Fournisseurs, entités de la session)
  sont proposés et affichés ; un lien qu'elle ne voit pas est conservé à l'enregistrement. Sur
  la fiche du fournisseur (Gestion > Fournisseurs), l'onglet « Sécurité » montre ces risques dans
  une section séparée, « Risques généraux liés à ce fournisseur », avec leur niveau. Un
  fournisseur supprimé définitivement n'est plus lié à aucun risque. Le registre des risques
  fournisseurs (évaluation par questionnaire) reste inchangé.

- **Délégation des décisions du SMSI pendant une absence** (#618, 5.3, A.5.3) : le suppléant
  qu'une personne déclare dans GLPI (préférences, onglet « Suppléants », avec une date de début et
  une date de fin) prend pour son compte, pendant cette période seulement, les décisions qui lui
  sont confiées nommément : lignes d'une revue des accès, approbation d'une version de la SoA ou
  d'une politique. Les types délégables se choisissent dans la configuration (encadré
  « Délégation pendant une absence ») ; aucun ne l'est par défaut, et les dérogations et
  acceptations de risque, qui tiennent à un droit, ne le sont jamais. Le suppléant n'obtient aucun
  droit : il voit dans « Mon espace GRC », « Mes revues d'accès » et les pages d'approbation les
  seules décisions qui attendent l'absent, jamais son propre compte, et ne vote pas deux fois sur
  une version qu'il approuve lui-même. Une période sans date de fin ne délègue rien ; la
  délégation cesse d'elle-même à la fin de l'absence. Chaque décision s'affiche « X pour le compte
  de Y » (historique, procès-verbal et rapport PDF, notifications) et figure dans le journal des
  décisions déléguées (qui, pour le compte de qui, quand, sur quoi, période d'absence) et dans le
  journal d'audit.

- **Applications et services en ligne approuvés** (#622, mesure A.5.23) : sur chaque application de
  GLPI (Parc > Applications), un onglet « Usage autorisé » à côté de la fiche « Développement
  sécurisé » (#777), sans registre en double : statut (en évaluation, approuvée, approuvée avec
  restrictions, refusée), fournisseur et logiciel de GLPI liés, responsable, services utilisateurs,
  hébergement (en ligne ou sur site), dates de début et de fin d'usage, cas d'usage autorisés et
  restrictions, données les plus sensibles autorisées (échelle de confidentialité de la
  classification C/I/D, avec alerte si la classification de l'application la dépasse), dérogations
  accordées (registre des dérogations) et revue tous les N mois (12 par défaut). Nouvelle page
  « Applications approuvées » de la rubrique Risques : registre avec badges, indicateurs (décisions,
  revues en retard, fiches à compléter) et rapprochement avec l'inventaire logiciel (logiciels
  installés refusés ou encore en évaluation, logiciels hors registre les plus installés, filtre par
  catégorie), en lecture seule. Onglet « Applications autorisées » des préférences : la liste des
  applications approuvées et de celles à ne pas utiliser, lisible par tous les utilisateurs, même
  sans droit sur le plugin. Tâche automatique « approvedappreview » : à l'échéance de la revue, un
  ticket de réévaluation pour le responsable (un seul tant qu'il reste ouvert) ; aucun statut n'est
  changé automatiquement. Preuve sur la fiche de la mesure A.5.23.

- Test d'accessibilité de bout en bout (#663) : axe-core sur quinze pages clés, en thème clair et
  sombre ; la CI échoue si une violation grave d'une règle déjà corrigée revient.

- **Trajectoire projetée du risque** (#871, 6.1.3 et 8.3) : nouvel onglet « Trajectoire projetée »
  sur chaque risque. Un graphique montre le niveau prévu dans le temps d'après les échéances du plan
  de traitement (du niveau actuel au niveau visé après traitement, chaque action comptant pour une
  part égale), comparé au niveau réel d'après les actions terminées, avec la date du jour et le
  niveau visé. Badges du niveau actuel et visé, de l'avancement (dans les temps, en retard, en
  avance, plan terminé), du nombre d'actions terminées et de la dernière échéance ; tableau des
  jalons avec le niveau attendu après chacun ; alerte pour les actions sans échéance. La
  cartographie des risques gagne une carte « Trajectoire projetée du registre » : somme des scores
  des risques à réduire ou à transférer (non clos), prévue et réelle, et l'état du plan de chaque
  risque, les retards en premier. Lecture seule, dans les entités de la session, à partir des
  données existantes (cotation, risque résiduel, actions du plan) : rien n'est enregistré ni
  modifié.

- **Récapitulatif par e-mail de ce qui attend chaque personne** (#877, 7.4) : un seul e-mail
  reprend ce qu'affiche « Mon espace GRC » (actions, revues, tests, preuves, politiques à lire,
  formations, audits...), du plus urgent au moins urgent, au lieu de notifications isolées.
  Chacun choisit dans l'encadré « Récapitulatif par e-mail » de « Mon espace GRC » : chaque jour,
  chaque semaine (par défaut) ou aucun récapitulatif (seulement les notifications habituelles, au
  fil de l'eau), et peut se l'envoyer tout de suite. Le contenu est lu avec les droits, les
  entités et la langue de la personne ; un récapitulatif vide n'est jamais envoyé, et le message
  ne part qu'à la personne concernée. Tâche automatique « personaldigest » désactivée à
  l'installation ; notification modifiable « GRC Manager - Votre récapitulatif GRC », traduite
  dans les langues du plugin, supprimée avec son modèle à la désinstallation.

### Changed

- **Page de configuration du plugin en onglets** (#1036) : les réglages, jusqu'ici sur une seule
  longue page, sont rangés en huit onglets (Général, Référentiels, Risques, Mesures, audits et
  preuves, Personnes et politiques, Incidents et continuité, Connecteurs, Parc). Aucun réglage
  ne change. L'onglet ouvert est dans l'adresse (`front/config.php?tab=risks`...) et seul cet
  onglet est chargé : la page s'ouvre bien plus vite. Les anciens liens vers un bloc
  (`config.php#grcmanager-recyf`...) ouvrent le bon onglet. La page est rangée sous
  Configuration > Plugins (et plus sous « Outils »). Un onglet n'apparaît que si l'on a le droit
  d'au moins un de ses réglages ; en lecture seule, les boutons d'enregistrement ne sont plus
  affichés (groupe RSSI des audits, module des incidents, enrichissement NVD, matrice des
  risques).

- **Rubriques de menu déclarées par fichier** (#1037, fondation de la navigation simplifiée #1035) :
  chaque rubrique du menu (son secteur GLPI, sa place, son droit et ses sous-pages) est décrite
  dans son propre fichier, et les pages en tirent leur fil d'Ariane et leur barre d'onglets. Le
  menu, les fils d'Ariane et les barres d'onglets restent identiques ; les prochaines versions
  pourront ainsi ranger des écrans dans Assistance, Parc ou Gestion sans changer leurs adresses.
- **Barre d'onglets des rubriques accessible au clavier** (#1037) : onglet courant annoncé aux
  lecteurs d'écran et focus visible.

- **Menu GRC en rubriques aux noms parlants** (#1038, navigation simplifiée #1035). Les grandes
  rubriques fourre-tout (« Conformité » et ses 25 onglets, « Opérations », « Audits et
  amélioration ») sont découpées en rubriques de 7 écrans au plus, compréhensibles sans connaître la
  norme : Tableau de bord, Mon espace GRC, Risques, Analyses de risques, Mesures de sécurité (SoA),
  Politiques et procédures, Audits et preuves, Non-conformités et amélioration, Réglementations, Vie privée
  (RGPD), Accès et comptes, Personnel et sensibilisation, Organisation du SMSI. Les adresses des
  écrans et les droits ne changent pas ; le fil d'Ariane suit le nouvel emplacement.
- **Page d'accueil de chaque rubrique** (#1038) : en cliquant sur une rubrique du menu, on voit
  d'abord ce qui vous attend dans cette rubrique (retards en tête, repris de « Mon espace »), puis
  ses écrans en cartes groupées par thème. Seuls les écrans que votre profil peut ouvrir sont
  montrés ; un référentiel désactivé n'apparaît pas. L'onglet de la page principale de la rubrique
  (par exemple la liste des risques) reste dans la barre d'onglets.
- **Écrans désormais joignables par le menu** (#1038) : la carte des risques, le catalogue de
  risques types et l'import des risques (onglets de Risques, l'import n'est plus rangé dans
  « Outils ») ; les registres ReCyF et ACN (Réglementations, seulement si leur référentiel est
  activé) ; les décisions déléguées (Organisation du SMSI, plus dans « Outils »). Le bouton
  « Décisions déléguées » de la configuration est retiré : la configuration ne garde que le réglage.
- **Applications approuvées** (#1038) passent de Risques à Politiques et procédures (politique
  d'usage des services en ligne, A.5.23) ; les expositions à des fuites de données passent de
  Sécurité technique à Personnel et sensibilisation.

- **Parc > Sécurité du parc** (#1039, navigation simplifiée #1035) : les écrans de sécurité technique
  quittent le menu GRC pour le menu Parc, là où l'on cherche la sécurité d'un actif. Une page
  d'accueil range en cartes les 20 écrans, en six groupes : Vulnérabilités, Fin de vie et correctifs,
  Durcissement, Supervision, Sauvegardes et réseau, Sites et développement (sécurité physique,
  développement sécurisé et sécurité du code, venus de la rubrique des mesures). La barre d'onglets
  montre l'accueil et un onglet par groupe ; une seconde barre montre les pages du groupe ouvert. Le
  fil d'Ariane suit : « Parc > Sécurité du parc > … ». Les adresses des pages ne changent pas.
- **Fin de vie constructeur des modèles de matériel** (#1039) : ce n'est plus un réglage de la
  configuration, mais une donnée du parc. Elle se saisit dans un nouvel onglet « Fin de vie
  constructeur » des fiches de modèles de GLPI (ordinateurs, écrans, matériels réseau, imprimantes,
  téléphones, périphériques…), ou pour tous les modèles en service dans Parc > Sécurité du parc >
  Fin de vie des matériels. La configuration garde le seuil d'alerte, commun avec la fin de support ;
  l'ancien lien et l'ancien formulaire de la configuration mènent à la nouvelle page.
- **Actions « … maintenant » hors de la configuration** (#1039) : « Mettre à jour maintenant » et les
  correspondances avec les produits d'endoflife.date sont sur « Logiciels à surveiller » ; « Envoyer
  le rapport maintenant » est sur « Vulnérabilités du parc ». La configuration ne garde que les
  réglages (activation, seuil, fréquence et destinataires) ; les anciens envois restent acceptés
  pendant une version et mènent au nouvel écran. Les droits ne changent pas.

- **Sécurité des fournisseurs rangée dans Gestion** (#1040) : nouvelle rubrique **Gestion >
  Sécurité des fournisseurs**, juste après Fournisseurs, avec sa page d'accueil (risques
  fournisseurs à réévaluer, écrans en cartes). Elle regroupe le registre des risques fournisseurs
  (venu de la rubrique Risques du menu GRC), les modèles de questionnaire fournisseur (autrefois
  sans entrée de menu) et le registre d'informations DORA (venu des mesures de sécurité, montré
  seulement si le référentiel DORA est activé). Les adresses des pages ne changent pas, les droits
  non plus.
- **Lien sécurisé du fournisseur réglé dans la configuration seulement** (#1040) : l'autorisation
  de répondre par lien sécurisé s'enregistre depuis Configuration > Plugins > GRC Manager, onglet
  Général ; la page de relecture des réponses ne l'enregistre plus elle-même. Un ancien envoi
  reste accepté pendant une version et mène à l'onglet.

- **Assistance > Incidents de sécurité et Crise et continuité** (#1041) : tout ce qui sert à
  traiter un incident ou une crise est dans le menu Assistance, à côté des tickets, des problèmes
  et des changements.
  - « Incidents de sécurité » est placé juste après « Changements » (et non plus après
    « Changements récurrents »). Ses liens d'en-tête deviennent des onglets de rubrique :
    Playbooks de remédiation, Import des alertes EDR, Journal d'audit de sécurité.
  - Nouvelle entrée « Crise et continuité », juste après : page d'accueil à cartes groupées
    (Se préparer, S'entraîner, Communiquer) et onglets Processus métier, Scénarios de crise
    sécurité, Exercices de crise, Programme des tests de reprise, Modèles de messages de crise.
    Les exercices, processus et scénarios quittent la rubrique « Opérations » du menu GRC ; les
    modèles de messages, l'en-tête des incidents. Fil d'Ariane « Assistance > … ».
  - SentinelOne : le bouton « Lire maintenant », le résultat de la dernière lecture et les agents
    sans ordinateur GLPI passent de la configuration à la page Import des alertes EDR, avec les
    alertes à examiner. L'onglet Connecteurs garde l'adresse, le jeton, l'entité, le test de
    connexion et la date de la dernière lecture. Un ancien envoi « Lire maintenant » depuis
    la configuration reste accepté pendant une version et ouvre la nouvelle page.
  - Les adresses des pages et les droits ne changent pas.

- **Connecteurs de supervision réglés dans la configuration** (#1042) : la connexion à Zabbix,
  à Uptime Kuma et à Veeam Backup & Replication, ainsi que le serveur DNS des contrôles de
  messagerie, se règlent désormais dans Configuration > Plugins > GRC Manager, onglet
  **Connecteurs** : un bloc par connecteur avec l'adresse, le secret (chiffré par GLPI, jamais
  réaffiché), **Tester la connexion** et la date de la dernière lecture. Les actifs à superviser
  (Zabbix) et les seuils (Uptime Kuma) suivent leur connecteur ; les actifs à sauvegarder et les
  fréquences attendues passent dans l'onglet **Parc**. Les pages d'exploitation gardent les
  résultats, le bouton « Lire maintenant » et un bouton **Régler la connexion**. Un ancien envoi
  de réglage depuis ces pages reste accepté pendant une version et mène au bon onglet. Les droits
  ne changent pas.

- **Connecteurs d'identité et de code réglés dans la configuration** (#1043) : l'application
  Microsoft Entra ID / Microsoft Graph (locataire, identifiant, secret) et la connexion à GitHub et
  GitLab (jetons, serveurs, lecture automatique) se règlent désormais dans Configuration > Plugins >
  GRC Manager, onglet **Connecteurs** : un bloc par connecteur avec les secrets chiffrés par GLPI et
  jamais réaffichés, **Tester la connexion** (une demande de jeton pour Graph, une lecture sans
  donnée pour GitHub et GitLab) et la date de la dernière lecture. Les groupes d'accès distant de la
  couverture MFA passent dans l'onglet **Personnes et politiques**. Les pages Couverture MFA, Droits
  sur les partages et Sécurité du code gardent les résultats, la lecture sur clic et un bouton
  **Régler la connexion**. Un ancien envoi de réglage depuis ces pages reste accepté pendant une
  version et mène au bon onglet. Les droits ne changent pas.

- **Règles et seuils du parc dans l'onglet Parc de la configuration** (#1044) : la règle « quels
  ordinateurs doivent être chiffrés », les délais cibles des correctifs par criticité, les
  éditeurs de logiciels surveillés (et l'alerte avant l'échéance des licences) et la
  journalisation attendue se règlent désormais dans Configuration > Plugins > GRC Manager > Parc.
  Les pages Chiffrement des disques, Correctifs de sécurité, Licences logicielles et Couverture de
  la journalisation gardent le résumé de la règle en vigueur et un bouton « Modifier dans la
  configuration ». La déclaration des clés de récupération, les imports de journaux et les
  déclarations de plateforme restent sur leur page. Les droits ne changent pas. Un ancien
  formulaire envoyé depuis ces pages est encore accepté pendant une version : le réglage est
  enregistré et l'on arrive sur l'onglet Parc avec un message.

- **Réglages des audits et des preuves dans la configuration du plugin** (#1045) : les
  réglages du programme d'audit (cycle par défaut, formations qualifiantes des auditeurs), de la
  préparation à la certification (dates, responsable, seuils, délais conseillés) et du dossier de
  preuves (taille maximale de l'archive) sont dans Configuration > Plugins > GRC Manager >
  Mesures, audits et preuves. L'entité financière qui tient le registre DORA (LEI, nom, autorité…)
  est dans l'onglet Référentiels, à côté de l'activation de DORA, et n'apparaît que si DORA est
  activé. Chaque page d'exploitation garde un cadre « Régler » qui mène au bon onglet ; le
  registre DORA affiche un résumé de l'entité et ce qui manque. Les droits ne changent pas. Un
  ancien formulaire envoyé depuis la page est encore accepté pendant une version : il enregistre
  et ouvre le nouvel emplacement avec un message.

- **La configuration ne sert plus de porte d'entrée vers l'exploitation** (#1046) : les liens
  « Ouvrir le registre ReCyF / ACN », « Ouvrir les contrôles de cohérence », « Ouvrir les
  campagnes de maturité », « Voir la liste du personnel », « Voir les simulations
  d'hameçonnage » et le lien vers l'appétence au risque sont retirés des blocs de réglage. Ces écrans restent dans le menu GRC.
- L'écran de changement de taille de la matrice des risques est rangé dans Configuration >
  Plugins (fil d'Ariane de la page de configuration, et plus « Outils ») ; le retour mène à
  l'onglet Risques, sur le bloc de la matrice (#1046).

- **Rubrique « Non-conformités et amélioration »** (#1047, navigation simplifiée #1035) : la rubrique
  « Amélioration continue » du menu GRC change de nom, pour qu'on sache sans connaître la norme
  qu'on y trouve les non-conformités (avec le stock des écarts, les objectifs et les revues de
  direction). Les adresses des écrans et les droits ne changent pas.
- **Création et import des référentiels personnalisés dans la configuration** (#1047) : définir un
  référentiel est un réglage. Le modèle de fichier, l'analyse d'un fichier, l'import confirmé, la
  nouvelle version et la liste des référentiels importés sont désormais dans Configuration >
  Plugins > GRC Manager, onglet Référentiels, juste après la famille « Référentiels
  personnalisés ». L'évaluation reste dans GRC & Conformité > Réglementations : la page
  d'évaluation et l'auto-évaluation des exigences d'un référentiel importé (rangée avec elle),
  avec un lien vers la configuration pour les profils qui peuvent créer ou modifier un
  référentiel. L'ancienne adresse `front/customframework.php` mène au nouveau bloc ; l'ancien envoi
  de son formulaire reste accepté pendant une version. Les droits ne changent pas.

- **Nouveau menu : déconnectez-vous puis reconnectez-vous** (navigation simplifiée #1035, #1047).
  GLPI garde le menu en mémoire pendant la session : les nouvelles rubriques du menu GRC et les
  entrées ajoutées aux menus Assistance, Parc et Gestion n'apparaissent qu'à la connexion suivante.
  Les adresses des écrans et les droits ne changent pas.
- **Audit de l'Active Directory dans « Accès et comptes »** (#1047) : l'audit de l'Active Directory
  et d'Entra ID (rapports PingCastle, chemins d'attaque) porte sur les comptes et leurs droits ; il
  quitte Parc > Sécurité du parc pour la rubrique GRC & Conformité > Accès et comptes. Son adresse ne
  change pas.
- **Délégation pendant une absence : réglage enregistré par la configuration** (#1047) : le choix
  des décisions délégables (Configuration > Plugins > GRC Manager, onglet Personnes et politiques)
  est enregistré par la page de configuration et non plus par la page du journal des décisions
  déléguées. L'ancien envoi reste accepté pendant une version.

- **Référentiels rangés par famille** (issue #1053). L'onglet Référentiels de la configuration range les référentiels en six familles repliables, chacune avec le nombre de référentiels actifs : normes ISO, réglementations européennes, guides nationaux, sectoriels, catalogues de mesures et personnalisés (avec le lien d'import). **NIS2** n'a plus qu'un interrupteur, avec dessous ses déclinaisons nationales, France (ReCyF) et Italie (ACN), actives seulement avec NIS2. Les publications de l'**ANSSI** (guide d'hygiène, MonServiceSécurisé, ReCyF) forment un seul bloc ; ReCyF coché à un endroit l'est aussi à l'autre. L'évaluation par référentiel et les correspondances de la fiche d'une mesure suivent les mêmes familles. Les données et les scores de chaque référentiel restent distincts. Mise à jour sans perte : une instance où NIS2 était actif (ou qui a des données ReCyF) garde la déclinaison France et son registre, et « NIS2 Italia – ACN » activé garde NIS2 avec la déclinaison Italie ; une nouvelle installation ne coche aucune déclinaison.

- **CI plus rapide** (#1099) : une pull request qui ne touche que la documentation (`docs/`,
  `changes/`, fichiers `.md`, images) ne démarre plus aucun GLPI (environ 8 min au lieu de 30 à
  40) ; un nouveau commit sur une PR annule l'exécution précédente. Les push sur `dev` et `main`
  et les publications lancent toujours tous les contrôles. Contrôles de sécurité communs v1.11.1.

### Fixed

- Bouton « Enregistrer » du réglage de fin de vie (endoflife.date) traduit dans toutes les
  langues (#1036).

- **Fil d'Ariane de la configuration** (#1047) : il affichait « Configuration > Plugins » deux fois
  (celui de l'en-tête de GLPI, puis le sien) ; il se lit maintenant « Configuration > Plugins >
  GRC Manager > <onglet> ».

- **Applications approuvées : erreur 500 pour un profil limité à certaines entités** (#1057) : le
  rapprochement avec l'inventaire logiciel restreignait les installations sur une colonne
  `is_recursive` que leur table n'a pas ; la restriction porte maintenant sur l'entité seule. Test
  d'intégration ajouté avec un profil en lecture limité à une entité (page, inventaire, onglet
  « Applications autorisées » des préférences, tâche de revue).

- **Recherche et recherches enregistrées des registres du plugin** (#1093) : sur la liste des
  processus métier et sur les 28 autres registres (risques, mesures, audits, non-conformités,
  politiques, traitements RGPD...), la recherche ne fonctionnait pas quand la préférence
  « Afficher le formulaire de recherche au-dessus des résultats » était active, et le bouton
  « Enregistrer la recherche » ne faisait rien. Le panneau des recherches enregistrées et la case
  « Éléments supprimés » sont aussi rétablis. Ces listes s'affichent désormais dans la même
  enveloppe que les listes du cœur de GLPI (GLPI 11 et 12).

- L'onglet « lien sécurisé » d'une évaluation de fournisseur n'apparaît plus quand le portail
  fournisseur est désactivé (#1099).

- **Accessibilité, premier lot commun** (#663, niveau AA du RGAA 4.1 et des WCAG 2.2) :
  - les badges de couleur pâle (`bg-*-lt`), présents dans la plupart des listes et des fiches,
    atteignent un contraste d'au moins 7:1 au lieu d'environ 3:1, en thème clair comme sombre ;
  - le titre de l'encadré « À quoi sert cette page ? » reste lisible en thème sombre, avec un
    focus visible au clavier ;
  - les barres de progression (référentiels, SoA, évaluation de conformité, playbooks) ont un nom
    lu par les lecteurs d'écran ; les badges qui n'affichent qu'une icône (programme d'audit,
    sécurité physique) sont annoncés comme des images avec leur libellé ;
  - les colonnes de boutons des tableaux ont un en-tête lu par les lecteurs d'écran (« Actions »,
    « Sélection ») ;
  - le champ d'import du CSV de la SoA a un libellé et son aide lui est reliée ;
  - les onglets de la synthèse par attribut de la SoA sont reliés à leur panneau et se parcourent
    aux flèches, avec un focus visible.

### Documentation

- **Tutoriel « Où est passé… ? »** (#1047) : un tableau, en français et en anglais, de l'ancien et du
  nouvel emplacement de chaque écran déplacé par la nouvelle navigation (menu GRC, Assistance, Parc,
  Gestion et configuration du plugin en onglets).

## [2.84.0] - 2026-11-22

### Added

- **Signalement d'un risque par tout collaborateur, puis tri** (#872, 6.1.2, A.6.8) : la page
  « Signaler un risque » est ouverte à toute personne connectée, sans aucun droit sur le plugin
  (entrée « GRC Manager » de l'interface simplifiée, onglet « Mes signalements de risques » des
  préférences, bouton dans « Mon espace GRC » et « Mes demandes de preuves »). La personne décrit
  ce qu'elle a remarqué et la gravité ressentie, puis ne voit que ses propres signalements avec la
  réponse reçue, jamais le registre des risques. Le responsable des risques trie chaque
  signalement dans la nouvelle sous-page « Risques signalés » de la rubrique des risques :
  l'accepter dans le registre (un risque « identifié » est créé, à compléter), le rattacher à un
  risque existant sans le modifier, ou le rejeter avec un motif. La décision est définitive, datée
  et attribuée ; l'auteur en est prévenu par une notification, et chaque risque garde dans un
  onglet les signalements qui l'ont créé ou lui ont été rattachés.

### Fixed

- **Fins de ligne des scripts et des traductions** : `.sh`, `.po`, `.pot` et `.py` sont toujours
  extraits en LF, y compris sous Windows ; le contrôle des variantes régionales du précheck local
  et la publication ne dépendent plus du réglage `core.autocrlf` du poste.

- **Badges orange, bleus, verts... sans fond** (issue #1026). GLPI et Tabler ne définissent les
  classes `bg-X-subtle` et `text-X-emphasis` que pour les couleurs de thème (primary, success,
  warning, danger...) : les badges GRC de couleur nommée (orange pour une gravité haute ou une
  échéance proche, mais aussi blue, azure, green, red, purple, yellow, teal, lime, indigo, cyan)
  s'affichaient sans fond, sauf si le plugin Docker Inventory était actif. GRC charge désormais sa
  propre feuille de style (`public/css/grcmanager.css`, hook `ADD_CSS`) qui définit ces classes pour
  les douze couleurs nommées de Tabler, en thème clair et en thème sombre (contraste du texte d'au
  moins 7,5:1). L'orange reprend la teinte de Docker Inventory. Un test unitaire échoue si le code
  utilise une classe de ce type que ni Tabler ni cette feuille ne définissent.

## [2.83.0] - 2026-11-22

### Added

- Sécurité du code lue dans GitHub et GitLab, en lecture seule (#858) : nouvelle page **Sécurité du
  code** de la rubrique Mesures, à côté du développement sécurisé, et onglet du même nom sur les
  applications. Pour chaque application du registre dont la fiche donne un dépôt GitHub (github.com
  ou GitHub Enterprise Server) ou GitLab : alertes ouvertes des dépendances vulnérables (Dependabot,
  analyse des dépendances et des conteneurs), des secrets exposés (secret scanning, détection de
  secrets) et de l'analyse du code (code scanning, SAST, DAST), et analyses non activées. Lecture sur
  clic, ou chaque jour par la tâche automatique `codesecurity` (désactivée à l'installation), avec un
  jeton en lecture seule chiffré par GLPI et jamais réaffiché ; GitHub n'est appelé qu'en GET, GitLab
  que par une requête GraphQL de lecture constante, et la valeur d'un secret n'est jamais demandée.
  Alertes classées par gravité et ancienneté, échéance de la politique de correction des
  vulnérabilités (un secret exposé prend le délai le plus court) ; un secret que rien ne dit révoqué
  est signalé en priorité. Deux KRI (secrets exposés non révoqués, alertes hors délai) et preuves
  A.8.28 et A.8.29. Rien n'est modifié dans GitHub ni GitLab.

- **Référentiels MonServiceSécurisé, ETSI EN 319 401 et Secure Controls Framework** (#878) :
  catalogues facultatifs, désactivés par défaut, reliés à l'Annexe A ISO 27001 et aux modules du
  plugin, avec carte sur la page Référentiels, badges sur les mesures, taux dans les tableaux de
  bord et dans l'évaluation par référentiel. MonServiceSécurisé (ANSSI) : les 135 mesures du
  référentiel v2 en 29 thèmes et 4 catégories (licence Apache 2.0). ETSI EN 319 401 V3.2.1
  (prestataires de services de confiance, eIDAS) : paragraphes 5 à 7, numéros seuls et résumés du
  projet (norme protégée). SCF : les 34 domaines, noms publiés non traduits (CC BY-ND 4.0).
  Correspondances indicatives établies par le projet ; source et licence sous chaque carte.

- **Préparer l'audit du cycle suivant** (#881) : nouvel onglet **Cycle suivant** sur la fiche d'un
  audit. Il crée l'audit de l'année suivante sans tout ressaisir : objectifs, critères, périmètre,
  mesures et processus audités, auditeur, responsable et équipe, demandes de preuves (échéances
  décalées d'autant que la date de l'audit) et questions de la grille. Seuls le titre, la date et,
  pour un audit de l'organisme de certification, le type (étape suivante du cycle proposée),
  l'organisme et son auditeur changent. Le nouvel audit repart de zéro (« Planifié », sans
  résultat, constat, pièce ni conclusion), aucune notification n'est envoyée, et une personne
  partie (compte désactivé ou sans profil dans l'entité) n'est pas reprise. Chaque audit indique
  l'audit dont il est issu et ceux préparés à partir de lui.

- **Niveau d'une vulnérabilité ajusté au contexte des machines** (#887, A.8.8) : l'onglet
  « Classification C/I/D » d'un actif indique son environnement (production, test ou recette,
  développement) et son exposition à Internet, déduite par défaut des flux actifs de publication
  vers Internet de la matrice des flux. Une option des délais de correction (désactivée par
  défaut) rend une vulnérabilité un cran plus urgente quand une machine touchée est joignable
  depuis Internet, et un cran moins urgente quand toutes sont en test ou en développement ; les
  vulnérabilités exploitées activement (KEV) ne bougent pas et une échéance connue n'est jamais
  repoussée. La page « Vulnérabilités du parc » signale le niveau relevé ou abaissé et propose
  d'écarter un résultat avec une justification tracée dans une dérogation.

### Fixed

- **Traductions des variantes régionales à jour** : en_US, es_MX, es_419, es_AR, es_CL, es_CO,
  es_EC, es_VE, fr_CA, fr_BE et pt_PT reprenaient les traductions d'une version précédente, car la
  publication recopiait les variantes avant de régénérer les langues de base. Elles sont
  resynchronisées, et la publication les recopie désormais en dernier.

## [2.82.0] - 2026-11-22

### Added

- **Vue Sécurité 360° : toutes les sources de l'actif** (issue #837). L'onglet **Sécurité 360°**
  des ordinateurs et matériels réseau résume aussi la classification de l'actif, le niveau de
  correctifs (#854), la fin de support du système et des logiciels, la garantie et la fin de vie
  constructeur (#704, #782), la protection EDR SentinelOne (agent et alertes en attente), la
  supervision Zabbix (#836), les sauvegardes (#838) et la collecte des journaux (#853). Chaque
  source donne un badge, un résumé et un lien vers le détail, reste absente si le module n'a pas de
  données pour l'actif, et ne lit que les données déjà importées (aucun appel extérieur).

- Services exposés lus dans Uptime Kuma, en lecture seule (#842) : nouvelle page **Services exposés
  (Uptime Kuma)** de la rubrique Sécurité technique. Lecture sur clic, ou toutes les heures par la
  tâche automatique `uptimekuma` (désactivée à l'installation), de l'endpoint Prometheus `/metrics`
  (clé d'API d'Uptime Kuma, chiffrée par GLPI et jamais réaffichée) et des pages de statut publiques
  choisies ; uniquement des requêtes GET, rien n'est modifié dans Uptime Kuma. Les sondes sont
  rapprochées des ordinateurs, matériels réseau et applications par le nom d'hôte surveillé ; les
  sondes sans actif et les actifs publiés sur Internet (matrice des flux) sans sonde sont signalés.
  Disponibilité et plus longue panne de la période calculées sur les relevés successifs, comparées au
  RTO et à la criticité des processus métier qui dépendent de l'actif (ou choisis pour la sonde).
  Certificats TLS : jours restants, seuil d'alerte réglable, aucun renouvellement automatique. Une
  panne longue peut être proposée comme incident de sécurité, sur clic, puis annoncée aux utilisateurs
  par la communication de crise. Trois KRI (disponibilité des services exposés, certificats à
  renouveler, actifs exposés sans sonde), preuves A.8.16, A.5.30 et A.8.24, source « Services exposés
  (Uptime Kuma) » de la vue Sécurité 360°.

- Contrôleurs de gestion des serveurs, lot 3 (#843) : santé détaillée du serveur lue par Redfish en
  lecture seule (alimentations, disques, ventilateurs, températures, panne de disque annoncée) et
  événements récents du journal du contrôleur (LogServices), affichés dans l'onglet « Contrôleur de
  gestion » de l'ordinateur ; source « Santé du serveur » dans la vue Sécurité 360° ; lecture
  planifiée de tous les contrôleurs Redfish par la tâche automatique `bmcread`, désactivée à
  l'installation. Uniquement des requêtes GET vers l'adresse configurée, aucune action sur le serveur.

- Contrôleurs de gestion des serveurs, lot 4 (#843) : les protocoles anciens (SSLv3, TLS 1.0,
  TLS 1.1) acceptés par l'interface HTTPS du contrôleur sont lus par Redfish, en lecture seule, dans
  la politique de sécurité standard (SecurityPolicy) ou les extensions Oem des constructeurs :
  service de sécurité HPE iLO (versions TLS, mode de sécurité), attributs Dell iDRAC
  (`WebServer.1.TLSProtocol`), réglages TLS des rubriques Oem Lenovo XClarity, Supermicro et autres.
  L'écart « Protocoles anciens » n'a plus besoin de l'import CSV ; sans réglage lisible, il reste
  inconnu et l'import CSV le renseigne comme avant.

- **Sécurité de la messagerie et des domaines** (#855, mesures A.5.14 et A.8.21) : nouvel onglet de la
  rubrique Sécurité technique. Les domaines de l'organisation sont saisis dans le plugin (sélecteurs
  DKIM, échéance du domaine et du certificat des serveurs de messagerie) ; sur clic, le plugin lit
  seulement les enregistrements DNS publics : SPF, clés DKIM des sélecteurs déclarés, politique DMARC
  (none, quarantine, reject), MTA-STS, TLS-RPT et DNSSEC (délégation signée). Aucun e-mail envoyé,
  aucune connexion aux serveurs de messagerie, aucun service tiers ; sans domaine saisi, aucune
  requête. Écarts signalés avec un conseil (DMARC absent ou en « none », SPF « +all » ou neutre,
  domaine non signé, clé DKIM absente, échéance à moins de 30 jours ou dépassée...), preuve sur les
  fiches des mesures A.5.14 et A.8.21 et source de KRI « domaines sans politique DMARC appliquée ».

- **Revue des accès : reporter les suggestions sur les décisions et signaux de la conformité du
  personnel** (issue #932, suite de #866, mesures A.5.18 et A.6.3). Un bouton **Reporter les
  suggestions**, dans l'onglet **Comptes à revoir** et dans **Mes revues d'accès**, coche « Accès
  validés » ou « À retirer » sur les comptes encore à revoir qui ont une suggestion ; un retrait
  reçoit les raisons en commentaire, modifiable. Rien n'est enregistré avant **Enregistrer les
  décisions** : chaque ligne pré-remplie porte un badge « pas encore enregistré », les comptes à
  examiner restent au relecteur. Nouveau signal « à examiner », réglable sur la campagne : écart de
  la fiche de conformité du collaborateur (formation obligatoire non suivie dans le délai ou
  expirée, charte informatique envoyée mais non signée, politique de sécurité non lue), avec les
  mêmes délais et poids que la page de conformité du personnel. Un tel écart ne propose jamais de
  retirer un compte.

### Fixed

- **Jeu de données des tests de sécurité relançable sur une instance déjà utilisée** (issue #1002).
  `tests/security/setup.php` et ses fragments retrouvent les objets et lignes existants avant de
  les créer : plus d'arrêt « Creation impossible » ni de doublon quand le script est relancé. La CI
  le lance deux fois de suite et exige les mêmes identifiants et le même nombre de lignes. Nouveau
  script `tests/security/purge.php` (`--dry-run` pour compter) qui retire le jeu de données d'une
  instance de test partagée, testé par la CI (purge puis nouvelle création).

## [2.81.0] - 2026-11-22

### Added

- **Modèles de politiques de sécurité prêts à adapter** (issue #545, clause 5.2 et mesure A.5.1).
  Nouvelle page **Conformité > Modèles de politiques** : douze modèles rédigés par le projet, en
  français et en anglais, sous licence CC0 1.0 (politique de sécurité de l'information, contrôle
  d'accès, gestion des actifs, sauvegarde, journalisation et surveillance, gestion des incidents,
  fournisseurs, télétravail, développement sécurisé, cryptographie, continuité, classification).
  Chaque modèle montre ses sections et les mesures de l'Annexe A qu'elles couvrent. Les textes
  suivent les exigences de la norme avec nos mots, sans en reproduire le texte. Importer un modèle
  crée toujours une **nouvelle politique en brouillon** (version 0.1), avec le nom de
  l'organisation, le responsable de la sécurité (propriétaire de la politique) et la périodicité
  de revue insérés dans le texte, et la relie section par section aux mesures de la SoA de
  l'entité active (mécanisme de l'issue #879). Aucune politique existante n'est remplacée et rien
  n'est approuvé automatiquement.

- **Réponse du fournisseur par lien sécurisé, sans compte GLPI** (issue #865, mesures A.5.19 à
  A.5.22). Désactivée par défaut, la fonction s'active dans la configuration du plugin. Un nouvel
  onglet **Lien sécurisé** d'une évaluation crée un lien personnel à envoyer au fournisseur : jeton
  aléatoire de 32 octets dont GLPI ne garde que l'empreinte SHA-256, lié à une seule évaluation, avec
  une durée de validité (14 jours par défaut, 60 au plus) et un nombre d'envois limité (5 au plus),
  révocable à tout moment. La page publique ne montre que les questions de cette évaluation (ni
  entité, ni utilisateur, ni nom du fournisseur) ; elle est protégée par un jeton CSRF, une
  limitation de débit par adresse IP et par lien, et des en-têtes de sécurité (politique de contenu
  sans script, pas d'affichage dans un cadre, pas de référent). Les pièces jointes passent les mêmes
  contrôles que les autres preuves (types acceptés par GLPI, taille, contenu réel). Les réponses
  reçues restent en brouillon : un utilisateur GLPI les relit dans le même aperçu que le fichier,
  puis les enregistre (origine « lien ») ou les rejette. Création du lien, ouverture, envoi,
  révocation et relecture sont inscrits dans le journal d'audit sécurité.

- **Cadrage guidé de la Déclaration d'Applicabilité** (issue #873, clause 6.1.3 c et d). Nouvel
  onglet **Cadrage de la SoA** de la rubrique Conformité : huit questions courtes sur le contexte
  (télétravail, développement logiciel interne ou sous-traité, fournisseurs et sous-traitants,
  cloud, locaux gérés, serveurs sur site, données personnelles) proposent, pour chacune des 93
  mesures de l'Annexe A, une applicabilité et une justification. Rien n'est appliqué sans
  relecture : chaque proposition s'accepte ou se refuse mesure par mesure, ou par lot après un
  aperçu de ce qui changera. Une acceptation passe par la fiche de la mesure (historique,
  contrôles habituels) et n'écrase jamais une justification déjà écrite ; une exclusion reçoit la
  catégorie « activité non exercée » si elle n'en a pas. Chaque décision est journalisée (qui,
  quand, applicabilité et justification avant, proposition) ; l'export CSV réunit les réponses,
  la comparaison mesure par mesure et le journal pour le dossier de l'auditeur. Les réponses sont
  propres à la SoA de chaque entité.

- **Fraîcheur des preuves sur un rythme récurrent** (issue #886, clause 7.5, mesure A.5.36).
  - Onglet « Validités des preuves » : un rythme de renouvellement par document de preuve, tous les
    N jours, semaines, mois ou ans, ou au dernier jour ouvré du mois ou du trimestre, en plus de la
    date de validité fixe. La prochaine échéance est calculée depuis la dernière collecte saisie,
    sinon depuis la dernière modification du document ; les jours ouvrés excluent les week-ends et
    les fermetures déclarées dans GLPI.
  - Une preuve non renouvelée à temps est signalée : badge de l'onglet, carte du tableau de bord
    « Preuves récurrentes non renouvelées à temps », contrôle de cohérence des preuves expirées et
    index du dossier de preuves pour l'auditeur.
  - Le responsable du renouvellement est prévenu une fois par échéance par la notification
    existante « Preuve à renouveler » (nouvelle balise `##evidence.nextdue##`). Aucune preuve,
    aucun statut, aucun ticket n'est modifié ou créé automatiquement.

### Changed

- **Traductions compilées à la construction** (issue #985) : les catalogues `locales/*.mo` ne sont
  plus versionnés. `tools/build_locales.py` les compile depuis les `.po` pour la CI, l'archive
  publiée (contrôlée : chaque langue livrée y a son `.mo`) et le déploiement. Rien ne change pour
  l'utilisateur ; les fusions de PR ne se bloquent plus sur des fichiers binaires.

- **Traductions des PR en fragments** (issue #985) : une PR ajoute ses textes dans
  `locales/unreleased/<issue>-<sujet>.<langue>.po` au lieu de modifier les fichiers de langue
  complets et le `.pot`, que toutes les branches touchaient. La publication les range dans les
  `.po` (`tools/build_locales.py --release`) et régénère le `.pot` ; la CI vérifie que chaque
  chaîne du code est traduite. Rien ne change pour l'utilisateur.

## [2.80.0] - 2026-11-21

### Added

- **Vue Sécurité 360° de chaque actif** (issue #837, partie 1). Un onglet **Sécurité 360°** sur les
  ordinateurs et les matériels réseau résume, pour l'actif, chaque source de sécurité disponible avec
  un badge d'état (critique, à surveiller, conforme, information), un court résumé et un lien vers le
  détail : vulnérabilités connues, chiffrement des disques, conformité de configuration (OpenSCAP),
  contrôleur de gestion, incidents de sécurité et risques liés. Un score sur 100 et un niveau global
  (bon, à améliorer, faible) sont expliqués sur la page : moyenne pondérée des sources évaluées, et
  une seule source critique empêche le niveau « bon ». Les sources sans données (module non utilisé,
  rien d'importé, pas le droit) restent masquées. Les sources viennent d'un registre extensible
  (`AssetSecuritySourcesProvider` dans `src/Feature/`) : un module ajoute la sienne sans toucher à
  l'onglet. Lecture seule, calculé seulement à l'ouverture de l'onglet.

- **Droits d'accès à SharePoint, OneDrive et Teams** (issue #846, lot 2, mesures A.5.15, A.5.18 et
  A.8.3). Sur la page « Droits sur les partages de fichiers », un cadre **Lire les droits SharePoint,
  OneDrive et Teams** lit les droits par Microsoft Graph, sur clic et en lecture seule, avec
  l'application et le secret chiffré déjà réglés pour la couverture MFA (#852) : droits des
  bibliothèques de documents des sites et de leurs éléments partagés à part, éléments partagés des
  OneDrive, propriétaires, membres, invités et visibilité des équipes Teams. Permissions
  d'application à accorder : Sites.Read.All, Files.Read.All, User.Read.All et GroupMember.Read.All.
  Import CSV en solution de repli (fichier d'exemple fourni). Mêmes écarts, même score et même
  revue par le propriétaire que les partages Windows, avec deux écarts en plus : **lien public**
  (n'importe qui ayant le lien, sans connexion) et **invité externe**. Un lien « personnes de
  l'organisation » et une équipe publique comptent comme « tout le monde ». Une lecture incomplète
  ou refusée ne remplace rien.

- **Réponse du fournisseur hors ligne, par fichier** (partie de l'issue #865, mesures A.5.19 à
  A.5.22). Un nouvel onglet **Fichier fournisseur** d'une évaluation télécharge le questionnaire à
  remplir (CSV « ; » en UTF-8, une ligne par question, colonnes réponse, commentaire et nom de la
  pièce jointe), que le RSSI envoie par le moyen de son choix. Le fichier retourné est réimporté
  avec contrôle : repère de l'évaluation et empreinte de ses questions (un fichier d'une autre
  évaluation ou d'autres questions est refusé), réponses rattachées par code, écarts signalés
  (question inconnue ou absente, réponse hors liste, doublon), aperçu des changements, et rien
  n'est enregistré sans confirmation. Les pièces envoyées par le fournisseur sont déposées au même
  moment et rattachées aux questions par leur nom, avec les contrôles habituels des preuves. Les
  réponses importées portent l'origine « fichier », le fichier reçu rejoint les documents du risque
  fournisseur et chaque export ou import est tracé dans l'historique (qui, quand, quel fichier,
  empreinte). Fichiers piégés écartés : classeur ou binaire renommé, formules neutralisées à
  l'export, caractères de contrôle et chemins retirés, taille et nombre de lignes limités.

- **Nomenclature logicielle (SBOM) et déclarations VEX des produits fabriqués** (issue #869, mesures
  A.5.21, A.8.8 et A.8.28, Cyber Resilience Act annexe I partie II). Un onglet **SBOM et VEX** sur les
  applications importe, pour chaque version publiée, une nomenclature CycloneDX ou SPDX 2 en JSON,
  avec une lecture bornée : 10 Mo, profondeur du JSON, 10 000 composants et 5 000 vulnérabilités au
  plus, champs nettoyés, fichier refusé plutôt que lu en partie. Les composants (nom, version,
  fournisseur, licences, purl, CPE) sont rapprochés des vulnérabilités citées par le fichier et de
  celles que la veille des vulnérabilités du parc connaît déjà pour le même produit et la même version
  (alias d'un produit surveillé ou CPE du composant), sans aucun appel extérieur, avec la note CVSS et
  le marquage KEV. Chaque vulnérabilité reçoit un statut VEX (affecté, en cours d'analyse, corrigé,
  non affecté avec une justification ou une explication), saisi dans l'onglet ou importé d'un
  document CycloneDX VEX ou OpenVEX ; la déclaration la plus précise s'applique. Les fiches des mesures
  A.5.21, A.8.8 et A.8.28 montrent les produits avec un SBOM, les applications du registre du
  développement sécurisé sans SBOM et les vulnérabilités sans déclaration ou encore affectées.

- **Rapport du stock d'écarts** (issue #870, clauses 9.1, 10.1 et 10.2). Nouvel onglet
  **Stock des écarts** de la rubrique Audits : non-conformités, autres constats et actions
  correctives du registre des CAPA, et actions décidées en revue de direction. Stock ouvert par
  gravité, origine (audit interne, audit de certification, incident de sécurité, revue de
  direction, autre), type, entité et responsable ; âge des écarts ouverts et retard sur
  l'échéance ; délai moyen et médian de clôture sur la période choisie ; tendance mensuelle
  (ouverts, clôturés, stock en fin de mois) ; part des clôtures dont l'efficacité a été vérifiée.
  Filtres par période, type, gravité, origine, entité et responsable ; export CSV et PDF pour le
  dossier de l'auditeur ; archivage du PDF comme preuve des exigences 10.1 et 10.2 (onglet
  Documents), repris par le dossier de preuves de l'auditeur. Cadre de preuve sur la fiche des
  exigences 10.1 et 10.2, carte « Délai moyen de clôture des écarts » du tableau de bord. La date
  de clôture d'une non-conformité est désormais enregistrée (reprise de la date de vérification,
  sinon de la dernière modification, pour les constats déjà clos). Lecture seule : aucun statut,
  aucune échéance ni aucun responsable n'est modifié.

- **Mesures de la SoA couvertes par les textes de la bibliothèque des politiques** (issue #879,
  clause 5.2 et mesure A.5.1). Onglet **Mesures couvertes** d'une politique : la politique entière,
  ou une de ses sections nommée librement, se relie à plusieurs mesures d'un coup, par la liste ou
  en saisissant des codes (`A.5.1`, plage `A.5.15-A.5.18`, thème `A.8`) ; un lien déjà présent
  n'est pas doublé et un code inconnu est signalé. Onglet **Textes de référence** d'une mesure :
  les textes qui la couvrent, leur état (approuvé, revue dépassée, non approuvé) et la liaison de
  plusieurs politiques. Sous-page **Couverture des mesures par les politiques** de la rubrique
  Conformité : taux de couverture et mesures applicables non couvertes, couvertes seulement par un
  texte non approuvé ou à réviser, exportables en CSV et en PDF. Nouvelle règle des contrôles de
  cohérence (A.5.1), évaluée dès qu'un texte est relié, reprise dans « Ce qui bloque cette
  mesure ». Relier demande le droit de modifier les politiques ; seules les mesures des entités de
  la session sont montrées. Lecture seule pour les statuts.

- **Configuration à risque de l'inventaire Docker sur la mesure A.8.9** (issue #916). Dans le cadre
  « Conformité de configuration » de la mesure, une ligne **Inventaire Docker : configuration à
  risque** apparaît quand le plugin Inventaire Docker 0.12.0 ou suivant est actif et que
  l'utilisateur peut lire ses services : taux de services **sans écart critique ni haut** mis en
  avant, taux sans aucun écart, nombre de services analysés et non analysés, services dont l'écart
  le plus grave est critique ou haut, exceptions **expirées** et exceptions qui finissent dans les
  30 jours (avec la date de la plus proche), et lien vers la sous-page « Configuration à risque ».
  Les exceptions ne sont comptées que sur les services des entités actives. Rien ne s'affiche sans
  le plugin ou avec une version plus ancienne. Lecture seule.

### Fixed

- **Pages en erreur 500 sous GLPI 12.** Le journal d'audit ne tombe plus quand il contient un
  événement d'un type qui n'est pas un objet GLPI (import de chemins d'attaque Active Directory) :
  le nom court du type est affiché. Les pages qui refusaient l'accès avec une méthode retirée de
  GLPI 12 (comptes des contrôleurs dans la revue des accès, programme d'audit, conformité des
  configurations, chiffrement des disques, couverture des journaux, gestion des serveurs, blocages
  d'une mesure, échantillonnage de l'audit de certification) renvoient de nouveau un refus 403.
  Un test vérifie qu'aucun appel à ces méthodes retirées ne revient.

- **Gabarits et champs des incidents de sécurité sur GLPI 11 et 12** (issue #951, suite de #796).
  - La liste des gabarits (bouton « Modèle » des incidents de sécurité) affichait « An unexpected
    error occurred » dès qu'un gabarit existait : GLPI ne retrouvait pas la classe à partir du nom
    raccourci des tables des gabarits. La liste s'affiche de nouveau et ouvre chaque gabarit.
  - Les listes Urgence et Impact d'un incident étaient vides et son statut restait bloqué sur
    « Nouveau », même pour un super-admin, dans le formulaire de l'incident comme dans les champs
    prédéfinis d'un gabarit. Un incident suit maintenant les mêmes réglages que les tickets :
    masques d'urgence et d'impact et matrice de priorité de la configuration, cycle de vie des
    tickets du profil.
  - Après l'ajout d'un champ masqué, obligatoire, prédéfini ou en lecture seule, on revient au
    gabarit au lieu d'arriver sur la fiche technique du champ.

- **Erreurs JavaScript surveillées dans un vrai navigateur** (issue #978). Un nouveau contrôle de la
  CI (`tests/security/js-errors.py`, Playwright) ouvre en super-admin l'accueil de GLPI et chaque page
  du plugin, après le jeu de données piégé du test XSS, et échoue si une page lève une erreur
  JavaScript non interceptée (par exemple « Maximum call stack size exceeded ») ou ouvre une boîte de
  dialogue (charge XSS exécutée). Une erreur qui ne revient pas à une seconde visite de la page est
  signalée en avertissement seulement. L'erreur relevée une fois avant publication n'a pas été
  reproduite sur la version de développement : ni boucle, ni requête relancée sans fin sur l'accueil
  et les pages du plugin.

## [2.79.0] - 2026-11-21

### Added

- **Chemins d'attaque vers Domain Admins** (issue #835, lot 3, mesures A.5.15, A.5.18 et A.8.2). La
  page Audit de sécurité de l'Active Directory importe, en lecture seule, l'export JSON du graphe de
  BloodHound CE ou d'Adalanche (format Cytoscape) : nombre de comptes ayant un chemin vers le groupe
  Domain Admins (utilisateurs, ordinateurs, plus court chemin), comptes les plus exposés (nom, type,
  nombre de sauts et de routes) et évolution d'un export au suivant (écart, nouveaux comptes). Lecture
  sûre : taille, profondeur du JSON, nombre de nœuds et de liens bornés, noms nettoyés, aucune autre
  propriété du graphe gardée. Sur clic, le risque est créé dans le registre (une fois par domaine,
  repris par les exports suivants). Preuve sur les fiches des mesures A.5.15, A.5.18 et A.8.2, source
  de KRI « comptes ayant un chemin d'attaque vers Domain Admins », exemples fictifs téléchargeables.
  Un graphe importé par erreur dans le formulaire des rapports est renvoyé vers la bonne partie.

- **Contrôleurs de gestion des serveurs, lot 2** (issue #843, mesures A.5.18, A.8.2 et A.8.8). Le
  firmware de chaque contrôleur (iLO, iDRAC, XClarity, IPMI) et le BIOS du serveur sont comparés aux
  vulnérabilités du parc et aux fins de support d'endoflife.date, comme les autres firmwares : mêmes
  alias et même veille, aucun nouvel appel extérieur. Quatre écarts s'ajoutent sur la page des
  contrôleurs (vulnérabilité prioritaire, vulnérabilités connues, firmware plus supporté, fin de
  support proche), et les firmwares des contrôleurs apparaissent sur les pages des vulnérabilités du
  parc et des fins de support, rattachés à leur serveur. Les comptes locaux des contrôleurs sont
  figés au lancement d'une campagne de revue des accès, dans un onglet **Comptes des contrôleurs de
  serveurs**, avec une suggestion (compte constructeur ou désactivé : retirer ; administrateur ou
  verrouillé : examiner) ; le gestionnaire de la campagne garde ou retire chaque compte, rien n'est
  changé sur les contrôleurs.

### Fixed

- **Audit de sécurité de l'Active Directory** : supprimer un import ou proposer un ticket pour une
  règle hors de vos entités affiche de nouveau le refus d'accès au lieu d'une erreur sous GLPI 12.

## [2.78.0] - 2026-11-21

### Added

- **Maturité par mesure : niveau actuel, niveau cible et écarts** (issue #603, articles 6.2, 9.3 et
  10.1). Nouvelle sous-page « Maturité par mesure » de la rubrique Tableau de bord : une campagne
  datée évalue chaque mesure applicable de la SoA de l'entité de 0 (inexistant) à 5 (optimisé), avec
  niveau actuel, niveau cible, échéance, responsable et justification. Niveaux facultatifs : ni
  l'état de mise en œuvre ni le score de maturité global ne changent. Une nouvelle campagne reprend
  les cibles de la précédente ; les campagnes sont conservées et deux campagnes de la même entité se
  comparent mesure par mesure (progrès, recul, inchangé). Onglet « Écarts » : écarts triés par
  taille puis échéance, filtres par référentiel activé, thème et responsable, radar actuel/cible par
  thème, « Créer l'action » (piste d'amélioration pré-remplie, relue et enregistrée par
  l'utilisateur, liée à l'écart). Rapport PDF pour la revue de direction. Libellés de l'échelle
  modifiables dans la configuration du plugin. Tables créées par l'installateur (rejouable),
  supprimées à la désinstallation ; droits du plugin et entité de la campagne ; matrice d'accès et
  contrôle XSS.

- **Audit de sécurité de l'Active Directory, lot 2 : Purple Knight, Maester et ScubaGear** (issue
  #835, mesures A.5.15 à A.5.18, A.5.23, A.8.2 et A.8.5). La même page importe aussi l'export CSV des
  indicateurs de sécurité de Purple Knight (indicateurs d'exposition et de compromission de l'AD) et
  les résultats JSON de Maester (`TestResults-<date>.json`) et de ScubaGear
  (`ScubaResults_<identifiant>.json`) pour la configuration d'Entra ID et de Microsoft 365 ; le type
  de fichier est reconnu tout seul. Les scores gardent la lecture de PingCastle (0 le meilleur) : le
  score de Purple Knight est retourné, celui de Maester et de ScubaGear est la part des contrôles en
  échec ; le nombre de contrôles évalués et réussis est affiché. Seuls les contrôles en échec sont
  gardés, avec leur gravité, une catégorie (sécurité des comptes, délégation, infrastructure,
  stratégies de groupe, Kerberos, identité Entra ID, services Microsoft 365) et les mesures de
  l'Annexe A concernées, A.5.23 comprise ; action ou ticket sur clic, historique et comparaison
  comme pour PingCastle. Champ « Domaine » pour un export sans colonne de domaine. Le score de
  sécurité de l'AD (KRI, carte du tableau de bord) ne retient que PingCastle et Purple Knight ; la
  préparation à la certification ajoute le constat Entra ID. Pour un locataire Entra ID, la page
  renvoie à la couverture MFA par compte (issue #852) au lieu de la recalculer. Lecture sûre : taille
  limitée, JSON borné en profondeur et en nombre de contrôles, balises retirées, texte ressemblant à
  un mot de passe écarté ; ni la section `Raw` de ScubaGear, ni le compte, la machine ou le détail
  des résultats de Maester ne sont lus. Exemples fictifs pour chaque outil, tests unitaires avec
  fichiers piégés, tests d'intégration, matrice d'accès et contrôle XSS.

- **Connecteur Zabbix en lecture seule** (issue #836, mesures A.8.16, A.8.6 et A.5.30) : page
  « Supervision Zabbix » (rubrique Sécurité technique) :
  - lecture de l'API JSON-RPC du serveur Zabbix configuré (5.4 et suivants), sur clic ou par la
    tâche automatique « zabbix » désactivée par défaut ; liste fermée de méthodes de lecture
    (host.get, problem.get, event.get, sla.get, sla.getsli, service.get), seule l'adresse du serveur
    configuré est appelée ; jeton d'API chiffré par GLPI, jamais réaffiché ni journalisé ; une
    lecture en échec ne remplace pas la précédente ;
  - hôtes rapprochés des ordinateurs et matériels réseau (numéro de série, nom, nom court, adresse
    IP) : taux d'actifs supervisés, actifs critiques non supervisés, hôtes non rapprochés ;
  - disponibilité mesurée par actif (temps sans problème de gravité haute) et plus long arrêt
    comparé au RTO des processus métier dépendants ; disponibilité des services (SLA Zabbix)
    comparée au SLO, chaque service rattaché à un processus métier ;
  - problèmes de la période et problèmes ouverts (gravité, durée, acquittement), saturations de
    disque, mémoire ou processeur (A.8.6) ; un problème de gravité haute peut devenir un incident de
    sécurité (nouvelle origine « Supervision de l'infrastructure ») ou un ticket, sur clic seulement ;
  - onglet « Supervision Zabbix » sur les ordinateurs, matériels réseau et processus métier ; preuve
    sur les mesures A.8.16, A.8.6 et A.5.30 ; trois sources d'indicateurs de risque (disponibilité
    des services du mois, problèmes ouverts de gravité haute, actifs critiques non supervisés) ;
  - tables rejouables supprimées à la désinstallation ; tests contre un faux serveur Zabbix,
    matrice d'accès et contrôle XSS ; tutoriel (étape « Lire la supervision Zabbix »).

- **Couverture des sauvegardes** (issue #838, mesures A.8.13 et A.5.30). Nouvelle page « Couverture
  des sauvegardes » dans la rubrique Sécurité technique, en lecture seule : machines sauvegardées lues
  dans **Veeam Backup & Replication** par son API REST (sur clic, compte « Veeam Backup Viewer » :
  points de restauration des 31 derniers jours et dernier résultat de chaque travail ; aucune
  sauvegarde lancée, rien de modifié), ou importées par CSV depuis Acronis, Commvault, Synology
  Active Backup, Proxmox Backup Server ou un autre outil (une ligne par machine ou par exécution).
  Rapprochement avec les ordinateurs et matériels réseau comme la couverture de la journalisation
  (nom, nom court, adresse IP) : actifs sans sauvegarde, sauvegarde plus ancienne que le RPO de
  l'actif ou de ses processus métier (48 heures par défaut, réglable), dernière tentative en échec,
  travaux Veeam en échec, machines inconnues de GLPI. Dernier test de restauration de chaque actif
  repris des exercices de reprise (#733), avec une fréquence attendue réglable (12 mois). Preuve sur
  les mesures A.8.13 et A.5.30 (liste de sources de #781), KRI « actifs critiques sans sauvegarde
  récente (%) ». Le mot de passe Veeam est chiffré par GLPI, jamais réaffiché ni journalisé ; une
  lecture refusée ou incomplète ne remplace rien. Mise à jour : deux tables ajoutées (rejouable),
  supprimées à la désinstallation.

- **Contrôleurs de gestion des serveurs, lot 1 : Redfish en lecture seule et import CSV** (issue
  #843, mesures A.8.2, A.8.9 et A.8.22). Nouvelle page « Contrôleurs de gestion des serveurs » dans
  la rubrique Sécurité technique (droit du plugin et lecture des ordinateurs, entités de la session).
  Chaque contrôleur (HPE iLO, Dell iDRAC, Lenovo XClarity Controller, Supermicro) est déclaré avec
  son adresse https et un compte local en lecture seule ; le mot de passe est chiffré par GLPI,
  jamais réaffiché, et doit être ressaisi si l'adresse ou le compte changent. Lecture Redfish sur
  clic, uniquement par des requêtes GET (aucune session, aucune action, aucun réglage modifié),
  limitée à l'adresse configurée (liens renvoyés suivis seulement sous `/redfish/v1`) ; certificat
  auto-signé accepté seulement si l'option, désactivée par défaut, est cochée pour ce contrôleur.
  Une lecture en échec ne remplace pas la précédente. Inventaire (modèle, firmware du contrôleur,
  BIOS, numéro de série, santé), rapprochement avec l'ordinateur de GLPI par le numéro de série ou
  choisi à la main, onglet « Contrôleur de gestion » sur l'ordinateur, serveurs physiques sans
  contrôleur connu. Écarts signalés seulement : IPMI sur le réseau, Telnet, SNMP v1/v2c, protocoles
  TLS anciens (import), certificat auto-signé, expiré ou proche de l'expiration, démarrage sécurisé
  désactivé, compte par défaut actif, adresse hors des réseaux d'administration déclarés dans la
  matrice des flux, santé dégradée. Comptes locaux et leur rôle listés pour la revue des accès
  privilégiés. Import CSV des contrôleurs sans Redfish (IPMI seul). Preuve sur les fiches des mesures
  A.8.2, A.8.9 et A.8.22, source de KRI « Contrôleurs de gestion des serveurs avec un écart grave ».
  `Http::send()` accepte une option explicite qui désactive la vérification du certificat, utilisée
  seulement pour ces contrôleurs. Tests contre un faux Redfish, tests d'intégration, matrice d'accès
  et contrôle XSS.

- **Droits d'accès aux partages de fichiers Windows (SMB et NTFS)** (issue #846, lot 1, mesures
  A.5.15, A.5.18 et A.8.3). Nouvelle page « Droits sur les partages de fichiers » dans la rubrique
  Revue des accès, en lecture seule : import du fichier CSV produit par le script PowerShell fourni
  (`Export-GrcShareAccess.ps1`, téléchargeable depuis la page : `Get-SmbShare`,
  `Get-SmbShareAccess`, `Get-Acl` jusqu'à une profondeur réglable, héritage, propriétaire), ou par
  un outil tiers (colonnes reconnues par leurs noms usuels). Le plugin ne se connecte à aucun
  serveur et ne modifie aucun droit. Comptes rapprochés des utilisateurs et groupes GLPI ; comptes
  larges et comptes système reconnus par leur SID, quelle que soit la langue de Windows. Écarts
  signalés : tout le monde peut modifier, compte supprimé (SID non résolu) ou désactivé qui a
  encore des droits, droit nominatif, héritage cassé sur un partage sensible, partage sans
  propriétaire. Classification C/I/D par partage et score pondéré, suivi d'un import à l'autre
  (droits ajoutés et retirés, historique des imports), revue des droits par le propriétaire désigné
  (garder, modifier, retirer, décision tracée ; rien n'est appliqué sur le serveur). Preuve sur les
  fiches des mesures A.5.15, A.5.18 et A.8.3. Données réservées au droit des registres sensibles.
  Point d'extension `ShareAccess::accessesForUser()` pour la revue des accès. Trois nouvelles
  tables, créées à l'installation et à la mise à jour si absentes (rejouable), supprimées à la
  désinstallation. Matrice d'accès et contrôle XSS étendus.

- **Questionnaires fournisseurs configurables** (issue #864, mesures A.5.19 à A.5.21, NIS2
  art. 21 §2 d), DORA art. 28). Les douze questions fixes du questionnaire de sécurité deviennent
  des modèles éditables :
  - bibliothèque « Modèles de questionnaire » ouverte depuis la liste des risques fournisseurs
    (aucune nouvelle entrée de menu) : nom, domaine (sécurité de l'information, données
    personnelles, intelligence artificielle, continuité d'activité, autre), entité et
    sous-entités comme les risques fournisseurs, copie d'un modèle ;
  - onglet « Questions » du modèle : sections, texte, aide, réponse attendue (« oui » ou « non »),
    pondération de 0 à 10 (0 : question informative), pièce justificative exigée, ordre ; chaque
    changement crée une nouvelle version, et une empreinte des questions est calculée pour
    reconnaître plus tard un fichier retourné par un fournisseur (#865) ;
  - plusieurs évaluations par risque fournisseur (onglet « Questionnaires »), chacune avec son
    modèle, son score pondéré (réponse attendue 1 point, partiel 0,5, autre réponse 0, multiplié
    par la pondération ; « sans objet » et l'absence de réponse ne comptent pas), son évaluateur, sa
    date, son historique et l'évolution entre les deux dernières évaluations d'un même domaine ;
    les questions sont copiées dans l'évaluation, qui ne change pas si le modèle change ensuite ;
  - pièce justificative envoyée question par question : Document GLPI joint au risque fournisseur
    (onglet Documents), dans son entité, lisible avec ses seuls droits, avec les contrôles des
    preuves (types autorisés par GLPI, taille maximale, type réel du contenu) ; badges « pièce
    manquante » et « écart » ;
  - une évaluation terminée ne se modifie plus sauf à la rouvrir ; la dernière évaluation terminée
    du domaine sécurité alimente le score affiché sur le risque et la carte du tableau de bord. Le
    niveau de risque n'est jamais modifié.

  Reprise sans perte : les douze questions d'origine forment le modèle « Questionnaire
  historique » (désactivable, non supprimable) et chaque questionnaire déjà rempli devient une
  évaluation terminée avec ses réponses, son score, sa date et son auteur d'origine (colonnes
  d'origine conservées). Quatre nouvelles tables, créées à l'installation et à la mise à jour si
  absentes (rejouable), supprimées à la désinstallation. Matrice d'accès et contrôle XSS étendus.

## [2.77.0] - 2026-11-21

### Added

- **Audit de sécurité de l'Active Directory, lot 1 : PingCastle** (issue #835, mesures A.5.15 à
  A.5.18, A.8.2 et A.8.5). Nouvelle page « Audit de sécurité de l'Active Directory » dans la
  rubrique Sécurité technique, réservée au droit des registres sensibles et limitée aux entités de
  la session. Le plugin ne lance aucun outil et n'interroge pas l'annuaire : il importe le rapport
  XML de PingCastle (`ad_hc_<domaine>.xml`) que l'équipe a produit, dans l'entité active. Score
  global, scores par catégorie (objets obsolètes, comptes privilégiés, relations d'approbation,
  anomalies), niveau de maturité et règles déclenchées (identifiant, catégorie, points, constat),
  avec une gravité selon les points. Historique par domaine : évolution du score, règles apparues
  et résolues d'un rapport au suivant ; un même fichier n'est importé qu'une fois. Chaque règle est
  rattachée aux mesures de l'Annexe A concernées et, sur clic seulement, proposée comme action (fiche
  de non-conformité pré-remplie, relue avant l'enregistrement) ou comme ticket ; ces liens suivent
  la règle dans les rapports suivants. Preuve sur les fiches des mesures A.5.15, A.5.17, A.5.18,
  A.8.2 et A.8.5, source de KRI « Score de sécurité de l'Active Directory », carte du tableau de
  bord et constat de la préparation à la certification. Lecture sûre : taille limitée à 20 Mo,
  fichier avec DOCTYPE ou entités refusé (XXE), aucun accès réseau ; ni la liste des comptes ni les
  mots de passe trouvés (GPP) ne sont repris, leur présence est seulement signalée. Le rapport,
  nettoyé de ses mots de passe, peut être archivé comme document restreint. Rapport d'exemple fictif
  (domaine `exemple.test`) téléchargeable depuis la page. Tests unitaires avec des fichiers piégés,
  tests d'intégration, matrice d'accès et contrôle XSS.

## [2.76.0] - 2026-11-21

### Added

- **Revue des accès pré-remplie par des règles** (issue #866, mesures A.5.18 et A.8.2). Au
  lancement d'une campagne, chaque compte arrive avec une suggestion et sa raison, calculées sans IA
  à partir des données déjà présentes dans GLPI :
  - **retirer** : compte supprimé de l'annuaire, date de fin du compte dépassée, départ enregistré
    dans assetsign (s'il est actif) dont la date est passée ;
  - **à examiner** : départ ou fin du compte dans les N jours, aucune connexion depuis N jours ou
    compte jamais utilisé, groupes changés sans revue des profils, profil à privilèges (la raison
    précise quand aucune MFA n'est connue, d'après la couverture MFA de #852) ;
  - **garder** : aucun signal d'alerte.

  Les règles se règlent sur le formulaire de la campagne (durées, règles activées) et passent à la
  campagne suivante. L'onglet « Comptes à revoir », « Mes revues d'accès » et le rapport PDF
  affichent la suggestion, ses raisons et les décisions opposées à la suggestion. La décision reste
  humaine : rien n'est présélectionné, et garder un compte que les règles proposent de retirer
  demande un commentaire. « Mettre à jour les suggestions » recalcule les comptes encore à revoir.
  Mise à jour : champs ajoutés aux campagnes et à leurs lignes (migration rejouable) ; les lignes
  des campagnes déjà lancées affichent « Pas encore de suggestion » jusqu'au recalcul.

- **Conformité de configuration : import des résultats OpenSCAP** (issue #781, mesure A.8.9).
  Nouvelle page « Conformité de configuration » dans la rubrique Sécurité technique : import d'un
  fichier de résultats XCCDF (1.1 ou 1.2) ou ARF produit par `oscap` (profils CIS, ANSSI, DISA
  STIG…), plusieurs machines par fichier, doublons ignorés. Chaque résultat est rapproché de
  l'ordinateur GLPI du même nom parmi ceux que la personne voit ; les autres sont listés et
  rattachables à la main. Taux de règles conformes par ordinateur et par profil, évolution depuis
  l'analyse précédente, règles en échec par gravité, historique de chaque machine et règles en
  échec les plus fréquentes du parc. Ticket de remédiation lié à l'ordinateur proposé, créé
  seulement sur un clic. Preuve sur la mesure A.8.9 (conçue par sources : d'autres, comme la
  configuration à risque de l'inventaire Docker, s'y ajouteront), indicateur de risque « ordinateurs
  analysés avec une règle de gravité haute en échec ». Lecture XML durcie : en flux (gros rapports
  ARF acceptés), déclarations de type de document et d'entités refusées (ni XXE ni expansion),
  aucun accès réseau, taille et volumes bornés ; le fichier n'est pas conservé. Tests avec fichiers
  piégés, matrice d'accès et contrôle XSS.

## [2.75.0] - 2026-11-21

### Added

- **Couverture de la journalisation** (issue #853, mesures A.8.15, A.8.16 et A.8.17). Nouvelle page
  « Couverture de la journalisation » dans la rubrique Sécurité technique, en lecture seule : hôtes
  émetteurs lus dans le plugin Wazuh quand il est actif (agents actifs), ou importés par CSV depuis
  Splunk, Graylog, Elastic / OpenSearch, un serveur syslog ou Wazuh (nom, adresse, dernier
  événement ; jamais le contenu d'un journal). Rapprochement avec les ordinateurs et matériels réseau
  (nom, nom court sans domaine, adresse IP) : actifs concernés qui n'envoient rien, ou plus rien
  depuis N jours (réglable, 7 par défaut), hôtes émetteurs inconnus de GLPI. Actifs concernés
  réglables : actifs critiques (classification C/I/D élevée ou publiés sur Internet), serveurs et
  matériels réseau (par défaut), ou tous. Conservation et serveur de temps déclarés par plateforme,
  comparés à la politique (180 jours par défaut) et à l'obligation choisie dans le registre des
  obligations. Preuve sur les fiches des mesures A.8.15, A.8.16 et A.8.17, source d'indicateur de
  risque « Actifs critiques sans journalisation (%) ». Deux nouvelles tables, créées à
  l'installation et à la mise à jour si absentes (rejouable), supprimées à la désinstallation.
  Matrice d'accès et contrôle XSS étendus.

## [2.74.0] - 2026-11-21

### Added

- **Matrice des flux : nouveau flux pré-rempli depuis l'adresse** (issue #909). Le bouton
  « Proposer le flux » de l'inventaire Docker ouvre le formulaire d'un nouveau flux avec ses valeurs
  proposées : type, nom, source, actif et libellé de destination, protocole et ports. Liste fermée de
  champs, validés comme à l'enregistrement (type et protocole connus, ports normalisés, actif d'un
  type proposé et visible) ; les autres paramètres sont ignorés, un flux existant n'est jamais
  modifié. Un encadré « Flux proposé » invite à vérifier, à ajouter la justification et le
  propriétaire : rien n'est enregistré avant « Ajouter ». Contrôle XSS sur des paramètres piégés.
- **Couverture de l'authentification multifacteur (MFA) par compte** (issue #852, mesures A.8.5
  et A.5.17) : page « Couverture MFA » (rubrique Revue des accès) :
  - double authentification native de GLPI lue sur chaque compte (activée ou non, le secret n'est
    jamais lu), avec le rappel de son application imposée ou non ;
  - import CSV générique des méthodes enregistrées chez le fournisseur d'identité (rapport
    d'inscription d'Entra ID, Okta, Google Workspace, solution sur site), rapproché des comptes
    GLPI par identifiant, e-mail ou partie locale de l'UPN ; comptes non rapprochés listés ; un
    nouvel import remplace le précédent du même fournisseur ;
  - pour Microsoft Entra ID, lecture directe du même rapport par **Microsoft Graph**, sur clic et
    en lecture seule (application du locataire avec la permission AuditLog.Read.All) : le secret
    est chiffré par GLPI et jamais réaffiché ; une lecture refusée ou incomplète ne remplace pas
    l'import précédent ; aucune tâche automatique ;
  - taux de MFA global, des administrateurs (profils qui modifient la configuration ou les profils,
    ou rôle déclaré par le fournisseur) et des comptes à accès distant (groupes GLPI choisis ou
    colonne de l'import) ;
  - écarts signalés : administrateur sans MFA, accès distant sans MFA, SMS, appel ou e-mail seul,
    compte exclu sans justification ; rien n'est modifié automatiquement ;
  - preuve sur les mesures **A.8.5** et **A.5.17**, KRI « Administrateurs sans MFA », carte du
    tableau de bord, constat dans la préparation à la certification et rappel sur la page
    d'hygiène des comptes.

## [2.73.0] - 2026-11-21

### Added

- **Correctifs de sécurité des systèmes** (issue #854, mesures A.8.8 et A.8.19). Nouvelle page
  « Correctifs de sécurité » dans la rubrique Sécurité technique, en lecture seule de l'inventaire
  natif de GLPI (aucun nouveau connecteur) : pour chaque ordinateur, le système, sa version et son
  noyau, la date du dernier correctif connu (mise à jour remontée par l'agent : article KB de
  Windows, catégorie « mise à jour » ; hors Windows, dernière installation de paquet) et son âge.
  Délais cibles réglables par criticité (critique, important, standard), déduite de la
  classification C/I/D ; un ordinateur publié sur Internet par un flux réseau déclaré est critique.
  Les ordinateurs en retard passent en tête, les exposés sur Internet et les critiques d'abord ;
  inventaire ancien signalé, état inconnu sans mise à jour datée. Chaque ligne reprend les CVE
  connues de la version du système (#780, KEV compris) et la fin de support (#704). Preuve sur les
  mesures A.8.8 et A.8.19, KRI « serveurs critiques avec correctifs en retard », carte du tableau
  de bord « ordinateurs aux correctifs dans les délais (%) ». Le plugin ne lance aucune mise à jour
  et ne modifie rien dans GLPI.
- **Périmètres multiples, lot 3 : les autres registres par entité GLPI** (issue #536, dernier lot).
  Après les risques, la SoA, les audits et les non-conformités, huit registres appartiennent à une
  entité : **risques fournisseurs**, **formations**, **revues de direction**, **objectifs**,
  **obligations**, **dérogations**, **flux réseau** et **études EBIOS RM**. Un utilisateur ne voit et
  ne modifie que ceux des entités de son profil, partout :
  - listes, fiches, recherches, exports et API ;
  - cartes du tableau de bord et de pilotage ;
  - contrôles de cohérence, calendrier de conformité, préparation à la certification ;
  - matrice et rapport des flux réseau, dérogations des vulnérabilités du parc.

  Un nouvel élément prend l'entité active ; le serveur refuse une autre entité que celles de la
  session, y compris par modification en masse. Les colonnes « Entité » et « Sous-entités » sont
  dans chaque recherche. Les éléments rattachés suivent leur parent :
  - mesures d'un objectif, actions d'une revue, éléments d'une étude EBIOS ;
  - le risque créé depuis un scénario opérationnel EBIOS va dans l'entité de l'étude ;
  - le dossier préparatoire d'une revue de direction porte sur l'entité de la revue et reprend
    les actions des revues précédentes de cette entité ; son document y est rangé.

  Une revue ne peut citer que des objectifs lisibles, et les liens vers les autres sont conservés.
  Les formations qualifiantes des auditeurs choisies hors de la session le restent aussi.
  **À la mise à jour**, les données existantes vont dans l'entité racine :
  - les formations, revues, objectifs et obligations restent visibles des sous-entités, comme avant ;
  - les risques fournisseurs, dérogations, flux et études EBIOS ne le sont plus, comme les risques.

  Rangez-les ensuite par une modification en masse (colonne « Entité »). Aucun statut, responsable
  ou droit ne change. Restent communs : les référentiels, le catalogue de l'Annexe A, les exigences
  des articles 4 à 10 et les politiques. Ce lot termine l'issue #536.

- **Développement sécurisé, lot 2 : séparation détaillée, exigences, architecture et développement
  externalisé** (issue #777, mesures A.8.26, A.8.27, A.8.30 et A.8.31) :
  - fiche « Développement sécurisé » d'une application : **accès**, **données** et
    **configuration** séparés entre développement, test et production (au lieu d'un simple oui ou
    non), **exigences de sécurité** de l'application, **principes d'architecture sécurisée**, et
    **développement externalisé** avec le fournisseur de GLPI, les clauses de sécurité du contrat et
    le suivi du prestataire ;
  - registre : colonnes exigences, architecture et développement externalisé, séparation partielle
    signalée ; nouveaux indicateurs (séparation partielle, exigences et principes absents,
    applications externalisées sans prestataire ou sans clauses) ;
  - preuves sur les mesures **A.8.26**, **A.8.27** et **A.8.30**, et séparation partielle sur A.8.31 ;
  - colonnes ajoutées à la table existante par l'installateur (rejouable), sans toucher aux fiches
    déjà remplies ; prestataire vérifié (fournisseur existant) et ignoré si le développement n'est
    pas externalisé. Ce lot termine l'issue #777.
- **Simulations d'hameçonnage : taux par groupe et par entité, carte du tableau de bord et durée de
  conservation** (issue #604, lot 2, dernier lot, exigence 7.3 et mesure A.6.3) :
  - onglet **Résultats** : taux de clic, de saisie et de signalement par groupe GLPI des personnes
    rapprochées. Sans le droit des registres sensibles, les groupes de moins de 5 personnes sont
    regroupés, et masqués s'ils restent trop petits. Ces compteurs sont anonymes et gardés quand les
    résultats par personne sont supprimés ;
  - liste des campagnes : dernière campagne de chaque entité, avec le même masquage ;
  - nouvelle carte du tableau de bord « Simulations d'hameçonnage : taux par campagne (%) », sous le
    droit de la page, taux agrégés seulement ;
  - **durée de conservation** des résultats par personne dans la configuration du plugin (en mois,
    0 = jusqu'à suppression manuelle), réglable avec le droit de modification des registres
    sensibles. Une action automatique quotidienne supprime les résultats expirés et garde les taux ;
    la date prévue est affichée sur la campagne ;
  - nouvelle colonne `group_counts` des campagnes (migration), remplie au prochain import.
- **Procédures d'exploitation : historique des revues** (issue #775, lot 3, dernier lot, mesure
  A.5.37) :
  - sur la fiche d'une procédure, cadre « Historique des revues » : toutes les revues enregistrées
    avec le bouton « Enregistrer la revue », la plus récente d'abord (date, personne, prochaine
    revue prévue) ;
  - le PDF du registre ajoute une section « Historique des revues », procédure par procédure ;
  - l'historique est lu dans le journal d'audit infalsifiable, qui garde déjà chaque revue : aucune
    nouvelle table ni colonne, et une revue tracée ne se modifie plus. Seules la date, la personne
    et la prochaine revue sont affichées, avec le droit de lire les politiques. Ce lot termine
    l'issue #775.
- **Sécurité physique des sites : rapport PDF de l'évaluation** (issue #778, lot 2, mesures A.7.1
  à A.7.14) : bouton « Rapport (PDF) » sur la fiche d'une évaluation, avec le résumé (évaluateur,
  statut, échéance, politique, score et décompte des états), la grille avec constats, preuves,
  documents cités, actions CAPA et état précédent, puis les zones et leurs contrôles d'accès avec
  les signalements. Même droit et même entité que la fiche, calculé à la demande, rien n'est
  conservé. Ligne « Sécurité physique » dans les README. Ce lot termine l'issue #778.
- **Communication de crise : suppléants, groupes, revue annuelle et exercices** (issue #616,
  lot 2, dernier lot, mesure A.5.26, article 7.4) :
  - chaque destinataire de la liste de diffusion d'un modèle peut avoir un **suppléant** (choix
    « Rôle dans la liste » à l'ajout). Le suppléant s'affiche sous son principal, un principal sans
    suppléant est signalé (un groupe n'en a pas besoin) ; dans l'onglet de l'incident, le suppléant
    n'est coché d'office que si son principal est masqué ou sans adresse, et la trace le nomme
    « Suppléant de ... ». Retirer un principal fait de ses suppléants des principaux. Nouvelle
    colonne `deputy_of` (migration dans l'installeur) ;
  - les **adresses des membres actifs d'un groupe** sont reprises par « Copier les adresses
    électroniques » et l'export `.eml` (avec le droit de lire les utilisateurs), les membres sans
    adresse sont comptés ;
  - **revue annuelle de la liste de diffusion** : bouton « Marquer la liste comme revue
    aujourd'hui » (droit de modifier les modèles), date et auteur de la revue, badge « Revue en
    retard » après 12 mois, critère de recherche. Le cadre de la mesure A.5.26 et de l'exigence 7.4
    compte les listes non revues et les principaux sans suppléant. Nouvelles colonnes
    `last_review_date` et `users_id_lastreviewer` ;
  - les **communications tracées pendant un exercice** (ou une cellule de crise) apparaissent dans
    la salle de crise, avec un lien vers l'onglet de l'incident, et dans le rapport PDF de
    l'exercice (le rapport ne reprenait pas les suivis privés du journal).
  Rien n'est envoyé automatiquement. Ce lot termine l'issue #616.

## [2.72.0] - 2026-11-21

### Added

- **Vulnérabilités du parc : dérivés de RHEL, Fedora et macOS, et classement des machines par
  leur système** (issue #780, lot 2, mesure A.8.8). Ce lot termine l'issue #780 :
  - correspondances proposées par défaut, à valider dans « Logiciels à surveiller », pour
    **Rocky Linux** (`cpe:2.3:o:rockylinux:rocky_linux`), **AlmaLinux**
    (`cpe:2.3:o:almalinux:almalinux`), **Oracle Linux** (`cpe:2.3:o:oracle:linux`), **Fedora**
    (`cpe:2.3:o:fedoraproject:fedora`) et **macOS** (`cpe:2.3:o:apple:macos`), produits relevés
    dans le dictionnaire CPE de NVD ;
  - versions comparées sous la forme de NVD : « 9.3 » pour Rocky Linux et AlmaLinux 9.3 (version
    mineure inconnue : « version non vérifiable »), « 8 » pour Oracle Linux 8, « 40 » pour
    Fedora 40, version complète pour macOS (« 14.4.1 ») ;
  - la règle de fin de support (#704) reconnaît aussi leur nom complet inventorié par l'agent
    GLPI (« Rocky Linux 9.3 (Blue Onyx) », « Oracle Linux Server 8.9 », « macOS 14.4.1 ») ;
  - **Machines les plus exposées** : le classement compte désormais les vulnérabilités du système
    d'exploitation et des firmwares (#705) de chaque machine, en plus de ses logiciels, avec les
    mêmes règles d'entités et de droits. Aucun droit ajouté ni modifié, aucune table.

- **Licences logicielles : hiérarchie des licences** (issue #779, lot 3, dernier lot, mesure
  A.5.32). Les licences filles de GLPI (champ « Comme enfant de ») ne gonflent plus les postes
  licenciés : quand une licence mère et ses filles valables comptent toutes pour une entité, la
  famille vaut le plus grand du nombre de la mère et de la somme des filles (un contrat de 10 postes
  réparti en filles de 4 et 6 vaut 10 postes, pas 20 ; une fille « mise à niveau » d'un poste ne
  réduit pas la mère). Une mère expirée ne compte plus, ses filles valables si. Le surdéploiement
  ainsi révélé porte le badge « Licences filles comptées une fois » ; les licences sont nommées
  avec leur mère (« Contrat > Licence fille ») sur la page et dans l'export. Toujours en lecture
  seule. Ce lot termine l'issue #779.

- **Scénarios de crise sécurité du PCA : préparation, exercices, reprise, communication et
  contacts officiels** (issue #776, lot 2, mesure A.5.29) :
  - nouvel onglet **Préparation** de chaque scénario, en lecture seule, qui relie sans les
    dupliquer : les exercices de crise terminés du scénario et le bilan du dernier (objectifs,
    constats, plan d'amélioration, validation : #732) avec leur type d'exercice (#733), les communications, prises de contact
    officielles et temps de reprise tracés pendant cet exercice, le dernier test de reprise de
    chaque processus impacté comparé à son RTO (#733), les modèles de messages de la situation et
    leur liste de diffusion (#616, #800), les contacts officiels à prévenir visibles depuis
    l'entité du scénario (#771). Bouton « Lancer cet exercice » vers la salle de crise ;
  - deux nouveaux manques : **bilan du dernier exercice non validé** et **processus critique
    jamais testé en reprise**, comptés dans la couverture, sur la mesure A.5.29 (avec le nombre de
    scénarios exercés au bilan validé) et dans le PDF ;
  - registre : état du bilan du dernier exercice et processus sans test de reprise signalés ;
  - PDF : dernier test de reprise de chaque processus, état du bilan, modèles de messages et
    contacts officiels à prévenir de chaque scénario ;
  - chaque objet garde ses droits (exercices avec la lecture des incidents, modèles et contacts
    avec le leur) ; aucune nouvelle table ni colonne ; rien n'est modifié automatiquement. Ce lot
    termine l'issue #776.

- **Audits de certification : réponse aux constats de l'organisme dans les délais** (issue #772,
  lot 3). Après l'audit, l'organisme attend un plan d'actions puis les preuves de levée, chacun
  dans un délai fixé par son rapport :
  - fiche d'un audit de certification : **Rapport de l'organisme reçu le**, **Plan d'actions à
    envoyer à l'organisme avant le**, **Preuves à envoyer à l'organisme avant le** (aussi dans la
    recherche) ;
  - fiche d'un constat d'audit de certification : **Correction** (avant la cause et l'action
    corrective) et bloc **Réponse à l'organisme** : date d'envoi du plan d'actions, **décision de
    l'organisme** (en attente, accepté, à compléter) et son retour, date d'envoi des preuves ;
  - nouvel onglet **Réponse à l'organisme** de l'audit : délais et jours restants en badges, état
    du plan d'actions et des preuves de chaque constat (à envoyer, bientôt dû, en retard, envoyé,
    accepté, à compléter), éléments manquants avant l'envoi (correction, cause, action,
    responsable, échéance) ;
  - export PDF **Plan d'actions correctives pour l'organisme** (référence, constat, correction,
    cause, action, responsable, échéance, preuves, état de levée), à envoyer à l'organisme ;
  - « Préparation à la certification » : plans d'actions et preuves encore à envoyer, dont ceux en
    retard ;
  - une réponse est attendue pour une non-conformité, facultative pour un point sensible ou une
    piste de progrès. Aucun statut, responsable ni échéance n'est modifié automatiquement ;
  - colonnes `body_report_date`, `body_response_due_date`, `body_evidence_due_date` des audits et
    `correction`, `body_response_date`, `body_decision`, `body_feedback`, `body_evidence_date` des
    non-conformités (migration rejouable, supprimées avec les tables à la désinstallation).
- **Chiffrement des disques du parc** (issue #847, mesures A.8.24 et A.8.1). Nouvelle page Sécurité
  technique > « Chiffrement des disques », d'après les volumes remontés par l'agent d'inventaire de
  GLPI (état, outil BitLocker, FileVault, LUKS, VeraCrypt..., algorithme) :
  - taux d'ordinateurs entièrement chiffrés, partiellement chiffrés, non chiffrés ou d'état inconnu,
    par entité, type d'ordinateur et lieu, et taux des portables et tablettes ;
  - **règle réglable** « doit être chiffré » : tous les ordinateurs (par défaut, comme avant), les
    portables et tablettes, ou les types choisis, plus un seuil de confidentialité de la
    classification C/I/D ; droit de modifier le plugin, jeton CSRF, journal d'audit ;
  - liste des écarts avec le dernier inventaire, l'outil et l'algorithme ; algorithme faible (DES,
    RC4...) compté comme écart, algorithme ou mode ancien (diffuseur BitLocker, CBC) signalé ;
  - **clé de récupération** : le plugin ne lit ni ne stocke jamais de clé, l'administrateur déclare
    seulement qu'elle est sauvegardée (case et date) ;
  - le contrôle technique « Postes avec un disque non chiffré » est étendu (règle, algorithme)
    et un contrôle « Portables avec un disque non chiffré » (A.8.1) s'y ajoute, enregistrable comme
    test d'efficacité ; preuve sur les fiches des mesures A.8.24 et A.8.1 ; carte du tableau de bord
    « Ordinateurs à chiffrer qui le sont (%) » ; source de KRI « Portables avec un disque non chiffré
    (%) » ; constat dans l'étape SoA de la préparation à la certification.
  - Lecture seule des données de GLPI, entités de la session ; nouvelle table des déclarations,
    supprimée à la désinstallation. Traductions (7 langues et variantes), tests unitaires et
    d'intégration, matrice d'accès et contrôle XSS.
- **Dossier de preuves exportable pour l'auditeur** (issue #868, clauses 7.5.3 et 9.2). Nouvelle
  page **Conformité > Dossier de preuves** : choix du périmètre (entité), aperçu du contenu, puis
  génération d'une archive ZIP qui contient :
  - les preuves rattachées à chaque mesure de la SoA du périmètre et à chaque sous-article du SMSI
    (clauses 4 à 10), et les rapports déjà archivés par le plugin (versions approuvées de la SoA et
    des politiques, matrice des responsabilités, compétences, audits, revues de direction, revues
    des accès) ;
  - un **index PDF** mesure par mesure et sous-article par sous-article : chaque preuve avec sa date,
    son état et son **empreinte SHA-256**, et un fichier `SHA256SUMS.txt` ;
  - seules les pièces que la personne peut lire sont incluses (droits de GLPI, documents
    restreints) ; une **preuve expirée** est signalée dans l'index sans être incluse ; une pièce qui
    ferait dépasser la **limite de taille réglable** (200 Mo par défaut) est signalée aussi ;
  - l'archive est construite en flux sur un fichier temporaire, puis **archivée comme document
    restreint** : lisible par son auteur et par qui peut lire chacune de ses pièces ;
    régénérable à tout moment, avec l'historique des dossiers et leur empreinte. Rien n'est modifié
    dans les registres.
- **Compétences (7.2) : titulaires repris de la matrice des responsabilités et alerte des écarts
  sans formation planifiée** (issue #774, lot 3, dernier lot) :
  - une fonction du SMSI peut être tenue par un **rôle dans une activité de la matrice des
    responsabilités** (#612), par exemple « Réalise » pour « Sauvegardes » : les personnes et les
    groupes qui tiennent ce rôle tiennent la fonction, sans copie, et la fonction suit la matrice
    quand elle change (badge « Suit la matrice des responsabilités ») ; seules les activités
    visibles depuis l'entité de la fonction sont proposées et acceptées ;
  - nouvelle tâche automatique hebdomadaire **competencegaps** et notification modifiable
    **Écarts de compétence sans formation planifiée**, envoyée au responsable de la préparation à
    la certification et au groupe RSSI : chaque nouvel écart, avec la formation à planifier ou, à
    défaut, la preuve à déclarer. Un écart n'est signalé qu'une fois. Seul un compte qui lit le
    plugin et les utilisateurs sur toutes les entités la reçoit ;
  - aucune inscription, session, affectation ni aucun droit n'est modifié automatiquement.
- **Ce qui bloque chaque mesure de la SoA** (issue #867, article 9.1 et mesure A.5.36). Une seule
  liste de tout ce qui empêche une mesure d'être conforme, chaque ligne avec un lien vers l'écran à
  corriger et la marche à suivre :
  - nouvel onglet **Ce qui bloque cette mesure** sur la fiche de chaque mesure ;
  - nouvelle vue **Mesures bloquées** (rubrique Conformité) : mesures bloquées de la SoA de
    l'entité active, triables par gravité, nombre de blocages ou code de mesure ;
  - sources reprises sans rien recalculer : contrôles de cohérence (preuve manquante ou expirée,
    justification d'exclusion faible, mesure sans risque, dérogation expirée, politique non revue
    ou sans propriétaire, non-conformité close sans action), dernier test d'efficacité inefficace
    ou partiel et test en retard sur le plan, non-conformités ouvertes qui citent la mesure (par
    leur référence ou par le test qui les a ouvertes), politiques en brouillon (mesure A.5.1),
    contrôles techniques automatiques et couverture Wazuh et SentinelOne (A.8.7, A.8.16) ;
  - lecture seule, uniquement ce que la personne a le droit de lire (droits et entités).
- **Contacts officiels, dernier lot** (issue #771, lot 3, mesures A.5.5 et A.5.6) :
  - **contacts proposés selon le type d'incident** : nouvelle liste « Seulement pour ces types
    d'incident » sur la fiche du contact (vide : tous les incidents) ; un incident de type
    « Violation de données » propose aussi les contacts à prévenir pour une violation. Types
    affichés dans le registre et son PDF ;
  - **communication de crise reprise comme prise de contact** (#616, #800) : en traçant un message
    envoyé à un contact officiel, la case « Tracer aussi une prise de contact » (cochée par défaut,
    décochable) crée la prise de contact « prévenu » à la date du message, mêmes contrôles qu'une
    saisie (droit de modifier l'incident, entité du contact, date) ; badge « Depuis une
    communication de crise » dans l'onglet ; nouvelle colonne
    `plugin_grcmanager_crisiscommunications_id` des prises de contact ;
  - **archivage daté du registre** : bouton « Archiver sur les mesures A.5.5 et A.5.6 » (droit de
    modifier le contexte), PDF joint aux deux mesures de la SoA de l'entité active, derniers
    registres archivés listés en tête du registre ;
  - **plan de continuité** : le PDF du PCA / PRA se termine par les contacts officiels à prévenir
    (ceux de l'entité du processus pour le plan d'un seul processus) ;
  - **salle de crise** : cadre « Contacts officiels à prévenir » avec l'échéance et la situation de
    chacun, lien vers l'onglet pour tracer l'appel, repris dans le rapport PDF de l'exercice ;
  - nouvelle colonne `contact_incident_categories` des parties intéressées ; tests unitaires et
    d'intégration, matrice d'accès, traductions, tutoriel (étape 22, FR et EN). Ce lot termine
    l'issue #771.

## [2.71.0] - 2026-11-20

### Added

- **Audit interne selon l'ISO 19011 : indépendance par les mesures auditées et planification depuis
  le programme** (issue #773, lot 3, ISO 27001 9.2) :
  - le contrôle d'indépendance porte aussi sur les processus dont la matrice des responsabilités
    porte une mesure de l'Annexe A auditée (ligne « mesure » de la grille de l'audit ou mesure liée
    à la fiche), même s'ils ne sont pas choisis dans l'onglet. Le conflit indique les mesures
    concernées, dans l'onglet « Programme et indépendance » et dans le rapport PDF, et bloque le
    démarrage et la clôture jusqu'à sa justification, comme les autres ;
  - page du programme pluriannuel : bouton **Planifier** dans chaque case sans audit à venir (année
    en cours ou suivante). Il crée un audit interne « Prévu » pour ce processus et cette année, dans
    l'entité du processus (droit de créer un audit exigé), et ouvre sa fiche ;
  - aucune nouvelle table ni colonne ; aucun statut ni droit n'est modifié automatiquement. Ce lot
    termine l'issue #773.

- **Préparation à la certification : délais réglables** (issue #761, lot 2). Les réglages de l'écran
  « Préparation à la certification » gagnent :
  - le **délai d'alerte** (« Alerte (jours) », 14 par défaut, de 1 à 90) : une étape non faite dont
    l'échéance conseillée tombe dans ce délai est « à risque », sur l'écran, dans le PDF, dans le
    calendrier de conformité et dans la notification au responsable ;
  - les **délais conseillés par étape** (bouton « Délais conseillés par étape ») : nombre de jours
    avant la date cible pour chacune des 14 étapes (de 0 à 365, valeurs par défaut rappelées, badge
    « Ajusté » sur celles modifiées), par exemple pour caler l'audit interne et la revue de
    direction avant un audit de certification proche ;
  - un avertissement quand un délai contredit l'ordre logique (revue de direction conseillée avant
    l'audit interne dont elle exploite les résultats, traitement du risque avant son appréciation...).
    Rien n'est corrigé automatiquement.
  - Droits inchangés (réglages : droit de modifier le plugin, jeton CSRF) ; valeurs nettoyées et
    bornées à l'enregistrement ; réglages stockés dans le contexte `plugin:grcmanager`, retiré à la
    désinstallation. Traductions (7 langues et variantes), tests unitaires et d'intégration.
- **Exercices de reprise : type d'exercice, RPO mesuré, programme de tests et historique par
  élément** (issue #733, ISO 27001 A.5.30, ISO 22301 8.5). Ce que l'auditeur regarde pour la
  préparation des TIC à la continuité :
  - **type d'exercice** (sur table, fonctionnel, test technique de restauration, grandeur nature),
    choisi au lancement d'un exercice de crise, modifiable dans la salle de crise jusqu'à la
    validation du bilan, repris par les tests de reprise saisis pendant l'exercice ; liste réglable
    dans la configuration du plugin (types par défaut cochés, types propres un par ligne) ;
  - **perte de données mesurée** (RPO mesuré) à côté du temps de reprise, comparée au RPO du
    processus et, si un **élément testé** est désigné parmi ses dépendances, aux objectifs de cet
    élément ; un dernier test au-delà du RPO est signalé dans la BIA et la stratégie de reprise ;
  - **programme de tests** : fréquence propre à chaque processus (sinon celle de la revue
    périodique), prochaine échéance et **couverture sur quatre ans** (badge selon le résultat du
    dernier test de l'année) dans l'onglet « Stratégie de reprise », et vue **Programme des tests de
    reprise** depuis la liste des processus métier (en retard, non testés cette année, hors
    objectifs) ;
  - la tâche `businessprocessreminder` signale aussi les processus jamais testés, une période après
    leur création (notification uniquement, aucune modification ; à la mise à jour, l'état actuel
    est tenu pour rappelé) ;
  - **historique sur l'élément** : l'onglet « Processus métier » d'un serveur, d'une application...
    liste les tests de reprise qui l'ont couvert et leur résultat ;
  - colonnes `exercise_type`, `measured_rpo_minutes`, `itemtype`, `items_id` des tests de reprise,
    `recovery_test_months` des processus et `exercise_type` des exercices (supprimées avec leurs
    tables à la désinstallation), réglage `recovery_exercise_types`. Un élément ou un exercice
    illisible n'est jamais nommé ; traductions dans les 7 langues ; tutoriel, étape 30 bis.

## [2.70.0] - 2026-11-20

## [2.69.0] - 2026-11-20

### Added

- **Audit interne selon l'ISO 19011 : objectifs, critères et points de contrôle** (issue #773, lot 2,
  ISO 27001 9.2.2). Ce que l'auditeur de certification regarde pour chaque audit interne, d'un coup
  d'oeil :
  - fiche de l'audit : nouveaux champs **Objectifs de l'audit** et **Critères d'audit** (articles de
    la norme, politiques, procédures), à côté du périmètre, aussi dans la recherche ;
  - onglet « Programme et indépendance » : encadré **Points de contrôle de l'audit** (objectifs,
    périmètre et critères définis, processus choisis, auditeurs désignés, qualifiés, indépendants ou
    conflit justifié, rapport remis à la direction), en badges colorés, avec la compétence de chaque
    auditeur, celui de la fiche compris ;
  - page du programme pluriannuel : tableau des points de contrôle de chaque audit du cycle et
    alerte sur les audits incomplets ;
  - rapport PDF de l'audit interne : objectifs, critères, processus audités, points de contrôle,
    compétence des auditeurs, conflits d'indépendance et leur justification, remise à la direction ;
  - colonnes `objectives` et `criteria` de `glpi_plugin_grcmanager_audits` (supprimées avec la table
    à la désinstallation). Aucun statut ni droit n'est modifié automatiquement.
  - Reste à faire : destinataire de la remise choisi dans un groupe « direction », indépendance
    étendue aux propriétaires des processus métier et des mesures, planification d'un audit depuis
    une case de la matrice du programme.
- **Contacts officiels : prises de contact tracées depuis les incidents et les violations** (issue
  #771, lot 2, mesures A.5.5 et A.5.6). L'auditeur demande la preuve qu'une autorité a été prévenue
  dans le délai, ou pourquoi elle ne l'a pas été :
  - fiche d'un contact officiel : nouveau « Délai en heures » (72 pour une violation de données, 24
    pour une alerte précoce), facultatif, à côté du délai en texte libre ;
  - onglet « Contacts officiels » d'un incident ou d'une violation : échéance de chaque contact
    (détection de l'incident ou prise de connaissance de la violation, plus le délai), situation en
    badge (prévenu dans le délai, prévenu en retard, non nécessaire avec décision tracée, à prévenir,
    échéance dépassée sans rien de tracé) et formulaire « Tracer une prise de contact » : contact,
    décision (contacté ou non nécessaire, motif obligatoire), date et heure, référence du dossier
    (numéro, accusé de réception), commentaire. Rien n'est envoyé : la personne trace ce qu'elle a
    fait. La trace s'inscrit dans l'historique de l'incident et du contact ;
  - fiche du contact : onglet « Prises de contact tracées », historique des relations avec
    l'autorité ou le groupe d'intérêt (seuls les incidents et violations lisibles sont détaillés) ;
  - obligations de conformité liées au contact (liens de la partie intéressée) affichées dans le
    registre, l'onglet et le PDF ;
  - preuve des mesures A.5.5 et A.5.6 : nombre de prises de contact tracées depuis 12 mois ;
  - relance de vérification d'un contact : nouvelles cibles « Interlocuteur interne habilité » et
    « Groupe interne habilité » (ajoutées d'office aux nouvelles installations ; sur une instance
    existante, les ajouter dans la notification « Contact officiel à vérifier »). Un destinataire
    sans droit de lire le contexte de l'organisation dans l'entité du contact ne reçoit rien ;
  - droits : tracer ou retirer une prise de contact exige de pouvoir modifier l'incident ou la
    violation, et seuls les contacts de son entité ou d'une entité parente (fiche récursive) sont
    proposés ;
  - nouvelle table `glpi_plugin_grcmanager_officialcontactnotifications` et colonne
    `contact_delay_hours`, supprimées à la désinstallation ; traces oubliées à la purge de
    l'incident, de la violation ou du contact.
  - Reste à faire (lot 3) : archivage daté du registre en PDF sur les mesures A.5.5 et A.5.6,
    contacts affichés depuis le plan de continuité et les exercices de crise, contacts proposés selon
    le type d'incident, reprise d'une communication de crise (#616) comme prise de contact.
- **Compétences (ISO 27001, article 7.2), lot 2** (issue #774). Suite du lot 1 (2.65.0), pour
  montrer à l'auditeur que chaque écart est traité :
  - un écart pour lequel la personne est déjà inscrite (en attente) à une formation, ou l'une de ses
    sessions, qui donne la compétence au niveau exigé apparaît « Formation prévue », sur la page
    « Compétences », la fiche de chacun (« Mes compétences ») et le dossier PDF ; une formation de
    niveau inférieur ne compte pas ;
  - nouvelle carte « Formations à planifier » : pour chaque formation qui comble un écart, les
    personnes concernées pas encore inscrites ; « Préparer une session » ouvre une nouvelle session
    de la formation avec ces personnes présélectionnées (rien n'est enregistré avant « Ajouter ») ;
  - préparation à la certification : nouvelle étape « Définir et vérifier les compétences » (7.2),
    faite quand chaque fonction a ses compétences exigées et ses titulaires, que chaque écart a une
    formation planifiée et que le dossier est archivé ; l'étape « Former et sensibiliser » ne porte
    plus que sur 7.3 ;
  - carte du tableau de bord « Couverture des compétences exigées (%) » ;
  - droits : ceux de la matrice des compétences (droit du plugin et lecture des utilisateurs, entités
    de la session) ; la session proposée ne présélectionne que les personnes visibles. Aucune
    inscription, aucun statut ni aucun droit n'est modifié automatiquement.
- **Référentiel Cyber France (ReCyF) de l'ANSSI pour NIS2** (issue #599, demande liée #789). Catalogue
  des 20 objectifs et 152 mesures de la version de travail 2.5 du 17 mars 2026, numérotés comme le
  document de l'ANSSI (« 10.B.3-EI/EE », « 2.A.2-EE ») ; chaque mesure est résumée avec les mots du
  projet (français et anglais), le texte de l'ANSSI n'est pas recopié et reste la seule référence :
  - classification NIS2 de chaque entité GLPI (importante ou essentielle) dans la configuration du
    plugin, visible quand le référentiel NIS2 est activé ; les sous-entités suivent leur parente ;
    changer ou retirer la classification ne supprime rien ;
  - registre ReCyF par entité, sur le modèle du registre NIS2 Italia (#703) : une fiche par mesure
    (applicabilité, justification, état, responsable, échéance, notes, documents en preuve,
    historique), 76 mesures pour une entité importante et 152 pour une entité essentielle, synthèse
    par objectif, exports CSV et PDF ; ouvert depuis la page Référentiels, la configuration et
    l'évaluation, sans nouvelle entrée de menu ;
  - carte « NIS2 France » sur la page Référentiels : objectifs, mesures et résumés, renvois
    indicatifs vers les articles 20 et 21 de NIS2 ;
  - **Tableau de bord > Évaluation par référentiel** : NIS2 est évalué sur les mesures du registre
    ReCyF accessible (badge « Mesures du ReCyF (ANSSI) »), même quand ISO 27001 est désactivé ; sans
    registre, l'écran explique comment classer l'entité au lieu de proposer l'import d'un référentiel
    personnalisé ;
  - droits : droit général du plugin, référentiel NIS2 activé et entité de la fiche ; le catalogue
    est fixe (ni création ni suppression depuis l'interface).

## [2.68.0] - 2026-11-20

### Added

- **Plan d'audit de l'organisme de certification** (issue #772, lot 2). Nouvel écran « Plan d'audit
  de l'organisme » dans la rubrique Audits et amélioration :
  - programme d'échantillonnage de l'organisme sur le cycle de certification de trois ans : matrice
    processus x années, une colonne par audit de certification de l'année ; les cases se cochent à
    la main et sont rattachées à cet audit ;
  - les processus sont ceux du programme d'audit interne (#773, activités de la matrice des
    responsabilités) : aucune nouvelle liste ni table, un processus échantillonné est un processus
    visé par l'audit ; le programme interne ne compte toujours que les audits internes ;
  - pour l'audit de l'année, et dans le nouvel onglet « Plan d'audit de l'organisme » de chaque audit
    de certification : processus échantillonnés, constats des audits de certification précédents
    sur chacun (même libellé de processus, ou clause ou mesure parmi celles du processus) avec leur
    état de levée, mesures de l'Annexe A et registres du plugin qui y répondent ;
  - « Constats des audits précédents » se filtre sur un processus (écran et export PDF) ; le champ
    « Processus audité » d'un constat propose les processus du programme ;
  - droits : lire les audits pour voir, modifier l'audit concerné pour cocher (entité de l'audit,
    processus de son entité), jeton CSRF sur chaque enregistrement.

- **Scénarios de crise sécurité de l'information du PCA** (issue #776, lot 1, mesure A.5.29). Constat
  d'audit : le PCA et le PRA décrivaient la restauration technique, sans scénario de crise intégrant
  la sécurité. Nouvel écran « Scénarios de crise sécurité » dans la rubrique Opérations, à côté des
  processus métier :
  - catalogue par défaut ajouté à la demande dans l'entité active, modifiable : attaque par
    rançongiciel, fuite de données, compromission de comptes à privilèges, indisponibilité d'un
    prestataire critique, attaque par déni de service ;
  - pour chaque scénario : processus métier impactés (ceux de l'entité du scénario), mode dégradé
    sécurisé (accès limités, validation des actions, communication contrôlée), rôles de la
    direction, du RSSI et de la DSI, guide de réponse (procédure de remédiation existante : les
    scénarios par défaut reprennent celles du rançongiciel, de la fuite de données et du compte
    compromis), scénario d'exercice de crise et situation des modèles de messages de crise (#616) ;
    rien n'est dupliqué ;
  - couverture : processus critiques (RTO de 24 heures ou moins) sans scénario actif, scénarios
    jamais exercés ou pas exercés depuis plus d'un an (exercice de crise terminé du plugin, ou
    exercice sur table daté sur le scénario), manques de chaque scénario ;
  - onglet « Scénarios de crise sécurité » sur chaque processus métier, scénarios en PDF, preuve sur
    la mesure A.5.29 de la SoA ;
  - droits : droit « Continuité d'activité » et entité du scénario ; procédures, exercices et modèles
    ne sont nommés qu'avec leurs propres droits.
  - Reste à faire (lot 2) : procédures de remédiation fournies pour le déni de service et
    l'indisponibilité d'un prestataire, scénarios repris dans le PCA en PDF de chaque processus,
    archivage daté du PDF sur la mesure, lien avec les exercices de reprise (#733).

- **Simulations d'hameçonnage, preuve de sensibilisation** (issue #604, lot 1, clause 7.3 et mesure
  A.6.3). Sous-page « Simulations d'hameçonnage » de la rubrique des formations (pas d'entrée de
  menu en plus). Le plugin n'envoie rien : la campagne est faite avec un outil externe.
  - Campagne : nom, date, outil (texte libre : GoPhish, outil d'un prestataire...), scénario,
    population ciblée, entité.
  - Import CSV des résultats par personne (reçu, ouvert, lien cliqué, données saisies, signalé),
    colonnes oui / non ou colonne « statut » d'un export GoPhish, avec correspondance des colonnes.
    Lecture de l'import EDR réutilisée (encodage UTF-8 ou Windows-1252, séparateur). Fichier CSV
    texte de 5 Mo au plus, aucune valeur évaluée, identifiant commençant comme une formule
    neutralisé. Un nouvel import remplace les résultats.
  - Rapprochement par adresse électronique (ou identifiant de connexion) avec les utilisateurs
    actifs qui ont un profil dans l'entité de la campagne ; lignes non rapprochées listées (adresse
    inconnue, ambiguë ou hors de l'entité), seule l'adresse de ces lignes est gardée.
  - Taux par campagne (ouverture, clic, saisie, signalement, rapportés aux messages reçus) et
    tendance d'une campagne à l'autre (écart du taux de clic) ; nouvelle source d'indicateur de
    risque « Taux de clic de la dernière simulation d'hameçonnage » pour suivre la tendance avec
    des seuils.
  - Formation de rattrapage proposée aux personnes qui ont cliqué ou saisi des données : formulaire
    de formation pré-rempli, rien n'est enregistré ni envoyé avant « Ajouter ».
  - Encadré « Simulations d'hameçonnage » sur la mesure A.6.3 et l'exigence 7.3.
  - Données personnelles : le détail par personne et les lignes non rapprochées exigent le droit
    des registres sensibles (lecture ; modification pour importer ou supprimer) ; sans lui, taux
    agrégés seulement, masqués sous 5 personnes. Chacun voit ses propres résultats dans ses
    préférences (« Mes simulations d'hameçonnage »). « Supprimer les résultats par personne »
    garde les taux. Entités respectées ; pas d'onglet Documents (un export nominatif y échapperait
    au droit des registres sensibles).
- **Développement sécurisé et validation des mises en production** (issue #777, lot 1, mesures
  A.8.25 à A.8.31). Aucun objet en double : le registre est celui des applications de GLPI
  (`Appliance`), la mise en production est un changement de GLPI (`Change`).
  - Onglet « Développement sécurisé » d'une application : responsable (par défaut le responsable
    technique de l'application), dépôt de code (adresse http, https, ssh ou git@ seulement),
    référentiel suivi (OWASP ASVS, OWASP Top 10, OWASP SAMM, recommandations de l'ANSSI, autre) et
    son niveau, revue de code obligatoire, analyses SAST, DAST et des dépendances, outils et
    fréquence, environnements séparés (oui ou non) avec une justification, obligatoire si non.
  - Onglet « Validation sécurité de mise en production » d'un changement lié à une application :
    liste de contrôle (tests passés, revue faite, vulnérabilités traitées, preuves), puis décision
    de la DSI ou du RSSI. La validation exige une liste complète, le refus un motif. L'auteur et la
    date viennent de la session, la décision est inscrite dans l'historique du changement et fige
    la liste ; elle peut être rouverte. La validation native du changement (GLPI) est rappelée.
  - Page « Développement sécurisé », sous-page de la rubrique Conformité (aucune entrée de menu en
    plus), avec l'encadré d'aide : registre des applications et de leurs pratiques, indicateurs
    « applications sans séparation des environnements » et « mises en production sans validation
    sécurité » (changements résolus ou clos des 12 derniers mois : sans liste, sans décision,
    refusés ou validés après coup).
  - Preuves sur les fiches des mesures A.8.25, A.8.28, A.8.29 et A.8.31 de la SoA.
  - Droits : droit général du plugin (lecture pour les onglets et la page, création ou
    modification pour la fiche et la liste), élément visible par la personne (droit natif et
    entité) ; nouveau droit **Décider des mises en production**, attribuable dans l'onglet
    GRC Manager des profils (Super-Admin à l'installation). Les mises en production demandent le
    droit de voir tous les changements. Les onglets vérifient eux-mêmes leurs droits.
  - Tables créées par l'installateur (rejouable) et supprimées à la désinstallation ; la fiche et
    la liste disparaissent avec l'application ou le changement supprimé définitivement.
### Fixed

- **Désinstallation : journaux de la fiche de conformité des collaborateurs** (issue #808). L'historique
  des fiches de conformité sécurité (#546) restait dans `glpi_logs` après la désinstallation, comme
  celui des fiches réflexes et des actions de la revue de direction : ces classes (et deux cibles de
  notification) manquaient à la liste des types nettoyés. Le jeu de données de la CI crée désormais une fiche de conformité, et un test
  d'intégration vérifie que toute classe historisée du plugin figure dans cette liste.

- **Audits de certification** (issue #772, lot 1) : la colonne « Type d'audit » est affichée par
  défaut dans la liste des audits, juste après le titre (y compris sur une instance existante dont
  les colonnes par défaut n'ont pas été modifiées) ; le constat « Opportunity for improvement »
  s'appelle « Piste de progrès » en français, comme dans les rapports des organismes.

## [2.67.0] - 2026-11-20

### Fixed

- **Gabarits d'incident de sécurité** (issue #796) : l'aperçu d'un gabarit affichait « Une erreur
  inattendue s'est produite », et le statut, la priorité ou l'impact prédéfinis ne pouvaient pas être
  réglés. Le cœur de GLPI (11 et 12) lit les champs prédéfinis avec une méthode qui ne connaît que
  les tickets, changements et problèmes, et levait « Unknown ITIL type ». Le plugin fournit
  désormais sa propre lecture des champs prédéfinis.

### Added

- **Évaluation par référentiel sur les mesures propres de chaque référentiel** (issue #789, lot 1).
  Tableau de bord, onglet « Évaluation par référentiel » :
  - un référentiel personnalisé (par exemple un référentiel national importé en CSV) est évalué sur
    ses exigences et leur auto-évaluation, et non plus sur les mesures de l'Annexe A qu'elles citent
    (correction : un référentiel importé sans correspondance n'avait aucune mesure applicable) ;
  - le registre NIS2 Italia - ACN de l'entité active (ou de sa parente) est évalué sur ses points,
    avec les preuves liées ;
  - NIS2 (UE), ANSSI, NIST CSF, CIS Controls, AI Act et les autres catalogues intégrés sont évalués
    sur leurs propres exigences, dont le statut vient, à titre de correspondance, des mesures de
    l'Annexe A reliées, seulement si ISO 27001 est activé ; ISO 27001 désactivé, l'écran indique que
    le référentiel n'est pas évalué au lieu d'afficher des mesures ISO ;
  - liste « Référentiel à détailler », choix retenu pour la session ; colonne « Évalué sur ».
  Droits et entités inchangés (droit de lecture du plugin, registre NIS2 Italia accessible seul).

- **Vulnérabilités du parc : les systèmes d'exploitation sont rapprochés des CVE** (issue #780,
  lot 1). Une grande partie des CVE critiques touche Windows, Windows Server et les distributions
  Linux, qui échappaient au suivi : seuls les logiciels installés et les firmwares (#705) étaient
  rapprochés.
  - Troisième source du rapprochement : le système d'exploitation de chaque actif
    (`Item_OperatingSystem` : nom, version et version du noyau). Il n'est relié à un produit que
    par un alias déclaré, jamais par ressemblance de nom. Pour Windows 10 et 11, la version de
    fonctionnalités (« 23H2 ») fait partie du nom rapproché, comme dans NVD.
  - Correspondances proposées par défaut dans « Logiciels à surveiller » pour Windows 10 et 11,
    Windows Server 2016 à 2025, Debian, Ubuntu et Red Hat Enterprise Linux (CPE
    `cpe:2.3:o:...`) : l'administrateur les vérifie, puis clique sur « Accepter la proposition ».
    La famille du système est reconnue par la règle de la fin de support (#704), qui reconnaît
    désormais aussi le nom complet inventorié par l'agent GLPI (« Debian GNU/Linux 12
    (bookworm) », « Ubuntu 22.04.4 LTS »).
  - Comparaison des versions sous la forme employée par NVD : numéro de build pour Windows,
    « 12.0 » pour Debian 12, « 9.0 » pour RHEL 9, « 22.04 » pour Ubuntu. Un build Windows sans
    révision (« 10.0.22631 ») reste « version non vérifiable » et n'est pas interrogé auprès de
    NVD : il n'est jamais déclaré vulnérable ni corrigé par supposition.
  - La source « Système d'exploitation » est affichée dans l'onglet CVE d'un incident, dans
    « Vulnérabilités du parc », dans « Logiciels à surveiller » et dans l'onglet
    « Vulnérabilités » de l'actif. Les tickets de mise à jour lient les actifs concernés, dans
    l'entité du ticket (règle de #702).
  - Entités et droits inchangés : un utilisateur ne voit et ne compte que les actifs de ses
    entités, d'un type qu'il peut lire dans l'onglet CVE. Aucun droit ajouté ni modifié.

- **Fin de garantie du matériel** (issue #782, lot 1, A.7.13 et A.8.9), en complément de la fin de
  support des logiciels (#704). Calcul à la demande depuis les informations financières natives de
  GLPI (`glpi_infocoms` : date de début et durée de garantie en mois, durée « à vie » comprise),
  comme la date de fin affichée par GLPI. Rien n'est conservé ni modifié dans GLPI.
  - Carte « Fin de garantie du matériel » sur la page des vulnérabilités du parc, sous la carte
    « Fin de support » (aucune page ni entrée de menu en plus) : garantie expirée, fin proche
    (même seuil que la fin de support, réglable dans la configuration, actif même sans
    endoflife.date), sous garantie ou inconnue (jamais comptée comme sous garantie) ; tableau par
    type de matériel et par entité, liste des matériels à traiter avec lien vers leur fiche.
  - Matériels suivis : ordinateurs, moniteurs, matériels réseau, périphériques, téléphones,
    imprimantes, baies, châssis, PDU, équipements passifs et actifs personnalisés de GLPI 11 qui
    portent des informations financières ; hors corbeille et gabarits.
  - Export CSV (un matériel par ligne, fabricant, modèle, dates), protégé contre l'injection de
    formules.
  - Preuve sur les mesures A.7.13 et A.8.9, règle « Matériels dont la garantie est expirée » du
    contrôle de cohérence (A.7.13, gravité faible).
  - Droits : droit des registres sensibles du plugin, lecture native des informations financières
    et de chaque type de matériel ; entités actives respectées (#536).
  - Reste à faire (lot 2) : date de fin de vie déclarée par le constructeur, par modèle.
- **Communication de crise : modèles de messages et listes de diffusion** (issue #616, lot 1, mesure
  A.5.26, article 7.4). **Le plugin n'envoie aucun courriel** : il prépare le message, la personne
  l'envoie elle-même puis trace la communication.
  - Bibliothèque « Modèles de messages de crise » (lien dans l'en-tête des incidents, à côté des
    procédures de remédiation) : situation (incident majeur, violation de données, indisponibilité,
    rançongiciel, autre), étape, public, objet et texte avec variables entre accolades (`{reference}`,
    `{title}`, `{detection_date}`, `{affected_systems}`, `{next_update}`...). Cinq modèles fournis,
    traduits, modifiables.
  - Liste de diffusion de chaque modèle : utilisateurs et groupes GLPI, et contacts officiels du
    contexte de l'organisation (#771), sans second annuaire. Destinataire sans adresse signalé.
  - Onglet « Communication de crise » des incidents de sécurité et des violations de données : le
    modèle de la situation est proposé en premier, rempli depuis l'incident (variables échappées à
    l'affichage) ; boutons copier le message, copier les adresses, exporter en brouillon `.eml` ;
    « Tracer comme envoyé » conserve la date, l'auteur, les destinataires, l'objet et le texte, écrit
    une ligne dans le journal de crise (suivi privé, sans notification) et la chronologie du rapport
    post-incident la reprend.
  - Preuve sur la mesure A.5.26 et sur l'exigence 7.4 : modèles actifs, modèles sans destinataire,
    situations sans modèle, communications tracées depuis 12 mois.
  - Droits : bibliothèque et listes avec le droit général du plugin ; onglet avec ceux de l'incident
    ou de la violation (lire pour voir, modifier pour tracer) ; contacts officiels seulement avec le
    droit du contexte et dans l'entité de l'incident ou une entité parente.
  - Reste à faire (lot 2) : suppléant de chaque contact principal, revue annuelle de l'annuaire,
    adresses des membres d'un groupe, communications dans le rapport d'exercice de crise.
- **Sécurité physique des sites : grille d'évaluation, zones et actions** (issue #778, lot 1,
  mesures A.7.1 à A.7.14). Les sites sont les lieux de GLPI ; aucun second référentiel.
  - Évaluation d'un site : date, évaluateur, statut, politique de sécurité physique liée (document
    de la bibliothèque des politiques), échéance de réévaluation fixée à 12 mois une fois
    l'évaluation terminée.
  - Onglet « Grille de sécurité physique » : une ligne par mesure A.7.1 à A.7.14 avec l'état
    (conforme, partiellement conforme, non conforme, non applicable, non évaluée), le constat, les
    preuves examinées et les documents de l'évaluation (photos, procès-verbaux) ; une mesure exclue
    de la SoA est « non applicable » d'office ; l'état de l'évaluation précédente du site est
    rappelé.
  - « Créer l'action » sur une ligne partielle ou non conforme : non-conformité pré-remplie (site,
    mesure, constat), relue et enregistrée par l'utilisateur, puis suivie par le workflow CAPA ; la
    ligne et la non-conformité se citent mutuellement.
  - Onglet « Zones du site » : zones publique, contrôlée, sensible et local technique, contrôles
    d'accès, personnes autorisées, consignes affichées ; une zone sensible ou un local technique sans
    contrôle d'accès ou sans consignes est signalé. La réévaluation reprend les zones.
  - Rappel de réévaluation annuelle : tâche automatique `reassessmentreminder` (notification à
    l'évaluateur 30 jours avant l'échéance puis au plus une fois par mois), échéance dans le
    calendrier de conformité.
  - Page « Sécurité physique » (sous-page Conformité, aucune entrée de menu en plus) : dernière
    évaluation de chaque site côte à côte, mesure par mesure, avec score et échéance ; liste de
    toutes les évaluations ; onglet « Sécurité physique » des lieux de GLPI.
  - Preuve sur les mesures A.7.1 à A.7.14 : état de la mesure sur chaque site, sur la fiche de la
    mesure.
  - Droits : droit général du plugin et entité de l'évaluation ; lignes et zones modifiables avec le
    droit de modifier l'évaluation ; pièces jointes lues avec le droit de lire l'évaluation.

## [2.66.0] - 2026-11-20

### Added

- **Procédures d'exploitation documentées** (issue #775, lot 1, A.5.37). Pas d'objet à part : une
  procédure est un document de la bibliothèque des politiques de catégorie « Procédure
  d'exploitation », avec son domaine. Elle garde la version, le responsable, la date d'approbation,
  le circuit d'approbation, la prochaine revue et son rappel, les documents joints et la prise de
  connaissance par les groupes ou profils qui l'exécutent.
  - Nouveaux champs « Catégorie » et « Domaine de la procédure » sur la fiche et dans la liste des
    politiques ; les documents existants restent des politiques.
  - Page « Procédures d'exploitation », sous-page de la rubrique Conformité (aucune entrée de menu en
    plus) : couverture de chaque domaine attendu (à jour, revue à faire, non approuvée, aucune
    procédure), lien d'ajout d'une procédure déjà classée, liste avec version, statut, dates,
    responsable et taux de prise de connaissance.
  - Domaines attendus réglables dans la configuration (sauvegarde, restauration, supervision,
    journaux, mises à jour, déploiement, gestion des accès, gestion des incidents, changements,
    maintenance par défaut, plus des domaines libres).
  - Preuve sur la mesure A.5.37 : couverture affichée sur sa fiche, registre en PDF à la demande ou
    archivé sur la mesure, et procès-verbaux d'approbation et rapports de prise de connaissance d'une
    procédure archivés sur A.5.37 (ceux d'une politique restent sur A.5.1).
  - Droits : ceux de la bibliothèque des politiques (droit général du plugin) ; archiver exige le
    droit de modifier.
- **Préparation à la certification : date cible, échéances, cycle de maintien et seuils réglables**
  (issue #761, lot 1, suite de #619).
  - Date cible de l'audit saisie sur l'écran, ou reprise du prochain audit de certification planifié :
    audit dont le type est initial, surveillance ou renouvellement (#772), ou événement du calendrier
    de conformité de même nature. Aucune double saisie.
  - Échéance conseillée pour chaque étape non faite, en remontant depuis la date cible (audit interne
    et revue de direction avant l'audit), avec l'état « dans les temps », « risque de retard » (14
    jours) ou « échéance dépassée » ; visible sur l'écran, dans le PDF et dans le calendrier de
    conformité (et le planning du responsable).
  - Alerte au responsable de la préparation (à défaut, le responsable de l'audit cible) : tâche
    automatique quotidienne `certificationreadiness` et notification modifiable « Étape de la
    certification à risque », une seule fois par étape et par état, sans aucune modification
    automatique. Le responsable doit pouvoir lire le plugin sur toutes les entités.
  - Cycle de maintien après la certification (date saisie, ou dernier audit initial ou de
    renouvellement terminé) : deux audits de surveillance annuels et renouvellement à trois ans ; la
    date cible suit le prochain, et les étapes à refaire chaque année (risques, SoA, audit interne,
    revue de direction) sont mises en avant. Le découpage des audits internes reste dans le programme
    d'audit pluriannuel (#773), sans réglage en double.
  - Seuils réglables à la place des valeurs fixes : couverture du programme d'audit (100 % par
    défaut) et part des participants formés (80 % par défaut).
  - Droits : la page reste en lecture avec le droit général du plugin ; les réglages demandent le
    droit de le modifier. Entités : seuls les audits des entités de la session servent de date cible.
- **Conformité des licences logicielles** (issue #779, lot 1, mesure A.5.32). Le plugin lit, sans
  rien modifier, les logiciels, les installations, les licences, leurs affectations et les fabricants
  natifs de GLPI.
  - Trois constats : logiciel commercial installé sans aucune licence (éditeurs surveillés, liste par
    défaut modifiable, avec une liste d'outils gratuits ignorés), plus d'installations que de postes
    licenciés (une licence illimitée, nombre inférieur ou égal à 0, couvre tout ; une licence expirée
    ne compte plus), licence expirée encore utilisée (actifs encore affectés, ou logiciel installé sans
    autre licence valable).
  - Entités (#536) : une licence compte pour une entité si elle lui appartient, ou si elle est
    récursive depuis une entité parente ; une licence récursive est aussi contrôlée sur l'ensemble de
    ses sous-entités. Seuls les actifs et les licences des entités de la personne sont lus.
  - Page « Licences logicielles », sous-page de la rubrique Sécurité technique (aucune entrée de menu
    en plus), regroupée par entité, avec export CSV protégé contre l'injection de formules.
  - Preuve affichée sur la mesure A.5.32 de la SoA ; nouvelle règle du contrôle de cohérence.
  - Droits : droit des registres sensibles du plugin, plus les droits natifs de lecture des logiciels
    et des licences ; les listes d'éditeurs se modifient avec le droit de configuration du plugin.
  - Aucun ticket ni aucune donnée de GLPI n'est créé ou modifié automatiquement.
- **Licences logicielles : échéances, dépassement autorisé et taux de couverture** (issue #779,
  lot 2, mesure A.5.32).
  - Nouvelle alerte « Licence arrivant à échéance » : une licence utilisée (actifs affectés ou
    logiciel installé dans son périmètre) expire dans les 60 prochains jours, et aucun renouvellement
    (autre licence valable au-delà) n'est encore saisi dans GLPI. C'est un rappel : il n'entre ni
    dans le contrôle de cohérence, ni dans le total des écarts de la preuve. L'horizon se règle avec
    les listes d'éditeurs (0 pour désactiver, 365 jours au plus).
  - Un surdéploiement sur une licence qui autorise le dépassement (case native de GLPI) reste
    signalé, avec la mention « Dépassement autorisé » à régulariser auprès de l'éditeur, et une
    colonne dédiée dans l'export.
  - Taux de couverture : part des logiciels commerciaux surveillés installés (par entité) qui ont une
    licence valable, sur la page et dans la preuve de la mesure A.5.32.
  - Toujours en lecture seule : rien n'est modifié dans GLPI.

## [2.65.0] - 2026-11-20

### Added

- **Registre des contacts officiels** (issue #771, lot 1, A.5.5 et A.5.6). Une partie intéressée du
  contexte de l'organisation peut être cochée « Contact officiel » (pas de second registre) :
  catégorie (autorité de contrôle, CSIRT, forces de l'ordre, autorité locale, régulateur sectoriel,
  groupe d'intérêt, assureur, hébergeur), coordonnées, interlocuteur interne habilité (personne et
  groupe), quand le contacter, délai, date de dernière vérification.
  - Page « Contacts officiels », sous-page de la rubrique Conformité (aucune entrée de menu en plus),
    avec export PDF à imprimer pour l'avoir hors ligne pendant une crise.
  - Bouton « Enregistrer la vérification » (date du jour et auteur, gardés dans l'historique) ; un
    contact non vérifié depuis 12 mois est signalé, et la tâche automatique `contactverification`
    relance son propriétaire au plus une fois par mois (nouvelle notification « Contact officiel à
    vérifier »).
  - Onglet « Contacts officiels » sur les incidents de sécurité et les violations de données : les
    contacts à prévenir, de l'entité de l'objet ou d'une entité parente.
  - Preuve affichée sur les mesures A.5.5 (autorités) et A.5.6 (groupes d'intérêt) de la SoA.
  - Droits : ceux du contexte de l'organisation (droit général du plugin) et ses entités ; l'onglet
    exige en plus de pouvoir lire l'incident ou la violation.

- **Compétences (ISO 27001, article 7.2), lot 1** (issue #774). Nouvelle sous-page « Compétences »
  de la rubrique « Revue des accès » (pas de nouvelle entrée de menu).
  - Fonctions du SMSI (RSSI, DPO, direction, administrateur, développeur, technicien, tout le
    personnel, proposées par défaut sur demande) avec leur mission et leurs compétences requises :
    niveau attendu (notions, maîtrise, expertise) et façon de l'acquérir (formation, diplôme,
    certification, expérience). Les titulaires sont des utilisateurs, des groupes ou des titres de
    GLPI (ceux créés par le plugin Configuration GLPI Auto servent tels quels).
  - Catalogue des compétences, liées aux formations du plugin : une formation réussie (ou l'une de
    ses sessions) donne la compétence à un niveau, et sa période de renouvellement en limite la
    validité. Compétences déclarées avec leur preuve (certificat, attestation, diplôme, entretien
    annuel, expérience), référence obligatoire, fichier dans l'onglet Documents, lisible seulement
    avec les droits de la déclaration.
  - Matrice personnes x compétences (acquis / attendu), écarts (non acquise, niveau insuffisant,
    expirée) et action proposée (formation à planifier, preuve à déclarer) ; rien n'est modifié
    automatiquement. La fiche d'une fonction rappelle aussi les activités de la matrice des
    responsabilités tenues par ses titulaires.
  - Fiche de poste « sécurité » de chaque fonction en PDF, et dossier complet (fiches et écarts)
    archivé comme preuve, joint à l'exigence 7.2, dont la fiche résume l'état des compétences.
  - Onglet « Mes compétences » dans les préférences de chacun, et « Compétences » sur la fiche d'un
    utilisateur.
  - Droits : chacun voit sa propre fiche ; les fonctions et le catalogue suivent le droit du plugin
    et l'entité ; les personnes, les déclarations et le dossier exigent aussi la lecture des
    utilisateurs, pour les comptes des entités de la session ; archiver exige de modifier le plugin.
- **Audit interne conforme à l'ISO 19011** (issue #773, ISO 27001 9.2, lot 1).
  - Programme d'audit pluriannuel : sous-page de la rubrique « Audits et amélioration » (aucune
    entrée de menu en plus) avec la matrice processus (activités de la matrice des
    responsabilités) x années du cycle de certification de 3 ans, la couverture calculée depuis les
    audits internes et les alertes : processus sans audit sur le cycle, audit en retard, exigences du
    SMSI qu'aucune grille d'audit du cycle ne couvre, audits sans processus.
  - Onglet « Programme et indépendance » de l'audit interne : processus audités ; contrôle
    d'indépendance (un auditeur qui réalise ou approuve un processus audité, en son nom ou par un
    groupe, est en conflit) ; l'audit ne peut être ni démarré ni terminé, ni changer d'auditeur en
    cours, tant qu'un conflit n'a pas de justification, tracée avec son auteur et sa date et dans
    l'historique.
  - Compétence des auditeurs dans l'onglet « Équipe » : formations qualifiantes choisies sur la page
    du programme, qualification à jour, à renouveler ou absente.
  - Date de remise du rapport à la direction et destinataire, repris dans le dossier de revue de
    direction (9.3.2 d 3).
  - Droits et entités de l'audit (lecture pour voir, modification pour enregistrer) ; processus de
    l'entité de l'audit ; tables supprimées à la désinstallation.
- **Audits de certification et constats de l'organisme** (issue #772, lot 1). Un audit a désormais
  un type : interne (article 9.2, valeur de tous les audits existants, migration sans perte) ou
  audit de certification initial, de surveillance 1 ou 2, de renouvellement, avec l'organisme (un
  fournisseur GLPI), l'auditeur responsable et le référentiel avec son édition.
  - Constats saisis avec le vocabulaire de l'organisme (non-conformité majeure ou mineure, point
    sensible, piste d'amélioration), sa référence (ex. GVE-36), le processus audité, la clause ou
    la mesure et le site (lieu GLPI). Même workflow CAPA ; l'action corrective reste facultative
    pour un point sensible ou une piste d'amélioration, comme pour une observation.
  - Écran « Constats des audits précédents » (rubrique « Audits et amélioration ») : état de levée
    de chaque constat, preuves jointes, filtre par audit ou sur les constats non levés, export PDF
    à remettre à l'auditeur.
  - « Préparation à la certification » : nombre de constats précédents non levés dans l'étape
    « Traiter les non-conformités ».
  - Droit du plugin (celui des audits) et entités de la session ; vue en lecture seule.

## [2.64.0] - 2026-11-20

### Added

- **Fiche de conformité sécurité de chaque collaborateur** (issue #546, A.6.1, A.6.2, A.6.3, A.6.5,
  A.6.6, A.5.18). Onglet « Conformité sécurité » sur l'utilisateur GLPI (et « Ma conformité
  sécurité » dans les préférences de chacun) qui rassemble ce que le plugin suit déjà : formations
  obligatoires (renouvellement compris), charte signée dans assetsign (ligne « non suivie » sans ce
  plugin), politiques de sécurité lues, revue des accès (12 mois) et hygiène du compte, plus la
  vérification préalable à l'embauche et l'engagement de confidentialité (statut et dates
  seulement, la pièce reste chez les RH).
  - Règle « dans les N jours suivant l'arrivée » (date de début du compte, à défaut sa création) ou
    la demande, N réglable dans la configuration du plugin (30 jours par défaut) ; poids de chaque
    composante réglable (0 retire la composante), score et détail du calcul affichés.
  - Liste globale, sous-page de la rubrique « Revue des accès » (aucune entrée de menu en plus),
    filtrable par entité, groupe, état et composante en écart, avec agrégation par groupe ; export
    CSV et PDF pour l'auditeur, de la liste ou d'une seule fiche.
  - Carte « Conformité sécurité du personnel (%) » pour le tableau de bord.
  - Un écart peut être notifié au responsable hiérarchique (bouton de la fiche, ou tâche planifiée
    hebdomadaire, désactivée à l'installation) ; rien n'est jamais modifié automatiquement.
  - Droits : chacun voit sa propre fiche ; la liste et la fiche d'un autre exigent la lecture du
    plugin et des utilisateurs, dans les entités de la session (le responsable hiérarchique voit
    aussi la fiche de ses collaborateurs) ; la saisie exige de modifier le plugin.

## [2.63.0] - 2026-11-20

### Added

- **Préparation à la certification ISO 27001** (issue #619) : nouvel onglet « Préparation à la
  certification » de la rubrique « Tableau de bord » (pas de nouvelle entrée de menu).
  - Treize étapes ordonnées selon le cycle planifier, faire, vérifier, agir : périmètre (4.3),
    contexte et parties intéressées (4.1, 4.2), politique (5.2), rôles (5.3), appréciation et
    traitement des risques, déclaration d'applicabilité approuvée, objectifs (6.2), formations et
    sensibilisation (7.2, 7.3), exercices de continuité ou de crise, audit interne et couverture du
    programme d'audit (9.2), revue de direction et son dossier (9.3), non-conformités (10.2).
  - Pour chaque étape : ce qui est attendu (avec nos mots), un état « fait », « partiel » ou « à
    faire » calculé à partir des données du plugin (par exemple « Risques ouverts : 12, sans
    propriétaire : 3 »), le statut déclaré des exigences du SMSI concernées et le lien direct vers
    l'écran à compléter, ou vers les contrôles de cohérence à corriger.
  - Score global sur 100, barre de progression, « prochaine étape » mise en avant, export PDF
    « état de préparation » et carte de tableau de bord « Avancement vers la certification ».
  - Les calculs reprennent ceux des modules existants (contrôles de cohérence, synthèse du
    contexte, matrice des responsabilités, couverture d'audit, dossier de revue de direction,
    approbation de la SoA, taux de réalisation des formations). Lecture seule : rien n'est modifié.
  - Droits : une étape n'est évaluée que si le profil peut lire le module concerné, dans les entités
    de la session ; sinon elle apparaît « hors de vos droits » et ne compte pas dans le score.

## [2.62.0] - 2026-11-20

## [2.61.0] - 2026-11-20

### Added

- **Échantillon tiré au hasard dans GLPI pour un test d'efficacité** (issue #607). Dans l'onglet
  « Tests d'efficacité » d'une mesure, sans nouvelle entrée de menu.
  - Population : utilisateurs, ordinateurs, tickets ou changements des entités actives de la
    personne (ou d'une seule, avec ses sous-entités), sur une période couverte et quelques critères
    (catégorie, clos seulement, comptes actifs seulement). Seuls les éléments qu'elle peut lire sont
    tirés ; les tickets et les changements exigent le droit de tous les voir.
  - Taille proposée selon la fréquence du contrôle (1 pour un contrôle annuel, 25 pour un contrôle
    quotidien...) ou saisie. Tirage reproductible : chaque élément est classé par l'empreinte
    SHA-256 de « graine:identifiant ». Population, critères, période, taille, méthode, graine, date
    et auteur sont conservés ; la liste des éléments tirés est figée avec leur nom au tirage.
  - Résultat par élément (conforme, non conforme, non applicable) et commentaire ; résultat du test
    proposé à partir des écarts, modifiable avec une justification. Le test enregistré fige
    l'échantillon ; le supprimer le rouvre.
  - Fiche PDF de chaque test pour l'auditeur, avec l'échantillon élément par élément.
- **Relecture des tests d'efficacité** (issue #607), activable dans la configuration du plugin : un
  test efficace n'apporte l'état « Vérifié » de la SoA qu'une fois validé par une autre personne
  (ni le testeur ni celle qui l'a enregistré) ; renvoyer un test exige un commentaire. Un test
  partiel ou inefficace retire « Vérifié » sans attendre. Nouvelle colonne « Relecture » dans la
  liste des tests. Rien n'est jamais modifié dans les éléments tirés.
- **Exercices de crise : bilan après exercice, plan d'amélioration et validation du rapport**
  (issue #732 ; ISO 27001 A.5.29 et A.5.30).
  - Objectifs de l'exercice saisis au lancement (un par ligne) ou pendant l'exercice, évalués à la
    clôture « atteint », « partiellement atteint » ou « non atteint », avec un commentaire.
  - Constats (écarts relevés pendant ou après l'exercice) avec leur gravité. Depuis un constat, et
    seulement sur clic, création d'une non-conformité (rattachée à l'incident de l'exercice) ou
    d'une action de traitement d'un risque existant, avec responsable et échéance ; le bilan
    affiche leur avancement et signale celles en retard. Statut, priorité et affectation de ces
    actions ne sont jamais modifiés par le bilan.
  - Validation du bilan par un responsable : nouveau droit « Valider les bilans d'exercice » sur
    la continuité d'activité (onglet GRC Manager des profils, donné au seul Super-Admin). La
    validation exige un exercice terminé et chaque objectif évalué ; elle retient la date et la
    personne et archive le rapport validé. Un bilan validé n'est plus modifiable sans repasser en
    brouillon, avec un motif obligatoire conservé dans l'historique des validations.
  - Le rapport PDF reprend objectifs, constats, actions d'amélioration et validation ; la liste
    des exercices signale les bilans validés.

## [2.60.0] - 2026-11-19

## [2.59.0] - 2026-11-19

## [2.58.0] - 2026-11-19

### Added

- **Matrice des responsabilités du SMSI et séparation des tâches** (issue #612, ISO 27001
  article 5.3 et mesure A.5.3). Sous-page « Matrice des responsabilités » de la rubrique
  Conformité, sans nouvelle entrée de menu.
  - Activités du SMSI en lignes, utilisateurs et groupes GLPI en colonnes : pour chaque activité,
    qui réalise, approuve, est consulté ou informé ; une seule personne ou un seul groupe approuve.
    Les utilisateurs et groupes proposés et acceptés sont ceux de l'entité de l'activité.
  - Dix-sept activités proposées par défaut (appréciation des risques, revue des accès, comptes à
    privilèges, changements, sauvegardes, journaux, incidents, audit interne...), traduites dans la
    langue de chaque personne, renommables, avec les mesures de l'Annexe A concernées. Elles ne sont
    ajoutées qu'à la création de la table : une mise à jour ne modifie ni ne recrée rien ; un bouton
    ajoute seulement celles qui manquent.
  - Alertes : activité sans approbateur ou sans personne qui la réalise, même personne (directement
    ou par un groupe) qui réalise et approuve une activité sensible, groupe sans membre actif,
    utilisateur désactivé ou supprimé. Les alertes ne modifient jamais les affectations, les droits
    ni les statuts.
  - Export PDF daté, et archivage comme preuve : le PDF est joint à l'exigence 5.3 et à la mesure
    A.5.3 de la SoA de l'entité, lisible seulement avec le droit du plugin dans cette entité.
  - Synthèse sur l'exigence 5.3 du SMSI ; historique des ajouts et retraits d'affectations.
- **Dossier préparatoire de la revue de direction** (issue #542, ISO 27001 clause 9.3.2). Nouvel
  onglet « Dossier préparatoire » sur la fiche d'une revue de direction, sans nouvelle entrée de
  menu.
  - Un PDF avec une section par entrée de 9.3.2 : actions des revues précédentes, contexte et
    parties intéressées, non-conformités et actions correctives, KRI et incidents de sécurité,
    audits internes terminés, objectifs et leur dernière mesure, risques (niveaux, appétence, plan
    de traitement), SoA (mise en œuvre, dernière version approuvée), score de maturité et écarts de
    cohérence. Tendances mensuelles quand elles sont enregistrées.
  - Période paramétrable, proposée depuis la revue précédente (ou les douze derniers mois) jusqu'à
    la date de la revue. Chiffres tirés des fournisseurs du tableau de bord, avec les droits et les
    entités de la personne qui génère : une section dont elle ne peut pas lire le registre est
    signalée « non incluse », jamais remplie.
  - Le PDF est joint automatiquement à la revue (onglet Documents, lisible par qui peut lire la
    revue), avec sa période, son auteur et son empreinte SHA-256 affichés dans l'onglet.
  - Actions décidées en revue : une action par ligne du champ « Décisions et actions » (sans
    doublon, sur demande), ou saisie à la main ; responsable, échéance et statut suivis, retards
    signalés. Le dossier de la revue suivante reprend leur avancement (9.3.2 a). Rien n'est
    affecté, planifié ni clôturé automatiquement.
  - La fiche de la revue s'affiche désormais avec ses onglets (dossier préparatoire, documents).
- **Grille d'audit interne par exigence et couverture du programme d'audit** (issue #606,
  ISO 27001, clause 9.2). Nouvel onglet « Grille d'audit » sur chaque audit interne.
  - Lignes générées depuis les exigences du SMSI (articles 4 à 10), les mesures applicables de la
    SoA de l'entité de l'audit (celles du périmètre de l'audit présélectionnées) ou les exigences
    d'un référentiel personnalisé activé, ou ajoutées à la main (point libre).
  - Pour chaque ligne : question posée, audité (utilisateur GLPI), preuves examinées (texte et
    documents de l'onglet Documents de l'audit), résultat (conforme, non-conformité mineure ou
    majeure, observation, piste d'amélioration, non audité) et commentaire ; avancement et
    compteurs par résultat.
  - « Créer le constat » sur une non-conformité, une observation ou une piste d'amélioration ouvre
    une non-conformité pré-remplie (audit, type, gravité, exigence, question, preuves) que
    l'utilisateur relit et enregistre lui-même ; la ligne y est alors liée, et la fiche du constat
    renvoie vers sa ligne de grille. Une ligne peut aussi être liée à un constat existant de l'audit.
    Rien n'est créé ni modifié automatiquement.
  - Modèles de grille réutilisables (exigences et questions, jamais les réponses) : enregistrer la
    grille comme modèle, ajouter les lignes d'un modèle à un autre audit, supprimer un modèle.
  - Page « Couverture du programme d'audit » (bouton de la liste des audits et de l'onglet) : pour
    chaque exigence du SMSI et chaque mesure applicable, date et résultat du dernier audit, celles
    jamais auditées sur la période (1 à 10 ans, 3 par défaut) en tête.
  - Grille incluse dans le rapport PDF de l'audit (archivé à la clôture), et rapport téléchargeable
    à tout moment depuis l'onglet.
  - Mêmes règles d'accès que les documents de l'audit : équipe de l'audit et groupe RSSI ; la
    modifier exige en plus le droit de modifier l'audit. La grille est figée une fois l'audit
    terminé ou annulé. Pas de nouvelle entrée de menu ; désinstallation complète. Traductions dans
    les 7 langues, tests unitaires, d'intégration et matrice d'accès.

## [2.57.0] - 2026-11-19

### Added

- **Contexte de l'organisation, deuxième lot : revue tracée, registre pour l'auditeur, vue inverse**
  (issue #608 ; ISO 27001, articles 4.1 et 4.2).
  - Bouton « Enregistrer la revue » sur chaque enjeu ou partie intéressée : date du jour et nom de
    la personne, prochaine revue fixée un an plus tard ; chaque revue reste dans l'historique de la
    fiche. Date et auteur de la dernière revue jamais saisissables à la main (colonnes ajoutées par
    migration). Colonnes « Dernière revue » et « Dernière revue par » dans la liste.
  - Registre pour l'auditeur en PDF ou CSV (boutons de la page, lien depuis les exigences 4.1 et
    4.2 et la revue de direction) : synthèse, réponse sur le changement climatique, enjeux puis
    parties intéressées, attentes, exigences retenues, risques, obligations et mesures liés,
    dernière et prochaine revue. Entités de la session seulement ; un élément lié n'est nommé que
    s'il est lisible (risques : droit des registres sensibles). Cellules CSV neutralisées contre
    les formules.
  - Onglet « Contexte de l'organisation » sur les risques, les obligations et les mesures : enjeux
    et parties qui les citent, avec « Ajouter un enjeu » ou « Ajouter une partie intéressée » déjà
    relié(e) à l'élément.

## [2.56.0] - 2026-11-19

### Added

- **Référentiel facultatif « NIS2 Italia – ACN »** (issue #703, demandé par un utilisateur italien).
  Mesures de sécurité de base de la déterminazione ACN n. 379907/2025 (D.Lgs. 138/2024) :
  allegato 1 pour les entités importantes (37 mesures, 87 points), allegato 2 pour les entités
  essentielles (43 mesures, 116 points), codes du Framework nazionale aligné sur le NIST CSF 2.0
  (par exemple « DE.CM-01, punto 2 »). Désactivé par défaut (configuration, Référentiels).
  - Catégorie importante ou essentielle réglée par entité GLPI dans la configuration du plugin ; une
    sous-entité sans catégorie suit sa parente. Changer ou retirer la catégorie ne supprime rien.
  - Une fiche par point : applicabilité (justification si non applicable), état de mise en œuvre,
    responsable, échéance, notes, approbation des organes de direction quand le point l'exige,
    politiques liées avec leur état d'approbation, documents et preuves (onglet Documents).
  - Renvois vers NIS2 (UE, indicatif), le NIST CSF 2.0 et l'Annexe A ISO 27001 (correspondance du
    NIST), facultatifs : la SoA n'est pas nécessaire pour suivre le registre.
  - Registre avec tableau de bord (taux, échéances dépassées, approbations à enregistrer, par
    fonction), exports CSV et PDF ; carte sur la page Référentiels. Aucune nouvelle entrée de menu.
  - Intitulés et résumés en italien, anglais et français rédigés par le projet, avec la référence
    exacte vers les allegati publiés par l'ACN. Droits d'entité standards (#536) ; désinstallation
    complète.
- **Connecteur SentinelOne en lecture seule** (issue #707, demande d'un utilisateur).
  - Carte « Connecteur SentinelOne » dans la configuration du plugin : adresse de la console
    (HTTPS), jeton d'API chiffré avec la clé de GLPI (jamais réaffiché ni journalisé), entité des
    alertes sans ordinateur reconnu, bouton « Tester la connexion » (avertissement si le jeton ne
    voit rien), bouton « Lire maintenant », bilan de la dernière lecture et agents non rapprochés.
  - Tâche automatique « sentinelone » (chaque heure), désactivée par défaut et activée avec le
    connecteur : agents, nouvelles menaces et alertes depuis la dernière lecture (pagination par
    curseur), vulnérabilités applicatives si la licence les fournit. Les erreurs 401, 403, 404 et
    429 ne bloquent rien ; la lecture reprend au passage suivant.
  - Les menaces et alertes sont proposées dans l'écran d'import EDR : un incident n'est créé que
    pour les alertes cochées, avec le même traitement qu'une ligne de fichier CSV (indicateurs,
    techniques MITRE ATT&CK, ordinateur rattaché par numéro de série ou nom exact). Aucun doublon,
    y compris avec un import CSV ; cloisonnement par entité.
  - Vulnérabilités applicatives sur la page des vulnérabilités du parc (source indiquée), couverture
    des agents sur les mesures A.8.16 et A.8.7.
  - Lecture seule stricte : seules des requêtes GET sur une liste fermée de chemins ; aucune action
    n'est envoyée à SentinelOne. Droits minimaux du jeton (rôle Viewer) dans le README.
- **Fin de support des logiciels, systèmes et firmwares** (issue #704 ; ISO 27001 A.8.8 et A.8.9),
  d'après l'API publique d'endoflife.date.
  - Source désactivée par défaut, activée dans la configuration du plugin (section « Fin de support
    (endoflife.date) »), avec un seuil de « fin proche » réglable (90 jours par défaut). Lecture
    seule, par le client sortant durci du plugin (`Compat\Http::send()`) ; seul l'identifiant public
    du produit est envoyé. Réponses validées (structure et dates) avant d'être gardées en cache.
  - Cache en base, rafraîchi une fois par jour par la tâche automatique `endoflifesync` et par le
    bouton « Mettre à jour maintenant » ; jamais à l'affichage d'une page, hors ligne avec le dernier
    cache. Une limite de requêtes (429) ou une panne arrête seulement les appels de la mise à jour en
    cours : les données déjà connues restent utilisées et la tâche ne passe pas en erreur.
  - Logiciels installés (tous les types de `software_types`), systèmes d'exploitation et firmwares
    des matériels (`Item_DeviceFirmware`, #705) rapprochés d'un produit : automatiquement quand le
    nom entier correspond à une forme connue (« Debian GNU/Linux », « Mozilla Firefox (x64 fr) »,
    « Microsoft Windows 11 Professionnel »...), sinon par une correspondance manuelle saisie dans
    la configuration, qui peut aussi écarter un nom. Les noms non rapprochés sont listés, jamais
    devinés. Le cycle est retrouvé depuis la version installée (« 12.5 », « 22H2 », nom de code).
  - Page « Vulnérabilités du parc » : carte « Fin de support » avec les états plus supporté, fin
    proche, supporté et support inconnu, par nom et version, avec les actifs concernés, dans les
    entités de la personne (#536), et export CSV d'un élément par ligne.
  - Preuves des mesures A.8.8 et A.8.9 (fiche de la mesure) et nouvelle règle du contrôle de
    cohérence « Actifs avec un logiciel, un système ou un firmware qui n'est plus supporté ».
  - Aucun ticket ni statut n'est créé ou modifié automatiquement, aucune entrée de menu n'est
    ajoutée.
- **Matrice des risques : libellés des niveaux personnalisables, EBIOS RM, AIPD et rapport PDF en
  5 x 5** (issue #706, second lot).
  - Dans la configuration, « Libellés des niveaux » renomme chaque niveau de probabilité et d'impact
    de la taille actuelle (par exemple selon la politique de gestion des risques). Un champ vide
    garde le libellé par défaut, traduit ; un libellé saisi s'affiche tel quel dans toutes les
    langues. Saisie, listes, filtres, carte de chaleur, grille de la configuration, écran de
    correspondance, import et exports CSV et PDF reprennent ces libellés.
  - Seules les clés connues sont enregistrées (60 caractères au plus) ; renommer un niveau ne
    modifie aucun risque. Le libellé d'une valeur hors de la taille actuelle (« très rare » en
    4 x 4) est conservé pour un passage ultérieur en 5 x 5. Le journal d'audit du plugin garde
    l'ancien et le nouveau libellé. Réservé au droit de modifier la configuration du plugin.
  - Import CSV : avec des libellés personnalisés, le libellé par défaut reste reconnu. Export CSV :
    les colonnes de niveau de risque affichent les libellés des niveaux, plus ceux de l'impact.
  - EBIOS RM et AIPD gardent leurs échelles à quatre niveaux. En 5 x 5, un scénario opérationnel
    ou une AIPD versés au registre prennent les valeurs 5 x 5 de la correspondance proposée par
    défaut (V1 devient « très rare », G1 « négligeable ») : avec les grilles par défaut, le niveau
    de risque reste celui de la 4 x 4, sauf sur une case. La grille de l'atelier 4 et l'écart
    signalé à l'atelier 5 suivent la même correspondance.
  - Rapport PDF du registre : colonnes probabilité et impact, et taille de la matrice dans le
    résumé.

## [2.55.0] - 2026-11-18

### Added

- **Contexte de l'organisation : enjeux et parties intéressées** (issue #608, premier lot ; ISO 27001,
  articles 4.1 et 4.2). Nouvelle page dans la rubrique Conformité (`front/contextitem.php`), avec
  l'encadré « À quoi sert cette page ? ».
  - Enjeux internes ou externes (catégorie, effet sur le SMSI) et parties intéressées (type, besoins
    et attentes, exigences retenues), chacun avec une décision (retenu ou non, justifiée), un
    propriétaire et une date de revue. Une partie peut être un fournisseur ou un groupe de GLPI.
  - Liens vers les risques, les obligations et les mesures de la SoA existants, sans recopie : seuls
    les éléments que la personne peut lire sont proposés ou modifiés.
  - Question du changement climatique (amendement de 2024) : l'exigence 4.1 ne peut pas passer à
    « Conforme » sans réponse justifiée. Une première fiche fait passer 4.1 ou 4.2 de « Non
    commencé » à « En cours » ; les fiches de ces exigences et de la revue de direction affichent
    une synthèse du contexte.
  - Rappel au propriétaire 30 jours avant la date de revue (tâche `reviewreminder`, notification
    « Revue du contexte à échéance »). Export CSV ou PDF par la liste de GLPI.
  - Droit général du plugin et entité de la fiche ; désinstallation complète (tables, tâche,
    notification).
- **Vulnérabilités du parc : les firmwares sont rapprochés des CVE** (issue #705). La version
  d'un commutateur, d'un routeur ou d'un pare-feu inventorié par SNMP est rangée par GLPI dans un
  composant firmware, pas dans les logiciels : ces matériels échappaient au suivi.
  - Seconde source du rapprochement : les firmwares (`Item_DeviceFirmware`, désignation et
    version) des matériels réseau, imprimantes, téléphones, périphériques et ordinateurs (BIOS,
    UEFI).
  - Même règle que les logiciels : une désignation de firmware n'est reliée à un produit que par
    un alias déclaré, jamais par ressemblance de nom. La page « Logiciels à surveiller » propose
    aussi les firmwares, signalés par un badge.
  - Version du firmware ramenée à sa forme publiée (préfixe « v » et numéro de build retirés).
    Une version avec un train en lettres (« 15.2(7)E3 ») n'est reconnue que face à la même
    version exacte ; face à une plage, elle reste « version non vérifiable ».
  - La source (logiciel ou firmware) est affichée dans l'onglet CVE d'un incident, dans
    « Vulnérabilités du parc » et dans l'onglet « Vulnérabilités » de l'actif. Les tickets de mise
    à jour lient aussi les matériels concernés par un firmware.
  - Entités et droits inchangés : un utilisateur ne voit et ne compte que les matériels de ses
    entités, d'un type qu'il peut lire dans l'onglet CVE, comme pour les logiciels.

- **Déclaration d'applicabilité : motifs de sélection et mesures compensatoires des exclusions**
  (issue #609, ISO 27001 6.1.3 d).
  - Motifs de sélection à cocher sur chaque mesure, plusieurs possibles : appréciation des risques,
    obligation légale ou réglementaire, exigence contractuelle, partie intéressée, bonne pratique.
    Tant qu'ils ne sont pas renseignés, le formulaire coche ceux déduits des risques liés et des
    obligations du registre rattachées à ces risques ; un risque nouvellement lié coche
    l'appréciation des risques. Les cases restent modifiables.
  - Pour une mesure non applicable ou partiellement applicable : catégorie d'exclusion (activité
    absente, prestataire certifié, hors périmètre), mesures compensatoires liées à d'autres mesures
    de la même SoA (jamais d'une autre entité), description libre et risque résiduel. La
    justification reste obligatoire ; le détail est vidé quand la mesure redevient applicable.
  - Synthèse par thème (applicables, exclues, mises en œuvre, en cours, planifiées) en tête de la
    liste et dans le PDF ; colonnes ajoutées au PDF, à l'export CSV (en lecture seule à l'import)
    et à la recherche.
  - Migration sans perte : colonnes ajoutées vides, justifications et statuts intacts. L'empreinte
    d'une SoA déjà approuvée ne change pas : les nouveaux champs entrent dans la version suivante.
  - La SoA propre à une entité reprend ces champs et relie les mesures compensatoires à ses propres
    mesures. Mêmes droits que la SoA.
- **Processus métier : export de la carte des dépendances en image** (issue #701). Bouton
  « Exporter la carte » au-dessus du graphe de l'onglet « Carte des dépendances », pour présenter
  la carte à la direction ou l'insérer dans un document.
  - Trois formats : PNG, JPEG et SVG (vectoriel, net à toutes les tailles).
  - L'image reprend le graphe tel qu'il est affiché (mêmes nœuds, même disposition, y compris
    après déplacement des nœuds), avec un titre (nom du processus), la date d'export et la légende.
  - Elle ne contient que ce que la personne voit à l'écran : l'image est produite dans le
    navigateur depuis la carte déjà filtrée par les droits et les entités. Comme à l'écran, les
    éléments et processus qu'elle ne peut pas lire ne sont jamais nommés, seulement comptés.
  - Aucune nouvelle page ni aucun droit : sans le droit de la continuité ou pour un processus d'une
    autre entité, ni carte ni bouton.
  - Nom du fichier : « carte-des-dépendances-<processus>-<date> », sans caractère interdit par
    Windows.
- **Matrice des risques 5 x 5 au choix** (issue #706, premier lot). La matrice reste en 4 x 4 par
  défaut : aucune installation ne change sans action de l'administrateur.
  - Dans la configuration, « Taille de la matrice » passe en 5 x 5 (très rare, rare, possible,
    probable, quasi certaine ; négligeable, faible, moyen, élevé, critique) ou revient en 4 x 4.
  - Écran de correspondance en deux étapes (`front/riskscale.php`) : nombre de risques par valeur
    actuelle, nouvelle valeur proposée (celle qui change le moins de niveaux de risque) et
    modifiable, puis effet sur les niveaux initiaux et résiduels et confirmation. Rien n'est
    écrit avant « Appliquer ».
  - Conversion des risques et des risques fournisseurs dans une transaction ; l'historique de
    chaque risque garde l'ancienne et la nouvelle valeur, avec un message de conversion, et le
    journal d'audit du plugin garde la correspondance appliquée. Ni notification, ni signature
    d'acceptation au nom de l'administrateur.
  - Saisie, calcul du score et du niveau, risque résiduel, carte de chaleur, import et export CSV
    du registre suivent la taille choisie. Le niveau de risque garde ses quatre valeurs : appétence,
    indicateurs, contrôles de cohérence et notifications sont inchangés.
  - Une probabilité ou un impact hors de l'échelle configurée (formulaire forgé, valeur de l'autre
    taille) n'est pas enregistré : la valeur actuelle est gardée.
  - Réservé au droit de modifier la configuration du plugin et les registres sensibles. Les
    échelles EBIOS RM et AIPD ne changent pas.

### Fixed

- Traductions : boutons et colonnes restés en français dans les autres langues (« Enregistrer », « Nom », « Statut »,
  « Ajouter », « Supprimer », « Commentaire ») : ces 45 libellés appelaient la traduction sans le domaine du plugin et
  passent par les libellés du cœur de GLPI, traduits dans toutes les langues (#582, signalé par @dmontebello).
- **Tickets de vulnérabilité du parc : les nouvelles machines vulnérables sont liées au ticket
  ouvert** (issue #702, signalée par dmontebello). Le suivi « Plus de machines touchées » était
  ajouté, mais seules les machines présentes à la création restaient dans les éléments du ticket.
  - La tâche planifiée lie désormais au ticket ouvert les machines qui ne le sont pas encore, sans
    doublon, et le suivi indique combien ont été liées.
  - Plafond de 50 éléments liés par ticket, liens ajoutés à la main compris : quand il est atteint,
    le suivi le signale et renvoie à la page Vulnérabilités du parc.
  - Une machine qui n'est plus vulnérable n'est jamais déliée : l'historique et les liens ajoutés à
    la main sont conservés.
  - Seules les machines de l'entité du ticket lui sont liées (entité de la machine relue), à la
    création comme lors des mises à jour, comme le formulaire d'éléments de GLPI. Avant, la tâche
    planifiée pouvait lier au ticket des machines d'autres entités.
  - Ticket résolu ou clos : comportement inchangé, il n'est plus modifié ; si le logiciel reste
    vulnérable au-dessus des seuils, un nouveau ticket est créé.

### Changed

- CI : contrôles de sécurité communs glpi-plugin-security v1.9.0 (charte commune et contrôle des menus bloquants par défaut).

## [2.54.0] - 2026-11-17

### Added

- **Documentation par rôle** (issue #665) : section « Par où commencer ? » en tête des README et
  parcours courts par rôle (administrateur du plugin, RSSI, propriétaire de mesure ou de risque,
  auditeur, direction) dans `docs/ROLES.md` et `docs/ROLES.en.md`, avec les menus et onglets
  actuels (SoA par entité, contrôles de cohérence, preuves de l'inventaire Docker, lien de
  calendrier à jeton dédié) ; pages ajoutées au wiki.
- **Périmètres multiples, second lot : actions de traitement, audits et non-conformités par entité
  GLPI** (issue #536, demande de skreu dans #547).
  - Une **action de traitement** appartient à l'entité de son risque ; elle le suit quand il change
    d'entité. L'ajouter ou la modifier exige le droit de modifier ce risque, entité comprise.
  - Un **audit interne** appartient à une entité (par défaut l'entité active) ; ses mesures auditées
    sont celles de la SoA que suit cette entité. Une **non-conformité** prend l'entité de son audit
    (sinon celle de l'incident de sécurité à son origine) ; quand l'audit change d'entité, ses
    constats le suivent. Colonnes « Entité » et « Sous-entités » dans les recherches, modifiables en
    masse vers une entité de la session.
  - **Équipe, demandes de preuves, accès auditeur** : la personne ajoutée à l'équipe, désignée pour
    fournir une preuve ou invitée comme auditeur doit avoir un profil dans l'entité de l'audit (les
    listes déroulantes ne proposent qu'elles). Un auditeur limité à une entité ne voit rien d'une
    autre, même avec un accès donné avant la mise à jour : espace auditeur, « Mes demandes de
    preuves » et téléchargement des pièces suivent les entités de sa session.
  - **Filtrage partout** : listes, fiches, recherches et leurs exports CSV et PDF, listes déroulantes,
    API, notifications (destinataires choisis dans l'entité de l'élément), cartes du tableau de bord
    (non-conformités ouvertes, actions correctives et actions de traitement en retard, audits par
    statut, risques sans plan de traitement), rapport PDF du programme d'audit, contrôles de
    cohérence (#614), maturité, calendrier de conformité, rapport post-incident et Mon espace GRC.
  - **Vue Périmètres** : nouvelle colonne des non-conformités ouvertes par entité enfant, par gravité
    (les observations ne comptent pas).
  - **À la mise à jour** : chaque action de traitement prend l'entité de son risque ; un audit va dans
    l'entité racine ; une non-conformité prend l'entité de son audit ou de son incident quand elle est
    sans ambiguïté, sinon l'entité racine. Migration rejouable, aucune donnée perdue, un administrateur
    de la racine voit tout. Ni statut, ni gravité, ni responsable, ni droit ne changent. Rangez ensuite
    audits et non-conformités par une modification en masse (colonne « Entité »).
- **Attributs des mesures de l'Annexe A** (issue #610) : les cinq attributs de l'ISO/IEC 27002:2022
  (type de mesure, propriétés de sécurité, concepts de cybersécurité, capacités opérationnelles,
  domaines de sécurité) sont livrés pour les 93 mesures, valeurs seulement, sans texte de la norme.
  Ils sont ajoutés à la mise à jour sans toucher à l'applicabilité, aux états ni aux justifications,
  et restent modifiables sur la fiche de la mesure. La SoA gagne un filtre et une colonne par
  attribut, une « Synthèse par attribut » repliable (mesures applicables, mises en œuvre, taux,
  lien vers la liste filtrée) et trois cartes de tableau de bord (par fonction, par type, par
  propriété) ; la carte « Mise en œuvre par fonction » est ajoutée aux vues Direction et SMSI. Les
  exports CSV et PDF de la SoA reprennent les attributs. Tout suit la SoA de l'entité active (#536).

### Changed

- CI : contrôles de sécurité communs v1.8.2 (scripts communs bien pris à la version appelée).
- **CI** : contrôles des points d'entrée, de la matrice d'accès et des exigences marketplace repris
  par les contrôles communs (glpi-plugin-security v1.8.0, issue parime/glpi-plugin-security#11) ;
  les copies de `.github/scripts/` sont retirées. Les fichiers de réglage restent dans ce dépôt.
- **Traductions** (charte commune, sections 2 et 2 bis, issues #657 et #662) : `locales/grcmanager.pot`
  est versionné (4 104 chaînes, généré par `vendor/bin/extract-locales`), source unique que lira
  Hosted Weblate. Le job « Locale completeness » échoue désormais si ce `.pot` ne correspond plus au
  code, ou si un fichier `.po` est invalide (formats `%s`, `%d` différents de la source), en plus du
  contrôle existant : chaque langue traduit chaque chaîne du `.pot`.
- **Licence** (charte commune, section 1, issues #655, #660 et #661) : identifiant SPDX exact
  `GPL-3.0-or-later` dans `plugin_version_grcmanager()` (au lieu de `GPLv3`), comme `composer.json`
  et `CITATION.cff`. Le bloc de licence de `tools/HEADER` est ajouté en tête des 336 fichiers PHP et
  Twig qui ne l'avaient pas encore (`src/Compat/Base/`, services, gabarits). Commentaires seulement :
  aucun changement de comportement ni de rendu. Le contrôle « Charte commune » passe en bloquant
  (`charter-mode: error`).

## [2.53.0] - 2026-11-16

### Added

- **Périmètres multiples, premier lot : registre des risques et SoA par entité GLPI** (issue #536,
  demande de skreu dans #547). Les risques, les mesures de la Déclaration d'Applicabilité et les
  versions approuvées de la SoA appartiennent désormais à une entité GLPI, avec l'option « sous-entités ».
  Les droits d'entité standards de GLPI s'appliquent partout : listes, recherches, fiches, listes
  déroulantes, API, notifications, cartes du tableau de bord, exports CSV et PDF, contrôles de
  cohérence (#614), Mon espace GRC. Un profil limité à une filiale ne voit ni ne modifie jamais un
  risque, une mesure, une version de SoA ou un export d'une autre filiale ; une création forcée dans
  une autre entité est refusée.
  - **Une SoA par entité** : la SoA commune (93 mesures de l'Annexe A) reste dans l'entité racine,
    lisible des sous-entités. Depuis la liste des mesures, une entité peut **créer sa propre SoA** :
    ses 93 mesures reprennent l'applicabilité et la justification de la SoA qu'elle suivait, chaque
    mesure reste à revoir et à mettre en œuvre. L'entité et ses sous-entités suivent alors cette SoA
    (export, rapport PDF, approbation par la direction, numérotation des versions, empreinte,
    évaluation par référentiel, score de maturité). Une entité sans SoA propre lit celle de son
    parent sans pouvoir la modifier ni la soumettre à approbation.
  - **Vue « Périmètres »** du tableau de bord, dans une entité qui a des sous-entités : pour l'entité
    et chacune de ses entités enfants (sous-entités comprises), SoA suivie, taux de mise en œuvre,
    dernière version approuvée et risques ouverts par niveau.
  - Fiche du risque : entité et sous-entités dans l'en-tête, comme les objets de GLPI ; colonnes
    « Entité » et « Sous-entités » dans la recherche, modifiables en masse vers une entité de la
    session. Un risque proposé depuis un processus métier, un traitement (AIPD) ou l'analyse d'impact
    naît dans l'entité de cet objet.

### Changed

- **Migration** (issue #536) : les risques, les mesures et les versions de la SoA existants sont
  rattachés à l'entité racine. La SoA et ses versions restent visibles des sous-entités, comme avant ;
  les risques sont dans la seule entité racine. Un administrateur de la racine voit tout ; pour
  ouvrir un risque à une filiale, déplacez-le dans son entité (modification en masse, colonne
  « Entité ») ou cochez « Sous-entités ». La migration peut être rejouée sans effet.
- Un profil limité à une sous-entité qui suit la SoA de la racine la lit sans la modifier : donnez-lui
  sa propre SoA, ou des droits sur l'entité racine.
- Les audits, non-conformités et actions de traitement suivent dans un second lot (#536).

## [2.52.0] - 2026-11-16

### Added

- **Preuves de l'inventaire Docker** ([parime/glpi-docker-inventory#10](https://github.com/parime/glpi-docker-inventory/issues/10),
  conception #179) : nouvelle source de preuves facultative, active seulement si le plugin
  Inventaire Docker (version avec son API de lecture) est installé et activé. Sur la fiche des
  mesures : A.5.9 (services, stacks et nœuds inventoriés, dernier import réussi de chaque connexion,
  signalé s'il date de plus de 48 heures), A.8.8 (écarts de version correctif, mineure et majeure ;
  vulnérabilités des images Harbor par gravité), A.8.9 (image, tag, empreinte, réplicas et ports
  des services ; part des images venant d'un registre maîtrisé) et A.8.32 (changements de version
  des 90 derniers jours). Les images déployées avec des vulnérabilités critiques ou hautes
  rejoignent la page des vulnérabilités du parc. Lecture seule par l'API du plugin : on ne voit que
  ce que l'on voit dans l'inventaire Docker (droit de lecture des services, entités actives),
  chaque ligne étant revérifiée ; aucun ticket, statut ni droit modifié. Sans le plugin, rien ne
  change et aucune erreur n'apparaît.

### Changed

- CI : contrôles de sécurité communs v1.7.1 (exceptions de menus de la charte, correction du jeu de données du contrôle de désinstallation).

## [2.51.0] - 2026-11-15

### Security

- **Appels HTTP sortants : point de passage unique et durci** (issue #658) : NVD, CISA KEV, EPSS,
  flux du CERT-FR, Have I Been Pwned et vérification de la dernière version passent tous par
  `Compat\Http::send()`. Client HTTP du cœur avec le contexte du plugin en GLPI 12 (un administrateur
  peut autoriser un réseau privé en ajoutant `GlpiPlugin\Grcmanager\Menu` à
  `GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS`),
  `Toolbox::getGuzzleClient()` en GLPI 11 ; délai d'expiration total ; redirections jamais suivies
  (une réponse 3xx est un échec) ; http et https seulement ; adresses internes refusées (boucle locale,
  réseaux privés, lien local dont 169.254.169.254, IPv4 dans IPv6, écritures numériques), sauf
  autorisation d'un administrateur de GLPI dans la page de configuration (carte « Connexions
  sortantes ») ; connexion épinglée sur l'adresse contrôlée ; jetons GLPI (session, application,
  cookie) jamais transmis.

### Changed

- Couche de compatibilité renommée `src/Compatibility` en `src/Compat` (charte commune, issue #658).
  L'ancien espace de noms `GlpiPlugin\Grcmanager\Compatibility\` reste utilisable le temps d'une
  version (alias). Les classes ITIL des incidents de sécurité restent dans `inc/` (voir TECH_DEBT.md).

- **Menus et réglages : charte commune, exception « outil métier complet »** (issue #656) : le
  secteur « GRC & Conformité » est déclaré dans `.glpi-security-exceptions`
  (`menus-secteur-metier`) ; l'entrée Assistance > Incidents de sécurité est gardée et justifiée
  (objet ITIL, à côté des tickets, problèmes et changements). Le groupe Direction de l'appétence au
  risque se choisit désormais dans la page de configuration du plugin (carte « Appétence et
  tolérance au risque ») ; la page de l'appétence l'affiche avec un lien vers ce réglage. Plus aucun
  réglage hors de la page de configuration.

## [2.50.0] - 2026-11-15

### Added

- **Contrôles de cohérence du SMSI avant un audit** (issue #614) : nouvelle page « Contrôles de
  cohérence » dans la rubrique Tableau de bord (aucune nouvelle entrée de menu). 22 règles regroupées
  par domaine du SMSI (politiques 5.2/7.5, appréciation des risques 6.1.2/8.2, traitement des risques
  et SoA 6.1.3/8.3, preuves et surveillance 9.1, audit interne 9.2, revue de direction 9.3,
  non-conformités 10.2, fonctionnement de l'Annexe A), chacune avec sa gravité (haute, moyenne,
  basse), sa clause, un « comment corriger » et le lien vers chaque fiche à corriger : risque ouvert
  sans propriétaire, revue de risque dépassée ou absente, risque élevé sans décision de traitement,
  risque élevé accepté sans acceptation signée, mesure exclue mal justifiée, mesure applicable liée à
  aucun risque, SoA non approuvée dans sa version actuelle, action de traitement en retard, dérogation
  validée échue, mesure mise en œuvre sans preuve valide ni test depuis 12 mois, preuve expirée encore
  rattachée, pas d'audit interne ni de revue de direction depuis 12 mois, non-conformité close sans
  action corrective ou en retard, risque fournisseur à revoir, processus métier sans RTO, AIPD requise
  non faite, obligation de conformité à revoir, campagne de revue des accès en retard. Score de
  cohérence pondéré par la gravité, écarts par gravité, filtres (domaine, gravité, règle), évolution
  par règle et tendance mensuelle (résumé du mois enregistré par personne et entité, sans aucun
  élément), export CSV et rapport PDF de préparation à l'audit, carte « Écarts de cohérence du SMSI »
  sur le tableau de bord « Vue d'ensemble ISMS ». Règles activables une par une et seuils modifiables
  (tolérance en jours, période en mois, longueur minimale d'une justification, niveau de risque) dans
  la configuration du plugin. Calcul à la demande, sans tâche planifiée, en lecture seule : rien n'est
  corrigé ni changé de statut. Une règle n'est évaluée que si la personne peut lire les éléments
  concernés (registres sensibles, continuité et RGPD compris), dans ses entités, et chaque élément
  listé est vérifié un par un.

### Changed

- CI : le contrôle « Sécurité commune » ne tourne plus sur chaque push de branche de travail, seulement sur les PR et les branches principales (moins d'exécutions en double et de notifications d'échec).
- Traductions collaboratives sur Hosted Weblate : section « Traductions » des README avec le badge
  d'avancement et le lien pour contribuer.
- Documentation : lien vers la charte commune des plugins ([CHARTE.md](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md))
  dans `AGENTS.md` et les README ; contrôles de sécurité communs v1.7.0 (charte commune et
  menus, en avertissement).

### Security

- **Lien d'abonnement au calendrier protégé** (issue #664) : le lien iCal ne porte plus le jeton
  personnel GLPI (qui ouvre aussi l'API) mais un jeton dédié au calendrier : aléatoire (32 octets),
  conservé seulement sous forme d'empreinte SHA-256, comparé en temps constant, en lecture seule sur
  le seul flux du calendrier, avec les droits et les entités de son propriétaire. Il expire (durée
  réglable dans la configuration du plugin, 365 jours par défaut pour qu'un agenda abonné tienne un
  an sans intervention) et chacun le crée, le régénère ou le révoque depuis le calendrier ; le lien
  complet n'est montré qu'une fois. **Les anciens liens (jeton personnel) sont refusés** : chaque
  utilisateur abonné doit créer un nouveau lien depuis « Calendrier de conformité », bouton
  « S'abonner ».

## [2.49.0] - 2026-11-15

### Added

- **Approbation des politiques de sécurité par la direction** (issue #611, ISO 27001 A.5.1) : circuit
  à activer dans la configuration (désactivé par défaut, rien ne change sans cela). Approbateurs
  désignés par défaut (personnes, groupes) et règle de validation (tous, ou un nombre minimal
  d'approbations), remplaçables politique par politique dans le nouvel onglet « Approbation ». La
  demande fige la version : PDF daté de la politique (contenu, documents joints et leurs empreintes)
  conservé dans les documents GLPI, empreinte SHA-256 du fichier et du contenu ; les approbateurs sont
  prévenus. Chacun approuve ou refuse (commentaire obligatoire) depuis « Mon espace GRC » ou la page
  d'approbation, sans droit sur le plugin ; un refus refuse la version, la politique reste en
  brouillon. La politique ne passe « Approuvée » qu'une fois la règle atteinte, à la date de la
  dernière approbation ; le statut « Approuvée » et la date ne se saisissent plus à la main. Le
  contenu (titre, version, description) est figé pendant l'approbation et après : retirer la demande,
  ou préparer une nouvelle version explicitement (retour en brouillon, la version approuvée reste
  dans l'historique). Historique des versions et des décisions exportable en PDF, procès-verbal
  archivé comme preuve sur la politique et sur la mesure A.5.1 (document réservé), modifications du
  contenu détectées par l'empreinte. Deux notifications modifiables (demande aux approbateurs,
  décision au rédacteur et au responsable). La campagne de prise de connaissance ne part qu'à
  l'approbation de la nouvelle version. Les politiques déjà approuvées restent approuvées, marquées
  « approuvées avant le circuit », sans empreinte. Actions tracées dans le journal du module.

### Fixed

- Approbation de la SoA : quand plusieurs approbateurs étaient choisis, seul le dernier était
  enregistré (la liste multiple n'était pas envoyée comme un tableau). Tous les approbateurs
  choisis reçoivent désormais la demande (issue #648).

## [2.48.0] - 2026-11-15

## [2.47.0] - 2026-11-15

### Added

- **Délais de correction des vulnérabilités du parc** (issue #601, ISO 27001 A.8.8, NIS2) : politique
  désactivée par défaut, réglée dans la configuration (section NVD) avec un délai par niveau, proposé
  et modifiable : exploitée activement (CISA KEV) 7 jours, critique 15, élevée 30, moyenne 90 (ou
  score inconnu), faible 180 ; délai réduit (50 % par défaut) quand une machine touchée porte une
  classification C/I/D élevée. Date de première détection conservée pour chaque couple CVE et logiciel,
  même quand NVD est interrogé de nouveau ; une CVE dont le niveau s'aggrave (entrée au catalogue KEV)
  suit le délai du nouveau niveau à partir de ce jour, sans jamais reculer l'échéance connue ; une
  vulnérabilité qui disparaît du parc est corrigée ce jour-là, et si elle réapparaît dans les 30 jours
  la correction est annulée (disparition passagère), au-delà le délai repart (nouvelle exposition, la
  première détection reste). États « dans les délais », « échéance proche », « en retard »,
  « corrigée ». Une dérogation validée peut couvrir des CVE (nouveau champ du formulaire, et lien
  « Demander une dérogation » sur une vulnérabilité en retard) : tant qu'elle court, l'échéance devient
  sa date de fin ; échue, la vulnérabilité redevient en retard. Indicateurs sur la page des
  vulnérabilités du parc (part dans les délais, part corrigée dans les délais sur 90 jours et tendance
  par rapport aux 90 jours précédents, retards et leur ancienneté, délai moyen de correction, tableau
  par niveau, filtre « En retard »), cinq cartes de tableau de bord (dont la tendance mensuelle,
  ajoutées au tableau de bord « Vue d'ensemble du SMSI ») sous les droits de la page, section du
  rapport par e-mail (balise `##vulndigest.remediation##` ajoutée aux modèles existants) et échéance de
  chaque ligne, échéance dans le ticket de mise à jour. Rien n'est modifié automatiquement : ni la
  priorité ni le statut des tickets, ni les dérogations.

## [2.46.0] - 2026-11-14

### Added

- **Import CSV d'un registre des risques existant** (issue #602, ISO 27001 6.1.2 et 8.2) : bouton
  « Import / export CSV » sur la liste des risques, réservé au droit « Registres sensibles ». Modèle
  téléchargeable (trois risques fictifs) ; fichier UTF-8 ou Windows-1252, séparateur « ; » ou « , »,
  en-têtes et valeurs en français ou en anglais, notes chiffrées sur une échelle de 1 à 3, 4, 5 ou 10
  ramenées aux 4 niveaux de la matrice. Analyse à blanc avant tout enregistrement : risques à ajouter,
  à mettre à jour (ancienne et nouvelle valeur), inchangés, et lignes rejetées avec leur numéro et leur
  motif (référence manquante ou en double, valeur inconnue, propriétaire ou actif introuvable ou
  ambigu, mesure de l'Annexe A inconnue, date invalide, clôture sans plan de traitement, droit
  manquant). Propriétaires rapprochés par identifiant, adresse e-mail ou nom, actifs par nom ou numéro
  d'inventaire, dans les entités de la session ; rien n'est créé hors des risques. Réimport sans
  doublon grâce à la nouvelle **référence externe** du risque (migration, champ du formulaire, colonne
  de recherche) ; une cellule vide ou une colonne absente garde la valeur enregistrée, le statut ne
  change que si le fichier le donne (signalé dans l'aperçu), le niveau reste calculé par la matrice.
  Import tracé dans le journal du module et le journal des événements de GLPI.
- **Export CSV du registre des risques** au format de l'import (aller-retour avec le tableur), niveaux
  calculés en fin de ligne, cellules neutralisées contre les formules, export tracé.
- **Délais de notification DORA et CRA des incidents de sécurité** (issue #600), à côté de NIS2 et du
  RGPD. Case « Incident TIC majeur (DORA) », visible quand le référentiel DORA est activé, avec la date
  de classification : notification initiale 4 h après la classification et 24 h au plus après la
  détection (4 h depuis une classification plus tardive), rapport intermédiaire 72 h après la
  notification initiale, rapport final un mois après le rapport intermédiaire (règlement délégué (UE)
  2025/301, article 5). « Signalement CRA » (vulnérabilité activement exploitée ou incident grave, avec
  le produit concerné), visible quand la nouvelle option de la configuration du module est activée :
  alerte précoce 24 h, notification 72 h, rapport final 14 jours après la mesure corrective
  (vulnérabilité, « en attente » tant qu'elle n'est pas datée) ou un mois après la notification
  (incident) (règlement (UE) 2024/2847, article 14, applicable depuis le 11 septembre 2026 ; « non
  applicable » pour un incident détecté avant). Mêmes badges, bandeaux, alertes « proche » et
  « en retard » de la tâche planifiée et dates « notifié le » que NIS2 ; échéances dans le tableau
  de bord, dans « Mon espace GRC » (incidents dont la personne est chargée) et dans le rapport
  post-incident, qui liste toutes les notifications, tenues ou non. Nouvelles colonnes de recherche.
  Rien n'est envoyé à une autorité ni changé sur l'incident ; sans case cochée, rien ne change.

## [2.45.0] - 2026-11-14

### Added

- **Registre des violations de données personnelles** (issue #620, RGPD article 33.5) : page
  « Registre des violations » (rubrique Conformité) réservée au droit « Protection des données
  personnelles ». Chaque violation est documentée, notifiée ou non : prise de connaissance et début,
  faits, nature (confidentialité, intégrité, disponibilité), traitements concernés (registre des
  traitements), catégories et nombre approximatif de personnes et d'enregistrements, conséquences
  probables, risque, mesures prises et envisagées, avis du DPO. Délai de 72 h calculé depuis la prise de
  connaissance (article 33.1), avec badge et heures restantes. Décision de notification motivée : une
  violation non notifiée exige sa justification, une notification au-delà de 72 h exige les motifs du
  retard, une notification ne peut précéder la prise de connaissance ; information des personnes
  (article 34) : informées (date, moyen) ou non, avec justification. Points d'attention non bloquants
  (nature, nombres, risque non évalué, non notifiée malgré un risque, risque élevé sans décision
  d'information). Export PDF ou CSV pour l'autorité de contrôle (exports tracés, cellules neutralisées).
  Pièces jointes réservées aux lecteurs du registre (registre des documents restreints).
- **Lien avec les incidents de sécurité** : onglet « Violation de données personnelles » sur l'incident
  qualifié de violation, avec la fiche du registre ou le bouton « Inscrire cette violation au registre »
  (formulaire prérempli : titre, date d'ouverture, nature, traitements liés, notification déjà saisie ;
  rien n'est enregistré sans validation, l'incident n'est jamais modifié). Même lien dans la section
  « Notifications réglementaires » et sur l'étape « Inscrire la violation au registre » du plan de
  remédiation. Une décision motivée de ne pas notifier, inscrite au registre, retire l'échéance RGPD des
  bandeaux, des alertes et du tableau de bord (statut « Non notifiée (décision consignée) »).

## [2.44.0] - 2026-11-14

### Added

- **Registre d'informations DORA des prestataires TIC** (issue #540, DORA article 28, paragraphe 3 ;
  règlement d'exécution (UE) 2024/2956) : visible seulement si le référentiel DORA est activé.
  Registre construit depuis les objets de GLPI, sans les dupliquer : contrats (numéro, dates, durée,
  préavis, coûts des douze derniers mois), fournisseurs (nom, pays, numéro d'immatriculation s'il
  est un LEI) et processus métier du plugin (nom, RTO, RPO, date et impact de la BIA). Seuls les
  champs propres à DORA se saisissent, dans un nouvel onglet « Registre DORA » du contrat (type
  d'accord, types de services S01 à S19, préavis, droit applicable, pays de fourniture, lieux de
  stockage et de traitement, sensibilité des données, dépendance, substituabilité, réinternalisation,
  plan de sortie, prestataires de remplacement, fonctions soutenues avec les processus qui dépendent
  du fournisseur proposés, chaîne de sous-traitance avec rangs calculés), du fournisseur (code LEI,
  EUID ou national, type de personne, pays du siège, entreprise mère ultime) et du processus métier
  (« Fonction DORA » : critique ou importante, avec une suggestion tirée de la BIA, activité agréée,
  raisons, date d'évaluation). Page « Registre DORA » (rubrique Conformité) : entité financière qui
  tient le registre (LEI vérifié, type, autorité compétente, total du bilan), taux de complétude et
  champs obligatoires manquants ou invalides avant l'export (y compris ceux exigés quand une
  fonction critique ou importante est soutenue), chacun avec un lien vers la fiche à compléter,
  liste des accords et contrats de prestataires TIC pas encore au registre. Export à la demande et
  tracé : un CSV par modèle B_01.01 à B_99.01 (codes officiels des colonnes, UTF-8, virgule) ou tous
  dans une archive, comme les tableaux d'un paquet xBRL-CSV ; succursales, accords intragroupe,
  définitions de B_99.01, codes de la taxonomie de l'EBA et fichiers du paquet restent à compléter
  par l'outil de déclaration (voir le README). Aucun contrat, fournisseur ou processus n'est modifié ;
  modifications historisées sur la fiche concernée. Traductions (fr, de, es, it, pl, pt_BR).

### Changed

- Fichiers de citation et d'attribution : `CITATION.cff`, `NOTICE`, `AGENTS.md` (consignes de licence
  pour les assistants de code) et section « Réutilisation et citation » des README.

## [2.43.0] - 2026-11-14

### Added

- **Demandes de preuves d'un audit et accès de l'auditeur en lecture** (issue #538, clause 9.2) :
  sur un audit, nouvel onglet « Demandes de preuves » qui remplace le suivi par courriel de la liste
  de pièces remise par l'auditeur. Chaque demande vise une mesure (celles du périmètre de l'audit
  sont proposées) ou une exigence libre, est confiée à une personne avec une échéance, et suit le
  cycle « à fournir », « soumise », « à compléter » (avec un motif obligatoire) et « acceptée ».
  La liste se saisit une à une ou s'importe d'un fichier CSV (colonnes en français ou en anglais,
  lignes invalides signalées avec leur numéro). Avancement en pourcentage dans l'onglet et dans le
  rapport d'audit archivé. La personne désignée, même sans aucun droit sur le plugin, fournit les
  pièces depuis la nouvelle page « Mes demandes de preuves » (lien dans « Mon espace GRC ») : dépôt
  d'un fichier (types et taille de GLPI, type réel vérifié), qui devient un document de l'audit
  réservé à son équipe, ou preuve existante de la mesure qu'elle peut lire, puis soumission.
  Notifications multilingues à la demande, à la soumission et au renvoi « à compléter » ; relance
  une semaine avant l'échéance puis chaque semaine de retard (tâche « auditevidencereminder ») ou à
  la demande, sans jamais changer un statut, une échéance ou une attribution. Accès en lecture d'un
  auditeur interne ou externe à un seul audit, jusqu'à une date de fin (un an au plus), révocable :
  son « Espace auditeur » (interface standard ou simplifiée, aucun droit sur le plugin requis)
  montre les mesures, l'avancement, les seules demandes déjà soumises avec leurs seules pièces
  soumises, et les constats ; jamais les pièces en préparation, les documents de travail ni les
  notes de l'audit. Chaque téléchargement est historisé dans l'onglet « Accès aux documents » et la
  dernière visite de l'auditeur est affichée.

## [2.42.0] - 2026-11-14

### Added

- **Prise de connaissance des politiques de sécurité** (issue #535, A.5.1 et A.6.3) : sur une
  politique, nouvel onglet « Prise de connaissance » pour définir son public cible (groupes, profils,
  entités avec ou sans sous-entités, réunis) et un délai de réponse (30 jours par défaut). Une fois
  la politique approuvée, le responsable lance la campagne de la version en cours : le public est
  figé (comptes actifs) et prévenu par une notification multilingue « Politique de sécurité à
  lire ». Chacun lit le document de la politique (téléchargement réservé à son public, historisé)
  et confirme depuis l'onglet « Politiques à lire » de ses préférences ou depuis « Mon espace
  GRC », sans aucun droit sur le plugin. Taux de prise de connaissance de la politique et par
  entité, retardataires, liste des retardataires en CSV et rapport en PDF ; les retardataires sont
  relancés une fois par semaine par une notification (tâche « policyacknowledgementreminder ») ou à
  la demande, sans autre conséquence. Une nouvelle version d'une politique déjà diffusée relance
  automatiquement une campagne, la précédente restant en historique. À la clôture, le rapport (taux
  et retardataires) est archivé comme preuve sur la mesure A.5.1 et sur la politique, lisible par
  qui lit les politiques. La charte informatique reste signée par les campagnes d'assetsign.

## [2.41.0] - 2026-11-13

### Added

- **Vulnérabilités du parc : liens vers l'inventaire** (issue #580) : le nom du logiciel ouvre sa fiche
  dans l'inventaire (un lien par logiciel quand plusieurs sont regroupés sous le même produit), et
  chaque version vulnérable ouvre directement la liste des ordinateurs qui l'ont installée. Seuls les
  logiciels visibles par l'utilisateur (droit de lecture, entités actives) sont liés.
- **Référentiels personnalisés** (issue #537) : import d'un référentiel absent du plugin (exigences
  de sécurité d'un groupe, référentiel sectoriel ou contractuel, plan d'assurance sécurité d'un
  client) depuis un fichier CSV (code, thème, intitulé, description, mesures de l'Annexe A ; UTF-8
  avec ou sans BOM, séparateur « ; » ou « , », fichier Excel accepté). Modèle téléchargeable ;
  analyse avant tout enregistrement avec le rapport des lignes rejetées (numéro de ligne et raison :
  code ou intitulé absent, code en double, mesure de l'Annexe A inconnue) et l'aperçu des
  changements. Activable comme les référentiels intégrés (désactivé à l'import) : carte
  Référentiels, badges sur les mesures, taux dans les tableaux de bord et l'évaluation par
  référentiel, calculés sur les mesures de l'Annexe A citées. Auto-évaluation de chaque exigence
  (statut et commentaire). Réimport d'une nouvelle version rapproché par code : exigences ajoutées,
  modifiées, rétablies, et celles absentes du fichier marquées retirées, jamais supprimées ; statuts
  et commentaires conservés.
- **Référentiels en italien** (issue #582) : NIS2 en italien (intitulés officiels des articles 20,
  21 et 23 et mesures de l'article 21 §2 d'après la version italienne consolidée de la directive
  (UE) 2022/2555 sur EUR-Lex, articles 20 et 23 résumés par ce projet), intitulés officiels
  italiens des articles de DORA, intitulés, rôles et obligations de l'AI Act en italien.

### Changed

- **Modèles de notification multilingues** (issue #582) : les 23 modèles du plugin n'avaient
  qu'une traduction par défaut, en français, reçue par tous les destinataires. Ils ont maintenant
  une traduction par défaut en anglais, comme les modèles de GLPI, et une traduction en français
  (fr_FR, fr_BE, fr_CA), italien, allemand, espagnol, polonais et portugais du Brésil : chaque
  destinataire reçoit le modèle de sa langue. À la mise à jour, une traduction française d'origine
  est remplacée par l'anglais et les langues manquantes sont ajoutées ; une traduction modifiée par
  l'administrateur n'est jamais changée (et aucune traduction française n'est ajoutée par-dessus un
  texte par défaut modifié). Les noms des modèles, qui n'existent qu'en une langue dans GLPI,
  suivent la langue par défaut de l'instance ; un nom modifié est conservé.
- **Langue des référentiels** (issue #582) : chaque texte s'affiche dans la langue de
  l'utilisateur si le référentiel l'a, sinon en anglais, sinon en français (avant : français pour
  une langue fr_*, anglais sinon). Un utilisateur italien lit NIS2 en italien et les autres
  référentiels en anglais.
- Les messages des tâches automatiques dans le journal des actions automatiques (rappels, revues,
  CVE rafraîchies, score de maturité) sont traduits au lieu d'être écrits en français.

### Fixed

- L'en-tête « Intitulé » de la table de l'Annexe A (page Référentiels et rapport PDF de la SoA)
  restait en français dans toutes les langues (issue #582).

## [2.40.0] - 2026-11-08

### Added

- **AI Act** (règlement (UE) 2024/1689, issue #379) : référentiel optionnel, désactivé par défaut,
  établi sur la version consolidée du 27/07/2026 qui intègre le règlement (UE) 2026/1744 (omnibus
  numérique : article 4 assoupli, obligations des systèmes à haut risque de l'annexe III reportées
  au 2/12/2027, nouvelles interdictions au 2/12/2026). Seize articles regroupés par rôle (toute
  organisation, déployeurs, fournisseurs), intitulé officiel, obligation résumée et date
  d'application ; carte Référentiels avec la source EUR-Lex, badges « AI Act Art. n » sur les
  mesures, taux dans les tableaux de bord et l'évaluation par référentiel.
- **HDS v2.0** (Hébergeur de données de santé, issue #379) : référentiel optionnel, désactivé par
  défaut. Les 31 exigences du référentiel de certification de l'ANS (arrêté du 26/04/2024) par
  chapitre (SMSI, contrat avec le client, souveraineté des données), résumées par ce projet et
  reliées à l'Annexe A ISO 27001 ; le projet de v2.1 (exigence 23 détaillée en 23-1 à 23-3) est
  signalé. Carte Référentiels, badges « HDS EXI n » sur les mesures, taux dans les tableaux de bord
  et l'évaluation par référentiel.
- **Mon espace GRC** (issue #539) : une page personnelle, en lecture seule, avec tout ce qui attend
  l'utilisateur connecté, triée par échéance, les retards surlignés en rouge et un lien vers chaque
  élément : risques à revoir et actions de traitement, tests d'efficacité des mesures, preuves à
  renouveler, non-conformités, revues périodiques, lignes de revue des accès à décider, politiques à
  revoir, formations à suivre ou à renouveler, risques fournisseurs et obligations à revoir,
  versions de la SoA à approuver, demandes RGPD, audits, objectifs et événements du calendrier. Les
  tâches ouvertes sont toujours listées, les échéances périodiques 30 jours avant leur date. Entrée
  du menu avec le nombre d'éléments en attente, et deux cartes de tableau de bord. Chaque source
  respecte les droits de l'utilisateur (registres sensibles compris) ; une session suffit pour les
  revues d'accès, les formations et les approbations de la SoA, comme leurs pages personnelles.

## [2.39.0] - 2026-11-08

### Added

- **Pont Wazuh, alertes sur les risques** (issue #368) : sur la fiche d'un risque, les dix alertes
  Wazuh les plus récentes (30 jours) des ordinateurs liés au risque, avec leur niveau et la règle
  déclenchée. Lecture seule, limitée aux ordinateurs visibles de l'utilisateur, section absente
  sans le plugin Wazuh.

## [2.38.0] - 2026-11-08

### Added

- **Pont Wazuh, vulnérabilités** (issue #368) : dans « Vulnérabilités du parc », une CVE déjà
  trouvée par la veille des logiciels affiche aussi le nombre d'ordinateurs où les agents Wazuh la
  voient, et une carte « Détectées par Wazuh seulement » liste les autres (paquets, ordinateurs,
  score, signaux KEV et EPSS déjà connus), une ligne par CVE. Lecture seule, carte absente sans le
  plugin Wazuh.

## [2.37.0] - 2026-11-08

### Added

- **Pont optionnel avec le plugin Wazuh, premier lot** (issue #368) : sur les mesures A.8.16
  (surveillance) et A.8.7 (protection contre les logiciels malveillants), nombre d'agents Wazuh
  actifs et part des ordinateurs couverts par un agent actif, lus en direct. Nouvelle carte de
  tableau de bord « Ordinateurs couverts par Wazuh (%) », proposée seulement quand le plugin Wazuh
  est actif. Lecture seule, tolérante aux variations de schéma du plugin (bêta) : si une table ou
  une colonne manque, rien n'est affiché.

## [2.36.0] - 2026-11-08

### Added

- **Évaluation par référentiel** (issue #379), dans Tableau de bord : pour chaque référentiel
  activé, nombre de mesures applicables, taux de mise en œuvre, taux de preuve (au moins un
  document non expiré rattaché à la mesure) et score des mesures à la fois mises en œuvre et
  prouvées. Les écarts de chaque référentiel mènent à la mesure à compléter. Lecture seule.

## [2.35.0] - 2026-11-08

### Added

- **SOC 2 (Trust Services Criteria 2017)** (issue #379) : référentiel optionnel, désactivé par
  défaut. Critères communs CC1 à CC9 et critères complémentaires (A1, C1, PI1, vie privée P1 à P8)
  résumés par le projet sans le texte de l'AICPA. Carte dans Référentiels avec liens vers les
  modules qui produisent les preuves, badges « SOC 2 » sur les mesures et taux dans les tableaux de
  bord.

## [2.34.0] - 2026-11-08

### Added

- **Cartes de paiement PCI DSS v4.0.1** (issue #379) : référentiel optionnel, désactivé par défaut.
  Les douze exigences principales résumées par le projet sans le texte du standard et rassemblées
  en six objectifs. Carte dans Référentiels avec liens vers les modules qui y répondent (flux
  réseau, hygiène des comptes, vulnérabilités, revues des accès, politiques, formations,
  fournisseurs, risques, incidents), badges « PCI DSS » sur les mesures et taux dans les tableaux
  de bord.

### Changed

- ISO 22301 : l'analyse d'impact (8.2), le contexte (4.1) et l'amélioration (10.1) renvoient aussi
  vers l'analyse d'impact d'une panne (points de défaillance uniques), les processus métier et les
  non-conformités.

## [2.33.0] - 2026-11-07

### Added

- **Management de l'IA ISO/IEC 42001:2023** (issue #379) : référentiel optionnel, désactivé par
  défaut. Les neuf groupes de mesures de l'Annexe A (A.2 à A.10), résumés par le projet sans le
  texte de la norme et rassemblés en trois thèmes. Carte dans Référentiels avec liens vers les
  modules qui y répondent (catalogue des risques types d'IA, AIPD, registre, incidents,
  fournisseurs), badges « ISO 42001 » sur les mesures et taux de conformité dans les tableaux de
  bord.

### Changed

- Les cartes ISO 27701, ISO 22301 et ISO 42001 de la page Référentiels partagent un même gabarit
  Twig et un même constructeur.

## [2.32.0] - 2026-11-07

### Added

- **Continuité d'activité ISO 22301:2019** (issue #379) : référentiel optionnel, désactivé par
  défaut. Quinze exigences principales des articles 4 à 10 résumées par le projet, sans le texte de
  la norme. Carte dans Référentiels avec liens vers les modules qui y répondent (risques, exercices
  de crise, incidents, fournisseurs, audits, revue de direction), badges « ISO 22301 » sur les
  mesures et taux de conformité dans les tableaux de bord.

## [2.31.0] - 2026-11-07

### Added

- **Vie privée ISO/IEC 27701:2025** (issue #379) : référentiel optionnel, désactivé par défaut.
  Objectifs de l'Annexe A par rôle (A.1 responsable de traitement, A.2 sous-traitant, A.3 sécurité
  commune) résumés par le projet, sans le texte de la norme. Carte dans Référentiels avec liens vers
  les modules RGPD qui y répondent (registre, AIPD, demandes des personnes, incidents, fournisseurs),
  badges « ISO 27701 » sur les mesures et taux de conformité dans les tableaux de bord.

### Fixed

- Référentiel DORA : la documentation annonçait les articles 5 à 30, le catalogue va jusqu'à
  l'article 45 (partage d'informations).

## [2.30.0] - 2026-11-06

### Added

- **Référentiel DORA** (règlement (UE) 2022/2554, issue #379) : optionnel, désactivé par défaut (y
  compris sur les installations existantes) et activable dans la configuration des référentiels.
  Exigences de 19 articles clés (5 à 45) résumées par le projet et reliées à l'Annexe A, carte dans
  Référentiels avec la source EUR-Lex, badges « DORA » sur les mesures concernées et taux de
  conformité DORA dans les tableaux de bord.

## [2.29.0] - 2026-11-06

### Added

- **Nouvelles sources des indicateurs de risque (KRI)** (issue #378) : vulnérabilités exploitées du parc
  (CISA KEV), actions correctives en retard, tests d'efficacité des mesures en retard et revues
  périodiques en retard. Chacune demande le droit de lecture du registre mesuré ; la mesure reprend le
  calcul déjà affiché sur l'écran correspondant.

## [2.28.0] - 2026-11-06

### Added

- **Risque résiduel** (issue #378) : probabilité et impact après traitement sur chaque risque, niveau
  résiduel calculé avec la même matrice. Une fois évalué, c'est le risque résiduel qui est comparé à
  l'appétence et à la tolérance (fiche, page Appétence, indicateur « risques au-delà de la tolérance »,
  signature de la direction) ; sinon le risque initial, comme avant. La fiche indique lequel est retenu.
  Colonnes de recherche « Probabilité / Impact / Niveau de risque résiduel ».

## [2.27.0] - 2026-11-06

### Added

- **Acceptation des risques par la direction** (issue #378) : un groupe « Direction » se choisit sur la
  page Appétence au risque. Au-delà de la tolérance d'une catégorie, seul un de ses membres peut
  accepter un risque ; les autres doivent choisir un traitement. Les acceptations et les appétences
  approuvées par un membre de la direction portent la mention « Direction ». Un risque réévalué au-delà
  de la tolérance après une acceptation hors direction est signalé « à faire signer par la direction ».
  Sans groupe Direction, rien ne change.

## [2.26.0] - 2026-11-06

### Added

- **Rapport des vulnérabilités du parc par e-mail** (issue #485), à fréquence réglable (tous les jours,
  toutes les semaines, tous les mois ; désactivé par défaut) : vulnérabilités exploitées (CISA KEV),
  probablement exploitées (EPSS), critiques et élevées, machines exposées, nouveautés depuis le
  rapport précédent. L'objet donne l'urgence d'un coup d'œil, par exemple « [URGENT] 2
  vulnérabilités exploitées activement, 14 machines exposées ». Envoyé au groupe RSSI, seulement aux
  destinataires qui peuvent lire les vulnérabilités de tout le parc. Bouton « Envoyer le rapport
  maintenant » dans la configuration.

### Fixed

- **GLPI 12** : un refus d'accès sur le lien entre une fiche du registre des traitements et un incident
  donnait une erreur 500 ; il répond de nouveau 403.

## [2.25.0] - 2026-11-06

### Added

- **Tests d'efficacité des contrôles, troisième étape** (issue #380) :
  - **preuve envoyée depuis le formulaire du test** : le fichier devient un document du contrôle,
    avec les droits de l'onglet Documents (modifier le contrôle et créer un document) et dans
    l'entité active. Les types et la taille maximale sont ceux de GLPI, et le type réel du contenu
    doit correspondre à l'extension (un faux PDF, une page web ou un script sont refusés). Le
    document n'est lisible que par qui lit le contrôle, et il est retiré à la désinstallation ;
  - **carte « Tests d'efficacité en retard »** pour les tableaux de bord (et la vue ISMS), visible
    seulement avec le droit de lire les contrôles ;
  - **tests alimentés par les contrôles techniques automatiques** (#162) : l'onglet des tests
    d'A.8.7, A.8.24, A.5.9, A.8.32 et A.5.18 affiche le résultat actuel du contrôle technique
    correspondant et l'enregistre comme test technique en un clic, recalculé à l'enregistrement
    (aucun écart : efficace ; au moins 80 % de conformité : partiellement efficace ; sinon
    inefficace, ce qui ouvre une non-conformité). Toutes les entités doivent être sélectionnées.
- **Processus métier : rappels, indicateurs et carte des dépendances** (issue #377, quatrième et
  dernière étape) :
  - rappel d'une BIA à revoir (date de la dernière BIA plus la fréquence de la revue périodique
    « Revue de l'analyse d'impact sur l'activité », annuelle par défaut) et du prochain test de
    reprise (date du dernier test plus la fréquence de la revue « Test du plan de continuité et de
    reprise », annuelle par défaut) : tâche planifiée quotidienne
    `businessprocessreminder`, deux notifications modifiables (« GRC Manager - Analyse d'impact
    (BIA) à revoir », « GRC Manager - Test de reprise à refaire »), un rappel quand l'échéance
    approche (30 jours) puis un quand elle est dépassée, une seule fois par échéance. Destinataires :
    le responsable du processus et le groupe RSSI, seulement s'ils ont le droit de la continuité
    dans l'entité du processus. Même mécanisme et même charte que le rappel des tests d'efficacité ;
  - deux cartes du tableau de bord, ajoutées à la vue d'ensemble ISMS : processus sans BIA ou à BIA
    échue, processus dont le dernier test de reprise dépasse le RTO. Elles ne comptent que les
    processus des entités de la personne et restent vides sans le droit de la continuité ;
  - onglet « Carte des dépendances » du processus : graphe des processus amont et aval et des
    éléments dont il dépend (directement ou par l'analyse d'impact de GLPI), avec ceux qui ne
    tiennent pas ses objectifs. Un processus ou un élément illisible n'y figure pas : il est
    seulement compté.
  - Mise à jour : deux colonnes ajoutées aux processus ; les échéances déjà proches ou dépassées
    sont tenues pour rappelées, sans rafale de messages. Notifications, tâche et colonnes retirées à
    la désinstallation.
- **Score de conformité CIS Controls v8** (issue #143) : la carte « Mesures mises en œuvre par
  référentiel » affiche le taux de mise en œuvre des mesures applicables de l'Annexe A liées à un
  contrôle CIS, calculé comme ceux de NIS2 et de l'ANSSI. La correspondance entre les 18 contrôles
  CIS et l'Annexe A est indicative, établie par ce projet (la correspondance publiée par le CIS ne
  peut pas être embarquée) ; elle est affichée sur la fiche de chaque mesure et dans la carte CIS
  de la page Référentiels. Rien n'apparaît quand le référentiel CIS est désactivé.
- **Processus métier : objectifs de reprise des applications, bases et fournisseurs, stratégie de
  reprise et lien avec les exercices de crise** (issue #377, troisième étape) :
  - l'onglet « Classification C/I/D » (disponibilité, RTO, RPO) existe désormais aussi sur les
    applications, les instances de bases de données et les fournisseurs. L'onglet « Dépendances »
    d'un processus les contrôle comme les actifs : élément plus lent que le processus, qui peut
    perdre plus de données, ou sans RTO. Une classification disparaît avec l'élément supprimé
    définitivement ;
  - onglet « Stratégie de reprise » du processus : mode dégradé, solution de secours, procédure de
    reprise, et tests de reprise (date, temps mesuré, exercice de crise éventuel). Le dernier temps
    mesuré est comparé au RTO : un écart est signalé dans la BIA, l'onglet et le plan de
    continuité. Une stratégie non décrite ou jamais testée est signalée dans l'onglet ;
  - salle de crise : section « Processus métier testés », pour enregistrer le temps de reprise
    mesuré d'un processus pendant l'exercice (ou la cellule de crise) et voir l'écart avec son RTO ;
  - plan de continuité en PDF : stratégie de reprise, dernier test et historique des tests, colonne
    « Dernier test de reprise » dans la synthèse ; export CSV : temps mesuré au dernier test.
  - Droits : la classification garde le droit général du SMSI, et son onglet revérifie aussi la
    lecture de l'élément (droit et entité). Enregistrer un test exige de pouvoir modifier le
    processus (droit de la continuité et entité) ; le rattacher à un exercice exige de pouvoir lire
    l'incident de l'exercice. Un processus ou un exercice illisible n'est jamais nommé.
  - Mise à jour : trois colonnes ajoutées aux processus et une table pour les tests, données
    existantes conservées ; retirées à la désinstallation.
- **Indicateurs de risque (KRI) : alerte, courbe et carte de tendance** (issue #378, deuxième
  étape) :
  - notifications modifiables « GRC Manager - Indicateur de risque en alerte » et « ... revenu au
    vert », au responsable du KRI et au groupe RSSI (celui de Configuration GLPI Auto s'il est
    installé), une seule fois par changement d'état, que le relevé soit manuel ou fait par la
    tâche planifiée. Réglage Configuration > « Alertes des indicateurs de risque (KRI) » : au
    rouge (défaut) ou dès l'orange. À la mise à jour, un KRI déjà au rouge ne prévient pas ;
  - un destinataire ne reçoit rien s'il ne peut pas lire le KRI et, pour une source automatique,
    les données mesurées dans l'entité et toutes ses sous-entités ;
  - couleur des e-mails reprise de la charte de Configuration GLPI Auto, comme pour le rappel des
    tests d'efficacité (mécanisme commun, `NotificationSupport`) ;
  - courbe de tendance sur la fiche du KRI (180 derniers relevés, seuils orange et rouge) ;
  - carte « Indicateurs de risque (KRI) au rouge et à l'orange par mois » sur douze mois, ajoutée
    aux tableaux de bord « Direction » et « Vue d'ensemble ISMS ».
- **Processus métier : dépendances entre processus, risques liés et plan de continuité en PDF**
  (issue #377, deuxième étape) :
  - onglet « Processus liés » : processus dont dépend un processus (la paie a besoin de la gestion
    des temps), directement ou non, avec un signalement de ceux qui reprennent plus lentement
    (RTO), peuvent perdre plus de données (RPO) ou n'ont pas de RTO ; processus qui en dépendent et
    objectifs qu'ils lui imposent (le plus court RTO et le plus court RPO). Un lien qui fermerait
    une boucle est refusé ;
  - onglet « Risques » du processus et onglet « Processus métier » du risque : lien avec le
    registre des risques. Depuis l'onglet « Dépendances », un actif qui ne tient pas les objectifs
    du processus peut donner lieu à un risque proposé, lié à l'actif et au processus, à apprécier
    dans le registre ;
  - plan de continuité (PCA / PRA) en PDF, pour tous les processus lisibles (liste) ou pour un
    seul (onglet « Analyse d'impact ») : synthèse, objectifs, grille de la BIA, contrôles de
    cohérence, éléments et processus dont il dépend, risques liés. Chaque export est tracé
    (journal d'audit, Administration > Journaux).
  - Droits : celui de la continuité, avec l'entité du processus ; les risques ne sont montrés,
    liés ou proposés qu'avec le droit des registres sensibles (et celui de créer un risque). Un
    processus ou un élément que la personne ne peut pas lire n'est jamais nommé, ni à l'écran ni
    dans le PDF : il est seulement compté.
  - Mise à jour : deux tables ajoutées, aucune donnée existante modifiée ; retirées à la
    désinstallation.
- **Traitements concernés par un incident** (issue #375) : sur la fiche d'un incident de sécurité, un
  onglet relie les traitements du registre dont les données personnelles sont touchées, pour
  apprécier la notification RGPD. Il faut pouvoir modifier l'incident et lire la fiche ; une
  personne qui ne lit pas l'incident ne voit pas l'onglet. Le lien se fait depuis l'incident, jamais
  dans une liste d'incidents sur la fiche, pour ne pas montrer d'incident cloisonné à un DPO.
- **Rappel des tests d'efficacité** (issue #380, deuxième étape) : une tâche planifiée quotidienne
  (`controltestreminder`) prévient le responsable du plan de test d'un test en retard ou à réaliser
  dans les 30 jours, une fois par échéance, par la notification modifiable « GRC Manager - Test
  d'efficacité à réaliser ». Le groupe RSSI est prévenu selon un réglage (jamais, tests en retard
  seulement, ou tous les rappels) ; c'est celui de la configuration du plugin, que Configuration GLPI
  Auto peut fournir, et la couleur de sa charte des notifications est reprise quand il la publie.
  Seul un utilisateur qui peut lire la mesure reçoit le rappel.
- **État « Vérifié » échu** : la même tâche le retire d'une mesure dont le test suivant est en
  retard (elle redevient « mise en œuvre »), avec une trace dans le journal d'audit. Ce retrait ne
  marque pas la SoA comme revue.
- **SoA** : colonnes « Dernier test » et « Prochain test » dans la liste des mesures.

### Changed

- **Export PDF du registre des traitements** : la ligne « Contrôles » (écarts internes, par exemple
  « Pas de finalité ») n'y figure plus, car ce document peut être remis à l'autorité de contrôle.
  Elle reste à l'écran et dans l'export CSV.

### Fixed

- **Installation depuis la marketplace de GLPI** (issue #479) : les pages du plugin ne chargent plus
  `inc/includes.php` par un chemin relatif, qui ne fonctionnait que dans le dossier `plugins/`. Installé
  dans le dossier `marketplace`, le plugin ne s'ouvrait plus (GLPI 11.0.12). GLPI 11 charge lui-même
  son environnement avant d'appeler une page de plugin.
- **Désinstallation** : le journal des analyses d'impact (AIPD) et les préférences des éléments EBIOS
  sont retirés ; une ligne du journal de l'AIPD restait depuis la 2.23.0. Le contrôle commun des
  restes crée désormais une AIPD avant de désinstaller, pour détecter une régression.

- **Liens orphelins du registre des traitements** : un élément ou un incident supprimé
  définitivement n'est plus cité par le registre.

## [2.24.0] - 2026-11-04

### Added

- **Demandes d'exercice des droits (RGPD)** (issue #375), dans la rubrique Conformité : droit exercé,
  délai de réponse calculé (un mois, trois avec une prolongation justifiée, article 12.3), état de
  l'échéance, réponse ou refus motivé, preuves en documents joints. Échéances au calendrier de
  conformité et ticket de suivi à la demande, qui ne reprennent ni l'identité du demandeur ni le titre.

## [2.23.0] - 2026-11-04

### Added

- **Analyse d'impact (AIPD, RGPD article 35)** (issue #375), onglet de chaque fiche du registre des
  traitements : critères de déclenchement des lignes directrices européennes WP248, nécessité et
  proportionnalité, trois risques cotés avant et après mesures, avis du DPO, approbation signée puis
  figée. Un risque résiduel élevé rappelle l'obligation de consulter l'autorité de contrôle (article
  36). Rapport PDF. Le statut de la fiche et le registre des risques ne changent que sur demande.

### Changed

- **Incidents de sécurité** : la fiche affichait deux champs « Catégorie ». La classification du plugin
  s'appelle désormais « Type d'incident » ; « Catégorie » reste la catégorie de GLPI, paramétrable par
  l'administrateur, y compris celles de Configuration GLPI Auto.

## [2.22.0] - 2026-11-04

### Added

- **Études EBIOS Risk Manager** (issue #376, première partie), méthode de l'ANSSI sous licence
  ouverte, dans la rubrique Risques : atelier 1 (valeurs métier reliées aux processus, événements
  redoutés et gravité G1 à G4, biens supports choisis parmi les éléments de GLPI) et atelier 2
  (couples source de risque / objectif visé, pertinence calculée à titre indicatif, décision et
  justification). Registre sensible : même droit que les risques.
- **EBIOS Risk Manager, ateliers 3 et 4** : parties prenantes de l'écosystème, éventuellement reliées
  à un fournisseur de GLPI, avec leur niveau de menace et leur zone (veille, contrôle, danger) ;
  scénarios stratégiques (source de risque, chemin d'attaque, événement redouté) ; scénarios
  opérationnels avec leur vraisemblance V1 à V4, leur niveau de risque et une grille gravité x
  vraisemblance.
- **EBIOS Risk Manager, atelier 5 et rapport** : décision de traitement de chaque scénario, du risque
  le plus fort au plus faible, et ajout au registre des risques, à la demande et une seule fois. Le
  risque créé n'est jamais modifié depuis l'étude : un écart éventuel est simplement signalé. Le
  niveau de risque des scénarios suit la matrice administrable du registre. Rapport PDF de l'étude,
  complet ou par atelier, avec la mention de la méthode de l'ANSSI.

### Fixed

- **EBIOS Risk Manager** : un événement redouté ou un bien support ne peut plus être rattaché à une
  valeur métier d'une autre étude.

## [2.21.1] - 2026-11-04

### Fixed

- **KRI** : avec les règles de SLA de Configuration GLPI Auto, le ticket d'un indicateur au rouge
  partait au groupe de la règle et plus au groupe RSSI. Le groupe RSSI reste désormais assigné, en
  plus de celui de la règle.
- **GLPI 12** : un accès refusé ou un élément introuvable donnait une erreur 500 sur plusieurs pages
  (IOC, techniques, journal des actions, remédiation, exercices de crise, tests de contrôles...),
  car GLPI 12 a retiré les fonctions utilisées. Ces pages répondent de nouveau 403 ou 404.
- **Export du registre des traitements** : « Oui - pays » au lieu de « Oui pays » pour les transferts
  hors UE.
- **Traductions** : « riesame » harmonisé en italien (terme des normes ISO), « w strefie czerwonej »
  pour un indicateur au rouge en polonais.
- **Journal d'audit** : les filtres sont conservés après « Vérifier l'intégrité ».
- **Traductions** : entrée polonaise refusée par `msgfmt -c` (un « % » littéral marqué comme format).

## [2.21.0] - 2026-11-04

### Added

- **Contact du DPO** (issue #375) : réglage dans la configuration du plugin, repris sur l'export PDF
  du registre des traitements (article 30).

- **Tableau de bord des incidents de sécurité** (issues #143 et #372) : nouvelle vue sur la page
  Tableau de bord (et tableau de bord natif « GRC Manager - Incidents de sécurité »), proposée à
  qui peut lire les incidents :
  - incidents critiques en cours, tendance sur 12 mois (déclarés et résolus), répartition par
    catégorie d'incident, liste des notifications NIS2 / RGPD à suivre (la plus urgente d'abord) ;
  - les répartitions par statut, sévérité, catégorie, entité et catégorie GLPI mènent à la
    recherche, qui applique elle-même ses droits et retrouve le nombre affiché. La sévérité et la
    catégorie acceptent le critère « est » dans la recherche.

- **Registre des activités de traitement RGPD** (issue #375, première étape, article 30) : menu
  Conformité > Registre des traitements.
  - une fiche par traitement : finalité, base légale, catégories de personnes et de données,
    données sensibles, destinataires, transferts hors UE (pays, garanties), durées de conservation,
    mesures de sécurité, rôle de l'organisme (responsable, responsable conjoint, sous-traitant) ;
  - liens vers les applications, logiciels, bases de données, fournisseurs et actifs GLPI, et vers
    les mesures de la SoA ; onglet « Registre des traitements » sur ces éléments ;
  - écarts calculés (base légale, conservation, transfert sans garantie, données sensibles sans
    décision d'AIPD, revue de plus d'un an...), sans rien modifier ;
  - export PDF pour l'autorité de contrôle et export CSV, tracés dans les journaux ;
  - revue périodique annuelle « registre des traitements » (ticket récurrent natif) ;
  - droit dédié « Protection des données personnelles » dans l'onglet GRC Manager des profils, au
    seul Super-Admin à l'installation ; fiches rattachées à une entité ; un élément lié n'est nommé,
    ajouté ou retiré que par qui peut le lire ; modifications dans le journal d'audit ; cellules du
    CSV protégées contre l'injection de formules.
  - restent à venir : AIPD (article 35), demandes d'exercice des droits, contact du DPO sur l'export.

- **Appétence et tolérance au risque, indicateurs de risque (KRI)** (issue #378, première étape) :
  - écran **« Appétence et tolérance au risque »** (rubrique Risques) : par catégorie de risque, le
    niveau accepté sans action, le niveau au-delà duquel le risque n'est plus supportable, l'énoncé
    validé et son approbateur ; les risques ouverts qui dépassent sont listés, hors tolérance en
    tête. Rien ne change tant qu'une catégorie n'a pas d'appétence ;
  - sur la fiche du risque, sa position par rapport à l'appétence et ses KRI. Accepter un risque
    au-dessus de l'appétence devient une acceptation formelle : justification obligatoire, personne
    et date conservées (recherche et journal d'audit) ;
  - écran **« Indicateurs de risque (KRI) »** : seuils orange et rouge, sens de l'indicateur, entité,
    historique des valeurs et tendance. Valeur saisie à la main ou relevée chaque jour par une tâche
    planifiée (ordinateurs avec un disque non chiffré, sans antivirus à jour, vulnérabilités critiques
    du parc, risques hors tolérance, actions de traitement en retard) ;
  - un KRI au rouge propose un ticket, attribué au groupe RSSI et rangé dans la catégorie « Sécurité
    SI » de Configuration GLPI Auto si elle accepte les demandes ;
  - revue périodique **« Revue des indicateurs de risque (KRI) »**, trimestrielle par défaut ;
  - quatre cartes pour les tableaux de bord « Vue d'ensemble ISMS » et « Direction ».
  - Droits : ceux des registres sensibles, entité vérifiée pour chaque KRI. La valeur d'une source
    automatique n'est visible que de qui lit les données mesurées et accède à l'entité et à toutes
    ses sous-entités, y compris dans les listes et les cartes.

- **Processus métier et analyse d'impact sur l'activité (BIA)** (issue #377, première étape) :
  nouvel écran Opérations > Processus métier (ISO 22301 8.2.2, ISO 27001 A.5.29 et A.5.30) :
  - registre des processus par entité : responsable, service, criticité (l'intitulé « Criticité
    métier » du cœur de GLPI, celui des informations financières des actifs), durée maximale
    d'interruption admissible (DMIA), RTO, RPO, date de la dernière BIA ;
  - onglet « Analyse d'impact (BIA) » : impact financier, juridique, d'image et opérationnel
    d'une interruption à 4 h, 1 jour, 3 jours, 1 semaine et 1 mois, de négligeable à critique ;
    contrôles de cohérence (RTO au-delà de la DMIA, DMIA au-delà de la première durée jugée
    grave, impact qui baisse avec le temps…) ;
  - onglet « Dépendances » : applications et instances de bases de données du cœur, actifs,
    logiciels, fournisseurs dont dépend le processus, complétés par ce dont ils dépendent selon
    l'analyse d'impact native de GLPI ; un élément dont le RTO (classification C/I/D) est plus
    long que celui du processus, ou non défini, est signalé ;
  - onglet « Processus métier » sur ces éléments GLPI ;
  - export CSV pour le PCA / PRA, tracé dans le journal d'audit ;
  - revue périodique « Revue de l'analyse d'impact sur l'activité » (annuelle) ajoutée au
    catalogue des revues ;
  - nouveau droit « Continuité d'activité » dans l'onglet GRC Manager des profils, initialisé à
    la mise à jour avec la valeur du droit des registres sensibles de chaque profil.

- **Onglet « Incidents de sécurité » sur les éléments liés** (issue #372) : ordinateurs, matériels
  réseau, logiciels, utilisateurs, fournisseurs, problèmes et changements (le ticket garde son
  onglet « Incident de sécurité » et sa qualification) :
  - liste des incidents liés à l'élément (référence, date, statut, sévérité) : par ses éléments,
    et pour un utilisateur ou un fournisseur aussi comme acteur ;
  - seuls les incidents que l'utilisateur peut lire (entité, cloisonnement de l'équipe
    d'intervention) sont listés et comptés, sur cet onglet comme sur celui du ticket : le
    compteur ne trahit plus un incident invisible ;
  - bouton « Déclarer un incident », pour qui peut créer un incident et lire l'élément : l'incident
    est créé dans l'entité de l'élément (sinon dans l'entité active), lié à l'élément, puis ouvert
    pour être complété. Depuis un problème ou un changement, il en reprend le titre, la
    description, la catégorie et les éléments, comme la qualification d'un ticket ; un
    utilisateur est lié comme élément, jamais comme acteur (ce qui lui ouvrirait l'incident) ;
  - sur l'incident, un onglet « Autres éléments liés » montre les utilisateurs, fournisseurs,
    problèmes et changements liés, que l'onglet « Éléments » de GLPI n'affiche pas.

- **Tests d'efficacité des contrôles** (issue #380, première étape) : un contrôle de l'Annexe A
  « mis en œuvre » se prouve désormais par des tests.
  - onglet **« Tests d'efficacité »** sur la fiche du contrôle : plan de test (fréquence, méthode,
    responsable) et registre des tests (date, méthode : inspection documentaire, échantillonnage,
    test technique ou entretien ; résultat : efficace, partiellement efficace, inefficace ;
    testeur, constat, preuve, prochaine échéance) ;
  - la prochaine échéance est celle saisie avec le test, sinon la date du test plus la fréquence
    du plan ; elle apparaît dans le **calendrier de conformité** et le planning du responsable ;
  - un test **inefficace ouvre une non-conformité** (majeure, à traiter dans le registre CAPA) ;
  - l'état « Vérifié » de la SoA suit le dernier test : un test efficace fait passer un contrôle
    mis en œuvre à « Vérifié », un test partiel ou inefficace lui retire cet état ;
  - nouvelle sous-page **Conformité > Tests d'efficacité** : registre de tous les tests, avec en
    tête les tests en retard ou à réaliser dans les 30 jours.

  Sécurité : mêmes droits que le contrôle (lecture pour voir les tests, modification pour le plan
  et l'enregistrement, suppression en plus pour retirer un test). La preuve est un document joint
  au contrôle et lisible par l'utilisateur (entité du document), jamais un document quelconque
  désigné par son identifiant ; sans le droit de créer une non-conformité, le test est enregistré
  sans en ouvrir. Un test enregistré ne se modifie pas. Création et suppression tracées dans le
  journal d'audit. Désinstallation : table supprimée, réglages de liste et recherches nettoyés.

- **Incidents de sécurité rangés dans les catégories de Configuration GLPI Auto** (issue #372) :
  si ce plugin est actif, ses catégories de tickets « Sécurité SI » sont réutilisées, repérées par
  identifiant (jamais par nom), au lieu d'en créer d'autres :
  - le ticket ouvert depuis un incident (« Créer un ticket lié ») prend la catégorie de l'incident,
    sinon la sous-catégorie qui correspond à sa classification (malware : « Malware / Ransomware »,
    accès non autorisé : « Compte compromis / Accès non autorisé », fuite : « Fuite de données »,
    sinon la branche) ;
  - un ticket qualifié en incident lui transmet sa catégorie, et sa classification quand la
    sous-catégorie est sans ambiguïté (« Malware / Ransomware », « Antivirus & Endpoint »,
    « Compte compromis / Accès non autorisé », « Fuite de données »). Avec une version de
    Configuration GLPI Auto antérieure à la scission de « Compte compromis / Fuite de données »,
    cette catégorie reste ambiguë et la classification est laissée à choisir ;
  - une catégorie n'est utilisée que si elle est visible dans l'entité du ticket ; sinon, repli sur
    la branche, puis aucune catégorie.

  Sans Configuration GLPI Auto, rien ne change et GRC Manager ne crée aucune catégorie.

- **Fiche de l'incident de sécurité** (issue #372, fin) :
  - en-tête de pastilles complété par des compteurs (journal des actions, IOC, éléments liés,
    tickets liés), chacun menant à son onglet ;
  - bandeaux d'échéance NIS2 / RGPD triés du plus urgent au moins urgent (bleu, orange quand
    moins d'un quart du délai reste, rouge une fois dépassé), avec un lien vers la section
    « Notifications réglementaires » où se saisit la date de notification ;
  - section de classification découpée en bandeaux (icône et titre) : Qualification, Impact C/I/D,
    Retour d'expérience ;
  - bouton **« Créer un ticket lié »** dans l'onglet « Tickets liés » : ticket créé dans l'entité
    de l'incident et relié à lui, tracé dans le journal d'audit.

  Sécurité : le bouton exige le droit de créer un ticket dans l'entité de l'incident et celui de
  modifier l'incident. Le ticket ne reprend que la référence et le titre de l'incident, jamais sa
  description : un ticket est lu bien plus largement qu'un incident de sécurité.
- **Import pfSense : redirections NAT et tunnels IPsec** (issue #144, étape 4) :
  - une règle de filtrage créée par une redirection de ports sur l'interface côté Internet est une
    publication sur Internet, même quand sa source est restreinte à quelques adresses ;
  - une redirection « Pass » (sans règle de filtrage) donne son propre flux, vers sa cible et son
    port interne ; les redirections désactivées sont ignorées ;
  - chaque phase 2 IPsec active (mode tunnel, phase 1 active) donne un flux inter-sites du réseau
    local vers le réseau distant, à passer en « tunnel vers un partenaire » si besoin : le contrôle
    de chevauchement avec les réseaux internes s'applique alors ;
  - un réseau distant qui chevauche un réseau du pare-feu est signalé dès l'import ;
  - les règles de l'interface IPsec (enc0) sont des flux inter-sites, plus des accès à Internet.

  Sécurité : de la section IPsec, seuls les réseaux, le mode et la description des phases 2 sont
  lus, et seuls l'identifiant et l'état des phases 1 (jamais la clé ni les certificats). Un test
  vérifie qu'aucune clé n'apparaît dans les flux importés.

- **Import Stormshield : côté Internet situé sans l'export des objets** (issue #144) :
  - chaque côté d'une règle est situé d'après les objets prédéfinis (`Internet`,
    `Network_internals`, `Network_<interface>`, `Firewall_<interface>`), l'interface de la règle,
    un filtrage par pays ou par réputation (réservé aux adresses publiques) et une adresse IPv4
    écrite dans le nom de l'objet ;
  - l'interface côté Internet se choisit à l'import ; par défaut, celle des publications, sinon
    `out` ;
  - une règle qui entre par cette interface est une publication, une règle vers Internet un accès
    sortant ; une règle entre deux interfaces internes n'est plus prise pour un accès à Internet ;
  - une règle dont un objet n'a pas pu être situé est importée comme flux interne et listée, à
    vérifier, au lieu d'être classée en silence. Les noms des objets propres à la configuration ne
    sont jamais interprétés.

- **Référentiels de conformité activables un par un** (issue #403) : dans Configuration > Plugins >
  GRC Manager, une case par référentiel (ISO/IEC 27001, NIS2, ANSSI, NIST CSF 2.0, CIS Controls v8,
  ISO/IEC 27090). Un référentiel décoché n'est plus affiché ni compté :
  - page « Référentiels » : sa carte disparaît (la colonne NIST du tableau de l'Annexe A aussi) ;
    sans aucun référentiel actif, la page quitte le menu et son adresse est refusée ;
  - fiche d'une mesure : plus de correspondances NIS2, ANSSI ou NIST ;
  - carte « Mesures mises en œuvre par référentiel » et scores des contrôles techniques
    automatiques (ISO 27001, NIS2 ; le RGPD reste) ;
  - ISO 27001 : exigences du SMSI (articles 4 à 10) retirées du menu et refusées par leur adresse,
    composante écartée du score de maturité ; la liste des mesures (SoA) reste, les autres
    référentiels s'appuient dessus ;
  - ISO/IEC 27090 : plus de badges ni de sections citées dans le catalogue de risques types.

  Tout reste actif par défaut, y compris après mise à jour. Désactiver ne supprime rien : les
  données reviennent à la réactivation. Les délais de notification NIS2 et RGPD des incidents de
  sécurité ne dépendent pas de ce réglage (obligation légale).

  Sécurité : réglage réservé au droit de modification de la configuration du plugin, formulaire
  protégé par le jeton CSRF, valeurs limitées à la liste connue, changement tracé dans le journal
  d'audit.

### Fixed

- **La recherche des incidents suit la règle d'ouverture** (issue #143) : un simple rédacteur ne voit
  plus de ligne pour un incident qu'il ne peut pas ouvrir, et le groupe sécurité s'applique aussi à
  la recherche.
- **Menu** (issue #375) : si une rubrique n'est pas visible, sa première sous-page autorisée prend sa
  place. Un droit propre à une sous-page (RGPD pour un DPO, continuité) suffit à la trouver, sans
  donner le droit général. Chaque sous-page garde ses propres droits.
- **Cartes de tableau de bord** (issue #143) :
  - les cartes des incidents comptent seulement les incidents que l'utilisateur peut ouvrir : sans
    « Voir tout », ceux où il est acteur ou membre de l'équipe d'intervention. Les cartes total, par
    entité et par catégorie GLPI ne vérifiaient aucun droit du plugin ; elles les vérifient ;
  - la carte des revues périodiques en retard respecte les entités actives ;
  - une carte n'est plus proposée à qui n'a pas le droit de la voir, ni quand son module ou tous ses
    référentiels sont désactivés ; sur la page Tableau de bord du plugin, elle disparaît ;
  - le lien de la carte « Ouverts » menait à une recherche vide ;
  - sur la page Tableau de bord du plugin, les cartes ne se superposent plus, ni au-delà de la
    24e rangée, ni à la largeur d'un téléphone ;
  - délais moyens et tactiques MITRE calculés par une seule requête d'agrégat.

## [2.20.0] - 2026-11-03

### Added

- **Import Stormshield dans la matrice des flux** (issue #144, phase 3) : l'export CSV de la
  politique de filtrage (Politique de sécurité > Filtrage - NAT > Exporter) est reconnu
  automatiquement dans la page d'import. Seules les règles de filtrage actives « passer » sont
  reprises (séparateurs, NAT et règles désactivées ignorés) ; une publication prend sa cible
  interne comme destination ; un passage par un tunnel IPsec donne un flux entre sites ; les
  services courants (http, https, ssh, ntp, smtp…) deviennent des ports ; une règle utilisant un
  service propre à la configuration est signalée au lieu d'être importée avec de faux ports ;
  règles identiques fusionnées ; commentaires automatiques (« Created on… ») non repris comme nom.

- **Vue matrice zone × zone de la matrice des flux** (issue #144, phase 3) : lignes = zones
  sources, colonnes = zones destinations, chaque case compte les flux actifs et prend la couleur
  du pire écart de ses flux ; un clic liste les flux de la case. Regroupement par site (début du
  nom de zone) pour la matrice entre sites. Réservée au droit « Registres sensibles », comme le
  reste de la matrice des flux ; un actif non visible de l'utilisateur ne révèle pas son nom.
- **Nouveaux contrôles de la matrice des flux** (issue #144, phase 3), d'après une vraie politique
  de pare-feu :
  - « Tous les ports ouverts entre zones » : flux interne, inter-sites, partenaire ou de
    sauvegarde sans port précis (à corriger) ;
  - « Accès complet à une zone d'administration » : la même chose vers une zone de gestion
    (MGMT, bastion, iLO, IPMI, hyperviseurs…), bloquant ;
  - « Règle temporaire toujours active » : nom ou commentaire en « tmp », « provisoire »,
    « debug », « installation » (à corriger) ;
  - « Tous les ports ouverts vers Internet » : accès sortant sans port précis, par où tout
    protocole peut sortir (à corriger).
  Ils apparaissent dans la liste, la fiche, la synthèse, l'import, la vue matrice et le rapport PDF.
- **Alertes d'accès** au module des incidents (issue #371) : une tâche automatique quotidienne
  (« accesswatch ») compare les droits des profils sur les incidents et les utilisateurs qui
  détiennent ces profils ; chaque écart (droit accordé, étendu, réduit ou retiré, profil attribué
  ou retiré) est inscrit dans le journal d'audit et signalé au groupe RSSI et à l'administrateur
  GLPI. La désactivation du module déclenche une alerte immédiate. Rien n'est modifié
  automatiquement.
- **Groupe sécurité** optionnel du module des incidents (issue #371), dans la configuration du
  plugin : s'il est défini, seuls ses membres utilisent le module, quels que soient les droits de
  leur profil. Un administrateur GLPI n'est jamais bloqué, mais ses consultations hors du groupe
  sont signalées dans le journal d'audit, comme toute modification des réglages du module.
- **Équipe d'intervention** des incidents de sécurité (issue #371) : onglet où les pilotes de
  l'incident (droit « Voir tout », rédacteur, technicien ou groupe assigné) ajoutent des
  intervenants (agissent sur l'incident) et des observateurs (lecture seule). Avec le droit « Voir
  (auteur) », un membre voit l'incident ; le retirer lui coupe l'accès. Ajouts, retraits et
  changements de rôle sont tracés dans le journal d'audit.
- **Registre des preuves** des incidents de sécurité (issue #371) : onglet « Intégrité et preuves ».
  Chaque document joint à l'incident y est inscrit avec son empreinte SHA-256 de référence, sa
  taille, son auteur et sa date (scellement gravé dans le journal d'audit). Un document retiré ou
  dont le fichier est remplacé reste au registre avec son empreinte d'origine. Bouton « Vérifier
  maintenant » (fichier modifié ou absent signalé, vérification tracée) et aide pour vérifier une
  copie hors de GLPI (`sha256sum`, `Get-FileHash`).
- **Journal d'audit infalsifiable** des incidents de sécurité (issue #371) : consultation, création,
  modification, corbeille, restauration, suppression, éléments ajoutés ou retirés (IOC, techniques,
  actions, tâches, documents, suivis...), exports, imports et vérifications sont tracés, avec
  l'utilisateur, l'utilisateur réel en cas de « Prendre l'identité », le profil et l'adresse IP.
  Chaque entrée est chaînée à la précédente par SHA-256 ; écran « Journal d'audit » (lien dans
  l'en-tête des incidents, droit des registres sensibles) avec filtres, bouton « Vérifier
  l'intégrité » et export CSV tracé. Le journal est conservé à la désinstallation du plugin.
- **Plan de remédiation en PDF** (issue #370) : tâches par phase avec cases à cocher, comptes
  rendus, réalisations signées, zones de signature et empreinte SHA-256 du contenu, consignée dans
  l'historique de l'incident à chaque impression.
- **Mes tâches de remédiation** (issue #370) : deux cartes de tableau de bord (nombre et liste des
  tâches ouvertes qui me sont assignées, chacune menant à son incident).

- **Import CSV d'EDR / XDR** (issue #370) : lien « Import EDR / XDR » dans l'en-tête des incidents.
  Séparateur et encodage détectés, colonnes usuelles reconnues automatiquement (y compris les
  en-têtes aplatis), aperçu ; un incident par alerte, par hôte, par ligne ou un seul, ou ajout à un
  incident existant ; fuseau des dates. Crée les IOC et les techniques MITRE ATT&CK, lie les
  ordinateurs (nom court ou FQDN) et les comptes (DOMAINE\login, login@domaine), préremplit le
  titre, la gravité maximale, la date la plus ancienne, la catégorie et le lien console. Lignes
  brutes conservées sans modification, ré-import sans doublon, limites 30 Mo / 20 000 lignes,
  fichier d'exemple.

### Fixed

- Traduction polonaise : un texte d'aide des formations empêchait la compilation stricte du
  catalogue (format PHP invalide).
- Liste des flux : la colonne « Contrôles » ne signalait pas les réseaux partenaires en conflit
  avec un réseau interne (champs source et destination non chargés).
- **Cloisonnement des incidents de sécurité** (issue #371) : avec le seul droit « Voir (auteur) »,
  la liste et la recherche montraient tous les incidents de l'entité (GLPI ne filtre lui-même que
  ses tickets, changements et problèmes) ; elles ne montrent plus que ceux où l'on est acteur,
  rédacteur ou membre de l'équipe. Modifier un incident exige désormais aussi de pouvoir le voir,
  la corbeille et la suppression sont réservées aux pilotes, et une tentative d'ouvrir un incident
  non visible est tracée dans le journal d'audit.
- Une procédure de remédiation ne peut plus être appliquée deux fois au même incident (tâches en
  double).

## [2.19.0] - 2026-11-02

### Added

- **Procédures de remédiation** pour les incidents de sécurité (issue #370) : bibliothèque de
  procédures (lien « Procédures de remédiation » dans l'en-tête des incidents) avec leurs étapes
  ordonnées par phase (confinement, analyse, notification, éradication, remise en service, après
  l'incident), obligatoires ou non. Cinq procédures fournies et modifiables : rançongiciel,
  hameçonnage, compte compromis, logiciel malveillant, fuite de données. Onglet « Remédiation » de
  l'incident : application d'une procédure (celles de sa catégorie proposées en premier), avancement
  (« 6/14 »), statut, compte rendu et assignation de chaque tâche, réalisation horodatée et signée,
  tâches propres à l'incident, tout changement inscrit dans l'historique. **La clôture est refusée**
  tant qu'une étape obligatoire n'est ni faite ni « non applicable ».
- **Journal des actions d'investigation** sur les incidents de sécurité (issue #370) : onglet
  « Journal des actions » où l'équipe consigne chaque manipulation (date, cible, outil, commande
  exacte, constat, résultat, détection et tâche de remédiation liées), chronologie filtrable par
  résultat, synthèse (nombre, période, résultats, intervenants). PDF « Journal des actions et
  remédiation » avec les phases de réponse et l'empreinte SHA-256 du contenu, consignée dans
  l'historique de l'incident à chaque impression.

- **Phases de réponse NIST** sur les incidents de sécurité (issue #370) : section « Phases de
  réponse » où l'on date la prise en compte, le confinement, l'éradication et la remise en service
  (bouton « Maintenant »), la détection et la clôture reprenant les dates de l'incident. Frise des
  phases en tête de l'incident avec le délai depuis la détection, alerte si une phase est datée
  avant la précédente, recherche sur les quatre dates, et deux cartes de tableau de bord : délai
  moyen de confinement et de clôture.
- **Indicateurs de compromission (IOC)** sur les incidents de sécurité (issue #369) : nouvel
  onglet « IOC » où l'on colle les adresses IP, domaines, URL, empreintes (MD5, SHA-1, SHA-256),
  e-mails ou noms de fichiers relevés, une valeur par ligne. Le type est détecté automatiquement,
  les valeurs désamorcées (`hxxp`, `[.]`, `[at]`) sont acceptées et les doublons fusionnés (la date
  de dernière observation est mise à jour). Verdict (à qualifier, malveillant, suspect, faux
  positif), liens de recherche VirusTotal / AbuseIPDB / urlscan (simples liens, aucun envoi
  automatique), incidents où le même IOC a déjà été vu (dans le périmètre visible), copie de la
  liste en clair ou désamorcée.
- **MITRE ATT&CK** sur les incidents de sécurité (issue #369) : onglet « MITRE ATT&CK » avec la
  chaîne d'attaque (les 15 tactiques, en couleur celles observées) et les techniques classées par
  tactique, liens vers attack.mitre.org et commentaire par technique. Choix dans une liste avec
  recherche (identifiant ou mot-clé) ou saisie libre normalisée (`t1003/001`, `TA0006`, nom
  exact). Référentiel officiel MITRE ATT&CK Enterprise embarqué (aucun accès réseau). Deux cartes
  de tableau de bord : incidents par tactique et techniques les plus fréquentes.

### Fixed

- PDF du plugin (rapport post-incident, revue des accès, audit, SoA...) : le pied de page affichait
  « 1 / 0 » ; il affiche désormais le numéro de page.

## [2.18.0] - 2026-11-02

### Added

- **Incidents de sécurité** (issue #372) : référence lisible `SEC-AAAA-NNNN` (attribuée à la
  création, les incidents existants sont numérotés à la mise à jour), champs **Source** (EDR,
  SIEM, utilisateur, ticket, partenaire, autorité) et **Identifiant externe**, et en-tête de pastilles
  (référence, gravité, catégorie, source) au-dessus des échéances ; recherche sur les trois champs.
- **Incidents de sécurité** (issue #372, première partie) : les échéances NIS2 / RGPD non encore
  notifiées s'affichent en tête du panneau de l'incident (en rouge si dépassées, avec le temps
  restant sinon), au lieu d'être seulement dans la section « Notifications réglementaires ».
- **Polonais (pl_PL)** : interface, rapports et notifications (1 801 chaînes).
- **Variantes régionales des traductions** : en_US, es_MX et les espagnols d'Amérique latine,
  fr_CA, fr_BE, pt_PT. GLPI ne se replie pas d'une variante vers sa langue de base : un
  utilisateur réglé en es_MX voyait le plugin en anglais. Copies tenues à jour par
  `tools/sync-locale-variants.sh`, vérifiées en CI.

- **Import pfSense de la matrice des flux, sur une vraie sauvegarde**, issue #144 (phase 3) :
  - zones nommées d'après les interfaces (« SITE_A_SRV_BDD (192.168.127.0/24) » au lieu de
    « Réseau OPT14 ») ;
  - interface côté Internet déduite de la passerelle par défaut et modifiable à l'import (lien
    Internet sur `lan` derrière un routeur, par exemple) ;
  - « tout sauf les réseaux privés » reconnu comme un accès à Internet ;
  - règles identiques fusionnées, avec leur nombre.
- Sécurité : seules les sections interfaces, passerelles, alias (sans leur champ `detail`) et
  règles sont lues ; une sauvegarde complète contenant des secrets (clés IPsec, mots de passe,
  clés privées…) est signalée avec la marche à suivre, sans qu'aucune valeur ne soit reprise ni le
  fichier conservé.

- **Surveillance des fuites de données (Have I Been Pwned)**, issue #183 :
  - action automatique quotidienne : recherche par domaine vérifié, sinon adresse par adresse sur
    les domaines configurés, en respectant la limite de débit et en reprenant là où elle s'est
    arrêtée ;
  - liste « Fuites de données » (rubrique Sécurité technique) et onglet sur la fiche utilisateur,
    avec un statut (nouvelle, traitée, sans objet) et un commentaire ;
  - notification au groupe RSSI avec le seul nombre de nouvelles expositions et le lien ;
  - réglages dans la configuration : domaines, clé d'API chiffrée, bouton de test.
- Sécurité : réservé au droit « Registres sensibles » ; adresse non stockée quand elle appartient à
  un utilisateur GLPI ; adresses personnelles jamais envoyées ; tests ajoutés à la matrice d'accès.

### Changed

- **Plus de tiret cadratin** (issue #363) : dans les textes affichés, les traductions et la
  documentation, il est remplacé par « : » entre deux mots, et par « - » comme séparateur ou valeur
  vide. À la mise à jour, les notifications d'incident de sécurité qui gardent leur nom d'origine
  sont renommées ; un nom modifié par l'administrateur est conservé.

## [2.17.0] - 2026-10-28

### Added

- **Sécurité des systèmes d'IA, ISO/IEC 27090:2026** :
  - page Référentiels : sections 5.2 à 7.8 de la norme (gouvernance de l'IA, chaîne
    d'approvisionnement, empoisonnement, évasion, inférence, exfiltration, inversion, sorties
    sensibles, injection de prompt, journalisation, filtrage, limitation d'usage…), chacune
    reliée aux mesures de l'Annexe A ISO 27001 ;
  - catalogue de risques : groupe « Systèmes d'IA » avec 7 risques types à importer dans le
    registre (données saisies dans des services d'IA publics, assistant détourné par injection de
    prompt, système qui révèle des données, modèle ou service tiers compromis, données ou modèle
    altérés, vol d'un modèle maison, systèmes d'IA non inventoriés), avec leurs sections
    ISO/IEC 27090 et leurs mesures de l'Annexe A.
  Texte de la norme protégé : seuls les numéros de section sont repris, résumés et
  correspondances sont rédigés par ce projet. Traduit dans les 6 langues.
- Quatre nouvelles langues : allemand (`de_DE`), espagnol (`es_ES`), italien (`it_IT`) et
  portugais du Brésil (`pt_BR`), en plus du français et de l'anglais.

### Changed

- Chaînes source en anglais (convention GLPI, remarque de la revue de la marketplace, #293) :
  les 1 712 textes de l'interface sont écrits en anglais dans le code, le français est une
  traduction (`locales/fr_FR.po`). Aucun changement à l'écran en français : les accords et les
  synonymes sont conservés par des contextes de traduction.
- Plus aucun HTML écrit en PHP (#199) : les modèles de notification créés à l'installation
  (non-conformités, preuves, formations, politiques, actions de traitement, revues, incidents de
  sécurité, approbation de la SoA, revue des accès) passent par un gabarit Twig. Le contenu est
  le même, à l'encodage près des apostrophes et guillemets (`&#039;`, `&quot;`).
- Classes dans `src/` (convention GLPI, #293) : 60 classes changent de nom, par exemple
  `PluginGrcmanagerRisk` devient `GlpiPlugin\Grcmanager\Risk`. Rien ne change à l'écran.
  - La mise à jour renomme les types stockés en base : notifications et modèles, préférences
    d'affichage, tâches planifiées, documents liés, historique, journal des événements,
    recherches enregistrées. Les tables gardent leur nom et aucune donnée n'est perdue (une
    ligne présente sous les deux noms ne garde que sa version au nouveau nom).
  - L'ancien nom reste utilisable comme alias (scripts, autres plugins), pour une durée
    limitée : passez au nouveau nom.
  - L'incident de sécurité et ses classes ITIL (acteurs, tâches, coûts, gabarits, règles,
    notifications) gardent leur nom historique : GLPI en dérive les balises des modèles
    d'e-mail, les modèles personnalisés continuent donc de fonctionner.

### Fixed

- Libellés « Event » / « Events » affichés en anglais dans l'interface française : traduits
  « Événement » / « Événements ».
- Aide de la page des politiques de sécurité : texte non traduit en anglais.

## [2.16.0] - 2026-10-27

### Added

- Contrôles techniques automatiques : statuts d'ordinateur exclus des contrôles (#305). Un poste
  « Réformé » ou « En stock » n'apparaît plus en écart (antivirus, chiffrement, inventaire) ni dans
  les scores. Réglage sur la page des contrôles, réservé au droit de modification du plugin ; aucun
  statut exclu par défaut.

### Fixed

- Audit de conformité technique, contrôle « Postes avec un disque non chiffré » : tous les postes
  Windows chiffrés avec BitLocker étaient signalés (#308). L'agent inventorie aussi les volumes sans
  lettre (partition EFI, récupération, « Réservé au système ») que BitLocker ne chiffre jamais. Seuls
  comptent désormais les lecteurs à lettre sous Windows et les points de montage hors `/boot` et
  pseudo-systèmes sous Linux et macOS ; les partages réseau, supports optiques et partitions FAT
  (clés USB, EFI) sont ignorés.
- Sans le dossier `vendor/` (archive incomplète, clone sans `composer install --no-dev`), le plugin
  refuse de s'installer avec un message clair au lieu de provoquer une erreur fatale sur chaque page de
  GLPI (note de la revue de sécurité de la marketplace).

## [2.15.0] - 2026-10-27

### Security

- **Registres sensibles** : le registre des risques et les risques fournisseurs, les plans de
  traitement, l'analyse d'impact, l'effet domino, les vulnérabilités du parc et la matrice des flux
  ont leur propre droit, « Registres sensibles », distinct du droit général du SMSI (onglet GRC
  Manager des profils). À la mise à jour, il reprend la valeur du droit général pour chaque profil :
  rien ne change avant que l'administrateur ne le restreigne. Sans ce droit, aucune donnée de ces
  registres n'apparaît ailleurs : titres des risques liés (fiches Contrôle et Obligation, colonne de
  recherche), cartes du tableau de bord, vulnérabilités dans la veille CERT-FR d'un fournisseur ; un
  formulaire forgé ne modifie pas les liens vers les risques.
- **Historique** des modifications des risques, risques fournisseurs et actions de traitement
  (onglet Historique), et **trace des exports** PDF du registre des risques et de la matrice des
  flux dans le journal des événements de GLPI (Administration > Journaux).
- **E-mails sans détail** par défaut pour les risques, risques fournisseurs et actions de
  traitement : « Risque n° X » et le lien vers la fiche, sans titre, catégorie, niveau, fournisseur
  ni description. Réglable dans la configuration du plugin (« Registres sensibles »).
- La veille CERT-FR d'un risque fournisseur vérifie le droit de lire la fiche.

## [2.14.0] - 2026-10-27

### Added

- **Plusieurs sessions par formation** (issue #139) : une session est rattachée à sa formation
  principale, avec son **formateur** et son **lieu ou lien**, ses participants, ses notes et ses
  documents. Onglet **Sessions** de la formation : liste des sessions, taux de réussite de chacune
  et de la formation toutes sessions, bouton « Ajouter une session » (formulaire prérempli, rien
  n'est enregistré avant « Ajouter »). Une session de rattrapage est rattachée à la même formation.
  Formateur et lieu sont aussi des colonnes de la liste des formations.
- **Copie de quiz de chaque participant** (issue #139) : onglet **Copies de quiz** de la session pour
  joindre ou retirer la copie corrigée. Elle ne se lit que par le participant, le formateur de la
  session et le groupe RSSI (registre des documents restreints), même avec le droit Documents de
  GLPI ; chaque téléchargement est historisé. Onglet **Mes formations** dans les préférences : le
  participant y voit ses formations, ses notes et ses copies, sans droit sur le plugin. La copie
  disparaît avec le participant ou la session.
- **Documents d'audit réservés à l'équipe de l'audit** (issue #140) : les documents joints à un
  audit interne ou à l'un de ses constats (et le rapport PDF archivé) ne se lisent que par
  l'auditeur et le responsable de l'audit, les membres de l'onglet **Équipe** (auditeurs, ou audités
  en lecture seule) et le **groupe RSSI** choisi dans la configuration, même avec le droit
  Documents de GLPI. Les documents déjà joints passent au même régime à la mise à jour.
- **Historique des téléchargements** des documents restreints : onglet **Accès aux documents** de
  l'audit (date, utilisateur, document). Seul un téléchargement abouti est enregistré.
- **Notes de travail** sur l'audit (onglet Notes de GLPI : datées, auteur conservé) ; droits
  « Lire les notes » et « Modifier les notes » dans l'onglet GRC Manager des profils, donnés au
  Super-Admin à la mise à jour.
- Champ **Responsable de l'audit** sur la fiche.

### Changed

- **Analyse statique de tout le plugin** (issue #146) : PHPStan niveau 5 sur `inc/`, `front/` et
  `src/` avec les sources de GLPI, dans la CI (jusqu'ici seuls les services en PHP pur de `src/`
  étaient analysés). Aucun bogue réel trouvé ; les signalements existants sont dans une base de
  référence, tout nouveau fait échouer la CI. Code mort retiré, commentaire de menu obsolète
  réécrit, chemins de menu du tutoriel mis à jour.

### Fixed

- La désinstallation retire aussi les réglages du plugin (`glpi_configs`, contexte
  `plugin:grcmanager`) et les notifications en attente d'envoi sur ses objets.

## [2.13.0] - 2026-10-27

### Changed

- **Menu regroupé en six rubriques** au lieu de vingt-deux entrées : Tableau de bord, Risques,
  Conformité, Audits et amélioration, Opérations, Sécurité technique. Les pages d'une rubrique
  sont réunies par une barre d'onglets commune et le fil d'Ariane « Rubrique > Page » ; aucune page
  n'est supprimée. Les vulnérabilités du parc (qui exigent aussi la lecture des logiciels) sont une
  sous-page de « Sécurité technique », dont la page d'accueil (contrôles techniques automatiques)
  ne demande que le droit du plugin. Voir « Organisation du menu » dans le README.

### Added

- **Onglet « GRC Manager » dans les profils GLPI** (Administration > Profils) : matrice des droits
  du plugin (gouvernance de la sécurité, incidents de sécurité, règles d'affectation des incidents).
  Jusqu'ici seul le Super-Admin recevait ces droits à l'installation, sans moyen de les donner à un
  autre profil depuis l'interface. Visible avec le droit « Profils » du cœur, profils en interface
  standard uniquement.
- **Machines les plus exposées** (issue #181), rubrique Vulnérabilités du parc : classement des
  machines par score d'exposition (vulnérabilité la plus grave, 10 si activement exploitée, pour
  70 % ; vulnérabilités prioritaires pour 30 %), avec le nombre de vulnérabilités exploitées (KEV),
  prioritaires et au total, le CVSS et l'EPSS maximum. Lien direct vers l'onglet Vulnérabilités de
  chaque machine. Seulement les machines des entités de l'utilisateur, d'un type qu'il peut lire.
- **Abonnement au calendrier de conformité** (issue #142) : bouton « S'abonner » qui donne un lien
  personnel à coller dans Outlook, Thunderbird ou Google Agenda (toutes les échéances, ou les
  siennes). Le flux est lu sans session, avec le jeton personnel de l'utilisateur (comme le flux du
  planning de GLPI), et ne contient que ce qu'il voit ; régénérer son jeton révoque le lien.
- **Hygiène des comptes : changement de service** (issue #184) : nouveau contrôle « Groupes
  modifiés, profils non revus ». Les groupes du compte (dont ceux synchronisés depuis l'annuaire)
  ont changé pendant la période choisie et ses habilitations GLPI n'ont pas été revues depuis :
  ses anciens droits sont peut-être restés. D'après l'historique de GLPI ; les groupes posés le
  jour de la création du compte ne comptent pas. Un compte désactivé dans Active Directory est déjà
  signalé « Supprimé de l'annuaire » quand le filtre de synchronisation LDAP de GLPI exclut les
  comptes désactivés.
- **Charte informatique** (issue #283) : case « Charte informatique » sur une politique de
  sécurité. Sa fiche montre les signatures (dernière campagne de charte d'assetsign de chaque
  entité, signées / total) et signale les entités dont la dernière campagne précède la version
  approuvée (« à faire signer »). Avec assetsign ≥ la version qui le prend en charge, la version
  approuvée la plus récente figure dans les campagnes de charte. Rien n'est lancé automatiquement.

### Security

- **Dérogations : séparation des tâches**. Le demandeur d'une dérogation (enregistré à sa
  création) ne peut plus l'approuver lui-même, comme pour la SoA. Il est affiché sur la fiche
  (« Demandée par »). Les dérogations existantes n'ont pas de demandeur connu.
- **Revues périodiques** : seul un ticket créé par l'action automatique des tickets récurrents
  devient le ticket d'une revue. Un ticket saisi à la main avec le même gabarit ne peut plus dater
  la revue.

## [2.12.0] - 2026-10-26

### Changed

- **Menu GRC & Conformité réorganisé** : 22 entrées au lieu de 28, dans l'ordre du cycle du SMSI
  (pilotage, risques, conformité, contrôle et amélioration, opérations, direction). Les écrans
  d'un même travail forment une rubrique : une seule entrée de menu, et une barre d'onglets
  commune en tête de chaque page de la rubrique (fil d'Ariane « Rubrique > Page ») :
  - **Tableau de bord** : avec le score de maturité ;
  - **Analyse d'impact** : points de défaillance uniques et effet domino ;
  - **Contrôles Annexe A** : la SoA et les référentiels (correspondances NIS2, NIST, CIS) ;
  - **Preuves** : validités des preuves et couverture des preuves ;
  - **Revues des accès** : campagnes et hygiène des comptes ;
  - **Vulnérabilités du parc** : logiciels à surveiller et catalogue de produits (corrélation CVE).
- « Audit de conformité technique » devient **Contrôles techniques automatiques**, pour ne plus le
  confondre avec les audits internes (programme d'audits, ISO 27001 9.2).

### Security

- **Revue de sécurité de la marketplace GLPI (2.11.0, issue #280)** : les 31 points corrigés.
  - **Rapports générés** (post-incident, cellule de crise réelle, revue des accès, audit interne) :
    lisibles par les seules personnes qui peuvent lire leur objet source, jamais avec le seul droit
    Documents d'une entité. Ils ne sont plus récursifs, plus liés aux mesures globales de la SoA
    (A.5.18, A.5.26, A.5.27, A.5.29), et n'apparaissent plus dans Gestion > Documents. Les rapports
    existants sont corrigés à la mise à jour. Le rapport post-incident n'inclut les suivis et tâches
    privés que pour qui peut les voir, jamais dans le PDF archivé, et l'archiver exige le droit de
    modifier l'incident.
  - **Incidents de sécurité** : ajouter, retirer ou rafraîchir une référence CVE exige de pouvoir
    modifier l'incident ; un risque lié n'est affiché ou accepté que pour qui lit le registre ; les
    onglets ticket ↔ incident ne listent que ce que l'utilisateur peut lire ; identifiant CVE refusé
    échappé dans le message.
  - **Inventaire et vulnérabilités** : les actifs potentiellement vulnérables (onglet CVE, plan
    d'action pré-rempli) et le ticket de mise à jour créé à la demande se limitent aux actifs et aux
    entités de l'utilisateur, hors corbeille et gabarits.
  - **Onglets sur les actifs** (impact d'une panne, classification C/I/D, vulnérabilités, risques,
    dérogations), onglet Effet domino et onglet Incidents de sécurité des tickets : contenu refusé
    sans le droit du plugin, même demandé directement.
  - **Dérogations** : un lien n'est accepté (et un actif présélectionné) que vers un actif lisible ;
    les liens vers des actifs invisibles pour l'utilisateur sont conservés.
  - **Revues périodiques** : activation réservée à qui a accès à l'entité racine (où sont créés le
    gabarit et le ticket récurrent), responsable validé comme dans la liste du formulaire.
  - **Audit de conformité, règles de couverture** : liste des changements réservée au droit « voir
    tous les changements » ; noms des actifs non couverts réservés au droit de lecture du type.
  - **Tableaux de bord** : une carte affichée sans le droit ne porte plus aucune donnée (séries des
    courbes et libellés compris).
  - **Liens externes** (références NVD, avis du CERT-FR) : seules les URL http(s), et https sur le
    site du CERT-FR, sont gardées et affichées.
  - Désinstallation : suivis, solutions, liens de documents, notes, historique, recherches et
    règles du plugin retirés des tables du cœur, rapports générés supprimés. Installation : plus de
    `die()` sur une erreur SQL. Descripteur : lien de la version 1.0.0 corrigé.

### Fixed

- **Notifications** : les rappels de preuve, d'événement de conformité et de dérogation partaient
  à l'administrateur global au lieu du responsable (identifiant de cible du cœur réutilisé) ; le
  rappel de renouvellement de formation n'atteignait aucun participant. Les notifications
  installées sont corrigées à la mise à jour.
- Import CSV de la SoA tracé dans l'historique de chaque mesure ; validation du statut et de la
  date des participants d'une formation ; export iCal protégé contre les retours à la ligne ; ticket
  de revue d'un fournisseur créé dans l'entité du fournisseur ; entrée de menu Maturité masquée sans
  droit ; formulaires des mesures d'objectif alignés sur les droits ajouter / supprimer.

## [2.11.0] - 2026-10-26

### Added

- **Matrice des flux : import d'une sauvegarde pfSense** (issue #144) : l'écran d'import accepte
  aussi le fichier config.xml d'un pare-feu pfSense. Les règles actives qui autorisent un flux
  deviennent des flux (alias d'hôtes, de réseaux et de ports résolus, type déduit de l'interface),
  après simulation et sans doublon. Justification et propriétaire restent à renseigner.
- **Matrice des flux : réseau partenaire en conflit** (issue #144) : un tunnel vers un partenaire
  dont l'adresse ou la plage (ex. « 10.10.20.0/24 » dans la source ou la destination) chevauche un
  réseau IP déclaré dans GLPI est signalé comme écart bloquant : les deux côtés ne pourraient pas
  se joindre sans traduction d'adresses (NAT).
- **Formations : rapport PDF de session** (issue #139) : bouton « Rapport PDF de la session » sur
  la fiche d'une formation. Le rapport reprend la session (format, date, public, seuil), la feuille
  d'émargement avec une colonne de signature, la note et le résultat de chaque participant, et le
  taux de réussite.

### Changed

- **Écrans en Twig** (issue #199) : les badges de la matrice des flux (type, écarts, actif lié) sont
  rendus par un gabarit Twig, ainsi que tous les badges de statut, de niveau et de type des listes
  et fiches (risques, mesures, non-conformités, audits, politiques, formations, incidents…), via un
  gabarit commun, l'onglet « Risques » des actifs et le contenu des tickets de revue des accès et de
  revue périodique, les raccourcis et avertissements au-dessus des listes, ainsi que les liens
  des listes et les contenus des tickets et suivis générés. Le HTML écrit en PHP passe de 241 à
  46 chaînes, toutes dans les modèles de notifications créés à l'installation.

## [2.10.0] - 2026-10-26

### Added

- **Menu GRC & Conformité > Tableau de bord** (issue #247) : première entrée du menu, comme
  Parc > Tableau de bord et Assistance > Tableau de bord. Elle affiche le tableau de bord
  « GRC Manager - Vue d'ensemble ISMS » avec les outils natifs de GLPI (choix du tableau de bord,
  ajout et déplacement des cartes, partage, plein écran). Cliquer sur le titre du menu y mène
  aussi. Si le tableau de bord n'est pas partagé avec le profil, la page explique comment le
  partager.
- **Tableau de bord « GRC Manager - Direction »** (issue #143) : une vue simplifiée pour le comité
  de direction, à choisir dans la liste des tableaux de bord : score de maturité, risques et
  non-conformités ouverts, actions en retard, délais NIS2 / RGPD, conformité par référentiel,
  tendance mensuelle, échéances, preuves à renouveler, fournisseurs critiques non évalués, revues
  périodiques en retard.
- Nouvelles cartes (issue #143) :
  - **Mesures mises en œuvre par référentiel** : ajout du **NIST CSF 2.0**, d'après la
    correspondance officielle publiée par le NIST (les CIS Controls ne sont pas inclus : aucune
    correspondance officielle librement disponible) ;
  - **Risques et non-conformités par mois** : courbe des 12 derniers mois pour la revue de
    direction. Chaque mois est enregistré avec le score de maturité (tâche automatique mensuelle).
    La courbe commence donc au mois de la mise à jour ;
  - **Fournisseurs critiques non évalués** : fournisseurs ayant un risque élevé ou critique ouvert
    et dont le questionnaire de sécurité n'a jamais été rempli ;
  - **Responsables en retard (accès)** : réviseurs qui ont encore des comptes à revoir dans une
    campagne de revue des accès dont l'échéance est dépassée ;
  - **Participants à repasser** : personnes dont la dernière évaluation d'une formation est
    échouée (une réussite à une session plus récente de la même formation les retire) ;
  - **Réussite par session de formation (%)** : taux de réussite des 8 dernières sessions évaluées.
- **Formations : notes et seuil de réussite** (issue #139) :
  - nouveaux champs « Note maximale du quiz » et « Seuil de réussite (%) ». Avec les deux, on
    saisit la note de chaque participant (ex. 32 / 40, virgule acceptée), affichée « 32/40
    (80 %) ». Le résultat (réussie / à repasser) est calculé depuis la note ; une note hors barème
    est ignorée ;
  - taux de réussite de la session affiché sur la fiche (« 8 sur 10 (80 %) ») ;
  - bouton **« Préparer une session de rattrapage »** : formulaire de nouvelle session pré-rempli
    avec les participants à repasser. Rien n'est enregistré avant « Ajouter » ;
  - onglets **Documents** (feuille d'émargement, support, quiz de la session) et **Historique** sur
    la fiche d'une formation.
- **Audits internes : constats, documents et rapport archivé** (issue #140) :
  - la fiche d'un audit a maintenant des onglets **Constats** (non-conformités et observations de
    l'audit, avec « Ajouter un constat » qui rattache directement le constat à l'audit),
    **Documents** (plan d'audit, preuves collectées, rapport signé) et **Historique** ;
  - onglets **Documents** et **Historique** aussi sur la fiche d'une non-conformité ;
  - quand l'audit passe au statut « Terminé », le **rapport d'audit PDF** (périmètre, mesures
    auditées, constats, conclusion) est archivé automatiquement dans son onglet Documents.
- **Calendrier de conformité : rappel avant un événement** (issue #142) : le responsable d'un
  événement planifié (audit externe, pentest, certification, exercice…) reçoit une notification
  15 jours avant son début (tâche automatique quotidienne « complianceeventreminder »,
  notification « GRC Manager - Événement de conformité à venir »). Un seul rappel par événement,
  renvoyé si l'événement est déplacé ; rien n'est modifié automatiquement.
- **Matrice des flux : rapport PDF** (issue #144) : bouton « Rapport PDF » en tête de la liste. Le
  rapport, pour l'auditeur, reprend les flux actifs par type avec leurs écarts (sans
  justification, administration exposée…), le nombre de flux désactivés et le plan d'adressage
  (réseaux IP déclarés dans GLPI).

### Fixed

- Carte « Score fournisseurs moyen » : les fournisseurs dont le questionnaire n'a jamais été rempli
  comptaient pour 0 dans la moyenne.

## [2.9.0] - 2026-10-25

### Added

- **Cartes de pilotage du tableau de bord** (issue #143) : six nouvelles cartes, ajoutées au tableau
  de bord « GRC Manager - Vue d'ensemble ISMS » et disponibles dans l'éditeur de tableaux de bord
  de GLPI : mesures mises en œuvre par référentiel (ISO/IEC 27001, NIS2, guide d'hygiène de
  l'ANSSI, d'après les correspondances indicatives du plugin), échéances de conformité à 90 jours,
  avancement de la revue des accès en cours, délais NIS2 / RGPD proches ou dépassés, score moyen
  des questionnaires fournisseurs, revues périodiques en retard. Chaque carte ouvre la liste
  correspondante et respecte les droits du profil.

### Changed

- **Écrans en Twig** (issue #199, exigence du Marketplace GLPI) : tous les formulaires, onglets et
  écrans du plugin sont rendus par des gabarits Twig (risques, mesures de l'Annexe A, exigences du
  SMSI, risques fournisseurs, audits, revues de direction, objectifs et mesures, formations,
  politiques, obligations, revue des accès, hygiène des comptes, validités des preuves, calendrier
  de conformité, revues périodiques, matrice des flux et son import, catalogue de produits). Le HTML
  écrit en PHP passe de 1226 à 241 chaînes.
- **Aides des formulaires visibles** sous chaque champ, et non plus derrière un « ? » à survoler.

### Fixed

- Après « Ajouter », la fiche de l'élément créé s'ouvre au lieu d'un formulaire vide (audits,
  obligations, mesures, revues de direction, objectifs, politiques, risques, risques fournisseurs,
  formations, catalogue de produits).
- Catalogue de produits : supprimer un produit efface ses CPE et alias ; un identifiant orphelin ne
  provoque plus d'erreur 500 à la saisie.
- Une nouvelle formation est cochée « Obligatoire » par défaut.
- Fiche d'une exigence du SMSI : le libellé « Module lié » n'affiche plus de HTML en texte.

## [2.8.0] - 2026-10-25

### Added

- **Audit de conformité technique** (issue #162) : menu GRC & Conformité > « Audit de conformité
  technique ». Un score par référentiel (ISO/IEC 27001, NIS2, RGPD), calculé à partir de cinq
  contrôles sur les données de GLPI : postes sans antivirus actif et à jour, disques non chiffrés,
  postes non inventoriés depuis 30 jours, changements clos sans validation approuvée (1 ou 2
  exigées), comptes à vérifier. Chaque contrôle liste ses écarts avec leurs références (mesure,
  article) ; « Créer le ticket de mise en conformité » ouvre un seul ticket par contrôle, avec les
  éléments liés, réutilisé tant qu'il est ouvert. Rien n'est modifié automatiquement ; un contrôle
  dont la personne ne peut pas lire les éléments n'est pas évalué.
- **Cellule de crise sur un incident réel** (issue #185) : onglet « Cellule de crise » sur chaque
  incident de sécurité. « Activer la cellule de crise » ouvre la salle de crise avec le plan de
  réponse choisi (étapes chronométrées) et ajoute :
  - la **reprise des éléments touchés** et de ce qui en dépend (analyse d'impact de GLPI), face à
    leur RTO : échéance, bouton « Rétabli », temps de reprise mesuré, « RTO dépassé » ;
  - le **journal de crise** chronologique (enregistré dans les suivis de l'incident) ;
  - la fermeture produit le rapport PDF (étapes, reprise, journal sans les suivis privés),
    archivé sur l'incident et comme preuve sur les mesures A.5.26 et A.5.29.
- **Exercices de crise** (issue #168) : menu GRC & Conformité > « Exercices de crise ». Trois
  scénarios prêts à l'emploi (rançongiciel, fuite de données personnelles, panne majeure) :
  - « Lancer l'exercice » crée un incident de sécurité fictif « [EXERCICE] » avec une tâche par étape ;
  - la salle de crise affiche le chronomètre, le délai visé de chaque étape et le bouton « Fait » ;
    une tâche passée à « Fait » depuis l'incident compte aussi ;
  - « Terminer l'exercice » produit le rapport PDF (temps de réaction, étapes dans le délai,
    participants, enseignements), archivé sur l'incident et comme preuve sur les mesures A.5.29 et
    A.5.30 de la SoA ;
  - les incidents d'exercice sont exclus du tableau de bord et du score de maturité, et filtrables
    dans la liste des incidents (critère « Exercice de crise »).
- **Rapport post-incident** (issue #169) : onglet « Rapport post-incident » sur chaque incident
  de sécurité, et bouton « Générer le rapport PDF » :
  - chronologie (déclaration, changements de statut, suivis, tâches, solution), éléments touchés,
    CVE, tickets liés, coût total ;
  - notifications réglementaires NIS2 / RGPD : tenues, en retard ou non notifiées ;
  - cause racine, enseignements tirés et actions décidées (plans d'action rattachés) ;
  - le PDF est archivé dans les documents de l'incident et comme preuve sur la mesure A.5.27 de la
    SoA. Un incident non clos produit un rapport marqué provisoire.
- **Score de maturité cyber** (issue #166), menu GRC & Conformité > Score de maturité, et carte
  du tableau de bord :
  - score de 0 à 100 et niveau de 1 (Initial) à 5 (Optimisé) ;
  - **calcul entièrement détaillé** : mesures de l'Annexe A mises en œuvre (40 %), exigences du
    SMSI conformes (25 %), preuves valides (15 %), audit interne dans les 12 derniers mois (10 %),
    formations réalisées (10 %) ; une mesure « en cours » compte pour moitié ; une composante sans
    données est écartée et son poids réparti sur les autres ;
  - pénalités : 2 points par action corrective en retard et par incident de sécurité non résolu,
    au plus 10 par catégorie ;
  - radar de mise en œuvre de l'Annexe A par thème, et évolution mensuelle (tâche planifiée
    quotidienne qui enregistre le score du mois) pour la revue de direction.

## [2.7.0] - 2026-10-25

### Added

- **Encadré « À quoi sert cette page ? »** en tête des 30 écrans du menu GRC & Conformité : à quoi
  sert l'écran, ce qui est attendu de l'utilisateur, et la référence ISO 27001 (numéro de chapitre
  ou de mesure). Repliable ; le choix est retenu par le navigateur, page par page.
- **Objectifs de reprise et plan de continuité** (issue #177, phase 2) :
  - onglet **Classification C/I/D** d'un actif : **RTO** (durée maximale d'interruption) et **RPO**
    (perte de données maximale), de 1 heure à 1 semaine. L'onglet passe en Twig ;
  - onglet **« Impact d'une panne »** :
    - **graphe** de l'actif et de ce qui en dépend, coloré par disponibilité et libellé avec le RTO ;
    - colonne RTO dans la liste des éléments touchés ;
    - alerte **« Objectifs de reprise incohérents »** quand un élément doit reprendre plus vite que
      ce dont il dépend (« l'application doit reprendre en 4 heures, mais dépend du stockage dont
      l'objectif est 24 heures ») ;
  - page « Points de défaillance uniques » : bouton **« Exporter pour le plan de continuité
    (CSV) »**. L'export liste les actifs classés en disponibilité ou dotés d'objectifs, avec leur
    disponibilité, RTO, RPO, leurs dépendances, le nombre d'éléments touchés, les points de
    défaillance unique et les risques liés.
- **Effet domino** (issue #171) : liens « cause → conséquence » entre risques, risques
  fournisseurs et incidents de sécurité (« Hameçonnage réussi » → « Compromission de compte » →
  « Fuite de données ») :
  - onglet **« Effet domino »** sur chacun : graphe des causes et conséquences sur 4 niveaux,
    liste des liens directs (retrait possible), et ajout « peut entraîner… » ou « peut être
    provoqué par… ». Un lien qui fermerait une boucle est refusé, tout comme un doublon ;
  - page **GRC & Conformité > Effet domino** : le graphe d'ensemble. Cliquer sur un élément
    l'ouvre ; un élément que la personne ne peut pas voir est compté sans être nommé ;
  - graphe Cytoscape, déjà fourni par GLPI pour son analyse d'impact (aucune bibliothèque
    ajoutée). C'est une représentation : aucune probabilité combinée n'est calculée.
- **Veille de sécurité des fournisseurs et avis du CERT-FR** (issue #167, phase 3 de #160) :
  - la tâche des vulnérabilités du parc lit aussi les **avis et alertes du CERT-FR** (flux RSS
    publics, toutes les 6 heures, conservés 180 jours), sous le même réglage « Activer
    l'enrichissement NVD » ;
  - onglet **« Veille sécurité »** sur chaque risque fournisseur : les avis des 90 derniers jours
    qui citent le fournisseur (raison sociale sans mentions juridiques ; « Dell Technologies
    France » est cherché comme « dell »), et les vulnérabilités de ses logiciels dans le parc
    (CVE, prioritaires, exploitées, machines). Le nombre d'avis des 30 derniers jours s'affiche
    sur l'onglet ;
  - **notification** au propriétaire du risque fournisseur pour chaque nouvel avis qui cite son
    fournisseur, une seule fois par avis (« Nouvel avis de sécurité concernant le fournisseur »,
    installée par défaut). Rien n'est modifié dans le registre ;
  - écran « Vulnérabilités du parc » : badge **CERT-FR** sur un logiciel cité par un avis des 30
    derniers jours (son nom, ou « les produits » de son éditeur), avec le lien vers l'avis.
- **Plan d'action (CAPA) proposé à partir d'une CVE** (issue #163) : sur l'onglet CVE d'un
  incident de sécurité, « Proposer un plan d'action » ouvre une non-conformité pré-remplie :
  - action corrective numérotée : correctif de l'éditeur et avis de sécurité (liens NVD), mise à
    jour des actifs de l'inventaire qui portent la vulnérabilité, échéance CISA si elle est
    activement exploitée, contrôle d'efficacité ;
  - action préventive : surveillance du logiciel et cycle de correctifs ;
  - sévérité selon le CVSS et le catalogue KEV. L'échéance est de 7, 30 ou 90 jours, ou celle de
    la CISA si elle est plus proche ;
  - rien n'est créé avant que l'utilisateur relise et clique sur « Ajouter ». La fiche garde
    l'origine (incident et CVE), et l'onglet CVE affiche ensuite « Plan d'action n° … ».
- **Exploitation des CVE des incidents de sécurité** (issue #172) :
  - l'onglet CVE d'un incident affiche le badge **KEV**, avec l'échéance CISA, et le score **EPSS**
    (probabilité d'exploitation dans les 30 jours). Le score est en rouge au-delà de 50 % ;
  - la tâche quotidienne des vulnérabilités met à jour l'EPSS des CVE rattachées aux incidents, en
    plus de celles du parc ;
  - un **suivi privé** est ajouté à l'incident ouvert dans deux cas : quand une de ses CVE figure au
    catalogue KEV, et quand son EPSS franchit 50 % puis à chaque hausse de 20 points. La priorité
    de l'incident n'est jamais modifiée : le suivi invite l'équipe à la revoir.
- **Tickets des vulnérabilités du parc** (issue #160, phase 2) :
  - **un ticket par logiciel à mettre à jour** (« Mettre à jour Mozilla Firefox : 12 vulnérabilité(s),
    3 machine(s) »). Il détaille les vulnérabilités les plus graves (CVE, CVSS, EPSS, KEV et
    échéance CISA) et compte les autres. Les machines touchées y sont liées (50 au plus). L'urgence
    est très haute pour une vulnérabilité exploitée ou un CVSS ≥ 9 ;
  - création automatique par la tâche planifiée, **désactivée par défaut**. Elle se règle dans la
    configuration du plugin : vulnérabilité exploitée (KEV), CVSS minimal, EPSS minimal. Chaque
    passage crée 10 tickets au plus, les plus graves d'abord ;
  - un suivi est ajouté au ticket ouvert quand plus de machines sont touchées, quand une
    vulnérabilité devient activement exploitée, ou quand plus aucune machine n'est vulnérable. Le
    ticket n'est jamais fermé, et son statut ou sa priorité ne sont jamais modifiés. Une fois le
    ticket résolu ou clos, une nouvelle vulnérabilité ouvre un nouveau ticket ;
  - bouton **ticket** sur chaque ligne de l'écran « Vulnérabilités du parc », pour une création à la
    demande sans doublon ;
  - onglet **« Vulnérabilités »** sur les ordinateurs et les autres éléments qui portent des
    logiciels. Il liste les CVE connues des logiciels surveillés installés, avec le lien vers le
    ticket.
- **Vulnérabilités du parc** (issue #160, phase 1), menu GRC & Conformité > Vulnérabilités du parc :
  - écran **« Logiciels à surveiller »** : les logiciels installés, les plus exposés (navigateurs,
    accès distant, VPN, bureautique, lecteurs PDF) et les plus répandus d'abord. « Chercher le CPE »
    propose les correspondances du dictionnaire NVD ; « Confirmer » alimente le catalogue de
    corrélation existant (produit, CPE, alias) sans ressaisie. Un logiciel sans enjeu s'ignore ;
  - pour chaque version installée d'un logiciel surveillé, NVD renvoie exactement les CVE qui la
    touchent (recherche par version). Une tâche planifiée horaire en vérifie quelques-unes à chaque
    passage, dans la limite publique de NVD, puis met à jour le catalogue CISA KEV (vulnérabilités
    activement exploitées) et les scores FIRST EPSS (probabilité d'exploitation) ;
  - écran **« Vulnérabilités du parc »** : CVE, logiciel, versions touchées, nombre de machines,
    CVSS, EPSS, badges KEV et rançongiciel. Les vulnérabilités exploitées et prioritaires (KEV,
    CVSS ≥ 9 ou EPSS ≥ 50 %) passent en premier. Une version au numéro illisible dans l'inventaire
    est comptée « à vérifier à la main », jamais déclarée saine ;
  - tout appel sortant dépend du réglage « Activer l'enrichissement NVD » (désactivé par défaut).
    Rien n'est modifié dans le parc ; les tickets automatiques sont la phase 2.
- **Catalogue de risques types d'infrastructure** (issue #178), bouton « Catalogue de risques types »
  au-dessus du registre des risques : douze risques qui se repèrent sur un schéma réseau (service
  d'administration exposé sur Internet, cartes iLO/iDRAC/IPMI joignables, réseaux qui se chevauchent
  avec un partenaire relié par VPN, réseau invités mal isolé, réseau à plat, points de défaillance
  unique : alimentation, hyperviseur, lien opérateur, annuaire -, sauvegardes sur le même site,
  schéma non tenu à jour, journaux non consultés). Chacun a sa description, ses menaces, ses mesures
  de l'Annexe A et des questions pour savoir s'il s'applique. Les risques cochés sont créés dans le
  registre au statut « Identifié », liés à leurs mesures, à évaluer ; un risque déjà importé n'est
  pas recréé.
- **Registre des dérogations de sécurité** (issue #170), menu GRC & Conformité > Dérogations : une
  exception temporaire à une politique ou à une mesure de l'Annexe A (un serveur qui ne peut pas
  encore être mis à jour, par exemple), avec justification, mesures compensatoires, responsable qui
  accepte le risque, dates de début et de fin (obligatoire) et actifs concernés. Statut demandée,
  validée (qui et quand sont enregistrés), refusée ou close ; état « en cours », « bientôt échue »
  ou « échue » d'après la date de fin. Le responsable est prévenu 15 jours avant la fin ; à
  l'échéance, un ticket de réévaluation est ouvert, lié aux actifs. Rien n'est prolongé ni clos
  automatiquement ; une nouvelle date de fin ouvre un nouveau cycle. Onglet « Dérogations » sur les
  actifs, les mesures et les politiques, avec « Nouvelle dérogation pour cet élément » ; documents
  joints (validation signée, analyse de risque).
- **Couverture des preuves** (issue #164), menu GRC & Conformité > Couverture des preuves : une
  règle relie un type d'actif (avec un sous-type facultatif, par exemple les seuls pare-feu parmi
  les matériels réseau) à une catégorie de document GLPI requise et à la mesure de l'Annexe A ou à
  l'exigence du SMSI qu'elle prouve. Onglet « Taux de couverture » : pourcentage d'actifs qui ont un
  document de cette catégorie, et liste des actifs non couverts, chacun avec un lien vers son
  onglet Documents. Les mesures et les exigences affichent leurs règles et leur jauge dans un onglet
  « Couverture des preuves ». Les actifs comptés sont ceux des entités actives.
- **Analyse d'impact d'une panne** (issue #177, phase 1), à partir de l'analyse d'impact native de
  GLPI : onglet « Impact d'une panne » sur chaque actif, qui liste tout ce qui en dépend
  (directement ou non), la disponibilité classée de chaque élément et les risques du registre
  concernés. Un élément à disponibilité haute qui ne dépend que d'une seule source signale un
  **point de défaillance unique** ; le bouton « Créer le risque correspondant » l'ajoute au
  registre, lié à l'actif, sans jamais le faire automatiquement. Page GRC & Conformité > Points de
  défaillance uniques pour toute l'instance.

### Changed

- La fiche d'un risque s'affiche avec une barre d'onglets, comme celle d'un risque fournisseur
  (nécessaire à l'onglet « Effet domino »).
- Le formulaire des non-conformités passe en Twig (champs inchangés). Après « Ajouter », la fiche
  créée s'ouvre directement.

- Les boutons au-dessus du registre des risques sont rendus en Twig (exigence du Marketplace GLPI).

### Fixed

- L'en-tête des fiches de risque, de risque fournisseur, de non-conformité et d'audit affichait
  « N/A » au lieu de leur titre.
- Dérogations (#170) : les listes « Mesure de l'Annexe A » et « Politique » ne se chargeaient pas
  (ces registres n'ont pas de champ « nom ») ; elles proposent désormais les mesures et politiques.

## [2.6.0] - 2026-10-24

### Added

- **Calendrier de conformité** (issue #142), menu GRC & Conformité > Calendrier de conformité :
  événements datés saisis (audit de certification ou de surveillance, test d'intrusion, exercice de
  crise, renouvellement de certificat…, avec prestataire, périmètre, responsable, documents) et
  échéances des autres registres, sans recopie : audits internes, revues de direction, campagnes de
  revue des accès, prochain ticket des revues périodiques, revues des politiques et des obligations,
  fin de validité des preuves. Vue par mois (toutes les échéances ou les miennes), export iCal, et
  affichage dans le planning GLPI de chaque responsable (lecture seule). Rien n'est modifié par le
  calendrier.
- **Escalader un ticket en incident de sécurité depuis le ticket** (issue #165) : section
  « Sécurité » dans le panneau principal de chaque ticket, avec le bouton « Escalader en incident de
  sécurité » (confirmation demandée) ou, une fois qualifié, le lien vers l'incident. Aussi en action
  groupée « Qualifier en incident de sécurité » sur la liste des tickets. Même action que l'onglet du
  ticket (#128) : le ticket garde son statut et son attribution, un ticket déjà qualifié n'en crée
  pas un second.
- **Hygiène des comptes** (issue #184), menu GRC & Conformité > Hygiène des comptes (A.5.16, A.5.18,
  A.8.2) : comptes GLPI actifs à vérifier dans les entités visibles : supprimés de l'annuaire
  (synchronisation LDAP native), date de fin dépassée, sans connexion depuis N jours (30 à 365) ou
  jamais utilisés, adresse e-mail ou prénom et nom en double. Un ticket de revue s'ouvre pour les
  comptes cochés ; aucun compte n'est désactivé automatiquement. Exige aussi le droit natif de
  lecture des utilisateurs. La revue périodique « comptes à privilèges » (#141) renvoie vers cet écran.
- **Matrice des flux réseau** (issue #144), menu GRC & Conformité > Matrice des flux (A.8.20 à A.8.22).
  - Un flux relie une source et une destination (un actif GLPI et/ou un réseau, une zone, une adresse),
    avec un type (interne, publication sur Internet, sortant, tunnel entre sites ou vers un partenaire,
    administration, sauvegarde), un protocole, des ports, une justification, un propriétaire et une date
    de fin éventuelle ; historique des modifications.
  - Contrôles automatiques affichés sur la fiche, dans la liste et en synthèse : sans justification,
    sans propriétaire, expiré ou expirant sous 30 jours, service d'administration (SSH, RDP, SMB, bases de
    données…) ou tous les ports publiés sur Internet. Le plugin ne modifie jamais un flux.
  - Import CSV (séparateur « ; » ou « , », en-têtes français ou anglais) avec simulation préalable, lignes
    invalides signalées par leur numéro, aucun doublon en cas de réimport.
  - La revue périodique « matrice des flux » (#141) renvoie vers cet écran.

- **Revues périodiques du SMSI** (issue #141), menu GRC & Conformité > Revues périodiques.
  - Onze revues proposées : droits d'accès, comptes à privilèges, matrice des flux, registre des
    risques, risques fournisseurs, politiques, SoA, obligations légales, test de restauration des
    sauvegardes, test du PCA/PRA, journaux de sécurité ; chacune avec une fréquence par défaut et
    les exigences qu'elle couvre.
  - Activer une revue crée un gabarit et un ticket récurrent natifs de GLPI (Assistance > Tickets
    récurrents) : titre, check-list, exigences concernées et lien vers l'écran du plugin, attribué
    au technicien ou au groupe choisi.
  - Le ticket résolu date la revue (« Dernière revue ») ; une revue active sans revue sur la
    dernière période est signalée « En retard ». Le plugin ne modifie jamais le ticket.
  - Activer une revue exige le droit de modification du plugin et les droits natifs de créer des
    tickets récurrents et des gabarits.

## [2.5.0] - 2026-10-24

### Added

- **Date de validité des preuves et alerte avant expiration** (issue #145).
  - Onglet « Validités des preuves » sur les mesures de l'Annexe A, les risques fournisseurs, les
    audits et les politiques : pour chaque document rattaché, une date de fin de validité et un
    responsable du renouvellement.
  - Tâche planifiée quotidienne « evidencereminder » : notification au responsable 30 jours avant
    l'échéance, puis un ticket « Renouveler la preuve » à l'expiration (un seul de chaque). Une
    nouvelle date réarme le rappel. Le statut de l'élément ne change jamais.
  - Liste des preuves datées et carte de tableau de bord « Preuves expirées ou à renouveler ».
  - Une validité suit l'entité de son document : la lire ou la modifier exige le droit sur
    l'élément et la lecture du document, jamais le seul droit global du plugin.
- **Taux de signature de la charte informatique (assetsign)** sur les mesures A.5.10 et A.6.3,
  par entité (« Entité racine : 45 / 50 (90 %) »), depuis la campagne de charte la plus récente.
  Badge vert dès 90 %, orange dès 60 %, rouge en dessous. Lecture seule de chiffres agrégés,
  sans dépendance de code ; absent si assetsign n'est pas actif ou ne gère pas encore les
  campagnes de charte (assetsign 2.12.0 et suivantes).

### Fixed

- **Liste « Validités des preuves »** : le bouton « Ajouter » de GLPI menait à une page introuvable ;
  il n'est plus proposé et la liste indique où saisir une date de validité (onglet de l'élément).

## [2.4.1] - 2026-10-22

### Security

- **Audit de sécurité (contrôle d'accès)**, aligné sur les revues de la marketplace GLPI des plugins
  jumeaux :
  - incidents de sécurité : s'assigner un incident exige le droit de modification (un simple
    lecteur pouvait s'assigner un incident, puis le résoudre) ;
  - revues d'accès : l'onglet d'un contrôle ne liste plus que les campagnes des entités de
    l'utilisateur, et une décision n'est acceptée que du responsable désigné ou d'un gestionnaire
    de la campagne elle-même (son entité) ;
  - fournisseurs : l'onglet « Contrats du fournisseur » exige le droit de lecture sur les contrats
    et ne liste que ceux des entités de l'utilisateur ;
  - risques : la liste des actifs à lier, les actifs liés affichés et la classification C/I/D ne
    concernent plus que les actifs visibles par l'utilisateur ; enregistrer un risque ne supprime
    plus les liens vers des actifs qu'il ne voit pas ;
  - classification C/I/D : impossible pour un actif hors du périmètre de l'utilisateur ;
  - Déclaration d'applicabilité : le demandeur ne peut plus se désigner approbateur de sa propre
    demande (séparation des tâches) ;
  - tableaux de bord : chaque carte vérifie le droit de lecture de l'objet compté, et les cartes
    d'incidents ne comptent que ceux des entités de l'utilisateur, hors corbeille ;
  - export CSV de la SoA : neutralisation des cellules interprétables comme formules.
- La vérification de la dernière version sur GitHub ne contacte plus api.github.com que si l'action
  automatique native « checkupdate » de GLPI est activée (désactivée par défaut), avec un délai total.
- CI : actions GitHub et image Gitleaks épinglées par empreinte, Semgrep à nouveau bloquant (le job
  ne pouvait jamais échouer), règles Semgrep propres au projet, contrôle d'autorisation obligatoire
  sur chaque point d'entrée, `dependency-review` sur les PR, et test de contrôle d'accès de bout en
  bout couvrant les 48 pages (profil sans droit, lecteur, gestionnaire limité à une entité, puis
  super-admin), dont la CI vérifie la couverture, et test XSS de bout en bout (charge piégée dans
  chaque champ texte libre, restituée échappée sur 25 pages). L'archive de release n'embarque plus les
  tests ni la configuration de développement.

## [2.4.0] - 2026-10-19

### Added

- **Revue périodique des accès : campagne de validation par les responsables** (issue #126).
  - **Campagne** (menu « Revues des accès ») : entité, fréquence (trimestrielle, semestrielle,
    annuelle), échéance, pilote et mesure de la SoA (A.5.18 « Droits d'accès » par défaut).
  - **Lancement** : chaque compte actif de l'entité est figé avec ses profils et groupes GLPI.
    Il est confié à son responsable hiérarchique, sinon au responsable d'un de ses groupes, sinon
    au pilote. Les responsables sont prévenus par notification.
  - **« Mes revues d'accès »** : chaque responsable, même sans droit sur le plugin, valide ou
    demande une modification ou un retrait, ligne par ligne, avec un commentaire obligatoire pour
    une demande.
  - **Ticket, jamais de changement de droit** : une demande de modification ou de retrait crée un
    ticket pour l'équipe support. La ligne est alors figée. Le plugin ne modifie aucun droit,
    compte ni statut.
  - **Relances** : la tâche quotidienne « accessreviewreminder » relance au plus une fois par
    semaine les responsables qui ont encore des comptes à revoir après l'échéance.
  - **Clôture** : un rapport PDF (comptes, profils, décisions, tickets, comptes non revus) est
    archivé comme Document sur la campagne et sur la mesure de la SoA. La campagne suivante se
    prépare en un clic d'après la fréquence.
  - **Mesures de la SoA** : la fiche d'une mesure a désormais des onglets « Revues des accès » et
    « Documents », et affiche son code dans l'en-tête.

- **Évaluation des fournisseurs : questionnaire de sécurité, contrats et ticket de réévaluation**
  (issue #127).
  - **Onglet « Questionnaire de sécurité »** sur le risque fournisseur : douze questions
    (certification, politique, localisation et chiffrement des données, MFA, sous-traitants,
    notification d'incident, sauvegardes, audits, vulnérabilités, réversibilité, clauses) avec
    oui / partiel / non / sans objet. Le score (en %) et son niveau sont indicatifs : le niveau de
    risque saisi par l'équipe n'est pas modifié. La date et l'auteur sont conservés.
  - **Onglet « Contrats du fournisseur »** : contrats GLPI du fournisseur avec leurs dates de
    début et de fin, et un badge « Échu ».
  - **Onglets Documents et Historique** : les preuves (questionnaire signé, certificats) se
    joignent au risque fournisseur. Le formulaire affiche désormais sa barre d'onglets.
  - **Ticket de réévaluation** : à l'échéance de la date de revue, la tâche « reviewreminder »
    ouvre un ticket « Réévaluer le fournisseur X » pour le propriétaire du risque, lié sur le
    formulaire. Un seul ticket tant qu'il n'est pas résolu ; le statut du risque n'est pas modifié.

- **Incidents de sécurité : qualification d'un ticket et délais de notification réglementaires**
  (issue #128).
  - **Qualifier un ticket** : l'onglet « Incident de sécurité » d'un ticket crée l'incident en
    reprenant titre, description, date, demandeur et éléments liés, puis relie les deux (onglet
    « Tickets liés » sur l'incident). Le ticket garde son statut et son attribution, et reçoit un
    suivi privé avec le lien. Un ticket n'est qualifié qu'une fois.
  - **Notifications réglementaires** : nouvelle section sur l'incident, avec les cases « Soumis à
    NIS2 » et « Violation de données personnelles ». Les échéances sont calculées depuis l'ouverture
    de l'incident : NIS2 alerte précoce 24 h, notification 72 h, rapport final 1 mois ; RGPD 72 h.
    Chacune a son statut (à faire, bientôt, dépassé, fait) et la date où l'équipe a notifié.
  - **Tâche planifiée horaire « regulatorydeadlines »** : un suivi privé est ajouté sur l'incident
    quand une échéance approche puis quand elle est dépassée, une seule fois par niveau. Ce suivi
    prévient les acteurs par les notifications GLPI habituelles. Rien n'est envoyé à une autorité.

### Fixed

- **Incidents de sécurité, onglet « Coûts » (GLPI 12)** : l'onglet échouait (erreur 500) faute des colonnes
  `date_creation`, `date_mod`, `users_id` et `users_id_lastupdater` que GLPI 12 lit sur les coûts ITIL.
  Elles sont ajoutées à la mise à jour.
- **Listes Risques et Audits internes** : avertissements PHP « Undefined variable $CFG_GLPI » et liens
  d'en-tête cassés, la configuration GLPI n'étant pas déclarée globale dans ces pages.
- **Approbation de la SoA** : après une demande ou une réponse, retour garanti sur la page d'approbation
  (la redirection reposait sur `$_SERVER['PHP_SELF']`, qui vaut `/index.php` derrière le routeur GLPI).

## [2.3.0] - 2026-10-11

### Added

- **Référentiel NIS2** (directive (UE) 2022/2555 : articles 20, 21 §2, 23 §4), relié aux contrôles
  de l'Annexe A ISO 27001 (issue #110).
- **Guide d'hygiène informatique de l'ANSSI** (42 mesures, Licence Ouverte), relié aux contrôles de
  l'Annexe A (issue #111).
- **Exigences du SMSI, articles 4 à 10** : 30 sous-articles suivis (statut, responsable, preuves,
  liens vers les modules du plugin), taux de complétude, repris dans le PDF de la SoA (issue #113).
- **Approbation de la Déclaration d'Applicabilité par la direction** : versions figées (PDF et
  empreinte SHA-256), approbateurs désignés, historique, nouvelle approbation exigée après toute
  modification de la SoA (issue #112).
- **Preuves assetsign** : les remises et restitutions signées du plugin assetsign servent de preuves
  sur les contrôles A.5.9 à A.5.11 et figurent dans le PDF de la SoA (issue #109).

### Changed

- CI : vérification sur GLPI 11.0.11 et 12.0.0 finale, suite d'intégration sur GLPI 11 et 12,
  PHPStan aussi contre les sources de GLPI 12.

### Fixed

- **GLPI 12** : les pages Audits et Risques provoquaient une erreur 500 (`Plugin::getWebDir()`
  supprimée en GLPI 12), de même que les pages de classification et d'approbation de la SoA quand
  l'élément est introuvable (`Html::displayNotFoundError()`). La CI analyse désormais aussi le
  plugin avec PHPStan contre les sources de GLPI 12.

## [2.2.0] - 2026-10-04

### Added

- **Compatibilité GLPI 12** (en plus de GLPI 11, depuis un seul et même paquet). Incompatibilités
  réelles corrigées, identifiées en faisant tourner les suites de tests sur un vrai GLPI 12.0.0-rc2 :
  - GLPI 12 type de nombreuses propriétés de ses classes de base (`CommonGLPI::$rightname`,
    `CommonDBRelation::$itemtype_1`…, `CommonITILObject::$userlinkclass`…), GLPI 11 non : et PHP
    impose à une sous-classe de reprendre exactement le type du parent, donc aucune déclaration
    unique ne fonctionne sur les deux. Les 29 classes concernées (20 pour `$rightname`, plus le
    module Incidents de sécurité : relations d'acteurs, coûts, gabarits, collection de règles)
    héritent désormais d'une classe intermédiaire (`src/Compatibility/Base/`) déclarée selon la
    version installée (propriétés typées en 12, non typées en 11) ; chaque classe fournit ses
    valeurs via des constantes (`RIGHTNAME`, `ITEMTYPE_1`…).
    Une classe et non un trait : sur PHP 8.2 à 8.4, un trait ne peut pas
    redéclarer une propriété héritée avec une autre valeur (erreur fatale, ou en PHP 8.2 valeur
    partagée en silence avec la classe de GLPI). Nouveau job CI `php-compat` qui charge chaque
    classe concernée sur le vrai cœur GLPI, sous PHP 8.2 à 8.5 × GLPI 11 et PHP 8.3 à 8.5 × GLPI 12.
  - `$DB->request('table')` (forme chaîne supprimée en GLPI 12) → forme tableau, dans
    `RiskMatrixConfig`, `SecurityIncidentModuleConfig` et `NvdConfig` - sans ce correctif,
    GLPI 12 désactivait silencieusement le plugin au démarrage.
  - `Toolbox::getURLContent()` supprimé en GLPI 12 → `Compatibility\Http` (vérification de version
    GitHub, enrichissement CVE NVD).

  Résultat : tests unitaires (228) et d'intégration (19) au vert sur GLPI 11.0.9 **et** GLPI
  12.0.0-rc2, plus un test fonctionnel du module Incidents de sécurité (création avec acteurs,
  élément lié, coût, tâche, formulaire, onglets, suppression) réussi sur les deux. Nouveau job CI
  `Installation reelle sur GLPI 12` (cycle d'installation complet + suite d'intégration).

- **`.github/dependabot.yml`** - ce dépôt était le seul des trois plugins jumeaux à n'avoir aucune
  configuration Dependabot (ni mises à jour automatiques de version, ni alertes de sécurité sur les
  dépendances) ; trouvé lors d'un audit de dépendances. Deux écosystèmes couverts (`composer`,
  `github-actions`), même convention (labels, delai de refroidissement de 7 jours, revue/assignation
  à `parime`) que `Configuration-glpi-auto`/`assetsign-glpi`.

### Changed

- **`phpstan/phpstan` mis à jour (2.2.9 → 2.2.16)**, seule dépendance réellement obsolète repérée par
  cet audit (`composer outdated`) sur ce que verrouille `composer.lock`. `phpunit/phpunit` a aussi une
  version majeure disponible (10.5.64 → 13.x) mais volontairement **non appliquée** : PHPUnit 13 exige
  PHP ≥ 8.4.1, alors que ce plugin déclare officiellement PHP ≥ 8.2 : un changement de politique de
  version minimale du tooling de dev, pas une simple mise à jour de routine, laissé à une décision
  explicite plutôt qu'appliqué silencieusement.

### Fixed

- **Lier un actif à un incident de sécurité fatalait** (`CommonITILObject::
  getRuleCollectionClassInstance()` réclame une classe `Rule{Type}Collection` pour tout objet ITIL,
  y compris ceux définis par un plugin). `RulePluginGrcmanagerSecurityIncident`/
  `RulePluginGrcmanagerSecurityIncidentCollection` existaient déjà avec un contenu correct
  (`inc/rulesecurityincident*.class.php`), mais n'étaient jamais chargées : l'autoloader natif de
  GLPI pour les classes `inc/{nom}.class.php` (`glpi_autoload()`) n'agit que sur un nom de classe
  qui commence littéralement par `Plugin` - or la convention `'Rule' . static::getType() .
  'Collection'` place systématiquement `Plugin...` au milieu du nom, jamais au début, pour n'importe
  quel objet ITIL défini par un plugin tiers. `require_once` explicite ajouté dans
  `plugin_init_grcmanager()` (pas au premier niveau de `setup.php`, qui doit rester chargeable sans
  noyau GLPI pour `SetupMenuRedefinitionTest`).
- **`tests/integration-bootstrap.php` ne rendait jamais `$kernel` réellement global** - `global
  $kernel` (code historique de GLPI, ex. les chemins dépendant de `getMainRequest()` déclenchés
  par certains hooks `CommonDBTM::add()`) n'y trouvait rien, plantant avec "Call to a member
  function getMainRequest() on null" sur tout test créant un `User`. Même correctif déjà nécessaire
  sur le plugin jumeau Configuration-glpi-auto, appliqué ici aussi (`$GLOBALS['kernel'] = $kernel;`
  avant `$kernel->boot()`).
- **L'onglet "Risques" (issue #25) et l'onglet "Classification C/I/D" (issue #26) n'apparaissaient
  jamais sur un actif personnalisé créé par un autre plugin** (`Vehicule`/`Serveur`/`Local`... via
  Configuration-glpi-auto) alors que le lien registre-de-risques/actif restait fonctionnel depuis
  le formulaire du risque lui-même (issue #88). `setup.php` construisait la liste `addtabon` de ces
  deux onglets à partir de `LinkableItemtypes::DEFAULT_ITEMTYPES` (liste fixe des seuls itemtypes
  natifs de GLPI), au lieu du résultat dynamique de `PluginGrcmanagerRisk::getLinkableItemtypes()`
  (qui, lui, interroge directement la table SQL `glpi_assets_assetdefinitions`, disponible dès la
  connexion DB). Les deux appels à `Plugin::registerClass()` utilisent désormais
  `PluginGrcmanagerRisk::getLinkableItemtypes()` - même contournement, déjà éprouvé en production,
  que `Config::getAllManageableItemtypes()` du plugin jumeau assetsign-glpi.

- **La fiche d'une Politique de sécurité affichait « N/A » comme titre de page**, au lieu du vrai
  titre de la politique : trouvé en peuplant une instance de test avec de vraies politiques.
  `front/policy.form.php` est le seul contrôleur de ce plugin à appeler `displayFullPageForItem()`
  (nécessaire pour que l'onglet natif « Documents » s'affiche, cf. le commentaire déjà présent dans
  ce fichier) ; ce chemin construit l'en-tête de page à partir de `getNameField()`, jamais surchargé
  sur `PluginGrcmanagerPolicy` alors que sa colonne d'affichage principale est `title`, pas `name`
  (cette table n'a même pas de colonne `name`). Chaque classe sœur (Risque, Audit...) utilise un
  simple `Html::header()`, qui ne consulte jamais de champ nom : aucune n'avait besoin de ce
  correctif.

## [2.1.0] - 2026-09-12

### Added

- **Taux de réussite des formations évaluées.** Deuxième indicateur manquant identifié lors de
  l'audit complet du plugin (recherche des bonnes pratiques KPI ISO 27001:2022), après le délai
  de réponse aux incidents (v2.0.0). Nouvelle colonne `assessment_result` (sans évaluation/
  réussie/échouée) sur le suivi individuel de formation, indépendante du statut de réalisation
  existant (pending/completed/exempted) : une formation peut être suivie sans évaluation formelle
  (quiz, test pratique...), auquel cas elle reste hors périmètre de ce nouvel indicateur plutôt que
  comptée comme réussie ou échouée par défaut. Nouvelle carte de tableau de bord correspondante,
  calculée uniquement sur les participants effectivement évalués. Aucune ligne existante n'est
  affectée (valeur par défaut `not_applicable`).

## [2.0.0] - 2026-09-11

### Changed

- **PHP 8.2 minimum requis** (était 8.1) : hérité du module Incidents de sécurité absorbé
  ci-dessous, qui l'exigeait déjà dans son plugin d'origine. Changement cassant pour toute
  installation encore sur PHP 8.1.

### Added

- **Absorption du module "Incidents de sécurité" (objet ITIL complet)** depuis le plugin jumeau
  glpi-security-incidents (ROADMAP.md "Version 2.0"). L'ancien registre léger de conformité ISO
  (`PluginGrcmanagerSecurityIncident`, issue #29 : catégorie/sévérité/impact C/I/D/cause racine/
  enseignements tirés/lien vers un risque) est remplacé par l'objet ITIL complet porté depuis ce
  plugin jumeau (acteurs, workflow, tâches, notifications, suivi CVE, modèles d'incident) - **les
  deux fusionnés en un seul enregistrement**, plus de double saisie entre le suivi opérationnel et
  la conformité :
  - Nouvelle entrée de menu "Incidents de sécurité" dans le secteur natif Assistance (`helpdesk`),
    aux côtés de Tickets/Problèmes/Changements : ce plugin peut désormais enregistrer des classes
    dans plusieurs secteurs de menu à la fois.
  - Les champs de classification ISO 27001 (catégorie/sévérité/impact C/I/D/cause racine/
    enseignements tirés/risque lié) s'affichent dans un accordéon dédié "Classification ISO 27001",
    aux côtés de l'accordéon "Analyse" (impact/contrôles/plan de retour arrière) également absorbé
    - les deux directement dans le panneau principal de champs, via `Hooks::POST_ITIL_INFO_SECTION`.
  - La clôture d'un incident (statut "Clos") exige toujours une cause racine et des enseignements
    tirés documentés (clause A.5.27), exactement comme le faisait l'ancien registre.
  - Suivi CVE (association en masse, format validé), modèles d'incident, et 4 cartes de tableau de
    bord natives (total, ouverts, répartition par entité/catégorie) en plus des cartes existantes
    (par statut/sévérité, mises à jour pour le nouveau vocabulaire de statuts ITIL).
  - Chaque partie (module principal, CVE, modèles, tableau de bord) reste activable/désactivable
    indépendamment via l'écran de configuration ajouté précédemment.
  - **Migration automatique et transparente** : toute donnée existante dans l'ancien registre léger
    est migrée vers le nouvel objet fusionné à la mise à jour du plugin (mapping des statuts,
    conversion du responsable en acteur assigné), sans action manuelle requise.
  - Droits dédiés (`plugin_grcmanager_securityincident`, `rule_grcmanager_securityincident`)
    conservés distincts du droit plat du reste du plugin, pour la granularité de visibilité réelle
    qu'un objet ITIL nécessite (voir/mes-incidents vs. voir-tout).
  - Vérifié en conditions réelles sur l'instance GLPI partagée : migration d'un incident réel,
    affichage des deux accordéons avec les données migrées, blocage/déblocage de la clôture selon
    la documentation, activation/désactivation de chaque interrupteur, création d'un nouvel
    incident, enregistrement des notifications (infrastructure confirmée ; aucun envoi réel testé,
    les notifications étant globalement désactivées sur cette instance), cartes de tableau de bord
    exécutées avec succès via un script Kernel réel.

- **Écran de configuration du module Incidents de sécurité.** Nouvel écran dans Configuration >
  Plugins > GRC Manager permettant d'activer/désactiver séparément le module principal, le suivi
  CVE, les modèles d'incident et les cartes de tableau de bord (`SecurityIncidentModuleConfig`,
  `glpi_plugin_grcmanager_securityincidentconfig`). Tous les indicateurs sont activés par défaut.

- **Carte de tableau de bord "délai moyen de réponse aux incidents"** (issue A.5.24-27 ISO/IEC
  27001:2022) : moyenne, en heures, du temps écoulé entre la création et la résolution des
  incidents de sécurité effectivement résolus. Complète les cartes déjà existantes (par statut/
  sévérité/entité/catégorie, qui comptent) avec un indicateur qui mesure un temps : un indicateur
  ISO 27001 classique qui n'avait pas d'équivalent parmi les cartes portées depuis le plugin
  absorbé.

- **Première suite de tests d'intégration** (`tests/Integration/`, `phpunit-integration.xml.dist`,
  `composer test:integration`) : ce plugin n'en avait aucune jusqu'ici (seulement `tests/Unit`,
  sans base de données). Portée depuis le plugin absorbé glpi-security-incidents : boot réel du
  Kernel GLPI, transaction par test. Couvre le cycle de vie complet de l'objet ITIL fusionné (CRUD,
  liaison d'actif, champs de classification ISO 27001, blocage/déblocage de la clôture, lien vers
  un risque, CVE, notifications, droits Super-Admin). La logique de mapping de la migration
  légère->fusionnée (`LegacySecurityIncidentMigrator`, y compris la conversion du vocabulaire de
  statuts) est en plus couverte séparément par la suite `unit` existante (rapide, sans DB).

### Documentation

- **Références obsolètes à glpi-vulnerability-manager et glpi-security-incidents mises à jour.**
  Les deux plugins jumeaux sont désormais archivés (le premier retiré au profit du suivi CVE de
  glpi-security-incidents à l'époque, le second absorbé dans ce même plugin ci-dessus). `README.md`/
  `README.en.md`, `ROADMAP.md`, `grcmanager.xml` et `docs/design/DEVELOPMENT_PLAN.md` reflètent
  désormais que le suivi des incidents de sécurité et des CVE est natif à ce plugin, plus besoin
  d'un dépôt distinct ni archivé.

## [1.1.5] - 2026-09-10

### Fixed

- **Le titre d'un contrôle Annexe A (liste SoA) n'était pas cliquable** - seule une colonne "ID"
  séparée, peu lisible (juste un numéro), permettait de rouvrir la fiche du contrôle. La colonne
  qu'un utilisateur lit et clique naturellement (`code`, ex. "A.5.1 - Politiques de sécurité de
  l'information") restait du texte brut malgré son affichage personnalisé
  (`getSpecificValueToDisplay()`). Retour utilisateur direct sur cette liste précise.

  Corrigé en reprenant la même convention que `CommonITILObject::rawSearchOptions()` pour sa
  propre colonne "Titre" (`'additionalfields' => ['id']`, nécessaire même pour la toute première
  colonne : confirmé en lisant le code de `Ticket`) : le lien entoure maintenant le texte formaté
  existant plutôt que d'être une colonne séparée à part.

  Vérifié en direct sur l'instance de test : la liste des 93 contrôles Annexe A affiche bien
  chaque "A.x.y - Titre" comme un lien cliquable vers la fiche correspondante.

### Changed

- **Dépôt renommé** de `glpi-grc-manager` vers `glpi-iso27001-management` - nom jugé plus parlant
  (le plugin est un ISMS ISO 27001 : risques, contrôles/SoA, audits, non-conformités). GitHub
  redirige automatiquement l'ancien nom. Le namespace PHP (`GlpiPlugin\Grcmanager`), les noms de
  table (`glpi_plugin_grcmanager_*`) et la clé du plugin restent inchangés : casser ça imposerait
  une migration de données à toute installation existante pour un simple changement de nom de
  dépôt.

### Added

- Test unitaire pour `plugin_grcmanager_redefine_menus()` (`setup.php`), le hook qui corrige le
  doublon de libellé du sous-menu "GRC & Conformité" (v1.1.4) : c'est une fonction pure (aucune
  dépendance GLPI dans son propre corps), testable directement sans instance GLPI réelle, qui
  n'avait pourtant aucun test malgré ça. Ne couvre que la logique de transformation du tableau de
  menu elle-même ; l'effet réel sur le rendu GLPI (breadcrumb, absence de doublon visuel) reste
  hors de portée d'un test unitaire et nécessiterait un test au niveau navigateur/GLPI réel.

## [1.1.4] - 2026-09-04

### Fixed

- **Le sous-menu "GRC & Conformité" répétait deux fois le même libellé** (retour utilisateur direct
  sur la v1.1.3) : `PluginGrcmanagerMenu`, l'ancre qui porte le titre/icône du sector (voir son
  propre docblock), restait aussi visible comme premier élément cliquable du sous-menu qu'elle
  ouvre - GLPI core (`Html::generateMenuSession()`) ajoute systématiquement chaque classe de
  `MENU_TOADD` comme une ligne de sous-menu, sans distinction entre "porte le titre du sector" et
  "écran réel". Corrigé en ajoutant un hook `Hooks::REDEFINE_MENUS` (`plugin_grcmanager_redefine_menus()`
  dans `setup.php`) : GLPI core l'appelle juste après avoir construit le menu complet, ce qui permet
  de retirer la ligne de l'ancre du sous-menu une fois que le titre/icône du sector sont déjà
  fixés, sans toucher à l'ordre ni aux 11 écrans réels.

## [1.1.3] - 2026-09-03

### Fixed

- **Fil d'Ariane des 11 écrans du plugin toujours "Outils" après le nouveau menu "GRC &
  Conformité" (v1.1.2)** : chaque contrôleur `front/*.php`/`front/*.form.php` appelait
  `Html::header(..., 'tools', ...)` avec le sector natif codé en dur, jamais mis à jour lors du
  déplacement de ces classes vers le nouveau sector `'grcmanager'` dans `setup.php`. GLPI core
  (`Html::header()`, `page_header.html.twig`) construit le fil d'Ariane et met en évidence la
  section active de la barre latérale directement à partir de ce paramètre `$sector`, indépendamment
  du sector réellement enregistré dans `MENU_TOADD` : la navigation elle-même fonctionnait (bonne
  URL, bon contenu), mais la barre latérale revenait visuellement sur "Outils" à chaque clic sur un
  sous-menu, donnant l'impression trompeuse d'être renvoyé au mauvais endroit. Les 21 appels
  concernés (tous sauf `front/config.php`, hors périmètre du nouveau menu) pointent désormais vers
  `'grcmanager'`.
- **Le premier élément du sous-menu "GRC & Conformité" (l'ancre `PluginGrcmanagerMenu`) renvoyait à
  l'accueil au lieu du tableau de bord ISMS.** Son lien utilisait
  `/front/central.php?dashboard=...` sans le paramètre `embed` : `Glpi\Controller\CentralController`
  (GLPI core) n'honore `dashboard` que combiné à `embed` (rendu anonyme sans menu/en-tête) - sans
  lui, le paramètre est silencieusement ignoré et la page affiche le dernier tableau de bord
  "Central" utilisé. Corrigé en pointant vers le registre des risques
  (`PluginGrcmanagerRisk::getSearchURL()`), un vrai écran du plugin plutôt qu'un lien qui n'aboutit
  jamais où il annonce mener.

## [1.1.2] - 2026-09-03

### Changed

- **Menu de premier niveau dédié "GRC & Conformité"** : les 11 écrans du plugin (Risques, Risques
  fournisseurs, Contrôles Annexe A, Obligations légales/réglementaires/contractuelles, Audits
  internes, Non-conformités, Incidents de sécurité, Formations, Revues de direction, Politiques de
  sécurité, Objectifs ISMS) étaient jusqu'ici tous enregistrés à plat dans le menu natif GLPI
  "Outils", devenu encombré. Ils apparaissent maintenant sous leur propre entrée de menu de premier
  niveau "GRC & Conformité" (icône bouclier), au même niveau que Parc/Assistance/Gestion/Outils/
  Administration/Configuration. Nouvelle classe ancre `PluginGrcmanagerMenu`
  (`inc/menu.class.php`), sans table ni donnée propre, dont le seul rôle est de porter le titre et
  l'icône de ce nouveau sector (voir son docblock pour le mécanisme GLPI core exact) ; son propre
  lien de menu pointe vers le tableau de bord ISMS déjà existant. Ce changement concerne uniquement
  la navigation : la fiche Profil (Administration > Profils) n'est pas affectée, ce plugin
  n'exposant qu'un droit unique et opaque (`plugin_grcmanager`), jamais rendu dans la matrice de
  droits de GLPI.

## [1.1.1] - 2026-09-03

### Fixed

- **Plan de traitement d'un risque : erreur fatale en laissant l'échéance vide** (issue #31) :
  `PluginGrcmanagerRiskTreatmentAction::validateAndNormalize()` ne normalisait pas `due_date` avant
  l'insertion. Le champ `<input type="date">` du mini-formulaire d'ajout d'action
  (`PluginGrcmanagerRisk::showTreatmentPlan()`) soumet une chaîne vide `''` (et non une absence de
  champ) quand aucune date n'est saisie ; `due_date` étant une colonne `DATE` nullable, cette chaîne
  vide atteignait MySQL telle quelle et le mode strict la rejetait ("Incorrect date value: '' for
  column `due_date`"), provoquant une page d'erreur fatale au lieu d'enregistrer l'action sans
  échéance. `''` est maintenant convertie en `null` avant l'ajout/la mise à jour.

## [1.1.0] - 2026-09-03

### Added

- **Registre des incidents de sécurité de l'information** (issue #29, ISO/IEC 27001:2022 Annexe A
  A.5.24-27) : les contrôles A.5.24-27 (planification/réponse/apprentissage des incidents)
  n'existaient jusqu'ici que comme lignes à cocher dans la SoA - GLPI dispose nativement de
  Ticket/Problem, mais rien ne les qualifiait comme "incident de sécurité de l'information" au sens
  ISO ni ne les reliait au registre de risques de ce plugin. Nouveau registre indépendant
  (`PluginGrcmanagerSecurityIncident`, table `glpi_plugin_grcmanager_securityincidents`) : intitulé,
  date de l'incident, catégorie (violation de données/logiciel malveillant/accès non autorisé/
  indisponibilité/autre), sévérité (mineure/majeure/critique, même échelle que
  `PluginGrcmanagerNonconformity`), axes confidentialité/intégrité/disponibilité affectés (cases à
  cocher, liste séparée par des virgules en base, même convention que `PluginGrcmanagerAudit.
  risk_categories`), statut (ouvert/en investigation/contenu/clôturé), cause racine et enseignements
  tirés. Référence légère optionnelle vers un Ticket ou Problem GLPI déjà existant
  (`linked_itemtype`/`linked_items_id`, lien construit via `CommonDBTM::getLinkURL()` natif, jamais
  une duplication du contenu du ticket), et lien optionnel zéro-ou-un vers une entrée du registre de
  risques (`plugin_grcmanager_risks_id`, même convention que le lien obligation <-> risque de
  l'issue #30) pour boucler la clause A.5.27 ("tirer des enseignements des incidents"). La cause
  racine et les enseignements tirés ne sont obligatoires qu'à la clôture de l'incident, jamais pour
  l'ouvrir ou le mettre en investigation (même convention "obligatoire seulement à la clôture" que
  l'action corrective de `PluginGrcmanagerNonconformity`, issue #27). Nouvel écran sous Outils
  (liste filtrable, formulaire), 2 nouvelles cartes de tableau de bord (incidents par statut, par
  sévérité) ajoutées au tableau de bord ISMS seedé à l'installation. Logique pure (normalisation
  catégorie/sévérité/statut, liste C/I/D, liens optionnels, validation de clôture) extraite dans
  `GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentRules`, testée unitairement. Réutilise le
  droit plat existant `plugin_grcmanager`, aucune preuve d'un besoin de droit dédié par
  fonctionnalité dans ce plugin.
- **Bibliothèque de politiques de sécurité versionnées** (issue #28, ISO/IEC 27001:2022
  A.5.1/A.5.1.1/A.5.1.2) : le contrôle A.5.1 de la SoA n'existait jusqu'ici que comme ligne à
  cocher, sans aucun outil derrière. Nouveau registre natif (`PluginGrcmanagerPolicy`, table
  `glpi_plugin_grcmanager_policies`) pour gérer les politiques de sécurité (charte informatique,
  politique de mots de passe, PCA...) avec un vrai cycle de vie : statut brouillon/approuvée/
  archivée, version libre (ex. « 1.2 »), date d'approbation (obligatoire pour passer au statut
  approuvée, validation serveur réelle), prochaine date de revue et propriétaire. Le ou les
  documents réels (PDF, Word...) sont attachés via le mécanisme natif GLPI Document/Document_Item
  (onglet « Documents » standard, `PluginGrcmanagerPolicy::defineTabs()` +
  `$CFG_GLPI['document_types']`), jamais un système de stockage propre à ce plugin. Rappels de
  revue automatiques sur `next_review_date` (tâche Cron quotidienne
  `PluginGrcmanagerPolicy::cronReviewreminder()`, notification GLPI native), même mécanisme que les
  rappels de revue déjà en place sur le registre de risques (`ReviewReminderService`), avec sa
  propre fenêtre de 30 jours extraite en logique pure testable (`PolicyReviewReminderWindow`).
  Nouvel écran sous Outils, liste filtrable par statut avec badge coloré, 2 nouvelles cartes de
  tableau de bord (« Politiques en attente de revue », « Politiques de sécurité par statut »),
  ajoutées au tableau de bord ISMS seedé à l'installation. Aucun lien direct posé entre la ligne
  A.5.1 de la SoA et ce registre (voir TECH_DEBT.md pour le raisonnement).

- **Registre des obligations légales, réglementaires et contractuelles** (issue #30, ISO 27001
  clause 4.2 « parties intéressées et leurs exigences », Annexe A A.5.31-36) : les contrôles
  A.5.31-36 n'existaient jusqu'ici que comme lignes à cocher dans la Déclaration d'Applicabilité
  (`PluginGrcmanagerControl`) - nouveau registre indépendant (`PluginGrcmanagerComplianceObligation`,
  table `glpi_plugin_grcmanager_complianceobligations`) pour centraliser ce qui, en pratique, finit
  souvent en tableur Excel isolé : intitulé, type (légale/réglementaire/contractuelle), référence/
  source (ex. « RGPD », « Contrat client Acme SA »), statut de conformité (conforme/partiellement
  conforme/non conforme/non évaluée), propriétaire, date de revue et description/notes. Lien
  optionnel zéro-ou-un vers une entrée du registre de risques quand le non-respect de l'obligation
  constitue un risque identifié (`plugin_grcmanager_risks_id`, colonne directe - pas une table de
  liaison many-to-many, cardinalité plus simple que le lien risque <-> actifs CMDB de l'issue #25).
  Nouvel écran sous Outils (liste filtrable, formulaire), 4 nouvelles cartes de tableau de bord
  (obligations non conformes, en attente de revue, par type, par statut de conformité) ajoutées au
  tableau de bord ISMS seedé du Sprint 7, et même mécanisme de rappel de revue (Cron quotidien +
  notification GLPI native) que le registre de risques - `ReviewReminderService` généralisé pour
  accepter un itemtype sans colonne `status` (l'obligation n'a pas d'état "clôturé", seulement un
  statut de conformité, qui ne dispense jamais de la revue périodique). Logique pure (normalisation
  type/statut, lien zéro-ou-un, fenêtre de rappel de revue) extraite dans
  `GlpiPlugin\Grcmanager\Services\Compliance\ComplianceObligationRules`, testée unitairement.
- **Objectifs ISMS et suivi de KPI dans le temps** (issue #32, ISO 27001 clause 6.2) : le tableau
  de bord ISMS (15 cartes) montrait l'état actuel du système de management, une photo instantanée,
  mais rien ne permettait de fixer des objectifs de sécurité mesurables (ex. « réduire de 20% les
  non-conformités récurrentes d'ici fin d'année ») ni de suivre leur progression dans le temps -
  une trajectoire. Nouvelle classe `PluginGrcmanagerObjective` (table
  `glpi_plugin_grcmanager_objectives`) : titre, description, propriétaire (vrai `User` GLPI),
  échéance, statut (non démarré/sur la bonne voie/à risque/atteint/manqué), et une cible en DEUX
  champs indépendants tous deux optionnels - `target_value` (numérique) pour un objectif chiffré et
  `target_description` (texte libre) pour un objectif purement qualitatif ("obtenir la
  certification ISO 27001") : plutôt que de forcer chaque objectif dans une case numérique
  artificielle. Nouvelle classe `PluginGrcmanagerObjectiveMeasurement` (table
  `glpi_plugin_grcmanager_objectivemeasurements`) : historique manuel de mesures dans le temps
  ("à cette date, nous en sommes à X"), volontairement PAS auto-calculé depuis d'autres données du
  plugin pour cette première version (même philosophie "version minimale et testée" que le reste de
  ce plugin, voir `TECH_DEBT.md`) ; une mesure sur un objectif chiffré exige une valeur numérique,
  une mesure sur un objectif purement qualitatif accepte une valeur vide mais exige alors un
  commentaire (`GlpiPlugin\Grcmanager\Services\Objective\ObjectiveMeasurementValidator`, testé
  unitairement). Nouvel écran sous Outils (liste + formulaire), avec sur la fiche de chaque
  objectif un mini-formulaire d'ajout de mesure et l'historique chronologique complet en simple
  tableau (pas de graphique : une trajectoire honnête sans nouvelle dépendance de rendu). Lien léger
  many-to-many vers les revues de direction (`PluginGrcmanagerManagementReview`, nouveau champ
  "Objectifs ISMS abordés", même convention de lien direct `$DB` que le lien contrôle <-> risque) :
  la clause 9.3 ISO 27001 liste explicitement "l'étendue de l'atteinte des objectifs de sécurité de
  l'information" parmi les données d'entrée attendues d'une revue de direction. Nouvelle carte de
  tableau de bord "Objectifs ISMS par statut" (`DashboardCardService::objectivesByStatus()`),
  reprise dans le tableau de bord seedé à l'installation (`DefaultDashboardService`, 16e carte).
  Réutilise le droit plat existant `plugin_grcmanager`, aucune preuve d'un besoin de droit dédié par
- **Plan d'action de traitement des risques** (issue #31, ISO 27001 clause 8.3/6.1.3) : un risque
  "à mitiger"/"à transférer" n'avait jusqu'ici que sa décision (`treatment`) et une justification en
  texte libre, rien ne suivait les actions concrètes menant réellement à sa clôture, contrairement
  au CAPA structuré des non-conformités. Nouvelle table enfant one-to-many
  `PluginGrcmanagerRiskTreatmentAction` (`glpi_plugin_grcmanager_risktreatmentactions`, un risque
  peut avoir zéro, une ou plusieurs actions, chacune avec sa propre description, son responsable
  (vrai `User` GLPI), son échéance et son statut planifiée/en cours/réalisée) plutôt qu'un simple
  ensemble de champs plats façon CAPA d'une non-conformité : contrairement à une non-conformité (une
  action corrective ET une action préventive, fixes), un plan de traitement de risque compte
  naturellement plusieurs actions indépendantes ("corriger le système" ET "ajouter une supervision"
  ET "former les équipes"), chacune suivie jusqu'à sa propre clôture - voir le docblock de
  `PluginGrcmanagerRiskTreatmentAction` pour le raisonnement complet et l'alternative "champs plats"
  écartée. Uniquement pertinent quand `treatment` vaut "mitiger" ou "transférer"
  (`TreatmentPlanRules::isTreatmentPlanRelevant()`, testée unitairement) : "accepter" n'a par
  définition aucun plan de traitement, "éviter" élimine la source du risque sans action à suivre
  dans la durée. Mini-formulaire d'ajout et liste des actions (mise à jour de statut, suppression)
  affichés directement sur la fiche du risque concerné (`PluginGrcmanagerRisk::showTreatmentPlan()`,
  hors du `<form>` principal comme `PluginGrcmanagerObjective::showMeasurementHistory()`, voir la
  Pull Request pour le détail de cette contrainte HTML). Un risque à mitiger/transférer ne peut plus
  être clôturé sans au moins une action de traitement enregistrée (validation serveur réelle,
  message d'erreur, même mécanisme que l'action corrective obligatoire à la clôture d'une
  non-conformité). "En retard" reste une condition dérivée (échéance dépassée et statut différent de
  "réalisée"), jamais un statut choisi dans un menu déroulant, même convention que le CAPA en retard,
  les revues de risque, le renouvellement de formation et la revue de politique. Tâche Cron
  quotidienne dédiée (`cronOverduetreatmentaction()`, notification GLPI native vers le responsable
  de l'action) et 2 nouvelles cartes de tableau de bord ("Actions de traitement de risque en
  retard", "Risques à mitiger/transférer sans plan de traitement"), ajoutées au tableau de bord ISMS
  seedé à l'installation.
- **Classification Confidentialité/Intégrité/Disponibilité (C/I/D) des actifs** (issue #26,
  ISO/IEC 27001:2022 A.5.9/A.5.12/A.8.2) : nouveau registre natif, indépendant du lien registre de
  risques <-> actifs de l'issue #25 (`PluginGrcmanagerAssetClassification`, table
  `glpi_plugin_grcmanager_assetclassifications`, clé composite unique itemtype/items_id) : une
  classification est une propriété de l'actif lui-même (ex. « base RH = confidentialité élevée »),
  pas d'un risque particulier qui le mentionne. Réutilise exactement la même liste d'itemtypes
  classifiables que l'issue #25 (`LinkableItemtypes`/`PluginGrcmanagerRisk::getLinkableItemtypes()`),
  jamais une seconde liste divergente. Nouvel onglet "Classification C/I/D" en lecture + édition sur
  la fiche de chaque actif liable (même mécanisme `Plugin::registerClass()`/`addtabon` que l'onglet
  "Risques" de l'issue #25), formulaire à 3 menus déroulants Faible/Moyen/Élevé par axe, chaque axe
  pouvant être renseigné indépendamment (classification partielle valide, pas de tout-ou-rien). Le
  formulaire du registre de risques (`PluginGrcmanagerRisk::showForm()`) affiche désormais, en
  lecture seule, la classification existante de chaque actif déjà lié directement dans le libellé du
  multi-select, ainsi qu'une suggestion non-bloquante à côté du champ Impact quand au moins un actif
  lié porte une classification élevée (n'altère jamais la valeur choisie par l'utilisateur). Décision
  volontaire de ne PAS dépendre du plugin communautaire "Fields" recommandé dans l'issue d'origine :
  une implémentation native est testable et ne suppose pas la présence d'un plugin tiers sur une
  instance donnée (le plugin "Fields" reste mentionné en note d'interopérabilité future dans la PR).

- **Distinction non-conformité / observation-remarque dans les audits** (issue #27, vocabulaire ISO
  19011) : nouveau champ `finding_type` sur `PluginGrcmanagerNonconformity`, indépendant de
  `severity`. Une observation/remarque suit le même workflow CAPA qu'une non-conformité mais sans
  action corrective/préventive obligatoire pour être clôturée/vérifiée (elle peut toujours en
  recevoir une volontairement). Liste filtrable par type de constat avec badge coloré, formulaire
  mis à jour, migration idempotente (`Migration::addField()`) avec valeur par défaut
  `nonconformity` pour ne reclasser aucun constat d'audit existant. La carte de tableau de bord
  « Non-conformités ouvertes » ne compte désormais plus que les vraies non-conformités. Résout la
  dette documentée dans TECH_DEBT.md Sprint 4.
- **Lien registre de risques <-> actifs GLPI/CMDB** (issue #25) : un risque peut désormais être
  lié à zéro, un ou plusieurs actifs réels de la CMDB (Computer, Monitor, NetworkEquipment,
  Peripheral, Phone, Printer, Software, ainsi que tout actif personnalisé actif) via une nouvelle
  table de liaison polymorphe `glpi_plugin_grcmanager_risks_items` (itemtype/items_id, sur le même
  modèle que les tables de liaison polymorphes du cœur GLPI, ex. `glpi_documents_items`) -
  volontairement PAS une colonne `itemtype`/`items_id` directe sur `glpi_plugin_grcmanager_risks`
  elle-même, qui aurait imposé à tort une cardinalité 1-vers-1. Un multi-select par itemtype liable
  dans le formulaire du risque (`PluginGrcmanagerRisk::showForm()`), et un nouvel onglet "Risques"
  en lecture seule sur la fiche de chaque actif liable (`getTabNameForItem()`/
  `displayTabContentForItem()`, `Plugin::registerClass()`/`addtabon` dans `setup.php`) pour
  répondre au besoin inverse ("quels risques pèsent sur cet actif ?"). Gérée par de simples
  méthodes statiques en accès direct `$DB` (`getLinkedAssets()`/`syncLinkedAssets()`/
  `getRisksLinkedToItem()`), pas une vraie classe `CommonDBRelation`, même simplification déjà
  assumée pour tous les autres liens de ce plugin depuis le Sprint 3 (voir TECH_DEBT.md).

## [1.0.1] - 2026-08-26

### Added

- **Fiche marketplace** (`grcmanager.xml`) et logo : le plugin n'avait encore ni catalogue
  marketplace ni aucun visuel alors que la v1.0.0 est stable et publiée. Ajout de la fiche
  complète (description, tags, captures d'écran), d'un logo placeholder (thème ISO 27001) et
  d'une automatisation dans `release.yml` qui ouvre désormais une PR de mise à jour du catalogue
  à chaque release, pour éviter la dérive silencieuse déjà rencontrée sur les plugins jumeaux
  (assetsign-glpi#105).

### Fixed

- Badges README (statut "alpha: sprint 7") restés obsolètes depuis le passage en v1.0.0 stable.

## [1.0.0] - 2026-08-25

Les 8 sprints du plan de développement sont terminés. Testé en charge à l'échelle d'un ISMS
réel sur une instance secondaire (350 risques, 93 contrôles SoA, 40 audits, 80 non-conformités,
60 risques fournisseurs, 30 formations) : toutes les listes chargent en 40 à 200ms, toutes les
requêtes des cartes de tableau de bord en moins d'une milliseconde côté base. CI/CD complète
verte, pipeline de release relu de bout en bout. Recommandation non bloquante documentée dans
TECH_DEBT.md : le tutoriel (27 captures d'écran) ne couvre que les Sprints 1 à 4, à compléter
pour les Sprints 5 à 7 (risques fournisseurs, formations, revues de direction, tableau de bord
par défaut, suivi de version GitHub).

### Fixed

- **`README.md`/`README.en.md` affichaient encore un statut "Sprint 1 terminé"** alors que les
  Sprints 1 à 7 sont terminés (badge de statut et section "État du projet"/"Project status" mis à
  jour en conséquence). Constat fait lors de la revue de préparation v1.0.0 (Sprint 8).
- **`plugin.json` : champ `note` obsolète**, encore rédigé au passé du Sprint 6 alors que le
  Sprint 7 (tableaux de bord, consolidation) est terminé depuis. Mis à jour pour refléter l'état
  réel du projet, sans toucher aux champs `version`/`state`/`screenshots` (réservés à la
  publication de la v1.0.0).

- **Colonne Titre non cliquable sur les listes Risques, Risques fournisseurs, Audits, Non-
  conformités, Formations et Revues de direction** : seule la colonne ID (petite cible) ouvrait
  la fiche, le titre affiché s'affichait en texte brut. Constat direct du porteur du plugin sur un
  écran comparable. Colonne Titre passée en `datatype => 'itemlink'` (`itemtype => self::class`)
  sur les 6 classes concernées, vérifié en conditions réelles (HTML rendu avec un vrai lien vers
  la fiche).

- Fil d'Ariane incorrect sur tous les écrans du plugin : `Html::header()` déclarait la catégorie
  `'admin'` (Administration) sur 11 fichiers alors que le plugin est enregistré sous `'tools'`
  (Outils) dans `Hooks::MENU_TOADD`, même bug que sur `glpi-vulnerability-manager`, confirmé en
  direct sur les deux dépôts. Corrigé partout (y compris les 4 nouveaux écrans du Sprint 6 ci-dessus,
  qui n'existaient pas encore lors du premier correctif) pour que le fil d'Ariane et le menu actif
  reflètent l'emplacement réel.

### Added

- **Sprint 7 (tableaux de bord, consolidation)** : les 15 cartes posées aux Sprints 1 à 6 ont été
  vérifiées une à une contre une instance GLPI 11 réelle avec de vraies données (schéma, valeurs
  d'énumération et sortie de chaque `DashboardCardService::*` comparés directement) : aucune
  n'était cassée, aucune carte redondante ou manquante identifiée. Nouveau tableau de bord natif
  GLPI seedé à l'installation (`GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService`),
  reprenant les 15 cartes déjà posées, pour qu'une installation fraîche affiche d'emblée une vue
  d'ensemble ISMS plutôt qu'un sélecteur « Ajouter une carte » vide. Visible par tout utilisateur
  disposant du droit natif « dashboard », exactement comme les tableaux de bord natifs Central/
  Parc/Assistance ; retiré proprement à la désinstallation.
- **Suivi de la dernière version publiée sur GitHub** sur l'écran Configuration, à côté de la
  version installée (`GlpiPlugin\Grcmanager\Services\GithubVersionChecker`, mise en cache 24h) :
  même mécanisme que les plugins jumeaux glpi-vulnerability-manager, assetsign-glpi et
  Configuration-glpi-auto.
- Lien vers le tutoriel utilisateur bilingue (`docs/TUTORIAL.md`) ajouté dans la section
  Documentation de `README.md`/`README.en.md`, jusque-là non référencé depuis la page d'accueil du
  dépôt.

- **Suivi des formations de sensibilisation à la sécurité (clauses 7.2 "compétence" et 7.3
  "sensibilisation" ISO/IEC 27001:2022)** : nouvel itemtype `PluginGrcmanagerTraining`, une ligne
  par session/campagne de formation (titre, format présentiel/e-learning/autre, public cible en
  texte libre, date de réalisation, caractère obligatoire, période de renouvellement optionnelle en
  mois). Suivi individuel de réalisation par participant (vrai `User` natif de GLPI, jamais un
  concept propre à ce plugin) sur la table de liaison
  `glpi_plugin_grcmanager_trainings_users` : statut (en attente/terminée/dispensé) et date de
  réalisation par participant, pas seulement un décompte agrégé. Nouvelle tâche Cron quotidienne
  (`PluginGrcmanagerTraining::cronRenewaldue()`) qui notifie individuellement chaque participant en
  retard de renouvellement (`GlpiPlugin\Grcmanager\Services\Training\TrainingRenewalService`,
  `inc/notificationtargettraining.class.php`, résolution explicite de plusieurs destinataires par
  formation, pas un simple propriétaire unique). Liste filtrable avec badges colorés traduits et
  lien cliquable (`front/training.php`), formulaire dédié (`front/training.form.php`).
- **Enregistrement des revues de direction (clause 9.3 ISO/IEC 27001:2022)** : nouvel itemtype
  `PluginGrcmanagerManagementReview` (titre, statut planifiée/terminée avec auto-renseignement de la
  date de revue dès le passage au statut "Terminée", participants liés via
  `glpi_plugin_grcmanager_managementreviews_users`, ordre du jour et décisions/actions en texte
  libre, volontairement non rattachées au mécanisme CAPA existant, voir `TECH_DEBT.md` Sprint 6).
  Liste filtrable avec badges colorés traduits et lien cliquable
  (`front/managementreview.php`), formulaire dédié (`front/managementreview.form.php`).
- **3 nouvelles cartes de tableau de bord** (`DashboardCardService`, même signature
  accumulateur-safe que les cartes précédentes) : taux de réalisation des formations, participants
  en retard de renouvellement de formation, revues de direction par statut.
- Nouvelles chaînes traduites dans `locales/fr_FR.po`/`locales/en_GB.po`.

## [0.5.0] - 2026-08-24

### Added

- **Risques fournisseurs/tiers** : nouveau registre dédié, `PluginGrcmanagerSupplierRisk`, avec
  exactement les mêmes mécanismes d'acceptation/traitement que le registre générique
  (`PluginGrcmanagerRisk`) : catégorie/probabilité/impact/niveau de risque calculé, traitement
  (accepter/mitiger/transférer/éviter), propriétaire, justification, date de revue, statut. Chaque
  risque fournisseur est rattaché à un vrai `Supplier` natif de GLPI (`suppliers_id`, jamais un
  concept fournisseur propre à ce plugin), rattachement obligatoire (validation serveur réelle,
  vérifiée en direct). Le calcul de notation (`computed_score`/`risk_level` à partir de
  `probability`/`impact` via la matrice administrable existante) est désormais partagé avec le
  registre générique via un nouveau trait `GlpiPlugin\Grcmanager\Traits\RiskAssessmentTrait`
  (`src/Traits/RiskAssessmentTrait.php`), qui regroupe aussi les énumérations et le rendu des
  badges colorés traduits, pour que les deux registres ne puissent jamais diverger sur leur
  notation ; `PluginGrcmanagerRisk` a été refactoré pour utiliser ce même trait, sans changement de
  comportement. Même mécanisme de rappel de revue que le Sprint 2
  (`GlpiPlugin\Grcmanager\Services\Risk\ReviewReminderService`, généralisée pour piloter les deux
  tâches Cron `PluginGrcmanagerRisk::cronReviewreminder()` et
  `PluginGrcmanagerSupplierRisk::cronReviewreminder()` à partir de la même implémentation), nouvelle
  notification GLPI native dédiée (`inc/notificationtargetsupplierrisk.class.php`). Liste filtrable
  par catégorie/probabilité/impact/niveau/traitement/statut et par le Fournisseur lié (vrai filtre
  GLPI natif, jointure réelle sur `glpi_suppliers`), badges colorés traduits, lien cliquable, vue
  « Mes risques fournisseurs » (`front/supplierrisk.php`), formulaire dédié
  (`front/supplierrisk.form.php`). 2 nouvelles cartes de tableau de bord : risques fournisseurs par
  niveau, nombre de fournisseurs ayant au moins un risque élevé/critique encore ouvert
  (`DashboardCardService`, même signature accumulateur-safe que les cartes précédentes). Nouvelles
  chaînes traduites dans `locales/fr_FR.po`/`locales/en_GB.po`.
- **Audits internes et CAPA (clauses 9.2 et 10.2 ISO/IEC 27001:2022)** : deux nouveaux itemtypes.
  `PluginGrcmanagerAudit` porte le programme d'audit interne (titre, périmètre libre, catégories de
  risque couvertes, contrôles Annexe A couverts via un lien many-to-many
  `glpi_plugin_grcmanager_audits_controls`, auditeur, statut planifié/en cours/terminé/annulé, date
  planifiée/réalisée avec auto-renseignement de la date réalisée dès le passage au statut
  « Terminé », conclusion). `PluginGrcmanagerNonconformity` porte le cycle constat -> action
  corrective/préventive -> clôture que la clause 10.2 impose : rattachement à un audit, sévérité
  (mineure/majeure/critique), cause racine, action corrective, action préventive, responsable,
  échéance, statut ouverte/en traitement/clôturée/vérifiée, date de vérification de clôture
  (auto-renseignée à la date du jour dès le passage au statut « Vérifiée »). Validation serveur
  réelle : impossible de clôturer ou vérifier une non-conformité sans action corrective renseignée
  (vérifiée en direct). Nouvelle tâche Cron quotidienne
  (`PluginGrcmanagerNonconformity::cronOverduecapa()`) qui notifie le responsable de chaque action
  corrective/préventive dont l'échéance est dépassée et qui n'est ni clôturée ni vérifiée
  (`OverdueCapaService`, `inc/notificationtargetnonconformity.class.php`), même mécanisme de
  notification GLPI native que les rappels de revue de risque du Sprint 2. Listes filtrables avec
  badges colorés traduits et lien cliquable (`front/audit.php`, `front/nonconformity.php`),
  formulaires dédiés, vue « Mes actions correctives/préventives ». 3 nouvelles cartes de tableau de
  bord : non-conformités ouvertes, actions correctives/préventives en retard, audits internes par
  statut (`DashboardCardService`, même signature accumulateur-safe que les cartes précédentes).
  Nouvelles chaînes traduites dans `locales/fr_FR.po`/`locales/en_GB.po`.
- **Déclaration d'applicabilité (SoA, clause 6.1.3 ISO/IEC 27001:2022)** : nouvel itemtype
  `PluginGrcmanagerControl` portant les 93 mesures réelles de l'Annexe A (37 organisationnelles,
  8 humaines, 14 physiques, 34 technologiques), seedées de façon idempotente à l'installation
  (`Installer::seedControls()`, comptées en direct sur une instance GLPI 11 réelle : 93/93). Pour
  chaque mesure : applicabilité (applicable/non applicable/partiellement applicable), justification
  obligatoire dès que la mesure n'est pas pleinement applicable (validation serveur réelle,
  vérifiée en direct), statut de mise en œuvre (non démarré/en cours/mis en œuvre/vérifié), lien
  many-to-many vers le registre de risques (`glpi_plugin_grcmanager_controls_risks`). Liste
  filtrable par thème/applicabilité/statut avec badges colorés traduits et lien cliquable
  (`front/control.php`), formulaire dédié (`front/control.form.php`). 3 nouvelles cartes de
  tableau de bord : contrôles SoA revus, par applicabilité, par état de mise en œuvre
  (`DashboardCardService`, même signature accumulateur-safe que les cartes du registre de
  risques). 93 nouvelles chaînes traduites (thèmes, statuts, et l'intitulé officiel de chacune des
  93 mesures) dans `locales/fr_FR.po`/`locales/en_GB.po`.
- **Matrice de risque administrable** (`front/config.php`, onglet unique pour l'instant) : la
  grille probabilité x impact utilisée par `RiskScoringService` pour calculer `risk_level` n'est
  plus codée en dur, elle est éditable depuis l'interface GLPI (5x4 menus déroulants colorés) et
  stockée dans `glpi_plugin_grcmanager_riskmatrixconfig`, sur le modèle du plugin jumeau
  glpi-vulnerability-manager. Les valeurs par défaut reproduisent exactement la matrice fixe du
  Sprint 1 : aucun changement pour les installations existantes tant qu'un administrateur ne
  modifie pas la grille (voir `RiskMatrixDefaults`).
- **Filtres de liste réellement fonctionnels** sur catégorie, probabilité, impact, niveau de
  risque, traitement et statut (`PluginGrcmanagerRisk::getSpecificValueToSelect()`) : le Sprint 1
  affichait des badges traduits mais ne permettait de filtrer qu'en tapant la valeur brute non
  traduite dans une case de texte ; ces six colonnes affichent maintenant un vrai menu déroulant
  traduit dans le formulaire de recherche.
- **Vue « Mes risques »** sur la liste (`front/risk.php`) : lien direct vers les risques dont
  l'utilisateur connecté est propriétaire.
- **Rappels de date de revue** : nouvelle tâche Cron GLPI (`PluginGrcmanagerRisk::cronReviewreminder()`,
  quotidienne) qui identifie les risques dont la date de revue est dépassée ou approche (30 jours)
  et déclenche une notification GLPI native (`review_due`) au propriétaire du risque
  (`ReviewReminderService`, `inc/notificationtargetrisk.class.php`), en plus de la carte de
  tableau de bord « Risques en attente de revue » déjà livrée au Sprint 1.

### Fixed

- `front/risk.php` transmettait un tableau de paramètres vide à `Search::showList()`, ignorant
  silencieusement tout critère de recherche présent dans l'URL (tri, pagination, filtres), corrigé
  en fusionnant `$_GET` via `Glpi\Search\Input\QueryBuilder::manageParams()`, le même mécanisme que
  `Search::show()` utilise pour les écrans natifs de GLPI.

## [0.1.0] - 2026-08-24

### Added

- **Squelette de plugin GLPI 11 installable** : `setup.php` (version, compatibilité GLPI 11.0.0 à
  11.99.99, PHP 8.1 minimum), `hook.php`, droit GLPI dédié `plugin_grcmanager` (attribué en full
  au profil Super-Admin à l'installation), désinstallation propre.
- **Registre de risques génériques** (`PluginGrcmanagerRisk`, clause 6.1.2/8.2 ISO 27001) :
  titre, description, catégorie (humain/processus/physique/tiers/technique), probabilité, impact,
  niveau de risque calculé automatiquement (`RiskScoringService`, matrice probabilité x impact
  4x4), décision de traitement (accepter/mitiger/transférer/éviter), propriétaire, justification,
  date de revue, statut. Liste avec badges colorés traduits et lien cliquable vers le formulaire
  dès le premier commit (leçon déjà apprise sur le plugin jumeau glpi-vulnerability-manager,
  appliquée ici sans attendre une correction après coup).
- **Entrée de menu** sous Outils, et **4 cartes de tableau de bord** (`Hooks::DASHBOARD_CARDS`,
  signature accumulateur-safe `?array $cards = null` dès le premier commit, même leçon apprise sur
  le plugin jumeau) : risques ouverts, risques par niveau, risques par catégorie, risques en
  attente de revue.
- **CI complète** : syntaxe PHP, PHPStan, PHP_CodeSniffer, PHPUnit, Semgrep, Gitleaks (CLI, scan de
  plage de commits), Trivy, installation réelle sur GLPI 11.0.8 (Docker), hygiène du dépôt.
- **Workflows d'auto-tag et de release** (déclenchement, construction d'archive, validation
  d'installation réelle, publication GitHub Release) : préparés mais non exécutés pour de vrai à
  ce stade (Sprint 1, pas de v1.0).
- Documentation bilingue (FR/EN) : README, plan de développement par sprints, roadmap publique.
