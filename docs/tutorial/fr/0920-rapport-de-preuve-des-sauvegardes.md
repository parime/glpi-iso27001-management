### Remettre un rapport de preuve des sauvegardes par groupe de processus (mesures A.8.13 et A.5.30)

Pour un audit ou un client, la page de couverture des sauvegardes (voir étape
{{step:0440-prove-important-assets-are-backed-up}}) produit un rapport PDF regroupé par catégorie de
processus métier (voir étape {{step:0305-group-business-processes-by-category}}). Il faut le droit de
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
