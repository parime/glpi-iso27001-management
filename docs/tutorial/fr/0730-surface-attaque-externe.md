### Voir sa surface d'attaque externe sans rien balayer

Ce que l'organisation publie sur Internet n'est pas toujours dans l'inventaire : un site de test
oublié, une ancienne application, un service ouvert par un prestataire. Les certificats TLS sont
inscrits dans des journaux publics (transparence des certificats) : on y retrouve les noms publiés,
sans contacter aucun de vos serveurs.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
   **Surface d'attaque externe**. Il active le module (désactivé par défaut ; l'onglet n'apparaît
   qu'ensuite), puis ajoute les
   domaines de l'organisation, par exemple `example.org`, et active ceux à rechercher. Seul le nom de
   domaine est envoyé au service public crt.sh.
2. Dans **Parc > Sécurité du parc**, groupe **Sauvegardes et réseau**, onglet **Surface d'attaque
   externe**, cliquez sur **Rechercher maintenant** à côté d'un domaine. Le service public est parfois
   lent ou indisponible : le message le dit, réessayez plus tard. La tâche automatique refait la
   recherche chaque semaine, dans la limite du nombre de domaines réglé.
3. Chaque nom trouvé porte un badge : **Inconnu de l'inventaire** (rien dans GLPI ne lui correspond),
   **Publication non déclarée** (l'actif existe, mais aucun flux « publié sur Internet » de la matrice
   des flux), **Connu et déclaré**, ou **Revu**. La colonne **Dans l'inventaire** montre ce qui a été
   rapproché : ordinateur, application, enregistrement de domaine, certificat, route Traefik de
   l'Inventaire Docker, sonde Uptime Kuma.
4. Pour un nom inconnu, cliquez sur **Déclarer l'application** ou **Déclarer la publication**, ou
   marquez-le **comme revu** avec une raison (site retiré, environnement de test). Rien n'est créé ni
   modifié automatiquement.
5. Facultatif : si l'équipe a déjà un export **Shodan** (fichier `.json` ou `.json.gz` du site web ou
   de la commande `shodan download`) ou **Censys** (enregistrements d'hôtes JSON), importez-le en bas
   de la page. GLPI n'interroge jamais ces services. Les services exposés sont rapprochés des
   adresses IP de l'inventaire ; une adresse inconnue est signalée. Réimporter le même fichier met à
   jour les mêmes lignes.
6. Sur la fiche des mesures A.5.9, A.8.20 et A.8.22, le cadre de preuve résume les noms publiés et
   ceux qui restent inconnus de l'inventaire.
