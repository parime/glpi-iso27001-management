### Lire Graylog, Elastic / OpenSearch et Splunk sans fichier CSV

Suite de {{step:0410-check-assets-send-logs.md}} : au lieu d'exporter la liste des hôtes de chaque
plateforme de journaux, GLPI peut la lire lui-même, en lecture seule et seulement quand vous
cliquez.

1. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Lire directement les
   plateformes de journaux**, remplissez pour chaque plateforme utilisée l'adresse du serveur (nom ou
   adresse IP, puis le port) et le secret : jeton d'accès de Graylog, clé d'API d'Elastic ou compte
   et mot de passe d'OpenSearch, jeton d'authentification de Splunk. Donnez à ce compte seulement le
   droit de rechercher dans les journaux. Le secret est chiffré et n'est jamais réaffiché.
2. Pour Elastic ou OpenSearch, indiquez les index (par exemple `logs-*,filebeat-*`) et le champ de
   l'hôte (`host.name` par défaut) ; pour Splunk, les index lus par la recherche
   `| metadata type=hosts`. Cliquez sur **Tester la connexion** : le message donne le nombre d'hôtes
   vus, rien n'est enregistré.
3. Ouvrez Parc > Sécurité du parc > **Couverture de la journalisation**. Dans **Sources de
   journaux**, cliquez sur **Lire maintenant depuis Graylog** (ou la plateforme voulue). Le résultat
   remplace l'import de cette plateforme dans l'entité courante, avec le badge **Lu par API**. Une
   lecture en échec ne remplace rien : l'import précédent reste et la page affiche l'erreur.
4. Un hôte connu sans date (agent Wazuh actif quand le plugin Wazuh ne donne pas le dernier
   contact, export sans colonne de date) est compté comme émetteur, avec le badge **Date inconnue**.
5. Le tableau de bord propose la carte **Actifs critiques sans journalisation**, et la préparation à
   la certification signale les actifs critiques qui n'envoient pas leurs journaux ainsi que les
   plateformes dont la conservation est plus courte que la politique.
