### Relier ESET PROTECT (lecture seule) pour les détections et la couverture du parc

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
