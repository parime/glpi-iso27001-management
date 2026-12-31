### Exporter les mesures bloquées et être prévenu des compétences et des licences

**Filtrer et exporter les mesures bloquées.**

1. Ouvrez **Mesures bloquées** dans la barre d'onglets de la rubrique Conformité.
2. Dans la liste des catégories, choisissez par exemple **Politique**, puis **Filtrer** : la page ne montre et ne
   compte plus que les blocages de cette catégorie. **Retirer le filtre** revient à toutes les
   catégories.
3. Cliquez sur **Exporter (CSV)** : le fichier contient les blocages affichés, avec le même filtre
   et le même tri. Il s'ouvre dans un tableur.

La page signale aussi :

- une politique **en attente d'approbation** ou **refusée** (A.5.1) ;
- la **Déclaration d'Applicabilité non approuvée**, affichée une seule fois en haut de la page ;
- avec le plugin Docker Inventory : un import trop ancien (A.5.9), des images vulnérables (A.8.8),
  une configuration à risque ou une exception expirée (A.8.9) ;
- avec le plugin AssetSign : les fiches de remise ou de restitution expirées sans signature (A.5.9,
  A.5.10, A.5.11) et la charte informatique que tout le monde n'a pas signée (A.5.10, A.6.3).

Vous ne voyez et n'exportez que ce que vos droits GLPI et vos entités permettent de lire.

**Prévenir le responsable hiérarchique d'un écart de compétence.** Le responsable hiérarchique est
celui de la fiche de l'utilisateur dans GLPI.

1. Ouvrez **Configuration > Notifications > Notifications**, puis « GRC Manager - Competence gaps
   without planned training ».
2. Dans l'onglet **Destinataires**, ajoutez **Responsable hiérarchique de la personne**. Il reçoit
   les écarts de ses collaborateurs, à condition d'avoir le droit de lire les compétences.

Chaque destinataire reçoit les écarts des entités qu'il peut lire. Un écart comblé puis réapparu, par
exemple après l'expiration d'une formation, est signalé de nouveau.

**Être prévenu avant l'échéance d'une licence logicielle.**

1. Dans la configuration du plugin, onglet **Parc**, trouvez **Alerte avant l'échéance d'une licence
   logicielle** (désactivée par défaut).
2. Activez **Prévenir avant l'échéance d'une licence utilisée**, puis **Enregistrer**. Le nombre de
   jours se règle dans le bloc des licences surveillées, juste au-dessus.
3. Une fois par jour, GLPI envoie une notification par entité, au groupe RSSI par défaut. Une licence
   est signalée une seule fois par date d'échéance.

GLPI a aussi sa propre alerte de licences, dans les notifications de l'entité : n'activez que l'une
des deux pour éviter les courriels en double.
