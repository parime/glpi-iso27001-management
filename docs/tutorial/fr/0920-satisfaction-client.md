### Suivre la satisfaction des clients (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Satisfaction des
clients** (exigence 9.1.2 de la norme) : on y garde la trace de ce que les clients pensent des
produits et services, on l'analyse et on suit les actions décidées.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   {{step:0890-equipements-de-mesure}}).
2. Cliquez sur **Enregistrer un retour client**. Donnez un **sujet** (par exemple « Enquête annuelle
   de satisfaction » ou « Réclamation pour une livraison en retard »), le **type de retour**
   (enquête de satisfaction, réclamation, compliment, suggestion), le **client ou segment**, la
   **date du retour** et, au besoin, le ticket de GLPI dans lequel le client s'est exprimé.
3. Pour une enquête, renseignez la partie **Résultats de l'enquête** : début de la période couverte,
   nombre de **questionnaires envoyés**, de **répondants** et la **note moyenne sur 5** (une note sur
   10 se divise par 2).
4. Analysez le retour : **responsable du suivi**, **analyse et actions décidées**, puis passez le statut à
   **Analysé, actions en cours**. Une réclamation se clôt une fois la **date de réponse au client**
   renseignée. Si la cause doit être corrigée, cliquez sur **Créer la non-conformité** : elle est
   rattachée à ISO 9001, avec l'exigence 9.1.2, et son action corrective se suit dans le registre des
   non-conformités.

Au-dessus de la liste, choisissez la **période des indicateurs** (3, 6, 12 ou 24 derniers mois) : le
nombre de retours par type, la **note moyenne des enquêtes** (pondérée par le nombre de répondants),
les retours à analyser et les réclamations non closes, chacun menant à la liste filtrée.

Le cadre **Enquêtes de satisfaction des tickets de GLPI** reprend, sans ressaisie, les enquêtes que
GLPI envoie à la clôture des tickets de vos entités : enquêtes envoyées, réponses et taux de réponse,
note moyenne ramenée sur 5, clients satisfaits (4 et plus) et insatisfaits (2 et moins). Il demande le
droit **Statistiques** de GLPI ; les enquêtes s'activent par entité (Administration > Entités >
Assistance). Pour garder ces chiffres comme preuve, cliquez sur **Enregistrer ces résultats** : une
enquête préremplie s'ouvre, enregistrée seulement quand vous l'ajoutez.

La carte **Retours clients à analyser** peut être ajoutée au tableau de bord. Rien ne change
automatiquement : le statut est toujours choisi par l'utilisateur.
