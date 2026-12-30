### Lire la supervision NMS (mesures A.8.16, A.8.6 et A.5.30)

L'auditeur demande comment les serveurs et services sont surveillés, s'ils sont disponibles comme
prévu et si leur capacité est suivie. Le module **Supervision (NMS)** lit votre outil de supervision
réseau **en lecture seule** (Zabbix, ManageEngine OpManager, LibreNMS, Paessler PRTG ou Centreon)
et rapproche ses hôtes des ordinateurs et matériels réseau de GLPI ; il ne modifie jamais rien dans
l'outil. Il faut le droit du plugin et la lecture native des ordinateurs.

1. Préparez un compte de lecture dans votre outil :
   - **Zabbix** : Utilisateurs > Rôles utilisateur, un rôle de type Utilisateur dont l'API est
     limitée à host.get, problem.get, event.get, service.get, sla.get, sla.getsli, item.get,
     trend.get et history.get (les trois dernières pour la disponibilité mesurée des hôtes) ;
     Utilisateurs > Utilisateurs, un utilisateur de ce rôle dans un groupe qui a la lecture des
     groupes d'hôtes à superviser ; Utilisateurs > Jetons d'API, un jeton pour lui.
   - **OpManager** : Settings > User Management, un utilisateur en lecture seule sur les
     équipements à superviser, avec l'accès à l'API REST activé (désactivé par défaut) ; connecté
     avec lui, icône d'engrenage > Quick Links > REST API Key pour copier sa clé.
   - **LibreNMS** : menu engrenage > Manage Users, un utilisateur de niveau **Global Read**, qui
     peut tout lire et ne rien modifier ; menu engrenage > API > API Tokens, un jeton pour lui.
   - **PRTG** : Setup > System Administration > User Accounts, un utilisateur en lecture seule,
     dans un groupe d'utilisateurs qui a l'accès en lecture aux groupes à superviser ; connecté
     avec lui, Setup > Account Settings > API Keys, une clé avec l'accès en lecture.
   - **Centreon** (documentation contrôlée à partir de la version 24.10) : Configuration > Users >
     Contacts/Users, un utilisateur dédié, non administrateur, dont seul le champ **Realtime API**
     est coché ; Administration > ACL, un groupe d'accès limité aux hôtes et services à superviser,
     sans aucune action permise (un utilisateur sans groupe d'accès ne lit rien) ; Administration >
     Authentication Tokens, un jeton de type **API** pour lui. Ce jeton a une durée de validité :
     notez sa date d'expiration pour le remplacer à temps. Si vous n'indiquez pas de chemin après le
     nom du serveur, `/centreon` est ajouté.
2. Ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la
   connexion** de Sécurité technique > **Supervision (NMS)**). Choisissez le **Type de NMS**
   (Zabbix par défaut) : seuls les champs de ce type s'affichent, ceux des autres types sont
   gardés. Saisissez le nom ou l'adresse IP du serveur, avec un chemin si besoin (par exemple
   `zabbix.exemple.test/zabbix`), et son port dans le champ voisin : le plugin ajoute lui-même le
   protocole. La case **Utiliser HTTP (non chiffré)** n'apparaît que si les adresses internes sont
   autorisées (Configuration du plugin > Connexions sortantes). Saisissez le jeton ou la clé,
   choisissez l'entité des lectures puis enregistrez ; **Tester la connexion** vérifie l'adresse et
   le secret sans rien enregistrer. Le jeton ou la clé est chiffré par GLPI et n'est jamais
   réaffiché.
3. Sur la page **Supervision (NMS)**, cliquez sur **Lire maintenant**. Une lecture en échec ne
   remplace pas la précédente ; la case « Lire automatiquement chaque jour » active la tâche
   automatique « zabbix » (nom gardé pour tous les outils), désactivée par défaut.
4. Dans **Quels actifs doivent être supervisés ?**, choisissez les actifs concernés (actifs
   critiques, serveurs et matériels réseau, par défaut) et la période des problèmes.
