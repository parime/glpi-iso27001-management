### Retrouver les incidents de sécurité et la crise dans Assistance

Tout ce qui sert à traiter un incident ou une crise se trouve dans le menu **Assistance**, à côté
des tickets, des problèmes et des changements :

1. **Assistance > Incidents de sécurité**, juste après **Changements**. Les onglets en tête de la
   liste ouvrent les outils de l'incident : **Playbooks de remédiation**, **Import des alertes EDR**
   (fichier CSV d'une console EDR ou XDR, et revue des alertes SentinelOne) et **Journal d'audit de
   sécurité**. Les notifications aux autorités se font depuis la fiche de l'incident.
   Le journal d'audit montre les entrées des entités sélectionnées dans la session. Les entrées sans
   entité connue (réglages généraux, entrées écrites avant la version qui enregistre l'entité)
   demandent un profil donné sur l'entité racine avec ses sous-entités. **Vérifier l'intégrité** porte
   toujours sur tout le journal ; sans accès à tout le journal, seul le résultat est affiché et
   l'export CSV ne contient pas les empreintes.
2. **Assistance > Crise et continuité** s'ouvre sur une page d'accueil à cartes groupées :
   **Se préparer** (processus métier et BIA, scénarios de crise), **S'entraîner** (exercices de
   crise, programme des tests de reprise, avec les tests en retard ou en échec) et **Communiquer**
   (modèles de messages de crise). Chaque carte n'apparaît qu'avec le droit de son écran.
3. Connecteur SentinelOne : l'adresse de la console, le jeton et **Tester la connexion** restent dans
   **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**. Le bouton **Lire
   maintenant**, le résultat de la dernière lecture et les agents sans ordinateur GLPI sont sur la
   page **Import des alertes EDR**, au-dessus des alertes à examiner.

Le menu est gardé dans la session : la nouvelle organisation apparaît à la connexion suivante.

**Message d'erreur du webhook sur un suivi ou une solution.** Si un webhook de GLPI est actif sur les
suivis ou les solutions, GLPI affiche en rouge un message « ... erreur est survenue lors du déclenchement
du webhook... » quand un suivi ou une solution est ajouté, modifié ou supprimé sur un incident de sécurité, à
la main ou par GRC Manager. **Le suivi ou la solution est bien enregistré** : seul le webhook ne part pas.

- **Pourquoi** : pour un suivi ou une solution, les webhooks de GLPI connaissent seulement les tickets, les
  changements et les problèmes. GRC Manager ne peut pas y ajouter ses incidents, ni retirer ce message sans risquer d'en cacher un autre.
- **Pour l'éviter** : un webhook suit seulement les éléments de son entité, et de ses sous-entités si
  l'option est cochée. Placez les incidents de sécurité dans une entité que le webhook ne couvre pas, ou
  désactivez les webhooks sur les suivis et les solutions s'ils ne servent pas. Un filtre sur le webhook ne
  suffit pas : GLPI l'applique après l'erreur.
