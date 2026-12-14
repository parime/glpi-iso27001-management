### Importer un registre des traitements rempli dans le modèle de la CNIL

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
