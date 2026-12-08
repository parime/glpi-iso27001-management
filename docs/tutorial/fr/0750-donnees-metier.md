### Décrire les données métier utilisées par vos processus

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
