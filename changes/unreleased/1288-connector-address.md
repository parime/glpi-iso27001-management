### Fixed

- **Connecteurs : adresse saisie en hôte, port et protocole, sans adresse complète dans la requête**
  (issue #1288). Un pare-feu applicatif (FortiGate, signature 20000008) bloquait l'enregistrement
  d'un connecteur, car le champ d'adresse envoyait `https://…` ; sans protocole, le navigateur
  refusait l'envoi (champ de type `url`). Les dix champs d'adresse (OpManager, Zabbix, Uptime Kuma,
  SentinelOne, Bitwarden, Mantra, GitHub Enterprise, GitLab, Veeam et le contrôleur BMC de la
  gestion des serveurs) envoient désormais l'hôte (avec un chemin éventuel), le port et la case
  « Utiliser HTTP », proposée seulement quand les adresses internes sont autorisées. Le serveur
  reconstruit l'adresse et la contrôle (nom, IPv4, IPv6, port, chemin), puis les règles propres à
  chaque connecteur s'appliquent comme avant. Le champ complet reste accepté pour les appels
  directs. Aucune migration : l'adresse enregistrée ne change pas.