5. Les compteurs donnent le taux d'actifs supervisés, les **actifs critiques non supervisés**, les
   problèmes ouverts de gravité haute et les actifs saturés (disque, mémoire, processeur) ; avec
   Zabbix, aussi la disponibilité de service la plus faible. La liste des actifs montre pour chacun
   sa supervision, sa disponibilité mesurée, ses problèmes ouverts et son plus long arrêt comparé au
   RTO des processus métier qui en dépendent.
6. Dans **Problèmes des N derniers jours**, un problème de gravité haute peut être **proposé comme
   incident de sécurité** ou devenir un **ticket** : il n'est créé que sur votre clic. Un problème
   acquitté dans l'outil porte le badge « Acquitté dans » suivi du nom de l'outil.
7. Avec Zabbix, dans **Disponibilité des services (SLA Zabbix)**, rattachez chaque service au
   processus métier qu'il porte. OpManager, LibreNMS, PRTG et Centreon ne fournissent pas de SLA par
   les appels lus : ce cadre est alors masqué. Les hôtes non rapprochés d'un actif sont listés à part.
8. Ce que chaque autre outil fournit :
   - **OpManager** : un équipement est rapproché par son nom ou son adresse IP (pas de numéro de
     série dans la liste des équipements) ; une alarme revenue à « Clear » apparaît comme résolue,
     sans durée connue, car OpManager ne donne que l'heure de sa dernière modification.
   - **LibreNMS** : un équipement est rapproché par son nom, son adresse IP ou son **numéro de
     série** ; un équipement désactivé ou ignoré n'est pas supervisé, un équipement injoignable est
     indisponible. La gravité vient de la règle d'alerte (critical ou warning). Seules les alertes
     ouvertes sont lues : une alerte revenue à la normale disparaît à la lecture suivante.
   - **PRTG** : seuls les équipements et les capteurs en état d'alarme sont lus. Un équipement est
     rapproché par son nom ou son adresse IP ; en pause, il n'est pas supervisé. Un capteur Down
     donne un problème de gravité haute, un capteur Warning ou Unusual un problème moyen ; « Down
     (acquitté) » apparaît comme acquitté. L'état d'un équipement résume ses capteurs : un capteur
     de disque en alarme ne rend pas l'équipement indisponible. L'heure affichée est celle du
     dernier contrôle du capteur, pas forcément le début du problème.
   - **Centreon** : les hôtes, les problèmes confirmés (états HARD) et les maintenances d'hôtes sont
     lus. Un hôte est rapproché par son nom ou son adresse IP, et seulement si **un seul** actif
     correspond : sinon il reste dans la liste des hôtes non rapprochés. Hôte DOWN et service
     CRITICAL : gravité la plus haute ; hôte UNREACHABLE et service WARNING : moyenne ; service
     UNKNOWN (sonde en échec) : avertissement. Un hôte UNREACHABLE dépend souvent d'un équipement
     parent en panne : il n'est pas compté comme injoignable. Un hôte PENDING porte le badge « Pas
     encore vérifié » et aucune disponibilité n'est affichée pour lui. Une maintenance en cours ou
     prévue est affichée avec ses dates ; un problème pendant une maintenance porte un badge, mais il
     reste compté, y compris dans la disponibilité estimée. Un service CRITICAL compte aussi dans
     cette estimation, même si l'hôte répond.
9. Sur la fiche des mesures A.8.16, A.8.6 et A.5.30, le cadre « Supervision (NMS) » montre la
   couverture, les saturations ou la disponibilité, avec la date de la lecture et l'outil lu. Les
   ordinateurs, matériels réseau et processus métier ont un onglet « Supervision (NMS) », et les
   indicateurs de risque proposent trois sources : disponibilité des services du mois, problèmes
   ouverts de gravité haute, actifs critiques non supervisés.
