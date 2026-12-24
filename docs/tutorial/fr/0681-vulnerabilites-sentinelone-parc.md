### Suivre les vulnérabilités SentinelOne dans les vulnérabilités du parc (mesure A.8.8)

Quand le connecteur SentinelOne est configuré (Configuration > Plugins > GRC Manager, onglet
**Connecteurs**), ses vulnérabilités applicatives suivent le même cycle que celles de la veille des
logiciels. Sans connecteur, rien de ce qui suit n'apparaît.

1. Dans la carte du connecteur, réglez si besoin la **criticité minimale des vulnérabilités
   importées** et le **délai d'attente des requêtes** (20 secondes par défaut, jusqu'à 300 pour une
   console qui répond lentement).
2. Après chaque lecture de SentinelOne (tâche automatique ou lecture à la demande), ouvrez Parc >
   Sécurité du parc > **Vulnérabilités du parc**. Le cadre **Détectées sur les ordinateurs
   (SentinelOne, Defender for Endpoint)** donne une ligne par ordinateur et par CVE, avec les applications touchées, le
   score CVSS, l'EPSS, le badge KEV et la date de première détection.
3. Une même CVE vue sur le même ordinateur par SentinelOne et par Wazuh, ou aussi trouvée par la
   veille des logiciels, reste une seule ligne : la colonne **Sources** les liste toutes.
4. Avec la politique de délais de correction activée, chaque ligne porte son échéance (à temps,
   bientôt due, en retard). Les filtres **Prioritaires** et **En retard** de la page s'appliquent
   aussi à ce cadre.
5. Si la correction ne peut pas être faite à temps, **Demander une dérogation** ouvre une dérogation
   préremplie avec la CVE ; une fois validée, l'échéance devient sa date de fin.
6. **Créer un ticket** ouvre un ticket de remédiation lié à l'ordinateur, avec la CVE, les
   applications, les sources et l'échéance. Un seul ticket par vulnérabilité : le bouton devient
   ensuite **Ouvrir le ticket**.
7. Quand SentinelOne ne signale plus la vulnérabilité, la ligne passe corrigée et quitte la liste ;
   le résumé compte les corrections des 90 derniers jours. Si elle revient, la ligne est rouverte
   avec sa date de première détection d'origine.
8. **Plusieurs sites** (issue #1797) : si chaque site a sa propre clé d'API SentinelOne, cliquez
   sur **Ajouter une connexion SentinelOne** dans la carte du connecteur, pour chaque site : nom du
   site, adresse de la console, clé d'API, entité GLPI des alertes sans ordinateur reconnu, puis
   **Tester la connexion**. Chaque connexion montre la date et l'état de sa dernière lecture ; une
   connexion en échec n'empêche pas la lecture des autres. Dès deux connexions, le cadre ci-dessus
   propose un filtre **Site SentinelOne**.
