### Disponibilité mesurée par la supervision et actifs critiques non supervisés (A.8.16, A.5.30)

Pour montrer à l'auditeur la disponibilité réelle de vos serveurs, GRC Manager lit la mesure de
votre outil de supervision au lieu de la déduire des seuls problèmes graves.

1. Avec **Zabbix**, ajoutez à chaque hôte à suivre le modèle **ICMP Ping** (élément `icmpping`) ou
   un modèle d'agent (élément `agent.ping`). Donnez au rôle de l'utilisateur du jeton les méthodes
   `item.get`, `trend.get` et `history.get`. Zabbix garde les tendances horaires un an par défaut :
   la mesure couvre toute la période choisie dès que les éléments existent depuis assez longtemps.
2. Dans Parc > **Sécurité du parc**, groupe **Supervision**, onglet **Supervision (NMS)**, cliquez sur
   **Lire maintenant**. La dernière lecture indique « Disponibilité mesurée pour N hôte(s) ».
3. Dans la liste des actifs, la colonne **Disponibilité** dit d'où vient le chiffre : **Ping ICMP**
   ou **Ping de l'agent** (mesuré par Zabbix sur les heures complètes de la période), ou **Estimée
   d'après les problèmes** (part du temps sans problème de gravité haute) pour un hôte sans ces
   éléments. Un actif suivi par plusieurs hôtes prend la plus basse. Les hôtes non rapprochés
   d'un actif affichent aussi leur disponibilité mesurée.
4. Avec un outil qui ne fournit pas cette mesure (ManageEngine OpManager, LibreNMS, Paessler PRTG ou Centreon aujourd'hui), la page
   l'indique et garde la disponibilité estimée d'après les problèmes.
5. Ajoutez la carte **Actifs critiques non supervisés (NMS)** au tableau de bord : elle mène à la page
   de la supervision. Dans GRC > Tableau de bord > **Préparation à la certification**, l'étape de la
   déclaration d'applicabilité affiche le constat « Supervision (NMS) : N actif(s) critique(s) sur M
   non supervisé(s) ».
6. L'indicateur de risque « Problèmes ouverts de gravité haute (NMS) » ne compte plus que les
   problèmes des actifs rapprochés du périmètre : un hôte inconnu de GLPI ne le fausse plus.
