### Choisir les normes gérées par le plugin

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
plus affiché dans l'onglet **GRC Manager** des profils, sans être modifié. Chacun voit le nouveau
menu à la page suivante qu'il ouvre, sans se reconnecter.

Le **Tableau de bord** et la page **Référentiels** nomment les **Autres normes disponibles**, celles
qui ne sont pas actives. Avec le droit de modifier la configuration du plugin, le bouton **Activer
une norme** mène au réglage ; sinon, la ligne invite à demander à l'administrateur. **Masquer** la
retire sur votre navigateur, jusqu'à ce que la liste change. Pour la masquer à tout le monde,
décochez **Citer les normes inactives** dans l'encadré **Normes actives**.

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
