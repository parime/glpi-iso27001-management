### Connecter un assistant IA en lecture seule (MCP)

Un assistant IA de votre choix peut interroger GRC Manager pour répondre à des questions comme
« quels risques élevés n'ont pas de décision de traitement ? ». Il passe par le protocole MCP (Model
Context Protocol). L'assistant ne lit que ce que vous voyez déjà dans GLPI (mêmes droits, mêmes
entités) et ne peut rien modifier. Le serveur est désactivé tant qu'un administrateur ne l'a pas
activé.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc **Assistant IA
   (MCP)**.
2. Un administrateur coche **Activer le serveur MCP** et choisit les **Données exposées** : risques,
   Déclaration d'applicabilité et conformité par référentiel, preuves (noms des documents et dates
   de validité, jamais les fichiers), incidents de sécurité (non exposés par défaut). Il peut aussi
   régler le nombre d'appels par minute et la validité maximale des jetons, puis enregistrer.
3. Cliquez sur **Tester le serveur** : le bloc affiche les outils disponibles avec vos propres droits.
4. Dans **Mes jetons**, donnez un nom au jeton (par exemple « assistant de mon portable »), choisissez
   sa durée et cliquez sur **Créer un jeton**. Copiez-le aussitôt : il n'est affiché qu'une fois.
5. Dans votre assistant, ajoutez un serveur MCP de type « HTTP » avec l'adresse affichée dans le
   bloc, et l'en-tête `Authorization` avec la valeur `Bearer` suivie de votre jeton. Le bloc montre
   un exemple générique de configuration.

Quand vous n'utilisez plus un assistant, cliquez sur **Révoquer** à côté de son jeton ; un
administrateur voit et peut révoquer tous les jetons. Chaque appel (qui, quel outil, quand, combien
de résultats) et chaque refus sont inscrits dans **Administration > Journaux**.
