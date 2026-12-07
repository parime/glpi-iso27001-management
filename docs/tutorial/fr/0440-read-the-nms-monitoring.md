### Lire la supervision NMS (mesures A.8.16, A.8.6 et A.5.30)

L'auditeur demande comment les serveurs et services sont surveillés, s'ils sont disponibles comme
prévu et si leur capacité est suivie. Le module **Supervision (NMS)** lit votre outil de supervision
réseau **en lecture seule**, Zabbix ou ManageEngine OpManager, et rapproche ses hôtes des
ordinateurs et matériels réseau de GLPI ; il ne modifie jamais rien dans l'outil. Il faut le droit
du plugin et la lecture native des ordinateurs.

1. Préparez un compte de lecture dans votre outil :
   - **Zabbix** : Utilisateurs > Rôles utilisateur, un rôle de type Utilisateur dont l'API est
     limitée à host.get, problem.get, event.get, service.get, sla.get, sla.getsli, item.get,
     trend.get et history.get (les trois dernières pour la disponibilité mesurée des hôtes) ;
     Utilisateurs > Utilisateurs, un utilisateur de ce rôle dans un groupe qui a la lecture des
     groupes d'hôtes à superviser ; Utilisateurs > Jetons d'API, un jeton pour lui.
   - **OpManager** : Settings > User Management, un utilisateur en lecture seule sur les
     équipements à superviser, avec l'accès à l'API REST activé (désactivé par défaut) ; connecté
     avec lui, icône d'engrenage > Quick Links > REST API Key pour copier sa clé.
2. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la
   connexion** de Sécurité technique > **Supervision (NMS)**). Choisissez le **Type de NMS**
   (Zabbix par défaut) : seuls les champs de ce type s'affichent, ceux de l'autre type sont gardés.
   Saisissez l'adresse (par exemple `https://zabbix.exemple.test/zabbix` ou
   `https://opmanager.exemple.test:8061`) et le jeton ou la clé, choisissez l'entité des lectures
   puis enregistrez ; **Tester la connexion** vérifie l'adresse et le secret sans rien enregistrer.
   Le jeton ou la clé est chiffré par GLPI et n'est jamais réaffiché. Un serveur sur une adresse
   interne demande d'autoriser les adresses internes (Configuration du plugin > Connexions
   sortantes).
3. Sur la page **Supervision (NMS)**, cliquez sur **Lire maintenant**. Une lecture en échec ne
   remplace pas la précédente ; la case « Lire automatiquement chaque jour » active la tâche
   automatique « zabbix » (nom gardé pour les deux outils), désactivée par défaut.
4. Dans **Quels actifs doivent être supervisés ?**, choisissez les actifs concernés (actifs
   critiques, serveurs et matériels réseau, par défaut) et la période des problèmes.
5. Les compteurs donnent le taux d'actifs supervisés, les **actifs critiques non supervisés**, les
   problèmes ouverts de gravité haute et les actifs saturés (disque, mémoire, processeur) ; avec
   Zabbix, aussi la disponibilité de service la plus faible. La liste des actifs montre pour chacun
   sa supervision, sa disponibilité mesurée, ses problèmes ouverts et son plus long arrêt comparé au
   RTO des processus métier qui en dépendent.
6. Dans **Problèmes des N derniers jours**, un problème de gravité haute peut être **proposé comme
   incident de sécurité** ou devenir un **ticket** : il n'est créé que sur votre clic.
7. Avec Zabbix, dans **Disponibilité des services (SLA Zabbix)**, rattachez chaque service au
   processus métier qu'il porte. OpManager ne fournit pas de SLA par les appels lus : ce cadre est
   alors masqué. Les hôtes non rapprochés d'un actif sont listés à part.
8. Avec OpManager, un équipement est rapproché par son nom ou son adresse IP (pas de numéro de
   série dans la liste des équipements) ; une alarme revenue à « Clear » apparaît comme résolue, sans
   durée connue, car OpManager ne donne que l'heure de sa dernière modification.
9. Sur la fiche des mesures A.8.16, A.8.6 et A.5.30, le cadre « Supervision (NMS) » montre la
   couverture, les saturations ou la disponibilité, avec la date de la lecture et l'outil lu. Les
   ordinateurs, matériels réseau et processus métier ont un onglet « Supervision (NMS) », et les
   indicateurs de risque proposent trois sources : disponibilité des services du mois, problèmes
   ouverts de gravité haute, actifs critiques non supervisés.
