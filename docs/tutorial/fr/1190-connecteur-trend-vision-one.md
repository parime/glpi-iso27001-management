### Relier Trend Vision One (lecture seule) pour les alertes et la couverture du parc

Si vos postes sont protégés par Trend Vision One, le plugin peut lire, sans jamais rien modifier chez
Trend, les alertes Workbench et l'inventaire des postes, comme les connecteurs SentinelOne et
CrowdStrike Falcon.

1. Dans la console Trend Vision One, créez un rôle pour GLPI avec seulement ces droits de lecture :
   **Workbench: View, filter, and search** et, si vous voulez la couverture du parc, **Endpoint
   Inventory: View**.
2. Ouvrez **Administration > API Keys**, ajoutez une clé avec ce rôle et copiez-la : elle n'est
   affichée qu'une fois. Notez sa date d'expiration (un an par défaut) : la lecture s'arrête quand la
   clé expire.
3. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur Trend Vision
   One** : choisissez votre **région**, collez la **clé d'API**, choisissez l'entité des alertes dont
   l'ordinateur n'est pas reconnu, puis **Enregistrer**. La clé est chiffrée avec la clé de GLPI et
   n'est plus jamais affichée.
4. Cliquez **Tester la connexion** : le tableau « Avant de commencer » montre l'état de chaque lecture.
   Un droit absent y est signalé en clair.
5. Activez **Lire automatiquement Trend Vision One** pour une lecture toutes les heures, ou lancez une
   lecture avec **Récupérer maintenant** dans Assistance > Incidents de sécurité > **Import des
   alertes EDR**. La première lecture remonte à 30 jours.
6. Sur cette même page, la carte **Alertes Trend Vision One à vérifier** liste les alertes. Cochez
   celles qui méritent un incident et cliquez **Créer les incidents des alertes choisies** : l'incident
   reprend l'ordinateur et les techniques MITRE ATT&CK. Les autres peuvent être écartées. Si une alerte
   touche plusieurs postes, seul le premier est repris : ouvrez la console pour voir les autres.
7. Sur les mesures A.8.7 et A.8.16 de la SoA, le cadre **Couverture Trend Vision One** donne la part des
   ordinateurs dont la protection a été vue dans les 7 derniers jours et les postes dont la détection
   et réponse est arrêtée. L'onglet **Sécurité 360°** de l'ordinateur montre son état.

Aucune action n'est envoyée à Trend : pas d'isolement, pas de changement d'état des alertes.
