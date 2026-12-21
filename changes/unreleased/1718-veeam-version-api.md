### Fixed

- **Connecteur Veeam : révision de l'API refusée par le serveur** (issue #1718). Un serveur Veeam
  Backup & Replication 13.1 n'accepte que les révisions 1.3-rev0 à 1.3-rev2 (et les révisions
  dépréciées 1.1 et 1.2) ; la révision 1.3-rev3, apparue avec la version 13.2, y était refusée et
  le test de connexion répondait seulement « Veeam a renvoyé une erreur ». Quand le serveur refuse
  la révision réglée et annonce celles qu'il accepte (en-têtes `api-supported-versions` et
  `api-deprecated-versions`), le connecteur refait la demande une fois avec la plus récente des
  révisions annoncées qu'il connaît, puis l'utilise pour toute la lecture ; le test de connexion
  indique alors la révision à enregistrer. Si aucune révision annoncée ne convient, le message
  donne la révision demandée et celles acceptées par le serveur. Chaque erreur de Veeam affiche
  aussi un diagnostic : code HTTP, révision envoyée, révisions acceptées par le serveur et extrait
  de sa réponse (sans le mot de passe ni le jeton).
