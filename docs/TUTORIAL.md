[🇫🇷 Français](#-français) · [🇬🇧 English](#-english)

<!-- Fichier généré par tools/build_tutorial.py à partir de docs/tutorial/ (à la publication) :
     ne pas le modifier à la main, ajouter ou modifier un fragment. -->

## 🇫🇷 Français

**Tutoriel : Utilisation de GLPI GRC Manager**

Ce tutoriel parcourt le flux complet du plugin sur une instance GLPI 11 réelle : de l'activation
jusqu'au tableau de bord, en passant par le registre de risques génériques, la matrice
probabilité x impact, la Déclaration d'Applicabilité (SoA), le programme d'audit interne avec ses
actions correctives et préventives (CAPA), le registre de risques fournisseurs/tiers, le suivi des
formations, les revues de direction, le tableau de bord ISMS créé automatiquement à l'installation
et le suivi de version du plugin. Toutes les captures ci-dessous viennent d'une instance réelle,
avec de vraies données (exemples anonymisés).

### Étape 1 : Installer et activer le plugin

Le plugin s'installe comme n'importe quel plugin GLPI (voir le
[README.md](../README.md#installation) pour la procédure complète). Une fois le code en place,
depuis **Configuration > Plugins**, la ligne "GLPI GRC Manager" affiche son statut "Activé" une
fois l'installation et l'activation terminées.

![Liste des plugins avec GLPI GRC Manager activé](screenshots/tutorial/01-plugin-list.png)

Le plugin ajoute son propre menu **GRC & Conformité**, en rubriques aux noms parlants (Tableau de
bord, Mon espace GRC, Risques, Mesures de sécurité (SoA), Politiques et procédures, Audits et preuves,
Non-conformités et amélioration, Réglementations, Vie privée (RGPD), etc.) ; les écrans d'une même
rubrique sont réunis par une barre d'onglets. Les incidents de sécurité sont dans le menu **Assistance**.

![Menu du plugin](screenshots/tutorial/02-menu-outils.png)

### Étape 2 : Créer un risque dans le registre générique

Depuis **GRC & Conformité > Risques**, la liste est vide tant qu'aucun risque n'a été créé.

![Registre de risques vide](screenshots/tutorial/03-risk-list-empty.png)

Un nouveau risque demande un titre, une catégorie (humain/processus/physique/tiers-fournisseur/
technique), une probabilité et un impact.

![Formulaire de création d'un risque](screenshots/tutorial/04-risk-form-filled.png)

Une fois enregistré, le niveau de risque (faible/moyen/élevé/critique) et le score numérique sont
calculés automatiquement à partir de la probabilité et de l'impact, selon la matrice configurée
(voir étape 3).

![Risque enregistré avec niveau et score calculés](screenshots/tutorial/05-risk-created-level.png)

Le propriétaire du risque peut ensuite fixer une décision de traitement (accepter/mitiger/
transférer/éviter) accompagnée d'une justification.

![Décision de traitement et justification avant enregistrement](screenshots/tutorial/06-risk-treatment-filled.png)

![Décision de traitement enregistrée](screenshots/tutorial/07-risk-treatment-saved.png)

La liste affiche ensuite chaque risque avec des badges colorés pour la catégorie, le niveau de
risque, l'impact et le traitement.

![Registre de risques avec badges colorés](screenshots/tutorial/08-risk-list-with-badges.png)

### Étape 3 : Configurer la matrice probabilité x impact

Depuis **Configuration > Plugins**, l'icône en forme de clé sur la ligne du plugin ouvre l'écran
de configuration de la matrice de risque : chaque combinaison probabilité/impact peut être
associée au niveau de risque de son choix (faible/moyen/élevé/critique), avec un aperçu coloré
mis à jour en direct. Les valeurs par défaut reproduisent le comportement du registre avant que
cet écran n'existe : aucun risque existant ne change de niveau tant que la grille n'est pas
modifiée.

![Matrice de risque probabilité x impact](screenshots/tutorial/09-config-matrix.png)

**Taille de la matrice (4 x 4 ou 5 x 5).** La matrice est en 4 x 4 par défaut. Sous la grille,
« Taille de la matrice » permet de passer en 5 x 5 (très rare, rare, possible, probable, quasi
certaine ; négligeable, faible, moyen, élevé, critique), ou de revenir en 4 x 4. Le changement se
fait en deux étapes, sans rien modifier avant la confirmation :

1. **Correspondance des valeurs** : pour chaque probabilité et chaque impact utilisés aujourd'hui,
   le nombre de risques concernés et la nouvelle valeur proposée (celle qui change le moins de
   niveaux de risque), modifiable ;
2. **Vérifier l'effet et appliquer** : nombre de risques mis à jour, niveaux qui montent ou
   baissent, grille de la nouvelle taille ; une case à cocher confirme la vérification.

Les risques et les risques fournisseurs sont alors convertis ; l'historique de chaque risque garde
l'ancienne et la nouvelle valeur, avec un message qui explique la conversion. Le niveau de risque
reste sur quatre valeurs (faible, moyen, élevé, critique) : l'appétence, les indicateurs et les
contrôles de cohérence ne changent pas. Ce changement demande le droit de modifier la
configuration du plugin et les registres sensibles. Les échelles des études EBIOS RM et des AIPD
ne sont pas concernées.

### Étape 4 : Parcourir la Déclaration d'Applicabilité (SoA)

Depuis **GRC & Conformité > Conformité**, les 93 mesures réelles de l'Annexe A ISO/IEC 27001:2022
sont listées, préchargées à l'installation et marquées "Applicable" par défaut (clause 6.1.3).

![Liste complète des 93 contrôles Annexe A](screenshots/tutorial/10-control-list.png)

La liste peut être filtrée par thème (Organisationnel, Humain, Physique, Technologique) grâce au
formulaire de recherche natif de GLPI.

![Contrôles filtrés sur le thème Technologique](screenshots/tutorial/11-control-list-filtered-theme.png)

Chaque contrôle s'ouvre pour ajuster son applicabilité (applicable/non applicable/partiellement
applicable) et son état de mise en œuvre.

![Formulaire d'un contrôle, applicabilité par défaut](screenshots/tutorial/12-control-form-applicable.png)

Dès que l'applicabilité passe à "Non applicable" ou "Partiellement applicable", une justification
devient obligatoire (clause 6.1.3 d) : tenter d'enregistrer sans la renseigner affiche une erreur
et bloque l'enregistrement.

![Applicabilité partielle avant enregistrement, justification vide](screenshots/tutorial/13-control-form-partial-before-save.png)

![Erreur : justification obligatoire](screenshots/tutorial/14-control-form-justification-error.png)

Une fois la justification renseignée, l'enregistrement réussit.

![Justification renseignée avant enregistrement](screenshots/tutorial/15-control-form-justified-before-save.png)

![Contrôle enregistré avec sa justification](screenshots/tutorial/16-control-form-justified-saved.png)

**Motifs de sélection et mesures compensatoires.** Sous la justification, cochez pourquoi la mesure
est retenue : résultat de l'appréciation des risques, obligation légale ou réglementaire, exigence
contractuelle, attente d'une partie intéressée, bonne pratique (plusieurs motifs possibles). Tant
que personne ne les a renseignés, les motifs déduits des liens sont déjà cochés, avec la mention
« D'après les liens » : un risque lié coche l'appréciation des risques, une obligation du registre
rattachée à ce risque coche le motif légal ou contractuel. Vous pouvez les décocher. Pour une
mesure non applicable ou partiellement applicable, quatre champs apparaissent : catégorie
d'exclusion (activité absente, assurée par un prestataire certifié, hors du périmètre du SMSI),
mesures compensatoires choisies parmi les autres mesures de la même SoA, description libre et
risque résiduel. Exemple fictif : A.7.4 non applicable, aucun local propre, hébergement chez un
prestataire certifié ; mesure compensatoire A.5.20 (clause d'audit du contrat). La justification
reste obligatoire. Ces informations figurent dans la liste (filtres « Motifs de sélection »,
« Catégorie d'exclusion », « Risque résiduel »), dans l'export CSV et dans le PDF, avec une synthèse
par thème (mesures applicables, exclues, mises en œuvre, en cours, planifiées). Une SoA déjà
approuvée n'est pas modifiée : ce que vous ajoutez entre dans la version suivante à faire approuver.

### Étape 5 : Créer un audit et une non-conformité, jusqu'à la clôture CAPA

Depuis **GRC & Conformité > Audits et preuves**, la liste est vide tant qu'aucun audit n'existe.

![Liste des audits internes vide](screenshots/tutorial/17-audit-list-empty.png)

Un audit se définit par un titre, un statut, une date planifiée et un périmètre libre.

![Formulaire de création d'un audit](screenshots/tutorial/18-audit-form-filled.png)

![Audit enregistré](screenshots/tutorial/19-audit-saved.png)

Les documents de l'audit (plan d'audit, preuves collectées, rapport signé) et de ses constats ne se
lisent que par son **équipe** : l'auditeur et le responsable de la fiche, les membres ajoutés dans
l'onglet **Équipe** (auditeurs, ou audités en lecture seule) et le **groupe RSSI** choisi dans la
configuration du plugin. Le droit Documents de GLPI ne suffit pas. L'onglet **Accès aux documents**
liste chaque téléchargement (date, utilisateur, document) et l'onglet **Notes** garde les notes de
travail datées, avec leur auteur.

**Audit interne selon l'ISO 19011** (ISO 27001 9.2) :

1. **Programme pluriannuel** : la page **Programme d'audit pluriannuel** de la rubrique présente les
   processus du SMSI (les activités de la matrice des responsabilités) par année du cycle de
   certification (3 ans, année de départ choisie sur la page). Un processus en rouge n'a aucun audit
   sur le cycle, en orange son audit est en retard. Les exigences du SMSI qu'aucune grille d'audit du
   cycle ne couvre sont aussi signalées.
2. **Processus audités** : dans l'onglet **Programme et indépendance** de l'audit, choisissez les
   processus qu'il audite.
3. **Indépendance** : un auditeur (celui de la fiche ou un auditeur de l'équipe) qui réalise ou
   approuve un processus audité dans la matrice des responsabilités, en son nom ou par un groupe, est
   en conflit. L'audit ne peut être ni démarré ni terminé tant que chaque conflit n'a pas de
   justification, conservée avec son auteur, sa date et dans l'historique de l'audit.
4. **Compétence** : choisissez sur la page du programme les formations qui qualifient un auditeur
   interne (par exemple « Auditeur interne ISO 27001 »). L'onglet **Équipe** indique alors pour
   chaque auditeur s'il est qualifié, si sa qualification est à renouveler ou s'il n'en a aucune.
5. **Remise du rapport à la direction** : saisissez la date de remise et le destinataire dans le même
   onglet. Ils figurent dans le dossier de revue de direction (9.3.2 d 3).
6. **Objectifs et critères** : sur la fiche de l'audit, renseignez ses **Objectifs** (ce que l'audit
   doit établir) et ses **Critères d'audit** (articles de la norme, politiques, procédures auxquels
   les preuves sont comparées), à côté du périmètre.
7. **Points de contrôle** : l'encadré **Points de contrôle de l'audit**, en tête de l'onglet
   **Programme et indépendance**, indique en couleur ce que l'auditeur de certification vérifiera :
   objectifs, périmètre et critères définis, processus choisis, auditeurs désignés, qualifiés et
   indépendants, rapport remis à la direction. La page du programme reprend ces points pour chaque
   audit du cycle et signale les audits incomplets. Le rapport PDF de l'audit les reprend aussi, avec
   la compétence des auditeurs et la justification de chaque conflit.
8. **Indépendance par les mesures auditées** : un processus dont la matrice des responsabilités porte
   une mesure de l'Annexe A auditée (ligne « mesure » de la grille de l'audit, ou mesure liée sur la
   fiche) est contrôlé aussi, même s'il n'est pas choisi dans l'onglet. Le conflit indique les
   mesures concernées (« Par les mesures auditées A.8.13 ») et se justifie de la même façon.
9. **Planifier depuis le programme** : sur la page du programme, le bouton **Planifier** d'une case
   sans audit à venir (cette année ou une année suivante) crée un audit interne pour ce processus et
   cette année, dans l'entité du processus, et ouvre sa fiche. Complétez ensuite ses objectifs, son
   périmètre, ses critères et ses auditeurs.

Depuis l'onglet **Non-conformités** de la rubrique, une non-conformité peut être liée à cet audit interne, avec
une sévérité, une échéance, une description et une cause racine.

![Liste des non-conformités vide](screenshots/tutorial/20-nonconformity-list-empty.png)

![Formulaire d'une non-conformité liée à l'audit, statut ouverte](screenshots/tutorial/21-nonconformity-form-open.png)

Le cycle CAPA (clause 10.2 ISO/IEC 27001:2022) impose une action corrective avant de pouvoir
clôturer ou vérifier une non-conformité : tenter de passer au statut "Vérifiée" sans action
corrective renseignée bloque l'enregistrement.

![Passage au statut Vérifiée avant enregistrement, action corrective vide](screenshots/tutorial/22-nonconformity-closure-before-save.png)

![Erreur : action corrective obligatoire](screenshots/tutorial/23-nonconformity-closure-error.png)

Une fois l'action corrective (et, le cas échéant, l'action préventive) renseignée, la
non-conformité peut être vérifiée : la date de vérification de clôture est alors automatiquement
renseignée à la date du jour si elle est restée vide.

![Action corrective et préventive renseignées, statut Vérifiée](screenshots/tutorial/24-nonconformity-capa-filled.png)

![Non-conformité clôturée, date de vérification auto-renseignée](screenshots/tutorial/25-nonconformity-closed.png)

#### Audits de certification et constats de l'organisme

Un audit est **interne** (article 9.2) ou mené par l'**organisme de certification** : champ
**Type d'audit** (audit de certification initial, audit de surveillance 1 ou 2, audit de
renouvellement). Pour un audit de certification, la fiche demande l'organisme (un fournisseur GLPI,
**Gestion > Fournisseurs**), l'auditeur responsable et le référentiel avec son édition (par exemple
ISO/IEC 27001:2022). Les audits existants restent des audits internes.

Dans l'onglet **Constats** d'un audit de certification, chaque constat se saisit avec le
vocabulaire de l'organisme : **non-conformité majeure**, **non-conformité mineure**, **point
sensible** ou **piste de progrès**, avec la référence de l'organisme (par exemple GVE-36), le
processus audité, la clause ou la mesure et le site (un lieu GLPI). Le traitement est le même que
pour une non-conformité interne (cause, action corrective, responsable, échéance, preuves dans
l'onglet **Documents**, vérification) ; l'action corrective n'est obligatoire que pour une
non-conformité.

L'écran **Audits et preuves > Constats des audits précédents** liste les constats de chaque
audit de certification avec leur état de levée (non levé, action en cours, action réalisée à
vérifier, levé) et leurs preuves. Il se filtre par audit ou sur les seuls constats non levés, et
s'exporte en PDF : c'est le document à remettre à l'auditeur à la réunion d'ouverture de l'audit
suivant. La **Préparation à la certification** rappelle, dans l'étape « Traiter les
non-conformités », le nombre de constats précédents non levés.

La liste des audits affiche la colonne **Type d'audit** juste après le titre.

### Étape 6 : Ajouter les indicateurs à un tableau de bord

Le plugin ajoute ses propres cartes à l'éditeur de tableau de bord natif de GLPI : aucun écran à
part. Depuis un tableau de bord, mode édition, cliquer sur une case vide ouvre "Ajouter une
carte" : les cartes du plugin apparaissent groupées sous "GRC Manager" (risques ouverts par
niveau et par catégorie, contrôles SoA revus et par applicabilité, non-conformités ouvertes,
actions correctives/préventives en retard, audits par statut...).

![Ajout d'une carte KPI du plugin, groupe GRC Manager](screenshots/tutorial/26-dashboard-add-card.png)

Une fois ajoutée, la carte affiche la donnée réelle, ici le nombre de risques ouverts du
registre.

![Carte KPI du plugin ajoutée au tableau de bord](screenshots/tutorial/27-dashboard-card-added.png)

### Étape 7 : Créer un risque dans le registre fournisseurs/tiers

Depuis **Gestion > Sécurité des fournisseurs > Risques fournisseurs**, la liste affiche les risques fournisseurs déjà
enregistrés sur cette instance.

![Registre de risques fournisseurs](screenshots/tutorial/28-supplierrisk-list.png)

Un nouveau risque fournisseur reprend exactement les mêmes champs catégorie/probabilité/impact
que le registre générique (voir étape 2), avec en plus un fournisseur GLPI natif (itemtype
`Supplier` du cœur GLPI) obligatoire : ce registre couvre la dépendance à un tiers (clause
6.1.2/8.2, Annexe A.5.19-A.5.22).

![Formulaire de création d'un risque fournisseur](screenshots/tutorial/29-supplierrisk-form-filled.png)

Comme pour le registre générique, le niveau de risque et le score sont calculés automatiquement
à l'enregistrement, selon la même matrice probabilité x impact configurée à l'étape 3.

![Risque fournisseur enregistré avec niveau calculé](screenshots/tutorial/30-supplierrisk-created-level.png)

Le même cycle de décision de traitement (accepter/mitiger/transférer/éviter) et de justification
que le registre générique s'applique ensuite.

![Décision de traitement et justification avant enregistrement](screenshots/tutorial/31-supplierrisk-treatment-filled.png)

![Décision de traitement enregistrée](screenshots/tutorial/32-supplierrisk-treatment-saved.png)

La liste affiche ensuite chaque risque fournisseur avec le fournisseur GLPI lié et les mêmes
badges colorés que le registre générique.

![Registre de risques fournisseurs avec badges colorés](screenshots/tutorial/33-supplierrisk-list-with-badges.png)

### Étape 8 : Évaluer un fournisseur avec des questionnaires

L'onglet **Questionnaires** d'un risque fournisseur liste ses évaluations : modèle utilisé, domaine
(sécurité de l'information, données personnelles, intelligence artificielle...), statut, score et
évolution depuis la précédente évaluation du même domaine.

1. Depuis la liste des risques fournisseurs, le bouton **Modèles de questionnaire** ouvre la
   bibliothèque des modèles. Le modèle **Questionnaire historique** reprend les douze questions
   d'origine ; créez vos propres modèles (ou copiez-en un avec **Dupliquer ce modèle**).
2. Dans l'onglet **Questions** d'un modèle, écrivez les questions par section, avec la réponse
   attendue (« Non » pour une question comme « Avez-vous subi une violation de données ces
   12 derniers mois ? »), la pondération (0 à 10) et, si besoin, **Pièce exigée**. Chaque
   changement crée une nouvelle version du modèle ; les évaluations déjà démarrées gardent leurs
   questions.
3. Sur le risque fournisseur, choisissez un modèle et cliquez sur **Démarrer une évaluation**.
4. Dans l'onglet **Questionnaire** de l'évaluation, choisissez la réponse du fournisseur pour chaque
   question, ajoutez un commentaire et, pour une question qui l'exige, la pièce justificative
   (certificat ISO 27001, rapport SOC 2, politique...). Elle rejoint l'onglet Documents du risque
   fournisseur, lisible avec ses seuls droits.
5. Cliquez sur **Enregistrer et marquer comme terminée** : l'évaluation est figée (elle se rouvre
   au besoin). La dernière évaluation terminée du domaine sécurité donne le score affiché sur le
   risque et sur le tableau de bord ; le niveau de risque reste celui saisi par l'équipe.

### Étape 9 : Suivre une formation et la réalisation par participant

Depuis **GRC & Conformité > Opérations > Formations**, la liste affiche les sessions déjà enregistrées.

![Liste des formations](screenshots/tutorial/34-training-list.png)

Une formation se définit par un titre, un format (présentiel/e-learning/autre), une date de
réalisation, un public cible, un caractère obligatoire ou non et, le cas échéant, une périodicité
de renouvellement en mois (clauses 7.2 « compétence » et 7.3 « sensibilisation »). Les
participants, de vrais utilisateurs GLPI, sont sélectionnés dans le même formulaire.

![Formulaire de création d'une formation avec participants sélectionnés](screenshots/tutorial/35-training-form-filled.png)

Une formation donnée plusieurs fois a plusieurs **sessions** : depuis l'onglet **Sessions** de la
formation, « Ajouter une session » ouvre un formulaire prérempli (titre, format, note maximale,
seuil) où l'on renseigne la date, le formateur, le lieu ou le lien et les participants. Chaque
session garde ses propres documents (feuille d'émargement, support, quiz) ; l'onglet liste les
sessions avec leur taux de réussite, et le taux de réussite de la formation, toutes sessions.

L'onglet **Copies de quiz** d'une session reçoit la copie corrigée de chaque participant. Une copie
est une donnée personnelle : seuls le participant, le formateur de la session et le groupe RSSI la
lisent, et chaque téléchargement est historisé. Le participant retrouve ses formations, ses notes et
ses copies dans l'onglet **Mes formations** de ses préférences, sans droit sur le plugin.

Une fois enregistrée, un tableau de suivi individuel apparaît sous le formulaire : un statut de
réalisation (en attente/terminée/dispensé) et une date par participant.

![Formation enregistrée avec le tableau de suivi des participants](screenshots/tutorial/36-training-saved-participants.png)

Faire passer un participant au statut « Terminée » avec sa date de réalisation, puis enregistrer :
son suivi individuel est à jour, et la formation compte désormais dans le taux de réalisation
affiché au tableau de bord (voir étape 11).

![Statut de réalisation d'un participant mis à jour](screenshots/tutorial/37-training-completion-recorded.png)

### Étape 10 : Enregistrer une revue de direction

Depuis **GRC & Conformité > Non-conformités et amélioration > Revues de direction**, la liste affiche les revues déjà enregistrées.

![Liste des revues de direction](screenshots/tutorial/38-managementreview-list.png)

Une revue de direction (clause 9.3) se définit par un titre, un statut (planifiée/terminée), des
participants, un ordre du jour et les décisions/actions qui en ressortent. Si le statut est
positionné à « Terminée » sans indiquer de date de revue, celle-ci est automatiquement renseignée
à la date du jour lors de l'enregistrement.

![Formulaire d'une revue de direction, statut Terminée, date de revue laissée vide](screenshots/tutorial/39-managementreview-form-filled.png)

![Revue de direction enregistrée, date de revue auto-renseignée à la date du jour](screenshots/tutorial/40-managementreview-saved.png)

### Étape 11 : Consulter le tableau de bord ISMS par défaut

Depuis la v1.0.0, l'installation du plugin crée automatiquement un tableau de bord natif GLPI
« GRC Manager - Vue d'ensemble ISMS », visible par tout utilisateur disposant du droit natif
« Tableaux de bord » (sélecteur en haut de n'importe quel tableau de bord GLPI) : une installation
fraîche affiche d'emblée une vue d'ensemble ISMS au lieu d'un écran vide à composer soi-même. Il
reprend les mêmes cartes KPI du plugin déjà présentées à l'étape 6, organisées en une rangée de
chiffres clés, une rangée d'indicateurs de progression, puis des répartitions par registre.

![Tableau de bord ISMS par défaut, créé automatiquement à l'installation](screenshots/tutorial/41-dashboard-default-isms.png)

### Étape 12 : Suivre la version du plugin

Depuis **Configuration > Plugins**, l'icône en forme de clé ouvre le même écran de configuration
qu'à l'étape 3 (matrice de risque) : une carte en haut de l'écran compare désormais la version
installée à la dernière version publiée sur GitHub (mise en cache 24 h), avec un badge orange en
cas d'écart et vert lorsque l'instance est à jour.

![Carte de suivi de version du plugin sur l'écran de configuration](screenshots/tutorial/42-config-version-badge.png)

---

> Les étapes 12 à 18 ont été capturées sur GLPI 12 avec la version 2.6.0 (données fictives). Depuis
> la 2.0, les écrans du plugin sont regroupés dans le menu **GRC & Conformité**.

### Étape 13 : Lancer une campagne de revue des accès

Depuis **GRC & Conformité > Opérations > Revues des accès**, une campagne liste les comptes à revoir et les
confie à leurs responsables (supérieur hiérarchique, responsable de groupe ou pilote). Chaque
responsable traite ses lignes depuis **Mes revues d'accès** : conserver, modifier ou retirer. Un
droit à retirer devient un ticket ; le plugin ne retire jamais un droit lui-même. À la clôture, un
rapport PDF est joint à la campagne et à la mesure de l'Annexe A concernée.

![Campagnes de revue des accès](screenshots/tutorial/43-access-review-list.png)

**Revue pré-remplie par des règles.** Au lancement, chaque compte arrive avec une suggestion et sa
raison, calculées à partir de ce que GLPI sait déjà, sans IA ni service extérieur :

- **Retirer** (badge rouge) : compte supprimé de l'annuaire, date de fin du compte dépassée, ou
  départ enregistré dans assetsign dont la date est passée ;
- **À examiner** (badge orange) : départ ou fin du compte dans les prochains jours, aucune connexion
  depuis N jours ou compte jamais utilisé, groupes changés sans revue des profils, profil à
  privilèges (la raison précise quand aucune MFA n'est connue, d'après la page **Couverture MFA**) ;
- **Garder** (badge vert) : aucun signal d'alerte.

1. Sur le formulaire de la campagne, réglez l'encadré **Règles de suggestion** : durée
   d'inactivité, horizon du départ proche, profils à privilèges, MFA, changements de groupes.
2. Lancez la campagne. L'onglet **Comptes à revoir** compte les suggestions et ajoute la colonne
   **Suggestion et raison** ; le bouton proposé par les règles porte une ampoule.
3. Le relecteur décide toujours lui-même. Garder un compte que les règles proposent de retirer
   demande un commentaire (par exemple un contrat prolongé) ; une décision opposée à la suggestion
   est signalée dans l'onglet et dans le rapport PDF.
4. Pendant la campagne, **Mettre à jour les suggestions** recalcule les comptes encore à revoir ;
   les comptes déjà décidés gardent la suggestion que leur relecteur a vue.

### Étape 14 : Dater la validité des preuves

Sur une mesure, un risque fournisseur, un audit ou une politique, l'onglet **Validités des
preuves** donne une date de fin de validité à chaque document rattaché (certificat, rapport,
attestation). Le responsable est prévenu 30 jours avant ; à l'expiration, un ticket « Renouveler la
preuve » est ouvert. **GRC & Conformité > Conformité > Preuves** les rassemble toutes.

![Liste des preuves datées](screenshots/tutorial/44-evidence-validity-list.png)

### Étape 15 : Renouveler une preuve depuis un dossier ou SharePoint

Une preuve produite régulièrement (rapport de sauvegarde, revue des journaux, certificat renouvelé)
peut suivre l'endroit où elle est déposée. Un administrateur règle d'abord, dans **Configuration >
Plugins > GRC Manager**, onglet **Connecteurs**, le bloc **Preuves : sources surveillées** : le dossier
des preuves (sous le dossier des fichiers de GLPI) et, s'il le souhaite, les bibliothèques
SharePoint autorisées, une par ligne (`https://exemple.sharepoint.com/sites/Qualite | Documents`),
lues par la connexion Microsoft Entra ID déjà configurée.

Dans l'onglet **Validités des preuves** de l'élément, enregistrez d'abord une validité, puis, dans
**Renouvellement depuis une source surveillée**, choisissez la source (sous-dossier du serveur ou
bibliothèque SharePoint) et la durée de validité, et enregistrez. **Vérifier maintenant** cherche un
fichier plus récent ; s'il y en a un, GRC propose une nouvelle date (date du fichier + durée).
**Renouveler la validité** l'applique, **Ignorer ce fichier** l'écarte : les deux sont inscrits au
journal d'audit. Rien ne change sans ce clic, et rien n'est écrit dans le dossier ni dans SharePoint.
L'action automatique quotidienne `evidencesourcewatch`, désactivée par défaut, fait la même
vérification chaque jour.

### Étape 16 : Planifier les revues périodiques

**GRC & Conformité > Opérations > Revues périodiques** propose onze revues (droits d'accès, comptes à
privilèges, matrice des flux, registre des risques, fournisseurs, politiques, SoA, obligations,
tests de restauration et de PCA, journaux de sécurité). **Activer** une revue crée un ticket
récurrent GLPI attribué au responsable choisi, avec sa check-list. Quand le ticket est résolu, la
date de la dernière revue s'affiche : c'est la preuve attendue par l'auditeur. Une revue non faite
sur sa période passe « En retard ».

![Revues périodiques, une revue active avec sa dernière date de revue](screenshots/tutorial/45-periodic-reviews.png)

### Étape 17 : Tenir la matrice des flux réseau

**GRC & Conformité > Sécurité technique > Matrice des flux** recense les flux autorisés : source et destination (un
actif GLPI ou un réseau, une zone, une adresse), protocole, ports, justification, propriétaire et
date de fin. Les contrôles automatiques signalent les flux sans justification ou sans propriétaire,
expirés, et les services d'administration publiés sur Internet.

![Matrice des flux avec ses contrôles](screenshots/tutorial/46-network-flow-matrix.png)

Une matrice existante s'importe en CSV, avec une simulation qui n'écrit rien ; réimporter le même
fichier ne crée pas de doublon.

![Import CSV de la matrice des flux](screenshots/tutorial/47-network-flow-import.png)

Avec le plugin Inventaire Docker, le bouton **Proposer le flux** d'une exposition (port publié,
route Traefik, ingress) ouvre un nouveau flux déjà rempli : type, nom, source, application de
destination, protocole et ports. Un encadré « Flux proposé » le signale ; vérifiez les valeurs,
ajoutez la justification et le propriétaire, puis **Ajouter** : rien n'est enregistré avant.

### Étape 18 : Vérifier l'hygiène des comptes

**GRC & Conformité > Opérations > Hygiène des comptes** liste les comptes actifs à vérifier : supprimés de
l'annuaire, date de fin dépassée, sans connexion depuis N jours ou jamais utilisés, en double.
Cochez les comptes et ouvrez un ticket de revue ; aucun compte n'est désactivé automatiquement.

![Hygiène des comptes](screenshots/tutorial/48-account-hygiene.png)

### Étape 19 : Voir l'activité d'un compte

**GRC & Conformité > Accès et comptes > Comptes > Activité d'un compte** montre ce qu'un compte a fait dans GLPI
sur une période, à partir des traces que GLPI garde déjà : éléments créés, modifiés, mis à la
corbeille ou liés (historique de chaque élément), connexions réussies, échouées ou refusées et prises
d'identité (journal des événements), documents téléchargés. Utile pour un incident de sécurité, un
compte compromis, un départ conflictuel, ou pour montrer que la journalisation fonctionne (mesures
A.8.15 et A.5.28).

1. Choisissez le compte et la période (les 30 derniers jours par défaut), au besoin un type d'élément
   ou un type d'action, puis cliquez sur **Voir l'activité**.
2. Seuls les éléments que vous pouvez lire sont détaillés ; les autres sont comptés sans être nommés.
   Une action faite sous une identité prise est signalée par un badge.
3. **Exporter (CSV)** ou **Exporter (PDF)** ; ou choisissez un incident ouvert et cliquez sur
   **Joindre à l'incident** : le CSV et le PDF (qui porte l'empreinte du CSV) sont scellés dans
   l'onglet « Intégrité et preuves » de l'incident.

L'écran est réservé au droit des registres sensibles avec la lecture des utilisateurs ; les connexions
exigent en plus le droit de lire les journaux de GLPI. Chaque consultation et chaque export est inscrit
au journal d'audit de sécurité.

GLPI ne note pas l'ouverture d'un document. Pour la noter, activez **Noter les téléchargements de tous
les documents** dans la configuration du plugin (onglet **Personnes et politiques**) : durée de
conservation (180 jours par défaut, 3 ans au plus) et comptes techniques exclus (agent d'inventaire,
collecteur). Ce sont des données personnelles : inscrivez ce traitement au registre des traitements et
informez les utilisateurs. Les téléchargements des documents restreints du plugin sont toujours notés.

### Étape 20 : Escalader un ticket en incident de sécurité

Sur un ticket classique (« j'ai cliqué sur un lien bizarre »), la section **Sécurité** du panneau
de droite propose **Escalader en incident de sécurité** : l'incident reprend le titre, la
description, le demandeur et les éléments liés, et le ticket garde son statut. Une fois qualifié,
la section affiche le lien vers l'incident. L'action existe aussi en action groupée sur la liste
des tickets.

![Section Sécurité d'un ticket qualifié en incident](screenshots/tutorial/50-ticket-security-section.png)

### Étape 21 : Suivre le calendrier de conformité

**GRC & Conformité > Tableau de bord > Calendrier de conformité** réunit les événements saisis (audit de
certification ou de surveillance, test d'intrusion, exercice de crise…) et les échéances des autres
registres : audits, revues de direction, revues des accès, revues périodiques, politiques,
obligations, preuves. Il s'exporte en iCal.

![Calendrier de conformité](screenshots/tutorial/49-compliance-calendar.png)

Chaque échéance apparaît aussi dans le **planning GLPI** de son responsable, en lecture seule.

![Échéances de conformité dans le planning GLPI](screenshots/tutorial/51-planning-compliance-events.png)

### Étape 22 : Découper le SMSI par entité (périmètres)

Avec plusieurs entités GLPI (par exemple « Filiale Nord » et « Filiale Sud » sous l'entité racine),
chaque risque appartient à une entité : un utilisateur limité à Filiale Nord ne voit que les risques
de Filiale Nord. Pour qu'une filiale tienne sa propre Déclaration d'Applicabilité :

1. Choisissez l'entité Filiale Nord dans le sélecteur d'entité de GLPI.
2. Ouvrez Conformité > Contrôles Annexe A : l'encadré indique « Filiale Nord suit la SoA de Entité
   racine ». Cliquez sur **Créer la SoA de cette entité** et confirmez.
3. Les 93 mesures de Filiale Nord reprennent l'applicabilité et les justifications de la SoA commune ;
   revoyez-les une à une, puis demandez l'approbation de la direction comme pour la SoA commune.
4. Revenez à l'entité racine en vue arborescente : Tableau de bord > **Périmètres** compare les deux
   filiales (SoA suivie, taux de mise en œuvre, version approuvée, risques ouverts par niveau,
   non-conformités ouvertes par gravité).
5. Les audits suivent la même logique : créé dans Filiale Nord, un audit, ses constats et ses demandes
   de preuves ne sont visibles que de Filiale Nord (et de l'entité racine en vue arborescente). Les
   listes de l'équipe, des preuves et de l'accès auditeur ne proposent que les comptes qui ont un
   profil dans Filiale Nord. Les actions de traitement d'un risque suivent l'entité du risque.
6. Les autres registres aussi : un risque fournisseur, une formation, une revue de direction, un
   objectif, une obligation, une dérogation, un flux réseau ou une étude EBIOS créé dans Filiale
   Nord reste dans Filiale Nord. Après une mise à jour, ouvrez chaque liste à l'entité racine,
   cochez les éléments d'une filiale, puis **Actions > Modifier > Entité** pour les y ranger.

### Étape 23 : Décrire le contexte de l'organisation (articles 4.1 et 4.2)

1. Ouvrez Conformité > **Contexte de l'organisation**. L'encadré « À quoi sert cette page ? » rappelle
   ce qui est attendu.
2. Cliquez sur **Répondre à la question** dans l'encadré du changement climatique : dites s'il est
   pertinent (« Retenu par le système de management ») ou non (« Non retenu ») et écrivez pourquoi.
   Tant que ce n'est pas fait, l'exigence 4.1 ne peut pas passer à « Conforme ».
3. **Ajouter un enjeu** : par exemple « Nouvelle loi cyber », externe, catégorie réglementaire, avec
   son effet sur le système de management et les risques liés.
4. **Ajouter une partie intéressée** : par exemple « Clients grands comptes », type client, qui
   attendent une notification d'incident sous 24 h. Choisissez « Retenu par le système de management »,
   écrivez l'exigence retenue, puis liez l'obligation contractuelle et la mesure A.5.24. Une partie peut être
   un fournisseur ou un groupe déjà enregistré dans GLPI.
5. Donnez un propriétaire et une date de revue : il reçoit un rappel 30 jours avant. La première
   fiche fait passer l'exigence 4.1 (enjeu) ou 4.2 (partie) de « Non commencé » à « En cours ».
6. La fiche d'une revue de direction résume le contexte : nombre d'enjeux et de parties, fiches
   modifiées depuis la revue précédente, revues dépassées. Pour l'auditeur, exportez la liste
   (CSV ou PDF) avec le bouton d'export de GLPI.

### Étape 24 : Décrire les compétences requises et suivre les écarts (article 7.2)

1. Ouvrez la rubrique Revue des accès > **Compétences**. Cliquez sur **Ajouter les fonctions par
   défaut manquantes** : RSSI, DPO, direction, administrateur, développeur, technicien et tout le
   personnel arrivent avec leurs compétences requises (niveau attendu et façon de l'acquérir).
2. Ouvrez une fonction, par exemple « Administrateur systèmes et réseaux ». Décrivez sa mission, puis
   indiquez qui l'exerce : un utilisateur, un groupe (par exemple « Équipe infrastructure ») ou un
   titre de GLPI (par exemple « Technicien / Technicienne », tel que créé par le plugin Configuration
   GLPI Auto). Ajustez les compétences requises si besoin.
3. Dans le **Catalogue des compétences**, ouvrez une compétence et liez les formations du plugin qui
   la donnent, avec le niveau atteint. Une personne qui réussit la formation (ou l'une de ses
   sessions) acquiert la compétence ; si la formation se renouvelle, la compétence expire avec elle.
4. Pour un certificat, un diplôme ou l'expérience constatée à l'entretien annuel, utilisez
   **Déclarer une compétence avec sa preuve** : la référence de la preuve est obligatoire, et le
   fichier se joint dans l'onglet Documents (il ne se lit qu'avec les droits de la déclaration).
5. La matrice **Personnes et compétences** montre, pour chaque titulaire, le niveau acquis et le
   niveau attendu. Sous la matrice, chaque écart propose une action : la formation à planifier, ou
   la preuve à déclarer. Rien n'est modifié automatiquement.
6. Chaque fonction a sa **fiche de poste sécurité** en PDF. Avant l'audit, cliquez sur **Archiver
   comme preuve** : le dossier daté (fiches de poste et écarts) est joint à l'exigence 7.2, dont la
   fiche résume l'état des compétences.
7. Chacun retrouve ses propres compétences dans ses préférences (onglet « Mes compétences »). Le
   responsable voit la matrice et l'onglet « Compétences » de chaque utilisateur, avec le droit du
   plugin et la lecture des utilisateurs, pour les personnes de ses entités.
8. Un écart pour lequel la personne est déjà inscrite à une formation (ou à une session) qui donne la
   compétence au niveau attendu affiche **Formation prévue**. La carte **Formations à planifier**
   liste, pour chaque formation qui comble un écart, les personnes pas encore inscrites : **Préparer
   une session** ouvre une nouvelle session de la formation avec ces personnes présélectionnées.
   Vérifiez la date et la liste, puis cliquez sur « Ajouter » : rien n'est enregistré avant.
9. Sur la page **Préparation à la certification**, l'étape « Définir et vérifier les compétences »
   (7.2) est faite quand chaque fonction a ses compétences exigées et ses titulaires, que chaque écart
   a une formation planifiée et que le dossier des compétences est archivé. La carte de tableau de
   bord « Couverture des compétences exigées (%) » suit les mêmes chiffres.
10. Si vos responsabilités sont déjà décrites dans la **Matrice des responsabilités**, une fonction
    peut en reprendre les titulaires : dans la fiche de la fonction, choisissez une **Activité de la
    matrice des responsabilités** et le **Rôle dans l'activité** (par exemple « Sauvegardes » et
    « Réalise »), puis enregistrez. Les personnes et les groupes qui tiennent ce rôle tiennent la
    fonction, avec le badge « Suit la matrice des responsabilités » : quand la matrice change, la
    fonction suit, sans rien recopier.
11. Chaque semaine, la tâche automatique « competencegaps » envoie au responsable de la préparation
    à la certification (et au groupe RSSI) la notification **Écarts de compétence sans formation
    planifiée** : chaque nouvel écart, avec la formation à planifier. Un écart n'est signalé qu'une
    fois. Les destinataires se règlent dans Configuration > Notifications ; seuls ceux qui lisent le
    plugin et les utilisateurs sur toutes les entités la reçoivent. Rien n'est modifié
    automatiquement.

### Étape 25 : Tenir le registre des contacts officiels (mesures A.5.5 et A.5.6)

1. Ouvrez Conformité > **Contacts officiels** (onglet à côté de « Contexte de l'organisation »).
   L'encadré « À quoi sert cette page ? » rappelle ce qui est attendu.
2. Cliquez sur **Ajouter un contact officiel**. La fiche est une partie intéressée du contexte, déjà
   cochée « Contact officiel » : il n'y a pas de second registre à tenir. Une partie existante (un
   assureur, un hébergeur enregistré comme fournisseur) devient un contact officiel en cochant la
   case sur sa fiche.
3. Renseignez par exemple « Autorité de protection des données (fictive) » : catégorie « Autorité de
   contrôle », coordonnées (téléphone, formulaire en ligne), **quand le contacter** (« Violation de
   données présentant un risque pour les personnes, RGPD article 33 »), **délai** (« 72 heures »),
   l'interlocuteur interne habilité (le DPO) et, en secours, un groupe (la cellule de crise). Cochez
   « À contacter pour une violation de données personnelles ».
4. Ajoutez de même le CSIRT national et la police (cochez « À contacter pour un incident de
   sécurité »), votre assureur et les groupes d'intérêt que vous suivez (catégorie « Groupe
   d'intérêt », preuve de la mesure A.5.6).
5. Après avoir vérifié les coordonnées, cliquez sur **Enregistrer la vérification** : la date et
   votre nom sont conservés dans l'historique. Un contact non vérifié depuis 12 mois est signalé dans
   le registre, et son propriétaire reçoit une relance (au plus une fois par mois).
6. Cliquez sur **Imprimer le registre (PDF)** et gardez la copie avec le plan de gestion de crise :
   elle reste utilisable si GLPI est indisponible.
7. Depuis un incident de sécurité ou une violation de données, l'onglet **Contacts officiels** affiche
   les contacts à prévenir, avec le délai et la personne habilitée. Seuls les contacts de l'entité de
   l'incident ou d'une entité parente (fiche visible des sous-entités) sont proposés.
8. Sur la fiche des mesures A.5.5 et A.5.6 de la SoA, le cadre « Registre des contacts officiels »
   montre le nombre de contacts, vérifiés ou à vérifier, les prises de contact tracées depuis
   12 mois, avec le lien vers le registre et son PDF.
9. Renseignez aussi le **délai en heures** du contact (72 pour l'autorité de protection des données,
   24 pour l'alerte précoce du CSIRT) : l'onglet **Contacts officiels** d'un incident ou d'une
   violation affiche alors l'échéance de chaque contact, comptée depuis la détection de l'incident
   ou la prise de connaissance de la violation.
10. Quand vous avez appelé ou écrit au contact, cliquez sur **Tracer une prise de contact** sur sa
    ligne : date et heure, référence du dossier (par exemple « DOSSIER-FICTIF-001 »), commentaire.
    Si vous décidez qu'il n'avait pas à être prévenu, choisissez « Non nécessaire (décision) » et
    donnez le motif. Le badge passe à « Prévenu dans le délai », « Prévenu en retard » ou « Non
    nécessaire (décision tracée) ». Rien n'est envoyé depuis le plugin.
11. La fiche du contact a un onglet **Prises de contact tracées** : l'historique de vos relations
    avec cette autorité ou ce groupe d'intérêt, à montrer à l'auditeur.
12. Si un contact ne concerne que certains incidents (le CERT sectoriel pour les logiciels
    malveillants, par exemple), choisissez ces types dans **Seulement pour ces types d'incident** :
    il n'est alors proposé que sur les incidents de ce type. Laissé vide, il est proposé sur tous
    les incidents. Un incident de type « Violation de données » propose aussi les contacts à
    prévenir pour une violation de données personnelles.
13. Dans l'onglet **Communication de crise** d'un incident, un modèle dont la liste de diffusion
    contient un contact officiel propose la case **Tracer aussi une prise de contact avec les
    contacts officiels cochés** : en enregistrant le message envoyé, la prise de contact est tracée
    en même temps (badge « Depuis une communication de crise » dans l'onglet Contacts officiels).
14. Après chaque revue du registre, cliquez sur **Archiver sur les mesures A.5.5 et A.5.6** : le
    PDF daté est joint aux deux mesures de la SoA (onglet Documents), et les derniers registres
    archivés sont listés en tête du registre.
15. Les contacts officiels figurent aussi à la fin du **plan de continuité (PDF)** des processus
    métier, et dans la salle de crise d'un exercice ou d'une crise réelle (cadre « Contacts officiels
    à prévenir », repris dans le rapport de l'exercice).

### Étape 26 : Vérifier les licences logicielles (mesure A.5.32)

Le plugin lit les logiciels et les licences déjà enregistrés dans GLPI (Parc > Logiciels, onglet
Licences) ; il ne modifie rien. Il faut le droit « Registres sensibles » du plugin, et les droits
natifs de lecture des logiciels et des licences.

1. Ouvrez Sécurité technique > **Licences logicielles**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. En bas de la page, vérifiez la liste des **éditeurs commerciaux surveillés** (Microsoft, Adobe,
   Oracle, Autodesk...) : c'est le champ « Fabricant » du logiciel dans GLPI. La seconde liste
   écarte les outils gratuits de ces éditeurs (« Redistributable », « Acrobat Reader »...). Seule
   une personne qui peut modifier la configuration du plugin change ces listes, avec le bouton
   **Modifier dans la configuration** (Configuration > Plugins > GRC Manager, onglet **Parc**).
3. Les compteurs donnent le nombre de constats, regroupés ensuite par entité :
   - **Logiciel commercial sans licence** : un logiciel d'un éditeur surveillé est installé, et
     aucune licence ne compte pour cette entité. Une licence compte pour une entité si elle lui
     appartient, ou si elle est récursive et appartient à une entité parente.
   - **Plus d'installations que de postes licenciés** : par exemple 12 ordinateurs équipés pour une
     licence de 10 postes. Une licence illimitée (nombre 0 ou moins) couvre tout ; une licence
     expirée ne compte plus. Une licence récursive est partagée par les sous-entités : la mention
     « Partagée avec les sous-entités » compte leurs installations ensemble. Une licence fille
     (champ « Comme enfant de » de GLPI) partage les postes de sa mère : la famille compte pour le
     plus grand du nombre de la mère et de la somme des filles, avec le badge **Licences filles
     comptées une fois**.
   - **Licence expirée encore utilisée** : des ordinateurs y sont encore affectés, ou le logiciel
     reste installé sans autre licence valable.
   - **Licence arrivant à échéance** (rappel, pas un écart) : une licence utilisée expire dans les
     60 prochains jours et aucun renouvellement n'est saisi. Réglez ce délai dans l'onglet Parc de
     la configuration (« Alerter avant l'échéance d'une licence », 0 pour désactiver).

   Le badge **Dépassement autorisé** signale un surdéploiement sur une licence qui l'autorise : il
   reste à régulariser auprès de l'éditeur. Au-dessus des constats, la **couverture des licences**
   donne la part des logiciels commerciaux surveillés installés qui ont une licence valable.
4. Pour chaque constat, ouvrez le logiciel ou la licence (liens) et corrigez dans GLPI : saisissez
   la licence achetée, ajoutez des postes, désinstallez le logiciel, ou renouvelez la licence et
   déplacez les ordinateurs affectés.
5. Cliquez sur **Export (CSV)** pour remettre la liste à l'auditeur.
6. Sur la fiche de la mesure A.5.32 de la SoA, le cadre « Conformité des licences logicielles »
   montre les compteurs, les licences arrivant à échéance et la couverture des licences ; les
   contrôles de cohérence du SMSI (onglet du tableau de bord) listent chaque écart.

### Étape 27 : Préparer l'audit de certification avec une date cible

1. Ouvrez Tableau de bord > **Préparation à la certification**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. Donnez une **date cible** : soit dans le cadre « Réglages de la préparation à la certification »
   (par exemple le 3 décembre), soit en planifiant l'audit lui-même. Un audit dont le type est
   « Audit de certification initial », « Audit de surveillance 1 ou 2 » ou « Audit de renouvellement », ou un
   événement du calendrier de conformité de même nature, est repris automatiquement : rien à saisir
   deux fois.
3. Chaque étape non faite reçoit une **échéance conseillée**, calculée en remontant depuis la date
   cible (le socle d'abord, puis l'audit interne, la revue de direction et le traitement des
   non-conformités). Une étape dont l'échéance tombe dans les 14 jours est marquée « Risque de
   retard » ; une échéance dépassée est signalée en rouge. Ce délai d'alerte se règle dans le champ
   « Alerte (jours) », et le bouton « Délais conseillés par étape » ouvre le tableau du nombre de
   jours avant la date cible de chaque étape (par exemple audit interne 60 jours, revue de direction
   30 jours avant un audit le 15 mars). Un délai réglé à l'envers de l'ordre logique (revue de
   direction conseillée avant l'audit interne) est signalé, jamais corrigé à votre place.
4. Choisissez le **responsable de la préparation** (à défaut, le responsable de l'audit cible). La
   tâche automatique `certificationreadiness` lui envoie la notification « Étape de la certification
   à risque » quand une étape approche ou dépasse son échéance, une seule fois par étape et par état.
   Rien n'est modifié automatiquement. Il doit pouvoir lire le plugin sur toutes les entités, puisque
   l'état couvre tout le SMSI.
5. Les échéances conseillées figurent dans le **calendrier de conformité** (et dans le planning du
   responsable), avec un lien vers l'étape à compléter.
6. Réglez au besoin les **seuils** : couverture visée du programme d'audit (100 % par défaut, sur les
   trois dernières années) et part des participants formés (80 % par défaut).
7. Une fois certifié, saisissez la **date de certification** (ou terminez l'audit initial de
   certification) : le cadre « Cycle de maintien » affiche les deux audits de surveillance annuels et
   le renouvellement à trois ans, la date cible suit le prochain d'entre eux, et les étapes à refaire
   chaque année (appréciation des risques, SoA, audit interne, revue de direction) sont mises en
   avant. Le découpage des audits internes sur le cycle reste dans le **programme d'audit
   pluriannuel**.
8. Les réglages demandent le droit de modifier le plugin ; la page reste lisible avec le droit de
   lecture.

Les étapes suivent les normes actives (onglet **Général**, encadré **Normes actives**). Sans
ISO/IEC 27001, la Déclaration d'applicabilité et les exercices de continuité ne sont plus demandés :
la page garde les étapes de la structure harmonisée (périmètre, contexte, politique, rôles, risques,
objectifs, compétences, sensibilisation, audit interne, revue de direction, non-conformités), utiles
pour ISO 9001, 14001, 45001 ou TAPA. Quand plusieurs normes certifiables sont actives, un indicateur
par norme s'affiche sous le score, calculé sur ses seules étapes. Le RGPD n'a pas d'indicateur : il
ne mène à aucune certification.

### Étape 28 : Tenir le registre des procédures d'exploitation (mesure A.5.37)

1. Ouvrez Conformité > **Procédures d'exploitation** (onglet à côté de « Politiques de sécurité »).
   La page montre la couverture des domaines attendus : sauvegarde, restauration, supervision,
   journaux, mises à jour, déploiement, gestion des accès, gestion des incidents, changements,
   maintenance. Chaque domaine est « À jour », « Revue à faire », « Non approuvée » ou « Aucune
   procédure ».
2. Sur la ligne d'un domaine sans procédure, cliquez sur **Ajouter la procédure**. La fiche est un
   document de la bibliothèque des politiques, déjà en catégorie « Procédure d'exploitation » et
   dans le bon domaine : pas d'objet à part. Un document existant devient une procédure en
   choisissant cette catégorie sur sa fiche.
3. Renseignez par exemple « Procédure de sauvegarde des serveurs (fictive) », version 1.0, son
   responsable, et joignez le document dans l'onglet « Documents ». Faites-la approuver (statut
   « Approuvée » avec sa date, ou onglet « Approbation » si le circuit est activé), puis fixez la
   **prochaine revue** : sans date de revue, ou une fois la date passée, le domaine passe en « Revue
   à faire ».
4. Dans l'onglet **Prise de connaissance**, ajoutez au public les groupes ou profils qui exécutent la
   procédure (l'équipe d'exploitation, par exemple), puis lancez la campagne : le registre affiche
   ensuite le taux de lecture de la version en vigueur.
5. La liste des domaines se règle dans la configuration du plugin (cadre « Domaines attendus des
   procédures d'exploitation ») : décochez un domaine qui ne vous concerne pas, ajoutez les vôtres,
   un par ligne.
6. Avant l'audit, cliquez sur **Archiver sur la mesure A.5.37** : le registre est enregistré en PDF
   daté sur la mesure. **Imprimer le registre (PDF)** le télécharge sans l'enregistrer. Sur la fiche
   de la mesure A.5.37, le cadre « Registre des procédures d'exploitation » rappelle la couverture ;
   les procès-verbaux d'approbation et les rapports de prise de connaissance d'une procédure y sont
   archivés (ceux d'une politique restent sur A.5.1).
7. Le texte de la procédure peut être un **article de la base de connaissances** de GLPI : sur la
   fiche de la procédure, onglet « Base de connaissances », liez l'article (par exemple « Sauvegarde
   des serveurs : pas à pas (fictif) »). Le registre affiche l'article et les documents joints sous
   le titre ; une procédure sans article ni document porte le badge « Sans contenu ».
8. Chaque année, relisez la procédure avec son responsable. Si elle reste juste, cliquez sur
   **Enregistrer la revue** sur sa fiche : la date du jour et votre nom sont tracés, sans nouvelle
   version, et la prochaine revue passe à un an (ou à la date que vous avez saisie). Le registre
   affiche « Revue le … par … » et le journal d'audit garde chaque revue. Si elle a changé, préparez
   une nouvelle version.
9. Le contrôle de cohérence signale les domaines attendus sans procédure approuvée (règle A.5.37).
10. Sur la fiche d'une procédure, le cadre **Historique des revues** liste toutes les revues
    enregistrées, la plus récente d'abord : date, personne qui l'a faite et prochaine revue prévue.
    Le PDF du registre reprend cet historique, procédure par procédure : l'auditeur voit que la
    revue est faite chaque année, pas seulement la dernière.

### Étape 29 : Suivre la fin de garantie du matériel (mesures A.7.13 et A.8.9)

Le plugin lit les informations financières déjà saisies dans GLPI (onglet « Gestion » d'un
ordinateur, d'un moniteur, d'un matériel réseau...) : la **date de début de garantie** et la
**durée de garantie** en mois. Il ne modifie rien. Il faut le droit « Registres sensibles » du
plugin, le droit natif de lecture des informations financières (« Gestion ») et celui de chaque
type de matériel.

1. Sur la fiche d'un ordinateur fictif, par exemple « PC-COMPTA-01 », ouvrez l'onglet **Gestion**
   et saisissez une date de début de garantie (01/01/2023) et une durée (36 mois). GLPI affiche
   la date de fin de garantie (01/01/2026).
2. Ouvrez Sécurité technique > **Vulnérabilités du parc**, puis descendez jusqu'à la carte **Fin
   de garantie du matériel**, sous la carte « Fin de support ». Quatre compteurs donnent le nombre
   de matériels dont la garantie est **expirée**, **proche de sa fin**, **en cours**, ou
   **inconnue** (pas de date ou pas de durée : jamais compté comme sous garantie). Une durée « À
   vie » compte comme sous garantie.
3. Le tableau croise le **type de matériel** et l'**entité** ; seules vos entités apparaissent.
   La liste dessous donne les matériels à traiter, avec un lien vers chaque fiche ; le bouton
   **Tout le matériel** les montre tous.
4. Le seuil de « fin proche » est celui de la fin de support (90 jours par défaut), réglé dans la
   configuration du plugin, cadre « Fin de support (endoflife.date) ». Il s'applique même si
   endoflife.date n'est pas activé.
5. Pour chaque garantie expirée, vérifiez qu'un contrat de maintenance couvre le matériel,
   renouvelez la garantie ou prévoyez le remplacement. Cliquez sur **Export (CSV)** pour remettre
   la liste à l'auditeur (un matériel par ligne, avec fabricant, modèle et dates).
6. Sur la fiche des mesures A.7.13 et A.8.9 de la SoA, le cadre « Fin de garantie du matériel »
   montre les compteurs ; les contrôles de cohérence du SMSI listent chaque matériel dont la
   garantie est expirée (règle « Matériels dont la garantie est expirée »).
7. **Fin de vie constructeur** (facultatif) : quand un constructeur annonce la date après laquelle
   un modèle n'a plus de réparations, de pièces ni de firmware, ouvrez la configuration du plugin,
   cadre **Fin de vie constructeur des modèles de matériel** (lien « Saisir les dates de fin de
   vie » de la carte). Les modèles en service dans vos entités y sont listés : saisissez par
   exemple 30/06/2025 pour le modèle fictif « Modèle-Essai 100 », puis **Sauvegarder**. Rien n'est
   écrit dans les modèles de GLPI ; une date vidée est effacée, et chaque saisie est tracée dans
   le journal d'audit.
8. La carte affiche alors les compteurs « Fin de vie constructeur atteinte », « proche » (même
   seuil), « pris en charge » et « pas de date », et la colonne **Fin de vie constructeur** ; le
   filtre **À traiter** inclut les matériels dont la fin de vie est atteinte ou proche, même sous
   garantie. L'export ajoute la date et l'état, la preuve des mesures les compte, et le contrôle de
   cohérence liste chaque matériel concerné (règle « Matériel dont le modèle a atteint la fin de
   vie constructeur »).

### Étape 30 : Évaluer la sécurité physique des sites (mesures A.7.1 à A.7.14)

1. Les sites sont les **lieux de GLPI** (Configuration > Intitulés > Lieux) : créez par exemple
   « Siège fictif, 12 rue des Essais, Villefictive » et « Entrepôt fictif, 4 allée des Tests ». Aucun
   second référentiel des sites.
2. Ouvrez Conformité > **Sécurité physique**, puis **Évaluer un site**. Choisissez le site, la date
   et l'évaluateur (il recevra le rappel), liez la **politique de sécurité physique et
   environnementale** : elle reste un document de la bibliothèque des politiques.
3. Une fois l'évaluation enregistrée, l'onglet **Grille de sécurité physique** compte une ligne par
   mesure A.7.1 à A.7.14 (« Non applicable » d'office pour une mesure exclue de la SoA). Pour chaque
   ligne, cliquez sur **Renseigner** : état (conforme, partiellement conforme, non conforme, non
   applicable), constat, preuves examinées. Ajoutez les photos et procès-verbaux dans l'onglet
   « Documents » de l'évaluation, puis citez-les sur la ligne : ils ne se lisent qu'avec le droit de
   lire l'évaluation.
4. Pour une ligne partielle ou non conforme (« Porte de la baie serveur non verrouillée », par
   exemple), cliquez sur **Créer l'action** : une non-conformité pré-remplie s'ouvre (site, mesure,
   constat). Indiquez le responsable et l'échéance, puis **Ajouter** : le workflow CAPA habituel
   prend le relais et la ligne affiche l'action et son statut.
5. L'onglet **Zones du site** liste les zones (publique, contrôlée, sensible, local technique), leurs
   contrôles d'accès (badge, clé, digicode, vidéosurveillance...), les personnes autorisées et si les
   consignes d'accès sont affichées. Une zone sensible ou un local technique sans contrôle d'accès ou
   sans consignes est signalé.
6. Passez l'évaluation à **Terminée** : la prochaine évaluation est fixée 12 mois plus tard. La tâche
   automatique « reassessmentreminder » prévient l'évaluateur 30 jours avant, puis une fois par mois
   tant que le site n'est pas réévalué ; l'échéance figure aussi dans le calendrier de conformité. La
   réévaluation reprend les zones et montre, ligne par ligne, l'état de l'évaluation précédente.
7. La page **Sécurité physique** compare la dernière évaluation de chaque site, mesure par mesure,
   avec le score et l'échéance. Sur la fiche d'une mesure A.7.x de la SoA, le cadre « Sécurité
   physique des sites » donne l'état de la mesure sur chaque site. Le lieu de GLPI a aussi un onglet
   « Sécurité physique » avec l'historique de ses évaluations.
8. Pour l'auditeur, cliquez sur **Rapport (PDF)** en haut de la fiche de l'évaluation : résumé
   (évaluateur, statut, politique, score), grille A.7.1 à A.7.14 avec constats, preuves et actions,
   puis les zones et leurs contrôles d'accès. Le rapport est calculé à la demande avec vos droits.

### Étape 31 : Suivre la certification TAPA FSR d'un site logistique

Avec la norme **TAPA** active (réglages du plugin, onglet des normes) et l'accès à cette norme dans
votre profil, chaque évaluation de sécurité physique d'un site a un onglet **TAPA FSR**.

1. Les exigences TAPA FSR sont réservées aux membres de TAPA : le plugin n'en contient aucun texte.
   Importez les vôtres comme **référentiel personnalisé** (GRC > Conformité > Référentiels
   personnalisés), une exigence par ligne. Ajoutez au fichier une colonne facultative **levels**
   avec les niveaux auxquels chaque exigence s'applique (par exemple « A B » ; vide : tous les
   niveaux). Ces niveaux s'affichent sur chaque exigence du référentiel.
2. Ouvrez **Parc > Sécurité du parc > Sécurité physique**, puis l'évaluation du site, onglet
   **TAPA FSR**. Choisissez le **niveau visé** (A, B ou C), le **mode de certification**
   (mono-site ou multi-site, audités par un organisme ; auto-certification, possible au niveau C
   seulement), la version de la norme, la date et le numéro du certificat, et le référentiel où vous
   avez importé vos exigences FSR. Le niveau A ou B avec l'auto-certification est refusé.
3. Le tableau **Échéances de la certification** calcule les audits intermédiaires aux 1er et 2e
   anniversaires (remis au plus tard 30 jours après), l'audit de recertification conseillé trois
   mois avant la fin, et la fin de validité (trois ans, sans prolongation). Un audit intermédiaire
   est marqué **Fait** quand une évaluation terminée du site tombe dans sa période : l'évaluation
   annuelle de sécurité physique en tient lieu.
4. Le bloc **Exigences FSR** donne l'avancement de l'auto-évaluation de votre référentiel, avec un
   lien pour la poursuivre. Avec la colonne **levels**, seules les exigences du niveau visé sont
   comptées.
5. Une action corrective (SCAR) de l'auditeur s'enregistre comme non-conformité rattachée à la norme
   TAPA : réponse sous 10 jours ouvrés, clôture sous 60 jours au plus, sauf dérogation.
6. La réévaluation suivante du site reprend ces réglages.

Ces règles viennent du document public de TAPA « FSR 2023 Certification Framework Document ».

### Étape 32 : Préparer la communication de crise (mesure A.5.26, article 7.4)

1. Menu **Assistance > Crise et continuité**, onglet **Modèles de messages de crise**. Cinq
   modèles sont fournis : incident majeur (premier message interne et fin de crise), violation de données (information des personnes concernées), indisponibilité (message aux
   utilisateurs et aux clients) et rançongiciel (consignes au personnel). Adaptez-les à votre
   organisation : objet, texte, situation, étape et public.
2. Les **variables** s'écrivent entre accolades, par exemple `{reference}`, `{title}`,
   `{detection_date}`, `{affected_systems}` ou `{next_update}` : la fiche du modèle en donne la
   liste. Elles sont remplacées par les valeurs de l'incident quand le message est préparé ; une
   variable sans valeur devient « [à compléter] ».
3. Dans l'onglet **Liste de diffusion** du modèle, ajoutez les destinataires internes (utilisateurs
   et groupes GLPI) et externes. Les destinataires externes sont les **contacts officiels** de
   l'étape 25 (assureur, autorité, prestataire...) : enregistrez d'abord un destinataire absent dans
   le registre des contacts officiels. Un contact sans coordonnées, un utilisateur sans adresse
   électronique ou un groupe sans membre est signalé « Aucune adresse enregistrée ».
4. Pendant une crise, ouvrez l'incident (par exemple « Chiffrement du serveur de fichiers
   (fictif) »), onglet **Communication de crise**. Le modèle conseillé pour la situation de
   l'incident est proposé en premier ; l'objet et le texte sont déjà remplis. Relisez, remplacez
   chaque « [à compléter] », décochez les destinataires à ne pas prévenir, ajoutez au besoin d'autres
   destinataires (un par ligne).
5. Cliquez sur **Copier le message** et **Copier les adresses électroniques**, ou sur **Exporter
   (fichier .eml)** pour ouvrir un brouillon dans votre messagerie. **Le plugin n'envoie aucun
   courriel** : vous envoyez le message vous-même.
6. Une fois le message envoyé, cliquez sur **Tracer comme envoyé** (la date se corrige si
   l'envoi a eu lieu plus tôt). La communication s'ajoute à la liste « Communications faites » avec
   la date, l'auteur, les destinataires, l'objet et le texte ; elle est aussi écrite dans le journal
   de crise de l'incident (suivi privé, sans notification) et reprise dans la chronologie du rapport
   post-incident. Le même onglet existe sur les violations de données du registre RGPD.
7. Il faut pouvoir modifier l'incident (ou la violation) pour tracer une communication ; le lire
   suffit pour voir l'onglet. Les contacts officiels ne sont montrés qu'avec le droit du contexte de
   l'organisation, et seulement ceux de l'entité de l'incident ou d'une entité parente.
8. Sur la fiche de la mesure **A.5.26** et sur l'exigence **7.4** du SMSI, le cadre « Communication
   de crise » indique le nombre de modèles actifs, les modèles sans destinataire, les situations sans
   modèle et les communications tracées depuis 12 mois. Pendant un exercice de crise, utilisez les
   mêmes modèles depuis l'incident d'exercice.
9. **Suppléants** : en ajoutant un destinataire à la liste de diffusion, choisissez dans « Rôle dans
   la liste » le destinataire principal dont il est le suppléant (par exemple l'adjoint de la
   directrice fictive). Le suppléant s'affiche sous son principal ; un principal sans suppléant
   porte le badge « Sans suppléant » (un groupe n'en a pas besoin). Dans l'onglet de l'incident, le
   suppléant n'est coché d'office que si son principal est masqué ou sans adresse. Retirer un
   principal fait de ses suppléants des destinataires principaux.
10. **Groupes** : les adresses électroniques des membres actifs d'un groupe sont reprises par
   « Copier les adresses électroniques » et par l'export `.eml` ; les membres sans adresse sont
   comptés.
11. **Revue annuelle** : une fois par an, relisez la liste de diffusion de chaque modèle puis
   cliquez sur **Marquer la liste comme revue aujourd'hui** (droit de modifier les modèles). Le
   cadre de la mesure A.5.26 compte les listes non revues depuis 12 mois et les destinataires
   principaux sans suppléant.
12. **Exercices** : les communications tracées sur l'incident d'un exercice (ou d'une cellule de
   crise) apparaissent dans la salle de crise, avec un lien « Préparer un message », et dans le
   rapport PDF de l'exercice.

### Étape 33 : Rapprocher les systèmes d'exploitation des CVE (mesure A.8.8)

Les vulnérabilités du parc suivent les logiciels installés, les firmwares et les **systèmes
d'exploitation** (onglet « Systèmes d'exploitation » d'un ordinateur dans GLPI : nom, version,
version du noyau). Un système n'est rapproché d'une CVE qu'après votre validation. Il faut le droit
« Registres sensibles » du plugin en modification et le droit de lecture des logiciels.

1. Ouvrez Sécurité technique > **Logiciels à surveiller**. Les systèmes d'exploitation du parc y
   apparaissent avec un badge **Système d'exploitation**, par exemple « Microsoft Windows 11
   Professionnel 23H2 » ou « Debian GNU/Linux 12 (bookworm) ». Pour Windows 10 et 11, la version
   de fonctionnalités (23H2) fait partie du nom, comme dans la base NVD.
2. Pour Windows 10 et 11, Windows Server 2016 à 2025, Debian, Ubuntu, Red Hat Enterprise Linux,
   Rocky Linux, AlmaLinux, Oracle Linux, Fedora et macOS, la colonne « Produit surveillé » affiche une **Correspondance proposée**, par exemple
   `cpe:2.3:o:microsoft:windows_11_23h2`. Vérifiez-la, puis cliquez sur **Accepter la
   proposition**. Pour un autre système, cliquez sur **Chercher le CPE** comme pour un logiciel.
3. Ouvrez **Vulnérabilités du parc** : les CVE du système portent le badge « Système
   d'exploitation ». Le tableau, l'onglet « Vulnérabilités » de l'ordinateur et l'onglet CVE d'un
   incident de sécurité nomment seulement les actifs de vos entités.
4. Les versions sont comparées comme dans NVD : numéro de build pour Windows (version du noyau),
   version majeure pour Debian, RHEL, Oracle Linux et Fedora, « 22.04 » pour Ubuntu, « 9.3 » pour
   Rocky Linux et AlmaLinux, version complète pour macOS. Si l'inventaire ne donne pas la
   révision du build Windows (« 10.0.22631 » au lieu de « 10.0.22631.4317 »), l'ordinateur reste
   « version non vérifiable » : il n'est ni déclaré vulnérable ni déclaré corrigé.
5. Les tickets de mise à jour lient les ordinateurs concernés de l'entité du ticket, y compris
   ceux qui le deviennent après l'ouverture du ticket.
6. La page **Machines les plus exposées** (Sécurité technique) compte aussi les
   vulnérabilités du système d'exploitation et des firmwares de chaque machine : un serveur à jour
   de ses logiciels mais sous un système vulnérable y remonte.

### Étape 34 : Décrire les scénarios de crise sécurité du PCA (mesure A.5.29)

Le plan de continuité décrit la restauration technique de chaque processus (stratégie de reprise,
RTO). Cette étape y ajoute la sécurité de l'information pendant la crise : comment continuer à
travailler sans baisser la sécurité quand la crise est elle-même une attaque.

1. Menu **Assistance > Crise et continuité**, onglet **Scénarios de crise sécurité** (à côté des
   processus métier). Il faut le droit **Continuité d'activité** du profil.
2. Cliquez sur **Ajouter les scénarios par défaut** : cinq scénarios sont ajoutés dans l'entité
   active, prêts à adapter : attaque par rançongiciel, fuite de données, compromission de comptes à
   privilèges, indisponibilité d'un prestataire critique, attaque par déni de service. Rien
   d'existant n'est modifié ; un scénario par défaut supprimé revient au prochain clic.
3. Ouvrez un scénario, par exemple « Attaque par rançongiciel ». Dans **Processus impactés**,
   choisissez les processus métier que cette crise arrêterait (par exemple « Facturation (fictif) ») :
   seuls les processus de l'entité du scénario sont proposés.
4. Relisez le **mode dégradé sécurisé** (accès limités, actions validées par une seconde personne,
   communication contrôlée) et les **rôles** de la direction, du RSSI et de la DSI, puis adaptez-les
   à votre organisation.
5. Le **guide de réponse** est une procédure de remédiation de la bibliothèque des incidents : les
   scénarios par défaut reprennent celles fournies (rançongiciel, fuite de données, compte
   compromis). Pour le déni de service et l'indisponibilité d'un prestataire, créez la procédure
   dans la bibliothèque, puis choisissez-la ici. La **communication de crise** renvoie aux modèles de
   messages de l'étape 32.
6. **Exercice** : un exercice de crise terminé (page **Exercices de crise** de la même rubrique) du
   scénario d'exercice choisi compte comme exercice du scénario. Un exercice sur table tenu sans le plugin se note dans
   **Dernier exercice hors du plugin**, son compte rendu en document joint.
7. En haut de la page, la couverture : **processus critiques sans scénario** (RTO de 24 heures ou
   moins), **scénarios jamais exercés** ou pas exercés depuis plus d'un an. Chaque scénario liste ce
   qui reste à compléter avant l'audit. L'onglet **Scénarios de crise sécurité** d'un processus
   métier montre les scénarios qui le touchent.
8. **Imprimer les scénarios (PDF)** donne le document à présenter à l'auditeur. Sur la fiche de la
   mesure **A.5.29**, le cadre « Scénarios de crise sécurité » reprend la couverture.
9. L'onglet **Préparation** d'un scénario rassemble les preuves qu'il est prêt, sans rien recopier :
   - **exercices de crise et bilan** : les exercices terminés du scénario d'exercice choisi, le bilan
     du dernier (objectifs atteints, constats, actions d'amélioration, validation) et ce qui a été
     tracé pendant l'exercice (communications, prises de contact officielles, temps de reprise
     mesurés). Le bouton **Lancer cet exercice** ouvre la salle de crise. Un bilan non validé
     apparaît dans ce qui reste à compléter ;
   - **tests de reprise des processus impactés** : le dernier test de chaque processus, comparé à son
     RTO. Un processus critique jamais testé apparaît dans ce qui reste à compléter ;
   - **communication de crise** : les modèles de messages de la situation choisie et le nombre de
     destinataires de leur liste de diffusion ;
   - **contacts officiels** à prévenir : ceux marqués « incident de sécurité », plus ceux marqués
     « violation de données » pour une situation de fuite de données, visibles depuis l'entité du
     scénario, avec leur délai et leur dernière vérification. Ils figurent aussi dans le PDF.

### Étape 35 : Regrouper les processus métier par catégorie

Pour présenter la continuité d'activité par grandes familles (processus de réalisation, de support,
de pilotage...), rangez chaque processus métier dans une **catégorie de processus**. C'est
facultatif : un processus sans catégorie fonctionne comme avant. Il faut le droit **Continuité
d'activité** du profil (création pour ajouter une catégorie).

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**, cadre
   **Catégories de processus**. Saisissez par exemple « Support (fictif) » dans **Nouvelle
   catégorie**, un commentaire si besoin, puis cliquez sur **Ajouter**. Le tableau montre chaque
   catégorie avec son nombre de processus ; modifiez son nom ou son commentaire puis cliquez sur
   **Sauvegarder**, ou cliquez sur **Supprimer** (ses processus n'ont alors plus de catégorie).
2. Ouvrez un processus métier fictif, choisissez la catégorie dans **Catégorie de processus**, puis
   enregistrez.
3. Dans la liste des processus métier, la colonne **Catégorie de processus** permet de trier et de
   filtrer par catégorie (recherche : « Catégorie de processus » est « Support (fictif) »).
4. Le **Plan de continuité (PDF)** range les processus par catégorie, avec une ligne d'en-tête par
   catégorie dans la synthèse, puis ceux sans catégorie ; l'export CSV a une colonne de la catégorie.
5. Sur **Couverture des sauvegardes**, le cadre **Couverture par catégorie de processus métier**
   donne, pour chaque catégorie, le nombre d'actifs concernés, le taux de sauvegardes récentes et le
   nombre d'actifs par état. Un actif compte dans la catégorie de chaque processus qui l'utilise
   (onglet **Dépendances** du processus).

### Étape 36 : Programmer et mesurer les tests de reprise (mesure A.5.30)

L'auditeur demande la preuve que la reprise des TIC est testée régulièrement, et que les temps
mesurés tiennent les objectifs. Il faut le droit **Continuité d'activité** du profil.

1. Ouvrez un processus métier fictif, par exemple « Facturation (fictif) », avec un **RTO** de 4 h
   et un **RPO** de 1 h, puis l'onglet **Stratégie de reprise**.
2. Dans **Programme de tests**, réglez la **fréquence de test** (par exemple 6 mois). 0 garde la
   fréquence de la revue périodique des tests de continuité (annuelle par défaut). La prochaine
   échéance et la **couverture par année** (badge vert : objectifs tenus, rouge : objectifs non
   tenus, gris : non testé) s'affichent à côté.
3. Saisissez un test : temps de reprise mesuré, **perte de données** en minutes (le temps entre la
   dernière sauvegarde utilisable et l'incident ; laissez vide si elle n'a pas été mesurée, 0 si rien
   n'a été perdu), **type d'exercice** (sur table, fonctionnel, test technique de restauration,
   grandeur nature) et, si besoin, l'**élément testé** parmi les dépendances du processus. Le test
   est comparé au RTO et au RPO du processus, et à ceux de l'élément testé (onglet Classification).
4. Sur la page **Exercices de crise**, choisissez le type au lancement ; il reste modifiable dans la
   salle de crise jusqu'à la validation du bilan. Un test saisi depuis la salle de crise reprend le
   type de l'exercice.
5. La liste des processus métier a un bouton **Programme des tests de reprise** : tous les
   processus, leur couverture sur quatre ans, la fréquence et la prochaine échéance, avec le nombre
   de processus en retard ou non testés cette année. C'est la vue à montrer à l'auditeur.
6. Un processus non testé à temps (ou jamais testé, une période après sa création) est signalé à
   son responsable et au groupe RSSI par la tâche automatique **businessprocessreminder**. Rien
   n'est modifié automatiquement.
7. Sur la fiche d'un élément (serveur, application...), l'onglet **Processus métier** liste les
   tests de reprise qui l'ont couvert. La liste des types se règle dans **Configuration > GRC
   Manager**, encadré **Types d'exercice de reprise**.
8. Joignez la **preuve** d'un test : une capture d'écran ou le journal de restauration de l'outil
   de sauvegarde, avec le champ **Preuve (facultative)** à la saisie, ou ensuite avec le bouton
   **Joindre** de la colonne **Preuve**. Le fichier devient un document de GLPI, lisible seulement
   par qui voit le processus ; il apparaît aussi dans l'onglet **Processus métier** de l'élément
   testé, et la preuve de la mesure A.5.30 compte les tests récents qui en ont une. Supprimer le
   test supprime sa preuve.

### Étape 37 : Encadrer le développement sécurisé et les mises en production (mesures A.8.25 à A.8.31)

Le plugin s'appuie sur les **applications** de GLPI (Parc > Applications) et sur les
**changements** (Assistance > Changements) : il n'en crée pas d'autres. Il faut le droit **Sécurité du
parc** ; pour valider une mise en production, sa case **Décider des mises en production** (onglet
GRC Manager du profil, attribuée au Super-Admin à l'installation).

1. Ouvrez une application fictive développée en interne, par exemple « Portail RH », puis l'onglet
   **Développement sécurisé**. Renseignez le responsable (vide : le responsable technique de
   l'application), le dépôt de code (adresse en https://, ssh:// ou git@), le **référentiel suivi**
   (OWASP ASVS, OWASP Top 10, OWASP SAMM, recommandations de l'ANSSI ou autre) et son niveau, puis
   cochez **Revue de code obligatoire**, **Analyse statique (SAST)**, **Analyse dynamique (DAST)**
   et **Analyse des dépendances**. Indiquez les outils et leur fréquence.
2. Répondez à **Environnements séparés** (oui ou non). Si oui, cochez ce qui est réellement séparé
   entre développement, test et production : **accès**, **données** (pas de données de production
   hors production, ou anonymisées) et **configuration** ; une case manquante signale une séparation
   partielle. Si la réponse est non, la justification est obligatoire (risque accepté, mesure
   compensatoire).
   Décrivez ensuite les **exigences de sécurité** de l'application (A.8.26) et les **principes
   d'architecture sécurisée** appliqués (A.8.27), ou mettez un lien vers le cahier des charges et le
   document d'architecture. Si le développement est confié à un prestataire (A.8.30), cochez-le,
   choisissez le fournisseur de GLPI, cochez **Clauses de sécurité au contrat** et décrivez le suivi
   du prestataire (revue des livraisons, recette, droit d'audit). Enregistrez : l'application entre
   dans le registre.
3. Créez le changement de la nouvelle version et liez-y l'application (onglet **Éléments** du
   changement). Un onglet **Validation sécurité de mise en production** apparaît.
4. Avant la mise en production, cochez la **liste de contrôle** : tests passés (dont tests de
   sécurité), revue de code faite, vulnérabilités trouvées traitées, et notez les preuves (rapport
   SAST, lien de la revue). Enregistrez.
5. La DSI ou le RSSI choisit son rôle et clique sur **Valider la mise en production** (possible
   seulement quand toute la liste est cochée) ou **Refuser la mise en production** (motif
   obligatoire). La décision est enregistrée avec son auteur et sa date, et inscrite dans
   l'historique du changement ; la liste est alors figée. **Rouvrir la décision** la rend de nouveau
   modifiable, et l'historique garde la décision précédente.
6. Ouvrez Conformité > **Développement sécurisé**. La page donne le registre des applications, leurs
   pratiques, les **applications sans séparation des environnements** et les **mises en production
   sans validation sécurité** des 12 derniers mois (changement résolu ou clos lié à une application
   du registre, sans validation, refusé, ou validé après la mise en production). Seules vos entités
   apparaissent ; les mises en production demandent le droit de voir tous les changements.
7. Sur la fiche des mesures A.8.25 à A.8.31 de la SoA, le cadre **Développement sécurisé** montre
   les indicateurs utiles à chaque mesure : exigences décrites (A.8.26), principes d'architecture
   (A.8.27), applications externalisées sans prestataire ou sans clauses (A.8.30), séparation
   partielle (A.8.31). Ces preuves servent à lever les constats d'audit sur le cycle de
   développement, le codage sécurisé, les tests de sécurité et la séparation des environnements.

### Étape 38 : Analyser les menaces d'une application avec STRIDE (mesures A.8.25 à A.8.27)

Pendant l'audit, on demande souvent comment les menaces sont prises en compte dans la conception
d'une application développée en interne. L'onglet **Analyse des menaces** de l'application en
garde la trace. Il faut le droit **Sécurité du parc** et la lecture des applications.

1. Ouvrez l'application fictive « Portail RH » (Parc > Applications), puis l'onglet **Analyse des
   menaces**. Si l'application n'a pas encore de fiche **Développement sécurisé**, un encadré
   propose de la remplir : sans elle, l'analyse ne compte pas dans le registre.
2. Cliquez sur **Ajouter une menace**. Choisissez la **catégorie STRIDE** (usurpation d'identité,
   altération, répudiation, divulgation d'informations, déni de service ou élévation de
   privilèges ; le lien **Catégories STRIDE** ouvre la documentation Microsoft qui les définit),
   indiquez le **composant ou flux** (par exemple « page de connexion »), décrivez la menace, la
   **mesure retenue** et le **statut**. Une mesure en place doit être décrite.
3. Si la menace mérite un suivi dans le registre des risques, choisissez le **risque du registre**
   correspondant. Un risque que vous ne pouvez pas lire n'est pas proposé. S'il n'existe pas
   encore, cliquez sur **Créer un risque** dans la colonne **Risque du registre** de la menace
   (droit de création des risques) : le risque est créé avec le nom de l'application, la catégorie,
   le composant, la menace et la mesure retenue, lié à la menace, et sa fiche s'ouvre pour que vous
   complétiez la cotation.
4. Le bilan en haut de l'onglet compte les menaces par catégorie : une catégorie grisée n'a encore
   aucune menace étudiée. **Modifier** et **Supprimer** agissent sur une ligne.
5. Quand l'analyse est relue (au moins tous les 12 mois et après chaque évolution importante),
   écrivez un commentaire et cliquez sur **Enregistrer une revue aujourd'hui**. La revue garde la
   date, la personne, le nombre de menaces et de menaces ouvertes ; le badge indique la date de la
   prochaine revue, ou une revue en retard.
6. Sur la fiche des mesures A.8.25 à A.8.27 de la SoA, le cadre **Analyse des menaces des
   applications (STRIDE)** compte les applications du registre qui ont une analyse, celles revues
   dans les 12 derniers mois et les menaces encore ouvertes.
7. Pour remettre l'analyse à l'auditeur, cliquez sur **Exporter l'analyse en PDF** au-dessus de la
   liste des menaces. Le rapport reprend le bilan, les menaces par catégorie STRIDE avec leur
   mesure, leur statut et leur risque, et les revues datées.

### Étape 39 : Prouver la sensibilisation par les simulations d'hameçonnage (article 7.3, mesure A.6.3)

1. Avant la première simulation, informez le personnel que des simulations d'hameçonnage ont lieu
   (finalité : sensibiliser, pas sanctionner) et inscrivez ce traitement au registre RGPD : les
   résultats par personne sont des données personnelles. Décidez combien de temps vous les gardez
   (par exemple jusqu'à la fin de la formation de rattrapage).
2. Lancez la campagne avec votre outil de simulation (GoPhish, l'outil d'un prestataire...). **Le
   plugin n'envoie jamais aucun courriel.**
3. Dans le menu du plugin, ouvrez **Opérations > Simulations d'hameçonnage** (à côté des
   formations), cliquez sur **Ajouter** et renseignez le nom (par exemple « Faux avis de livraison
   (fictif) »), la date, l'outil, le scénario et la population visée. Choisissez l'entité des
   personnes concernées.
4. Dans l'onglet **Résultats**, choisissez l'export CSV des résultats (une ligne par personne) et
   cliquez sur **Suivant**. Les colonnes habituelles sont reconnues : adresse électronique ou
   identifiant, courriel reçu, ouvert, lien cliqué, données saisies, signalé, ou la colonne
   « status » d'un export GoPhish. Vérifiez-les, puis cliquez sur **Importer**. Un nouvel import
   remplace les résultats de la campagne ; le **Fichier d'exemple** montre le format attendu avec
   des adresses fictives.
5. Chaque ligne est rapprochée d'un utilisateur GLPI actif de l'entité de la campagne par son
   adresse électronique (ou son identifiant). Les lignes non rapprochées (adresse inconnue ou
   ambiguë, personne d'une autre entité) sont listées avec leur numéro de ligne : corrigez l'adresse
   dans GLPI ou dans le fichier, puis importez de nouveau.
6. L'onglet affiche les taux rapportés aux courriels reçus (ouverts, lien cliqué, données saisies,
   signalés). La liste des campagnes montre l'évolution d'une campagne à l'autre. Pour suivre le
   taux de clic avec des seuils, créez un indicateur de risque (KRI) avec la source « Taux de clic
   de la dernière simulation d'hameçonnage (%) ».
7. Cliquez sur **Proposer une formation de rattrapage** : un formulaire de formation s'ouvre avec
   les personnes qui ont cliqué ou saisi des données. Vérifiez-le et cliquez sur **Ajouter** ; rien
   n'est enregistré ni envoyé avant.
8. **Qui voit quoi** : les résultats par personne et les lignes non rapprochées exigent le droit sur
   les registres sensibles (lecture ; modification pour importer ou supprimer). Sans lui, seuls les
   taux sont affichés, et pas du tout en dessous de 5 personnes. Chacun voit ses propres résultats
   dans **Préférences > Mes simulations d'hameçonnage**. Une fois le suivi terminé, cliquez sur
   **Supprimer les résultats par personne** : les taux de la campagne sont gardés.
9. Sur la mesure **A.6.3** et sur l'exigence du SMSI **7.3**, le cadre « Simulations
   d'hameçonnage » montre le nombre de campagnes sur 12 mois, les taux de la dernière campagne et
   l'évolution des clics depuis la précédente.
10. **Taux par groupe et par entité** : l'onglet **Résultats** montre aussi les taux par groupe GLPI
    des personnes rapprochées (une personne de plusieurs groupes compte dans chacun). Sans le droit
    sur les registres sensibles, les groupes de moins de 5 personnes sont réunis dans « Autres
    groupes », masqué lui aussi s'il reste trop petit. Quand vos campagnes couvrent plusieurs
    entités, la liste des campagnes montre la dernière campagne de chaque entité. Ces taux sont
    anonymes et restent après la suppression des résultats par personne. Au tableau de bord,
    ajoutez la carte « Simulations d'hameçonnage : taux par campagne (%) » pour suivre les clics, les
    données saisies et les signalements d'une campagne à l'autre.
11. **Durée de conservation** : dans la configuration du plugin, réglez **Simulations
    d'hameçonnage : conservation des résultats par personne** (en mois à partir de la date de la
    campagne ; 0 = jusqu'à ce que vous les supprimiez à la main). Il faut le droit de modifier les
    registres sensibles. L'action automatique quotidienne « phishingretention » supprime ensuite les
    résultats par personne expirés et garde les taux ; l'onglet **Résultats** affiche la date prévue.
    Inscrivez la même durée dans votre registre RGPD.

### Étape 40 : Préparer l'audit avec le plan d'audit de l'organisme

L'organisme de certification n'audite pas tous les processus chaque année : il les échantillonne
sur son cycle de trois ans et l'annonce dans son plan d'audit. L'écran **Audits et preuves >
Plan d'audit de l'organisme** reprend ce programme : les processus en lignes, une colonne par audit
de certification de chaque année du cycle (le cycle par défaut se règle dans le programme d'audit
pluriannuel).

1. Enregistrer chaque audit de certification du cycle avec sa date prévue (audit initial ou de
   renouvellement, surveillance 1, surveillance 2) : sa colonne apparaît dans la matrice.
2. Cocher, dans la colonne de chaque audit, les processus annoncés par l'organisme, puis
   **Enregistrer**. On peut aussi les choisir dans l'onglet **Plan d'audit de l'organisme** de
   l'audit.
3. Avant l'audit, le bloc **Audit de l'année** (et le même onglet) liste chaque processus
   échantillonné avec les constats des audits de certification précédents qui le concernent et
   leur état de levée, ses mesures de l'Annexe A et les registres du plugin qui y répondent. Le
   lien « Voir ces constats et leurs preuves » ouvre la vue des constats filtrée sur ce processus.

Les processus sont ceux du programme d'audit interne : les activités du SMSI de la **matrice des
responsabilités** (par exemple contexte et domaine d'application, planification du SMSI, accès
logiques et physiques, fournisseurs). Un constat est rattaché à un processus quand son champ
**Processus audité** reprend le nom du processus (le champ le propose), ou quand sa clause ou
mesure fait partie des mesures du processus. Cocher demande le droit de modifier l'audit concerné.

### Étape 41 : Répondre aux constats de l'organisme dans les délais

Après l'audit, l'organisme de certification fixe dans son rapport deux délais : l'envoi du **plan
d'actions** (pour chaque non-conformité : correction, cause et action corrective), puis l'envoi des
**preuves de levée**. Il accepte le plan ou demande de le compléter.

1. Sur la fiche de l'audit de certification, renseigner **Rapport de l'organisme reçu le**, **Plan
   d'actions à envoyer à l'organisme avant le** et **Preuves à envoyer à l'organisme avant le**.
2. Ouvrir l'onglet **Réponse à l'organisme** de l'audit : les délais et les jours restants, puis
   l'état de chaque constat (plan d'actions à envoyer, bientôt dû, en retard, envoyé, accepté, à
   compléter ; preuves à envoyer ou envoyées). La colonne **À compléter** signale ce qui manque
   avant l'envoi (correction, cause, action corrective, responsable, échéance).
3. Compléter chaque non-conformité (la **Correction** apparaît sur la fiche d'un constat d'audit de
   certification), puis cliquer sur **Plan d'actions correctives pour l'organisme (PDF)** et
   envoyer ce document à l'organisme.
4. Sur chaque constat, dans le bloc **Réponse à l'organisme**, noter la date d'envoi du plan
   d'actions, la **décision de l'organisme** et son retour, puis la date d'envoi des preuves (les
   preuves elles-mêmes sont jointes dans l'onglet Documents).

Une réponse est attendue pour chaque non-conformité ; elle reste facultative pour un point sensible
ou une piste de progrès. Un délai est signalé comme proche 7 jours avant. La **Préparation à la
certification** compte les plans d'actions et les preuves encore à envoyer, et ceux en retard.
Rien n'est modifié automatiquement : statut, responsable et échéance restent ceux que vous saisissez.

### Étape 42 : Voir ce qui bloque chaque mesure de la SoA

Avant un audit, il faut savoir pourquoi une mesure n'est pas encore conforme. Le plugin réunit en
une seule liste ce que ses autres écrans signalent déjà, sans rien recalculer.

1. Ouvrir une mesure de la **Déclaration d'applicabilité**, onglet **Ce qui bloque cette mesure** :
   chaque blocage indique sa gravité, sa catégorie (contrôle technique, preuve, politique, test
   d'efficacité, non-conformité, dérogation, SoA), le détail et la marche à suivre.
2. Cliquer sur **Corriger** : l'écran concerné s'ouvre (onglet Documents de la mesure, onglet des
   tests, fiche de la non-conformité, de la politique ou de la dérogation, contrôles techniques).
3. Pour une vue d'ensemble, ouvrir **Mesures bloquées** dans la barre d'onglets de la rubrique
   Conformité : les mesures bloquées de la SoA de l'entité active, triables par gravité, nombre de
   blocages ou code de mesure.

Une non-conformité est rattachée à une mesure quand son champ **Clause ou mesure** cite le code de
la mesure (par exemple A.8.16), ou quand elle a été ouverte par un test inefficace de la mesure.
Une politique en brouillon bloque la mesure A.5.1. Seul ce que vous avez le droit de lire est
affiché, et rien n'est modifié automatiquement.

### Étape 43 : Remettre le dossier de preuves à l'auditeur (articles 7.5.3 et 9.2)

L'auditeur demande souvent, avant sa visite, l'ensemble des preuves du périmètre audité. La page
**Conformité > Dossier de preuves** le prépare en une archive ZIP.

1. Choisir le **périmètre** (une entité) et cliquer sur **Afficher le contenu** : nombre de pièces
   incluses, expirées, sans fichier ou au-delà de la limite de taille, mesures applicables sans
   preuve, et liste des preuves expirées.
2. Renouveler les preuves expirées (onglet **Validités des preuves** de la mesure) et joindre ce qui
   manque.
3. Cliquer sur **Générer le dossier de preuves**, puis le télécharger dans **Dossiers de preuves
   archivés** : l'archive contient un index PDF (mesure par mesure, sous-article par sous-article,
   avec la date, l'état et l'empreinte SHA-256 de chaque pièce), un fichier `SHA256SUMS.txt` et
   les pièces, chacune une seule fois dans le dossier `evidence`.

Seules les pièces que vous pouvez lire entrent dans l'archive ; une preuve expirée figure dans
l'index sans être incluse. La limite de taille se règle sur la page (200 Mo par défaut). L'archive
est gardée comme document restreint : vous, et toute personne qui peut lire chacune de ses pièces,
pouvez la télécharger. Rien n'est modifié dans les registres.

### Étape 44 : Vérifier le chiffrement des disques du parc (mesures A.8.24 et A.8.1)

L'agent d'inventaire de GLPI remonte, pour chaque volume d'un ordinateur, l'état du chiffrement,
l'outil (BitLocker, FileVault, LUKS, VeraCrypt...) et l'algorithme. Le plugin lit ces données ; il
ne modifie rien dans GLPI et ne lit ni ne stocke jamais de clé de récupération. Il faut le droit du
plugin et le droit natif de lecture des ordinateurs.

1. Ouvrez Sécurité technique > **Chiffrement des disques**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. Dans **Quels ordinateurs doivent être chiffrés ?**, choisissez les ordinateurs concernés : tous
   (par défaut), les portables et tablettes seulement (type d'ordinateur remonté par l'agent :
   Laptop, Notebook, Tablet...), ou les types choisis. Vous pouvez y ajouter tout ordinateur classé
   en confidentialité moyenne ou élevée (classification C/I/D, onglet de la fiche de l'ordinateur).
   Cette règle se règle une fois dans Configuration > Plugins > GRC Manager, onglet **Parc** (bouton
   **Modifier dans la configuration** de la page) ; il faut le droit de modifier le plugin.
3. Les compteurs donnent le taux d'ordinateurs concernés entièrement chiffrés, le taux des
   portables, les algorithmes faibles (DES, RC4...) et anciens (BitLocker avec diffuseur, mode CBC),
   puis le nombre d'ordinateurs entièrement chiffrés, partiellement chiffrés, non chiffrés ou d'état
   inconnu (aucun volume inventorié : pas d'agent, ou un agent trop ancien).
4. Les tableaux par entité, type et lieu montrent où porter l'effort.
5. La liste commence par les **écarts** : un ordinateur concerné dont un volume n'est pas chiffré,
   ou chiffré avec un algorithme faible. Pour chacun : volumes en clair, outil, algorithme et date du
   dernier inventaire. Chiffrez le poste, puis attendez le prochain inventaire.
6. Colonne **Clé de récupération sauvegardée (déclarée)** : cochez la case et saisissez la date
   quand la clé est sauvegardée (annuaire, coffre de l'équipe). Seule cette déclaration est gardée.
7. Sur la fiche des mesures A.8.24 et A.8.1, le cadre « Chiffrement des disques » montre le taux,
   la date du calcul et le nombre d'écarts. Dans l'onglet des tests de la mesure, le contrôle
   technique « Postes avec un disque non chiffré » (A.8.24) ou « Portables avec un disque non
   chiffré » (A.8.1) s'enregistre comme test d'efficacité. Le tableau de bord propose la carte
   « Ordinateurs à chiffrer qui le sont (%) » et les indicateurs de risque la source « Portables
   avec un disque non chiffré (%) ».

### Étape 45 : Limiter la sécurité du parc au matériel actif

Par défaut, les pages de Parc > Sécurité du parc reprennent tout l'inventaire de GLPI, y compris le
matériel en stock, retiré ou perdu. Vous pouvez les limiter au matériel réellement en service, selon
un ou plusieurs statuts GLPI. Il faut le droit de modifier la rubrique Sécurité du parc.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Matériel actif**.
2. Dans **Statuts du matériel actif**, choisissez un ou plusieurs statuts (par exemple « En
   service »). Un statut parent englobe tous ses sous-statuts, y compris ceux créés plus tard :
   choisir « En service » retient aussi « En service > Prêt ».
3. La case **Compter aussi le matériel sans statut** est cochée par défaut : une machine tout juste
   inventoriée n'a souvent pas encore de statut et reste ainsi visible. Décochez-la si tout votre
   matériel en service porte un statut.
4. Enregistrez. Les vulnérabilités du parc, les machines les plus exposées, les logiciels à
   surveiller, la fin de vie et les garanties, les contrôles techniques, le chiffrement, les
   correctifs, la journalisation, la supervision, les contrôleurs de gestion, les sauvegardes, la
   couverture EDR, la conformité des postes et la virtualisation, ainsi que leurs indicateurs, ne
   comptent plus que ce matériel. Ces pages affichent « Parc limité aux statuts : ... », avec un
   lien vers le réglage pour qui peut le modifier.
5. Sur la fiche d'un matériel hors du parc actif, l'onglet **Sécurité 360°** reste complet et le
   signale. Pour revenir à tout l'inventaire, videz la liste des statuts.

### Étape 46 : Suivre le retard des correctifs de sécurité (mesures A.8.8 et A.8.19)

L'agent d'inventaire de GLPI remonte le système de chaque ordinateur, sa version et, selon la
plateforme, les mises à jour installées (articles KB de Windows) ou les paquets installés avec leur
date. Le plugin lit ces données ; il ne lance aucune mise à jour et ne modifie rien dans GLPI. Il
faut le droit du plugin et le droit natif de lecture des ordinateurs.

1. Ouvrez Sécurité technique > **Correctifs de sécurité**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. Dans **Délais cibles par criticité**, réglez le nombre de jours admis depuis le dernier correctif
   pour les ordinateurs critiques, importants et standard (15, 30 et 60 jours par défaut). La
   criticité vient de la classification C/I/D de l'ordinateur ; un ordinateur publié sur Internet par
   un flux réseau déclaré est critique. Ces délais se règlent dans Configuration > Plugins > GRC
   Manager, onglet **Parc** (bouton **Modifier dans la configuration**) ; il faut le droit de modifier
   le plugin.
3. Les compteurs donnent le taux d'ordinateurs dans les délais, le nombre en retard et d'état
   inconnu (aucune mise à jour datée : pas d'agent, ou un système dont l'agent ne remonte pas les
   mises à jour), les serveurs critiques et les ordinateurs publiés sur Internet en retard.
4. La liste commence par les retards, les ordinateurs exposés sur Internet et critiques d'abord.
   Pour chacun : système et version, date du dernier correctif connu et son origine, délai cible,
   jours de retard, CVE connues du système et fin de support, date du dernier inventaire (badge
   « Inventaire ancien » au-delà de 30 jours). Appliquez les correctifs, puis attendez le prochain
   inventaire.
5. Sur la fiche des mesures A.8.8 et A.8.19, le cadre « Correctifs de sécurité » montre le taux, les
   retards et la date du calcul. Le tableau de bord propose la carte « Ordinateurs aux correctifs
   dans les délais (%) » et les indicateurs de risque la source « Serveurs critiques avec
   correctifs en retard ».

### Étape 47 : Mesurer la couverture de l'authentification multifacteur (mesures A.8.5 et A.5.17)

L'auditeur demande quels comptes, et surtout quels administrateurs et accès distants, sont protégés
par une authentification multifacteur (MFA). Le plugin lit la double authentification de GLPI et
les méthodes que vous importez depuis votre fournisseur d'identité ; il ne modifie rien et ne lit
jamais de secret. Il faut le droit du plugin et la lecture native des utilisateurs.

1. Ouvrez Revue des accès > **Couverture MFA**. L'encadré « À quoi sert cette page ? » rappelle
   ce qui est attendu.
2. Les compteurs donnent le taux de MFA de tous les comptes actifs de vos entités, des
   **administrateurs** (profil qui peut modifier la configuration ou les profils de GLPI, ou rôle
   d'administrateur déclaré par le fournisseur) et des **comptes à accès distant**.
3. Dans **Méthodes enregistrées chez votre fournisseur d'identité**, choisissez le fournisseur
   (Microsoft Entra ID, Okta, Google Workspace, solution sur site) et importez son export CSV. Pour
   Entra ID : Protection > Méthodes d'authentification > Détails de l'inscription des utilisateurs,
   télécharger. Pour un autre outil : une ligne par compte avec les colonnes `login` ou `email`,
   `methods` (ou `mfa` oui/non), et au choix `admin`, `remote_access`, `excluded`,
   `exclusion_reason`. Les comptes sont rapprochés par identifiant, adresse e-mail ou partie de
   l'UPN avant le @ ; ceux qui ne correspondent à aucun compte GLPI sont listés à part.
   Pour Entra ID, vous pouvez aussi lire le rapport directement : inscrivez une application dans
   le centre d'administration Entra, donnez-lui la permission d'application AuditLog.Read.All avec
   le consentement de l'administrateur et créez un secret client. Ouvrez ensuite Configuration >
   Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la connexion** du cadre
   **Lire directement Microsoft Entra ID (Microsoft Graph)**), saisissez le locataire,
   l'identifiant d'application et le secret dans **Microsoft Entra ID et Microsoft Graph** puis
   enregistrez ; **Tester la connexion** les vérifie sans rien lire. De retour sur la page,
   **Lire maintenant dans Microsoft Graph** remplace l'import Entra ID de l'entité ; rien n'est
   écrit dans Entra ID.
   Si le locataire est partagé avec d'autres sociétés, remplissez **Domaines UPN autorisés**
   (par exemple `exemple.fr, filiale.exemple.fr`) : seuls les comptes dont l'UPN se termine
   exactement par l'un de ces domaines sont lus et comptés. Un sous-domaine se liste à part.
4. Pour **Okta** et **Google Workspace**, la lecture directe remplace aussi l'export CSV, toujours
   en lecture seule. Dans l'onglet **Connecteurs** de la configuration : bloc **Okta : facteurs
   MFA**, saisissez le domaine de l'organisation (par exemple `exemple.okta.com`) et un jeton d'API
   créé par un administrateur en lecture seule (Security > API > Tokens) ; bloc **Google
   Workspace : validation en deux étapes**, collez la clé JSON d'un compte de service dont l'ID
   client a reçu, dans la console d'administration Google, la délégation au niveau du domaine
   pour le seul champ d'application `admin.directory.user.readonly`, et l'adresse d'un
   administrateur qui peut lire les utilisateurs. Le jeton et la clé sont chiffrés et jamais
   réaffichés. Sur la page, le cadre **Lire directement Okta et Google Workspace** propose
   **Lire maintenant** pour chacun. Google indique seulement si le compte est inscrit à la
   validation en deux étapes, pas la méthode : un SMS n'y est donc pas signalé comme méthode
   faible.
5. Pour que la couverture reste à jour sans clic, cochez dans chaque bloc **Lire les méthodes MFA
   automatiquement** et choisissez l'entité où ranger le résultat. L'action automatique
   « mfasync » est désactivée par défaut ; elle tourne une fois par jour dès qu'un fournisseur est
   coché (fréquence modifiable depuis le lien **Ouvrir l'action automatique**). Une lecture en
   erreur ou incomplète ne remplace rien.
6. Choisissez les groupes GLPI des utilisateurs du VPN ou du bureau à distance dans Configuration >
   Plugins > GRC Manager, onglet **Personnes et politiques**, cadre **Quels comptes ont un accès
   distant ?** (le bouton **Modifier les réglages** de la page y mène).
7. La liste commence par les **écarts** : administrateur sans MFA, accès distant sans MFA, SMS,
   appel ou e-mail seul, compte exclu sans justification. Traitez-les dans votre fournisseur
   d'identité, puis importez un nouvel export.
8. Sur la fiche des mesures A.8.5 et A.5.17, le cadre « Couverture MFA » montre les taux, le nombre
   d'administrateurs sans MFA et la date du calcul. Le tableau de bord propose la carte
   « Administrateurs protégés par MFA (%) », les indicateurs de risque la source « Administrateurs
   sans MFA », et la page Hygiène des comptes rappelle leur nombre.

### Étape 48 : Vérifier que les actifs importants envoient leurs journaux (mesures A.8.15, A.8.16 et A.8.17)

Le plugin compare la liste des hôtes connus de vos plateformes de journaux aux ordinateurs et
matériels réseau de GLPI. Il lit seulement : il ne lance rien sur les plateformes et ne modifie rien
dans GLPI. Il faut le droit du plugin et le droit natif de lecture des ordinateurs.

1. Ouvrez Sécurité technique > **Couverture de la journalisation**. L'encadré « À quoi sert cette
   page ? » rappelle ce qui est attendu.
2. Dans **Quels actifs doivent envoyer leurs journaux ?**, choisissez les actifs concernés (par
   défaut les actifs critiques, les serveurs et les matériels réseau), le nombre de jours sans
   événement au-delà duquel les journaux sont dits interrompus (7 par défaut) et la conservation
   exigée par votre politique (180 jours par défaut). Un actif est critique quand un axe de sa
   classification C/I/D est élevé ou qu'un flux réseau le publie sur Internet. Ces réglages se font
   dans Configuration > Plugins > GRC Manager, onglet **Parc** (bouton **Modifier dans la
   configuration** de la page).
3. Dans **Sources de journaux**, importez la liste des hôtes de chaque plateforme : par exemple, dans
   Splunk, la recherche `| metadata type=hosts index=*` exportée en CSV (colonnes `host`,
   `lastTime`) ; dans Graylog, Elastic ou OpenSearch, un tableau des sources avec leur dernier
   horodatage. Quand le plugin Wazuh est actif, ses agents actifs sont lus directement. Un nouvel
   import de la même plateforme remplace le précédent. Seuls le nom, l'adresse et la date du dernier
   événement sont gardés.
4. Dans **Conservation et synchronisation des horloges**, déclarez pour chaque plateforme la durée
   de conservation, l'obligation du registre qui impose une durée (et laquelle), et le serveur de
   temps. La conservation exigée est la plus longue entre la politique et l'obligation ; un badge
   signale une conservation trop courte ou non déclarée.
5. La liste **Actifs qui doivent envoyer leurs journaux** commence par ceux qui n'envoient rien,
   puis ceux dont les journaux sont interrompus, les actifs critiques d'abord. Les hôtes qui envoient
   des journaux mais que GLPI ne connaît pas sont listés à part : vérifiez leur nom ou ajoutez-les à
   l'inventaire.
6. Sur la fiche des mesures A.8.15, A.8.16 et A.8.17, le cadre « Couverture de la journalisation »
   montre le taux, les actifs critiques sans journalisation, les plateformes à la conservation
   insuffisante et la date du calcul. Les indicateurs de risque proposent la source « Actifs
   critiques sans journalisation (%) ».

### Étape 49 : Mesurer la conformité de configuration avec OpenSCAP (mesure A.8.9)

OpenSCAP vérifie une machine contre un guide de durcissement (profils CIS, ANSSI, DISA STIG… du
projet SCAP Security Guide) et produit un fichier de résultats XCCDF ou ARF. Le plugin lit ce
fichier : il ne lance aucune analyse et ne modifie rien sur les machines. Il faut le droit du plugin
et le droit natif de lecture des ordinateurs ; importer demande le droit de modifier le plugin.

1. Sur la machine, lancez l'analyse avec un fichier de résultats, par exemple
   `oscap xccdf eval --profile <profil> --results-arf resultats-arf.xml <ssg-datastream.xml>`.
   L'option `--results` (XCCDF seul) convient aussi. Le rapport HTML ne s'importe pas.
2. Ouvrez Sécurité technique > **Conformité de configuration**. L'encadré « À quoi sert cette
   page ? » rappelle ce qui est attendu. Dans **Importer des résultats OpenSCAP**, choisissez le
   fichier et cliquez sur **Importer**. Un fichier peut contenir plusieurs machines ; un fichier déjà
   importé n'est pas compté deux fois. Un fichier d'exemple fictif est téléchargeable.
3. Chaque résultat est rapproché de l'ordinateur GLPI du même nom (nom d'hôte, nom complet ou nom
   court), parmi ceux que vous voyez. Les résultats sans ordinateur, ou avec plusieurs homonymes,
   sont listés dans **Résultats d'analyse non rapprochés d'un ordinateur** : choisissez l'ordinateur
   et cliquez sur **Rattacher**.
4. Les compteurs donnent la conformité moyenne, le nombre de machines analysées, celles sous
   l'objectif de 80 % et celles avec une règle de gravité haute en échec. Le taux d'une analyse est
   la part des règles conformes parmi les règles vérifiées (les règles non applicables ne comptent
   pas). La liste montre la dernière analyse de chaque ordinateur, les moins conformes d'abord, avec
   l'évolution depuis l'analyse précédente du même profil.
5. **Détails** ouvre une analyse : règles en échec par gravité et historique de la machine. Le
   bouton **Proposer un ticket** crée, sur votre clic seulement, un ticket de remédiation lié à
   l'ordinateur avec les règles en échec. Les règles en échec les plus fréquentes du parc sont en bas
   de page.
6. Sur la fiche de la mesure A.8.9, le cadre « Conformité de configuration » montre ces chiffres et
   la date de la dernière analyse. Les indicateurs de risque proposent la source « Ordinateurs
   analysés avec une règle de configuration de gravité haute en échec (%) ».

Sécurité de l'import : le fichier est lu en flux (les gros rapports ARF passent), toute déclaration
de type de document ou d'entité est refusée et aucun accès réseau n'est fait pendant la lecture. Le
fichier lui-même n'est pas conservé, seulement les compteurs et les règles en échec.

Si le plugin Inventaire Docker (0.12.0 ou suivant) est installé, le même cadre ajoute une ligne
**Inventaire Docker : configuration à risque** : part des services sans écart critique ni haut (le
chiffre à montrer à l'auditeur), part sans aucun écart, exceptions expirées ou qui finissent dans les
30 jours, et un lien vers la sous-page « Configuration à risque » du plugin.

### Étape 50 : Suivre l'audit de sécurité de l'Active Directory (mesures A.5.15 à A.5.18, A.8.2 et A.8.5)

L'Active Directory est la première cible des attaques : comptes privilégiés, délégations, comptes
inactifs. Le plugin garde les résultats des audits que votre équipe réalise avec PingCastle ; il ne
lance aucun outil et n'interroge jamais l'annuaire. La page est réservée au droit des registres
sensibles : ces rapports décrivent les faiblesses du domaine.

1. Sur un poste du domaine, lancez PingCastle et choisissez le contrôle de santé (option
   `--healthcheck`). Il produit un fichier `ad_hc_<domaine>.xml` (et un fichier HTML, inutile ici).
   PingCastle est gratuit pour un usage interne ; un prestataire qui audite un client a besoin d'une
   licence.
2. Ouvrez Sécurité technique > **Audit de sécurité de l'Active Directory**. L'encadré « À quoi sert
   cette page ? » rappelle ce qui est attendu. Pour essayer, téléchargez le rapport d'exemple fictif
   (domaine `exemple.test`).
3. Dans **Importer un rapport PingCastle**, choisissez le fichier XML et laissez cochée la case
   d'archivage : le rapport, débarrassé de ses mots de passe, est gardé comme document restreint.
   Il faut le droit de modifier les registres sensibles. Un fichier qui déclare un DOCTYPE ou des
   entités est refusé, et le même fichier n'est importé qu'une fois.
4. La carte de chaque domaine donne le dernier score (de 0, le meilleur, à 100) avec un badge vert,
   orange ou rouge, et son évolution depuis le rapport précédent. Le détail montre le score de
   chaque catégorie (objets obsolètes, comptes privilégiés, relations d'approbation, anomalies).
5. La liste des **règles déclenchées** donne, pour chacune, la gravité, les points, le constat de
   PingCastle et les mesures de l'Annexe A concernées. Seuls ces éléments sont gardés : jamais la
   liste des comptes, ni un mot de passe trouvé dans les stratégies de groupe (un badge rouge signale
   leur présence : changez-les).
6. Pour une règle que vous traitez, cliquez sur **Proposer une action** : la fiche de non-conformité
   s'ouvre pré-remplie (domaine, règle, mesures, constat). Relisez-la, désignez un responsable et une
   échéance, puis enregistrez. Ou cliquez sur **Ouvrir un ticket**. Rien n'est créé sans votre clic,
   et ces liens suivent la règle dans les rapports suivants.
7. Importez un nouveau rapport après les corrections : la page montre les règles apparues (badge
   « Nouvelle ») et les règles résolues depuis le rapport précédent.
8. Sur la fiche des mesures A.5.15, A.5.17, A.5.18, A.8.2 et A.8.5, le cadre « Audit de sécurité de
   l'Active Directory » montre le score de chaque domaine et le nombre de règles qui concernent la
   mesure. Le tableau de bord propose la carte « Score de sécurité de l'Active Directory » et les
   indicateurs de risque la source du même nom.

### Étape 51 : Ajouter Purple Knight, Maester et ScubaGear à l'audit de sécurité (mesures A.5.15 à A.5.18, A.5.23, A.8.2 et A.8.5)

La page **Audit de sécurité de l'Active Directory** lit aussi les fichiers de trois autres outils
gratuits. Le type de fichier est reconnu tout seul ; le plugin ne lance aucun outil et n'interroge
ni l'annuaire ni le locataire Microsoft 365.

1. **Purple Knight** (Active Directory, indicateurs d'exposition et de compromission) : après
   l'analyse, enregistrez les indicateurs de sécurité au format CSV, puis importez ce fichier. Si
   l'export n'a pas de colonne de domaine, saisissez le domaine dans le champ **Domaine (si le
   fichier n'en donne pas)**. Le score de Purple Knight va de 0 à 100, 100 étant le meilleur : la
   page le retourne (100 moins le score) pour garder la même lecture que PingCastle, 0 le meilleur.
2. **Maester** (Entra ID et Microsoft 365) : lancez `Invoke-Maester`, puis importez le fichier
   `TestResults-<date>.json` du dossier `test-results`. **ScubaGear** : lancez `Invoke-SCuBA`, puis
   importez le fichier `ScubaResults_<identifiant>.json` du dossier de sortie. Le score de la page est
   la part des contrôles en échec.
3. Chaque carte porte le badge de l'outil. Le détail donne le nombre de contrôles réussis, puis la
   liste des **contrôles en échec** avec leur gravité, leur catégorie (sécurité des comptes,
   délégation, Kerberos, identité Entra ID, services Microsoft 365...) et les mesures de l'Annexe A
   concernées (A.5.23 pour les services en nuage). Les boutons **Proposer une action** et
   **Ouvrir un ticket** fonctionnent comme pour PingCastle.
4. Seuls le score et les contrôles en échec sont gardés : jamais la liste des comptes, la
   configuration brute du locataire (section `Raw` de ScubaGear), le compte qui a lancé Maester, ni un
   texte qui ressemble à un mot de passe. Les fichiers trop gros, trop profonds ou mal formés sont
   refusés. Seul le rapport PingCastle peut être archivé comme document restreint.
5. Pour un locataire Entra ID, un encadré renvoie à la page **Couverture MFA** : Maester et
   ScubaGear contrôlent la configuration (accès conditionnel, méthodes d'authentification, rôles),
   tandis que la couverture MFA compte par compte vient de cette page (lecture par Microsoft Graph ou
   import CSV). Le score de sécurité de l'AD du tableau de bord et des indicateurs de risque ne
   retient que PingCastle et Purple Knight.

### Étape 52 : Contrôler les droits d'accès aux partages de fichiers Windows (mesures A.5.15, A.5.18 et A.8.3)

L'auditeur demande la preuve que les accès aux dossiers partagés sont limités au besoin et revus.
Le plugin ne se connecte à aucun serveur de fichiers et ne modifie aucun droit : un administrateur
lance un script PowerShell en lecture seule, puis importe le fichier CSV qu'il produit. Il faut le
droit du plugin et le droit des registres sensibles (en modification pour importer).

1. Ouvrez Revue des accès > **Droits sur les partages de fichiers**. L'encadré « À quoi sert cette
   page ? » rappelle ce qui est attendu.
2. Dans **Importer les droits d'un serveur de fichiers**, cliquez sur **Télécharger le script
   PowerShell** et copiez `Export-GrcShareAccess.ps1` sur le serveur de fichiers. Lancez-le avec un
   compte qui peut lire les dossiers :

   ```powershell
   .\Export-GrcShareAccess.ps1 -Depth 2 -OutFile shares.csv
   ```

   Le script lit les partages (`Get-SmbShare`, partages d'administration exclus), leurs droits de
   partage (`Get-SmbShareAccess`), les droits NTFS de la racine et ceux posés sur les sous-dossiers
   jusqu'à `-Depth` niveaux (`Get-Acl`), l'héritage et le propriétaire. `-Share Compta,Projets`
   limite la lecture à certains partages ; `-ResolvePrincipalType` demande à Active Directory si
   chaque compte est un utilisateur ou un groupe. Un export d'un autre outil est accepté s'il a des
   colonnes telles que `Server`, `Share`, `Folder`, `Identity`, `Rights`, `AccessType`,
   `IsInherited` et `InheritanceProtected` ; **Télécharger un fichier d'exemple** en montre un.
3. Importez le fichier. Les comptes sont rapprochés des utilisateurs (identifiant) et des groupes
   (nom) de GLPI. Un nouvel import du même serveur montre les **droits ajoutés et retirés** depuis
   le précédent ; l'historique est dans **Imports et évolution dans le temps**.
4. La liste des partages commence par les plus exposés. Les écarts signalés sont : **tout le monde
   peut modifier** (Tout le monde, Utilisateurs authentifiés, Utilisateurs du domaine ou Invités avec
   un droit de modification), **compte supprimé** (SID non résolu ou compte à la corbeille de GLPI)
   ou **désactivé** qui a encore des droits, **droit donné à une personne** plutôt qu'à un groupe,
   **héritage cassé** sur un sous-dossier d'un partage sensible, **partage sans propriétaire**.
5. Ouvrez un partage : classez-le (confidentialité, intégrité, disponibilité) et désignez son
   **propriétaire**. Le score pondéré compte 3 par écart grave et 1 pour les autres, multiplié par 3
   pour un partage classé élevé et par 2 pour moyen.
6. Cliquez sur **Lancer une revue** : le propriétaire décide pour chaque droit (garder, modifier ou
   retirer, avec un commentaire pour les deux derniers), puis **Clôturer la revue**. Les décisions
   sont tracées avec leur auteur et leur date. L'administrateur applique les changements sur le
   serveur ; l'import suivant montre les droits retirés.
7. Sur la fiche des mesures A.5.15, A.5.18 et A.8.3, le cadre « Droits sur les partages de
   fichiers » montre le nombre de partages, ceux qui ont un écart, les droits qui laissent tout le
   monde modifier, ceux des comptes supprimés ou désactivés et les partages revus dans les douze
   derniers mois.

### Étape 53 : Prouver que les actifs importants sont sauvegardés (mesures A.8.13 et A.5.30)

Le plugin compare les machines connues de vos outils de sauvegarde aux ordinateurs et matériels
réseau de GLPI. Il lit seulement : il ne lance aucune sauvegarde ni restauration et ne modifie rien
dans l'outil ni dans GLPI. Il faut le droit du plugin et le droit natif de lecture des ordinateurs.

1. Ouvrez Sécurité technique > **Couverture des sauvegardes**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. Avec le bouton **Modifier les réglages** (Configuration > Plugins > GRC Manager, onglet **Parc**),
   cadre **Quels actifs doivent être sauvegardés, et à quelle fréquence ?**, choisissez les actifs
   concernés (par défaut les actifs critiques et les serveurs), l'ancienneté maximale par défaut de
   la dernière sauvegarde réussie (48 heures) et la fréquence attendue des tests de restauration
   (12 mois). L'ancienneté admise d'un actif est le plus petit RPO entre celui de l'actif (onglet de
   classification C/I/D) et ceux des processus métier qui l'utilisent ; sans RPO, la valeur par
   défaut s'applique.
3. Pour **Veeam Backup & Replication**, créez dans la console Veeam un compte dédié avec le rôle
   « Veeam Backup Viewer » (lecture seule), puis, avec le bouton **Régler la connexion** (onglet **Connecteurs** de la
   configuration), saisissez l'adresse du serveur (par exemple
   `https://veeam.exemple.test:9419`), le compte, son mot de passe et la révision de l'API REST.
   Le mot de passe est chiffré avec la clé de GLPI et n'est jamais réaffiché ; **Tester la connexion**
   vérifie le compte sans rien lire. Sur la page des sauvegardes, **Lire maintenant depuis Veeam** lit, sur votre clic seulement, les points de restauration des 31 derniers jours et
   le dernier résultat de chaque travail. Une lecture refusée ou incomplète ne remplace rien. Un
   serveur à adresse interne demande à un administrateur d'autoriser les adresses internes dans la
   page de configuration du plugin, et son certificat doit être reconnu par le serveur GLPI.
4. Pour les autres outils (Acronis, Commvault, Synology Active Backup, Proxmox Backup Server…),
   exportez en CSV la liste des machines protégées avec la date de leur dernière sauvegarde, puis
   importez-la dans **Outils de sauvegarde**. Colonnes reconnues : machine (`host`, `vm`, `device`,
   `client`, `backup-id`…), `ip`, travail, dernière réussite (`last success`, `last backup`,
   `backup-time`), date d'exécution et résultat. Un journal avec une ligne par exécution convient :
   la plus récente de chaque machine compte. Un nouvel import du même outil remplace le précédent.

   Pour un import sans clic, réglez un **dossier surveillé** (onglet **Connecteurs** de la
   configuration, cadre **Couverture des sauvegardes : dossier surveillé** ; droit de modifier la
   rubrique Sécurité du parc et la configuration de GLPI) : un dossier sous le dossier des fichiers de GLPI (par exemple
   `_plugins/grcmanager/backups`), l'**entité** des résultats et l'**outil de sauvegarde**, fixés ici
   et jamais par le fichier. Un export planifié de votre outil y dépose un fichier `.csv` ou `.txt`
   (mêmes colonnes que l'import manuel) ; l'action automatique `backupcoverageimport`, désactivée
   par défaut, l'importe toutes les heures, puis le range dans `imported` ou `rejected`. Chaque
   fichier remplace les résultats précédents de cet outil dans cette entité. Une colonne facultative
   `computers_id` (identifiant de l'ordinateur dans GLPI) passe avant le nom et l'adresse IP ; elle
   est ignorée si l'ordinateur n'existe pas, est à la corbeille ou hors de l'entité réglée. La page
   indique la provenance (dossier surveillé, nom du fichier, date) et le bouton **Importer le dossier
   maintenant** lance un passage tout de suite.

   Les **copies hors ligne** (copies sur bande, support déconnecté) sont la copie qu'un rançongiciel
   ne peut pas chiffrer, le « 1 » de la règle 3-2-1. Ajoutez à l'export une colonne facultative
   `kind` (ou `type`, `copy`) : les valeurs `tape`, `bande`, `offline` ou `hors ligne` désignent une
   copie hors ligne, toute autre valeur une sauvegarde principale. Une copie hors ligne est suivie à
   part : elle ne change jamais l'état ni la date de la sauvegarde principale, ni l'indicateur de
   risque, ni l'alerte, ni l'historique des exécutions. Un import ne remplace que les lignes des
   natures qu'il contient : l'export des copies sur bande d'un outil n'efface pas ses sauvegardes
   principales, et inversement. Dans le même cadre de réglages que l'étape 2, l'**ancienneté
   maximale d'une copie hors ligne** vaut 30 jours par défaut (`0` désactive l'indicateur).
5. La liste **Actifs qui doivent être sauvegardés** commence par ceux qui n'ont aucune sauvegarde,
   puis ceux dont la sauvegarde est trop ancienne, puis ceux dont la dernière tentative a échoué.
   Elle donne l'ancienneté admise et son origine, et le dernier test de restauration repris des
   exercices de reprise : enregistrez le test sur le processus (onglet « Stratégie de reprise ») en
   désignant l'actif testé. Les machines sauvegardées que GLPI ne connaît pas sont listées à part.
   Dès qu'une copie hors ligne a été importée, une colonne **Copie hors ligne** (récente, trop
   ancienne ou aucune) s'ajoute, avec le filtre **Sans copie hors ligne récente**.
6. Sous l'outil de sauvegarde d'un actif, le lien **Historique des exécutions** liste toutes les
   exécutions de sauvegarde importées pour lui, de la plus récente à la plus ancienne : date,
   résultat (badge de couleur), durée et taille quand le fichier les donne (colonnes comme
   `start time`, `end time`, `duration`, `size` ou `transferred`), outil et travail. Chaque import
   (fichier, dossier surveillé ou lecture de Veeam) ajoute ses exécutions et garde les précédentes ;
   réimporter le même fichier n'ajoute rien. L'état de l'actif et l'indicateur de risque restent
   calculés sur la dernière sauvegarde connue. L'historique est conservé 365 jours par défaut :
   modifiez **Conserver l'historique des exécutions (jours)** dans le même cadre de réglages qu'à
   l'étape 2 ; les exécutions plus anciennes sont effacées après chaque import et par l'action
   automatique `backupcoverageimport`. **Supprimer l'import** retire les derniers résultats d'un
   outil, pas l'historique. L'historique suit les mêmes droits que la page.
7. Sur la fiche des mesures A.8.13 et A.5.30, le cadre « Couverture des sauvegardes » montre le taux
   de sauvegardes récentes, les actifs critiques sans sauvegarde récente, les échecs et les actifs
   critiques sans test de restauration récent, et, dès qu'une copie hors ligne a été importée, les
   actifs critiques avec une copie hors ligne récente (par exemple « 3 / 4 ») ; la vue Sécurité 360°
   d'un actif indique la date de sa dernière copie hors ligne. Les indicateurs de risque proposent
   la source « Actifs critiques sans sauvegarde récente (%) ».

### Étape 54 : Mesurer la maturité de chaque mesure et fixer les cibles (articles 6.2, 9.3 et 10.1)

Le score de maturité global résume le SMSI en un chiffre. Pour bâtir et défendre la feuille de
route, on évalue en plus chaque mesure : « nous sommes au niveau 2 et visons le niveau 4 l'an
prochain ». Ces niveaux sont facultatifs : ils ne changent ni l'état de mise en œuvre des mesures
ni le score de maturité.

1. Ouvrez Tableau de bord > **Maturité par mesure**, puis **Ajouter**. Donnez un nom (par exemple
   « Évaluation 2026 »), la date de l'évaluation et le pilote. La campagne reprend les mesures
   applicables de la SoA de l'entité ; les cibles, échéances, responsables et justifications de la
   campagne précédente sont repris.
2. Dans l'onglet **Niveaux par mesure**, choisissez pour chaque mesure le niveau actuel et le niveau
   cible, de 0 (inexistant) à 5 (optimisé), l'échéance, le responsable et la justification, puis
   cliquez sur **Enregistrer les niveaux**. Le niveau de la campagne précédente est rappelé sous le
   niveau actuel.
3. L'onglet **Écarts** classe les mesures dont la cible n'est pas atteinte, du plus grand écart au
   plus petit puis par échéance (échéance dépassée en rouge). Filtrez par référentiel activé, thème
   ou responsable ; le radar compare les niveaux moyens actuel et cible de chaque thème.
   **Créer l'action** ouvre une piste d'amélioration pré-remplie (mesure, niveaux, échéance,
   responsable) que vous relisez et enregistrez vous-même ; elle suit ensuite le circuit CAPA.
4. L'onglet **Comparaison** met côte à côte les niveaux actuels de deux campagnes de la même
   entité : mesures en progrès, en recul et inchangées.
5. **Rapport (PDF)** produit la synthèse pour la revue de direction : niveaux moyens par thème,
   écarts triés et comparaison avec la campagne précédente.
6. Les libellés de l'échelle se renomment dans la configuration du plugin, cadre
   **Échelle de maturité par mesure** (un champ vide garde le libellé par défaut, traduit).

### Étape 55 : Lire la supervision NMS (mesures A.8.16, A.8.6 et A.5.30)

L'auditeur demande comment les serveurs et services sont surveillés, s'ils sont disponibles comme
prévu et si leur capacité est suivie. Le module **Supervision (NMS)** lit votre outil de supervision
réseau **en lecture seule** (Zabbix, ManageEngine OpManager, LibreNMS ou Paessler PRTG) et
rapproche ses hôtes des ordinateurs et matériels réseau de GLPI ; il ne modifie jamais rien dans
l'outil. Il faut le droit du plugin et la lecture native des ordinateurs.

1. Préparez un compte de lecture dans votre outil :
   - **Zabbix** : Utilisateurs > Rôles utilisateur, un rôle de type Utilisateur dont l'API est
     limitée à host.get, problem.get, event.get, service.get, sla.get, sla.getsli, item.get,
     trend.get et history.get (les trois dernières pour la disponibilité mesurée des hôtes) ;
     Utilisateurs > Utilisateurs, un utilisateur de ce rôle dans un groupe qui a la lecture des
     groupes d'hôtes à superviser ; Utilisateurs > Jetons d'API, un jeton pour lui.
   - **OpManager** : Settings > User Management, un utilisateur en lecture seule sur les
     équipements à superviser, avec l'accès à l'API REST activé (désactivé par défaut) ; connecté
     avec lui, icône d'engrenage > Quick Links > REST API Key pour copier sa clé.
   - **LibreNMS** : menu engrenage > Manage Users, un utilisateur de niveau **Global Read**, qui
     peut tout lire et ne rien modifier ; menu engrenage > API > API Tokens, un jeton pour lui.
   - **PRTG** : Setup > System Administration > User Accounts, un utilisateur en lecture seule,
     dans un groupe d'utilisateurs qui a l'accès en lecture aux groupes à superviser ; connecté
     avec lui, Setup > Account Settings > API Keys, une clé avec l'accès en lecture.
2. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la
   connexion** de Sécurité technique > **Supervision (NMS)**). Choisissez le **Type de NMS**
   (Zabbix par défaut) : seuls les champs de ce type s'affichent, ceux des autres types sont
   gardés. Saisissez le nom ou l'adresse IP du serveur, avec un chemin si besoin (par exemple
   `zabbix.exemple.test/zabbix`), et son port dans le champ voisin : le plugin ajoute lui-même le
   protocole. La case **Utiliser HTTP (non chiffré)** n'apparaît que si les adresses internes sont
   autorisées (Configuration du plugin > Connexions sortantes). Saisissez le jeton ou la clé,
   choisissez l'entité des lectures puis enregistrez ; **Tester la connexion** vérifie l'adresse et
   le secret sans rien enregistrer. Le jeton ou la clé est chiffré par GLPI et n'est jamais
   réaffiché.
3. Sur la page **Supervision (NMS)**, cliquez sur **Lire maintenant**. Une lecture en échec ne
   remplace pas la précédente ; la case « Lire automatiquement chaque jour » active la tâche
   automatique « zabbix » (nom gardé pour tous les outils), désactivée par défaut.
4. Dans **Quels actifs doivent être supervisés ?**, choisissez les actifs concernés (actifs
   critiques, serveurs et matériels réseau, par défaut) et la période des problèmes.
5. Les compteurs donnent le taux d'actifs supervisés, les **actifs critiques non supervisés**, les
   problèmes ouverts de gravité haute et les actifs saturés (disque, mémoire, processeur) ; avec
   Zabbix, aussi la disponibilité de service la plus faible. La liste des actifs montre pour chacun
   sa supervision, sa disponibilité mesurée, ses problèmes ouverts et son plus long arrêt comparé au
   RTO des processus métier qui en dépendent.
6. Dans **Problèmes des N derniers jours**, un problème de gravité haute peut être **proposé comme
   incident de sécurité** ou devenir un **ticket** : il n'est créé que sur votre clic. Un problème
   acquitté dans l'outil porte le badge « Acquitté dans » suivi du nom de l'outil.
7. Avec Zabbix, dans **Disponibilité des services (SLA Zabbix)**, rattachez chaque service au
   processus métier qu'il porte. OpManager, LibreNMS et PRTG ne fournissent pas de SLA par les
   appels lus : ce cadre est alors masqué. Les hôtes non rapprochés d'un actif sont listés à part.
8. Ce que chaque autre outil fournit :
   - **OpManager** : un équipement est rapproché par son nom ou son adresse IP (pas de numéro de
     série dans la liste des équipements) ; une alarme revenue à « Clear » apparaît comme résolue,
     sans durée connue, car OpManager ne donne que l'heure de sa dernière modification.
   - **LibreNMS** : un équipement est rapproché par son nom, son adresse IP ou son **numéro de
     série** ; un équipement désactivé ou ignoré n'est pas supervisé, un équipement injoignable est
     indisponible. La gravité vient de la règle d'alerte (critical ou warning). Seules les alertes
     ouvertes sont lues : une alerte revenue à la normale disparaît à la lecture suivante.
   - **PRTG** : seuls les équipements et les capteurs en état d'alarme sont lus. Un équipement est
     rapproché par son nom ou son adresse IP ; en pause, il n'est pas supervisé. Un capteur Down
     donne un problème de gravité haute, un capteur Warning ou Unusual un problème moyen ; « Down
     (acquitté) » apparaît comme acquitté. L'état d'un équipement résume ses capteurs : un capteur
     de disque en alarme ne rend pas l'équipement indisponible. L'heure affichée est celle du
     dernier contrôle du capteur, pas forcément le début du problème.
9. Sur la fiche des mesures A.8.16, A.8.6 et A.5.30, le cadre « Supervision (NMS) » montre la
   couverture, les saturations ou la disponibilité, avec la date de la lecture et l'outil lu. Les
   ordinateurs, matériels réseau et processus métier ont un onglet « Supervision (NMS) », et les
   indicateurs de risque proposent trois sources : disponibilité des services du mois, problèmes
   ouverts de gravité haute, actifs critiques non supervisés.

### Étape 56 : Recenser et contrôler les cartes de gestion des serveurs (mesures A.8.2, A.8.9 et A.8.22)

Les cartes de gestion à distance (HPE iLO, Dell iDRAC, Lenovo XClarity Controller, Supermicro
IPMI) donnent le contrôle complet d'un serveur, même éteint. Le plugin les lit **en lecture seule**
par Redfish : il n'envoie que des requêtes de lecture (GET), ne redémarre rien, ne met à jour aucun
firmware et ne change aucun réglage. Il faut le droit du plugin et le droit natif de lecture des
ordinateurs ; le droit de modifier le plugin pour déclarer, lire et importer.

1. Sur chaque contrôleur, créez un compte local avec le rôle **lecture seule** (ReadOnly), réservé
   au plugin.
2. Les contrôleurs ont presque toujours une adresse interne : dans la configuration du plugin,
   section **Connexions sortantes**, autorisez les adresses internes (la page le rappelle tant que ce
   n'est pas fait).
3. Ouvrez Sécurité technique > **Contrôleurs de gestion des serveurs**. Dans **Déclarer un
   contrôleur lu par Redfish**, saisissez son nom, son adresse `https://`, le compte et son mot de
   passe. Le mot de passe est chiffré par GLPI et n'est jamais réaffiché ; il faut le ressaisir si
   l'adresse ou le compte changent. Laissez **Serveur dans GLPI** vide pour rapprocher le serveur
   par son numéro de série.
4. Un contrôleur au certificat auto-signé est refusé tant que vous ne cochez pas **Accepter un
   certificat auto-signé pour ce contrôleur** : l'option est désactivée par défaut, vaut pour ce
   seul contrôleur, et l'écart « Certificat non vérifié » reste signalé.
5. Cliquez sur **Lire maintenant**. Le plugin lit le modèle, le firmware du contrôleur, le BIOS, le
   numéro de série et la santé du serveur, les protocoles ouverts, le certificat HTTPS, le démarrage
   sécurisé et les comptes locaux. Une lecture en échec ne remplace pas la précédente : la cause est
   affichée à côté de la dernière lecture réussie.
6. Pour un contrôleur sans Redfish (IPMI seul), importez un fichier CSV dans **Importer des
   contrôleurs sans Redfish**, une ligne par contrôleur, par exemple :
   `name;address;model;firmware;serial;ipmi_lan;weak_tls;accounts` puis
   `bmc-srv03;192.0.2.30;X11;3.10;SM123456;oui;non;ADMIN:Administrator`.
7. La liste **Contrôleurs et leurs écarts** commence par les écarts graves : IPMI sur le réseau,
   compte par défaut actif, adresse hors des réseaux d'administration, Telnet, protocoles anciens,
   certificat expiré. Survolez un écart pour savoir quoi faire, puis corrigez-le sur le contrôleur :
   le plugin ne fait que le signaler.
8. L'exposition se vérifie par rapport à la matrice des flux : écrivez la plage du réseau
   d'administration dans la source ou la destination d'un flux dont le nom désigne une zone
   d'administration, par exemple `MGMT 10.0.99.0/24`.
9. **Comptes locaux des contrôleurs** liste les comptes et leur rôle, à reprendre dans la revue des
   accès privilégiés. **Serveurs physiques sans contrôleur connu** liste les serveurs de GLPI (par
   leur type ou leur système, hors machines virtuelles) dont personne ne suit la carte de gestion.
10. Sur la fiche d'un ordinateur, l'onglet **Contrôleur de gestion** résume son contrôleur. Sur les
    fiches des mesures A.8.2, A.8.9 et A.8.22, le cadre « Contrôleurs de gestion des serveurs »
    donne les chiffres de la preuve, et les indicateurs de risque proposent la source « Contrôleurs
    de gestion des serveurs avec un écart grave ».

### Étape 57 : Contrôler les droits d'accès à SharePoint, OneDrive et Teams (mesures A.5.15, A.5.18 et A.8.3)

Les documents ne sont plus seulement sur des serveurs de fichiers : l'auditeur regarde aussi les
liens de partage et les invités de Microsoft 365. Le plugin lit les droits par Microsoft Graph, en
lecture seule, et ne modifie rien dans Microsoft 365. Il faut le droit du plugin et le droit des
registres sensibles (en modification pour lire ou importer).

1. Réglez une fois l'application Microsoft Graph dans Configuration > Plugins > GRC Manager, onglet
   **Connecteurs**, cadre **Microsoft Entra ID et Microsoft Graph** (locataire, identifiant
   d'application, secret) (voir étape 47). Accordez-lui en
   plus, avec le consentement de l'administrateur, les permissions d'application
   `Sites.Read.All`, `Files.Read.All`, `User.Read.All` et `GroupMember.Read.All`.
2. Ouvrez Revue des accès > **Droits sur les partages de fichiers**, cadre **Lire les droits
   SharePoint, OneDrive et Teams**. Cliquez sur **Lire SharePoint maintenant**, **Lire OneDrive
   maintenant** ou **Lire Teams maintenant**.
   - SharePoint : droits de la bibliothèque de documents de chaque site et des éléments de premier
     niveau partagés à part ;
   - OneDrive : éléments de premier niveau que chaque personne a partagés (les droits du titulaire
     sont ignorés) ;
   - Teams : propriétaires, membres, invités et visibilité de chaque équipe.
   Si Microsoft Graph refuse l'accès ou si le locataire est trop grand pour une lecture, rien n'est
   remplacé et un message indique quoi faire.
3. Sans accès à Microsoft Graph, importez un fichier CSV (une ligne par droit, colonnes telles que
   `Source`, `Site`, `SiteUrl`, `Item`, `Identity`, `Type`, `Roles` et `LinkScope`) ;
   **Télécharger un fichier d'exemple** en montre un.
4. Les sites, OneDrive et équipes rejoignent la liste des partages, avec les mêmes écarts et le même
   score, plus deux écarts : **lien public** (n'importe qui ayant le lien, sans se connecter) et
   **invité externe**. Un lien « personnes de l'organisation » et une équipe publique comptent comme
   « tout le monde » ; un membre nommé d'une équipe n'est pas un écart.
5. Classez chaque site, désignez son propriétaire et lancez la revue comme pour un partage Windows.
   Les décisions s'appliquent ensuite dans Microsoft 365 ; la lecture suivante montre les droits
   retirés.

### Étape 58 : Suivre les chemins d'attaque vers Domain Admins (mesures A.5.15, A.5.18 et A.8.2)

Un chemin d'attaque est une suite de droits, d'appartenances à des groupes ou de sessions ouvertes qui
permet à un compte ordinaire de prendre le contrôle du groupe **Domain Admins**. BloodHound CE et
Adalanche dessinent ces chemins ; la page **Audit de sécurité de l'Active Directory** lit leur export,
sans lancer l'outil ni interroger l'annuaire.

1. **BloodHound CE** : dans la page **Explore**, lancez la requête des plus courts chemins vers
   Domain Admins, puis exportez le graphe en JSON. **Adalanche** : lancez l'analyse avec Domain Admins
   comme cible, puis exportez le graphe en JSON (format Cytoscape). Un exemple fictif de chaque outil
   se télécharge depuis la partie **Chemins d'attaque vers Domain Admins**.
2. Importez le fichier dans cette partie (pas dans le formulaire des rapports, qui vous y renvoie). Si
   l'export ne donne pas le domaine, saisissez-le dans le champ **Domaine**.
3. La carte du domaine donne le **nombre de comptes ayant un chemin** vers Domain Admins et l'écart
   avec l'export précédent. Le détail sépare utilisateurs et ordinateurs, donne le plus court chemin,
   puis la liste des **comptes les plus exposés** (nombre de sauts, nombre de routes) ; un badge
   **Nouveau** signale un compte absent de l'export précédent. Les comptes déjà de niveau zéro dans
   BloodHound CE ne sont pas comptés.
4. Le bouton **Créer le risque dans le registre** crée, sur clic seulement, un risque pré-rempli
   (impact maximal) dans l'entité de l'import ; les exports suivants du domaine y restent reliés.
   Ajustez ensuite la cotation et le traitement dans le registre.
5. Les fiches des mesures A.5.15, A.5.18 et A.8.2 montrent la preuve (dernier export de chaque
   domaine), et l'indicateur de risque **Comptes ayant un chemin d'attaque vers Domain Admins** suit le
   chiffre dans le temps.
6. Seuls le nombre de comptes et les comptes les plus exposés (nom, type, sauts) sont gardés. Les
   fichiers trop gros, trop profonds ou mal formés sont refusés.

### Étape 59 : Suivre le firmware des cartes de gestion et revoir leurs comptes (mesures A.8.8 et A.8.2)

Une fois les contrôleurs lus (56), leur firmware
et le BIOS du serveur sont suivis comme les autres firmwares du parc, et leurs comptes locaux entrent
dans la revue des accès.

1. Sur la page **Contrôleurs de gestion des serveurs**, la colonne **Firmware et BIOS** affiche pour
   chacun un badge : **Non surveillé** tant que son nom n'est relié à aucun produit, sinon le nombre
   de vulnérabilités connues (en rouge si l'une est prioritaire) et, si la vérification des fins de
   support est activée, son état (supporté, fin proche, plus supporté).
2. Pour surveiller un firmware, ouvrez **Vulnérabilités du parc** : son nom (par exemple
   `HPE iLO 5` ou `HPE ProLiant DL380 Gen10 BIOS`) apparaît dans les logiciels à relier, comme un
   firmware de GLPI. Reliez-le une fois à son produit ; la veille planifiée cherche ensuite les
   vulnérabilités de chaque version lue.
3. Pour la fin de support, reliez le même nom à un produit d'endoflife.date dans la configuration de
   la vérification des fins de support, si un produit existe pour ce matériel.
4. Les écarts **Firmware avec une vulnérabilité prioritaire**, **Firmware avec des vulnérabilités
   connues**, **Firmware plus supporté** et **Fin de support proche** s'ajoutent aux autres écarts
   du contrôleur et comptent dans l'indicateur des écarts graves.
5. Lancez une campagne de revue des accès : les comptes lus sur les contrôleurs des mêmes entités
   sont copiés dans l'onglet **Comptes des contrôleurs de serveurs** de la campagne, avec une
   suggestion. Un compte livré par le constructeur encore actif ou un compte désactivé est proposé
   au retrait, un compte administrateur ou verrouillé est à examiner.
6. Pour chaque compte, cliquez sur **Accès validés** ou **À retirer**, avec un commentaire ; garder
   un compte proposé au retrait demande une justification. Supprimez ensuite le compte sur le
   contrôleur lui-même : le plugin ne change rien sur les serveurs, la campagne garde la trace de la
   décision. Pour une campagne lancée avant la lecture des contrôleurs, le bouton **Ajouter les
   comptes des contrôleurs** de l'onglet les copie une fois.

### Étape 60 : Voir la sécurité d'un actif d'un seul coup d'œil (vue Sécurité 360°)

Devant un auditeur qui choisit un serveur au hasard, l'onglet **Sécurité 360°** de la fiche de
l'ordinateur (ou du matériel réseau) rassemble ce que le plugin sait de cet actif.

1. Ouvrez la fiche d'un ordinateur, par exemple `SRV-DEMO-01`, puis l'onglet **Sécurité 360°**.
2. Le bandeau donne le niveau global (bon, à améliorer, faible) et un score sur 100 : moyenne
   pondérée des sources évaluées (conforme 100, à surveiller 50, critique 0). Une seule source
   critique empêche le niveau « bon ».
3. Chaque ligne résume une source avec son badge : vulnérabilités connues, chiffrement des disques,
   conformité de configuration (OpenSCAP), contrôleur de gestion, incidents de sécurité, risques
   liés. Le lien **Voir le détail** ouvre l'onglet ou la page du module pour corriger l'écart.
4. Une source sans donnée pour cet actif (module non utilisé, rien d'importé, pas le droit) n'est
   pas affichée : importez ou lisez d'abord les données des modules concernés.

Rien n'est modifié depuis cet onglet : il sert de point d'entrée, les corrections se font dans les
modules.

### Étape 61 : Faire répondre un fournisseur par fichier

Quand le fournisseur n'a pas accès à GLPI, envoyez-lui le questionnaire d'une évaluation sous forme
de fichier (voir 8).

1. Dans l'onglet **Fichier fournisseur** de l'évaluation, cliquez sur **Télécharger le
   questionnaire à remplir**. Le fichier CSV contient une ligne par question ; sa première ligne
   identifie l'évaluation et ses questions, elle ne doit pas être modifiée.
2. Envoyez-le par le moyen de votre choix. Le fournisseur remplit dans un tableur les colonnes
   **Réponse du fournisseur** (Oui, Partiel, Non, Sans objet), **Commentaire** et, pour chaque document fourni,
   **Nom de la pièce jointe**, puis l'enregistre au format CSV.
3. Au retour, choisissez le fichier dans le même onglet et cliquez sur **Vérifier les réponses**.
   L'aperçu montre, question par question, la réponse actuelle et celle du fichier, ainsi que les
   points à vérifier (question inconnue ou absente, réponse hors liste).
4. Ajoutez les documents envoyés par le fournisseur : chacun est rattaché aux questions qui citent
   son nom. Cliquez sur **Enregistrer ces réponses** ; rien n'est enregistré avant.
5. Relisez l'onglet **Questionnaire**, puis marquez l'évaluation comme terminée. L'onglet
   **Historique** garde la trace de chaque export et de chaque import.

### Étape 62 : Présenter le stock d'écarts à l'auditeur (clause 10)

Pour montrer que les non-conformités sont traitées dans les délais, l'onglet **Stock des écarts**
de la rubrique **Audits** rassemble les non-conformités, les autres constats et les actions
décidées en revue de direction.

1. Ouvrez **Audits > Stock des écarts**. Par défaut, la période couvre les douze derniers mois.
2. Les quatre cartes donnent les écarts ouverts, ceux en retard, le délai moyen de clôture sur la
   période et la part des clôtures dont l'efficacité a été vérifiée.
3. Les tableaux répartissent le stock ouvert par gravité, origine (audit interne, audit de
   certification, incident, revue de direction), entité et responsable, avec les retards en rouge.
4. La tendance mensuelle montre les écarts ouverts, clôturés et le stock en fin de mois : un stock
   qui baisse est un bon signe d'amélioration continue.
5. La liste du bas cite les écarts ouverts, les plus en retard d'abord ; cliquez sur un titre pour
   ouvrir la fiche et relancer son responsable.
6. Filtrez si besoin (période, type, gravité, origine, entité, responsable), puis cliquez sur
   **Export PDF** ou **Export CSV** pour le dossier de l'auditeur.
7. **Archiver comme preuve (10.1, 10.2)** joint le PDF aux exigences 10.1 et 10.2 : il
   apparaît sur leur fiche et dans le dossier de preuves de l'auditeur.

Rien n'est modifié depuis cette page : les statuts et les échéances se changent sur chaque fiche.

### Étape 63 : Relier les politiques aux mesures de la SoA

L'auditeur vérifie que chaque mesure applicable de la déclaration d'applicabilité est traitée par
au moins un texte approuvé (clause 5.2 et mesure A.5.1). Reliez les textes de la bibliothèque des
politiques aux mesures qu'ils traitent :

1. Ouvrez une politique, puis son onglet **Mesures couvertes**.
2. Dans **Section**, indiquez la partie du texte concernée (par exemple « 4.2 Contrôle d'accès »),
   ou laissez vide si le texte entier couvre les mesures.
3. Choisissez plusieurs mesures dans la liste, ou saisissez leurs codes dans **Ou saisir les codes
   des mesures** : une mesure (`A.5.1`), une plage (`A.5.15-A.5.18`) ou tout un thème (`A.8`).
   Cliquez sur **Relier**. Un lien déjà présent n'est pas doublé ; un code inconnu est signalé.
4. Sur la fiche d'une mesure, l'onglet **Textes de référence** montre les textes qui la couvrent et
   leur état ; il permet aussi d'y relier plusieurs politiques d'un coup.
5. Dans **Conformité > Couverture des mesures par les politiques**, la liste des mesures
   applicables non couvertes, couvertes seulement par un texte non approuvé ou par un texte dont la
   date de revue est passée. Exportez-la en **CSV** ou en **PDF** pour l'auditeur.

Les contrôles de cohérence comptent aussi ces mesures (règle de la mesure A.5.1), dès qu'au moins un
texte est relié. Rien n'est modifié automatiquement : écrivez, faites approuver ou révisez le texte
manquant.

### Étape 64 : Tenir la nomenclature logicielle (SBOM) et les déclarations VEX de vos produits (mesures A.5.21, A.8.8 et A.8.28)

Si vous fabriquez ou développez un logiciel (application, produit avec des éléments numériques au
sens du Cyber Resilience Act), vos clients et le CRA attendent sa nomenclature logicielle et vos
déclarations sur ses vulnérabilités. Le produit est une application de GLPI, comme dans le registre
du développement sécurisé (37).

1. Faites produire la nomenclature par votre chaîne de construction, au format CycloneDX ou SPDX 2 en
   JSON (par exemple avec Syft, Trivy, cdxgen ou le greffon CycloneDX de Maven ou de npm).
2. Ouvrez l'application dans **Parc > Applications**, onglet **SBOM et VEX**. Dans **Importer un
   SBOM**, saisissez la version publiée (par exemple `2.4.0`), choisissez le fichier et cliquez sur
   **Importer**. Le fichier est refusé s'il dépasse 10 Mo, s'il est trop imbriqué ou s'il liste plus
   de 10 000 composants : découpez-le alors par produit.
3. La carte de la version liste les **vulnérabilités connues des composants** : celles que cite le
   fichier (CycloneDX, souvent ajoutées par l'outil d'analyse) et celles que la veille des
   vulnérabilités du parc connaît déjà pour le même produit et la même version (nom relié à un
   produit surveillé, ou CPE du composant). Aucune requête n'est envoyée hors de GLPI. Dépliez
   **Composants** pour voir le détail : nom, version, fournisseur, licences, purl ou CPE.
4. Pour chaque vulnérabilité, choisissez un statut VEX : **Affecté**, **En cours d'analyse**,
   **Corrigé** ou **Non affecté**. « Non affecté » demande une justification (composant absent, code
   vulnérable absent ou jamais exécuté, hors de portée d'un attaquant, protections déjà en place) ou
   une explication. Vous pouvez aussi importer le document VEX de votre outil (CycloneDX VEX ou
   OpenVEX) dans **Importer un document VEX**, ou ajouter une déclaration pour le produit entier dans
   **Déclarations VEX**.
5. Une nouvelle déclaration remplace la précédente pour la même vulnérabilité, le même composant et
   la même version ; la plus précise s'applique (composant nommé plutôt que produit entier).
6. Sur la fiche des mesures A.5.21, A.8.8 et A.8.28, l'encadré **Nomenclatures logicielles et VEX**
   donne le nombre de produits avec un SBOM, les applications du registre sans SBOM et, pour la
   dernière nomenclature de chaque produit, les vulnérabilités sans déclaration et celles qui
   affectent encore le produit.

### Étape 65 : Faire répondre un fournisseur par lien sécurisé

Si vos fournisseurs peuvent joindre votre GLPI, ils peuvent répondre au questionnaire en ligne, sans
compte GLPI (sinon, voir 61).

1. Un administrateur du plugin active **Réponse du fournisseur par lien sécurisé** dans la
   configuration du plugin. La fonction est désactivée par défaut.
2. Dans l'onglet **Lien sécurisé** de l'évaluation, choisissez la durée de validité et le nombre
   d'envois autorisés, puis cliquez sur **Créer un lien**. Copiez le lien affiché : il n'est montré
   qu'une fois, GLPI n'en garde qu'une empreinte.
3. Envoyez-le au fournisseur. Sa page ne montre que les questions de cette évaluation ; il choisit
   ses réponses, ajoute des commentaires et ses documents, puis clique sur **Envoyer mes réponses**.
4. Les réponses reçues apparaissent dans **Réponses à relire**. Cliquez sur **Vérifier les
   réponses** : l'aperçu compare chaque réponse à la réponse actuelle. Enregistrez-les, ou
   rejetez-les ; rien ne compte dans l'évaluation avant.
5. Un lien se révoque à tout moment (bouton **Révoquer**). Le journal d'audit sécurité garde la
   création, chaque ouverture, chaque envoi et chaque révocation.

### Étape 66 : Recevoir les signalements de risques et d'incidents des fournisseurs

Un fournisseur ou un partenaire voit souvent avant vous un risque qui vous touche : une
vulnérabilité dans son produit, une panne, une fuite de données chez lui. Il peut vous le signaler
par un lien personnel, sans compte GLPI, si vos fournisseurs peuvent joindre votre GLPI.

1. Un administrateur du plugin active **Signalement de risques et d'incidents par les
   fournisseurs** dans l'onglet **Général** de la configuration du plugin, juste après le lien des
   questionnaires. La fonction est désactivée par défaut : la page publique répond alors « page
   introuvable ».
2. Ouvrez le fournisseur dans **Gestion > Fournisseurs**, onglet **Signalements des
   fournisseurs**. Choisissez la durée de validité (90 jours par défaut, 365 au plus) et le nombre
   d'envois autorisés, puis cliquez sur **Créer un lien**. Copiez le lien affiché : il n'est montré
   qu'une fois, GLPI n'en garde qu'une empreinte.
3. Envoyez-le au fournisseur. Sa page lui demande s'il signale un risque ou un incident, un titre,
   une description, la gravité qu'il lui donne et, s'il le souhaite, une personne à contacter. Elle
   n'accepte aucune pièce jointe et ne montre rien de vous, pas même le nom du fournisseur.
4. Les signalements reçus attendent dans **Gestion > Sécurité des fournisseurs > Signalements des
   fournisseurs** (bouton **Trier les signalements** de l'onglet). Chacun porte un badge
   **Risque** ou **Incident**, la gravité ressentie et l'avertissement : c'est une déclaration à
   vérifier, jamais une preuve.
5. Pour chaque signalement, cliquez sur **Créer le risque** (un risque fournisseur rattaché à ce
   fournisseur, à compléter), **Créer l'incident** (un incident de sécurité de source « Fournisseur
   ou partenaire », lié au fournisseur, à qualifier), **Rattacher** à un risque existant du même
   fournisseur (le risque n'est pas modifié) ou **Rejeter** avec un motif. Rien n'est créé ni
   modifié avant ce clic.
6. Un lien se révoque à tout moment (bouton **Révoquer** de l'onglet). Le journal d'audit sécurité
   garde la création, chaque ouverture, chaque signalement reçu, chaque révocation et chaque
   décision.

### Étape 67 : Renouveler une preuve sur un rythme récurrent

Certaines preuves ne valent pas jusqu'à une date fixe mais doivent être produites encore et encore :
revue hebdomadaire des journaux, rapport mensuel de sauvegarde, revue trimestrielle des accès
(clause 7.5, mesure A.5.36). L'auditeur vérifie que la dernière n'est pas plus ancienne que le
rythme attendu.

1. Ouvrez la mesure (ou la politique, le risque fournisseur, l'audit), onglet **Validités des
   preuves**.
2. Sur la ligne du document, dans **Renouvellement récurrent**, réglez **Intervalle** sur N **jours**,
   **semaines**, **mois**, **ans**, **mois, dernier jour ouvré** ou **trimestres, dernier jour ouvré**.
3. Saisissez **Dernière collecte le**, ou laissez vide : la dernière modification du document est
   retenue (déposer un nouveau fichier dans le document vaut collecte). Enregistrez.
4. La **prochaine échéance** est calculée et affichée avec un badge : **À jour**, **Renouvellement
   proche** (jusqu'à une semaine avant) ou **Non renouvelée à temps**. Les jours ouvrés excluent les
   week-ends et les périodes de fermeture déclarées dans GLPI (intitulés des calendriers).
5. Le responsable du renouvellement est prévenu une fois par échéance par la notification
   **Preuve à renouveler**. La carte du tableau de bord **Preuves récurrentes non renouvelées à
   temps**, les contrôles de cohérence et le dossier de preuves pour l'auditeur signalent les
   retards.

Rien n'est modifié automatiquement : ajoutez la dernière preuve, puis mettez à jour sa date de
collecte.

### Étape 68 : Cadrer la Déclaration d'Applicabilité par questions (6.1.3 c et d)

L'auditeur demande pourquoi chaque mesure de l'Annexe A est retenue ou exclue. L'onglet
**Cadrage de la SoA** de la rubrique **Conformité** vous aide à répondre sans partir d'une page
blanche.

1. Ouvrez **Conformité > Cadrage de la SoA**. La page porte sur la SoA de l'entité active.
2. Répondez aux huit questions (télétravail, développement logiciel, sous-traitance du
   développement, fournisseurs, cloud, locaux, serveurs sur site, données personnelles), puis
   cliquez sur **Enregistrer les réponses**. Une question laissée « Sans réponse » met en attente
   les mesures qu'elle concerne.
3. Le tableau compare, pour chaque mesure, ce que dit la SoA aujourd'hui et la proposition, avec
   la question qui la fonde. L'état **À relire** signale une différence, **Conforme à la SoA** une
   proposition qui ne change rien.
4. Acceptez ou refusez une proposition avec les boutons de sa ligne. Pour un lot, cochez les
   mesures puis **Aperçu des propositions sélectionnées**, ou cliquez sur **Aperçu de toutes les
   propositions à relire** : l'aperçu montre ce qui changera avant que vous confirmiez.
5. Une justification déjà écrite n'est jamais remplacée ; complétez-la si besoin depuis la fiche de
   la mesure (lien sur le code).
6. Le **journal des décisions** garde qui a validé quoi et quand. **Export CSV pour l'auditeur**
   réunit les réponses, la comparaison et le journal.

Rien ne change dans la SoA sans votre décision explicite.

### Étape 69 : Partir d'un modèle de politique

Une organisation qui démarre son SMSI n'a souvent aucune politique écrite. Le plugin propose douze
modèles rédigés par le projet (politique de sécurité de l'information, contrôle d'accès,
sauvegarde, incidents, fournisseurs, télétravail, cryptographie...), sous licence CC0 1.0 :

1. Ouvrez **Conformité > Modèles de politiques**. Choisissez la langue des textes (français ou
   anglais). Chaque carte montre le résumé du modèle, les mesures de l'Annexe A qu'il couvre et,
   en dépliant **Sections**, le plan du texte.
2. Dans **Valeurs insérées dans le texte**, indiquez le nom de l'organisation, le responsable de la
   sécurité de l'information (il devient propriétaire des politiques créées) et la périodicité de
   revue en mois. Une valeur laissée vide devient un repère entre crochets à compléter.
3. Cochez les modèles utiles, puis cliquez sur **Créer les politiques cochées en brouillon**.
   Chaque modèle devient une nouvelle politique en brouillon, reliée section par section aux
   mesures de la SoA (onglet **Mesures couvertes**, voir 63).
4. Adaptez le texte à vos pratiques réelles, puis faites approuver la politique comme les autres.

Rien n'est approuvé automatiquement et aucune politique existante n'est remplacée : importer deux
fois le même modèle crée deux brouillons distincts. La carte d'un modèle déjà importé indique les
politiques créées.

### Étape 70 : Compléter la vue Sécurité 360° avec les autres modules

La vue Sécurité 360° (voir étape 60) s'enrichit à mesure que les modules du plugin
sont utilisés : chaque source n'apparaît qu'une fois ses données importées.

1. **Classification** : classez l'actif (onglet **Classification C/I/D**). Un actif non classé apparaît
   « à surveiller », car sa criticité règle les délais de sauvegarde, de journaux et de correctifs.
2. **Correctifs**, **fin de support** et **garantie** : lus dans l'inventaire de GLPI et le cache
   de fin de support déjà rempli ; une fin de vie constructeur atteinte est critique.
3. **EDR** : avec le connecteur SentinelOne, l'onglet montre si un agent actif protège l'ordinateur
   et si des alertes attendent une vérification.
4. **Supervision**, **sauvegardes** et **journaux** : après une lecture du NMS (Zabbix, OpManager, LibreNMS ou PRTG) ou un import des
   outils de sauvegarde et de collecte, l'actif affiche son état et le lien vers la page du module.

Le score global tient compte de toutes les sources évaluées ; aucune n'est modifiée depuis l'onglet.

### Étape 71 : Suivre la santé des serveurs et le journal de leur contrôleur (mesures A.7.13 et A.8.16)

Une fois les contrôleurs lus (56), chaque lecture
Redfish reprend aussi la santé détaillée du serveur et les derniers événements du journal du
contrôleur. Rien n'est envoyé au serveur : uniquement des requêtes de lecture (GET) vers l'adresse
configurée.

1. Cliquez sur **Lire maintenant** sur la page **Contrôleurs de gestion des serveurs**.
2. Ouvrez l'ordinateur, onglet **Contrôleur de gestion**, cadre **Santé du serveur** : alimentations,
   disques (une panne annoncée compte comme un avertissement), ventilateurs et températures, les
   composants dégradés d'abord, puis les événements récents du journal (IML, SEL ou Lifecycle selon
   le constructeur). Les emplacements vides ne sont pas listés.
3. La vue **Sécurité 360°** de l'ordinateur ajoute la source **Santé du serveur** : critique si un
   composant ou un événement des sept derniers jours l'est, à surveiller pour un avertissement.
4. Pour une lecture chaque jour, activez la tâche automatique `bmcread` (lien **Régler l'action
   automatique** sur la page des contrôleurs). Elle est désactivée après l'installation ; une lecture
   en échec garde la précédente.

### Étape 72 : Repérer les protocoles TLS anciens des contrôleurs de serveurs (mesures A.8.9 et A.8.24)

Chaque lecture Redfish d'un contrôleur (56) cherche
aussi les versions de TLS acceptées par son interface HTTPS. Rien n'est modifié : uniquement des
requêtes de lecture (GET) vers l'adresse configurée.

1. Cliquez sur **Lire maintenant** sur la page **Contrôleurs de gestion des serveurs**.
2. L'écart **Protocoles anciens (SSLv3, TLS 1.0 ou 1.1)** apparaît si le contrôleur en accepte
   encore un. Selon le constructeur, le réglage vient du service de sécurité de l'iLO (HPE), de
   l'attribut `WebServer.1.TLSProtocol` de l'iDRAC (Dell), de la rubrique Oem du XClarity
   Controller (Lenovo) ou d'un autre contrôleur, ou de la politique de sécurité Redfish standard.
3. Le compte de lecture doit pouvoir lire ces réglages. S'il ne le peut pas, ou si le firmware ne les
   publie pas, la valeur reste **inconnue** : renseignez alors la colonne `weak_tls` de l'import CSV.
4. Corrigez sur le contrôleur lui-même (TLS 1.2 et plus seulement), puis relisez-le : l'écart
   disparaît.

### Étape 73 : Reporter les suggestions de la revue des accès sur les décisions

Les suggestions de la revue des accès (voir étape 13) peuvent
être reportées sur les décisions en un clic, puis vérifiées une à une avant d'être enregistrées.

1. Ouvrez l'onglet **Comptes à revoir** de la campagne, ou **Mes revues d'accès** si vous êtes
   relecteur. Au-dessus du tableau, le bouton **Reporter les suggestions** indique combien de
   comptes encore à revoir ont une suggestion « garder » ou « retirer ».
2. Cliquez sur le bouton : « Accès validés » ou « À retirer » est coché sur ces comptes, et chacun
   porte le badge orange **Pré-rempli d'après la suggestion, pas encore enregistré**. Pour un
   retrait, le commentaire reprend les raisons des règles ; adaptez-le, il devient le contenu du
   ticket. Les comptes « à examiner » et les décisions déjà prises ne changent pas.
3. Relisez chaque ligne, changez ce qui doit l'être, puis cliquez sur **Enregistrer les
   décisions**. Rien n'est enregistré avant : quitter la page abandonne le pré-remplissage.

**Signaux de la conformité du personnel.** La case **Examiner les écarts de conformité du
personnel** des règles de suggestion (cochée par défaut) fait passer « à examiner » un compte dont
la fiche de conformité montre, délai dépassé, une formation obligatoire non suivie ou expirée, une
charte informatique envoyée mais non signée, ou une politique de sécurité non lue. Les délais et les
poids sont ceux de la page **Conformité du personnel** ; une composante de poids nul n'y compte pas.
Un tel écart ne propose jamais de retirer le compte : c'est au relecteur de juger.

### Étape 74 : Vérifier la sécurité de la messagerie et des domaines (mesures A.5.14 et A.8.21)

Un domaine mal protégé permet d'envoyer des e-mails qui semblent venir de l'organisation
(usurpation, hameçonnage). L'onglet **Sécurité de la messagerie et des domaines** de la rubrique
**Sécurité technique** montre, domaine par domaine, les protections publiées dans le DNS. Le plugin
lit seulement des enregistrements DNS publics : il n'envoie aucun e-mail et ne se connecte à aucun
serveur de messagerie. Tant qu'aucun domaine n'est saisi, il ne fait aucune requête.

1. Dans **Ajouter un domaine**, saisissez le nom (la partie après le @ des adresses, par exemple
   `example.org`), les **sélecteurs DKIM** donnés par votre service de messagerie (`selector1`,
   `selector2` pour Microsoft 365, `google` pour Google Workspace) et les **dates d'échéance** du
   domaine (espace client du bureau d'enregistrement) et, si vos serveurs de messagerie sont chez
   vous, de leur certificat. Ajoutez aussi les domaines que l'organisation possède sans s'en servir :
   ils doivent annoncer qu'ils n'envoient rien.
2. Cliquez sur **Vérifier maintenant** (ou **Vérifier tous les domaines**). Chaque colonne prend une
   couleur : vert pour une protection en place, orange pour une protection à renforcer, rouge pour
   un écart à corriger, gris pour ce qui n'est pas encore lu ou pas saisi.
3. Le cadre **Que faire ?** liste les écarts, les plus graves d'abord, avec un conseil en clair :
   DMARC absent ou en « none » (les e-mails usurpés sont toujours remis), SPF qui autorise tout le
   monde (`+all`), domaine non signé par DNSSEC, clé DKIM introuvable, domaine ou certificat qui
   expire dans moins de 30 jours. Les corrections se font chez votre hébergeur DNS : le plugin ne
   modifie rien.
4. Les fiches des mesures **A.5.14** et **A.8.21** reprennent la synthèse en preuve ; la source de
   KRI **Domaines de messagerie sans politique DMARC appliquée (%)** permet de suivre la progression.

Si la colonne DNSSEC reste « Inconnu », le serveur DNS du serveur GLPI ne relaie pas les
enregistrements DNSSEC (c'est le cas dans Docker) : saisissez l'adresse IP d'un autre serveur DNS de
l'organisation ou du fournisseur dans le cadre **Serveur DNS utilisé pour DNSSEC** (bouton **Régler la connexion** : onglet
**Connecteurs** de la configuration), **Tester la connexion**, puis vérifiez de
nouveau.

### Étape 75 : Suivre la disponibilité des services exposés et leurs certificats avec Uptime Kuma (mesures A.8.16, A.5.30 et A.8.24)

Uptime Kuma vérifie à intervalles réguliers que vos sites et services répondent, et relève la date
d'expiration de leurs certificats TLS. Le plugin le lit **en lecture seule** : rien n'est modifié dans
Uptime Kuma et aucun certificat n'est renouvelé.

1. Dans Uptime Kuma, menu **Settings > API Keys**, créez une clé (elle ne donne accès qu'à la page
   `/metrics`, en lecture). Vous pouvez aussi, ou à la place, lister des pages de statut publiques.
2. Dans GLPI, ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton
   **Régler la connexion** de **Sécurité technique > Services exposés (Uptime Kuma)**), cadre
   **Connexion à Uptime Kuma** : saisissez l'adresse (par exemple `https://status.example.test`), la clé d'API et,
   si besoin, les pages de statut (fin de leur adresse, par exemple `clients`), puis **Enregistrer** et
   **Tester la connexion** ; de retour sur la page Services exposés, cliquez sur **Lire maintenant**. Un serveur sur une adresse interne doit être autorisé dans la configuration du
   plugin (**Connexions sortantes**).
3. Le tableau **Services surveillés** montre chaque sonde : son état, sa disponibilité sur la période,
   l'actif GLPI reconnu (ordinateur, matériel réseau ou application, par le nom d'hôte surveillé) et la
   plus longue panne, comparée au RTO des processus métier qui dépendent de l'actif. Choisissez un
   processus métier dans la liste de la ligne pour une sonde sans actif.
4. Pour une panne longue, cliquez sur **Proposer comme incident de sécurité** : l'incident est créé,
   rattaché à l'actif ; le badge **Annoncer aux utilisateurs** ouvre ensuite sa communication de crise.
   Rien n'est créé sans votre clic.
5. Le cadre **Certificats TLS** classe les certificats expirés, non valides ou proches de l'échéance
   (seuil réglable dans **Seuils**). Pour être prévenu, créez un indicateur de risque « Certificats
   TLS à renouveler (Uptime Kuma) » avec un seuil d'alerte.
6. Le cadre **Actifs publiés sur Internet sans sonde** liste les actifs de la matrice des flux que
   personne ne surveille.
7. Pour des relevés réguliers (la disponibilité en est plus précise), cochez **Lire automatiquement
   toutes les heures** : la tâche automatique `uptimekuma` est désactivée après l'installation.

### Étape 76 : Lire la virtualisation dans Proxmox VE et vCenter (mesures A.5.9 et A.8.14)

Le plugin lit **en lecture seule** les hôtes, les clusters et les machines virtuelles (VM) de
Proxmox VE et de vCenter, pour les comparer à l'inventaire GLPI, signaler les instantanés anciens et
vérifier la haute disponibilité des VM critiques. Rien n'est jamais lancé ni modifié dans les
hyperviseurs. L'inventaire ESX natif de l'agent GLPI n'est pas remplacé.

1. Dans Proxmox VE, menu **Datacenter > Permissions > API Tokens**, ajoutez un jeton à un utilisateur
   (case **Privilege Separation** cochée), puis dans **Datacenter > Permissions** donnez à ce jeton le
   rôle **PVEAuditor** sur le chemin `/`. Dans vCenter (vSphere 7.0 Update 2 ou plus récent), créez un
   utilisateur avec le rôle **Read-only** sur l'inventaire.
2. Dans GLPI, ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs**, cadre
   **Virtualisation : Proxmox VE et vCenter (lecture seule)**, et cliquez sur **Ajouter un serveur
   Proxmox VE** ou **Ajouter un serveur vCenter**. Donnez un nom à la connexion (par exemple « Proxmox
   site A »), saisissez l'adresse (par exemple `https://pve.example.test:8006`), l'identifiant du jeton
   (`utilisateur@royaume!nom`) et son secret, ou le compte vCenter et son mot de passe, puis **Ajouter
   la connexion** et **Tester la connexion**. Le secret et le mot de passe sont chiffrés et jamais
   réaffichés. Un hyperviseur sur une adresse interne doit être autorisé dans **Connexions sortantes**.
   Ajoutez une connexion par serveur Proxmox VE autonome ou par vCenter non lié : chacune a son bouton
   de test, le bilan de sa dernière lecture et, si besoin, sa propre entité de rangement. **Supprimer
   la connexion** efface aussi les hôtes et VM lus par elle.
3. Ouvrez **Parc > Sécurité du parc**, groupe **Supervision**, onglet **Virtualisation**, et cliquez
   sur **Lire maintenant**. Le module n'apparaît qu'une fois un hyperviseur configuré.
4. Le cadre **Absentes de GLPI** liste les VM qu'aucun ordinateur ne représente (rapprochement par
   l'identifiant SMBIOS, puis par le nom, le nom d'hôte ou l'adresse IP) : installez-y l'agent GLPI ou
   déclarez-les.
5. Le cadre **Instantanés anciens** liste les VM Proxmox VE dont le plus ancien instantané dépasse
   l'âge maximal, réglé dans l'onglet **Parc** de la configuration (7 jours par défaut). L'API REST de
   vCenter ne donne pas les instantanés : ils sont indiqués « Non disponible ».
6. Une VM est critique quand son ordinateur a une classification élevée ou est publié sur Internet.
   Les cadres **VM critiques sans haute disponibilité** et **Groupes de VM sur un seul hôte** (même
   processus métier, ou VM critiques d'un cluster) montrent les écarts de la mesure A.8.14.
7. Sur la fiche d'un ordinateur, l'onglet **Virtualisation** montre la VM qui lui correspond ou, pour
   un hôte, les VM qu'il fait tourner.
8. Pour des lectures régulières, cochez **Lire automatiquement chaque jour** : la tâche automatique
   `virtualization` est désactivée après l'installation. Trois indicateurs de risque sont proposés :
   VM absentes de GLPI, VM avec un instantané ancien, VM critiques sans haute disponibilité.

### Étape 77 : Suivre MonServiceSécurisé, ETSI EN 319 401 ou le Secure Controls Framework

Trois référentiels complémentaires sont proposés, désactivés par défaut, et reliés à l'Annexe A :

- **MonServiceSécurisé (ANSSI)**, pour une administration ou un prestataire qui homologue un service
  numérique avec le service de l'ANSSI : ses 135 mesures, rangées en 29 thèmes ;
- **ETSI EN 319 401**, pour un prestataire de services de confiance (signature, cachet, horodatage,
  certificats) audité au titre d'eIDAS : les paragraphes 5 à 7 de la norme ;
- **Secure Controls Framework (SCF)**, pour une organisation qui se sert du SCF comme cadre commun :
  ses 34 domaines.

1. Dans la configuration du plugin, cadre **Référentiels de conformité**, cochez le référentiel
   voulu puis cliquez sur **Sauvegarder**.
2. Ouvrez la page **Référentiels** : une nouvelle carte liste les thèmes, paragraphes ou domaines,
   avec les mesures de l'Annexe A reliées (cliquables) et les modules du plugin qui produisent déjà
   des preuves. Le champ **Filtrer** retrouve vite un identifiant (`AUTH`, `7.14.3`, `VPM`...).
3. Sur la fiche d'une mesure de l'Annexe A, un badge (« MSS AUTH », « EN 319 401 7.4.5 »,
   « SCF IAC ») indique ce qu'elle couvre ; le taux du référentiel apparaît dans le tableau de bord
   et dans l'évaluation par référentiel.

La correspondance avec l'Annexe A est indicative, établie par le projet : relisez-la avec votre
auditeur. Le pied de chaque carte donne la source et la licence (Apache 2.0 pour MonServiceSécurisé,
norme protégée dont seuls les numéros sont repris pour l'ETSI, CC BY-ND 4.0 pour le SCF, dont les
noms de domaines restent en anglais).

### Étape 78 : Suivre la sécurité du code des applications avec GitHub et GitLab (mesures A.8.28 et A.8.29)

GitHub et GitLab analysent le code de vos applications : bibliothèques tierces vulnérables, mots de
passe ou clés écrits dans le code, faiblesses du code lui-même. Le plugin lit ces alertes **en
lecture seule** : rien n'est modifié dans GitHub ni GitLab, aucune alerte n'est fermée, et la valeur
d'un secret exposé n'est jamais demandée.

1. Pour chaque application développée en interne, ouvrez son onglet **Développement sécurisé** et
   renseignez le **dépôt de code** (par exemple `https://github.com/exemple/portail` ou
   `git@gitlab.example.test:equipe/portail.git`).
2. Préparez un jeton en lecture seule :
   - GitHub : un jeton d'accès personnel à granularité fine, limité aux dépôts concernés, avec les
     permissions en lecture « Dependabot alerts », « Secret scanning alerts » et « Code scanning
     alerts » ;
   - GitLab : un jeton d'accès de projet ou de groupe avec la portée `read_api` (le rapport de
     vulnérabilités nécessite GitLab Ultimate).
3. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la
   connexion** de **Sécurité du code**), cadre **Connexion à GitHub, GitLab et Forgejo / Gitea** : collez le jeton
   (et, si besoin, l'adresse de votre serveur GitHub Enterprise ou GitLab), puis **Enregistrer** ;
   **Tester la connexion** vérifie le jeton sans lire aucune alerte. Cliquez ensuite sur **Lire
   maintenant** sur la page **Sécurité du code**.
4. Le cadre **Applications et leurs dépôts** montre, pour chaque application, le nombre d'alertes par
   famille (secrets exposés, dépendances vulnérables, analyse du code) et le badge **Non activée**
   quand une analyse ne tourne pas sur le dépôt : c'est déjà un écart à la mesure A.8.29.
5. Le cadre **Alertes ouvertes** classe les alertes : d'abord les secrets exposés **non révoqués**
   (à révoquer chez le fournisseur, puis à retirer du code et de son historique), puis les alertes
   **hors délai**, par gravité et ancienneté. Les délais sont ceux de la politique de correction des
   vulnérabilités (configuration du plugin) ; un secret exposé prend le délai le plus court.
6. L'onglet **Sécurité du code** de chaque application résume ses alertes ; la fiche des mesures
   A.8.28 et A.8.29 affiche le bilan comme preuve. Pour être prévenu, créez un indicateur de risque
   « Secrets exposés non révoqués dans le code » ou « Alertes de sécurité du code hors délai ».
7. Pour une lecture chaque jour, cochez **Lire automatiquement chaque jour** dans le même cadre de
   la configuration : la tâche automatique
   `codesecurity` est désactivée après l'installation.

### Étape 79 : Suivre les tickets de sécurité des dépôts Forgejo ou Gitea (mesures A.8.28 et A.8.29)

Forgejo et Gitea, forges libres souvent auto-hébergées, n'ont pas d'alertes de dépendances
vulnérables, de secrets exposés ni d'analyse du code dans leur API. Le plugin lit donc ce qui y
existe vraiment : les **tickets ouverts portant une étiquette de sécurité**, **en lecture seule**
(rien n'est modifié, aucun ticket n'est fermé).

1. Renseignez le **dépôt de code** de l'application dans son onglet **Développement sécurisé**, par
   exemple `https://forgejo.example.test/equipe/portail`.
2. Dans Forgejo ou Gitea, créez un jeton d'accès (**Paramètres**, **Applications**) avec les portées
   en lecture `read:repository` et `read:issue`.
3. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs**, cadre **Connexion à GitHub,
   GitLab et Forgejo / Gitea**, partie **Forgejo / Gitea** : collez le jeton, saisissez l'adresse du
   serveur (obligatoire, il n'y a pas de serveur par défaut) et, si besoin, les **étiquettes de
   sécurité** de vos tickets. Par défaut : `Kind/Security` (jeu d'étiquettes « Advanced » livré avec
   Forgejo et Gitea) et `security`. **Enregistrer**, puis **Tester la connexion**.
4. Sur la page **Sécurité du code**, cliquez sur **Lire maintenant**. Chaque ticket de sécurité
   ouvert devient une ligne de la famille **Ticket de sécurité** ; une étiquette comme
   `Priority/High` ou `critical` donne sa gravité (sinon : moyenne), et son délai de correction suit
   la politique des vulnérabilités. Les trois autres familles restent **Non activée** : c'est vrai,
   ces analyses n'existent pas dans Forgejo ni Gitea, et c'est un écart à couvrir par un autre outil
   pour la mesure A.8.29.

### Étape 80 : Importer les analyses d'infrastructure as code d'une application (mesures A.8.9, A.8.27 et A.8.32)

Vos fichiers d'infrastructure (Terraform, CloudFormation, Kubernetes, Dockerfile...) peuvent être
analysés par des outils libres : **Checkov**, **KICS** ou **Trivy**. GLPI ne lance aucune analyse :
vous importez le rapport produit par l'outil, et le plugin suit ses constats d'un rapport à l'autre.
Il faut le droit de modifier la rubrique Sécurité du parc et la lecture des applications.

1. Produisez le rapport dans le dossier du dépôt de l'application :
   - Checkov : `checkov -d . -o sarif` (fichier `results.sarif`) ;
   - KICS : `kics scan -p . -o .` (fichier `results.json`), ou `--report-formats sarif` ;
   - Trivy : `trivy config --format json -o trivy.json .`, ou `--format sarif` ;
   - tout autre outil qui produit du SARIF 2.1.0.
2. Ouvrez Sécurité technique > **Sécurité du code**, cadre **Analyses d'infrastructure as
   code**, ou l'onglet **Sécurité du code** de l'application.
3. Choisissez l'**application** (sur la page seulement), le **fichier du rapport** (.json ou
   .sarif), puis cliquez sur **Importer le rapport**. Le message indique les constats apparus,
   toujours présents et corrigés.
4. Les constats ouverts rejoignent la liste des **alertes ouvertes** avec le badge **Infrastructure
   as code**, l'outil, leur gravité (badge coloré) et leur échéance, calculée par la politique de
   correction des vulnérabilités. Un badge indique s'ils sont **nouveaux dans le dernier rapport**
   ou **toujours présents**.
5. Après correction, importez le **rapport complet** suivant du même outil : un constat absent est
   marqué **corrigé** (liste **Constats corrigés récemment**) ; s'il revient, il est rouvert. Le même
   fichier importé deux fois et un rapport plus ancien que le dernier sont refusés, sans rien changer.
6. Sur la fiche des mesures **A.8.9**, **A.8.27** et **A.8.32**, un cadre de preuve donne le nombre
   d'applications analysées, de constats ouverts et hors délai, et de constats corrigés ces 90 derniers
   jours. Le bouton corbeille de l'historique efface les résultats d'un outil pour une application.

### Étape 81 : Ajuster le niveau des vulnérabilités à l'environnement et à l'exposition

Une faille sur un serveur web publié sur Internet est plus urgente que la même faille sur une
machine de test isolée. Le plugin peut en tenir compte dans les délais de correction
(33).

1. Sur la fiche d'un actif, onglet **Classification C/I/D**, choisissez son **Environnement**
   (Production, Test ou recette, Développement) et, si besoin, son **Exposition à Internet**. Par
   défaut, l'exposition est **déduite de la matrice des flux** : un actif visé par un flux actif de
   publication vers Internet compte comme joignable depuis Internet. Un environnement non renseigné
   compte comme la production.
2. Dans la configuration du plugin, cadre **Délais de correction des vulnérabilités**, activez
   **Ajuster le niveau au contexte des machines** puis cliquez sur **Sauvegarder**.
3. Ouvrez **Vulnérabilités du parc** : sous l'échéance, un badge orange **Relevé : exposé à
   Internet** ou bleu **Abaissé : machines de test ou de développement seulement** explique le
   délai retenu. Il suffit d'une machine de production pour que le niveau ne baisse pas.
4. Un résultat non applicable ou un risque accepté s'écarte avec le lien **Écarter avec une
   justification** : il ouvre une dérogation pré-remplie avec la CVE. Une fois validée, elle
   remplace l'échéance jusqu'à sa date de fin, ce qui laisse une trace datée pour l'auditeur.

Les vulnérabilités exploitées activement (KEV) ne bougent jamais et une échéance déjà calculée
n'est jamais repoussée. Aucun ticket, statut ni priorité n'est modifié.

### Étape 82 : Préparer l'audit du cycle suivant à partir d'un audit passé

Chaque année, l'audit interne (ou l'audit de surveillance de l'organisme) reprend en grande partie
la préparation du précédent. Plutôt que de tout ressaisir :

1. Ouvrez l'audit de l'an dernier, onglet **Cycle suivant**.
2. Vérifiez le **titre** et la **date prévue** proposés (un an plus tard, l'année du titre est mise
   à jour). Pour un audit de l'organisme de certification, l'étape suivante du cycle est proposée
   (surveillance 1, surveillance 2, renouvellement) ; changez au besoin l'organisme et son auditeur.
3. Cochez ce qu'il faut reprendre : **Périmètre** (mesures, processus, catégories de risque),
   **Personnes** (auditeur, responsable, équipe, personnes sollicitées et audités), **Demandes de
   preuves** et **Grille d'audit**. Le nombre d'éléments repris est affiché en badge.
4. Cliquez sur **Créer l'audit du cycle suivant** : la fiche du nouvel audit s'ouvre.

Le nouvel audit repart de zéro : statut « Planifié », aucun résultat de grille, constat, pièce ni
conclusion. Les échéances des demandes de preuves sont décalées d'autant que la date de l'audit, et
personne n'est prévenu tant que vous n'envoyez pas les demandes. Une personne partie (compte
désactivé ou sans profil dans l'entité) n'est pas reprise : un message indique combien de personnes
remplacer. L'onglet **Cycle suivant** de chaque audit rappelle l'audit dont il est issu, ce qui
montre à l'auditeur la continuité du programme d'audit (article 9.2).

### Étape 83 : Faire signaler les risques par les collaborateurs, puis les trier

Les collaborateurs voient souvent les risques avant le service informatique : une porte qui ne
ferme plus, un mot de passe affiché sur un écran, un fournisseur en difficulté. Le plugin leur
permet de les signaler sans leur ouvrir le registre des risques (article 6.1.2, mesure A.6.8) :

1. Dans l'interface simplifiée, le collaborateur clique sur l'entrée **GRC Manager** du menu (ou,
   dans l'interface standard, sur l'onglet **Mes signalements de risques** de ses préférences).
2. Il indique **ce qu'il a remarqué** (un titre court), **décrit la situation** et choisit la
   **gravité qui lui semble** la plus juste (« Je ne sais pas » est accepté), puis clique sur
   **Envoyer mon signalement**.
3. Il retrouve sous le formulaire ses seuls signalements, avec leur état : « Reçu, en attente
   d'examen », « Pris en compte » ou « Non retenu », et la réponse du responsable des risques.

Le responsable des risques ouvre **Risques > Risques signalés**. Les signalements à trier viennent
en premier, les plus graves d'abord. Pour chacun :

- **Accepter** crée un risque « identifié » avec le titre et la description du signalement, dans
  l'entité de son auteur, puis ouvre sa fiche pour compléter le propriétaire, la vraisemblance et
  l'impact ;
- **Rattacher** relie le signalement à un risque déjà connu, sans modifier ce risque ;
- **Rejeter** exige un motif, que l'auteur lira.

La décision est définitive. L'auteur reçoit une notification, et l'onglet **Risques signalés** de
chaque risque montre à l'auditeur les signalements qui l'ont fait naître ou qui lui ont été
rattachés. La file ne demande que la lecture du registre des risques ; trier demande le droit de
créer et de modifier les risques.

### Étape 84 : Recevoir un récapitulatif de ce qui vous attend

Plutôt que des notifications séparées pour chaque revue, action ou preuve, chacun peut recevoir un
seul e-mail qui reprend la page **Mon espace GRC** (article 7.4, communication) :

1. Ouvrez **Mon espace GRC** depuis le menu.
2. Sous la liste, dans l'encadré **Récapitulatif par e-mail**, choisissez **Tous les jours**,
   **Toutes les semaines** (choix par défaut) ou **Pas de récapitulatif** (vous ne recevez alors
   que les notifications habituelles, au fil de l'eau), puis cliquez sur **Sauvegarder**.
3. Le bouton **M'envoyer mon récapitulatif maintenant** permet de vérifier que l'e-mail arrive.

Le récapitulatif liste les éléments du plus urgent au moins urgent, avec leur échéance, leur
retard éventuel et un lien vers chacun. Il ne montre que ce que la personne a le droit de voir, il
est écrit dans sa langue, et il n'est pas envoyé quand rien ne l'attend.

Pour l'administrateur : les envois sont désactivés à l'installation. Activez la tâche
automatique **personaldigest** (Configuration > Actions automatiques) et les notifications par
e-mail de GLPI ; la notification **GRC Manager - Votre récapitulatif GRC** peut être modifiée
comme les autres. Tant que ce n'est pas fait, l'encadré prévient chaque personne que les
récapitulatifs ne partent pas encore.

### Étape 85 : Faire décider un suppléant pendant une absence

Quand l'approbateur de la SoA ou le responsable d'une revue des accès est en congé, ses décisions
peuvent être prises par son suppléant, sans changer le responsable ni donner de droits
(article 5.3, rôles et responsabilités) :

1. L'administrateur ouvre **Configuration** de GRC Manager et, dans l'encadré **Délégation
   pendant une absence**, coche les décisions délégables (revue des accès, approbation de la SoA,
   approbation des politiques), puis clique sur **Sauvegarder**. Aucune ne l'est par défaut.
2. Avant de partir, la personne absente ouvre ses **Préférences** dans GLPI, onglet
   **Suppléants autorisés**, choisit son suppléant et indique la **Date de début de substitution**
   et la **Date de fin de substitution**. Sans date de fin, rien n'est délégué.
3. Pendant l'absence, le suppléant trouve dans **Mon espace GRC** l'encadré **Vous remplacez** et
   les décisions qui attendent l'absent, marquées **Pour le compte de ...**. Il décide depuis
   **Mes revues d'accès** ou les pages d'approbation, comme pour ses propres décisions.

Exemple fictif : Marie Exemple, responsable des achats, est absente du 1er au 15 août ; Paul Test,
son suppléant, revoit à sa place les comptes du logiciel de comptabilité. L'historique et le
rapport de la revue indiquent « Paul Test pour le compte de Marie Exemple ».

Le suppléant ne voit rien d'autre, ne décide jamais de son propre compte et ne répond pas pour
l'absent à une version qu'il approuve lui-même. À la fin de l'absence, les décisions disparaissent
de son espace. La page **Décisions déléguées** (lien depuis l'encadré de la configuration) liste
chaque décision prise par un suppléant, avec la période d'absence déclarée : une preuve à montrer
en audit.

### Étape 86 : Dire quelles applications et quels services en ligne sont autorisés (mesure A.5.23)

Le registre des risques fournisseurs évalue un éditeur dans son ensemble ; la mesure A.5.23 demande
en plus de savoir quels services en ligne sont utilisés, pour quoi faire et avec quelles données.
Le plugin enregistre cette décision sur les applications de GLPI, celles déjà utilisées par le
développement sécurisé : aucune application n'est saisie deux fois.

1. Ouvrez une application de GLPI (**Parc > Applications**, ou créez-la), par exemple « Outil de
   partage de fichiers en ligne », puis son onglet **Usage autorisé**.
2. Choisissez le **statut** : *En évaluation* tant que l'équipe sécurité l'étudie, *Approuvée*,
   *Approuvée avec restrictions* ou *Refusée*. Renseignez le fournisseur et le logiciel de GLPI
   correspondants, le responsable, les services utilisateurs et l'hébergement (en ligne ou sur site).
3. Décrivez les **cas d'usage autorisés** (« partage de fichiers avec les clients et partenaires »),
   les **restrictions** (« aucune donnée personnelle de client, liens limités à 30 jours ») et les
   **données les plus sensibles autorisées** (« Faible : données publiques ou internes seulement »).
   Un badge rouge prévient si la classification C/I/D de l'application dépasse ce niveau. Ajoutez
   les dérogations accordées, issues du registre des dérogations.
4. Gardez la **revue tous les 12 mois** (0 pour aucune revue). Quand elle est échue, la tâche
   automatique « approvedappreview » ouvre un ticket de réévaluation pour le responsable ; après la
   revue, cochez **Revue faite aujourd'hui** et enregistrez.

La page **Risques > Applications approuvées** donne le registre complet avec ses badges, les revues
en retard et les fiches à compléter, puis le **rapprochement avec l'inventaire logiciel** : logiciels
installés qui correspondent à une application refusée ou encore en évaluation, et logiciels absents
du registre (filtrez par catégorie de logiciels pour réduire la liste). Rien n'est désinstallé ni
modifié : ouvrez un ticket s'il faut agir.

Chaque utilisateur, même sans droit sur le plugin, retrouve la liste dans **Mes préférences**, onglet
**Applications autorisées** : ce qu'il peut utiliser, pour quoi faire, avec quelles données, et les
applications à ne pas utiliser. La fiche de la mesure A.5.23 reprend ces chiffres comme preuve.

### Étape 87 : Suivre la trajectoire prévue d'un risque traité

Un auditeur demande souvent si le plan de traitement des risques avance comme prévu (articles 6.1.3
et 8.3). L'onglet **Trajectoire projetée** de chaque risque y répond d'un coup d'œil :

1. Sur la fiche du risque, choisissez le traitement **Mitiger** ou **Transférer**, renseignez la
   **probabilité résiduelle** et l'**impact résiduel** (le niveau visé une fois le traitement
   terminé), puis ajoutez les actions du plan de traitement, chacune avec une **échéance**.
2. Ouvrez l'onglet **Trajectoire projetée**. La courbe en pointillés bleus part du niveau actuel et
   baisse à chaque échéance jusqu'au niveau visé (chaque action compte pour une part égale) ; la
   courbe rouge baisse quand une action est réellement terminée. La ligne verte rappelle le niveau
   visé, la ligne grise la date du jour.
3. Le badge **Avancement du plan** résume la situation : **Dans les temps**, **En retard** (une
   action a dépassé son échéance), **En avance** ou **Plan terminé** (réévaluez alors le risque pour
   confirmer le niveau atteint). Le tableau **Jalons du plan** liste chaque échéance avec le niveau
   attendu ensuite.

Une action sans échéance est signalée : la courbe prévue n'atteint pas le niveau visé tant qu'elle
n'en a pas. Pour une vue d'ensemble, la **Cartographie des risques** affiche en bas la carte
**Trajectoire projetée du registre** : la somme des scores des risques en traitement, prévue et
réelle, puis la liste des risques avec l'état de leur plan, les retards en premier. Tout est en
lecture seule : rien n'est modifié automatiquement.

### Étape 88 : Choisir ses référentiels par famille (NIS2 et ses déclinaisons, bloc ANSSI)

Dans la configuration du plugin, onglet **Référentiels**, les référentiels sont rangés en six
familles repliables : normes ISO, réglementations européennes, guides nationaux, sectoriels,
catalogues de mesures et personnalisés. Chaque famille affiche le nombre de référentiels actifs
(« 2 sur 5 actifs »).

1. Ouvrez **Réglementations européennes** et cochez **NIS2**. Dessous apparaît la
   **Déclinaison nationale** : cochez **France (ReCyF)**, **Italie (ACN)** ou
   **Portugal (DL 125/2025)** selon les pays où vos entités sont soumises à NIS2, puis cliquez sur
   **Sauvegarder**. Une déclinaison n'est active qu'avec NIS2 : décocher NIS2 la met en pause, sans
   rien effacer.
2. Ouvrez **Guides nationaux** : le bloc **ANSSI** regroupe le guide d'hygiène informatique,
   MonServiceSécurisé et ReCyF. ReCyF est le même réglage qu'à l'étape 1 : coché ici, il l'est aussi
   sous NIS2.
3. Classez ensuite vos entités (cadres **ReCyF**, **NIS2 Italia** et **NIS2 Portugal** plus bas
   dans l'onglet) pour créer leurs registres.

Chaque référentiel garde ses propres données et son propre score. L'évaluation par référentiel et
la fiche d'une mesure de l'Annexe A reprennent les mêmes familles, la déclinaison Italie étant
présentée sous NIS2.

### Étape 89 : Suivre la liste de démarrage de la configuration

Juste après l'installation, ouvrez **Configuration > Plugins > GRC Manager** : l'onglet **Général**
commence par la **liste de démarrage**. Elle résume les réglages à faire avant d'utiliser le plugin,
avec un pourcentage d'avancement :

1. **Choisir les normes à gérer** : sur une installation neuve, la liste commence par les cases des
   normes (ISO/IEC 27001, ISO 9001, ISO 14001, ISO 45001, TAPA, RGPD). Cochez celles que vous gérez,
   puis cliquez sur **Confirmer les normes**. Gardez-en au moins une : sans aucune case cochée, rien
   n'est modifié et un message le signale. Le choix est celui de l'encadré **Normes actives**, plus
   bas dans le même onglet ; une fois l'étape faite, ses normes s'affichent en badges et le bouton
   **Ouvrir le réglage** mène à cet encadré pour les modifier. Après une mise à jour, l'étape est
   déjà faite : vos normes restent celles que vous utilisiez.
2. **Choisir les référentiels** : cochez ceux que suit votre organisation et enregistrez.
3. **Valider la matrice des risques** : relisez la grille probabilité x impact, sa taille et ses
   libellés, puis enregistrez-la, même sans changement.
4. **Donner les droits à un profil** : seul Super-Admin utilise le plugin après l'installation ;
   ouvrez un profil, puis son onglet GRC Manager.
5. **Choisir le groupe RSSI** : ses membres voient tous les audits et leurs documents.
6. **Tester au moins un connecteur** (SentinelOne, un NMS comme Zabbix, OpManager, LibreNMS ou PRTG, Uptime Kuma, GitHub ou GitLab,
   endoflife.date) : l'étape est faite après une première lecture réussie.
7. **Cadrer la SoA** : répondez à toutes les questions de l'écran **Cadrage de la SoA**, dans le
   menu GRC.

Les étapes suivent les normes choisies. Sans ISO/IEC 27001 (ISO 9001 seule, par exemple), la liste
ne demande ni le groupe RSSI, ni le test d'un connecteur, ni le cadrage de la SoA ; l'étape
**Choisir le groupe de chaque rôle** les remplace : donnez un groupe à chaque rôle proposé par vos
normes (responsable du système de management, DPO avec le RGPD).

À part le choix des normes, chaque étape est lue dans l'existant : la liste ne modifie rien. Le bouton **Ouvrir le réglage**
mène à l'onglet concerné. Une fois tout fait, la liste se replie sur une ligne. La page de
configuration ne contient que des réglages : les registres et tableaux de bord sont dans le menu.

### Étape 90 : Revoir un risque, vérifier l'efficacité du traitement et signer son acceptation

Un auditeur demande la preuve que le traitement des risques est efficace et que le risque résiduel
est accepté par quelqu'un d'habilité (articles 6.1.3, 8.3 et 9.1). Sur la fiche d'un risque :

1. Choisissez le **Niveau de risque cible**, celui que le traitement doit atteindre. Une fois toutes
   les actions du plan de traitement terminées, la rubrique **Efficacité du traitement** indique
   **Cible atteinte**, ou une alerte **Plan terminé, cible non atteinte** si le risque résiduel reste
   au-dessus (ajoutez des actions ou enregistrez une décision). La carte du tableau de bord
   **Plans de traitement terminés sans atteindre la cible** compte ces risques.
2. Ouvrez l'onglet **Revues de risque** : écrivez le **Constat de la revue**, choisissez la **Date de la
   prochaine revue** puis cliquez sur **Enregistrer la revue**. La cotation du jour est gardée avec
   la revue ; la courbe montre l'évolution des niveaux initial et résiduel d'une revue à l'autre,
   avec la cible. Une revue enregistrée n'est plus modifiable.
3. Pour un risque **Accepté**, la rubrique **Acceptation du risque** permet de choisir la date
   **Acceptation valable jusqu'au** et de cocher **Signer l'acceptation**, puis d'enregistrer. Le
   propriétaire du risque ne peut jamais signer : demandez au gestionnaire des risques, au comité des
   risques ou à la direction. À l'approche de l'expiration, cochez **Renouveler l'acceptation** ; la
   carte **Acceptations de risque à renouveler** les liste.

Pour donner ces rôles, **Configuration > Plugins > GRC Manager**, onglet **Risques**, bloc **Profils
de gestion des risques prêts à attribuer** : chaque profil se crée d'un clic, avec le strict
nécessaire (l'audit interne est en lecture seule, aucun profil n'accède au parc), puis s'attribue
depuis la fiche de l'utilisateur.

### Étape 91 : Faire proposer le risque résiduel d'après les mesures et le plan de traitement (exigences 6.1.3 et 8.3)

Le risque résiduel est souvent noté une fois, puis oublié alors que les mesures progressent ou
échouent à leurs tests. Le plugin propose une cotation résiduelle d'après l'état réel des mesures
liées au risque et de son plan de traitement. Ce n'est qu'une proposition : rien ne change sans
l'accord du propriétaire du risque.

1. Ouvrez un risque dont la probabilité et l'impact initiaux sont évalués, et liez-lui des mesures
   (fiche de la mesure, rubrique des risques liés) ou ajoutez des actions à son plan de traitement.
2. Sur la fiche du risque, sous la cotation, la ligne **Risque résiduel proposé** affiche le niveau
   proposé (badge de couleur), la probabilité et l'impact correspondants, et indique s'il
   **diffère** de la cotation résiduelle actuelle ou s'il y est **conforme**.
3. Cliquez sur **Voir l'explication**, ou ouvrez l'onglet **Risque résiduel proposé** : la
   **couverture du risque** (en %), la liste des mesures liées avec leur état de mise en œuvre,
   leur dernier test d'efficacité, leur maturité et leur **effet**, ainsi que l'avancement du plan
   de traitement. **Comment la proposition est-elle calculée ?** détaille la formule.
4. Si vous êtes le propriétaire du risque (ou, pour un risque sans propriétaire, une personne qui
   peut le modifier), cliquez sur **Accepter la cotation résiduelle proposée**. La probabilité et
   l'impact résiduels sont remplacés et l'historique du risque garde la trace du changement. Si la
   validation des modifications de cotation est active, la proposition part en validation comme
   toute autre modification.
5. Quand une mesure liée échoue à son test d'efficacité alors que le risque était jugé acceptable
   (accepté, ou dans l'appétence), une **alerte rouge** s'affiche sur la fiche du risque, un message
   prévient la personne qui enregistre le test, et la carte **Risques acceptables avec une mesure en
   échec** du tableau de bord les compte. Revoyez alors la cotation et la décision de traitement.
6. Réglages, dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Risque résiduel
   proposé** : affichage de la proposition et **baisse maximale de la probabilité** (2 crans par
   défaut), atteinte quand toutes les mesures sont pleinement efficaces et toutes les actions
   terminées.

### Étape 92 : Importer un référentiel personnalisé depuis un tableur

Un référentiel que le plugin ne propose pas (exigences de sécurité d'un groupe, référentiel
sectoriel ou contractuel, plan d'assurance sécurité d'un client) se définit dans la configuration :
c'est un réglage.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**. Sous la famille
   **Référentiels personnalisés**, le cadre **Créer ou importer un référentiel personnalisé** liste
   les référentiels déjà importés.
2. Cliquez sur **Télécharger le modèle**, remplissez une ligne par exigence (code, thème, titre,
   description, mesures de l'Annexe A qui y répondent), puis enregistrez le fichier en CSV.
3. Donnez un nom au référentiel, choisissez le fichier et cliquez sur **Analyser le fichier**. Rien
   n'est encore enregistré : l'analyse montre les lignes rejetées et ce qui va changer.
4. Cliquez sur **Confirmer l'import**. La fiche du référentiel s'ouvre, avec ses exigences.
5. Pour une nouvelle version du même référentiel, cliquez sur **Nouvelle version** dans la liste :
   les exigences absentes du nouveau fichier sont marquées comme retirées, sans rien effacer.

L'évaluation se fait ensuite dans **GRC & Conformité > Réglementations > Évaluation par
référentiel**, une fois le référentiel activé dans sa famille. L'ancienne page « Référentiels
personnalisés » du menu mène désormais à ce cadre de la configuration.

### Étape 93 : Retrouver les incidents de sécurité et la crise dans Assistance

Tout ce qui sert à traiter un incident ou une crise se trouve dans le menu **Assistance**, à côté
des tickets, des problèmes et des changements :

1. **Assistance > Incidents de sécurité**, juste après **Changements**. Les onglets en tête de la
   liste ouvrent les outils de l'incident : **Playbooks de remédiation**, **Import des alertes EDR**
   (fichier CSV d'une console EDR ou XDR, et revue des alertes SentinelOne) et **Journal d'audit de
   sécurité**. Les notifications aux autorités se font depuis la fiche de l'incident.
2. **Assistance > Crise et continuité** s'ouvre sur une page d'accueil à cartes groupées :
   **Se préparer** (processus métier et BIA, scénarios de crise), **S'entraîner** (exercices de
   crise, programme des tests de reprise, avec les tests en retard ou en échec) et **Communiquer**
   (modèles de messages de crise). Chaque carte n'apparaît qu'avec le droit de son écran.
3. Connecteur SentinelOne : l'adresse de la console, le jeton et **Tester la connexion** restent dans
   **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**. Le bouton **Lire
   maintenant**, le résultat de la dernière lecture et les agents sans ordinateur GLPI sont sur la
   page **Import des alertes EDR**, au-dessus des alertes à examiner.

Le menu est gardé dans la session : la nouvelle organisation apparaît à la connexion suivante.

### Étape 94 : Trouver la sécurité du parc dans le menu Parc

Les écrans de sécurité technique sont rangés dans **Parc > Sécurité du parc**, à côté des
ordinateurs et des matériels réseau.

1. Ouvrez **Parc > Sécurité du parc**. La page d'accueil range les écrans en cartes, par thème :
   - **Vulnérabilités** : vulnérabilités du parc, machines les plus exposées, produits suivis ;
   - **Fin de vie et correctifs** : logiciels à surveiller (fin de support lue sur endoflife.date),
     fin de vie des matériels, retard des correctifs, licences ;
   - **Durcissement** : contrôles techniques automatiques, conformité de configuration, chiffrement
     des disques (l'audit de l'Active Directory est dans **GRC & Conformité > Accès et comptes**) ;
   - **Supervision** : journalisation, supervision NMS (Zabbix, OpManager, LibreNMS, PRTG), Uptime Kuma, contrôleurs de serveurs ;
   - **Sauvegardes et réseau** : sauvegardes, messagerie et domaines, matrice des flux ;
   - **Sites et développement** : sécurité physique, développement sécurisé, sécurité du code.
2. La barre d'onglets en haut de chaque page montre un onglet par thème ; la seconde barre montre les
   pages du thème ouvert. Le fil d'Ariane indique où vous êtes : « Parc > Sécurité du parc > … ».
3. Pour la **fin de vie annoncée par le constructeur** d'un modèle, ouvrez la fiche du modèle
   (par exemple Configuration > Intitulés > Modèles d'ordinateurs), onglet **Fin de vie
   constructeur**, et saisissez la date. Pour dater tous les modèles en service d'un coup : **Parc >
   Sécurité du parc > Fin de vie des matériels**. Le seuil d'alerte (« fin de vie proche ») est celui
   de la fin de support, dans la configuration du plugin, onglet Connecteurs.
4. Les boutons d'action ont quitté la configuration : **Mettre à jour maintenant** (endoflife.date)
   et les correspondances entre un nom de GLPI et un produit sont sur **Logiciels à surveiller** ;
   **Envoyer le rapport maintenant** est sur **Vulnérabilités du parc**.

Le nouveau menu apparaît à la connexion suivante.

### Étape 95 : Rédiger, faire approuver et tester les plans de continuité et de reprise

Les plans de continuité et de reprise répondent aux mesures A.5.29 et A.5.30 de l'ISO 27001 :
**Assistance > Crise et continuité > Plans de continuité et de reprise**.

1. Créez un plan avec l'un des quatre boutons : **PCA** et **PRA** pour une activité métier,
   **PCI** et **PRI** pour un système informatique. Le plan démarre avec une trame à remplacer
   (réglable dans **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**).
2. Choisissez le responsable, l'approbateur (en général un membre de la direction), la cellule de
   crise et l'astreinte (groupes GLPI), puis les **processus couverts** : leurs DMIA/PDMA (RTO/RPO)
   viennent de leur BIA, avec le dernier test de reprise de chacun.
3. Complétez le contenu : déclenchement, rôles et contacts, étapes, repli, dépendances,
   communication.
4. Onglet **Versions et approbation** : **Figer et envoyer pour approbation**. L'approbateur
   approuve ou refuse depuis le même onglet ; une fois approuvé, le plan n'est plus modifiable et
   sa prochaine revue est datée. Pour le changer, préparez une nouvelle version.
5. Onglet **Tests du plan** : enregistrez chaque exercice (date, type, résultat, écarts). Un écart
   devient une non-conformité avec **Créer une non-conformité**.
6. **Imprimer le plan (PDF)** pour en garder une copie hors de GLPI.

La page d'accueil de la rubrique et la fiche des mesures A.5.29 et A.5.30 montrent les plans non
approuvés, les revues dépassées, les plans non testés dans l'année et les processus critiques sans
plan.

### Étape 96 : Retrouver la sécurité des fournisseurs dans Gestion

L'évaluation des fournisseurs et des prestataires se trouve dans le menu **Gestion**, là où sont
déjà les fournisseurs et les contrats :

1. **Gestion > Sécurité des fournisseurs**, juste après **Fournisseurs**, s'ouvre sur une page
   d'accueil : les risques fournisseurs à réévaluer qui vous attendent, puis les écrans en cartes.
   Les onglets mènent au registre des **Risques fournisseurs**, aux **Modèles de questionnaire
   fournisseur** et, si le référentiel DORA est activé, au **Registre d'informations DORA**.
2. Sur la fiche d'un fournisseur (**Gestion > Fournisseurs**), l'onglet **Sécurité** résume son
   évaluation : ses risques fournisseurs avec leur niveau, la dernière évaluation (score et
   statut), la date de la prochaine réévaluation, en rouge si elle est dépassée. Le bouton
   **Évaluer ce fournisseur** crée un risque fournisseur déjà rattaché à ce fournisseur ; le bouton
   des questionnaires de chaque ligne ouvre ses évaluations. L'onglet n'apparaît qu'avec le droit
   des risques fournisseurs et ne montre que ceux de vos entités.
3. Le lien sécurisé de réponse et le fichier de réponses restent des onglets de chaque
   évaluation. L'autorisation de répondre par lien sécurisé se règle uniquement dans
   **Configuration > Plugins > GRC Manager**, onglet **Général**.

Le menu est gardé dans la session : la nouvelle organisation apparaît à la connexion suivante.

### Étape 97 : Lier un fournisseur à un risque du registre

Un risque du registre général peut concerner un fournisseur sans demander une évaluation par
questionnaire (par exemple « Panne prolongée de l'hébergeur » ou « Départ du seul prestataire qui
maintient l'application de paie ») :

1. Ouvrez le risque (**Risques > Registre des risques**) ou créez-en un.
2. Dans la rubrique **Fournisseurs liés**, sous les actifs de la CMDB, choisissez un ou plusieurs
   fournisseurs, puis enregistrez. Seuls les fournisseurs que vous pouvez lire (droit
   **Fournisseurs**, vos entités) sont proposés.
3. Sur la fiche du fournisseur (**Gestion > Fournisseurs**), l'onglet **Sécurité** montre ces
   risques dans la section **Risques généraux liés à ce fournisseur**, séparée de ses risques
   fournisseurs, avec leur niveau et un lien vers chacun.

Pour évaluer le fournisseur lui-même (questionnaire, score, réévaluation), utilisez plutôt le
registre des risques fournisseurs (96). Un fournisseur
supprimé définitivement n'est plus lié à aucun risque.

### Étape 98 : Où est passé… ? Retrouver un écran après la nouvelle navigation

La navigation du plugin a été réorganisée pour qu'on trouve chaque écran là où on le cherche
naturellement : les réglages dans la page de configuration du plugin, l'exploitation dans le menu
de GLPI qui lui correspond (Assistance, Parc, Gestion) ou dans une rubrique au nom parlant du menu
**GRC & Conformité**. Les adresses des écrans et les droits ne changent pas : vos favoris et vos
liens fonctionnent toujours, et le fil d'Ariane en haut de chaque page indique le nouvel
emplacement.

**Déconnectez-vous puis reconnectez-vous** une fois : GLPI garde le menu en mémoire pendant la
session.

#### Écrans d'exploitation

| Écran | Ancien emplacement | Nouvel emplacement |
|---|---|---|
| Évaluation par référentiel | GRC > Tableau de bord | GRC > Réglementations |
| Score de maturité, maturité par mesure, calendrier de conformité, contrôles de cohérence, préparation à la certification | GRC > Tableau de bord | GRC > Tableau de bord (inchangé) |
| Points de défaillance uniques (analyses d'impact), effet domino, études EBIOS RM, indicateurs de risque (KRI) | GRC > Risques | GRC > Analyses de risques |
| Risques fournisseurs | GRC > Risques | Gestion > Sécurité des fournisseurs (et onglet **Sécurité** de la fiche du fournisseur) |
| Modèles de questionnaire fournisseur | lien de la page des risques fournisseurs | Gestion > Sécurité des fournisseurs |
| Registre d'informations DORA | GRC > Conformité | Gestion > Sécurité des fournisseurs, si DORA est activé |
| Cartographie des risques, catalogue de risques types | hors menu (liens de la liste des risques) | GRC > Risques, onglets |
| Import et export des risques | Outils | GRC > Risques, onglet **Import et export** |
| Applications approuvées | GRC > Risques | GRC > Politiques et procédures |
| Cadrage de la SoA, mesures bloquées, tests d'efficacité | GRC > Conformité | GRC > Mesures de sécurité (SoA) |
| Référentiels | GRC > Conformité | GRC > Réglementations (activation : Configuration, onglet Référentiels) |
| Mesures ReCyF, exigences NIS2 Italie (ACN) et NIS2 Portugal | hors menu (lien de la configuration) | GRC > Réglementations, si le référentiel est activé |
| Exigences SMSI, enjeux et parties intéressées, matrice des responsabilités, contacts officiels, obligations | GRC > Conformité | GRC > Organisation du SMSI |
| Décisions déléguées | Outils | GRC > Organisation du SMSI |
| Registre des traitements, demandes d'exercice des droits, registre des violations | GRC > Conformité | GRC > Vie privée (RGPD) |
| Politiques, modèles de politiques, procédures d'exploitation, couverture des mesures par les politiques | GRC > Conformité | GRC > Politiques et procédures |
| Preuves, dossier de preuves, couverture des preuves | GRC > Conformité | GRC > Audits et preuves |
| Audits internes, programme d'audit, constats des audits précédents, plan d'audit de l'organisme | GRC > Audits et amélioration | GRC > Audits et preuves |
| Non-conformités, stock des écarts, objectifs, revues de direction | GRC > Audits et amélioration | GRC > Non-conformités et amélioration |
| Revues des accès, revues périodiques, hygiène des comptes, couverture MFA, droits sur les partages | GRC > Opérations | GRC > Accès et comptes |
| Conformité sécurité du personnel, formations, simulations d'hameçonnage, compétences | GRC > Opérations | GRC > Personnel et sensibilisation |
| Expositions à des fuites de données | GRC > Sécurité technique | GRC > Personnel et sensibilisation |
| Audit de sécurité de l'Active Directory | GRC > Sécurité technique | GRC > Accès et comptes |
| Vulnérabilités du parc, machines les plus exposées, produits, logiciels à surveiller, licences, correctifs, contrôles techniques, conformité de configuration, chiffrement, journalisation, Zabbix, Uptime Kuma, contrôleurs de serveurs, sauvegardes, messagerie et domaines, matrice des flux | GRC > Sécurité technique | Parc > Sécurité du parc |
| Sécurité physique, développement sécurisé, sécurité du code | GRC > Conformité | Parc > Sécurité du parc, groupe **Sites et développement** |
| Fin de vie constructeur des modèles | Configuration du plugin | onglet **Fin de vie constructeur** de la fiche du modèle, ou Parc > Sécurité du parc > Fin de vie des matériels |
| Incidents de sécurité | Assistance, après Changements récurrents | Assistance, juste après Changements |
| Procédures de remédiation, import des alertes EDR, journal d'audit de sécurité | liens de la liste des incidents | Assistance > Incidents de sécurité, onglets |
| Processus métier (BIA), scénarios de crise, exercices de crise, programme des tests de reprise | GRC > Opérations | Assistance > Crise et continuité |
| Modèles de messages de crise | lien de la liste des incidents | Assistance > Crise et continuité |

#### Réglages et boutons d'action

| Réglage ou bouton | Ancien emplacement | Nouvel emplacement |
|---|---|---|
| Page de configuration du plugin | Outils > GRC Manager (une seule longue page) | Configuration > Plugins > GRC Manager, en huit onglets |
| Changement de taille de la matrice des risques | Outils | Configuration > Plugins > GRC Manager, onglet Risques |
| Création et import de référentiels personnalisés | GRC > Conformité > Référentiels personnalisés | Configuration, onglet **Référentiels** |
| Connexion à Zabbix ou OpManager (Supervision NMS), Uptime Kuma, Veeam, serveur DNS de la messagerie | page de chaque écran | Configuration, onglet **Connecteurs** |
| Connexion à Microsoft Entra ID (Graph), GitHub et GitLab | page de chaque écran | Configuration, onglet **Connecteurs** |
| Groupes d'accès distant de la couverture MFA | Couverture MFA | Configuration, onglet **Personnes et politiques** |
| Ordinateurs à chiffrer, délais des correctifs, éditeurs de logiciels suivis, journalisation attendue, actifs à sauvegarder | page de chaque écran | Configuration, onglet **Parc** |
| Programme d'audit, préparation à la certification, taille du dossier de preuves | page de chaque écran | Configuration, onglet **Mesures, audits et preuves** |
| Entité qui tient le registre DORA | Registre DORA | Configuration, onglet **Référentiels** (si DORA est activé) |
| Réponse des fournisseurs par lien sécurisé | Configuration (page unique) | Configuration, onglet **Général** |
| Décisions délégables pendant une absence | Configuration (page unique) | Configuration, onglet **Personnes et politiques** |
| **Mettre à jour maintenant** (endoflife.date) et correspondances de produits | Configuration du plugin | Parc > Sécurité du parc > Logiciels à surveiller |
| **Envoyer le rapport maintenant** (vulnérabilités) | Configuration du plugin | Parc > Sécurité du parc > Vulnérabilités du parc |
| **Lire maintenant** (SentinelOne) | Configuration du plugin | Assistance > Incidents de sécurité > Import des alertes EDR |

Un ancien lien vers un bloc de la configuration (`config.php#…`) ouvre le bon onglet, ou l'écran
qui accueille désormais l'action. Un ancien formulaire de réglage envoyé depuis une page
d'exploitation reste accepté pendant une version : il enregistre, puis vous amène sur l'onglet de
la configuration avec un message.

### Étape 99 : Relire les correspondances de fin de support proposées

Les logiciels, systèmes et firmwares dont le nom n'est pas reconnu ne sont pas suivis par
endoflife.date. Plutôt que de chercher chaque produit à la main, GRC en propose un.

1. Ouvrez **Parc > Sécurité du parc > Fin de vie et correctifs > Logiciels à surveiller**, bloc
   **Fin de support (endoflife.date)**.
2. Si le catalogue n'a jamais été lu, cliquez sur **Mettre à jour maintenant** (droit de modifier la
   configuration du plugin). Il est ensuite relu une fois par semaine par la tâche quotidienne.
3. Le cadre **Correspondances proposées, à relire** liste chaque nom non relié avec le produit
   proposé et la raison : nom ou alias du produit, identifiant CPE ou identifiant de paquet (purl).
   Quand deux ou trois produits conviennent, choisissez le bon dans la liste.
4. Cochez les propositions justes, puis **Accepter les propositions cochées** : elles deviennent des
   correspondances manuelles, visibles dans le tableau en dessous et modifiables comme les autres.
5. Cochez les propositions fausses, puis **Refuser les propositions cochées** : elles ne sont plus
   proposées pour ce nom.

Rien n'est appliqué sans votre validation, et un nom approchant n'est jamais proposé : seule
l'égalité exacte compte (version et précisions entre parenthèses mises à part).

### Étape 100 : Importer les rapports d'un scanner de vulnérabilités

Les vulnérabilités du parc viennent d'abord des logiciels inventoriés. Un scanner réseau en trouve
d'autres : services exposés, protocoles obsolètes, fichiers sensibles. Le plugin lit les rapports
de Greenbone Community Edition (OpenVAS), gratuit, et ceux de Tenable Nessus, Qualys VM et Rapid7
InsightVM. Il ne lit que des fichiers : il ne lance aucune analyse et n'appelle aucun de ces
outils. Pour en faire une preuve de la mesure A.8.8 :

1. Exportez le rapport d'une analyse terminée :
   - **Greenbone** : ouvrez le rapport, choisissez **Télécharger** et le format **XML** ;
   - **Nessus** : dans l'analyse, choisissez **Report**, puis le format **Nessus** (fichier
     `.nessus`) ;
   - **Qualys** : générez un rapport de scan par hôte au format **XML**, puis téléchargez-le ;
   - **InsightVM** : créez un rapport au format **CSV Export** avec au moins les colonnes
     **Asset IP Address**, **Vulnerability ID** et **Vulnerability Test Result Code** (ajoutez
     **Asset Names**, **Vulnerability Title**, **Vulnerability CVE IDs**, **Vulnerability CVSSv3
     Score**, **Service Port** et **Vulnerability Test Date** pour un constat complet).
2. Dans GLPI, ouvrez **Parc > Sécurité du parc**, carte **Vulnérabilités**, puis **Rapports des
   scanners de vulnérabilités**. Les liens **Télécharger un fichier d'exemple** donnent un rapport
   fictif pour chaque outil.
3. Choisissez le fichier et cliquez sur **Importer** : le format est reconnu tout seul. Chaque
   constat est rattaché à l'ordinateur GLPI de même nom ou de même adresse IP. Les hôtes non
   reconnus sont listés dans **Hôtes analysés non rattachés à un ordinateur** : choisissez
   l'ordinateur et cliquez sur **Rattacher**, les imports suivants reprendront ce choix.
4. Traitez d'abord les constats critiques et élevés. La colonne **Échéance de correction** compare
   chaque constat aux délais du plugin (**Configuration**, onglet **Parc**, délais de correction des
   vulnérabilités). Le bouton **Proposer un ticket** crée un ticket lié à l'ordinateur, avec le
   constat et sa solution. Rien n'est créé sans ce clic.
5. Après l'analyse suivante, importez le nouveau rapport. La colonne **Suivi** indique pour chaque
   constat s'il est **Apparu**, **Présent depuis** quelques jours ou **Corrigé**. L'**Historique des
   imports** compte, pour chaque analyse, les constats apparus, toujours présents et corrigés.

Un constat dont les CVE sont déjà connues du parc pour le même ordinateur (veille des logiciels ou
EDR) porte le badge **Déjà connue du parc** ; un constat qu'un autre scanner signale aussi porte le
badge **Aussi vu par**. Ni l'un ni l'autre n'est compté deux fois dans l'onglet **Sécurité 360°**
de l'ordinateur. Les constats ouverts apparaissent aussi sur la fiche de la mesure A.8.8 ; le KRI
« Constats critiques ou élevés ouverts (scanner) » suit leur nombre dans le temps.

### Étape 101 : Cartographier le SI par couches, du switch au processus métier

La cartographie relie ce que GLPI et GRC connaissent déjà, sans rien dessiner à la main :

1. Ouvrez **Analyses de risques > Cartographie du SI**.
2. Sans rien choisir, la page propose deux points de départ : vos **processus métier** (« De quoi
   dépend ce processus ? ») et vos **matériels réseau** (« Que touche la panne de cet
   équipement ? »). Cliquez sur l'un d'eux, ou choisissez un autre élément de départ (ordinateur,
   logiciel, application, instance de base de données) et la question, puis **Afficher la carte**.
3. Vers le haut, la page liste d'abord les **processus métier touchés, du plus urgent au moins
   urgent** (RTO du BIA), puis le schéma : une bande par couche, les processus en haut et le réseau
   en bas. Chaque case est un lien vers la fiche de l'élément ; la liste par couche sous le schéma
   reprend tous les éléments.
4. Un lien manque ? Complétez-le là où il se décrit : câble entre deux ports (fiche du matériel,
   onglet **Ports réseau**), machine virtuelle (même UUID que l'ordinateur), logiciel installé,
   élément d'une application, dépendance d'un processus (onglet **Dépendances** du processus) ou
   analyse d'impact de GLPI.

Deux switchs reliés entre eux ne propagent pas l'impact (le plugin ne connaît pas la redondance) :
déclarez la dépendance dans l'analyse d'impact de GLPI si elle existe. Un élément que vous ne pouvez
pas voir (autre entité, droit manquant) est compté sans être nommé.

Pour aller plus loin :

- cliquez sur une case du schéma pour **repartir de cet élément** ; décochez des **couches** pour
  alléger la carte ;
- cochez **Flux applicatifs (matrice des flux)** pour ajouter les flux entre applications et serveurs
  (traits pointillés) : le client dépend du serveur qu'il appelle ;
- **Export (CSV)** et **Export (PDF)** donnent la carte à joindre au PCA/PRA ou au dossier d'audit ;
- la même carte est dans l'onglet **Cartographie du SI** de chaque ordinateur, matériel réseau,
  application et processus métier ;
- la bande **VLAN et réseaux IP** montre le réseau logique, lu dans GLPI : VLAN des ports réseau,
  réseaux IP des adresses, champ **Réseau** des matériels et des éléments d'une application. Un VLAN
  ou un réseau IP peut aussi servir de point de départ (« Que touche la panne de ce VLAN ? ») ;
- renseignez l'**environnement** de chaque application dans GLPI (Parc > Applicatifs : production,
  recette, préproduction) avec ses serveurs et instances (onglet **Éléments**) : la carte les range
  dans le tableau **Applications par environnement**, et le choix **Environnement des applications**
  ne garde que les applications de cet environnement, par exemple pour l'impact d'une panne sur la
  production seule.

### Étape 102 : Désigner le RSSI et le DPO (rôles du SMSI)

La mesure A.5.2 demande que les rôles de la sécurité de l'information soient définis et attribués.
Le plugin connaît deux rôles clés, le **RSSI** et le **DPO** ; pour chacun, il garde un groupe GLPI
et une adresse e-mail générique.

1. Créez dans GLPI (**Administration > Groupes**) un groupe par rôle, par exemple « RSSI » et
   « DPO », et ajoutez-y le titulaire et son suppléant. Laissez **Peut être notifié** à Oui sur le
   groupe (valeur par défaut) pour qu'il reçoive les e-mails.
2. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, bloc
   **Rôles du SMSI**. Pour chaque rôle, choisissez le groupe et saisissez l'adresse générique
   (une boîte partagée ou une liste, par exemple `dpo@example.org`, jamais une adresse
   personnelle), puis **Sauvegarder**. Une adresse au format invalide est refusée.
3. Si vous aviez saisi le DPO dans l'ancien champ texte, la mise à jour l'a repris : l'adresse
   trouvée est devenue l'adresse générique, le reste (nom, téléphone) apparaît dans une note
   **À reprendre**. Choisissez le groupe, puis cochez **La note a été reprise : la supprimer**.
4. Vérifiez le résultat dans **GRC & Conformité > Organisation du SMSI > Matrice des
   responsabilités** : les deux rôles, les membres actifs de leur groupe et leurs adresses sont en
   tête de la page et dans le PDF de la matrice, à présenter à l'auditeur.

Le groupe RSSI lit les documents de tous les audits internes ; le registre des traitements et le
registre des violations affichent le groupe DPO, ses membres et l'adresse générique. Pour la
notification **Nouvelles expositions à des fuites de données** (**Configuration >
Notifications**), ajoutez si besoin les destinataires **Groupe DPO (GRC Manager)**, **Adresse
générique du DPO (GRC Manager)** ou **Adresse générique du RSSI (GRC Manager)**.

Les rôles proposés suivent les normes actives (onglet **Général**, encadré **Normes actives**) : le
RSSI avec ISO/IEC 27001, le DPO avec le RGPD, et le **Responsable du système de management** avec
ISO 9001, ISO 14001, ISO 45001 ou TAPA. Le bouton qui ajoute les fonctions par défaut (page des
compétences) suit la même règle. Un rôle qui n'est plus proposé garde son groupe et son adresse :
il revient tel quel si sa norme est réactivée.

Sans ISO/IEC 27001 active (par exemple ISO 9001 seule), le rôle RSSI n'est pas proposé : le groupe
qui lit les documents de tous les audits internes se choisit alors directement dans l'onglet
**Contrôles, audits et preuves**, encadré **Audits internes** (liste **Groupe**, puis
**Sauvegarder**). C'est le même réglage : il est repris tel quel par le rôle RSSI si ISO/IEC 27001
est activée.

### Étape 103 : Surveiller les fuites de données des adresses professionnelles sans abonnement

La surveillance des fuites cherche chaque jour les adresses professionnelles de vos utilisateurs
dans les fuites de données connues (mesure A.5.7, renseignement sur les menaces). Elle fonctionne
avec **XposedOrNot**, service gratuit, ou avec **Have I Been Pwned**, dont la clé est payante.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
   **Surveillance des fuites de données** (il faut le droit de configurer le plugin et le droit des
   registres sensibles).
2. Saisissez les **domaines professionnels** à surveiller (par exemple `example.com`) : seules les
   adresses de ces domaines sont envoyées au fournisseur, jamais une adresse personnelle.
3. Choisissez **XposedOrNot** (badge « Gratuit, sans clé »), cochez **Activer la surveillance**,
   puis **Enregistrer**. Le bouton **Tester la connexion** vérifie que le service répond, avec
   l'adresse d'exemple de sa documentation : aucune adresse réelle n'est envoyée.
4. Sans clé, XposedOrNot vérifie 20 adresses au plus par passage (le service en accepte 25 par heure
   et 100 par jour) ; le passage suivant reprend là où le précédent s'est arrêté. Pour couvrir plus
   vite un grand nombre d'utilisateurs, réglez l'action automatique **breachmonitor**
   (Configuration > Actions automatiques) pour qu'elle s'exécute toutes les heures.
5. Si vous avez vérifié votre domaine sur le tableau de bord de XposedOrNot, collez la **clé d'API de
   domaine** qu'il vous remet : tout le domaine est alors vérifié en une seule requête. La clé est
   chiffrée par GLPI et n'est jamais réaffichée.
6. Les expositions trouvées apparaissent dans **GRC > Personnel et sensibilisation > Expositions à
   des fuites de données** et le groupe RSSI est prévenu. Pour chacune, faites changer le mot de passe si des
   mots de passe ont fuité, puis passez-la à **Prise en compte (mot de passe changé…)**.

Les adresses vérifiées sont envoyées à un tiers (le fournisseur choisi) : mentionnez-le dans votre
registre des traitements.

### Étape 104 : Suivre les constats des tests d'intrusion et des analyses applicatives

Un test d'intrusion ou une analyse d'application web trouve des failles que le scanner réseau ne
voit pas : injection, en-têtes de sécurité absents, fichiers exposés, services ouverts sans raison.
Le plugin lit les résultats de **ZAP**, **Nuclei** et **Nmap** (gratuits), de **Burp Suite**
Professional et d'un **CSV générique** pour tout autre outil ou le rapport d'un prestataire. GLPI
ne lance aucune analyse : il lit seulement les fichiers que vous importez. Pour en faire une preuve
de la mesure A.8.29 (tests de sécurité) :

1. Exportez les résultats :
   - **ZAP** : rapport **Traditional JSON Report** ou **Traditional XML Report** (menu Report, ou
     option `-J` ou `-x` des analyses prêtes à l'emploi) ;
   - **Nuclei** : lancez l'analyse avec `-jsonl -o resultats.jsonl` (ou `-json-export
     resultats.json`) ;
   - **Nmap** : lancez l'analyse avec `-oX resultats.xml` ; chaque port ouvert devient un constat
     faible, à revoir (service attendu ou non) ;
   - **Burp Suite** : sélectionnez les problèmes, puis **Report issues**, format **XML** ;
   - **CSV générique** : une ligne par constat, colonnes `host`, `name` et `severity` (critical,
     high, medium, low, ou un score CVSS), et au besoin `port`, `test_id`, `cve`, `solution`,
     `location`, `tool` et `date` (AAAA-MM-JJ). Séparateur virgule ou point-virgule.
2. Ouvrez **Parc > Sécurité du parc**, carte **Vulnérabilités**, puis **Rapports des scanners de
   vulnérabilités**. Importez le fichier : le format est reconnu tout seul. Les liens **Télécharger
   un fichier d'exemple** donnent un fichier fictif pour chaque outil.
3. Pour un rapport remis sous forme de document, dépliez **Ajouter un constat à la main** : hôte
   ou adresse web, intitulé, gravité, date du constat, et au besoin l'adresse concernée, l'outil
   ou le prestataire, les CVE, l'ordinateur et la solution.
4. Dans la liste des constats, le filtre **Source** sur **Tests d'intrusion et analyses
   applicatives** n'affiche que ces constats. Chacun montre l'adresse concernée, la confiance
   donnée par l'outil et son échéance de correction d'après les délais par gravité du plugin
   (**Configuration**, onglet **Parc**). **Proposer un ticket** crée un ticket avec le constat et
   sa solution, même sans ordinateur rattaché ; rien n'est créé sans ce clic.
5. Après la correction, cliquez sur **Enregistrer un contre-test** : date, résultat (**Corrigé** ou
   **Toujours présent**) et commentaire. « Corrigé » clôt le constat à cette date ; le badge du
   contre-test reste visible dans la colonne **Suivi**.

Par défaut, un constat est aussi clos quand un rapport plus récent du même outil sur le même hôte
ne le montre plus. Si les tests sont faits par un prestataire, cochez dans **Configuration**,
onglet **Parc**, **Ne clore un constat de test de sécurité qu'après un contre-test daté**. La fiche
de la mesure A.8.29 montre les constats ouverts par gravité, ceux dont l'échéance est dépassée, les
constats corrigés et le nombre de contre-tests des douze derniers mois.

### Étape 105 : Suivre les comptes à privilèges du coffre-fort de mots de passe

Les comptes partagés et les mots de passe des équipements doivent être rangés dans un coffre-fort,
partagés au strict besoin et renouvelés (mesures A.5.17 et A.8.2). La page **GRC > Accès et
comptes > Comptes à privilèges** rapproche votre coffre (Bitwarden, Vaultwarden ou une solution de
gestion des accès à privilèges) des comptes GLPI. Seules des **métadonnées** sont lues : jamais un
mot de passe.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, choisissez le
   **délai de changement attendu** des mots de passe partagés (12 mois par défaut).
2. Avec Bitwarden Teams ou Enterprise, onglet **Connecteurs**, bloc **Connexion à Bitwarden** :
   choisissez le serveur, collez l'identifiant du client (`organization.…`) et le secret de la clé
   d'API de l'organisation, puis **Tester la connexion**. Sur la page, **Lire maintenant dans
   Bitwarden** récupère les membres, leur rôle, leur connexion en deux étapes et leurs collections.
3. Avec Vaultwarden ou une solution PAM, importez les membres en CSV (colonnes `email`, `type`,
   `status`, `collections`, `twoFactorEnabled`).
4. Importez les éléments du coffre en CSV **sans les mots de passe** : `name`, `collectionIds`,
   `username`, `uri`, `passwordRevisionDate`, `creationDate` (date retenue pour un mot de passe
   jamais changé, dont `passwordRevisionDate` est vide). Avec Bitwarden ou Vaultwarden, l'interface en ligne
   de commande `bw list items` donne ces champs ; ne gardez que ces colonnes. Un fichier qui contient
   une colonne de mot de passe, de code, de note ou de champ personnalisé est refusé en entier.
5. Traitez les écarts signalés : mot de passe non changé dans le délai, personne partie qui a encore
   accès, membre inconnu de GLPI, administrateur du coffre sans connexion en deux étapes, compte
   d'administration d'un contrôleur de serveur (iLO, iDRAC) absent du coffre. Les corrections se
   font dans le coffre ; le plugin ne modifie rien.
6. Les mêmes écarts apparaissent dans l'onglet **Comptes à privilèges** de chaque campagne de revue
   des accès, et en preuve sur les mesures A.5.17 et A.8.2.

### Étape 106 : Suivre sa mise en conformité NIS2

La page **GRC & Conformité > Tableau de bord > Parcours de mise en conformité NIS2** reprend, pour
la directive (UE) 2022/2555, le principe de la préparation à la certification ISO 27001 : une liste
de critères, chacun avec l'article de la directive concerné, son état calculé à partir des données
déjà saisies et le bouton qui ouvre l'écran à compléter (avec son chemin dans le menu). Elle
n'apparaît que si le référentiel **NIS2** est activé dans **Configuration > Plugins > GRC Manager**,
onglet **Référentiels**.

1. En France, activez aussi le **ReCyF** (NIS2 France) et réglez, dans le bloc **ReCyF** de la
   configuration, la catégorie de chaque entité concernée : **entité essentielle** ou **entité
   importante**.
2. Ouvrez la page et commencez par le critère marqué **Prochaine étape**. Le premier groupe vous
   demande d'inscrire l'autorité ou le CSIRT comme **contact officiel** une fois votre inscription
   faite auprès de l'ANSSI.
3. Les groupes **Gouvernance** et **Mesures de gestion des risques** reprennent les étapes communes
   avec l'ISO 27001 (politiques approuvées, rôles, risques, formation, exercices, audit,
   non-conformités) et y ajoutent les fournisseurs, la revue des accès et la couverture MFA.
4. Le groupe **Notification des incidents** signale les incidents soumis à NIS2 dont l'alerte de
   24 h, la notification de 72 h ou le rapport final d'un mois est en retard.
5. Le groupe **Conformité au quotidien** liste les mesures du ReCyF non couvertes, celles mises en
   œuvre sans document joint, et les actions récurrentes : revue des droits, revue des comptes à
   privilèges, test de restauration des sauvegardes et test du plan de continuité (à activer dans
   **Revues périodiques**).

La page est recalculée à chaque ouverture et ne modifie rien.

### Étape 107 : Noter un fournisseur sur une échelle de conformité

Une question d'un modèle de questionnaire fournisseur peut attendre plus qu'un « Oui » ou un
« Non » : l'**échelle de conformité** propose **Conforme**, **Partiellement conforme**, **Non
conforme** et **Non applicable**.

1. Ouvrez le modèle (bouton **Modèles de questionnaire** de la liste des risques fournisseurs),
   onglet **Questions**, et choisissez **Échelle de conformité** dans la colonne **Type de
   réponse** de chaque question concernée. La réponse attendue est alors toujours **Conforme**.
2. Les questions existantes restent en **Oui / Non** : rien ne change pour les questionnaires et
   les évaluations déjà faits.
3. Dans l'évaluation, sur la page du lien sécurisé et dans le fichier exporté, la question propose
   les quatre réponses de l'échelle. La note compte **Conforme** pour 1 point, **Partiellement
   conforme** pour 0,5 et **Non conforme** pour 0, multipliés par la pondération ; **Non
   applicable** n'entre pas dans la note.

### Étape 108 : Transformer les alertes Wazuh en incidents et suivre les vulnérabilités critiques (mesures A.8.8, A.5.24 à A.5.26)

Quand le plugin GLPI Wazuh est installé et actif, GRC lit ses alertes et ses vulnérabilités, sans
jamais rien y modifier. Sans ce plugin, rien de ce qui suit n'apparaît.

1. Ouvrez Assistance > Incidents de sécurité, onglet **Import des alertes EDR** (droit de créer un
   incident). Le cadre **Alertes Wazuh à revoir** liste les alertes des 30 derniers jours sur les
   ordinateurs que vous voyez. Les alertes répétées (même règle sur le même ordinateur) forment un
   seul groupe, avec leur nombre, le niveau de la règle, l'agent, la dernière alerte et un lien vers
   les alertes de l'ordinateur dans le plugin Wazuh.
2. Le filtre **Niveau minimal de la règle** montre par défaut les niveaux 7 et plus ; choisissez
   **Niveau 12 et plus** pour ne garder que les plus graves, ou **Tous les niveaux**.
3. Cochez les groupes qui méritent un incident, puis **Créer les incidents des groupes choisis**.
   Chaque groupe devient un incident de sécurité (origine SIEM) avec l'ordinateur, la gravité tirée
   du niveau de la règle (12 et plus : critique, 7 à 11 : majeure), les horodatages, les techniques
   MITRE ATT&CK de la règle et le lien vers les alertes. Une alerte n'est jamais importée deux fois.
4. Quand la même alerte revient alors que l'incident est encore ouvert, le groupe porte le badge
   **Déjà dans un incident : nouvelles répétitions** ; l'importer ajoute une tâche à cet incident au
   lieu d'en ouvrir un nouveau. Une fois l'incident résolu ou clos, une nouvelle répétition ouvre un
   nouvel incident.
5. Dans Parc > Sécurité du parc, le cadre **Détectées par Wazuh seulement** nomme les ordinateurs
   touchés par chaque vulnérabilité et indique en tête les **ordinateurs avec des vulnérabilités
   critiques non traitées** : CVSS de 9 ou plus, toujours signalées par Wazuh et sans dérogation
   validée en cours. Une dérogation acceptée retire la CVE du décompte.
6. Le même indicateur existe en carte du tableau de bord (« Ordinateurs avec des vulnérabilités
   critiques non traitées (Wazuh) ») et en source d'indicateur de risque (KRI), pour fixer un seuil
   d'alerte.

### Étape 109 : Alimenter un KRI par une recherche enregistrée et préparer le rapport trimestriel au comité (clauses 9.1 et 9.3)

Un indicateur de risque (KRI) peut compter les résultats d'une recherche enregistrée de GLPI : par
exemple les tickets de sécurité ouverts depuis plus de 30 jours, ou les ordinateurs sans antivirus.

1. Dans GLPI, faites la recherche voulue (Parc > Ordinateurs, Assistance > Tickets...), puis
   enregistrez-la (icône d'étoile, « Enregistrer la recherche »). Gardez-la privée ou rendez-la
   publique.
2. Ouvrez GRC > Analyses de risques > Indicateurs de risque (KRI), créez un indicateur, choisissez
   la source **Recherche enregistrée de GLPI (nombre de résultats)** puis la recherche dans le champ
   **Recherche enregistrée**, et fixez les seuils orange et rouge. Le sens (une valeur haute ou
   basse est mauvaise) et l'unité restent à votre choix.
3. Seules vos recherches et les recherches publiques sont proposées, sur un type d'élément que vous
   lisez en entier (par exemple « voir tous les tickets », pas seulement les vôtres) ; les types des
   plugins et les éléments à visibilité personnelle (notes, base de connaissances) sont exclus.
4. Le nombre de résultats est compté sur l'entité du KRI et ses sous-entités, avec les droits de la
   personne qui a choisi la recherche (affichée sous **Mesuré avec les droits de**). Elle seule peut
   **Relever maintenant** ; l'action automatique quotidienne (en mode ligne de commande, celui que
   conseille GLPI) relève l'indicateur pour tous. Un
   collègue ne voit ce KRI (fiche, liste, tableau de bord, alertes) que s'il remplit les mêmes
   conditions : rien n'est révélé de ce qu'il ne pourrait pas voir.
5. Ouvrez GRC > Analyses de risques > **Rapport au comité des risques**. Pour l'entité active et ses
   sous-entités, la page montre les risques de sécurité de l'information et les risques fournisseurs
   ouverts par niveau, avec leur carte, les actions de traitement en retard et chaque KRI, comparés
   au trimestre précédent (en rouge quand la situation se dégrade).
6. Choisissez le trimestre puis **Télécharger le rapport (PDF)** pour le comité de direction. Le
   trimestre en cours montre les chiffres du jour ; un trimestre passé, la situation enregistrée à
   son dernier jour par l'action automatique quotidienne.
7. Dans le tableau de bord, chaque chiffre des risques (risques ouverts, par niveau, par catégorie, à
   revoir, sans plan de traitement, actions de traitement en retard, au-dessus de l'appétence ou de
   la tolérance, fournisseurs à risque élevé, KRI) ouvre la liste exacte qu'il compte, avec vos
   droits habituels. Les actions de traitement ont leur liste dans GRC > Risques > **Actions de
   traitement des risques** ; une action s'ouvre sur la fiche de son risque.
8. Dans le rapport au comité, les chiffres du trimestre en cours (risques ouverts, par niveau,
   identifiés pendant le trimestre, actions en retard, cases de la carte) ouvrent eux aussi leur
   liste, limitée à l'entité du rapport. Affichez pour cela l'entité active avec ses sous-entités
   (sélecteur d'entité de GLPI) : le rapport vous le rappelle sinon.

### Étape 110 : Montrer les risques d'entreprise du plugin ERM au comité des risques (clause 9.3)

Quand le plugin de gestion des risques d'entreprise **ERM** (daniellopez6/glpi-plugin-erm) est
installé et actif, le rapport au comité des risques présente aussi ses risques, à côté des risques
de sécurité de l'information et des risques fournisseurs.

1. Ouvrez GRC > Analyses de risques > **Rapport au comité des risques**, trimestre en cours.
2. La carte **Risques d'entreprise (plugin ERM)** compte les risques ouverts (identifiés, évalués ou
   en traitement) par niveau résiduel, ceux identifiés pendant le trimestre, les risques acceptés,
   les acceptations échues et les revues en retard, puis liste les cinq risques ouverts au score
   résiduel le plus élevé. Un clic sur un risque ouvre sa fiche dans le plugin ERM ; **Voir les
   risques d'entreprise** ouvre leur liste.
3. Les chiffres sont lus avec vos droits dans le plugin ERM : un profil qui ne voit que ses propres
   risques n'en voit que ceux-là, et la carte n'apparaît pas sans droit de lecture sur ce plugin.
   GRC ne modifie rien dans le plugin ERM.
4. Le PDF reprend la même carte. Un trimestre passé n'en montre pas : aucun instantané des risques
   d'entreprise n'est enregistré.

### Étape 111 : Appuyer le plan de traitement d'un risque sur un projet, une politique ou une procédure (clauses 6.1.3 et 8.3)

Le traitement d'un risque est souvent un projet (migrer l'authentification, chiffrer les postes), une
politique ou une procédure d'exploitation. Plutôt que de recopier leur avancement dans une action
libre, reliez-les au plan : le statut de l'action suit alors l'élément lié.

1. Ouvrez la fiche du risque (GRC > Risques > Registre des risques), traitement **Réduire** ou
   **Transférer**, puis le bloc **Plan de traitement du risque**.
2. Dans **Type d'élément**, choisissez **Projet GLPI**, **Politique** ou **Procédure d'exploitation**,
   puis l'élément dans la liste (les projets proposés sont ceux de vos entités, les textes ceux de la
   bibliothèque qui ne sont pas archivés). La description est facultative : le nom de l'élément est
   repris, et la fin prévue d'un projet devient l'échéance.
3. Le statut suit l'élément : un projet commencé est **En cours**, terminé (100 % ou état final) il
   est **Fait** ; un texte en brouillon est **En cours**, approuvé il est **Fait**, archivé il
   redevient **Prévu** (le texte ne traite plus le risque). Une revue du texte en retard est signalée
   sur la ligne. Ces actions comptent comme les autres dans l'efficacité du traitement, la
   trajectoire du risque et les rappels d'échéance ; le registre PDF résume le plan de chaque risque.
4. Sur la fiche du projet, de la politique ou de la procédure, l'onglet **Risques traités** liste les
   risques dont le plan s'appuie dessus, dans vos entités seulement.

Pour changer l'élément lié, supprimez la ligne et ajoutez-en une nouvelle. Un projet ou un texte
supprimé définitivement laisse une action libre, avec sa description et son dernier statut.

### Étape 112 : Suivre les vulnérabilités SentinelOne dans les vulnérabilités du parc (mesure A.8.8)

Quand le connecteur SentinelOne est configuré (Configuration > Plugins > GRC Manager, onglet
**Connecteurs**), ses vulnérabilités applicatives suivent le même cycle que celles de la veille des
logiciels. Sans connecteur, rien de ce qui suit n'apparaît.

1. Dans la carte du connecteur, réglez si besoin la **criticité minimale des vulnérabilités
   importées** et le **délai d'attente des requêtes** (20 secondes par défaut, jusqu'à 300 pour une
   console qui répond lentement).
2. Après chaque lecture de SentinelOne (tâche automatique ou lecture à la demande), ouvrez Parc >
   Sécurité du parc > **Vulnérabilités du parc**. Le cadre **Détectées sur les ordinateurs
   (SentinelOne, Defender for Endpoint)** donne une ligne par ordinateur et par CVE, avec les applications touchées, le
   score CVSS, l'EPSS, le badge KEV et la date de première détection.
3. Une même CVE vue sur le même ordinateur par SentinelOne et par Wazuh, ou aussi trouvée par la
   veille des logiciels, reste une seule ligne : la colonne **Sources** les liste toutes.
4. Avec la politique de délais de correction activée, chaque ligne porte son échéance (à temps,
   bientôt due, en retard). Les filtres **Prioritaires** et **En retard** de la page s'appliquent
   aussi à ce cadre.
5. Si la correction ne peut pas être faite à temps, **Demander une dérogation** ouvre une dérogation
   préremplie avec la CVE ; une fois validée, l'échéance devient sa date de fin.
6. **Créer un ticket** ouvre un ticket de remédiation lié à l'ordinateur, avec la CVE, les
   applications, les sources et l'échéance. Un seul ticket par vulnérabilité : le bouton devient
   ensuite **Ouvrir le ticket**.
7. Quand SentinelOne ne signale plus la vulnérabilité, la ligne passe corrigée et quitte la liste ;
   le résumé compte les corrections des 90 derniers jours. Si elle revient, la ligne est rouverte
   avec sa date de première détection d'origine.
8. **Plusieurs sites** (issue #1797) : si chaque site a sa propre clé d'API SentinelOne, cliquez
   sur **Ajouter une connexion SentinelOne** dans la carte du connecteur, pour chaque site : nom du
   site, adresse de la console, clé d'API, entité GLPI des alertes sans ordinateur reconnu, puis
   **Tester la connexion**. Chaque connexion montre la date et l'état de sa dernière lecture ; une
   connexion en échec n'empêche pas la lecture des autres. Dès deux connexions, le cadre ci-dessus
   propose un filtre **Site SentinelOne**.

### Étape 113 : Suivre la sensibilisation et l'hameçonnage de Mantra (exigence 7.3, mesure A.6.3)

Si vos collaborateurs suivent leurs modules de sensibilisation et reçoivent leurs simulations
d'hameçonnage dans Mantra (LibraCyber), GLPI peut en reprendre les résultats, en lecture seule.

1. Demandez à Mantra un identifiant et un secret de client de son API publique.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connexion à Mantra**,
   saisissez-les, choisissez l'entité des formations et campagnes créées (seuls ses utilisateurs
   sont rapprochés), puis **Enregistrer** et **Tester la connexion**. Si l'identifiant donne accès à
   plusieurs sociétés, le message les liste : saisissez la bonne dans **Identifiant de la société**.
3. Pour une synchronisation automatique, cochez l'interrupteur et choisissez la **fréquence** (une
   fois par jour par défaut).
4. Ouvrez Personnes et sensibilisation > **Sensibilisation (Mantra)** et cliquez sur
   **Synchroniser maintenant**. Chaque leçon devient une formation en ligne (note sur 100, seuil de
   réussite de Mantra), avec la progression de chaque personne ; les simulations d'hameçonnage
   deviennent une campagne par mois, avec les taux d'ouverture, de clic, d'informations
   communiquées et de signalement.
5. Le cadre **Personnes à accompagner** liste celles qui ont décroché ou pas commencé ; le cadre des
   **adresses Mantra sans utilisateur GLPI** signale les adresses à corriger dans GLPI.
6. Sur la fiche d'un utilisateur, l'onglet **Sensibilisation (Mantra)** montre son avancement, ses
   leçons et, avec le droit des registres sensibles, ses résultats aux simulations.
7. Les cartes du tableau de bord (taux de réalisation et de réussite des formations, tendance de
   l'hameçonnage, décrochages Mantra) et la preuve de la mesure A.6.3 comptent ces données.

### Étape 114 : Classer les risques dans une taxonomie et décliner l'appétence par catégorie (clause 6.1.2)

Les critères d'acceptation des risques ne sont pas les mêmes partout : la direction tolère plus de
risque sur un projet d'innovation que sur la conformité réglementaire. La taxonomie des risques
range le registre en arbre et permet de fixer l'appétence au bon niveau.

1. **Construire l'arbre** : Configuration > Plugins > GRC Manager, onglet **Risques**, bloc
   **Taxonomie des risques**. Les cinq familles d'origine (personnes, processus, physique, tiers,
   technique) sont toujours là. Choisissez **Nouvelle famille (premier niveau)** pour en ajouter une
   (par exemple « Financier », code « FIN »), ou **Sous ...** pour placer une sous-catégorie sous une
   famille ou une autre sous-catégorie (cinq niveaux au plus). Une catégorie se renomme sur sa
   ligne ; elle ne se supprime que si aucun risque, indicateur ni sous-catégorie ne l'utilise.
2. **Fixer l'appétence** : GRC > Risques > **Appétence et tolérance au risque** (lien
   **Gérer la taxonomie des risques** pour revenir à l'arbre). Chaque ligne de l'arbre a son
   appétence, sa tolérance et sa déclaration, approuvées par la personne qui enregistre. Laissez une
   sous-catégorie vide pour qu'elle hérite : la page indique **Héritée de ...** et le niveau repris.
   La dernière colonne compte les risques ouverts de la ligne, par position.
3. **Ranger un risque** : sur sa fiche, choisissez la **Sous-catégorie** (la famille suit
   automatiquement), puis la **Vélocité** (en combien de temps le risque produirait ses effets) et la
   **Tendance** (en hausse, stable, en baisse). Une fois enregistré, le champ **Appétence applicable**
   montre la catégorie dont vient le réglage et ses niveaux.
4. **Suivre** : dans le registre, ajoutez les colonnes **Sous-catégorie** et **Position par rapport à
   l'appétence** (bouton des colonnes affichées) pour filtrer les risques au-delà de la tolérance ;
   les cartes du tableau de bord « au-dessus de l'appétence » et « au-delà de la tolérance » suivent
   les mêmes règles.

### Étape 115 : Fonder la cotation des risques sur l'historique des pertes (exigence 6.1.2)

La base des événements de perte garde les faits : pertes, quasi-accidents et gains, reliés aux
risques du registre et aux tickets, problèmes, changements et incidents de sécurité de GLPI. Les
trois dernières années suggèrent la probabilité et l'impact de chaque risque.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, carte **Critères de l'historique
   des pertes**, indiquez la borne haute de chaque niveau d'impact (par exemple Faible jusqu'à
   1 000, Moyen jusqu'à 10 000, Élevé jusqu'à 100 000 ; Critique au-delà). Les bornes de fréquence
   annuelle de la probabilité sont proposées par défaut et se modifient au même endroit.
2. Ouvrez Analyses de risques > Pertes financières > **Événements de perte** (ou l'onglet du même nom sur la fiche d'un
   risque) et cliquez sur **Ajouter** : ce qui s'est passé, la
   nature (perte, quasi-accident ou gain), la date, le montant, le risque concerné et, au choix, le
   ticket, le problème, le changement ou l'incident de sécurité qui le documente.
3. Un incident de sécurité résolu ou clos apparaît dans le cadre **Incidents de sécurité clos à
   reporter** : **Reporter** ouvre le formulaire déjà rempli (titre, date, risque, ticket et total
   des coûts saisis sur l'incident), à vérifier puis enregistrer. Le même bouton est dans l'onglet
   **Événements de perte** de l'incident.
4. Sur la fiche d'un risque, l'onglet **Événements de perte** compare la cotation actuelle
   (résiduelle si elle est évaluée) à celle que suggèrent les faits : fréquence annuelle des pertes
   et quasi-accidents, plus grande perte comparée aux critères d'impact économique. Un encadré rouge
   signale un risque sous-estimé ; rien n'est modifié automatiquement.
5. Le cadre **Risques sous-estimés d'après l'historique des pertes** de la page, et la carte du même
   nom du tableau de bord, listent les risques à revoir.
6. Le même onglet donne la **perte annuelle attendue** du risque : nombre de pertes réelles par an
   sur trois ans multiplié par la perte moyenne par événement (vide sans perte sur la période). La
   colonne du même nom du registre des risques se trie et se filtre (par exemple « >10000 »), et
   la carte **Perte annuelle attendue par catégorie de risque** du tableau de bord en fait le total.

### Étape 116 : Revoir les accès à Portainer et à Kubernetes dans une campagne

Les plateformes de conteneurs ont leurs propres comptes et rôles, hors des profils GLPI. Avec le
plugin Inventaire Docker (0.20.0 ou plus récent), ils entrent dans la revue des accès.

1. Dans le plugin Inventaire Docker, lancez un import des connexions Portainer et Kubernetes, pour
   que la lecture soit récente.
2. Ouvrez la rubrique Accès et comptes > **Revues des accès**, puis lancez la campagne de l'entité. Les
   comptes Portainer et les sujets Kubernetes de ses entités sont copiés dans l'onglet
   **Comptes des plateformes de conteneurs**, chacun avec une suggestion : retirer (utilisateur GLPI
   désactivé) ou examiner (administrateur, personne sans utilisateur GLPI, accès à tous les
   environnements, écart grave).
3. En haut de l'onglet, vérifiez la date de dernière lecture de chaque plateforme : un avertissement
   signale une lecture de plus de 7 jours au lancement.
4. Pour chaque accès, cliquez sur **Garder** ou **Retirer** (un commentaire est demandé pour garder un
   compte que les règles proposent de retirer). Le plugin ne change rien sur les plateformes : suivez
   le lien **Agir sur la plateforme** pour retirer l'accès dans Portainer ou Kubernetes.
5. Sur la fiche des mesures A.5.18 et A.8.2, le cadre **Revue des comptes des plateformes de
   conteneurs** résume la dernière campagne (comptes revus, à revoir, à retirer) comme preuve.

### Étape 117 : Suivre NIS2 au Portugal (DL n.º 125/2025)

Pour une entité soumise au Regime Jurídico da Cibersegurança portugais (Decreto-Lei n.º 125/2025 et
Regulamento n.º 756/2026 du CNCS), le plugin tient un registre des 34 exigences de la loi, avec
leurs articles sources, leurs références du QNRCS et une correspondance indicative avec l'Annexe A
d'ISO 27001. Le catalogue a été proposé par le contributeur spyki77.

1. Dans la configuration du plugin, onglet **Référentiels**, famille **Réglementations
   européennes** : cochez **NIS2**, puis la déclinaison **Portugal (DL 125/2025)**, et cliquez sur
   **Sauvegarder**.
2. Plus bas dans le même onglet, cadre **NIS2 Portugal – DL 125/2025** : choisissez la catégorie de
   chaque entité GLPI concernée (entité essentielle, importante, ou entité publique pertinente du
   groupe A ou B), puis **Sauvegarder**. Le registre de l'entité est créé ; une sous-entité sans
   catégorie suit sa parente.
3. Ouvrez **Réglementations > Exigences NIS2 Portugal** : la synthèse par thème donne le taux de
   mise en œuvre, les échéances dépassées et les exigences sans responsable.
4. Ouvrez une exigence : indiquez son applicabilité (justification obligatoire si elle n'est pas
   pleinement applicable), son état, son responsable et son échéance, et joignez les preuves dans
   l'onglet **Documents**. Les mesures de l'Annexe A liées s'ouvrent depuis la fiche.
5. Exportez le registre en CSV ou en PDF pour le CNCS ou pour un auditeur. Dans **Réglementations >
   Évaluation par référentiel**, NIS2 Portugal a son propre score, calculé sur ces fiches.

Seul le texte publié au Diário da República fait foi ; les liens vers les textes officiels figurent
sur chaque fiche et sur la carte de la page Référentiels.

### Étape 118 : Regarder la posture externe d'un fournisseur

Avant de confier des données ou un service à un fournisseur, on peut voir en un clic ce que tout le
monde voit de lui depuis Internet, sans rien lui demander et sans rien tester d'intrusif :

1. Un administrateur active la fonction dans **Configuration > Plugins > GRC Manager**, onglet
   **Connecteurs**, bloc **Posture externe des fournisseurs** (elle est désactivée par défaut car
   elle interroge le DNS, le port 443 et le registre public RDAP). Il y choisit aussi combien de
   domaines la tâche automatique relit à chaque exécution.
2. Sur la fiche du fournisseur (**Gestion > Fournisseurs**), onglet **Sécurité**, le bloc
   **Posture externe** propose son domaine d'après son site web. Saisissez un nom de domaine seul,
   par exemple `example.com` (pas d'adresse complète), puis **Enregistrer** et **Vérifier
   maintenant**. Le même bloc est dans l'onglet **Posture externe** de chaque évaluation du
   fournisseur.
3. Le tableau montre SPF et DMARC (un fournisseur sans DMARC appliqué peut être usurpé par de faux
   e-mails, par exemple de fausses factures), le certificat de son site (reconnu, date
   d'expiration, protocole), la date d'expiration de son domaine et la présence de CAA. Chaque
   écart a une gravité et un conseil ; reprenez ceux qui comptent dans le questionnaire ou le plan
   de traitement du risque fournisseur.
4. La tâche automatique relit les domaines tous les 30 jours. Sur la fiche des mesures A.5.19 à
   A.5.22, le cadre de preuve résume le nombre de fournisseurs vérifiés et ceux qui ont un écart à
   corriger.

### Étape 119 : Tenir le registre des systèmes d'IA (règlement (UE) 2024/1689, ISO/IEC 42001)

Le registre recense les outils d'IA que vos équipes utilisent ou que vous fournissez, avec ce que
le règlement européen sur l'IA attend selon votre rôle et la catégorie de risque de chaque système.

1. Dans Configuration > Plugins > GRC Manager, onglet **Référentiels**, activez **AI Act** (ou
   ISO/IEC 42001) : le registre apparaît dans GRC > **Réglementations** > **Systèmes d'IA**.
2. Cliquez sur **Ajouter un système d'IA**. Exemple fictif : « Assistant de rédaction en ligne »,
   rôle **Déployeur**, catégorie **Risque minimal** avec sa justification (aucune décision sur des
   personnes), niveau de données maximal **Faible** (données confidentielles interdites), service
   Communication, statut **Approuvé**.
3. Reliez le système à son fournisseur, à son logiciel ou à son application de GLPI, au traitement
   du registre RGPD (son AIPD s'affiche en tête de fiche) et au risque du registre ; joignez les
   preuves dans l'onglet **Documents**.
4. Avec le référentiel AI Act activé, la fiche liste les articles qui s'appliquent, avec le lien vers
   le texte officiel sur EUR-Lex.
5. À l'échéance de la revue, un ticket est ouvert pour le responsable ; indiquez ensuite la date de
   la dernière revue sur la fiche. Les cartes **Systèmes d'IA par catégorie de risque** et
   **Systèmes d'IA non approuvés** s'ajoutent au tableau de bord.

### Étape 120 : Suivre les sous-traitants ultérieurs et évaluer les transferts hors EEE (RGPD)

Les données personnelles sortent souvent de l'Union par les sous-traitants de vos fournisseurs.
Il faut le droit « Protection des données personnelles » du profil.

1. Ouvrez la fiche d'un fournisseur (Gestion > Fournisseurs), onglet **Sécurité**, section
   **Sous-traitants ultérieurs**, puis **Ajouter un sous-traitant ultérieur** : nom, prestation,
   pays de traitement et de stockage, données concernées, autorisation prévue au contrat (générale
   ou spécifique), date à laquelle le fournisseur vous a informé et votre décision. Pour une chaîne,
   choisissez dans **Engagé par** le sous-traitant ultérieur qui fait lui-même appel à celui-ci.
2. Un pays hors EEE sans décision d'adéquation est signalé en orange, et la ligne porte l'alerte
   **Sous-traitant ultérieur hors EEE sans évaluation** avec le bouton **Évaluer le transfert**.
3. L'évaluation (GRC > Vie privée (RGPD) > **Transferts hors EEE**, ou l'onglet du même nom de la
   fiche du traitement) reprend le destinataire et le pays. Choisissez l'outil de transfert (par
   exemple les clauses contractuelles types de 2021 et leur module), décrivez la législation du
   pays et le risque d'accès par ses autorités, les mesures complémentaires (chiffrement avec clés
   conservées dans l'EEE...) et concluez. Sans date de revue, elle est fixée un an après
   l'évaluation. Joignez les clauses signées dans l'onglet **Documents** ; le bouton **Rapport PDF**
   produit le dossier à présenter.
4. Exemple fictif : « Hébergement de la messagerie : sous-traitant ultérieur de support hors EEE,
   clauses contractuelles types, chiffrement des sauvegardes, conclusion : acceptable avec mesures
   complémentaires, revue annuelle ».
5. Le cadre **Points à traiter** de la page liste les traitements qui déclarent un transfert hors UE
   sans évaluation, les sous-traitants ultérieurs à évaluer ou à examiner et les évaluations sans
   base juridique, défavorables ou à revoir. Le cadre **Décisions d'adéquation** donne la liste
   vérifiée à la date indiquée, avec le lien vers la page officielle de la Commission européenne :
   confirmez-y toujours avant de conclure.

### Étape 121 : Un ticket par CVE, et vérifier une CVE annoncée (mesure A.8.8)

Les tickets automatiques des vulnérabilités du parc regroupent par défaut les CVE d'un même
logiciel. Une équipe qui traite chaque vulnérabilité à part peut choisir un ticket par CVE, et
vérifier à la demande si une CVE annoncée touche le parc.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**. Dans **Tickets des
   vulnérabilités du parc**, choisissez **Regrouper les tickets** : **Par logiciel** (par défaut)
   ou **Par vulnérabilité (CVE)**, puis enregistrez. Les seuils et le plafond par passage restent
   les mêmes.
2. Par CVE, chaque couple CVE et logiciel au-delà des seuils reçoit son ticket, par exemple
   « CVE-2099-10001 (CVSS 9.8, KEV) : Exemple Demo Reader, 3 machine(s) », avec les seules
   machines touchées par cette CVE. Une CVE déjà signalée dans le ticket ouvert de son logiciel ne
   reçoit pas de second ticket, et les tickets ouverts gardent leurs suivis quand le regroupement
   change.
3. Ouvrez Sécurité technique > **Vulnérabilités du parc**. Dans la carte **Vérifier une CVE**,
   saisissez jusqu'à 5 identifiants, par exemple « CVE-2099-10001, CVE-2099-10002 », puis cliquez
   sur **Vérifier**.
4. Pour chaque CVE, la carte montre le score CVSS, l'EPSS, le badge KEV, la description et les
   liens de correctif, puis les logiciels du parc touchés avec leurs versions et leur nombre de
   machines. Si l'enrichissement NVD est activé et que la fiche manque, elle est lue à ce moment.
5. Sur la ligne d'un logiciel, le numéro du ticket ouvert s'affiche s'il existe (ticket de la CVE,
   ou ticket du logiciel qui la signale déjà). Sinon, cliquez sur **Créer le ticket de cette CVE**,
   même sous les seuils : le ticket ne lie que vos machines, et la tâche planifiée le suit ensuite
   comme les autres.
6. Une CVE que la vérification du parc ne liste pas encore n'a pas de bouton : la carte montre
   alors, pour information, les actifs que le rapprochement de l'inventaire désigne.
7. Sans logiciel ni actif touché, la conclusion dépend des données (issue #1492). « Aucun de vos
   logiciels surveillés n'est touché » (en vert) n'apparaît que si l'on connaît des versions
   touchées pour la CVE, dans NVD ou dans l'enregistrement de l'éditeur. Sinon, un message orange
   indique « CVE connue, sans versions touchées pour l'instant » ou « CVE absente des données » :
   revérifiez plus tard ou consultez l'avis de l'éditeur. « 0 CVE » ne veut pas dire « sûr ».

### Étape 122 : Importer les résultats de Lynis et les déposer dans un dossier surveillé (mesure A.8.9)

Lynis (CISOfy, logiciel libre) audite la configuration d'une machine Linux ou Unix. La page de la
conformité de configuration lit ses résultats comme ceux d'OpenSCAP (49) :
elle ne lance aucune analyse et ne modifie rien sur les machines.

1. Sur la machine, lancez `lynis audit system --quiet`. Lynis écrit le rapport
   `/var/log/lynis-report.dat` et le journal `/var/log/lynis.log` ; l'un ou l'autre s'importe.
2. Ouvrez Sécurité technique > **Conformité de configuration**. Dans **Importer des résultats
   d'analyse (OpenSCAP, Lynis)**, choisissez le fichier et cliquez sur **Importer**. Un fichier
   d'exemple Lynis fictif est téléchargeable. Le format est reconnu d'après le contenu du fichier.
3. Chaque avertissement de Lynis devient une règle de gravité haute, chaque suggestion une règle de
   gravité basse. Le taux est la part des tests exécutés sans constat ; l'indice de durcissement de
   Lynis s'affiche comme score de l'outil dans le détail de l'analyse.
4. Pour importer sans passer par le navigateur, ouvrez Configuration > Plugins > GRC Manager, onglet
   **Connecteurs**, bloc **Conformité de configuration : dossier surveillé**. Indiquez un dossier
   relatif au dossier des fichiers de GLPI (par exemple `_plugins/grcmanager/configscan`), cochez
   **Importer automatiquement toutes les heures** et enregistrez : l'action automatique
   `configscanimport`, désactivée par défaut, est alors activée. Il faut le droit de modifier le
   plugin et la configuration de GLPI.
5. Déposez les fichiers dans ce dossier (copie planifiée depuis les machines, partage...). Chaque
   fichier lu est rangé dans `imported` ou `rejected`. Le bouton **Importer le dossier maintenant**
   fait un passage tout de suite. Les résultats sans ordinateur du même nom vont dans l'entité racine,
   à rattacher sur la page.
6. Au tableau de bord, ajoutez la carte **Ordinateurs avec une règle de configuration de gravité
   haute en échec** : un clic ouvre la liste réduite à ces ordinateurs.

CIS-CAT : les rapports ARF de CIS-CAT Pro suivent le format SCAP standard lu par la page, mais aucun
fichier CIS-CAT réel n'a été vérifié ; les exports CSV et JSON de CIS-CAT ne sont pas lus.

### Étape 123 : Disponibilité mesurée par la supervision et actifs critiques non supervisés (A.8.16, A.5.30)

Pour montrer à l'auditeur la disponibilité réelle de vos serveurs, GRC Manager lit la mesure de
votre outil de supervision au lieu de la déduire des seuls problèmes graves.

1. Avec **Zabbix**, ajoutez à chaque hôte à suivre le modèle **ICMP Ping** (élément `icmpping`) ou
   un modèle d'agent (élément `agent.ping`). Donnez au rôle de l'utilisateur du jeton les méthodes
   `item.get`, `trend.get` et `history.get`. Zabbix garde les tendances horaires un an par défaut :
   la mesure couvre toute la période choisie dès que les éléments existent depuis assez longtemps.
2. Dans Parc > **Sécurité du parc**, groupe **Supervision**, onglet **Supervision (NMS)**, cliquez sur
   **Lire maintenant**. La dernière lecture indique « Disponibilité mesurée pour N hôte(s) ».
3. Dans la liste des actifs, la colonne **Disponibilité** dit d'où vient le chiffre : **Ping ICMP**
   ou **Ping de l'agent** (mesuré par Zabbix sur les heures complètes de la période), ou **Estimée
   d'après les problèmes** (part du temps sans problème de gravité haute) pour un hôte sans ces
   éléments. Un actif suivi par plusieurs hôtes prend la plus basse. Les hôtes non rapprochés
   d'un actif affichent aussi leur disponibilité mesurée.
4. Avec un outil qui ne fournit pas cette mesure (ManageEngine OpManager, LibreNMS ou Paessler PRTG aujourd'hui), la page
   l'indique et garde la disponibilité estimée d'après les problèmes.
5. Ajoutez la carte **Actifs critiques non supervisés (NMS)** au tableau de bord : elle mène à la page
   de la supervision. Dans GRC > Tableau de bord > **Préparation à la certification**, l'étape de la
   déclaration d'applicabilité affiche le constat « Supervision (NMS) : N actif(s) critique(s) sur M
   non supervisé(s) ».
6. L'indicateur de risque « Problèmes ouverts de gravité haute (NMS) » ne compte plus que les
   problèmes des actifs rapprochés du périmètre : un hôte inconnu de GLPI ne le fausse plus.

### Étape 124 : Chiffrer l'exposition financière des risques (exigences 6.1.2 et 6.1.3)

La matrice probabilité x impact ne dit pas combien un risque peut coûter. L'estimation financière,
facultative, traduit un risque en perte annuelle estimée, avant et après traitement, et compare le
coût des actions de traitement à la perte qu'elles évitent. Elle ne change pas la cotation du
risque.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Estimation financière des
   risques**, cochez **Activer l'estimation financière des risques** et vérifiez la devise (code à
   trois lettres, EUR par défaut). Les montants s'affichent au format des nombres de GLPI.
2. Ouvrez un risque, onglet **Estimation financière**. Dans la colonne **Avant traitement**,
   indiquez combien de fois par an l'événement redouté peut survenir (0,5 = une fois tous les deux
   ans) et ce qu'il coûterait à chaque fois : perte minimale, probable et maximale. Seules la
   fréquence et la perte probable sont obligatoires.
3. Dans la colonne **Après traitement**, indiquez ce qui change une fois le plan de traitement
   réalisé (souvent la fréquence) ; une case vide reprend la valeur d'avant traitement. Enregistrez.
4. Le cadre du haut donne la **perte annuelle estimée** avant et après traitement et la **perte
   évitée**. Le cadre **Repères** rappelle, à part, la perte annuelle attendue d'après les
   événements de perte réellement enregistrés (étape 115) et l'impact
   financier noté dans le BIA des processus menacés : si les pertes réelles dépassent l'estimation
   après traitement, revoyez l'estimation.
5. Sous **Retour sur investissement des actions de traitement**, donnez le coût de chaque action
   sur sa première année et la part de la réduction qu'elle apporte (les parts d'un risque font
   100 % au plus). Le plugin affiche la perte évitée par an, le retour sur investissement et le
   délai de rentabilisation de chaque action, puis du plan entier.
6. **Comment est-ce calculé ?**, en bas de l'onglet : perte par événement = (minimum + 4 x probable
   + maximum) / 6 (estimation PERT à trois points), perte annuelle = fréquence x perte par
   événement (découpage de la méthode FAIR), retour sur investissement = (perte évitée - coût) /
   coût (ROSI de l'ENISA).
7. Le registre des risques a deux colonnes triables, **Perte annuelle estimée avant traitement** et
   **après traitement**. Les cartes **Exposition annuelle estimée par catégorie de risque** (avant
   et après traitement) du tableau de bord et la dernière page du registre des risques en PDF font
   le total par catégorie des risques non clos.

### Étape 125 : Répondre aux questionnaires de sécurité de vos clients

Vos clients vous envoient des questionnaires de sécurité qui se ressemblent. La bibliothèque garde
une réponse validée par sujet, reliée à vos mesures, politiques et preuves, et la propose pour
chaque question d'un nouveau questionnaire.

1. Ouvrez GRC > **Politiques et procédures** > **Réponses aux questionnaires**, puis **Ajouter une
   réponse**. Exemple fictif : sujet « Chiffrement des données au repos », question type « Les
   données des clients sont-elles chiffrées au repos ? », texte de la réponse, mots-clés
   « chiffrement, au repos, AES ».
2. Reliez la réponse aux mesures de la SoA, aux politiques et aux preuves qui l'appuient, puis
   passez son statut à **Validée** : la personne, la date et la prochaine revue sont notées.
   Modifier le texte crée une nouvelle version (onglet **Versions**) à valider de nouveau.
3. Une preuve expirée (liée à la réponse, ou à une mesure ou une politique liée) est signalée sur la
   fiche et dans l'encadré **Réponses à vérifier** : renouvelez-la avant de répondre.
4. Cliquez sur **Questionnaires clients**, puis **Ajouter un questionnaire client** : nom, type de
   client (un fournisseur ou une entité de GLPI) et dates.
5. Dans l'onglet **Questions**, importez le fichier du client enregistré en CSV depuis votre
   tableur ; vérifiez les colonnes reconnues dans l'aperçu, puis importez. Une nouvelle version du
   fichier met les questions à jour sans doublon.
6. Cliquez sur **Répondre aux questions** : pour chaque question, les réponses validées dont les
   mots correspondent sont proposées, la meilleure d'abord. Choisissez-en une (son texte est repris)
   ou écrivez la vôtre, complétez au besoin et enregistrez chaque page.
7. Cliquez sur **Exporter le questionnaire rempli (CSV)** et envoyez le fichier à votre client. La
   fiche du fournisseur ou de l'entité garde l'historique de ses questionnaires.

### Étape 126 : Voir sa surface d'attaque externe sans rien balayer

Ce que l'organisation publie sur Internet n'est pas toujours dans l'inventaire : un site de test
oublié, une ancienne application, un service ouvert par un prestataire. Les certificats TLS sont
inscrits dans des journaux publics (transparence des certificats) : on y retrouve les noms publiés,
sans contacter aucun de vos serveurs.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
   **Surface d'attaque externe**. Il active le module (désactivé par défaut ; l'onglet n'apparaît
   qu'ensuite), puis ajoute les
   domaines de l'organisation, par exemple `example.org`, et active ceux à rechercher. Seul le nom de
   domaine est envoyé au service public crt.sh.
2. Dans **Parc > Sécurité du parc**, groupe **Sauvegardes et réseau**, onglet **Surface d'attaque
   externe**, cliquez sur **Rechercher maintenant** à côté d'un domaine. Le service public est parfois
   lent ou indisponible : le message le dit, réessayez plus tard. La tâche automatique refait la
   recherche chaque semaine, dans la limite du nombre de domaines réglé.
3. Chaque nom trouvé porte un badge : **Inconnu de l'inventaire** (rien dans GLPI ne lui correspond),
   **Publication non déclarée** (l'actif existe, mais aucun flux « publié sur Internet » de la matrice
   des flux), **Connu et déclaré**, ou **Revu**. La colonne **Dans l'inventaire** montre ce qui a été
   rapproché : ordinateur, application, enregistrement de domaine, certificat, route Traefik de
   l'Inventaire Docker, sonde Uptime Kuma.
4. Pour un nom inconnu, cliquez sur **Déclarer l'application** ou **Déclarer la publication**, ou
   marquez-le **comme revu** avec une raison (site retiré, environnement de test). Rien n'est créé ni
   modifié automatiquement.
5. Facultatif : si l'équipe a déjà un export **Shodan** (fichier `.json` ou `.json.gz` du site web ou
   de la commande `shodan download`) ou **Censys** (enregistrements d'hôtes JSON), importez-le en bas
   de la page. GLPI n'interroge jamais ces services. Les services exposés sont rapprochés des
   adresses IP de l'inventaire ; une adresse inconnue est signalée. Réimporter le même fichier met à
   jour les mêmes lignes.
6. Sur la fiche des mesures A.5.9, A.8.20 et A.8.22, le cadre de preuve résume les noms publiés et
   ceux qui restent inconnus de l'inventaire.

### Étape 127 : Suivre la sécurité de vos comptes cloud avec Prowler ou ScoutSuite

Prowler et ScoutSuite sont deux outils libres qui relisent la configuration de vos comptes AWS,
Azure ou Google Cloud et signalent ce qui s'écarte des bonnes pratiques (CIS, ISO/IEC 27001). GRC
Manager ne se connecte jamais à vos comptes : vous lancez l'outil vous-même et vous importez son
rapport.

1. Lancez l'outil avec un compte en lecture seule, par exemple `prowler aws -M json-ocsf` (le
   fichier `*.ocsf.json` est dans le dossier `output`) ou `scout aws` (le fichier
   `scoutsuite-report/scoutsuite-results/scoutsuite_results_*.js`).
2. Ouvrez **Parc > Sécurité du parc**, groupe **Durcissement**, onglet **Sécurité du cloud
   public**. Dans **Importer un rapport cloud**, choisissez le fichier puis **Importer**. Pour
   essayer sans compte cloud, le lien **Télécharger un fichier d'exemple** donne un rapport fictif.
3. Le tableau **Constats ouverts par compte et par service** montre où sont les écarts. Les
   badges de gravité vont de Critique (rouge) à Information ; chaque constat indique s'il est
   **Nouveau** au dernier rapport ou **Toujours présent**.
4. Dans **Comptes cloud**, liez chaque compte à son fournisseur du registre (le plugin en propose
   un d'après le nom : vérifiez-le) puis **Relier**. La fiche du fournisseur, onglet **Sécurité**,
   montre alors les constats ouverts de ses comptes.
5. Cliquez sur un constat pour voir le détail, la correction conseillée par l'outil et ses
   références. **Proposer une non-conformité** ou **Proposer une action de traitement** (sur un
   risque choisi) crée la fiche, que vous complétez avec un responsable et une échéance.
6. Après la correction, relancez l'outil et importez le nouveau rapport : les constats disparus
   sont marqués **Corrigé**. Les mesures A.5.23 et A.8.9 affichent ces résultats comme preuve.

### Étape 128 : Moins de faux positifs : correctifs Debian et Ubuntu, enregistrements CVE (mesure A.8.8)

NVD décrit les vulnérabilités par le numéro de version d'origine des logiciels. Deux sources
publiques corrigent ses résultats : les correctifs des distributions Debian et Ubuntu, et les
enregistrements CVE publiés par l'organisme qui a attribué la CVE (CNA). Il faut l'enrichissement
NVD activé et le droit « Registres sensibles » du plugin.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, bloc **Sources qui affinent les
   vulnérabilités du parc**. Les deux interrupteurs sont activés par défaut. Rien de l'inventaire
   n'est envoyé : les enregistrements sont téléchargés puis comparés sur le serveur GLPI.
2. La tâche automatique « parkvulnerabilitysync » lit, pour chaque CVE déjà trouvée dans le parc,
   la version corrigée par Debian (Debian 12, 13...) et par Ubuntu (22.04, 24.04...). Les versions
   sont comparées comme dpkg : `3.0.15-1~deb12u1` est plus récente que `3.0.14-1~deb12u2`.
3. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**. Une CVE corrigée par le paquet
   installé sur toutes les machines concernées n'est plus comptée : elle apparaît dans le cadre
   **Écartées : corrigées par la distribution Linux**, avec la raison, par exemple « Corrigée par
   Debian 12 dans 3.0.15-1~deb12u1 ». Si une seule machine tourne sous un autre système, ou si la
   distribution n'a pas encore publié de correctif, la CVE reste signalée.
4. Pour 7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk et
   curl, une CVE que NVD n'a pas encore analysée est lue dans l'enregistrement CVE (versions
   touchées du CNA, ou de la CISA). Elle porte le badge **Enregistrement CVE** ; le badge ouvre
   l'enregistrement sur cve.org. Une version écrite en texte libre (« 2.6.9 and earlier ») n'est
   jamais interprétée : la CVE n'est alors pas signalée sur cette base.

### Étape 129 : Décrire les données métier utilisées par vos processus

Un processus métier a besoin d'applications et de serveurs, mais surtout de **données** : le fichier
clients, la paie, les plans de fabrication. GRC Manager les décrit à part, pour les retrouver dans
le BIA, dans la cartographie et dans l'analyse de risques sans les confondre avec un serveur.

1. Ouvrez **Assistance > Crise et continuité**, onglet **Analyse d'impact sur l'activité (BIA)**,
   puis **Données métier** et **Ajouter**. Donnez un nom (par exemple « Fichier clients »), un responsable, la confidentialité, l'intégrité et la
   disponibilité, et le **RPO** : la perte de données maximale admissible. Indiquez si la donnée
   contient des données personnelles.
2. Onglet **Processus métier** de la donnée : choisissez chaque processus qui l'utilise et son
   usage (**La crée**, **La modifie** ou **La lit**). Vous pouvez faire la même chose depuis le
   processus, onglet **Données métier**. Un processus qui crée ou modifie la donnée lui impose son
   RPO : un écart est signalé si celui de la donnée est moins exigeant.
3. Onglet **Stockage et traitement** : ajoutez l'application, la base de données, le serveur ou le
   fournisseur qui la stocke (**La stocke**) ou qui la traite (**La traite**). Un élément qui
   stocke la donnée sans pouvoir la restaurer assez récente (son RPO, sur son onglet
   **Classification C/I/D**) est signalé en orange.
4. Onglet **Cartographie du SI** de la donnée, ou page **Cartographie du SI** : la donnée a sa
   propre couche **Données métier**, entre les applications et les processus. Partez d'une donnée
   pour voir les processus qui l'utilisent, ou de ce qui la stocke.
5. Dans le **registre des risques**, ouvrez un risque (par exemple « Vol du fichier clients ») et
   choisissez la donnée dans **Données métier liées**. Le risque apparaît dans l'onglet **Risques**
   de la donnée.
6. Une donnée qui contient des données personnelles est utilisée par un traitement du **registre
   des traitements** (RGPD) : ouvrez l'onglet **Usages (EBIOS RM, traitements)** de la donnée,
   section **Registre des activités de traitement**, et choisissez le traitement, puis **Relier**. Le lien se voit aussi sur la fiche du traitement,
   dans la liste **Données métier**, où vous pouvez le choisir de la même façon. Si la donnée
   n'est pas encore marquée **Contient des données personnelles**, l'onglet le signale et propose
   de la marquer d'un clic.
7. Dans une **étude EBIOS RM** (**Analyses de risques > Études EBIOS RM**), onglet **Atelier 1 :
   socle de sécurité**, chaque valeur métier a une partie **Données métier** : choisissez les
   données qu'elle recouvre, puis **Relier**. L'onglet **Usages (EBIOS RM, traitements)** de la donnée
   liste alors, dans sa section **Études EBIOS RM**, les études et les valeurs métier qui la citent.
   Le rapport PDF de l'étude (bouton de l'atelier 1) cite, pour chaque valeur métier, ses données
   métier avec leur classification C/I/D et l'indication « données personnelles » ; une donnée que
   le lecteur ne peut pas consulter y est seulement comptée.

### Étape 130 : Lire Graylog, Elastic / OpenSearch et Splunk sans fichier CSV

Suite de 48 : au lieu d'exporter la liste des hôtes de chaque
plateforme de journaux, GLPI peut la lire lui-même, en lecture seule et seulement quand vous
cliquez.

1. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Lire directement les
   plateformes de journaux**, remplissez pour chaque plateforme utilisée l'adresse du serveur (nom ou
   adresse IP, puis le port) et le secret : jeton d'accès de Graylog, clé d'API d'Elastic ou compte
   et mot de passe d'OpenSearch, jeton d'authentification de Splunk. Donnez à ce compte seulement le
   droit de rechercher dans les journaux. Le secret est chiffré et n'est jamais réaffiché.
2. Pour Elastic ou OpenSearch, indiquez les index (par exemple `logs-*,filebeat-*`) et le champ de
   l'hôte (`host.name` par défaut) ; pour Splunk, les index lus par la recherche
   `| metadata type=hosts`. Cliquez sur **Tester la connexion** : le message donne le nombre d'hôtes
   vus, rien n'est enregistré.
3. Ouvrez Parc > Sécurité du parc > **Couverture de la journalisation**. Dans **Sources de
   journaux**, cliquez sur **Lire maintenant depuis Graylog** (ou la plateforme voulue). Le résultat
   remplace l'import de cette plateforme dans l'entité courante, avec le badge **Lu par API**. Une
   lecture en échec ne remplace rien : l'import précédent reste et la page affiche l'erreur.
4. Un hôte connu sans date (agent Wazuh actif quand le plugin Wazuh ne donne pas le dernier
   contact, export sans colonne de date) est compté comme émetteur, avec le badge **Date inconnue**.
5. Le tableau de bord propose la carte **Actifs critiques sans journalisation**, et la préparation à
   la certification signale les actifs critiques qui n'envoient pas leurs journaux ainsi que les
   plateformes dont la conservation est plus courte que la politique.

### Étape 131 : Statut des versions installées : à jour, à mettre à jour, action requise (mesure A.8.8)

Chaque version installée d'un logiciel surveillé est comparée à une version de référence, avec la
raison du statut sur chaque ligne. Il faut le droit « Registres sensibles » du plugin.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, bloc **Statut des versions
   installées**. L'interrupteur des versions des éditeurs est activé par défaut ; il sert si
   l'enrichissement NVD est activé. Le **délai de déploiement** vaut 7 jours (de 0 à 90).
2. Une fois par jour, la tâche automatique « parkvulnerabilitysync » lit la version stable de Chrome
   déployée pour tous les utilisateurs (API VersionHistory de Google) et la version stable d'Edge
   (liste de mises à jour de Microsoft), pour Windows, macOS et Linux. Une réponse inattendue, ou
   une liste dont la dernière publication date de plus de 45 jours, est ignorée : le bloc l'indique
   à côté de la date de la dernière lecture. Rien de l'inventaire n'est envoyé.
3. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**, cadre **Statut des versions
   installées**. La colonne **Pourquoi** explique chaque statut :
   - Chrome ou Edge plus ancien que la version publiée pour la plateforme des machines : « à mettre
     à jour » jusqu'à la fin du délai, puis « action requise » ;
   - pas de délai si une CVE exploitée (CISA KEV) ou une CVE de score CVSS 7 ou plus touche cette
     version exacte : « action requise » tout de suite ;
   - autres logiciels : comparés à la version la plus récente trouvée dans GLPI. Une version plus
     ancienne est « à mettre à jour », jamais « action requise », car cette référence ne dit pas si
     l'éditeur a publié un correctif ;
   - « inconnu » quand il n'y a pas de référence, ou quand le numéro de version ne se compare pas
     (par exemple un paquet Debian `1:2.3-1~deb12u1`).

### Étape 132 : Inventaire Ansible des postes à mettre à jour (mesure A.8.8)

Pour enchaîner sur le correctif, la page des vulnérabilités du parc fournit la liste des
ordinateurs à mettre à jour sous la forme d'un inventaire Ansible. Il faut le droit de lecture des
ordinateurs.

1. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**, cadre **Statut des versions
   installées**. Le bouton **Inventaire Ansible** apparaît quand au moins une version est « à mettre
   à jour » ou en « action requise ».
2. Le fichier téléchargé suit le format INI de la documentation d'Ansible : une section par
   logiciel, par exemple `[grc_update_google_chrome_12]`, avec un ordinateur par ligne, puis le
   groupe parent `[grc_updates:children]`.
3. Seul le nom GLPI de l'ordinateur est écrit, sans adresse ni variable. Un ordinateur dont le nom
   n'est pas un nom d'hôte valide (espace, accent, souligné) est laissé de côté : corrigez son nom
   dans GLPI pour qu'il apparaisse.
4. L'export tient compte de vos entités et il est inscrit au journal d'audit du plugin.
5. Exemple : `ansible-playbook -i inventaire-ansible-mises-a-jour.ini -l grc_update_google_chrome_12
   mise-a-jour.yml`.

### Étape 133 : Homologuer un système d'information (RGS, PSSIE)

L'homologation est la décision, prise par un responsable (l'autorité d'homologation), de mettre un
système en service en connaissance de ses risques résiduels. Le dossier réutilise ce que vous avez
déjà saisi : étude EBIOS RM, risques, mesures et dérogations.

1. Ouvrez l'application concernée dans Gestion > Applications, onglet **Homologation**, puis
   **Nouveau dossier d'homologation**. Exemple fictif : « Homologation du portail des services en
   ligne », référentiel **RGS**, périmètre décrit (usagers, hébergement, interconnexions).
2. Choisissez l'étude EBIOS RM du système et, au besoin, le processus métier qu'il soutient et
   d'autres risques du registre ; ajoutez les dérogations qui le concernent. Indiquez le
   responsable du dossier et l'autorité d'homologation (par exemple la directrice générale).
3. Vérifiez l'onglet **Contenu du dossier** (risques, mesures de l'Annexe A, risques résiduels
   acceptés, dérogations) et téléchargez le dossier en PDF.
4. Dans l'onglet **Décision**, cliquez sur **Soumettre le dossier** : le PDF est figé dans
   l'onglet Documents avec son empreinte SHA-256.
5. L'autorité ouvre le dossier avec son propre compte, onglet **Décision**, et signe : homologation
   pour 36 mois, par exemple, avec ses réserves. Une décision signée sur papier s'enregistre aussi,
   une fois le document signé joint.
6. La liste GRC > **Réglementations** > **Homologations de sécurité** montre les systèmes
   homologués, en attente, bientôt échus et expirés ; un ticket de renouvellement est ouvert avant
   l'échéance (délai réglable dans Configuration > Plugins > GRC Manager, onglet **Mesures, audits
   et preuves**).

### Étape 134 : Partager une page de confiance avec vos clients (clause 4.2, A.5.14)

Vos clients posent souvent les mêmes questions : êtes-vous certifiés, quelles mesures appliquez-vous,
pouvons-nous lire votre politique ? La page de confiance leur répond sur une page servie par GLPI,
avec seulement ce que vous choisissez de montrer. Elle est désactivée tant qu'un administrateur ne
l'a pas ouverte.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Général**, bloc
   **Page de confiance** : il coche **Servir la page de confiance**, indique l'**adresse publique de
   GLPI** (celle que vos clients atteignent), le **nom affiché** (par exemple celui de votre
   organisation) et la durée par défaut des liens d'accès, puis enregistre.
2. Ouvrez **GRC > Organisation du SMSI > Page de confiance**. Dans **Ajouter un élément**, ajoutez
   un certificat (organisme, date de fin de validité, fichier), le résumé de la déclaration
   d'applicabilité, une politique approuvée, une réponse validée de la bibliothèque des
   questionnaires ou un document.
3. Chaque élément est ajouté **non publié** et **réservé sous accord de confidentialité**. Choisissez
   **Rendre public** seulement pour ce que tout le monde peut lire, puis cliquez sur **Publier**.
4. Ouvrez l'adresse affichée en haut de la page dans une fenêtre de navigation privée : vous voyez la
   page comme un visiteur. Les éléments réservés n'y sont que nommés.
5. Quand un client a signé un accord de confidentialité, créez-lui un **lien d'accès** (destinataire,
   référence de l'accord, durée) et copiez le lien aussitôt : il n'est montré qu'une fois. Avec ce
   lien, il ouvre et télécharge les éléments réservés de votre entité.
6. Révoquez le lien quand il n'est plus utile. Le tableau **Consultations avec un lien d'accès**
   montre qui a ouvert la page et téléchargé quoi ; le journal d'audit sécurité garde aussi
   l'adresse IP.

Une politique qui n'est plus approuvée, une réponse retirée de la bibliothèque ou un certificat
expiré disparaît seul de la page : vous n'avez rien à retirer à la main.

### Étape 135 : Suivre le règlement d'exécution NIS2 (UE) 2024/2690

Un hébergeur, un infogéreur, un fournisseur de nuage, de centre de données, de DNS ou de services de
confiance relève, en plus de la directive NIS2, du règlement d'exécution (UE) 2024/2690 : il détaille
thème par thème les mesures de l'article 21 et fixe les seuils d'un incident important. Ce
référentiel est désactivé par défaut.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, ouvrez la famille
   **Réglementations européennes**, cochez **NIS2 – règlement d’exécution (UE) 2024/2690** puis
   cliquez sur **Sauvegarder**.
2. Ouvrez la page **Référentiels** (rubrique des mesures) : une carte liste les 49 points de
   l'annexe, rangés selon ses 13 thèmes, avec leur intitulé officiel, un résumé et l'article NIS2
   correspondant. Chaque mesure de l'Annexe A reliée est suivie, entre parenthèses, du point de
   l'annexe qui la justifie (par exemple `A.8.5 (11.7.1)`). Le champ **Filtrer** retrouve un point
   (`6.10`, `11.7`...).
3. Sur la fiche d'une mesure de l'Annexe A, un badge « 2024/2690 11.7 » indique les points qu'elle
   couvre ; le taux du référentiel apparaît dans l'**Évaluation par référentiel** et au tableau de
   bord.
4. Sur un incident de sécurité, cadre **Notifications réglementaires**, dépliez **Incident
   important ?** : les critères des articles 3 à 14 (seuils communs, incidents récurrents, puis par
   type d'entité) aident à décider s'il faut cocher **Soumis à NIS2**. Rien n'est calculé
   automatiquement.

Pour masquer le référentiel, décochez-le au même endroit : sa carte, ses badges, son taux et les
critères d'incident disparaissent. La correspondance avec l'Annexe A est indicative, établie par le
projet : relisez-la avec votre auditeur. Seule la version publiée au Journal officiel fait foi.

### Étape 136 : Simuler les pertes annuelles (méthode de Monte-Carlo, exigences 6.1.2 et 6.1.3)

La perte annuelle attendue est une moyenne : elle ne dit pas ce que coûterait une mauvaise année. La
simulation tire au sort des milliers d'années possibles à partir de l'estimation financière des
risques (étape 124) ou, à défaut, de leurs pertes réelles des
trois dernières années (étape 115).

1. Facultatif : dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Simulation de
   Monte-Carlo des pertes**, réglez le nombre d'**années simulées** (10 000 par défaut) et la
   **graine des tirages aléatoires**. Une même graine redonne les mêmes chiffres pour les mêmes
   données.
2. Ouvrez GRC & Conformité > **Analyses de risques** > **Pertes financières** > **Simulation des pertes**. Le cadre **Comment fonctionne
   la simulation ?** résume la méthode en langage simple.
3. Cliquez sur **Lancer la simulation** (il faut pouvoir modifier le registre des risques). Le calcul
   prend quelques secondes ; son résultat est gardé et la page l'affiche ensuite sans recalculer. Un
   bandeau signale quand des risques ou des pertes ont changé depuis : relancez-la.
4. Le cadre **Tous les risques simulés** donne, avant et après traitement, l'année moyenne, une année
   sur deux (P50), une mauvaise année (P90, une sur dix), une très mauvaise (P95) et une année extrême
   (P99), ainsi que la réduction apportée par les plans de traitement.
5. La **courbe de dépassement de perte** se lit ainsi : un point (X, Y) signifie que la perte de
   l'année dépasse X avec une probabilité de Y %. La liste au-dessus affiche la courbe d'un seul
   risque.
6. Le tableau **Par risque** donne l'origine des données de chaque risque (estimation financière ou
   historique des pertes), sa fréquence, et ses pertes avant et après traitement. Un risque sans
   valeurs après traitement garde sa perte : complétez la colonne **Après traitement** de son
   estimation financière.

### Étape 137 : Décrire les VPN et leur cryptographie dans la matrice des flux

Suite de 17 : la matrice des flux décrit aussi les VPN
(tunnels site à site, tunnels vers un partenaire, accès à distance des nomades) et compare leurs
algorithmes à une politique de cryptographie.

1. Un administrateur vérifie la politique dans Configuration > Plugins > GRC Manager, onglet
   **Parc**, bloc **Politique de cryptographie des VPN**. Les valeurs par défaut reprennent les
   recommandations publiques de l'ANSSI pour IPsec et TLS (liens dans le bloc) : AES-128 ou
   AES-256, SHA-2, groupes Diffie-Hellman d'au moins 2048 bits ou courbes elliptiques d'au moins
   256 bits, IKEv2, TLS 1.2 et 1.3, renouvellement des clés de la phase 2 toutes les heures.
   Adaptez-les si besoin ; **Revenir aux valeurs de l'ANSSI** les remet.
2. Ouvrez Parc > Sécurité du parc > **Matrice des flux** et créez un flux de type **VPN d'accès à
   distance** : population (groupe GLPI), authentification, et **Authentification multifacteur
   (MFA)** à **Oui** si un second facteur est exigé de chaque utilisateur.
3. Sur la fiche d'un tunnel ou d'un VPN d'accès à distance, remplissez le bloc **VPN** :
   technologie, version d'IKE, chiffrement, intégrité, groupes Diffie-Hellman, PFS et durées de vie
   pour IPsec ; versions et suites TLS pour OpenVPN et les VPN SSL. WireGuard n'a aucun paramètre à
   choisir.
4. Une sauvegarde pfSense importée remplit ces paramètres pour chaque tunnel IPsec et crée un VPN
   d'accès à distance pour les clients nomades ; la MFA reste à déclarer sur la fiche.
5. Les écarts apparaissent dans la colonne **Contrôles** : **VPN utilisateur sans MFA**, **Clé
   partagée sur un VPN d'accès à distance**, **Algorithme VPN faible ou obsolète**, **Paramètre VPN
   hors de la politique de cryptographie**, **IKEv1 en mode agressif**, **Sans confidentialité
   persistante (PFS)**, **Durée de vie des clés VPN trop longue**. Rien n'est modifié sur les
   équipements : corrigez la configuration, puis la fiche.
6. La fiche des mesures A.8.24 et A.8.21 (GRC > Mesures de sécurité (SoA)) affiche le cadre **Cryptographie des
   VPN**, preuve à présenter à l'auditeur.

### Étape 138 : Faire passer un quiz tiré au hasard et répéter une formation chaque année (clauses 7.2, 7.3, A.6.3)

La sensibilisation à la sécurité doit être suivie et renouvelée. Une banque de questions donne à
chaque participant son propre quiz, et un programme par cycles recrée l'obligation chaque année en
gardant la trace des années précédentes.

1. Ouvrez **GRC > Personnel et sensibilisation > Formations** et la fiche de votre formation principale (par
   exemple « Sensibilisation sécurité »). Ajoutez les participants concernés sur l'onglet principal.
2. Onglet **Banque de questions** : dans **Ajouter une question**, écrivez la question, un thème
   facultatif (« Mots de passe », « Hameçonnage »...), les réponses proposées, une par ligne, et le
   numéro de la bonne réponse. Ajoutez plus de questions que vous n'en voulez par participant.
3. Dans **Tirage des questions**, indiquez le nombre de **questions par participant** et cochez
   **Répartir les questions entre les thèmes** si chacun doit être interrogé sur chaque thème.
4. Onglet **Sessions**, bloc **Programme et cycles** : indiquez **Répéter tous les (mois)** (12 pour
   une fois par an, 0 pour un programme unique) et le **délai pour le faire**. Laissez les relances
   vides pour reprendre les valeurs par défaut, réglées par un administrateur dans
   **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**.
5. Cliquez sur **Ouvrir le premier cycle** : une session « … - cycle 1 » est créée avec les
   participants, en attente, et une échéance.
6. Chaque participant ouvre **Préférences > Mes formations**, clique sur **Commencer le quiz**,
   répond et envoie ses réponses. Deux personnes ont rarement les mêmes questions ; recharger la page
   garde les siennes. Sa note et son résultat apparaissent aussitôt sur la session.
7. Pour que les cycles suivants s'ouvrent seuls et que les retardataires soient relancés, un
   administrateur active la tâche automatique **trainingcycle** (Configuration > Actions
   automatiques). Sinon, cliquez sur **Ouvrir le cycle suivant maintenant** le moment venu.

L'**historique des cycles** montre pour chaque année l'avancement, le taux de réussite et les
relances envoyées : c'est la preuve attendue par l'auditeur.

### Étape 139 : Échanger la SoA avec un autre outil de GRC (export OSCAL, clause 7.5)

OSCAL est le format d'échange ouvert publié par le NIST : d'autres outils de GRC, d'audit ou de
certification savent le lire. Le plugin exporte en OSCAL son catalogue de mesures, votre déclaration
d'applicabilité et les résultats de vos tests d'efficacité.

1. Ouvrez **GRC > Mesures de sécurité (SoA)**. En haut de la liste des mesures, cliquez sur **Exporter en
   OSCAL** et choisissez le fichier voulu :
   - **Catalogue des mesures** : les mesures de l'Annexe A et celles des référentiels activés, avec
     leurs codes et intitulés (jamais le texte des normes) ;
   - **Mesures retenues** : la liste des mesures applicables de votre SoA (profil OSCAL) ;
   - **Déclaration d'Applicabilité** : pour chaque mesure, l'applicabilité, la justification, l'état
     de mise en œuvre, les motifs de sélection et le détail des exclusions (plan de sécurité du
     système OSCAL).
2. Le même bouton est sur l'onglet **Cadrage de la SoA**.
3. Ouvrez l'onglet **Tests d'efficacité** et cliquez sur **Exporter en OSCAL** > **Résultats des tests
   d'efficacité** : une observation par test et un constat par mesure testée, d'après son dernier test.

Les fichiers concernent la SoA de l'entité active. Pour qu'un autre outil relie les trois fichiers de
la SoA, gardez-les ensemble dans le même dossier, sans les renommer. Chaque export est tracé dans le
journal d'audit.

### Étape 140 : Protocoles applicatifs, chiffrement et sites des flux

Suite de 137 : chaque flux indique son protocole applicatif, s'il
est chiffré et entre quels sites il circule.

1. Ouvrez Parc > Sécurité du parc > **Matrice des flux**, puis un flux. Le bloc **Protocole
   applicatif et sites** propose le protocole d'après le port (443 : HTTPS, 23 : Telnet...) ;
   laissez vide pour garder cette proposition ou choisissez un autre protocole.
2. **Chiffrement** : vide, il est déduit du protocole quand celui-ci chiffre toujours (HTTPS, SSH)
   ou jamais (HTTP, Telnet). Pour un protocole dont le chiffrement est une option (LDAP, SMTP, bases
   de données), précisez **Chiffré** ou **Non chiffré** : sans cela, aucun contrôle ne s'applique.
3. **Site source** et **Site de destination** : des lieux GLPI. Vides, ce sont les lieux des actifs
   liés au flux. Deux sites différents affichent le badge **Flux inter-sites**.
4. Les écarts apparaissent dans la colonne **Contrôles** : **Protocole non chiffré exposé sur
   Internet** et **Protocole d'administration non chiffré**. Remplacez le protocole (HTTPS, SSH,
   SNMPv3...) puis mettez à jour la fiche.
5. Bouton **Matrice par zone**, regroupement **Site × site (lieu GLPI)** : la matrice range chaque flux
   par site ; le filtre de site ne garde que les flux qui touchent ce site ou ses sous-lieux. Cliquez
   une case pour lister ses flux et voir les flux inter-sites.
6. Import : un CSV peut porter les colonnes protocole_applicatif, chiffre, site_source et
   site_destination ; une sauvegarde pfSense crée aussi un flux par serveur OpenVPN actif, avec ses
   algorithmes (la version minimale de TLS reste à saisir sur la fiche).

### Étape 141 : Relier les menaces sur l'IA (MITRE ATLAS) à vos risques

MITRE ATLAS recense les tactiques et techniques employées contre les systèmes d'intelligence
artificielle (injection d'instructions, empoisonnement des données d'entraînement, vol de modèle...)
et les mesures d'atténuation qui les contrent. Le catalogue est désactivé par défaut.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, ouvrez la famille
   **Catalogues de mesures**, cochez **MITRE ATLAS** puis enregistrez.
2. Ouvrez **GRC > Risques > Catalogue de risques types** et choisissez la vue **Menaces sur l'IA
   (MITRE ATLAS)**. Dépliez une tactique, puis une technique : sa description, ses plateformes, sa
   maturité selon MITRE et ses atténuations s'affichent. Le champ **Filtrer** retrouve une technique
   par identifiant ou mot-clé (`AML.T0051`, `prompt`...). Le tableau du bas donne, pour chaque
   atténuation, les mesures de l'Annexe A correspondantes, avec la raison.
3. Sur la fiche d'un risque qui concerne un système d'IA, onglet **MITRE ATLAS**, choisissez une
   technique dans la liste (ou saisissez son identifiant), ajoutez au besoin un commentaire, puis
   cliquez sur **Relier**. L'onglet montre les atténuations publiées par MITRE et, en bas, les mesures
   de l'Annexe A suggérées : un clic ouvre leur fiche dans **Mesures de sécurité (SoA)**, une coche marque
   celles déjà reliées au risque.

Les techniques et les atténuations viennent telles quelles des données officielles de MITRE (licence
Apache 2.0, version et date en bas de page). La correspondance avec l'Annexe A est indicative,
proposée par le projet : relisez-la selon votre contexte. Décocher le catalogue le masque partout
sans supprimer les rattachements.

### Étape 142 : Faire valider les modifications de cotation des risques (exigences 6.1.2 et 8.2)

Une cotation modifiée sans contrôle fausse le registre et l'appétence. Facultative, la validation de
la cotation fait passer chaque modification de probabilité ou d'impact d'un risque existant (initial
ou résiduel) par un ou plusieurs valideurs avant de l'appliquer, et garde l'historique complet.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Validation des
   modifications de cotation**, cochez **Activer la validation des modifications de cotation**,
   choisissez le **Nombre d'étapes** (de 1 à 5) puis le **Groupe valideur** de chaque étape (par
   exemple le comité des risques, puis la direction). Enregistrez. Les membres de ces groupes
   doivent pouvoir lire le registre des risques.
2. Ouvrez un risque et changez sa probabilité ou son impact. Le champ **Motif de la modification de
   cotation**, sous la cotation, explique le changement aux valideurs. Enregistrez : les autres
   champs sont enregistrés tout de suite, la cotation reste celle en vigueur et un message indique
   que la modification attend validation. Il en va de même pour une modification en masse, l'import
   du registre en CSV ou l'API de GLPI ; la cotation d'un nouveau risque n'est pas concernée.
3. Les membres du groupe de la première étape la retrouvent dans **GRC > Mon espace** (« Modification
   de cotation de risque à valider ») et reçoivent une notification. L'onglet **Validation de la
   cotation** du risque montre la cotation avant et après, les niveaux de risque qui en découlent et
   l'avancement des étapes.
4. Le valideur clique sur **Valider cette étape**, ou sur **Refuser la modification** en donnant son
   motif (obligatoire). L'auteur de la demande ne peut jamais la valider, ni une même personne deux
   étapes. Un refus clôt la demande sans rien changer ; la validation de la dernière étape applique
   la cotation (niveau recalculé, appétence vérifiée, historique de GLPI tenu).
5. Tant qu'une demande est en attente, aucune autre modification de cotation du risque n'est
   acceptée ; son auteur, ou une personne qui peut modifier le risque, peut la **retirer**.
6. L'historique de l'onglet garde, pour chaque demande, qui l'a faite et quand, la cotation avant et
   après, le motif et la décision de chaque étape (qui, quand, commentaire). Le journal d'audit du
   plugin trace aussi les demandes et les décisions. Désactiver la validation annule les demandes
   encore en attente.

### Étape 143 : Faire valider une cotation pendant l'absence d'un valideur

Quand le seul valideur d'une étape est en congé, les modifications de cotation ne restent pas
bloquées : son suppléant tranche pour son compte, avec le même mécanisme que les autres décisions
délégables.

1. L'administrateur ouvre **Configuration** de GRC Manager, onglet **Personnes**, et dans l'encadré
   **Délégation pendant une absence** coche **Validation de la cotation des risques**, puis clique
   sur **Sauvegarder**.
2. Avant de partir, le valideur ouvre ses **Préférences** dans GLPI, onglet **Suppléants
   autorisés**, choisit son suppléant et indique la **Date de début de substitution** et la **Date
   de fin de substitution**.
3. Pendant l'absence, le suppléant est prévenu comme les valideurs de l'étape et retrouve la demande
   dans **GRC > Mon espace**, marquée **Pour le compte de ...**. Dans l'onglet **Validation de la
   cotation** du risque, il valide l'étape ou la refuse avec un motif.

Exemple fictif : Vera Valideuse, seule membre du comité des risques, est absente du 1er au 15 août ;
Simon Suppleant valide à sa place la hausse de probabilité de la panne de climatisation.
L'historique de la demande indique « Simon Suppleant pour le compte de Vera Valideuse ».

L'auteur de la demande ne la valide jamais, même comme suppléant ou pour le compte d'un absent, et
une même personne ne tranche pas deux étapes, en son nom ou par délégation. Chaque décision du
suppléant figure aussi dans la page **Décisions déléguées** et dans le journal d'audit du plugin.

### Étape 144 : Importer un catalogue OSCAL comme référentiel personnalisé

Un référentiel publié au format OSCAL (catalogue du NIST, version 1.2.3, en JSON, XML ou YAML) s'importe directement,
sans passer par un tableur : exigences d'un groupe, d'un client ou d'un secteur, ou catalogue exporté
par une autre instance du plugin.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, bloc **Créer ou importer
   un référentiel personnalisé**.
2. Choisissez le fichier `.json`, `.xml` ou `.yaml` dans **Fichier CSV ou OSCAL** : le format est
   reconnu d'après le contenu. Le nom et la version peuvent rester vides : ils sont repris du
   catalogue. Cliquez sur **Analyser le fichier**.
3. Le fichier est d'abord contrôlé par rapport au schéma officiel du NIST (schéma XSD pour le XML,
   schéma JSON pour le JSON et le YAML) : un catalogue non conforme est refusé, avec les écarts
   trouvés, et rien n'est enregistré. Un XML qui déclare un DOCTYPE ou des entités est refusé. Sinon, l'aperçu liste les exigences :
   chaque groupe donne le thème, chaque mesure une exigence (son libellé ou son identifiant comme code,
   son intitulé, son énoncé comme description, ses liens vers les mesures de l'Annexe A).
4. Cliquez sur **Confirmer l'import**. Le référentiel s'utilise ensuite comme un référentiel importé
   depuis un CSV ; l'import est tracé dans le journal d'audit.

Pour une nouvelle version du catalogue, cliquez sur **Nouvelle version** en face du référentiel :
les exigences sont rapprochées par code, mises à jour sans doublon, et celles qui ont disparu sont
marquées comme retirées avec leur statut conservé. Pour retenir une partie des mesures (profil OSCAL,
ligne de base), voir 148.

### Étape 145 : Importer une bibliothèque CISO Assistant comme référentiel personnalisé

L'outil libre CISO Assistant publie plusieurs centaines de bibliothèques de référentiels au format
YAML (CyFun, BSI C5, IEC 62443, CMMC, Essential Eight, NIST CSF...). Un fichier que vous avez
récupéré vous-même s'importe sans conversion. Le plugin ne télécharge et n'embarque aucune
bibliothèque.

1. Récupérez le fichier `.yaml` du référentiel dans le dépôt public de CISO Assistant
   (https://github.com/intuitem/ciso-assistant-community/tree/main/backend/library/libraries) et
   lisez sa licence (champ `copyright` en tête du fichier). Certaines bibliothèques reprennent le
   texte de normes protégées (ISO, IEC...) : vous devez avoir le droit d'utiliser ce contenu.
2. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre **Créer ou
   importer un référentiel personnalisé**. Choisissez le fichier dans **Fichier CSV, OSCAL ou CISO
   Assistant** (5 Mo au plus). Le nom et la version peuvent rester vides : ils sont repris de la
   bibliothèque.
3. Facultatif : dans **Correspondance CISO Assistant vers ISO/IEC 27001:2022**, ajoutez le fichier
   de correspondance de la même bibliothèque vers ISO 27001:2022 (par exemple
   `mapping-nist-csf-2.0-to-iso27001-2022.yaml`) : les exigences sont reliées aux mesures de
   l'Annexe A, ce qui donne leur taux de conformité.
4. Cliquez sur **Analyser le fichier**. L'aperçu montre l'éditeur, la date de publication, la
   **licence et le copyright** de la bibliothèque, le nombre de sections reprises comme thèmes et ce
   qui n'est pas importé faute d'équivalent (matrices de risque, menaces, mesures de référence,
   groupes de mise en œuvre, questions). Chaque nœud évaluable devient une exigence : sa référence
   comme code, son intitulé et sa description, dans votre langue quand la bibliothèque la traduit.
5. Cliquez sur **Confirmer l'import**. La licence reste affichée sur la fiche du référentiel.

Pour une nouvelle version de la bibliothèque, cliquez sur **Nouvelle version** en face du
référentiel : les exigences sont rapprochées par code, sans doublon. Une table de correspondance
CISO Assistant entre deux référentiels du plugin s'importe dans le cadre **Correspondances entre
référentiels** (182).

### Étape 146 : Poser des questions à plusieurs bonnes réponses et lire les statistiques par question (A.6.3)

Un auditeur attend la preuve que la sensibilisation est **efficace**, pas seulement suivie. Les
statistiques par question montrent ce qui est compris et ce qu'il faut réexpliquer.

1. Dans la banque de questions de votre formation (étape 138),
   ajoutez une question dont plusieurs réponses sont justes, par exemple « Quels signes doivent
   vous alerter dans un courriel ? ». Dans **Numéros des bonnes réponses**, écrivez les numéros
   séparés par des virgules, par exemple `1, 3`. La question porte le badge **Plusieurs bonnes
   réponses**.
2. Le participant voit des cases à cocher au lieu de boutons radio, avec la règle : la question
   n'est réussie qu'avec **toutes les bonnes réponses et aucune mauvaise** (pas de point partiel).
3. Une fois des quiz envoyés, cliquez sur **Statistiques par question** au-dessus de la liste des
   questions, ou sur **Statistiques de cette question** sous une question.
4. Filtrez si besoin par **période d'envoi**, **entité** ou **session ou cycle** (par exemple le cycle
   de cette année), puis cliquez sur **Filtrer**.
5. Lisez le badge de chaque question : **Bien comprise** (80 % et plus), **À renforcer** (de 50 à
   79 %), **Mal comprise** (moins de 50 %) ou **Jamais posée**. La colonne **Réponses fausses les
   plus choisies** montre les confusions fréquentes, à reprendre dans le support de formation.
6. Cliquez sur **Export CSV** pour joindre le tableau à votre revue de direction ou à votre
   dossier d'audit.

Seuls des totaux sont affichés : ni nom, ni réponse d'une personne. Les résultats individuels
restent sur l'onglet des participants de chaque session.

### Étape 147 : Adapter une politique aux référentiels et connecteurs activés

Un même texte de politique peut contenir des paragraphes qui ne valent que dans certains cas : les
délais de notification NIS2 si le référentiel NIS2 est activé, le relevé automatique des sauvegardes
si le connecteur Veeam est configuré, etc.

1. Ouvrez une politique (**GRC > Politiques et procédures > Politiques de sécurité**), puis sélectionnez dans la **Description** le
   paragraphe concerné.
2. Sous la description, dans **Bloc conditionnel**, choisissez le référentiel ou le connecteur (son
   état actuel est indiqué entre parenthèses) et s'il faut afficher le bloc quand il est activé ou
   quand il ne l'est pas. Cliquez sur **Insérer un bloc conditionnel**, puis enregistrez.
3. Le cadre **Aperçu des blocs conditionnels** liste chaque bloc avec son résultat (affiché, masqué)
   et la raison ; **Texte tel que les lecteurs le verront** montre le texte rendu, celui du PDF soumis
   à l'approbation et de l'onglet **Mes politiques**.

Une fois la politique approuvée, son texte rendu est figé : si un référentiel ou un connecteur change
ensuite, les lecteurs reçoivent toujours le texte approuvé et la politique affiche « Texte rendu
changé depuis l'approbation ». Préparez alors une nouvelle version pour la faire approuver. Les
modèles de politiques (**GRC > Politiques et procédures > Modèles de politiques**) indiquent leurs paragraphes
conditionnels sur chaque carte.

**Modules et entités.** La liste **Bloc conditionnel** propose aussi les modules de GRC (page de
confiance, circuit d'approbation des politiques, etc.) et les entités. Pour une entité, cochez
**Inclure ses sous-entités** si le paragraphe vaut aussi pour elles. Une seule politique, placée
dans l'entité racine et visible des sous-entités, peut ainsi contenir les règles propres à chaque
site : chaque lecteur reçoit, dans **Mes politiques**, le texte de son entité active.

**Aperçu en direct.** L'aperçu se met à jour pendant la saisie, sans enregistrer (le badge **Texte
pas encore enregistré** le rappelle). Choisissez dans **Aperçu pour l'entité** l'entité dont vous
voulez voir le texte. Dans le PDF soumis à l'approbation, chaque paragraphe réservé à une entité est
encadré et nommé, et le pied du document indique combien de blocs sont masqués par leur condition.

### Étape 148 : Appliquer un profil OSCAL (ligne de base) à un référentiel importé

Un profil OSCAL dit quelles mesures d'un catalogue sont retenues et comment leurs paramètres sont
fixés : par exemple les lignes de base LOW, MODERATE et HIGH que le NIST publie pour le catalogue
SP 800-53. Il s'applique à un référentiel déjà importé depuis son catalogue (144).

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, bloc **Appliquer un
   profil OSCAL**.
2. Choisissez le référentiel concerné et le fichier du profil (`.json`, `.xml` ou `.yaml`), puis
   cliquez sur **Analyser le profil**. Le profil est d'abord contrôlé par rapport au schéma officiel du
   NIST : un profil non conforme est refusé et rien n'est enregistré.
   Si le profil en importe d'autres (une ligne de base adaptée à partir d'une ligne de base du NIST,
   par exemple), sélectionnez-les ensemble dans le même champ : ils sont reconnus par leur nom de
   fichier, même publiés dans un autre des trois formats. Aucune adresse citée par le profil n'est
   ouverte ; le catalogue est le référentiel choisi. Un profil qui s'importe lui-même est refusé.
3. L'aperçu montre, pour chaque exigence, si elle est **retenue** ou **exclue**, le statut proposé et
   les paramètres fixés par le profil. Une exigence exclue et pas encore évaluée est proposée « Non
   applicable », avec le badge **Justification à écrire**. Une exigence déjà évaluée garde son statut,
   et une justification déjà écrite n'est jamais remplacée. Les mesures du profil absentes du
   référentiel et les modifications de texte du profil sont listées comme ignorées. Sous les badges,
   **Imports du profil** montre ce que désigne chaque import : un profil envoyé, ou le catalogue
   (le référentiel choisi).
4. Cliquez sur **Appliquer le profil**. L'application est tracée dans le journal d'audit.

Sur la fiche du référentiel (**Réglementations**), le profil appliqué s'affiche sous le titre, chaque
exigence porte son badge **Retenue par le profil** ou **Exclue par le profil** et les paramètres fixés.
Écrivez la justification des exclusions dans la colonne **Commentaire**, comme dans une Déclaration
d'applicabilité : l'auditeur y retrouve pourquoi chaque mesure a été écartée.

### Étape 149 : Lire la conformité des postes dans Intune et Defender for Endpoint (mesures A.8.1, A.8.7, A.8.8)

Le plugin lit **en lecture seule** les appareils gérés par Microsoft Intune (conformité à vos
stratégies, chiffrement, dernière synchronisation) et les machines de Microsoft Defender for Endpoint
(état du capteur, niveau d'exposition, vulnérabilités), et les rapproche des ordinateurs GLPI. Rien
n'est jamais lancé ni modifié dans Intune ou Defender.

1. Utilisez l'application Microsoft Entra ID déjà déclarée pour la couverture MFA (voir
   94 pour la place des écrans) ou créez-en une dans le
   centre d'administration Entra (**Inscriptions d'applications**).
2. Dans **Autorisations de l'API**, ajoutez la permission d'application Microsoft Graph
   **DeviceManagementManagedDevices.Read.All** pour Intune ; pour Defender, **API utilisées par mon
   organisation > WindowsDefenderATP**, permissions d'application **Machine.Read.All** et
   **Vulnerability.Read.All**. Accordez le consentement de l'administrateur. Intune exige une licence
   Intune active du locataire ; les vulnérabilités, Defender for Endpoint Plan 2.
3. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Microsoft Entra ID et
   Microsoft Graph**, cochez **Lire Microsoft Intune** et/ou **Lire Microsoft Defender for Endpoint**,
   puis **Enregistrer** et **Tester la connexion** : le tableau des prérequis indique pour chaque
   lecture si la permission ou la licence manque.
4. Ouvrez **Parc > Sécurité du parc**, groupe **Durcissement**, onglet **Conformité des postes**, et
   cliquez sur **Lire maintenant**. L'onglet n'apparaît qu'une fois une lecture cochée.
5. Le cadre **Postes à traiter** liste les postes non conformes, non chiffrés, sans synchronisation
   depuis plus de 30 jours, très exposés, avec une vulnérabilité critique ou un capteur inactif. Les
   cadres **Ordinateurs GLPI absents d'Intune / de Defender** listent les postes non gérés : mettez les
   serveurs qui n'en ont pas besoin dans un statut exclu de l'audit de conformité.
6. Sur la fiche d'un ordinateur, la vue **Sécurité 360°** reprend son état Intune et Defender. Les
   mesures A.8.1, A.8.7, A.8.8 et A.8.24 affichent la preuve correspondante.
7. Pour des lectures régulières, cochez **Les lire automatiquement chaque jour** : la tâche
   automatique `endpointcompliance` est désactivée après l'installation.

### Étape 150 : Relier Sophos Central (lecture seule) pour les alertes et la couverture du parc

Si vos postes sont protégés par Sophos Central, le plugin peut lire, sans jamais rien modifier chez
Sophos, les ordinateurs protégés et les alertes de détection, comme le connecteur SentinelOne.

1. Dans Sophos Central, ouvrez **Global Settings > API Credentials** et ajoutez des identifiants
   avec le rôle **Service Principal Read-Only** (il voit tout et ne peut rien modifier). Copiez
   l'identifiant du client et le secret : le secret n'est affiché qu'une fois, et les identifiants
   expirent sans prévenir.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur Sophos
   Central** : collez l'identifiant et le secret, choisissez l'entité des alertes dont l'ordinateur
   n'est pas reconnu, puis **Enregistrer**.
3. Cliquez **Tester la connexion** : le tableau « Avant de commencer » montre l'état de chaque
   lecture (connexion et région des données, ordinateurs protégés, alertes). Un droit absent ou
   des identifiants de partenaire y sont signalés en clair.
4. Activez **Lire automatiquement Sophos Central** pour une lecture toutes les heures, ou lancez une
   lecture avec **Récupérer maintenant** dans Assistance > Incidents de sécurité > **Import des
   alertes EDR**.
5. Sur cette même page, la carte **Alertes Sophos Central à vérifier** liste les détections
   (logiciel malveillant, application indésirable, comportement suspect...). Cochez celles qui
   méritent un incident et cliquez **Créer les incidents des alertes choisies** : l'incident reprend
   l'ordinateur rapproché. Les autres peuvent être écartées. Les ordinateurs de Sophos sans
   ordinateur GLPI sont listés en dessous pour les rapprocher dans l'inventaire.
6. Sur les mesures A.8.7 et A.8.16 de la SoA, le cadre **Couverture Sophos Central** donne la part
   des ordinateurs vus par Sophos dans les 7 derniers jours, les postes en mauvaise santé et ceux
   sans protection contre la falsification. L'onglet **Sécurité 360°** de l'ordinateur montre son
   état de protection.

### Étape 151 : Informer les utilisateurs pendant une panne (état des services)

Pendant une panne, des dizaines d'utilisateurs ouvrent le même ticket. L'état des services
(« météo des services ») leur montre ce qui ne fonctionne pas et depuis quand, directement sur la
page d'accueil de l'interface simplifiée.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**, bloc **État
   des services**. Cochez **Afficher l'état des services** et choisissez les **services affichés**
   parmi les processus métier de la BIA (par exemple la messagerie ou l'intranet), puis
   **Sauvegarder**. Reconnectez-vous pour voir le nouvel onglet dans le menu.
2. Ouvrez **Assistance > Crise et continuité**, onglet **État des services**. Chaque service est
   **Opérationnel** tant que personne n'a signalé de problème.
3. Quand une panne est confirmée, cliquez sur **Changer l'état** : choisissez **Panne**,
   **Perturbé** ou **Maintenance**, écrivez un message court (« La messagerie est lente, nos équipes
   s'en occupent ») et liez le **Problème GLPI** qui suit la panne, ainsi que l'incident de sécurité
   s'il y a une crise. Les utilisateurs des entités du service voient aussitôt un bandeau sur leur
   accueil.
4. Si des sondes Uptime Kuma sont reliées au processus métier, la page **suggère** un état ; cliquez
   sur **Appliquer la suggestion** pour la confirmer. Rien ne change sans vous.
5. Quand le Problème lié est résolu, la page propose **Repasser en opérationnel** : un clic, et le
   bandeau disparaît. Le bouton **Historique** garde chaque changement d'état, avec son auteur et
   son message, utile à la revue de l'incident.
6. Pour ne plus avoir à cliquer, cochez dans le même bloc de réglages **Repasser un service en
   opérationnel quand son Problème lié est résolu** (désactivé par défaut). Dès que le technicien
   résout ou clôt le Problème GLPI, le service repasse au vert, son message est vidé et ses abonnés
   reçoivent le courriel habituel. L'historique marque ce changement d'un badge **Automatique**.

### Étape 152 : Prévenir les utilisateurs abonnés quand un service change d'état

Une fois l'état des services en place (151), les utilisateurs
peuvent demander à être prévenus par e-mail des pannes et du retour à la normale.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**, bloc **État des
   services**, cochez **Permettre aux utilisateurs de s'abonner aux services** puis
   **Sauvegarder**. Vérifiez que les notifications par courriel de GLPI sont actives
   (**Configuration > Notifications**).
2. Un utilisateur clique sur **Me prévenir des changements** à côté d'un service : dans le bandeau
   de son accueil, sur la page **Mes abonnements aux services** (lien sous le bandeau, ou onglet de
   ses préférences) ou sur l'onglet **État des services**. Il ne voit que les services de ses
   entités et se désabonne en un clic.
3. Quand vous changez l'état d'un service (panne, perturbation, maintenance, retour à
   l'opérationnel), ses abonnés reçoivent la notification **Changement d'état d'un service**, avec
   le message court. Le nombre d'abonnés est affiché à côté de chaque service.
4. Pour adapter le texte de l'e-mail, modifiez le modèle **GRC Manager - Changement d'état d'un
   service** dans **Configuration > Modèles de notifications**.

### Étape 153 : Connecter un assistant IA en lecture seule (MCP)

Un assistant IA de votre choix peut interroger GRC Manager pour répondre à des questions comme
« quels risques élevés n'ont pas de décision de traitement ? », « quels constats d'audit ouverts ont
dépassé leur échéance ? », « quels fournisseurs critiques doivent être revus ? » ou « quels plans de
reprise n'ont pas été testés depuis un an ? ». Il passe par le protocole MCP (Model
Context Protocol). L'assistant ne lit que ce que vous voyez déjà dans GLPI (mêmes droits, mêmes
entités) et ne peut rien modifier. Le serveur est désactivé tant qu'un administrateur ne l'a pas
activé.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc **Assistant IA
   (MCP)**.
2. Un administrateur coche **Activer le serveur MCP** et choisit les **Données exposées** : risques,
   Déclaration d'applicabilité et conformité par référentiel, preuves (noms des documents et dates
   de validité, jamais les fichiers), incidents de sécurité (non exposés par défaut), audits
   (programme, audits, constats et actions correctives), fournisseurs (criticité, évaluations,
   échéances de revue, posture externe) et continuité d'activité (analyses d'impact, plans, tests de
   reprise). Ces trois derniers domaines sont proposés d'office sur une nouvelle installation ; sur un
   serveur déjà réglé, cochez-les. Il peut aussi régler le nombre d'appels par minute et la validité
   maximale des jetons, puis enregistrer.
3. Cliquez sur **Tester le serveur** : le bloc affiche les outils disponibles avec vos propres droits.
4. Dans **Mes jetons**, donnez un nom au jeton (par exemple « assistant de mon portable »), choisissez
   sa durée et cliquez sur **Créer un jeton**. Copiez-le aussitôt : il n'est affiché qu'une fois.
5. Dans votre assistant, ajoutez un serveur MCP de type « HTTP » avec l'adresse affichée dans le
   bloc, et l'en-tête `Authorization` avec la valeur `Bearer` suivie de votre jeton. Le bloc montre
   un exemple générique de configuration.

Ce que l'assistant peut lire, selon les domaines exposés et vos droits :

| Domaine | Outils | Droit GLPI nécessaire |
|---|---|---|
| Audits | `grc_audit_programme`, `grc_list_audits`, `grc_get_audit`, `grc_list_findings` | lecture des audits |
| Fournisseurs | `grc_list_suppliers`, `grc_get_supplier` | lecture des risques fournisseurs et des fournisseurs |
| Continuité | `grc_list_business_processes`, `grc_get_business_process`, `grc_list_continuity_plans`, `grc_get_continuity_plan` | lecture de la continuité |

Chaque outil décrit la forme exacte de sa réponse (schéma de sortie). Les listes sont paginées
(50 fiches au plus par appel). Pour les assistants qui lisent des **ressources** MCP plutôt que
d'appeler des outils, les mêmes données sont proposées à des adresses `grcmanager://` :
`grcmanager://audits/programme`, `grcmanager://audits/open-findings`, `grcmanager://suppliers`,
`grcmanager://continuity/business-impact`, `grcmanager://continuity/plans`, et une fiche par
identifiant (`grcmanager://audits/12`, `grcmanager://suppliers/7`,
`grcmanager://continuity/business-impact/3`, `grcmanager://continuity/plans/5`).

Quand vous n'utilisez plus un assistant, cliquez sur **Révoquer** à côté de son jeton ; un
administrateur voit et peut révoquer tous les jetons. Chaque appel (qui, quel outil ou quelle ressource,
quand, combien de résultats) et chaque refus sont inscrits dans **Administration > Journaux**.

### Étape 154 : Relier ESET PROTECT (lecture seule) pour les détections et la couverture du parc

Si vos postes sont protégés par ESET PROTECT, le plugin peut lire par ESET Connect, sans jamais
rien modifier chez ESET, les ordinateurs gérés et les détections, comme les connecteurs
SentinelOne et Sophos Central.

1. Dans ESET PROTECT Hub (ou ESET Business Account), un superutilisateur ajoute un utilisateur
   dédié à l'API, active **Integrations** pour lui et lui donne un accès en lecture seule (droit
   **Groups & Computers: Read** dans ESET PROTECT). Le nouvel utilisateur accepte l'invitation et
   se connecte une fois à ESET PROTECT Hub. Le compte superutilisateur lui-même ne peut pas servir.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur ESET
   PROTECT** : choisissez la **région** de votre console (Europe, Allemagne, États-Unis, Canada,
   Japon), saisissez l'adresse e-mail et le mot de passe de cet utilisateur, choisissez l'entité
   des détections dont l'ordinateur n'est pas reconnu, puis **Enregistrer**.
3. Cliquez **Tester la connexion** : le tableau « Avant de commencer » montre l'état de chaque
   lecture (connexion, ordinateurs gérés, détections). Un droit absent y est signalé en clair.
4. Activez **Lire automatiquement ESET PROTECT** pour une lecture toutes les heures, ou lancez une
   lecture avec **Récupérer maintenant** dans Assistance > Incidents de sécurité > **Import des
   alertes EDR**.
5. Sur cette même page, la carte **Détections ESET PROTECT à vérifier** liste les détections
   (logiciel malveillant, attaque réseau, accès web bloqué...). Cochez celles qui méritent un
   incident et cliquez **Créer les incidents des alertes choisies** : l'incident reprend
   l'ordinateur rapproché. Les autres peuvent être écartées. Les appareils d'ESET sans ordinateur
   GLPI sont listés en dessous pour les rapprocher dans l'inventaire.
6. Sur les mesures A.8.7 et A.8.16 de la SoA, le cadre **Couverture ESET PROTECT** donne la part
   des ordinateurs inscrits et synchronisés dans les 7 derniers jours, les postes signalés par
   ESET et les appareils connus mais non gérés. L'onglet **Sécurité 360°** de l'ordinateur montre
   son état.

### Étape 155 : Suivre les vulnérabilités de Defender for Endpoint dans les vulnérabilités du parc (mesure A.8.8)

Quand la lecture de Microsoft Defender for Endpoint est cochée (voir
149), ses vulnérabilités suivent le même cycle que
celles de SentinelOne et de la veille des logiciels. Rien n'est écrit chez Microsoft.

1. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Microsoft Entra ID et
   Microsoft Graph**, la case **Verser les vulnérabilités de Defender dans le suivi des vulnérabilités
   du parc** est cochée par défaut. Décochez-la pour garder ces vulnérabilités dans la seule page
   Conformité des postes : la source Defender est alors retirée du suivi.
2. Après une lecture de Defender (bouton **Lire maintenant** de la conformité des postes ou lecture
   automatique quotidienne), ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**. Le cadre
   **Détectées sur les ordinateurs (SentinelOne, Defender for Endpoint)** donne une ligne par
   ordinateur et par CVE, avec les logiciels touchés et le correctif KB quand Defender le connaît.
3. Une CVE vue sur le même ordinateur par Defender et par SentinelOne, ou aussi trouvée par la veille,
   reste une seule ligne : la colonne **Sources** affiche **Defender for Endpoint** à côté des autres.
4. Defender ne donne pas de score CVSS : le score de NVD est repris quand la veille connaît la CVE,
   sinon la gravité de Defender (critique, élevée, moyenne, faible) fixe le délai de correction. Le
   badge KEV et l'EPSS s'affichent comme pour les autres lignes.
5. Avec la création automatique des tickets du parc activée (seuils KEV, CVSS, EPSS), la tâche
   planifiée crée un ticket par CVE et par entité, qui lie les ordinateurs touchés ; un ordinateur
   touché plus tard rejoint le ticket encore ouvert. Une CVE qui a déjà un ticket ouvert de la veille
   n'en reçoit pas un second. Le bouton **Créer un ticket** d'une ligne reste disponible.
6. Quand Defender ne signale plus une vulnérabilité, elle passe corrigée à la lecture complète
   suivante ; une lecture en échec garde la précédente.

### Étape 156 : Relier CrowdStrike Falcon (lecture seule) pour les alertes et la couverture du parc

Si vos postes sont protégés par CrowdStrike Falcon, le plugin peut lire, sans jamais rien modifier
chez CrowdStrike, les postes (avec la version de leur capteur) et les alertes, comme les
connecteurs SentinelOne, Sophos Central et ESET PROTECT.

1. Dans la console Falcon, ouvrez **Support and resources > API clients and keys** et ajoutez un
   client d'API pour GLPI. Cochez seulement la lecture (**Read**) de **Hosts** et d'**Alerts**.
   Copiez l'identifiant du client et le secret : le secret n'est affiché qu'une fois.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur
   CrowdStrike Falcon** : choisissez le **cloud** de votre console (US-1, US-2, EU-1, US-GOV-1),
   saisissez l'identifiant du client et le secret, choisissez l'entité des alertes dont
   l'ordinateur n'est pas reconnu, puis **Enregistrer**. Le secret est chiffré avec la clé de GLPI
   et n'est plus jamais affiché.
3. Cliquez **Tester la connexion** : le tableau « Avant de commencer » montre l'état de chaque
   lecture (jeton, postes, alertes). Un droit absent y est signalé en clair.
4. Activez **Lire automatiquement CrowdStrike Falcon** pour une lecture toutes les heures, ou
   lancez une lecture avec **Récupérer maintenant** dans Assistance > Incidents de sécurité >
   **Import des alertes EDR**.
5. Sur cette même page, la carte **Alertes CrowdStrike Falcon à vérifier** liste les alertes, avec
   la tactique et la technique MITRE ATT&CK quand CrowdStrike les donne. Cochez celles qui méritent
   un incident et cliquez **Créer les incidents des alertes choisies** : l'incident reprend
   l'ordinateur rapproché. Les autres peuvent être écartées. Les postes de CrowdStrike sans
   ordinateur GLPI sont listés en dessous pour les rapprocher dans l'inventaire.
6. Sur les mesures A.8.7 et A.8.16 de la SoA, le cadre **Couverture CrowdStrike Falcon** donne la
   part des ordinateurs vus par la console dans les 7 derniers jours et les postes qu'elle ne voit
   plus. L'onglet **Sécurité 360°** de l'ordinateur montre son état.

Aucune action n'est envoyée aux postes : pas d'isolement, pas de changement d'état des alertes.

### Étape 157 : Suivre la couverture EDR du parc, quel que soit l'éditeur

Une fois au moins un connecteur EDR lu (SentinelOne, Sophos Central, ESET PROTECT, CrowdStrike
Falcon, ou Microsoft Defender for Endpoint par la conformité des postes), le plugin réunit leurs
agents pour répondre à une question simple : quels ordinateurs sont réellement protégés ?

1. Ouvrez Parc > Sécurité du parc > **Couverture EDR** (groupe Supervision). Le premier cadre donne
   la part des **ordinateurs protégés par un agent EDR actif**, toutes sources confondues : un
   ordinateur suivi par deux éditeurs n'est compté qu'une fois, et il suffit qu'un de ses agents
   soit actif. Seuls les ordinateurs de vos entités sont comptés.
2. Les deux cadres suivants comptent les **ordinateurs sans agent EDR** (aucun agent rapproché) et
   les **ordinateurs dont l'agent EDR est inactif** (des agents rapprochés, aucun vu récemment).
3. Le tableau **Sources EDR** indique, pour chaque éditeur, s'il a déjà été lu, son nombre
   d'agents, d'agents actifs et d'ordinateurs couverts. Une source jamais lue n'entre pas dans le calcul ; le
   bouton **Ouvrir les connecteurs** mène aux réglages (onglet Connecteurs de la configuration du
   plugin).
4. Le tableau **Ordinateurs sans agent EDR actif** liste les écarts, agents inactifs d'abord, avec
   l'éditeur et la date du dernier contact. Déployez l'agent sur les ordinateurs qui n'en ont pas et
   vérifiez ceux dont l'agent ne remonte plus ; le taux se met à jour à la lecture suivante des
   connecteurs.
5. Le même taux est disponible comme carte **Couverture EDR du parc (%)** du tableau de bord et
   comme source d'indicateur de risque (KRI) du même nom, pour fixer un seuil et suivre son
   évolution. Rien n'est jamais envoyé aux éditeurs.

### Étape 158 : Protéger les résultats des formations : seuil de répondants et résultats nominatifs (A.6.3)

Les résultats d'une formation sont des données personnelles. Avec trois participants, un taux de
réussite de 67 % laisse deviner qui a échoué ; et tous ceux qui lisent les formations n'ont pas
besoin de connaître la note de chacun.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, cadre
   **Formations : confidentialité des résultats**.
2. Réglez le **Nombre minimal de répondants** (5 par défaut) puis cliquez sur **Sauvegarder**. Sous ce
   nombre, les taux de réussite et les statistiques par question (étape
   146) affichent le badge **Pas assez de répondants
   pour afficher un taux**, à l'écran, dans le tableau de bord et dans les exports PDF et CSV.
3. Ouvrez **Administration > Profils**, choisissez un profil, onglet **GRC Manager** : la ligne
   **Lire les résultats nominatifs (formations)** a une case dans la colonne **Lecture**. Décochez-la
   pour les profils qui n'ont besoin que des taux agrégés (par exemple un manager ou un auditeur
   interne), puis enregistrez.
4. Avec un profil sans ce droit, la fiche d'une formation garde la liste des participants, leur
   statut et leur date (feuille d'émargement), mais plus leur note ni leur résultat ; un message
   l'indique au-dessus du tableau.

Chaque personne formée voit toujours ses propres résultats dans **Mes formations** (préférences) et
dans **Mon espace GRC**. À la mise à jour du plugin, les profils qui lisaient déjà les formations
ont reçu ce droit : rien ne change tant que vous ne le retirez pas.

### Étape 159 : Faire confirmer à chacun ses responsabilités (clause 5.3)

La matrice des responsabilités attribue les rôles ; la clause 5.3 demande aussi qu'ils soient
**communiqués**. Chaque personne affectée confirme donc elle-même avoir pris connaissance de ses
activités, et cette confirmation sert de preuve.

1. Remplissez d'abord la matrice : **GRC & Conformité > Organisation du SMSI > Matrice des
   responsabilités**, une activité, puis qui la **réalise**, qui l'**approuve**, qui est
   **consulté** ou **informé** (utilisateur ou groupe).
2. Chaque utilisateur affecté, directement ou comme membre d'un groupe, voit dans **Mon espace GRC**
   la tâche **Prendre connaissance de mes responsabilités**. Le bloc **Mes responsabilités dans le
   SMSI** liste ses activités, ses rôles et le groupe par lequel il les tient. Il coche **J'ai lu
   mes responsabilités** puis clique sur **Confirmer**. Aucun droit sur le plugin n'est nécessaire,
   et personne ne voit les affectations des autres depuis cet écran.
3. De retour sur la matrice, le bloc **Prise de connaissance par les personnes affectées** donne le
   taux (vert à partir de 90 %) et la liste des personnes **en attente de confirmation** ou **à
   reconfirmer**. Ajouter une activité à quelqu'un, la lui retirer ou changer son rôle lui redemande
   une confirmation ; les nouvelles activités sont marquées **Nouveau**.
4. Pour relancer les retardataires par courriel, un administrateur active d'abord la notification
   **Responsabilités à confirmer** (désactivée à l'installation), puis le bouton **Relancer** de la
   matrice envoie un message à chaque personne en attente. Le message ne cite aucune activité : chacun
   les lit une fois connecté.
5. Le PDF de la matrice (**Télécharger en PDF** ou **Archiver comme preuve**) reprend le taux et les
   personnes en attente : c'est la preuve de communication des responsabilités à montrer en audit.

### Étape 160 : Faire approuver et revoir la matrice des responsabilités (clauses 5.3, 7.5 et 9.3)

La matrice des responsabilités est un document du SMSI : la direction l'approuve, elle est revue au
moins une fois par an et à chaque changement d'organisation, et ses révisions sont tracées.

1. Ouvrez **GRC & Conformité > Organisation du SMSI > Approbation de la matrice** (ou le bouton
   **Approbation et historique des révisions** en haut de la matrice). Le bandeau indique si la
   matrice est **approuvée**, **modifiée** depuis la version approuvée ou **jamais approuvée**, et la
   date de la prochaine revue.
2. Dans **Faire approuver la matrice par la direction**, saisissez le **motif de la révision**
   (par exemple « Revue annuelle »), choisissez les approbateurs, gardez la prochaine revue proposée
   (un an) ou choisissez une autre date, puis cliquez sur **Figer et envoyer pour approbation**. Vous
   ne pouvez pas vous approuver vous-même.
3. Chaque approbateur voit la tâche **Matrice des responsabilités à approuver** dans **Mon espace
   GRC**, même sans droit sur le plugin. Il lit la version figée (PDF) et les changements, puis
   clique sur **J'approuve cette version** ou **Refuser** (commentaire obligatoire).
4. L'**historique des révisions** garde chaque version : date, auteur, motif, réponses, et les
   activités ou affectations **ajoutées** ou **retirées** depuis la version approuvée.
5. À l'approche de l'échéance, ou quand la matrice signale des alertes d'organisation (utilisateur
   désactivé, groupe vide, activité sans approbateur), la matrice affiche **Revue proposée** :
   corrigez, puis refaites approuver. La revue de direction (dossier préparatoire) reprend l'état de
   la matrice ; **Télécharger en CSV** donne la matrice en tableur.

### Étape 161 : Ouvrir un canal de signalement anonyme (A.6.8, directive (UE) 2019/1937)

Une personne qui constate une fuite de données, une fraude ou un harcèlement doit pouvoir le signaler
sans craindre d'être reconnue. Le canal d'alerte anonyme est une page servie par GLPI, sans compte :
elle ne garde ni adresse IP, ni navigateur, ni nom. Il est fermé tant qu'un administrateur ne l'a
pas ouvert.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Général**, bloc
   **Canal d'alerte anonyme**. Il lit l'encadré sur l'anonymat, choisit l'**entité qui reçoit les
   signalements**, écrit si besoin un texte d'accueil (qui traite les signalements, protection des
   auteurs, canaux externes des autorités), coche **Ouvrir le canal d'alerte anonyme** et enregistre.
2. Côté serveur web, désactivez le journal d'accès pour l'adresse de la page, ou gardez-le le moins
   longtemps possible : c'est le seul endroit où l'adresse IP d'un visiteur peut rester. Le plugin,
   lui, ne garde que le **jour** de réception et des messages de l'auteur, jamais l'heure : une heure
   exacte suffirait à retrouver la visite dans ces journaux.
3. Dans **Administration > Profils**, onglet **GRC Manager**, donnez le droit **Signalements du canal
   d'alerte** aux seules personnes chargées de les traiter (lecture, modification, suppression).
   Aucun profil ne l'a par défaut, pas même Super-Admin.
4. Publiez l'**adresse à communiquer** sur votre intranet, avec les règles du canal.
5. Une personne ouvre cette adresse, choisit le sujet, écrit ce qui s'est passé et envoie. Elle
   reçoit un **code de suivi** à noter : il n'est montré qu'une fois et personne ne peut le lui
   redonner.
6. Les gestionnaires reçoivent un courriel interne qui ne contient qu'un numéro et un lien. Dans
   **GRC > Organisation du SMSI > Signalements d'alerte**, ils voient les badges des délais :
   **accusé de réception sous 7 jours**, **retour d'information sous 3 mois**.
7. Sur la fiche, **Accuser réception**, puis **Répondre à l'auteur** (cochez la case quand le
   message l'informe des suites données) et **Clore le signalement** avec son issue. L'auteur lit
   tout avec son code, sans voir votre nom.
8. Si le signalement relève de la sécurité, **Créer un incident de sécurité** ou **Créer un risque** :
   relisez le texte et retirez tout détail qui pourrait identifier l'auteur avant de créer.

Chaque consultation et chaque action est inscrite au journal d'audit, au nom du gestionnaire.
Supprimez un signalement clos dès qu'il n'est plus utile de le garder.

### Étape 162 : Relier OWASP Dependency-Track (lecture seule) pour l'analyse des composants des applications

Dependency-Track, logiciel libre de l'OWASP, analyse en continu les nomenclatures logicielles
(SBOM) de vos applications et trouve leurs composants vulnérables. Le plugin lit ses résultats,
sans jamais rien y modifier, pour les montrer à côté de vos applications.

1. Dans Dependency-Track, **Administration > Access Management > Teams** : créez une équipe pour
   GLPI et donnez-lui seulement les droits **VIEW_PORTFOLIO**, **VIEW_VULNERABILITY** et
   **VIEW_POLICY_VIOLATION**. Générez une clé d'API pour cette équipe et copiez-la aussitôt.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur OWASP
   Dependency-Track** : saisissez l'adresse du serveur d'API (en HTTPS), collez la clé, puis
   **Enregistrer**. Un serveur sur une adresse interne demande d'autoriser les adresses internes
   (carte **Connexions sortantes**).
3. Cliquez **Tester la connexion** : la version du serveur, l'équipe de la clé et l'état de chaque
   droit s'affichent. Une clé qui pourrait aussi modifier Dependency-Track est signalée.
4. Activez **Lire Dependency-Track automatiquement** pour une lecture par jour, ou ouvrez une
   application (Parc > Applications), onglet **SBOM et VEX**, et cliquez **Lire maintenant**.
5. Dans ce même onglet, choisissez le projet Dependency-Track de l'application (celui qui porte le
   même nom est proposé) et cliquez **Rattacher**. L'onglet montre ensuite les vulnérabilités par
   gravité, les constats avec leur état d'analyse (non analysé, en cours de tri, exploitable, faux
   positif, non affecté, résolu) et les règles enfreintes. **Créer un ticket** ouvre un ticket lié
   à l'application pour un constat.
6. La page **Vulnérabilités du parc** liste les constats ouverts de toutes les applications
   rattachées, avec les signaux KEV et EPSS. Sur les mesures A.8.28 et A.8.30 de la SoA, le cadre
   **Analyse de la composition logicielle (Dependency-Track)** résume les applications analysées,
   les constats critiques ou élevés ouverts, ceux qui ne sont pas encore analysés et les violations
   bloquantes des règles.

### Étape 163 : Surveiller une mesure chaque jour avec un test automatique (clause 9.1, A.5.36)

Un test d'efficacité ponctuel prouve qu'une mesure fonctionnait le jour du test. Un test automatique
la surveille tous les jours et garde la preuve de cette surveillance. Il ne crée pas de nouveau
calcul : il lit un indicateur de risque (KRI) que GRC relève déjà, à partir d'une recherche
enregistrée de GLPI, d'une donnée d'un connecteur ou de valeurs saisies.

1. Préparez l'indicateur dans **Indicateurs de risque (KRI)** (rubrique des risques du menu GRC), par exemple « Portables
   non chiffrés » (source automatique) ou un KRI tiré d'une recherche enregistrée (étape
   109), avec ses seuils orange et rouge.
2. Ouvrez la mesure (**GRC > Mesures de sécurité (SoA)**, par exemple A.8.24), onglet
   **Tests automatiques**.
3. Dans **Ajouter un test automatique**, décrivez ce que le test vérifie (« Chaque portable est
   chiffré »), choisissez l'**Indicateur lu** et la condition **Le test échoue quand** : indicateur au
   rouge, à l'orange ou au rouge, ou valeur qui atteint un **Seuil du test** propre. Cliquez sur
   **Ajouter le test** : un premier résultat est calculé tout de suite.
4. Chaque jour, l'action automatique **controlautotest** relève l'indicateur puis enregistre le
   résultat, **Réussi** ou **En échec**. Le tableau **Historique (preuve de surveillance)** montre
   chaque relevé avec sa valeur et la condition appliquée ce jour-là : c'est la preuve à présenter à
   l'auditeur.
5. En cas d'échec, le responsable du plan de test (onglet **Tests d'efficacité**) reçoit la
   notification « Test automatique d'une mesure en échec ». S'il échoue encore après 7 jours, le
   groupe RSSI est prévenu aussi. Réglez ce délai dans **Configuration > Plugins > GRC Manager**,
   onglet **Mesures, audits et preuves**, cadre **Tests automatiques des mesures** (0 : jamais).
6. Rien n'est corrigé automatiquement : sur un test en échec, cliquez sur **Créer un ticket** ou sur
   **Ouvrir une non-conformité (action corrective)**. La non-conformité porte la référence de la
   mesure et apparaît dans l'onglet **Ce qui bloque cette mesure**.

Seules les personnes qui peuvent voir l'indicateur voient sa valeur ; les autres lecteurs de la
mesure voient seulement **Réussi** ou **En échec**. Pour garder l'historique d'un test dont vous
n'avez plus besoin, désactivez-le (**Modifier le test**, case **Actif**) plutôt que de le supprimer.

### Étape 164 : Présenter la revue de direction et le rapport au comité des risques en diaporama (clauses 9.1 et 9.3)

La direction présente souvent la revue de direction et le rapport au comité sous forme de
diaporama. GRC produit ce diaporama au format PowerPoint (16:9), à côté du PDF, avec les mêmes
chiffres et les mêmes droits. Le fichier est construit sur le serveur GLPI : rien n'est envoyé à un
service extérieur.

1. **Revue de direction** : ouvrez la revue (**GRC > Non-conformités et amélioration > Revues de
   direction**), onglet **Dossier préparatoire**. Choisissez la période (**Période du**, **au**),
   puis cliquez sur **Télécharger en PowerPoint**, sous le bouton **Générer le PDF**. Il faut le
   droit de modifier la revue, comme pour le PDF.
2. Le diaporama contient une page de titre (revue, période, périmètre, date), les **chiffres clés**
   (risques ouverts et au-delà de l'appétence, non-conformités, actions correctives en retard,
   incidents de la période, indicateurs au rouge, score de maturité, avancement des actions des
   revues précédentes), les **objectifs de sécurité**, la **cartographie des risques** (tableau
   coloré par niveau), les **actions en retard** et les **décisions attendues de la direction**,
   suivies des décisions déjà notées sur la revue.
3. Contrairement au PDF, le diaporama n'est pas archivé sur la revue : générez le PDF pour garder la
   preuve avec son empreinte.
4. **Rapport au comité des risques** : ouvrez **GRC > Analyses de risques > Rapport au comité des
   risques**, choisissez le trimestre, puis cliquez sur **Télécharger en PowerPoint**, à côté de
   **Télécharger le rapport (PDF)**.
5. Ce diaporama montre les chiffres clés et chaque KRI comparés au trimestre précédent, la
   cartographie des risques SI et celle des risques fournisseurs, les actions de traitement en
   retard (la liste pour le trimestre en cours, le nombre seul pour un trimestre passé) et les
   **décisions attendues du comité**. Ces décisions sont des propositions tirées des chiffres :
   rien n'est décidé à la place du comité.
6. Un registre que vous ne pouvez pas lire n'apparaît pas dans le diaporama, comme dans le PDF.
   Le fichier s'ouvre dans PowerPoint, LibreOffice Impress ou Google Slides ; chaque téléchargement
   est tracé dans le journal des événements de GLPI.

### Étape 165 : Recopier les réglages de GRC d'une instance à l'autre avec un fichier YAML (clause 7.5.3)

Les réglages du plugin peuvent être enregistrés dans un fichier lisible : vous gardez ainsi leurs
versions (dans un dépôt Git par exemple), vous les faites relire avant un changement, ou vous les
recopiez d'une instance de test vers la production.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Général**, cadre **Réglages en fichier
   (YAML)**. Il n'apparaît qu'avec le droit de modifier la configuration du plugin.
2. Cliquez sur **Exporter les réglages** : le fichier `grcmanager-settings-<date>.yaml` contient la
   matrice des risques et ses libellés, les délais et seuils, les modules et référentiels activés et
   les réglages des connecteurs, triés par nom. Les mots de passe, jetons et clés n'y sont jamais :
   ils sont remplacés par le repère `<secret not exported>`.
3. Sur l'autre instance, même cadre, choisissez le fichier puis cliquez sur **Montrer les
   différences**. Rien n'est encore changé : la page **Importer un fichier de réglages** liste chaque
   changement proposé avec la valeur actuelle et la valeur du fichier.
4. Décochez les lignes à ne pas reprendre, puis cliquez sur **Appliquer les lignes cochées**. Chaque
   réglage changé est inscrit au **journal d'audit** (valeur avant, valeur après).

Les lignes refusées sont listées avec leur raison et ne sont jamais appliquées : clé inconnue de
cette instance (l'import ne crée aucun réglage et n'écrit jamais la configuration de GLPI ; ouvrez
et enregistrez d'abord le cadre du module concerné), valeur invalide, secret saisi dans le fichier,
groupe ou entité absent, ou autre taille de matrice (changez-la d'abord avec **Changer la taille de
la matrice**, onglet **Risques**). Le repère d'un secret garde la valeur en place : saisissez les
secrets de la production dans leurs cadres. Les identifiants de groupes, d'entités ou de processus
désignent les objets de l'instance d'origine : vérifiez-les dans l'aperçu.

Appliquer un fichier exige aussi les droits de modifier la configuration générale de GLPI et les
registres sensibles, comme les cadres des réglages concernés.

### Étape 166 : Relier Tenable Security Center (lecture seule) pour suivre les vulnérabilités du parc

Tenable Security Center (anciennement Tenable.sc) rassemble les résultats de vos scanners Nessus.
Le plugin lit ses vulnérabilités et ses hôtes, sans jamais rien y modifier, et les rattache aux
ordinateurs de GLPI : plus besoin d'exporter les fichiers `.nessus` à la main.

1. Dans Tenable Security Center (version 5.13 ou ultérieure), un administrateur autorise les clés
   d'API : **System > Configuration > Security**, **Allow API Keys**
   ([documentation de Tenable](https://docs.tenable.com/security-center/Content/APIKeyAuthentication.htm)).
2. Créez pour GLPI un utilisateur dont le rôle ne peut que consulter les données (aucune analyse,
   aucune modification), avec accès aux dépôts à lire. Générez ses clés d'API et copiez aussitôt la
   **clé d'accès** et la **clé secrète**.
3. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur Tenable
   Security Center** : saisissez l'adresse (en HTTPS, sans `/rest`), collez les deux clés, choisissez
   l'entité des constats, puis **Enregistrer**. Laissez **Vérifier le certificat du serveur** coché,
   sauf pour un certificat auto-signé sur un réseau de confiance. Un serveur sur une adresse interne
   demande d'autoriser les adresses internes (carte **Connexions sortantes**).
4. Cliquez **Tester la connexion** : la version, le compte des clés et son rôle, et l'état de chaque
   lecture s'affichent. La liste des dépôts apparaît : ne cochez rien pour tout lire, ou choisissez
   les dépôts à suivre et enregistrez.
5. Activez **Lire Tenable Security Center automatiquement** pour une lecture par jour, ou ouvrez
   **Parc > Sécurité du parc**, carte **Vulnérabilités**, **Rapports des scanners de
   vulnérabilités**, et cliquez **Lire maintenant** dans la carte **Tenable Security Center**.
6. Les vulnérabilités (de faible à critique) apparaissent dans les **Constats** avec le scanner
   **Tenable Security Center**, rattachées à l'ordinateur de même nom ou de même adresse IP, avec la
   date de première détection, le délai de correction et **Créer un ticket**. Une vulnérabilité que
   Security Center ne voit plus passe **corrigée** à la lecture suivante. La carte **Tenable Security
   Center** liste les machines analysées qui n'ont aucun ordinateur dans GLPI : ajoutez-les à
   l'inventaire (mesure A.5.9).

Seules des lectures partent vers Tenable Security Center. Sa documentation ne connaît aucune
requête GET pour les vulnérabilités : le plugin utilise sa requête d'analyse (`POST
/rest/analysis`), qui ne modifie rien, et aucune autre requête POST.

### Étape 167 : Donner à un profil l'accès à une seule rubrique : l'exemple des formations (clause 7.2)

Une personne chargée des formations et de la sensibilisation n'a pas à voir les risques, les audits
ni les mesures. Depuis cette version, la rubrique **Personnel et sensibilisation** a son propre
droit : un profil qui n'a que lui ne voit rien d'autre du plugin.

1. Ouvrez **Administration > Profils** et choisissez le profil à régler (ou créez-en un, interface
   standard).
2. Ouvrez l'onglet **GRC Manager**. Un encadré rappelle ce que chaque ligne ouvre :
   - **Administration du plugin GRC (réglages)** : les réglages du plugin, et les quelques écrans
     qui n'ont pas de ligne propre ;
   - **Personnel et sensibilisation (formations, simulations d'hameçonnage, compétences, conformité
     du personnel)** : seulement cette rubrique ;
   - les autres lignes ajoutent l'accès à un registre sensible (risques, continuité, RGPD...) ou le
     droit de prendre une décision.
3. Pour un profil « formations » : cochez seulement la ligne **Personnel et sensibilisation**, en
   **Lecture** pour consulter, avec **Création**, **Modification**, **Mettre à la corbeille** et
   **Supprimer définitivement** pour gérer les sessions, les campagnes et les compétences. Laissez
   **Administration du plugin GRC (réglages)** décochée.
4. Dans l'onglet **Administration** du même profil, donnez la lecture des **Utilisateurs** : la
   conformité de chaque personne et les compétences déclarées en ont besoin.
5. Enregistrez. Les personnes de ce profil voient dans le menu **GRC & Conformité** la seule rubrique
   **Personnel et sensibilisation** (formations, hameçonnage, compétences, conformité du personnel)
   et ses cartes du tableau de bord ; toute autre page du plugin leur est refusée.

Pour voir les notes et résultats de chaque participant, cochez aussi **Lire les résultats
nominatifs (formations)** ; sans elle, seuls les taux d'ensemble sont affichés.

Rien ne change à la mise à jour : chaque profil existant reçoit, pour la nouvelle ligne, les cases
qu'il avait pour **Administration du plugin GRC (réglages)**, et garde donc exactement les mêmes accès.
Les autres rubriques recevront leur propre ligne dans les prochaines versions.

### Étape 168 : Donner à un profil l'accès aux seuls risques, fournisseurs, audits, non-conformités, politiques, mesures, réglementations, comptes, parc, organisation du SMSI ou pilotage (clauses 5.2, 6.1.2, 6.1.3, 8.2, 9.2, 10 et mesures A.5.18, A.5.19 et A.8.8)

Un propriétaire de risques ou un comité des risques n'a pas à voir les audits, les formations ni
les vulnérabilités du parc. La rubrique **Risques** a son propre droit, qui ouvre aussi la rubrique
**Analyses de risques**.

1. Ouvrez **Administration > Profils**, choisissez le profil, puis l'onglet **GRC Manager**.
2. Cochez la ligne **Risques (registre, risques signalés, appétence, indicateurs de risque, analyses
   de risques, EBIOS RM, événements de perte)** : **Lecture** pour consulter ; **Création** et
   **Modification** pour coter et traiter les risques ; **Mettre à la corbeille** et **Supprimer
   définitivement** pour le gestionnaire des risques.
3. Laissez décochées **Administration du plugin GRC (réglages)**, **Sécurité des fournisseurs** et
   **Registres sensibles** si le profil ne doit voir que les risques : les registres sensibles
   ouvrent les vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
4. Enregistrez. Les personnes de ce profil voient dans le menu les rubriques **Risques** et
   **Analyses de risques**, **Mon espace**, et les cartes des risques du tableau de bord ; toute autre
   page du plugin leur est refusée. Le changement s'applique sans reconnexion, au plus tard cinq
   minutes après l'enregistrement. Pour voir le tableau de bord, le profil a aussi besoin du droit de
   GLPI **Tous les tableaux de bord** (lecture), dans l'onglet **Configuration** du profil.

Rien ne change à la mise à jour : chaque profil reçoit, pour la ligne **Risques**, les cases qu'il
avait pour **Registres sensibles**, que le registre des risques exigeait jusque-là. Les profils prêts
à l'emploi de la gestion des risques (Configuration > Plugins > GRC Manager, onglet Risques) reçoivent
cette ligne à la place des registres sensibles.

Même principe pour la personne qui suit les tiers : la ligne **Sécurité des fournisseurs** ouvre
les risques fournisseurs, les évaluations, les questionnaires, la posture et les signalements des
fournisseurs, ainsi que l'onglet sécurité de la fiche fournisseur. Donnez-lui aussi, dans l'onglet
**Gestion** du profil, la lecture des **Fournisseurs**. À la mise à jour, cette ligne reprend
également les cases des **Registres sensibles**.

Pour un auditeur interne, la ligne **Audits** ouvre les audits, le programme d'audit, les demandes
de preuves des auditeurs et l'échantillonnage de certification ; les constats de certification
demandent aussi **Non-conformités et amélioration**, et les preuves des mesures **Mesures de sécurité**. Sans la ligne **Personnel et
sensibilisation**, le programme d'audit montre la qualification de chaque auditeur, sans le détail
de ses formations. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC
(réglages)**.

Pour le responsable qualité, la ligne **Non-conformités et amélioration** ouvre les
non-conformités et leurs actions correctives, le stock d'écarts, les objectifs de sécurité et les
revues de direction. Sans elle, les constats d'un audit et les non-conformités rattachées à une
liste de contrôle, à un contrôle physique ou à un test de mesure ne sont plus montrés ailleurs non
plus. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC (réglages)**.

Pour le rédacteur des politiques, la ligne **Politiques et procédures** ouvre les politiques,
leurs modèles et leurs approbations, les campagnes de prise de connaissance, les procédures
d'exploitation et les applications approuvées. Les approbateurs et les personnes invitées à prendre
connaissance d'une politique n'en ont pas besoin. À la mise à jour, cette ligne reprend les cases
de **Administration du plugin GRC (réglages)**.

Pour la personne qui tient la déclaration d'applicabilité, la ligne **Mesures de sécurité** ouvre
les mesures de l'Annexe A, le cadrage et les versions de la SoA, les tests et les blocages des
mesures, les dérogations, les preuves des mesures et le registre d'informations DORA, avec les
cartes de la SoA du tableau de bord. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC
(réglages)**.

Pour le responsable de la conformité, la ligne **Réglementations** ouvre la page des référentiels,
l'évaluation des autres référentiels, les registres nationaux de NIS2 (ReCyF, ACN, DL 125/2025) et
les référentiels personnalisés, le registre des systèmes d'IA et les homologations, sans l'état
de la SoA. À la mise à jour, cette ligne reprend les
cases de **Administration du plugin GRC (réglages)**.

Pour l'administrateur des identités, la ligne **Accès et comptes** ouvre les revues des accès, les
revues périodiques, l'hygiène des comptes, la couverture MFA et le coffre des comptes à privilèges ;
donnez-lui aussi la lecture des **Utilisateurs**. Les accès aux partages de fichiers demandent en
plus les **Registres sensibles**. À la mise à jour, cette ligne reprend les cases de
**Administration du plugin GRC (réglages)**.

Pour la DSI et les administrateurs, la ligne **Sécurité du parc** ouvre la rubrique du même nom :
produits, rapports de scanners, fin de vie, correctifs, durcissement, supervision, sauvegardes,
surface d'attaque, sécurité physique et développement sécurisé, avec la case **Décider des mises
en production**. Donnez-leur aussi la lecture des **Ordinateurs**, des **Applications** ou des
**Changements** selon les écrans. Les vulnérabilités du parc et les flux réseau demandent en plus
les **Registres sensibles**. À la mise à jour, cette ligne reprend les cases de
**Administration du plugin GRC (réglages)**, décision de mise en production comprise.

Pour le responsable du SMSI, la ligne **Organisation du SMSI** ouvre le contexte, les exigences
des clauses 4 à 10, la matrice des responsabilités, le journal des délégations, les contacts
officiels, les obligations et le centre de confiance. Les contacts officiels montrés dans les plans
de continuité et les scénarios de crise suivent aussi cette ligne. À la mise à jour, elle reprend
les cases de **Administration du plugin GRC (réglages)**.

Pour la direction, la ligne **Pilotage** ouvre la maturité, le calendrier de conformité, les
contrôles de cohérence et la préparation à la certification et à NIS2. Le **Tableau de bord**
s'ouvre à tout profil qui a au moins une ligne de rubrique : chacun n'y voit que les cartes de ses
rubriques, et un message explique quand aucune carte ne lui est permise. À la mise à jour, la ligne
**Pilotage** reprend les cases de **Administration du plugin GRC (réglages)**.

Les modèles de messages de crise et leurs listes de diffusion ont leur propre ligne, **Modèles de
messages de crise** : la communication de crise d'un incident les propose à qui peut la mener, mais
seule cette ligne ouvre la bibliothèque pour la consulter ou la modifier. À la mise à jour, elle
reprend les cases de **Administration du plugin GRC (réglages)**.

La ligne **Administration du plugin GRC (réglages)** (anciennement « Gouvernance de la sécurité
(SMSI) ») ne porte plus que :

- les réglages du plugin : page **Configuration** et ses onglets, import et export du fichier de
  réglages, normes actives, échelles de cotation, profils prêts à l'emploi, et les liens
  **Réglages** des écrans (activation des référentiels personnalisés, fin de vie, Dependency-Track
  et SBOM, imports des alertes EDR, délégations et politique des tunnels VPN, avec les droits de
  GLPI ou de la rubrique qu'ils demandent en plus) ;
- les écrans sans ligne propre : classification C/I/A des actifs, questionnaires clients et leurs
  réponses, playbooks de remédiation et leurs étapes ;
- les notes de ces écrans (cases **Lire les notes** et **Modifier les notes** de la ligne).

Le tableau de bord s'ouvre avec cette ligne ou avec n'importe quelle ligne de rubrique. Ne la
donnez qu'aux administrateurs du plugin.

### Étape 169 : Rapport PDF des vulnérabilités du parc pour la direction (mesure A.8.8)

La page des vulnérabilités du parc se résume en un PDF de quelques pages pour la direction, à
verser comme preuve de la mesure A.8.8.

1. Ouvrez Sécurité technique > **Vulnérabilités du parc**. Choisissez si besoin un filtre :
   **Toutes**, **Prioritaires** ou **Délai dépassé**.
2. Cliquez sur **Rapport PDF pour la direction**, en haut à droite. Le rapport reprend les droits,
   les entités et le filtre affichés : une vulnérabilité que vous ne voyez pas sur la page n'est
   jamais dans le PDF.
3. En tête, le pourcentage d'installations à jour, en vert à partir de 90 %, en orange à partir de
   70 %, en rouge en dessous, et une phrase sur l'état du parc. Une vulnérabilité exploitée (CISA
   KEV) l'emporte sur le pourcentage : la phrase demande de la corriger d'abord.
4. Suivent les tuiles de la page (vulnérabilités connues, prioritaires, exploitées, versions
   vérifiées, délais de correction) et l'historique des six derniers mois : vulnérabilités
   détectées, corrigées et encore ouvertes à la fin de chaque mois.
5. **Que faire d'abord ?** liste dix logiciels, les plus urgents d'abord, avec la raison
   (exploitée, délai dépassé, CVSS critique), le nombre de postes, l'échéance CISA et le ticket.
6. Viennent ensuite les 10 vulnérabilités les plus graves, les exploitées d'abord avec leur
   échéance CISA, puis les logiciels qui demandent une action ou une mise à jour.
7. L'export est journalisé dans le journal d'actions du plugin. Rien n'est conservé ni envoyé :
   le rapport est calculé à la demande.
8. Sur la page, le nombre de postes d'une vulnérabilité ou d'une version installée ouvre la liste
   des postes qui ont le logiciel : version, architecture, adresse IP de contact de l'agent
   d'inventaire et date du dernier inventaire. L'adresse IP n'apparaît qu'avec le droit de lecture
   des ordinateurs. **Exporter en CSV** et **Exporter en PDF** reprennent les mêmes colonnes.

### Étape 170 : Choisir les normes gérées par le plugin

Toutes les organisations n'ont pas besoin de toutes les normes : certaines ne pilotent que leur SMSI
(ISO/IEC 27001), d'autres y ajoutent le RGPD ou la qualité (ISO 9001). Le plugin ne montre que les
normes que vous activez.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Général**, encadré **Normes actives**.
   Il est visible avec le droit de lire la configuration du plugin ; l'enregistrement demande le
   droit de la modifier.
2. Chaque norme a sa case, avec un badge **Active** ou **Inactive** : ISO/IEC 27001 (SMSI),
   ISO 9001 (qualité), ISO 14001 (environnement), ISO 45001 (santé et sécurité au travail), TAPA
   (sûreté de la chaîne logistique) et RGPD (protection des données personnelles).
3. Cochez les normes à gérer, puis cliquez sur **Enregistrer**. Gardez-en au moins une : sans
   aucune case cochée, rien n'est modifié et un message le signale.

Le réglage vaut pour toute l'installation. Désactiver une norme ne supprime aucune donnée : la
réactiver retrouve toutes ses fiches. Après une mise à jour, rien ne change : le SMSI reste actif,
et le RGPD aussi dès que son registre contient une fiche.

Quand le RGPD n'est pas actif, la rubrique **Vie privée (RGPD)** disparaît du menu, avec ses écrans
et ses onglets sur les autres fiches ; une ancienne adresse d'une de ses pages affiche un message
qui nomme la norme et indique où l'activer. Le droit **Protection des données personnelles** n'est
plus affiché dans l'onglet **GRC Manager** des profils, sans être modifié. Les autres personnes
voient le nouveau menu à leur prochaine connexion.

Sans ISO/IEC 27001 (ISO 9001 seule, par exemple), le cadrage et les approbations de la Déclaration
d'applicabilité ne sont plus proposés, la liste de démarrage ne demande plus de cadrer la SoA, et
les libellés propres au SMSI deviennent neutres : le droit commun s'appelle **Gouvernance, risques
et conformité**, la rubrique **Organisation du système de management**, la vue du tableau de bord
**Vue d'ensemble**. Les risques, mesures, audits, non-conformités et documents restent disponibles.
La rubrique des mesures s'appelle alors **Mesures de sécurité** : l'en-tête de la liste ne cite plus
la Déclaration d'applicabilité et le bouton **Approbation par la direction** n'est plus affiché.
**Mon espace GRC** et le récapitulatif par e-mail ne proposent plus d'approuver une version de la
SoA en attente.

Les écrans de l'organisation suivent la même règle : le bloc **Rôles du SMSI** de l'onglet
**Personnes et politiques** devient **Rôles du système de management**, la matrice des
responsabilités (page, PDF, archive et e-mail de prise de connaissance) parle des **activités du
système de management**, la page des compétences des **fonctions du système de management**, et
**Mon espace GRC** affiche **Mes responsabilités dans le système de management**. L'aide de ces
pages cite les articles 5.3 et 7.2 des normes ISO de systèmes de management au lieu d'ISO/IEC
27001. Avec ISO/IEC 27001 active, ces écrans parlent toujours du SMSI.

Les écrans des audits aussi : la grille d'audit propose les **exigences du système de management
(articles 4 à 10)**, la page de couverture et le programme d'audit parlent des exigences et des
processus du système de management, comme l'échantillonnage de certification et les règles de
couverture. Le groupe qui lit les documents de tous les audits (bloc **Audits internes** de
l'onglet **Mesures, audits et preuves** de la configuration, onglets **Équipe** et **Grille d'audit** d'un audit) s'appelle **Groupe d'accès
à tous les audits** au lieu de **Groupe RSSI**. L'aide des pages des audits, du programme et de
l'échantillonnage cite les articles 9.2 et 9.2.2 des normes ISO de systèmes de management et
ISO/IEC 17021-1 au lieu d'ISO/IEC 27001 et 27006-1.

Le tableau de bord suit les normes actives. ISO 9001, ISO 14001, ISO 45001, TAPA et le RGPD ont
chacun trois cartes (non-conformités ouvertes, audits internes par statut, objectifs par statut)
qui ne comptent que les objets rattachés à la norme ; elles sont placées sur la vue d'ensemble, une
rangée par norme active. Les cartes de la Déclaration d'applicabilité ne sont placées que si
ISO/IEC 27001 est active. Les cartes communes (risques, non-conformités, actions, audits) restent
toujours. Activer une norme ajoute ses cartes à une place libre ; la désactiver ne retire rien de
votre tableau de bord : ses cartes sont seulement masquées.

Sans ISO/IEC 27001, les écrans de pilotage parlent aussi du système de management : le tableau de
bord s'appelle **GRC Manager - Vue d'ensemble** et ses cartes **Écarts de cohérence du système de
management** et **Objectifs du système de management par statut** ; la page et le rapport PDF des
**Contrôles de cohérence du système de management** ; sur la page **Score de maturité**, les
composantes **Mesures applicables mises en œuvre** et **Exigences du système de management
(articles 4 à 10) conformes** et le graphique **Mise en œuvre des mesures par thème** ; le dossier
de revue de direction (PDF) et le rapport du contexte (colonnes **Effet sur le système de
management**, **Exigences retenues par le système de management**, **Liens avec le système de
management**). Les rappels des tests d'efficacité et l'escalade des tests automatisés préviennent
le **groupe d'accès à tous les audits** au lieu du **groupe RSSI**. Le tableau de bord prend son
nouveau nom quand vous enregistrez les normes actives, sauf si vous l'avez renommé vous-même.
Dans ce cas, l'onglet **Référentiels** de la configuration ne propose plus l'Annexe A
d'ISO/IEC 27001 : sa case est grisée, marquée **Norme inactive**, avec un lien vers l'encadré
**Normes actives**. Elle garde son état, et les mesures déjà créées restent avec leurs données.
NIS2, DORA et les référentiels personnalisés restent disponibles.

Sans ISO/IEC 27001, le groupe RSSI garde son rôle : il lit tous les audits et reçoit les alertes
(sauvegardes attendues, fuites de données, vulnérabilités du parc, indicateurs de risque, tests de
reprise des processus). Il s'appelle alors **Groupe d'accès à tous les audits** et se choisit dans le
bloc **Audits internes** de l'onglet **Mesures, audits et preuves** de la configuration. Les aides de ces alertes, les copies des quiz de formation et
les destinataires des notifications de GLPI portent ce nom. La liste de démarrage ne l'exige pas.

Les autres écrans propres à ISO/IEC 27001 suivent la même règle : sans la norme, le **pack de
preuves** pour l'auditeur, l'**export OSCAL** de la Déclaration d'applicabilité et le référentiel
**HDS** (dont la certification s'appuie sur ISO/IEC 27001 : sa case est grisée comme celle de
l'Annexe A) ne sont plus proposés, et leurs anciennes adresses sont refusées. Les articles 4 à 10,
communs aux normes de systèmes de management, restent proposés sous le nom **Exigences du système
de management (articles 4 à 10)**. L'aide des pages communes (contexte, obligations de conformité, politiques, objectifs,
compétences, formations, revue de direction, non-conformités) cite les articles des normes ISO de
systèmes de management au lieu d'ISO/IEC 27001 ; le tableau de bord, le score de maturité, les
contrôles de cohérence, la préparation à la certification et les imports de scanners et du cloud
parlent du **système de management**.

## Donner l'accès à une norme

Dans **Administration > Profils**, onglet **GRC Manager**, chaque norme active a une ligne
**Norme : ...** avec une seule case **Accès**. Elle limite le profil aux écrans et aux données des
normes cochées ; ce qu'il peut y faire (lire, créer, modifier, supprimer) suit toujours les lignes
des rubriques. Par exemple, un profil qui a la rubrique **Mesures de sécurité (SoA)** sans l'accès
au SMSI voit les mesures, mais pas la Déclaration d'applicabilité, propre à ISO/IEC 27001. Le RGPD
garde sa ligne **Protection des données personnelles**.

À la mise à jour, chaque profil qui avait déjà un accès au module reçoit l'accès au SMSI ; aucune
autre norme n'est donnée, sauf au Super-Admin. Cochez l'accès ISO 9001 pour votre responsable
qualité, par exemple.

Les audits, non-conformités, objectifs, revues de direction et politiques sont communs à plusieurs
normes, comme les enjeux et parties intéressées du contexte de l'organisation et les obligations
légales, réglementaires et contractuelles. Un objet rattaché à une norme n'est visible que des profils qui y ont accès ; un objet sans
rattachement est visible de tout profil qui a accès à au moins une norme.

Pour rattacher un de ces objets, ouvrez son onglet **Normes**, cochez les normes concernées parmi
celles auxquelles vous avez accès, puis cliquez sur **Enregistrer**. Les normes que vous ne voyez pas
restent rattachées. Un objet rattaché garde toujours au moins une norme.

Pour en rattacher plusieurs d'un coup, cochez-les dans leur liste, puis **Actions** > **Rattacher à
une norme** : choisissez la norme et **Ajouter cette norme** ou **Retirer cette norme**. Seuls les
objets que vous pouvez modifier changent ; un objet qui perdrait sa dernière norme reste inchangé.

Pour filtrer par norme :

- dans une liste, ajoutez le critère **Normes** (**est**, **n'est pas**, **contient**) ; il
  s'affiche aussi en colonne et suit les exports CSV, PDF et ODS. **Normes est ISO 9001** ne
  retient que les objets rattachés à ISO 9001 ; la valeur **Sans rattachement** retrouve ceux qui
  n'ont aucune norme ;
- sur le tableau de bord, ajoutez le filtre **Norme** : les cartes des audits, non-conformités et
  actions, objectifs, revues de direction, politiques et obligations ne comptent plus que les objets
  de cette norme et ceux sans rattachement, qui relèvent de toute norme.

Seules les normes actives auxquelles votre profil a accès sont proposées : le filtre ne montre
jamais plus que ce que vous voyez déjà.

La même règle vaut partout où ces objets apparaissent : cartes du tableau de bord, **Mon espace** et
son récapitulatif par courriel, rapport PDF du programme d'audit, dossier de revue de direction,
assistant (MCP). Les rappels envoyés par courriel (action corrective en retard, revue de politique
due, preuve d'audit déposée) ne partent qu'aux personnes qui ont accès à l'une des normes de
l'objet ; pour un objet sans rattachement, rien ne change. Les parties intéressées et les
obligations la suivent aussi dans le calendrier de conformité, les contacts officiels et la
communication de crise, la couverture des journaux et leurs rappels de revue.

Les indicateurs calculés suivent la même règle : score de maturité, préparation NIS2 et ISO 27001,
contrôle de cohérence et stock des écarts ne comptent que les objets de vos normes, plus ceux qui
n'en ont aucune. Un responsable qualité seul n'y voit donc pas compter un audit ou une
non-conformité rattachés uniquement au SMSI.

## Revue de direction et rapports par norme

Une revue de direction rattachée à une ou plusieurs normes (onglet **Normes** de la revue) prépare
son dossier pour ces normes seulement. L'onglet **Dossier préparatoire** affiche les normes de la
revue ; le PDF archivé, le diaporama PowerPoint, les actions des revues précédentes et la liste
**Objectifs examinés** du formulaire ne reprennent que les objets de ces normes, plus ceux sans
rattachement, toujours dans la limite de vos droits et des entités de la revue. Sans ISO/IEC 27001
parmi les normes de la revue, les sections propres au SMSI (indicateurs de risque et incidents de
sécurité, risques, Déclaration d'applicabilité, maturité et cohérence) n'y figurent pas. Une revue
sans rattachement garde le dossier habituel.

Trois rapports se font aussi pour une norme choisie :

- **Stock des écarts** : choisissez la **Norme** dans les filtres, puis **Appliquer** ; l'écran, les
  exports CSV et PDF et l'archive comme preuve ne comptent plus que les écarts de cette norme et
  ceux sans rattachement ;
- **Préparation à la certification** : choisissez la **Norme** en haut de la page ; les étapes, le
  score et le PDF sont ceux de cette norme (sans la SoA ni l'exercice de crise, propres au SMSI,
  pour ISO 9001 par exemple) ;
- **Audits** : le bouton **Export PDF** de la liste propose **Toutes mes normes** ou une norme ; le
  rapport du programme d'audit ne reprend alors que ses audits et constats.

Le choix n'apparaît qu'à partir de deux normes accessibles ; sans choix, les rapports sont
inchangés. Une norme inactive ou à laquelle votre profil n'a pas accès est refusée.

Avec ISO 9001 seule, ces écrans parlent du système de management, sans libellé propre au SMSI :
**Objectifs**, **Objectifs examinés**, **Retenu par le système de management** dans le contexte, et
les contrôles de l'Annexe A ne sont plus proposés sur la fiche d'un audit. L'encadré « À quoi sert
cette page ? » ne renvoie plus aux articles d'ISO/IEC 27001 quand votre profil n'a pas accès au SMSI.

### Étape 171 : Tenir le registre des traitements au format du modèle de la CNIL (RGPD, article 30)

La CNIL propose un modèle de registre : le **modèle de registre simplifié**
(`registre-traitement-simplifie.ods`, fichier du 18/02/2020), à télécharger depuis sa page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement).
GRC Manager exporte votre registre avec les mêmes onglets, lignes et colonnes.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, cadre
   **Registre des traitements : responsable, représentant et DPO**. Il n'apparaît qu'avec le droit
   du registre des traitements ; le modifier demande le droit de modifier ce registre.
2. Choisissez l'entité puis cliquez sur **Afficher cette entité**. Renseignez le **responsable de
   traitement**, le **délégué à la protection des données** (avec sa société s'il est externe) et,
   seulement si le responsable est établi hors de l'Union européenne, son **représentant**.
   Enregistrez. Une entité sans coordonnées propres reprend celles de l'entité parente la plus
   proche (badge **D'une entité parente**).
3. Dans chaque fiche du registre (**GRC > Vie privée (RGPD) > Registre des traitements**),
   complétez si besoin les **sous-finalités** (une par ligne) et, pour un transfert hors UE, la
   **documentation des garanties** (contrat, annexe).
4. Sur la liste du registre, cliquez sur **Export au format CNIL (ODS)**. Le classeur contient :
   - l'onglet **Liste des traitements** : vos coordonnées, celles du représentant et du DPO, puis une
     ligne par traitement (nom, référence, dates de création et de mise à jour de la fiche,
     finalités, données sensibles oui ou non) ;
   - une **fiche de registre** par traitement : description, acteurs, finalité principale et
     sous-finalités, catégories de données avec leur durée de conservation, données sensibles,
     personnes concernées, destinataires, mesures de sécurité (texte de la fiche et mesures de la
     SoA liées) et transferts hors UE ;
   - l'onglet **À propos de ce fichier**, qui cite le modèle suivi et la date de l'export.

Le fichier s'ouvre dans LibreOffice Calc, Excel ou tout tableur. L'**Export PDF** reprend désormais
les mêmes coordonnées en tête du document. Chaque export est inscrit au journal d'audit et dans
**Administration > Journaux**. Seules les fiches de vos entités figurent dans l'export, et un
élément lié que vous ne pouvez pas lire n'y est pas nommé.

Correspondance avec le modèle : le numéro de sécurité sociale, rangé dans les données sensibles de
la fiche GRC, apparaît parmi les catégories de données comme dans le modèle ; la durée de
conservation de la fiche est reprise sur chaque catégorie ; le type de destinataire est laissé vide
(les destinataires de la fiche sont repris dans la colonne « Précisions »).

### Étape 172 : Importer un registre des traitements rempli dans le modèle de la CNIL

Vous tenez déjà votre registre dans le **modèle de registre simplifié** de la CNIL
(`registre-traitement-simplifie.ods`, fichier du 18/02/2020, page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement)) ?
GRC Manager le reprend sans ressaisie. Il faut le droit de **modifier** le registre des traitements.

1. Ouvrez **GRC > Vie privée (RGPD) > Registre des traitements** et cliquez sur **Importer un
   registre au format CNIL**.
2. Choisissez l'**entité** qui recevra les traitements, puis le fichier. Seul le format
   OpenDocument (`.ods`, 5 Mo au plus) est accepté : depuis Excel, faites **Fichier > Enregistrer
   sous > Feuille de calcul OpenDocument**. Un fichier obtenu par **Export au format CNIL (ODS)**
   convient aussi.
3. Cliquez sur **Montrer les différences**. Rien n'est encore modifié : chaque traitement du fichier est affiché
   avec son statut (**Nouveau**, **À compléter**, **Identique** ou **Non autorisé**) et, champ par
   champ, l'ancienne et la nouvelle valeur. Les coordonnées du responsable, du représentant et du
   DPO figurent aussi en tête de l'aperçu.
4. Décochez les lignes à ignorer puis cliquez sur **Appliquer les lignes cochées**. Le bilan
   indique les traitements créés et mis à jour ; l'import est inscrit au journal d'audit.

Ce qui est repris : la liste des traitements (nom, référence, finalités) et chaque fiche de
registre remplie (finalité principale et sous-finalités, responsables conjoints, catégories de
données avec leur description et leur durée de conservation, données sensibles, catégories de
personnes, destinataires, mesures de sécurité, transferts hors UE avec les pays, le type de
garanties et leur documentation). Les lignes et la fiche d'exemple de la CNIL sont ignorées.

Règles à connaître :

- un traitement existe déjà dans l'entité s'il a la même référence (sinon le même nom) : il est
  complété, jamais vidé, car un champ vide du fichier ne change rien ;
- une catégorie de données n'est retenue que si sa description ou sa durée de conservation est
  remplie, comme dans le modèle ;
- une catégorie de personnes inconnue de GRC est rangée dans **Autres** ;
- le fichier est contrôlé avant lecture (taille, type, contenu) et n'est jamais conservé.

#### Reprendre le registre tenu dans un autre plugin

Si votre registre est tenu dans le plugin **DPO Register** (dporegister) ou **GDPR Records of
Processing Activities** (gdprropa), la même page le reprend, sans fichier : cadre **Reprendre le
registre d'un autre plugin**, choisissez l'entité et le plugin, puis **Montrer les différences**.
Il faut aussi le droit de lecture de ce plugin. Ses tables sont seulement lues, jamais modifiées.

Sont repris les traitements de l'entité (hors corbeille) avec leur finalité, leurs bases légales,
catégories de données (sensibles comprises), durées de conservation, destinataires, transferts hors
UE, catégories de personnes, mesures de sécurité et responsables conjoints, ainsi que les logiciels
et fournisseurs reliés, et le DPO, le représentant et la raison sociale de l'entité. Une catégorie
sans équivalent dans GRC est rangée dans **Autres**, son nom restant dans le détail des données.

### Étape 173 : Suivre l'étalonnage des équipements de mesure (ISO 9001)

Avec ISO 9001 active, le menu GRC a une rubrique **Qualité (ISO 9001)**. Sa première page,
**Équipements de mesure**, suit les instruments dont les mesures doivent être fiables (exigence 7.1.5
de la norme) : balances, thermomètres, analyseurs, bancs de test...

1. Donnez le droit à votre responsable qualité : **Administration > Profils**, onglet **GRC Manager**,
   ligne **Qualité, ISO 9001** (lecture, création, modification, suppression), et la case **Accès**
   de la ligne **Norme : ISO 9001**. À l'installation, seul le Super-Admin a ce droit. La ligne n'est
   proposée que si ISO 9001 est active.
2. Ouvrez la fiche d'un périphérique, d'un matériel réseau, d'un ordinateur ou d'un équipement passif,
   onglet **Étalonnage**. Le parc n'est pas recopié : un matériel devient un équipement de mesure quand
   il a un plan d'étalonnage. Indiquez la **périodicité** (en mois), le **délai d'alerte** avant
   l'échéance, le **responsable** et, si besoin, une première échéance, puis cliquez sur **Suivre comme
   équipement de mesure**.
3. Ajoutez le certificat dans l'onglet **Documents** du matériel, puis, dans l'onglet **Étalonnage**,
   enregistrez l'étalonnage ou la vérification : date, résultat (**Conforme**, **Ajusté, puis
   conforme**, **Non conforme**), organisme ou personne, référence et document du certificat.
   L'échéance suivante est la date plus la périodicité, sauf si vous en saisissez une autre.
4. Un résultat **Non conforme** propose le bouton **Créer une non-conformité** : la non-conformité est
   rattachée à ISO 9001, avec l'exigence 7.1.5, pour vérifier les mesures faites depuis le dernier
   étalonnage conforme.

La page **Qualité (ISO 9001) > Équipements de mesure** liste les équipements de vos entités : ceux
dont le dernier étalonnage est **Non conforme : ne pas utiliser** d'abord, puis en retard, bientôt
dus, à jour et sans échéance ; une carte par statut filtre la liste. La
tâche automatique **calibrationdue** prévient chaque jour le responsable d'un équipement qui entre
dans le délai d'alerte ou passe en retard, puis une fois par mois tant qu'il le reste. Le courriel
ne part qu'aux personnes qui ont la rubrique **Qualité** et l'accès à ISO 9001 dans l'entité de
l'équipement ; d'autres destinataires peuvent être ajoutés à la notification **Équipement de mesure
à étalonner**. Quand ISO 9001 n'est pas active, la rubrique, l'onglet et l'alerte disparaissent, sans
perte de données.

### Étape 174 : Maîtriser les produits et services non conformes (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Éléments de sortie
non conformes** (exigence 8.7 de la norme) : un produit livré ou un service rendu qui ne répond pas
aux exigences est enregistré, puis une personne habilitée décide de ce qu'on en fait, pour qu'il ne
soit ni utilisé ni livré par erreur.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   173). Les personnes habilitées à décider ont ces deux droits dans
   l'entité de l'élément.
2. Cliquez sur **Enregistrer un élément non conforme**. Indiquez le **produit ou service** (par
   exemple « Livraison de 20 portables configurés »), au besoin le logiciel, l'application, le
   matériel ou le contrat de GLPI concerné, la **date de détection**, qui l'a détecté, la **quantité
   ou le lot** et une description. Choisissez la **personne habilitée à décider** : elle reçoit la
   notification **Décision attendue sur un élément de sortie non conforme**.
3. La personne habilitée enregistre la **décision** (reprise ou correction, dérogation ou acceptation
   par le client, rebut, retour ou rappel, autre), sa date, sa **justification** et si le **client
   est informé**, puis passe le statut à **Décidé**. Une dérogation ou une autre décision doit être
   justifiée ; une dérogation ou un rappel suppose le client informé.
4. Une fois l'élément traité, passez-le à **Clos**. Un élément ne peut pas être clos sans décision.
5. Si la cause doit être analysée, cliquez sur **Créer la non-conformité** : elle est rattachée à
   ISO 9001, avec l'exigence 8.7, et son action corrective se suit dans le registre des
   non-conformités. Vous pouvez aussi lier une non-conformité existante.

Dans l'onglet **Étalonnage** d'un matériel, un étalonnage **Non conforme** propose **Ouvrir un élément
non conforme**, prérempli, pour vérifier les mesures faites avec l'équipement depuis son dernier
étalonnage conforme. La liste montre un compteur par statut ; ses filtres (statut, décision) et ses
exports CSV et PDF sont ceux de GLPI. La carte **Éléments de sortie non conformes ouverts** peut être
ajoutée au tableau de bord. Rien ne change automatiquement : le statut est toujours choisi par
l'utilisateur.

### Étape 175 : Écrire la politique de sauvegarde par type d'actif et suivre les écarts (mesure A.8.13)

Un profil de sauvegarde écrit ce qui est attendu pour un type d'actif : par exemple, des serveurs
critiques sauvegardés toutes les 24 heures, avec un test de restauration tous les 6 mois. La page
de couverture des sauvegardes (voir étape 53) montre ensuite
les actifs qui ne respectent pas leur profil. Il faut le droit de la rubrique Sécurité du parc et la
lecture des ordinateurs ; le droit de modifier la rubrique pour enregistrer les profils.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Profils de sauvegarde
   attendus par type d'actif**. Sur la page de couverture des sauvegardes, le bouton **Définir les
   profils** y mène aussi.
2. Dans **Ajouter un profil**, donnez un nom (par exemple « Serveurs critiques ») et choisissez les
   **actifs visés** : serveurs, postes de travail, matériels réseau ou tous les actifs concernés.
   Vous pouvez préciser un **type d'ordinateur** de GLPI (par exemple « Hyperviseur ») et cocher
   **Actifs critiques seulement**.
3. Partie **Vérifié par GLPI** : l'intervalle maximal entre deux sauvegardes réussies (en heures) et
   la fréquence attendue des tests de restauration (en mois, 0 si aucun test n'est attendu).
4. Partie **Déclaré** : rétention, nombre de copies, copie hors site, hors ligne ou immuable,
   chiffrement. GLPI ne peut pas les vérifier : ils apparaissent comme déclarés dans la preuve.
5. Enregistrez. Pour modifier un profil, changez ses champs ; pour le retirer, cochez **Supprimer ce
   profil**, puis enregistrez.
6. Sur la page **Couverture des sauvegardes**, le cadre **Profils de sauvegarde attendus** compte les
   actifs conformes, en écart et sans profil, puis liste les actifs en écart : sauvegarde moins
   fréquente que le profil, aucune sauvegarde réussie, test de restauration jamais fait, trop ancien
   ou en échec. Sous l'état de chaque actif, un badge vert « Conforme à son profil » ou ses écarts.
   Chaque actif suit le profil le plus précis qui le vise : type d'ordinateur, puis famille, puis
   actifs critiques seulement.
7. Les écarts ne changent ni l'état principal de l'actif, ni le taux de couverture, ni l'indicateur
   de risque « Actifs critiques sans sauvegarde récente (%) », qui dépendent toujours du RPO. Sur la
   fiche de la mesure A.8.13, le cadre **Profils de sauvegarde attendus** montre les profils et le
   nombre d'actifs en écart.

### Étape 176 : Suivre la satisfaction des clients (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Satisfaction des
clients** (exigence 9.1.2 de la norme) : on y garde la trace de ce que les clients pensent des
produits et services, on l'analyse et on suit les actions décidées.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   173).
2. Cliquez sur **Enregistrer un retour client**. Donnez un **sujet** (par exemple « Enquête annuelle
   de satisfaction » ou « Réclamation pour une livraison en retard »), le **type de retour**
   (enquête de satisfaction, réclamation, compliment, suggestion), le **client ou segment**, la
   **date du retour** et, au besoin, le ticket de GLPI dans lequel le client s'est exprimé.
3. Pour une enquête, renseignez la partie **Résultats de l'enquête** : début de la période couverte,
   nombre de **questionnaires envoyés**, de **répondants** et la **note moyenne sur 5** (une note sur
   10 se divise par 2).
4. Analysez le retour : **responsable du suivi**, **analyse et actions décidées**, puis passez le statut à
   **Analysé, actions en cours**. Une réclamation se clôt une fois la **date de réponse au client**
   renseignée. Si la cause doit être corrigée, cliquez sur **Créer la non-conformité** : elle est
   rattachée à ISO 9001, avec l'exigence 9.1.2, et son action corrective se suit dans le registre des
   non-conformités.

Au-dessus de la liste, choisissez la **période des indicateurs** (3, 6, 12 ou 24 derniers mois) : le
nombre de retours par type, la **note moyenne des enquêtes** (pondérée par le nombre de répondants),
les retours à analyser et les réclamations non closes, chacun menant à la liste filtrée.

Le cadre **Enquêtes de satisfaction des tickets de GLPI** reprend, sans ressaisie, les enquêtes que
GLPI envoie à la clôture des tickets de vos entités : enquêtes envoyées, réponses et taux de réponse,
note moyenne ramenée sur 5, clients satisfaits (4 et plus) et insatisfaits (2 et moins). Il demande le
droit **Statistiques** de GLPI ; les enquêtes s'activent par entité (Administration > Entités >
Assistance). Pour garder ces chiffres comme preuve, cliquez sur **Enregistrer ces résultats** : une
enquête préremplie s'ouvre, enregistrée seulement quand vous l'ajoutez.

La carte **Retours clients à analyser** peut être ajoutée au tableau de bord. Rien ne change
automatiquement : le statut est toujours choisi par l'utilisateur.

### Étape 177 : Être prévenu quand une sauvegarde attendue n'arrive pas (mesure A.8.13)

Une sauvegarde qui échoue se voit ; une sauvegarde qui ne tourne plus du tout passe souvent
inaperçue. L'alerte compare, toutes les heures, la dernière sauvegarde réussie de chaque actif à son
profil de sauvegarde (voir étape 175) et envoie une
notification quand elle est en retard. Il faut le droit de la rubrique Sécurité du parc et la
lecture des ordinateurs ; le droit de modifier la rubrique pour activer l'alerte.

1. Définissez d'abord au moins un profil de sauvegarde (par exemple « Serveurs : une sauvegarde
   réussie au moins toutes les 24 heures »). Un actif sans profil n'est pas surveillé.
2. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Alerte quand une
   sauvegarde attendue n'arrive pas**, juste sous les profils.
3. Cochez **Prévenir quand une sauvegarde attendue n'arrive pas**, puis enregistrez. Le badge passe
   à « Alerte activée » et l'action automatique « backupalert » de GLPI est activée (toutes les
   heures).
4. Les destinataires se règlent dans la notification de GLPI « Sauvegarde attendue non arrivée »
   (lien **Choisir les destinataires**) : par défaut le groupe RSSI de GRC Manager, et vous pouvez
   ajouter des profils, des groupes ou des utilisateurs. Chaque destinataire doit pouvoir lire la
   rubrique Sécurité du parc et les ordinateurs de l'entité des actifs cités.
5. À chaque passage, une notification par entité liste les actifs en retard : nom, dernière
   sauvegarde réussie (ou « aucune sauvegarde réussie connue »), fréquence attendue et profil, avec
   un lien vers la page **Couverture des sauvegardes**.
6. Pas de répétition : un retard n'est signalé qu'une fois. Il l'est de nouveau seulement s'il se
   résout (une sauvegarde réussie arrive à temps, ou le profil change) puis revient. Rien n'est
   modifié automatiquement, et aucune sauvegarde n'est lancée.

### Étape 178 : Remettre un rapport de preuve des sauvegardes par groupe de processus (mesures A.8.13 et A.5.30)

Pour un audit ou un client, la page de couverture des sauvegardes (voir étape
53) produit un rapport PDF regroupé par catégorie de
processus métier (voir étape 35). Il faut le droit de
la rubrique Sécurité du parc, la lecture des ordinateurs et la lecture des processus métier
(rubrique Continuité). Le rapport ne contient que les processus et les actifs des entités que vous
voyez ; il est produit à la demande et n'est pas conservé ; chaque export est tracé dans le journal.

1. Ouvrez Sécurité technique > **Couverture des sauvegardes**, cadre **Rapport de preuve des sauvegardes (PDF)**.
2. Choisissez une **catégorie de processus métier** (ou toutes) et, si besoin, un ou plusieurs
   **processus métier** (Ctrl + clic). Laissez la liste vide pour tous les processus de la catégorie.
3. Choisissez la **version** :
   - **Interne** : pour l'équipe, avec le nom de chaque actif, sa dernière sauvegarde réussie et son
     âge admis (RPO), le travail et l'outil de sauvegarde, son profil attendu et ses écarts, son
     dernier test de restauration, et les noms des fichiers de preuve des tests de reprise ;
   - **Externe** : pour un auditeur ou un client, les mêmes chiffres sans aucun détail technique.
     N'y figurent pas : les noms des actifs, noms d'hôtes et adresses IP, les travaux et les outils
     de sauvegarde, les noms des fichiers de preuve, le nom de la personne qui génère le rapport, ni
     la liste des actifs sans processus (seulement leur nombre). Les noms des processus et des
     catégories restent affichés.
4. Cliquez sur **Générer le PDF**. Le rapport commence par une synthèse chiffrée (actifs concernés,
   taux de sauvegardes récentes, actifs sans sauvegarde récente, conformité aux profils, tests de
   restauration, processus testés et preuves jointes), puis un tableau par catégorie, puis chaque
   processus : RPO, RTO, actifs, dernier test de reprise (dans les objectifs ou au-delà du RTO ou du
   RPO) et présence d'une preuve jointe.
5. Sans filtre, une dernière partie compte les actifs à sauvegarder qu'aucun processus ne cite :
   liez-les dans l'onglet **Dépendances** d'un processus pour qu'ils entrent dans le bon groupe.

### Étape 179 : Évaluer les fournisseurs sur la qualité (ISO 9001)

Avec ISO 9001 active, la maîtrise des prestataires externes (exigence 8.4 de la norme) se fait dans la
fiche du fournisseur de GLPI, sans nouveau registre : l'onglet **Qualité** s'ajoute à côté de l'onglet
**Sécurité**, qui garde les questionnaires et les risques fournisseurs.

1. Il faut le droit **Qualité, ISO 9001**, l'accès à la norme ISO 9001 (voir
   173) et la lecture des fournisseurs.
2. Ouvrez un fournisseur (**Gestion > Fournisseurs**), puis son onglet **Qualité**.
3. Dans **Évaluer ce fournisseur sur la qualité**, choisissez le type (**Sélection d'un nouveau
   fournisseur** pour un premier choix, **Réévaluation périodique** ensuite, ou **Réévaluation après
   un événement**, par exemple après une livraison ratée) et la date.
4. Notez les **critères qualité** de 1 (insuffisant) à 4 (très bon) : conformité des produits et
   services livrés, respect des délais, réactivité et communication, traitement des réclamations et
   des non-conformités, management de la qualité du fournisseur. Laissez **Non évalué** un critère
   qui ne s'applique pas. Le score est la moyenne des critères notés, sur 100.
5. Choisissez la **décision** : **Fournisseur approuvé**, **Fournisseur approuvé sous conditions**
   ou **Fournisseur non approuvé**. Le score n'est qu'un repère (à partir de 75 approuvé, à partir
   de 50 sous conditions) : c'est vous qui décidez. Hors approbation, indiquez les **conditions** à
   remplir ou le **motif**.
6. La **prochaine réévaluation** est proposée un an plus tard ; changez-la au besoin, puis cliquez sur
   **Enregistrer l'évaluation**. L'historique des évaluations reste dans l'onglet, comme preuve.

La page **Évaluations qualité des fournisseurs** de la rubrique **Qualité (ISO 9001)** liste la
dernière décision de chaque fournisseur, avec un compteur par statut : non approuvé, réévaluation en
retard, réévaluation bientôt due (30 jours), à jour. Cliquez sur un compteur pour filtrer la liste.
Sans ISO 9001 active, ni l'onglet ni la page n'apparaissent ; les évaluations sont gardées.

### Étape 180 : Vérifier les licences des composants de vos produits (mesure A.5.32)

Un SBOM indique la licence de chaque composant (voir étape 64).
GRC compare ces licences aux règles de votre organisation : une licence est autorisée, à examiner ou
interdite. Il faut le droit de modifier la configuration du plugin pour écrire les règles, et le
droit de modifier la rubrique Sécurité du parc pour rattacher une dérogation.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Licences des composants
   des SBOM**.
2. **Licences sans règle** : gardez « À examiner » (recommandé). Une licence que vous n'avez pas
   encore classée n'est ainsi jamais considérée comme autorisée.
3. **Ajouter des licences** : tapez les identifiants SPDX séparés par des virgules (par exemple
   `MIT, Apache-2.0, BSD-3-Clause`), choisissez **Autorisée**, puis **Ajouter**. La liste proposée
   pendant la saisie est la liste officielle SPDX ; un identifiant inconnu est refusé avec un message.
   Vous pouvez aussi écrire une licence avec son exception (`GPL-2.0-only WITH
   Classpath-exception-2.0`) ou une licence propre à votre organisation (`LicenseRef-...`).
4. **Appliquer une famille de copyleft** : choisissez par exemple « Copyleft réseau » et
   **Interdite**, puis **Appliquer**. Une règle est créée pour chaque licence de la famille (AGPL,
   EUPL, OSL...) ; vous pouvez ensuite retirer chacune d'elles avec sa croix.
5. Ouvrez une application qui a un SBOM (Parc > Applications), onglet **SBOM et VEX**. L'en-tête de
   chaque version montre les licences interdites (badge rouge) et à examiner (badge orange). Le
   tableau **Licences des composants** liste les composants à traiter, avec la licence en cause.
   Dans la liste complète des composants, la colonne **Règle de licence** donne le statut de chacun.
6. Pour accepter un composant malgré tout, créez une dérogation (GRC > Risques > Dérogations), puis
   revenez dans l'onglet : choisissez la dérogation, la version concernée (ou toutes les versions)
   et cliquez sur le bouton de rattachement. Tant que la dérogation est en cours, le composant
   apparaît « Couverte par une dérogation » (badge bleu).
7. Sur la fiche de la mesure A.5.32 et sur la page du registre du développement sécurisé, l'encadré
   **Licences des composants des SBOM** compte les licences interdites, à examiner et autorisées de
   la dernière version de chaque produit.

Règles de lecture : avec `A AND B`, les deux licences s'appliquent et la règle la plus stricte
l'emporte ; avec `A OR B`, vous pouvez choisir, la règle la plus favorable l'emporte. Tout est
calculé dans GLPI, rien n'est envoyé à l'extérieur.

### Étape 181 : Recevoir les SBOM et VEX de vos fournisseurs et les rapprocher de votre parc (mesures A.5.21 et A.8.8)

Les éditeurs et intégrateurs livrent de plus en plus la nomenclature logicielle (SBOM) de leurs
produits, et des documents VEX qui disent quelles vulnérabilités de leurs composants vous concernent
vraiment. GRC les range sur la fiche du fournisseur, avec le même onglet que pour vos propres
produits (64).

1. Ouvrez le fournisseur dans **Gestion > Fournisseurs**, onglet **SBOM et VEX**.
2. Dans **Importer un SBOM**, choisissez le fichier reçu : CycloneDX en JSON ou en XML, ou SPDX 2.3
   en JSON. Laissez **Version du produit** vide : elle est lue dans le fichier (sinon, saisissez-la).
   Le fichier est refusé s'il dépasse 10 Mo, s'il liste plus de 10 000 composants ou s'il s'agit
   d'un XML qui déclare des entités.
3. La carte du produit indique son **rapprochement avec le parc** :
   - **Rapproché du parc** : un seul logiciel correspond, par identifiant CPE (produits et alias
     de la veille du parc), par purl ou par nom. Le lien ouvre le logiciel, et un badge dit si la
     version est installée et sur combien de postes ;
   - **Ambigu** : plusieurs logiciels portent ce nom (par exemple dans deux entités) ; choisissez
     le bon dans la liste et cliquez sur **Rattacher à ce logiciel** ;
   - **Non trouvé dans le parc** : choisissez le logiciel dans la liste déroulante, ou laissez-le
     tel quel si vous n'utilisez pas encore ce produit.
4. Les **vulnérabilités connues des composants** sont celles que cite le fichier et celles que la
   veille du parc connaît pour ces composants et ces versions. Importez ensuite le document VEX du
   fournisseur dans **Importer un document VEX** (CycloneDX VEX, OpenVEX ou CSAF VEX) en choisissant
   le produit : le statut donné par le fournisseur (affecté, non affecté, corrigé, en cours
   d'analyse) s'affiche en face de chaque vulnérabilité, et les compteurs **affecté(s)** et **sans
   déclaration VEX** de la carte changent en conséquence.
5. Quand le fournisseur envoie une version corrigée de la même nomenclature, réimportez-la :
   elle **remplace** la précédente (même produit, même version), sans doublon. Un logiciel choisi
   à la main reste choisi. Les déclarations d'un document VEX importé à part, ou saisies dans
   l'onglet, sont **conservées** : l'analyse intégrée au SBOM ne les écrase pas. Entre deux
   documents VEX, c'est le plus récent selon la date écrite dans le document qui l'emporte, même
   s'il est importé avant l'autre.
6. L'onglet **Sécurité** du fournisseur affiche un badge **SBOM absent** tant qu'aucun fichier n'a
   été reçu, et la fiche de la mesure A.5.21 compte les fournisseurs qui ont envoyé un SBOM.
7. Les **règles de licence** réglées pour vos propres produits
   (64) s'appliquent aussi aux nomenclatures des
   fournisseurs : chaque carte affiche les licences interdites ou à examiner, et une dérogation peut
   couvrir un composant. La fiche de la mesure A.5.32 compte ces produits avec les vôtres.

### Étape 182 : Relier directement deux référentiels par une table de correspondance

Quand vous suivez plusieurs référentiels (NIS2 et le NIST CSF, ISO 9001 et NIS2, un référentiel de
groupe importé (92) et un référentiel intégré), passer par
l'Annexe A de l'ISO 27001 pour les relier fait perdre de la précision. Une table de correspondance
relie directement les exigences des deux référentiels.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre
   **Correspondances entre référentiels**. La liste des référentiels proposés suit les référentiels
   activés et les normes actives (170).
2. Préparez un fichier CSV avec une paire d'exigences par ligne et les colonnes `source_code`
   (code dans le référentiel source, par exemple `21.2.a` pour NIS2), `target_code` (code dans le
   référentiel cible, par exemple `GV.RM-01` pour le NIST CSF), `relationship` et `comment`
   (facultatives). La relation vaut `equivalent`, `subset` (l'exigence source est couverte par la
   cible), `superset` (elle couvre la cible), `partial`, ou reste vide si la table ne le dit pas.
3. Si vous partez d'une table publiée, téléchargez-la chez son éditeur, par exemple le programme
   OLIR du NIST (https://csrc.nist.gov/projects/olir) ou le guide technique de l'ENISA pour le
   règlement d'exécution (UE) 2024/2690
   (https://www.enisa.europa.eu/publications/nis2-technical-implementation-guidance), et
   vérifiez sa licence. Le plugin n'en livre aucune.
4. Dans **Importer une table de correspondance**, donnez un nom, choisissez le **Référentiel
   source** et le **Référentiel cible**, renseignez la **Source de la table** et sa **Licence**,
   choisissez le fichier puis cliquez sur **Analyser le fichier**. Rien n'est encore enregistré.
5. L'analyse montre les lignes rejetées (exigence inconnue du référentiel, relation inconnue, paire
   en double) et les paires lues. Quand le plugin ne connaît pas la liste des exigences d'un
   référentiel (une norme de système de management par exemple), un avertissement indique que les
   codes sont gardés tels quels. Cliquez sur **Confirmer l'import**.
6. La consultation se fait dans le menu du plugin, **Réglementations > Correspondances entre
   référentiels**. Dans **Correspondances d'une exigence**, choisissez un référentiel, saisissez un code d'exigence et cliquez sur
   **Rechercher** : toutes les tables qui contiennent cette exigence s'affichent, dans les deux
   sens, avec la relation vue depuis l'exigence cherchée. Le code peut être saisi en minuscules.
7. La liste **Tables de correspondance importées** donne le nombre de paires, la source et la
   licence de chaque table ; cliquez sur son nom pour lire ses paires. La suppression se fait dans
   la configuration ; l'import et la suppression sont inscrits au journal d'audit.

### Étape 183 : Importer une table de correspondance publiée au format OSCAL

Certains éditeurs publient leurs tables de correspondance au format OSCAL Control Mapping du NIST
(objet `mapping-collection`) plutôt qu'en tableur. Le même cadre que pour le CSV
(182) les importe sans conversion.

1. Téléchargez la table chez son éditeur, au format JSON, XML ou YAML, et vérifiez sa licence. Le
   fichier ne doit pas dépasser 2 Mo. La description du format est publiée par le NIST :
   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/
2. Si l'un des deux référentiels est un catalogue OSCAL, importez-le d'abord comme référentiel
   personnalisé (92) : ses mesures gardent leur identifiant OSCAL,
   ce qui permet de reconnaître `ac-2.1` pour la mesure `AC-02(01)`.
3. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre
   **Correspondances entre référentiels**. Donnez un nom à la table, choisissez le **Référentiel
   source** et le **Référentiel cible** : les adresses des catalogues écrites dans le fichier ne sont
   jamais ouvertes, c'est vous qui dites à quels référentiels du plugin elles correspondent.
4. Choisissez le fichier dans **Fichier CSV ou OSCAL** et cliquez sur **Analyser le fichier**. Si la
   **Source de la table** est vide, le titre du document OSCAL est repris.
5. Le fichier est contrôlé avec le schéma officiel OSCAL 1.2.3 : un fichier non conforme est refusé
   en entier, avec la raison. Un fichier XML qui déclare un DOCTYPE ou des entités est refusé.
6. L'analyse liste les entrées rejetées, repérées par leur numéro (**Entrée OSCAL**) : relation
   `no-relationship`, partie du texte d'une mesure (`statement`) au lieu d'une mesure entière,
   relation inconnue ou d'un autre vocabulaire, exigence inconnue du référentiel. Les relations
   `equal-to` et `equivalent-to` deviennent « équivalente », `subset-of` « couverte par l'autre »,
   `superset-of` « couvre l'autre » et `intersects-with` « recouvrement partiel ».
7. Cliquez sur **Confirmer l'import**. La table se consulte ensuite dans **Réglementations >
   Correspondances entre référentiels**, comme une table importée en CSV.

### Étape 184 : Projeter une évaluation sur un autre référentiel

Une fois une table de correspondance importée (182),
l'évaluation d'un référentiel peut être lue dans un autre : par exemple l'état de vos mesures ISO 27001
vu depuis NIS2, ou depuis le référentiel de sécurité de votre groupe.

1. Ouvrez **Réglementations > Correspondances entre référentiels**, cadre **Projeter une évaluation
   sur un autre référentiel**.
2. Dans **Évaluation de**, choisissez la source : ISO 27001 (Déclaration d'applicabilité de l'entité
   active, avec ses preuves) ou un référentiel personnalisé (son auto-évaluation). Les autres
   référentiels intégrés n'ont pas d'évaluation propre : leur état se lit déjà dans **Évaluation par
   référentiel**. Dans **Projetée sur**, choisissez la cible, puis cliquez sur **Aperçu**.
3. Les badges comptent les exigences de la cible par niveau déduit. Une exigence est **satisfaite**
   seulement si une exigence source qui la couvre entièrement (équivalente, ou plus large) est mise
   en œuvre ; elle est **partiellement satisfaite** si une exigence reliée est faite ou en cours sans
   la couvrir entièrement. La colonne **Déduit de** donne, pour chaque exigence, les exigences source,
   leur relation, leur état et la table utilisée ; **Sans correspondance** signale les exigences
   qu'aucune table ne relie. L'aperçu ne modifie rien.
4. Si la cible est un référentiel personnalisé que vous pouvez modifier, cochez les exigences à
   remplir (seules celles pas encore évaluées peuvent l'être) et cliquez sur **Recopier les niveaux
   cochés dans l'évaluation**. Une évaluation existante n'est jamais remplacée ; le commentaire de
   chaque exigence recopiée cite la source, et la copie est inscrite au journal d'audit.

### Étape 185 : Maîtriser la conception et le développement (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Dossiers de
conception et développement** (exigence 8.3 de la norme) : chaque nouveau produit ou service conçu a
un dossier qui suit un parcours planifié et maîtrisé, de la planification à la validation, avec ses
preuves.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   173).
2. Cliquez sur **Ouvrir un dossier de conception**. Indiquez le **produit ou service conçu** (par
   exemple « Nouveau portail client »), le **responsable de la conception** et, au besoin, le
   **projet GLPI** qui porte le planning, les tâches et l'équipe. Depuis la fiche d'un projet GLPI,
   l'onglet **Dossiers de conception et développement** ouvre un dossier déjà lié au projet.
3. Décrivez la **planification** (8.3.2 : étapes et contrôles prévus, personnes et équipes
   impliquées, dates de début et d'échéance), les **éléments d'entrée** (8.3.3 : exigences
   fonctionnelles, légales, normes, retours des conceptions précédentes) et, plus tard, les
   **éléments de sortie** (8.3.5 : spécifications, plans, critères d'acceptation).
4. Dans l'onglet **Revues, vérifications, validations et modifications**, enregistrez chaque
   **revue de conception**, **vérification** et **validation** (8.3.4) avec sa date, ce qui a été
   contrôlé et le **résultat** (conforme, actions nécessaires, non conforme). Hors résultat conforme,
   les actions décidées sont obligatoires. Une **modification de la conception** (8.3.6) se note avec
   sa raison et la personne qui l'a autorisée.
5. Joignez les comptes rendus, rapports d'essais et plans dans l'onglet **Documents** de GLPI.
6. Si un contrôle trouve un problème, cliquez sur **Créer la non-conformité** : elle est rattachée à
   ISO 9001, avec l'exigence 8.3, et son action corrective se suit dans le registre des
   non-conformités. Vous pouvez aussi lier une non-conformité existante.
7. L'encadré **Étapes de la conception** montre ce qui est fait. Le dossier ne peut passer à
   **Terminé, conception validée** qu'une fois toutes les étapes faites : planification, éléments
   d'entrée et de sortie, au moins une revue et une vérification, et une validation conforme.

La liste montre un compteur par statut ; ses filtres et ses exports CSV et PDF sont ceux de GLPI. La
carte **Conceptions en cours** peut être ajoutée au tableau de bord. Rien ne change automatiquement :
le statut est toujours choisi par l'utilisateur.

### Étape 186 : Prendre soin des biens confiés par les clients et les prestataires (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Biens d'un client ou
d'un prestataire externe** (exigence 8.5.3 de la norme) : un matériel, un logiciel, un document ou des
données prêtés par un client ou un prestataire sont identifiés, vérifiés à la réception, protégés tant
qu'ils sont chez vous, puis restitués ; le propriétaire est prévenu de toute perte ou de tout dommage.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   173).
2. Cliquez sur **Enregistrer un bien reçu**. Décrivez le **bien confié** (par exemple « Serveur de test
   prêté par le client »), le **type de propriétaire** (client ou prestataire externe) et le
   **propriétaire** : un fournisseur de GLPI, ou simplement son nom. Si le bien est au parc GLPI,
   choisissez l'**élément** (ordinateur, périphérique, logiciel, document…) : le parc n'est pas
   recopié. Depuis la fiche d'un élément du parc ou d'un fournisseur, l'onglet **Biens d'un client ou
   d'un prestataire externe** ouvre une fiche déjà remplie.
3. Notez la **date de réception**, l'**état constaté à la réception**, la **protection convenue**
   (stockage, accès, confidentialité) et la **restitution prévue**. Une restitution prévue dépassée est
   signalée sur la fiche.
4. En cas de perte, de dommage ou de bien devenu inutilisable, enregistrez-le dans l'onglet **Pertes,
   dommages et biens inutilisables**, avec la date à laquelle le **propriétaire a été prévenu**. S'il
   ne l'est pas encore, le bouton **Propriétaire prévenu** de l'onglet enregistre la date plus tard.
   Joignez photos et rapports dans l'onglet **Documents**.
5. Cliquez sur **Créer la non-conformité** pour suivre l'action corrective : elle est rattachée à
   ISO 9001, avec l'exigence 8.5.3. Vous pouvez aussi lier une non-conformité existante.
6. Passez le bien à **Restitué à son propriétaire** (avec la date de restitution) ou à **Perdu ou
   inutilisable** (après avoir enregistré l'événement). Ces deux statuts exigent que le propriétaire ait
   été prévenu de chaque événement.

Les données personnelles confiées par un client sont aussi décrites dans le registre des traitements.
La liste montre un compteur par statut ; ses filtres et ses exports sont ceux de GLPI. La carte **Biens
confiés détenus** peut être ajoutée au tableau de bord. Rien ne change automatiquement.

### Étape 187 : Ajouter ISO 27017 et ISO 27018 (cloud) à la déclaration d'applicabilité ISO 27001

Un fournisseur de services cloud certifié ISO 27001 ajoute souvent les mesures d'ISO/IEC 27017
(sécurité des services cloud) et d'ISO/IEC 27018 (données personnelles dans le cloud public, quand il
agit comme sous-traitant) à sa déclaration d'applicabilité, et les fait auditer avec son certificat.
Les deux référentiels sont désactivés par défaut et ne sont proposés que si la norme ISO 27001 est
active (170).

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Normes ISO**.
   Cochez **ISO/IEC 27017:2026**, **ISO/IEC 27018:2025** ou les deux, puis cliquez sur
   **Enregistrer**.
2. Ouvrez la page **Référentiels** : une carte par norme liste les mesures propres au cloud
   d'ISO 27017 (`CLD.5.38`, `CLD.5.39`, `CLD.8.35`, `CLD.8.36` et la surveillance de l'annexe B)
   et les principes d'ISO 27018 (`PII.1` à `PII.11`), avec les mesures de l'Annexe A reliées
   (cliquables) et les modules du plugin qui produisent déjà des preuves.
3. Sur la fiche d'une mesure de l'Annexe A, un badge (« ISO 27017 CLD.5.38 », « ISO 27018 PII.11 »)
   montre ce qu'elle couvre. L'état de chaque mesure cloud se déduit des mesures de l'Annexe A
   reliées : il apparaît dans l'évaluation par référentiel et dans le taux par référentiel du
   tableau de bord.

Les normes ISO sont protégées par le droit d'auteur : le plugin ne reprend que les numéros des mesures
d'ISO 27017 et nos propres intitulés. Pour ISO 27018, `PII.1` à `PII.11` suivent l'ordre des
principes d'ISO/IEC 29100 : ce sont des repères du plugin, pas les numéros de la norme. Pour
travailler avec le texte exact que votre organisation a acheté, importez-le en référentiel
personnalisé (92). La correspondance avec l'Annexe A est
indicative : revoyez-la avec votre auditeur.

### Étape 188 : Suivre ISO/IEC 20000-1 (services informatiques) avec les preuves de GLPI

ISO/IEC 20000-1 est la norme du système de management des services informatiques : catalogue,
niveaux de service, incidents, demandes, problèmes, changements, mises en production, actifs et
configuration. GLPI gère déjà tous ces objets : le plugin s'appuie sur eux pour apporter les preuves
de l'article 8. Le référentiel est désactivé par défaut.

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Normes ISO**.
   Cochez **ISO/IEC 20000-1:2018**, puis cliquez sur **Enregistrer**.
2. Ouvrez la page **Référentiels** : la carte **ISO/IEC 20000-1:2018 : gestion des services
   informatiques** liste les exigences des articles 4 à 10, celles de l'article 8 regroupées par
   processus (portefeuille des services, relations et engagements, conception et changements,
   résolution et réalisation, assurance des services). Chaque ligne montre les mesures de l'Annexe A
   d'ISO 27001 reliées, quand le rapprochement est évident, et les modules du plugin qui y répondent
   (audits, revues de direction, non-conformités, risques, fournisseurs).
3. Sous la carte, **ISO/IEC 20000-1 : preuves tirées de GLPI** calcule un indicateur par processus
   sur les données de vos entités : incidents et demandes ouverts et part tenue dans le délai de
   résolution, problèmes en cours dont la cause est décrite, changements approuvés, changements avec
   un plan de déploiement et un plan de retour arrière (GLPI n'a pas d'objet propre aux mises en
   production), SLA et OLA définis, catégories et formulaires du catalogue, matériels du parc et
   applications reliées au parc. Choisissez la **période** (1, 3 ou 12 mois) puis cliquez sur
   **Mettre à jour**.
4. Le lien **Voir dans GLPI** de chaque ligne ouvre la recherche GLPI correspondante, par exemple les
   incidents dont le délai de résolution est dépassé. Gardez le résultat comme preuve pour l'audit.

Les indicateurs sont calculés en lecture seule : rien n'est écrit dans GLPI. Une ligne dont votre
profil ne peut pas lire les objets (tous les tickets, problèmes ou changements) affiche un cadenas
au lieu d'un chiffre. L'état de chaque exigence reliée à l'Annexe A apparaît aussi dans l'évaluation
par référentiel et dans le taux par référentiel du tableau de bord.

La norme est protégée par le droit d'auteur : le plugin ne reprend que les numéros des articles et
des résumés rédigés par le projet. Pour travailler avec le texte exact acheté par votre
organisation, importez-le en référentiel personnalisé (92).

### Étape 189 : Évaluer les dangers et risques professionnels (ISO 45001)

Avec ISO 45001 active (configuration du plugin, onglet **Général**, normes actives), le menu GRC a une
rubrique **Santé et sécurité au travail (ISO 45001)**. Sa première page, **Dangers et risques
professionnels**, est le registre des risques pour la santé et la sécurité des travailleurs (exigence
6.1.2 de la norme). En France, elle peut servir de document unique d'évaluation des risques : l'export
CSV ou PDF de la liste donne l'inventaire par unité de travail.

1. Donnez le droit à votre responsable santé et sécurité : **Administration > Profils**, onglet **GRC
   Manager**, ligne **Santé et sécurité, ISO 45001**, et la case **Accès** de la ligne **Norme : ISO
   45001**. À l'installation, seul le Super-Admin a ce droit. La ligne n'est proposée que si ISO 45001
   est active.
2. Cliquez sur **Enregistrer un risque**. Décrivez le **risque** (par exemple « Chute en portant des
   cartons dans l'escalier »), l'**unité de travail** (une équipe, un atelier, un métier ou une
   situation de travail), le lieu de GLPI au besoin, le **type de danger**, la **situation
   d'exposition** et le nombre de **personnes exposées**.
3. Cotez le risque sans tenir compte des mesures en place : **gravité** et **probabilité** de 1 à 4.
   Le score (gravité x probabilité) donne le niveau : élevé à partir de 9, moyen à partir de 4. Cette
   grille est un choix par défaut : l'employeur choisit sa méthode.
4. Décrivez les **mesures en place**, puis la **cotation résiduelle** (le risque qui reste avec ces
   mesures). Elle ne peut pas dépasser la cotation initiale ; le niveau actuel la suit dès qu'elle est
   donnée.
5. Prévoyez les **actions** de prévention avec leur **type**, du plus efficace au moins efficace selon
   les principes généraux de prévention : éviter le risque, le combattre à la source, remplacer ce qui
   est dangereux, protection collective, organisation et consignes, et en dernier les équipements de
   protection individuelle. Donnez l'**échéance** et le **responsable**, puis passez le statut à
   **Actions en cours**. Un risque est **Maîtrisé** quand les mesures en place et la cotation
   résiduelle sont renseignées. Un risque élevé traité seulement par la protection individuelle est
   signalé sur la fiche.
6. Indiquez la date de la **dernière mise à jour** : l'évaluation se revoit au moins une fois par an,
   et après tout changement important ou accident, avec les travailleurs concernés. Si une mesure manque
   ou une action n'est pas tenue, **Créer la non-conformité** la rattache à ISO 45001 (exigence 6.1.2).

Au-dessus de la liste, une carte par niveau actuel filtre la liste ; deux compteurs montrent les
actions en retard et les risques qui n'ont pas été mis à jour depuis plus de 12 mois. La carte
**Risques professionnels élevés** peut être ajoutée au tableau de bord. Rien ne change
automatiquement : le statut est toujours choisi par l'utilisateur. Sources publiques : INRS,
[évaluation des risques professionnels](https://www.inrs.fr/demarche/evaluation-risques-professionnels),
[document unique](https://www.inrs.fr/demarche/document-unique) et
[principes généraux de prévention](https://www.inrs.fr/demarche/principes-generaux).

### Étape 190 : Suivre les accidents, incidents et presque-accidents (ISO 45001)

La rubrique **Santé et sécurité au travail (ISO 45001)** a une deuxième page, **Accidents, incidents
et presque-accidents** (exigence 10.2 de la norme) : chaque événement y est enregistré, ses causes
analysées et les actions suivies. La page d'accueil de la rubrique mène aux deux pages.

1. Il faut le droit **Santé et sécurité, ISO 45001** et l'accès à la norme ISO 45001 (voir
   189).
2. Cliquez sur **Enregistrer un événement**. Donnez un **objet** (par exemple « Glissade sur un sol
   mouillé à l'entrepôt »), le **type** (accident avec arrêt, sans arrêt, de trajet, incident sans
   blessure, presque-accident, situation dangereuse signalée), la **date**, l'unité de travail, le lieu,
   les **faits** et les **mesures immédiates**.
3. **Aucun nom ni aucune donnée de santé** (nature de la lésion, diagnostic) : ces informations restent
   dans le dossier des ressources humaines et de la santé au travail. Indiquez seulement la **référence
   de la déclaration** et, pour un accident avec arrêt, les **jours d'arrêt**.
4. Analysez l'événement avec les personnes concernées : **analyse des causes**, **actions décidées**,
   **responsable du suivi**, puis passez le statut à **Analysé** puis **Clos**. Liez le **risque
   professionnel** du registre pour mettre à jour son évaluation. Si une action corrective est
   nécessaire, **Créer la non-conformité** la rattache à ISO 45001 (exigence 10.2).

Au-dessus de la liste, choisissez la période (3 à 24 mois) et saisissez les **heures travaillées** de
la période : la page calcule le **taux de fréquence** (accidents avec arrêt x 1 000 000 / heures
travaillées) et le **taux de gravité** (jours perdus x 1 000 / heures travaillées), selon les formules
publiées par l'[INRS](https://www.inrs.fr/demarche/atmp/statistiques-nationales.html). Les heures ne
sont pas enregistrées. Une carte par type d'événement et les événements à analyser mènent à la liste
filtrée ; la carte **Accidents et incidents à analyser** peut être ajoutée au tableau de bord.

La consultation des travailleurs et les obligations légales de santé et sécurité se suivent avec les
modules existants : obligations de conformité et référentiels personnalisés rattachés à ISO 45001, que
l'organisation peut importer elle-même.

### Étape 191 : Animer la réunion QRQC d'une équipe

La rubrique **Santé et sécurité au travail (ISO 45001)** propose aussi des **Tableaux QRQC
d'équipe** : un tableau par équipe de terrain (production, logistique, maintenance, support) pour sa
réunion courte, chaque jour ou chaque semaine. Le tableau reprend ce que le plugin connaît déjà : rien
n'est saisi deux fois.

1. Il faut le droit **Santé et sécurité, ISO 45001** et l'accès à la norme ISO 45001 (voir
   189).
2. Cliquez sur **Créer un tableau d'équipe**. Donnez le nom de l'**équipe**, son **groupe** de GLPI et
   le **lieu** ou l'**unité de travail** utilisés dans le registre des accidents (voir
   190). Choisissez au besoin l'**indicateur suivi**
   chaque jour ouvré, son unité, sa **cible** et le sens attendu (au-dessus ou en dessous).
3. Ouvrez le tableau avec son bouton. Les flèches changent de semaine.
4. **Sécurité** (vert) : la croix du mois montre les accidents (rouge) et les alertes (orange) du
   registre. Cliquez sur un jour gris pour le valider comme **jour sûr** (vert). Les boutons **+
   Accident**, **+ Presque-accident** et **+ Situation dangereuse** enregistrent l'événement dans le
   registre, sans nom, pour qu'il y soit analysé.
5. **Objectifs de la semaine** (bleu) : trois au plus, passés de **À faire** à **En cours** puis
   **Atteint**, reliés au besoin à un objectif du système de management.
6. **Performance** (jaune) : saisissez la valeur de chaque jour ; la barre devient verte quand la
   cible est tenue, rouge sinon.
7. **Actions** (gris) : **Nouvelle action** crée une non-conformité rattachée à ISO 45001 (problème,
   action, responsable, échéance) ; **Suivre** une non-conformité existante l'ajoute au tableau. Chaque
   action avance en quatre étapes jusqu'à l'**efficacité vérifiée** ; les retards sont signalés.
8. **État d'esprit** (violet) : à la fin de la réunion, chacun touche un des cinq visages, l'un après
   l'autre sur le même écran. Le vote est **anonyme** : seul le visage est gardé. La moyenne de la
   semaine est comparée à celle de la semaine précédente.
9. **Animer la réunion** : **Démarrer la réunion** lance le chronomètre ; la zone en cours est
   encadrée, le tableau passe seul à la suivante avec un signal sonore (4, 3, 3, 3 et 2 minutes, à
   changer dans les réglages du tableau). **Plein écran** et **Thème sombre** facilitent l'affichage
   sur un grand écran d'atelier.
10. **Clôturer la réunion** enregistre la date, la durée (remplie par le chronomètre), l'animateur
    et le nombre de présents. **Compte rendu de la semaine** ouvre une page à imprimer, à enregistrer
    en PDF ou à télécharger en HTML : c'est la trace de la consultation et de la participation des
    travailleurs (ISO 45001, 5.4) et du suivi des actions.

### Étape 192 : Recenser les aspects et impacts environnementaux (ISO 14001)

Avec ISO 14001 active (configuration du plugin, onglet **Général**, normes actives), le menu GRC a une
rubrique **Environnement (ISO 14001)**. Sa première page, **Aspects et impacts environnementaux**, est
le registre de ce que vos activités, produits et services font à l'environnement (exigence 6.1.2 de la
norme).

1. Donnez le droit à votre responsable environnement : **Administration > Profils**, onglet **GRC
   Manager**, ligne **Environnement, ISO 14001**, et la case **Accès** de la ligne **Norme : ISO
   14001**. À l'installation, seul le Super-Admin a ce droit. La ligne n'est proposée que si ISO 14001
   est active.
2. Cliquez sur **Enregistrer un aspect**. Décrivez l'**aspect** (par exemple « Électricité consommée
   par la salle serveurs »), l'**activité, le produit ou le service** concerné, le site au besoin, le
   **type d'aspect**, s'il est **direct** (sous votre maîtrise) ou **indirect** (chez un fournisseur ou
   un client sur lequel vous avez une influence) et l'**impact** sur l'environnement.
3. Choisissez la **condition de fonctionnement** : normale, anormale (démarrage, arrêt, maintenance)
   ou situation d'urgence (accident, déversement, incendie).
4. Cotez la **gravité** et la **fréquence** de 1 à 4. Liez l'**obligation de conformité** qui
   s'applique (une loi, un arrêté, une autorisation, un engagement, à enregistrer d'abord dans le
   registre des obligations) et cochez **Attente des parties intéressées** si des riverains, des
   clients, des salariés ou des autorités en ont exprimé une.
5. La **significativité** est calculée à l'enregistrement : l'aspect est significatif si gravité x
   fréquence atteint 9, si une obligation est liée, si des parties intéressées ont une attente, ou pour
   une situation d'urgence de gravité 3 ou plus. La fiche indique la raison. Cette grille est un choix
   par défaut : votre organisation choisit ses critères.
6. Décrivez les **moyens de maîtrise en place** et leur efficacité, prévoyez les **actions** avec leur
   **échéance** et leur **responsable**, puis passez le statut à **Actions en cours**. Un aspect est
   **Maîtrisé** quand ses moyens de maîtrise sont décrits et jugés efficaces. Un aspect significatif sans
   maîtrise efficace ni action prévue est signalé sur la fiche. Si une maîtrise échoue ou qu'une
   obligation n'est pas tenue, **Créer la non-conformité** la rattache à ISO 14001 (exigence 6.1.2).

Au-dessus de la liste, quatre compteurs montrent les aspects significatifs, ceux qui restent à traiter,
les situations d'urgence et les actions en retard. La carte **Aspects environnementaux significatifs**
peut être ajoutée au tableau de bord. Rien ne change automatiquement : le statut est toujours choisi
par l'utilisateur. Critères publics suivis : [règlement EMAS (CE) n° 1221/2009, annexe I points 4 et
5](https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02009R1221-20190109).

### Étape 193 : Préparer la réponse aux situations d'urgence environnementales (ISO 14001)

La rubrique **Environnement (ISO 14001)** a une seconde page, **Préparation et réponse aux situations
d'urgence** (exigence 8.2 de la norme). Elle prépare la réponse aux urgences raisonnablement prévisibles
sur vos sites (déversement de carburant ou de produit chimique, fuite de gaz réfrigérant, incendie et
ses eaux d'extinction, inondation) et garde la trace des exercices qui la testent.

1. Depuis la fiche d'un aspect en **situation d'urgence**, cliquez sur **Préparer la réponse à cette
   situation d'urgence** : la fiche s'ouvre avec l'aspect, son nom et son lieu déjà remplis. Vous pouvez
   aussi partir de **Préparer une situation d'urgence** au-dessus de la liste.
2. Décrivez **ce qui peut se produire** et les **conséquences pour l'environnement**.
3. Remplissez la **réponse préparée** : les **moyens d'intervention** (kit antipollution, bac de
   rétention, vanne d'arrêt, extincteurs : où ils sont et qui les vérifie), les **actions de réponse**
   étape par étape, la personne qui **déclenche et coordonne la réponse** et les **autorités et services
   à alerter**. Tant qu'un de ces quatre points manque, la fiche indique que la réponse n'est pas prête.
4. Si la situation peut aussi devenir une crise pour l'organisation, liez son **scénario de crise** du
   plan de continuité (rubrique Crise et continuité).
5. Choisissez la fréquence des **exercices** (12 mois par défaut, 36 au plus). Après chaque exercice
   (exercice terrain, exercice sur table ou événement réel géré), notez sa **date**, son **résultat** et
   le **retour d'expérience**, obligatoire si la réponse n'a pas entièrement fonctionné. Joignez le
   compte rendu dans l'onglet **Documents**. La date du **prochain exercice** est calculée à
   l'enregistrement.
6. Si un exercice a révélé un écart, **Créer la non-conformité** la rattache à ISO 14001 (exigence 8.2).

Au-dessus de la liste, les compteurs montrent les exercices jamais faits ou en retard, les réponses
incomplètement décrites et les aspects d'urgence significatifs sans réponse préparée. La carte
**Exercices d'urgence environnementale à faire** peut être ajoutée au tableau de bord. Référence
publique pour le contenu d'un plan d'urgence interne et le test des plans au moins tous les trois ans :
[directive Seveso III 2012/18/UE, article 12 et annexe
IV](https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:32012L0018).

### Étape 194 : Suivre les indicateurs de performance environnementale (ISO 14001)

La troisième page de la rubrique **Environnement (ISO 14001)**, **Indicateurs de performance
environnementale**, suit en chiffres l'énergie et l'eau consommées, les déchets, les matières et les
émissions, et relie ces chiffres aux objectifs environnementaux (exigences 6.2 et 9.1.1 de la norme).

1. Créez d'abord l'objectif environnemental (rubrique **Non-conformités et amélioration**, page **Objectifs**), rattaché à ISO
   14001, avec sa cible chiffrée si vous en avez une.
2. Depuis la fiche d'un aspect significatif, cliquez sur **Suivre cet aspect avec un indicateur** :
   la fiche s'ouvre avec l'aspect, son domaine et son lieu déjà remplis. Vous pouvez aussi partir de
   **Ajouter un indicateur** au-dessus de la liste.
3. Donnez le nom de l'indicateur, son **domaine**, son **unité** (MWh, m3, t, kg CO2e, pourcentage) et
   le **sens attendu** : plus bas, c'est mieux (consommation) ou plus haut, c'est mieux (part recyclée).
4. Décrivez la **source des données et le calcul** (factures, bordereaux, relevés de compteurs) et
   choisissez le **responsable de la mesure**.
5. Liez l'**objectif**, puis notez la **valeur de départ** et la **valeur cible**.
6. À chaque mesure, remplacez la **dernière valeur** et sa date. La valeur précédente est gardée pour
   montrer l'évolution, et la nouvelle valeur est ajoutée aux mesures de l'objectif lié si vous pouvez
   le modifier : la trajectoire de l'objectif se remplit toute seule.
7. Si une cible est manquée ou qu'une mesure n'a pas été faite, **Créer la non-conformité** la
   rattache à ISO 14001 (exigence 9.1.1).

Au-dessus de la liste, les compteurs montrent les mesures jamais faites ou en retard, les cibles non
atteintes, les indicateurs sans objectif et les aspects significatifs sans indicateur. La carte
**Indicateurs environnementaux à mesurer** peut être ajoutée au tableau de bord. Référence publique
pour les domaines des indicateurs de base : [règlement EMAS (CE) n° 1221/2009, annexe
IV](https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02009R1221-20190109).

### Étape 195 : Mettre les politiques à disposition dans « Mes politiques »

« Mes politiques » (onglet des préférences de chaque utilisateur, à côté de **Politiques à lire**)
est la bibliothèque en lecture des politiques approuvées : chacun y retrouve, à tout moment, celles
qui lui sont destinées, dans leur version en vigueur, sans aucun droit sur le plugin.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Personnes**, bloc **Types de politiques
   dans « Mes politiques »**, cochez les types qui vous servent et ajoutez les vôtres, un par ligne.
2. Sur la fiche de chaque politique, choisissez son **Type de politique**, et donnez-lui un **Code**
   court (par exemple POL-SI-001) pour la retrouver facilement.
3. Choisissez sa **Confidentialité** :
   - **Publique** : toute personne connectée de l'entité la voit, même sans diffusion (charte,
     politique de sécurité générale, santé et sécurité au travail) ;
   - **Interne** (par défaut) : seules les personnes qui ont reçu sa diffusion la voient ;
   - **Restreinte** : ses destinataires, son responsable et les personnes qui peuvent modifier les
     politiques.
4. Pour une politique sensible, cochez **Journaliser les consultations** : chaque ouverture est
   alors notée (qui, quand, quelle version) dans l'onglet **Journal de consultation** de la
   politique. Ce sont des données personnelles : informez-en les lecteurs ; la page de lecture le
   leur rappelle.
5. Réglez la **durée de conservation** de ce journal dans le même bloc de la configuration
   (365 jours par défaut, 0 pour sans limite, 3650 jours au plus). Chaque jour, l'action
   automatique **policyconsultationretention** supprime les entrées plus anciennes, et les entrées
   d'un utilisateur purgé de GLPI disparaissent avec lui. Inscrivez ce traitement dans votre
   registre des traitements : finalité « prouver que les lecteurs ont eu accès aux politiques
   sensibles », personnes concernées « lecteurs des politiques », données « identifiant, date et
   version consultée », destinataires « gestionnaires des politiques », durée « celle réglée ici ».

Dans « Mes politiques », les lecteurs cherchent par code, par nom ou par un mot du texte (sans
tenir compte des majuscules ni des accents) et filtrent par type. Un extrait montre le passage
trouvé. Seules les politiques qui leur sont destinées sont cherchées : une politique réservée à la
direction n'apparaît jamais, ni en résultat ni dans les compteurs.

### Étape 196 : Piloter l'énergie avec ISO 50001

Activez d'abord la norme : configuration du plugin, onglet **Général**, encadré **Normes actives**,
cochez **ISO 50001 : énergie**. Donnez ensuite aux profils concernés l'accès à la norme et le droit
de la rubrique **Énergie** (onglet **GRC Manager** des profils). La rubrique **Énergie (ISO 50001)**
apparaît alors dans le menu GRC.

1. Ouvrez **Usages énergétiques significatifs** et cliquez sur **Ajouter un usage énergétique**.
   Notez par exemple « Salle serveurs principale », l'énergie (électricité), le type d'usage, une
   estimation de la consommation annuelle en kWh (factures, relevés, puissance multipliée par les
   heures de marche) et le lieu de GLPI.
2. Cochez **Usage énergétique significatif** si l'usage pèse lourd dans la consommation ou peut être
   nettement amélioré, et dites pourquoi. Décrivez les variables qui font varier la consommation
   (température extérieure, production, occupation) et les personnes dont le travail influe dessus.
   Notez la date de la revue : la prochaine est calculée (12 mois par défaut).
3. Depuis la fiche de l'usage, **Suivre cet usage avec un indicateur** ouvre un indicateur de
   performance énergétique déjà rattaché. Donnez l'unité (kWh, kWh par m2, kWh par unité produite),
   la **situation de référence** (valeur et période, souvent une année complète), la façon de
   normaliser les valeurs, la cible et son échéance, et la source des données.
4. À chaque mesure, remplacez la **dernière valeur** et sa date : l'évolution et l'écart à la
   référence s'affichent en haut de la fiche, et la valeur s'ajoute aux mesures de l'objectif lié.
5. **Prévoir une action pour cet usage** (ou **Prévoir une action pour l'améliorer** depuis un
   indicateur) crée une action du plan d'action énergie : responsable, échéance, gain attendu en kWh
   par an et façon de vérifier le résultat. Une fois l'action faite, notez le gain constaté.
6. La page **Exigences d'ISO 50001** résume les articles 4 à 10 avec nos mots et mène à l'écran qui
   aide à répondre à chacun. Elle rappelle aussi l'obligation de la [directive (UE) 2023/1791,
   article 11](https://eur-lex.europa.eu/eli/dir/2023/1791/oj) : un système de management de
   l'énergie au-delà de 85 TJ de consommation annuelle moyenne, au plus tard le 11 octobre 2027.

Si une revue n'est pas faite, une cible manquée ou une action en retard, **Créer la non-conformité**
la rattache à ISO 50001. Les cartes **Usages énergétiques significatifs**, **Indicateurs énergétiques
à mesurer** et **Actions énergie en retard** peuvent être ajoutées au tableau de bord.

### Étape 197 : Relever les consommations d'énergie

La page **Relevés de consommation d'énergie** de la rubrique **Énergie (ISO 50001)** garde l'énergie
réellement consommée, période par période. Elle sert à mesurer les indicateurs et à situer
l'organisme par rapport aux seuils de la directive européenne.

1. Depuis la fiche d'un usage énergétique, **Saisir un relevé de consommation** ouvre un relevé déjà
   rattaché à l'usage, avec son énergie et son lieu. Indiquez le début et la fin de la période (un an
   au plus), la quantité et son unité.
2. Pour les kWh, MWh, GWh, Wh et GJ, l'équivalent en kWh est calculé. Pour les m3 de gaz, les litres
   de fioul ou les kg de granulés, recopiez les kWh indiqués sur la facture du fournisseur : le
   plugin ne devine pas le pouvoir calorifique.
3. Rattachez au besoin le relevé à un élément du parc GLPI, par exemple la PDU ou la baie de la
   salle serveurs dont le compteur donne la valeur.
4. Pour plusieurs factures, cliquez sur **Importer un fichier CSV** : colonnes debut, fin, quantite
   et unite obligatoires, energie, kwh, usage, lieu, materiel et commentaire facultatives. Laissez
   **Simulation** cochée pour vérifier le résultat, puis décochez-la et analysez de nouveau le
   fichier. Un relevé déjà présent n'est pas recréé ; un usage, un lieu ou un matériel inconnu est
   signalé avec son numéro de ligne.
5. En haut de la liste, les compteurs donnent les kWh et les TJ des 12 derniers mois, le dernier jour
   relevé et les usages significatifs sans relevé récent. La page **Exigences d'ISO 50001** reprend
   la consommation relevée à côté du rappel de la directive.

La carte **Usages énergétiques significatifs sans relevé depuis 12 mois** peut être ajoutée au
tableau de bord.

### Étape 198 : Évaluer ses produits au regard du Cyber Resilience Act

Le Cyber Resilience Act (règlement (UE) 2024/2847) s'applique aux fabricants de produits comportant
des éléments numériques : logiciels, objets connectés, applications vendues dans l'Union européenne.
Le signalement des vulnérabilités activement exploitées et des incidents graves s'applique depuis le
11 septembre 2026 ; toutes les autres obligations, dont les exigences essentielles de l'Annexe I,
s'appliquent à partir du 11 décembre 2027.

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Réglementations
   européennes**, cochez **Cyber Resilience Act (UE 2024/2847)**, puis cliquez sur **Enregistrer**.
2. Ouvrez la page **Référentiels** : la carte du Cyber Resilience Act affiche les échéances (avec
   le nombre de jours restants) et les 22 exigences de l'Annexe I, avec les mesures de l'Annexe A
   d'ISO 27001 reliées. Cliquez sur **Évaluer les produits**.
3. Dans **Réglementations > Produits CRA**, cliquez sur **Ajouter un produit**. Donnez son nom et sa
   version, liez-le à son **application** de GLPI (celle où vous importez son SBOM et ses
   déclarations VEX, voir 64), indiquez la fin de sa
   période de support, l'adresse de signalement des vulnérabilités et l'adresse de la politique de
   divulgation coordonnée. Vous pouvez aussi partir de l'onglet **Cyber Resilience Act** de
   l'application ou du logiciel.
4. Dans l'onglet **Documents** du produit, joignez vos preuves : analyse de risque, rapports de
   tests de sécurité, politique de divulgation, avis de sécurité publiés.
5. Dans l'onglet **Évaluation de l'Annexe I**, choisissez pour chaque exigence son statut et la
   preuve parmi les documents du produit, puis cliquez sur **Enregistrer l'évaluation**. Une
   exigence des points 2 a) à m) de la partie I peut être **non applicable** si l'analyse de risque
   du produit le montre : la justification est alors obligatoire. Les exigences de la partie II
   affichent ce que GRC sait déjà : SBOM importés, déclarations VEX encore « affecté », adresse de
   signalement et période de support.
6. Le taux de conformité de chaque produit apparaît dans le registre et l'onglet ; le taux global
   apparaît dans **Réglementations > Évaluation par référentiel**.

Les exigences sont résumées par ce projet ; seul le texte publié au Journal officiel de l'Union
européenne fait foi. La correspondance avec l'Annexe A est indicative.

### Étape 199 : Exécuter une demande d'accès ou d'effacement (RGPD) dans GLPI

Une demande d'exercice des droits suit son délai dans le registre ; l'onglet **Exécution dans
GLPI** de la demande aide à la traiter.

1. Ouvrez la demande, onglet **Exécution dans GLPI**. Vérifiez l'identité de la personne, puis
   choisissez son **Compte GLPI** et enregistrez. Si elle n'a pas de compte, il n'y a rien à faire
   dans GLPI.
2. Le cadre **Où la personne apparaît** compte ses données par catégorie, dans les entités de votre
   session : fiche, tickets, suivis, documents, matériel attribué, réservations, historique, et les
   enregistrements du plugin (accusés de lecture des politiques, formations...). Chaque lien ouvre
   le détail.
3. **Droit d'accès** : **Joindre le rapport (PDF)** ajoute à la demande, onglet Documents, un
   rapport lisible de ses données ; **Télécharger les données (JSON)** donne le même contenu pour une
   machine. Ces fichiers contiennent des données personnelles : ne les envoyez qu'à la personne, par
   un canal sûr.
4. **Droit à l'effacement** (demande de type « Effacement ») : **Préparer l'anonymisation
   (aperçu)** montre ce qui sera modifié et ce qui sera gardé, avec la raison. Rien n'est fait à
   cette étape. Si le compte vient d'un annuaire (LDAP), retirez d'abord la personne de l'annuaire.
5. Cochez la case de confirmation, et au besoin **Passer aussi la demande à « Répondue »**, puis
   **Anonymiser le compte**. Les tickets et le matériel gardent leurs liens ; le compte est
   désactivé et renommé selon le modèle réglé dans **Configuration > Plugins > GRC Manager**, onglet
   **Personnes**. Un rapport est joint à la demande et l'action est tracée dans le journal d'audit.

Il faut le droit de modifier la demande ; l'anonymisation exige aussi la suppression définitive
dans le registre RGPD et le droit de modifier le compte.

## 🇬🇧 English

**Tutorial: Using GLPI GRC Manager**

This tutorial walks through the plugin's full flow on a real GLPI 11 instance: from activation
to the dashboard, through the generic risk register, the probability x impact matrix, the
Statement of Applicability (SoA), the internal audit program with its corrective and preventive
actions (CAPA), the supplier/third-party risk register, training tracking, management reviews,
the ISMS dashboard created automatically at install time, and the plugin's version tracking.
Every screenshot below comes from a real instance, with real data (anonymized examples).

### Step 1: Install and activate the plugin

The plugin installs like any GLPI plugin (see [README.md](../README.md#installation) for the
full procedure). Once the code is in place, from **Configuration > Plugins**, the "GLPI GRC
Manager" row shows an "Activé" status once installation and activation are complete.

![Plugin list with GLPI GRC Manager activated](screenshots/tutorial/01-plugin-list.png)

The plugin adds its own **GRC & Compliance** menu, in sections with plain names (Dashboard, My GRC
space, Risks, Security controls (SoA), Policies and procedures, Audits and evidence, Nonconformities
and improvement, Regulations, Privacy (GDPR), etc.); the screens of a section share a tab bar.
Security incidents are in the **Assistance** menu.

![The plugin's menu](screenshots/tutorial/02-menu-outils.png)

### Step 2: Create a risk in the generic register

From **GRC & Conformité > Risques**, the list is empty until a risk has been created.

![Empty risk register](screenshots/tutorial/03-risk-list-empty.png)

A new risk requires a title, a category (people/process/physical/third party-supplier/
technical), a probability and an impact.

![Risk creation form](screenshots/tutorial/04-risk-form-filled.png)

Once saved, the risk level (low/medium/high/critical) and the numeric score are computed
automatically from the probability and impact, according to the configured matrix (see step 3).

![Saved risk with computed level and score](screenshots/tutorial/05-risk-created-level.png)

The risk owner can then set a treatment decision (accept/mitigate/transfer/avoid) together with
a justification.

![Treatment decision and justification before saving](screenshots/tutorial/06-risk-treatment-filled.png)

![Saved treatment decision](screenshots/tutorial/07-risk-treatment-saved.png)

The list then shows every risk with colored badges for category, risk level, impact and
treatment.

![Risk register with colored badges](screenshots/tutorial/08-risk-list-with-badges.png)

### Step 3: Configure the probability x impact matrix

From **Configuration > Plugins**, the wrench icon on the plugin's row opens the risk matrix
configuration screen: each probability/impact combination can be mapped to the risk level of
your choice (low/medium/high/critical), with a live-updating color preview. The default values
reproduce the register's behavior from before this screen existed: no existing risk changes
level until the grid is edited.

![Probability x impact risk matrix](screenshots/tutorial/09-config-matrix.png)

**Matrix size (4 x 4 or 5 x 5).** The matrix is 4 x 4 by default. Below the grid, "Matrix size"
switches to 5 x 5 (very rare, rare, possible, probable, almost certain; negligible, low, medium,
high, critical), or back to 4 x 4. The change takes two steps, and nothing is modified before the
confirmation:

1. **Correspondence of the values**: for each probability and impact in use today, the number of
   risks concerned and the proposed new value (the one that changes the fewest risk levels), which
   can be changed;
2. **Check the effect and apply**: number of risks updated, levels going up or down, grid of the
   new size; a checkbox confirms the check.

Risks and supplier risks are then converted; the history of each risk keeps the old and new value,
with a message explaining the conversion. The risk level stays on four values (low, medium, high,
critical): appetite, indicators and consistency checks do not change. This change requires the
right to update the plugin configuration and the sensitive registers. The scales of EBIOS RM
studies and DPIAs are not affected.

### Step 4: Browse the Statement of Applicability (SoA)

From **GRC & Conformité > Conformité**, the 93 real ISO/IEC 27001:2022 Annex A controls are
listed, seeded at install time and marked "Applicable" by default (clause 6.1.3).

![Full list of the 93 Annex A controls](screenshots/tutorial/10-control-list.png)

The list can be filtered by theme (Organizational, People, Physical, Technological) through
GLPI's native search form.

![Controls filtered on the Technological theme](screenshots/tutorial/11-control-list-filtered-theme.png)

Each control opens to adjust its applicability (applicable/not applicable/partially applicable)
and its implementation status.

![A control's form, default applicability](screenshots/tutorial/12-control-form-applicable.png)

As soon as applicability changes to "Not applicable" or "Partially applicable", a justification
becomes mandatory (clause 6.1.3 d): trying to save without one shows an error and blocks the
save.

![Partial applicability before saving, empty justification](screenshots/tutorial/13-control-form-partial-before-save.png)

![Error: justification required](screenshots/tutorial/14-control-form-justification-error.png)

Once the justification is filled in, the save succeeds.

![Justification filled in before saving](screenshots/tutorial/15-control-form-justified-before-save.png)

![Saved control with its justification](screenshots/tutorial/16-control-form-justified-saved.png)

**Reasons for selection and compensating controls.** Below the justification, tick why the control
is included: risk assessment result, legal or regulatory obligation, contractual requirement,
interested party expectation, good practice (several reasons are possible). As long as nobody has
set them, the reasons deduced from the links are already ticked and marked "From the links": a
linked risk ticks the risk assessment, an obligation of the register attached to that risk ticks
the legal or contractual reason. You can untick them. For a control not applicable or partially
applicable, four fields appear: exclusion category (activity not carried out, handled by a
certified provider, out of the ISMS scope), compensating controls chosen among the other controls
of the same SoA, a free description and the residual risk. Fictitious example: A.7.4 not
applicable, no premises of its own, hosting by a certified provider; compensating control A.5.20
(audit clause in the contract). The justification stays mandatory. This information appears in the
list (filters "Reasons for selection", "Exclusion category", "Residual risk"), in the CSV export and
in the PDF, with a summary by theme (applicable, excluded, implemented, in progress, planned
controls). An SoA already approved is not changed: what you add goes into the next version to
approve.

### Step 5: Create an audit and a non-conformity, through to CAPA closure

From **GRC & Compliance > Audits and evidence**, the list is empty until an audit exists.

![Empty internal audit list](screenshots/tutorial/17-audit-list-empty.png)

An audit is defined by a title, a status, a planned date and a free-text scope.

![Audit creation form](screenshots/tutorial/18-audit-form-filled.png)

![Saved audit](screenshots/tutorial/19-audit-saved.png)

The documents of the audit (audit plan, collected evidence, signed report) and of its findings can
only be read by its **team**: the auditor and the owner set on the form, the members added in the
**Équipe** tab (auditors, or read-only auditees) and the **CISO group** chosen in the plugin
configuration. The GLPI Documents right is not enough. The **Accès aux documents** tab lists every
download (date, user, document) and the **Notes** tab keeps dated working notes with their author.

**Internal audit according to ISO 19011** (ISO 27001 9.2):

1. **Multi-year programme**: the **Programme d'audit pluriannuel** page of the section shows the
   ISMS processes (the activities of the responsibility matrix) by year of the certification cycle
   (3 years, start year chosen on the page). A process in red has no audit over the cycle, in
   orange its audit is overdue. The ISMS requirements that no audit checklist of the cycle covers
   are listed too.
2. **Audited processes**: in the **Programme et indépendance** tab of the audit, choose the processes
   it audits.
3. **Independence**: an auditor (the auditor of the form or an auditor of the team) who performs or
   approves an audited process in the responsibility matrix, directly or through a group, is in
   conflict. The audit cannot be started or closed until each conflict has a justification, kept
   with its author and date and in the history of the audit.
4. **Competence**: choose on the programme page the trainings that qualify an internal auditor
   (for example "ISO 27001 internal auditor"). The **Équipe** tab then shows for each auditor
   whether they are qualified, have to renew the qualification, or have none.
5. **Report to management**: enter the delivery date of the report and its recipient in the same
   tab. Both appear in the management review dossier (9.3.2 d 3).
6. **Objectives and criteria**: on the audit form, fill in its **Objectives** (what the audit must
   establish) and its **Audit criteria** (clauses of the standard, policies, procedures the evidence
   is compared with), next to the scope.
7. **Checkpoints**: the **Audit checkpoints** box, at the top of the **Programme et indépendance**
   tab, shows in colour what the certification auditor will check: objectives, scope and criteria
   defined, processes chosen, auditors appointed, qualified and independent, report delivered to
   management. The programme page shows these points for each audit of the cycle and flags the
   incomplete ones. The PDF report of the audit includes them too, with the competence of the
   auditors and the justification of each conflict.
8. **Independence through the audited controls**: a process whose responsibility matrix lists an
   Annex A control that the audit covers (a "control" line of the audit checklist, or a control
   linked on the form) is checked too, even if it is not chosen in the tab. The conflict shows the
   controls concerned ("Through the audited controls A.8.13") and is justified the same way.
9. **Plan from the programme**: on the programme page, the **Planifier** button of a cell with no
   upcoming audit (this year or a later one) creates an internal audit for that process and year,
   in the entity of the process, and opens its form. Then complete its objectives, scope, criteria
   and auditors.

From the section's **Non-conformités** tab, a non-conformity can be linked to this internal audit, with a
severity, a due date, a description and a root cause.

![Empty non-conformity list](screenshots/tutorial/20-nonconformity-list-empty.png)

![Non-conformity form linked to the audit, open status](screenshots/tutorial/21-nonconformity-form-open.png)

The CAPA cycle (ISO/IEC 27001:2022 clause 10.2) requires a corrective action before a
non-conformity can be closed or verified: trying to switch to "Verified" status without a
corrective action blocks the save.

![Switching to Verified before saving, empty corrective action](screenshots/tutorial/22-nonconformity-closure-before-save.png)

![Error: corrective action required](screenshots/tutorial/23-nonconformity-closure-error.png)

Once the corrective action (and, where relevant, the preventive action) is filled in, the
non-conformity can be verified: the closure verification date is then automatically stamped with
today's date if it was left blank.

![Corrective and preventive action filled in, Verified status](screenshots/tutorial/24-nonconformity-capa-filled.png)

![Closed non-conformity, auto-stamped verification date](screenshots/tutorial/25-nonconformity-closed.png)

### Step 6: Add the KPIs to a dashboard

The plugin adds its own cards to GLPI's native dashboard editor: no separate screen. From any
dashboard, edit mode, clicking an empty cell opens "Ajouter une carte": the plugin's cards appear
grouped under "GRC Manager" (open risks by level and category, SoA controls reviewed and by
applicability, open non-conformities, overdue corrective/preventive actions, audits by
status...).

![Adding one of the plugin's KPI cards, GRC Manager group](screenshots/tutorial/26-dashboard-add-card.png)

Once added, the card shows the real data, here the number of open risks in the register.

![The plugin's KPI card added to the dashboard](screenshots/tutorial/27-dashboard-card-added.png)

### Step 7: Create a risk in the supplier/third-party register

From **Management > Supplier security > Supplier risks**, the list shows the supplier risks already recorded on
this instance.

![Supplier risk register](screenshots/tutorial/28-supplierrisk-list.png)

A new supplier risk reuses exactly the same category/probability/impact fields as the generic
register (see step 2), plus a mandatory real GLPI supplier (the core `Supplier` itemtype): this
register covers dependency on a third party (clause 6.1.2/8.2, Annex A.5.19-A.5.22).

![Supplier risk creation form](screenshots/tutorial/29-supplierrisk-form-filled.png)

As with the generic register, the risk level and the numeric score are computed automatically on
save, using the same probability x impact matrix configured in step 3.

![Saved supplier risk with computed level](screenshots/tutorial/30-supplierrisk-created-level.png)

The same treatment decision cycle (accept/mitigate/transfer/avoid) and justification as the
generic register apply next.

![Treatment decision and justification before saving](screenshots/tutorial/31-supplierrisk-treatment-filled.png)

![Saved treatment decision](screenshots/tutorial/32-supplierrisk-treatment-saved.png)

The list then shows every supplier risk with its linked GLPI supplier and the same colored
badges as the generic register.

![Supplier risk register with colored badges](screenshots/tutorial/33-supplierrisk-list-with-badges.png)

### Step 8: Evaluate a supplier with questionnaires

The **Questionnaires** tab of a supplier risk lists its evaluations: template used, domain
(information security, personal data, artificial intelligence...), status, score and change since
the previous evaluation of the same domain.

1. From the supplier risk list, the **Questionnaire templates** button opens the template library.
   The **Historical questionnaire** template keeps the twelve original questions; create your own
   templates (or copy one with **Duplicate this template**).
2. In the **Questions** tab of a template, write the questions by section, with the expected answer
   ("No" for a question such as "Have you suffered a data breach in the last 12 months?"), the
   weight (0 to 10) and, when needed, **Evidence required**. Each change creates a new version of
   the template; evaluations already started keep their questions.
3. On the supplier risk, choose a template and click **Start an evaluation**.
4. In the **Questionnaire** tab of the evaluation, choose the supplier's answer to each question,
   add a comment and, for a question that requires it, the evidence (ISO 27001 certificate, SOC 2
   report, policy...). It is added to the Documents tab of the supplier risk, readable only with its
   rights.
5. Click **Save and mark as completed**: the evaluation is frozen (it can be reopened). The last
   completed evaluation of the security domain gives the score shown on the risk and on the
   dashboard; the risk level stays the one entered by the team.

### Step 9: Record a training session and a participant's completion

From **GRC & Conformité > Opérations > Formations**, the list shows the sessions already recorded.

![Training list](screenshots/tutorial/34-training-list.png)

A training is defined by a title, a format (in-person/e-learning/other), a delivery date, a
target audience, whether it's mandatory, and, where relevant, a renewal period in months
(clauses 7.2 "competence" and 7.3 "awareness"). Participants, real GLPI users, are selected on
the same form.

![Training creation form with participants selected](screenshots/tutorial/35-training-form-filled.png)

A training delivered several times has several **sessions**: from the training's **Sessions** tab,
"Ajouter une session" opens a pre-filled form (title, format, maximum score, pass threshold) where
you set the date, the trainer, the location or link and the participants. Each session keeps its
own documents (attendance sheet, slides, quiz); the tab lists the sessions with their pass rate,
and the pass rate of the whole training across sessions.

A session's **Copies de quiz** tab receives each participant's marked quiz copy. A copy is personal
data: only the participant, the session's trainer and the CISO group can read it, and every download
is logged. Participants find their trainings, scores and copies in the **Mes formations** tab of
their preferences, without any right on the plugin.

Once saved, a per-participant tracking table appears below the form: a completion status
(pending/completed/exempted) and a date for each participant.

![Saved training with the participant tracking table](screenshots/tutorial/36-training-saved-participants.png)

Switching a participant's status to "Terminée" (completed) with their completion date, then
saving: that participant's individual tracking is up to date, and the training now counts towards
the completion rate shown on the dashboard (see step 11).

![Participant's completion status updated](screenshots/tutorial/37-training-completion-recorded.png)

### Step 10: Record a management review

From **GRC & Compliance > Nonconformities and improvement > Management reviews**, the list shows the reviews already recorded.

![Management review list](screenshots/tutorial/38-managementreview-list.png)

A management review (clause 9.3) is defined by a title, a status (planned/completed),
participants, an agenda and the decisions/actions that came out of it. If the status is set to
"Terminée" (completed) without a review date, it is automatically stamped with today's date on
save.

![Management review form, Completed status, review date left blank](screenshots/tutorial/39-managementreview-form-filled.png)

![Saved management review, review date auto-stamped with today's date](screenshots/tutorial/40-managementreview-saved.png)

### Step 11: Browse the default ISMS dashboard

Since v1.0.0, installing the plugin automatically creates a native GLPI dashboard, "GRC Manager -
Vue d'ensemble ISMS", visible to any user with the native "Dashboards" right (the selector at the
top of any GLPI dashboard): a fresh install shows an ISMS overview right away instead of an empty
screen to build from scratch. It reuses the same plugin KPI cards already shown in step 6,
organized as a row of key figures, a row of progress indicators, then breakdowns per register.

![Default ISMS dashboard, created automatically at install time](screenshots/tutorial/41-dashboard-default-isms.png)

### Step 12: Track the plugin's version

From **Configuration > Plugins**, the wrench icon opens the same configuration screen as step 3
(risk matrix): a card at the top of the screen now compares the installed version against the
latest version published on GitHub (cached for 24h), with an orange badge when they differ and a
green one once the instance is up to date.

![Plugin version tracking card on the configuration screen](screenshots/tutorial/42-config-version-badge.png)

> Steps 12 to 18 were captured on GLPI 12 with version 2.6.0 (sample data, French interface).
> Since 2.0, the plugin screens are grouped in the **GRC & Conformité** menu.

### Step 13: Run an access review campaign

From **GRC & Conformité > Opérations > Revues des accès** (access reviews), a campaign lists the accounts to
review and assigns them to their reviewers (manager, group owner or campaign owner). Each reviewer
handles their own lines from **Mes revues d'accès**: keep, change or remove. A right to remove
becomes a ticket; the plugin never removes a right itself. At closure, a PDF report is attached to
the campaign and to the related Annex A control.

![Access review campaigns](screenshots/tutorial/43-access-review-list.png)

**Review pre-filled by rules.** At launch, each account comes with a suggestion and its reason,
computed from what GLPI already knows, without AI or any external service:

- **Remove** (red badge): account deleted from the directory, account end date passed, or a
  departure recorded in assetsign whose date has passed;
- **Examine** (orange badge): departure or end date within the next days, no login for N days or
  never used, groups changed without a profile review, privileged profile (the reason says so when
  no MFA is known, according to the **MFA coverage** page);
- **Keep** (green badge): no warning sign.

1. On the campaign form, set the **Suggestion rules** box: inactivity period, horizon of an upcoming
   departure, privileged profiles, MFA, group changes.
2. Launch the campaign. The **Accounts to review** tab counts the suggestions and adds the
   **Suggestion and reason** column; the button the rules suggest carries a light bulb.
3. The reviewer always decides. Keeping an account the rules suggest removing requires a comment
   (for example an extended contract); a decision opposite to the suggestion is flagged in the tab
   and in the PDF report.
4. During the campaign, **Update the suggestions** recomputes the accounts still to review; accounts
   already decided keep the suggestion their reviewer saw.

### Step 14: Date the validity of your evidence

On a control, a supplier risk, an audit or a policy, the **Validités des preuves** tab gives an
expiry date to each attached document (certificate, report, attestation). The owner is warned 30
days before; at expiry, a "renew the evidence" ticket is opened. **GRC & Conformité > Conformité > Preuves**
lists them all.

![Dated evidence list](screenshots/tutorial/44-evidence-validity-list.png)

### Step 15: Renew evidence from a folder or SharePoint

Evidence produced on a regular basis (backup report, log review, renewed certificate) can follow the
place where it is dropped. An administrator first sets, in **Configuration > Plugins > GRC Manager**,
**Connectors** tab, the **Evidence: watched sources** block: the evidence folder (under the GLPI files
folder) and, if wanted, the allowed SharePoint libraries, one per line
(`https://example.sharepoint.com/sites/Quality | Documents`), read with the Microsoft Entra ID
connection already configured.

In the **Evidence validities** tab of the item, first save a validity, then, under **Renewal from a
watched source**, choose the source (server sub-folder or SharePoint library) and the validity
duration, and save. **Check now** looks for a newer file; when there is one, GRC proposes a new date
(file date + duration). **Renew the validity** applies it, **Ignore this file** sets it aside: both
are recorded in the audit log. Nothing changes without that click, and nothing is written in the
folder or in SharePoint. The daily automatic action `evidencesourcewatch`, disabled by default, runs
the same check every day.

### Step 16: Schedule periodic reviews

**GRC & Conformité > Opérations > Revues périodiques** offers eleven reviews (access rights, privileged
accounts, network flow matrix, risk register, suppliers, policies, SoA, obligations, restore and
BCP tests, security logs). **Enabling** a review creates a GLPI recurrent ticket assigned to the
chosen owner, with its checklist. When the ticket is solved, the last review date is shown: this is
the evidence the auditor expects. A review not done within its period turns "overdue".

![Periodic reviews, an active review with its last review date](screenshots/tutorial/45-periodic-reviews.png)

### Step 17: Maintain the network flow matrix

**GRC & Conformité > Sécurité technique > Matrice des flux** records the allowed flows: source and destination (a GLPI
asset or a network, zone or address), protocol, ports, justification, owner and end date.
Automatic checks flag flows without a justification or owner, expired flows, and administration
services published on the Internet.

![Network flow matrix with its checks](screenshots/tutorial/46-network-flow-matrix.png)

An existing matrix can be imported from CSV, with a dry run that writes nothing; importing the
same file again creates no duplicate.

![CSV import of the network flow matrix](screenshots/tutorial/47-network-flow-import.png)

With the Docker inventory plugin, the **Propose the flow** button of an exposure (published
port, Traefik route, ingress) opens a new flow already filled in: type, name, source, destination
application, protocol and ports. A "Proposed flow" box says so; check the values, add the
justification and the owner, then **Add**: nothing is saved before.

### Step 18: Check account hygiene

**GRC & Conformité > Opérations > Hygiène des comptes** lists the active accounts to check: deleted from the
directory, end date passed, no login for N days or never used, duplicates. Tick the accounts and
open a review ticket; no account is ever disabled automatically.

![Account hygiene](screenshots/tutorial/48-account-hygiene.png)

### Step 19: See the activity of an account

**GRC & Compliance > Access and accounts > Accounts > Account activity** shows what an account did in GLPI over
a period, from the traces GLPI already keeps: items created, modified, moved to the trash or linked
(history of each item), successful, failed or denied logins and impersonations (event log),
downloaded documents. Useful for a security incident, a compromised account, a contentious
departure, or to show that the logging works (controls A.8.15 and A.5.28).

1. Choose the account and the period (the last 30 days by default), if needed a type of item or a
   type of action, then click **Show the activity**.
2. Only the items you can read are detailed; the others are counted without being named. An action
   done under a taken identity is flagged by a badge.
3. **Export (CSV)** or **Export (PDF)**; or choose an open incident and click **Attach to the
   incident**: the CSV and the PDF (which carries the fingerprint of the CSV) are sealed in the
   "Integrity and evidence" tab of the incident.

The screen requires the right on sensitive registers with the right to read users; logins also
require the right to read the GLPI logs. Each consultation and each export is recorded in the
security audit log.

GLPI does not record the opening of a document. To record it, enable **Log the downloads of all
documents** in the plugin configuration (**People and policies** tab): retention period (180 days
by default, 3 years at most) and technical accounts excluded (inventory agent, collector). These
are personal data: write this processing in your record of processing activities and inform the
users. The downloads of the restricted documents of the plugin are always recorded.

### Step 20: Escalate a ticket to a security incident

On a regular ticket ("I clicked a suspicious link"), the **Sécurité** section of the right panel
offers **Escalader en incident de sécurité**: the incident takes over the title, description,
requester and linked items, and the ticket keeps its status. Once qualified, the section links to
the incident. The action is also available as a massive action on the ticket list.

![Security section of a ticket qualified as an incident](screenshots/tutorial/50-ticket-security-section.png)

### Step 21: Follow the compliance calendar

**GRC & Conformité > Tableau de bord > Calendrier de conformité** brings together the events you enter
(certification or surveillance audit, penetration test, crisis exercise…) and the deadlines of the
other registers: audits, management reviews, access reviews, periodic reviews, policies,
obligations, evidence. It can be exported to iCal.

![Compliance calendar](screenshots/tutorial/49-compliance-calendar.png)

Each deadline also appears in its owner's **GLPI planning**, read only.

![Compliance deadlines in the GLPI planning](screenshots/tutorial/51-planning-compliance-events.png)

### Step 22: Split the ISMS by entity (perimeters)

With several GLPI entities (for instance "North subsidiary" and "South subsidiary" under the root
entity), each risk belongs to an entity: a user limited to the North subsidiary only sees its risks.
To give a subsidiary its own Statement of Applicability:

1. Pick the North subsidiary in the GLPI entity selector.
2. Open Compliance > Annex A controls: the banner says the subsidiary follows the SoA of the root
   entity. Click **Create the SoA of this entity** and confirm.
3. The 93 controls of the subsidiary keep the applicability and justifications of the common SoA;
   review them one by one, then ask for management approval as for the common SoA.
4. Go back to the root entity in tree view: Dashboard > **Perimeters** compares both subsidiaries
   (SoA followed, implementation rate, approved version, open risks by level, open
   non-conformities by severity).
5. Audits follow the same logic: created in the North subsidiary, an audit, its findings and its
   evidence requests are only visible from the North subsidiary (and from the root entity in tree
   view). The team, evidence and auditor access lists only offer accounts with a profile in the North
   subsidiary. The treatment actions of a risk follow the entity of the risk.

### Step 23: Describe the context of the organization (clauses 4.1 and 4.2)

1. Open Compliance > **Context of the organization**. The "What is this page for?" box explains what
   is expected.
2. Click **Answer the question** in the climate change box: say whether it is relevant ("Retained by
   the management system") or not ("Not retained") and write why. Until then, requirement 4.1 cannot
   be marked compliant.
3. **Add an issue**: for instance "New cyber security law", external, regulatory category, with its
   effect on the management system and the related risks.
4. **Add an interested party**: for instance "Key account customers", customer type, who expect an
   incident notification within 24 hours. Choose "Retained by the management system", write the
   retained requirement, then link the contractual obligation and control A.5.24. A party can be a
   supplier or a group already recorded in GLPI.
5. Set an owner and a review date: the owner gets a reminder 30 days before. The first item moves
   requirement 4.1 (issue) or 4.2 (party) from "Not started" to "In progress".
6. The management review form summarises the context: number of issues and parties, items changed
   since the previous review, overdue reviews. For the auditor, export the list (CSV or PDF) with the
   GLPI export button.

### Step 24: Describe the required competences and follow the gaps (clause 7.2)

1. Open the Access review section > **Competences**. Click **Add the missing default functions**:
   CISO, DPO, top management, administrator, developer, technician and all staff arrive with their
   required competences (expected level and how to acquire it).
2. Open a function, for instance "System and network administrator". Describe its mission, then say
   who holds it: a user, a group (for instance "Infrastructure team") or a GLPI job title (for
   instance "Technician", as created by the Configuration GLPI Auto plugin). Adjust the required
   competences if needed.
3. In the **Competence catalogue**, open a competence and link the trainings of the plugin that give
   it, with the level reached. A person who passes the training (or one of its sessions) acquires the
   competence; if the training must be renewed, the competence expires with it.
4. For a certificate, a diploma or the experience noted at the annual review, use **Declare a
   competence with its evidence**: the reference of the evidence is mandatory, and the file is
   attached in the Documents tab (it can only be read with the rights on the declaration).
5. The **People and competences** matrix shows, for each holder, the level acquired and the level
   expected. Below the matrix, each gap comes with a proposed action: the training to plan, or the
   evidence to declare. Nothing is changed automatically.
6. Each function has its **security job description** as a PDF. Before the audit, click **Archive as
   evidence**: the dated file (job descriptions and gaps) is attached to requirement 7.2, whose form
   summarises the state of the competences.
7. Everyone finds their own competences in their preferences ("My competences" tab). The manager sees
   the matrix and the "Competences" tab of each user, with the plugin right and the right to read
   users, for the people of their entities.
8. A gap for which the person is already enrolled in a training (or a session) that gives the
   competence at the expected level shows **Training planned**. The **Trainings to plan** card lists,
   for each training that closes a gap, the people not yet enrolled: **Prepare a session** opens a
   new session of the training with these people preselected. Check the date and the list, then
   click "Add": nothing is saved before.
9. On the **Certification readiness** page, the step "Define and check the competences" (7.2) is done
   when each function has its required competences and its holders, each gap has a planned training
   and the competence file is archived. The dashboard card "Coverage of the required competences
   (%)" follows the same figures.
10. If your responsibilities are already described in the **Responsibility matrix**, a function can
    take its holders from it: in the form of the function, choose an **Activity of the
    responsibility matrix** and the **Role in the activity** (for instance "Backups" and
    "Performs"), then save. The people and groups who hold this role hold the function, with the
    badge "Follows the responsibility matrix": when the matrix changes, the function follows,
    nothing is copied.
11. Every week, the automatic action "competencegaps" sends the owner of the certification
    readiness (and the CISO group) the notification **Competence gaps without planned training**:
    each new gap, with the training to plan. A gap is reported only once. Set the recipients in
    Setup > Notifications; only those who can read the plugin and the users in all entities receive
    it. Nothing is changed automatically.

### Step 25: Keep the register of official contacts (controls A.5.5 and A.5.6)

1. Open Compliance > **Official contacts** (tab next to "Context of the organization"). The "What is
   this page for?" box explains what is expected.
2. Click **Add an official contact**. The record is an interested party of the context, already
   ticked "Official contact": there is no second register to maintain. An existing party (an
   insurer, a hosting provider recorded as a supplier) becomes an official contact by ticking the box
   on its record.
3. Fill in for instance "Data protection authority (fictitious)": category "Supervisory authority",
   contact details (phone, online form), **when to contact** ("Personal data breach with a risk for
   the persons, GDPR article 33"), **time limit** ("72 hours"), the authorised internal contact (the
   DPO) and, as a backup, a group (the crisis team). Tick "To contact for a personal data breach".
4. Add the national CSIRT and the police the same way (tick "To contact for a security incident"),
   your insurer and the special interest groups you follow (category "Special interest group",
   evidence for control A.5.6).
5. After checking the details, click **Record the verification**: the date and your name are kept in
   the history. A contact not verified for 12 months is flagged in the register, and its owner gets
   a reminder (at most once a month).
6. Click **Print the register (PDF)** and keep the copy with the crisis management plan: it stays
   usable when GLPI is down.
7. From a security incident or a personal data breach, the **Official contacts** tab shows the
   contacts to inform, with the time limit and the authorised person. Only contacts of the entity of
   the incident or of a parent entity (record visible in sub-entities) are listed.
8. On controls A.5.5 and A.5.6 of the SoA, the "Register of official contacts" box shows the number
   of contacts, verified or to verify, with links to the register and its PDF.
9. Also fill in the contact's **time limit in hours** (72 for the data protection authority, 24 for
   the early warning to the CSIRT): the **Official contacts** tab of an incident or a breach then
   shows each contact's deadline, counted from the detection of the incident or the awareness of
   the breach.
10. Once you have called or written to the contact, click **Record a contact** on its line: date and
    time, file number (for example "DOSSIER-FICTIF-001"), comment. If you decide it did not need to
    be informed, choose "Not required (decision)" and give the reason. The badge becomes "Contacted
    on time", "Contacted late" or "Not required (decision recorded)". Nothing is sent by the plugin.
11. The contact's record has a **Recorded contacts** tab: the history of your relations with this
    authority or special interest group, to show to the auditor.
12. When a contact only matters for some incidents (the sector CERT for malware, for example),
    choose these types in **Only for these types of incident**: it is then listed only on incidents
    of this type. Left empty, it is listed on every incident. An incident of the "Data breach" type
    also lists the contacts to inform for a personal data breach.
13. In the **Crisis communication** tab of an incident, a template whose distribution list holds an
    official contact offers the box **Also record it as a contact with the ticked official
    contacts**: recording the message you sent also records the contact (badge "From a crisis
    communication" in the Official contacts tab).
14. After each review of the register, click **Archive on controls A.5.5 and A.5.6**: the dated PDF
    is attached to both controls of the SoA (Documents tab), and the latest archived registers are
    listed at the top of the register.
15. The official contacts also appear at the end of the **business continuity plan (PDF)** of the
    business processes, and in the crisis room of an exercise or of a real crisis ("Official
    contacts to inform" box, included in the exercise report).

### Step 26: Check software licenses (control A.5.32)

The plugin reads the software and licenses already recorded in GLPI (Assets > Software, Licenses
tab); it changes nothing. You need the "Sensitive registers" right of the plugin, and the native
rights to read software and licenses.

1. Open Technical security > **Software licenses**. The "What is this page for?" box explains what
   is expected.
2. At the bottom of the page, check the list of **watched commercial publishers** (Microsoft, Adobe,
   Oracle, Autodesk...): it is the "Manufacturer" field of the software in GLPI. The second list
   leaves out the free tools of these publishers ("Redistributable", "Acrobat Reader"...). Only a
   person who can change the plugin configuration can edit these lists, with the **Change in the
   configuration** button (Setup > Plugins > GRC Manager, **Fleet** tab).
3. The counters give the number of findings, then grouped by entity:
   - **Commercial software without a license**: software from a watched publisher is installed, and
     no license counts for this entity. A license counts for an entity when it belongs to it, or when
     it is recursive and belongs to a parent entity.
   - **More installations than licensed seats**: for instance 12 computers for a 10-seat license. An
     unlimited license (number 0 or less) covers everything; an expired license no longer counts. A
     recursive license is shared by the sub-entities: "Shared with the sub-entities" counts their
     installations together. A child license ("As child of" field in GLPI) shares the seats of
     its parent: the family counts for the larger of the parent number and the sum of the children,
     with the **Child licenses counted once** badge.
   - **Expired license still in use**: computers are still assigned to it, or the software is still
     installed with no other valid license.
   - **License expiring soon** (a reminder, not a gap): a license in use expires within the next 60
     days and no renewal is recorded. Change this delay in the Fleet tab of the configuration ("Warn
     before a license expires", 0 to turn off).

   The **Over-quota allowed** badge marks an over-deployment on a license that allows it: it still
   has to be settled with the publisher. Above the findings, the **license coverage** gives the share
   of installed watched commercial software that has a valid license.
4. For each finding, open the software or the license (links) and fix it in GLPI: record the
   license you bought, add seats, uninstall the software, or renew the license and move the assigned
   computers.
5. Click **Export (CSV)** to hand the list to the auditor.
6. On control A.5.32 of the SoA, the "Software license compliance" box shows the counters, the
   licenses expiring soon and the license coverage; the ISMS consistency checks (tab of the
   dashboard) list each gap.

### Step 27: Prepare the certification audit with a target date

1. Open Dashboard > **Certification readiness**. The "What is this page for?" box explains what is
   expected.
2. Give a **target date**: either in the "Settings of the certification readiness" box (for
   instance 3 December), or by planning the audit itself. An audit whose type is "Initial
   certification audit", "Surveillance audit 1 or 2" or "Recertification audit", or an event of the
   compliance calendar of the same kind, is used automatically: nothing to enter twice.
3. Each step not done gets an **advised deadline**, counted back from the target date (the
   foundations first, then the internal audit, the management review and the treatment of
   nonconformities). A step whose deadline falls within 14 days is marked "At risk of being late"; a
   passed deadline is shown in red. This alert period is set in the "Alert (days)" field, and the
   "Advised deadlines per step" button opens the table of the number of days before the target date
   for each step (for instance internal audit 60 days, management review 30 days before an audit on
   15 March). A period set against the logical order (management review advised before the
   internal audit) is reported, never corrected for you.
4. Choose the **owner of the preparation** (otherwise, the owner of the target audit). The
   `certificationreadiness` automatic task sends them the "Certification step at risk" notification
   when a step approaches or passes its deadline, once per step and per state. Nothing is changed
   automatically. They must be able to read the plugin in every entity, since the state covers the
   whole ISMS.
5. The advised deadlines appear in the **compliance calendar** (and in the owner's planning), with a
   link to the step to complete.
6. Adjust the **thresholds** if needed: coverage target of the audit programme (100% by default, over
   the last three years) and share of trained participants (80% by default).
7. Once certified, enter the **certification date** (or complete the initial certification audit):
   the "Maintenance cycle" box shows the two annual surveillance audits and the recertification after
   three years, the target date follows the next one, and the steps to redo each year (risk
   assessment, SoA, internal audit, management review) are highlighted. Spreading the internal audits
   over the cycle stays in the **multi-year audit programme**.
8. The settings require the right to modify the plugin; the page stays readable with the read right.

The steps follow the active standards (**General** tab, **Active standards** box). Without
ISO/IEC 27001, the Statement of Applicability and the continuity exercises are no longer asked for:
the page keeps the steps of the harmonised structure (scope, context, policy, roles, risks,
objectives, competence, awareness, internal audit, management review, nonconformities), useful for
ISO 9001, 14001, 45001 or TAPA. When several certifiable standards are active, one indicator per
standard is shown under the score, computed on its own steps. GDPR has no indicator: it leads to no
certification.

### Step 28: Keep the register of operating procedures (control A.5.37)

1. Open Compliance > **Operating procedures** (tab next to "Security policies"). The page shows the
   coverage of the expected domains: backup, restore, monitoring, logs, updates, deployment, access
   management, incident management, changes, maintenance. Each domain is "Up to date", "Review due",
   "Not approved" or "No procedure".
2. On the row of a domain without a procedure, click **Add the procedure**. The record is a document
   of the policy library, already in the "Operating procedure" category and in the right domain:
   there is no separate object. An existing document becomes a procedure by choosing this category
   on its record.
3. Fill in for instance "Server backup procedure (fictitious)", version 1.0, its owner, and attach
   the document in the "Documents" tab. Have it approved ("Approved" status with its date, or the
   "Approval" tab when the workflow is enabled), then set the **next review**: without a review
   date, or once the date has passed, the domain shows "Review due".
4. In the **Reading acknowledgement** tab, add the groups or profiles that carry out the procedure
   (the operations team, for instance) to the audience, then launch the campaign: the register then
   shows the reading rate of the current version.
5. The list of domains is set in the plugin configuration ("Expected domains of operating
   procedures" box): untick a domain that does not apply to you, add your own, one per line.
6. Before the audit, click **Archive on control A.5.37**: the register is saved as a dated PDF on the
   control. **Print the register (PDF)** downloads it without saving it. On control A.5.37, the
   "Register of operating procedures" box shows the coverage; the approval records and the
   acknowledgement reports of a procedure are archived there (those of a policy stay on A.5.1).
7. The text of the procedure can be a GLPI **knowledge base article**: on the procedure, "Knowledge
   base" tab, link the article (for instance "Server backup: step by step (fictitious)"). The
   register shows the article and the attached documents under the title; a procedure with neither
   shows the "No content" badge.
8. Every year, read the procedure again with its owner. If it is still right, click **Record the
   review** on its record: today's date and your name are kept, without a new version, and the next
   review moves one year later (or to the date you set). The register shows "Reviewed on ... by ..."
   and the audit log keeps every review. If it changed, prepare a new version.
9. The consistency check lists the expected domains without an approved procedure (rule A.5.37).
10. On a procedure, the **Review history** frame lists every recorded review, the most recent first:
    date, person who did it and next review planned. The PDF of the register repeats this history,
    procedure by procedure: the auditor sees that the review is done every year, not only the last
    one.

### Step 29: Follow the hardware warranty (controls A.7.13 and A.8.9)

The plugin reads the financial information already recorded in GLPI ("Management" tab of a
computer, a monitor, a network device...): the **warranty start date** and the **warranty
duration** in months. It changes nothing. You need the "Sensitive registers" right of the plugin,
the native right to read financial information ("Management") and the right to read each type of
hardware.

1. On a fictitious computer, for instance "PC-ACCOUNTS-01", open the **Management** tab and enter a
   warranty start date (2023-01-01) and a duration (36 months). GLPI shows the warranty expiration
   date (2026-01-01).
2. Open Technical security > **Fleet vulnerabilities**, then scroll down to the **Hardware
   warranty** card, below the "End of support" card. Four counters give the number of pieces of
   hardware whose warranty is **expired**, **ending soon**, **running**, or **unknown** (no date or
   no duration: never counted as under warranty). A "Lifetime" duration counts as under warranty.
3. The table crosses the **hardware type** and the **entity**; only your entities are shown. The
   list below gives the hardware to handle, with a link to each record; the **All hardware** button
   shows all of it.
4. The "ending soon" threshold is the one of the end of support (90 days by default), set in the
   plugin configuration, "End of support (endoflife.date)" box. It applies even when endoflife.date
   is not enabled.
5. For each expired warranty, check that a maintenance contract covers the hardware, renew the
   warranty or plan the replacement. Click **Export (CSV)** to hand the list to the auditor (one
   piece of hardware per line, with manufacturer, model and dates).
6. On controls A.7.13 and A.8.9 of the SoA, the "Hardware warranty" box shows the counters; the
   ISMS consistency checks list each piece of hardware whose warranty has expired (rule "Hardware
   whose warranty has expired").
7. **Manufacturer end of life** (optional): when a manufacturer announces the date after which a
   model no longer gets repairs, spare parts or firmware, open the plugin configuration, box
   **Manufacturer end of life of hardware models** (link "Enter the end of life dates" of the
   card). The models in service in your entities are listed: enter for instance 2025-06-30 for the
   fictitious model "Test-Model 100", then **Save**. Nothing is written in the GLPI models; an
   emptied date is deleted, and each change is recorded in the audit log.
8. The card then shows the counters "Manufacturer end of life reached", "soon" (same threshold),
   "supported" and "no date", and the **Manufacturer end of life** column; the **To be handled**
   filter includes the hardware whose end of life is reached or near, even under warranty. The
   export adds the date and the state, the evidence of the controls counts them, and the
   consistency check lists each affected piece of hardware (rule "Hardware whose model has reached
   the manufacturer end of life").

### Step 30: Assess the physical security of the sites (controls A.7.1 to A.7.14)

1. The sites are the **locations of GLPI** (Setup > Dropdowns > Locations): create for instance
   "Fictitious head office, 12 Test Street, Sampletown" and "Fictitious warehouse, 4 Demo Lane".
   There is no second list of sites.
2. Open Compliance > **Physical security**, then **Assess a site**. Choose the site, the date and
   the assessor (who receives the reminder), and link the **physical and environmental security
   policy**: it stays a document of the policy library.
3. Once the assessment is saved, the **Physical security checklist** tab has one line per control
   A.7.1 to A.7.14 ("Not applicable" from the start for a control excluded from the SoA). For each
   line, click **Fill in**: state (compliant, partially compliant, non-compliant, not applicable),
   finding, evidence examined. Add the photos and reports to the "Documents" tab of the assessment,
   then cite them on the line: they can only be read with the right to read the assessment.
4. For a partial or non-compliant line ("Server rack door not locked", for instance), click **Create
   the action**: a pre-filled non-conformity opens (site, control, finding). Set the owner and the
   due date, then **Add**: the usual CAPA workflow takes over and the line shows the action and its
   status.
5. The **Zones of the site** tab lists the zones (public, controlled, sensitive, technical room),
   their access controls (badge, key, door code, video surveillance...), the authorized people and
   whether the access instructions are posted. A sensitive area or a technical room without access
   control or without instructions is flagged.
6. Set the assessment to **Completed**: the next assessment is set 12 months later. The automatic
   task "reassessmentreminder" warns the assessor 30 days before, then once a month until the site
   is assessed again; the date is also in the compliance calendar. The reassessment takes over the
   zones and shows, line by line, the state of the previous assessment.
7. The **Physical security** page compares the last assessment of each site, control by control,
   with the score and the due date. On an A.7.x control of the SoA, the "Physical security of the
   sites" box gives the state of the control on each site. The GLPI location also has a "Physical
   security" tab with the history of its assessments.
8. For the auditor, click **Report (PDF)** at the top of the assessment form: summary (assessor,
   status, policy, score), A.7.1 to A.7.14 checklist with findings, evidence and actions, then the
   zones and their access controls. The report is computed on demand with your rights.

### Step 31: Follow the TAPA FSR certification of a logistics site

With the **TAPA** standard active (plugin settings, standards tab) and access to that standard in your
profile, each physical security assessment of a site has a **TAPA FSR** tab.

1. The TAPA FSR requirements are reserved for TAPA members: the plugin contains none of their text.
   Import yours as a **custom framework** (GRC > Compliance > Custom frameworks), one requirement per
   row. Add an optional **levels** column to the file with the levels to which each requirement
   applies (for example "A B"; empty: all levels). These levels are shown on each requirement of the
   framework.
2. Open **Assets > Asset security > Physical security**, then the assessment of the site, **TAPA
   FSR** tab. Choose the **target level** (A, B or C), the **certification scheme** (single-site or
   multi-site, audited by a certification body; self-certification, possible at level C only), the
   version of the standard, the date and number of the certificate, and the framework where you
   imported your FSR requirements. Level A or B with self-certification is refused.
3. The **Certification deadlines** table computes the interim audits at the 1st and 2nd
   anniversaries (submitted at the latest 30 days later), the recertification audit recommended three
   months before the end, and the end of validity (three years, without extension). An interim audit
   is marked **Done** when a completed assessment of the site falls in its period: the yearly
   physical security assessment serves as the interim audit.
4. The **FSR requirements** block shows the progress of the self-assessment of your framework, with a
   link to continue it. With the **levels** column, only the requirements of the target level are
   counted.
5. A corrective action (SCAR) from the auditor is recorded as a nonconformity linked to the TAPA
   standard: answer within 10 business days, closure within 60 days at most, unless a waiver is
   granted.
6. The next assessment of the site takes over these settings.

These rules come from the public TAPA document "FSR 2023 Certification Framework Document".

### Step 32: Prepare crisis communication (control A.5.26, clause 7.4)

1. Menu **Assistance > Crisis and continuity**, **Crisis message templates** tab. Five templates
   are provided: major incident (first internal message and end of crisis), data breach
   (information of the people concerned), unavailability (message to users and customers) and
   ransomware (instructions to staff). Adapt them to your organization: subject, text, situation,
   stage and audience.
2. **Variables** are written between braces, for instance `{reference}`, `{title}`,
   `{detection_date}`, `{affected_systems}` or `{next_update}`: the template record lists them. They
   are replaced with the values of the incident when the message is prepared; a variable without a
   value becomes "[to be completed]".
3. In the **Distribution list** tab of the template, add the internal recipients (GLPI users and
   groups) and the external ones. External recipients are the **official contacts** of step 25
   (insurer, authority, provider...): record a missing recipient in the register of official
   contacts first. A contact without details, a user without an email address or a group without
   members is flagged "No address recorded".
4. During a crisis, open the incident (for instance "File server encrypted (fictitious)"),
   **Crisis communication** tab. The template suggested for the situation of the incident comes
   first; the subject and the text are already filled in. Read it, replace each "[to be
   completed]", untick the recipients not to inform, and add other recipients if needed (one per
   line).
5. Click **Copy the message** and **Copy the email addresses**, or **Export (.eml file)** to open a
   draft in your mail client. **The plugin never sends any email**: you send the message yourself.
6. Once the message is sent, click **Record as sent** (correct the date if it was sent earlier). The
   communication is added to "Communications made" with the date, the author, the recipients, the
   subject and the text; it is also written in the crisis log of the incident (private followup,
   without notification) and shown in the timeline of the post-incident report. The same tab exists
   on the data breaches of the GDPR register.
7. Recording a communication requires the right to update the incident (or the breach); reading it
   is enough to see the tab. Official contacts are shown only with the right on the organization
   context, and only those of the entity of the incident or of a parent entity.
8. On control **A.5.26** and on ISMS requirement **7.4**, the "Crisis communication" box shows the
   number of active templates, the templates without recipients, the situations without a template
   and the communications recorded within 12 months. During a crisis exercise, use the same
   templates from the exercise incident.
9. **Deputies**: when adding a recipient to the distribution list, choose in "Role in the list" the
   main recipient it stands in for (for instance the deputy of the fictitious director). The deputy
   is shown under its main recipient; a main recipient without a deputy has the "No deputy" badge
   (a group does not need one). In the incident tab, a deputy is ticked by default only when its
   main recipient is hidden or has no address. Removing a main recipient turns its deputies into
   main recipients.
10. **Groups**: the email addresses of the active members of a group are included by "Copy the
   email addresses" and by the `.eml` export; members without an address are counted.
11. **Annual review**: once a year, read the distribution list of each template again, then click
   **Mark the list as reviewed today** (right to update the templates). The box of control A.5.26
   counts the lists not reviewed within 12 months and the main recipients without a deputy.
12. **Exercises**: the communications recorded on the incident of an exercise (or of a crisis team)
   are shown in the crisis room, with a "Prepare a message" link, and in the PDF report of the
   exercise.

### Step 33: Match operating systems with CVEs (control A.8.8)

Fleet vulnerabilities follow installed software, firmware and **operating systems** ("Operating
systems" tab of a computer in GLPI: name, version, kernel version). An operating system is matched
with a CVE only after you have validated it. You need the "Sensitive registers" right of the
plugin with update, and the right to read software.

1. Open Technical security > **Software to watch**. The operating systems of the fleet are listed
   with an **Operating system** badge, for instance "Microsoft Windows 11 Pro 23H2" or "Debian
   GNU/Linux 12 (bookworm)". For Windows 10 and 11, the feature release (23H2) is part of the
   name, as in the NVD database.
2. For Windows 10 and 11, Windows Server 2016 to 2025, Debian, Ubuntu and Red Hat Enterprise
   Linux, the "Watched product" column shows a **Proposed match**, for instance
   `cpe:2.3:o:microsoft:windows_11_23h2`. Check it, then click **Accept the proposal**. For any
   other operating system, click **Look up the CPE** as for software.
3. Open **Fleet vulnerabilities**: the CVEs of the operating system carry the "Operating system"
   badge. The table, the "Vulnerabilities" tab of the computer and the CVE tab of a security
   incident only name the assets of your entities.
4. Versions are compared as in NVD: build number for Windows (kernel version), major version for
   Debian and RHEL, "22.04" for Ubuntu. When the inventory does not give the revision of the
   Windows build ("10.0.22631" instead of "10.0.22631.4317"), the computer stays "version not
   verifiable": it is neither reported vulnerable nor reported patched.
5. Update tickets link the affected computers of the ticket's entity, including those that become
   affected after the ticket was opened.

### Step 34: Describe the security crisis scenarios of the continuity plan (control A.5.29)

The continuity plan describes the technical recovery of each process (recovery strategy, RTO). This
step adds information security during the crisis: how to keep working without lowering security
when the crisis is itself an attack.

1. Menu **Assistance > Crisis and continuity**, **Security crisis scenarios** tab (next to the
   business processes). The **Business continuity** right of the profile is required.
2. Click **Add the default scenarios**: five scenarios are added to the active entity, ready to
   adapt: ransomware attack, data leak, compromise of privileged accounts, unavailability of a
   critical supplier, denial of service attack. Nothing existing is changed; a default scenario
   that was deleted comes back on the next click.
3. Open a scenario, for instance "Ransomware attack". In **Impacted processes**, choose the
   business processes this crisis would stop (for instance "Billing (fictitious)"): only the
   processes of the entity of the scenario are offered.
4. Read the **secure degraded mode** (limited access, actions validated by a second person,
   controlled communication) and the **roles** of management, the CISO and the IT department, then
   adapt them to your organization.
5. The **response playbook** is a remediation playbook of the incident library: the default
   scenarios use the ones provided (ransomware, data leak, compromised account). For denial of
   service and supplier unavailability, create the playbook in the library, then choose it here.
   **Crisis communication** points to the message templates of step 32.
6. **Exercise**: a finished crisis exercise (**Crisis exercises** page of the same section) of the
   chosen exercise scenario counts as an exercise of the scenario. A tabletop exercise held without
   the plugin is recorded in **Last exercise outside the plugin**, with its report attached.
7. At the top of the page, the coverage: **critical processes without scenario** (RTO of 24 hours or
   less), **scenarios never exercised** or not exercised for more than a year. Each scenario lists
   what remains to complete before the audit. The **Security crisis scenarios** tab of a business
   process shows the scenarios that impact it.
8. **Print the scenarios (PDF)** gives the document to show the auditor. On control **A.5.29**, the
   "Security crisis scenarios" box shows the coverage.
9. The **Preparedness** tab of a scenario gathers the evidence that it is ready, without copying
   anything:
   - **crisis exercises and review**: the finished exercises of the chosen exercise scenario, the
     review of the last one (objectives achieved, findings, improvement actions, validation) and what
     was recorded during the exercise (communications, official contacts, measured recovery times).
     The **Launch this exercise** button opens the crisis room. A review that is not validated
     appears in what remains to complete;
   - **recovery tests of the impacted processes**: the last test of each process, compared with its
     RTO. A critical process never tested appears in what remains to complete;
   - **crisis communication**: the message templates of the chosen situation and the number of
     recipients of their distribution list;
   - **official contacts** to inform: those marked "security incident", plus those marked "data
     breach" for a data leak situation, visible from the entity of the scenario, with their time
     limit and their last verification. They are also in the PDF.

### Step 35: Group business processes by category

To present business continuity by broad families (core, support, management processes...), put
each business process in a **business process category**. It is optional: a process without a
category works as before. The profile needs the **Business continuity** right (create, to add a
category).

1. Open **Setup > Plugins > GRC Manager**, **Risks and incidents** tab, **Business process
   categories** frame. Type for instance "Support (fictitious)" in **New category**, a comment if
   needed, then click **Add**. The table shows each category with its number of processes; change its
   name or comment then click **Save**, or click **Delete** (its processes then have no category).
2. Open a fictitious business process, choose the category in **Business process category**, then
   save.
3. In the business process list, the **Business process category** column lets you sort and filter
   by category (search: "Business process category" is "Support (fictitious)").
4. The **Business continuity plan (PDF)** orders the processes by category, with a heading row per
   category in the summary, then those without a category; the CSV export has a category column.
5. On **Backup coverage**, the **Coverage by business process category** frame gives, for each
   category, the number of assets concerned, the rate of recent backups and the number of assets
   per status. An asset counts in the category of each process that uses it (**Dependencies** tab
   of the process).

### Step 36: Schedule and measure recovery tests (control A.5.30)

The auditor asks for evidence that ICT recovery is tested regularly and that the measured times
meet the objectives. The profile needs the **Business continuity** right.

1. Open a fictitious business process, for instance "Invoicing (fictitious)", with an **RTO** of
   4 h and an **RPO** of 1 h, then the **Recovery strategy** tab.
2. In **Test programme**, set the **test frequency** (for instance 6 months). 0 keeps the frequency
   of the periodic review of continuity tests (yearly by default). The next due date and the
   **coverage by year** (green badge: objectives met, red: objectives missed, grey: not tested) are
   shown next to it.
3. Record a test: measured recovery time, **data loss** in minutes (the time between the last
   usable backup and the incident; leave it empty if it was not measured, 0 if nothing was lost),
   **type of exercise** (tabletop, functional, technical restore test, full-scale) and, if needed,
   the **item tested** among the dependencies of the process. The test is compared with the RTO and
   RPO of the process, and with those of the item tested (Classification tab).
4. On the **Crisis exercises** page, choose the type when starting; it can be changed in the crisis
   room until the review is validated. A test recorded from the crisis room takes the type of the
   exercise.
5. The list of business processes has a **Recovery test programme** button: every process, its
   coverage over four years, the frequency and the next due date, with the number of processes
   overdue or not tested this year. This is the view to show the auditor.
6. A process not tested in time (or never tested, one period after its creation) is reported to its
   owner and to the CISO group by the automatic action **businessprocessreminder**. Nothing is
   changed automatically.
7. On an item (server, application...), the **Business processes** tab lists the recovery tests
   that covered it. The list of types is set in **Setup > GRC Manager**, **Types of recovery
   exercise** box.
8. Attach the **evidence** of a test: a screenshot or the restore log of the backup tool, with the
   **Evidence (optional)** field when recording it, or later with the **Attach** button of the
   **Evidence** column. The file becomes a GLPI document, readable only by those who can see the
   process; it also appears in the **Business processes** tab of the item tested, and the evidence
   of control A.5.30 counts the recent tests that have one. Removing the test removes its evidence.

### Step 37: Frame secure development and releases (controls A.8.25 to A.8.31)

The plugin relies on the **appliances** of GLPI (Assets > Appliances) and on the **changes**
(Assistance > Changes): it creates no other object. You need the **Asset security** right; to
approve a release, its **Decide on releases** box (GRC Manager tab of the profile, given to
Super-Admin at installation).

1. Open a fictitious in-house application, for instance "HR portal", then the **Secure
   development** tab. Fill in the owner (empty: the technical owner of the application), the code
   repository (https://, ssh:// or git@ address), the **framework followed** (OWASP ASVS, OWASP Top
   10, OWASP SAMM, ANSSI recommendations or other) and its level, then tick **Mandatory code
   review**, **Static analysis (SAST)**, **Dynamic analysis (DAST)** and **Dependency analysis**.
   Give the tools and their frequency.
2. Answer **Separated environments** (yes or no). When yes, tick what is actually separated
   between development, test and production: **access**, **data** (no production data outside
   production, or anonymised) and **configuration**; a missing box shows a partial separation. When
   the answer is no, the justification is mandatory (accepted risk, compensating measure).
   Then describe the **security requirements** of the application (A.8.26) and the **secure
   architecture principles** applied (A.8.27), or link the specification and the architecture
   document. When the development is entrusted to a supplier (A.8.30), tick it, choose the supplier
   of GLPI, tick **Security clauses in the contract** and describe the supervision of the supplier
   (review of deliveries, acceptance tests, right to audit). Save: the application enters the
   register.
3. Create the change of the new version and link the application to it (**Items** tab of the
   change). A **Security release validation** tab appears.
4. Before the release, tick the **checklist**: tests passed (including security tests), code review
   done, vulnerabilities found treated, and write down the evidence (SAST report, review link). Save.
5. The CIO or the CISO chooses their role and clicks **Approve the release** (only possible when
   the whole checklist is ticked) or **Reject the release** (reason mandatory). The decision is
   recorded with its author and date, and written in the history of the change; the checklist is
   then frozen. **Reopen the decision** makes it editable again, and the history keeps the previous
   decision.
6. Open Compliance > **Secure development**. The page gives the register of applications, their
   practices, the **applications without separation of environments** and the **releases without
   security validation** of the last 12 months (solved or closed change linked to an application of
   the register, without validation, rejected, or approved after the release). Only your entities
   are shown; the releases require the right to see all changes.
7. On controls A.8.25 to A.8.31 of the SoA, the **Secure development** box shows the indicators
   useful to each control: documented requirements (A.8.26), architecture principles (A.8.27),
   outsourced applications without supplier or clauses (A.8.30), partial separation (A.8.31). This
   evidence helps lift the audit findings on the development life cycle, secure coding, security
   testing and separation of environments.

### Step 38: Analyse the threats to an application with STRIDE (controls A.8.25 to A.8.27)

During the audit, you are often asked how threats are taken into account when designing an
application developed in-house. The **Threat analysis** tab of the application keeps the record.
You need the **Asset security** right and read access to appliances.

1. Open the fictitious application "HR portal" (Assets > Appliances), then the **Threat analysis**
   tab. If the application has no **Secure development** sheet yet, a box suggests filling it in:
   without it, the analysis does not count in the register.
2. Click **Add a threat**. Choose the **STRIDE category** (spoofing, tampering, repudiation,
   information disclosure, denial of service or elevation of privilege; the **STRIDE categories**
   link opens the Microsoft documentation that defines them), give the **component or data flow**
   (for example "login page"), describe the threat, the **measure chosen** and the **status**. A
   measure in place must be described.
3. If the threat needs to be followed in the risk register, choose the matching **risk of the
   register**. A risk you cannot read is not offered. If it does not exist yet, click **Create a
   risk** in the **Risk of the register** column of the threat (risk creation right): the risk is
   created with the name of the application, the category, the component, the threat and the
   measure chosen, linked to the threat, and its form opens so that you complete the assessment.
4. The summary at the top of the tab counts the threats per category: a greyed category has no
   threat studied yet. **Edit** and **Delete** act on one line.
5. When the analysis is reviewed (at least every 12 months and after each major change), write a
   comment and click **Record a review today**. The review keeps the date, the person, the number
   of threats and of open threats; the badge shows the date of the next review, or an overdue
   review.
6. On the form of controls A.8.25 to A.8.27 of the SoA, the **Threat analysis of the applications
   (STRIDE)** box counts the applications of the register that have an analysis, those reviewed in
   the last 12 months and the threats still open.
7. To hand the analysis to the auditor, click **Export the analysis as PDF** above the list of
   threats. The report shows the summary, the threats by STRIDE category with their measure, status
   and risk, and the dated reviews.

### Step 39: Use phishing simulations as evidence of awareness (clause 7.3, control A.6.3)

1. Before the first simulation, inform the staff that phishing simulations take place (purpose:
   awareness, not sanction), and record this processing in the GDPR register: the results per
   person are personal data. Decide how long you keep them (for instance until the remedial
   training is done).
2. Run the campaign with your simulation tool (GoPhish, the tool of a provider...). **The plugin
   never sends any email.**
3. In the plugin menu, open **Operations > Phishing simulations** (next to the trainings), click
   **Add** and fill in the name (for instance "Fake parcel delivery (fictitious)"), the date, the
   tool, the scenario and the targeted population. Choose the entity of the people concerned.
4. In the **Results** tab, choose the CSV export of the results (one line per person) and click
   **Next**. The usual columns are recognised: email address or login, email received, opened,
   link clicked, data entered, reported, or the "status" column of a GoPhish export. Check them,
   then click **Import**. A new import replaces the results of the campaign; the **Example file**
   shows the expected format with fictitious addresses.
5. Each line is matched with an active GLPI user of the entity of the campaign by email address (or
   login). The lines not matched (unknown or ambiguous address, person of another entity) are listed
   with their line number: correct the address in GLPI or in the file, then import again.
6. The tab shows the rates out of the emails received (opened, link clicked, data entered,
   reported). The list of campaigns shows the trend from one campaign to the next. To follow the
   click rate with thresholds, create a risk indicator (KRI) with the source "Click rate of the last
   phishing simulation (%)".
7. Click **Offer a remedial training**: a training form opens with the people who clicked or
   entered data. Check it and click **Add**; nothing is saved or sent before that.
8. **Who sees what**: the results per person and the lines not matched require the right on
   sensitive registers (read; update to import or delete). Without it, only the rates are shown, and
   not at all below 5 people. Each person sees their own results in **Preferences > My phishing
   simulations**. Once the follow-up is done, click **Delete the results per person**: the rates of
   the campaign are kept.
9. On control **A.6.3** and on ISMS requirement **7.3**, the "Phishing simulations" box shows the
   number of campaigns within 12 months, the rates of the last campaign and the change in clicks
   since the previous one.
10. **Rates by group and by entity**: the **Results** tab also shows the rates by GLPI group of the
    matched people (a person in several groups counts in each). Without the right on sensitive
    registers, the groups of fewer than 5 people are combined into "Other groups", hidden too if
    they remain too small. When your campaigns cover several entities, the list of campaigns shows
    the last campaign of each entity. These rates are anonymous and stay after the results per
    person are deleted. On the dashboard, add the card "Phishing simulations: rates by campaign (%)"
    to follow the clicks, the data entered and the reports from one campaign to the next.
11. **Retention period**: in the configuration of the plugin, set **Phishing simulations: retention
    of the results per person** (in months from the date of the campaign; 0 = until you delete them
    by hand). It needs the right to update the sensitive registers. The daily automatic action
    "phishingretention" then deletes the expired results per person and keeps the rates; the
    **Results** tab shows the planned date. Write the same period in your GDPR register.

### Step 40: Prepare the audit with the audit plan of the certification body

The certification body does not audit every process each year: it samples them over its three-year
cycle and announces them in its audit plan. The screen **Audits and evidence > Audit plan of the
certification body** copies this programme: processes in rows, one column per certification audit
of each year of the cycle (the default cycle is set in the multi-year audit programme).

1. Record each certification audit of the cycle with its planned date (initial or recertification
   audit, surveillance 1, surveillance 2): its column appears in the matrix.
2. Tick, in the column of each audit, the processes announced by the body, then click **Save**.
   They can also be chosen in the **Audit plan of the certification body** tab of the audit.
3. Before the audit, the **Audit of the year** block (and the same tab) lists each sampled process
   with the findings of previous certification audits that concern it and whether they are lifted,
   its Annex A controls and the plugin registers that answer it. The link "See these findings and
   their evidence" opens the findings view filtered on this process.

The processes are those of the internal audit programme: the ISMS activities of the
**responsibility matrix** (for example context and scope, ISMS planning, access control,
suppliers). A finding is linked to a process when its **Audited process** field repeats the name of
the process (the field suggests it), or when its clause or control is one of the controls of the
process. Ticking requires the right to update the audit concerned. The audit list shows the
**Audit type** column right after the title.

### Step 41: Answer the findings of the certification body on time

After the audit, the certification body sets two deadlines in its report: sending the **action
plan** (for each nonconformity: correction, root cause and corrective action), then sending the
**evidence that the findings are lifted**. It accepts the plan or asks you to complete it.

1. On the certification audit, fill in **Certification body report received on**, **Action plan due
   to the certification body** and **Evidence due to the certification body**.
2. Open the **Response to the certification body** tab of the audit: the deadlines and the days
   left, then the state of each finding (action plan to send, due soon, overdue, sent, accepted, to
   complete; evidence to send or sent). The **To fill in** column shows what is missing before
   sending (correction, root cause, corrective action, owner, due date).
3. Complete each nonconformity (the **Correction** field appears on a finding of a certification
   audit), then click **Corrective action plan for the certification body (PDF)** and send this
   document to the body.
4. On each finding, in the **Response to the certification body** block, record the date the
   action plan was sent, the **decision of the certification body** and its feedback, then the date
   the evidence was sent (the evidence itself is attached in the Documents tab).

A response is expected for each nonconformity; it is optional for an area of concern or an
opportunity for improvement. A deadline is shown as close 7 days before it. **Certification
readiness** counts the action plans and evidence still to send, and those overdue. Nothing is
changed automatically: status, owner and due date stay as you enter them.

### Step 42: See what blocks each control of the SoA

Before an audit, you need to know why a control is not compliant yet. The plugin gathers in a
single list what its other screens already report, without computing anything again.

1. Open a control of the **Statement of Applicability**, tab **What blocks this control**: each
   blocker shows its severity, its category (technical check, evidence, policy, effectiveness test,
   nonconformity, waiver, SoA), the details and what to do.
2. Click **Fix**: the screen concerned opens (Documents tab of the control, tests tab, form of the
   nonconformity, policy or waiver, automated technical checks).
3. For an overview, open **Blocked controls** in the tab bar of the Compliance section: the blocked
   controls of the SoA of the active entity, sortable by severity, number of blockers or control
   code.

A nonconformity is linked to a control when its **Clause or control** field quotes the code of the
control (for example A.8.16), or when it was opened by an ineffective test of the control. A draft
policy blocks control A.5.1. Only what you are allowed to read is shown, and nothing is changed
automatically.

### Step 43: Hand the evidence pack to the auditor (clauses 7.5.3 and 9.2)

Before the visit, the auditor often asks for all the evidence of the audited perimeter. The
**Compliance > Evidence pack** page prepares it as one ZIP archive.

1. Choose the **perimeter** (an entity) and click **Show the contents**: number of pieces included,
   expired, without a file or over the size limit, applicable controls without evidence, and the
   list of expired evidence.
2. Renew expired evidence (**Evidence validity** tab of the control) and attach what is missing.
3. Click **Generate the evidence pack**, then download it from **Archived evidence packs**: the
   archive holds a PDF index (control by control, requirement by requirement, with the date, state
   and SHA-256 fingerprint of each piece), a `SHA256SUMS.txt` file and the pieces, each stored once
   in the `evidence` folder.

Only the pieces you can read enter the archive; expired evidence is listed in the index but not
included. The size limit is set on the page (200 MB by default). The archive is kept as a
restricted document: you, and anyone who can read every piece it contains, can download it.
Nothing is changed in the registers.

### Step 44: Check the disk encryption of the fleet (controls A.8.24 and A.8.1)

For each volume of a computer, the GLPI inventory agent reports the encryption state, the tool
(BitLocker, FileVault, LUKS, VeraCrypt...) and the algorithm. The plugin reads this data; it changes
nothing in GLPI and never reads nor stores any recovery key. You need the plugin right and the
native right to read computers.

1. Open Technical security > **Disk encryption**. The "What is this page for?" box recalls what is
   expected.
2. In **Which computers must be encrypted?**, choose the computers concerned: all of them (default),
   laptops and tablets only (computer type reported by the agent: Laptop, Notebook, Tablet...), or
   the selected types. You can add any computer classified with a medium or high confidentiality
   (C/I/A classification, tab of the computer form). This rule is set once in Setup > Plugins > GRC Manager, **Fleet** tab (**Change in the
   configuration** button of the page); it requires the right to update the plugin.
3. The counters give the rate of computers concerned that are fully encrypted, the rate of laptops,
   the weak (DES, RC4...) and older (BitLocker with diffuser, CBC mode) algorithms, then the number
   of computers fully encrypted, partially encrypted, not encrypted or of unknown state (no volume
   inventoried: no agent, or an agent too old).
4. The tables by entity, type and location show where to focus.
5. The list starts with the **gaps**: a computer concerned with a volume that is not encrypted, or
   encrypted with a weak algorithm. For each one: unencrypted volumes, tool, algorithm and date of
   the last inventory. Encrypt the computer, then wait for the next inventory.
6. **Recovery key backed up (declared)** column: tick the box and enter the date when the key is
   backed up (directory, team vault). Only this declaration is kept.
7. On controls A.8.24 and A.8.1, the "Disk encryption" box shows the rate, the date of the
   computation and the number of gaps. In the tests tab of the control, the technical check
   "Computers with an unencrypted disk" (A.8.24) or "Laptops with an unencrypted disk" (A.8.1) is
   recorded as an effectiveness test. The dashboard offers the card "Computers that must be
   encrypted and are (%)" and risk indicators the source "Laptops with an unencrypted disk (%)".

### Step 45: Limit the fleet security to the active equipment

By default, the Assets > Asset security pages take the whole GLPI inventory, including equipment in
stock, retired or lost. You can limit them to the equipment actually in service, according to one
or more GLPI statuses. You need the right to modify the Asset security section.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Active equipment** box.
2. In **Statuses of the active equipment**, choose one or more statuses (for example "In use"). A
   parent status includes all its sub-statuses, including those created later: choosing "In use"
   also keeps "In use > Loan".
3. The **Also count equipment without status** box is ticked by default: a newly inventoried
   machine often has no status yet and so stays visible. Untick it if all your equipment in service
   has a status.
4. Save. Fleet vulnerabilities, the most exposed machines, software to watch, end of life and
   warranties, technical checks, encryption, patches, logging, monitoring, management controllers,
   backups, EDR coverage, endpoint compliance and virtualisation, and their indicators, then count
   only this equipment. These pages show "Fleet limited to the statuses: ...", with a link to the
   setting for those who can change it.
5. On the form of equipment outside the active fleet, the **Security 360°** tab stays complete and
   says so. To go back to the whole inventory, empty the list of statuses.

### Step 46: Follow the security patch delay (controls A.8.8 and A.8.19)

The GLPI inventory agent reports the operating system of each computer, its version and, depending
on the platform, the installed updates (Windows KB articles) or the installed packages with their
date. The plugin reads this data; it starts no update and changes nothing in GLPI. You need the
plugin right and the native right to read computers.

1. Open Technical security > **Security patches**. The "What is this page for?" box recalls what is
   expected.
2. In **Target delays by criticality**, set the number of days allowed since the last patch for
   critical, important and standard computers (15, 30 and 60 days by default). The criticality comes
   from the C/I/A classification of the computer; a computer that a declared network flow publishes
   on the Internet is critical. These delays are set in Setup > Plugins > GRC Manager, **Fleet** tab
   (**Change in the configuration** button); it requires the right to update the plugin.
3. The counters give the rate of computers on time, the number late and of unknown state (no dated
   update: no agent, or a system whose agent does not report updates), and the critical servers and
   computers published on the Internet that are late.
4. The list starts with the late computers, those exposed on the Internet and critical first. For
   each one: system and version, date and origin of the last known patch, target delay, days late,
   known CVEs of the system and end of support, date of the last inventory ("Old inventory" badge
   beyond 30 days). Apply the patches, then wait for the next inventory.
5. On controls A.8.8 and A.8.19, the "Security patches" box shows the rate, the late computers and
   the date of the computation. The dashboard offers the card "Computers with security patches on
   time (%)" and risk indicators the source "Critical servers with overdue patches".

### Step 47: Measure the multi-factor authentication coverage (controls A.8.5 and A.5.17)

The auditor asks which accounts, and above all which administrators and remote access accounts,
are protected by multi-factor authentication (MFA). The plugin reads GLPI two-factor authentication
and the methods you import from your identity provider; it changes nothing and never reads any
secret. You need the plugin right and the native right to read users.

1. Open Access review > **MFA coverage**. The "What is this page for?" box recalls what is expected.
2. The counters give the MFA rate of all the active accounts of your entities, of the
   **administrators** (profile that can change the GLPI configuration or the profiles, or
   administrator role reported by the provider) and of the **remote access accounts**.
3. In **Methods registered with your identity provider**, choose the provider (Microsoft Entra ID,
   Okta, Google Workspace, on-premises solution) and import its CSV export. For Entra ID:
   Protection > Authentication methods > User registration details, download. For another tool:
   one line per account with the columns `login` or `email`, `methods` (or `mfa` yes/no), and
   optionally `admin`, `remote_access`, `excluded`, `exclusion_reason`. Accounts are matched on the
   login, the email address or the part of the UPN before the @; those that match no GLPI account
   are listed separately. For Entra ID, you can also read the report directly: register an
   application in the Entra admin center, grant it the AuditLog.Read.All application permission
   with admin consent and create a client secret. Then open Setup > Plugins > GRC Manager, tab
   **Connectors** (or the **Set up the connection** button of the **Read Microsoft Entra ID
   directly (Microsoft Graph)** box), enter the tenant, the application ID and the secret in
   **Microsoft Entra ID and Microsoft Graph** and save; **Test the connection** checks them without
   reading anything. Back on the page, **Read now from Microsoft Graph** replaces the Entra ID
   import of the entity; nothing is written in Entra ID.
   If the tenant is shared with other companies, fill in **Allowed UPN domains** (for example
   `example.com, subsidiary.example.com`): only the accounts whose UPN ends exactly with one of
   these domains are read and counted. A subdomain is listed on its own.
4. For **Okta** and **Google Workspace**, a direct reading also replaces the CSV export, still read
   only. In the **Connectors** tab of the configuration: in the **Okta: MFA factors** box, enter the
   domain of the organization (for example `example.okta.com`) and an API token created by a
   read-only administrator (Security > API > Tokens); in the **Google Workspace: 2-step
   verification** box, paste the JSON key of a service account whose client ID was granted, in the
   Google Admin console, domain-wide delegation for the `admin.directory.user.readonly` scope only,
   and the address of an administrator who can read the users. The token and the key are encrypted
   and never displayed again. On the page, the **Read Okta and Google Workspace directly** box
   offers **Read now** for each of them. Google only tells whether the account is enrolled in
   2-step verification, not the method: an SMS is therefore not reported there as a weak method.
5. To keep the coverage up to date without clicking, tick **Read the MFA methods automatically**
   in each box and choose the entity where the result is stored. The automatic action "mfasync" is
   disabled by default; it runs once a day as soon as a provider is ticked (frequency can be
   changed from the **Open the automatic action** link). A reading that fails or stops early
   replaces nothing.
6. Choose the GLPI groups of the VPN or remote desktop users in Setup > Plugins > GRC Manager, tab
   **People and policies**, box **Which accounts have remote access?** (the **Change the
   settings** button of the page leads there).
7. The list starts with the **gaps**: administrator without MFA, remote access without MFA, SMS,
   call or email only, account excluded without justification. Fix them in your identity provider,
   then import a new export.
8. On controls A.8.5 and A.5.17, the "MFA coverage" box shows the rates, the number of
   administrators without MFA and the date of the computation. The dashboard offers the card
   "Administrators protected by MFA (%)", risk indicators the source "Administrators without MFA",
   and the Account hygiene page recalls their number.

### Step 48: Check that important assets send their logs (controls A.8.15, A.8.16 and A.8.17)

The plugin compares the list of hosts known to your log platforms with the computers and network
devices of GLPI. It only reads: it runs nothing on the platforms and changes nothing in GLPI. You
need the plugin right and the native right to read computers.

1. Open Technical security > **Logging coverage**. The "What is this page for?" box recalls what is
   expected.
2. In **Which assets must send their logs?**, choose the assets concerned (by default critical
   assets, servers and network devices), the number of days without event after which the logs are
   considered stopped (7 by default) and the retention required by your policy (180 days by
   default). An asset is critical when one axis of its C/I/A classification is high or when a
   network flow publishes it on the Internet. These settings are made in Setup > Plugins > GRC
   Manager, **Fleet** tab (**Change in the configuration** button of the page).
3. In **Log sources**, import the list of hosts of each platform: for example, in Splunk, the search
   `| metadata type=hosts index=*` exported as CSV (columns `host`, `lastTime`); in Graylog, Elastic
   or OpenSearch, a table of the sources with their last timestamp. When the Wazuh plugin is active,
   its active agents are read directly. A new import of the same platform replaces the previous one.
   Only the name, the address and the date of the last event are kept.
4. In **Retention and clock synchronization**, declare for each platform the retention, the
   obligation of the register that imposes a retention (and how long), and the time server. The
   retention required is the longest between the policy and the obligation; a badge flags a
   retention too short or not declared.
5. The list **Assets that must send their logs** starts with those that send nothing, then those
   whose logs stopped, critical assets first. Hosts that send logs but that GLPI does not know are
   listed apart: check their name or add them to the inventory.
6. On controls A.8.15, A.8.16 and A.8.17, the "Logging coverage" box shows the rate, the critical
   assets without logging, the platforms whose retention is not enough and the date of the
   computation. Risk indicators offer the source "Critical assets without logging (%)".

### Step 49: Measure configuration compliance with OpenSCAP (control A.8.9)

OpenSCAP checks a machine against a hardening guide (CIS, ANSSI, DISA STIG... profiles of the SCAP
Security Guide project) and writes an XCCDF or ARF results file. The plugin reads this file: it
starts no scan and changes nothing on the machines. You need the plugin right and the native right
to read computers; importing requires the right to update the plugin.

1. On the machine, run the scan with a results file, for example
   `oscap xccdf eval --profile <profile> --results-arf results-arf.xml <ssg-datastream.xml>`.
   The `--results` option (XCCDF only) works too. The HTML report cannot be imported.
2. Open Technical security > **Configuration compliance**. The "What is this page for?" box recalls
   what is expected. In **Import OpenSCAP results**, choose the file and click **Import**. One file
   can hold several machines; a file already imported is not counted twice. A fictitious example
   file can be downloaded.
3. Each result is matched to the GLPI computer of the same name (host name, full name or short
   name), among those you can see. Results without a computer, or with several computers of that
   name, are listed in **Scan results not matched to a computer**: choose the computer and click
   **Match**.
4. The counters give the average compliance, the number of machines scanned, those below the 80 %
   target and those with a high severity rule failed. The rate of a scan is the share of rules
   passed among the rules checked (not applicable rules do not count). The list shows the last scan
   of each computer, the least compliant first, with the change since the previous scan of the same
   profile.
5. **Details** opens a scan: failed rules by severity and history of the machine. The **Propose a
   ticket** button creates, only when you click, a remediation ticket linked to the computer with
   the failed rules. The most frequent failed rules of the fleet are at the bottom of the page.
6. On control A.8.9, the "Configuration compliance" box shows these figures and the date of the
   last scan. Risk indicators offer the source "Scanned computers with a high severity configuration
   rule failed (%)".

Import security: the file is read as a stream (large ARF reports are accepted), any document type or
entity declaration is refused and no network access is made while reading. The file itself is not
kept, only the counts and the failed rules.

If the Docker Inventory plugin (0.12.0 or later) is installed, the same box adds a line **Docker
inventory: risky configuration**: share of services without a critical or high gap (the figure to
show the auditor), share without any gap, exceptions expired or ending within 30 days, and a link to
the "Risky configuration" sub-page of the plugin.

### Step 50: Follow the Active Directory security audit (controls A.5.15 to A.5.18, A.8.2 and A.8.5)

The Active Directory is the first target of attacks: privileged accounts, delegations, inactive
accounts. The plugin keeps the results of the audits your team runs with PingCastle; it runs no
tool and never queries the directory. The page is reserved to the sensitive registers right: these
reports describe the weaknesses of the domain.

1. On a computer of the domain, run PingCastle and choose the health check (`--healthcheck`
   option). It produces an `ad_hc_<domain>.xml` file (and an HTML file, not needed here). PingCastle
   is free for internal use; a service provider auditing a customer needs a licence.
2. Open Technical security > **Active Directory security audit**. The "What is this page for?" box
   recalls what is expected. To try it, download the fictitious example report (domain
   `exemple.test`).
3. In **Import a PingCastle report**, choose the XML file and leave the archive box ticked: the
   report, stripped of its passwords, is kept as a restricted document. This requires the right to
   update the sensitive registers. A file that declares a DOCTYPE or entities is refused, and the
   same file is imported only once.
4. The card of each domain gives the last score (from 0, the best, to 100) with a green, orange or
   red badge, and its change since the previous report. The details show the score of each category
   (stale objects, privileged accounts, trust relationships, anomalies).
5. The list of **rules triggered** gives, for each one, the severity, the points, the PingCastle
   finding and the Annex A controls it concerns. Only these items are kept: never the list of
   accounts, nor a password found in the group policies (a red badge reports them: change them).
6. For a rule you treat, click **Propose an action**: the non-conformity form opens pre-filled
   (domain, rule, controls, finding). Review it, set an owner and a due date, then save. Or click
   **Open a ticket**. Nothing is created without your click, and these links follow the rule in the
   next reports.
7. Import a new report after the fixes: the page shows the rules that appeared ("New" badge) and the
   rules resolved since the previous report.
8. On controls A.5.15, A.5.17, A.5.18, A.8.2 and A.8.5, the "Active Directory security audit" box
   shows the score of each domain and the number of rules that concern the control. The dashboard
   offers the card "Active Directory security score" and risk indicators the source of the same
   name.

### Step 51: Add Purple Knight, Maester and ScubaGear to the security audit (controls A.5.15 to A.5.18, A.5.23, A.8.2 and A.8.5)

The **Active Directory security audit** page also reads the files of three other free tools. The
type of file is recognised automatically; the plugin runs no tool and never queries the directory
or the Microsoft 365 tenant.

1. **Purple Knight** (Active Directory, indicators of exposure and of compromise): after the scan,
   save the security indicators as CSV, then import that file. If the export has no domain column,
   fill in the **Domain (if the file gives none)** field. The Purple Knight score goes from 0 to 100,
   100 being the best: the page reverses it (100 minus the score) to keep the same reading as
   PingCastle, 0 being the best.
2. **Maester** (Entra ID and Microsoft 365): run `Invoke-Maester`, then import the
   `TestResults-<date>.json` file of the `test-results` folder. **ScubaGear**: run `Invoke-SCuBA`,
   then import the `ScubaResults_<identifier>.json` file of the output folder. The score of the page
   is the share of checks that failed.
3. Each card shows the badge of the tool. The details give the number of checks passed, then the
   list of **checks failed** with their severity, their category (account security, delegation,
   Kerberos, Entra ID identity, Microsoft 365 services...) and the Annex A controls concerned
   (A.5.23 for cloud services). The **Propose an action** and **Open a ticket** buttons work as for
   PingCastle.
4. Only the score and the failed checks are kept: never the list of accounts, the raw configuration
   of the tenant (`Raw` section of ScubaGear), the account that ran Maester, nor any text that looks
   like a password. Files that are too large, too deep or malformed are refused. Only the PingCastle
   report can be archived as a restricted document.
5. For an Entra ID tenant, a box points to the **MFA coverage** page: Maester and ScubaGear check the
   configuration (conditional access, authentication methods, roles), while the MFA coverage account
   by account comes from that page (Microsoft Graph or CSV import). The Active Directory security
   score of the dashboard and of the risk indicators only counts PingCastle and Purple Knight.

### Step 52: Check the access rights of the Windows file shares (controls A.5.15, A.5.18 and A.8.3)

The auditor asks for evidence that access to shared folders is limited to what is needed and
reviewed. The plugin never connects to a file server and never changes a right: an administrator
runs a read-only PowerShell script, then imports the CSV file it produces. You need the plugin right
and the right on the sensitive registers (with modification to import).

1. Open Access review > **File share access rights**. The "What is this page for?" box recalls what
   is expected.
2. In **Import the rights of a file server**, click **Download the PowerShell script** and copy
   `Export-GrcShareAccess.ps1` to the file server. Run it with an account that can read the folders:

   ```powershell
   .\Export-GrcShareAccess.ps1 -Depth 2 -OutFile shares.csv
   ```

   The script reads the shares (`Get-SmbShare`, administrative shares excluded), their share
   permissions (`Get-SmbShareAccess`), the NTFS permissions of the root and those set on the
   subfolders down to `-Depth` levels (`Get-Acl`), the inheritance and the owner.
   `-Share Accounting,Projects` limits the reading to some shares; `-ResolvePrincipalType` asks
   Active Directory whether each account is a user or a group. An export from another tool is
   accepted if it has columns such as `Server`, `Share`, `Folder`, `Identity`, `Rights`,
   `AccessType`, `IsInherited` and `InheritanceProtected`; **Download an example file** shows one.
3. Import the file. Accounts are matched with the GLPI users (login) and groups (name). A new import
   of the same server shows the **rights added and removed** since the previous one; the history is
   in **Imports and changes over time**.
4. The list of shares starts with the most exposed. The gaps reported are: **everyone can modify**
   (Everyone, Authenticated Users, Domain Users or Guests with a modify right), **deleted** (unresolved
   SID or account in the GLPI trash) or **disabled account** that still has rights, **right given to
   a person** rather than to a group, **broken inheritance** on a subfolder of a sensitive share,
   **share without an owner**.
5. Open a share: classify it (confidentiality, integrity, availability) and designate its
   **owner**. The weighted score adds 3 for each serious gap and 1 for the others, multiplied by 3
   for a share classified high and by 2 for medium.
6. Click **Start a review**: the owner decides for each right (keep, change or remove, with a comment
   for the last two), then **Close the review**. Decisions are recorded with their author and date.
   The administrator applies the changes on the server; the next import shows the removed rights.
7. On controls A.5.15, A.5.18 and A.8.3, the "File share access rights" box shows the number of
   shares, those with a gap, the rights that let everyone modify, those of deleted or disabled
   accounts and the shares reviewed in the last twelve months.

### Step 53: Prove that important assets are backed up (controls A.8.13 and A.5.30)

The plugin compares the machines known by your backup tools with the computers and network devices
of GLPI. It only reads: it never starts a backup or a restore and changes nothing in the tool nor in
GLPI. You need the plugin right and the native right to read computers.

1. Open Technical security > **Backup coverage**. The "What is this page for?" box recalls what is
   expected.
2. With the **Change the settings** button (Setup > Plugins > GRC Manager, **Fleet** tab), frame
   **Which assets must be backed up, and how often?**, choose the assets concerned (by default
   critical assets and servers), the default maximum age of the last successful backup (48 hours)
   and how often restores must be tested (12 months). The maximum age of an asset is the smallest
   RPO among the asset (C/I/A classification tab) and the business processes that use it; without
   any RPO, the default value applies.
3. For **Veeam Backup & Replication**, create a dedicated account with the "Veeam Backup Viewer"
   role (read only) in the Veeam console, then, with the **Set up the connection** button (**Connectors** tab of the
   configuration), enter the address of the server (for example
   `https://veeam.example.test:9419`), the account, its password and the REST API revision. The
   password is encrypted with the GLPI key and never displayed again; **Test the connection** checks the account without reading anything. On
   the backups page, **Read now from Veeam** reads,
   on your click only, the restore points of the last 31 days and the last result of each job. A
   refused or incomplete reading replaces nothing. A server with an internal address requires an
   administrator to allow internal addresses in the configuration page of the plugin, and its
   certificate must be trusted by the GLPI server.
4. For the other tools (Acronis, Commvault, Synology Active Backup, Proxmox Backup Server...), export
   as CSV the list of protected machines with the date of their last backup, then import it in
   **Backup tools**. Recognized columns: machine (`host`, `vm`, `device`, `client`, `backup-id`...),
   `ip`, job, last success (`last success`, `last backup`, `backup-time`), date of the run and
   result. A log with one line per run is accepted: the most recent run of each machine counts. A new
   import of the same tool replaces the previous one.

   To import without a click, set a **watched folder** (**Connectors** tab of the configuration,
   **Backup coverage: watched folder** frame; update right of the Asset security section and of the GLPI configuration):
   a folder under the GLPI files folder (for example `_plugins/grcmanager/backups`), the **entity** of
   the results and the **backup tool**, set here and never by the file. A scheduled export of your
   tool drops a `.csv` or `.txt` file there (same columns as the manual import); the automatic action
   `backupcoverageimport`, disabled by default, imports it every hour, then moves it into `imported`
   or `rejected`. Each file replaces the previous results of that tool in that entity. An optional
   `computers_id` column (GLPI computer ID) takes precedence over the name and the IP address; it is
   ignored when the computer does not exist, is in the trash or is outside the chosen entity. The page
   shows where the results come from (watched folder, file name, date) and the button **Import the
   folder now** runs a pass at once.

   **Offline copies** (copies to tape, disconnected media) are the copy that ransomware cannot
   encrypt, the "1" of the 3-2-1 rule. Add an optional `kind` column (or `type`, `copy`) to the
   export: the values `tape`, `bande`, `offline` or `hors ligne` mark an offline copy, any other value
   a primary backup. An offline copy is followed apart: it never changes the state or the date of the
   primary backup, the risk indicator, the alert or the run history. An import only replaces the
   lines of the kinds it contains: the tape export of a tool does not erase its primary backups, and
   the other way round. In the same settings frame as step 2, the **maximum age of an offline copy**
   is 30 days by default (`0` turns the indicator off).
5. The list **Assets that must be backed up** starts with those without any backup, then those whose
   backup is too old, then those whose last attempt failed. It gives the maximum age and where it
   comes from, and the last restore test taken from the recovery exercises: record the test on the
   process ("Recovery strategy" tab), naming the asset tested. Backed up machines that GLPI does not
   know are listed apart. As soon as an offline copy has been imported, an **Offline copy** column
   (recent, too old or none) is added, with the filter **Without a recent offline copy**.
6. Under the backup tool of an asset, the **Run history** link lists every backup run imported for
   it, most recent first: date, result (coloured badge), duration and size when the file gives them
   (columns such as `start time`, `end time`, `duration`, `size` or `transferred`), tool and job.
   Each import (file, watched folder or reading of Veeam) adds its runs and keeps the previous ones;
   importing the same file again adds nothing. The state of the asset and the risk indicator still
   come from the last known backup. The history is kept 365 days by default: change **Keep the run
   history (days)** in the same settings frame as in step 2; older runs are deleted after each import
   and by the automatic action `backupcoverageimport`. **Delete the import** removes the latest
   results of a tool, not the history. The history follows the same rights as the page.
7. On controls A.8.13 and A.5.30, the "Backup coverage" box shows the rate of recent backups, the
   critical assets without a recent backup, the failures and the critical assets without a recent
   restore test, and, as soon as an offline copy has been imported, the critical assets with a recent
   offline copy (for example "3 / 4"); the Security 360° view of an asset gives the date of its last
   offline copy. Risk indicators offer the source "Critical assets without a recent backup (%)".

### Step 54: Rate the maturity of each control and set the targets (clauses 6.2, 9.3 and 10.1)

The overall maturity score sums up the ISMS in one figure. To build and justify the roadmap, each
control is also rated: "we are at level 2 and aim for level 4 next year". These levels are
optional: they change neither the implementation status of the controls nor the maturity score.

1. Open Dashboard > **Maturity by control**, then **Add**. Give a name (for example "2026
   assessment"), the assessment date and the campaign lead. The campaign lists the applicable
   controls of the SoA of the entity; the targets, target dates, owners and justifications of the
   previous campaign are taken over.
2. In the **Levels by control** tab, choose for each control the current level and the target
   level, from 0 (non-existent) to 5 (optimised), the target date, the owner and the justification,
   then click **Save the levels**. The level of the previous campaign is shown under the current
   level.
3. The **Gaps** tab ranks the controls whose target is not reached, from the largest gap to the
   smallest, then by target date (a passed date in red). Filter by enabled framework, theme or
   owner; the radar compares the average current and target levels of each theme. **Create the
   action** opens a pre-filled opportunity for improvement (control, levels, target date, owner)
   that you review and save yourself; it then follows the CAPA workflow.
4. The **Comparison** tab puts side by side the current levels of two campaigns of the same entity:
   controls improved, declined and unchanged.
5. **Report (PDF)** produces the summary for the management review: average levels by theme, sorted
   gaps and comparison with the previous campaign.
6. The labels of the scale are renamed in the plugin configuration, box **Maturity scale by
   control** (an empty field keeps the default label, translated).

### Step 55: Read the NMS monitoring (controls A.8.16, A.8.6 and A.5.30)

The auditor asks how servers and services are monitored, whether they are as available as planned
and whether their capacity is followed up. The **Monitoring (NMS)** module reads your network
monitoring system **in read only** (Zabbix, ManageEngine OpManager, LibreNMS or Paessler PRTG) and
matches its hosts with the computers and network devices of GLPI; it never changes anything in the
tool. It needs the plugin right and the native read right on computers.

1. Prepare a read account in your tool:
   - **Zabbix**: Users > User roles, a role of type User whose API is limited to host.get,
     problem.get, event.get, service.get, sla.get, sla.getsli, item.get, trend.get and history.get
     (the last three for the measured availability of the hosts); Users > Users, a user with this
     role in a group that can read the host groups to monitor; Users > API tokens, a token for it.
   - **OpManager**: Settings > User Management, a read-only user on the devices to monitor, with
     REST API access enabled (disabled by default); logged in as this user, gear icon > Quick
     Links > REST API Key to copy its key.
   - **LibreNMS**: gear menu > Manage Users, a user with the **Global Read** level, which can read
     everything and change nothing; gear menu > API > API Tokens, a token for it.
   - **PRTG**: Setup > System Administration > User Accounts, a read-only user, in a user group
     with read access to the groups to monitor; logged in as this user, Setup > Account Settings >
     API Keys, a key with read access.
2. Open Setup > Plugins > GRC Manager, **Connectors** tab (or the **Set up the connection** button
   of Technical security > **Monitoring (NMS)**). Choose the **NMS type** (Zabbix by default): only
   the fields of this type are shown, those of the other types are kept. Enter the name or IP
   address of the server, with a path if needed (for example `zabbix.example.test/zabbix`), and its
   port in the next field: the plugin adds the protocol itself. The **Use HTTP (not encrypted)** box
   only appears when internal addresses are allowed (plugin configuration > Outgoing connections).
   Enter the token or key, choose the entity of the readings, then save; **Test the connection**
   checks the address and the secret without saving anything. The token or key is encrypted by
   GLPI and never displayed again.
3. On the **Monitoring (NMS)** page, click **Read now**. A failed reading does not replace the
   previous one; the "Read automatically every day" box enables the "zabbix" automatic action (name
   kept for all tools), disabled by default.
4. In **Which assets must be monitored?**, choose the assets concerned (critical assets, servers and
   network devices, by default) and the period of the problems.
5. The counters give the rate of monitored assets, the **critical assets not monitored**, the open
   high-severity problems and the saturated assets (disk, memory, processor); with Zabbix, also the
   lowest service availability. The list of assets shows for each its monitoring, its measured
   availability, its open problems and its longest outage compared with the RTO of the business
   processes that depend on it.
6. In **Problems of the last N days**, a high-severity problem can be **proposed as a security
   incident** or turned into a **ticket**: it is only created on your click. A problem acknowledged
   in the tool has the badge "Acknowledged in" followed by the name of the tool.
7. With Zabbix, in **Availability of the services (Zabbix SLA)**, link each service to the business
   process it supports. OpManager, LibreNMS and PRTG provide no SLA through the calls read: this
   frame is then hidden. Hosts not matched with an asset are listed apart.
8. What each other tool provides:
   - **OpManager**: a device is matched by its name or its IP address (no serial number in the
     device list); an alarm back to "Clear" shows as resolved, with no known duration, because
     OpManager only gives the time of its last change.
   - **LibreNMS**: a device is matched by its name, its IP address or its **serial number**; a
     disabled or ignored device is not monitored, an unreachable device is unavailable. The
     severity comes from the alert rule (critical or warning). Only open alerts are read: an alert
     back to normal disappears at the next reading.
   - **PRTG**: only the devices and the sensors in an alarm state are read. A device is matched by
     its name or its IP address; when paused, it is not monitored. A Down sensor gives a
     high-severity problem, a Warning or Unusual sensor an average one; "Down (acknowledged)" shows
     as acknowledged. A device's status sums up its sensors: a disk sensor in alarm does not make
     the device unavailable. The time shown is the sensor's last check, not necessarily the start
     of the problem.
9. On the record of controls A.8.16, A.8.6 and A.5.30, the "Monitoring (NMS)" frame shows the
   coverage, the saturations or the availability, with the date of the reading and the tool read.
   Computers, network devices and business processes have a "Monitoring (NMS)" tab, and risk
   indicators offer three sources: service availability of the month, open high-severity problems,
   critical assets not monitored.

### Step 56: Inventory and check the server management controllers (controls A.8.2, A.8.9 and A.8.22)

Remote management controllers (HPE iLO, Dell iDRAC, Lenovo XClarity Controller, Supermicro IPMI)
give full control of a server, even switched off. The plugin reads them **in read only** through
Redfish: it only sends read requests (GET), restarts nothing, updates no firmware and changes no
setting. You need the plugin right and the native read right on computers; the right to update the
plugin to declare, read and import.

1. On each controller, create a local account with the **read-only** role (ReadOnly), dedicated to
   the plugin.
2. Controllers nearly always have an internal address: in the plugin configuration, section
   **Outgoing connections**, allow internal addresses (the page reminds you until it is done).
3. Open Technical security > **Server management controllers**. In **Declare a controller read by
   Redfish**, enter its name, its `https://` address, the account and its password. The password is
   encrypted by GLPI and never shown again; it must be entered again if the address or the account
   changes. Leave **Server in GLPI** empty to match the server by its serial number.
4. A controller with a self-signed certificate is refused until you tick **Accept a self-signed
   certificate for this controller**: the option is off by default, applies to this controller only,
   and the "Certificate not verified" gap stays reported.
5. Click **Read now**. The plugin reads the model, the firmware of the controller, the BIOS, the
   serial number and the health of the server, the open protocols, the HTTPS certificate, Secure
   Boot and the local accounts. A failed reading does not replace the previous one: the cause is
   shown next to the last successful reading.
6. For a controller without Redfish (IPMI only), import a CSV file in **Import controllers without
   Redfish**, one line per controller, for example:
   `name;address;model;firmware;serial;ipmi_lan;weak_tls;accounts` then
   `bmc-srv03;192.0.2.30;X11;3.10;SM123456;yes;no;ADMIN:Administrator`.
7. The list **Controllers and their gaps** starts with the serious gaps: IPMI over the network,
   default account enabled, address outside the administration networks, Telnet, old protocols,
   expired certificate. Hover a gap to see what to do, then fix it on the controller: the plugin only
   reports it.
8. The exposure is checked against the network flow matrix: write the range of the administration
   network in the source or the destination of a flow whose name says it is an administration zone,
   for example `MGMT 10.0.99.0/24`.
9. **Local accounts of the controllers** lists the accounts and their role, to take into the
   privileged access review. **Physical servers without a known controller** lists the servers of
   GLPI (by their type or operating system, virtual machines excluded) whose management controller
   nobody follows.
10. On a computer, the **Management controller** tab sums up its controller. On controls A.8.2,
    A.8.9 and A.8.22, the "Server management controllers" frame gives the figures of the evidence,
    and the key risk indicators offer the source "Server management controllers with a serious gap".

### Step 57: Check the access rights of SharePoint, OneDrive and Teams (controls A.5.15, A.5.18 and A.8.3)

Documents are no longer only on file servers: the auditor also looks at the sharing links and the
guests of Microsoft 365. The plugin reads the rights through Microsoft Graph, read only, and never
changes anything in Microsoft 365. You need the plugin right and the right on the sensitive
registers (with modification to read or import).

1. Set up the Microsoft Graph application once in Setup > Plugins > GRC Manager, tab
   **Connectors**, box **Microsoft Entra ID and Microsoft Graph** (tenant, application ID, secret)
   (see step 47). Also grant it, with
   admin consent, the `Sites.Read.All`, `Files.Read.All`, `User.Read.All` and `GroupMember.Read.All`
   application permissions.
2. Open Access review > **File share access rights**, box **Read SharePoint, OneDrive and Teams
   rights**. Click **Read SharePoint now**, **Read OneDrive now** or **Read Teams now**.
   - SharePoint: the rights of each site document library and of its top-level items shared
     separately;
   - OneDrive: the top-level items each person has shared (the owner's own rights are ignored);
   - Teams: owners, members, guests and visibility of each team.
   If Microsoft Graph refuses access or the tenant is too large for one read, nothing is replaced
   and a message says what to do.
3. Without access to Microsoft Graph, import a CSV file (one line per right, columns such as
   `Source`, `Site`, `SiteUrl`, `Item`, `Identity`, `Type`, `Roles` and `LinkScope`); **Download an
   example file** shows one.
4. Sites, OneDrives and teams join the list of shares, with the same gaps and the same score, plus
   two gaps: **public link** (anyone who has the link, without signing in) and **external guest**. A
   "people in the organization" link and a public team count as "everyone"; a named member of a team
   is not a gap.
5. Classify each site, designate its owner and start the review as for a Windows share. The
   decisions are then applied in Microsoft 365; the next read shows the removed rights.

### Step 58: Follow the attack paths to Domain Admins (controls A.5.15, A.5.18 and A.8.2)

An attack path is a chain of rights, group memberships or open sessions that lets an ordinary
account take control of the **Domain Admins** group. BloodHound CE and Adalanche draw these paths;
the **Active Directory security audit** page reads their export, without running the tool or
querying the directory.

1. **BloodHound CE**: in the **Explore** page, run the query of the shortest paths to Domain Admins,
   then export the graph as JSON. **Adalanche**: run the analysis with Domain Admins as target, then
   export the graph as JSON (Cytoscape format). A fictitious example of each tool can be downloaded
   from the **Attack paths to Domain Admins** part.
2. Import the file in that part (not in the report form, which sends you there). If the export does
   not give the domain, fill in the **Domain** field.
3. The domain card gives the **number of accounts with a path** to Domain Admins and the change
   since the previous export. The details split users and computers, give the shortest path, then
   the list of the **most exposed accounts** (number of steps, number of routes); a **New** badge
   marks an account missing from the previous export. Accounts already tier zero in BloodHound CE
   are not counted.
4. The **Create the risk in the register** button creates, on click only, a pre-filled risk
   (maximum impact) in the entity of the import; the next exports of the domain stay linked to it.
   Then adjust the rating and the treatment in the register.
5. The forms of controls A.5.15, A.5.18 and A.8.2 show the evidence (latest export of each domain),
   and the **Accounts with an attack path to Domain Admins** risk indicator follows the figure over
   time.
6. Only the number of accounts and the most exposed accounts (name, type, steps) are kept. Files
   that are too large, too deep or malformed are refused.

### Step 59: Follow the firmware of the management controllers and review their accounts (controls A.8.8 and A.8.2)

Once the controllers are read (56), their
firmware and the BIOS of the server are followed like the other firmwares of the fleet, and their
local accounts enter the access review.

1. On the page **Server management controllers**, the column **Firmware and BIOS** shows a badge for
   each one: **Not watched** while its name is linked to no product, otherwise the number of known
   vulnerabilities (red if one is a priority) and, if the end of support check is enabled, its state
   (supported, end of support soon, no longer supported).
2. To watch a firmware, open **Fleet vulnerabilities**: its name (for example `HPE iLO 5` or
   `HPE ProLiant DL380 Gen10 BIOS`) appears among the software to link, like a firmware of GLPI.
   Link it once to its product; the scheduled watch then looks for the vulnerabilities of each
   version read.
3. For the end of support, link the same name to an endoflife.date product in the configuration of
   the end of support check, if a product exists for this hardware.
4. The gaps **Firmware with a priority vulnerability**, **Firmware with known vulnerabilities**,
   **Firmware no longer supported** and **Firmware support ending soon** join the other gaps of the
   controller and count in the indicator of serious gaps.
5. Launch an access review campaign: the accounts read on the controllers of the same entities are
   copied into the tab **Server controller accounts** of the campaign, with a suggestion. A factory
   account still enabled or a disabled account is proposed for removal, an administrator or locked
   account is to examine.
6. For each account, click **Access approved** or **To remove**, with a comment; keeping an account
   proposed for removal needs a justification. Then delete the account on the controller itself: the
   plugin changes nothing on the servers, the campaign keeps the decision. For a campaign launched
   before the controllers were read, the button **Add the accounts of the controllers** of the tab
   copies them once.

### Step 60: See the security of an asset at a glance (Security 360° view)

When an auditor picks a server at random, the **Security 360°** tab of the computer (or network
device) brings together what the plugin knows about this asset.

1. Open a computer, for example `SRV-DEMO-01`, then the **Security 360°** tab.
2. The banner gives the overall level (good, to improve, weak) and a score out of 100: weighted
   average of the assessed sources (compliant 100, to watch 50, critical 0). A single critical
   source prevents the good level.
3. Each line summarises one source with its badge: known vulnerabilities, disk encryption,
   configuration compliance (OpenSCAP), management controller, security incidents, linked risks.
   The **View the details** link opens the tab or page of the module to fix the gap.
4. A source without data for this asset (module not used, nothing imported, no right) is not
   shown: first import or read the data of the relevant modules.

Nothing is changed from this tab: it is an entry point, fixes are made in the modules.

### Step 61: Have a supplier answer by file

When the supplier has no access to GLPI, send the questionnaire of an evaluation as a file (see
8).

1. In the **Supplier file** tab of the evaluation, click **Download the questionnaire to fill
   in**. The CSV file has one line per question; its first line identifies the evaluation and its
   questions and must not be changed.
2. Send it by the means of your choice. The supplier fills in the columns **Supplier answer** (Yes,
   Partial, No, Not applicable), **Comment** and, for each document provided, **Evidence file
   name** in a spreadsheet, then saves it as CSV.
3. When it comes back, choose the file in the same tab and click **Review the answers**. The
   preview shows, question by question, the current answer and the one in the file, with the
   points to check (unknown or missing question, answer outside the list).
4. Add the documents sent by the supplier: each one is attached to the questions that give its
   name. Click **Save these answers**; nothing is recorded before.
5. Review the **Questionnaire** tab, then mark the evaluation as completed. The **Historical** tab
   keeps a record of each export and import.

### Step 62: Showing the gap backlog to the auditor (clause 10)

To show that non-conformities are handled on time, the **Gap backlog** tab of the **Audits**
section gathers non-conformities, other findings and the actions decided in management reviews.

1. Open **Audits > Gap backlog**. By default, the period covers the last twelve months.
2. The four cards give the open gaps, the overdue ones, the mean time to close over the period and
   the share of closures whose effectiveness was verified.
3. The tables split the open backlog by severity, origin (internal audit, certification audit,
   incident, management review), entity and owner, with overdue items in red.
4. The monthly trend shows the gaps opened, closed and the backlog at month end: a decreasing
   backlog is a good sign of continual improvement.
5. The list at the bottom shows the open gaps, most overdue first; click a title to open the record
   and follow up with its owner.
6. Filter if needed (period, type, severity, origin, entity, owner), then click **Export PDF** or
   **Export CSV** for the auditor's file.
7. **Archive as evidence (10.1, 10.2)** attaches the PDF to requirements 10.1 and 10.2: it
   appears on their record and in the auditor's evidence pack.

Nothing is changed from this page: statuses and due dates are changed on each record.

### Step 63: Link the policies to the controls of the SoA

The auditor checks that each applicable control of the Statement of Applicability is dealt with by
at least one approved text (clause 5.2 and control A.5.1). Link the texts of the policy library to
the controls they deal with:

1. Open a policy, then its **Covered controls** tab.
2. In **Section**, give the part of the text concerned (for example "4.2 Access control"), or leave
   it empty when the whole text covers the controls.
3. Choose several controls in the list, or type their codes in **Or type control codes**: a control
   (`A.5.1`), a range (`A.5.15-A.5.18`) or a whole theme (`A.8`). Click **Link**. A link that already
   exists is not duplicated; an unknown code is reported.
4. On a control, the **Reference texts** tab shows the texts that cover it and their status; it also
   links several policies at once.
5. In **Compliance > Control coverage by policies**, the list of applicable controls not covered,
   covered only by a text not approved, or by a text whose review date has passed. Export it in
   **CSV** or **PDF** for the auditor.

The consistency checks also count these controls (rule of control A.5.1), as soon as at least one
text is linked. Nothing is changed automatically: write, approve or review the missing text.

### Step 64: Keep the software bill of materials (SBOM) and the VEX statements of your products (controls A.5.21, A.8.8 and A.8.28)

If you build or develop software (an application, a product with digital elements in the sense of
the Cyber Resilience Act), your customers and the CRA expect its software bill of materials and your
statements about its vulnerabilities. The product is a GLPI application, as in the register of secure
development (37).

1. Have your build produce the bill of materials in CycloneDX or SPDX 2 format, as JSON (for example
   with Syft, Trivy, cdxgen or the CycloneDX plugin for Maven or npm).
2. Open the application in **Assets > Appliances**, tab **SBOM and VEX**. In **Import an SBOM**,
   enter the released version (for example `2.4.0`), choose the file and click **Import**. The file is
   refused if it exceeds 10 MB, is nested too deeply or lists more than 10,000 components: split it by
   product in that case.
3. The card of the version lists the **known vulnerabilities of the components**: those cited by the
   file (CycloneDX, often added by the scanner) and those the vulnerability watch of the fleet already
   knows for the same product and version (name linked to a watched product, or CPE of the
   component). No request is sent outside GLPI. Unfold **Components** for the details: name,
   version, supplier, licenses, purl or CPE.
4. For each vulnerability, choose a VEX status: **Affected**, **Under investigation**, **Fixed** or
   **Not affected**. "Not affected" needs a justification (component not present, vulnerable code
   not present or never executed, out of reach of an attacker, protections already in place) or an
   explanation. You can also import the VEX document of your tool (CycloneDX VEX or OpenVEX) in
   **Import a VEX document**, or add a statement for the whole product in **VEX statements**.
5. A new statement replaces the previous one for the same vulnerability, component and version; the
   most precise one applies (a named component rather than the whole product).
6. On the sheet of controls A.5.21, A.8.8 and A.8.28, the box **Software bills of materials and VEX**
   gives the number of products with an SBOM, the applications of the register without an SBOM and,
   for the latest bill of materials of each product, the vulnerabilities without a statement and
   those that still affect the product.

### Step 65: Have a supplier answer by secure link

If your suppliers can reach your GLPI, they can answer the questionnaire online, without a GLPI
account (otherwise, see 61).

1. An administrator of the plugin enables **Supplier answer by secure link** in the plugin
   settings. The feature is disabled by default.
2. In the **Secure link** tab of the evaluation, choose how long the link is valid and how many
   sendings it allows, then click **Create a link**. Copy the link shown: it is displayed only once,
   GLPI keeps only a fingerprint of it.
3. Send it to the supplier. Its page shows only the questions of this evaluation; it chooses its
   answers, adds comments and its documents, then clicks **Send my answers**.
4. The answers received appear under **Answers to review**. Click **Review the answers**: the
   preview compares each answer with the current one. Save them, or discard them; nothing counts in
   the evaluation before.
5. A link can be revoked at any time (**Revoke** button). The security audit log keeps the
   creation, each opening, each sending and each revocation.

### Step 66: Receive risk and incident reports from suppliers

A supplier or a partner often sees before you a risk that affects you: a vulnerability in its
product, an outage, a data leak on its side. It can report it to you through a personal link,
without a GLPI account, if your suppliers can reach your GLPI.

1. An administrator of the plugin enables **Risk and incident reports from suppliers** in the
   **General** tab of the plugin settings, just after the questionnaire link. The feature is
   disabled by default: the public page then answers "page not found".
2. Open the supplier in **Management > Suppliers**, tab **Supplier reports**. Choose how long the
   link is valid (90 days by default, 365 at most) and how many sendings are allowed, then click
   **Create a link**. Copy the link shown: it is shown only once, GLPI keeps only a fingerprint of
   it.
3. Send it to the supplier. Its page asks whether it reports a risk or an incident, a title, a
   description, how serious it thinks it is and, if it wishes, a person to contact. It accepts no
   attachment and shows nothing about you, not even the name of the supplier.
4. The reports received wait in **Management > Supplier security > Supplier reports** (button
   **Triage the reports** of the tab). Each one has a **Risk** or **Incident** badge, the
   seriousness as felt by the supplier and the warning: it is a statement to check, never evidence.
5. For each report, click **Create the risk** (a supplier risk tied to this supplier, to be
   completed), **Create the incident** (a security incident from the source "Supplier or partner",
   linked to the supplier, to be qualified), **Link** to an existing risk of the same supplier (the
   risk is not changed) or **Reject** with a reason. Nothing is created or changed before this
   click.
6. A link can be revoked at any time (button **Revoke** of the tab). The security audit log keeps
   the creation, each opening, each report received, each revocation and each decision.

### Step 67: Renew evidence on a recurring rhythm

Some evidence is not valid until a fixed date but must be produced again and again: a weekly log
review, a monthly backup report, a quarterly access review (clause 7.5, control A.5.36). The auditor
checks that the latest one is not older than the expected rhythm.

1. Open the control (or the policy, the supplier risk, the audit), **Evidence validities** tab.
2. On the line of the document, in **Recurring renewal**, set **Interval** to N **days**, **weeks**,
   **months**, **years**, **months, last business day** or **quarters, last business day**.
3. Enter **Last collected on**, or leave it empty: the last change of the document is used (adding a
   new file to the document counts as a collection). Save.
4. The **next due date** is computed and shown with a badge: **Up to date**, **Renewal due soon** (up
   to a week before) or **Not renewed in time**. Business days exclude weekends and the close times
   declared in GLPI (dropdowns of the calendars).
5. The renewal owner is notified once per due date by the **Evidence to renew** notification. The
   dashboard card **Recurring evidence not renewed in time**, the consistency checks and the
   evidence pack for the auditor flag the late ones.

Nothing is changed automatically: add the latest evidence, then update its collection date.

### Step 68: Scope the Statement of Applicability with a few questions (6.1.3 c and d)

The auditor asks why each Annex A control is included or excluded. The **SoA scoping** tab of the
**Compliance** section helps you answer without starting from a blank page.

1. Open **Compliance > SoA scoping**. The page covers the Statement of Applicability of the active
   entity.
2. Answer the eight questions (remote work, software development, outsourced development,
   suppliers, cloud, premises, on-site servers, personal data), then click **Save the answers**. A
   question left "Not answered" puts the controls it concerns on hold.
3. For each control, the table compares what the SoA says today with the proposal and the question
   it relies on. **To review** flags a difference, **Matches the SoA** a proposal that changes
   nothing.
4. Accept or reject a proposal with the buttons of its row. For a batch, tick the controls then
   **Preview the selected proposals**, or click **Preview all proposals to review**: the preview
   shows what will change before you confirm.
5. A justification already written is never replaced; complete it if needed from the control form
   (link on the code).
6. The **decision log** keeps who validated what and when. **Export CSV for the auditor** gathers
   the answers, the comparison and the log.

Nothing changes in the SoA without your explicit decision.

### Step 69: Start from a policy template

An organisation that starts its ISMS often has no written policy. The plugin offers twelve
templates written by the project (information security policy, access control, backup, incidents,
suppliers, teleworking, cryptography...), under the CC0 1.0 licence:

1. Open **Compliance > Policy templates**. Choose the language of the texts (French or English).
   Each card shows the summary of the template, the Annex A controls it covers and, when you
   expand **Sections**, the outline of the text.
2. In **Values inserted into the text**, enter the name of the organisation, the information
   security manager (who becomes the owner of the policies created) and the review period in
   months. A value left empty becomes a reminder in square brackets, to be completed.
3. Tick the templates you need, then click **Create the ticked policies as drafts**. Each template
   becomes a new draft policy, linked section by section to the controls of the Statement of
   Applicability ("Covered controls" tab, see 63).
4. Adapt the text to your actual practice, then have the policy approved like the others.

Nothing is approved automatically and no existing policy is replaced: importing the same template
twice creates two separate drafts. The card of a template already imported lists the policies
created.

### Step 70: Complete the Security 360° view with the other modules

The Security 360° view (see step 60) grows as the plugin modules are used: each
source only appears once its data has been imported.

1. **Classification**: classify the asset (**C/I/A classification** tab). An unclassified asset is shown
   "to watch", as its criticality sets the backup, log and patch delays.
2. **Patches**, **end of support** and **warranty**: read from the GLPI inventory and the end of
   support cache already filled; a manufacturer end of life reached is critical.
3. **EDR**: with the SentinelOne connector, the tab shows whether an active agent protects the
   computer and whether alerts are waiting to be reviewed.
4. **Monitoring**, **backups** and **logs**: after an NMS reading (Zabbix, OpManager, LibreNMS or PRTG) or an import from the backup and
   log collection tools, the asset shows its status and the link to the module page.

The overall score takes every evaluated source into account; nothing is changed from the tab.

### Step 71: Follow the health of the servers and the log of their controller (controls A.7.13 and A.8.16)

Once the controllers are read (56), each Redfish
reading also takes the detailed health of the server and the latest events of the controller log.
Nothing is sent to the server: only read requests (GET) to the configured address.

1. Click **Read now** on the **Server management controllers** page.
2. Open the computer, **Management controller** tab, **Server health** box: power supplies, disks (a
   predicted failure counts as a warning), fans and temperatures, degraded components first, then the
   recent events of the log (IML, SEL or Lifecycle depending on the vendor). Empty slots are not
   listed.
3. The **Security 360°** view of the computer adds the **Server health** source: critical if a
   component or an event of the last seven days is, to watch for a warning.
4. For a daily reading, enable the automatic action `bmcread` (link **Set the automatic action** on
   the controllers page). It is disabled after installation; a failed reading keeps the previous one.

### Step 72: Spot old TLS protocols on the server controllers (controls A.8.9 and A.8.24)

Each Redfish reading of a controller (56) also looks
for the TLS versions accepted by its HTTPS interface. Nothing is changed: only read requests (GET) to
the configured address.

1. Click **Read now** on the **Server management controllers** page.
2. The **Old protocols (SSLv3, TLS 1.0 or 1.1)** gap shows when the controller still accepts one.
   Depending on the vendor, the setting comes from the iLO security service (HPE), the
   `WebServer.1.TLSProtocol` attribute of the iDRAC (Dell), the Oem section of the XClarity
   Controller (Lenovo) or of another controller, or the standard Redfish security policy.
3. The reading account must be allowed to read these settings. If it is not, or if the firmware does
   not publish them, the value stays **unknown**: then fill in the `weak_tls` column of the CSV
   import.
4. Fix it on the controller itself (TLS 1.2 and later only), then read it again: the gap goes away.

### Step 73: Carry the access review suggestions over to the decisions

The access review suggestions (see step 13) can be carried
over to the decisions in one click, then checked one by one before being saved.

1. Open the campaign's **Accounts to review** tab, or **My access reviews** if you are a reviewer.
   Above the table, the **Pre-fill with the suggestions** button shows how many accounts still to
   review have a "keep" or "remove" suggestion.
2. Click the button: "Access approved" or "To remove" is ticked on these accounts, and each one
   carries the orange badge **Pre-filled from the suggestion, not saved yet**. For a removal, the
   comment takes the reasons given by the rules; adapt it, it becomes the ticket content. Accounts
   "to examine" and decisions already taken do not change.
3. Read each line again, change what needs changing, then click **Save decisions**. Nothing is
   saved before: leaving the page drops the pre-filling.

**Staff compliance signals.** The **Examine staff compliance gaps** box of the suggestion rules
(ticked by default) makes an account "to examine" when its staff compliance record shows, once the
deadline has passed, a mandatory training not completed or expired, an IT charter sent but not
signed, or a security policy not acknowledged. Deadlines and weights are those of the **Staff
compliance** page; a component with a zero weight does not count. Such a gap never suggests removing
the account: the reviewer judges.

### Step 74: Check the security of e-mail and domains (controls A.5.14 and A.8.21)

A poorly protected domain lets anyone send e-mails that seem to come from the organisation
(spoofing, phishing). The **Mail and domain security** tab of the **Technical security** section
shows, domain by domain, the protections published in the DNS. The plugin only reads public DNS
records: it sends no e-mail and connects to no mail server. As long as no domain is entered, it makes
no query.

1. In **Add a domain**, enter the name (the part after the @ of the addresses, for example
   `example.org`), the **DKIM selectors** given by your e-mail service (`selector1`, `selector2` for
   Microsoft 365, `google` for Google Workspace) and the **expiry dates** of the domain (customer area
   of the registrar) and, if your mail servers are on your premises, of their certificate. Also add
   the domains the organisation owns without using them: they must announce that they send nothing.
2. Click **Check now** (or **Check all domains**). Each column takes a colour: green for a protection
   in place, orange for a protection to improve, red for a gap to fix, grey for what is not read or
   not entered yet.
3. The **What to do** frame lists the gaps, the most serious first, with plain advice: DMARC missing
   or set to "none" (fake e-mails are still delivered), SPF that allows everyone (`+all`), domain not
   signed with DNSSEC, DKIM key not found, domain or certificate expiring within 30 days. The fixes
   are made with your DNS host: the plugin changes nothing.
4. The forms of controls **A.5.14** and **A.8.21** show the summary as evidence; the KRI source
   **Mail domains without an enforced DMARC policy (%)** lets you follow the progress.

If the DNSSEC column stays "Unknown", the DNS server of the GLPI server does not relay the DNSSEC
records (this is the case inside Docker): enter the IP address of another DNS server of the
organisation or of the provider in the **DNS server used for DNSSEC** frame (**Set up the connection** button: **Connectors** tab of
the configuration), **Test the connection**, then check again.

### Step 75: Follow the availability of the exposed services and their certificates with Uptime Kuma (controls A.8.16, A.5.30 and A.8.24)

Uptime Kuma regularly checks that your websites and services answer, and reads the expiry date of their
TLS certificates. The plugin reads it **in read only**: nothing is changed in Uptime Kuma and no
certificate is renewed.

1. In Uptime Kuma, menu **Settings > API Keys**, create a key (it only gives access to the `/metrics`
   page, to read). You can also, or instead, list public status pages.
2. In GLPI, open Setup > Plugins > GRC Manager, **Connectors** tab (or the **Set up the connection**
   button of **Technical security > Exposed services (Uptime Kuma)**), frame **Connection to Uptime
   Kuma (read only)**: enter the address (for example `https://status.example.test`), the API key and,
   if needed, the status pages (end of their address, for example `customers`), then **Save** and
   **Test the connection**; back on the Exposed services page, click **Read now**. A server on an internal address must be allowed in the plugin configuration
   (**Outgoing connections**).
3. The **Monitored services** table shows each monitor: its status, its availability over the period,
   the GLPI asset recognised (computer, network device or appliance, by the monitored host name) and the
   longest outage, compared with the RTO of the business processes that depend on the asset. Choose a
   business process in the list of the row for a monitor without an asset.
4. For a long outage, click **Propose as security incident**: the incident is created and linked to the
   asset; the **Announce to the users** badge then opens its crisis communication. Nothing is created
   without your click.
5. The **TLS certificates** frame ranks the certificates expired, not valid or expiring soon (threshold
   set in **Thresholds**). To be warned, create a risk indicator "TLS certificates to renew (Uptime
   Kuma)" with an alert threshold.
6. The **Assets published on the Internet without a monitor** frame lists the assets of the network flow
   matrix that nobody watches.
7. For regular readings (the availability is then more precise), tick **Read automatically every
   hour**: the automatic action `uptimekuma` is disabled after the installation.

### Step 76: Read the virtualization in Proxmox VE and vCenter (controls A.5.9 and A.8.14)

The plugin reads **in read only** the hosts, clusters and virtual machines (VMs) of Proxmox VE and
vCenter, to compare them with the GLPI inventory, report the old snapshots and check the high
availability of the critical VMs. Nothing is ever started or changed in the hypervisors. The native ESX
inventory of the GLPI agent is not replaced.

1. In Proxmox VE, menu **Datacenter > Permissions > API Tokens**, add a token to a user (**Privilege
   Separation** checked), then in **Datacenter > Permissions** give this token the **PVEAuditor** role
   on the path `/`. In vCenter (vSphere 7.0 Update 2 or later), create a user with the **Read-only**
   role on the inventory.
2. In GLPI, open Setup > Plugins > GRC Manager, **Connectors** tab, frame **Virtualization: Proxmox VE
   and vCenter (read only)**, and click **Add a Proxmox VE server** or **Add a vCenter server**. Name
   the connection (for example "Proxmox site A"), enter the address (for example
   `https://pve.example.test:8006`), the token ID (`user@realm!name`) and its secret, or the vCenter user
   and its password, then **Add the connection** and **Test the connection**. The secret and the
   password are encrypted and never displayed again. A hypervisor on an internal address must be
   allowed in **Outgoing connections**. Add one connection per standalone Proxmox VE server or per
   unlinked vCenter: each one has its test button, the summary of its last reading and, if needed, its
   own entity. **Delete the connection** also deletes the hosts and VMs read from it.
3. Open **Assets > Asset security**, **Monitoring** group, **Virtualization** tab, and click **Read
   now**. The module only appears once a hypervisor is configured.
4. The **Missing from GLPI** frame lists the VMs that no computer represents (matched by the SMBIOS
   identifier, then by the name, the host name or the IP address): install the GLPI agent in them or
   declare them.
5. The **Old snapshots** frame lists the Proxmox VE VMs whose oldest snapshot is older than the maximum
   age, set in the **Assets** tab of the configuration (7 days by default). The REST API of vCenter does
   not give the snapshots: they are shown as "Not available".
6. A VM is critical when its computer has a high classification or is published on the Internet. The
   **Critical VMs without high availability** and **Groups of VMs on a single host** (same business
   process, or critical VMs of a cluster) frames show the gaps of control A.8.14.
7. On a computer form, the **Virtualization** tab shows the matching VM or, for a host, the VMs it runs.
8. For regular readings, tick **Read automatically every day**: the automatic action `virtualization`
   is disabled after the installation. Three risk indicators are offered: VMs missing from GLPI, VMs
   with an old snapshot, critical VMs without high availability.

### Step 77: Follow MonServiceSécurisé, ETSI EN 319 401 or the Secure Controls Framework

Three additional frameworks are offered, disabled by default, and linked to Annex A:

- **MonServiceSécurisé (ANSSI)**, for a public body or a provider that accredits a digital service
  with the French cybersecurity agency's service: its 135 measures, in 29 themes;
- **ETSI EN 319 401**, for a trust service provider (signature, seal, time-stamping, certificates)
  audited under eIDAS: clauses 5 to 7 of the standard;
- **Secure Controls Framework (SCF)**, for an organisation that uses the SCF as its common
  framework: its 34 domains.

1. In the plugin configuration, **Compliance frameworks** box, tick the framework you need, then
   click **Save**.
2. Open the **Reference frameworks** page: a new card lists the themes, clauses or domains, with the linked
   Annex A controls (clickable) and the plugin modules that already produce evidence. The **Filter**
   field quickly finds an identifier (`AUTH`, `7.14.3`, `VPM`...).
3. On an Annex A control, a badge ("MSS AUTH", "EN 319 401 7.4.5", "SCF IAC") shows what it covers;
   the framework rate appears in the dashboard and in the per-framework assessment.

The mapping to Annex A is indicative and made by the project: review it with your auditor. The
footer of each card gives the source and the licence (Apache 2.0 for MonServiceSécurisé, a protected
standard of which only the numbers are used for ETSI, CC BY-ND 4.0 for the SCF, whose domain names
stay in English).

### Step 78: Follow the code security of the applications with GitHub and GitLab (controls A.8.28 and A.8.29)

GitHub and GitLab analyse the code of your applications: vulnerable third-party libraries, passwords
or keys written in the code, weaknesses of the code itself. The plugin reads these alerts **in read
only**: nothing is changed in GitHub or GitLab, no alert is closed, and the value of an exposed
secret is never requested.

1. For each application developed in-house, open its **Secure development** tab and fill in the
   **code repository** (for example `https://github.com/example/portal` or
   `git@gitlab.example.test:team/portal.git`).
2. Prepare a read-only token:
   - GitHub: a fine-grained personal access token, limited to the repositories concerned, with the
     read permissions "Dependabot alerts", "Secret scanning alerts" and "Code scanning alerts";
   - GitLab: a project or group access token with the `read_api` scope (the vulnerability report
     requires GitLab Ultimate).
3. Open Setup > Plugins > GRC Manager, tab **Connectors** (or the **Set up the connection** button
   of **Code security**), box **Connection to GitHub, GitLab and Forgejo / Gitea**: paste the token (and, if
   needed, the address of your GitHub Enterprise or GitLab server), then **Save**; **Test the
   connection** checks the token without reading any alert. Then click **Read now** on the
   **Code security** page.
4. The **Applications and their repositories** frame shows, for each application, the number of
   alerts per family (exposed secrets, vulnerable dependencies, code analysis) and the **Not
   enabled** badge when an analysis does not run on the repository: this is already a gap for
   control A.8.29.
5. The **Open alerts** frame ranks the alerts: first the exposed secrets **not revoked** (to revoke
   at the provider, then to remove from the code and its history), then the alerts **past their
   deadline**, by severity and age. The deadlines are those of the vulnerability remediation policy
   (plugin configuration); an exposed secret takes the shortest deadline.
6. The **Code security** tab of each application sums up its alerts; the sheet of controls A.8.28
   and A.8.29 shows the summary as evidence. To be warned, create a risk indicator "Exposed secrets
   not revoked in the code" or "Code security alerts past their deadline".
7. For a daily reading, tick **Read automatically every day** in the same box of the
   configuration: the automatic action
   `codesecurity` is disabled after installation.

### Step 79: Follow the security issues of Forgejo or Gitea repositories (controls A.8.28 and A.8.29)

Forgejo and Gitea, free forges often self-hosted, have no vulnerable dependency, exposed secret or
code analysis alerts in their API. The plugin therefore reads what really exists there: the **open
issues bearing a security label**, **read only** (nothing is changed, no issue is closed).

1. Enter the **code repository** of the application in its **Secure development** tab, for example
   `https://forgejo.example.test/team/portal`.
2. In Forgejo or Gitea, create an access token (**Settings**, **Applications**) with the read scopes
   `read:repository` and `read:issue`.
3. Open Setup > Plugins > GRC Manager, **Connectors** tab, box **Connection to GitHub, GitLab and
   Forgejo / Gitea**, part **Forgejo / Gitea**: paste the token, enter the server address
   (required, there is no default server) and, if needed, the **security labels** of your issues.
   Default: `Kind/Security` ("Advanced" label set shipped with Forgejo and Gitea) and `security`.
   **Save**, then **Test the connection**.
4. On the **Code security** page, click **Read now**. Each open security issue becomes a line of the
   **Security issue** family; a label such as `Priority/High` or `critical` gives its severity
   (otherwise: medium), and its remediation deadline follows the vulnerability policy. The three
   other families stay **Not enabled**: this is true, these analyses do not exist in Forgejo or
   Gitea, and it is a gap to cover with another tool for control A.8.29.

### Step 80: Import the infrastructure as code analyses of an application (controls A.8.9, A.8.27 and A.8.32)

Your infrastructure files (Terraform, CloudFormation, Kubernetes, Dockerfile...) can be analysed by
free tools: **Checkov**, **KICS** or **Trivy**. GLPI runs no analysis: you import the report produced
by the tool, and the plugin follows its findings from one report to the next. You need the right to
update the Asset security section and to read the applications.

1. Produce the report in the folder of the repository of the application:
   - Checkov: `checkov -d . -o sarif` (file `results.sarif`);
   - KICS: `kics scan -p . -o .` (file `results.json`), or `--report-formats sarif`;
   - Trivy: `trivy config --format json -o trivy.json .`, or `--format sarif`;
   - any other tool that produces SARIF 2.1.0.
2. Open Technical security > **Code security**, box **Infrastructure as code analyses**, or
   the **Code security** tab of the application.
3. Choose the **application** (on the page only), the **report file** (.json or .sarif), then click
   **Import the report**. The message gives the findings that appeared, are still present and were
   corrected.
4. The open findings join the list of **open alerts** with the **Infrastructure as code** badge, the
   tool, their severity (coloured badge) and their deadline, computed by the vulnerability
   remediation policy. A badge tells whether they are **new in the last report** or **still
   present**.
5. After the fix, import the next **full report** of the same tool: a missing finding is marked
   **corrected** (list **Recently corrected findings**); if it comes back, it is reopened. The same
   file imported twice and a report older than the last one are refused, without changing anything.
6. On the form of controls **A.8.9**, **A.8.27** and **A.8.32**, an evidence box gives the number of
   applications analysed, of open findings and of findings past their deadline, and of findings
   corrected in the last 90 days. The bin button of the history deletes the results of a tool for an
   application.

### Step 81: Adjust the level of vulnerabilities to environment and exposure

A flaw on a web server published on the Internet is more urgent than the same flaw on an isolated
test machine. The plugin can take this into account in the remediation deadlines
(33).

1. On an asset, **C/I/A classification** tab, choose its **Environment** (Production, Test or
   acceptance, Development) and, if needed, its **Exposure to the Internet**. By default, exposure
   is **deduced from the network flow matrix**: an asset targeted by an active Internet publication
   flow counts as reachable from the Internet. An environment left empty counts as production.
2. In the plugin configuration, **Vulnerability remediation deadlines** frame, enable **Adjust the
   level to the context of the machines** then click **Save**.
3. Open **Fleet vulnerabilities**: under the due date, an orange **Raised: exposed to the
   Internet** or blue **Lowered: test or development machines only** badge explains the deadline.
   A single production machine is enough to keep the level from going down.
4. A result that does not apply, or an accepted risk, is set aside with the **Set aside with a
   justification** link: it opens a waiver pre-filled with the CVE. Once approved, it replaces the
   deadline until its end date, which leaves a dated trace for the auditor.

Actively exploited vulnerabilities (KEV) never move and a deadline already computed is never pushed
back. No ticket, status or priority is changed.

### Step 82: Prepare the audit of the next cycle from a past audit

Every year, the internal audit (or the surveillance audit by the certification body) reuses most of
the preparation of the previous one. Instead of typing everything again:

1. Open last year's audit, **Next cycle** tab.
2. Check the proposed **title** and **planned date** (one year later, the year in the title is
   updated). For an audit by the certification body, the next step of the cycle is proposed
   (surveillance 1, surveillance 2, recertification); change the body and its lead auditor if
   needed.
3. Tick what to copy: **Scope** (controls, processes, risk categories), **People** (auditor, audit
   owner, team, people asked for evidence and auditees), **Evidence requests** and **Audit
   checklist**. The number of copied items is shown in a badge.
4. Click **Create the audit of the next cycle**: the form of the new audit opens.

The new audit starts from scratch: status "Planned", no checklist result, finding, evidence file or
conclusion. The due dates of the evidence requests move by the same number of days as the audit,
and nobody is notified until you send the requests. Someone who left (account disabled or without a
profile in the entity) is not copied: a message tells you how many people to replace. The **Next
cycle** tab of each audit shows the audit it comes from, which shows the auditor the continuity of
the audit programme (clause 9.2).

### Step 83: Let staff report risks, then triage them

Staff often notice risks before the IT team does: a door that no longer locks, a password shown on
a screen, a supplier in trouble. The plugin lets them report these without opening the risk
register to them (clause 6.1.2, control A.6.8):

1. In the simplified interface, the employee clicks the **GRC Manager** menu entry (or, in the
   standard interface, the **My risk reports** tab of their preferences).
2. They say **what they noticed** (a short title), **describe the situation** and choose the
   **seriousness that seems right** to them ("I don't know" is accepted), then click **Send my
   report**.
3. Below the form they only find their own reports, with their state: "Received, waiting to be
   examined", "Taken into account" or "Not kept", and the answer of the person in charge of risks.

The person in charge of risks opens **Risks > Reported risks**. Reports to triage come first, the
most serious ones on top. For each one:

- **Accept** creates an "identified" risk with the title and description of the report, in the
  author's entity, then opens it to complete the owner, likelihood and impact;
- **Link** attaches the report to a risk that is already known, without changing that risk;
- **Reject** requires a reason, which the author will read.

The decision is final. The author receives a notification, and the **Reported risks** tab of each
risk shows the auditor the reports that created it or were linked to it. The queue only requires
reading the risk register; triaging requires the right to create and update risks.

### Step 84: Receive a summary of what is waiting for you

Instead of separate notifications for each review, action or piece of evidence, everyone can
receive a single email that repeats the **My GRC space** page (clause 7.4, communication):

1. Open **My GRC space** from the menu.
2. Below the list, in the **Summary by email** box, choose **Every day**, **Every week** (the
   default) or **No summary** (you then only receive the usual notifications, as they happen),
   then click **Save**.
3. The **Send me my summary now** button lets you check that the email arrives.

The summary lists the items from the most urgent to the least urgent, with their due date, any
delay and a link to each one. It only shows what the person is allowed to see, it is written in
their language, and it is not sent when nothing is waiting for them.

For the administrator: sending is disabled at installation. Enable the **personaldigest**
automatic action (Setup > Automatic actions) and GLPI email notifications; the **GRC Manager -
Your GRC summary** notification can be edited like the others. Until then, the box tells each
person that summaries are not sent yet.

### Step 85: Let a substitute decide during an absence

When the SoA approver or the reviewer of an access review is on leave, their decisions can be
taken by their substitute, without changing the owner or granting any right (clause 5.3, roles
and responsibilities):

1. The administrator opens the GRC Manager **Configuration** and, in the **Delegation during an
   absence** box, ticks the delegable decisions (access review, SoA approval, policy approval),
   then clicks **Save**. None is delegable by default.
2. Before leaving, the absent person opens their **Preferences** in GLPI,
   **Authorized substitutes** tab, chooses a substitute and enters the **Substitution start date**
   and **Substitution end date**. Without an end date, nothing is delegated.
3. During the absence, the substitute finds in **My GRC space** the **You are standing in for**
   box and the decisions waiting for the absent person, marked **On behalf of ...**. They decide
   from **My access reviews** or the approval pages, as for their own decisions.

Fictitious example: Marie Exemple, purchasing manager, is away from 1 to 15 August; Paul Test, her
substitute, reviews the accounts of the accounting software in her place. The history and the
review report show "Paul Test on behalf of Marie Exemple".

The substitute sees nothing else, never decides on their own account and does not answer for the
absent person on a version they approve themselves. At the end of the absence, the decisions
disappear from their space. The **Delegated decisions** page (link from the configuration box)
lists each decision taken by a substitute, with the declared absence period: evidence to show in
an audit.

### Step 86: Say which applications and online services are allowed (control A.5.23)

The supplier risk register assesses a vendor as a whole; control A.5.23 also asks you to know which
online services are used, what for and with which data. The plugin records this decision on the
appliances of GLPI, the same ones used by secure development: no application is entered twice.

1. Open an appliance of GLPI (**Assets > Appliances**, or create it), for example "Online file
   sharing tool", then its **Approved use** tab.
2. Choose the **status**: *Under evaluation* while the security team studies it, *Approved*,
   *Approved with restrictions* or *Refused*. Fill in the matching supplier and software of GLPI,
   the owner, the user departments and the hosting (online or on premises).
3. Describe the **allowed uses** ("sharing files with customers and partners"), the
   **restrictions** ("no customer personal data, links limited to 30 days") and the **most
   sensitive data allowed** ("Low: public or internal data only"). A red badge warns when the C/I/D
   classification of the appliance is above this level. Add the waivers granted, from the waiver
   register.
4. Keep the **review every 12 months** (0 for no review). When it is due, the automatic action
   "approvedappreview" opens a reassessment ticket for the owner; after the review, tick **Review
   done today** and save.

The **Risks > Approved applications** page gives the full register with its badges, the overdue
reviews and the sheets to complete, then the **comparison with the software inventory**: installed
software that matches a refused application or one still under evaluation, and software missing
from the register (filter by software category to narrow the list). Nothing is uninstalled or
changed: open a ticket if action is needed.

Every user, even without any right on the plugin, finds the list in **My settings**, **Authorised
applications** tab: what they may use, what for, with which data, and the applications not to use.
The sheet of control A.5.23 shows these figures as evidence.

### Step 87: Follow the planned trajectory of a treated risk

An auditor often asks whether the risk treatment plan is progressing as planned (clauses 6.1.3 and
8.3). The **Projected trajectory** tab of each risk answers at a glance:

1. On the risk form, choose the **Mitigate** or **Transfer** treatment, fill in the **residual
   probability** and **residual impact** (the level aimed for once the treatment is finished), then
   add the actions of the treatment plan, each with a **due date**.
2. Open the **Projected trajectory** tab. The dashed blue curve starts from the current level and
   goes down at each due date until the target level (each action counts for an equal share); the
   red curve goes down when an action is actually completed. The green line shows the target level,
   the grey line today's date.
3. The **Progress of the plan** badge sums up the situation: **On schedule**, **Behind schedule**
   (an action is past its due date), **Ahead of schedule** or **Plan completed** (then reassess the
   risk to confirm the level reached). The **Milestones of the plan** table lists each due date
   with the level expected afterwards.

An action without a due date is pointed out: the planned curve does not reach the target level
until it has one. For an overview, the **Risk heatmap** shows the **Projected trajectory of the
register** card at the bottom: the total score of the risks being treated, planned and actual,
then the list of risks with the state of their plan, delays first. Everything is read-only: nothing
is changed automatically.

### Step 88: Choose your frameworks by family (NIS2 and its national implementations, ANSSI block)

In the plugin configuration, **Frameworks** tab, the frameworks are grouped into six collapsible
families: ISO standards, European regulations, national guides, sector frameworks, control catalogs
and custom frameworks. Each family shows how many of its frameworks are active ("2 of 5 active").

1. Open **European regulations** and tick **NIS2**. Below it, **National implementation** appears:
   tick **France (ReCyF)**, **Italy (ACN)** or **Portugal (DL 125/2025)** depending on the
   countries where your entities are subject to NIS2, then click **Save**. A national implementation is active only with NIS2:
   unticking NIS2 pauses it, without deleting anything.
2. Open **National guides**: the **ANSSI** block groups the IT hygiene guide, MonServiceSécurisé
   and ReCyF. ReCyF is the same setting as in step 1: ticked here, it is ticked under NIS2 too.
3. Then classify your entities (**ReCyF**, **NIS2 Italia** and **NIS2 Portugal** frames further
   down the tab) to create their registers.

Each framework keeps its own data and its own score. The assessment by framework and the form of an
Annex A control use the same families, the Italian implementation being shown under NIS2.

### Step 89: Follow the getting-started checklist of the configuration

Right after installation, open **Setup > Plugins > GRC Manager**: the **General** tab starts with
the **getting-started checklist**. It sums up the settings to make before using the plugin, with a
completion percentage:

1. **Choose the standards to manage**: on a fresh installation, the checklist starts with the
   checkboxes of the standards (ISO/IEC 27001, ISO 9001, ISO 14001, ISO 45001, TAPA, GDPR). Tick
   the ones you manage, then click **Confirm the standards**. Keep at least one: with no box
   ticked, nothing is changed and a message says so. The choice is the one of the **Active
   standards** box, further down in the same tab; once the step is done, its standards show as
   badges and the **Open the setting** button leads to that box to change them. After an update,
   the step is already done: your standards stay the ones you were using.
2. **Choose the frameworks**: tick the ones your organisation follows and save.
3. **Validate the risk matrix**: check the probability x impact grid, its size and its labels,
   then save it, even unchanged.
4. **Give the rights to a profile**: after installation, only Super-Admin can use the plugin;
   open a profile, then its GRC Manager tab.
5. **Choose the CISO group**: its members can see every audit and its documents.
6. **Test at least one connector** (SentinelOne, an NMS such as Zabbix, OpManager, LibreNMS or PRTG, Uptime Kuma, GitHub or GitLab,
   endoflife.date): the step is done after a first successful read.
7. **Scope the Statement of Applicability**: answer every question of the **SoA scoping** screen,
   in the GRC menu.

The steps follow the chosen standards. Without ISO/IEC 27001 (ISO 9001 alone, for example), the
checklist asks neither for the CISO group, nor for a connector test, nor for the SoA scoping; the
**Choose the group of each role** step replaces them: give a group to each role offered by your
standards (management system manager, DPO with the GDPR).

Apart from the choice of the standards, each step is read from what is already set up: the
checklist changes nothing. The **Open the
setting** button leads to the relevant tab. Once everything is done, the checklist folds into one
line. The configuration page only holds settings: registers and dashboards are in the menu.

### Step 90: Review a risk, check the effectiveness of its treatment and sign its acceptance

An auditor asks for evidence that risk treatment is effective and that residual risk is accepted by
an authorised person (clauses 6.1.3, 8.3 and 9.1). On a risk form:

1. Choose the **Target risk level**, the level the treatment must reach. Once every action of the
   treatment plan is completed, the **Effectiveness of the treatment** field shows **Target
   reached**, or an alert **Plan completed, target not reached** if the residual risk is still
   above it (add actions or record a decision). The dashboard card **Treatment plans completed
   without reaching the target** counts these risks.
2. Open the **Risk reviews** tab: write the **Finding of the review**, choose the **Next review
   date** and click **Record the review**. The assessment of the day is kept with the review; the
   curve shows how the initial and residual levels evolve from one review to the next, with the
   target. A recorded review can no longer be changed.
3. For an **Accepted** risk, the **Acceptance of the risk** field lets you choose the **Acceptance
   valid until** date and tick **Sign the acceptance**, then save. The owner of the risk can never
   sign: ask the risk manager, the risk committee or management. When the expiry date gets close,
   tick **Renew the acceptance**; the **Risk acceptances to renew** card lists them.

To hand out these roles, go to **Setup > Plugins > GRC Manager**, **Risks** tab, block
**Ready-made risk management profiles**: each profile is created in one click with only what it
needs (internal audit is read only, no profile reaches the assets), then assigned from the user
record.

### Step 91: Get a suggested residual risk from the controls and the treatment plan (clauses 6.1.3 and 8.3)

Residual risk is often rated once, then forgotten while controls progress or fail their tests. The
plugin suggests a residual rating from the actual state of the controls linked to the risk and of
its treatment plan. It is only a suggestion: nothing changes without the risk owner's agreement.

1. Open a risk whose initial probability and impact are assessed, and link controls to it (control
   form, linked risks) or add actions to its treatment plan.
2. On the risk form, under the rating, the **Suggested residual risk** line shows the suggested
   level (colour badge), the matching probability and impact, and whether it **differs from** or
   **matches** the current residual rating.
3. Click **See the explanation**, or open the **Suggested residual risk** tab: the **coverage of
   the risk** (in %), the list of linked controls with their implementation status, latest
   effectiveness test, maturity and **effect**, and the progress of the treatment plan. **How is
   the suggestion calculated?** details the formula.
4. If you are the risk owner (or, for a risk without an owner, someone who can update it), click
   **Accept the suggested residual rating**. The residual probability and impact are replaced and
   the risk history keeps track of the change. When the validation of rating changes is enabled,
   the suggestion is sent for validation like any other change.
5. When a linked control fails its effectiveness test while the risk was judged acceptable
   (accepted, or within the appetite), a **red alert** is shown on the risk form, a message warns
   the person who records the test, and the dashboard card **Acceptable risks with a failing
   control** counts them. Then review the rating and the treatment decision.
6. Settings, in Setup > Plugins > GRC Manager, **Risks** tab, **Suggested residual risk** box:
   display of the suggestion and **maximum reduction of the probability** (2 levels by default),
   reached when every control is fully effective and every action is completed.

### Step 92: Import a custom framework from a spreadsheet

A framework the plugin does not offer (group security requirements, a sector or contractual
framework, a customer security assurance plan) is defined in the configuration: it is a setting.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab. Below the **Custom frameworks**
   family, the **Create or import a custom framework** frame lists the frameworks already imported.
2. Click **Download the template**, fill in one line per requirement (code, theme, title,
   description, Annex A controls that meet it), then save the file as CSV.
3. Name the framework, choose the file and click **Analyse the file**. Nothing is saved yet: the
   analysis shows the rejected lines and what will change.
4. Click **Confirm the import**. The page of the framework opens, with its requirements.
5. For a new version of the same framework, click **New version** in the list: requirements
   missing from the new file are marked as removed, nothing is deleted.

The assessment is then done in **GRC & Compliance > Regulations > Assessment by framework**, once
the framework is enabled in its family. The former "Custom frameworks" page of the menu now leads
to this frame of the configuration.

### Step 93: Find security incidents and crisis management in Assistance

Everything used to handle an incident or a crisis is in the **Assistance** menu, next to tickets,
problems and changes:

1. **Assistance > Security incidents**, right after **Changes**. The tabs at the top of the list
   open the incident tools: **Remediation playbooks**, **EDR alerts import** (CSV file from an EDR
   or XDR console, and review of the SentinelOne alerts) and **Security audit log**. Notifications
   to the authorities are made from the incident form.
2. **Assistance > Crisis and continuity** opens on an overview page with grouped cards:
   **Prepare** (business processes and BIA, crisis scenarios), **Train** (crisis exercises, recovery
   test programme, with the tests overdue or failed) and **Communicate** (crisis message
   templates). Each card only appears with the right of its screen.
3. SentinelOne connector: the console address, the token and **Test the connection** stay in
   **Setup > Plugins > GRC Manager**, **Connectors** tab. The **Fetch now** button, the result of
   the last read and the agents without a GLPI computer are on the **EDR alerts import** page,
   above the alerts to review.

The menu is kept in the session: the new organization appears at the next login.

### Step 94: Find asset security in the Assets menu

The technical security screens are in **Assets > Asset security**, next to computers and network
devices.

1. Open **Assets > Asset security**. The home page shows the screens as cards, by theme:
   - **Vulnerabilities**: fleet vulnerabilities, most exposed machines, watched products;
   - **End of life and patches**: software to watch (end of support read on endoflife.date), hardware
     end of life, late patches, licences;
   - **Hardening**: automated technical checks, configuration compliance, disk encryption (the Active
     Directory audit is in **GRC & Compliance > Access and accounts**);
   - **Monitoring**: logging, NMS monitoring (Zabbix, OpManager, LibreNMS, PRTG), Uptime Kuma, server management controllers;
   - **Backups and network**: backups, mail and domains, network flow matrix;
   - **Sites and development**: physical security, secure development, code security.
2. The tab bar at the top of each page shows one tab per theme; the second bar shows the pages of the
   open theme. The breadcrumb tells you where you are: "Assets > Asset security > …".
3. For the **end of life announced by the manufacturer** of a model, open the form of the model (for
   instance Setup > Dropdowns > Computer models), tab **Manufacturer end of life**, and enter the
   date. To date all the models in service at once: **Assets > Asset security > Hardware end of
   life**. The warning threshold ("end of life soon") is the one of the end of support, in the plugin
   configuration, Connectors tab.
4. The action buttons left the configuration: **Update now** (endoflife.date) and the links between a
   GLPI name and a product are on **Software to watch**; **Send the report now** is on **Fleet
   vulnerabilities**.

The new menu appears at your next login.

### Step 95: Write, approve and test the continuity and recovery plans

The continuity and recovery plans answer controls A.5.29 and A.5.30 of ISO 27001:
**Assistance > Crisis and continuity > Continuity and recovery plans**.

1. Create a plan with one of the four buttons: **BCP** and **BRP** for a business activity, **ITCP**
   and **DRP** for an IT system. The plan starts from a short model to replace (set in
   **Setup > Plugins > GRC Manager**, **Risks and incidents** tab).
2. Choose the owner, the approver (usually a member of management), the crisis team and the
   on-call team (GLPI groups), then the **covered processes**: their RTO and RPO come from their
   BIA, with the last recovery test of each one.
3. Fill in the content: activation, roles and contacts, steps, fallback, dependencies,
   communication.
4. **Versions and approval** tab: **Freeze and send for approval**. The approver approves or
   rejects from the same tab; once approved, the plan can no longer be changed and its next review
   is dated. To change it, prepare a new version.
5. **Plan tests** tab: record each exercise (date, type, result, gaps). A gap becomes a
   nonconformity with **Create a nonconformity**.
6. **Print the plan (PDF)** to keep a copy outside GLPI.

The home page of the section and the sheet of controls A.5.29 and A.5.30 show the plans not
approved, the reviews overdue, the plans not tested within a year and the critical processes
without plan.

### Step 96: Find supplier security in Management

The assessment of suppliers and service providers is in the **Management** menu, where the
suppliers and the contracts already are:

1. **Management > Supplier security**, right after **Suppliers**, opens on a home page: the supplier
   risks waiting for your review, then the screens as cards. The tabs lead to the **Supplier risks**
   register, to the **Supplier questionnaire templates** and, when the DORA framework is enabled, to
   the **DORA register of information**.
2. On a supplier form (**Management > Suppliers**), the **Security** tab sums up its assessment: its
   supplier risks with their level, the last evaluation (score and status), the date of the next
   reassessment, in red when it is overdue. The **Assess this supplier** button creates a supplier
   risk already linked to this supplier; the questionnaires button of each row opens its
   evaluations. The tab only appears with the supplier risk right and only shows the risks of your
   entities.
3. The secure answer link and the answer file remain tabs of each evaluation. Allowing suppliers to
   answer by secure link is set only in **Setup > Plugins > GRC Manager**, **General** tab.

The menu is kept in the session: the new layout appears at the next login.

### Step 97: Link a supplier to a risk of the register

A risk of the general register may concern a supplier without calling for an assessment by
questionnaire (for example "Extended outage of the hosting provider" or "Departure of the only
contractor who maintains the payroll application"):

1. Open the risk (**Risks > Risk register**) or create one.
2. In the **Linked suppliers** section, below the CMDB assets, choose one or more suppliers, then
   save. Only the suppliers you can read (**Suppliers** right, your entities) are offered.
3. On the supplier's record (**Management > Suppliers**), the **Security** tab shows these risks in
   the **General risks linked to this supplier** section, separate from its supplier risks, with
   their level and a link to each one.

To assess the supplier itself (questionnaire, score, reassessment), use the supplier risk register
instead (96). A supplier deleted permanently is no
longer linked to any risk.

### Step 98: Where has it gone? Finding a screen after the new navigation

The navigation of the plugin was reorganised so that each screen is where you would naturally look
for it: the settings in the configuration page of the plugin, the daily work in the matching GLPI
menu (Assistance, Assets, Management) or in a clearly named section of the **GRC & Compliance**
menu. The addresses of the screens and the rights do not change: your bookmarks and links still
work, and the breadcrumb at the top of each page shows the new location.

**Log out and log in again** once: GLPI keeps the menu in memory during the session.

#### Daily work screens

| Screen | Former location | New location |
|---|---|---|
| Assessment by framework | GRC > Dashboard | GRC > Regulations |
| Maturity score, maturity by control, compliance calendar, consistency checks, certification readiness | GRC > Dashboard | GRC > Dashboard (unchanged) |
| Single points of failure (impact analyses), domino effect, EBIOS RM studies, risk indicators (KRI) | GRC > Risks | GRC > Risk analyses |
| Supplier risks | GRC > Risks | Management > Supplier security (and the **Security** tab of the supplier form) |
| Supplier questionnaire templates | link of the supplier risks page | Management > Supplier security |
| DORA register of information | GRC > Compliance | Management > Supplier security, when DORA is enabled |
| Risk heatmap, catalog of typical risks | outside the menu (links of the risk list) | GRC > Risks, tabs |
| Risk import and export | Tools | GRC > Risks, **Import and export** tab |
| Approved applications | GRC > Risks | GRC > Policies and procedures |
| SoA scoping, blocked controls, effectiveness tests | GRC > Compliance | GRC > Security controls (SoA) |
| Frameworks | GRC > Compliance | GRC > Regulations (enabling them: Setup, Frameworks tab) |
| ReCyF measures, NIS2 Italy (ACN) and NIS2 Portugal requirements | outside the menu (link of the configuration) | GRC > Regulations, when the framework is enabled |
| ISMS requirements, issues and interested parties, responsibility matrix, official contacts, obligations | GRC > Compliance | GRC > ISMS organisation |
| Delegated decisions | Tools | GRC > ISMS organisation |
| Record of processing activities, data subject requests, breach register | GRC > Compliance | GRC > Privacy (GDPR) |
| Policies, policy templates, operating procedures, control coverage by policies | GRC > Compliance | GRC > Policies and procedures |
| Evidence, evidence pack, evidence coverage | GRC > Compliance | GRC > Audits and evidence |
| Internal audits, audit programme, findings of previous audits, audit plan of the certification body | GRC > Audits and improvement | GRC > Audits and evidence |
| Nonconformities, gap backlog, objectives, management reviews | GRC > Audits and improvement | GRC > Nonconformities and improvement |
| Access reviews, periodic reviews, account hygiene, MFA coverage, file share access rights | GRC > Operations | GRC > Access and accounts |
| Personnel security compliance, trainings, phishing simulations, competences | GRC > Operations | GRC > People and awareness |
| Data breach exposures | GRC > Technical security | GRC > People and awareness |
| Active Directory security audit | GRC > Technical security | GRC > Access and accounts |
| Fleet vulnerabilities, most exposed machines, products, software to watch, licences, patches, technical checks, configuration compliance, encryption, logging, Zabbix, Uptime Kuma, server controllers, backups, mail and domains, network flow matrix | GRC > Technical security | Assets > Asset security |
| Physical security, secure development, code security | GRC > Compliance | Assets > Asset security, **Sites and development** group |
| Manufacturer end of life of models | plugin configuration | **Manufacturer end of life** tab of the model form, or Assets > Asset security > Hardware end of life |
| Security incidents | Assistance, after Recurrent changes | Assistance, right after Changes |
| Remediation playbooks, EDR alerts import, security audit log | links of the incident list | Assistance > Security incidents, tabs |
| Business processes (BIA), crisis scenarios, crisis exercises, recovery test programme | GRC > Operations | Assistance > Crisis and continuity |
| Crisis message templates | link of the incident list | Assistance > Crisis and continuity |

#### Settings and action buttons

| Setting or button | Former location | New location |
|---|---|---|
| Configuration page of the plugin | Tools > GRC Manager (one long page) | Setup > Plugins > GRC Manager, in eight tabs |
| Change of the risk matrix size | Tools | Setup > Plugins > GRC Manager, Risks tab |
| Creation and import of custom frameworks | GRC > Compliance > Custom frameworks | Setup, **Frameworks** tab |
| Connection to Zabbix or OpManager (NMS monitoring), Uptime Kuma, Veeam, DNS server of the mail checks | page of each screen | Setup, **Connectors** tab |
| Connection to Microsoft Entra ID (Graph), GitHub and GitLab | page of each screen | Setup, **Connectors** tab |
| Remote access groups of the MFA coverage | MFA coverage | Setup, **People and policies** tab |
| Computers to encrypt, patch deadlines, watched software publishers, expected logging, assets to back up | page of each screen | Setup, **Fleet** tab |
| Audit programme, certification readiness, evidence pack size | page of each screen | Setup, **Controls, audits and evidence** tab |
| Entity that keeps the DORA register | DORA register | Setup, **Frameworks** tab (when DORA is enabled) |
| Supplier answer by secure link | configuration (single page) | Setup, **General** tab |
| Decisions that can be delegated during an absence | configuration (single page) | Setup, **People and policies** tab |
| **Update now** (endoflife.date) and product links | plugin configuration | Assets > Asset security > Software to watch |
| **Send the report now** (vulnerabilities) | plugin configuration | Assets > Asset security > Fleet vulnerabilities |
| **Read now** (SentinelOne) | plugin configuration | Assistance > Security incidents > EDR alerts import |

A former link to a block of the configuration (`config.php#…`) opens the right tab, or the screen
that now hosts the action. A former settings form sent from a daily work page is still accepted for
one version: it saves, then takes you to the configuration tab with a message.

### Step 99: Review the proposed end of support links

Software, systems and firmwares whose name is not recognised are not followed by endoflife.date.
Instead of looking up each product by hand, GRC proposes one.

1. Open **Assets > Asset security > End of life and patches > Software to watch**, block **End of
   support (endoflife.date)**.
2. If the catalogue has never been read, click **Update now** (right to update the plugin
   configuration). It is then read again once a week by the daily task.
3. The **Proposed links, to review** frame lists each unlinked name with the proposed product and
   the reason: name or alias of the product, CPE identifier or package identifier (purl). When two or
   three products fit, pick the right one in the list.
4. Check the right proposals, then **Accept the checked proposals**: they become manual links, shown
   in the table below and editable like the others.
5. Check the wrong proposals, then **Reject the checked proposals**: they are no longer proposed for
   that name.

Nothing is applied without your approval, and a similar name is never proposed: only an exact match
counts (version and details in brackets aside).

### Step 100: Import the reports of a vulnerability scanner

The vulnerabilities of the fleet first come from the inventoried software. A network scanner finds
others: exposed services, obsolete protocols, sensitive files. The plugin reads the reports of the
free Greenbone Community Edition (OpenVAS), and those of Tenable Nessus, Qualys VM and Rapid7
InsightVM. It only reads files: it starts no scan and calls none of these tools. To turn them into
evidence for control A.8.8:

1. Export the report of a finished scan:
   - **Greenbone**: open the report, choose **Download** and the **XML** format;
   - **Nessus**: in the scan, choose **Report**, then the **Nessus** format (`.nessus` file);
   - **Qualys**: generate a host-based scan report in the **XML** format, then download it;
   - **InsightVM**: create a report in the **CSV Export** format with at least the columns
     **Asset IP Address**, **Vulnerability ID** and **Vulnerability Test Result Code** (add
     **Asset Names**, **Vulnerability Title**, **Vulnerability CVE IDs**, **Vulnerability CVSSv3
     Score**, **Service Port** and **Vulnerability Test Date** for a complete finding).
2. In GLPI, open **Assets > Asset security**, card **Vulnerabilities**, then **Vulnerability scanner
   reports**. The **Download an example file** links give a fictitious report for each tool.
3. Choose the file and click **Import**: the format is recognised automatically. Each finding is
   matched to the GLPI computer with the same name or IP address. Hosts that are not recognised are
   listed in **Scanned hosts not matched to a computer**: choose the computer and click **Match**;
   the next imports reuse this choice.
4. Handle the critical and high findings first. The **Remediation deadline** column compares each
   finding with the deadlines of the plugin (**Configuration**, **Fleet** tab, vulnerability
   remediation deadlines). The **Propose a ticket** button creates a ticket linked to the computer,
   with the finding and its solution. Nothing is created without this click.
5. After the next scan, import the new report. The **Follow-up** column shows whether each finding
   **Appeared**, has been **Present for** some days or is **Fixed**. The **Import history** counts,
   for each scan, the findings that appeared, are still present and were fixed.

A finding whose CVEs are already known in the fleet for the same computer (software watch or EDR)
carries the **Already known in the fleet** badge; a finding also reported by another scanner
carries the **Also seen by** badge. Neither is counted twice in the **Security 360°** tab of the
computer. Open findings also appear on the form of control A.8.8; the KRI "Open critical or high
scanner findings" tracks their number over time.

### Step 101: Map the information system by layer, from the switch to the business process

The map links what GLPI and GRC already know, without drawing anything by hand:

1. Open **Risk analyses > IT system map**.
2. With nothing chosen, the page offers two starting points: your **business processes** ("What
   does this process depend on?") and your **network equipment** ("What does the failure of this
   equipment affect?"). Click one of them, or choose another starting item (computer, software,
   appliance, database instance) and the question, then **Show the map**.
3. Upwards, the page first lists the **business processes affected, most urgent first** (RTO of
   the business impact analysis), then the drawing: one band per layer, processes at the top and
   the network at the bottom. Each box links to the item; the list by layer below the drawing
   repeats every item.
4. A link is missing? Complete it where it is described: cable between two ports (item form,
   **Network ports** tab), virtual machine (same UUID as the computer), installed software, item of
   an appliance, dependency of a process (**Dependencies** tab of the process) or GLPI impact
   analysis.

Two connected switches do not spread the impact (the plugin does not know about redundancy):
declare the dependency in the GLPI impact analysis if it exists. An item you cannot see (other
entity, missing right) is counted without being named.

To go further:

- click a box of the drawing to **start again from that item**; untick **layers** to lighten the
  map;
- tick **Application flows (flow matrix)** to add the flows between applications and servers
  (dashed lines): the client depends on the server it calls;
- **Export (CSV)** and **Export (PDF)** give the map to attach to the BCP/DRP or to the audit file;
- the same map is in the **IT system map** tab of each computer, network equipment, application and
  business process;
- the **VLAN and IP networks** band shows the logical network, read in GLPI: VLAN of the network
  ports, IP networks of the addresses, **Network** field of the assets and of the items of an
  application. A VLAN or an IP network can also be the starting item ("What does the failure of this
  VLAN affect?");
- fill in the **environment** of each application in GLPI (Assets > Appliances: production, test,
  pre-production) with its servers and instances (**Items** tab): the map sorts them in the
  **Applications by environment** table, and the **Application environment** choice keeps only the
  applications of that environment, for instance to see the impact of a failure on production
  alone.

### Step 102: Appoint the CISO and the DPO (ISMS roles)

Control A.5.2 asks for the information security roles to be defined and allocated. The plugin
knows two key roles, the **CISO** and the **DPO**; for each one, it keeps a GLPI group and a
generic e-mail address.

1. Create in GLPI (**Administration > Groups**) one group per role, for example "CISO" and "DPO",
   and add the holder and their substitute. Leave **Can be notified** set to Yes on the group
   (the default) so that it receives the e-mails.
2. Open **Setup > Plugins > GRC Manager**, **People and policies** tab, **ISMS roles** block. For
   each role, choose the group and enter the generic address (a shared mailbox or a list, for
   example `dpo@example.org`, never a personal address), then **Save**. An address with an
   invalid format is refused.
3. If you had entered the DPO in the former text field, the update took it over: the address found
   became the generic address, the rest (name, phone) appears in a **To be reworked** note. Choose
   the group, then tick **The note has been reworked: delete it**.
4. Check the result in **GRC & Compliance > ISMS organisation > Responsibility matrix**: both
   roles, the active members of their group and their addresses are at the top of the page and in
   the PDF of the matrix, to show to the auditor.

The CISO group reads the documents of all internal audits; the record of processing activities
and the register of data breaches show the DPO group, its members and the generic address. For
the **New data breach exposures** notification (**Setup > Notifications**), add the **DPO group
(GRC Manager)**, **DPO generic address (GRC Manager)** or **CISO generic address (GRC Manager)**
recipients if needed.

The roles offered follow the active standards (**General** tab, **Active standards** box): the
CISO with ISO/IEC 27001, the DPO with GDPR, and the **Management system manager** with ISO 9001,
ISO 14001, ISO 45001 or TAPA. The button that adds the default functions (competences page)
follows the same rule. A role that is no longer offered keeps its group and address: it comes back
unchanged if its standard is activated again.

Without ISO/IEC 27001 active (for example ISO 9001 alone), the CISO role is not offered: the group
that reads the documents of all internal audits is then chosen directly in the **Controls, audits
and evidence** tab, **Internal audits** box (**Group** list, then **Save**). It is the same
setting: the CISO role takes it over unchanged if ISO/IEC 27001 is activated.

### Step 103: Monitor data breaches of work email addresses without a subscription

Data breach monitoring checks every day whether your users' work email addresses appear in known
data breaches (control A.5.7, threat intelligence). It works with **XposedOrNot**, a free service,
or with **Have I Been Pwned**, whose API key is paid.

1. Open **Setup > Plugins > GRC Manager**, **Connectors** tab, **Data breach monitoring** block (you
   need the right to configure the plugin and the right on sensitive registers).
2. Enter the **work email domains** to monitor (for example `example.com`): only addresses on these
   domains are sent to the provider, never a personal address.
3. Choose **XposedOrNot** ("Free, no key needed" badge), tick **Enable data breach monitoring**, then
   **Save**. The **Test the connection** button checks that the service answers, with the example
   address of its documentation: no real address is sent.
4. Without a key, XposedOrNot checks up to 20 addresses per run (the service allows 25 per hour and
   100 per day); the next run resumes where the previous one stopped. To cover many users faster,
   set the **breachmonitor** automatic action (Setup > Automatic actions) to run every hour.
5. If you verified your domain on the XposedOrNot dashboard, paste the **domain API key** it gives
   you: the whole domain is then checked with a single request. The key is encrypted by GLPI and
   never displayed again.
6. Exposures found appear in **GRC > People and awareness > Data breach exposures** and the CISO group
   is notified. For each one, have the password changed if passwords were exposed, then mark it as
   **Handled (password changed…)**.

Checked addresses are sent to a third party (the chosen provider): record it in your register of
processing activities.

### Step 104: Follow the findings of penetration tests and application scans

A penetration test or a web application scan finds flaws that the network scanner does not see:
injection, missing security headers, exposed files, services open for no reason. The plugin reads
the results of **ZAP**, **Nuclei** and **Nmap** (free), of **Burp Suite** Professional and of a
**generic CSV** file for any other tool or the report of a provider. GLPI never runs a scan: it only
reads the files you import. To make them evidence of control A.8.29 (security testing):

1. Export the results:
   - **ZAP**: **Traditional JSON Report** or **Traditional XML Report** (Report menu, or the `-J`
     or `-x` option of the packaged scans);
   - **Nuclei**: run the scan with `-jsonl -o results.jsonl` (or `-json-export results.json`);
   - **Nmap**: run the scan with `-oX results.xml`; each open port becomes a low finding to review
     (expected service or not);
   - **Burp Suite**: select the issues, then **Report issues**, **XML** format;
   - **Generic CSV**: one line per finding, columns `host`, `name` and `severity` (critical, high,
     medium, low, or a CVSS score), and optionally `port`, `test_id`, `cve`, `solution`,
     `location`, `tool` and `date` (YYYY-MM-DD). Comma or semicolon separator.
2. Open **Assets > Asset security**, card **Vulnerabilities**, then **Vulnerability scanner
   reports**. Import the file: the format is recognised automatically. The **Download an example
   file** links give a fictitious file for each tool.
3. For a report delivered as a document, unfold **Add a finding by hand**: host or web address,
   title, severity, date found, and if needed the address concerned, the tool or provider, the
   CVEs, the computer and the solution.
4. In the list of findings, the **Source** filter set to **Penetration tests and application
   scans** shows only these findings. Each one shows the address concerned, the confidence given by
   the tool and its remediation deadline according to the deadlines by severity of the plugin
   (**Setup**, **Assets** tab). **Propose a ticket** creates a ticket with the finding and its
   solution, even without a linked computer; nothing is created without this click.
5. Once fixed, click **Record a retest**: date, result (**Fixed** or **Still present**) and
   comment. "Fixed" closes the finding at that date; the retest badge stays visible in the
   **Follow-up** column.

By default, a finding is also closed when a later report of the same tool on the same host no
longer shows it. If the tests are done by a provider, tick in **Setup**, **Assets** tab, **Close a
security test finding only after a dated retest**. The form of control A.8.29 shows the open
findings by severity, those past their deadline, the fixed findings and the number of retests in
the last twelve months.

### Step 105: Follow the privileged accounts of the password vault

Shared accounts and equipment passwords must be kept in a password vault, shared on a need-to-know
basis and changed regularly (controls A.5.17 and A.8.2). The page **GRC > Access and accounts >
Privileged accounts** matches your vault (Bitwarden, Vaultwarden or a privileged access management
solution) with the GLPI accounts. Only **metadata** is read: never a password.

1. In **Setup > Plugins > GRC Manager**, **People and policies** tab, choose the **expected change
   delay** of shared passwords (12 months by default).
2. With Bitwarden Teams or Enterprise, **Connectors** tab, **Connection to Bitwarden** block: choose
   the server, paste the client ID (`organization.…`) and the client secret of the organization API
   key, then **Test the connection**. On the page, **Read now from Bitwarden** fetches the members,
   their role, their two-step login and their collections.
3. With Vaultwarden or a PAM solution, import the members as CSV (columns `email`, `type`,
   `status`, `collections`, `twoFactorEnabled`).
4. Import the vault items as CSV **without the passwords**: `name`, `collectionIds`, `username`,
   `uri`, `passwordRevisionDate`, `creationDate` (used for a password never changed, whose
   `passwordRevisionDate` is empty). With Bitwarden or Vaultwarden, the `bw list items` command line
   gives these fields; keep only these columns. A file with a password, code, note or custom field
   column is refused as a whole.
5. Follow up the reported gaps: password not changed within the delay, person who left and still
   has access, member unknown in GLPI, vault administrator without two-step login, server controller
   administrator account (iLO, iDRAC) missing from the vault. Fix them in the vault; the plugin
   changes nothing.
6. The same gaps appear in the **Privileged accounts** tab of each access review campaign, and as
   evidence on controls A.5.17 and A.8.2.

### Step 106: Follow your NIS2 compliance

The page **GRC & Compliance > Dashboard > NIS2 compliance path** applies to Directive (EU)
2022/2555 the principle of the ISO 27001 certification readiness: a list of criteria, each with the
article of the directive concerned, its state computed from the data already entered and the button
that opens the screen to complete (with its place in the menu). It only appears when the **NIS2**
framework is enabled in **Setup > Plugins > GRC Manager**, **Frameworks** tab.

1. In France, also enable the **ReCyF** (NIS2 France) and set, in the **ReCyF** block of the
   configuration, the category of each entity concerned: **essential entity** or **important
   entity**.
2. Open the page and start with the criterion marked **Next step**. The first group asks you to
   record the authority or the CSIRT as an **official contact** once you have registered with the
   national authority.
3. The **Governance** and **Cybersecurity risk-management measures** groups reuse the steps shared
   with ISO 27001 (approved policies, roles, risks, training, exercises, audit, nonconformities) and
   add suppliers, the access review and the MFA coverage.
4. The **Incident reporting** group flags the incidents subject to NIS2 whose 24-hour early warning,
   72-hour notification or one-month final report is overdue.
5. The **Day-to-day compliance** group lists the ReCyF measures not covered yet, those implemented
   without any document attached, and the recurring actions: access rights review, privileged
   accounts review, backup restore test and continuity plan test (to enable in **Periodic
   reviews**).

The page is computed again each time it is opened and changes nothing.

### Step 107: Score a supplier on a compliance scale

A question of a supplier questionnaire template can expect more than "Yes" or "No": the
**compliance scale** offers **Compliant**, **Partially compliant**, **Non-compliant** and **Not
applicable**.

1. Open the template (**Questionnaire templates** button of the supplier risk list), **Questions**
   tab, and choose **Compliance scale** in the **Answer type** column of each question concerned.
   The expected answer is then always **Compliant**.
2. Existing questions stay **Yes / No**: nothing changes for the questionnaires and evaluations
   already done.
3. In the evaluation, on the secure link page and in the exported file, the question offers the
   four answers of the scale. The score counts **Compliant** as 1 point, **Partially compliant** as
   0.5 and **Non-compliant** as 0, multiplied by the weight; **Not applicable** is left out of the
   score.

### Step 108: Turn Wazuh alerts into incidents and follow critical vulnerabilities (controls A.8.8, A.5.24 to A.5.26)

When the GLPI Wazuh plugin is installed and active, GRC reads its alerts and vulnerabilities, without
ever changing anything in it. Without that plugin, none of the following appears.

1. Open Assistance > Security incidents, **EDR alerts import** tab (right to create an incident).
   The **Wazuh alerts to review** box lists the alerts of the last 30 days on the computers you can
   see. Repeated alerts (same rule on the same computer) form a single group, with their number, the
   rule level, the agent, the last alert and a link to the alerts of the computer in the Wazuh
   plugin.
2. The **Minimum rule level** filter shows levels 7 and above by default; choose **Level 12 and
   above** to keep only the most serious ones, or **All levels**.
3. Tick the groups that deserve an incident, then **Create the incidents of the selected groups**.
   Each group becomes a security incident (SIEM origin) with the computer, a severity taken from the
   rule level (12 and above: critical, 7 to 11: major), the timestamps, the MITRE ATT&CK techniques
   of the rule and the link to the alerts. An alert is never imported twice.
4. When the same alert comes back while the incident is still open, the group shows the badge
   **Already in an incident: new repetitions**; importing it adds a task to that incident instead of
   opening a new one. Once the incident is solved or closed, a new repetition opens a new incident.
5. In Assets > Asset security, the **Detected by Wazuh only** box names the computers affected by
   each vulnerability and shows first the **computers with untreated critical vulnerabilities**:
   CVSS 9 or more, still reported by Wazuh and without an approved, current waiver. An accepted
   waiver removes the CVE from the count.
6. The same indicator is available as a dashboard card ("Computers with untreated critical
   vulnerabilities (Wazuh)") and as a key risk indicator (KRI) source, to set an alert threshold.

### Step 109: Feed a KRI from a saved search and prepare the quarterly committee report (clauses 9.1 and 9.3)

A key risk indicator (KRI) can count the results of a GLPI saved search: for example the security
tickets open for more than 30 days, or the computers without an antivirus.

1. In GLPI, run the search you need (Assets > Computers, Assistance > Tickets...), then save it (star
   icon, "Save search"). Keep it private or make it public.
2. Open GRC > Risk analyses > Risk indicators (KRI), create an indicator, choose the source **GLPI
   saved search (number of results)** then the search in the **Saved search** field, and set the
   orange and red thresholds. The direction (a high or low value is bad) and the unit are up to you.
3. Only your own searches and public searches are offered, on a type of item you can read in full
   (for example "see all tickets", not only yours); plugin types and items with personal visibility
   (notes, knowledge base) are excluded.
4. The number of results is counted on the entity of the KRI and its sub-entities, with the rights of
   the person who chose the search (shown under **Measured with the rights of**). Only that person can
   **Measure now**; the daily automatic action (in command line mode, the one GLPI recommends)
   measures the indicator for everyone. A colleague sees
   this KRI (form, list, dashboard, alerts) only if they meet the same conditions: nothing is revealed
   that they could not see.
5. Open GRC > Risk analyses > **Risk committee report**. For the active entity and its sub-entities,
   the page shows the open information security risks and supplier risks by level, with their
   heatmap, the overdue treatment actions and each KRI, compared with the previous quarter (in red
   when the situation gets worse).
6. Choose the quarter then **Download the report (PDF)** for the management committee. The current
   quarter shows the figures of today; a past quarter, the situation recorded on its last day by the
   daily automatic action.
7. In the dashboard, each risk figure (open risks, by level, by category, pending review, without a
   treatment plan, overdue treatment actions, above appetite or tolerance, suppliers with a high
   risk, KRI) opens the exact list it counts, with your usual rights. Treatment actions have their
   own list in GRC > Risks > **Risk treatment actions**; an action opens the form of its risk.
8. In the committee report, the figures of the current quarter (open risks, by level, identified
   during the quarter, overdue actions, heatmap cells) also open their list, limited to the entity
   of the report. To do so, display the active entity with its sub-entities (GLPI entity selector):
   otherwise the report reminds you.

### Step 110: Show the corporate risks of the ERM plugin to the risk committee (clause 9.3)

When the enterprise risk management plugin **ERM** (daniellopez6/glpi-plugin-erm) is installed and
active, the risk committee report also shows its risks, next to the information security risks and
the supplier risks.

1. Open GRC > Risk analyses > **Risk committee report**, current quarter.
2. The **Corporate risks (ERM plugin)** card counts the open risks (identified, assessed or in
   treatment) by residual level, those identified during the quarter, the accepted risks, the
   expired acceptances and the overdue reviews, then lists the five open risks with the highest
   residual score. Clicking a risk opens its form in the ERM plugin; **See the corporate risks**
   opens their list.
3. The figures are read with your rights in the ERM plugin: a profile that only sees its own risks
   sees only those, and the card does not appear without the read right on that plugin. GRC changes
   nothing in the ERM plugin.
4. The PDF shows the same card. A past quarter does not: no snapshot of the corporate risks is
   recorded.

### Step 111: Base a risk treatment plan on a project, a policy or a procedure (clauses 6.1.3 and 8.3)

Treating a risk is often a project (migrating authentication, encrypting laptops), a policy or an
operating procedure. Instead of copying their progress into a free action, link them to the plan:
the status of the action then follows the linked item.

1. Open the risk form (GRC > Risks > Risk register), treatment **Mitigate** or **Transfer**, then the
   **Risk treatment plan** block.
2. In **Type of item**, choose **GLPI project**, **Policy** or **Operating procedure**, then the item in
   the list (the projects offered are those of your entities, the texts those of the library that
   are not archived). The description is optional: the name of the item is used, and the planned
   end of a project becomes the due date.
3. The status follows the item: a started project is **In progress**, a finished one (100 % or a
   final state) is **Done**; a draft text is **In progress**, an approved one is **Done**, an archived
   one goes back to **Planned** (the text no longer treats the risk). An overdue review of the text
   is flagged on the row. These actions count like the others in the treatment effectiveness, the
   risk trajectory and the due date reminders; the PDF register summarises the plan of each risk.
4. On the form of the project, the policy or the procedure, the **Risks treated** tab lists the
   risks whose plan relies on it, in your entities only.

To change the linked item, delete the row and add a new one. A project or a text that is purged
leaves a free action, with its description and its last status.

### Step 112: Track the SentinelOne vulnerabilities in the fleet vulnerabilities (control A.8.8)

When the SentinelOne connector is configured (Setup > Plugins > GRC Manager, **Connectors** tab),
its application vulnerabilities follow the same cycle as those of the software watch. Without the
connector, nothing below appears.

1. In the connector card, set if needed the **minimum severity of the imported vulnerabilities**
   and the **request timeout** (20 seconds by default, up to 300 for a console that answers
   slowly).
2. After each SentinelOne reading (automatic action or reading on demand), open Assets > Fleet
   security > **Fleet vulnerabilities**. The **Detected on the computers (SentinelOne, Defender for Endpoint)** card gives
   one line per computer and CVE, with the affected applications, the CVSS score, the EPSS, the KEV
   badge and the first detection date.
3. The same CVE seen on the same computer by SentinelOne and by Wazuh, or also found by the software
   watch, stays on one line: the **Sources** column lists them all.
4. With the remediation deadline policy turned on, each line shows its deadline (on time, due soon,
   overdue). The **Priority** and **Overdue** filters of the page also apply to this card.
5. If the fix cannot be made in time, **Request a waiver** opens a waiver prefilled with the CVE;
   once approved, the deadline becomes its end date.
6. **Create a ticket** opens a remediation ticket linked to the computer, with the CVE, the
   applications, the sources and the deadline. One ticket per vulnerability: the button then
   becomes **Open the ticket**.
7. When SentinelOne no longer reports the vulnerability, the line is marked as fixed and leaves the
   list; the summary counts the fixes of the last 90 days. If it comes back, the line is reopened
   with its original first detection date.
8. **Several sites** (issue #1797): if each site has its own SentinelOne API key, click **Add a
   SentinelOne connection** in the connector card, once per site: site name, console address, API
   key, GLPI entity of the alerts whose computer is not found, then **Test the connection**. Each
   connection shows the date and status of its last reading; a failing connection does not stop the
   others. From two connections on, the card above offers a **SentinelOne site** filter.

### Step 113: Follow the awareness training and phishing of Mantra (clause 7.3, control A.6.3)

If your staff follow their awareness lessons and receive their phishing simulations in Mantra
(LibraCyber), GLPI can bring their results in, in read only.

1. Ask Mantra for a client ID and a client secret of its public API.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **Connection to Mantra** card, enter them,
   choose the entity of the trainings and campaigns created (only its users are matched), then
   **Save** and **Test the connection**. If the client ID gives access to several companies, the
   message lists them: enter the right one in **Company ID**.
3. For an automatic synchronization, turn the switch on and choose the **frequency** (once a day by
   default).
4. Open People and awareness > **Awareness (Mantra)** and click **Synchronize now**. Each lesson
   becomes an online training (scored out of 100, pass mark of Mantra), with the progress of each
   person; the phishing simulations become one campaign per month, with the rates of opening,
   clicking, data entered and reporting.
5. The **People to support** frame lists those who dropped off or have not started; the frame of the
   **Mantra addresses without GLPI user** shows the addresses to fix in GLPI.
6. On a user form, the **Awareness (Mantra)** tab shows their progress, their lessons and, with the
   right on the sensitive registers, their phishing simulation results.
7. The dashboard cards (training completion and pass rates, phishing trend, Mantra drop-offs) and
   the evidence of control A.6.3 count these data.

### Step 114: Filing risks in a taxonomy and setting the appetite by category (clause 6.1.2)

Risk acceptance criteria are not the same everywhere: management accepts more risk on an
innovation project than on regulatory compliance. The risk taxonomy organises the register as a
tree, so the appetite can be set at the right level.

1. **Build the tree**: Setup > Plugins > GRC Manager, **Risks** tab, **Risk taxonomy** block. The
   five built-in families (people, process, physical, third party, technical) are always there.
   Choose **New family (top level)** to add one (for example "Financial", code "FIN"), or
   **Under ...** to place a sub-category under a family or another sub-category (five levels at
   most). A category is renamed on its row; it can only be deleted when no risk, indicator or
   sub-category uses it.
2. **Set the appetite**: GRC > Risks > **Risk appetite and tolerance** (the **Manage the risk
   taxonomy** link goes back to the tree). Each row of the tree has its own appetite, tolerance and
   statement, approved by the person who saves them. Leave a sub-category empty to inherit: the page
   shows **Inherited from ...** and the level used. The last column counts the open risks of the
   row, by position.
3. **File a risk**: on its form, choose the **Sub-category** (the family follows automatically),
   then the **Velocity** (how quickly the risk would produce its effects) and the **Trend**
   (increasing, stable, decreasing). Once saved, the **Applicable appetite** field shows the category
   the setting comes from, with its levels.
4. **Monitor**: in the register, add the **Sub-category** and **Position against appetite** columns
   to filter the risks beyond tolerance; the dashboard cards "above appetite" and "above tolerance"
   follow the same rules.

### Step 115: Base risk assessment on loss history (requirement 6.1.2)

The loss event register keeps the facts: losses, near misses and gains, linked to the risks of the
register and to the GLPI tickets, problems, changes and security incidents. The last three years
suggest the likelihood and the impact of each risk.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Loss history criteria** card, give the upper
   limit of each impact level (for example Low up to 1,000, Medium up to 10,000, High up to
   100,000; Critical above). The annual frequency limits of the likelihood are proposed by default
   and can be changed in the same place.
2. Open Risk analyses > Financial losses > **Loss events** (or the tab of the same name on a risk
   form) and click **Add**: what happened, the kind (loss, near miss or
   gain), the date, the amount, the risk concerned and, optionally, the ticket, problem, change or
   security incident that documents it.
3. A solved or closed security incident appears in the **Closed security incidents to record**
   box: **Record** opens the form already filled in (title, date, risk, ticket and total of the
   costs entered on the incident), to check and save. The same button is in the incident's
   **Loss events** tab.
4. On a risk form, the **Loss events** tab compares the current assessment (residual when assessed)
   with the one the facts suggest: annual frequency of losses and near misses, largest loss compared
   with the economic impact criteria. A red box flags an underestimated risk; nothing is changed
   automatically.
5. The **Risks underestimated according to loss history** box of the page, and the dashboard card
   of the same name, list the risks to review.
6. The same tab gives the **annual loss expectancy** of the risk: number of actual losses per year
   over three years multiplied by the average loss per event (empty without a loss over the
   period). The column of the same name in the risk register can be sorted and filtered (for
   example ">10000"), and the **Annual loss expectancy by risk category** dashboard card totals it.

### Step 116: Review the accesses to Portainer and Kubernetes in a campaign

Container platforms have their own accounts and roles, outside the GLPI profiles. With the Docker
Inventory plugin (0.20.0 or later), they join the access review.

1. In the Docker Inventory plugin, run an import of the Portainer and Kubernetes connections, so
   that the reading is recent.
2. Open the Access and accounts section > **Access reviews**, then launch the campaign of the entity. The
   Portainer accounts and Kubernetes subjects of its entities are copied in the
   **Container platform accounts** tab, each with a suggestion: remove (GLPI user disabled) or
   examine (administrator, person without a GLPI user, access to all the environments, serious gap).
3. At the top of the tab, check the date of the last reading of each platform: a warning flags a
   reading older than 7 days at the launch.
4. For each access, click **Keep** or **Remove** (a comment is required to keep an account that the
   rules suggest removing). The plugin changes nothing on the platforms: follow the
   **Act on the platform** link to remove the access in Portainer or Kubernetes.
5. On the record of the controls A.5.18 and A.8.2, the **Review of the container platform accounts**
   frame sums up the last campaign (accounts reviewed, to review, to remove) as evidence.

### Step 117: Follow NIS2 in Portugal (Decree-Law 125/2025)

For an entity subject to the Portuguese Regime Jurídico da Cibersegurança (Decree-Law 125/2025 and
CNCS Regulation 756/2026), the plugin keeps a register of the 34 requirements of the law, with their
source articles, their QNRCS references and an indicative mapping to ISO 27001 Annex A. The
catalogue was proposed by the contributor spyki77.

1. In the plugin configuration, **Frameworks** tab, **European regulations** family: tick **NIS2**,
   then the **Portugal (DL 125/2025)** national implementation, and click **Save**.
2. Further down the same tab, **NIS2 Portugal – DL 125/2025** frame: choose the category of each GLPI
   entity concerned (essential or important entity, or relevant public entity of group A or B), then
   **Save**. The register of the entity is created; a sub-entity without a category follows its
   parent.
3. Open **Regulations > NIS2 Portugal requirements**: the summary by theme gives the implementation
   rate, the overdue items and the requirements without an owner.
4. Open a requirement: set its applicability (a justification is required when it is not fully
   applicable), its status, its owner and its due date, and attach the evidence in the
   **Documents** tab. The linked Annex A controls open from the form.
5. Export the register as CSV or PDF for the CNCS or an auditor. In **Regulations > Assessment by
   framework**, NIS2 Portugal has its own score, computed on these records.

Only the text published in the Diário da República is authentic; the links to the official texts
are on each record and on the card of the Reference frameworks page.

### Step 118: Look at the external posture of a supplier

Before entrusting data or a service to a supplier, you can see in one click what anyone can see of
it from the Internet, without asking it anything and without any intrusive test:

1. An administrator enables the feature in **Setup > Plugins > GRC Manager**, **Connectors** tab,
   **External posture of suppliers** block (it is disabled by default because it queries the DNS,
   port 443 and the public RDAP registry). The administrator also chooses how many domains the
   automatic task checks again at each run.
2. On the supplier form (**Management > Suppliers**), **Security** tab, the **External posture**
   block suggests its domain from its website. Enter a domain name only, for example `example.com`
   (no full address), then **Save** and **Check now**. The same block is in the **External
   posture** tab of each evaluation of the supplier.
3. The table shows SPF and DMARC (a supplier without an enforced DMARC policy can be spoofed by
   fake e-mails, such as fake invoices), the certificate of its website (trusted, expiry date,
   protocol), the expiry date of its domain and whether CAA is published. Each gap has a severity
   and an advice; carry the ones that matter into the questionnaire or the treatment plan of the
   supplier risk.
4. The automatic task checks the domains again every 30 days. On the form of controls A.5.19 to
   A.5.22, the evidence frame sums up how many suppliers were checked and which ones have a gap to
   fix.

### Step 119: Keep the register of AI systems (Regulation (EU) 2024/1689, ISO/IEC 42001)

The register lists the AI tools your teams use or that you provide, with what the European AI Act
expects depending on your role and on the risk category of each system.

1. In Setup > Plugins > GRC Manager, **Frameworks** tab, enable **AI Act** (or ISO/IEC 42001): the
   register appears in GRC > **Regulations** > **AI systems**.
2. Click **Add an AI system**. Fictitious example: "Online writing assistant", role **Deployer**,
   category **Minimal risk** with its justification (no decision about people), highest data level
   **Low** (confidential data not allowed), Communication department, status **Approved**.
3. Link the system to its supplier, its GLPI software or appliance, the processing activity of the
   GDPR record (its DPIA is shown at the top of the sheet) and the risk of the register; attach the
   evidence in the **Documents** tab.
4. With the AI Act framework enabled, the sheet lists the articles that apply, with a link to the
   official text on EUR-Lex.
5. When the review is due, a ticket is opened for the owner; then record the date of the last review
   on the sheet. The **AI systems by risk category** and **AI systems not approved** cards are added
   to the dashboard.

### Step 120: Track sub-processors and assess transfers outside the EEA (GDPR)

Personal data often leave the Union through the sub-processors of your suppliers. You need the
"Personal data protection" right of the profile.

1. Open a supplier (Management > Suppliers), tab **Security**, section **Sub-processors**, then
   **Add a sub-processor**: name, service, processing and storage countries, data concerned,
   authorisation set in the contract (general or specific), date the supplier informed you and your
   decision. For a chain, choose in **Engaged by** the sub-processor that itself uses this one.
2. A country outside the EEA without an adequacy decision is shown in orange, and the row carries
   the alert **Sub-processor outside the EEA without assessment** with the **Assess the transfer**
   button.
3. The assessment (GRC > Privacy (GDPR) > **Transfers outside the EEA**, or the tab of the same name
   on the processing activity) takes over the recipient and the country. Choose the transfer tool
   (for example the 2021 standard contractual clauses and their module), describe the laws of the
   country and the risk of access by its authorities, the supplementary measures (encryption with
   keys kept in the EEA...) and conclude. Without a review date, it is set one year after the
   assessment. Attach the signed clauses in the **Documents** tab; the **PDF report** button
   produces the file to show.
4. Fictitious example: "Email hosting: support sub-processor outside the EEA, standard contractual
   clauses, encrypted backups, conclusion: acceptable with supplementary measures, yearly review".
5. The **Points to handle** frame of the page lists the processing activities declaring a transfer
   outside the EU without assessment, the sub-processors to assess or examine, and the assessments
   without a legal basis, concluded not acceptable or due for review. The **Adequacy decisions**
   frame gives the list checked on the date shown, with a link to the official page of the European
   Commission: always confirm there before concluding.

### Step 121: One ticket per CVE, and check an announced CVE (control A.8.8)

By default, the automatic fleet vulnerability tickets group the CVEs of one software. A team that
handles each vulnerability on its own can choose one ticket per CVE, and check on demand whether
an announced CVE affects the fleet.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab. In **Fleet vulnerability tickets**, choose
   **Group tickets**: **Per software** (default) or **Per vulnerability (CVE)**, then save. The
   thresholds and the cap per run stay the same.
2. Per CVE, each CVE and software pair above the thresholds gets its ticket, for example
   "CVE-2099-10001 (CVSS 9.8, KEV): Exemple Demo Reader, 3 machine(s)", with only the machines
   affected by that CVE. A CVE already reported in the open ticket of its software gets no second
   ticket, and open tickets keep their followups when the grouping changes.
3. Open Technical security > **Fleet vulnerabilities**. In the **Check a CVE** card, enter up to 5
   identifiers, for example "CVE-2099-10001, CVE-2099-10002", then click **Check**.
4. For each CVE, the card shows the CVSS score, the EPSS, the KEV badge, the description and the
   patch links, then the fleet software affected with its versions and number of machines. If NVD
   enrichment is enabled and the record is missing, it is read at that moment.
5. On the line of a software, the number of the open ticket is shown if there is one (the ticket
   of the CVE, or the ticket of the software that already reports it). Otherwise, click
   **Create the ticket for this CVE**, even below the thresholds: the ticket links only your
   machines, and the automatic action then follows it like the others.
6. A CVE that the fleet check does not list yet has no button: the card then shows, for
   information, the assets that the inventory matching points to.
7. With no affected software or asset, the conclusion depends on the data (issue #1492). "None of
   your watched software is affected" (in green) only appears when affected versions are known for
   the CVE, in NVD or in the vendor record. Otherwise an orange message says "Known CVE, with no
   affected versions yet" or "CVE missing from the data": check again later or look at the vendor
   advisory. "0 CVE" does not mean "safe".

### Step 122: Import Lynis results and drop them in a watched folder (control A.8.9)

Lynis (CISOfy, free software) audits the configuration of a Linux or Unix machine. The configuration
compliance page reads its results like those of OpenSCAP (49):
it runs no scan and changes nothing on the machines.

1. On the machine, run `lynis audit system --quiet`. Lynis writes the report
   `/var/log/lynis-report.dat` and the log `/var/log/lynis.log`; either can be imported.
2. Open Technical security > **Configuration compliance**. In **Import scan results (OpenSCAP,
   Lynis)**, choose the file and click **Import**. A fictitious Lynis example file can be
   downloaded. The format is recognised from the content of the file.
3. Each Lynis warning becomes a high severity rule, each suggestion a low severity rule. The rate is
   the share of the executed tests without finding; the Lynis hardening index is shown as the score
   of the tool in the detail of the scan.
4. To import without the browser, open Setup > Plugins > GRC Manager, **Connectors** tab, block
   **Configuration compliance: watched folder**. Give a folder relative to the GLPI files folder
   (for example `_plugins/grcmanager/configscan`), tick **Import automatically every hour** and save:
   the `configscanimport` automatic action, disabled by default, is then enabled. You need the right
   to update the plugin and the GLPI setup.
5. Drop the files in this folder (scheduled copy from the machines, share...). Each file read is
   moved into `imported` or `rejected`. The **Import the folder now** button runs a pass at once.
   Results without a computer of the same name go to the root entity, to be matched on the page.
6. On the dashboard, add the card **Computers with a high severity configuration rule failed**: a
   click opens the list reduced to these computers.

CIS-CAT: the ARF reports of CIS-CAT Pro follow the standard SCAP format read by the page, but no
real CIS-CAT file was checked; the CSV and JSON exports of CIS-CAT are not read.

### Step 123: Availability measured by the monitoring and critical assets not monitored (A.8.16, A.5.30)

To show the auditor the real availability of your servers, GRC Manager reads the measure of your
monitoring tool instead of deducing it from serious problems only.

1. With **Zabbix**, add to each host to follow the **ICMP Ping** template (`icmpping` item) or an
   agent template (`agent.ping` item). Give the role of the token user the `item.get`, `trend.get`
   and `history.get` methods. Zabbix keeps hourly trends for one year by default: the measure
   covers the whole chosen period as soon as the items have existed long enough.
2. In Assets > **Asset security**, **Monitoring** group, **Monitoring (NMS)** tab, click **Read
   now**. The last reading says "Availability measured for N host(s)".
3. In the list of assets, the **Availability** column says where the figure comes from: **ICMP
   ping** or **Agent ping** (measured by Zabbix over the complete hours of the period), or
   **Estimated from problems** (share of time without a high-severity problem) for a host without
   these items. An asset followed by several hosts takes the lowest one. The hosts not matched with
   an asset also show their measured availability.
4. With a tool that does not provide this measure (ManageEngine OpManager, LibreNMS or Paessler PRTG today), the page says so
   and keeps the availability estimated from the problems.
5. Add the **Critical assets not monitored (NMS)** card to the dashboard: it leads to the
   monitoring page. In GRC > Dashboard > **Certification readiness**, the step of the statement of
   applicability shows the finding "Monitoring (NMS): N of M critical asset(s) not monitored".
6. The risk indicator "Open high-severity problems (NMS)" now only counts the problems of the
   matched assets of the perimeter: a host unknown to GLPI no longer distorts it.

### Step 124: Put a financial figure on the risks (requirements 6.1.2 and 6.1.3)

The probability x impact matrix does not say how much a risk can cost. The optional financial
estimate turns a risk into an estimated annual loss, before and after treatment, and compares the
cost of the treatment actions with the loss they avoid. It does not change the assessment of the
risk.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Financial estimate of the risks** box, tick
   **Enable the financial estimate of the risks** and check the currency (three-letter code, EUR by
   default). Amounts use the number format of GLPI.
2. Open a risk, **Financial estimate** tab. In the **Before treatment** column, give how many times
   a year the feared event can happen (0.5 = once every two years) and what it would cost each
   time: minimum, most likely and maximum loss. Only the frequency and the most likely loss are
   required.
3. In the **After treatment** column, give what changes once the treatment plan is done (often the
   frequency); an empty box keeps the value before treatment. Save.
4. The top box gives the **estimated annual loss** before and after treatment and the **loss
   avoided**. The **References** box shows, separately, the annual loss expectancy from the loss
   events actually recorded (step 115) and the financial impact rated in
   the business impact analysis of the threatened processes: if the actual losses exceed the
   estimate after treatment, review the estimate.
5. Under **Return on investment of the treatment actions**, give the cost of each action over its
   first year and the share of the reduction it brings (the shares of a risk add up to 100% at
   most). The plugin shows the loss avoided per year, the return on investment and the payback
   time of each action, then of the whole plan.
6. **How is it calculated?**, at the bottom of the tab: loss per event = (minimum + 4 x most likely
   + maximum) / 6 (three-point PERT estimate), annual loss = frequency x loss per event (split used
   by the FAIR method), return on investment = (loss avoided - cost) / cost (ENISA's ROSI).
7. The risk register has two sortable columns, **Estimated annual loss before treatment** and
   **after treatment**. The **Estimated annual exposure by risk category** dashboard cards (before
   and after treatment) and the last page of the risk register PDF total the open risks by
   category.

### Step 125: Answering the security questionnaires of your customers

Your customers send you security questionnaires that look alike. The library keeps one validated
answer per subject, linked to your controls, policies and evidence, and suggests it for each
question of a new questionnaire.

1. Open GRC > **Policies and procedures** > **Questionnaire answers**, then **Add an answer**.
   Fictitious example: subject "Encryption of data at rest", typical question "Is customer data
   encrypted at rest?", answer text, keywords "encryption, at rest, AES".
2. Link the answer to the controls of the SoA, the policies and the evidence that support it, then
   set its status to **Validated**: the person, the date and the next review are recorded. Changing
   the text creates a new version (**Versions** tab) that must be validated again.
3. Expired evidence (linked to the answer, or to a linked control or policy) is flagged on the
   sheet and in the **Answers to check** box: renew it before answering.
4. Click **Customer questionnaires**, then **Add a customer questionnaire**: name, type of customer
   (a supplier or an entity of GLPI) and dates.
5. In the **Questions** tab, import the file of the customer saved as CSV from your spreadsheet;
   check the columns found in the preview, then import. A new version of the file updates the
   questions without duplicates.
6. Click **Answer the questions**: for each question, the validated answers whose words match are
   suggested, best first. Choose one (its text is copied) or write your own, complete it if needed
   and save each page.
7. Click **Export the completed questionnaire (CSV)** and send the file to your customer. The sheet
   of the supplier or of the entity keeps the history of its questionnaires.

### Step 126: See your external attack surface without scanning anything

What the organisation publishes on the Internet is not always in the inventory: a forgotten test
site, an old application, a service opened by a contractor. TLS certificates are written in public
logs (certificate transparency): the published names can be found there, without contacting any of
your servers.

1. An administrator opens **Setup > Plugins > GRC Manager**, **Connectors** tab, **External attack
   surface** block. They enable the module (disabled by default; the tab only appears afterwards),
   then add the domains of the
   organisation, for example `example.org`, and enable the ones to search. Only the domain name is
   sent to the public service crt.sh.
2. In **Assets > Asset security**, **Backups and network** group, **External attack surface** tab,
   click **Search now** next to a domain. The public service is sometimes slow or unavailable: the
   message says so, try again later. The automatic task searches again every week, within the number
   of domains set.
3. Each name found has a badge: **Unknown to the inventory** (nothing in GLPI matches it),
   **Publication not declared** (the asset exists, but no "published on the Internet" flow in the
   network flow matrix), **Known and declared**, or **Reviewed**. The **In the inventory** column shows
   what was matched: computer, application, domain record, certificate, Traefik route of the Docker
   inventory, Uptime Kuma monitor.
4. For an unknown name, click **Declare the application** or **Declare the publication**, or mark it
   **as reviewed** with a reason (decommissioned site, test environment). Nothing is created or changed
   automatically.
5. Optional: if the team already has a **Shodan** export (`.json` or `.json.gz` file of the website
   or of the `shodan download` command) or a **Censys** export (JSON host records), import it at the
   bottom of the page. GLPI never queries these services. The exposed services are matched with the IP
   addresses of the inventory; an unknown address is reported. Importing the same file again updates
   the same lines.
6. On the record of controls A.5.9, A.8.20 and A.8.22, the evidence frame sums up the published names
   and those still unknown to the inventory.

### Step 127: Follow the security of your cloud accounts with Prowler or ScoutSuite

Prowler and ScoutSuite are two free tools that read the configuration of your AWS, Azure or Google
Cloud accounts and report what departs from good practice (CIS, ISO/IEC 27001). GRC Manager never
connects to your accounts: you run the tool yourself and import its report.

1. Run the tool with a read-only account, for example `prowler aws -M json-ocsf` (the
   `*.ocsf.json` file is in the `output` folder) or `scout aws` (the file
   `scoutsuite-report/scoutsuite-results/scoutsuite_results_*.js`).
2. Open **Assets > Asset security**, **Hardening** group, **Public cloud security** tab. In
   **Import a cloud report**, choose the file then **Import**. To try it without a cloud account,
   the **Download an example file** link gives a fictitious report.
3. The **Open findings by account and service** table shows where the gaps are. The severity
   badges go from Critical (red) to Information; each finding tells whether it is **New** in the
   last report or **Still present**.
4. In **Cloud accounts**, link each account to its supplier from the register (the plugin
   suggests one from the name: check it) then **Link**. The supplier form, **Security** tab, then
   shows the open findings of its accounts.
5. Click a finding to see the detail, the remediation advised by the tool and its references.
   **Propose a non-conformity** or **Propose a treatment action** (on a chosen risk) creates the
   record, which you complete with an owner and a due date.
6. Once fixed, run the tool again and import the new report: the findings that are gone are
   marked **Fixed**. Controls A.5.23 and A.8.9 show these results as evidence.

### Step 128: Fewer false positives: Debian and Ubuntu fixes, CVE records (control A.8.8)

NVD describes vulnerabilities by the original version number of the software. Two public sources
refine its results: the fixes of the Debian and Ubuntu distributions, and the CVE records published
by the organization that assigned the CVE (CNA). NVD enrichment must be enabled, and you need the
"Sensitive registers" right of the plugin.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Sources that refine the fleet
   vulnerabilities** block. Both switches are on by default. Nothing from the inventory is sent:
   the records are downloaded, then compared on the GLPI server.
2. The "parkvulnerabilitysync" automatic action reads, for each CVE already found in the fleet, the
   version fixed by Debian (Debian 12, 13...) and by Ubuntu (22.04, 24.04...). Versions are compared
   as dpkg does: `3.0.15-1~deb12u1` is newer than `3.0.14-1~deb12u2`.
3. Open Assets > Asset security > **Fleet vulnerabilities**. A CVE fixed by the package installed
   on every machine concerned is no longer counted: it appears in the **Set aside: fixed by the
   Linux distribution** frame, with the reason, for instance "Fixed by Debian 12 in
   3.0.15-1~deb12u1". If a single machine runs another system, or if the distribution has not
   published a fix yet, the CVE is still reported.
4. For 7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk and
   curl, a CVE that NVD has not analyzed yet is read from the CVE record (affected versions given by
   the CNA, or by CISA). It carries the **CVE record** badge, which opens the record on cve.org. A
   version written as free text ("2.6.9 and earlier") is never interpreted: the CVE is then not
   reported on that basis.

### Step 129: Describe the business data your processes use

A business process needs applications and servers, but above all **data**: the customer file,
payroll, manufacturing drawings. GRC Manager describes them separately, so that you find them in
the BIA, in the IT system map and in the risk analysis without mixing them up with a server.

1. Open **Assistance > Crisis and continuity**, **Business impact analysis** tab, then
   **Business data** and **Add**. Give a name (for example "Customer file"), an owner, the confidentiality, integrity and availability, and the
   **RPO**: the maximum acceptable data loss. State whether the data contains personal data.
2. **Business processes** tab of the data: choose each process that uses it and its usage
   (**Creates it**, **Updates it** or **Reads it**). You can do the same from the process,
   **Business data** tab. A process that creates or updates the data sets its RPO: a gap is shown
   if the RPO of the data is looser.
3. **Storage and processing** tab: add the application, database, server or supplier that stores
   it (**Stores it**) or processes it (**Processes it**). An item that stores the data without
   being able to restore it recently enough (its RPO, on its **C/I/A classification** tab) is
   flagged in orange.
4. **IT system map** tab of the data, or **IT system map** page: the data has its own **Business
   data** layer, between the applications and the processes. Start from a data to see the
   processes that use it, or from what stores it.
5. In the **risk register**, open a risk (for example "Theft of the customer file") and choose the
   data in **Linked business data**. The risk appears in the **Risks** tab of the data.
6. A data that contains personal data is used by a processing activity of the **record of
   processing activities** (GDPR): open the **Uses (EBIOS RM, processing activities)** tab of the data,
   **Record of processing activities** section, and choose the processing activity, then **Link**. The link also shows on the processing activity,
   in its **Business data** list, where you can choose it the same way. If the data is not marked
   **Contains personal data** yet, the tab says so and offers to mark it in one click.
7. In an **EBIOS RM study** (**Risk analyses > EBIOS RM studies**), **Workshop 1: security
   baseline** tab, each business value has a **Business data** part: choose the data it covers,
   then **Link**. The **Uses (EBIOS RM, processing activities)** tab of the data then lists,
   in its **EBIOS RM studies** section, the studies and business values that cite it. The PDF
   report of the study (button of workshop 1) cites, for each business value, its business data
   with their C/I/A classification and whether they hold personal data; data the reader cannot
   open is only counted.

### Step 130: Read Graylog, Elastic / OpenSearch and Splunk without a CSV file

Follow-up of 48: instead of exporting the list of hosts of each
log platform, GLPI can read it itself, read-only and only when you click.

1. In Setup > Plugins > GRC Manager, **Connectors** tab, block **Read the log platforms directly**,
   fill in for each platform you use the address of the server (name or IP address, then the port)
   and the secret: Graylog access token, Elastic API key or OpenSearch account and password, Splunk
   authentication token. Give this account only the right to search the logs. The secret is
   encrypted and never displayed again.
2. For Elastic or OpenSearch, enter the indices (for example `logs-*,filebeat-*`) and the host field
   (`host.name` by default); for Splunk, the indices read by the search `| metadata type=hosts`.
   Click **Test the connection**: the message gives the number of hosts seen, nothing is saved.
3. Open Assets > Fleet security > **Logging coverage**. In **Log sources**, click **Read now from
   Graylog** (or the platform you want). The result replaces the import of this platform in the
   current entity, with the **Read by API** badge. A reading that fails replaces nothing: the
   previous import stays and the page shows the error.
4. A host known without a date (active Wazuh agent when the Wazuh plugin does not give the last
   contact, export without a date column) is counted as sending logs, with the **Date unknown**
   badge.
5. The dashboard offers the card **Critical assets without logging**, and the certification
   readiness flags the critical assets that do not send their logs and the platforms whose retention
   is shorter than the policy.

### Step 131: Status of the installed versions: up to date, to update, action required (control A.8.8)

Each installed version of a watched software is compared with a reference version, with the reason
for its status on each line. You need the plugin's "Sensitive registers" right.

1. Open Setup > Plugins > GRC Manager, **Fleet** tab, **Status of the installed versions** block.
   The vendor versions switch is on by default; it is used when NVD enrichment is enabled. The
   **deployment delay** is 7 days (from 0 to 90).
2. Once a day, the "parkvulnerabilitysync" automatic action reads the stable Chrome version rolled
   out to all users (Google VersionHistory API) and the stable Edge version (Microsoft update list),
   for Windows, macOS and Linux. An unexpected answer, or a list whose last release is more than
   45 days old, is ignored: the block says so next to the date of the last reading. Nothing from the
   inventory is sent.
3. Open Assets > Asset security > **Fleet vulnerabilities**, **Status of the installed versions**
   frame. The **Why** column explains each status:
   - Chrome or Edge older than the version published for the platform of the machines: "to update"
     until the end of the delay, then "action required";
   - no delay when an exploited vulnerability (CISA KEV) or a vulnerability scored 7 or more (CVSS)
     affects this exact version: "action required" at once;
   - other software: compared with the most recent version found in GLPI. An older version is "to
     update", never "action required", because this reference does not tell whether the vendor
     published a fix;
   - "unknown" when there is no reference, or when the version number cannot be compared (for
     instance a Debian package `1:2.3-1~deb12u1`).

### Step 132: Ansible inventory of the computers to update (control A.8.8)

To move on to the fix, the fleet vulnerabilities page gives the list of the computers to update as
an Ansible inventory. You need the right to read computers.

1. Open Assets > Asset security > **Fleet vulnerabilities**, **Status of the installed versions**
   frame. The **Ansible inventory** button appears when at least one version is "to update" or has
   an "action required".
2. The downloaded file follows the INI format of the Ansible documentation: one section per
   software, for instance `[grc_update_google_chrome_12]`, with one computer per line, then the
   `[grc_updates:children]` parent group.
3. Only the GLPI name of the computer is written, without address or variable. A computer whose
   name is not a valid host name (space, accent, underscore) is left out: fix its name in GLPI so
   that it appears.
4. The export follows your entities and is written to the plugin audit log.
5. Example: `ansible-playbook -i inventaire-ansible-mises-a-jour.ini -l grc_update_google_chrome_12
   update.yml`.

### Step 133: Accredit an information system (RGS, PSSIE)

Security accreditation is the decision, taken by a manager (the accreditation authority), to put a
system into service knowing its residual risks. The dossier reuses what you have already entered:
EBIOS RM study, risks, controls and waivers.

1. Open the appliance in Management > Appliances, **Accreditation** tab, then **New accreditation
   dossier**. Fictitious example: "Accreditation of the online services portal", **RGS**
   framework, scope described (users, hosting, interconnections).
2. Choose the EBIOS RM study of the system and, if needed, the business process it supports and
   other risks of the register; add the waivers that concern it. Set the dossier owner and the
   accreditation authority (for example the managing director).
3. Check the **Contents of the dossier** tab (risks, Annex A controls, accepted residual risks,
   waivers) and download the dossier as a PDF.
4. In the **Decision** tab, click **Submit the dossier**: the PDF is frozen in the Documents tab
   with its SHA-256 fingerprint.
5. The authority opens the dossier with their own account, **Decision** tab, and signs: accredited
   for 36 months, for example, with their reservations. A decision signed on paper can also be
   recorded, once the signed document is attached.
6. The list GRC > **Regulations** > **Security accreditations** shows the systems accredited,
   awaiting a decision, expiring soon and expired; a renewal ticket is opened before the expiry date
   (delay set in Setup > Plugins > GRC Manager, **Controls, audits and evidence** tab).

### Step 134: Share a trust center page with your customers (clause 4.2, A.5.14)

Your customers often ask the same questions: are you certified, which controls do you apply, can we
read your policy? The trust center answers them on a page served by GLPI, with only what you choose
to show. It stays disabled until an administrator opens it.

1. An administrator opens **Setup > Plugins > GRC Manager**, **General** tab, **Trust center**
   block: they tick **Serve the trust center page**, enter the **public address of GLPI** (the one
   your customers reach), the **name shown on the page** (for example the name of your
   organisation) and the default validity of access links, then save.
2. Open **GRC > ISMS organisation > Trust center**. In **Add an element**, add a certificate (body,
   end of validity, file), the summary of the statement of applicability, an approved policy, a
   validated answer of the questionnaire library or a document.
3. Each element is added **not published** and **reserved under NDA**. Choose **Make public** only
   for what anyone may read, then click **Publish**.
4. Open the address shown at the top of the page in a private browsing window: you see the page as a
   visitor does. Reserved elements are only named there.
5. When a customer has signed a non-disclosure agreement, create an **access link** for them
   (recipient, reference of the agreement, validity) and copy the link at once: it is shown only
   once. With this link, they open and download the reserved elements of your entity.
6. Revoke the link when it is no longer needed. The **Consultations with an access link** table
   shows who opened the page and downloaded what; the security audit log also keeps the IP address.

A policy that is no longer approved, an answer retired from the library or an expired certificate
disappears from the page by itself: there is nothing to remove by hand.

### Step 135: Follow the NIS2 Implementing Regulation (EU) 2024/2690

A hosting provider, a managed service provider, a cloud, data centre, DNS or trust service provider
is subject, in addition to the NIS2 directive, to Implementing Regulation (EU) 2024/2690: it details
the measures of Article 21 theme by theme and sets the thresholds of a significant incident. This
framework is disabled by default.

1. In **Setup > Plugins > GRC Manager**, **Frameworks** tab, open the **European regulations**
   family, tick **NIS2 – règlement d’exécution (UE) 2024/2690**, then click **Save**.
2. Open the **Reference frameworks** page (controls section): a card lists the 49 points of the
   annex, grouped by its 13 themes, with their official title, a summary and the matching NIS2
   article. Each linked Annex A control is followed, in brackets, by the point of the annex that
   justifies it (for example `A.8.5 (11.7.1)`). The **Filter** field finds a point (`6.10`,
   `11.7`...).
3. On an Annex A control, a "2024/2690 11.7" badge shows the points it covers; the framework rate
   appears in the **Assessment by framework** and in the dashboard.
4. On a security incident, **Regulatory notifications** box, expand **Is it a significant
   incident?**: the criteria of Articles 3 to 14 (common thresholds, recurring incidents, then by
   type of entity) help decide whether to tick **Subject to NIS2**. Nothing is computed
   automatically.

To hide the framework, untick it in the same place: its card, badges, rate and incident criteria
disappear. The mapping to Annex A is indicative and made by the project: review it with your
auditor. Only the version published in the Official Journal is authentic.

### Step 136: Simulate the annual losses (Monte Carlo method, clauses 6.1.2 and 6.1.3)

The annual loss expectancy is an average: it does not tell what a bad year would cost. The simulation
draws thousands of possible years from the financial estimate of the risks (step
124) or, failing that, from their real losses of the last three
years (step 115).

1. Optional: in Setup > Plugins > GRC Manager, **Risks** tab, **Monte Carlo simulation of the losses**
   box, set the number of **simulated years** (10,000 by default) and the **seed of the random
   draws**. The same seed gives the same figures again for the same data.
2. Open GRC & Compliance > **Risk analyses** > **Financial losses** > **Loss simulation**. The **How does the simulation work?** box
   sums up the method in plain words.
3. Click **Run the simulation** (you need the right to modify the risk register). It takes a few
   seconds; the result is kept and the page then shows it without computing again. A banner tells
   when risks or losses have changed since: run it again.
4. The **All the simulated risks** box gives, before and after treatment, the average year, one year
   in two (P50), a bad year (P90, one in ten), a very bad one (P95) and an extreme year (P99), and the
   reduction brought by the treatment plans.
5. The **loss exceedance curve** reads: a point (X, Y) means that the loss of the year exceeds X with
   a probability of Y %. The list above it shows the curve of a single risk.
6. The **By risk** table gives where the data of each risk come from (financial estimate or loss
   history), its frequency, and its losses before and after treatment. A risk without values after
   treatment keeps its loss: fill in the **After treatment** column of its financial estimate.

### Step 137: Describe the VPN and their cryptography in the network flow matrix

Follow-up of 17: the network flow matrix also describes the
VPN (site-to-site tunnels, tunnels to a partner, remote access of mobile users) and compares their
algorithms with a cryptography policy.

1. An administrator checks the policy in Setup > Plugins > GRC Manager, **Fleet** tab, block **VPN
   cryptography policy**. The default values follow the public ANSSI recommendations for IPsec and
   TLS (links in the block): AES-128 or AES-256, SHA-2, Diffie-Hellman groups of at least 2048 bits
   or elliptic curves of at least 256 bits, IKEv2, TLS 1.2 and 1.3, phase 2 keys renewed every hour.
   Adapt them if needed; **Restore the ANSSI values** puts them back.
2. Open Assets > Asset security > **Network flow matrix** and create a flow of type **Remote access
   VPN**: population (GLPI group), authentication, and **Multi-factor authentication (MFA)** set to
   **Yes** when a second factor is required from every user.
3. On the form of a tunnel or of a remote access VPN, fill in the **VPN** block: technology, IKE
   version, encryption, integrity, Diffie-Hellman groups, PFS and lifetimes for IPsec; TLS versions
   and cipher suites for OpenVPN and SSL VPN. WireGuard has no parameter to choose.
4. An imported pfSense backup fills in these parameters for each IPsec tunnel and creates a remote
   access VPN for the mobile clients; MFA remains to be declared on the form.
5. The gaps appear in the **Checks** column: **User VPN without MFA**, **Shared key on a remote access
   VPN**, **Weak or obsolete VPN algorithm**, **VPN parameter outside the cryptography policy**,
   **IKEv1 aggressive mode**, **No perfect forward secrecy (PFS)**, **VPN key lifetime too long**.
   Nothing is changed on the equipment: fix the configuration, then the form.
6. The form of controls A.8.24 and A.8.21 (GRC > Security controls (SoA)) shows the **VPN cryptography**
   frame, evidence to show the auditor.

### Step 138: Give a randomly drawn quiz and repeat a training every year (clauses 7.2, 7.3, A.6.3)

Security awareness must be followed and renewed. A question bank gives each participant their own
quiz, and a programme by cycles creates the obligation again every year while keeping the record of
the previous years.

1. Open **GRC > People and awareness > Trainings** and the form of your main training (for example
   "Security awareness"). Add the people concerned as participants on the main tab.
2. **Question bank** tab: in **Add a question**, write the question, an optional theme
   ("Passwords", "Phishing"...), the proposed answers, one per line, and the number of the right
   answer. Add more questions than you want per participant.
3. In **Draw of the questions**, set the number of **questions per participant** and tick **Spread
   the questions across the themes** if everyone must be asked about every theme.
4. **Sessions** tab, **Programme and cycles** block: set **Repeat every (months)** (12 for once a
   year, 0 for a single programme) and the **time to do it**. Leave the reminders empty to use the
   default values, set by an administrator in **Setup > Plugins > GRC Manager**, **People and
   policies** tab.
5. Click **Open the first cycle**: a session "… - cycle 1" is created with the participants, pending,
   and a due date.
6. Each participant opens **Preferences > My trainings**, clicks **Start the quiz**, answers and
   sends the answers. Two people rarely get the same questions; reloading the page keeps theirs.
   Their score and result appear at once on the session.
7. For the next cycles to open by themselves and the late participants to be reminded, an
   administrator enables the automatic action **trainingcycle** (Setup > Automatic actions).
   Otherwise, click **Open the next cycle now** when the time comes.

The **history of the cycles** shows for each year the progress, the pass rate and the reminders
sent: it is the evidence the auditor expects.

### Step 139: Share the SoA with another GRC tool (OSCAL export, clause 7.5)

OSCAL is the open exchange format published by NIST: other GRC, audit or certification tools can
read it. The plugin exports its control catalogue, your Statement of Applicability and the results of
your effectiveness tests in OSCAL.

1. Open **GRC > Security controls (SoA)**. At the top of the list of controls, click **Export to
   OSCAL** and choose the file you need:
   - **Control catalogue**: the Annex A controls and those of the enabled frameworks, with their codes
     and titles (never the text of the standards);
   - **Selected controls**: the applicable controls of your SoA (OSCAL profile);
   - **Statement of Applicability**: for each control, its applicability, justification,
     implementation status, reasons for selection and exclusion details (OSCAL system security plan).
2. The same button is on the **SoA scoping** tab.
3. Open the **Effectiveness tests** tab and click **Export to OSCAL** > **Effectiveness test
   results**: one observation per test and one finding per tested control, based on its latest test.

The files cover the SoA of the active entity. For another tool to link the three SoA files, keep them
together in the same folder without renaming them. Each export is recorded in the audit log.

### Step 140: Application protocols, encryption and sites of the flows

Follow-up of 137: each flow states its application protocol, whether
it is encrypted and between which sites it travels.

1. Open Assets > Asset security > **Network flow matrix**, then a flow. The **Application protocol
   and sites** block suggests the protocol from the port (443: HTTPS, 23: Telnet...); leave it empty
   to keep this suggestion or choose another protocol.
2. **Encryption**: when empty, it is deduced from the protocol when this one always encrypts (HTTPS,
   SSH) or never does (HTTP, Telnet). For a protocol whose encryption is an option (LDAP, SMTP,
   databases), choose **Encrypted** or **Not encrypted**: otherwise no check applies.
3. **Source site** and **Destination site**: GLPI locations. When empty, they are the locations of
   the assets linked to the flow. Two different sites show the **Inter-site flow** badge.
4. Gaps appear in the **Checks** column: **Unencrypted protocol exposed on the Internet** and
   **Unencrypted administration protocol**. Replace the protocol (HTTPS, SSH, SNMPv3...) then update
   the flow.
5. **Zone matrix** button, **Site × site (GLPI location)** grouping: the matrix places each flow by
   site; the site filter keeps only the flows touching this site or its sub-locations. Click a cell
   to list its flows and see the inter-site flows.
6. Import: a CSV may carry the app_protocol, encrypted, source_site and destination_site columns; a
   pfSense backup also creates a flow for each enabled OpenVPN server, with its algorithms (the
   minimum TLS version remains to be filled in on the flow).

### Step 141: Link AI threats (MITRE ATLAS) to your risks

MITRE ATLAS lists the tactics and techniques used against artificial intelligence systems (prompt
injection, training data poisoning, model theft...) and the mitigations that counter them. The
catalog is disabled by default.

1. In **Setup > Plugins > GRC Manager**, **Frameworks** tab, open the **Control catalogs** family,
   tick **MITRE ATLAS** and save.
2. Open **GRC > Risks > Catalog of typical risks** and choose the **AI threats (MITRE ATLAS)** view.
   Expand a tactic, then a technique: its description, platforms, maturity according to MITRE and
   mitigations are shown. The **Filter** field finds a technique by identifier or keyword
   (`AML.T0051`, `prompt`...). The table at the bottom gives, for each mitigation, the matching Annex
   A controls, with the reason.
3. On a risk that concerns an AI system, **MITRE ATLAS** tab, pick a technique from the list (or
   type its identifier), add a comment if needed, then click **Link**. The tab shows the mitigations
   published by MITRE and, at the bottom, the suggested Annex A controls: a click opens them in
   **Security controls (SoA)**, a tick marks those already linked to the risk.

Techniques and mitigations come unchanged from the official MITRE data (Apache 2.0 licence, version
and date at the bottom of the page). The correspondence with Annex A is indicative, proposed by the
project: review it against your context. Unticking the catalog hides it everywhere without deleting
the links.

### Step 142: Have the rating changes of the risks validated (requirements 6.1.2 and 8.2)

A rating changed without control distorts the register and the appetite. The optional validation of
the rating sends every change to the probability or the impact of an existing risk (initial or
residual) to one or more validators before it is applied, and keeps the full history.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Validation of rating changes** box, tick
   **Enable the validation of rating changes**, choose the **Number of steps** (1 to 5), then the
   **Validating group** of each step (for example the risk committee, then management). Save. The
   members of these groups need to be able to read the risk register.
2. Open a risk and change its probability or its impact. The **Reason for the rating change** field,
   under the rating, explains the change to the validators. Save: the other fields are saved at
   once, the rating stays the one in force and a message says the change awaits validation. The
   same goes for a mass update, the CSV import of the register or the GLPI API; the rating of a new
   risk is not concerned.
3. The members of the group of the first step find it in **GRC > My space** ("Risk rating change to
   validate") and receive a notification. The **Rating validation** tab of the risk shows the rating
   before and after, the resulting risk levels and the progress of the steps.
4. The validator clicks **Approve this step**, or **Reject the change** with a reason (required).
   The person who made the request can never validate it, nor can the same person validate two
   steps. A rejection closes the request without changing anything; the approval of the last step
   applies the rating (level recalculated, appetite checked, GLPI history kept).
5. While a request is pending, no other rating change of the risk is accepted; its author, or a
   person who can modify the risk, can **withdraw** it.
6. The history in the tab keeps, for each request, who made it and when, the rating before and
   after, the reason and the decision of each step (who, when, comment). The audit log of the plugin
   also records the requests and the decisions. Disabling the validation cancels the requests still
   pending.

### Step 143: Have a rating validated while a validator is absent

When the only validator of a step is on leave, rating changes are not blocked: his substitute
decides on his behalf, with the same mechanism as the other delegable decisions.

1. The administrator opens the GRC Manager **Setup**, **People** tab, and in the **Delegation during
   an absence** box ticks **Risk rating validation**, then clicks **Save**.
2. Before leaving, the validator opens his **Preferences** in GLPI, **Authorized substitutes** tab,
   chooses his substitute and fills in the **Substitution start date** and the **Substitution end
   date**.
3. During the absence, the substitute is notified like the validators of the step and finds the
   request in **GRC > My space**, marked **On behalf of ...**. In the **Rating validation** tab of
   the risk, he approves the step or rejects it with a reason.

Fictitious example: Vera Valideuse, the only member of the risk committee, is away from 1 to
15 August; Simon Suppleant approves in her place the higher probability of the air conditioning
failure. The history of the request shows "Simon Suppleant on behalf of Vera Valideuse".

The person who made the request never validates it, not even as a substitute or on behalf of an
absent person, and the same person never decides two steps, in his own name or by delegation. Each
decision of the substitute also appears in the **Delegated decisions** page and in the audit log of
the plugin.

### Step 144: Importing an OSCAL catalog as a custom framework

A framework published in the OSCAL format (NIST catalog, version 1.2.3, in JSON, XML or YAML) is imported directly,
without going through a spreadsheet: group, customer or sector requirements, or a catalog exported by
another instance of the plugin.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Create or import a custom framework**
   block.
2. Choose the `.json`, `.xml` or `.yaml` file in **CSV or OSCAL file**: the format is recognised
   from the content. The name and version can stay empty: they are taken from the catalog. Click
   **Analyse the file**.
3. The file is first checked against the official NIST schema (XSD schema for XML, JSON schema for
   JSON and YAML): a non-compliant catalog is refused, with the deviations found, and nothing is
   saved. An XML file declaring a DOCTYPE or entities is refused. Otherwise the preview lists the requirements: each
   group gives the theme, each control a requirement (its label or identifier as code, its title, its
   statement as description, its links to Annex A controls).
4. Click **Confirm the import**. The framework is then used like one imported from a CSV file; the
   import is recorded in the audit log.

For a new version of the catalog, click **New version** next to the framework: requirements are
matched by code and updated without duplicates, and those that disappeared are marked as removed with
their status kept. To keep only part of the controls (OSCAL profile, baseline), see
148.

### Step 145: Importing a CISO Assistant library as a custom framework

The open source tool CISO Assistant publishes several hundred framework libraries in YAML (CyFun,
BSI C5, IEC 62443, CMMC, Essential Eight, NIST CSF...). A file you have obtained yourself is
imported without conversion. The plugin downloads and ships no library.

1. Get the `.yaml` file of the framework from the public CISO Assistant repository
   (https://github.com/intuitem/ciso-assistant-community/tree/main/backend/library/libraries) and
   read its licence (`copyright` field at the top of the file). Some libraries reproduce the text of
   protected standards (ISO, IEC...): you must be entitled to use that content.
2. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Create or import a custom
   framework** block. Choose the file in **CSV, OSCAL or CISO Assistant file** (5 MB at most). The
   name and version can stay empty: they are taken from the library.
3. Optional: in **CISO Assistant mapping to ISO/IEC 27001:2022**, add the mapping file of the same
   library to ISO 27001:2022 (for example `mapping-nist-csf-2.0-to-iso27001-2022.yaml`): the
   requirements are linked to Annex A controls, which gives their compliance rate.
4. Click **Analyse the file**. The preview shows the provider, the publication date, the **licence
   and copyright** of the library, the number of sections used as themes and what is not imported
   for lack of an equivalent (risk matrices, threats, reference controls, implementation groups,
   questions). Each assessable node becomes a requirement: its reference as code, its name and its
   description, in your language when the library translates it.
5. Click **Confirm the import**. The licence stays displayed on the framework page.

For a new version of the library, click **New version** next to the framework: requirements are
matched by code, without duplicates. A CISO Assistant mapping between two frameworks of the plugin
is imported in the **Correspondences between frameworks** block
(182).

### Step 146: Ask questions with several right answers and read the statistics per question (A.6.3)

An auditor expects evidence that awareness is **effective**, not only attended. The statistics per
question show what is understood and what must be explained again.

1. In the question bank of your training (step 138), add
   a question with several right answers, for example "Which signs should alert you in an email?".
   In **Numbers of the right answers**, type the numbers separated by commas, for example `1, 3`.
   The question gets the **Several right answers** badge.
2. The participant sees check boxes instead of radio buttons, with the rule: the question counts as
   right only with **all the right answers and no wrong one** (no partial points).
3. Once quizzes have been sent, click **Statistics per question** above the list of questions, or
   **Statistics of this question** under a question.
4. Filter if needed by **sending period**, **entity** or **session or cycle** (for example this
   year's cycle), then click **Filter**.
5. Read the badge of each question: **Well understood** (80 % and more), **To reinforce** (50 to
   79 %), **Misunderstood** (under 50 %) or **Never asked**. The **Most chosen wrong answers** column
   shows the usual confusions, to cover again in the training material.
6. Click **Export CSV** to attach the table to your management review or audit file.

Only totals are shown: no name and no individual answer. The results of each person stay on the
participants tab of each session.

### Step 147: Adapting a policy to the enabled frameworks and connectors

A single policy text can hold paragraphs that only apply in some cases: the NIS2 notification
deadlines when the NIS2 framework is enabled, the automatic reading of backup results when the Veeam
connector is configured, and so on.

1. Open a policy (**GRC > Policies and procedures > Security policies**), then select the paragraph concerned in the
   **Description**.
2. Below the description, in **Conditional block**, choose the framework or the connector (its
   current state is shown in brackets) and whether the block is shown when it is enabled or when it is
   not. Click **Insert a conditional block**, then save.
3. The **Preview of the conditional blocks** frame lists each block with its result (shown, hidden)
   and the reason; **Text as readers will see it** shows the rendered text, the one of the PDF
   submitted for approval and of the **My policies** tab.

Once the policy is approved, its rendered text is frozen: if a framework or a connector changes
afterwards, readers still receive the approved text and the policy shows "Rendered text changed since
approval". Then prepare a new version and have it approved. The policy templates (**GRC > Policies and procedures >
Policy templates**) list their conditional paragraphs on each card.

**Modules and entities.** The **Conditional block** list also offers the GRC modules (trust center,
policy approval workflow, and so on) and the entities. For an entity, tick **Include its
sub-entities** if the paragraph also applies to them. A single policy, placed in the root entity
and visible from the sub-entities, can thus hold the rules of each site: every reader receives, in
**My policies**, the text of their active entity.

**Live preview.** The preview is updated as you type, without saving (the **Text not saved yet**
badge reminds you). Choose in **Preview for the entity** the entity whose text you want to see. In
the PDF submitted for approval, each paragraph reserved to an entity is framed and named, and the
footer of the document gives the number of blocks hidden by their condition.

### Step 148: Apply an OSCAL profile (baseline) to an imported framework

An OSCAL profile says which controls of a catalog are kept and how their parameters are set: for
example the LOW, MODERATE and HIGH baselines that NIST publishes for the SP 800-53 catalog. It applies
to a framework already imported from its catalog (144).

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Apply an OSCAL profile** block.
2. Choose the framework and the profile file (`.json`, `.xml` or `.yaml`), then click **Analyse the
   profile**. The profile is first checked against the official NIST schema: a non-compliant profile
   is refused and nothing is saved.
   If the profile imports other profiles (a baseline tailored from a NIST baseline, for example),
   select them together in the same field: they are recognised by their file name, even when published
   in another of the three formats. No address cited by the profile is opened; the catalog is the
   chosen framework. A profile that imports itself is refused.
3. The preview shows, for each requirement, whether it is **selected** or **excluded**, the proposed
   status and the parameters set by the profile. An excluded requirement not yet assessed is proposed
   as "Not applicable", with the **Justification to write** badge. A requirement already assessed keeps
   its status, and a justification already written is never replaced. Profile controls missing from
   the framework and text changes of the profile are listed as ignored. Under the badges, **Imports of
   the profile** shows what each import refers to: a profile sent, or the catalog (the chosen
   framework).
4. Click **Apply the profile**. The operation is recorded in the audit log.

On the framework page (**Regulations**), the applied profile is shown under the title, each
requirement has its **Selected by the profile** or **Excluded by the profile** badge and the parameters
set. Write the justification of the exclusions in the **Comment** column, as in a Statement of
Applicability: the auditor finds there why each control was left out.

### Step 149: Read the workstation compliance in Intune and Defender for Endpoint (controls A.8.1, A.8.7, A.8.8)

The plugin reads, **in read only**, the devices managed by Microsoft Intune (compliance with your
policies, encryption, last synchronisation) and the machines of Microsoft Defender for Endpoint
(sensor state, exposure level, vulnerabilities), and matches them with the GLPI computers. Nothing is
ever started or changed in Intune or Defender.

1. Use the Microsoft Entra ID application already declared for the MFA coverage (see
   94 for where the screens are) or create one in the Entra
   admin center (**App registrations**).
2. In **API permissions**, add the Microsoft Graph application permission
   **DeviceManagementManagedDevices.Read.All** for Intune; for Defender, **APIs my organization uses >
   WindowsDefenderATP**, application permissions **Machine.Read.All** and **Vulnerability.Read.All**.
   Grant admin consent. Intune requires an active Intune licence for the tenant; the vulnerabilities,
   Defender for Endpoint Plan 2.
3. In Setup > Plugins > GRC Manager, **Connectors** tab, **Microsoft Entra ID and Microsoft Graph**
   block, tick **Read Microsoft Intune** and/or **Read Microsoft Defender for Endpoint**, then **Save**
   and **Test the connection**: the prerequisites table shows, for each reading, whether the permission
   or the licence is missing.
4. Open **Assets > Asset security**, **Hardening** group, **Workstation compliance** tab, and click
   **Read now**. The tab only appears once a reading is ticked.
5. The **Workstations to deal with** frame lists the workstations not compliant, not encrypted, not
   synchronised for more than 30 days, highly exposed, with a critical vulnerability or an inactive
   sensor. The **GLPI computers missing from Intune / Defender** frames list the unmanaged computers:
   put the servers that do not need them in a status excluded from the compliance audit.
6. On a computer, the **Security 360°** view shows its Intune and Defender state. Controls A.8.1,
   A.8.7, A.8.8 and A.8.24 show the matching evidence.
7. For regular readings, tick **Read them automatically every day**: the `endpointcompliance`
   automatic action is disabled after installation.

### Step 150: Connect Sophos Central (read only) for alerts and fleet coverage

If your computers are protected by Sophos Central, the plugin can read, without ever changing
anything at Sophos, the protected computers and the detection alerts, like the SentinelOne connector.

1. In Sophos Central, open **Global Settings > API Credentials** and add credentials with the
   **Service Principal Read-Only** role (it sees everything and cannot change anything). Copy the
   client ID and the secret: the secret is shown only once, and credentials expire without warning.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **Sophos Central connector** card: paste
   the client ID and the secret, choose the entity of the alerts whose computer is not recognised,
   then **Save**.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (sign-in and data region, protected computers, alerts). A missing right or partner credentials
   are reported plainly.
4. Turn on **Fetch automatically from Sophos Central** for an hourly reading, or start a reading
   with **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that page, the **Sophos Central alerts to review** card lists the detections (malware,
   unwanted application, suspicious behaviour...). Tick those that deserve an incident and click
   **Create the incidents of the selected alerts**: the incident takes the matched computer. The
   others can be set aside. Sophos computers without a GLPI computer are listed below, to match
   them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **Sophos Central coverage** frame gives the share
   of computers seen by Sophos in the last 7 days, the computers in bad health and those without
   tamper protection. The **Security 360°** tab of the computer shows its protection status.

### Step 151: Inform the users during an outage (service status)

During an outage, dozens of users open the same ticket. The service status ("weather of the
services") shows them what does not work and since when, directly on the home page of the
simplified interface.

1. Open **Setup > Plugins > GRC Manager**, **Risks and incidents** tab, **Service status** block.
   Tick **Show the service status** and choose the **services shown** among the business processes
   of the BIA (for example the e-mail or the intranet), then **Save**. Log in again to see the new
   tab in the menu.
2. Open **Assistance > Crisis and continuity**, **Service status** tab. Each service is
   **Operational** as long as nobody reported an issue.
3. When an outage is confirmed, click **Change the state**: choose **Outage**, **Degraded** or
   **Maintenance**, write a short message ("The e-mail is slow, our teams are working on it") and
   link the **GLPI problem** that follows the outage, and the security incident if there is a
   crisis. The users of the entities of the service see a banner on their home page at once.
4. If Uptime Kuma monitors are linked to the business process, the page **suggests** a state; click
   **Apply the suggestion** to confirm it. Nothing changes without you.
5. When the linked problem is solved, the page proposes **Set back to operational**: one click, and
   the banner disappears. The **History** button keeps each change of state, with its author and
   message, useful for the review of the incident.
6. To skip that click, tick **Set a service back to operational when its linked problem is solved**
   in the same settings block (disabled by default). As soon as the technician solves or closes the
   GLPI problem, the service turns green, its message is emptied and its subscribers receive the
   usual e-mail. The history marks this change with an **Automatic** badge.

### Step 152: Tell the subscribed users when a service changes state

Once the service status is in place (151), the users can ask to be
told by e-mail about outages and about the return to normal.

1. In **Setup > Plugins > GRC Manager**, **Risks and incidents** tab, **Service status** block,
   tick **Let the users subscribe to the services**, then **Save**. Check that the GLPI e-mail
   notifications are enabled (**Setup > Notifications**).
2. A user clicks **Notify me of changes** next to a service: in the banner of their home page, on
   the **My service subscriptions** page (link under the banner, or tab of their preferences) or on
   the **Service status** tab. They only see the services of their entities and unsubscribe in one
   click.
3. When you change the state of a service (outage, degraded, maintenance, back to operational), its
   subscribers receive the **Change of state of a service** notification, with the short message.
   The number of subscribers is shown next to each service.
4. To adapt the text of the e-mail, edit the **GRC Manager - Change of state of a service**
   template in **Setup > Notification templates**.

### Step 153: Connect a read-only AI assistant (MCP)

An AI assistant of your choice can query GRC Manager to answer questions such as "which high risks
have no treatment decision?", "which open audit findings are past their due date?", "which critical
suppliers must be reviewed?" or "which recovery plans have not been tested for a year?". It uses the
MCP protocol (Model Context Protocol). The assistant only
reads what you already see in GLPI (same rights, same entities) and cannot change anything. The
server stays disabled until an administrator enables it.

1. Open **Setup > Plugins > GRC Manager**, **Connectors** tab, **AI assistant (MCP)** block.
2. An administrator ticks **Enable the MCP server** and chooses the **Data exposed**: risks,
   statement of applicability and compliance by framework, evidence (document names and validity
   dates, never the files), security incidents (not exposed by default), audits (programme, audits,
   findings and corrective actions), suppliers (criticality, assessments, review dates, external
   posture) and business continuity (impact analyses, plans, recovery tests). These last three
   domains are offered by default on a new installation; on a server already set up, tick them. They
   can also set the number of calls per minute and the maximum validity of tokens, then save.
3. Click **Test the server**: the block shows the tools available with your own rights.
4. In **My tokens**, name the token (for example "assistant on my laptop"), choose its duration and
   click **Create a token**. Copy it at once: it is shown only once.
5. In your assistant, add an MCP server of type "HTTP" with the address shown in the block, and the
   `Authorization` header with the value `Bearer` followed by your token. The block shows a generic
   configuration example.

What the assistant can read, depending on the domains exposed and your rights:

| Domain | Tools | GLPI right needed |
|---|---|---|
| Audits | `grc_audit_programme`, `grc_list_audits`, `grc_get_audit`, `grc_list_findings` | read audits |
| Suppliers | `grc_list_suppliers`, `grc_get_supplier` | read supplier risks and suppliers |
| Continuity | `grc_list_business_processes`, `grc_get_business_process`, `grc_list_continuity_plans`, `grc_get_continuity_plan` | read business continuity |

Each tool describes the exact shape of its answer (output schema). Lists are paginated (at most 50
records per call). For assistants that read MCP **resources** instead of calling tools, the same
data is offered at `grcmanager://` addresses: `grcmanager://audits/programme`,
`grcmanager://audits/open-findings`, `grcmanager://suppliers`,
`grcmanager://continuity/business-impact`, `grcmanager://continuity/plans`, and one record per id
(`grcmanager://audits/12`, `grcmanager://suppliers/7`, `grcmanager://continuity/business-impact/3`,
`grcmanager://continuity/plans/5`).

When you stop using an assistant, click **Revoke** next to its token; an administrator sees and can
revoke every token. Each call (who, which tool or resource, when, how many results) and each refusal is written
in **Administration > Logs**.

### Step 154: Connect ESET PROTECT (read only) for detections and fleet coverage

If your computers are protected by ESET PROTECT, the plugin can read through ESET Connect, without
ever changing anything at ESET, the managed computers and the detections, like the SentinelOne and
Sophos Central connectors.

1. In ESET PROTECT Hub (or ESET Business Account), a superuser adds a dedicated user for the API,
   turns on **Integrations** for it and gives it read-only access (**Groups & Computers: Read**
   permission in ESET PROTECT). The new user accepts the invitation and signs in to ESET PROTECT
   Hub once. The superuser account itself cannot be used.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **ESET PROTECT connector** card: choose
   the **region** of your console (Europe, Germany, United States, Canada, Japan), enter the email
   and the password of this user, choose the entity of the detections whose computer is not
   recognised, then **Save**.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (sign-in, managed computers, detections). A missing right is reported in plain words.
4. Turn on **Fetch automatically from ESET PROTECT** for a reading every hour, or start one with
   **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that same page, the **ESET PROTECT detections to review** card lists the detections
   (malware, network attack, blocked web access...). Tick the ones that deserve an incident and
   click **Create the incidents of the selected alerts**: the incident gets the matched computer.
   The others can be set aside. ESET devices without a GLPI computer are listed below so you can
   match them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **ESET PROTECT coverage** frame gives the share of
   computers enrolled and synchronized in the last 7 days, the computers flagged by ESET and the
   devices known but not managed. The **Security 360°** tab of the computer shows its status.

### Step 155: Track the Defender for Endpoint vulnerabilities in the fleet vulnerabilities (control A.8.8)

When the Microsoft Defender for Endpoint reading is ticked (see
149), its vulnerabilities follow the same cycle as
the SentinelOne ones and the software watch. Nothing is written to Microsoft.

1. In Setup > Plugins > GRC Manager, **Connectors** tab, **Microsoft Entra ID and Microsoft Graph**
   block, the **Add the Defender vulnerabilities to the fleet vulnerability tracking** box is ticked by
   default. Untick it to keep these vulnerabilities on the Workstation compliance page only: the
   Defender source is then removed from the tracking.
2. After a Defender reading (**Read now** button of the workstation compliance, or the daily automatic
   reading), open Assets > Fleet security > **Fleet vulnerabilities**. The **Detected on the computers
   (SentinelOne, Defender for Endpoint)** card gives one line per computer and CVE, with the affected
   software and the KB fix when Defender knows it.
3. A CVE seen on the same computer by Defender and SentinelOne, or also found by the software watch,
   stays on one line: the **Sources** column shows **Defender for Endpoint** next to the others.
4. Defender gives no CVSS score: the NVD score is used when the software watch knows the CVE,
   otherwise the Defender severity (critical, high, medium, low) sets the remediation deadline. The
   KEV badge and the EPSS are shown as for the other lines.
5. With the automatic creation of fleet tickets enabled (KEV, CVSS, EPSS thresholds), the scheduled
   task creates one ticket per CVE and per entity, linking the affected computers; a computer
   affected later joins the ticket that is still open. A CVE that already has an open ticket from the
   software watch does not get a second one. The **Create a ticket** button of a line stays available.
6. When Defender no longer reports a vulnerability, it is marked as fixed at the next complete
   reading; a failed reading keeps the previous one.

### Step 156: Connect CrowdStrike Falcon (read only) for alerts and fleet coverage

If your computers are protected by CrowdStrike Falcon, the plugin can read the hosts (with the
version of their sensor) and the alerts, without ever changing anything in CrowdStrike, like the
SentinelOne, Sophos Central and ESET PROTECT connectors.

1. In the Falcon console, open **Support and resources > API clients and keys** and add an API
   client for GLPI. Tick only the **Read** scope of **Hosts** and **Alerts**. Copy the client ID
   and the secret: the secret is shown only once.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **CrowdStrike Falcon connector** card:
   choose the **cloud** of your console (US-1, US-2, EU-1, US-GOV-1), enter the client ID and the
   secret, choose the entity of the alerts whose computer is not found, then **Save**. The secret
   is encrypted with the GLPI key and never displayed again.
3. Click **Test the connection**: the "Before you start" table shows the status of each reading
   (token, hosts, alerts). A missing scope is reported in plain words.
4. Turn on **Fetch automatically from CrowdStrike Falcon** for a reading every hour, or start a
   reading with **Fetch now** in Assistance > Security incidents > **EDR alerts import**.
5. On that same page, the **CrowdStrike Falcon alerts to review** card lists the alerts, with the
   MITRE ATT&CK tactic and technique when CrowdStrike gives them. Tick those that deserve an
   incident and click **Create the incidents of the selected alerts**: the incident gets the
   matched computer. The others can be set aside. The CrowdStrike hosts without a GLPI computer are
   listed below, to match them in the inventory.
6. On controls A.8.7 and A.8.16 of the SoA, the **CrowdStrike Falcon coverage** frame gives the
   share of computers seen by the console in the last 7 days and the hosts it no longer sees. The
   **Security 360°** tab of the computer shows its status.

No action is ever sent to the computers: no containment, no alert status changed.

### Step 157: Follow the EDR coverage of the fleet, whatever the vendor

Once at least one EDR connector has been read (SentinelOne, Sophos Central, ESET PROTECT,
CrowdStrike Falcon, or Microsoft Defender for Endpoint through workstation compliance), the plugin
brings their agents together to answer a simple question: which computers are really protected?

1. Open Assets > Asset security > **EDR coverage** (Monitoring group). The first frame gives the
   share of **computers protected by an active EDR agent**, all sources together: a computer
   followed by two vendors is counted once, and one active agent is enough. Only the computers of
   your entities are counted.
2. The next two frames count the **computers without an EDR agent** (no matched agent) and the
   **computers whose EDR agent is inactive** (matched agents, none seen recently).
3. The **EDR sources** table shows, for each vendor, whether it has been read, its number of agents,
   of active agents and of computers covered. A source never read is left out of the calculation;
   the **Open the connectors** button leads to the settings (Connectors tab of the plugin
   configuration).
4. The **Computers without an active EDR agent** table lists the gaps, inactive agents first, with
   the vendor and the date of the last contact. Deploy the agent on the computers without one and
   check those whose agent no longer reports; the rate is updated at the next reading of the
   connectors.
5. The same rate is available as the **EDR coverage of the fleet (%)** card of the dashboard and as
   a key risk indicator (KRI) source of the same name, to set a threshold and follow its trend.
   Nothing is ever sent to the vendors.

### Step 158: Protect the training results: respondent threshold and results by person (A.6.3)

Training results are personal data. With three participants, a pass rate of 67 % tells who
failed; and not everyone who reads the trainings needs to know the score of each person.

1. Open **Setup > Plugins > GRC Manager**, tab **People and policies**, frame **Trainings:
   confidentiality of the results**.
2. Set the **Minimum number of respondents** (5 by default) and click **Save**. Below this number,
   the pass rates and the statistics per question (step
   146) show the badge **Not enough respondents to
   show a rate**, on screen, in the dashboard and in the PDF and CSV exports.
3. Open **Administration > Profiles**, choose a profile, tab **GRC Manager**: the row **Read the
   results by person (trainings)** has a box in the column **Read**. Untick it for the profiles that
   only need the aggregated rates (for instance a manager or an internal auditor), then save.
4. With a profile without this right, the form of a training keeps the list of participants, their
   status and their date (attendance sheet), but no longer their score or result; a message says
   so above the table.

Every trained person still sees their own results in **My trainings** (preferences) and in **My
GRC space**. When the plugin is updated, the profiles that already read the trainings receive this
right: nothing changes until you remove it.

### Step 159: Have everyone acknowledge their responsibilities (clause 5.3)

The responsibility matrix assigns the roles; clause 5.3 also asks for them to be **communicated**.
Each person assigned therefore confirms personally that they have taken note of their activities,
and this confirmation is the evidence.

1. First fill in the matrix: **GRC & Compliance > ISMS organisation > Responsibility matrix**, an
   activity, then who **performs** it, who **approves** it, who is **consulted** or **informed** (user or group).
2. Each user assigned, directly or as a member of a group, sees in **My GRC space** the task
   **Acknowledge my responsibilities**. The **My responsibilities in the ISMS** block lists their
   activities, their roles and the group through which they hold them. They tick **I have read my
   responsibilities** then click **Confirm**. No right on the plugin is needed, and nobody sees the
   assignments of others from this screen.
3. Back on the matrix, the **Acknowledgement by the people assigned** block gives the rate (green from
   90%) and the list of people **waiting for confirmation** or **to confirm again**. Adding an activity
   to someone, removing it or changing their role asks them to confirm again; new activities are
   marked **New**.
4. To remind latecomers by e-mail, an administrator first enables the **Responsibilities to
   acknowledge** notification (disabled at installation); the **Remind** button of the matrix then
   sends a message to each person waiting. The message lists no activity: everyone reads them once
   logged in.
5. The PDF of the matrix (**Download as PDF** or **Archive as evidence**) includes the rate and the
   people waiting: this is the evidence that responsibilities have been communicated, to show in an
   audit.

### Step 160: Have the responsibility matrix approved and reviewed (clauses 5.3, 7.5 and 9.3)

The responsibility matrix is an ISMS document: management approves it, it is reviewed at least once
a year and after each change to the organisation, and its revisions are recorded.

1. Open **GRC & Compliance > ISMS organisation > Matrix approval** (or the **Approval and revision
   history** button at the top of the matrix). The banner shows whether the matrix is **approved**,
   **changed** since the approved version or **never approved**, and the next review date.
2. In **Have the matrix approved by management**, enter the **reason for the revision** (for
   example "Annual review"), choose the approvers, keep the proposed next review (one year) or pick
   another date, then click **Freeze and send for approval**. You cannot approve your own request.
3. Each approver sees the task **Responsibility matrix to approve** in **My GRC space**, even
   without any right on the plugin. They read the frozen version (PDF) and the changes, then click
   **I approve this version** or **Reject** (comment required).
4. The **revision history** keeps every version: date, author, reason, answers, and the activities
   or assignments **added** or **removed** since the approved version.
5. When the review is due, or when the matrix shows organisation alerts (disabled user, empty group,
   activity without approver), the matrix shows **Review proposed**: fix, then have it approved
   again. The management review (preparatory file) includes the state of the matrix; **Download as
   CSV** gives the matrix as a spreadsheet.

### Step 161: Open an anonymous alert channel (A.6.8, Directive (EU) 2019/1937)

A person who notices a data leak, fraud or harassment must be able to report it without fearing to be
recognised. The anonymous alert channel is a page served by GLPI, without an account: it keeps
neither IP address, nor browser, nor name. It stays closed until an administrator opens it.

1. An administrator opens **Setup > Plugins > GRC Manager**, **General** tab, **Anonymous alert
   channel** block. They read the box about anonymity, choose the **entity that receives the
   reports**, write a welcome text if needed (who handles the reports, protection of the authors,
   external channels of the authorities), tick **Open the anonymous alert channel** and save.
2. On the web server, disable the access log for the address of the page, or keep it as short as
   possible: it is the only place where the IP address of a visitor can remain. The plugin keeps only
   the **day** of the report and of the author's messages, never the time: an exact time would be
   enough to find the visit in these logs.
3. In **Administration > Profiles**, **GRC Manager** tab, give the right **Alert channel reports**
   only to the people in charge of handling them (read, update, purge). No profile has it by
   default, not even Super-Admin.
4. Publish the **address to share** on your intranet, with the rules of the channel.
5. A person opens this address, chooses the subject, writes what happened and sends. They receive a
   **follow-up code** to write down: it is shown only once and nobody can give it to them again.
6. The handlers receive an internal email that contains only a number and a link. In **GRC > ISMS
   organisation > Alert reports**, they see the deadline badges: **acknowledgement of receipt within
   7 days**, **feedback within 3 months**.
7. On the report, **Acknowledge receipt**, then **Answer the author** (tick the box when the message
   informs them of the action taken) and **Close the report** with its outcome. The author reads
   everything with their code, without seeing your name.
8. If the report concerns security, **Create a security incident** or **Create a risk**: check the
   text and remove any detail that could identify the author before creating.

Each consultation and each action is written in the audit log, in the name of the handler. Delete a
closed report as soon as it no longer needs to be kept.

### Step 162: Connect OWASP Dependency-Track (read only) for the analysis of application components

Dependency-Track, free software from OWASP, continuously analyses the software bills of materials
(SBOM) of your applications and finds their vulnerable components. The plugin reads its results,
without ever changing anything there, to show them next to your applications.

1. In Dependency-Track, **Administration > Access Management > Teams**: create a team for GLPI and
   give it only the **VIEW_PORTFOLIO**, **VIEW_VULNERABILITY** and **VIEW_POLICY_VIOLATION**
   permissions. Generate an API key for this team and copy it at once.
2. In Setup > Plugins > GRC Manager, **Connectors** tab, **OWASP Dependency-Track connector**
   card: enter the address of the API server (HTTPS), paste the key, then **Save**. A server on an
   internal address requires allowing internal addresses (**Outgoing connections** card).
3. Click **Test the connection**: the server version, the team of the key and the status of each
   permission are shown. A key that could also change Dependency-Track is reported.
4. Turn on **Read Dependency-Track automatically** for one reading a day, or open an application
   (Assets > Appliances), **SBOM and VEX** tab, and click **Read now**.
5. In the same tab, choose the Dependency-Track project of the application (the one with the same
   name is proposed) and click **Link**. The tab then shows the vulnerabilities by severity, the
   findings with their analysis state (not analysed, in triage, exploitable, false positive, not
   affected, resolved) and the broken policies. **Create a ticket** opens a ticket linked to the
   application for one finding.
6. The **Fleet vulnerabilities** page lists the open findings of all linked applications, with the
   KEV and EPSS signals. On controls A.8.28 and A.8.30 of the SoA, the **Software composition
   analysis (Dependency-Track)** frame sums up the applications analysed, the open critical or high
   findings, those not analysed yet and the blocking policy violations.

### Step 163: Monitor a control every day with an automated test (clause 9.1, A.5.36)

A one-off effectiveness test proves that a control worked on the day of the test. An automated test
monitors it every day and keeps the evidence of this monitoring. It adds no new calculation: it
reads a risk indicator (KRI) that GRC already measures, from a GLPI saved search, data from a
connector or values entered by hand.

1. Prepare the indicator in **Risk indicators (KRI)** (risk section of the GRC menu), for example
   "Unencrypted laptops" (automatic source) or a KRI based on a saved search (step
   109), with its orange and red thresholds.
2. Open the control (**GRC > Security controls (SoA)**, for example A.8.24), **Automated tests**
   tab.
3. In **Add an automated test**, describe what the test checks ("Every laptop is encrypted"),
   choose the **Indicator read** and the condition **The test fails when**: the indicator is in the
   red, orange or red, or the value reaches a **Threshold of the test** of its own. Click **Add the
   test**: a first result is computed at once.
4. Every day, the **controlautotest** automatic action measures the indicator and records the
   result, **Passed** or **Failed**. The **History (evidence of monitoring)** table shows each check
   with its value and the condition applied that day: this is the evidence to show the auditor.
5. When a test fails, the owner of the test plan (**Effectiveness tests** tab) receives the
   "Automated test of a control failed" notification. If it still fails after 7 days, the CISO group
   is warned too. Set this delay in **Setup > Plugins > GRC Manager**, **Controls, audits and
   evidence** tab, **Automated tests of the controls** box (0: never).
6. Nothing is corrected automatically: on a failed test, click **Create a ticket** or **Open a
   non-conformity (corrective action)**. The non-conformity carries the reference of the control and
   appears in the **What blocks this control** tab.

Only the people who can see the indicator see its value; the other readers of the control only see
**Passed** or **Failed**. To keep the history of a test you no longer need, deactivate it (**Change
the test**, **Active** box) rather than deleting it.

### Step 164: Present the management review and the risk committee report as slides (clauses 9.1 and 9.3)

Top management often presents the management review and the committee report as slides. GRC
builds these slides as a PowerPoint file (16:9), next to the PDF, with the same figures and the
same rights. The file is built on the GLPI server: nothing is sent to an outside service.

1. **Management review**: open the review (**GRC > Nonconformities and improvement > Management
   reviews**), **Preparatory file** tab. Choose the period (**Period from**, **Period to**), then
   click **Download as PowerPoint**, below the **Generate the PDF** button. You need the right to
   update the review, as for the PDF.
2. The slides contain a title page (review, period, perimeter, date), the **key figures** (open
   risks and risks above appetite, nonconformities, overdue corrective actions, incidents in the
   period, indicators in red, maturity score, progress of the actions from previous reviews), the
   **information security objectives**, the **risk map** (table coloured by level), the **overdue
   actions** and the **decisions expected from top management**, followed by the decisions already
   recorded on the review.
3. Unlike the PDF, the slides are not archived on the review: generate the PDF to keep the evidence
   with its fingerprint.
4. **Risk committee report**: open **GRC > Risk analyses > Risk committee report**, choose the
   quarter, then click **Download as PowerPoint**, next to **Download the report (PDF)**.
5. These slides show the key figures and each KRI compared with the previous quarter, the map of
   information security risks and the map of supplier risks, the overdue risk treatment actions (the
   list for the current quarter, the number only for a past quarter) and the **decisions expected
   from the committee**. These decisions are suggestions drawn from the figures: nothing is decided
   in place of the committee.
6. A register you cannot read does not appear in the slides, as in the PDF. The file opens in
   PowerPoint, LibreOffice Impress or Google Slides; each download is recorded in the GLPI event
   log.

### Step 165: Copying the GRC settings from one instance to another with a YAML file (clause 7.5.3)

The plugin settings can be saved in a readable file: you keep their versions (in a Git repository
for example), have them reviewed before a change, or copy them from a test instance to production.

1. Open **Setup > Plugins > GRC Manager**, **General** tab, **Settings file (YAML)** box. It only
   appears with the right to update the plugin configuration.
2. Click **Export the settings**: the file `grcmanager-settings-<date>.yaml` holds the risk matrix and
   its labels, delays and thresholds, enabled modules and frameworks and the connector settings,
   sorted by name. Passwords, tokens and keys are never in it: they are replaced by the marker
   `<secret not exported>`.
3. On the other instance, same box, choose the file then click **Show the differences**. Nothing is
   changed yet: the **Import a settings file** page lists each proposed change with the current value
   and the value in the file.
4. Untick the lines you do not want, then click **Apply the ticked lines**. Each changed setting is
   recorded in the **audit log** (value before, value after).

Refused lines are listed with their reason and never applied: key unknown on this instance (the
import creates no setting and never writes the GLPI configuration; open and save the box of the
module first), invalid value, secret typed in the file, missing group or entity, or another matrix
size (change it first with **Change the matrix size**, **Risks** tab). The marker of a secret keeps
the value in place: enter the production secrets in their boxes. Identifiers of groups, entities or
processes refer to the objects of the source instance: check them in the preview.

Applying a file also requires the rights to update the general configuration of GLPI and the
sensitive registers, like the boxes of the settings concerned.

### Step 166: Connect Tenable Security Center (read only) to follow the vulnerabilities of the fleet

Tenable Security Center (formerly Tenable.sc) gathers the results of your Nessus scanners. The
plugin reads its vulnerabilities and its hosts, without ever changing anything there, and links them
to the GLPI computers: no more exporting `.nessus` files by hand.

1. In Tenable Security Center (version 5.13 or later), an administrator allows API keys:
   **System > Configuration > Security**, **Allow API Keys**
   ([Tenable documentation](https://docs.tenable.com/security-center/Content/APIKeyAuthentication.htm)).
2. Create a user for GLPI whose role can only view the data (no scan, no change), with access to the
   repositories to read. Generate its API keys and copy the **access key** and the **secret key** at
   once.
3. In Setup > Plugins > GRC Manager, **Connectors** tab, card **Tenable Security Center
   connector**: enter the address (HTTPS, without `/rest`), paste both keys, choose the entity of the
   findings, then **Save**. Keep **Check the certificate of the server** ticked, except for a
   self-signed certificate on a trusted network. A server on an internal address requires allowing
   internal addresses (card **Outgoing connections**).
4. Click **Test the connection**: the version, the account of the keys and its role, and the status
   of each reading are shown. The list of repositories appears: tick nothing to read them all, or
   choose the repositories to follow and save.
5. Turn on **Read Tenable Security Center automatically** for one reading a day, or open
   **Assets > Asset security**, card **Vulnerabilities**, **Vulnerability scanner reports**, and click
   **Read now** in the **Tenable Security Center** card.
6. The vulnerabilities (low to critical) appear in the **Findings** with the scanner **Tenable
   Security Center**, matched to the computer with the same name or IP address, with the date of
   first detection, the remediation deadline and **Create a ticket**. A vulnerability that Security
   Center no longer sees is marked **fixed** at the next reading. The **Tenable Security Center** card
   lists the scanned machines that have no computer in GLPI: add them to the inventory (measure
   A.5.9).

Only readings are sent to Tenable Security Center. Its documentation has no GET request for the
vulnerabilities: the plugin uses its analysis query (`POST /rest/analysis`), which changes nothing,
and no other POST request.

### Step 167: Giving a profile access to one section only: the training example (clause 7.2)

A person in charge of training and awareness does not need to see the risks, the audits or the
controls. From this version on, the **People and awareness** section has its own right: a profile
that only has it sees nothing else of the plugin.

1. Open **Administration > Profiles** and choose the profile to set up (or create one, standard
   interface).
2. Open the **GRC Manager** tab. A box reminds what each line opens:
   - **GRC plugin administration (settings)**: the plugin settings, and the few screens that have
     no line of their own;
   - **People and awareness (training, phishing simulations, skills, staff compliance)**: only this
     section;
   - the other lines add access to a sensitive register (risks, continuity, GDPR...) or the right to
     take a decision.
3. For a "training" profile: tick only the **People and awareness** line, **Read** to consult, with
   **Create**, **Update**, **Put in trashbin** and **Delete permanently** to manage the sessions,
   campaigns and skills. Leave **GRC plugin administration (settings)** unticked.
4. In the **Administration** tab of the same profile, give read access to **Users**: the compliance
   of each person and the declared skills need it.
5. Save. The people of this profile see in the **GRC & Compliance** menu the **People and
   awareness** section only (training, phishing, skills, staff compliance) and its dashboard cards;
   every other page of the plugin is refused to them.

To see the score and result of each participant, also tick **Read the results by person
(trainings)**; without it, only the overall rates are shown.

Nothing changes on upgrade: each existing profile receives, for the new line, the boxes it had for
**GRC plugin administration (settings)**, and so keeps exactly the same access. The other sections will get
their own line in the next versions.

### Step 168: Give a profile access to the risks, the suppliers, the audits, the nonconformities, the policies, the controls, the regulations, the accounts, the assets, the ISMS organisation or the steering only (clauses 5.2, 6.1.2, 6.1.3, 8.2, 9.2, 10 and controls A.5.18, A.5.19 and A.8.8)

A risk owner or a risk committee does not need to see the audits, the training or the fleet
vulnerabilities. The **Risks** section has its own right, which also opens the **Risk analyses**
section.

1. Open **Administration > Profiles**, choose the profile, then the **GRC Manager** tab.
2. Tick the line **Risks (register, reported risks, appetite, risk indicators, risk analyses, EBIOS
   RM, loss events)**: **Read** to consult; **Create** and **Update** to assess and treat the risks;
   **Put in trashbin** and **Delete permanently** for the risk manager.
3. Leave **GRC plugin administration (settings)**, **Supplier security** and **Sensitive registers** unticked
   if the profile must see the risks only: the sensitive registers open the fleet vulnerabilities,
   the network flows and the Active Directory audit.
4. Save. The people of this profile see the **Risks** and **Risk analyses** sections, **My space**
   and the risk cards of the dashboard in the menu; any other page of the plugin is refused. The
   change applies without logging in again, at most five minutes after saving. To see the dashboard,
   the profile also needs the GLPI right **All dashboards** (read), in the **Setup** tab of the profile.

Nothing changes on upgrade: each profile receives, for the **Risks** line, the boxes it had for
**Sensitive registers**, which the risk register required until now. The ready-made risk management
profiles (Setup > Plugins > GRC Manager, Risks tab) receive this line instead of the sensitive
registers.

Same principle for the person who follows the third parties: the **Supplier security** line opens
the supplier risks, the assessments, the questionnaires, the posture and the supplier reports, as
well as the security tab of the supplier form. Also give them, in the **Management** tab of the
profile, read access to the **Suppliers**. On upgrade, this line also takes the boxes of the
**Sensitive registers**.

For an internal auditor, the **Audits** line opens the audits, the audit programme, the auditors'
evidence requests and the certification sampling; the certification findings also need
**Nonconformities and improvement**, and the evidence of the controls **Security controls**. Without the **People and
awareness** line, the audit programme shows the qualification of each auditor, without the details
of their training. On upgrade, this line takes the boxes of **GRC plugin administration (settings)**.

For the quality manager, the **Nonconformities and improvement** line opens the nonconformities
and their corrective actions, the gap stock, the security objectives and the management reviews.
Without it, the findings of an audit and the nonconformities linked to a checklist, a physical
check or a control test are no longer shown elsewhere either. On upgrade, this line takes the boxes
of **GRC plugin administration (settings)**.

For the policy writer, the **Policies and procedures** line opens the policies, their templates
and approvals, the acknowledgement campaigns, the operating procedures and the approved
applications. Approvers and people asked to acknowledge a policy do not need it. On upgrade, this
line takes the boxes of **GRC plugin administration (settings)**.

For the person who keeps the Statement of Applicability, the **Security controls** line opens the
Annex A controls, the scoping and the versions of the SoA, the control tests and blockers, the
waivers, the evidence of the controls and the DORA register of information, with the SoA cards of
the dashboard. On upgrade, this
line takes the boxes of **GRC plugin administration (settings)**.

For the compliance officer, the **Regulations** line opens the frameworks page, the assessment of
the other frameworks, the national NIS2 registers (ReCyF, ACN, DL 125/2025) and the custom
frameworks, the AI systems register and the accreditations, without the state of the SoA. On upgrade, this line takes the boxes of
**GRC plugin administration (settings)**.

For the identity administrator, the **Access and accounts** line opens the access reviews, the
periodic reviews, the account hygiene, the MFA coverage and the privileged vault; also give them
read access to the **Users**. The file share accesses also need the **Sensitive registers**. On
upgrade, this line takes the boxes of **GRC plugin administration (settings)**.

For the IT department and the administrators, the **Asset security** line opens the section of
the same name: products, scanner reports, end of life, patches, hardening, monitoring, backups,
attack surface, physical security and secure development, with the **Decide on releases** box.
Also give them read access to the **Computers**, the **Appliances** or the **Changes**, depending
on the screens. The fleet vulnerabilities and the network flows also need the **Sensitive
registers**. On upgrade, this line takes the boxes of **GRC plugin administration (settings)**, release
decisions included.

For the ISMS manager, the **ISMS organisation** line opens the context, the requirements of
clauses 4 to 10, the responsibility matrix, the delegation log, the official contacts, the
obligations and the trust center. The official contacts shown in the continuity plans and the
crisis scenarios also follow this line. On upgrade, it takes the boxes of **GRC plugin administration
(settings)**.

For the management, the **Steering** line opens the maturity, the compliance calendar, the
consistency checks and the certification and NIS2 readiness. The **Dashboard** opens to every
profile that has at least one section line: each one sees only the cards of its sections, and a
message explains when no card is allowed. On upgrade, the **Steering** line takes the boxes of
**GRC plugin administration (settings)**.

The crisis message templates and their distribution lists have their own line, **Crisis message
templates**: the crisis communication of an incident offers them to whoever can run it, but only
this line opens the library to read or change it. On upgrade, it takes the boxes of **GRC plugin
administration (settings)**.

The **GRC plugin administration (settings)** line (formerly "Security governance (ISMS)") now
covers only:

- the plugin settings: the **Setup** page and its tabs, the import and export of the settings file,
  the active standards, the rating scales, the ready-made profiles, and the **Settings** links of
  the screens (custom framework activation, end of life, Dependency-Track and SBOM, EDR alert
  imports, delegations and the VPN tunnel policy, with the GLPI or section rights they also need);
- the screens without a line of their own: C/I/A classification of assets, customer questionnaires
  and their answers, remediation playbooks and their steps;
- the notes of these screens (**Read notes** and **Update notes** boxes of the line).

The dashboard opens with this line or with any section line. Give it to the plugin administrators
only.

### Step 169: Fleet vulnerabilities PDF report for management (control A.8.8)

The fleet vulnerabilities page can be summed up in a PDF of a few pages for management, to file
as evidence for control A.8.8.

1. Open Technical security > **Fleet vulnerabilities**. If needed, choose a filter: **All**,
   **Priority** or **Past the deadline**.
2. Click **PDF report for management**, at the top right. The report follows the rights, the
   entities and the filter shown: a vulnerability you do not see on the page is never in the PDF.
3. At the top, the percentage of installations up to date, green from 90 %, orange from 70 %, red
   below, and a sentence on the state of the fleet. An exploited vulnerability (CISA KEV) wins
   over the percentage: the sentence asks to fix it first.
4. Then come the tiles of the page (known, priority and exploited vulnerabilities, checked
   versions, remediation deadlines) and the history of the last six months: vulnerabilities
   detected, fixed and still open at the end of each month.
5. **What to do first?** lists ten software, the most urgent first, with the reason (exploited,
   deadline passed, critical CVSS), the number of machines, the CISA deadline and the ticket.
6. Next come the 10 most severe vulnerabilities, the exploited ones first with their CISA
   deadline, then the software requiring an action or an update.
7. The export is recorded in the action log of the plugin. Nothing is kept or sent: the report is
   computed on demand.
8. On the page, the number of machines of a vulnerability or of an installed version opens the
   list of the computers that have the software: version, architecture, contact IP address of the
   inventory agent and date of the last inventory. The IP address only appears with the right to
   read computers. **Export to CSV** and **Export to PDF** use the same columns.

### Step 170: Choose the standards handled by the plugin

Not every organisation needs every standard: some only run their ISMS (ISO/IEC 27001), others add
the GDPR or quality (ISO 9001). The plugin only shows the standards you activate.

1. Open **Setup > Plugins > GRC Manager**, **General** tab, **Active standards** box. It is shown
   with the right to read the plugin configuration; saving needs the right to update it.
2. Each standard has its box, with an **Active** or **Not active** badge: ISO/IEC 27001 (ISMS),
   ISO 9001 (quality), ISO 14001 (environment), ISO 45001 (occupational health and safety), TAPA
   (supply chain security) and GDPR (personal data protection).
3. Tick the standards to handle, then click **Save**. Keep at least one: with no box ticked,
   nothing is changed and a message says so.

The setting applies to the whole installation. Deactivating a standard deletes no data: activating
it again brings back all its records. After an update nothing changes: the ISMS stays active, and
the GDPR too as soon as its register holds a record.

When the GDPR is not active, the **Privacy (GDPR)** section leaves the menu, with its screens and
its tabs on other records; an old address of one of its pages shows a message that names the
standard and says where to activate it. The **Personal data protection** right is no longer shown
in the **GRC Manager** tab of the profiles, and is not changed. Other people see the new menu at
their next login.

Without ISO/IEC 27001 (ISO 9001 alone, for example), the scoping and the approvals of the Statement
of Applicability are no longer offered, the start checklist no longer asks to scope the SoA, and
the labels specific to the ISMS become neutral: the common right is called **Governance, risks and
compliance**, the section **Management system organisation**, the dashboard view **Overview**.
Risks, controls, audits, nonconformities and documents stay available. The controls section is then
called **Security controls**: the header of the list no longer cites the Statement of Applicability
and the **Management approval** button is no longer shown. **My GRC space** and the e-mail digest
no longer offer to approve a pending version of the SoA.

The organisation screens follow the same rule: the **ISMS roles** block of the **People and
policies** tab becomes **Management system roles**, the responsibility matrix (page, PDF, archive
and acknowledgement e-mail) speaks of **management system activities**, the competences page of
**management system functions**, and **My GRC space** shows **My responsibilities in the
management system**. The help of these pages cites clauses 5.3 and 7.2 of the ISO management
system standards instead of ISO/IEC 27001. With ISO/IEC 27001 active, these screens still speak of
the ISMS.

The audit screens too: the audit checklist offers the **management system requirements (clauses 4
to 10)**, the coverage page and the audit programme speak of the requirements and processes of the
management system, like the certification sampling and the coverage rules. The group that reads the
documents of all audits (**Internal audits** block of the **Controls, audits and evidence** tab of the configuration, **Team** and **Audit
checklist** tabs of an audit) is called **Group with access to all audits** instead of **CISO
group**. The help of the audit, programme and sampling pages cites clauses 9.2 and 9.2.2 of the ISO
management system standards and ISO/IEC 17021-1 instead of ISO/IEC 27001 and 27006-1.

The dashboard follows the active standards. ISO 9001, ISO 14001, ISO 45001, TAPA and GDPR each have
three cards (open nonconformities, internal audits by status, objectives by status) that only count
the items linked to the standard; they are placed on the overview, one row per active standard. The
Statement of Applicability cards are only placed when ISO/IEC 27001 is active. Common cards (risks,
nonconformities, actions, audits) always stay. Activating a standard adds its cards in a free spot;
deactivating it removes nothing from your dashboard: its cards are only hidden.

Without ISO/IEC 27001, the steering screens also speak of the management system: the dashboard is
called **GRC Manager - Overview** and its cards **Management system consistency gaps** and
**Management system objectives by status**; the page and PDF report of the **Management system
consistency checks**; on the **Maturity score** page, the components **Applicable controls
implemented** and **Management system requirements (clauses 4 to 10) met** and the chart **Control
implementation by theme**; the management review preparatory file (PDF) and the context report
(columns **Effect on the management system**, **Requirements retained by the management system**,
**Links with the management system**). The effectiveness test reminders and the escalation of
automated tests warn the **group with access to all audits** instead of the **CISO group**. The
dashboard takes its new name when you save the active standards, unless you renamed it yourself.
In that case, the **Frameworks** tab of the configuration no longer offers ISO/IEC 27001 Annex A:
its box is greyed out, marked **Standard not active**, with a link to the **Active standards** box.
It keeps its state, and the controls already created stay with their data. NIS2, DORA and custom
frameworks stay available.

Without ISO/IEC 27001, the CISO group keeps its role: it reads all audits and receives the alerts
(expected backups, data breaches, fleet vulnerabilities, risk indicators, process recovery tests).
It is then called **Group with access to all audits** and is chosen in the **Internal audits** block
of the **Controls, audits and evidence** tab of the configuration. The help
of these alerts, the copies of training quizzes and the recipients of GLPI notifications use this
name. The start checklist does not require it.

The other ISO/IEC 27001 screens follow the same rule: without the standard, the **evidence pack**
for the auditor, the **OSCAL export** of the Statement of Applicability and the **HDS** framework
(whose certification relies on ISO/IEC 27001: its box is greyed out like the Annex A one) are no
longer offered, and their old addresses are refused. Clauses 4 to 10, common to the management
system standards, stay offered as **Management system requirements (clauses 4 to 10)**. The
help of the common pages (context, compliance obligations, policies, objectives, competences,
trainings, management review, nonconformities) cites the clauses of the ISO management system
standards instead of ISO/IEC 27001; the dashboard, the maturity score, the consistency checks, the
certification readiness and the scanner and cloud imports speak of the **management system**.

## Granting access to a standard

In **Administration > Profiles**, **GRC Manager** tab, each active standard has a line
**Standard: ...** with a single **Access** box. It limits the profile to the screens and data of the
ticked standards; what it can do there (read, create, update, delete) still follows the section
lines. For example, a profile that has the **Security controls (SoA)** section without access to the
ISMS sees the controls, but not the Statement of Applicability, which belongs to ISO/IEC 27001. GDPR
keeps its **Personal data protection** line.

On update, each profile that already had access to the module receives access to the ISMS; no other
standard is granted, except to the Super-Admin. Tick the ISO 9001 access for your quality manager,
for example.

Audits, nonconformities, objectives, management reviews and policies are shared by several
standards, as are the issues and interested parties of the context of the organisation and the
legal, regulatory and contractual obligations. An item linked to a standard is only visible to the profiles that can access it; an item
without any link is visible to every profile that can access at least one standard.

To link one of these items, open its **Standards** tab, tick the standards concerned among those you
can access, then click **Save**. The standards you cannot see stay linked. A linked item always keeps
at least one standard.

To link several at once, tick them in their list, then **Actions** > **Link to a standard**: choose
the standard and **Add this standard** or **Remove this standard**. Only the items you can update
change; an item that would lose its last standard is left unchanged.

To filter by standard:

- in a list, add the **Standards** criterion (**is**, **is not**, **contains**); it is also shown as
  a column and follows the CSV, PDF and ODS exports. **Standards is ISO 9001** only keeps the items
  linked to ISO 9001; the **No standard linked** value finds those without any standard;
- on the dashboard, add the **Standard** filter: the cards of audits, nonconformities and actions,
  objectives, management reviews, policies and obligations then only count the items of that
  standard and those without any link, which belong to every standard.

Only the active standards your profile can access are offered: the filter never shows more than
what you already see.

The same rule applies wherever these items appear: dashboard cards, **My space** and its email
digest, the PDF audit programme report, the management review file and the assistant (MCP). Email
reminders (overdue corrective action, policy review due, audit evidence submitted) only go to people
who can access one of the standards of the item; for an item without any link, nothing changes.
Interested parties and obligations also follow it in the compliance calendar, the official contacts
and crisis communication, the log coverage and their review reminders.

Computed indicators follow the same rule: the maturity score, NIS2 and ISO 27001 readiness, the
consistency check and the gap stock only count the items of your standards, plus those without any
standard. A quality manager alone therefore does not see an audit or a nonconformity linked only to
the ISMS counted there.

## Management review and reports per standard

A management review linked to one or more standards (**Standards** tab of the review) prepares its
file for those standards only. The **Preparatory file** tab shows the standards of the review; the
archived PDF, the PowerPoint slides, the actions of previous reviews and the **Objectives
discussed** list of the form only include the items of those standards, plus those without any
link, always within your rights and the entities of the review. Without ISO/IEC 27001 among the
standards of the review, the ISMS sections (risk indicators and security incidents, risks,
Statement of Applicability, maturity and consistency) are left out. A review without any link
keeps the usual file.

Three reports can also be produced for a chosen standard:

- **Gap backlog**: choose the **Standard** in the filters, then **Apply**; the screen, the CSV and
  PDF exports and the archive as evidence only count the gaps of that standard and those without
  any link;
- **Certification readiness**: choose the **Standard** at the top of the page; the steps, the score
  and the PDF are those of that standard (without the SoA and the crisis exercise, specific to the
  ISMS, for ISO 9001 for instance);
- **Audits**: the **Export PDF** button of the list offers **All my standards** or one standard; the
  audit programme report then only includes its audits and findings.

The choice only appears with at least two accessible standards; without a choice, the reports are
unchanged. A standard that is inactive or that your profile cannot access is refused.

With ISO 9001 alone, these screens speak of the management system, with no ISMS-specific label:
**Objectives**, **Objectives discussed**, **Retained by the management system** in the context,
and Annex A controls are no longer offered on an audit form. The "What is this page for?" box no
longer refers to ISO/IEC 27001 clauses when your profile cannot access the ISMS.

### Step 171: Keep the record of processing activities in the CNIL template format (GDPR, article 30)

The French data protection authority (CNIL) provides a record template: the **simplified record
template** (`registre-traitement-simplifie.ods`, file of 18/02/2020), to download from its page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement).
GRC Manager exports your record with the same tabs, rows and columns.

1. Open **Setup > Plugins > GRC Manager**, **People and policies** tab, frame **Record of processing
   activities: controller, representative and DPO**. It is shown only with the right of the record
   of processing activities; changing it requires the right to update this record.
2. Choose the entity, then click **Show this entity**. Fill in the **controller**, the **data
   protection officer** (with their company if external) and, only if the controller is established
   outside the European Union, its **representative**. Save. An entity without its own details uses
   those of its nearest parent entity (badge **From a parent entity**).
3. In each record (**GRC > Privacy (GDPR) > Record of processing activities**), fill in the
   **sub-purposes** if needed (one per line) and, for a transfer outside the EU, the
   **documentation of the transfer safeguards** (contract, appendix).
4. On the list of the record, click **Export in the CNIL format (ODS)**. The workbook contains:
   - the **List of processing activities** tab: your contact details, those of the representative
     and of the DPO, then one row per processing activity (name, reference, dates the record was
     created and updated, purposes, sensitive data yes or no);
   - one **record of the processing activity** per processing: description, actors, main purpose
     and sub-purposes, categories of data with their retention period, sensitive data, data
     subjects, recipients, security measures (text of the record and linked SoA controls) and
     transfers outside the EU;
   - the **About this file** tab, which cites the template followed and the date of the export.

The file opens in LibreOffice Calc, Excel or any spreadsheet. The **Export PDF** now shows the same
contact details at the top of the document. Each export is written to the audit log and to
**Administration > Logs**. Only the records of your entities are exported, and a linked item you
cannot read is not named.

Mapping with the template: the social security number, filed under sensitive data in the GRC
record, appears among the categories of data as in the template; the retention period of the record
is repeated on each category; the type of recipient is left empty (the recipients of the record go
to the "Further details" column).

### Step 172: Import a record of processing activities filled in the CNIL template

Do you already keep your record in the **simplified record template** of the French data
protection authority (CNIL) (`registre-traitement-simplifie.ods`, file of 18/02/2020, page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement))?
GRC Manager takes it over without retyping. You need the right to **update** the record of
processing activities.

1. Open **GRC > Privacy (GDPR) > Record of processing activities** and click **Import a register
   in the CNIL format**.
2. Choose the **entity** that receives the processing activities, then the file. Only the
   OpenDocument format (`.ods`, 5 MB at most) is accepted: from Excel, use **File > Save as >
   OpenDocument Spreadsheet**. A file made with **Export in the CNIL format (ODS)** works too.
3. Click **Show the differences**. Nothing is changed yet: each processing activity of the file is shown with
   its status (**New**, **To complete**, **Identical** or **Not allowed**) and, field by field, the
   old and the new value. The contact details of the controller, the representative and the DPO
   are shown at the top of the preview.
4. Untick the lines to skip, then click **Apply the ticked lines**. The summary gives the
   activities created and updated; the import is written to the audit log.

What is taken over: the list of processing activities (name, reference, purposes) and each filled
record sheet (main purpose and sub-purposes, joint controllers, data categories with their
description and retention period, sensitive data, categories of data subjects, recipients,
security measures, transfers outside the EU with the countries, the type of safeguards and their
documentation). The CNIL example lines and example sheet are skipped.

Rules to know:

- a processing activity already exists in the entity when it has the same reference (otherwise the
  same name): it is completed, never emptied, since an empty field of the file changes nothing;
- a data category is only kept when its description or retention period is filled in, as in the
  template;
- a category of data subjects unknown to GRC is filed under **Other**;
- the file is checked before reading (size, type, content) and is never stored.

#### Take over the register kept in another plugin

If your record is kept in the **DPO Register** (dporegister) or **GDPR Records of Processing
Activities** (gdprropa) plugin, the same page takes it over without a file: in **Take over the
register of another plugin**, choose the entity and the plugin, then **Show the differences**. You
also need the read right of that plugin. Its tables are only read, never modified.

The processing activities of the entity (not in the trash) are taken over with their purpose, legal
bases, data categories (sensitive ones included), retention periods, recipients, transfers outside
the EU, categories of data subjects, security measures and joint controllers, as well as the linked
software and suppliers, and the DPO, the representative and the company name of the entity. A
category without an equivalent in GRC is filed under **Other**, its name staying in the data
details.

### Step 173: Follow the calibration of measuring equipment (ISO 9001)

With ISO 9001 active, the GRC menu has a **Quality (ISO 9001)** section. Its first page, **Measuring
equipment**, follows the instruments whose measurements must be reliable (requirement 7.1.5 of the
standard): scales, thermometers, analysers, test benches...

1. Give the right to your quality manager: **Administration > Profiles**, **GRC Manager** tab,
   **Quality, ISO 9001** row (read, create, update, delete), and the **Access** box of the
   **Standard: ISO 9001** row. At installation, only the Super-Admin has this right. The row is only
   offered when ISO 9001 is active.
2. Open the form of a peripheral, network device, computer or passive equipment, **Calibration** tab.
   The inventory is not copied: an asset becomes measuring equipment when it has a calibration plan.
   Give the **periodicity** (in months), the **alert delay** before the due date, the **responsible
   person** and, if needed, a first due date, then click **Follow as measuring equipment**.
3. Add the certificate in the **Documents** tab of the asset, then, in the **Calibration** tab, record
   the calibration or verification: date, result (**Conforming**, **Adjusted, then conforming**, **Not
   conforming**), laboratory or person, certificate reference and document. The next due date is the
   date plus the periodicity, unless you enter another one.
4. A **Not conforming** result offers the **Create a nonconformity** button: the nonconformity is
   linked to ISO 9001, with requirement 7.1.5, to check the measurements made since the last
   conforming calibration.

The **Quality (ISO 9001) > Measuring equipment** page lists the equipment of your entities: the
equipment whose last calibration is **Not conforming: do not use** first, then overdue, due soon, up
to date and without a due date; one card per status filters the list. The
**calibrationdue** automatic task warns daily the person responsible for equipment that enters the
alert delay or becomes overdue, then once a month while it stays so. The email only goes to people
who have the **Quality** section and access to ISO 9001 in the entity of the equipment; other
recipients can be added to the **Measuring equipment to calibrate** notification. When ISO 9001 is
not active, the section, the tab and the alert disappear, with no data lost.

### Step 174: Control nonconforming products and services (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Nonconforming
outputs** page (clause 8.7 of the standard): a product delivered or a service provided that does not
meet the requirements is recorded, then an authorised person decides what to do with it, so that it
is neither used nor delivered by mistake.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   173). The people authorised to decide have both rights in the
   entity of the output.
2. Click **Record a nonconforming output**. Give the **product or service** (for example "Delivery of
   20 configured laptops"), if needed the software, application, asset or contract of GLPI concerned,
   the **detection date**, who detected it, the **quantity or batch** and a description. Choose the
   **person authorised to decide**: they receive the **Decision expected on a nonconforming output**
   notification.
3. The authorised person records the **decision** (rework or correction, concession or acceptance by
   the customer, scrap, return or recall, other), its date, its **justification** and whether the
   **customer was informed**, then sets the status to **Decided**. A concession or another decision
   must be justified; a concession or a recall requires the customer to be informed.
4. Once the output is treated, set it to **Closed**. An output cannot be closed without a decision.
5. If the cause must be analysed, click **Create the nonconformity**: it is attached to ISO 9001,
   with clause 8.7, and its corrective action is followed in the nonconformity register. You can also
   link an existing nonconformity.

On the **Calibration** tab of an asset, a calibration **Not conforming** offers **Open a nonconforming
output**, prefilled, to check the measurements made with the equipment since its last conforming
calibration. The list shows a counter per status; its filters (status, decision) and its CSV and PDF
exports are those of GLPI. The **Open nonconforming outputs** card can be added to the dashboard.
Nothing changes automatically: the status is always chosen by the user.

### Step 175: Write down the backup policy by type of asset and follow the gaps (control A.8.13)

A backup profile states what is expected for a type of asset: for example, critical servers backed
up every 24 hours, with a restore test every 6 months. The backup coverage page
(see step 53) then shows the assets that do not meet
their profile. You need the right of the Asset security section and the right to read computers;
the right to change the section to save the profiles.

1. Open Setup > Plugins > GRC Manager, **Assets** tab, **Expected backup profiles by type of asset**
   frame. On the backup coverage page, the **Define the profiles** button leads there too.
2. In **Add a profile**, give a name (for example "Critical servers") and choose the **assets
   targeted**: servers, workstations, network devices or all assets concerned. You can narrow it to
   a GLPI **computer type** (for example "Hypervisor") and tick **Critical assets only**.
3. **Checked by GLPI** part: the maximum interval between two successful backups (in hours) and the
   expected frequency of restore tests (in months, 0 when no test is expected).
4. **Declared** part: retention, number of copies, offsite, offline or immutable copy, encryption.
   GLPI cannot check them: they appear as declared in the evidence.
5. Save. To change a profile, edit its fields; to remove it, tick **Delete this profile**, then save.
6. On the **Backup coverage** page, the **Expected backup profiles** frame counts the assets that
   meet their profile, that do not and that have none, then lists the assets with gaps: backups less
   frequent than the profile, no successful backup, restore never tested, too old or failed. Under
   the state of each asset, a green "Meets its profile" badge or its gaps. Each asset follows the
   most precise profile that targets it: computer type, then family, then critical assets only.
7. The gaps change neither the main state of the asset, nor the coverage rate, nor the key risk
   indicator "Critical assets without a recent backup (%)", which still depend on the RPO. On the
   form of control A.8.13, the **Expected backup profiles** frame shows the profiles and the number
   of assets with gaps.

### Step 176: Follow customer satisfaction (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Customer
satisfaction** page (clause 9.1.2 of the standard): it keeps track of what customers think of the
products and services, so that it is analysed and the actions decided are followed.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   173).
2. Click **Record a customer feedback**. Give a **subject** (for example "Annual satisfaction survey"
   or "Complaint about a late delivery"), the **type of feedback** (satisfaction survey, complaint,
   compliment, suggestion), the **customer or segment**, the **date of the feedback** and, if needed,
   the GLPI ticket in which the customer expressed it.
3. For a survey, fill in the **Survey results** part: start of the period covered, number of
   **questionnaires sent**, of **respondents** and the **average score out of 5** (divide a score out
   of 10 by 2).
4. Analyse the feedback: **person in charge of the follow-up**, **analysis and actions decided**, then set the status to
   **Analysed, actions in progress**. A complaint is closed once the **date of the answer to the
   customer** is given. If the cause must be corrected, click **Create the nonconformity**: it is
   attached to ISO 9001, with clause 9.1.2, and its corrective action is followed in the
   nonconformity register.

Above the list, choose the **period of the indicators** (last 3, 6, 12 or 24 months): the number of
feedback items per type, the **average score of the surveys** (weighted by the number of
respondents), the feedback to analyse and the complaints not closed, each leading to the filtered
list.

The **Satisfaction surveys of GLPI tickets** frame shows, without entering anything again, the
surveys GLPI sends when the tickets of your entities are closed: surveys sent, answers and response
rate, average score brought back to 5, satisfied customers (4 or more) and dissatisfied ones (2 or
less). It requires the **Statistics** right of GLPI; surveys are enabled per entity (Administration >
Entities > Assistance). To keep these figures as evidence, click **Record these results**: a
prefilled survey opens, saved only when you add it.

The **Customer feedback to analyse** card can be added to the dashboard. Nothing changes
automatically: the status is always chosen by the user.

### Step 177: Being warned when an expected backup has not arrived (control A.8.13)

A failed backup is visible; a backup that no longer runs at all often goes unnoticed. Every hour,
the alert compares the last successful backup of each asset with its backup profile (see step
175) and sends a notification when it is late. You need
the right of the asset security section and read access to computers; the right to update the
section to enable the alert.

1. First define at least one backup profile (for example "Servers: a successful backup at least
   every 24 hours"). An asset without a profile is not watched.
2. Open Setup > Plugins > GRC Manager, **Assets** tab, frame **Alert when an expected backup has not
   arrived**, right below the profiles.
3. Tick **Warn when an expected backup has not arrived**, then save. The badge turns to "Alert
   enabled" and the GLPI automatic action "backupalert" is enabled (every hour).
4. Recipients are set in the GLPI notification "Expected backup missing" (link **Choose the
   recipients**): by default the CISO group of GRC Manager, and you can add profiles, groups or
   users. Each recipient must be able to read the asset security section and the computers of the
   entity of the assets listed.
5. On each run, one notification per entity lists the late assets: name, last successful backup (or
   "no successful backup known"), expected frequency and profile, with a link to the **Backup
   coverage** page.
6. No repetition: a late backup is reported only once. It is reported again only if it is resolved
   (a successful backup arrives on time, or the profile changes) and then comes back. Nothing is
   changed automatically, and no backup is started.

### Step 178: Hand over a backup evidence report per group of business processes (controls A.8.13 and A.5.30)

For an audit or a customer, the backup coverage page (see step
53) produces a PDF report grouped by business process
category (see step 35). You need the right of the
Asset security section, read access to computers and read access to business processes (Continuity
section). The report only holds the processes and assets of the entities you can see; it is produced
on demand and not stored; each export is recorded in the log.

1. Open Technical security > **Backup coverage**, **Backup evidence report (PDF)** box.
2. Choose a **business process category** (or all) and, if needed, one or more **business
   processes** (Ctrl + click). Leave the list empty for all the processes of the category.
3. Choose the **version**:
   - **Internal**: for the team, with the name of each asset, its last successful backup and allowed
     age (RPO), the backup job and tool, its expected profile and gaps, its last restore test, and
     the file names of the recovery test evidence;
   - **External**: for an auditor or a customer, the same figures without any technical detail.
     Left out: asset names, host names and IP addresses, backup jobs and tools, evidence file names,
     the name of the person who generates the report, and the list of assets without a process (only
     their number). Process and category names remain.
4. Click **Generate the PDF**. The report starts with summary figures (assets concerned, rate of
   recent backups, assets without a recent backup, profile compliance, restore tests, tested
   processes and attached evidence), then a table per category, then each process: RPO, RTO, assets,
   last recovery test (within the objectives or above the RTO or RPO) and whether evidence is
   attached.
5. Without a filter, a last part counts the assets to back up that no process lists: link them in
   the **Dependencies** tab of a process so that they join the right group.

### Step 179: Evaluate suppliers on quality (ISO 9001)

With ISO 9001 active, the control of external providers (clause 8.4 of the standard) is done in the
GLPI supplier form, without a new register: the **Quality** tab is added next to the **Security** tab,
which keeps the questionnaires and supplier risks.

1. You need the **Quality, ISO 9001** right, access to the ISO 9001 standard (see
   173) and read access to suppliers.
2. Open a supplier (**Management > Suppliers**), then its **Quality** tab.
3. In **Evaluate this supplier on quality**, choose the type (**Selection of a new supplier** for a
   first choice, **Periodic re-evaluation** afterwards, or **Re-evaluation after an event**, for
   example after a failed delivery) and the date.
4. Rate the **quality criteria** from 1 (insufficient) to 4 (very good): conformity of the products and
   services delivered, delivery on time, responsiveness and communication, handling of complaints and
   nonconformities, quality management of the supplier. Leave **Not rated** for a criterion that
   does not apply. The score is the average of the rated criteria, out of 100.
5. Choose the **decision**: **Supplier approved**, **Supplier approved with conditions** or
   **Supplier not approved**. The score is only a guide (from 75 approved, from 50 with conditions):
   you take the decision. Unless the supplier is approved, give the **conditions** to meet or the
   **reason**.
6. The **next re-evaluation** is proposed one year later; change it if needed, then click **Record the
   evaluation**. The history of the evaluations stays in the tab, as evidence.

The **Supplier quality evaluations** page of the **Quality (ISO 9001)** section lists the last decision
of each supplier, with a counter per status: not approved, re-evaluation overdue, re-evaluation due
soon (30 days), up to date. Click a counter to filter the list. Without ISO 9001 active, neither the
tab nor the page appear; the evaluations are kept.

### Step 180: Check the licences of the components of your products (control A.5.32)

An SBOM gives the licence of each component (see step 64).
GRC compares these licences with the rules of your organisation: a licence is allowed, to review or
forbidden. You need the right to change the plugin configuration to write the rules, and the right
to change the Asset security section to attach a waiver.

1. Open Setup > Plugins > GRC Manager, **Assets** tab, **Licences of SBOM components** frame.
2. **Licences without a rule**: keep "To review" (recommended). A licence you have not classified
   yet is then never considered allowed.
3. **Add licences**: type SPDX identifiers separated by commas (for example
   `MIT, Apache-2.0, BSD-3-Clause`), choose **Allowed**, then **Add**. The list offered while typing
   is the official SPDX list; an unknown identifier is refused with a message. You can also write a
   licence with its exception (`GPL-2.0-only WITH Classpath-exception-2.0`) or a licence of your own
   organisation (`LicenseRef-...`).
4. **Apply a copyleft family**: choose for example "Network copyleft" and **Forbidden**, then
   **Apply**. One rule is created for each licence of the family (AGPL, EUPL, OSL...); you can then
   remove any of them with its cross.
5. Open an application that has an SBOM (Assets > Appliances), **SBOM and VEX** tab. The header of
   each version shows the forbidden licences (red badge) and those to review (orange badge). The
   **Licences of the components** table lists the components to handle, with the licence at stake.
   In the full list of components, the **Licence rule** column gives the status of each one.
6. To accept a component anyway, create a waiver (GRC > Risks > Waivers), then come back to
   the tab: choose the waiver, the version concerned (or all versions) and click the attach button.
   While the waiver is in progress, the component shows "Covered by a waiver" (blue badge).
7. On the form of control A.5.32 and on the secure development register page, the **Licences of
   SBOM components** box counts the forbidden, to review and allowed licences of the latest version
   of each product.

Reading rules: with `A AND B`, both licences apply and the strictest rule wins; with `A OR B`, you
may choose, the most favourable rule wins. Everything is computed inside GLPI, nothing is sent
outside.

### Step 181: Receive the SBOM and VEX of your suppliers and match them with your inventory (controls A.5.21 and A.8.8)

Vendors and integrators increasingly deliver the software bill of materials (SBOM) of their
products, and VEX documents that say which vulnerabilities of their components really affect you.
GRC keeps them on the supplier's record, in the same tab as for your own products
(64).

1. Open the supplier in **Management > Suppliers**, **SBOM and VEX** tab.
2. In **Import an SBOM**, choose the file you received: CycloneDX in JSON or XML, or SPDX 2.3 in
   JSON. Leave **Product version** empty: it is read from the file (otherwise, type it). The file
   is refused if it is larger than 10 MB, lists more than 10,000 components or is an XML file that
   declares entities.
3. The product card shows its **match with the inventory**:
   - **Matched with the inventory**: a single software matches, by CPE identifier (products and
     aliases of the vulnerability watch), by purl or by name. The link opens the software, and a
     badge tells whether the version is installed and on how many computers;
   - **Ambiguous**: several software have this name (for instance in two entities); choose the
     right one in the list and click **Link to this software**;
   - **Not found in the inventory**: choose the software in the drop-down list, or leave it as is
     if you do not use this product yet.
4. The **known vulnerabilities of the components** are those cited by the file and those the
   vulnerability watch knows for these components and versions. Then import the supplier's VEX
   document in **Import a VEX document** (CycloneDX VEX, OpenVEX or CSAF VEX) and choose the
   product: the status given by the supplier (affected, not affected, fixed, under investigation)
   is shown next to each vulnerability, and the **affected** and **without VEX statement** counters
   of the card change accordingly.
5. When the supplier sends a corrected version of the same bill of materials, import it again: it
   **replaces** the previous one (same product, same version), without duplicates. A software chosen
   by hand stays chosen. The statements of a VEX document imported separately, or typed in the tab,
   are **kept**: the analysis inside the SBOM does not overwrite them. Between two VEX documents,
   the most recent one according to the date written in the document wins, even if it was imported
   first.
6. The supplier's **Security** tab shows an **SBOM missing** badge until a file has been received,
   and the A.5.21 control record counts the suppliers that sent an SBOM.
7. The **licence rules** set for your own products (64)
   also apply to the bills of materials of suppliers: each card shows the forbidden licences and
   those to review, and a waiver can cover a component. The A.5.32 control record counts these
   products with yours.

### Step 182: Link two frameworks directly with a correspondence table

When you follow several frameworks (NIS2 and the NIST CSF, ISO 9001 and NIS2, a group framework you
imported (92) and a built-in one), going through ISO 27001
Annex A to link them loses precision. A correspondence table links the requirements of the two
frameworks directly.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Correspondences between
   frameworks** frame. The frameworks offered follow the enabled frameworks and the active
   standards (170).
2. Prepare a CSV file with one pair of requirements per line and the columns `source_code` (code
   in the source framework, for example `21.2.a` for NIS2), `target_code` (code in the target
   framework, for example `GV.RM-01` for the NIST CSF), `relationship` and `comment` (optional).
   The relationship is `equivalent`, `subset` (the source requirement is covered by the target
   one), `superset` (it covers the target one), `partial`, or empty if the table does not say.
3. If you start from a published table, download it from its publisher, for example the NIST OLIR
   programme (https://csrc.nist.gov/projects/olir) or the ENISA technical implementation guidance
   of Implementing Regulation (EU) 2024/2690
   (https://www.enisa.europa.eu/publications/nis2-technical-implementation-guidance), and check
   its licence. The plugin ships none.
4. In **Import a correspondence table**, give a name, choose the **Source framework** and the
   **Target framework**, fill in the **Source of the table** and its **Licence**, choose the file
   and click **Analyse the file**. Nothing is saved yet.
5. The analysis shows the rejected lines (requirement unknown in the framework, unknown
   relationship, duplicate pair) and the pairs read. When the plugin does not know the list of
   requirements of a framework (a management-system standard for example), a warning says that the
   codes are kept as written. Click **Confirm the import**.
6. Look-ups are done in the plugin menu, **Regulations > Correspondences between frameworks**. In **Correspondences of a requirement**, choose a framework,
   type a requirement code and click **Search**: every table that contains this requirement is
   shown, in both directions, with the relationship seen from the requirement you searched. The
   code may be typed in lower case.
7. The **Imported correspondence tables** list gives the number of pairs, the source and the
   licence of each table; click its name to read its pairs. Tables are deleted in the settings;
   import and deletion are written to the audit log.

### Step 183: Import a correspondence table published in the OSCAL format

Some publishers release their correspondence tables in the NIST OSCAL Control Mapping format
(`mapping-collection` object) rather than as a spreadsheet. The same block as for CSV
(182) imports them without any conversion.

1. Download the table from its publisher, as a JSON, XML or YAML file, and check its licence. The
   file must not exceed 2 MB. NIST publishes the description of the format:
   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/
2. If one of the two frameworks is an OSCAL catalog, import it first as a custom framework
   (92): its controls keep their OSCAL identifier, so that
   `ac-2.1` is recognised as the control `AC-02(01)`.
3. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Correspondences between
   frameworks** block. Name the table and choose the **Source framework** and the **Target
   framework**: the catalog addresses written in the file are never opened, you say which frameworks
   of the plugin they stand for.
4. Choose the file in **CSV or OSCAL file** and click **Analyse the file**. If the **Source of the
   table** is empty, the title of the OSCAL document is used.
5. The file is checked against the official OSCAL 1.2.3 schema: a file that does not comply is
   refused as a whole, with the reason. An XML file that declares a DOCTYPE or entities is refused.
6. The analysis lists the rejected entries, identified by their number (**OSCAL entry**):
   `no-relationship`, a part of the text of a control (`statement`) instead of a whole control, an
   unknown relationship or one from another vocabulary, a requirement unknown in the framework. The
   relationships `equal-to` and `equivalent-to` become "equivalent", `subset-of` "covered by the
   other one", `superset-of` "covers the other one" and `intersects-with` "partial overlap".
7. Click **Confirm the import**. The table can then be read in **Regulations > Correspondences
   between frameworks**, like a table imported from CSV.

### Step 184: Project an assessment onto another framework

Once a correspondence table is imported (182), the
assessment of a framework can be read in another one: for example the state of your ISO 27001
controls seen from NIS2, or from the security framework of your group.

1. Open **Regulations > Correspondences between frameworks**, **Project an assessment onto another
   framework** frame.
2. In **Assessment of**, choose the source: ISO 27001 (Statement of Applicability of the active
   entity, with its evidence) or a custom framework (its self-assessment). The other built-in
   frameworks have no assessment of their own: their state is already shown in **Assessment by
   framework**. In **Projected onto**, choose the target, then click **Preview**.
3. The badges count the requirements of the target by deduced level. A requirement is **met** only
   if a source requirement that fully covers it (equivalent, or broader) is implemented; it is
   **partially met** if a linked requirement is done or in progress without covering it fully. The
   **Deduced from** column gives, for each requirement, the source requirements, their relationship,
   their state and the table used; **No correspondence** flags the requirements that no table links.
   The preview changes nothing.
4. If the target is a custom framework you can edit, check the requirements to fill in (only those
   not yet assessed can be checked) and click **Copy the checked levels into the assessment**. An
   existing assessment is never replaced; the comment of each copied requirement names the source,
   and the copy is written to the audit log.

### Step 185: Control design and development (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Design and
development projects** page (clause 8.3 of the standard): each new product or service designed has a
file that follows a planned and controlled path, from planning to validation, with its evidence.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   173).
2. Click **Open a design file**. Give the **product or service designed** (for example "New customer
   portal"), the **design manager** and, if needed, the **GLPI project** that carries the schedule,
   the tasks and the team. From a GLPI project, the **Design and development projects** tab opens a
   file already linked to the project.
3. Describe the **planning** (8.3.2: planned stages and controls, people and teams involved, start
   and target dates), the **inputs** (8.3.3: functional and legal requirements, standards, lessons
   from previous designs) and, later, the **outputs** (8.3.5: specifications, plans, acceptance
   criteria).
4. In the **Reviews, verifications, validations and changes** tab, record each **design review**,
   **verification** and **validation** (8.3.4) with its date, what was checked and the **result**
   (conforming, actions needed, not conforming). Unless the result is conforming, the actions decided
   are required. A **design change** (8.3.6) is recorded with its reason and the person who
   authorised it.
5. Attach the minutes, test reports and plans in the GLPI **Documents** tab.
6. If a check finds a problem, click **Create the nonconformity**: it is attached to ISO 9001, with
   clause 8.3, and its corrective action is followed in the nonconformity register. You can also link
   an existing nonconformity.
7. The **Steps of the design** box shows what is done. The file can only be set to **Completed,
   design validated** once every step is done: planning, inputs and outputs, at least one review and
   one verification, and a conforming validation.

The list shows a counter per status; its filters and its CSV and PDF exports are those of GLPI. The
**Designs in progress** card can be added to the dashboard. Nothing changes automatically: the status
is always chosen by the user.

### Step 186: Take care of property entrusted by customers and providers (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Customer or external
provider property** page (clause 8.5.3 of the standard): equipment, software, documents or data lent
by a customer or a provider are identified, checked on reception, protected while they are in your
care, then returned; the owner is informed of any loss or damage.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   173).
2. Click **Record a property received**. Describe the **property entrusted** (for example "Test server
   lent by the customer"), the **owner type** (customer or external provider) and the **owner**: a
   GLPI supplier, or just its name. If the property is in the GLPI inventory, choose the **item**
   (computer, device, software, document…): the inventory is not copied. From an inventory item or a
   supplier, the **Customer or external provider property** tab opens a prefilled record.
3. Note the **reception date**, the **condition on reception**, the **protection agreed** (storage,
   access, confidentiality) and the **planned return**. A planned return that has passed is shown on
   the record.
4. If the property is lost, damaged or becomes unusable, record it in the **Losses, damage and
   unusable property** tab, with the date the **owner was informed**. If they are not informed yet,
   the **Owner informed** button of the tab records the date later. Attach photos and reports in the
   **Documents** tab.
5. Click **Create the nonconformity** to follow the corrective action: it is attached to ISO 9001,
   with clause 8.5.3. You can also link an existing nonconformity.
6. Set the property to **Returned to its owner** (with the return date) or **Lost or unusable** (after
   recording the event). Both statuses require the owner to have been informed of every event.

Personal data entrusted by a customer is also described in the record of processing activities. The
list shows a counter per status; its filters and exports are those of GLPI. The **Entrusted property
held** card can be added to the dashboard. Nothing changes automatically.

### Step 187: Add ISO 27017 and ISO 27018 (cloud) to the ISO 27001 statement of applicability

A cloud service provider certified ISO 27001 often adds the controls of ISO/IEC 27017 (security of
cloud services) and ISO/IEC 27018 (personal data in the public cloud, when it acts as a processor) to
its statement of applicability, and has them audited with its certificate. Both frameworks are
disabled by default and are only offered when the ISO 27001 standard is active
(170).

1. In the plugin configuration, **Frameworks** tab, open the **ISO standards** family. Tick
   **ISO/IEC 27017:2026**, **ISO/IEC 27018:2025** or both, then click **Save**.
2. Open the **Reference frameworks** page: one card per standard lists the cloud-specific controls of
   ISO 27017 (`CLD.5.38`, `CLD.5.39`, `CLD.8.35`, `CLD.8.36` and the monitoring of Annex B) and the
   principles of ISO 27018 (`PII.1` to `PII.11`), with the linked Annex A controls (clickable) and the
   plugin modules that already produce evidence.
3. On an Annex A control, a badge ("ISO 27017 CLD.5.38", "ISO 27018 PII.11") shows what it covers.
   The state of each cloud control is deduced from the linked Annex A controls: it appears in the
   per-framework assessment and in the per-framework rate of the dashboard.

ISO standards are protected by copyright: the plugin only uses the control numbers of ISO 27017 and
its own titles. For ISO 27018, `PII.1` to `PII.11` follow the order of the ISO/IEC 29100 principles:
they are references of the plugin, not the numbers of the standard. To work with the exact text your
organisation bought, import it as a custom framework (92). The
mapping to Annex A is indicative: review it with your auditor.

### Step 188: Following ISO/IEC 20000-1 (IT services) with the evidence of GLPI

ISO/IEC 20000-1 is the standard for the IT service management system: catalogue, service levels,
incidents, requests, problems, changes, releases, assets and configuration. GLPI already manages all
these items: the plugin relies on them to bring the evidence of clause 8. The framework is disabled by
default.

1. In the plugin configuration, **Frameworks** tab, open the **ISO standards** family. Tick
   **ISO/IEC 20000-1:2018**, then click **Save**.
2. Open the **Reference frameworks** page: the **ISO/IEC 20000-1:2018: IT service management** card
   lists the requirements of clauses 4 to 10, those of clause 8 grouped by process (service portfolio,
   relationships and commitments, design and changes, resolution and fulfilment, service assurance).
   Each row shows the related ISO 27001 Annex A controls, when the link is obvious, and the modules of
   the plugin that help meet it (audits, management reviews, nonconformities, risks, suppliers).
3. Below the card, **ISO/IEC 20000-1: evidence drawn from GLPI** computes one indicator per process on
   the data of your entities: incidents and requests opened and the share within the time to
   resolve, problems in progress with a documented cause, approved changes, changes with a deployment
   plan and a backup plan (GLPI has no release object of its own), SLAs and OLAs defined, catalogue
   categories and forms, assets in the inventory and applications linked to assets. Choose the
   **period** (1, 3 or 12 months), then click **Update**.
4. The **See in GLPI** link of each row opens the matching GLPI search, for example the incidents whose
   time to resolve is exceeded. Keep the result as evidence for the audit.

The indicators are computed read only: nothing is written in GLPI. A row whose items your profile
cannot read (all tickets, problems or changes) shows a padlock instead of a figure. The state of each
requirement linked to Annex A also appears in the assessment by framework and in the rate by framework
of the dashboard.

The standard is protected by copyright: the plugin only uses the clause numbers and summaries written
by the project. To work with the exact text your organisation bought, import it as a custom framework
(92).

### Step 189: Assess occupational hazards and risks (ISO 45001)

With ISO 45001 active (plugin configuration, **General** tab, active standards), the GRC menu has a
**Health and safety (ISO 45001)** section. Its first page, **Occupational hazards and risks**, is the
register of the risks to the health and safety of workers (clause 6.1.2 of the standard). In France,
it can serve as the single risk assessment document: the CSV or PDF export of the list gives the
inventory by work unit.

1. Give the right to your health and safety manager: **Administration > Profiles**, **GRC Manager**
   tab, row **Health and safety, ISO 45001**, and the **Access** box of the row **Standard: ISO
   45001**. At installation, only the Super-Admin has this right. The row is only offered when ISO
   45001 is active.
2. Click **Record a risk**. Describe the **risk** (for example "Fall when carrying boxes down the
   stairs"), the **work unit** (a team, a workshop, a trade or a work situation), the GLPI location if
   needed, the **type of hazard**, the **exposure situation** and the number of **people exposed**.
3. Rate the risk without taking the measures in place into account: **severity** and **probability**
   from 1 to 4. The score (severity x probability) gives the level: high from 9, medium from 4. This
   grid is a default choice: the employer chooses the method.
4. Describe the **measures in place**, then the **residual rating** (the risk that remains with these
   measures). It cannot exceed the initial rating; the current level follows it once it is given.
5. Plan the prevention **actions** with their **type**, from the most to the least effective following
   the general principles of prevention: avoid the risk, combat it at source, replace what is
   dangerous, collective protection, organisation and instructions, and last personal protective
   equipment. Give the **due date** and the **person in charge**, then set the status to **Actions in
   progress**. A risk is **Controlled** when the measures in place and the residual rating are given.
   A high risk treated only by personal protective equipment is flagged on the form.
6. Give the date of the **last update**: the assessment is reviewed at least once a year, and after
   any significant change or accident, with the workers concerned. If a measure is missing or an action
   was not carried out, **Create the nonconformity** attaches it to ISO 45001 (clause 6.1.2).

Above the list, one card per current level filters the list; two counters show the actions past their
due date and the risks not updated for more than 12 months. The **High occupational risks** card can
be added to the dashboard. Nothing changes automatically: the status is always chosen by the user.
Public sources (in French): INRS,
[occupational risk assessment](https://www.inrs.fr/demarche/evaluation-risques-professionnels),
[single risk assessment document](https://www.inrs.fr/demarche/document-unique) and
[general principles of prevention](https://www.inrs.fr/demarche/principes-generaux).

### Step 190: Follow accidents, incidents and near misses (ISO 45001)

The **Health and safety (ISO 45001)** section has a second page, **Accidents, incidents and near
misses** (clause 10.2 of the standard): each event is recorded there, its causes analysed and the
actions followed. The home page of the section leads to both pages.

1. You need the **Health and safety, ISO 45001** right and access to the ISO 45001 standard (see
   189).
2. Click **Record an event**. Give a **subject** (for example "Slip on a wet floor in the warehouse"),
   the **type** (accident with lost time, without lost time, commuting accident, incident without
   injury, near miss, dangerous situation reported), the **date**, the work unit, the location, the
   **facts** and the **immediate measures**.
3. **No names and no health information** (nature of the injury, diagnosis): they stay in the file of
   the human resources and occupational health service. Only give the **declaration reference** and,
   for an accident with lost time, the **days lost**.
4. Analyse the event with the people concerned: **analysis of the causes**, **actions decided**,
   **person in charge of the follow-up**, then set the status to **Analysed** and then **Closed**. Link
   the **occupational risk** of the register to update its assessment. If a corrective action is
   needed, **Create the nonconformity** attaches it to ISO 45001 (clause 10.2).

Above the list, choose the period (3 to 24 months) and enter the **hours worked** over the period: the
page computes the **frequency rate** (accidents with lost time x 1,000,000 / hours worked) and the
**severity rate** (days lost x 1,000 / hours worked), following the formulas published by
[INRS](https://www.inrs.fr/demarche/atmp/statistiques-nationales.html) (in French). The hours are not
saved. One card per type of event and the events to analyse lead to the filtered list; the **Work
accidents and incidents to analyse** card can be added to the dashboard.

Worker consultation and legal health and safety obligations are followed with the existing modules:
compliance obligations and custom frameworks attached to ISO 45001, which the organisation can import
itself.

### Step 191: Run the QRQC meeting of a team

The **Health and safety (ISO 45001)** section also offers **Team QRQC boards**: one board per field
team (production, logistics, maintenance, support) for its short meeting, every day or every week. The
board uses what the plugin already knows: nothing is entered twice.

1. You need the **Health and safety, ISO 45001** right and access to the ISO 45001 standard (see
   189).
2. Click **Create a team board**. Give the name of the **team**, its GLPI **group** and the
   **location** or **work unit** used in the register of accidents (see
   190). Optionally choose the **indicator followed**
   every working day, its unit, its **target** and the expected direction (above or below).
3. Open the board with its button. The arrows change the week.
4. **Safety** (green): the cross of the month shows the accidents (red) and the alerts (orange) of the
   register. Click a grey day to validate it as a **safe day** (green). The **+ Accident**, **+ Near
   miss** and **+ Dangerous situation** buttons record the event in the register, without any name,
   so that it is analysed there.
5. **Objectives of the week** (blue): three at most, moved from **To do** to **In progress** and then
   **Achieved**, linked if needed to an objective of the management system.
6. **Performance** (yellow): enter the value of each day; the bar turns green when the target is met,
   red otherwise.
7. **Actions** (grey): **New action** creates a nonconformity attached to ISO 45001 (problem, action,
   person in charge, due date); **Follow** adds an existing nonconformity to the board. Each action
   moves through four steps up to **effectiveness verified**; late actions are flagged.
8. **State of mind** (purple): at the end of the meeting, everyone taps one of the five faces, one
   after the other on the same screen. The vote is **anonymous**: only the face is kept. The average
   of the week is compared with the previous week.
9. **Run the meeting**: **Start the meeting** starts the timer; the current zone is outlined and the
   board moves to the next one by itself with a sound signal (4, 3, 3, 3 and 2 minutes, to change in
   the settings of the board). **Full screen** and **Dark theme** help on a large screen on the shop
   floor.
10. **Close the meeting** records the date, the duration (filled in by the timer), the facilitator and
    the number of people present. **Report of the week** opens a page to print, save as PDF or
    download as HTML: it is the evidence of the consultation and participation of workers
    (ISO 45001, 5.4) and of the follow-up of actions.

### Step 192: Recording environmental aspects and impacts (ISO 14001)

With ISO 14001 active (plugin configuration, **General** tab, active standards), the GRC menu has an
**Environment (ISO 14001)** section. Its first page, **Environmental aspects and impacts**, is the
register of what your activities, products and services do to the environment (clause 6.1.2 of the
standard).

1. Give the right to your environmental manager: **Administration > Profiles**, **GRC Manager** tab,
   **Environment, ISO 14001** row, and the **Access** box of the **Standard: ISO 14001** row. At
   installation, only Super-Admin has this right. The row is offered only when ISO 14001 is active.
2. Click **Record an aspect**. Describe the **aspect** (for example "Electricity used by the server
   room"), the **activity, product or service** concerned, the site if needed, the **type of aspect**,
   whether it is **direct** (under your control) or **indirect** (at a supplier or customer you can
   influence) and the **impact** on the environment.
3. Choose the **operating condition**: normal, abnormal (start-up, shutdown, maintenance) or emergency
   situation (accident, spill, fire).
4. Rate the **severity** and the **frequency** from 1 to 4. Link the **compliance obligation** that
   applies (a law, an order, a permit, a commitment, recorded first in the register of obligations) and
   tick **Concern of interested parties** when neighbours, customers, employees or authorities have
   expressed one.
5. The **significance** is computed when you save: the aspect is significant when severity x frequency
   reaches 9, when an obligation is linked, when interested parties have a concern, or for an emergency
   situation of severity 3 or more. The form shows the reason. This grid is a default choice: your
   organisation chooses its criteria.
6. Describe the **controls in place** and how effective they are, plan the **actions** with their **due
   date** and the **person in charge**, then set the status to **Actions in progress**. An aspect is
   **Controlled** when its controls are described and effective. A significant aspect without effective
   control or planned action is flagged on the form. When a control fails or an obligation is not met,
   **Create the nonconformity** attaches it to ISO 14001 (clause 6.1.2).

Above the list, four counters show the significant aspects, those still to treat, the emergency
situations and the overdue actions. The **Significant environmental aspects** card can be added to the
dashboard. Nothing changes automatically: the status is always chosen by the user. Public criteria
followed: [EMAS Regulation (EC) No 1221/2009, Annex I points 4 and
5](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:02009R1221-20190109).

### Step 193: Preparing the response to environmental emergencies (ISO 14001)

The **Environment (ISO 14001)** section has a second page, **Emergency preparedness and response**
(clause 8.2 of the standard). It prepares the response to the emergencies that can reasonably happen on
your sites (fuel or chemical spill, leak of refrigerant gas, fire and its extinguishing water, flood)
and keeps track of the exercises that test it.

1. From an aspect in an **emergency situation**, click **Prepare the response to this emergency
   situation**: the form opens with the aspect, its name and its location already filled in. You can
   also start from **Prepare an emergency situation** above the list.
2. Describe **what can happen** and the **consequences for the environment**.
3. Fill in the **prepared response**: the **response equipment and resources** (spill kit, retention
   tray, shut-off valve, extinguishers: where they are and who checks them), the **response actions**
   step by step, the person who **triggers and coordinates the response** and the **authorities and
   services to alert**. While one of these four points is missing, the form says that the response is
   not ready.
4. When the situation can also become a crisis for the organisation, link its **crisis scenario** from
   the continuity plan (Crisis and continuity section).
5. Choose how often to run **exercises** (12 months by default, 36 at most). After each exercise (a
   drill, a desk exercise or a real event handled), record its **date**, its **result** and the
   **lessons learned**, required when the response did not fully work. Attach the report in the
   **Documents** tab. The date of the **next exercise** is computed when you save.
6. When an exercise showed a gap, **Create the nonconformity** attaches it to ISO 14001 (clause 8.2).

Above the list, the counters show the exercises never done or overdue, the responses not fully
described and the significant emergency aspects without a prepared response. The **Environmental
emergency exercises due** card can be added to the dashboard. Public reference for the contents of an
internal emergency plan and for testing plans at least every three years: [Seveso III Directive
2012/18/EU, article 12 and Annex IV](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32012L0018).

### Step 194: Following environmental performance indicators (ISO 14001)

The third page of the **Environment (ISO 14001)** section, **Environmental performance indicators**,
follows with figures the energy and water used, waste, materials and emissions, and links these
figures to the environmental objectives (clauses 6.2 and 9.1.1 of the standard).

1. First create the environmental objective (**Nonconformities and improvement** section, **Objectives** page), attached to ISO
   14001, with its numeric target if you have one.
2. From a significant aspect, click **Follow this aspect with an indicator**: the form opens with the
   aspect, its area and its location already filled in. You can also start from **Add an indicator**
   above the list.
3. Give the name of the indicator, its **area**, its **unit** (MWh, m3, t, kg CO2e, percentage) and the
   **expected direction**: lower is better (consumption) or higher is better (share recycled).
4. Describe the **data source and calculation** (invoices, collection slips, meter readings) and choose
   who is **responsible for the measurement**.
5. Link the **objective**, then record the **baseline value** and the **target value**.
6. At each measurement, replace the **last value** and its date. The previous value is kept to show the
   trend, and the new value is added to the measurements of the linked objective when you can modify
   it: the trajectory of the objective fills in by itself.
7. When a target is missed or a measurement was not made, **Create the nonconformity** attaches it to
   ISO 14001 (clause 9.1.1).

Above the list, the counters show the measurements never made or overdue, the targets not reached, the
indicators without an objective and the significant aspects without an indicator. The **Environmental
indicators to measure** card can be added to the dashboard. Public reference for the core indicator
areas: [EMAS Regulation (EC) No 1221/2009, Annex
IV](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:02009R1221-20190109).

### Step 195: Make policies available in "My policies"

"My policies" (a tab of each user's preferences, next to **Policies to read**) is the read-only
library of approved policies: everyone finds there, at any time, the policies meant for them, in
their version in force, without any right on the plugin.

1. In **Setup > Plugins > GRC Manager**, **People** tab, **Types of policies in "My policies"**
   block, tick the types you use and add your own, one per line.
2. On each policy form, choose its **Type of policy**, and give it a short **Code** (for example
   POL-SI-001) so that it is easy to find.
3. Choose its **Confidentiality**:
   - **Public**: every person logged in to the entity sees it, even without a distribution (IT
     charter, general security policy, health and safety);
   - **Internal** (default): only the people who received its distribution see it;
   - **Restricted**: its recipients, its owner and the people who can edit policies.
4. For a sensitive policy, tick **Log consultations**: each opening is then recorded (who, when,
   which version) in the **Consultation log** tab of the policy. These are personal data: tell the
   readers; the reading page reminds them.
5. Set the **retention period** of this log in the same configuration block (365 days by
   default, 0 for no limit, 3650 days at most). Every day, the automatic action
   **policyconsultationretention** deletes the older entries, and the entries of a user purged
   from GLPI go with them. Record this processing in your record of processing activities:
   purpose "prove that the readers had access to the sensitive policies", data subjects "readers
   of the policies", data "identifier, date and version read", recipients "policy managers",
   period "the one set here".

In "My policies", readers search by code, by name or by a word of the text (case and accents
ignored) and filter by type. An excerpt shows the passage found. Only the policies meant for them
are searched: a policy reserved for top management never appears, neither in the results nor in
the counts.

### Step 196: Managing energy with ISO 50001

First activate the standard: plugin configuration, **General** tab, **Active standards** box, tick
**ISO 50001: energy**. Then give the profiles concerned access to the standard and the right of the
**Energy** section (**GRC Manager** tab of the profiles). The **Energy (ISO 50001)** section then
appears in the GRC menu.

1. Open **Significant energy uses** and click **Add an energy use**. Write for example "Main server
   room", the energy (electricity), the type of use, an estimate of the yearly consumption in kWh
   (invoices, meter readings, power multiplied by running hours) and the GLPI location.
2. Tick **Significant energy use** if the use weighs heavily in the consumption or can be clearly
   improved, and say why. Describe the variables that make the consumption change (outside
   temperature, production, occupancy) and the people whose work affects it. Record the date of the
   review: the next one is calculated (12 months by default).
3. From the energy use, **Follow this use with an indicator** opens an energy performance indicator
   already linked to it. Give the unit (kWh, kWh per m2, kWh per unit produced), the **energy
   baseline** (value and period, often a full year), how the values are normalised, the target and
   its date, and the data source.
4. At each measurement, replace the **last value** and its date: the trend and the change compared
   with the baseline appear at the top of the form, and the value is added to the measurements of
   the linked objective.
5. **Plan an action for this use** (or **Plan an action to improve it** from an indicator) creates an
   action of the energy action plan: owner, deadline, expected savings in kWh per year and how the
   result will be checked. Once the action is done, record the savings observed.
6. The **ISO 50001 requirements** page summarises clauses 4 to 10 in our own words and leads to the
   screen that helps answer each one. It also recalls the obligation of [Directive (EU) 2023/1791,
   Article 11](https://eur-lex.europa.eu/eli/dir/2023/1791/oj): an energy management system above an
   average yearly consumption of 85 TJ, by 11 October 2027 at the latest.

When a review was not made, a target is missed or an action is late, **Create the nonconformity**
attaches it to ISO 50001. The **Significant energy uses**, **Energy indicators to measure** and
**Overdue energy actions** cards can be added to the dashboard.

### Step 197: Recording energy consumption

The **Energy consumption readings** page of the **Energy (ISO 50001)** section keeps the energy
actually consumed, period by period. It is used to measure the indicators and to know where the
organisation stands against the thresholds of the EU directive.

1. From the form of an energy use, **Enter a consumption reading** opens a reading already linked to
   the use, with its energy and location. Give the start and the end of the period (one year at
   most), the quantity and its unit.
2. For kWh, MWh, GWh, Wh and GJ, the equivalent in kWh is calculated. For m3 of gas, litres of fuel
   or kg of pellets, copy the kWh shown on the invoice of the supplier: the plugin does not guess the
   calorific value.
3. If useful, link the reading to an item of the GLPI inventory, for example the PDU or the rack of
   the server room whose meter gives the value.
4. For several invoices, click **Import a CSV file**: columns start, end, quantity and unit are
   required, energy, kwh, use, location, asset and comment are optional. Leave **Simulation** ticked
   to check the result, then untick it and analyse the file again. A reading already present is not
   created again; an unknown use, location or item is reported with its line number.
5. At the top of the list, the counters give the kWh and TJ of the last 12 months, the last day
   recorded and the significant uses without a recent reading. The **ISO 50001 requirements** page
   shows the recorded consumption next to the reminder of the directive.

The **Significant energy uses without a reading for 12 months** card can be added to the dashboard.

### Step 198: Assess your products against the Cyber Resilience Act

The Cyber Resilience Act (Regulation (EU) 2024/2847) applies to manufacturers of products with
digital elements: software, connected devices, applications sold in the European Union. Reporting
actively exploited vulnerabilities and severe incidents has applied since 11 September 2026; every
other obligation, including the essential requirements of Annex I, applies from 11 December 2027.

1. In the plugin configuration, **Frameworks** tab, open the **European regulations** family, tick
   **Cyber Resilience Act (UE 2024/2847)**, then click **Save**.
2. Open the **Reference frameworks** page: the Cyber Resilience Act card shows the deadlines (with
   the number of days left) and the 22 requirements of Annex I, with the linked ISO 27001 Annex A
   controls. Click **Assess the products**.
3. In **Regulations > CRA products**, click **Add a product**. Give its name and version, link it to
   its GLPI **appliance** (the one where you import its SBOM and VEX statements, see
   64), give the end of its support period, the
   vulnerability reporting contact and the address of the coordinated disclosure policy. You can
   also start from the **Cyber Resilience Act** tab of the appliance or the software.
4. In the **Documents** tab of the product, attach your evidence: risk assessment, security test
   reports, disclosure policy, published security advisories.
5. In the **Annex I assessment** tab, choose the status of each requirement and its evidence among
   the documents of the product, then click **Save the assessment**. A requirement of part I,
   points 2 (a) to (m), may be **not applicable** when the risk assessment of the product shows it:
   the justification is then required. The requirements of part II show what GRC already knows:
   imported SBOMs, VEX statements still "affected", reporting contact and support period.
6. The compliance rate of each product appears in the register and the tab; the overall rate appears
   in **Regulations > Assessment by framework**.

The requirements are summarised by this project; only the text published in the Official Journal of
the European Union is authentic. The mapping to Annex A is indicative.

### Step 199: Carry out an access or erasure request (GDPR) in GLPI

A data subject request follows its deadline in the register; the **Execution in GLPI** tab of the
request helps to handle it.

1. Open the request, **Execution in GLPI** tab. Check the identity of the person, then choose their
   **GLPI account** and save. If they have no account, there is nothing to do in GLPI.
2. The **Where the person appears** frame counts their data by category, in the entities of your
   session: account, tickets, followups, documents, assigned equipment, reservations, history, and
   the records of the plugin (policy acknowledgements, training...). Each link opens the details.
3. **Right of access**: **Attach the report (PDF)** adds to the request, Documents tab, a readable
   report of their data; **Download the data (JSON)** gives the same content for a machine. These
   files contain personal data: send them only to the person, by a secure channel.
4. **Right to erasure** (request of type "Erasure"): **Prepare the anonymization (preview)** shows
   what will be changed and what will be kept, with the reason. Nothing is done at this step. If the
   account comes from a directory (LDAP), remove the person from the directory first.
5. Tick the confirmation box, and if needed **Also set the request to "Answered"**, then
   **Anonymize the account**. The tickets and the equipment keep their links; the account is
   disabled and renamed according to the model set in **Setup > Plugins > GRC Manager**, **People**
   tab. A report is attached to the request and the action is recorded in the audit log.

You need the right to update the request; the anonymization also needs the right to permanently
delete in the GDPR register and the right to update the account.
