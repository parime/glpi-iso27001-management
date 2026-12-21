### Tenir le registre des traitements au format du modèle de la CNIL (RGPD, article 30)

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
