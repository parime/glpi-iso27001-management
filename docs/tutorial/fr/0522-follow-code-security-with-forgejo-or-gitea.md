### Suivre les tickets de sécurité des dépôts Forgejo ou Gitea (mesures A.8.28 et A.8.29)

Forgejo et Gitea, forges libres souvent auto-hébergées, n'ont pas d'alertes de dépendances
vulnérables, de secrets exposés ni d'analyse du code dans leur API. Le plugin lit donc ce qui y
existe vraiment : les **tickets ouverts portant une étiquette de sécurité**, **en lecture seule**
(rien n'est modifié, aucun ticket n'est fermé).

1. Renseignez le **dépôt de code** de l'application dans son onglet **Développement sécurisé**, par
   exemple `https://forgejo.example.test/equipe/portail`.
2. Dans Forgejo ou Gitea, créez un jeton d'accès (**Paramètres**, **Applications**) avec les portées
   en lecture `read:repository` et `read:issue`.
3. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs**, cadre **Connexion à GitHub,
   GitLab et Forgejo / Gitea**, partie **Forgejo / Gitea** : collez le jeton, saisissez l'adresse du
   serveur (obligatoire, il n'y a pas de serveur par défaut) et, si besoin, les **étiquettes de
   sécurité** de vos tickets. Par défaut : `Kind/Security` (jeu d'étiquettes « Advanced » livré avec
   Forgejo et Gitea) et `security`. **Enregistrer**, puis **Tester la connexion**.
4. Sur la page **Sécurité du code**, cliquez sur **Lire maintenant**. Chaque ticket de sécurité
   ouvert devient une ligne de la famille **Ticket de sécurité** ; une étiquette comme
   `Priority/High` ou `critical` donne sa gravité (sinon : moyenne), et son délai de correction suit
   la politique des vulnérabilités. Les trois autres familles restent **Non activée** : c'est vrai,
   ces analyses n'existent pas dans Forgejo ni Gitea, et c'est un écart à couvrir par un autre outil
   pour la mesure A.8.29.
