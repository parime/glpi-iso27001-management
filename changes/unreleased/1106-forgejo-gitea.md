### Added

- **Sécurité du code : connecteur Forgejo / Gitea** (issue #1106, mesures A.8.28 et A.8.29). Dans
  Configuration > Plugins > GRC, onglet Connecteurs, le cadre de connexion aux forges a une partie
  Forgejo / Gitea : adresse du serveur, jeton en lecture (portées `read:repository` et `read:issue`,
  chiffré, jamais réaffiché) et étiquettes de sécurité (par défaut `Kind/Security` et `security`).
  « Lire maintenant », sur la page Sécurité du code, lit en lecture seule le dépôt de chaque
  application et ses tickets ouverts portant l'une de ces étiquettes, qui deviennent une nouvelle
  famille « Ticket de sécurité » avec gravité (étiquette `Priority/High`, `critical`...), référence
  CVE du titre et échéance de la politique. Forgejo et Gitea n'exposant ni alerte de dépendance, ni
  détection de secret, ni analyse du code dans leur API, ces familles sont affichées « Non activée ».
