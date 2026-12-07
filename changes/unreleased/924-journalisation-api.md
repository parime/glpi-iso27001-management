### Added

- **Couverture de la journalisation lue par API** (issue #924, suite de #853) : Graylog (API de
  recherche par script, `POST /api/search/aggregate`), Elastic ou OpenSearch (`POST /<index>/_search`,
  agrégation composite paginée et date maximale) et Splunk (`POST /services/search/jobs` en mode
  bloquant avec `| metadata type=hosts`, puis `GET /services/search/v2/jobs/<sid>/results`), sur
  clic et en lecture seule, depuis Parc > Sécurité du parc > Couverture de la journalisation. Réglages
  dans Configuration > onglet Connecteurs : adresse en champs séparés, secret chiffré jamais
  réaffiché, index et champs, période lue, « Tester la connexion ». Une lecture en échec, partielle ou
  trop volumineuse ne remplace pas l'import précédent ; l'origine (CSV ou API) de chaque hôte est
  gardée (colonne `origin`).
- **Carte du tableau de bord « Actifs critiques sans journalisation »** et constat de la préparation
  à la certification quand des actifs critiques n'envoient pas leurs journaux ou que la conservation
  déclarée est plus courte que la politique.

### Changed

- Un hôte connu sans date de dernier événement (agent Wazuh actif quand le plugin Wazuh ne donne pas
  le dernier contact, export sans colonne de date) reste compté comme émetteur, mais il est signalé
  « Date inconnue » sur la page, et la page explique que le plugin Wazuh ne fournit pas cette date.
