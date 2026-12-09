### Relier Sophos Central (lecture seule) pour les alertes et la couverture du parc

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
